<?php

namespace App\Modules\Integrations\Moodle\Data;

use Closure;

/** What an import did, for the person who runs it. */
class ImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $notes = [];

    private string $step = '';

    private float $shownAt = 0;

    /** @param  Closure(string, array<string, int>): void|null  $progress */
    public function __construct(private readonly ?Closure $progress = null) {}

    public function step(string $step): void
    {
        $this->step = $step;
        $this->show();
    }

    public function count(string $what, int $by = 1): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $by;

        if (microtime(true) - $this->shownAt > 2) {
            $this->show();
        }
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }

    private function show(): void
    {
        $this->shownAt = microtime(true);

        if ($this->progress !== null) {
            ($this->progress)($this->step, $this->counts);
        }
    }
}
