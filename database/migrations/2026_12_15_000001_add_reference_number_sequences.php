<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('letter');
        if (! $schema->hasColumn('generated_letters', 'reference_number')) {
            $schema->table('generated_letters', function (Blueprint $table): void {
                $table->string('reference_number', 320)->nullable();
            });
        }

        if (! $schema->hasIndex('generated_letters', 'generated_letters_org_reference_number_unique')) {
            $schema->table('generated_letters', function (Blueprint $table): void {
                $table->unique(
                    ['organization_id', 'reference_number'],
                    'generated_letters_org_reference_number_unique',
                );
            });
        }

        if (! $schema->hasTable('letter_reference_sequences')) {
            $schema->create('letter_reference_sequences', function (Blueprint $table): void {
                $table->char('id', 26)->primary();
                $table->char('organization_id', 26);
                $table->string('scope_key', 64);
                $table->unsignedSmallInteger('issue_year');
                $table->unsignedBigInteger('current_value')->default(0);
                $table->timestamp('created_at')->nullable();
                $table->unique(
                    ['organization_id', 'scope_key', 'issue_year'],
                    'letter_reference_sequences_scope_year_unique',
                );
            });
        }
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('letter_reference_sequences');

        $schema = Schema::connection('letter');
        if ($schema->hasIndex('generated_letters', 'generated_letters_org_reference_number_unique')) {
            $schema->table('generated_letters', function (Blueprint $table): void {
                $table->dropUnique('generated_letters_org_reference_number_unique');
            });
        }
        if ($schema->hasColumn('generated_letters', 'reference_number')) {
            $schema->table('generated_letters', function (Blueprint $table): void {
                $table->dropColumn('reference_number');
            });
        }
    }
};
