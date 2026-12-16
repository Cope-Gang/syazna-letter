<?php

namespace App\Http\Controllers;

use App\Support\LetterEntityCodeResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureSuperAdmin($request);

        return view('letter.syazna.super-admin');
    }

    public function backfillReferenceCodes(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin($request);
        $result = app(LetterEntityCodeResolver::class)->backfillMissingCodes();

        return redirect()->route('syazna.super-admin.index')->with('status', __(
            'Reference code backfill complete: :assigned new codes assigned; :skipped existing codes left unchanged.',
            [
                'assigned' => $result['assigned'],
                'skipped' => $result['skipped'],
            ],
        ));
    }

    private function ensureSuperAdmin(Request $request): void
    {
        $identity = $request->attributes->get('letter.identity');
        $userId = $request->user()?->getAuthIdentifier();

        abort_unless(
            \is_array($identity)
                && ($identity['user']['id'] ?? null) === $userId
                && ($identity['user']['is_super_admin'] ?? false) === true,
            403,
        );
    }
}
