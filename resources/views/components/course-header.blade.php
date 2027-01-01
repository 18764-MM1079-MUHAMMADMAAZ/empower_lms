@props(['course', 'backUrl', 'backLabel', 'facts' => []])

{{-- The top of a page about one course: picture, name, facts in a few words, and in the slot what to do next. --}}
<div {{ $attributes->class(['flex flex-col items-start gap-3'])->merge(['data-tour' => 'header']) }}>
    <x-ui.back-link :href="$backUrl">{{ $backLabel }}</x-ui.back-link>

    <section class="grid w-full items-center gap-x-8 gap-y-5 rounded-xl border border-empower-border bg-white p-5 md:grid-cols-[18rem_minmax(0,1fr)] xl:grid-cols-[21rem_minmax(0,1fr)]">
        <x-course-picture :$course class="w-full" />
        <div class="flex min-w-0 flex-col gap-5">
            <div class="flex flex-col gap-2">
                <h1 class="text-2xl leading-tight font-semibold tracking-tight break-words text-navy">{{ $course->title }}</h1>
                @if ($course->description !== null)<p class="max-w-prose text-sm leading-relaxed text-empower-subtle">{{ $course->description }}</p>@endif
                @if ($facts !== [])
                    <ul class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                        @foreach ($facts as $fact)<li>{{ $fact }}</li>@endforeach
                    </ul>
                @endif
            </div>
            @if ($slot->hasActualContent()){{ $slot }}@endif
        </div>
    </section>
</div>
