<?php

namespace App\Modules\Reports\Services;

use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Enums\CompanyStatus;
use App\Modules\Companies\Enums\MembershipStatus;
use App\Modules\Companies\Enums\SuspensionReason;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Departments\Enums\DepartmentStatus;
use App\Modules\Departments\Services\DepartmentTree;
use App\Modules\Departments\Services\PeopleAccess;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Models\CompanyEntitlement;
use App\Modules\Identity\Enums\MarketplacePartner;
use App\Modules\Integrations\Marketplace\Enums\ProvisioningStatus;
use App\Modules\Learning\Data\Progress;
use App\Modules\Reports\Data\ReportFilters;
use App\Modules\Reports\Enums\ReportKind;
use App\Modules\Reports\Enums\TrainingState;
use App\Modules\Roles\Enums\AccessRole;
use App\Modules\Roles\Enums\CompanyPermission;
use App\Modules\Roles\Services\CompanyAccess;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Support\LocalTime;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every report as one query. Each query starts with what the reader may see, and the filters only
 * narrow it. A report never needs more than the rows it shows.
 */
class ReportBuilder
{
    /** The best attempt, or what a SCORM package reported; for training that was finished in Moodle, its final score. */
    private const string SCORE = 'coalesce((select max(a.score_percent) from quiz_attempts as a where a.enrollment_id = e.id), (select max(p.score) from scorm_states as p where p.enrollment_id = e.id), e.imported_score) as score';

    /** Whether the enrollment "e" was begun: a lesson was opened. */
    private const string IS_STARTED = 'exists (select 1 from lesson_progress as g where g.enrollment_id = e.id)';

    public function __construct(
        private readonly ReportAccess $reports,
        private readonly CompanyAccess $access,
        private readonly PeopleAccess $people,
        private readonly DepartmentTree $departments,
    ) {}

    /**
     * Each row has "row_id", which is unique in the report, and the columns of columns().
     *
     * @param  int|null  $companyId  null for all companies; from the open practice, never from the browser
     *
     * @throws AuthorizationException
     */
    public function query(ReportKind $kind, User $reader, ?int $companyId, ReportFilters $filters): Builder
    {
        if (! in_array($kind, $this->reports->kinds($reader, $companyId), true)) {
            throw new AuthorizationException;
        }

        [$query, $date] = match ($kind) {
            ReportKind::People => $this->people(),
            ReportKind::Departments => $this->departments($reader, $companyId),
            ReportKind::Overview => $this->overview(),
            ReportKind::Courses => $this->courseCounts(),
            ReportKind::Enrollments => $this->enrollments('e.enrolled_at'),
            ReportKind::Finished => $this->finished(),
            ReportKind::Unfinished => $this->unfinished(),
            ReportKind::Overdue => $this->overdue(),
            ReportKind::QuizResults => $this->quizResults(),
            ReportKind::Certificates => $this->certificates(),
            ReportKind::Attendance => $this->attendance(),
            ReportKind::Feedback => $this->feedback(),
            ReportKind::Policies => $this->policies(),
            ReportKind::Roles => $this->roles(),
            ReportKind::Suspensions => $this->suspensions(),
            ReportKind::Packages => $this->packages(),
            ReportKind::Companies => $this->companies(),
            ReportKind::FailedSetups => $this->failedSetups(),
            ReportKind::IntegrationErrors => $this->integrationErrors(),
        };

        if ($kind->isAboutPeople()) {
            $query->when($companyId !== null, fn (Builder $q) => $q->where('m.company_id', $companyId)
                ->whereIn('m.id', $this->people->reportable($reader, (int) $companyId)->select('company_members.id')->toBase()))
                // A department of another practice has nobody here.
                ->when($filters->departmentId !== null && $companyId !== null, fn (Builder $q) => $q->whereIn('m.id', DB::table('department_members')->select('company_member_id')
                    ->whereIn('department_id', $this->departments->withBelow((int) $companyId, [$filters->departmentId]))))
                ->when($filters->person !== '', fn (Builder $q) => $q->where(fn (Builder $match) => $match->where('u.name', 'like', $this->term($filters->person))->orWhere('u.email', 'like', $this->term($filters->person))));
        } elseif ($companyId !== null) {
            $query->where('c.id', $companyId);
        }

        return $query
            // In the overview the courses are columns, see courseColumns().
            ->when($kind->isAboutCourses() && $kind !== ReportKind::Overview && $filters->courseId !== null, fn (Builder $q) => $q->where('e.course_id', $filters->courseId))
            ->when($companyId === null && $filters->practice !== '' && ! in_array($kind, [ReportKind::FailedSetups, ReportKind::IntegrationErrors], true), fn (Builder $q) => $q->where('c.name', 'like', $this->term($filters->practice)))
            ->when($date !== null && $filters->from !== null, fn (Builder $q) => $q->where($date, '>=', LocalTime::startOf($filters->from)))
            ->when($date !== null && $filters->until !== null, fn (Builder $q) => $q->where($date, '<', LocalTime::endOf($filters->until)));
    }

