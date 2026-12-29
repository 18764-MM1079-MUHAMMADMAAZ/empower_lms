<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;

/** The same table as Laravel's own model, with a time after which entries are removed. They are no training records. */
class StoredNotification extends DatabaseNotification
{
    use MassPrunable;

    public const int DAYS = 180;

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::DAYS));
    }
}
