<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_action_implementation_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('action_id')->unique();
            $table->foreign('action_id', 'ccr_impl_plan_action_fk')->references('id')->on('ccr_actions')->restrictOnDelete();
            $table->text('implementation_steps');
            $table->text('verification_criteria');
            $table->text('rollback_plan');
            $table->text('dependency_notes');
            $table->text('market_restrictions');
            $table->date('proposed_start_date')->nullable();
            $table->date('target_end_date')->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by_user_id');
            $table->foreign('updated_by_user_id', 'ccr_impl_plan_author_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ccr_action_implementation_plans'); }
};
