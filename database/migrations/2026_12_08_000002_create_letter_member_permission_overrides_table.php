<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_member_permission_overrides', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('membership_id', 26);
            $table->string('permission', 100);
            $table->boolean('allowed');
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
            $table->unique(
                ['organization_id', 'membership_id', 'permission'],
                'letter_member_permission_overrides_unique',
            );
            $table->index(
                ['organization_id', 'membership_id'],
                'letter_member_permission_overrides_org_member_index',
            );
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('letter_member_permission_overrides');
    }
};
