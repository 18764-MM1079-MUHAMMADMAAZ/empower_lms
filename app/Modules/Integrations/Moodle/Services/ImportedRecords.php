<?php

namespace App\Modules\Integrations\Moodle\Services;

use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use App\Modules\Integrations\Moodle\Models\MoodleRecord;
use Illuminate\Support\Facades\DB;

/** Remembers what was imported before. It keeps all of a kind in memory during a run. */
class ImportedRecords
{
    /** @var array<string, array<int, int>> */
    private array $known = [];

    public function forget(): void
    {
        $this->known = [];
    }

    public function find(MoodleRecordKind $kind, int $moodleId): ?int
    {
        return $this->all($kind)[$moodleId] ?? null;
    }

    /** @return array<int, int> record IDs by Moodle ID */
    public function all(MoodleRecordKind $kind): array
    {
        return $this->known[$kind->value] ??= MoodleRecord::query()->where('kind', $kind)->pluck('record_id', 'moodle_id')->all();
    }

    public function remember(MoodleRecordKind $kind, int $moodleId, int $recordId): void
    {
        $this->all($kind);
        DB::table('moodle_records')->insert(['kind' => $kind->value, 'moodle_id' => $moodleId, 'record_id' => $recordId, 'created_at' => now(), 'updated_at' => now()]);
        $this->known[$kind->value][$moodleId] = $recordId;
    }
}
