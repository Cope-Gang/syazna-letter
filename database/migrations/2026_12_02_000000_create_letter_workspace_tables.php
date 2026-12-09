<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_templates', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('category', 32);
            $table->string('tag', 80)->nullable();
            $table->string('status', 20)->default('draft');
            $table->char('created_by_user_id', 26)->nullable();
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'status', 'updated_at']);
            $table->index(['organization_id', 'category', 'status']);
        });

        Schema::connection('letter')->create('letter_template_versions', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('template_id', 26);
            $table->unsignedInteger('version_no');
            $table->string('status', 20)->default('draft');
            $table->json('fields');
            $table->json('font_sizes')->nullable();
            $table->mediumText('header_html')->nullable();
            $table->mediumText('body_html');
            $table->mediumText('footer_html')->nullable();
            $table->char('created_by_user_id', 26)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unique(['organization_id', 'template_id', 'id']);
            $table->unique(['organization_id', 'template_id', 'version_no']);
            $table->index(['organization_id', 'template_id', 'status']);
            $table->foreign(['organization_id', 'template_id'])
                ->references(['organization_id', 'id'])
                ->on('letter_templates')
                ->cascadeOnDelete();
        });

        Schema::connection('letter')->create('audit_logs', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('actor_user_id', 26)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->char('subject_id', 26)->nullable();
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('audit_logs');
        Schema::connection('letter')->dropIfExists('letter_template_versions');
        Schema::connection('letter')->dropIfExists('letter_templates');
    }
};
