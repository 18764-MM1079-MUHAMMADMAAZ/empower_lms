@props(['course'])

{{-- The picture of a course, or a quiet place for it. The title stands beside it, so screen readers skip it. --}}
<span {{ $attributes->class(['block aspect-video shrink-0 overflow-hidden rounded-lg bg-info-soft']) }}>
    @if ($course->image_path !== null)
        <img src="{{ $course->imageUrl() }}" alt="" width="1280" height="720" loading="lazy" class="size-full object-cover">
    @else
        <span class="flex size-full items-center justify-center text-navy/35"><svg class="h-2/5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v14M12 6c-2-1.500-5-2-9-2v14c4 0 7 .5 9 2 2-1.500 5-2 9-2V4c-4 0-7 .5-9 2z" /></svg></span>
    @endif
</span>
