<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class SystemMaintenanceMode
{
    private const SETTING_KEY = 'maintenance_mode';

    public function isEnabled(string $organizationId): bool
    {
        return DB::connection('letter')
            ->table('letter_system_settings')
            ->where('organization_id', $organizationId)
            ->where('setting_key', self::SETTING_KEY)
            ->value('setting_value') === '1';
    }

    public function setEnabled(string $organizationId, bool $enabled, string $actorUserId): void
    {
        DB::connection('letter')
            ->table('letter_system_settings')
            ->updateOrInsert(
                [
                    'organization_id' => $organizationId,
                    'setting_key' => self::SETTING_KEY,
                ],
                [
                    'setting_value' => $enabled ? '1' : '0',
                    'updated_by_user_id' => $actorUserId,
                    'updated_at' => now(),
                ],
            );
    }
}
