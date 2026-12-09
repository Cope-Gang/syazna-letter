<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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

        DB::connection('letter')->table('letter_type_categories')->insert([
            ['id' => 'recruitment-onboarding', 'name' => 'Recruitment & onboarding', 'sort_order' => 1],
            ['id' => 'employment-changes', 'name' => 'Employment & position changes', 'sort_order' => 2],
            ['id' => 'conduct-performance', 'name' => 'Conduct & performance', 'sort_order' => 3],
            ['id' => 'compensation-benefits', 'name' => 'Compensation & benefits', 'sort_order' => 4],
            ['id' => 'employee-administration', 'name' => 'Employee administration', 'sort_order' => 5],
            ['id' => 'internship', 'name' => 'Internship', 'sort_order' => 6],
        ]);

        $types = [
            ['id' => 'offer', 'category_id' => 'recruitment-onboarding', 'name' => 'Offer'],
            ['id' => 'warning', 'category_id' => 'conduct-performance', 'name' => 'Warning'],
            ['id' => 'confirmation', 'category_id' => 'employment-changes', 'name' => 'Confirmation'],
            ['id' => 'termination', 'category_id' => 'employment-changes', 'name' => 'Termination'],
            ['id' => 'panggilan-di', 'category_id' => 'conduct-performance', 'name' => 'Panggilan DI'],
            ['id' => 'gantung-tugas', 'category_id' => 'conduct-performance', 'name' => 'Gantung Tugas'],
            ['id' => 'acceptance', 'category_id' => 'recruitment-onboarding', 'name' => 'Acceptance'],
            ['id' => 'contract-non-renewal', 'category_id' => 'employment-changes', 'name' => 'Makluman Tidak Sambung Contract'],
            ['id' => 'position-change', 'category_id' => 'employment-changes', 'name' => 'Tukar Jawatan'],
            ['id' => 'work-location-change', 'category_id' => 'employment-changes', 'name' => 'Tukar Lokasi Kerja'],
            ['id' => 'show-cause', 'category_id' => 'conduct-performance', 'name' => 'Show Cause'],
            ['id' => 'retirement-information', 'category_id' => 'employment-changes', 'name' => 'Maklumat Persaraan'],
            ['id' => 'bank-account-opening', 'category_id' => 'employee-administration', 'name' => 'Pembukaan Account Bank'],
            ['id' => 'employment-verification', 'category_id' => 'employee-administration', 'name' => 'Pengesahan Bekerja'],
            ['id' => 'notice-indemnity', 'category_id' => 'compensation-benefits', 'name' => 'Ganti Rugi Notis'],
            ['id' => 'loan-extension', 'category_id' => 'compensation-benefits', 'name' => 'Perlanjutan Pinjaman'],
            ['id' => 'letter-of-authority', 'category_id' => 'employee-administration', 'name' => 'Wakil Kuasa'],
            ['id' => 'return-to-work', 'category_id' => 'employment-changes', 'name' => 'Panggilan Semula Bekerja'],
            ['id' => 'pip', 'category_id' => 'conduct-performance', 'name' => 'PIP'],
            ['id' => 'pip-completion', 'category_id' => 'conduct-performance', 'name' => 'Tamat PIP'],
            ['id' => 'allowance-withdrawal', 'category_id' => 'compensation-benefits', 'name' => 'Penarikan Elaun'],
            ['id' => 'allowance-grant', 'category_id' => 'compensation-benefits', 'name' => 'Pemberian Elaun'],
            ['id' => 'salary-increase', 'category_id' => 'compensation-benefits', 'name' => 'Kenaikan Gaji'],
            ['id' => 'promotion', 'category_id' => 'employment-changes', 'name' => 'Kenaikan Pangkat'],
            ['id' => 'demotion', 'category_id' => 'employment-changes', 'name' => 'Penurunan Pangkat'],
            ['id' => 'acting-appointment', 'category_id' => 'employment-changes', 'name' => 'Pemangku'],
            ['id' => 'position-confirmation', 'category_id' => 'employment-changes', 'name' => 'Pengesahan Jawatan'],
            ['id' => 'intern-acceptance', 'category_id' => 'internship', 'name' => 'Penerimaan Intern'],
            ['id' => 'intern-termination', 'category_id' => 'internship', 'name' => 'Termination Intern'],
        ];
        foreach ($types as $index => $type) {
            $types[$index]['sort_order'] = $index + 1;
        }
        DB::connection('letter')->table('letter_types')->insert($types);

        Schema::connection('letter')->table('letter_templates', function (Blueprint $table): void {
            $table->string('letter_type_id', 60)->nullable()->after('category');
            $table->index(['organization_id', 'letter_type_id', 'status'], 'letter_templates_org_type_status_index');
            $table->foreign('letter_type_id')
                ->references('id')
                ->on('letter_types')
                ->nullOnDelete();
        });

        foreach ($types as $type) {
            DB::connection('letter')->table('letter_templates')
                ->whereNull('letter_type_id')
                ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($type['name'], 'UTF-8')])
                ->update(['letter_type_id' => $type['id']]);
        }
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
