<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Invalid;

use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Message\Message;

#[Projector('invalid_all_events')]
final class AllEventsProjector
{
    /** @var list<string> */
    public array $emails = [];

    #[Subscribe(Subscribe::ALL)]
    public function allEvents(Message $message): void
    {
        $this->emails[] = $message->event()->email;
    }
}
