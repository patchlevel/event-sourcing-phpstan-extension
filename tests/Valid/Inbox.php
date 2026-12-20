<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid;

use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcing\Attribute\Id;
use Patchlevel\EventSourcing\Attribute\Inject;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command\ChangeEmail;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Command\CreateInbox;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailChanged;

final class Inbox extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $email = '';

    #[Handle]
    public static function create(CreateInbox $command, EventCollector $collector): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($command->id, $command->email));
        $collector->recordThat($command);

        return $self;
    }

    /** The command bus calls the method by reflection, so it does not have to be public. */
    #[Handle(ChangeEmail::class)]
    protected function changeEmail(
        ChangeEmail $command,
        #[Inject('prefix')]
        string $prefix,
    ): void {
        if ($this->id->toString() === '' || $this->email === $command->email) {
            return;
        }

        $this->recordThat(new EmailChanged($prefix . $command->email));
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }

    #[Apply]
    protected function applyEmailChanged(EmailChanged $event): void
    {
        $this->email = $event->email;
    }
}