    /**
     * One page of a query(). The IDs are looked up first, so that counts and progress are worked out
     * for the rows of this page only, not for every row before sorting.
     *
     * @return LengthAwarePaginator<int, object>
     */
    public function page(Builder $query, int $perPage): LengthAwarePaginator
    {
        $page = $query->cloneWithout(['columns'])->cloneWithoutBindings(['select'])->select($this->idColumn($query).' as row_id')->paginate($perPage);

        return $page->setCollection($query->clone()->whereIn($this->idColumn($query), $page->pluck('row_id'))->get());
    }

    /**
     * The columns a report can be sorted by. Counts and results are left out: they would have to be
     * worked out for every row first.
     *
     * @return array<string, string> database column by its name in columns()
     */
    public function sortable(Builder $query): array
    {
        return collect($query->columns)->filter(fn (mixed $column): bool => is_string($column))
            ->mapWithKeys(fn (string $column): array => [str_contains($column, ' as ') ? Str::after($column, ' as ') : Str::afterLast($column, '.') => Str::before($column, ' as ')])
            ->except('row_id')->all();
    }

    /** @param  string  $column  one of the values of sortable() */
    public function sort(Builder $query, string $column, bool $isDescending): Builder
    {
        return $query->reorder($column, $isDescending ? 'desc' : 'asc')->orderBy($this->idColumn($query));
    }

    /** The column behind "row_id". */
    public function idColumn(Builder $query): string
    {
        return Str::before($query->columns[0], ' as ');
    }

