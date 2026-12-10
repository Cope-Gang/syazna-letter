<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('System under maintenance') }} · {{ config('app.name', 'Syazna Letter') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    <main class="auth-main">
        <section class="auth-card system-maintenance-card" aria-labelledby="maintenance-page-title">
            <a class="brand-lockup" href="{{ route('login') }}" aria-label="{{ __('Syazna Letter') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none">
                        <path d="M9 6.5h9l5 5V25H9V6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                        <path d="M18 7v5h5M12.5 16h7M12.5 20h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="brand-name">syazna<span>letter</span></span>
            </a>

            <div class="auth-heading">
                <span class="eyebrow">{{ __('ORGANIZATION MAINTENANCE MODE') }}</span>
                <h2 id="maintenance-page-title">{{ __('System under maintenance') }}</h2>
                <p>{{ __('Syazna Letter is temporarily unavailable for this organization while a Super Admin performs maintenance. Please check back soon.') }}</p>
            </div>

            <p class="form-alert" role="status">{{ __('You are signed in, but this organization workspace is restricted to Super Admins while maintenance mode is active.') }}</p>

            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="primary-button" type="submit">{{ __('Sign out') }}</button>
            </form>
        </section>
        <footer class="auth-main-footer">© {{ date('Y') }} Syazna Letter</footer>
    </main>
</body>
</html>
