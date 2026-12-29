<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Services\ImportedRecords;
use App\Modules\Integrations\Moodle\Services\MoodleSource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Takes everything over from Moodle, or nothing when something goes wrong. It can run again: what
 * was imported before is only completed, never changed back. It sends no emails and takes no passwords.
 */
class ImportMoodle
{
    private const string LOCK = 'moodle-import';

    public function __construct(
        private readonly MoodleSource $moodle,
        private readonly ImportedRecords $records,
        private readonly ImportPeople $people,
        private readonly ImportCourses $courses,
        private readonly ImportTraining $training,
    ) {}

    /** @throws Throwable */
    public function handle(bool $isTrial): ImportReport
    {
        $lock = Cache::lock(self::LOCK, 3600);

        if (! $lock->get()) {
            throw new RuntimeException('Another import is running.');
        }

        $report = new ImportReport;
        $this->records->forget();

        try {
            $this->moodle->open();
            DB::beginTransaction();

            try {
                $this->people->handle($report);
                $this->courses->handle($report, storesFiles: ! $isTrial);
                $this->training->handle($report);
                $isTrial ? DB::rollBack() : DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                $this->courses->removeFiles();

                throw $e;
            }
        } finally {
            $this->moodle->close();
            $lock->release();
        }

        return $report;
    }
}
