<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command;

use Patchlevel\EventSourcing\Attribute\Id;

final class VerifyEmail
{
    public function __construct(
        #[Id]
        public readonly string $id,
    ) {
    }
}
