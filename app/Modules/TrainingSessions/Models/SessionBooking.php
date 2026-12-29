<?php

namespace App\Modules\TrainingSessions\Models;

use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\TrainingSessions\Enums\BookingState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The place of one person in a session, and afterwards whether they came. */
class SessionBooking extends Model
{
    protected $table = 'training_session_bookings';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['state' => BookingState::class, 'booked_at' => 'datetime', 'marked_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** @return BelongsTo<TrainingSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    /** @return BelongsTo<Enrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
