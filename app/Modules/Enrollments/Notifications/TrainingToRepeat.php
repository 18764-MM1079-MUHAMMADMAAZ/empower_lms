<?php

namespace App\Modules\Enrollments\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Someone was enrolled again because a finished course ends. */
class TrainingToRepeat extends PortalNotification
{
    /** @param  non-empty-list<array{course: string, due: string}>  $courses */
    public function __construct(private readonly int $companyId, private readonly string $companyName, public readonly array $courses)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice('Time to repeat your training', Str::limit(implode('; ', $this->lines()), 300), Portal::Learner, 'dashboard', companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Empower LMS: time to repeat your training')->line("Training that you finished for {$this->companyName} has to be repeated. Please take again:");

        foreach ($this->lines() as $line) {
            $message->line($line);
        }

        return $message->line('Your earlier certificates stay in your training history.')->action('Open my training', route('dashboard'));
    }

    /** @return list<string> */
    private function lines(): array
    {
        return array_map(fn (array $entry): string => $entry['course'].', due on '.Carbon::parse($entry['due'])->format('F j, Y'), $this->courses);
    }
}
