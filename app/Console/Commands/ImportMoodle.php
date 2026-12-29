<?php

namespace App\Console\Commands;

use App\Modules\Integrations\Moodle\Actions\ImportMoodle as Import;
use App\Modules\Integrations\Moodle\Services\ExportReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('lms:import-moodle {--file= : An export file instead of the live connection} {--only-courses : Leave out practices, people and their training} {--dry-run : Show what would be imported and change nothing} {--force : Do not ask}')]
#[Description('Take over practices, people, courses, training records and certificates from Moodle')]
class ImportMoodle extends Command
{
    public function handle(Import $import, ExportReader $reader): int
    {
        $file = $this->option('file');

        if ($file === null && (blank(config('database.connections.moodle.database')) || blank(config('moodle.data_path')))) {
            $this->components->error('Set MOODLE_DB_DATABASE, the other MOODLE_DB_ values and MOODLE_DATA_PATH in .env first.');

            return self::FAILURE;
        }

        $isTrial = (bool) $this->option('dry-run');

        if (! $isTrial && ! $this->option('force') && ! $this->confirm('Make a backup of the LMS database first. Import from Moodle now?')) {
            return self::FAILURE;
        }

        try {
            if ($file !== null) {
                $reader->open($file, fn (string $step) => $this->line($step.'...'));
            }

            $report = $import->handle($isTrial, onlyCourses: (bool) $this->option('only-courses'));
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());
            $this->line('Nothing was imported.');

            return self::FAILURE;
        } finally {
            $reader->close();
        }

        $this->table([$isTrial ? 'Would be imported' : 'Imported', 'Number'], collect($report->counts)->map(fn (int $count, string $what): array => [$what, number_format($count)])->all());

        foreach ($report->notes as $note) {
            $this->components->warn($note);
        }

        $this->components->info($isTrial ? 'This was a trial. Nothing was changed.' : 'Done. You can run it again to add what happens in Moodle from now on.');

        return self::SUCCESS;
    }
}
