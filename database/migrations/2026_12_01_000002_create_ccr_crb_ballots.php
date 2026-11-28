<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_crb_ballots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('board_id')->unique();
            $table->foreign('board_id', 'ccr_crb_ballot_board_fk')->references('id')->on('ccr_crb_boards')->restrictOnDelete();
            $table->unsignedBigInteger('opened_by_user_id');
            $table->foreign('opened_by_user_id', 'ccr_crb_ballot_opened_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('snapshot_hash', 64);
            $table->string('status', 24)->default('open');
            $table->string('recommendation', 40)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->foreign('closed_by_user_id', 'ccr_crb_ballot_closed_fk')->references('id')->on('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('ccr_crb_votes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ballot_id');
            $table->foreign('ballot_id', 'ccr_crb_vote_ballot_fk')->references('id')->on('ccr_crb_ballots')->restrictOnDelete();
            $table->unsignedBigInteger('member_user_id');
            $table->foreign('member_user_id', 'ccr_crb_vote_user_fk')->references('id')->on('users')->restrictOnDelete();
            $table->string('vote', 32);
            $table->text('rationale');
            $table->timestamps();
            $table->unique(['ballot_id', 'member_user_id'], 'ccr_crb_vote_once_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('ccr_crb_votes');
        Schema::dropIfExists('ccr_crb_ballots');
    }
};
