<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Names nobody: the details are behind the sign-in. */
class ProvisioningNeedsAttention extends Notification implements ShouldQueue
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
            ->subject('Empower LMS: an account could not be set up')
            ->line('Someone tried to join their practice, and the LMS could not finish it by itself.')
            ->action('Open account setups', route('platform.setups'));
    }
}
