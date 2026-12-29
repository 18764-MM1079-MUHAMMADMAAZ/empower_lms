<?php

namespace App\Modules\Feedback\Models;

use Illuminate\Database\Eloquent\Model;

/** What someone thought of a course they finished. It is always shown without their name. */
class CourseFeedback extends Model
{
    public $timestamps = false;

    protected $table = 'course_feedback';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['given_on' => 'date'];
    }
}
