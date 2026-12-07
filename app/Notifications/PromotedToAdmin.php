<?php

namespace App\Notifications;

use App\Models\Ensemble;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PromotedToAdmin extends Notification
{
    use Queueable;

    public function __construct(public Ensemble $ensemble) {}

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
        return (new MailMessage)
            ->subject(__('You are now an admin of :ensemble', ['ensemble' => $this->ensemble->name]))
            ->line(__('The last admin of :ensemble has deleted their account.', ['ensemble' => $this->ensemble->name]))
            ->line(__('As its longest standing member, you are now its admin.'))
            ->action(__('Go to ensemblx'), route('dashboard'));
    }
}
