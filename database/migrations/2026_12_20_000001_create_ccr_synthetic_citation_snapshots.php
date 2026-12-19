<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_synthetic_citation_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('draft_id');
            $table->unsignedBigInteger('claim_id');
            $table->unsignedBigInteger('excerpt_id');
            $table->unsignedBigInteger('kb_version_id');
            $table->string('document_code', 80);
            $table->unsignedInteger('document_version');
            $table->string('claim_slot', 32);
            $table->string('reference_code', 64);
            $table->string('source_revision', 80);
            $table->string('jurisdiction', 24);
            $table->string('area_code', 40);
            $table->string('locator', 100);
            $table->char('source_sha256', 64);
            $table->char('snapshot_sha256', 64);
            $table->string('status', 32)->default('submitted');
            $table->unsignedBigInteger('created_by_user_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->unique('claim_id', 'ccr14_claim_once');
            $table->index(['draft_id', 'status'], 'ccr14_draft_status');
            $table->foreign('draft_id', 'ccr14_draft_fk')->references('id')->on('ccr_ai_assessment_drafts')->restrictOnDelete();
            $table->foreign('claim_id', 'ccr14_claim_fk')->references('id')->on('ccr_ai_evidence_claims')->restrictOnDelete();
            $table->foreign('excerpt_id', 'ccr14_excerpt_fk')->references('id')->on('ccr_kb_synthetic_excerpts')->restrictOnDelete();
            $table->foreign('kb_version_id', 'ccr14_kb_fk')->references('id')->on('ccr_kb_document_versions')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'ccr14_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewer_user_id', 'ccr14_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewed_by_user_id', 'ccr14_decider_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_synthetic_citation_snapshots');
    }
};