    /**
     * @param  array<int, string>  $courses  for the overview, from courseColumns()
     * @return array<string, array{string, string}> title and type by column; the type is text, number, percent, share, date, day, time, state or an enum
     */
    public function columns(ReportKind $kind, bool $isForAllCompanies, array $courses = []): array
    {
        $person = ['person' => ['Person', 'text'], 'email' => ['Email', 'text']];
        $company = $isForAllCompanies ? ['company' => ['Practice', 'text']] : [];
        $course = ['course' => ['Course', 'text']];

        $columns = match ($kind) {
            ReportKind::People => [...$person, ...$company, 'role' => ['Training role', 'text'], 'status' => ['Status', MembershipStatus::class], 'joined' => ['Joined', 'date'], 'last_sign_in' => ['Last sign-in', 'date'], 'open_courses' => ['Open courses', 'number'], 'finished_courses' => ['Finished courses', 'number']],
            ReportKind::Departments => ['department' => ['Department', 'text'], 'parent' => ['Part of', 'text'], ...$company, 'people' => ['People', 'number'], 'open_courses' => ['Open courses', 'number'], 'finished_courses' => ['Finished courses', 'number'], 'percent' => ['Finished', 'percent']],
            ReportKind::Overview => [...$person, ...$company, 'department' => ['Department', 'text'], 'done' => ['Finished', 'share'], ...collect($courses)->mapWithKeys(fn (string $title, int $id): array => ["course_{$id}" => [$title, 'state']])],
            ReportKind::Courses => [...$course, 'percent' => ['Completion', 'percent'], 'finished' => ['Finished', 'number'], 'started' => ['In progress', 'number'], 'waiting' => ['Not started', 'number'], 'total' => ['Enrolled', 'number']],
            ReportKind::Enrollments => [...$person, ...$company, ...$course, 'source' => ['Enrolled by', AssignmentSource::class], 'enrolled' => ['Enrolled', 'date'], 'due' => ['Due', 'day'], 'finished' => ['Finished', 'date'], 'status' => ['Status', EnrollmentStatus::class]],
            ReportKind::Finished => [...$person, ...$company, ...$course, 'enrolled' => ['Enrolled', 'date'], 'finished' => ['Finished', 'date'], 'score' => ['Quiz score', 'percent'], 'certificate' => ['Certificate', 'text']],
            ReportKind::Unfinished => [...$person, ...$company, ...$course, 'enrolled' => ['Enrolled', 'date'], 'due' => ['Due', 'day'], 'days' => ['Days open', 'number'], 'percent' => ['Progress', 'percent'], 'status' => ['Status', EnrollmentStatus::class]],
            ReportKind::Overdue => [...$person, ...$company, 'department' => ['Department', 'text'], ...$course, 'enrolled' => ['Enrolled', 'date'], 'due' => ['Due', 'day'], 'days' => ['Days late', 'number']],
            ReportKind::QuizResults => [...$person, ...$company, ...$course, 'quiz' => ['Quiz', 'text'], 'attempt' => ['Attempt', 'number'], 'handed_in' => ['Handed in', 'time'], 'score' => ['Score', 'percent'], 'needed' => ['Needed', 'percent'], 'result' => ['Result', 'text'], 'leaves' => ['Times left', 'number'], 'away' => ['Time away', 'text']],
            ReportKind::Certificates => ['number' => ['Number', 'text'], 'person' => ['Name on it', 'text'], 'email' => ['Email', 'text'], ...$company, 'department' => ['Department', 'text'], ...$course, 'status' => ['Course status', EnrollmentStatus::class], 'finished' => ['Finished', 'date'], 'issued' => ['Issued', 'date'], 'expires' => ['Valid until', 'day'], 'score' => ['Quiz score', 'percent']],
            ReportKind::Attendance => [...$person, ...$company, ...$course, 'lesson' => ['Lesson', 'text'], 'held' => ['Held', 'time'], 'place' => ['Place', 'text'], 'trainer' => ['Trainer', 'text'], 'result' => ['Attendance', BookingState::class]],
            ReportKind::Feedback => ['month' => ['Month', 'text'], ...$company, ...$course, 'usefulness' => ['Useful (1 to 5)', 'number'], 'clarity' => ['Easy to understand (1 to 5)', 'number'], 'comment' => ['Comment', 'text']],
            ReportKind::Policies => [...$person, ...$company, 'department' => ['Department', 'text'], 'policy' => ['Policy', 'text'], 'result' => ['Status', 'text'], 'version' => ['Version', 'number'], 'confirmed' => ['Confirmed', 'time']],
            ReportKind::Roles => [...$person, ...$company, 'training_role' => ['Training role', 'text'], 'roles' => ['Roles', 'text'], 'manages' => ['Manages departments', 'text'], 'status' => ['Status', MembershipStatus::class]],
            ReportKind::Suspensions => [...$person, ...$company, 'reason' => ['Reason', SuspensionReason::class], 'started' => ['Since', 'time'], 'started_by' => ['By', 'text'], 'ended' => ['Ended', 'time'], 'ended_by' => ['Ended by', 'text']],
            ReportKind::Packages => [...$company, 'package' => ['Package', 'text'], 'reference' => ['Marketplace ID', 'text'], 'status' => ['Status', EntitlementStatus::class], 'gives_access' => ['Gives access now', 'text'], 'starts' => ['Starts', 'date'], 'ends' => ['Ends', 'date'], 'confirmed' => ['Last confirmed', 'time']],
            ReportKind::Companies => ['company' => ['Practice', 'text'], 'partner' => ['Partner', MarketplacePartner::class], 'practice_id' => ['Practice ID', 'text'], 'state' => ['State', 'text'], 'status' => ['Status', CompanyStatus::class], 'gives_access' => ['Has a package', 'text'], 'people' => ['Active people', 'number'], 'open_courses' => ['Open courses', 'number'], 'finished_courses' => ['Finished courses', 'number'], 'percent' => ['Finished', 'percent']],
            ReportKind::FailedSetups => ['person' => ['Person', 'text'], 'email' => ['Email', 'text'], 'company' => ['Practice', 'text'], 'partner' => ['Partner', MarketplacePartner::class], 'practice_id' => ['Practice ID', 'text'], 'problem' => ['Problem', 'text'], 'tries' => ['Tries', 'number'], 'asked' => ['Asked', 'time']],
            ReportKind::IntegrationErrors => ['happened' => ['Happened', 'time'], 'direction' => ['Direction', 'text'], 'operation' => ['Operation', 'text'], 'problem' => ['Problem', 'text'], 'answer' => ['Answer', 'number'], 'try' => ['Try', 'number'], 'reference' => ['Reference', 'text']],
        };

        // A file with times is read elsewhere too: ET is US Eastern time.
        return array_map(fn (array $column): array => $column[1] === 'time' ? [$column[0].' (ET)', 'time'] : $column, $columns);
    }

