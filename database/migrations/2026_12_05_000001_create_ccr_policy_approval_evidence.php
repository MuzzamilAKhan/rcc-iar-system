<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_policy_approval_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('change_control_record_id')->unique()->constrained('change_control_records')->restrictOnDelete();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('policy_revision_snapshot');
            $table->string('approved_sop_reference', 160);
            $table->string('approved_sop_revision', 80);
            $table->string('approval_record_reference', 160);
            $table->string('approval_authority', 160);
            $table->date('source_approval_date');
            $table->text('evidence_scope_and_limitations');
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('submitted_revision')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->unsignedInteger('verified_revision')->nullable();
            $table->text('verification_comment')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ccr_policy_approval_evidence');
    }
};
