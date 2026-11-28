<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_qa_preapprovals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('change_control_record_id')->unique();
            $table->foreign('change_control_record_id','ccr_qa_ccr_fk')->references('id')->on('change_control_records')->restrictOnDelete();
            $table->unsignedBigInteger('reviewer_user_id');
            $table->foreign('reviewer_user_id','ccr_qa_reviewer_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedBigInteger('assigned_by_user_id');
            $table->foreign('assigned_by_user_id','ccr_qa_assigner_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('status', 32)->default('assigned');
            $table->string('snapshot_hash',64)->nullable();
            $table->unsignedBigInteger('submitted_by_user_id')->nullable();
            $table->foreign('submitted_by_user_id','ccr_qa_submitter_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('decided_by_user_id')->nullable();
            $table->foreign('decided_by_user_id','ccr_qa_decider_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_comment')->nullable();
            $table->timestamps();
        });
        // Register role without changing existing accounts or synchronizing other role permissions.
        \Spatie\Permission\Models\Role::findOrCreate('qa-reviewer', 'web');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void { Schema::dropIfExists('ccr_qa_preapprovals'); }
};
