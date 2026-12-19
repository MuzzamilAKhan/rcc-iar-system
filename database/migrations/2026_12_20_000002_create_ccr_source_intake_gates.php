<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_source_intake_gates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_version_id')->constrained('ccr_kb_document_versions')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('declared_rights', 32);
            $table->string('handling_class', 32);
            $table->string('processing_boundary', 32);
            $table->string('storage_policy', 32);
            $table->char('request_sha256', 64);
            $table->string('status', 32)->default('submitted');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewer_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('review_decision', 32)->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique('kb_version_id', 'ccr16_kb_once');
            $table->index(['reviewer_user_id','status'], 'ccr16_reviewer_status');
        });
    }
    public function down(): void { Schema::dropIfExists('ccr_source_intake_gates'); }
};
