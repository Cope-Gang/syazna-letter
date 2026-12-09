<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LetterTypeCatalog
{
    /**
     * @return Collection<int, object>
     */
    public function categories(): Collection
    {
        return DB::connection('letter')->table('letter_type_categories')
            ->orderBy('sort_order')
            ->get(['id', 'name']);
    }

    /**
     * @return Collection<int, object>
     */
    public function types(): Collection
    {
        return DB::connection('letter')->table('letter_types')
            ->join('letter_type_categories', 'letter_type_categories.id', '=', 'letter_types.category_id')
            ->orderBy('letter_type_categories.sort_order')
            ->orderBy('letter_types.sort_order')
            ->get([
                'letter_types.id',
                'letter_types.name',
                'letter_types.category_id',
                'letter_type_categories.name as category_name',
            ]);
    }

    public function find(string $id): object
    {
        return DB::connection('letter')->table('letter_types')->where('id', $id)->firstOrFail();
    }
}
