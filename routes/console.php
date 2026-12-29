<?php

use App\Modules\Enrollments\Jobs\ApplyAllRules;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Integrations\Marketplace\Services\MarketplaceClient;
use App\Modules\Integrations\Marketplace\Services\SystemStatus;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use App\Modules\Integrations\Moodle\Services\ExportReader;
use App\Modules\Learning\Jobs\FinishDoneCourses;
use App\Modules\Notifications\Models\StoredNotification;
use App\Modules\Quizzes\Jobs\CloseOverdueAttempts;
use App\Modules\Reports\Models\ReportExport;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shows platform admins that the scheduler is alive.
Schedule::call(fn () => Cache::put(SystemStatus::SCHEDULER, now()->getTimestamp(), now()->addWeek()))->name('scheduler-seen')->everyMinute();
// Just after midnight where days begin, so that a rule counts from its first day.
Schedule::job(new ApplyAllRules)->name('apply-assignment-rules')->dailyAt('00:15')->timezone(config('app.local_timezone'))->onOneServer();
Schedule::job(new FinishDoneCourses)->name('finish-done-courses')->dailyAt('01:00')->timezone(config('app.local_timezone'))->onOneServer();
Schedule::job(new CloseOverdueAttempts)->name('close-overdue-attempts')->everyTenMinutes()->onOneServer();
// The second time only when the first was broken off by a fault that may have passed.
foreach (['03:30' => '', '04:30' => ' --if-broken-off'] as $time => $option) {
    Schedule::command('lms:reconcile-marketplace-access'.$option)->dailyAt($time)->timezone(config('marketplace.reconcile.timezone'))
        ->when(fn (): bool => app(MarketplaceClient::class)->isConfigured())->withoutOverlapping(60)->onOneServer();
}

Schedule::command('model:prune', ['--model' => [IntegrationLog::class, WebhookEvent::class, ReportExport::class, StoredNotification::class, MoodleExportFile::class]])->daily()->onOneServer();
Schedule::call(fn () => app(ExportReader::class)->sweep())->name('sweep-moodle-work')->daily();
