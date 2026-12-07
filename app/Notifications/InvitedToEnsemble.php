<?php

namespace App\Notifications;

use App\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitedToEnsemble extends Notification
{
    use Queueable;

    public function __construct(public Invitation $invitation, public string $token) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $ensemble = $this->invitation->ensemble->name;

        return (new MailMessage)
            ->subject(__('You are invited to join :ensemble', ['ensemble' => $ensemble]))
            ->greeting(__('Hello :name,', ['name' => $this->invitation->name]))
            ->line(__('You have been invited to join :ensemble on ensemblx.', ['ensemble' => $ensemble]))
            ->action(__('Accept invitation'), $this->url())
            ->line(__('This link expires in :days days.', ['days' => Invitation::VALID_DAYS]));
    }

    /**
     * The link to accept the invitation.
     */
    public function url(): string
    {
        return route('invitations.accept', $this->token);
    }
}
