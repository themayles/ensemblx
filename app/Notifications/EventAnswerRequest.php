<?php

namespace App\Notifications;

use App\Enums\EventAnswer;
use App\Models\Event;
use App\Models\Membership;
use App\Support\Display;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email about an event, with "I'll be there" and "Can't make it"
 * buttons that work without logging in. Sent from the queue.
 */
class EventAnswerRequest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * How many times to try sending before giving up.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(public Event $event, public Membership $membership) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ensemble = $this->event->ensemble;

        return (new MailMessage)
            ->subject(__(':ensemble: :title, :date', [
                'ensemble' => $ensemble->short_name ?: $ensemble->name,
                'title' => $this->event->title,
                'date' => Display::date($this->event->date),
            ]))
            ->markdown('mail.event-answer', [
                'event' => $this->event,
                'ensemble' => $ensemble,
                'firstName' => $this->membership->user->first_name,
                'yesUrl' => $this->event->answerUrl($this->membership, EventAnswer::Yes),
                'noUrl' => $this->event->answerUrl($this->membership, EventAnswer::No),
            ]);
    }
}
