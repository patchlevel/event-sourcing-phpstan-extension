<?php

declare(strict_types=1);

namespace Patchlevel\EventSourcingPHPStanExtension\Tests\Valid;

use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Message\Message;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailBounced;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailChanged;
use Patchlevel\EventSourcingPHPStanExtension\Tests\Valid\Events\EmailVerified;

use function array_map;

#[Projector('mailbox')]
final class MailboxProjector
{
    /** @var list<string> */
    public array $emails = [];

    #[Subscribe(EmailChanged::class)]
    public function onEmailChanged(Message $message): void
    {
        $this->emails[] = $message->event()->email;
        $this->add($message);

        $read = static fn (): string => $message->event()->email;
        $this->emails[] = $read();

        $this->emails = array_map(
            static function (string $email) use ($message): string {
                return $email . $message->event()->email;
            },
            $this->emails,
        );
    }

    #[Subscribe(EmailVerified::class)]
    #[Subscribe(EmailBounced::class)]
    public function onEmail(Message $message): void
    {
        $event = $message->event();

        if ($event instanceof EmailBounced) {
            $this->emails[] = $event::class;

            return;
        }

        $this->emails[] = $event->verified ? 'verified' : 'not verified';
    }

    /** @param Message<EmailChanged> $message */
    private function add(Message $message): void
    {
        $this->emails[] = $message->event()->email;
    }
}
