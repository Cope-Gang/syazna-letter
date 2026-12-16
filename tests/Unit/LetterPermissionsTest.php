<?php

namespace Tests\Unit;

use App\Support\LetterPermissions;
use PHPUnit\Framework\TestCase;

class LetterPermissionsTest extends TestCase
{
    public function test_organization_admin_can_manage_organization_maintenance(): void
    {
        $permissions = new LetterPermissions;

        $this->assertTrue($permissions->canManageOrganizationMaintenance([
            'user' => ['is_super_admin' => false],
            'membership' => ['role' => 'admin'],
        ]));
    }

    public function test_super_admin_can_manage_organization_maintenance_without_membership(): void
    {
        $permissions = new LetterPermissions;

        $this->assertTrue($permissions->canManageOrganizationMaintenance([
            'user' => ['is_super_admin' => true],
            'membership' => null,
        ]));
    }

    public function test_other_members_and_missing_identity_cannot_manage_organization_maintenance(): void
    {
        $permissions = new LetterPermissions;

        $this->assertFalse($permissions->canManageOrganizationMaintenance([
            'user' => ['is_super_admin' => false],
            'membership' => ['role' => 'hr'],
        ]));
        $this->assertFalse($permissions->canManageOrganizationMaintenance(null));
    }
}
