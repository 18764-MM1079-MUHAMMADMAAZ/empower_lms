<?php

namespace App\Modules\Integrations\Moodle\Services;

use Illuminate\Support\Facades\DB;

/**
 * Held by the database for the process that imports. It goes by itself when that process ends, however
 * it ends, so it also tells whether an import is still alive.
 */
class ImportLock
{
    public function get(): bool
    {
        return (int) DB::scalar('select get_lock(?, 0)', [$this->name()]) === 1;
    }

    public function release(): void
    {
        DB::scalar('select release_lock(?)', [$this->name()]);
    }

    public function isHeld(): bool
    {
        return DB::scalar('select is_used_lock(?)', [$this->name()]) !== null;
    }

    private function name(): string
    {
        return 'moodle-import-'.substr(sha1(DB::getDatabaseName()), 0, 40);
    }
}
