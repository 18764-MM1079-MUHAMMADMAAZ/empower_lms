<?php

namespace App\Modules\Companies\Notifications;

use App\Modules\Companies\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Encrypted in the queue, because the token is stored nowhere else in readable form. */
class InvitationToJoin extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $courses  titles */
    public function __construct(private readonly string $companyName, private readonly string $token, private readonly string $expiresOn, public readonly array $courses = [])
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
            ->subject($this->companyName.' invites you to Empower LMS')
            ->line($this->companyName.' has added you to its training on Empower LMS.');

        if ($this->courses !== []) {
            $message->line('Your courses:');

            foreach ($this->courses as $course) {
                $message->line($course);
            }
        }

        return $message
            ->line('Open your invitation and sign in with your Empower Marketplace account.')
            ->action('Open invitation', $this->url())
            ->line('The link is for you only and works until '.$this->expiresOn.'. If you did not expect this email, you can ignore it.');
    }

    public function url(): string
    {
        return route('invitation', $this->token);
    }

    public static function for(Invitation $invitation, string $token): self
    {
        return new self($invitation->company->name, $token, $invitation->expires_at->local()->format('F j, Y'), $invitation->courses()->availableTo($invitation->company)->pluck('title')->all());
    }
}
