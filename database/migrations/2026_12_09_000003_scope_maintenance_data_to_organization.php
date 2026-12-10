<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORY_TABLE = 'letter_type_categories_organization_scoped';

    private const TYPE_TABLE = 'letter_types_organization_scoped';

    private const SETTINGS_TABLE = 'letter_system_settings_organization_scoped';

    public function up(): void
    {
        $letter = DB::connection('letter');
        $schema = Schema::connection('letter');
        $organizationIds = $this->organizationIds();
        $categories = $letter->table('letter_type_categories')
            ->orderBy('id')
            ->get(['id', 'name', 'sort_order', 'is_active']);
        $types = $letter->table('letter_types')
            ->orderBy('id')
            ->get(['id', 'category_id', 'name', 'sort_order', 'is_active']);
        $settings = $letter->table('letter_system_settings')
            ->orderBy('setting_key')
            ->get(['setting_key', 'setting_value', 'updated_by_user_id', 'updated_at']);

        if ($organizationIds->isEmpty()
            && ($categories->isNotEmpty() || $types->isNotEmpty() || $settings->isNotEmpty())) {
            throw new RuntimeException('Maintenance data cannot be scoped because no organizations were found.');
        }

        foreach ([self::CATEGORY_TABLE, self::TYPE_TABLE, self::SETTINGS_TABLE] as $table) {
            if ($schema->hasTable($table)) {
                throw new RuntimeException("Temporary migration table {$table} already exists.");
            }
        }

        $schema->create(self::CATEGORY_TABLE, function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('id', 40);
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->primary(['organization_id', 'id']);
        });

        $schema->create(self::TYPE_TABLE, function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('id', 60);
            $table->string('category_id', 40);
            $table->string('name', 160);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->primary(['organization_id', 'id']);
            $table->index(
                ['organization_id', 'category_id', 'sort_order'],
                'letter_types_org_category_sort_index',
            );
        });

        $schema->create(self::SETTINGS_TABLE, function (Blueprint $table): void {
            $table->char('organization_id', 26);
            $table->string('setting_key', 100);
            $table->string('setting_value', 255);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary(['organization_id', 'setting_key']);
        });

        foreach ($organizationIds as $organizationId) {
            $categoryRows = $categories->map(fn (object $category): array => [
                'organization_id' => $organizationId,
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'is_active' => $category->is_active,
            ])->all();

            if ($categoryRows !== []) {
                $letter->table(self::CATEGORY_TABLE)->insert($categoryRows);
            }

            $typeRows = $types->map(fn (object $type): array => [
                'organization_id' => $organizationId,
                'id' => $type->id,
                'category_id' => $type->category_id,
                'name' => $type->name,
                'sort_order' => $type->sort_order,
                'is_active' => $type->is_active,
            ])->all();

            if ($typeRows !== []) {
                $letter->table(self::TYPE_TABLE)->insert($typeRows);
            }

            $settingRows = $settings->map(fn (object $setting): array => [
                'organization_id' => $organizationId,
                'setting_key' => $setting->setting_key,
                'setting_value' => $setting->setting_value,
                'updated_by_user_id' => $setting->updated_by_user_id,
                'updated_at' => $setting->updated_at,
            ])->all();

            if ($settingRows !== []) {
                $letter->table(self::SETTINGS_TABLE)->insert($settingRows);
            }
        }

        $schema->table('letter_templates', function (Blueprint $table): void {
            $table->dropForeign('letter_templates_letter_type_id_foreign');
        });
        $schema->drop('letter_types');
        $schema->drop('letter_type_categories');
        $schema->rename(self::CATEGORY_TABLE, 'letter_type_categories');
        $schema->rename(self::TYPE_TABLE, 'letter_types');

        $schema->table('letter_types', function (Blueprint $table): void {
            $table->foreign(['organization_id', 'category_id'], 'letter_types_org_category_foreign')
                ->references(['organization_id', 'id'])
                ->on('letter_type_categories')
                ->cascadeOnDelete();
        });
        $schema->table('letter_templates', function (Blueprint $table): void {
            $table->foreign(['organization_id', 'letter_type_id'], 'letter_templates_org_type_foreign')
                ->references(['organization_id', 'id'])
                ->on('letter_types')
                ->restrictOnDelete();
        });

        $schema->drop('letter_system_settings');
        $schema->rename(self::SETTINGS_TABLE, 'letter_system_settings');
        $schema->table('maintenance_audits', function (Blueprint $table): void {
            $table->char('organization_id', 26)->nullable()->after('id');
            $table->index(['organization_id', 'created_at'], 'maintenance_audits_org_created_index');
        });
    }

    public function down(): void
    {
        $letter = DB::connection('letter');
        $schema = Schema::connection('letter');
        $organizationIds = $letter->table('letter_type_categories')
            ->distinct()
            ->orderBy('organization_id')
            ->pluck('organization_id')
            ->merge(
                $letter->table('letter_system_settings')
                    ->distinct()
                    ->pluck('organization_id'),
            )
            ->unique()
            ->values();
        $baseline = null;
        $baselineOrganizationId = null;

        foreach ($organizationIds as $organizationId) {
            $signature = $this->organizationDataSignature((string) $organizationId);

            if ($baseline !== null && $signature !== $baseline) {
                throw new LogicException('Organization-specific Maintenance data cannot be safely merged into global settings.');
            }

            $baseline = $signature;
            $baselineOrganizationId ??= (string) $organizationId;
        }

        $categories = $baselineOrganizationId === null
            ? collect()
            : $letter->table('letter_type_categories')
                ->where('organization_id', $baselineOrganizationId)
                ->orderBy('id')
                ->get(['id', 'name', 'sort_order', 'is_active']);
        $types = $baselineOrganizationId === null
            ? collect()
            : $letter->table('letter_types')
                ->where('organization_id', $baselineOrganizationId)
                ->orderBy('id')
                ->get(['id', 'category_id', 'name', 'sort_order', 'is_active']);
        $settings = $baselineOrganizationId === null
            ? collect()
            : $letter->table('letter_system_settings')
                ->where('organization_id', $baselineOrganizationId)
                ->orderBy('setting_key')
                ->get(['setting_key', 'setting_value', 'updated_by_user_id', 'updated_at']);

        $schema->create(self::CATEGORY_TABLE, function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
        });
        $schema->create(self::TYPE_TABLE, function (Blueprint $table): void {
            $table->string('id', 60)->primary();
            $table->string('category_id', 40);
            $table->string('name', 160);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->index(['category_id', 'sort_order']);
        });
        $schema->create(self::SETTINGS_TABLE, function (Blueprint $table): void {
            $table->string('setting_key', 100)->primary();
            $table->string('setting_value', 255);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        if ($categories->isNotEmpty()) {
            $letter->table(self::CATEGORY_TABLE)->insert($categories->map(fn (object $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
                'is_active' => $category->is_active,
            ])->all());
        }
        if ($types->isNotEmpty()) {
            $letter->table(self::TYPE_TABLE)->insert($types->map(fn (object $type): array => [
                'id' => $type->id,
                'category_id' => $type->category_id,
                'name' => $type->name,
                'sort_order' => $type->sort_order,
                'is_active' => $type->is_active,
            ])->all());
        }
        if ($settings->isNotEmpty()) {
            $letter->table(self::SETTINGS_TABLE)->insert($settings->map(fn (object $setting): array => [
                'setting_key' => $setting->setting_key,
                'setting_value' => $setting->setting_value,
                'updated_by_user_id' => $setting->updated_by_user_id,
                'updated_at' => $setting->updated_at,
            ])->all());
        }

        $schema->table('letter_templates', function (Blueprint $table): void {
            $table->dropForeign('letter_templates_org_type_foreign');
        });
        $schema->table('letter_types', function (Blueprint $table): void {
            $table->dropForeign('letter_types_org_category_foreign');
        });
        $schema->drop('letter_types');
        $schema->drop('letter_type_categories');
        $schema->rename(self::CATEGORY_TABLE, 'letter_type_categories');
        $schema->rename(self::TYPE_TABLE, 'letter_types');
        $schema->table('letter_types', function (Blueprint $table): void {
            $table->foreign('category_id', 'letter_types_category_foreign')
                ->references('id')
                ->on('letter_type_categories')
                ->cascadeOnDelete();
        });
        $schema->table('letter_templates', function (Blueprint $table): void {
            $table->foreign('letter_type_id', 'letter_templates_letter_type_id_foreign')
                ->references('id')
                ->on('letter_types')
                ->nullOnDelete();
        });

        $schema->drop('letter_system_settings');
        $schema->rename(self::SETTINGS_TABLE, 'letter_system_settings');
        $schema->table('maintenance_audits', function (Blueprint $table): void {
            $table->dropIndex('maintenance_audits_org_created_index');
            $table->dropColumn('organization_id');
        });
    }

    /**
     * @return Collection<int, string>
     */
    private function organizationIds(): Collection
    {
        $letter = DB::connection('letter');
        $organizationIds = DB::connection('core')->table('organizations')->pluck('id');

        foreach ([
            'letter_templates',
            'generated_letters',
            'letter_requests',
            'audit_logs',
            'letter_member_permission_overrides',
            'letter_member_approval_settings',
        ] as $table) {
            if (Schema::connection('letter')->hasTable($table)) {
                $organizationIds = $organizationIds->merge(
                    $letter->table($table)->distinct()->pluck('organization_id'),
                );
            }
        }

        return $organizationIds
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();
    }

    private function organizationDataSignature(string $organizationId): string
    {
        $letter = DB::connection('letter');
        $categories = $letter->table('letter_type_categories')
            ->where('organization_id', $organizationId)
            ->orderBy('id')
            ->get(['id', 'name', 'sort_order', 'is_active'])
            ->all();
        $types = $letter->table('letter_types')
            ->where('organization_id', $organizationId)
            ->orderBy('id')
            ->get(['id', 'category_id', 'name', 'sort_order', 'is_active'])
            ->all();
        $settings = $letter->table('letter_system_settings')
            ->where('organization_id', $organizationId)
            ->orderBy('setting_key')
            ->get(['setting_key', 'setting_value', 'updated_by_user_id', 'updated_at'])
            ->all();

        return json_encode([$categories, $types, $settings], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
};
