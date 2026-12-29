<?php

namespace App\Modules\Quizzes\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;

class ExtraAttemptAllowed extends PortalNotification
{
    public function __construct(private readonly int $companyId, private readonly int $enrollmentId, private readonly int $lessonId, private readonly string $quiz)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice('One more attempt', "You can take the quiz {$this->quiz} once more.", Portal::Learner, 'training.lesson', ['enrollment' => $this->enrollmentId, 'lesson' => $this->lessonId], $this->companyId);
    }
}
