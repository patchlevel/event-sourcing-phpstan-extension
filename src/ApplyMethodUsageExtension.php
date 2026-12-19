<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension;

use Patchlevel\EventSourcing\Attribute\Apply;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Rules\Methods\AlwaysUsedMethodExtension;

/** The library calls apply methods, so they are used even if they are private. */
final class ApplyMethodUsageExtension implements AlwaysUsedMethodExtension
{
    public function isAlwaysUsed(ExtendedMethodReflection $methodReflection): bool
    {
        foreach ($methodReflection->getAttributes() as $attribute) {
            if ($attribute->getName() === Apply::class) {
                return true;
            }
        }

        return false;
    }
}
