<?php

namespace App\Modules\Courses\Data;

use App\Modules\Courses\Models\CompanyCourse;
use App\Modules\Courses\Models\Course;
use App\Support\LocalTime;

/** A global course as one practice has it. */
final readonly class PracticeCourse
{
    public bool $isAssigned;

    /** @param  CompanyCourse|null  $setting  null when the practice follows the default of the course */
    public function __construct(public Course $course, public ?CompanyCourse $setting, public int $learning, public int $finished)
    {
        $this->isAssigned = $setting === null ? $course->is_available_by_default : $setting->is_available;
    }

    /** Assigned, and today is one of its days. */
    public function isOpen(): bool
    {
        return $this->isAssigned && ($this->setting === null || $this->setting->coversToday());
    }

    /** @return array{string, string} tone and text of the badge */
    public function badge(): array
    {
        return match (true) {
            ! $this->isAssigned => ['neutral', 'Not assigned'],
            $this->isOpen() => ['success', 'Assigned'],
            $this->setting->available_from?->toDateString() > LocalTime::today() => ['info', 'Starts later'],
            default => ['warning', 'Ended'],
        };
    }

    /** Where this comes from, and for how long. */
    public function reason(): string
    {
        [$from, $until] = [$this->setting?->available_from?->format('M j, Y'), $this->setting?->available_until?->format('M j, Y')];

        return match (true) {
            $this->setting === null => $this->isAssigned ? 'Offered to every practice' : 'Only for selected practices',
            ! $this->isAssigned => 'Taken away from this practice',
            $from !== null && $until !== null => "{$from} to {$until}",
            $from !== null => "From {$from}",
            $until !== null => "Until {$until}",
            default => 'For this practice, no end',
        };
    }
}
