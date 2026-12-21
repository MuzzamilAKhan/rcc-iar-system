<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_private_synthetic_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kb_version_id')->constrained('ccr_kb_document_versions')->restrictOnDelete();
            $table->foreignId('intake_gate_id')->constrained('ccr_source_intake_gates')->restrictOnDelete();
            $table->string('storage_path', 128)->unique();
            $table->char('plaintext_sha256', 64);
            $table->unsignedInteger('plaintext_bytes');
            $table->string('status', 24)->default('stored_synthetic');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique('kb_version_id', 'ccr17_version_once');
        });
    }
    public function down(): void { Schema::dropIfExists('ccr_private_synthetic_files'); }
};
