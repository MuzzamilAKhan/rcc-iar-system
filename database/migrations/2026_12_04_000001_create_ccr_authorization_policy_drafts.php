<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_authorization_policy_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('change_control_record_id')->unique();
            $table->foreign('change_control_record_id', 'ccr_auth_policy_ccr_fk')->references('id')->on('change_control_records')->restrictOnDelete();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->string('sop_identifier', 120);
            $table->string('sop_revision', 80);
            $table->text('approval_authorities');
            $table->text('independence_rules');
            $table->text('required_evidence');
            $table->text('market_release_rules');
            $table->text('reassessment_triggers');
            $table->unsignedBigInteger('drafted_by_user_id');
            $table->foreign('drafted_by_user_id', 'ccr_auth_policy_author_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_authorization_policy_drafts');
    }
};
