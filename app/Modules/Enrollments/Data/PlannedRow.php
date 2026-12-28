<?php

namespace App\Modules\Enrollments\Data;

use App\Modules\Companies\Models\CompanyMember;
use App\Modules\Companies\Models\Invitation;
use App\Modules\Enrollments\Enums\UploadOutcome;
use App\Modules\Roles\Enums\TrainingRoleKey;

/** One row of an uploaded file and what will happen with it. */
final readonly class PlannedRow
{
    public function __construct(
        public int $line,
        public string $name,
        public string $email,
        public UploadOutcome $outcome,
        public ?TrainingRoleKey $role = null,
        public string $note = '',
        public ?CompanyMember $member = null,
        public ?Invitation $invitation = null,
    ) {}
}
