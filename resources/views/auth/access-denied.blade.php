<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Access unavailable') }} · {{ config('app.name', 'Syazna Letter') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    <main class="auth-main">
        <section class="auth-card" aria-labelledby="access-denied-title">
            <div class="auth-heading">
                <span class="eyebrow">{{ __('SERVICE ACCESS') }}</span>
                <h2 id="access-denied-title">{{ __("You don't have access to Syazna Letter") }}</h2>
                <p>{{ __('This service is currently available only to users who belong to an organization designated as internal. Contact your organization administrator if you believe you should have access.') }}</p>
            </div>
            @guest
                <a class="primary-button" href="{{ route('login') }}">{{ __('Return to sign in') }}</a>
            @endguest
        </section>
    </main>
</body>
</html>
