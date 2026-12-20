<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Invalid;

use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailBounced;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailRemoved;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailVerified;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\NameChanged;

#[Projector('invalid_mailbox')]
final class MailboxProjector
{
    /** @var list<string> */
    public array $emails = [];

    #[Subscribe(EmailChanged::class)]
    public function unknownProperty(Message $message): void
    {
        $this->emails[] = $message->event()->name;
    }

    #[Subscribe(EmailRemoved::class)]
    public function reassigned(Message $message): void
    {
        $message = self::other();
        $this->emails[] = $message->event()->email;
    }

    #[Subscribe(EmailBounced::class)]
    public function shadowed(Message $message): void
    {
        $read = static fn (Message $message): string => $message->event()->email;
        $this->emails[] = $read(self::other());
    }

    /** @param Message<EmailVerified> $message */
    #[Subscribe(NameChanged::class)]
    public function documented(Message $message): void
    {
        $this->emails[] = $message->event()->email;
    }

    private static function other(): Message
    {
        return Message::create(new EmailVerified());
    }
}
