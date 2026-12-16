<?php

namespace App\Http\Middleware;

use App\Support\LetterPermissions;
use App\Support\SystemMaintenanceMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSystemMaintenanceAccess
{
    public function __construct(private SystemMaintenanceMode $maintenanceMode) {}

    public function handle(Request $request, Closure $next): Response
    {
        $identity = $request->attributes->get('letter.identity');
        abort_unless(
            \is_array($identity) && \is_string($identity['organization']['id'] ?? null),
            403,
        );

        if (! $this->maintenanceMode->isEnabled($identity['organization']['id'])
            || $request->routeIs('system.maintenance')) {
            return $next($request);
        }

        if (app(LetterPermissions::class)->isGlobalAdministrator($identity)) {
            return $next($request);
        }

        return redirect()->route('system.maintenance');
    }
}
