<?php

namespace App\Modules\Notifications;

use App\Modules\Notifications\Data\Notice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Appears in the bell. Those with a toMail() are also sent as an email. */
abstract class PortalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    abstract public function notice(): Notice;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return method_exists($this, 'toMail') ? ['database', 'mail'] : ['database'];
    }

    /**
     * The bell does not wait for a queue worker.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return ['mail' => 'mail'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return $this->notice()->toArray();
    }
}
