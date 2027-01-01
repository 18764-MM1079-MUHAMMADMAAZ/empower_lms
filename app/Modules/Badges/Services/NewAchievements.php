<?php

namespace App\Modules\Badges\Services;

use App\Models\User;
use App\Modules\Badges\Enums\Badge;
use App\Modules\Badges\Notifications\BadgesEarned;
use App\Modules\Levels\Data\Level;
use App\Modules\Levels\Notifications\LevelReached;
use App\Modules\Levels\Services\PointTotals;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;

/**
 * Tells people about new badges and a new level. Both are counted from the records, so this compares
 * them before a record is written and after everything is saved. The import does not call it: what
 * someone did long ago is no news.
 */
#[Scoped]
class NewAchievements
{
    /** @var array<int, true> people whose change is still open; one change can write several records */
    private array $watched = [];

    public function __construct(private readonly EarnedBadges $badges, private readonly PointTotals $totals) {}

    /** Call it inside the transaction, before the record is written. */
    public function watch(User $user): void
    {
        if (isset($this->watched[$user->id])) {
            return;
        }

        $this->watched[$user->id] = true;
        [$badges, $level] = [$this->badges->of($user), $this->level($user)];

        DB::afterRollBack(function () use ($user): void {
            unset($this->watched[$user->id]);
        });
        DB::afterCommit(function () use ($user, $badges, $level): void {
            unset($this->watched[$user->id]);
            // The result is saved. Trouble with a notice must not look like trouble with the result.
            rescue(fn () => $this->tell($user, $badges, $level));
        });
    }

    /** @param  array<string, mixed>  $badges  those from before, by value */
    private function tell(User $user, array $badges, Level $level): void
    {
        $earned = array_diff_key($this->badges->of($user), $badges);
        $new = array_values(array_filter(Badge::cases(), fn (Badge $badge): bool => isset($earned[$badge->value])));

        if ($new !== []) {
            $user->notify(new BadgesEarned($new));
        }

        $now = $this->level($user);

        if ($now->number > $level->number) {
            $user->notify(new LevelReached($now));
        }
    }

    private function level(User $user): Level
    {
        return $this->totals->level($this->totals->countsOf($user));
    }
}
