<?php

namespace App\Http\Controllers;

use App\Support\LetterPermissions;
use App\Support\SystemMaintenanceMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemMaintenanceController extends Controller
{
    public function show(Request $request, SystemMaintenanceMode $maintenanceMode): View|RedirectResponse
    {
        $identity = $request->attributes->get('letter.identity');

        if (! \is_array($identity)
            || ! \is_string($identity['organization']['id'] ?? null)
            || ! $maintenanceMode->isEnabled($identity['organization']['id'])) {
            return redirect()->route('home');
        }

        if (app(LetterPermissions::class)->isGlobalAdministrator($identity)) {
            return redirect()->route('home');
        }

        return view('letter.system-maintenance');
    }
}
