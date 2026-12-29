<?php

namespace App\Modules\Integrations\Moodle\Actions;

use App\Modules\Integrations\Moodle\Data\ImportReport;
use App\Modules\Integrations\Moodle\Services\ImportedRecords;
use App\Modules\Integrations\Moodle\Services\ImportLock;
use App\Modules\Integrations\Moodle\Services\MoodleSource;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Takes everything over from Moodle, or nothing when something goes wrong. It can run again: what
 * was imported before is only completed, never changed back. It sends no emails and takes no passwords.
 */
class ImportMoodle
{
    public function __construct(
        private readonly MoodleSource $moodle,
        private readonly ImportedRecords $records,
        private readonly ImportPeople $people,
        private readonly ImportCourses $courses,
        private readonly ImportTraining $training,
        private readonly ImportLock $lock,
    ) {}

    /**
     * @param  Closure(string, array<string, int>): void|null  $progress  hears about each step, and every few seconds about the numbers
     * @param  bool  $onlyCourses  leaves out practices, people and training. A later run without it adds them.
     *
     * @throws Throwable
     */
    public function handle(bool $isTrial, ?Closure $progress = null, bool $onlyCourses = false): ImportReport
    {
        if (! $this->lock->get()) {
            throw new RuntimeException('Another import is running.');
        }

        $report = new ImportReport($progress);
        $this->records->forget();

        try {
            $this->moodle->open();
            DB::beginTransaction();

            try {
                if (! $onlyCourses) {
                    $report->step('Practices and people');
                    $this->people->handle($report);
                }

                $report->step('Courses, lessons and quizzes');
                $this->courses->handle($report, storesFiles: ! $isTrial);

                if (! $onlyCourses) {
                    $report->step('Training, quiz attempts and certificates');
                    $this->training->handle($report);
                }

                $report->step('Finishing');
                $isTrial ? DB::rollBack() : DB::commit();
            } catch (Throwable $e) {
                DB::rollBack();
                $this->courses->removeFiles();

                throw $e;
            }
        } finally {
            $this->moodle->close();
            $this->lock->release();
        }

        return $report;
    }
}
