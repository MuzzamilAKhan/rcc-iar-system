
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_questionnaire_source_evidence', function (Blueprint $table) {
            $table->id();

            $table->foreignId('questionnaire_version_id');
            $table->foreign('questionnaire_version_id', 'ccr_qse_version_fk')
                ->references('id')
                ->on('ccr_questionnaire_versions')
                ->restrictOnDelete();

            $table->string('document_identifier', 160);
            $table->string('document_revision', 80);
            $table->string('evidence_reference', 160);
            $table->string('custodian', 160);
            $table->string('reference_location', 255);
            $table->date('source_checked_on');

            $table->foreignId('recorded_by_user_id');
            $table->foreign('recorded_by_user_id', 'ccr_qse_recorder_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->string('status', 24)->default('draft');
            $table->timestamps();

            $table->unique(
                ['questionnaire_version_id', 'evidence_reference'],
                'ccr_qse_version_ref_unique'
            );

            $table->index(
                ['questionnaire_version_id', 'document_revision'],
                'ccr_qse_version_revision_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_questionnaire_source_evidence');
    }
};
