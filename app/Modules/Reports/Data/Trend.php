<?php

namespace App\Modules\Reports\Data;

/** How often something happened in each step of a period, and in the whole period before it. */
final readonly class Trend
{
    /** @param  list<int>  $values */
    public function __construct(public string $name, public array $values, public int $before) {}

    public function total(): int
    {
        return array_sum($this->values);
    }

    /** In percent, or null when there was nothing to compare with. */
    public function change(): ?int
    {
        return $this->before === 0 ? null : (int) round(100 * ($this->total() - $this->before) / $this->before);
    }
}
