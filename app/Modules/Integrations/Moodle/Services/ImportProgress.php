<?php

namespace App\Modules\Integrations\Moodle\Services;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/** Where a running import is. In a file, because its database transaction shows nothing until it is finished. */
class ImportProgress
{
    /** @param  array<string, int>  $counts */
    public function show(int $importId, string $step, array $counts = []): void
    {
        $this->store()->put($this->key($importId), ['step' => $step, 'counts' => $counts], now()->addDay());
    }

    /** @return array{step: string, counts: array<string, int>}|null null when it runs on another server */
    public function of(int $importId): ?array
    {
        return $this->store()->get($this->key($importId));
    }

    public function forget(int $importId): void
    {
        $this->store()->forget($this->key($importId));
    }

    private function key(int $importId): string
    {
        return 'moodle-import-progress-'.$importId;
    }

    private function store(): Repository
    {
        return Cache::store('file');
    }
}
