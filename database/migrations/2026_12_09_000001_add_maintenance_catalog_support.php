<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->table('letter_type_categories', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::connection('letter')->table('letter_types', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::connection('letter')->create('maintenance_audits', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('actor_user_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100);
            $table->string('subject_id', 60);
            $table->json('changes');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id', 'created_at'], 'maintenance_audits_subject_index');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('maintenance_audits');

        Schema::connection('letter')->table('letter_types', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        Schema::connection('letter')->table('letter_type_categories', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
    }
};
