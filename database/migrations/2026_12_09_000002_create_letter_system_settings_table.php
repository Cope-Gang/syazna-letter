<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_system_settings', function (Blueprint $table): void {
            $table->string('setting_key', 100)->primary();
            $table->string('setting_value', 255);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('letter_system_settings');
    }
};
