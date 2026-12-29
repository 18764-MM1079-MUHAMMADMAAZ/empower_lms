<?php

namespace App\Modules\Integrations\Moodle\Models;

use App\Modules\Integrations\Moodle\Enums\MoodleRecordKind;
use Illuminate\Database\Eloquent\Model;

/** Which record of the LMS was made from which record of Moodle. */
class MoodleRecord extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => MoodleRecordKind::class];
    }
}
