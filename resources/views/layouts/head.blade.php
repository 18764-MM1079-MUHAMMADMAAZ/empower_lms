<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>
<link rel="icon" type="image/x-icon" href="{{ asset('images/favicon.ico') }}">
@fonts
@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
