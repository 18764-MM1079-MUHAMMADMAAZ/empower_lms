<?php

namespace App\Modules\Integrations\Marketplace\Notifications;

use App\Modules\Integrations\Marketplace\Enums\ReconciliationStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReconciliationNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReconciliationStatus $status)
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
            ->subject('Empower LMS: the comparison with the Marketplace needs you')
            ->line(match ($this->status) {
                ReconciliationStatus::Stopped => 'Many practices or people would have lost their access at once. The LMS stopped before that, so please check whether it is right.',
                ReconciliationStatus::Aborted => 'Empower Marketplace did not give a complete answer. Nobody lost access because of it.',
                default => 'Some differences could not be settled automatically.',
            })
            ->action('Open the comparison', route('platform.reconciliation'));
    }
}
