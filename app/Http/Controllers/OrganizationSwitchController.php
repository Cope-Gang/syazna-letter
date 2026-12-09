<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrganizationSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'string', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD'],
            'redirect' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! \is_string($value) || ! str_starts_with($value, '/') || str_starts_with($value, '//') || str_contains($value, '\\')) {
                        $fail('The '.$attribute.' must be a local path.');
                    }
                },
            ],
        ]);
        $user = $request->user();
        abort_unless($user->is_super_admin, 403, 'Only super administrators can change the managed organization.');
        $core = DB::connection('core');

        $organizationQuery = $core->table('organizations')
            ->where('organizations.id', $validated['organization_id'])
            ->where('organizations.status', 'active');

        abort_unless($organizationQuery->exists(), 403, 'You do not have access to that organization.');

        $request->session()->put('letter.organization_id', $validated['organization_id']);

        return redirect()->to($validated['redirect'] ?? route('home'))->with('status', __('Organization switched.'));
    }
}
