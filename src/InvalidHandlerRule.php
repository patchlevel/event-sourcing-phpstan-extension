<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\Aggregate\AggregateRootId;
use Patchlevel\EventSourcing\Attribute\Id;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\AttributeReflection;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

use function array_slice;
use function array_values;
use function count;
use function sprintf;

/**
 * Checks the methods the command bus and the query bus call, the same way the library does at runtime.
 *
 * @implements Rule<InClassNode>
 */
final class InvalidHandlerRule implements Rule
{
    // these attributes do not exist in every supported version of the library
    private const HANDLE = 'Patchlevel\EventSourcing\Attribute\Handle';
    private const ANSWER = 'Patchlevel\EventSourcing\Attribute\Answer';
    private const INJECT = 'Patchlevel\EventSourcing\Attribute\Inject';
    private const AUTOWIRE = 'Symfony\Component\DependencyInjection\Attribute\Autowire';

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
        $errors = [];

        foreach ($node->getOriginalNode()->getMethods() as $methodNode) {
            $method = $class->getNativeMethod($methodNode->name->toString());
            $messages = [];

            $handles = self::attributes($method, self::HANDLE);
            $answers = self::attributes($method, self::ANSWER);

            if ($handles !== []) {
                $messages = $this->checkCommandHandler($class, $method, $methodNode, $handles);
            }

            if ($answers !== []) {
                // the library only reads the first attribute
                $messages = [...$messages, ...$this->checkQueryHandler($method, $methodNode, $answers[0])];
            }

            foreach ($messages as $message) {
                $errors[] = RuleErrorBuilder::message($message)
                    ->identifier('patchlevel.invalidHandler')
                    ->line($methodNode->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * @param non-empty-list<AttributeReflection> $handles
     *
     * @return list<string>
     */
    private function checkCommandHandler(
        ClassReflection $class,
        ExtendedMethodReflection $method,
        ClassMethod $methodNode,
        array $handles,
    ): array {
        $name = $method->getName();
        $parameters = $method->getOnlyVariant()->getParameters();
        $messages = [];
        $commands = [];

        foreach ($handles as $handle) {
            $explicit = self::classArgument($handle, 'commandClass');

            if ($explicit !== null) {
                $commands = [...$commands, ...$explicit];

                continue;
            }

            $classes = self::firstParameterClasses($methodNode, $parameters, true);

            if ($classes === null) {
                $messages[] = sprintf(
                    'Command handler %s() needs a class or a union of classes as the type of its first parameter '
                    . 'or the command class in the #[Handle] attribute.',
                    $name,
                );

                continue;
            }

            $commands = [...$commands, ...$classes];
        }

        if (!$class->implementsInterface(AggregateRoot::class)) {
            return [...$messages, ...self::checkServiceMethod('Command handler', 'command', $method, $parameters)];
        }

        if ($method->isStatic()) {
            $returnType = $method->getOnlyVariant()->getReturnType();

            if ((new ObjectType(AggregateRoot::class))->isSuperTypeOf($returnType)->no()) {
                $messages[] = sprintf('Static command handler %s() has to return the aggregate it creates.', $name);
            }
        } else {
            foreach ($commands as $command) {
                $message = $this->checkCommandId($command, $name);

                if ($message === null) {
                    continue;
                }

                $messages[] = $message;
            }
        }

        foreach (array_slice($parameters, 1) as $parameter) {
            if (self::attributes($parameter, self::INJECT) !== [] || $this->isAutowired($parameter)) {
                continue;
            }

            if (self::classes($parameter->getNativeType(), false) !== null) {
                continue;
            }

            $messages[] = sprintf(
                'Parameter $%s of command handler %s() needs a class as its type or the #[Inject] attribute, '
                . 'it is filled with a service.',
                $parameter->getName(),
                $name,
            );
        }

        return $messages;
    }

    /** The Symfony bundle also fills parameters with its Autowire attributes. */
    private function isAutowired(ExtendedParameterReflection $parameter): bool
    {
        foreach ($parameter->getAttributes() as $attribute) {
            $name = $attribute->getName();

            if ($name === self::AUTOWIRE) {
                return true;
            }

            if ($this->reflectionProvider->hasClass($name) && $this->reflectionProvider->getClass($name)->isSubclassOf(self::AUTOWIRE)) {
                return true;
            }
        }

        return false;
    }

    /** The aggregate of a handler that is not static is loaded by the id of the command. */
    private function checkCommandId(string $command, string $method): string|null
    {
        if (!$this->reflectionProvider->hasClass($command)) {
            return null;
        }

        $class = $this->reflectionProvider->getClass($command);

        // other classes may get the property from a child class
        if (!$class->isClass() || $class->isAbstract()) {
            return null;
        }

        foreach ($class->getNativeReflection()->getProperties() as $nativeProperty) {
            $property = $class->getNativeProperty($nativeProperty->getName());

            if (self::attributes($property, Id::class) === []) {
                continue;
            }

            if ((new ObjectType(AggregateRootId::class))->isSuperTypeOf($property->getNativeType())->no()) {
                return sprintf(
                    'Property %s::$%s is the #[Id] of a command handled by %s() and has to be an AggregateRootId.',
                    $class->getName(),
                    $property->getName(),
                    $method,
                );
            }

            return null;
        }

        return sprintf(
            'Command %s handled by %s() needs a property with the #[Id] attribute, the aggregate is loaded by it.',
            $class->getName(),
            $method,
        );
    }

    /** @return list<string> */
    private function checkQueryHandler(
        ExtendedMethodReflection $method,
        ClassMethod $methodNode,
        AttributeReflection $answer,
    ): array {
        $name = $method->getName();
        $parameters = $method->getOnlyVariant()->getParameters();
        $messages = [];
        $queries = self::classArgument($answer, 'queryClass')
            ?? self::firstParameterClasses($methodNode, $parameters, false);

        if ($queries === null) {
            $messages[] = sprintf(
                'Query handler %s() needs a class as the type of its first parameter '
                . 'or the query class in the #[Answer] attribute.',
                $name,
            );
        }

        return [...$messages, ...self::checkServiceMethod('Query handler', 'query', $method, $parameters)];
    }

    /**
     * A handler of a service is called from the library with one argument.
     *
     * @param list<ExtendedParameterReflection> $parameters
     *
     * @return list<string>
     */
    private static function checkServiceMethod(
        string $kind,
        string $argument,
        ExtendedMethodReflection $method,
        array $parameters,
    ): array {
        $messages = [];

        if (!$method->isPublic()) {
            $messages[] = sprintf('%s %s() has to be public, the library calls it.', $kind, $method->getName());
        }

        foreach (array_slice($parameters, 1) as $parameter) {
            if ($parameter->isOptional()) {
                continue;
            }

            $messages[] = sprintf(
                '%s %s() is only called with the %s, parameter $%s cannot be filled.',
                $kind,
                $method->getName(),
                $argument,
                $parameter->getName(),
            );
        }

        return $messages;
    }

    /**
     * @param list<ExtendedParameterReflection> $parameters
     *
     * @return list<string>|null null if the first parameter does not name the classes
     */
    private static function firstParameterClasses(ClassMethod $methodNode, array $parameters, bool $allowUnion): array|null
    {
        $typeNode = ($methodNode->params[0] ?? null)?->type;

        // the library cannot resolve self and static
        if ($parameters === [] || ($typeNode instanceof Name && $typeNode->isSpecialClassName())) {
            return null;
        }

        return self::classes($parameters[0]->getNativeType(), $allowUnion);
    }

    /** @return list<string>|null null if the type is anything else than a class or a union of classes */
    private static function classes(Type $type, bool $allowUnion): array|null
    {
        if ($type instanceof IntersectionType || ($type instanceof UnionType && !$allowUnion)) {
            return null;
        }

        $classes = [];

        foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $inner) {
            $names = $inner->getObjectClassNames();

            if ($inner instanceof IntersectionType || !$inner->isObject()->yes() || count($names) !== 1) {
                return null;
            }

            $classes[] = $names[0];
        }

        return $classes;
    }

    /** @return list<string>|null null if the attribute does not name a class */
    private static function classArgument(AttributeReflection $attribute, string $name): array|null
    {
        $type = array_values($attribute->getArgumentTypes())[0] ?? null;
        $type = $attribute->getArgumentTypes()[$name] ?? $type;

        if ($type === null || $type->isNull()->yes()) {
            return null;
        }

        $classes = [];

        foreach ($type->getConstantStrings() as $string) {
            $classes[] = $string->getValue();
        }

        return $classes;
    }

    /**
     * @param ExtendedMethodReflection|ExtendedParameterReflection|ExtendedPropertyReflection $reflection
     *
     * @return list<AttributeReflection>
     */
    private static function attributes(object $reflection, string $name): array
    {
        $attributes = [];

        foreach ($reflection->getAttributes() as $attribute) {
            if ($attribute->getName() !== $name) {
                continue;
            }

            $attributes[] = $attribute;
        }

        return $attributes;
    }
}
