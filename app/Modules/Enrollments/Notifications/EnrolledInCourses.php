<?php

namespace App\Modules\Enrollments\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** One per person and action, with all of the new courses in it. */
class EnrolledInCourses extends PortalNotification
{
    /**
     * @param  list<string>  $courses  titles
     * @param  array<string, string>  $due  days by title, for courses with a due date
     */
    public function __construct(private readonly int $companyId, private readonly string $companyName, public readonly array $courses, public readonly array $due = [])
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice(count($this->courses) === 1 ? 'New course' : count($this->courses).' new courses', Str::limit("{$this->companyName} enrolled you in: ".implode(', ', $this->courses), 300), Portal::Learner, 'dashboard', companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(count($this->courses) === 1 ? 'Empower LMS: you have a new course' : 'Empower LMS: you have '.count($this->courses).' new courses')
            ->line("{$this->companyName} enrolled you in:");

        foreach ($this->courses as $course) {
            $message->line($course.(isset($this->due[$course]) ? ', due on '.Carbon::parse($this->due[$course])->format('F j, Y') : ''));
        }

        return $message->action('Open my training', route('dashboard'));
    }
}
