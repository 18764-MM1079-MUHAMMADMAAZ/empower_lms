<?php

namespace App\Modules\Reports\Models;

use App\Models\User;
use App\Modules\Companies\Models\Company;
use App\Modules\Reports\Enums\ExportFormat;
use App\Modules\Reports\Enums\ExportStatus;
use App\Modules\Reports\Enums\ReportKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** A report as a file, only for the person who asked for it and only for a few days. */
class ReportExport extends Model
{
    use Prunable;

    public const string DISK = 'exports';

    public const int KEEP_DAYS = 3;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ReportKind::class, 'format' => ExportFormat::class, 'status' => ExportStatus::class, 'filters' => 'array', 'department_ids' => 'array'];
    }

    public function isReady(): bool
    {
        return $this->status === ExportStatus::Ready && $this->created_at->gt(now()->subDays(self::KEEP_DAYS));
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subDays(self::KEEP_DAYS));
    }

    protected function pruning(): void
    {
        if ($this->path !== null) {
            Storage::disk(self::DISK)->delete($this->path);
        }
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
