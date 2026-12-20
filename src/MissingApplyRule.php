<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function array_key_exists;
use function count;
use function sprintf;

/** @implements Rule<MethodCall> */
final class MissingApplyRule implements Rule
{
    private const SHARED_APPLY_CONTEXT = 'Patchlevel\EventSourcing\Attribute\SharedApplyContext';

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /** @return list<IdentifierRuleError> */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || $node->name->toLowerString() !== 'recordthat') {
            return [];
        }

        $argument = $node->args[0] ?? null;

        if (!$argument instanceof Arg) {
            return [];
        }

        $aggregates = $scope->getType($node->var)->getObjectClassReflections();
        $events = $scope->getType($argument->value)->getObjectClassReflections();

        if (count($aggregates) !== 1 || count($events) !== 1 || !ApplyMethods::supports($aggregates[0])) {
            return [];
        }

        [$aggregate, $event] = [$aggregates[0], $events[0]];

        // apply methods are looked up by the exact class, so the class of the event has to be certain
        $isExact = $argument->value instanceof New_ && $argument->value->class instanceof Name;

        if (!$isExact && !$event->isFinalByKeyword()) {
            return [];
        }

        $applied = $this->appliedEvents($aggregate);

        if ($applied === null || array_key_exists($event->getName(), $applied)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Aggregate %s records %s, but has no #[Apply] method for this event.',
                $aggregate->getName(),
                $event->getName(),
            ))
                ->identifier('patchlevel.missingApply')
                ->tip('Add an #[Apply] method or list the event in #[SuppressMissingApply].')
                ->build(),
        ];
    }

    /** @return array<string, true>|null null if every event is allowed */
    private function appliedEvents(ClassReflection $aggregate): array|null
    {
        $events = ApplyMethods::of($aggregate, $this->reflectionProvider)->events;

        foreach ($aggregate->getAttributes() as $attribute) {
            if ($attribute->getName() === SuppressMissingApply::class) {
                $suppress = $attribute->getArgumentTypes()['suppress'] ?? null;
                $lists = $suppress?->getConstantArrays() ?? [];

                if (count($lists) !== 1) {
                    return null;
                }

                foreach ($lists[0]->getValueTypes() as $valueType) {
                    foreach ($valueType->getConstantStrings() as $string) {
                        $events[$string->getValue()] = true;
                    }
                }
            }

            if ($attribute->getName() !== self::SHARED_APPLY_CONTEXT) {
                continue;
            }

            $shared = $attribute->getArgumentTypes()['aggregates'] ?? null;

            foreach ($shared?->getConstantArrays() ?? [] as $list) {
                foreach ($list->getValueTypes() as $valueType) {
                    foreach ($valueType->getConstantStrings() as $string) {
                        if (!$this->reflectionProvider->hasClass($string->getValue())) {
                            continue;
                        }

                        $events += ApplyMethods::of(
                            $this->reflectionProvider->getClass($string->getValue()),
                            $this->reflectionProvider,
                        )->events;
                    }
                }
            }
        }

        return $events;
    }
}
