<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command;

use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Id;

final class ChangeEmail
{
    public function __construct(
        #[Id]
        public readonly Uuid $id,
        public readonly string $email,
    ) {
    }
}
