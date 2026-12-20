<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Invalid;

use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\ChildAggregate;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\ContactBase;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailVerified;

final class Contact extends ContactBase
{
    #[ChildAggregate]
    protected ContactDetails $details;

    public function email(): string
    {
        return $this->details->email();
    }

    #[Apply]
    protected function applyEmailVerified(EmailVerified|null $event): void
    {
        if ($event === null || !$event->verified) {
            return;
        }

        $this->details = new ContactDetails();
    }
}
