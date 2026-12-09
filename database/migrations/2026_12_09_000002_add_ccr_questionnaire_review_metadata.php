<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ccr_questionnaire_versions', function (Blueprint $table) {
            $table->foreignId('created_by_user_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->after('created_by_user_id')->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->after('reviewer_user_id')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_comment')->nullable();
        });
        // Existing CCR7B versions: provenance from the original metadata-only draft creation event.
        // Without an attributable event, creator remains null and submission is rejected.
        foreach (DB::table('ccr_questionnaire_versions')->select('id')->get() as $version) {
            $actor = DB::table('audit_logs')
                ->where('entity_type', 'ccr_questionnaire_version')->where('entity_id', $version->id)
                ->where('action', 'ccr.questionnaire.draft_created')->orderBy('id')->value('actor_user_id');
            if ($actor !== null) DB::table('ccr_questionnaire_versions')->where('id', $version->id)
                ->update(['created_by_user_id' => $actor]);
        }
    }
    public function down(): void
    {
        Schema::table('ccr_questionnaire_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropConstrainedForeignId('reviewer_user_id');
            $table->dropConstrainedForeignId('submitted_by_user_id');
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropColumn(['submitted_at', 'reviewed_at', 'review_comment']);
        });
    }
};
