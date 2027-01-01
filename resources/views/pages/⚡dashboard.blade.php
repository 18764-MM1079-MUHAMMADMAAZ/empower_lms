<?php

use App\Modules\Banners\Models\Banner;
use App\Modules\Companies\Services\CompanyContext;
use App\Modules\Enrollments\Enums\EnrollmentStatus;
use App\Modules\Enrollments\Models\Enrollment;
use App\Modules\Enrollments\Services\CourseEntry;
use App\Modules\Entitlements\Services\AccessDecision;
use App\Modules\Learning\Data\Progress;
use App\Modules\Learning\Services\CourseProgress;
use App\Modules\Paths\Models\LearningPath;
use App\Modules\Paths\Services\PathOrder;
use App\Modules\Policies\Services\PolicyRecords;
use App\Modules\TrainingSessions\Enums\BookingState;
use App\Modules\TrainingSessions\Models\SessionBooking;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('My training')] class extends Component
{
    public function render(CompanyContext $context, AccessDecision $decision, CourseEntry $entry, CourseProgress $progress, PathOrder $order, PolicyRecords $policies): View
    {
        $company = $context->current() ?? abort(403);
        $user = auth()->user();
        $enrollments = $entry->enrollments($user, $company)->with('course')->where('status', '!=', EnrollmentStatus::Withdrawn)
            ->orderByDesc('cycle')->get()
            // Only the latest time someone takes a course.
            ->unique('course_id')->sortBy('course.title')->values();
        $closed = $entry->closed($user, $company, $enrollments);
        // The courses of a path stand together in their order, not in the lists below.
        $paths = $order->of($user, $company)->map(fn (LearningPath $path): array => ['path' => $path, 'steps' => $path->courses->map(fn ($course) => $enrollments->firstWhere('course_id', $course->id))->filter()->values()])
            ->filter(fn (array $entry): bool => $entry['steps']->isNotEmpty())
            ->map(fn (array $entry): array => [...$entry, 'progress' => new Progress($entry['steps']->whereNotNull('completed_at')->count(), $entry['steps']->count())])
            ->sortBy(fn (array $entry): bool => $entry['progress']->isComplete())->values();
        [$toDo, $finished] = $enrollments->whereNotIn('course_id', $paths->flatMap(fn (array $entry) => $entry['steps']->pluck('course_id')))->partition(fn (Enrollment $enrollment): bool => $enrollment->status->isOpen());

        return $this->view([
            'company' => $company,
            'banners' => Banner::query()->shown()->inOrder()->get(),
            'policies' => $policies->waiting($company->members()->where('user_id', $user->id)->firstOrFail(), $company)->count(),
            'bookings' => SessionBooking::query()->with('session.lesson')->where('state', BookingState::Booked)->whereIn('enrollment_id', $enrollments->modelKeys())
                ->whereHas('session', fn (Builder $session) => $session->whereNull('cancelled_at')->where('ends_at', '>', now()))->get()->sortBy('session.starts_at')->values(),
            'access' => $decision->for($user, $company),
            // What can be opened now comes first, and of that what is due first.
            'groups' => array_filter([
                'To do' => $toDo->sortBy(fn (Enrollment $enrollment): array => [isset($closed[$enrollment->id]), $enrollment->due_on?->toDateString() ?? '9999'])->values(),
                'Finished' => $finished->sortByDesc('completed_at')->values(),
            ], fn ($group) => $group->isNotEmpty()),
            'paths' => $paths,
            'closed' => $closed,
            'progress' => $progress->for($enrollments),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-ui.page-header title="My training" :description="$company->name" />

    <x-learner-banners :$banners />

    @if ($policies > 0)
        <x-ui.alert tone="info" :title="trans_choice('{1} Please read a policy|[2,*] Please read :count policies', $policies)">
            <div class="flex flex-wrap items-center justify-between gap-3"><span>{{ $company->name }} asks you to read and confirm {{ $policies === 1 ? 'it' : 'them' }}.</span><x-ui.button is-small variant="secondary" :href="route('policies')" wire:navigate>Open the policies</x-ui.button></div>
        </x-ui.alert>
    @endif

    @if ($bookings->isNotEmpty() && $access->isAllowed())
        <x-ui.alert tone="info" :title="$bookings->count() === 1 ? 'Your next session' : 'Your next sessions'">
            <ul class="flex flex-col gap-1">
                @foreach ($bookings as $booking)
                    <li wire:key="booking-{{ $booking->id }}"><a href="{{ route('training.lesson', [$booking->enrollment_id, $booking->session->lesson_id]) }}" wire:navigate class="font-medium text-accent-dark hover:underline">{{ $booking->session->lesson->title }}</a>: {{ $booking->session->when() }}, {{ $booking->session->location() }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    @unless ($access->isAllowed())
        <x-ui.alert tone="warning" title="Training is not available right now">{{ $access->message() }}</x-ui.alert>
    @endunless

    @foreach ($paths as $entry)
        <x-learner-path :path="$entry['path']" :steps="$entry['steps']" :progress="$entry['progress']" :$closed wire:key="path-{{ $entry['path']->id }}" />
    @endforeach

    @forelse ($groups as $title => $enrollments)
        <section data-tour="courses" class="flex flex-col gap-3">
            <h2 class="text-base font-semibold text-navy">{{ $title }} <span class="text-sm font-normal text-empower-subtle">({{ $enrollments->count() }})</span></h2>
            @php($hasPictures = $enrollments->contains(fn ($enrollment): bool => $enrollment->course->image_path !== null))
            <ul class="divide-y divide-empower-border border-t-2 border-b border-t-navy border-b-empower-border">
                @foreach ($enrollments as $enrollment)
                    <li wire:key="enrollment-{{ $enrollment->id }}" @class(['grid items-center gap-x-6 gap-y-3 px-3 py-4', $hasPictures ? 'sm:grid-cols-[8rem_minmax(0,1fr)_7rem] lg:grid-cols-[8rem_minmax(0,1fr)_11rem_7rem]' : 'sm:grid-cols-[minmax(0,1fr)_11rem_7rem]'])>
                        @if ($hasPictures)<x-course-picture :course="$enrollment->course" @class(['w-full max-w-64 sm:max-w-none sm:self-start', 'max-sm:hidden' => $enrollment->course->image_path === null]) />@endif
                        <div class="flex min-w-0 flex-col gap-1">
                            <h3 class="font-medium break-words text-navy">{{ $enrollment->course->title }}</h3>
                            <p class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-empower-subtle"><x-ui.badge :tone="$enrollment->status->tone()">{{ $enrollment->status->label() }}</x-ui.badge>@if ($enrollment->isOverdue())<x-ui.badge tone="danger">Late</x-ui.badge>@elseif ($enrollment->isExpired())<x-ui.badge tone="danger">No longer valid</x-ui.badge>@endif {{ $enrollment->completed_at === null ? 'Since '.$enrollment->enrolled_at->local()->format('M j, Y') : 'Finished on '.$enrollment->completed_at->local()->format('M j, Y') }}@if ($enrollment->status->isOpen() && $enrollment->due_on !== null)<span class="font-medium text-empower-text">Due {{ $enrollment->due_on->format('M j, Y') }}</span>@elseif ($enrollment->expires_on !== null)<span>Valid until {{ $enrollment->expires_on->format('M j, Y') }}</span>@endif</p>
                            @if (isset($closed[$enrollment->id]) && $access->isAllowed())<p class="text-sm">{{ $closed[$enrollment->id] }}</p>@endif
                        </div>
                        <div @class(['sm:max-lg:order-last sm:max-lg:col-span-2 sm:max-lg:col-start-2' => $hasPictures, 'max-lg:hidden' => $hasPictures && ! $enrollment->status->isOpen()])>@if ($enrollment->status->isOpen())<x-ui.progress :progress="$progress[$enrollment->id]" :label="'Progress of '.$enrollment->course->title" />@endif</div>
                        <div class="sm:text-right">@if (! isset($closed[$enrollment->id]))<x-ui.button :variant="$enrollment->status->isOpen() ? 'primary' : 'secondary'" :href="route('training', $enrollment)" wire:navigate>Open<span class="sr-only"> {{ $enrollment->course->title }}</span></x-ui.button>@endif</div>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        @if ($access->isAllowed() && $paths->isEmpty())
            <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
        @endif
    @endforelse
</div>
