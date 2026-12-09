<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\LetterIdentitySession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request, LetterIdentitySession $identitySession): View|RedirectResponse
    {
        if ($identitySession->current($request) !== null) {
            return redirect()->route('home');
        }

        if ($request->user() !== null) {
            abort(403, __('Your account does not have access to Syazna Letter.'));
        }

        $organizationId = $request->query('organization_id');
        if (is_string($organizationId) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD', $organizationId) === 1) {
            $request->session()->put('letter.requested_organization_id', $organizationId);
        }

        return view('auth.login');
    }

    public function store(Request $request, LetterIdentitySession $identitySession): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $throttleKey = Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ])->onlyInput('email');
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey);

            return back()->withErrors(['email' => trans('auth.failed')])->onlyInput('email');
        }

        if ($identitySession->current($request) === null) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => __('Your account does not have an active organization membership for Syazna Letter.'),
            ])->onlyInput('email');
        }

        $request->session()->regenerate();
        RateLimiter::clear($throttleKey);

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
