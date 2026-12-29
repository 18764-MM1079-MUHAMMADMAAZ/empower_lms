<?php

namespace App\Console\Commands;

use App\Modules\Integrations\Moodle\Actions\RunImport;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lms:run-moodle-import {import : ID of the import}')]
#[Description('Do an import that was started on the page "Data import"')]
class RunMoodleImport extends Command
{
    protected $hidden = true;

    public function handle(RunImport $run): int
    {
        set_time_limit(0);
        $run->handle(MoodleImport::query()->findOrFail((int) $this->argument('import')));

        return self::SUCCESS;
    }
}
