<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('letter');
        if (! $schema->hasColumn('letter_templates', 'scope')) {
            $schema->table('letter_templates', function (Blueprint $table): void {
                $table->string('scope', 24)->default('all')->after('sub_organization_id');
            });
        }

        DB::connection('letter')->table('letter_templates')
            ->whereNotNull('sub_organization_id')
            ->update(['scope' => 'sub_organization']);

        if (! $schema->hasIndex('letter_templates', 'letter_templates_org_scope_status_index')) {
            $schema->table('letter_templates', function (Blueprint $table): void {
                $table->index(
                    ['organization_id', 'scope', 'status', 'updated_at'],
                    'letter_templates_org_scope_status_index',
                );
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('letter');
        if ($schema->hasIndex('letter_templates', 'letter_templates_org_scope_status_index')) {
            $schema->table('letter_templates', function (Blueprint $table): void {
                $table->dropIndex('letter_templates_org_scope_status_index');
            });
        }
        if ($schema->hasColumn('letter_templates', 'scope')) {
            $schema->table('letter_templates', function (Blueprint $table): void {
                $table->dropColumn('scope');
            });
        }
    }
};
