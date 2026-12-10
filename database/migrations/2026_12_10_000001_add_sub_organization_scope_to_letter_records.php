<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('letter');
        $columns = [
            'letter_templates' => 'sub_organization_id',
            'letter_template_versions' => 'sub_organization_id',
            'generated_letters' => 'sub_organization_id',
            'audit_logs' => 'sub_organization_id',
        ];

        foreach ($columns as $tableName => $columnName) {
            if (! $schema->hasColumn($tableName, $columnName)) {
                $schema->table($tableName, function (Blueprint $table) use ($columnName): void {
                    $table->char($columnName, 26)->nullable()->after('organization_id');
                });
            }
        }

        $indexes = [
            'letter_templates' => [
                'letter_templates_org_sub_org_status_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'status',
                    'updated_at',
                ],
            ],
            'letter_template_versions' => [
                'letter_template_versions_org_sub_org_template_status_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'template_id',
                    'status',
                ],
            ],
            'generated_letters' => [
                'generated_letters_org_sub_org_generated_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'generated_at',
                ],
                'generated_letters_org_sub_org_recipient_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'recipient_membership_id',
                    'generated_at',
                ],
            ],
            'audit_logs' => [
                'audit_logs_org_sub_org_created_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'created_at',
                ],
                'audit_logs_org_sub_org_subject_index' => [
                    'organization_id',
                    'sub_organization_id',
                    'subject_type',
                    'subject_id',
                ],
            ],
        ];

        foreach ($indexes as $tableName => $tableIndexes) {
            foreach ($tableIndexes as $indexName => $columns) {
                if (! $schema->hasIndex($tableName, $indexName)) {
                    $schema->table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                        $table->index($columns, $indexName);
                    });
                }
            }
        }
    }

    public function down(): void
    {
        // These columns may predate the migration in databases provisioned from the SQL schema.
    }
};
