<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SubOrganizationCatalog
{
    /**
     * @return Collection<int, object>
     */
    public function forOrganization(
        string $organizationId,
        bool $activeOnly = false,
        ?string $includeId = null,
    ): Collection {
        $query = DB::connection('core')->table('sub_organizations')
            ->where('organization_id', $organizationId);

        if ($activeOnly) {
            $query->where(function ($query) use ($includeId): void {
                $query->where('status', 'active');
                if ($includeId !== null) {
                    $query->orWhere('id', $includeId);
                }
            });
        }

        return $query->orderBy('name')->get(['id', 'name', 'status']);
    }

    /**
     * @return list<string>
     */
    public function selectionValues(Collection $subOrganizations): array
    {
        return ['organization', ...$subOrganizations->pluck('id')->all()];
    }

    /**
     * @return list<string>
     */
    public function templateScopeValues(Collection $subOrganizations): array
    {
        return ['all', 'organization', ...$subOrganizations->pluck('id')->all()];
    }
}
