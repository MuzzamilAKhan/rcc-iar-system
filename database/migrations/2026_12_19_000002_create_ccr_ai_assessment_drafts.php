<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_ai_assessment_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ccr_sme_assignment_id');
            $table->foreign('ccr_sme_assignment_id', 'ccr_ai_assn_fk')->references('id')->on('ccr_sme_assignments')->restrictOnDelete();
            $table->foreignId('created_by_user_id');
            $table->foreign('created_by_user_id', 'ccr_ai_author_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('mode', 24); // simulated or openai_synthetic
            $table->string('model_identifier', 100);
            $table->string('prompt_version', 40)->default('synthetic-v1');
            $table->string('status', 24)->default('draft'); // draft/submitted/reviewed/returned
            $table->string('suggested_answer', 20);
            $table->string('suggested_conclusion', 40);
            $table->text('suggested_rationale');
            $table->text('suggested_actions');
            $table->string('evidence_state', 32)->default('NO_VERIFIED_CITATIONS');
            $table->string('human_answer', 20)->nullable();
            $table->string('human_conclusion', 40)->nullable();
            $table->text('human_rationale')->nullable();
            $table->text('human_actions')->nullable();
            $table->text('human_notes')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable();
            $table->foreign('reviewed_by_user_id', 'ccr_ai_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->index(['ccr_sme_assignment_id','status'], 'ccr_ai_assn_status_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('ccr_ai_assessment_drafts'); }
};
