<?php

namespace App\Modules\Enrollments\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One per person and action, with all of the new courses in it. */
class EnrolledInCourses extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $courses  titles */
    public function __construct(private readonly string $companyName, public readonly array $courses)
    {
        $this->onQueue('mail');
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(count($this->courses) === 1 ? 'Empower LMS: you have a new course' : 'Empower LMS: you have '.count($this->courses).' new courses')
            ->line("{$this->companyName} enrolled you in:");

        foreach ($this->courses as $course) {
            $message->line($course);
        }

        return $message->action('Open my training', route('dashboard'));
    }
}
