<?php

namespace App\Modules\Quizzes\Models;

use Illuminate\Database\Eloquent\Model;

/** One row for the whole LMS, changed on the page Global courses of the platform admins. */
class QuizSetting extends Model
{
    /** After how many times of leaving a quiz is handed in, until someone saves another number. */
    public const int MAX_LEAVES = 5;

    /** What new and imported quizzes start with. */
    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? (new self)->forceFill(['max_leaves' => self::MAX_LEAVES]);
    }
}
