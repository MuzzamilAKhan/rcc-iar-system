<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_kb_document_versions', function (Blueprint $table) {
            $table->id();
            $table->string('document_code', 80);
            $table->unsignedInteger('version');
            $table->string('title', 160);
            $table->string('document_type', 32);
            $table->string('source_identifier', 160);
            $table->string('source_revision', 80);
            $table->string('jurisdiction', 32);
            $table->string('area_code', 40)->nullable();
            $table->string('confidentiality', 32);
            $table->string('rights_basis', 32)->default('not_recorded');
            $table->string('access_scope', 32)->default('admin_qa_only');
            $table->string('repository_reference', 160);
            $table->string('status', 32)->default('draft');
            $table->foreignId('created_by_user_id');
            $table->foreignId('submitted_by_user_id')->nullable();
            $table->foreignId('reviewer_user_id')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->unique(['document_code', 'version'], 'ccr_kb_code_version_uq');
            $table->index(['status', 'jurisdiction'], 'ccr_kb_status_juris_idx');
            $table->foreign('created_by_user_id', 'ccr_kb_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('submitted_by_user_id', 'ccr_kb_submitter_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewer_user_id', 'ccr_kb_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('reviewed_by_user_id', 'ccr_kb_decider_fk')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_kb_document_versions');
    }
};
