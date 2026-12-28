<?php

namespace App\Modules\Enrollments\Models;

use App\Modules\Enrollments\Enums\AssignmentSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One action that enrolled people, with what it did. */
class EnrollmentBatch extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['source' => AssignmentSource::class];
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
