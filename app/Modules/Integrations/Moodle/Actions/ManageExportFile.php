<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use App\Modules\Integrations\Moodle\Services\ExportReader;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** There is one export file at a time. */
class ManageExportFile
{
    public function __construct(private readonly PlatformAccess $platform, private readonly ExportReader $reader, private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function store(UploadedFile $upload, User $by): MoodleExportFile
    {
        $this->authorize($by);

        try {
            $manifest = $this->reader->manifest($upload->getRealPath());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['exportFile' => $e->getMessage()]);
        }

        $path = $upload->storeAs('moodle-exports', Str::random(40).'.zip', MoodleExportFile::DISK);

        if ($path === false) {
            throw ValidationException::withMessages(['exportFile' => 'The file could not be saved. Is the disk of the LMS full?']);
        }

        $file = DB::transaction(function () use ($upload, $path, $manifest, $by): MoodleExportFile {
            $file = (new MoodleExportFile)->forceFill(['name' => Str::limit($upload->getClientOriginalName(), 200, ''), 'path' => $path, 'size' => $upload->getSize(), 'manifest' => $manifest, 'uploaded_by' => $by->id]);
            $file->save();
            $this->audit->record(AuditAction::MoodleExportUploaded, $file, actor: $by, after: ['name' => $file->name, 'site' => $manifest['site'], 'created_at' => $manifest['created_at']]);

            return $file;
        });

        MoodleExportFile::query()->whereKeyNot($file->id)->get()->each->delete();

        return $file;
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function delete(MoodleExportFile $file, User $by): void
    {
        $this->authorize($by);
        $this->audit->record(AuditAction::MoodleExportDeleted, $file, actor: $by, before: ['name' => $file->name]);
        $file->delete();
    }

    private function authorize(User $by): void
    {
        if (! $this->platform->allows($by, PlatformPermission::Import)) {
            throw new AuthorizationException;
        }

        if (MoodleImport::query()->active()->exists()) {
            throw ValidationException::withMessages(['exportFile' => 'Wait until the import has ended.']);
        }
    }
}
