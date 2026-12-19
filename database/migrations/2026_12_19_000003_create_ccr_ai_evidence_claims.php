<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_ai_evidence_claims', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('draft_id');
            $table->foreign('draft_id', 'ccr_aec_draft_fk')->references('id')->on('ccr_ai_assessment_drafts')->restrictOnDelete();
            $table->unsignedBigInteger('recorded_by_user_id');
            $table->foreign('recorded_by_user_id', 'ccr_aec_author_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('claim_slot', 32); // human_rationale or human_actions
            $table->string('source_class', 32); // synthetic_test_reference only
            $table->string('reference_code', 64);
            $table->string('source_revision', 40);
            $table->string('jurisdiction', 24);
            $table->string('locator', 100); // fictional locator, never a URL or path
            $table->string('status', 32)->default('submitted'); // submitted/metadata_checked/returned
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->foreign('reviewed_by_user_id', 'ccr_aec_review_fk')->references('id')->on('users')->restrictOnDelete();
            $table->text('review_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['draft_id', 'claim_slot', 'reference_code'], 'ccr_aec_claim_ref_uq');
            $table->index(['draft_id', 'status'], 'ccr_aec_draft_status_idx');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ccr_ai_evidence_claims');
    }
};
