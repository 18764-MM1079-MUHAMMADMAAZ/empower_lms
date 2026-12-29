<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Quizzes\Enums\LeaveKind;
use Illuminate\Database\Eloquent\Model;

/** One time that someone left an open quiz. The browser reports it, so it is a hint and not a proof. */
class QuizLeave extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => LeaveKind::class, 'left_at' => 'datetime', 'returned_at' => 'datetime'];
    }
}
