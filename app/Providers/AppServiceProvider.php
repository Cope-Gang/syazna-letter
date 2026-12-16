<?php

namespace App\Providers;

use App\Models\User;
use App\Support\LetterPermissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([
            'letter.templates.view',
            'letter.templates.manage',
            'letter.members.view',
            'letter.departments.manage',
            'letter.generated-letters.view',
            'letter.organization.settings.manage',
            'letter.access.manage',
            'letter.activity.view',
        ] as $permission) {
            Gate::define($permission, function (User $user) use ($permission): bool {
                $identity = request()->attributes->get('letter.identity');

                if (! \is_array($identity) || ($identity['user']['id'] ?? null) !== $user->getAuthIdentifier()) {
                    return false;
                }

                return app(LetterPermissions::class)->allows($identity, $permission);
            });
        }

        Gate::define('letter.system.maintenance', function (User $user): bool {
            $identity = request()->attributes->get('letter.identity');

            return \is_array($identity)
                && ($identity['user']['id'] ?? null) === $user->getAuthIdentifier()
                && app(LetterPermissions::class)->isGlobalAdministrator($identity);
        });

        Gate::define('letter.organization.maintenance.manage', function (User $user): bool {
            $identity = request()->attributes->get('letter.identity');

            return \is_array($identity)
                && ($identity['user']['id'] ?? null) === $user->getAuthIdentifier()
                && app(LetterPermissions::class)->canManageOrganizationMaintenance($identity);
        });

        Gate::define('letter.super-admin', function (User $user): bool {
            $identity = request()->attributes->get('letter.identity');

            return \is_array($identity)
                && ($identity['user']['id'] ?? null) === $user->getAuthIdentifier()
                && ($identity['user']['is_super_admin'] ?? false) === true;
        });
    }
}
