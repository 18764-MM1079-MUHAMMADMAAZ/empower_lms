<?php

namespace App\Modules\Enrollments\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Models\EnrollmentBatch;
use App\Modules\Enrollments\Services\BatchEnroller;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Paths\Models\PathMember;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Support\LocalTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A manager enrolls people in courses. All of it happens or nothing, with one email per person. */
class EnrollMembers
{
    public function __construct(private readonly CompanyAccess $access, private readonly BatchEnroller $enroller, private readonly AuditLogger $audit) {}

    /**
     * @param  list<int>  $memberIds
     * @param  list<int>  $courseIds
     * @param  bool  $repeat  whether people who finished a course take it again, as a new cycle
     * @param  string|null  $dueOn  a day for all of them; null for the days that each course gives
     * @param  list<int>  $pathIds  learning paths; people get their courses and take them in that order
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Company $company, array $memberIds, array $courseIds, bool $repeat, User $by, ?string $dueOn = null, array $pathIds = []): EnrollmentBatch
    {
        return DB::transaction(function () use ($company, $memberIds, $courseIds, $repeat, $by, $dueOn, $pathIds): EnrollmentBatch {
            // One at a time per company, so that nobody is enrolled twice and the permission is current.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);

            if (! $this->access->allows($by, $company->id, CompanyPermission::ManageEnrollments)) {
                throw new AuthorizationException('You cannot enroll people in this practice.');
            }

            if ($dueOn !== null && $dueOn < LocalTime::today()) {
                throw ValidationException::withMessages(['dueOn' => 'Choose today or a later day.']);
            }

            $paths = $this->paths($company, $pathIds);
            [$courses, $members] = [$this->enroller->courses($company, [...$courseIds, ...$this->coursesOf($company, $paths)]), $this->members($company, $memberIds)];
            $batch = $this->enroller->start($company, AssignmentSource::Manual, $by);
            $this->enroller->enroll($batch, $company, $members, $courses, $repeat, $dueOn);

            $joined = $this->join($company, $paths, $members, $by);

            if ($batch->enrolled + $joined === 0) {
                throw ValidationException::withMessages(['people' => 'Everyone you chose already takes these courses or has finished them.']);
            }

            $this->audit->record(AuditAction::MembersEnrolled, $batch, $company->id, $by, after: $batch->only(['enrolled', 'already_enrolled', 'already_finished']));

            return $batch;
        });
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, LearningPath>
     *
     * @throws ValidationException
     */
    private function paths(Company $company, array $ids): Collection
    {
        $paths = LearningPath::query()->offeredTo($company)->with('courses')->whereKey(array_unique($ids))->orderBy('title')->orderBy('id')->get();

        if ($paths->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['paths' => 'Choose learning paths from the list.']);
        }

        return $paths;
    }

    /**
     * Those that the practice can use now.
     *
     * @param  Collection<int, LearningPath>  $paths
     * @return list<int>
     *
     * @throws ValidationException
     */
    private function coursesOf(Company $company, Collection $paths): array
    {
        $available = Course::query()->availableTo($company)->whereKey($paths->flatMap->courses->pluck('id')->unique())->pluck('id');
        $empty = $paths->first(fn (LearningPath $path): bool => $path->courses->whereIn('id', $available)->isEmpty());

        if ($empty !== null) {
            throw ValidationException::withMessages(['paths' => "Your practice can use none of the courses in “{$empty->title}” now."]);
        }

        return $available->all();
    }

    /**
     * @param  Collection<int, LearningPath>  $paths
     * @param  Collection<int, CompanyMember>  $members
     * @return int how many people were new on a path
     */
    private function join(Company $company, Collection $paths, Collection $members, User $by): int
    {
        $all = 0;

        foreach ($paths as $path) {
            $joined = PathMember::query()->insertOrIgnore($members->map(fn (CompanyMember $member): array => [
                'company_id' => $company->id, 'learning_path_id' => $path->id, 'company_member_id' => $member->id, 'added_by' => $by->id, 'added_at' => now(),
            ])->all());
            $all += $joined;

            if ($joined > 0) {
                $this->audit->record(AuditAction::PathJoined, $path, $company->id, $by, after: ['people' => $members->modelKeys()]);
            }
        }

        return $all;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, CompanyMember>
     *
     * @throws ValidationException
     */
    private function members(Company $company, array $ids): Collection
    {
        $members = $company->members()->with('user')->whereKey(array_unique($ids))->orderBy('id')->get();

        if ($members->isEmpty() || $members->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['people' => 'Choose people of this practice.']);
        }

        $suspended = $members->reject->isActive();

        if ($suspended->isNotEmpty()) {
            throw ValidationException::withMessages(['people' => 'Suspended people cannot be enrolled: '.$suspended->map(fn (CompanyMember $member): string => $member->user->name)->join(', ').'.']);
        }

        return $members;
    }
}
