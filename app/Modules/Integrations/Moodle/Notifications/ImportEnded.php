<?php

namespace App\Modules\Integrations\Moodle\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;

class ImportEnded extends PortalNotification
{
    public function __construct(private readonly bool $isTrial, private readonly bool $isDone, private readonly int $importId) {}

    public function notice(): Notice
    {
        $what = $this->isTrial ? 'trial run' : 'import';

        return new Notice(
            $this->isDone ? "The {$what} is done" : "The {$what} failed",
            match (true) {
                ! $this->isDone => 'Nothing was imported. See what went wrong.',
                $this->isTrial => 'Look at what would be imported. Nothing was changed.',
                default => 'See what came over from Moodle.',
            },
            Portal::Platform, 'platform.import', ['run' => $this->importId],
        );
    }
}
