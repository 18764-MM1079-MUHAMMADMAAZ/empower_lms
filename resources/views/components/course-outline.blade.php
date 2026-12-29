@props(['sections', 'showAnswers' => false])

@if ($sections->every(fn ($section) => $section->lessons->isEmpty()))
    <x-ui.empty-state title="No lessons yet">This course has no content.</x-ui.empty-state>
@else
    @foreach ($sections->filter(fn ($section) => $section->lessons->isNotEmpty()) as $section)
        <section class="flex flex-col gap-4">
            <h2 class="text-base font-semibold text-navy">{{ $section->title }}</h2>
            @foreach ($section->lessons as $lesson)
                <x-ui.card :title="$lesson->title">
                    @unless ($lesson->is_required)
                        <x-slot:actions><x-ui.badge>Optional</x-ui.badge></x-slot:actions>
                    @endunless
                    <x-lesson-content :$lesson :$showAnswers />
                </x-ui.card>
            @endforeach
        </section>
    @endforeach
@endif
