<?php

namespace Datalogix\GuardianInvitations\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $url,
        public readonly int $hours,
    ) {
        $this->locale(app()->getLocale());
        $this->onConnection(config('guardian.queues.mail.connection'));
        $this->onQueue(config('guardian.queues.mail.queue'));
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('You are invited to :app', ['app' => config('app.name')]))
            ->greeting(__('Hello!'))
            ->line(__('An account was made for you. Choose a password to start using it.'))
            ->action(__('Choose my password'), $this->url)
            ->line(__('This link expires in :count hours.', ['count' => $this->hours]));
    }
}
