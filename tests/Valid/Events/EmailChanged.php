<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events;

final class EmailChanged
{
    public function __construct(
        public readonly string $email,
    ) {
    }
}
