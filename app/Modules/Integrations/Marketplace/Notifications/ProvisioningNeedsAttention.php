<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Names nobody: the details are behind the sign-in. */
class ProvisioningNeedsAttention extends PortalNotification
{
    public function notice(): Notice
    {
        return new Notice('An account could not be set up', 'Someone tried to join their practice, and the LMS could not finish it by itself.', Portal::Platform, 'platform.setups');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: an account could not be set up')
            ->line('Someone tried to join their practice, and the LMS could not finish it by itself.')
            ->action('Open account setups', route('platform.setups'));
    }
}
