<?php

namespace App\Modules\Courses\Models;

use App\Modules\Companies\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What applies to one practice for one global course, instead of the course's own default. */
class CompanyCourse extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_available' => 'boolean', 'available_from' => 'date', 'available_until' => 'date'];
    }

    /** Both days count. */
    public function coversToday(): bool
    {
        return ($this->available_from === null || $this->available_from->lte(today())) && ($this->available_until === null || $this->available_until->gte(today()));
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
