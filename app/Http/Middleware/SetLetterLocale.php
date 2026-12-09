<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLetterLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->session()->get('letter.locale', config('app.locale'));
        if (! \in_array($locale, ['en', 'ms'], true)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
