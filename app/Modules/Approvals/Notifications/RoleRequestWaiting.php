<?php

namespace App\Modules\Approvals\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Names nobody: the details are behind the sign-in. */
class RoleRequestWaiting extends PortalNotification
{
    public function __construct(private readonly string $companyName, private readonly string $routeName, private readonly ?int $companyId = null)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice('Role request waiting', "Someone from {$this->companyName} needs more access. Please approve or decline it.", Portal::ofRoute($this->routeName), $this->routeName, companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: a role request is waiting for you')
            ->line('Someone from '.$this->companyName.' needs more access in Empower LMS. Please approve or decline it.')
            ->action('Open role requests', route($this->routeName));
    }
}
