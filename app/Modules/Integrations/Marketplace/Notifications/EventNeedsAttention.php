<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Names nobody: the details are behind the sign-in. */
class EventNeedsAttention extends PortalNotification
{
    public function notice(): Notice
    {
        return new Notice('A Marketplace event failed', 'The LMS could not apply a change by itself. Someone may have too much or too little access.', Portal::Platform, 'platform.events');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: a Marketplace event could not be processed')
            ->line('Empower Marketplace reported a change, and the LMS could not apply it by itself. Someone may have too much or too little access until it is dealt with.')
            ->action('Open Marketplace events', route('platform.events'));
    }
}
