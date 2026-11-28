<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_crb_boards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('change_control_record_id')->unique();
            $table->foreign('change_control_record_id', 'ccr_crb_board_ccr_fk')->references('id')->on('change_control_records')->restrictOnDelete();
            $table->unsignedTinyInteger('required_quorum');
            $table->string('governance_policy', 64)->default('provisional_crb_v1');
            $table->string('status', 32)->default('configuring');
            $table->unsignedBigInteger('configured_by_user_id');
            $table->foreign('configured_by_user_id', 'ccr_crb_board_admin_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('ccr_crb_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('board_id');
            $table->foreign('board_id', 'ccr_crb_member_board_fk')->references('id')->on('ccr_crb_boards')->restrictOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id', 'ccr_crb_member_user_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unsignedBigInteger('appointed_by_user_id');
            $table->foreign('appointed_by_user_id', 'ccr_crb_member_admin_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('participation', 32)->default('member');
            $table->timestamps();
            $table->unique(['board_id', 'user_id'], 'ccr_crb_member_unique');
        });
        Role::findOrCreate('crb-member', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_crb_members');
        Schema::dropIfExists('ccr_crb_boards');
    }
};
