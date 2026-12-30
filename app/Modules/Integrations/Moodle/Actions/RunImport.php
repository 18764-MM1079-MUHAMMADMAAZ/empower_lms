<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Enums\ImportSource;
use App\Modules\Integrations\Moodle\Enums\ImportStatus;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use App\Modules\Integrations\Moodle\Notifications\ImportEnded;
use App\Modules\Integrations\Moodle\Services\ExportReader;
use App\Modules\Integrations\Moodle\Services\ImportLock;
use App\Modules\Integrations\Moodle\Services\ImportProgress;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Throwable;

/** Does an import that was started on the page. It either takes over everything or nothing. */
class RunImport
{
    public function __construct(
        private readonly ImportMoodle $moodle,
        private readonly ExportReader $reader,
        private readonly ImportLock $lock,
        private readonly ImportProgress $progress,
        private readonly PlatformAccess $platform,
    ) {}

    public function handle(MoodleImport $import): void
    {
        // Only one process gets it, and it gets it once.
        if (! $this->lock->get()) {
            return;
        }

        try {
            if (MoodleImport::query()->whereKey($import->id)->where('status', ImportStatus::Waiting)->update(['status' => ImportStatus::Running, 'started_at' => now()]) === 0) {
                return;
            }

            $this->finish($import->refresh(), ...$this->run($import));
        } finally {
            $this->lock->release();
        }
    }

    /** Imports whose process is gone, for example because the server was restarted. */
    public function closeBrokenOff(): void
    {
        foreach (MoodleImport::query()->active()->get() as $import) {
            // The lock first: an import that ends in between has already changed its status then.
            if ($this->lock->isHeld() || ! $import->refresh()->status->isActive() || $import->status === ImportStatus::Waiting && $import->created_at->gt(now()->subMinute())) {
                continue;
            }

            $this->finish($import, null, $import->status === ImportStatus::Waiting
                ? 'The import could not be started on the server. Run it there with "php artisan lms:import-moodle", or ask whoever runs the server.'
                : 'The import was broken off, for example because the server was restarted. Nothing was imported. Start it again.');
        }
    }

    /** @return array{ImportReport|null, string|null} */
    private function run(MoodleImport $import): array
    {
        try {
            if (! $this->platform->allows($import->starter, PlatformPermission::Import)) {
                throw new RuntimeException('Whoever started this is no longer a platform admin.');
            }

            $step = fn (string $step, array $counts = []) => $this->progress->show($import->id, $step, $counts);

            if ($import->source === ImportSource::File) {
                $this->reader->open($import->file?->fullPath() ?? throw new RuntimeException('The export file is no longer there. Upload it again.'), $step);
            }

            return [$this->moodle->handle($import->is_trial, $step), null];
        } catch (Throwable $e) {
            report($e);

            // Our own messages are for people. Those of the database hold addresses and data.
            return [null, $e instanceof RuntimeException && ! $e instanceof PDOException ? $e->getMessage() : 'Something unexpected happened. The log of the LMS has the details.'];
        } finally {
            $this->reader->close();
        }
    }

    private function finish(MoodleImport $import, ?ImportReport $report, ?string $problem): void
    {
        $import->forceFill([
            'status' => $problem === null ? ImportStatus::Completed : ImportStatus::Failed,
            'counts' => $report->counts ?? [],
            'notes' => $report->notes ?? [],
            'problem' => $problem === null ? null : Str::limit($problem, 1000),
            'finished_at' => now(),
        ])->save();
        $this->progress->forget($import->id);
        $import->starter->notify(new ImportEnded($import->is_trial, $problem === null, $import->id));
    }
}
