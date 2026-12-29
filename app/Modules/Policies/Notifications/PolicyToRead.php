<?php

namespace App\Modules\Policies\Notifications;

use App\Modules\Companies\Enums\Portal;
use App\Modules\Notifications\Data\Notice;
use App\Modules\Notifications\PortalNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class PolicyToRead extends PortalNotification
{
    /** @param  non-empty-list<string>  $titles */
    public function __construct(private readonly int $companyId, private readonly string $companyName, public readonly array $titles)
    {
        $this->afterCommit();
    }

    public function notice(): Notice
    {
        return new Notice($this->title(), Str::limit(implode('; ', $this->titles), 300), Portal::Learner, 'policies', companyId: $this->companyId);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Empower LMS: '.Str::lcfirst($this->title()))->line("{$this->companyName} asks you to read and confirm:");

        foreach ($this->titles as $title) {
            $message->line($title);
        }

        return $message->action('Open the policies', route('policies'));
    }

    private function title(): string
    {
        return count($this->titles) === 1 ? 'Please read a policy' : 'Please read '.count($this->titles).' policies';
    }
}
