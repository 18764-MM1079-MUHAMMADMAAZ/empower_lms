{{-- Draws the designs of the certificate page. Issued certificates are drawn with it again and again: they must keep their look. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; }
        .background { position: absolute; top: 0; left: 0; width: {{ $page[0] }}mm; height: {{ $page[1] }}mm; }
        .text { position: absolute; line-height: 1.2; }
    </style>
</head>
<body>
    @if ($background !== null)
        <img class="background" src="{{ $background }}" alt="">
    @endif
    @foreach ($elements as $element)
        <div class="text" style="top: {{ $element['y'] }}mm; left: {{ $element['x'] }}mm; width: {{ $element['width'] }}mm; font-family: '{{ $element['family'] }}'; font-size: {{ $element['size'] }}pt; font-weight: {{ $element['bold'] ? 'bold' : 'normal' }}; font-style: {{ $element['italic'] ? 'italic' : 'normal' }}; color: {{ $element['color'] }}; text-align: {{ $element['align'] }}">{!! nl2br(e($element['text'])) !!}</div>
    @endforeach
</body>
</html>
