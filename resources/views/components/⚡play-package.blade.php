<?php

use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Courses\Enums\LessonType;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Learning\Services\OpenCourse;
use App\Modules\Scorm\Actions\SaveState;
use App\Modules\Scorm\Models\ScormState;
use App\Modules\Scorm\Services\ContentHost;
use App\Modules\Scorm\Services\PackageLink;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/** Plays a SCORM package for a learner, or for an admin who only looks at it when no enrollment is given. */
new class extends Component
{
    #[Locked]
    public ?int $enrollmentId = null;

    #[Locked]
    public int $lessonId;

    /** The package that this page shows. It may be replaced meanwhile. */
    #[Locked]
    public string $checksum = '';

    /** @param  array<string, mixed>  $state  from the package; SaveState checks it */
    #[Renderless]
    public function save(array $state, SaveState $save): void
    {
        if ($this->enrollmentId === null) {
            return;
        }

        if ($save->handle(auth()->user(), app(CompanyContext::class)->current() ?? abort(403), $this->enrollmentId, $this->lessonId, $this->checksum, $state)) {
            $this->dispatch('package-finished');
        }
    }

    public function render(ContentHost $host, PackageLink $links, CourseAccess $access, OpenCourse $learning, CourseEntry $entry): View
    {
        $lesson = Lesson::query()->with(['course', 'package'])->where('type', LessonType::Scorm)->findOrFail($this->lessonId);
        [$user, $company] = [auth()->user(), app(CompanyContext::class)->current()];

        if ($this->enrollmentId === null) {
            abort_unless($access->canPreview($user, $lesson->course, $company), 404);
        } else {
            abort_if($company === null, 403);
            $entry->enrollments($user, $company)->where('course_id', $lesson->course_id)->findOrFail($this->enrollmentId);
            abort_unless($learning->mayOpen($user, $company, $lesson), 404);
        }

        $package = $lesson->package;
        $this->checksum = $package->checksum;
        $state = $this->enrollmentId === null ? null : ScormState::query()->where('enrollment_id', $this->enrollmentId)->where('lesson_id', $lesson->id)->where('package_checksum', $package->checksum)->first();

        return $this->view([
            'title' => $lesson->title,
            'origin' => $host->origin(),
            'url' => $host->isSetUp() ? $links->to($package, request()->getSchemeAndHttpHost()) : null,
            'start' => [
                'learner' => $this->enrollmentId === null ? 'preview' : "learner-{$this->enrollmentId}", 'name' => $user->name, 'isResumed' => $state !== null,
                'completion' => $state->completion ?? 'incomplete', 'success' => $state->success ?? 'unknown', 'score' => $state?->score, 'location' => (string) $state?->location, 'suspendData' => (string) $state?->suspend_data,
                'seconds' => $state->seconds ?? 0, 'launchData' => (string) $package->launch_data, 'passingScore' => $package->passing_score,
            ],
        ]);
    }
};
?>

<div class="flex flex-col gap-3">
    @error('lesson')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
    @if ($url === null)
        <x-ui.alert tone="warning" title="This lesson cannot be played right now">Please tell your practice or Empower.</x-ui.alert>
    @else
        <div wire:ignore x-data="packagePlayer({{ Js::from($origin) }}, {{ Js::from($start) }})" class="flex flex-col gap-3">
            {{-- It may run and remember things on its own address, but not lead this page elsewhere. --}}
            <iframe x-ref="frame" data-src="{{ $url }}" title="{{ $title }}" sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-modals allow-downloads" allow="fullscreen; autoplay" allowfullscreen class="h-[75vh] min-h-96 w-full rounded-lg border border-empower-border bg-white"></iframe>
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <p class="text-xs text-empower-subtle">{{ $enrollmentId === null ? 'In a preview nothing is saved.' : 'Your progress is saved while you work. The lesson is finished once you have reached its end.' }}</p>
                <x-ui.button variant="secondary" is-small x-on:click="enlarge()">Full screen</x-ui.button>
            </div>
        </div>
    @endif
</div>
