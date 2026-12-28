<?php

namespace App\Modules\Approvals\Notifications;

use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RoleRequestDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $companyName, private readonly AccessRole $role, public readonly bool $isApproved)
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
        $decision = $this->isApproved ? 'approved' : 'declined';

        return (new MailMessage)
            ->subject("Empower LMS: your role request was {$decision}")
            ->line("Your request for the {$this->role->label()} role in {$this->companyName} was {$decision}.")
            ->line($this->isApproved ? 'You can use it now.' : 'Your training is not affected.')
            ->action('Open my access', route('access'));
    }
}
