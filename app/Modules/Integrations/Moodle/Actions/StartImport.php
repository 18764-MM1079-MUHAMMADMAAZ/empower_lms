<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integrations\Moodle\Enums\ImportSource;
use App\Modules\Integrations\Moodle\Enums\ImportStatus;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use App\Modules\Integrations\Moodle\Services\BackgroundProcess;
use App\Modules\Integrations\Moodle\Services\ImportLock;
use App\Modules\Integrations\Moodle\Services\MoodleCheck;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A platform admin starts an import or a trial run. The work is done by RunImport, in a process of its own. */
class StartImport
{
    /** A trial of the live Moodle says something about today, not about last month. */
    private const int TRIAL_HOURS = 24;

    public function __construct(
        private readonly PlatformAccess $platform,
        private readonly MoodleCheck $check,
        private readonly ImportLock $lock,
        private readonly BackgroundProcess $process,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  MoodleExportFile|null  $file  null means the live connection
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $by, ?MoodleExportFile $file, bool $isTrial, bool $hasBackup = false): MoodleImport
    {
        if (! $this->platform->allows($by, PlatformPermission::Import)) {
            throw new AuthorizationException;
        }

        $import = Cache::lock('start-moodle-import', 10)->get(function () use ($by, $file, $isTrial, $hasBackup): MoodleImport {
            $problem = match (true) {
                MoodleImport::query()->active()->exists() || $this->lock->isHeld() => 'An import is already running.',
                $file === null && $this->check->missing() !== [] => 'The live connection is not set up.',
                $file !== null && ! is_file($file->fullPath()) => 'The export file is no longer there. Upload it again.',
                ! $isTrial && ! $this->hasTrial($file) => 'Do a trial run first.',
                ! $isTrial && ! $hasBackup => 'Confirm that there is a backup.',
                default => null,
            };

            if ($problem !== null) {
                throw ValidationException::withMessages(['import' => $problem]);
            }

            return DB::transaction(function () use ($by, $file, $isTrial): MoodleImport {
                $import = (new MoodleImport)->forceFill([
                    'source' => $file === null ? ImportSource::Connection : ImportSource::File,
                    'moodle_export_file_id' => $file?->id,
                    'file_name' => $file?->name,
                    'is_trial' => $isTrial,
                    'started_by' => $by->id,
                ]);
                $import->save();
                $this->audit->record(AuditAction::MoodleImportStarted, $import, actor: $by, after: ['trial' => $isTrial, 'source' => $import->source->value, 'file' => $file?->name]);

                return $import;
            });
        });

        if (! $import instanceof MoodleImport) {
            throw ValidationException::withMessages(['import' => 'An import is already running.']);
        }

        $this->process->start(['lms:run-moodle-import', (string) $import->id]);

        return $import;
    }

    /** Whether a trial run of the same source has succeeded. */
    public function hasTrial(?MoodleExportFile $file): bool
    {
        return MoodleImport::query()->where('is_trial', true)->where('status', ImportStatus::Completed)
            ->when($file === null,
                fn ($query) => $query->where('source', ImportSource::Connection)->where('finished_at', '>=', now()->subHours(self::TRIAL_HOURS)),
                fn ($query) => $query->where('moodle_export_file_id', $file->id))
            ->exists();
    }
}
