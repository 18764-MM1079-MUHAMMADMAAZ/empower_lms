<?php

namespace App\Modules\Learning\Data;

/** How far someone is with a course. Only what is needed to finish counts. */
final readonly class Progress
{
    public function __construct(public int $done, public int $total, private bool $isFinished = false) {}

    /**
     * @param  array{required: int, lessons: int}  $course  how many the course has
     * @param  array{required: int, lessons: int}  $done
     */
    public static function of(array $course, array $done, bool $isFinished): self
    {
        // In a course with only optional lessons, all of them count.
        $kind = $course['required'] > 0 ? 'required' : 'lessons';

        return new self($done[$kind], $course[$kind], $isFinished);
    }

    public function isComplete(): bool
    {
        return $this->total > 0 && $this->done >= $this->total;
    }

    /** Rounded down, so 100 always means everything. A finished course stays at 100 when it gets new lessons. */
    public function percent(): int
    {
        return match (true) {
            $this->isFinished => 100,
            $this->total === 0 => 0,
            default => min(100, intdiv(100 * $this->done, $this->total)),
        };
    }
}
