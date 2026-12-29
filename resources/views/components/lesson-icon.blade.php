@props(['type'])

@php
    use App\Modules\Courses\Enums\LessonType;

    // Drawn on 24 by 24, only lines, as in nav-icon.
    $path = match ($type) {
        LessonType::Text => 'M4 6h16M4 10h16M4 14h16M4 18h9',
        LessonType::Video => 'M3 5h18v14H3zM10 9l5 3-5 3z',
        LessonType::VideoLink => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM10 9l5 3-5 3z',
        LessonType::Pdf => 'M6 2h9l5 5v15H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM14 2v6h6M9 13h7M9 17h7',
        LessonType::Document => 'M6 2h9l5 5v15H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM14 2v6h6M12 11v7M9 15l3 3 3-3',
        LessonType::Quiz => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.500 9.500a2.500 2.500 0 1 1 3.500 2.300c-.700.300-1 .800-1 1.700M12 16.500h.01',
        LessonType::Scorm => 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9',
        LessonType::Session => 'M3 5h18v16H3zM3 10h18M8 3v4M16 3v4M8 14h3M8 17h6',
    };
@endphp

<svg {{ $attributes->class(['size-[18px] shrink-0']) }} fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}" /></svg>
