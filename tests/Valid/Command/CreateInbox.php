<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command;

use Patchlevel\EventSourcing\Aggregate\Uuid;

final class CreateInbox
{
    public function __construct(
        public readonly Uuid $id,
        public readonly string $email,
    ) {
    }
}
