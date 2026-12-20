<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events;

final class EmailVerified
{
    public function __construct(
        public readonly bool $verified = true,
    ) {
    }
}
