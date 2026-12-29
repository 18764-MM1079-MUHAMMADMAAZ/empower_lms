<?php

namespace App\Modules\Paths\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\Course;
use Database\Factories\LearningPathFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Several courses that people take in a fixed order. Global when it has no owner. */
#[UseFactory(LearningPathFactory::class)]
class LearningPath extends Model
{
    /** @use HasFactory<LearningPathFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'draft'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => CourseStatus::class];
    }

    /**
     * Published paths that this practice can put people on: its own and those of Empower.
     *
     * @param  Builder<LearningPath>  $query
     */
    #[Scope]
    protected function offeredTo(Builder $query, Company $company): void
    {
        $query->where('status', CourseStatus::Published)->where(fn (Builder $owner) => $owner->whereNull('owner_company_id')->orWhere('owner_company_id', $company->id));
    }

    /** @return BelongsToMany<Course, $this> in their order */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'learning_path_courses')->withPivot('position')->orderByPivot('position')->orderBy('courses.id');
    }

    /** @return HasMany<PathMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(PathMember::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'owner_company_id');
    }
}
