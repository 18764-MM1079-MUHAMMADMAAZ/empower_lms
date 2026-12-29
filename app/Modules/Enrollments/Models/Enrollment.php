<?php

namespace App\Modules\Enrollments\Models;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Enrollments\Enums\AssignmentSource;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Learning\Models\LessonProgress;
use App\Support\LocalTime;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** One time that one person takes one course for one company. It is withdrawn, never deleted. */
#[UseFactory(EnrollmentFactory::class)]
class Enrollment extends Model
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'assignment_source' => AssignmentSource::class,
            'enrolled_at' => 'datetime',
            'suspended_at' => 'datetime',
            'completed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'due_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    public function isOverdue(): bool
    {
        return $this->status === EnrollmentStatus::Active && $this->due_on !== null && $this->due_on->toDateString() < LocalTime::today();
    }

    /** It was finished, but too long ago to count. */
    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < LocalTime::today();
    }

    /** @param  Builder<Enrollment>  $query */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->where('enrollments.status', EnrollmentStatus::Active)->where('enrollments.due_on', '<', LocalTime::today());
    }

    /**
     * Only the last time that a person takes a course.
     *
     * @param  Builder<Enrollment>  $query
     */
    #[Scope]
    protected function latestCycle(Builder $query): void
    {
        $query->whereNotExists(fn (QueryBuilder $later) => $later->selectRaw('1')->from('enrollments as later')->whereColumn('later.company_member_id', 'enrollments.company_member_id')
            ->whereColumn('later.course_id', 'enrollments.course_id')->whereColumn('later.cycle', '>', 'enrollments.cycle'));
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<CompanyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CompanyMember::class, 'company_member_id');
    }

    /** @return BelongsTo<CourseAssignmentRule, $this> */
    public function assignmentRule(): BelongsTo
    {
        return $this->belongsTo(CourseAssignmentRule::class);
    }

    /** @return HasOne<Certificate, $this> */
    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class);
    }

    /** @return HasMany<LessonProgress, $this> */
    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
