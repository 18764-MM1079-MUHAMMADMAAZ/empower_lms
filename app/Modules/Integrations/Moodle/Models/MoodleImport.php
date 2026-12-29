<?php

namespace App\Modules\Integrations\Moodle\Models;

use App\Models\User;
use App\Modules\Integrations\Moodle\Enums\ImportSource;
use App\Modules\Integrations\Moodle\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One import or trial that was started on the page "Data import". */
class MoodleImport extends Model
{
    protected $attributes = ['status' => 'waiting', 'counts' => '{}', 'notes' => '[]'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['source' => ImportSource::class, 'status' => ImportStatus::class, 'is_trial' => 'boolean', 'counts' => 'array', 'notes' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [ImportStatus::Waiting, ImportStatus::Running]);
    }

    public function title(): string
    {
        return $this->is_trial ? 'Trial run' : 'Import';
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return BelongsTo<MoodleExportFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(MoodleExportFile::class, 'moodle_export_file_id');
    }
}
