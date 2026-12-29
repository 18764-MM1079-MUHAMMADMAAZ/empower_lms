<?php

namespace App\Modules\Integrations\Moodle\Services;

use Illuminate\Console\Application;
use Illuminate\Support\ProcessUtils;

/**
 * Starts an Artisan command that goes on after the page has answered. An import can take longer than
 * queue workers allow a job, and is started by hand once or twice, so it gets a process of its own.
 */
class BackgroundProcess
{
    /** @param  list<string>  $arguments */
    public function start(array $arguments): void
    {
        $command = Application::phpBinary().' '.ProcessUtils::escapeArgument(base_path('artisan')).' '.implode(' ', array_map(ProcessUtils::escapeArgument(...), $arguments));

        pclose(PHP_OS_FAMILY === 'Windows'
            ? popen("start \"\" /B {$command} > NUL 2>&1", 'r')
            : popen("nohup {$command} > /dev/null 2>&1 &", 'r'));
    }
}
