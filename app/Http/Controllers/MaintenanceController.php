<?php

namespace App\Http\Controllers;

use App\Support\SystemMaintenanceMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function index(Request $request, SystemMaintenanceMode $maintenanceMode): View
    {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $filters = $request->validate([
            'category_search' => ['nullable', 'string', 'max:100'],
            'category_status' => ['nullable', 'in:all,active,inactive'],
            'type_search' => ['nullable', 'string', 'max:100'],
            'type_category' => [
                'nullable',
                'string',
                'max:40',
                Rule::exists('letter.letter_type_categories', 'id')->where('organization_id', $organizationId),
            ],
            'type_status' => ['nullable', 'in:all,active,inactive'],
        ]);
        $letter = DB::connection('letter');
        $categoriesQuery = $letter->table('letter_type_categories')
            ->where('letter_type_categories.organization_id', $organizationId)
            ->select('letter_type_categories.*')
            ->selectSub(
                $letter->table('letter_types')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('letter_types.organization_id', 'letter_type_categories.organization_id')
                    ->whereColumn('letter_types.category_id', 'letter_type_categories.id'),
                'types_count',
            )
            ->selectSub(
                $letter->table('letter_templates')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('letter_templates.organization_id', 'letter_type_categories.organization_id')
                    ->where(function (Builder $query): void {
                        $query->whereColumn('letter_templates.category', 'letter_type_categories.id')
                            ->orWhereExists(function (Builder $typeQuery): void {
                                $typeQuery->selectRaw('1')
                                    ->from('letter_types')
                                    ->whereColumn('letter_types.organization_id', 'letter_templates.organization_id')
                                    ->whereColumn('letter_types.id', 'letter_templates.letter_type_id')
                                    ->whereColumn('letter_types.category_id', 'letter_type_categories.id');
                            });
                    }),
                'templates_count',
            )
            ->orderBy('letter_type_categories.name');

        if (! empty($filters['category_search'])) {
            $categoriesQuery->where('name', 'like', '%'.$filters['category_search'].'%');
        }
        $this->applyStatusFilter($categoriesQuery, $filters['category_status'] ?? 'all', 'letter_type_categories.is_active');
        $categories = $categoriesQuery->get();
        $allCategories = $letter->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get();

        $typesQuery = $letter->table('letter_types')
            ->join('letter_type_categories', function ($join): void {
                $join->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id')
                    ->on('letter_type_categories.id', '=', 'letter_types.category_id');
            })
            ->where('letter_types.organization_id', $organizationId)
            ->select([
                'letter_types.*',
                'letter_type_categories.name as category_name',
                'letter_type_categories.is_active as category_is_active',
            ])
            ->selectSub(
                $letter->table('letter_templates')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('letter_templates.organization_id', 'letter_types.organization_id')
                    ->whereColumn('letter_templates.letter_type_id', 'letter_types.id'),
                'templates_count',
            )
            ->orderBy('letter_types.name')
            ->orderBy('letter_type_categories.name');

        if (! empty($filters['type_search'])) {
            $typesQuery->where('letter_types.name', 'like', '%'.$filters['type_search'].'%');
        }
        if (! empty($filters['type_category'])) {
            $typesQuery->where('letter_types.category_id', $filters['type_category']);
        }
        $this->applyStatusFilter($typesQuery, $filters['type_status'] ?? 'all', 'letter_types.is_active');
        $types = $typesQuery->get();

        $drawer = $request->input('drawer');
        $editingCategory = $drawer === 'edit-category'
            ? $letter->table('letter_type_categories')
                ->where('organization_id', $organizationId)
                ->where('id', $request->input('category'))
                ->firstOrFail()
            : null;
        $editingType = $drawer === 'edit-type'
            ? $letter->table('letter_types')
                ->join('letter_type_categories', function ($join): void {
                    $join->on('letter_type_categories.organization_id', '=', 'letter_types.organization_id')
                        ->on('letter_type_categories.id', '=', 'letter_types.category_id');
                })
                ->where('letter_types.organization_id', $organizationId)
                ->where('letter_types.id', $request->input('type'))
                ->select('letter_types.*', 'letter_type_categories.is_active as category_is_active')
                ->firstOrFail()
            : null;
        $categoryDrawerOpen = \in_array($drawer, ['create-category', 'edit-category'], true);
        $typeDrawerOpen = \in_array($drawer, ['create-type', 'edit-type'], true);
        $typeCategories = $allCategories;
        $audits = $letter->table('maintenance_audits')
            ->where('organization_id', $organizationId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
        $actorNames = DB::connection('core')->table('users')
            ->whereIn('id', $audits->pluck('actor_user_id')->filter()->unique())
            ->pluck('name', 'id');
        $maintenanceModeEnabled = $maintenanceMode->isEnabled($organizationId);

        return view('letter.maintenance.index', compact(
            'identity',
            'categories',
            'allCategories',
            'types',
            'filters',
            'drawer',
            'editingCategory',
            'editingType',
            'categoryDrawerOpen',
            'typeDrawerOpen',
            'typeCategories',
            'audits',
            'actorNames',
            'maintenanceModeEnabled',
        ));
    }

    public function updateSystemMaintenanceMode(Request $request, SystemMaintenanceMode $maintenanceMode): RedirectResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $validated['enabled'];
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $actorUserId = $identity['user']['id'];

        DB::connection('letter')->transaction(function () use (
            $request,
            $maintenanceMode,
            $organizationId,
            $enabled,
            $actorUserId,
        ): void {
            $wasEnabled = $maintenanceMode->isEnabled($organizationId);

            if ($wasEnabled === $enabled) {
                return;
            }

            $maintenanceMode->setEnabled($organizationId, $enabled, $actorUserId);
            $this->audit(
                $request,
                $enabled ? 'letter.maintenance.mode.enabled' : 'letter.maintenance.mode.disabled',
                'system',
                'maintenance_mode',
                ['before' => ['enabled' => $wasEnabled], 'after' => ['enabled' => $enabled]],
            );
        });

        return redirect()->route('maintenance.index')->with('status', $enabled
            ? __('Maintenance mode enabled.')
            : __('Maintenance mode disabled.'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('letter.letter_type_categories', 'name')->where('organization_id', $organizationId),
            ],
        ]);
        $validated['id'] = $this->generatedCatalogIdentifier(
            'letter_type_categories',
            $organizationId,
            $validated['name'],
            40,
            'category',
        );
        DB::connection('letter')->transaction(function () use ($validated, $request, $organizationId): void {
            DB::connection('letter')->table('letter_type_categories')->insert([
                'organization_id' => $organizationId,
                'id' => $validated['id'],
                'name' => $validated['name'],
                'sort_order' => 0,
                'is_active' => true,
            ]);
            $this->audit($request, 'letter.maintenance.category.created', 'category', $validated['id'], [
                'after' => $validated,
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Category created.'));
    }

    public function updateCategory(Request $request, string $category): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $record = DB::connection('letter')->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', $category)
            ->firstOrFail();
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('letter.letter_type_categories', 'name')
                    ->where('organization_id', $organizationId)
                    ->ignore($category, 'id'),
            ],
        ]);

        DB::connection('letter')->transaction(function () use (
            $validated,
            $record,
            $request,
            $organizationId,
            $category,
        ): void {
            DB::connection('letter')->table('letter_type_categories')
                ->where('organization_id', $organizationId)
                ->where('id', $category)
                ->update($validated);
            $this->audit($request, 'letter.maintenance.category.updated', 'category', $category, [
                'before' => ['name' => $record->name],
                'after' => $validated,
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Category updated.'));
    }

    public function destroyCategory(Request $request, string $category): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $letter = DB::connection('letter');

        $letter->transaction(function () use ($letter, $request, $organizationId, $category): void {
            $record = $letter->table('letter_type_categories')
                ->where('organization_id', $organizationId)
                ->where('id', $category)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->categoryTemplateCount($organizationId, $category) > 0) {
                throw ValidationException::withMessages([
                    'category' => __('This category cannot be deleted while templates use it.'),
                ]);
            }

            $typeIds = $letter->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('category_id', $category)
                ->pluck('id')
                ->all();
            $letter->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('category_id', $category)
                ->delete();
            $letter->table('letter_type_categories')
                ->where('organization_id', $organizationId)
                ->where('id', $category)
                ->delete();

            $this->audit($request, 'letter.maintenance.category.deleted', 'category', $category, [
                'before' => ['name' => $record->name],
                'deleted_type_ids' => $typeIds,
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Category permanently deleted.'));
    }

    public function updateCategoryStatus(Request $request, string $category): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $record = DB::connection('letter')->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', $category)
            ->firstOrFail();
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $validated['is_active'];

        if ((bool) $record->is_active !== $active) {
            DB::connection('letter')->transaction(function () use (
                $request,
                $organizationId,
                $category,
                $record,
                $active,
            ): void {
                DB::connection('letter')->table('letter_type_categories')
                    ->where('organization_id', $organizationId)
                    ->where('id', $category)
                    ->update(['is_active' => $active]);
                $this->audit(
                    $request,
                    $active ? 'letter.maintenance.category.activated' : 'letter.maintenance.category.deactivated',
                    'category',
                    $category,
                    ['before' => ['is_active' => (bool) $record->is_active], 'after' => ['is_active' => $active]],
                );
            });
        }

        return redirect()->route('maintenance.index')->with('status', $active
            ? __('Category activated.')
            : __('Category deactivated.'));
    }

    public function storeType(Request $request): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $validated = $request->validate([
            'category_id' => [
                'required',
                'string',
                'max:40',
                Rule::exists('letter.letter_type_categories', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('is_active', true),
            ],
            'name' => [
                'required',
                'string',
                'max:160',
                Rule::unique('letter.letter_types', 'name')
                    ->where('organization_id', $organizationId)
                    ->where('category_id', $request->input('category_id')),
            ],
        ]);
        $validated['id'] = $this->generatedCatalogIdentifier(
            'letter_types',
            $organizationId,
            $validated['name'],
            60,
            'letter-type',
        );
        DB::connection('letter')->transaction(function () use ($validated, $request, $organizationId): void {
            DB::connection('letter')->table('letter_types')->insert([
                'organization_id' => $organizationId,
                'id' => $validated['id'],
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'sort_order' => 0,
                'is_active' => true,
            ]);
            $this->audit($request, 'letter.maintenance.type.created', 'type', $validated['id'], [
                'after' => $validated,
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Letter type created.'));
    }

    public function updateType(Request $request, string $type): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $record = DB::connection('letter')->table('letter_types')
            ->where('organization_id', $organizationId)
            ->where('id', $type)
            ->firstOrFail();
        $validated = $request->validate([
            'category_id' => [
                'required',
                'string',
                'max:40',
                Rule::exists('letter.letter_type_categories', 'id')->where('organization_id', $organizationId),
            ],
            'name' => [
                'required',
                'string',
                'max:160',
                Rule::unique('letter.letter_types', 'name')
                    ->where('organization_id', $organizationId)
                    ->where('category_id', $request->input('category_id'))
                    ->ignore($type, 'id'),
            ],
        ]);
        $newCategory = DB::connection('letter')->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', $validated['category_id'])
            ->firstOrFail();
        if (! $newCategory->is_active && $validated['category_id'] !== $record->category_id) {
            throw ValidationException::withMessages([
                'category_id' => __('Choose an active category for reassignment.'),
            ]);
        }

        DB::connection('letter')->transaction(function () use (
            $validated,
            $record,
            $request,
            $organizationId,
            $type,
        ): void {
            DB::connection('letter')->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('id', $type)
                ->update($validated);
            $this->audit($request, 'letter.maintenance.type.updated', 'type', $type, [
                'before' => [
                    'category_id' => $record->category_id,
                    'name' => $record->name,
                ],
                'after' => $validated,
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Letter type updated.'));
    }

    public function destroyType(Request $request, string $type): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $letter = DB::connection('letter');

        $letter->transaction(function () use ($letter, $request, $organizationId, $type): void {
            $record = $letter->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('id', $type)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->typeTemplateCount($organizationId, $type) > 0) {
                throw ValidationException::withMessages([
                    'type' => __('This letter type cannot be deleted while templates use it.'),
                ]);
            }

            $letter->table('letter_types')
                ->where('organization_id', $organizationId)
                ->where('id', $type)
                ->delete();
            $this->audit($request, 'letter.maintenance.type.deleted', 'type', $type, [
                'before' => [
                    'category_id' => $record->category_id,
                    'name' => $record->name,
                ],
            ]);
        });

        return redirect()->route('maintenance.index')->with('status', __('Letter type permanently deleted.'));
    }

    public function updateTypeStatus(Request $request, string $type): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $record = DB::connection('letter')->table('letter_types')
            ->where('organization_id', $organizationId)
            ->where('id', $type)
            ->firstOrFail();
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $validated['is_active'];
        $categoryIsActive = DB::connection('letter')->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->where('id', $record->category_id)
            ->value('is_active');

        if ($active && ! $categoryIsActive) {
            throw ValidationException::withMessages([
                'is_active' => __('Activate the category before activating this letter type.'),
            ]);
        }

        if ((bool) $record->is_active !== $active) {
            DB::connection('letter')->transaction(function () use (
                $request,
                $organizationId,
                $type,
                $record,
                $active,
            ): void {
                DB::connection('letter')->table('letter_types')
                    ->where('organization_id', $organizationId)
                    ->where('id', $type)
                    ->update(['is_active' => $active]);
                $this->audit(
                    $request,
                    $active ? 'letter.maintenance.type.activated' : 'letter.maintenance.type.deactivated',
                    'type',
                    $type,
                    ['before' => ['is_active' => (bool) $record->is_active], 'after' => ['is_active' => $active]],
                );
            });
        }

        return redirect()->route('maintenance.index')->with('status', $active
            ? __('Letter type activated.')
            : __('Letter type deactivated.'));
    }

    private function applyStatusFilter(Builder $query, string $status, string $column): void
    {
        if ($status === 'active') {
            $query->where($column, true);
        } elseif ($status === 'inactive') {
            $query->where($column, false);
        }
    }

    private function generatedCatalogIdentifier(
        string $table,
        string $organizationId,
        string $name,
        int $maxLength,
        string $fallback,
    ): string {
        $base = Str::slug($name);
        $base = rtrim(substr($base !== '' ? $base : $fallback, 0, $maxLength), '-');
        $base = $base !== '' ? $base : $fallback;
        $candidate = $base;
        $suffix = 2;

        while (DB::connection('letter')->table($table)
            ->where('organization_id', $organizationId)
            ->where('id', $candidate)
            ->exists()) {
            $suffixText = '-'.$suffix++;
            $candidate = rtrim(substr($base, 0, $maxLength - \strlen($suffixText)), '-').$suffixText;
        }

        return $candidate;
    }

    private function categoryTemplateCount(string $organizationId, string $categoryId): int
    {
        return DB::connection('letter')->table('letter_templates')
            ->where('organization_id', $organizationId)
            ->where(function (Builder $query) use ($organizationId, $categoryId): void {
                $query->where('category', $categoryId)
                    ->orWhereIn('letter_type_id', function ($typeQuery) use ($organizationId, $categoryId): void {
                        $typeQuery->select('id')
                            ->from('letter_types')
                            ->where('organization_id', $organizationId)
                            ->where('category_id', $categoryId);
                    });
            })
            ->count();
    }

    private function typeTemplateCount(string $organizationId, string $typeId): int
    {
        return DB::connection('letter')->table('letter_templates')
            ->where('organization_id', $organizationId)
            ->where('letter_type_id', $typeId)
            ->count();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function audit(Request $request, string $action, string $subjectType, string $subjectId, array $changes): void
    {
        $identity = $request->attributes->get('letter.identity');

        DB::connection('letter')->table('maintenance_audits')->insert([
            'id' => (string) Str::ulid(),
            'organization_id' => $identity['organization']['id'],
            'actor_user_id' => $identity['user']['id'],
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function organizationId(Request $request): string
    {
        $identity = $request->attributes->get('letter.identity');

        return $identity['organization']['id'];
    }
}
