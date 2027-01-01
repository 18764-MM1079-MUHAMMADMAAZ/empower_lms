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
    <x-learner-banners :$banners />

    <x-ui.page-header title="My training" :description="$company->name" />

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
            <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
                @foreach ($enrollments as $enrollment)
                    <x-course-card :$enrollment :progress="$progress[$enrollment->id] ?? null" :reason="$closed[$enrollment->id] ?? null" :is-allowed="$access->isAllowed()" wire:key="enrollment-{{ $enrollment->id }}" />
                @endforeach
            </ul>
        </section>
    @empty
        @if ($access->isAllowed() && $paths->isEmpty())
            <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned to you.</x-ui.empty-state>
        @endif
    @endforelse
</div>
