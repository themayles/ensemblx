<?php

namespace App\Notifications;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that invites someone to join an ensemble. Sent from the queue
 * so a mail problem never stops the person sending the invitation.
 */
class InvitedToEnsemble extends Notification implements ShouldQueue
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

    public function __construct(public Invitation $invitation, public string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ensemble = $this->invitation->ensemble->name;
        $inviter = $this->invitation->inviter?->name;

        return (new MailMessage)
            ->subject(__('Come and join :ensemble on ensemblx', ['ensemble' => $ensemble]))
            ->greeting(__('Hi :name,', ['name' => $this->invitation->first_name]))
            ->line($inviter
                ? __(':inviter has invited you to join :ensemble on ensemblx.', ['inviter' => $inviter, 'ensemble' => $ensemble])
                : __('You have been invited to join :ensemble on ensemblx.', ['ensemble' => $ensemble]))
            ->action(__('Join :ensemble', ['ensemble' => $ensemble]), $this->url())
            ->line(__('This link works for :days days.', ['days' => Invitation::VALID_DAYS]));
    }

    /**
     * The link to accept the invitation.
     */
    public function url(): string
    {
        return route('invitations.accept', $this->token);
    }
}
