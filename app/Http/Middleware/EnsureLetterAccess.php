<?php

namespace App\Http\Middleware;

use App\Support\LetterIdentitySession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureLetterAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            $organizationId = $request->query('organization_id');
            if (is_string($organizationId) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD', $organizationId) === 1) {
                $request->session()->put('letter.requested_organization_id', $organizationId);
            }

            $request->session()->forget('letter.identity');

            return redirect()->route('login')->with('error', 'Sign in to access Syazna Letter.');
        }

        $identitySession = app(LetterIdentitySession::class);
        $identity = $identitySession->current($request);

        if ($identity === null
            || (($identity['user']['is_internal'] ?? false) !== true
                && ($identity['user']['is_super_admin'] ?? false) !== true)) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('access.denied');
        }

        $request->attributes->set('letter.identity', $identity);

        return $next($request);
    }
}
