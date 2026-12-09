<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('letter')->create('letter_requests', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('template_id', 26);
            $table->char('template_version_id', 26);
            $table->char('requester_user_id', 26);
            $table->char('requester_membership_id', 26);
            $table->string('recipient_name_snapshot')->nullable();
            $table->json('field_values');
            $table->mediumText('header_html_snapshot')->nullable();
            $table->mediumText('body_html_snapshot');
            $table->mediumText('footer_html_snapshot')->nullable();
            $table->string('status', 20)->default('pending');
            $table->char('generated_letter_id', 26)->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'requester_user_id', 'created_at'], 'letter_requests_requester_created_idx');
            $table->index(['organization_id', 'status', 'submitted_at'], 'letter_requests_status_submitted_idx');
        });

        Schema::connection('letter')->create('letter_request_approvers', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('request_id', 26);
            $table->char('approver_user_id', 26);
            $table->char('approver_membership_id', 26)->nullable();
            $table->string('source', 32);
            $table->string('status', 20)->default('pending');
            $table->text('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'request_id', 'approver_user_id'], 'letter_request_approvers_unique');
            $table->index(['organization_id', 'approver_user_id', 'status'], 'letter_request_approvers_inbox_idx');
        });

        Schema::connection('letter')->create('letter_member_approval_settings', function (Blueprint $table): void {
            $table->char('id', 26)->primary();
            $table->char('organization_id', 26);
            $table->char('membership_id', 26);
            $table->boolean('allow_self_approval')->default(false);
            $table->char('updated_by_user_id', 26)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'membership_id'], 'letter_member_approval_settings_unique');
        });

        Schema::connection('letter')->table('generated_letters', function (Blueprint $table): void {
            $table->char('request_id', 26)->nullable();
            $table->unique(['organization_id', 'request_id'], 'generated_letters_request_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('letter')->table('generated_letters', function (Blueprint $table): void {
            $table->dropUnique('generated_letters_request_unique');
            $table->dropColumn('request_id');
        });

        Schema::connection('letter')->dropIfExists('letter_member_approval_settings');
        Schema::connection('letter')->dropIfExists('letter_request_approvers');
        Schema::connection('letter')->dropIfExists('letter_requests');
    }
};
