<?php

namespace App\Modules\Companies\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Names nobody: the details are behind the sign-in. */
class SomeoneAsksToJoin extends PortalNotification
{
    public function __construct(private readonly string $companyName, private readonly string $routeName, private readonly ?int $companyId = null)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice('Someone asks to join', "Someone from {$this->companyName} signed in and asks to join its training.", Portal::ofRoute($this->routeName), $this->routeName, companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: someone asks to join '.$this->companyName)
            ->line('Someone from '.$this->companyName.' signed in and asks to join its training on Empower LMS.')
            ->action('See who it is', route($this->routeName));
    }
}
