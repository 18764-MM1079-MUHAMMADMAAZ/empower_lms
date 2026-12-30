@props(['quiz', 'left' => null])

{{-- What someone should know before a quiz begins: the numbers, how it works, and what happens when they leave. $left: attempts left, null without a limit. --}}
@php
    $questions = $quiz->questions_per_attempt === null ? $quiz->questions_count : min($quiz->questions_per_attempt, $quiz->questions_count);

    $facts = [
        [Str::plural('Question', $questions), $questions],
        ['Time', $quiz->time_limit_minutes === null ? 'No limit' : $quiz->time_limit_minutes.' min'],
        ['Needed to pass', $quiz->pass_percent.'%'],
        $left === null ? ['Attempts', 'No limit'] : ['Attempts left', $left],
    ];

    // Icon, title, text. The icons are drawn on 24 by 24, only lines, as in nav-icon.
    $rules = array_filter([
        ['M4 6h.01M4 12h.01M4 18h.01M9 6h11M9 12h11M9 18h11', 'One question at a time', $quiz->no_going_back ? 'You cannot go back to an earlier question.' : 'You can skip a question and answer it before you hand in.'],
        $quiz->time_limit_minutes === null ? null : ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2', 'The timer does not pause', 'It keeps running if you leave the page. When the time is up, your answers are handed in.'],
        ['M4 20V10M10 20V4M16 20v-7M22 20H2', 'Your result comes at the end', 'You see your score as soon as you hand in.'],
        ['M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4', 'The questions are protected', 'Questions and answers cannot be copied or printed.'],
        $quiz->full_screen ? ['M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5', 'Full screen', 'The quiz opens in full screen, if your device can do that. Closing or minimizing it counts as leaving.'] : null,
        $quiz->one_device ? ['M3 4h18v12H3zM8 20h8M12 16v4', 'One device', 'You can take the quiz on only one device at a time.'] : null,
        $quiz->retry_wait_hours === null || $left === 1 ? null : ['M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5', 'If you do not pass', 'You can try again after '.trans_choice('{1} 1 hour|[2,*] :count hours', $quiz->retry_wait_hours).'.'],
    ]);
@endphp

<div {{ $attributes->class(['flex flex-col gap-6']) }}>
    <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-empower-border bg-empower-border sm:grid-cols-4">
        @foreach ($facts as [$label, $value])
            <div class="flex flex-col-reverse justify-end gap-1 bg-white px-4 py-3.5">
                <dt class="text-xs text-empower-subtle">{{ $label }}</dt>
                <dd class="text-xl leading-tight font-semibold text-navy">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <section class="flex flex-col gap-4">
        <h2 class="text-base font-semibold text-navy">Before you start</h2>
        <ul class="grid gap-x-8 gap-y-5 md:grid-cols-2">
            @foreach ($rules as [$icon, $title, $text])
                <li class="flex items-start gap-3 text-sm">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-info-soft text-navy"><svg class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}" /></svg></span>
                    <span class="min-w-0"><span class="block font-medium text-navy">{{ $title }}</span><span class="block text-empower-subtle">{{ $text }}</span></span>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($quiz->watch_leaving)
        <x-ui.alert tone="warning" title="Stay on this page until you hand in">
            Opening another tab, window or app counts as leaving the quiz. Your practice can see how often you leave and for how long.
            @if ($quiz->max_leaves !== null) <strong class="font-semibold">If you leave {{ trans_choice('{1} once|{2} twice|[3,*] :count times', $quiz->max_leaves) }}, the quiz is handed in as it is.</strong>@endif
        </x-ui.alert>
    @endif
</div>
