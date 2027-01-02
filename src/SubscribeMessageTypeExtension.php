<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Message\Message;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

use function array_key_exists;
use function is_string;
use function sprintf;

/**
 * Narrows a Message parameter of a subscribe method to Message<Event>,
 * with the events named in the #[Subscribe] attributes of the method.
 */
final class SubscribeMessageTypeExtension implements ExpressionTypeResolverExtension
{
    private NodeFinder $nodeFinder;

    /** @var array<string, array<string, Type>> method => parameter name => type */
    private array $cache = [];

    public function __construct(private readonly Parser $parser)
    {
        $this->nodeFinder = new NodeFinder();
    }

    public function getType(Expr $expr, Scope $scope): Type|null
    {
        if (!$expr instanceof Variable || !is_string($expr->name)) {
            return null;
        }

        $method = $scope->getFunction();

        if (!$method instanceof ExtendedMethodReflection) {
            return null;
        }

        $type = $this->parameterTypes($method)[$expr->name] ?? null;

        if ($type === null || !$scope->hasVariableType($expr->name)->yes()) {
            return null;
        }

        // the type somebody else gave the variable wins, for example a @param or an instanceof check
        if (!$scope->getVariableType($expr->name)->equals(new ObjectType(Message::class))) {
            return null;
        }

        return $type;
    }

    /** @return array<string, Type> */
    private function parameterTypes(ExtendedMethodReflection $method): array
    {
        $key = sprintf('%s::%s', $method->getDeclaringClass()->getName(), $method->getName());

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        return $this->cache[$key] = $this->resolveParameterTypes($method);
    }

    /** @return array<string, Type> */
    private function resolveParameterTypes(ExtendedMethodReflection $method): array
    {
        $events = [];

        foreach ($method->getAttributes() as $attribute) {
            if ($attribute->getName() !== Subscribe::class) {
                continue;
            }

            $strings = ($attribute->getArgumentTypes()['eventClass'] ?? null)?->getConstantStrings() ?? [];

            if ($strings === [] || $strings[0]->getValue() === Subscribe::ALL) {
                return [];
            }

            $events[] = new ObjectType($strings[0]->getValue());
        }

        if ($events === []) {
            return [];
        }

        $methodNode = $this->methodNode($method);

        if ($methodNode === null) {
            return [];
        }

        $type = new GenericObjectType(Message::class, [TypeCombinator::union(...$events)]);
        $types = [];

        foreach ($method->getOnlyVariant()->getParameters() as $parameter) {
            $isPlainMessage = $parameter->getNativeType()->equals(new ObjectType(Message::class))
                && $parameter->getType()->getTemplateType(Message::class, 'T')->equals(new ObjectWithoutClassType());

            // a variable that gets a new value somewhere in the method may hold any other message
            if (!$isPlainMessage || $this->isRedefined($methodNode, $parameter->getName())) {
                continue;
            }

            $types[$parameter->getName()] = $type;
        }

        return $types;
    }

    private function methodNode(ExtendedMethodReflection $method): ClassMethod|null
    {
        $nativeClass = $method->getDeclaringClass()->getNativeReflection();

        if (!$nativeClass->hasMethod($method->getName())) {
            return null;
        }

        $nativeMethod = $nativeClass->getMethod($method->getName());
        $fileName = $nativeMethod->getFileName();

        if ($fileName === false) {
            return null;
        }

        $node = $this->nodeFinder->findFirst(
            $this->parser->parseFile($fileName),
            static fn (Node $node): bool => $node instanceof ClassMethod
                && $node->name->toString() === $nativeMethod->getName()
                && $node->getStartLine() === $nativeMethod->getStartLine(),
        );

        return $node instanceof ClassMethod ? $node : null;
    }

    /**
     * The parameter itself is the only place where the variable may be defined.
     * Every other occurrence has to be a read, which is the case if nothing writes to it:
     * an assignment, a reference, a loop variable or a parameter of a closure.
     */
    private function isRedefined(ClassMethod $method, string $name): bool
    {
        $isVariable = static fn (Node|null $node): bool => $node instanceof Variable && $node->name === $name;

        return $this->nodeFinder->findFirst($method->stmts ?? [], static function (Node $node) use ($isVariable, $name): bool {
            if ($node instanceof FunctionLike) {
                foreach ($node->getParams() as $param) {
                    if ($isVariable($param->var)) {
                        return true;
                    }
                }
            }

            if ($node instanceof Variable) {
                return !is_string($node->name);
            }

            return match (true) {
                $node instanceof Expr\Assign,
                $node instanceof Expr\AssignOp => self::containsVariable($node->var, $name),
                $node instanceof Expr\AssignRef => self::containsVariable($node->var, $name) || $isVariable($node->expr),
                $node instanceof Node\Stmt\Foreach_ => self::containsVariable($node->valueVar, $name)
                    || ($node->keyVar !== null && self::containsVariable($node->keyVar, $name)),
                $node instanceof Node\Stmt\Catch_ => $isVariable($node->var),
                $node instanceof Node\ClosureUse => $node->byRef && $isVariable($node->var),
                $node instanceof Node\StaticVar => $isVariable($node->var),
                $node instanceof Node\Stmt\Global_,
                $node instanceof Node\Stmt\Unset_ => (new NodeFinder())->findFirst($node->vars, $isVariable) !== null,
                $node instanceof Expr\FuncCall => $node->name instanceof Node\Name
                    && $node->name->toLowerString() === 'extract',
                default => false,
            };
        }) !== null;
    }

    /** Whether the target of a write is the variable, also inside of a destructuring. */
    private static function containsVariable(Expr $target, string $name): bool
    {
        if ($target instanceof Variable) {
            return $target->name === $name;
        }

        if (!$target instanceof Expr\List_ && !$target instanceof Expr\Array_) {
            return false;
        }

        foreach ($target->items as $item) {
            if ($item !== null && self::containsVariable($item->value, $name)) {
                return true;
            }
        }

        return false;
    }
}
