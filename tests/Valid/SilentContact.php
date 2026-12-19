<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid;

use Patchlevel\EventSourcing\Attribute\SuppressMissingApply;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailRemoved;

#[SuppressMissingApply(SuppressMissingApply::ALL)]
final class SilentContact extends ContactBase
{
    public function removeEmail(): void
    {
        $this->recordThat(new EmailRemoved());
    }
}
