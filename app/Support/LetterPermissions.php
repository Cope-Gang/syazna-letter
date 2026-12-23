<?php

namespace App\Support;

final class LetterPermissions
{
    /**
     * @return array<string, string>
     */
    public function overridablePermissions(): array
    {
        return [
            'letter.templates.view' => 'View templates',
            'letter.templates.manage' => 'Manage templates',
            'letter.members.view' => 'Member administration',
            'letter.departments.manage' => 'Departments',
            'letter.generated-letters.view' => 'Generated letters',
            'letter.activity.view' => 'Activity log',
        ];
    }

    /**
     * @return list<string>
     */
    public function forMembership(?string $role, bool $isGlobalAdministrator): array
    {
        $permissions = [
            'letter.access',
            'letter.templates.view',
        ];

        if ($isGlobalAdministrator || \in_array($role, ['admin', 'hr'], true)) {
            $permissions = [
                ...$permissions,
                'letter.templates.manage',
                'letter.members.view',
                'letter.departments.manage',
                'letter.generated-letters.view',
                'letter.access.manage',
                'letter.activity.view',
            ];
        }

        if ($isGlobalAdministrator) {
            $permissions[] = 'letter.organization.settings.manage';
        }

        return array_values(array_unique($permissions));
    }

    /**
     * @param  array<string, mixed>|null  $identity
     */
    public function allows(?array $identity, string $permission): bool
    {
        return $identity !== null
            && ($this->isGlobalAdministrator($identity)
                || \in_array($permission, $identity['permissions'] ?? [], true));
    }

    /**
     * @param  array<string, mixed>|null  $identity
     */
    public function isGlobalAdministrator(?array $identity): bool
    {
        return $identity !== null
            && (($identity['user']['is_internal'] ?? false) === true
                || ($identity['user']['is_super_admin'] ?? false) === true);
    }

    /**
     * @param  array<string, mixed>|null  $identity
     */
    public function canManageOrganizationMaintenance(?array $identity): bool
    {
        if ($identity === null) {
            return false;
        }

        $user = $identity['user'] ?? null;
        $membership = $identity['membership'] ?? null;

        return \is_array($user) && ($user['is_super_admin'] ?? false) === true
            || \is_array($membership) && ($membership['role'] ?? null) === 'admin';
    }
}
