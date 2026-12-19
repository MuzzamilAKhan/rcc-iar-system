<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_kb_synthetic_excerpts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('kb_version_id');
            $table->string('locator', 100);
            $table->text('excerpt_text');
            $table->char('content_sha256', 64);
            $table->string('jurisdiction', 24);
            $table->string('area_code', 40)->nullable();
            $table->string('status', 24)->default('submitted');
            $table->unsignedBigInteger('created_by_user_id');
            $table->unsignedBigInteger('reviewer_user_id');
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->unique(['kb_version_id', 'locator'], 'ccr_kb_excerpt_locator_uq');
            $table->index(['kb_version_id', 'status'], 'ccr_kb_excerpt_version_status_idx');
            $table->foreign('kb_version_id', 'ccr_kb_excerpt_version_fk')->references('id')->on('ccr_kb_document_versions')->restrictOnDelete();
            $table->foreign('created_by_user_id', 'ccr_kb_excerpt_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewer_user_id', 'ccr_kb_excerpt_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewed_by_user_id', 'ccr_kb_excerpt_decider_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_kb_synthetic_excerpts');
    }
};
