<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_template_upload_chunks', function (Blueprint $table): void {
            $table->uuid('upload_id');
            $table->unsignedSmallInteger('chunk_index');
            $table->unsignedSmallInteger('chunk_count');
            $table->string('content_type', 16);
            $table->char('organization_id', 26);
            $table->char('uploaded_by_user_id', 26);
            $table->binary('chunk_data');
            $table->dateTime('created_at');
            $table->dateTime('expires_at');
            $table->primary(['upload_id', 'chunk_index'], 'letter_template_upload_chunks_pk');
            $table->index('expires_at', 'letter_template_upload_chunks_expiry_idx');
            $table->index(
                ['organization_id', 'uploaded_by_user_id', 'upload_id'],
                'letter_template_upload_chunks_owner_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('letter_template_upload_chunks');
    }
};
