<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ccr_questionnaire_source_evidence', function (Blueprint $table) {
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users', 'id', 'ccr_qse_submitter_fk')->nullOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users', 'id', 'ccr_qse_reviewer_fk')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users', 'id', 'ccr_qse_reviewed_by_fk')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_comment')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('ccr_questionnaire_source_evidence', function (Blueprint $table) {
            $table->dropForeign('ccr_qse_submitter_fk');
            $table->dropForeign('ccr_qse_reviewer_fk');
            $table->dropForeign('ccr_qse_reviewed_by_fk');
            $table->dropColumn(['submitted_by_user_id','reviewer_user_id','submitted_at','reviewed_by_user_id','reviewed_at','review_comment']);
        });
    }
};
