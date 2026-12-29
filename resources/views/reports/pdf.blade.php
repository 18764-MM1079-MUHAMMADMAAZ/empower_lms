<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 36pt 30pt; }
        body { font-family: 'DejaVu Sans'; font-size: 7.5pt; color: #1f2937; }
        h1 { font-size: 15pt; color: #0d3a61; margin: 0 0 2pt; }
        p { margin: 0 0 10pt; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th { text-align: left; background: #f4f7fa; color: #0d3a61; padding: 4pt; border-top: 1.5pt solid #0d3a61; }
        td { padding: 4pt; border-bottom: 0.5pt solid #d5dfe9; vertical-align: top; word-wrap: break-word; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p>{{ $practice }}, {{ now()->local()->format('M j, Y H:i T') }}, {{ count($rows) }} {{ count($rows) === 1 ? 'row' : 'rows' }}</p>
    <table>
        <thead><tr>@foreach ($titles as $index => $name)<th style="width: {{ $widths[$index] }}%">{{ $name }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $row)<tr>@foreach ($row as $value)<td>{{ $value ?? '–' }}</td>@endforeach</tr>@endforeach
        </tbody>
    </table>
</body>
</html>
