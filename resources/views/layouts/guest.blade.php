@props(['title' => null])

{{-- Pages without an LMS session: the start page, onboarding and messages. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.head', ['title' => $title])
</head>
<body class="min-h-screen bg-page font-sans text-empower-text antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-lg flex-col justify-center gap-8 px-4 py-12">
        <img src="{{ asset('images/logo.webp') }}" alt="Empower" class="h-12 w-auto self-center">
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
