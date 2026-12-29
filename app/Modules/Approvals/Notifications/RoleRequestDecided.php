<?php

namespace App\Modules\Approvals\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use App\Modules\Roles\Enums\AccessRole;
use Illuminate\Notifications\Messages\MailMessage;

class RoleRequestDecided extends PortalNotification
{
    public function __construct(private readonly int $companyId, private readonly string $companyName, private readonly AccessRole $role, public readonly bool $isApproved)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice($this->isApproved ? 'Role approved' : 'Role request declined', "{$this->role->label()} in {$this->companyName}. ".($this->isApproved ? 'You can use it now.' : 'Your training is not affected.'), Portal::Learner, 'access', companyId: $this->companyId);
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
