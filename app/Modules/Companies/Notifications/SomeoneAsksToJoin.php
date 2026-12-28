<?php

namespace App\Modules\Companies\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Names nobody: the details are behind the sign-in. */
class SomeoneAsksToJoin extends Notification implements ShouldQueue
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
            ->subject('Empower LMS: someone asks to join '.$this->companyName)
            ->line('Someone from '.$this->companyName.' signed in and asks to join its training on Empower LMS.')
            ->action('See who it is', route($this->routeName));
    }
}
