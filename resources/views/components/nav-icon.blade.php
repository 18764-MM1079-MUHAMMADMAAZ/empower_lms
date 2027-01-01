@props(['route'])

@php
    // Drawn on 24 by 24, only lines.
    $path = [
        'dashboard' => 'M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z',
        'certificates' => 'M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM8.5 14 7 22l5-3 5 3-1.5-8',
        'badges' => 'M7 4h10v6a5 5 0 0 1-10 0zM7 6H3v1a4 4 0 0 0 4 4M17 6h4v1a4 4 0 0 1-4 4M12 15v5M8 21h8',
        'levels' => 'M12 2.500l2.900 6 6.600.9-4.800 4.600 1.200 6.500-5.900-3.200-5.900 3.200 1.200-6.500L2.500 9.400l6.600-.9z',
        'history' => 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2',
        'access' => 'M15 14a6 6 0 1 0-5.7-4.2L3 16v5h5v-3h3l1.6-4.5M16.5 7.5h.01',
        'overview' => 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
        'reports' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
        'companies' => 'M4 21V4a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v17M15 9h4a1 1 0 0 1 1 1v11M2 21h20M8 7h3M8 11h3M8 15h3',
        'people' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M16 3.3a4 4 0 0 1 0 7.4M22 21v-2a5 5 0 0 0-3.5-4.8',
        'groups' => 'M12 3 2 8l10 5 10-5zM2 13l10 5 10-5',
        'invitations' => 'M3 5h18v14H3zM3 7l9 6 9-6',
        'approvals' => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10zM8.5 12l2.5 2.5 4.5-5',
        'enrollments' => 'M8 4H5a1 1 0 0 0-1 1v15a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-3M8 2h8v4H8zM8 14l3 3 5-6',
        'courses' => 'M2 9l10-5 10 5-10 5zM6 11.5V17c3 2.5 9 2.5 12 0v-5.500M22 9v6',
        'logo' => 'M3 21h18M5 21V7l7-4 7 4v14M9.500 21v-5h5v5M9 10h.01M15 10h.01M12 10h.01',
        'policies' => 'M14 3H6v18h12V7zM14 3v4h4M9 14l2 2 4-4',
        'sessions' => 'M3 5h18v16H3zM3 10h18M8 3v4M16 3v4M8 14h3M8 17h6',
        'paths' => 'M6 21a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM18 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM9 18h7a3.500 3.500 0 0 0 0-7H8a3.500 3.500 0 0 1 0-7h7',
        'rules' => 'M4 6h10M18 6h2M4 12h2M10 12h10M4 18h8M16 18h4M16 4v4M8 10v4M14 16v4',
        'categories' => 'M3 3h9l9 9-9 9-9-9zM7.500 7.500h.01',
        'banners' => 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15.500 9h.01',
        'roles' => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10zM12 11.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5zM8 16.500a4 4 0 0 1 8 0',
        'sub-admins' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-2a5 5 0 0 1 5-5h3M17 12l5 2v3c0 3-5 5-5 5s-5-2-5-5v-3z',
        'permissions' => 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4M12 15v2',
        'setups' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M19 8v6M16 11h6',
        'events' => 'M13 2 4 14h7l-1 8 9-12h-7z',
        'reconciliation' => 'M4 8h15M15 4l4 4-4 4M20 16H5M9 12l-4 4 4 4',
        'audit' => 'M6 2h9l5 5v15H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM14 2v6h6M9 13h7M9 17h7',
        'import' => 'M12 3v12M7 10l5 5 5-5M4 17v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3',
        'system' => 'M2 12h4l3 8 6-16 3 8h4',
    ][Str::afterLast($route, '.')] ?? 'M12 12h.01';
@endphp

<svg {{ $attributes->class(['size-[18px] shrink-0']) }} fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}" /></svg>
