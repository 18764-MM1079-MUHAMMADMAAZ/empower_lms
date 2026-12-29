<?php

namespace App\Modules\TrainingSessions\Models;

use App\Modules\Companies\Models\Company;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One date of a lesson that takes place in a room or online. Without a company it is from Empower, for every practice. */
class TrainingSession extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /**
     * What people of this practice can take part in.
     *
     * @param  Builder<TrainingSession>  $query
     */
    #[Scope]
    protected function openTo(Builder $query, int $companyId): void
    {
        $query->where(fn (Builder $either) => $either->whereNull('training_sessions.company_id')->orWhere('training_sessions.company_id', $companyId));
    }

    /** @param  Builder<TrainingSession>  $query */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->whereNull('training_sessions.cancelled_at')->where('training_sessions.starts_at', '>', now());
    }

    public function hasStarted(): bool
    {
        return $this->starts_at <= now();
    }

    /** In US Eastern time, such as "Tue, Jan 5, 2027, 10:00 AM to 11:30 AM ET". */
    public function when(): string
    {
        return $this->starts_at->local()->format('D, M j, Y, g:i A').' to '.$this->ends_at->local()->format('g:i A').' ET';
    }

    public function location(): string
    {
        return implode(' and ', array_filter([$this->place, $this->join_url === null ? null : 'online']));
    }

    /** @return BelongsTo<Lesson, $this> */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class)->withTrashed();
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<SessionBooking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(SessionBooking::class);
    }
}
