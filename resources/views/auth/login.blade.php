<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Sign in') }} · {{ config('app.name', 'Syazna Letter') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    <main class="auth-layout">
        <section class="auth-story" aria-label="{{ __('About Syazna Letter') }}">
            <a class="brand-lockup" href="{{ route('login') }}" aria-label="{{ __('Syazna Letter') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" fill="none">
                        <path d="M9 6.5h9l5 5V25H9V6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                        <path d="M18 7v5h5M12.5 16h7M12.5 20h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span class="brand-name">syazna<span>letter</span></span>
            </a>

            <div class="auth-story-copy">
                <span class="eyebrow eyebrow-light">{{ __('YOUR SHARED LETTER WORKSPACE') }}</span>
                <h1>{{ __('Make every letter feel considered.') }}</h1>
                <p>{{ __('Sign in with your Syazna account and access the letter tools assigned to your organization role.') }}</p>
            </div>

            <div class="letter-preview" aria-hidden="true">
                <div class="preview-topline">
                    <span class="preview-brand-mark">S</span>
                    <span>SYAZNA LETTER</span>
                    <span class="preview-dots">•••</span>
                </div>
                <div class="preview-label">{{ __('EMPLOYMENT · TEMPLATE') }}</div>
                <div class="preview-title">{{ __('Offer of') }}<br>{{ __('employment') }}</div>
                <div class="preview-rule"></div>
                <div class="preview-lines"><span></span><span></span><span></span></div>
                <div class="preview-signature">{{ __('Prepared with clarity.') }}</div>
                <div class="preview-stamp">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="m6 12 4 4 8-8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            </div>

            <div class="auth-story-footer">
                <span class="status-dot"></span>
                {{ __('Your organization’s letter workspace') }}
            </div>
        </section>

        <section class="auth-main" aria-labelledby="login-title">
            <div class="auth-card">
                <a class="brand-lockup auth-mobile-brand" href="{{ route('login') }}" aria-label="{{ __('Syazna Letter') }}">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 32 32" fill="none">
                            <path d="M9 6.5h9l5 5V25H9V6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                            <path d="M18 7v5h5M12.5 16h7M12.5 20h7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="brand-name">syazna<span>letter</span></span>
                </a>

                <div class="auth-heading">
                    <span class="eyebrow">{{ __('WELCOME BACK') }}</span>
                    <h2 id="login-title">{{ __('Sign in to your account') }}</h2>
                    <p>{{ __('Sign in with your Syazna email and password to access Letter.') }}</p>
                </div>

                @if (session('error'))
                    <p class="form-alert" role="alert">{{ session('error') }}</p>
                @endif

                <form class="login-form" method="post" action="{{ route('login.store') }}">
                    @csrf
                    <div class="form-field">
                        <label for="email">{{ __('Work email') }}</label>
                        <input
                            class="form-input"
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            autocomplete="username"
                            placeholder="{{ __('you@company.com') }}"
                            required
                            autofocus
                            @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                        >
                        @error('email')
                            <p class="field-error" id="email-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="form-field">
                        <div class="field-heading">
                            <label for="password">{{ __('Password') }}</label>
                        </div>
                        <div class="password-input-wrap">
                            <input
                                class="form-input"
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                placeholder="{{ __('Enter your password') }}"
                                required
                                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                            >
                            <button class="password-toggle" type="button" data-password-toggle="password" aria-label="{{ __('Show password') }}" hidden>{{ __('Show') }}</button>
                        </div>
                        @error('password')
                            <p class="field-error" id="password-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="remember-option">
                        <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                        <span>{{ __('Keep me signed in') }}</span>
                    </label>

                    <button class="primary-button" type="submit">
                        <span>{{ __('Sign in') }}</span>
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </form>

                <p class="auth-footnote">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="M6.5 8V6a3.5 3.5 0 0 1 7 0v2m-8 0h9a1.5 1.5 0 0 1 1.5 1.5v6A1.5 1.5 0 0 1 14.5 17h-9A1.5 1.5 0 0 1 4 15.5v-6A1.5 1.5 0 0 1 5.5 8Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    {{ __('Sign in with your Syazna account') }}
                </p>
            </div>
            <footer class="auth-main-footer">© {{ date('Y') }} Syazna Letter</footer>
        </section>
    </main>
</body>
</html>
