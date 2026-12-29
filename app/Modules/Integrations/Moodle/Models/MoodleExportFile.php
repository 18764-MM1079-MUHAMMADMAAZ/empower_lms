<?php

namespace App\Modules\Integrations\Moodle\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/** An uploaded export of Moodle. The file goes whenever the record goes. */
class MoodleExportFile extends Model
{
    use Prunable;

    public const int DAYS = 7;

    public const string DISK = 'local';

    protected static function booted(): void
    {
        static::deleted(fn (self $file) => Storage::disk(self::DISK)->delete($file->path));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['manifest' => 'array'];
    }

    public function fullPath(): string
    {
        return Storage::disk(self::DISK)->path($this->path);
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(self::DAYS));
    }
}
