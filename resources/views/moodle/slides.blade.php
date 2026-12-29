<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; }
        .slide { position: relative; width: {{ $page[0] }}pt; height: {{ $page[1] }}pt; overflow: hidden; }
        .next { page-break-before: always; }
        img { position: absolute; top: 0; left: 0; width: {{ $page[0] }}pt; height: {{ $page[1] }}pt; }
    </style>
</head>
<body>
    @foreach ($pictures as $picture)
        <div @class(['slide', 'next' => ! $loop->first])><img src="{{ $picture['data'] }}" alt=""></div>
    @endforeach
</body>
</html>
