@props(['title' => null])

{{-- Pages without an LMS session: the start page, onboarding and messages. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if (config('app.debug')) data-debug @endif>
<head>
    @include('layouts.head', ['title' => $title])
</head>
<body class="min-h-screen bg-page font-sans text-empower-text antialiased">
    <main class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center gap-6 px-4 py-12">
        <img src="{{ asset('images/logo.webp') }}" alt="Empower" class="h-10 w-auto self-start">
        {{ $slot }}
        <p class="text-xs text-empower-subtle">
            @unless (request()->routeIs('certificate.verify'))<a href="{{ route('certificate.verify') }}" class="font-medium text-accent-dark hover:underline">Check a certificate</a>@else<a href="{{ route('home') }}" class="font-medium text-accent-dark hover:underline">Start page</a>@endunless
        </p>
    </main>

    <x-ask-dialog />
    <x-request-problem />
    @livewireScripts
</body>
</html>
