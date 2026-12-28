<?php

namespace App\Modules\Approvals\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Names nobody: the details are behind the sign-in. */
class RoleRequestWaiting extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $companyName, private readonly string $routeName)
    {
        $this->onQueue('mail');
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: a role request is waiting for you')
            ->line('Someone from '.$this->companyName.' needs more access in Empower LMS. Please approve or decline it.')
            ->action('Open role requests', route($this->routeName));
    }
}
