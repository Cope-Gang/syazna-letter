<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_type_categories', function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::connection('letter')->create('letter_types', function (Blueprint $table): void {
            $table->string('id', 60)->primary();
            $table->string('category_id', 40);
            $table->string('name', 160);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->index(['category_id', 'sort_order']);
            $table->foreign('category_id')
                ->references('id')
                ->on('letter_type_categories')
                ->cascadeOnDelete();
        });

        Schema::connection('letter')->table('letter_templates', function (Blueprint $table): void {
            $table->string('letter_type_id', 60)->nullable()->after('category');
            $table->index(['organization_id', 'letter_type_id', 'status'], 'letter_templates_org_type_status_index');
            $table->foreign('letter_type_id')
                ->references('id')
                ->on('letter_types')
                ->nullOnDelete();
        });

    }

    public function down(): void
    {
        Schema::connection('letter')->table('letter_templates', function (Blueprint $table): void {
            $table->dropForeign(['letter_type_id']);
            $table->dropIndex('letter_templates_org_type_status_index');
            $table->dropColumn('letter_type_id');
        });
        Schema::connection('letter')->dropIfExists('letter_types');
        Schema::connection('letter')->dropIfExists('letter_type_categories');
    }
};
