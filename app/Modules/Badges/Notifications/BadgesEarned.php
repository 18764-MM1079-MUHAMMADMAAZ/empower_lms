<?php

namespace App\Modules\Badges\Notifications;

use App\Modules\Badges\Enums\Badge;
use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;

/** One notice for all badges that came at the same moment. Only in the bell. */
class BadgesEarned extends PortalNotification
{
    /** @param  non-empty-list<Badge>  $badges */
    public function __construct(private readonly array $badges)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        [$title, $message] = count($this->badges) === 1
            ? ["New badge: {$this->badges[0]->label()}", $this->badges[0]->praise()]
            : [count($this->badges).' new badges', 'You earned: '.implode(', ', array_map(fn (Badge $badge): string => $badge->label(), $this->badges)).'.'];

        return new Notice($title, $message, Portal::Learner, 'badges');
    }
}
