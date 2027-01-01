<?php

namespace App\Modules\Courses\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Support\LocalTime;
use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Global when it has no owner. With training records it is archived, never deleted; see DeleteCourse. */
#[UseFactory(CourseFactory::class)]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    /** The private disk for uploads. */
    public const string IMAGE_DISK = 'lessons';

    protected $attributes = ['status' => 'draft', 'is_available_by_default' => true, 'lessons_in_order' => false, 'gives_certificate' => true, 'asks_feedback' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => CourseStatus::class, 'is_available_by_default' => 'boolean', 'lessons_in_order' => 'boolean', 'gives_certificate' => 'boolean', 'asks_feedback' => 'boolean', 'image_edits' => 'array'];
    }

    public function isGlobal(): bool
    {
        return $this->owner_company_id === null;
    }

    /** Null without a picture. Changes with it, so browsers can keep a picture without ever showing an old one. */
    public function imageUrl(): ?string
    {
        return $this->image_path === null ? null : route('course-image', ['course' => $this, 'v' => $this->imageVersion('image_path')]);
    }

    /** @param  'image_path'|'image_original_path'  $column */
    public function imageVersion(string $column): string
    {
        return substr(hash('sha256', (string) $this->getAttribute($column)), 0, 12);
    }

    /** @return array<string, string> the files of the picture, by column */
    public function imagePaths(): array
    {
        return array_filter($this->only(['image_path', 'image_original_path']));
    }

    /** The day by which someone who is enrolled today has to finish. */
    public function dueOn(?int $ruleDays = null): ?string
    {
        $days = $ruleDays ?? $this->due_days;

        return $days === null ? null : LocalTime::now()->addDays($days)->toDateString();
    }

    /**
     * Published courses this company can use today: its own, and the global ones open to it.
     *
     * @param  Builder<Course>  $query
     */
    #[Scope]
    protected function availableTo(Builder $query, Company $company): void
    {
        $today = LocalTime::today();

        $query->where('courses.status', CourseStatus::Published)->where(fn (Builder $either) => $either
            ->where('courses.owner_company_id', $company->id)
            ->orWhere(fn (Builder $global) => $global->whereNull('courses.owner_company_id')->where(fn (Builder $open) => $open
                ->whereHas('companySettings', fn (Builder $setting) => $setting
                    ->where('company_id', $company->id)->where('is_available', true)
                    ->where(fn (Builder $from) => $from->whereNull('available_from')->orWhere('available_from', '<=', $today))
                    ->where(fn (Builder $until) => $until->whereNull('available_until')->orWhere('available_until', '>=', $today)))
                ->orWhere(fn (Builder $default) => $default->where('courses.is_available_by_default', true)
                    ->whereDoesntHave('companySettings', fn (Builder $setting) => $setting->where('company_id', $company->id))))));
    }

    /** @return BelongsTo<Company, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'owner_company_id');
    }

    /** @return BelongsTo<CourseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class, 'category_id');
    }

    /**
     * Courses to finish first. For a learner add availableTo(): a course that their practice can no
     * longer use must not block them for ever.
     *
     * @return BelongsToMany<Course, $this>
     */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'course_prerequisites', 'course_id', 'required_course_id')->withTimestamps();
    }

    /** @return HasMany<CourseSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /** @return HasMany<CompanyCourse, $this> */
    public function companySettings(): HasMany
    {
        return $this->hasMany(CompanyCourse::class);
    }
}
