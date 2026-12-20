<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Aggregate\AggregateRoot;
use Patchlevel\EventSourcing\Aggregate\AggregateRootAttributeBehaviour;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\ChildAggregate;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

use function array_key_exists;
use function array_reverse;
use function array_unique;
use function count;
use function sprintf;

/**
 * Finds the apply methods of an aggregate the same way the library does at runtime.
 *
 * @internal
 */
final class ApplyMethods
{
    /** @var array<class-string, true> event class => true */
    public array $events = [];

    /** @var list<array{string, ExtendedMethodReflection}> */
    public array $errors = [];

    private function __construct()
    {
    }

    /** Aggregate roots that look up their apply methods by attribute. */
    public static function supports(ClassReflection $class): bool
    {
        return !$class->isAbstract() && self::host($class) !== null;
    }

    /** The class that uses the trait of the library, its apply() method calls the apply methods. */
    private static function host(ClassReflection $class): ClassReflection|null
    {
        if (!$class->isClass() || !$class->implementsInterface(AggregateRoot::class)) {
            return null;
        }

        // the traits of a class include those of its parents, so the first class from the top is the one
        foreach (array_reverse([$class, ...$class->getParents()]) as $ancestor) {
            if (array_key_exists(AggregateRootAttributeBehaviour::class, $ancestor->getTraits(true))) {
                return $ancestor;
            }
        }

        return null;
    }

    public static function of(ClassReflection $aggregate, ReflectionProvider $reflectionProvider): self
    {
        $self = new self();

        /** @var array<string, string> $methodsByEvent */
        $methodsByEvent = [];

        $host = self::host($aggregate);

        foreach (self::methods($aggregate, $reflectionProvider) as [$path, $method, $isChild]) {
            $eventClasses = [];
            $empty = 0;
            $explicit = 0;

            foreach ($method->getAttributes() as $attribute) {
                if ($attribute->getName() !== Apply::class) {
                    continue;
                }

                $argument = $attribute->getArgumentTypes()['eventClass'] ?? null;

                if ($argument !== null && !$argument->isNull()->yes()) {
                    $explicit++;

                    foreach ($argument->getConstantStrings() as $string) {
                        $eventClasses[] = $string->getValue();
                    }

                    continue;
                }

                $empty++;

                if ($empty > 1) {
                    continue;
                }

                $types = self::parameterClasses($method);

                if ($types === null) {
                    $self->errors[] = [
                        sprintf(
                            'Apply method %s() needs a class as the type of its first parameter '
                            . 'or the event class in the #[Apply] attribute.',
                            $path,
                        ),
                        $method,
                    ];

                    continue;
                }

                $eventClasses = [...$eventClasses, ...$types];
            }

            if ($empty + $explicit === 0) {
                continue;
            }

            if ($isChild && !$method->isPublic()) {
                $self->errors[] = [
                    sprintf('Apply method %s() of the child aggregate has to be public, the aggregate root calls it.', $path),
                    $method,
                ];
            }

            if (!$isChild && $method->isPrivate() && $method->getDeclaringClass()->getName() !== $host?->getName()) {
                $self->errors[] = [
                    sprintf(
                        'Apply method %s() is private, but it is called from %s. Make it protected.',
                        $path,
                        $host?->getName() ?? 'the library',
                    ),
                    $method,
                ];
            }

            if ($empty > 1) {
                $self->errors[] = [
                    sprintf('Apply method %s() has more than one #[Apply] attribute without an event class.', $path),
                    $method,
                ];
            }

            if ($empty > 0 && $explicit > 0) {
                $self->errors[] = [
                    sprintf('Apply method %s() mixes #[Apply] attributes with and without an event class.', $path),
                    $method,
                ];
            }

            foreach ($empty > 0 ? array_unique($eventClasses) : $eventClasses as $eventClass) {
                if (!$reflectionProvider->hasClass($eventClass) || !$reflectionProvider->getClass($eventClass)->isClass()) {
                    $self->errors[] = [
                        sprintf('Apply method %s() applies %s, which is not a class.', $path, $eventClass),
                        $method,
                    ];

                    continue;
                }

                $eventClass = $reflectionProvider->getClass($eventClass)->getName();

                if (array_key_exists($eventClass, $methodsByEvent)) {
                    $self->errors[] = [
                        sprintf(
                            'Event %s is applied by %s() and %s(), only one apply method per event is allowed.',
                            $eventClass,
                            $methodsByEvent[$eventClass],
                            $path,
                        ),
                        $method,
                    ];

                    continue;
                }

                $methodsByEvent[$eventClass] = $path;
                $self->events[$eventClass] = true;
            }
        }

        return $self;
    }

    /** @return list<array{string, ExtendedMethodReflection, bool}> path, method, whether it belongs to a child */
    private static function methods(ClassReflection $aggregate, ReflectionProvider $reflectionProvider): array
    {
        $methods = [];

        foreach ($aggregate->getNativeReflection()->getMethods() as $method) {
            $methods[] = [$method->getName(), $aggregate->getNativeMethod($method->getName()), false];
        }

        foreach ($aggregate->getNativeReflection()->getProperties() as $property) {
            $reflection = $aggregate->getNativeProperty($property->getName());
            $isChild = false;

            foreach ($reflection->getAttributes() as $attribute) {
                $isChild = $isChild || $attribute->getName() === ChildAggregate::class;
            }

            if (!$isChild) {
                continue;
            }

            foreach ($reflection->getNativeType()->getObjectClassNames() as $childClass) {
                if (!$reflectionProvider->hasClass($childClass)) {
                    continue;
                }

                $child = $reflectionProvider->getClass($childClass);

                foreach ($child->getNativeReflection()->getMethods() as $method) {
                    $methods[] = [
                        $property->getName() . '.' . $method->getName(),
                        $child->getNativeMethod($method->getName()),
                        true,
                    ];
                }
            }
        }

        return $methods;
    }

    /** @return list<string>|null null if the parameter has no type that names classes */
    private static function parameterClasses(ExtendedMethodReflection $method): array|null
    {
        $parameters = $method->getOnlyVariant()->getParameters();

        if ($parameters === []) {
            return null;
        }

        $type = $parameters[0]->getNativeType();

        // a class that may be null is still a single named type, the library reads the class from it
        $withoutNull = TypeCombinator::removeNull($type);

        if (!$withoutNull instanceof UnionType) {
            $type = $withoutNull;
        }

        if ($type instanceof MixedType || $type instanceof IntersectionType) {
            return null;
        }

        $classes = [];

        foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $inner) {
            $class = self::className($inner);

            if ($class === null) {
                return null;
            }

            $classes[] = $class;
        }

        return $classes;
    }

    private static function className(Type $type): string|null
    {
        $names = $type->getObjectClassNames();

        if (count($names) === 1 && !$type instanceof IntersectionType) {
            return $names[0];
        }

        return $type->isObject()->no() ? $type->describe(VerbosityLevel::typeOnly()) : null;
    }
}
