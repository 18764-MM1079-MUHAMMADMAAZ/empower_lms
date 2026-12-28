<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Names nobody: the details are behind the sign-in. */
class EventNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('mail');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: a Marketplace event could not be processed')
            ->line('Empower Marketplace reported a change, and the LMS could not apply it by itself. Someone may have too much or too little access until it is dealt with.')
            ->action('Open Marketplace events', route('platform.events'));
    }
}
