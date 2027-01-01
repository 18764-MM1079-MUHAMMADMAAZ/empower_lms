@props(['course'])

{{-- The picture of a course. Without one, a drawing that fits its title; the same course always looks the same. The title stands beside it, so screen readers skip it. --}}
@php
    $topics = [
        'hipaa|privacy|phi\b|confidential' => 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4M12 15v2.500',
        'cyber|security|phishing|password' => 'M12 3l8 3v6c0 5-3.500 8-8 9-4.500-1-8-4-8-9V6zM8.500 12l2.500 2.500 4.500-5',
        'harass|discriminat|violence|respect|diversity|conduct' => 'M9 11a3.500 3.500 0 1 0 0-7 3.500 3.500 0 0 0 0 7zM2.500 20a6.500 6.500 0 0 1 13 0M16 4.300a3.500 3.500 0 0 1 0 6.400M18 14.200a6.500 6.500 0 0 1 3.500 5.800',
        'complian|ethic|fraud|waste|abuse|legal|law' => 'M12 4v16M8 20h8M5 7h14M5 7l-3 7a3.200 3.200 0 0 0 6 0zM19 7l-3 7a3.200 3.200 0 0 0 6 0z',
        'fire|emergency|evacuation' => 'M12 3c1 4 6 6 6 11a6 6 0 0 1-12 0c0-2 1-3.500 2-4.500 0 2 1 3 2 3 1.500-2 .5-6 2-9.500z',
        'osha|blood|infection|pathogen|safety|hazard|health|clinical' => 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6z',
        'billing|coding|revenue|claim|payment' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
    ];
    $title = (string) $course->title;
    $drawing = collect($topics)->first(fn (string $path, string $words): bool => preg_match("/{$words}/i", $title) === 1, 'M12 6v14M12 6c-2-1.500-5-2-9-2v14c4 0 7 .5 9 2 2-1.500 5-2 9-2V4c-4 0-7 .5-9 2z');
    $background = ['from-navy-dark to-navy', 'from-navy to-accent-dark', 'from-accent-dark to-navy-dark'][crc32($title) % 3];
@endphp

<span {{ $attributes->class(['block aspect-video shrink-0 overflow-hidden rounded-lg bg-info-soft']) }}>
    @if ($course->image_path !== null)
        <img src="{{ $course->imageUrl() }}" alt="" width="1280" height="720" loading="lazy" class="size-full object-cover">
    @else
        <svg data-drawing viewBox="0 0 160 90" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="size-full bg-linear-to-br text-white {{ $background }}">
            <g stroke-width=".75" opacity=".18"><circle cx="80" cy="45" r="34" /><circle cx="80" cy="45" r="52" /><circle cx="80" cy="45" r="72" /></g>
            <g fill="currentColor" stroke="none" opacity=".45"><circle cx="46" cy="45" r="1.600" /><circle cx="117" cy="8.500" r="1.600" /><circle cx="132" cy="45" r="1.600" /><circle cx="55" cy="91" r="1.600" /></g>
            <path d="{{ $drawing }}" stroke-width="1.500" transform="translate(59 24) scale(1.750)" />
        </svg>
    @endif
</span>
