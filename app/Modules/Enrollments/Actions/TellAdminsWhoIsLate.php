<?php

namespace App\Modules\Enrollments\Actions;

use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Models\Company;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Notifications\LateTraining;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;

/** Once a week: the late training of the practice, and certificates that end soon and are not repeated by themselves. */
class TellAdminsWhoIsLate
{
    private const int NAMED = 10;

    private const int DAYS_AHEAD = 30;

    public function __construct(private readonly CompanyAccess $access) {}

    public function handle(Company $company): void
    {
        $of = fn (): Builder => Enrollment::query()->where('enrollments.company_id', $company->id)->whereRelation('member', 'membership_status', MembershipStatus::Active);
        $late = $of()->overdue();
        $ending = $of()->latestCycle()->whereBetween('expires_on', [LocalTime::today(), LocalTime::now()->addDays(self::DAYS_AHEAD)->toDateString()])
            ->whereRelation('course', 'renew_days', null)->count();
        $count = $late->count();

        if ($count + $ending === 0) {
            return;
        }

        $named = $late->with(['member.user', 'course'])->orderBy('due_on')->orderBy('id')->limit(self::NAMED)->get()
            ->map(fn (Enrollment $enrollment): string => "{$enrollment->member->user->name}: {$enrollment->course->title}, due {$enrollment->due_on->format('M j, Y')}")->all();

        Notification::send($this->access->membersWith($company->id, CompanyPermission::ViewReports), new LateTraining($company->id, $company->name, $count, $named, $ending));
    }
}
