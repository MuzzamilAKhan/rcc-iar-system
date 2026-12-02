<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ccr_authorization_policy_drafts', function (Blueprint $table) {
            $table->unsignedBigInteger('reviewer_user_id')->nullable();
            $table->foreign('reviewer_user_id', 'ccr_auth_review_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedBigInteger('submitted_by_user_id')->nullable();
            $table->foreign('submitted_by_user_id', 'ccr_auth_review_submitter_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('submitted_revision')->nullable();
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->foreign('reviewed_by_user_id', 'ccr_auth_review_decider_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedInteger('reviewed_revision')->nullable();
            $table->text('review_comment')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('ccr_authorization_policy_drafts', function (Blueprint $table) {
            $table->dropForeign('ccr_auth_review_reviewer_fk');
            $table->dropForeign('ccr_auth_review_submitter_fk');
            $table->dropForeign('ccr_auth_review_decider_fk');
            $table->dropColumn(['reviewer_user_id','submitted_by_user_id','submitted_at','submitted_revision','reviewed_by_user_id','reviewed_at','reviewed_revision','review_comment']);
        });
    }
};
