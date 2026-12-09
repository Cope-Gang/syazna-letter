<?php

namespace App\Http\Middleware;

use App\Support\LetterIdentitySession;
use Closure;
use Illuminate\Http\Request;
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

        if ($identity === null) {
            abort(403, 'Your account does not have an active organization membership for Syazna Letter.');
        }

        $request->attributes->set('letter.identity', $identity);

        return $next($request);
    }
}
