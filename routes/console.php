<?php

use App\Modules\Enrollments\Jobs\ApplyAllRules;
use App\Modules\Integrations\Marketplace\Models\IntegrationLog;
use App\Modules\Integrations\Marketplace\Models\WebhookEvent;
use App\Modules\Learning\Jobs\FinishDoneCourses;
use App\Modules\Quizzes\Jobs\CloseOverdueAttempts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ApplyAllRules)->name('apply-assignment-rules')->dailyAt('00:15')->onOneServer();
Schedule::job(new FinishDoneCourses)->name('finish-done-courses')->dailyAt('01:00')->onOneServer();
Schedule::job(new CloseOverdueAttempts)->name('close-overdue-attempts')->everyTenMinutes()->onOneServer();
Schedule::command('model:prune', ['--model' => [IntegrationLog::class, WebhookEvent::class]])->daily()->onOneServer();
