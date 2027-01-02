<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Invalid;

use Patchlevel\EventSourcing\Aggregate\BasicChildAggregate;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailChanged;

final class ContactDetails extends BasicChildAggregate
{
    private string $email = '';

    public function email(): string
    {
        return $this->email;
    }

    #[Apply]
    protected function applyEmailChanged(EmailChanged $event): void
    {
        $this->email = $event->email;
    }
}
