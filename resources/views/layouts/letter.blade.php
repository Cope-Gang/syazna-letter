<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    @php
        $letterStrings = [
            'Hide sidebar' => __('Hide sidebar'),
            'Show sidebar' => __('Show sidebar'),
            'Show filters' => __('Show filters'),
            'Hide filters' => __('Hide filters'),
            'Show password' => __('Show password'),
            'Hide password' => __('Hide password'),
            'Show' => __('Show'),
            'Hide' => __('Hide'),
            'Fields must be an array.' => __('Fields must be an array.'),
            'Request field keys must be unique.' => __('Request field keys must be unique.'),
            'Could not read the saved request fields. Add them again before saving.' => __('Could not read the saved request fields. Add them again before saving.'),
            'Select an image to resize' => __('Select an image to resize'),
            'image · text formatting is preserved' => __('image · text formatting is preserved'),
            'images · text formatting is preserved' => __('images · text formatting is preserved'),
            'Letter preview, page :page' => __('Letter preview, page :page'),
            ':count A4 page' => __(':count A4 page'),
            ':count A4 pages' => __(':count A4 pages'),
            'Request field' => __('Request field'),
            'Preview value for :field' => __('Preview value for :field'),
            'Insert field…' => __('Insert field…'),
            'Field label' => __('Field label'),
            'Placeholder key' => __('Placeholder key'),
            'Employee number' => __('Employee number'),
            'Job title' => __('Job title'),
            'Department' => __('Department'),
            'Probation end date' => __('Probation end date'),
            'Join date' => __('Join date'),
            'Gender' => __('Gender'),
            'Marital status' => __('Marital status'),
            'Home address' => __('Home address'),
            'Last working date' => __('Last working date'),
            'Phone number' => __('Phone number'),
            'Identification number' => __('Identification number'),
            'Tel' => __('Telephone'),
            'Choose a member data field' => __('Choose a member data field'),
            'Unable to load recipient details. Please try again.' => __('Unable to load recipient details. Please try again.'),
            'Start with a lowercase letter; use lowercase letters, numbers, and underscores.' => __('Start with a lowercase letter; use lowercase letters, numbers, and underscores.'),
            'Input type' => __('Input type'),
            'Required' => __('Required'),
            'Remove' => __('Remove'),
            'Remove :field' => __('Remove :field'),
            'request field' => __('request field'),
            'New field' => __('New field'),
            'Add and select a request field before inserting a placeholder.' => __('Add and select a request field before inserting a placeholder.'),
            'Choose a PNG or JPEG image up to 5 MB.' => __('Choose a PNG or JPEG image up to 5 MB.'),
            'Template content must not exceed 7 MB in total.' => __('Template content must not exceed 7 MB in total.'),
            'Each section can contain up to two images.' => __('Each section can contain up to two images.'),
            'This image could not be read. Choose a valid PNG or JPEG file.' => __('This image could not be read. Choose a valid PNG or JPEG file.'),
            'Images must be no larger than 2400 × 2400 pixels.' => __('Images must be no larger than 2400 × 2400 pixels.'),
            'This is not a valid image file.' => __('This is not a valid image file.'),
            'The image could not be read.' => __('The image could not be read.'),
            'A numbered list could not be created at the current selection.' => __('A numbered list could not be created at the current selection.'),
            'No previous numbered list was found; the current list number was kept.' => __('No previous numbered list was found; the current list number was kept.'),
        ];
    @endphp
    <script>
        window.letterStrings = @json($letterStrings);
    </script>
    <script>
        (() => {
            try {
                const savedTheme = localStorage.getItem('syazna-letter.theme');
                const theme = ['light', 'dark', 'system'].includes(savedTheme) ? savedTheme : 'system';
                const dark = theme === 'dark'
                    || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            } catch (error) {
                console.error('Unable to read the saved theme preference.', error);
            }
        })();
    </script>
    <title>@yield('title', __('Workspace')) · {{ config('app.name', 'Syazna Letter') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="dashboard-page">
    @php
        $identity = $identity ?? request()->attributes->get('letter.identity');
        $userName = $identity['user']['name'];
        $userInitial = mb_strtoupper(mb_substr($userName, 0, 1));
        $membershipRole = $identity['membership']['role'] ?? null;
        $isGlobalAdministrator = app(\App\Support\LetterPermissions::class)->isGlobalAdministrator($identity);
        $userRole = $membershipRole
            ? __(str($membershipRole)->replace('_', ' ')->title()->toString())
            : ($identity['user']['is_internal']
                ? __('Internal operator')
                : ($identity['user']['is_super_admin'] ? __('Super administrator') : __('Member')));
        $navigationGroups = [
            [
                'label' => __('MAIN'),
                'items' => [
                    ['label' => __('Dashboard'), 'route' => 'home', 'match' => 'home', 'icon' => 'grid'],
                    ['label' => __('Templates'), 'route' => 'templates.index', 'match' => 'templates.*', 'icon' => 'document'],
                    ['label' => __('Create a letter'), 'route' => 'letter-requests.index', 'match' => 'letter-requests.*', 'icon' => 'document'],
                    ['label' => __('Generated letters'), 'route' => 'generated-letters.index', 'match' => 'generated-letters.*', 'icon' => 'document'],
                ],
            ],
            [
                'label' => __('ADMINISTRATION'),
                'items' => [
                    ['label' => __('Members'), 'route' => 'admin.members', 'match' => 'admin.members', 'icon' => 'users', 'permission' => 'letter.members.view'],
                    ['label' => __('Departments'), 'route' => 'admin.departments.index', 'match' => 'admin.departments.*', 'icon' => 'building', 'permission' => 'letter.departments.manage'],
                    ['label' => __('Roles & permissions'), 'route' => 'admin.access', 'match' => 'admin.access', 'icon' => 'shield', 'permission' => 'letter.access.manage'],
                    ['label' => __('Activity log'), 'route' => 'admin.activity', 'match' => 'admin.activity', 'icon' => 'activity', 'permission' => 'letter.activity.view'],
                ],
            ],
            [
                'label' => __('SYAZNA'),
                'items' => [
                    ['label' => __('Super admin dashboard'), 'route' => 'syazna.super-admin.dashboard', 'match' => 'syazna.super-admin.dashboard', 'icon' => 'grid', 'permission' => 'letter.super-admin'],
                    ['label' => __('Organizations'), 'route' => 'syazna.organizations.index', 'match' => 'syazna.organizations.*', 'icon' => 'building', 'permission' => 'letter.organization.settings.manage'],
                    ['label' => __('Maintenance'), 'route' => 'maintenance.index', 'match' => 'maintenance.*', 'icon' => 'settings', 'permission' => 'letter.system.maintenance'],
                    ['label' => __('Help & support'), 'route' => 'help', 'match' => 'help', 'icon' => 'help'],
                ],
            ],
        ];
        $activeNavigationItem = collect($navigationGroups)
            ->flatMap(fn ($group) => $group['items'])
            ->first(fn ($item) => request()->routeIs($item['match']))
            ?? (request()->routeIs('account') ? ['label' => __('My account')] : null);
    @endphp

    <div class="dashboard-layout">
        <aside class="dashboard-sidebar" id="dashboard-sidebar">
            <div class="sidebar-brand-block">
                <a class="brand-lockup dashboard-brand" href="{{ route('home') }}" aria-label="{{ __('Syazna Letter dashboard') }}">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none">
                            <path d="M9 6.5h9l5 5V25H9V6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            <path d="M18 7v5h5M12.5 16h7M12.5 20h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="brand-name">syazna<span>letter</span></span>
                </a>

                @if ($isGlobalAdministrator)
                    <x-organization-switcher
                        :organizations="$identity['organizations']"
                        :current-organization="$identity['organization']"
                        variant="sidebar"
                    />
                @else
                    <div class="sidebar-workspace organization-badge">
                        <span class="workspace-icon" aria-hidden="true">S</span>
                        <span>
                            <strong>{{ $identity['organization']['name'] }}</strong>
                            <small>{{ __('Organization workspace') }}</small>
                        </span>
                    </div>
                @endif
            </div>

            <button class="sidebar-collapse-toggle" type="button" data-sidebar-toggle aria-controls="dashboard-sidebar" aria-expanded="true">
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <rect x="2.5" y="3" width="15" height="14" rx="2" stroke="currentColor" stroke-width="1.4"/>
                    <path d="M7 3.5v13M11.5 8l-2 2 2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span data-sidebar-toggle-label>{{ __('Hide sidebar') }}</span>
            </button>

            <nav class="dashboard-nav" aria-label="{{ __('Main navigation') }}">
                @foreach ($navigationGroups as $group)
                    @php
                        $visibleItems = array_filter($group['items'], fn ($item) => ! isset($item['permission']) || auth()->user()->can($item['permission']));
                    @endphp
                    @if (count($visibleItems) > 0)
                        <div class="nav-group">
                            <p class="sidebar-label">{{ $group['label'] }}</p>
                            @foreach ($visibleItems as $item)
                                <a
                                    class="nav-item {{ request()->routeIs($item['match']) ? 'is-current' : '' }}"
                                    href="{{ route($item['route']) }}"
                                    @if (request()->routeIs($item['match'])) aria-current="page" @endif
                                >
                                    <span class="nav-icon" aria-hidden="true">
                                        @switch($item['icon'])
                                            @case('grid') <svg viewBox="0 0 24 24" fill="none"><path d="M4 13h7V4H4v9Zm0 7h7v-4H4v4Zm11 0h5V11h-5v9Zm0-16v4h5V4h-5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg> @break
                                            @case('document') <svg viewBox="0 0 24 24" fill="none"><path d="M7 3.75h7.5L19 8.3v11.95H7a2 2 0 0 1-2-2V5.75a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 4v5h5M9 13h6m-6 3.5h6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg> @break
                                            @case('check') <svg viewBox="0 0 24 24" fill="none"><path d="m8 12 2.5 2.5L16 9m5 3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg> @break
                                            @case('users') <svg viewBox="0 0 24 24" fill="none"><path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20m15-8a3 3 0 1 0-1.2-5.75M21 20v-1.5a4 4 0 0 0-2.8-3.82M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg> @break
                                            @case('shield') <svg viewBox="0 0 24 24" fill="none"><path d="M12 3 20 6v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg> @break
                                            @case('activity') <svg viewBox="0 0 24 24" fill="none"><path d="M4 12h3l2.2-6 4.1 12 2.2-6H20" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg> @break
                                            @case('settings') <svg viewBox="0 0 24 24" fill="none"><path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z" stroke="currentColor" stroke-width="1.6"/><path d="m19.4 15 .1.1a1.8 1.8 0 1 1-2.5 2.5l-.1-.1a1.8 1.8 0 0 0-3 .9v.2a1.8 1.8 0 1 1-3.6 0v-.2a1.8 1.8 0 0 0-3-.9l-.1.1a1.8 1.8 0 1 1-2.5-2.5l.1-.1a1.8 1.8 0 0 0-.9-3h-.2a1.8 1.8 0 1 1 0-3.6h.2a1.8 1.8 0 0 0 .9-3l-.1-.1a1.8 1.8 0 1 1 2.5-2.5l.1.1a1.8 1.8 0 0 0 3-.9v-.2a1.8 1.8 0 1 1 3.6 0v.2a1.8 1.8 0 0 0 3 .9l.1-.1a1.8 1.8 0 1 1 2.5 2.5l-.1.1a1.8 1.8 0 0 0 .9 3h.2a1.8 1.8 0 1 1 0 3.6h-.2a1.8 1.8 0 0 0-.9 3Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg> @break
                                            @case('building') <svg viewBox="0 0 24 24" fill="none"><path d="M4 20V5l8-2 8 2v15M2 20h20M8 8h1m6 0h1M8 12h1m6 0h1m-6 8v-4h4v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg> @break
                                            @case('user') <svg viewBox="0 0 24 24" fill="none"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7 8a7 7 0 0 0-14 0" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg> @break
                                            @default <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M9.5 9a2.5 2.5 0 1 1 4.2 1.8c-1.1 1-1.7 1.5-1.7 2.7M12 17v.01" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                                        @endswitch
                                    </span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </nav>

            <div class="sidebar-settings" data-sidebar-settings>
                <div class="sidebar-settings-menu" id="sidebar-settings-menu" hidden>
                    <div class="sidebar-settings-user">
                        <strong>{{ $userName }}</strong>
                        <small>{{ auth()->user()->email }}</small>
                        <span>{{ $userRole }}</span>
                    </div>
                    <a
                        class="sidebar-settings-link {{ request()->routeIs('account') ? 'is-current' : '' }}"
                        href="{{ route('account') }}"
                        @if (request()->routeIs('account')) aria-current="page" @endif
                    >{{ __('My account') }}</a>

                    <div class="sidebar-settings-row">
                        <span>{{ __('Language') }}</span>
                        <div class="sidebar-settings-segmented" aria-label="{{ __('Language') }}">
                            @foreach (['ms' => 'BM', 'en' => 'EN'] as $locale => $label)
                                <form method="post" action="{{ route('locale.switch') }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $locale }}">
                                    <button
                                        class="{{ app()->getLocale() === $locale ? 'is-selected' : '' }}"
                                        type="submit"
                                        aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}"
                                        title="{{ $locale === 'ms' ? __('Bahasa Melayu') : __('English') }}"
                                    >{{ $label }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>

                    <div class="sidebar-settings-theme">
                        <span>{{ __('Theme') }}</span>
                        <div class="sidebar-settings-theme-options" role="group" aria-label="{{ __('Theme') }}">
                            @foreach (['light' => __('Light'), 'dark' => __('Dark'), 'system' => __('System')] as $themeValue => $themeLabel)
                                <button
                                    type="button"
                                    data-theme-choice="{{ $themeValue }}"
                                    aria-pressed="false"
                                >{{ $themeLabel }}</button>
                            @endforeach
                        </div>
                    </div>

                    <form class="sidebar-settings-logout" method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">{{ __('Sign out') }}</button>
                    </form>
                </div>
                <button
                    class="sidebar-profile"
                    type="button"
                    data-sidebar-settings-trigger
                    aria-expanded="false"
                    aria-controls="sidebar-settings-menu"
                >
                    <span class="avatar">{{ $userInitial }}</span>
                    <span class="sidebar-profile-copy">
                        <strong>{{ $userName }}</strong>
                        <small>{{ $userRole }}</small>
                    </span>
                    <svg class="sidebar-profile-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
        </aside>

        <main class="dashboard-main">
            <header class="mobile-app-header">
                <a class="brand-lockup dashboard-brand" href="{{ route('home') }}" aria-label="{{ __('Syazna Letter dashboard') }}">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none">
                            <path d="M9 6.5h9l5 5V25H9V6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            <path d="M18 7v5h5M12.5 16h7M12.5 20h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="brand-name">syazna<span>letter</span></span>
                </a>
                @if ($isGlobalAdministrator)
                    <x-organization-switcher
                        :organizations="$identity['organizations']"
                        :current-organization="$identity['organization']"
                        variant="mobile"
                    />
                @else
                    <span class="mobile-organization-badge" title="{{ $identity['organization']['name'] }}">
                        {{ $identity['organization']['name'] }}
                    </span>
                @endif
            </header>

            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="topbar-sidebar-toggle" type="button" data-sidebar-toggle aria-controls="dashboard-sidebar" aria-expanded="true" aria-label="{{ __('Hide sidebar') }}" title="{{ __('Hide sidebar') }}">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <rect x="2.5" y="3" width="15" height="14" rx="2" stroke="currentColor" stroke-width="1.4"/>
                            <path d="M7 3.5v13M11.5 8l-2 2 2 2" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <div class="breadcrumb">
                        <span>{{ $identity['organization']['name'] }}</span>
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m8 5 5 5-5 5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <strong>{{ $activeNavigationItem['label'] ?? __('Workspace') }}</strong>
                    </div>
                </div>
            </header>

            <div class="dashboard-content">
                @if (session('status') || session('error'))
                    <div class="toast-region" aria-label="{{ __('Notifications') }}">
                        @if (session('status'))
                            <div class="app-toast app-toast--success" role="status" aria-live="polite" aria-atomic="true" data-toast>
                                <p class="app-toast-message">{{ session('status') }}</p>
                                <button class="toast-dismiss" type="button" data-toast-dismiss aria-label="{{ __('Dismiss notification') }}">
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                                </button>
                            </div>
                        @endif
                        @if (session('error'))
                            <div class="app-toast app-toast--error" role="alert" aria-live="assertive" aria-atomic="true" data-toast>
                                <p class="app-toast-message">{{ session('error') }}</p>
                                <button class="toast-dismiss" type="button" data-toast-dismiss aria-label="{{ __('Dismiss notification') }}">
                                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
                @yield('content')
            </div>
        </main>
    </div>

    <nav class="mobile-bottom-nav" aria-label="{{ __('Primary navigation') }}">
        <a class="mobile-bottom-item {{ request()->routeIs('home') ? 'is-current' : '' }}" href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>
            <span>{{ __('Home') }}</span>
        </a>
        <a class="mobile-bottom-item {{ request()->routeIs('templates.*') ? 'is-current' : '' }}" href="{{ route('templates.index') }}" @if (request()->routeIs('templates.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 3.75h7.5L19 8.3v11.95H7a2 2 0 0 1-2-2V5.75a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 4v5h5M9 13h6m-6 3.5h6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span>{{ __('Templates') }}</span>
        </a>
        <a class="mobile-bottom-action" href="{{ route('letter-requests.index') }}" aria-label="{{ __('Create a letter') }}">
            <span aria-hidden="true">+</span>
            <small>{{ __('New') }}</small>
        </a>
        @if (auth()->user()->can('letter.generated-letters.view'))
            <a class="mobile-bottom-item {{ request()->routeIs('generated-letters.*') ? 'is-current' : '' }}" href="{{ route('generated-letters.index') }}" @if (request()->routeIs('generated-letters.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 4h12v16H6zM9 8h6m-6 4h6m-6 4h4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>{{ __('Letters') }}</span>
            </a>
        @endif
        <button class="mobile-bottom-item" type="button" data-slide-over-open="mobile-navigation" aria-haspopup="dialog">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            <span>{{ __('More') }}</span>
        </button>
    </nav>

    <x-slide-over id="mobile-navigation" :title="__('Menu')">
        <div class="mobile-menu-profile">
            <span class="avatar">{{ $userInitial }}</span>
            <span><strong>{{ $userName }}</strong><small>{{ $userRole }}</small></span>
        </div>
        @foreach ($navigationGroups as $group)
            @php
                $visibleItems = array_filter($group['items'], fn ($item) => ! isset($item['permission']) || auth()->user()->can($item['permission']));
            @endphp
            @if (count($visibleItems) > 0)
                <section class="mobile-menu-group">
                    <h3>{{ $group['label'] }}</h3>
                    <div class="mobile-menu-links">
                        @foreach ($visibleItems as $item)
                            <a class="{{ request()->routeIs($item['match']) ? 'is-current' : '' }}" href="{{ route($item['route']) }}">
                                <span>{{ $item['label'] }}</span>
                                <span aria-hidden="true">›</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
        <x-slot name="footer">
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="mobile-menu-signout" type="submit">{{ __('Sign out') }}</button>
            </form>
        </x-slot>
    </x-slide-over>

    <div class="file-operation-overlay" data-file-operation-overlay hidden role="dialog" aria-modal="true"
        aria-labelledby="file-operation-title" tabindex="-1"
        data-error-message="{{ __('Unable to download the file. Please try again.') }}"
        data-validation-message="{{ __('Please review these errors and try again.') }}"
        data-receiving-message="{{ __('Downloading generated file…') }}"
        data-success-message="{{ __('Download started.') }}">
        <section class="file-operation-dialog">
            <h2 id="file-operation-title" data-file-operation-heading></h2>
            <p class="file-operation-status" data-file-operation-status role="status" aria-live="polite" aria-atomic="true"></p>
            <div class="file-operation-progress-row">
                <progress class="file-operation-progress" data-file-operation-progress max="100"
                    aria-label="{{ __('Download progress') }}"></progress>
                <span data-file-operation-percent></span>
            </div>
            <div class="file-operation-error" data-file-operation-error-panel hidden>
                <p data-file-operation-error role="alert"></p>
                <ul data-file-operation-error-list></ul>
                <button class="secondary-button" type="button" data-file-operation-close>{{ __('Close') }}</button>
            </div>
        </section>
    </div>
</body>
</html>
