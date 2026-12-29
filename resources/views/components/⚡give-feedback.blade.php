<?php

use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Feedback\Actions\GiveFeedback;
use App\Support\TrimsInput;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Asks the learner what they thought of a course, once, after they have finished it. */
new class extends Component
{
    use TrimsInput;

    #[Locked]
    public int $enrollmentId;

    public string $usefulness = '';

    public string $clarity = '';

    public string $comment = '';

    #[Locked]
    public bool $isGiven = false;

    public function send(GiveFeedback $give): void
    {
        $this->trimInput('usefulness', 'clarity', 'comment');
        $this->validate(['usefulness' => ['required', 'integer', 'between:1,5'], 'clarity' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']], ['usefulness.*' => 'Choose a number from 1 to 5.', 'clarity.*' => 'Choose a number from 1 to 5.']);
        $give->handle(auth()->user(), $this->company(), $this->enrollmentId, (int) $this->usefulness, (int) $this->clarity, $this->comment);
        $this->isGiven = true;
    }

    private function company(): Company
    {
        return app(CompanyContext::class)->current() ?? abort(403);
    }

    public function render(CourseEntry $entry, GiveFeedback $give): View
    {
        return $this->view(['isAsked' => $give->isAsked($entry->enrollments(auth()->user(), $this->company())->with('course')->findOrFail($this->enrollmentId))]);
    }
};
?>

<div @class(['hidden' => ! $isAsked && ! $isGiven])>
    @if ($isGiven)
        <div role="status"><x-ui.alert tone="success" title="Thank you">Your feedback helps to make this course better.</x-ui.alert></div>
    @elseif ($isAsked)
        <x-ui.card title="How was this course?">
            <form wire:submit="send" class="flex flex-col gap-5">
                @error('lesson')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                <div class="grid gap-x-10 gap-y-5 md:grid-cols-2">
                    <x-rating name="usefulness" label="Was it useful for your work?" lowest="Not at all" highest="Very useful" />
                    <x-rating name="clarity" label="Was it easy to understand?" lowest="Hard" highest="Very easy" />
                </div>
                <x-ui.field name="comment" label="What would make it better?" hint="Optional. Please do not write about patients."><x-ui.textarea name="comment" rows="3" maxlength="1000" wire:model="comment" /></x-ui.field>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <x-ui.button type="submit">Send feedback</x-ui.button>
                    <p class="min-w-0 flex-1 basis-64 text-xs text-empower-subtle">Your practice and Empower see the answers without your name. In a small team someone may still guess who wrote them.</p>
                </div>
            </form>
        </x-ui.card>
    @endif
</div>
