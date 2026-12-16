<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $letterSchema = Schema::connection('letter');
        if (! $letterSchema->hasTable('letter_entity_codes')) {
            $letterDriver = DB::connection('letter')->getDriverName();
            $letterSchema->create('letter_entity_codes', function (Blueprint $table) use ($letterDriver): void {
                $table->string('entity_type', 32);
                $table->char('entity_id', 26);
                $code = $table->string('code', 512);
                if (\in_array($letterDriver, ['mysql', 'mariadb'], true)) {
                    $code->collation('utf8mb4_bin');
                }
                $table->timestamp('created_at')->nullable();
                $table->primary(['entity_type', 'entity_id']);
                $table->unique('code', 'letter_entity_codes_code_unique');
            });
        }

        if (! $letterSchema->hasTable('letter_entity_code_allocator')) {
            $letterSchema->create('letter_entity_code_allocator', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->timestamp('created_at')->nullable();
            });
        }

        $letter = DB::connection('letter');
        if (! $letter->table('letter_entity_code_allocator')->where('id', 1)->exists()) {
            $letter->table('letter_entity_code_allocator')->insert([
                'id' => 1,
                'created_at' => now(),
            ]);
        }

        if (! Schema::connection('core')->hasTable('letter_entity_codes')) {
            return;
        }

        $core = DB::connection('core');
        $letter->transaction(function () use ($core, $letter): void {
            foreach ($core->table('letter_entity_codes')->get(['entity_type', 'entity_id', 'code', 'created_at']) as $entity) {
                $existing = $letter->table('letter_entity_codes')
                    ->where('entity_type', $entity->entity_type)
                    ->where('entity_id', $entity->entity_id)
                    ->first(['code']);

                if ($existing !== null) {
                    if ((string) $existing->code !== (string) $entity->code) {
                        throw new RuntimeException('An entity has different reference codes in the Core and Letter databases.');
                    }

                    continue;
                }

                $letter->table('letter_entity_codes')->insert([
                    'entity_type' => $entity->entity_type,
                    'entity_id' => $entity->entity_id,
                    'code' => $entity->code,
                    'created_at' => $entity->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->dropIfExists('letter_entity_code_allocator');
        Schema::connection('letter')->dropIfExists('letter_entity_codes');
    }
};
