<?php

namespace App\Modules\Enrollments\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** The weekly overview for the admins of a practice. */
class LateTraining extends PortalNotification
{
    /** @param  list<string>  $named  the training that is late for the longest time */
    public function __construct(
        private readonly int $companyId,
        private readonly string $companyName,
        public readonly int $late,
        public readonly array $named,
        public readonly int $ending,
    ) {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        [$route, $parameters] = $this->page();

        return new Notice($this->late > 0 ? 'Late training' : 'Training that ends soon', implode(' ', $this->sentences()), Portal::Practice, $route, $parameters, companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject("Empower LMS: training at {$this->companyName}");

        foreach ([...$this->sentences(), ...$this->named] as $line) {
            $message->line($line);
        }

        if ($this->late > count($this->named)) {
            $message->line('And '.($this->late - count($this->named)).' more.');
        }

        return $message->action($this->late > 0 ? 'See who is late' : 'See the certificates', route(...$this->page()));
    }

    /** @return array{string, array<string, string>} */
    private function page(): array
    {
        return $this->late > 0 ? ['company.enrollments', ['status' => 'overdue']] : ['company.reports', ['report' => 'certificates']];
    }

    /** @return list<string> */
    private function sentences(): array
    {
        return array_values(array_filter([
            $this->late > 0 ? trans_choice('{1} 1 course is late.|[2,*] :count courses are late.', $this->late) : null,
            $this->ending > 0 ? trans_choice('{1} 1 finished course is valid for less than 30 more days.|[2,*] :count finished courses are valid for less than 30 more days.', $this->ending) : null,
        ]));
    }
}
