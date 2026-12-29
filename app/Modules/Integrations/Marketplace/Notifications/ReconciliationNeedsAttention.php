<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

class ReconciliationNeedsAttention extends PortalNotification
{
    public function __construct(public readonly ReconciliationStatus $status) {}

    public function notice(): Notice
    {
        return new Notice('The Marketplace comparison needs you', $this->explanation(), Portal::Platform, 'platform.reconciliation');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Empower LMS: the comparison with the Marketplace needs you')
            ->line($this->explanation())
            ->action('Open the comparison', route('platform.reconciliation'));
    }

    private function explanation(): string
    {
        return match ($this->status) {
            ReconciliationStatus::Stopped => 'Many practices or people would have lost their access at once. The LMS stopped before that, so please check whether it is right.',
            ReconciliationStatus::Aborted => 'Empower Marketplace did not give a complete answer. Nobody lost access because of it.',
            default => 'Some differences could not be settled automatically.',
        };
    }
}
