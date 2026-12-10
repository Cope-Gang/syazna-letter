<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LetterTypeCatalog
{
    /**
     * @return Collection<int, object>
     */
    public function categories(string $organizationId, bool $includeInactive = false): Collection
    {
        $query = DB::connection('letter')->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->orderBy('name');

        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        return $query->get(['id', 'name', 'is_active', 'sort_order']);
    }

    /**
     * @return Collection<int, object>
     */
    public function types(string $organizationId, bool $includeInactive = false): Collection
    {
        $query = DB::connection('letter')->table('letter_types')
            ->join('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id')
                    ->on('letter_type_categories.id', '=', 'letter_types.category_id');
            })
            ->where('letter_types.organization_id', $organizationId)
            ->orderBy('letter_type_categories.name')
            ->orderBy('letter_types.name');

        if (! $includeInactive) {
            $query->where('letter_types.is_active', true)
                ->where('letter_type_categories.is_active', true);
        }

        return $query->get([
            'letter_types.id',
            'letter_types.name',
            'letter_types.category_id',
            'letter_types.is_active',
            'letter_type_categories.name as category_name',
            'letter_type_categories.is_active as category_is_active',
        ]);
    }

    public function find(string $organizationId, string $id): object
    {
        return DB::connection('letter')->table('letter_types')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->firstOrFail();
    }

    public function findForDisplay(string $organizationId, string $id): object
    {
        return DB::connection('letter')->table('letter_types')
            ->join('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id')
                    ->on('letter_type_categories.id', '=', 'letter_types.category_id');
            })
            ->where('letter_types.organization_id', $organizationId)
            ->where('letter_types.id', $id)
            ->first([
                'letter_types.id',
                'letter_types.name',
                'letter_types.category_id',
                'letter_types.is_active',
                'letter_type_categories.name as category_name',
                'letter_type_categories.is_active as category_is_active',
            ]);
    }

    public function isActive(string $organizationId, string $id): bool
    {
        return DB::connection('letter')->table('letter_types')
            ->join('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id')
                    ->on('letter_type_categories.id', '=', 'letter_types.category_id');
            })
            ->where('letter_types.organization_id', $organizationId)
            ->where('letter_types.id', $id)
            ->where('letter_types.is_active', true)
            ->where('letter_type_categories.is_active', true)
            ->exists();
    }
}
