<?php

namespace App\Modules\Integrations\Moodle\Data;

/** What an import did, for the person who runs it. */
class ImportReport
{
    /** @var array<string, int> */
    public array $counts = [];

    /** @var list<string> */
    public array $notes = [];

    public function count(string $what, int $by = 1): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $by;
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }
}
