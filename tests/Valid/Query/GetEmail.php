<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Query;

final class GetEmail
{
    public function __construct(
        public readonly string $id,
    ) {
    }
}
