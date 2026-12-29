<?php

namespace App\Modules\Enrollments\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Training that is due soon or late, one per person and day. */
class TrainingReminder extends PortalNotification
{
    /** @param  non-empty-list<array{course: string, due: string, isLate: bool}>  $courses  the earliest first */
    public function __construct(private readonly int $companyId, private readonly string $companyName, public readonly array $courses)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice($this->title(), Str::limit(implode('; ', $this->lines()), 300), Portal::Learner, 'dashboard', companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Empower LMS: '.Str::lcfirst($this->title()))->line("{$this->companyName} asks you to finish:");

        foreach ($this->lines() as $line) {
            $message->line($line);
        }

        return $message->action('Open my training', route('dashboard'));
    }

    private function title(): string
    {
        return in_array(true, array_column($this->courses, 'isLate'), true) ? 'Your training is late' : 'Your training is due soon';
    }

    /** @return list<string> */
    private function lines(): array
    {
        return array_map(fn (array $entry): string => $entry['course'].($entry['isLate'] ? ', was due on ' : ', due on ').Carbon::parse($entry['due'])->format('F j, Y'), $this->courses);
    }
}
