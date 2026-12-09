<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('generated_letters', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('template_id', 26);
            $table->char('template_version_id', 26);
            $table->char('recipient_membership_id', 26)->nullable();
            $table->char('created_by_user_id', 26)->nullable();
            $table->string('recipient_name_snapshot')->nullable();
            $table->longText('recipient_snapshot')->nullable();
            $table->longText('field_values');
            $table->string('output_format', 20)->default('pdf');
            $table->string('rendered_document_path', 500)->nullable();
            $table->char('document_sha256', 64)->nullable();
            $table->timestamp('generated_at');
            $table->timestamp('created_at')->nullable();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'generated_at']);
            $table->index(['organization_id', 'recipient_membership_id', 'generated_at']);
            $table->index(['organization_id', 'template_id', 'generated_at']);
            $table->foreign(['organization_id', 'template_id', 'template_version_id'])
                ->references(['organization_id', 'template_id', 'id'])
                ->on('letter_template_versions')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('generated_letters');
    }
};
