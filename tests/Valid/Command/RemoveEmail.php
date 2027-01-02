<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command;

final class RemoveEmail
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
