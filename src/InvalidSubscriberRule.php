<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Attribute\Setup;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Attribute\Subscriber;
use Patchlevel\EventSourcing\Attribute\Teardown;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

use function array_key_exists;
use function count;
use function sprintf;

/**
 * Checks subscribers, projectors and processors the same way the library does when it reads their methods.
 *
 * @implements Rule<InClassNode>
 */
final class InvalidSubscriberRule implements Rule
{
    // these attributes do not exist in every supported version of the library
    private const ON_FAILED = 'Patchlevel\EventSourcing\Attribute\OnFailed';
    private const CLEANUP = 'Patchlevel\EventSourcing\Attribute\Cleanup';

    private const LIFECYCLE = [
        Setup::class => '#[Setup]',
        Teardown::class => '#[Teardown]',
        self::ON_FAILED => '#[OnFailed]',
        self::CLEANUP => '#[Cleanup]',
    ];

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();

        if ($class->isAbstract() || !$this->isSubscriber($class)) {
            return [];
        }

        /** @var list<array{string, ExtendedMethodReflection|null}> $found */
        $found = [];
        /** @var array<string, string> $subscribed event => method */
        $subscribed = [];
        /** @var array<string, string> $lifecycle attribute => method */
        $lifecycle = [];

        foreach ($class->getNativeReflection()->getMethods() as $nativeMethod) {
            $method = $class->getNativeMethod($nativeMethod->getName());
            $name = $method->getName();
            $isCalled = false;

            foreach ($method->getAttributes() as $attribute) {
                if ($attribute->getName() === Subscribe::class) {
                    $isCalled = true;
                    $strings = ($attribute->getArgumentTypes()['eventClass'] ?? null)?->getConstantStrings() ?? [];

                    foreach ($strings as $string) {
                        $event = $string->getValue();

                        if (array_key_exists($event, $subscribed)) {
                            $found[] = [
                                sprintf(
                                    'Event %s is subscribed by %s() and %s(), a subscriber can only listen once to an event.',
                                    $event,
                                    $subscribed[$event],
                                    $name,
                                ),
                                $method,
                            ];

                            continue;
                        }

                        $subscribed[$event] = $name;
                    }

                    continue;
                }

                $label = self::LIFECYCLE[$attribute->getName()] ?? null;

                if ($label === null) {
                    continue;
                }

                $isCalled = true;

                if (array_key_exists($label, $lifecycle)) {
                    $found[] = [
                        sprintf('%s is used on %s() and %s(), only one method is allowed.', $label, $lifecycle[$label], $name),
                        $method,
                    ];

                    continue;
                }

                $lifecycle[$label] = $name;
            }

            if (!$isCalled) {
                continue;
            }

            if (!$method->isPublic()) {
                $found[] = [sprintf('Subscriber method %s() has to be public, the library calls it.', $name), $method];
            }

            if (!self::subscribes($method)) {
                continue;
            }

            foreach (self::unsupportedParameters($method) as $message) {
                $found[] = [$message, $method];
            }
        }

        if (array_key_exists(Subscribe::ALL, $subscribed) && count($subscribed) > 1) {
            $found[] = ['The subscriber subscribes single events and all events, only one of both is allowed.', null];
        }

        if (array_key_exists('#[Teardown]', $lifecycle) && array_key_exists('#[Cleanup]', $lifecycle)) {
            $found[] = [
                sprintf(
                    '#[Teardown] on %s() and #[Cleanup] on %s() cannot be used together.',
                    $lifecycle['#[Teardown]'],
                    $lifecycle['#[Cleanup]'],
                ),
                null,
            ];
        }

        $errors = [];

        foreach ($found as [$message, $method]) {
            $error = RuleErrorBuilder::message($message)->identifier('patchlevel.invalidSubscriber');

            $methodNode = $method?->getDeclaringClass()->getName() === $class->getName()
                ? $node->getOriginalNode()->getMethod($method->getName())
                : null;

            if ($methodNode !== null) {
                $error = $error->line($methodNode->getStartLine());
            }

            $errors[] = $error->build();
        }

        return $errors;
    }

    /** The library reads the attribute from the class itself, also if it is a child of the attribute. */
    private function isSubscriber(ClassReflection $class): bool
    {
        foreach ($class->getAttributes() as $attribute) {
            $name = $attribute->getName();

            if ($name === Subscriber::class) {
                return true;
            }

            if ($this->reflectionProvider->hasClass($name) && $this->reflectionProvider->getClass($name)->isSubclassOf(Subscriber::class)) {
                return true;
            }
        }

        return false;
    }

    private static function subscribes(ExtendedMethodReflection $method): bool
    {
        foreach ($method->getAttributes() as $attribute) {
            if ($attribute->getName() === Subscribe::class) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function unsupportedParameters(ExtendedMethodReflection $method): array
    {
        $messages = [];

        foreach ($method->getOnlyVariant()->getParameters() as $parameter) {
            if (!$parameter->hasNativeType()) {
                $messages[] = sprintf(
                    'Parameter $%s of subscriber method %s() needs a type.',
                    $parameter->getName(),
                    $method->getName(),
                );

                continue;
            }

            // a type that may be null is still a single named type
            $type = TypeCombinator::removeNull($parameter->getNativeType());

            if (!$type instanceof UnionType && !$type instanceof IntersectionType) {
                continue;
            }

            $messages[] = sprintf(
                'Parameter $%s of subscriber method %s() must not have a union or intersection type.',
                $parameter->getName(),
                $method->getName(),
            );
        }

        return $messages;
    }
}
