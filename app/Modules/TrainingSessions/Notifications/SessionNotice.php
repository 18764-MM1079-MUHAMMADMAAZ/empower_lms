<?php

namespace App\Modules\TrainingSessions\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use App\Modules\TrainingSessions\Enums\SessionNews;
use App\Modules\TrainingSessions\Models\SessionBooking;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/** Keeps the words as they were when it was sent. The address to join is only on the page. */
class SessionNotice extends PortalNotification
{
    private function __construct(public readonly SessionNews $news, private readonly int $companyId, private readonly int $enrollmentId, private readonly int $lessonId, private readonly string $lesson, private readonly string $when, private readonly string $location)
    {
        $this->afterCommit();
    }

    /** @param  SessionBooking  $booking  with its session, the lesson and the enrollment */
    public static function about(SessionNews $news, SessionBooking $booking): self
    {
        return new self($news, $booking->enrollment->company_id, $booking->enrollment_id, $booking->session->lesson_id, $booking->session->lesson->title, $booking->session->when(), $booking->session->location());
    }

    public function notice(): Notice
    {
        return new Notice($this->news->title(), "{$this->lesson}: {$this->when}, {$this->location}.", Portal::Learner, 'training.lesson', ['enrollment' => $this->enrollmentId, 'lesson' => $this->lessonId], $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Empower LMS: '.Str::lcfirst($this->news->title()))->line($this->news->title().'.')->line($this->lesson)->line($this->when)->line('Where: '.$this->location);

        if ($this->news === SessionNews::Cancelled) {
            $message->line('Please choose another date in the LMS.');
        }

        return $message->action('Open the lesson', route('training.lesson', [$this->enrollmentId, $this->lessonId]));
    }
}