    /**
     * @param  array<string, array{string, string}>  $columns
     * @return array<string, string|int|null> the values in words; numbers stay numbers
     */
    public function row(ReportKind $kind, object $row, array $columns): array
    {
        $values = (array) $row;

        if ($kind === ReportKind::Unfinished) {
            $values['percent'] = Progress::of(
                ['required' => (int) $row->required_lessons, 'lessons' => (int) $row->lessons], ['required' => (int) $row->required_done, 'lessons' => (int) $row->lessons_done], isFinished: false,
            )->percent();
        } elseif ($kind === ReportKind::Overview) {
            $states = array_intersect_key($this->states($row), $this->coursesIn($columns));
            $values['done'] = $states === [] ? null : count(array_filter($states, fn (array $state): bool => $state['state'] === TrainingState::Finished)).' of '.count($states);

            foreach ($states as $courseId => ['state' => $state, 'finished' => $finished]) {
                $values["course_{$courseId}"] = trim($state->label().' '.$this->value($finished, 'date'));
            }
        } elseif ($kind === ReportKind::Courses) {
            $values['percent'] = intdiv(100 * (int) $row->finished, (int) $row->total);
        } elseif (isset($columns['percent'])) {
            $total = $row->finished_courses + $row->open_courses;
            $values['percent'] = $total === 0 ? null : intdiv(100 * $row->finished_courses, $total);
        } elseif ($kind === ReportKind::Roles) {
            $values['roles'] = collect(explode(',', $row->roles ?? ''))->filter()->map(fn (string $role): string => AccessRole::tryFrom($role)?->label() ?? $role)->sort()->implode(', ');
        }

        return collect($columns)->map(fn (array $column, string $name): string|int|null => $this->value($values[$name] ?? null, $column[1]))->all();
    }

    /**
     * The courses a reader finds in a report: for the filter, and as columns of the overview.
     *
     * @return Collection<int, string> titles by ID
     */
    public function courses(User $reader, ?int $companyId): Collection
    {
        return Course::query()->when($companyId !== null, fn (EloquentBuilder $course) => $course->whereIn('id', Enrollment::query()->select('course_id')->where('company_id', $companyId)
            ->whereIn('company_member_id', $this->people->reportable($reader, (int) $companyId)->select('company_members.id'))))
            ->orderBy('title')->orderBy('id')->pluck('title', 'id');
    }

    /**
     * Over all practices only the courses of Empower are columns: those of single practices would be empty for everyone else.
     *
     * @return array<int, string> titles by ID; empty for the reports that have no such columns
     */
    public function courseColumns(ReportKind $kind, User $reader, ?int $companyId, ReportFilters $filters): array
    {
        if ($kind !== ReportKind::Overview) {
            return [];
        }

        return $this->courses($reader, $companyId)
            ->when($filters->courseId !== null, fn (Collection $courses) => $courses->only($filters->courseId))
            ->when($companyId === null && $filters->courseId === null, fn (Collection $courses) => $courses
                ->only(Course::query()->whereNull('owner_company_id')->whereIn('id', Enrollment::query()->select('course_id'))->pluck('id')))->all();
    }

    /** @return array<int, array{state: TrainingState, finished: ?string}> of a row of the overview, by course; without an entry the person is not enrolled */
    public function states(object $row): array
    {
        // Someone can take a course again: the latest time comes last and counts.
        return collect(json_decode($row->training ?? '[]'))->sortBy(fn (array $entry): int => $entry[1])
            ->mapWithKeys(fn (array $entry): array => [$entry[0] => ['state' => TrainingState::from($entry[2]), 'finished' => $entry[3]]])->all();
    }

    /**
     * How many enrollments a query() of the report by course has in all.
     *
     * @return array{total: int, finished: int, started: int, waiting: int}
     */
    public function totals(Builder $query): array
    {
        $totals = DB::query()->fromSub($query->clone()->reorder(), 'r')->selectRaw('sum(total) as total, sum(finished) as finished, sum(started) as started, sum(waiting) as waiting')->first();

        return array_map(intval(...), (array) $totals);
    }

    /**
     * @param  array<string, array{string, string}>  $columns
     * @return array<int, true>
     */
    private function coursesIn(array $columns): array
    {
        return collect($columns)->filter(fn (array $column): bool => $column[1] === 'state')->mapWithKeys(fn (array $column, string $name): array => [(int) Str::after($name, '_') => true])->all();
    }

