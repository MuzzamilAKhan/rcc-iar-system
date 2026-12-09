<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ccr_questionnaire_versions', function (Blueprint $table) {
            $table->id();
            $table->string('catalog_code', 80);
            $table->unsignedInteger('version');
            $table->string('area_code', 40);
            $table->string('title', 160);
            $table->string('status', 24)->default('draft'); // draft only; no activation workflow yet
            $table->string('source_reference', 160)->nullable(); // metadata only, NOT source document content
            $table->string('source_revision', 80)->nullable();
            $table->date('effective_date')->nullable();
            $table->text('scope_notes')->nullable();
            $table->timestamps();
            $table->unique(['catalog_code', 'version'], 'ccr_qv_catalog_version_unique');
            $table->index(['area_code', 'status'], 'ccr_qv_area_status_idx');
        });

        Schema::create('ccr_questionnaire_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_version_id')
                ->constrained('ccr_questionnaire_versions')->restrictOnDelete();
            $table->string('question_key', 80);
            $table->unsignedInteger('sort_order');
            $table->text('question_text'); // private controlled content; never seed real SOPs in public repository
            $table->string('response_type', 24)->default('yes_no_uncertain');
            $table->boolean('is_required')->default(true);
            $table->timestamps();
            $table->unique(['questionnaire_version_id', 'question_key'], 'ccr_qq_version_key_unique');
            $table->unique(['questionnaire_version_id', 'sort_order'], 'ccr_qq_version_sort_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ccr_questionnaire_questions');
        Schema::dropIfExists('ccr_questionnaire_versions');
    }
};
