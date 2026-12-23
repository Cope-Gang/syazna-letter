<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class LetterIdentitySession
{
    /**
     * Resolve a normalized identity for the authenticated user and selected organization.
     *
     * @return array<string, mixed>|null
     */
    public function current(Request $request): ?array
    {
        $authenticatedUser = $request->user();
        if (! $authenticatedUser instanceof User) {
            return null;
        }

        $user = User::query()
            ->whereKey($authenticatedUser->getAuthIdentifier())
            ->where('status', 'active')
            ->first();

        if (! $user instanceof User) {
            return null;
        }

        $organizationId = $request->session()->get('letter.organization_id')
            ?? $request->session()->get('letter.requested_organization_id');

        if ($organizationId !== null && ! $this->isUlid($organizationId)) {
            return null;
        }

        $core = DB::connection('core');
        $isInternal = $core->table('memberships')
            ->join('organizations', 'organizations.id', '=', 'memberships.organization_id')
            ->where('memberships.user_id', $user->getAuthIdentifier())
            ->where('memberships.status', 'active')
            ->where('organizations.status', 'active')
            ->where('organizations.is_internal', true)
            ->exists();

        $isSuperAdmin = (bool) $user->is_super_admin;
        if (! $isInternal && ! $isSuperAdmin) {
            return null;
        }

        if ($organizationId === null) {
            $membershipOrganizationQuery = $core->table('memberships')
                ->join('organizations', 'organizations.id', '=', 'memberships.organization_id')
                ->where('memberships.user_id', $user->getAuthIdentifier())
                ->where('memberships.status', 'active')
                ->where('organizations.status', 'active');

            if (! $isSuperAdmin) {
                $membershipOrganizationQuery->where('organizations.is_internal', true);
            }

            $organizationId = $membershipOrganizationQuery
                ->orderBy('organizations.id')
                ->value('organizations.id');

            if ($organizationId === null && $isSuperAdmin) {
                $organizationId = $core->table('organizations')
                    ->where('status', 'active')
                    ->where('is_internal', true)
                    ->orderBy('id')
                    ->value('id');
            }
        }

        $organizationQuery = $core->table('organizations')
            ->where('status', 'active')
            ->orderBy('id');

        if (is_string($organizationId)) {
            $organizationQuery->where('id', $organizationId);
        }

        $organizationRow = $organizationQuery->first();
        if ($organizationRow === null) {
            return null;
        }

        $membership = null;
        $resolvedOrganizationId = $organizationRow->id;
        $organizationName = $organizationRow->name;
        $request->session()->put('letter.organization_id', $resolvedOrganizationId);
        $request->session()->forget('letter.requested_organization_id');
        $organizations = $core->table('organizations')
            ->where('organizations.status', 'active')
            ->select(['organizations.id', 'organizations.name'])
            ->orderBy('organizations.name')
            ->get()
            ->map(fn (object $organization): array => [
                'id' => (string) $organization->id,
                'name' => (string) $organization->name,
            ])
            ->all();
        $permissionMap = app(LetterPermissions::class);
        $permissions = $permissionMap->forMembership(null, $isInternal || $isSuperAdmin);

        return $this->normalize([
            'user' => [
                'id' => (string) $user->getAuthIdentifier(),
                'name' => $user->name,
                'status' => 'active',
                'is_super_admin' => $isSuperAdmin,
                'is_internal' => $isInternal,
            ],
            'membership' => $membership,
            'organization' => [
                'id' => $resolvedOrganizationId,
                'name' => $organizationName,
                'status' => 'active',
            ],
            'organizations' => $organizations,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Keep only the identity fields the Letter app is allowed to use.
     *
     * @return array<string, mixed>|null
     */
    public function normalize(mixed $payload): ?array
    {
        if (! is_array($payload)
            || ! is_array($payload['user'] ?? null)
            || ! array_key_exists('membership', $payload)
            || ($payload['membership'] !== null && ! is_array($payload['membership']))
            || ! is_array($payload['organization'] ?? null)
            || ! is_string($payload['organization']['name'] ?? null)
            || ! is_array($payload['organizations'] ?? null)
            || ! is_array($payload['permissions'] ?? null)) {
            return null;
        }

        $user = $payload['user'];
        $membership = $payload['membership'];
        $organization = $payload['organization'];
        $permissions = $payload['permissions'];
        $isSuperAdmin = $user['is_super_admin'] ?? false;
        $isInternal = $user['is_internal'] ?? false;
        if (! is_bool($isSuperAdmin) || ! is_bool($isInternal) || (! $isInternal && ! $isSuperAdmin)) {
            return null;
        }

        if (! $this->isUlid($user['id'] ?? null)
            || ! is_string($user['name'] ?? null)
            || trim($user['name']) === ''
            || strlen($user['name']) > 255
            || ($user['status'] ?? null) !== 'active'
            || ! $this->isUlid($organization['id'] ?? null)
            || trim($organization['name']) === ''
            || strlen($organization['name']) > 255
            || ($organization['status'] ?? null) !== 'active') {
            return null;
        }

        if ($membership === null) {
            if (! $isSuperAdmin && ! $isInternal) {
                return null;
            }

            $normalizedMembership = null;
        } else {
            $subOrganizationId = $membership['sub_organization_id'] ?? null;
            if (! $this->isUlid($membership['id'] ?? null)
                || ! $this->isUlid($membership['organization_id'] ?? null)
                || ($subOrganizationId !== null && ! $this->isUlid($subOrganizationId))
                || ! is_string($membership['role'] ?? null)
                || ! preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $membership['role'])
                || ($membership['status'] ?? null) !== 'active'
                || $membership['organization_id'] !== $organization['id']) {
                return null;
            }

            $normalizedMembership = [
                'id' => $membership['id'],
                'organization_id' => $membership['organization_id'],
                'sub_organization_id' => $subOrganizationId,
                'role' => $membership['role'],
                'status' => 'active',
            ];
        }

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $permission)) {
                return null;
            }
        }

        $normalizedOrganizations = [];
        foreach ($payload['organizations'] as $availableOrganization) {
            if (! is_array($availableOrganization)
                || ! $this->isUlid($availableOrganization['id'] ?? null)
                || ! is_string($availableOrganization['name'] ?? null)
                || trim($availableOrganization['name']) === ''
                || strlen($availableOrganization['name']) > 255) {
                return null;
            }

            $normalizedOrganizations[$availableOrganization['id']] = [
                'id' => $availableOrganization['id'],
                'name' => $availableOrganization['name'],
            ];
        }

        if (! array_key_exists($organization['id'], $normalizedOrganizations)) {
            return null;
        }

        return [
            'user' => [
                'id' => $user['id'],
                'name' => $user['name'],
                'status' => 'active',
                'is_super_admin' => $isSuperAdmin,
                'is_internal' => $isInternal,
            ],
            'membership' => $normalizedMembership,
            'organization' => [
                'id' => $organization['id'],
                'name' => $organization['name'],
                'status' => 'active',
            ],
            'organizations' => array_values($normalizedOrganizations),
            'permissions' => array_values(array_unique($permissions)),
        ];
    }

    private function isUlid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/iD', $value) === 1;
    }
}