    private function value(mixed $value, string $type): string|int|null
    {
        return match (true) {
            $value === null || $value === '' => null,
            $type === 'number' => (int) $value,
            $type === 'percent' => $value.'%',
            // A day that never was a moment: no time zone may move it.
            $type === 'day' => CarbonImmutable::parse($value)->format('Y-m-d'),
            $type === 'date' => CarbonImmutable::parse($value)->local()->format('Y-m-d'),
            $type === 'time' => CarbonImmutable::parse($value)->local()->format('Y-m-d H:i'),
            is_subclass_of($type, BackedEnum::class) => ($case = $type::tryFrom($value)) !== null && method_exists($case, 'label') ? $case->label() : str($value)->replace('_', ' ')->ucfirst()->toString(),
            default => (string) $value,
        };
    }

    private function term(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }

    private function members(): Builder
    {
        return DB::table('company_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('companies as c', 'c.id', '=', 'm.company_id');
    }

    /** Counts enrollments that belong to the row of the outer query. */
    private function countOf(bool $isFinished, string $column, string $outer): Builder
    {
        return DB::table('enrollments as n')->selectRaw('count(*)')->whereColumn('n.'.$column, $outer)
            ->whereIn('n.status', $isFinished ? [EnrollmentStatus::Completed] : [EnrollmentStatus::Active, EnrollmentStatus::Suspended]);
    }

    /** @return array{Builder, string} */
    private function people(): array
    {
        return [$this->members()->join('training_roles as t', 't.id', '=', 'm.training_role_id')
            ->select(['m.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 't.name as role', 'm.membership_status as status', 'm.joined_at as joined', 'u.last_login_at as last_sign_in'])
            ->selectSub($this->countOf(false, 'company_member_id', 'm.id'), 'open_courses')->selectSub($this->countOf(true, 'company_member_id', 'm.id'), 'finished_courses')
            ->orderBy('u.name')->orderBy('m.id'), 'm.joined_at'];
    }

    /** @return array{Builder, null} */
    private function departments(User $reader, ?int $companyId): array
    {
        $count = fn (array $statuses): Builder => DB::table('enrollments as n')->join('department_members as x', 'x.company_member_id', '=', 'n.company_member_id')
            ->selectRaw('count(*)')->whereColumn('x.department_id', 'd.id')->whereIn('n.status', $statuses);

        return [DB::table('departments as d')->join('companies as c', 'c.id', '=', 'd.company_id')->leftJoin('departments as p', 'p.id', '=', 'd.parent_id')
            ->where('d.status', DepartmentStatus::Active)
            ->when($companyId !== null && ! $this->access->allows($reader, (int) $companyId, CompanyPermission::ViewReports), fn (Builder $q) => $q->whereIn('d.id', $this->people->managedDepartments($reader, (int) $companyId)))
            ->select(['d.id as row_id', 'd.name as department', 'p.name as parent', 'c.name as company'])
            ->selectSub(DB::table('department_members')->selectRaw('count(*)')->whereColumn('department_id', 'd.id'), 'people')
            ->selectSub($count([EnrollmentStatus::Active, EnrollmentStatus::Suspended]), 'open_courses')->selectSub($count([EnrollmentStatus::Completed]), 'finished_courses')
            ->orderBy('d.name')->orderBy('d.id'), null];
    }

    /** The names of the departments of the member in the row of the outer query. */
    private function departmentNames(): Builder
    {
        return DB::table('department_members as x')->join('departments as d', 'd.id', '=', 'x.department_id')->whereColumn('x.company_member_id', 'm.id')
            ->where('d.status', DepartmentStatus::Active)->selectRaw("group_concat(d.name order by d.name separator ', ')");
    }

    /** @return array{Builder, string} */
    private function attendance(): array
    {
        return [DB::table('training_session_bookings as b')->join('training_sessions as s', 's.id', '=', 'b.training_session_id')->join('lessons as l', 'l.id', '=', 's.lesson_id')
            ->join('enrollments as e', 'e.id', '=', 'b.enrollment_id')->join('company_members as m', 'm.id', '=', 'e.company_member_id')->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('companies as c', 'c.id', '=', 'e.company_id')->join('courses as k', 'k.id', '=', 'e.course_id')->whereNull('s.cancelled_at')
            ->select(['b.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 'k.title as course', 'l.title as lesson', 's.starts_at as held', 's.trainer', 'b.state as result'])
            ->selectRaw("coalesce(s.place, 'Online') as place")->orderByDesc('s.starts_at')->orderBy('u.name')->orderBy('b.id'), 's.starts_at'];
    }

    /** @return array{Builder, null} without anything that says who it was; the month is near enough */
    private function feedback(): array
    {
        return [DB::table('course_feedback as f')->join('enrollments as e', 'e.id', '=', 'f.enrollment_id')->join('companies as c', 'c.id', '=', 'f.company_id')->join('courses as k', 'k.id', '=', 'f.course_id')
            ->select(['f.id as row_id', 'c.name as company', 'k.title as course', 'f.usefulness', 'f.clarity', 'f.comment'])->selectRaw("date_format(f.given_on, '%Y-%m') as month")
            ->orderByDesc('f.given_on')->orderBy('k.title')->orderBy('f.id'), null];
    }

    /** @return array{Builder, null} every active person with every policy that is for them */
    private function policies(): array
    {
        $pairs = DB::table('company_members as pm')->join('policies as pp', fn (JoinClause $join) => $join->where('pp.status', CourseStatus::Published)
            ->where(fn (JoinClause $owner) => $owner->whereNull('pp.owner_company_id')->orWhereColumn('pp.owner_company_id', 'pm.company_id')))
            ->where('pm.membership_status', MembershipStatus::Active)->selectRaw("concat(pm.id, '-', pp.id) as id, pm.id as member_id, pp.title, pp.needed_version, (select max(pa.id) from policy_acceptances as pa join policy_versions as pv on pv.id = pa.policy_version_id where pa.company_member_id = pm.id and pv.policy_id = pp.id) as acceptance_id");

        return [$this->members()->joinSub($pairs, 'w', 'w.member_id', '=', 'm.id')->leftJoin('policy_acceptances as a', 'a.id', '=', 'w.acceptance_id')->leftJoin('policy_versions as v', 'v.id', '=', 'a.policy_version_id')
            ->select(['w.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 'w.title as policy', 'v.number as version', 'a.accepted_at as confirmed'])
            ->selectSub($this->departmentNames(), 'department')->selectRaw("case when v.number is null then 'Waiting' when v.number < w.needed_version then 'Must confirm again' else 'Confirmed' end as result")
            ->orderByRaw('coalesce(v.number, 0) >= w.needed_version')->orderBy('u.name')->orderBy('w.title')->orderBy('w.id'), null];
    }

    /** @return array{Builder, null} */
    private function overview(): array
    {
        $training = DB::table('enrollments as e')->whereColumn('e.company_member_id', 'm.id')->where('e.status', '!=', EnrollmentStatus::Withdrawn)
            ->selectRaw("json_arrayagg(json_array(e.course_id, e.cycle, case when e.expires_on < ? then 'expired' when e.status = 'completed' then 'finished' when ".self::IS_STARTED." then 'progress' else 'new' end, e.completed_at))", [LocalTime::today()]);

        return [$this->members()->where('m.membership_status', MembershipStatus::Active)
            ->select(['m.id as row_id', 'u.name as person', 'u.email', 'c.name as company'])
            ->selectSub($this->departmentNames(), 'department')->selectSub($training, 'training')
            ->orderBy('u.name')->orderBy('m.id'), null];
    }

    /** @return array{Builder, string} */
    private function courseCounts(): array
    {
        [$query, $date] = $this->enrollments('e.enrolled_at');

        return [$query->reorder()->where('m.membership_status', MembershipStatus::Active)->where('e.status', '!=', EnrollmentStatus::Withdrawn)
            ->groupBy('k.id', 'k.title')->select(['k.id as row_id', 'k.title as course'])
            ->selectRaw("count(*) as total, sum(e.status = 'completed') as finished, sum(e.status <> 'completed' and ".self::IS_STARTED.") as started, sum(e.status <> 'completed' and not ".self::IS_STARTED.') as waiting')
            ->orderBy('k.title')->orderBy('k.id'), $date];
    }

    /** @return array{Builder, string} */
    private function enrollments(string $date): array
    {
        return [DB::table('enrollments as e')->join('company_members as m', 'm.id', '=', 'e.company_member_id')->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('companies as c', 'c.id', '=', 'e.company_id')->join('courses as k', 'k.id', '=', 'e.course_id')
            ->select(['e.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 'k.title as course', 'e.assignment_source as source', 'e.enrolled_at as enrolled', 'e.completed_at as finished', 'e.due_on as due', 'e.status'])
            ->orderByDesc($date)->orderByDesc('e.id'), $date];
    }

    /** @return array{Builder, string} */
    private function finished(): array
    {
        [$query, $date] = $this->enrollments('e.completed_at');

        return [$query->where('e.status', EnrollmentStatus::Completed)->leftJoin('certificates as z', 'z.enrollment_id', '=', 'e.id')->addSelect('z.number as certificate')
            ->selectRaw(self::SCORE), $date];
    }

    /** @return array{Builder, string} */
    private function unfinished(): array
    {
        [$query, $date] = $this->enrollments('e.enrolled_at');
        $lessons = fn (string $count): Builder => DB::table('lessons as l')->selectRaw($count)->whereColumn('l.course_id', 'e.course_id')->whereNull('l.deleted_at');
        $done = fn (string $count): Builder => $lessons($count)->join('lesson_progress as g', 'g.lesson_id', '=', 'l.id')->whereColumn('g.enrollment_id', 'e.id')->whereNotNull('g.completed_at');

        return [$query->whereIn('e.status', [EnrollmentStatus::Active, EnrollmentStatus::Suspended])->selectRaw('timestampdiff(day, e.enrolled_at, ?) as days', [now()])
            ->selectSub($lessons('sum(l.is_required)'), 'required_lessons')->selectSub($lessons('count(*)'), 'lessons')
            ->selectSub($done('sum(l.is_required)'), 'required_done')->selectSub($done('count(*)'), 'lessons_done'), $date];
    }

    /** @return array{Builder, null} */
    private function overdue(): array
    {
        [$query] = $this->enrollments('e.enrolled_at');

        return [$query->reorder()->where('e.status', EnrollmentStatus::Active)->where('m.membership_status', MembershipStatus::Active)->where('e.due_on', '<', LocalTime::today())
            ->selectSub($this->departmentNames(), 'department')->selectRaw('datediff(?, e.due_on) as days', [LocalTime::today()])
            ->orderBy('e.due_on')->orderBy('e.id'), null];
    }

    /** @return array{Builder, string} */
    private function quizResults(): array
    {
        return [DB::table('quiz_attempts as a')->join('enrollments as e', 'e.id', '=', 'a.enrollment_id')->join('company_members as m', 'm.id', '=', 'e.company_member_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->join('companies as c', 'c.id', '=', 'e.company_id')->join('courses as k', 'k.id', '=', 'e.course_id')
            ->join('quizzes as q', 'q.id', '=', 'a.quiz_id')->join('lessons as l', 'l.id', '=', 'q.lesson_id')->whereNotNull('a.submitted_at')
            ->select(['a.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 'k.title as course', 'l.title as quiz', 'a.number as attempt', 'a.submitted_at as handed_in', 'a.score_percent as score', 'a.pass_percent as needed'])
            ->selectRaw("if(a.passed, 'Passed', 'Not passed') as result")
            // Empty when nobody watched, which is not the same as never.
            ->selectRaw("if(json_extract(a.rules, '$.watch_leaving') = true or json_extract(a.rules, '$.full_screen') = true, (select count(*) from quiz_leaves as v where v.quiz_attempt_id = a.id), null) as leaves")
            ->selectRaw('(select left(sec_to_time(nullif(sum(timestampdiff(second, v.left_at, v.returned_at)), 0)), 8) from quiz_leaves as v where v.quiz_attempt_id = a.id) as away')
            ->orderByDesc('a.submitted_at')->orderByDesc('a.id'), 'a.submitted_at'];
    }

    /** @return array{Builder, string} names as printed on the certificate */
    private function certificates(): array
    {
        return [DB::table((new Certificate)->getTable().' as z')->join('enrollments as e', 'e.id', '=', 'z.enrollment_id')->join('company_members as m', 'm.id', '=', 'e.company_member_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->join('companies as c', 'c.id', '=', 'z.company_id')
            ->select(['z.id as row_id', 'z.number', 'z.learner_name as person', 'u.email', 'z.company_name as company', 'z.course_title as course', 'e.status', 'z.completed_at as finished', 'z.issued_at as issued', 'z.expires_on as expires'])
            ->selectSub($this->departmentNames(), 'department')->selectRaw(self::SCORE)
            ->orderByDesc('z.completed_at')->orderByDesc('z.id'), 'z.completed_at'];
    }

    /** @return array{Builder, null} everyone with more than a learner's rights */
    private function roles(): array
    {
        $roles = fn (): Builder => DB::table('model_has_roles as h')->join('roles as r', 'r.id', '=', 'h.role_id')->whereColumn('h.model_id', 'm.user_id')->whereColumn('h.company_id', 'm.company_id')->where('h.model_type', (new User)->getMorphClass());
        $manages = fn (): Builder => DB::table('department_managers as w')->join('departments as d', 'd.id', '=', 'w.department_id')->whereColumn('w.company_member_id', 'm.id')->where('d.status', DepartmentStatus::Active);

        return [$this->members()->join('training_roles as t', 't.id', '=', 'm.training_role_id')
            ->where(fn (Builder $either) => $either->whereExists($roles()->selectRaw('1'))->orWhereExists($manages()->selectRaw('1')))
            ->select(['m.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 't.name as training_role', 'm.membership_status as status'])
            ->selectSub($roles()->selectRaw('group_concat(r.name)'), 'roles')->selectSub($manages()->selectRaw("group_concat(d.name order by d.name separator ', ')"), 'manages')
            ->orderBy('u.name')->orderBy('m.id'), null];
    }

    /** @return array{Builder, string} */
    private function suspensions(): array
    {
        return [$this->members()->join('membership_suspensions as s', 's.company_member_id', '=', 'm.id')
            ->leftJoin('users as b', 'b.id', '=', 's.started_by')->leftJoin('users as f', 'f.id', '=', 's.ended_by')
            ->select(['s.id as row_id', 'u.name as person', 'u.email', 'c.name as company', 's.reason', 's.started_at as started', 's.ended_at as ended'])
            ->selectRaw("coalesce(b.name, 'System') as started_by, if(s.ended_at is null, null, coalesce(f.name, 'System')) as ended_by")
            ->orderByDesc('s.started_at')->orderByDesc('s.id'), 's.started_at'];
    }

    /** @return array{Builder, string} */
    private function packages(): array
    {
        return [DB::table('company_entitlements as p')->join('companies as c', 'c.id', '=', 'p.company_id')
            ->select(['p.id as row_id', 'c.name as company', 'p.product as package', 'p.external_entitlement_id as reference', 'p.status', 'p.starts_at as starts', 'p.ends_at as ends', 'p.last_synced_at as confirmed'])
            ->selectSub($this->hasAccess(fn (BuilderContract $q) => $q->whereColumn('company_entitlements.id', 'p.id')), 'gives_access')
            ->orderBy('c.name')->orderByDesc('p.starts_at')->orderBy('p.id'), 'p.starts_at'];
    }

    /** @return array{Builder, null} */
    private function companies(): array
    {
        return [DB::table('companies as c')
            ->select(['c.id as row_id', 'c.name as company', 'c.external_practice_id as practice_id', 'c.state_code as state', 'c.status'])
            ->selectRaw('if(c.external_practice_id is null, null, c.partner) as partner')
            ->selectSub($this->hasAccess(fn (BuilderContract $q) => $q->whereColumn('company_entitlements.company_id', 'c.id')), 'gives_access')
            ->selectSub(DB::table('company_members')->selectRaw('count(*)')->whereColumn('company_id', 'c.id')->where('membership_status', MembershipStatus::Active), 'people')
            ->selectSub($this->countOf(false, 'company_id', 'c.id'), 'open_courses')->selectSub($this->countOf(true, 'company_id', 'c.id'), 'finished_courses')
            ->orderBy('c.name')->orderBy('c.id'), null];
    }

    /** "Yes" or "No" by the one rule for access. */
    private function hasAccess(callable $which): Builder
    {
        return CompanyEntitlement::query()->effective()->tap($which)->selectRaw("if(count(*) > 0, 'Yes', 'No')")->toBase();
    }

    /** @return array{Builder, string} */
    private function failedSetups(): array
    {
        return [DB::table('provisioning_requests as p')->where('p.status', ProvisioningStatus::Failed)
            ->select(['p.id as row_id', 'p.partner', 'p.external_practice_id as practice_id', 'p.attempts as tries', 'p.created_at as asked'])
            ->selectRaw("json_unquote(json_extract(p.claims, '$.name')) as person, json_unquote(json_extract(p.claims, '$.email')) as email, json_unquote(json_extract(p.claims, '$.practice.name')) as company, replace(p.last_error, '_', ' ') as problem")
            ->orderByDesc('p.id'), 'p.created_at'];
    }

    /** @return array{Builder, string} */
    private function integrationErrors(): array
    {
        return [DB::table('integration_logs as i')->where(fn (Builder $either) => $either->whereNotNull('i.error_code')->orWhere('i.http_status', '>=', 400))
            ->select(['i.id as row_id', 'i.created_at as happened', 'i.direction', 'i.operation', 'i.http_status as answer', 'i.attempt as try', 'i.correlation_id as reference'])
            ->selectRaw("coalesce(replace(i.error_code, '_', ' '), 'refused') as problem")
            ->orderByDesc('i.id'), 'i.created_at'];
    }
}
