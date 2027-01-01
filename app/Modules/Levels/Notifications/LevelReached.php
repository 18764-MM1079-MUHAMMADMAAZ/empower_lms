<?php

namespace App\Modules\Levels\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Levels\Data\Level;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;

/** Only in the bell. */
class LevelReached extends PortalNotification
{
    public function __construct(private readonly Level $level)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        $toNext = $this->level->pointsToNext();

        return new Notice("You reached level {$this->level->number}", $toNext === null
            ? 'This is the highest level. Outstanding!'
            : number_format($this->level->points).' points so far, '.number_format($toNext).' more to level '.($this->level->number + 1).'.', Portal::Learner, 'levels');
    }
}
