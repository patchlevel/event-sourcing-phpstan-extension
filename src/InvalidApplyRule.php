<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/** @implements Rule<InClassNode> */
final class InvalidApplyRule implements Rule
{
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
        $classReflection = $node->getClassReflection();

        if (!ApplyMethods::supports($classReflection)) {
            return [];
        }

        $errors = [];

        foreach (ApplyMethods::of($classReflection, $this->reflectionProvider)->errors as [$message, $method]) {
            $error = RuleErrorBuilder::message($message)
                ->identifier('patchlevel.invalidApply')
                ->tip('The aggregate cannot be used until this is fixed, the library throws when it reads the apply methods.');

            $methodNode = $method->getDeclaringClass()->getName() === $classReflection->getName()
                ? $node->getOriginalNode()->getMethod($method->getName())
                : null;

            if ($methodNode !== null) {
                $error = $error->line($methodNode->getStartLine());
            }

            $errors[] = $error->build();
        }

        return $errors;
    }
}
