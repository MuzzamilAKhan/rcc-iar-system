<?php

use Illuminate\Support\Facades\Route;
use App\Models\ImpactAssessment;

Route::get('/', fn() => redirect()->route(auth()->check() ? 'dashboard' : 'login'));

Route::middleware(['auth', 'active'])->get('/dashboard', fn() => view('dashboard'))->name('dashboard');
Route::middleware(['auth', 'active', 'can:iar.create'])->get('/iars/create', fn() => view('iar.create'))->name('iar.create');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/iars', fn() => view('iar.index'))->name('iar.index');
    Route::get('/iars/{impactAssessment}/edit', function (ImpactAssessment $impactAssessment) {
        abort_unless(auth()->user()->can('iar.create') &&
            $impactAssessment->creator_id === auth()->id() && $impactAssessment->status === 'draft', 403);
        return view('iar.edit', compact('impactAssessment'));
    })->name('iar.edit');

    Route::get('/iars/{impactAssessment}', function (ImpactAssessment $impactAssessment) {
        $user = auth()->user();
        abort_unless(
            $impactAssessment->creator_id === $user->id
                || $user->can('iar.view.all')
                || ($user->can('iar.view.assigned') && $impactAssessment->assignments()
                    ->where('assigned_to_user_id', $user->id)->exists()),
            403
        );
        $impactAssessment->load(['creator', 'products.product']);
        return view('iar.show', compact('impactAssessment'));
    })->name('iar.show');
});

Route::middleware(['auth', 'active', 'can:manage-master-data'])
    ->get('/admin/products/export/xlsx', \App\Http\Controllers\ProductRegistryExportController::class)
    ->name('admin.products.export');

// Phase 5I.2A: Preview only; never writes Product Registry records.
Route::middleware(['auth', 'active', 'can:manage-master-data'])
    ->get('/admin/products/import/preview', fn() => view('admin.registry-import-preview'))
    ->name('admin.products.import.preview');

Route::middleware(['auth', 'active', 'can:manage-master-data'])->group(function () {
    Route::get('/admin/master-data', fn() => view('admin.master-data'))->name('admin.master-data');
    Route::get('/admin/products', fn() => view('admin.products'))->name('admin.products');
    Route::get('/admin/products/{product}', function (\App\Models\Product $product) {
        $product->load(['businessUnit', 'registrations.country']);
        return view('admin.product-details', compact('product'));
    })->name('admin.products.show');
    Route::get('/admin/global-ra', fn() => view('admin.global-ra'))->name('admin.global-ra');
    Route::get('/admin/local-ra', fn() => view('admin.local-ra'))->name('admin.local-ra');
});

Route::middleware(['auth', 'active'])
    ->get('/admin/import-issues', function () {
        abort_unless(
            auth()->user()->can('manage-master-data')
                || auth()->user()->hasRole('global-ra'),
            403
        );

        return view('admin.import-issues');
    })
    ->name('admin.import-issues');

Route::middleware(['auth', 'active', 'role:super-admin'])->get('/admin/users', fn() => view('admin.users'))->name('admin.users');

// Phase 5C.1: read-only submission readiness preview.
\Illuminate\Support\Facades\Route::middleware(['auth', 'active'])
    ->get('/iars/{impactAssessment}/readiness', function (\App\Models\ImpactAssessment $impactAssessment, \App\Services\Iar\IarSubmissionReadiness $readiness) {
        $user = auth()->user();
        abort_unless(
            $user->can('iar.view.all') ||
                ($impactAssessment->creator_id === $user->id && $user->can('iar.view.own')),
            403
        );
        $report = $readiness->inspect($impactAssessment);
        return view('iar.readiness', compact('impactAssessment', 'report'));
    })
    ->name('iar.readiness');


// Phase 5C.2 - POST-only submission. Readiness is rechecked server-side.
\Illuminate\Support\Facades\Route::middleware(['auth', 'active', 'can:iar.create'])
    ->post('/iars/{impactAssessment}/submit', \App\Http\Controllers\IarSubmitController::class)
    ->name('iar.submit');


// Phase 5D.1 - assigned assessment workspace and draft save only.
\Illuminate\Support\Facades\Route::middleware(['auth', 'active'])->group(function () {
    \Illuminate\Support\Facades\Route::get('/assessments', [\App\Http\Controllers\AssessmentDraftController::class, 'index'])->name('assessment.index');
    \Illuminate\Support\Facades\Route::get('/assessments/{assignment}/edit', [\App\Http\Controllers\AssessmentDraftController::class, 'edit'])->name('assessment.edit');
    \Illuminate\Support\Facades\Route::post('/assessments/{assignment}/draft', [\App\Http\Controllers\AssessmentDraftController::class, 'save'])->name('assessment.save');
});


// Phase 5H.2 — authenticated user timezone preference (no admin access required).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile/timezone', [\App\Http\Controllers\TimezonePreferenceController::class, 'edit'])->name('profile.timezone.edit');
    Route::put('/profile/timezone', [\App\Http\Controllers\TimezonePreferenceController::class, 'update'])->name('profile.timezone.update');
});

// Phase 5I.2B: import review queue. Independent Super Admin approval only.
Route::middleware(['auth', 'active', 'can:manage-master-data'])->group(function () {
    Route::get('/admin/products/import/evidence/xlsx', \App\Http\Controllers\RegistryImportEvidenceExportController::class)->name('admin.products.import.evidence');
    Route::get('/admin/products/import/requests', [\App\Http\Controllers\RegistryImportApprovalController::class, 'index'])->name('admin.products.import.requests');
    Route::get('/admin/products/import/requests/{id}', [\App\Http\Controllers\RegistryImportApprovalController::class, 'show'])->name('admin.products.import.requests.show');
    Route::post('/admin/products/import/requests/{id}/decision', [\App\Http\Controllers\RegistryImportApprovalController::class, 'decide'])->name('admin.products.import.requests.decide');
});

// Phase 6B.2: user-scoped in-app reminder history (read only).
Route::middleware(['auth', 'active'])->get('/my/iar-reminders', function () {
    $reminders = \Illuminate\Support\Facades\DB::table('notification_logs as n')
        ->join('impact_assessments as i', 'i.id', '=', 'n.impact_assessment_id')
        ->where('n.recipient_user_id', auth()->id())
        ->whereIn('n.event_type', ['iar.reminder.creator', 'iar.reminder.assessor'])
        ->select('n.*', 'i.iar_number')
        ->orderByDesc('n.id')->paginate(15);
    $unreadCount = \Illuminate\Support\Facades\DB::table('notification_logs')
        ->where('recipient_user_id', auth()->id())
        ->whereIn('event_type', ['iar.reminder.creator', 'iar.reminder.assessor'])
        ->whereNull('read_at')->count();
    return view('iar.reminders', compact('reminders', 'unreadCount'));
})->name('iar.reminders');

// Phase 6B.4A: owner-only, POST+CSRF, idempotent read acknowledgement.
Route::middleware(['auth', 'active'])->post('/my/iar-reminders/{notificationId}/read', \App\Http\Controllers\IarReminderReadController::class)->whereNumber('notificationId')->name('iar.reminders.read');

// Phase 6C.2: explicitly resolve audited pending country assignment using approved primary Local RA mapping.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/iars/{impactAssessment}/deferred-countries', [\App\Http\Controllers\DeferredCountryController::class, 'index'])->name('iar.deferred.index');
    Route::post('/iars/{impactAssessment}/deferred-countries/{exceptionId}/resolve', [\App\Http\Controllers\DeferredCountryController::class, 'resolve'])->name('iar.deferred.resolve');
});

// Phase 6C.2A: Super Admin primary mapping management; synthetic demo activation only in local env.
Route::middleware(['auth', 'active', 'role:super-admin'])->group(function () {
    Route::get('/admin/local-ra/primary-mapping', [\App\Http\Controllers\CountryPrimaryMappingController::class, 'index'])->name('admin.primary-mapping.index');
    Route::post('/admin/local-ra/primary-mapping', [\App\Http\Controllers\CountryPrimaryMappingController::class, 'store'])->name('admin.primary-mapping.store');
    Route::post('/admin/local-ra/primary-mapping/synthetic-activation', [\App\Http\Controllers\CountryPrimaryMappingController::class, 'activateSynthetic'])->name('admin.primary-mapping.demo-activate');
});



// CMSoftware Phase CCR1: independent draft change-control foundation.
\Illuminate\Support\Facades\Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls', [\App\Http\Controllers\CcrController::class, 'index'])->name('ccr.index');
    Route::get('/change-controls/create', [\App\Http\Controllers\CcrController::class, 'create'])->name('ccr.create');
    Route::post('/change-controls', [\App\Http\Controllers\CcrController::class, 'store'])->name('ccr.store');
    Route::get('/change-controls/{id}', [\App\Http\Controllers\CcrController::class, 'show'])->whereNumber('id')->name('ccr.show');
});

// Phase CCR2: owner-scoped, auditable selection of the 16 cross-functional impact areas.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls/{id}/impact-areas', [\App\Http\Controllers\CcrImpactController::class, 'edit'])->whereNumber('id')->name('ccr.impacts.edit');
    Route::post('/change-controls/{id}/impact-areas', [\App\Http\Controllers\CcrImpactController::class, 'update'])->whereNumber('id')->name('ccr.impacts.update');
});

// Phase CCR3A: selected-area SME assignment only; no automated emails or assessment submissions.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls/{id}/sme-assignments', [\App\Http\Controllers\CcrSmeAssignmentController::class, 'index'])->whereNumber('id')->name('ccr.sme.index');
    Route::post('/change-controls/{id}/sme-assignments', [\App\Http\Controllers\CcrSmeAssignmentController::class, 'store'])->whereNumber('id')->name('ccr.sme.store');
});

// Phase CCR3C: controlled SME submission and independent human assessment review.
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/ccr-sme-assignments/{assignmentId}/submit', [\App\Http\Controllers\CcrSmeReviewController::class, 'submit'])->whereNumber('assignmentId')->name('ccr.sme-reviews.submit');
    Route::get('/ccr-sme-reviews', [\App\Http\Controllers\CcrSmeReviewController::class, 'index'])->name('ccr.sme-reviews.index');
    Route::get('/ccr-sme-reviews/{assignmentId}', [\App\Http\Controllers\CcrSmeReviewController::class, 'show'])->whereNumber('assignmentId')->name('ccr.sme-reviews.show');
    Route::post('/ccr-sme-reviews/{assignmentId}/decision', [\App\Http\Controllers\CcrSmeReviewController::class, 'decide'])->whereNumber('assignmentId')->name('ccr.sme-reviews.decide');
});

// Phase CCR4A: mandatory country screening discovery (no determination or approval).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls/{id}/regulatory-markets', [\App\Http\Controllers\CcrRegulatoryMarketController::class, 'index'])->whereNumber('id')->name('ccr.regulatory-markets.index');
    Route::post('/change-controls/{id}/regulatory-markets', [\App\Http\Controllers\CcrRegulatoryMarketController::class, 'initialize'])->whereNumber('id')->name('ccr.regulatory-markets.initialize');
});

// Phase CCR3B: assignee-scoped SME draft responses, no submission/approval.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/my/ccr-assessments', [\App\Http\Controllers\CcrSmeDraftController::class, 'index'])->name('ccr.sme-drafts.index');
    Route::get('/ccr-sme-assignments/{assignmentId}/draft', [\App\Http\Controllers\CcrSmeDraftController::class, 'edit'])->whereNumber('assignmentId')->name('ccr.sme-drafts.edit');
    Route::post('/ccr-sme-assignments/{assignmentId}/draft', [\App\Http\Controllers\CcrSmeDraftController::class, 'save'])->whereNumber('assignmentId')->name('ccr.sme-drafts.save');
});

// CCR4B: preliminary country RA assignments and assignee-owned drafts only.
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/ccr-regulatory-markets/{screeningId}/assign', [\App\Http\Controllers\CcrRegulatoryDraftController::class, 'assign'])->whereNumber('screeningId')->name('ccr.regulatory-drafts.assign');
    Route::get('/my/ccr-regulatory-assessments', [\App\Http\Controllers\CcrRegulatoryDraftController::class, 'myQueue'])->name('ccr.regulatory-drafts.my');
    Route::get('/ccr-regulatory-markets/{screeningId}/draft', [\App\Http\Controllers\CcrRegulatoryDraftController::class, 'edit'])->whereNumber('screeningId')->name('ccr.regulatory-drafts.edit');
    Route::post('/ccr-regulatory-markets/{screeningId}/draft', [\App\Http\Controllers\CcrRegulatoryDraftController::class, 'save'])->whereNumber('screeningId')->name('ccr.regulatory-drafts.save');
});

// CCR4C — independent human regulatory review and read-only blockers preview.
Route::middleware(['auth','active'])->group(function () {
    Route::post('/ccr-regulatory-markets/{screeningId}/submit', [\App\Http\Controllers\CcrRegulatoryReviewController::class, 'submit'])->whereNumber('screeningId')->name('ccr.regulatory-reviews.submit');
    Route::get('/ccr-regulatory-reviews', [\App\Http\Controllers\CcrRegulatoryReviewController::class, 'index'])->name('ccr.regulatory-reviews.index');
    Route::get('/ccr-regulatory-reviews/{screeningId}', [\App\Http\Controllers\CcrRegulatoryReviewController::class, 'show'])->whereNumber('screeningId')->name('ccr.regulatory-reviews.show');
    Route::post('/ccr-regulatory-reviews/{screeningId}/decision', [\App\Http\Controllers\CcrRegulatoryReviewController::class, 'decide'])->whereNumber('screeningId')->name('ccr.regulatory-reviews.decide');
    Route::get('/change-controls/{ccrId}/regulatory-readiness', [\App\Http\Controllers\CcrRegulatoryReviewController::class, 'readiness'])->whereNumber('ccrId')->name('ccr.regulatory-reviews.readiness');
});

// CCR5A: proposed action register only (no approval, execution or completion).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls/{id}/actions', [\App\Http\Controllers\CcrActionController::class, 'index'])->whereNumber('id')->name('ccr.actions.index');
    Route::post('/change-controls/{id}/actions', [\App\Http\Controllers\CcrActionController::class, 'store'])->whereNumber('id')->name('ccr.actions.store');
    Route::get('/my/ccr-actions', [\App\Http\Controllers\CcrActionController::class, 'myQueue'])->name('ccr.actions.my');
});


// CCR6C.1: CRB governance foundation, no votes or approval decisions.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/my/ccr-crb-boards', [\App\Http\Controllers\CcrCrbGovernanceController::class,'queue'])->name('ccr.crb.queue');
    Route::get('/change-controls/{id}/crb-governance', [\App\Http\Controllers\CcrCrbGovernanceController::class,'show'])->whereNumber('id')->name('ccr.crb.show');
    Route::post('/change-controls/{id}/crb-governance/configure', [\App\Http\Controllers\CcrCrbGovernanceController::class,'configure'])->whereNumber('id')->name('ccr.crb.configure');
    Route::post('/change-controls/{id}/crb-governance/appoint', [\App\Http\Controllers\CcrCrbGovernanceController::class,'appoint'])->whereNumber('id')->name('ccr.crb.appoint');
});

// CCR6C.2: provisional, non-binding CRB recommendations; requires complete QA/readiness gates.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/change-controls/{id}/crb-ballot', [\App\Http\Controllers\CcrCrbBallotController::class, 'show'])->whereNumber('id')->name('ccr.crb.ballot.show');
    Route::post('/change-controls/{id}/crb-ballot/open', [\App\Http\Controllers\CcrCrbBallotController::class, 'open'])->whereNumber('id')->name('ccr.crb.ballot.open');
    Route::post('/change-controls/{id}/crb-ballot/vote', [\App\Http\Controllers\CcrCrbBallotController::class, 'vote'])->whereNumber('id')->name('ccr.crb.ballot.vote');
    Route::post('/change-controls/{id}/crb-ballot/close', [\App\Http\Controllers\CcrCrbBallotController::class, 'close'])->whereNumber('id')->name('ccr.crb.ballot.close');
});

// CCR6B: independent QA pre-approval; not CRB or implementation authorization.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/my/ccr-qa-reviews', [\App\Http\Controllers\CcrQaPreapprovalController::class,'queue'])->name('ccr.qa.queue');
    Route::get('/change-controls/{id}/qa-preapproval', [\App\Http\Controllers\CcrQaPreapprovalController::class,'show'])->whereNumber('id')->name('ccr.qa.show');
    Route::post('/change-controls/{id}/qa-preapproval/assign', [\App\Http\Controllers\CcrQaPreapprovalController::class,'assign'])->whereNumber('id')->name('ccr.qa.assign');
    Route::post('/change-controls/{id}/qa-preapproval/submit', [\App\Http\Controllers\CcrQaPreapprovalController::class,'submit'])->whereNumber('id')->name('ccr.qa.submit');
    Route::post('/change-controls/{id}/qa-preapproval/decision', [\App\Http\Controllers\CcrQaPreapprovalController::class,'decide'])->whereNumber('id')->name('ccr.qa.decide');
});

// CCR6A: read-only preliminary approval readiness, not an approval.
Route::middleware(['auth','active'])->get('/change-controls/{id}/approval-readiness', \App\Http\Controllers\CcrApprovalReadinessController::class)->whereNumber('id')->name('ccr.approval-readiness.show');

// CCR5B: potential/confirmed document impacts and reference-only evidence metadata.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/change-controls/{id}/documents', [\App\Http\Controllers\CcrDocumentTraceController::class, 'index'])->whereNumber('id')->name('ccr.documents.index');
    Route::post('/change-controls/{id}/documents', [\App\Http\Controllers\CcrDocumentTraceController::class, 'addDocument'])->whereNumber('id')->name('ccr.documents.add');
    Route::post('/change-controls/{id}/documents/{documentId}/confirm', [\App\Http\Controllers\CcrDocumentTraceController::class, 'confirm'])->whereNumber('id')->whereNumber('documentId')->name('ccr.documents.confirm');
    Route::post('/change-controls/{id}/evidence-references', [\App\Http\Controllers\CcrDocumentTraceController::class, 'addEvidence'])->whereNumber('id')->name('ccr.documents.evidence');
});


// CCR5C: preliminary action evidence-package review, never authorizes execution/completion.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/ccr-actions/{actionId}/evidence', [\App\Http\Controllers\CcrActionEvidenceController::class, 'edit'])->whereNumber('actionId')->name('ccr.action-evidence.edit');
    Route::post('/ccr-actions/{actionId}/evidence', [\App\Http\Controllers\CcrActionEvidenceController::class, 'save'])->whereNumber('actionId')->name('ccr.action-evidence.save');
    Route::post('/ccr-actions/{actionId}/evidence/submit', [\App\Http\Controllers\CcrActionEvidenceController::class, 'submit'])->whereNumber('actionId')->name('ccr.action-evidence.submit');
    Route::get('/ccr-action-evidence-reviews', [\App\Http\Controllers\CcrActionEvidenceController::class, 'queue'])->name('ccr.action-evidence.queue');
    Route::get('/ccr-action-evidence-reviews/{actionId}', [\App\Http\Controllers\CcrActionEvidenceController::class, 'show'])->whereNumber('actionId')->name('ccr.action-evidence.review');
    Route::post('/ccr-action-evidence-reviews/{actionId}/decision', [\App\Http\Controllers\CcrActionEvidenceController::class, 'decide'])->whereNumber('actionId')->name('ccr.action-evidence.decide');
});

// CCR6E.1 — company-specific authorization-policy DRAFT only; no approval or release.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/change-controls/{id}/authorization-policy-draft', [\App\Http\Controllers\CcrAuthorizationPolicyDraftController::class, 'show'])->whereNumber('id')->name('ccr.authorization-policy.show');
    Route::post('/change-controls/{id}/authorization-policy-draft', [\App\Http\Controllers\CcrAuthorizationPolicyDraftController::class, 'save'])->whereNumber('id')->name('ccr.authorization-policy.save');
});

// CCR6E.3 — independently verified source approval evidence metadata; never grants SOP activation or CCR release.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/change-controls/{id}/policy-approval-evidence', [\App\Http\Controllers\CcrPolicyApprovalEvidenceController::class,'show'])->whereNumber('id')->name('ccr.policy-evidence.show');
    Route::post('/change-controls/{id}/policy-approval-evidence', [\App\Http\Controllers\CcrPolicyApprovalEvidenceController::class,'save'])->whereNumber('id')->name('ccr.policy-evidence.save');
    Route::post('/change-controls/{id}/policy-approval-evidence/submit', [\App\Http\Controllers\CcrPolicyApprovalEvidenceController::class,'submit'])->whereNumber('id')->name('ccr.policy-evidence.submit');
    Route::post('/change-controls/{id}/policy-approval-evidence/decision', [\App\Http\Controllers\CcrPolicyApprovalEvidenceController::class,'decide'])->whereNumber('id')->name('ccr.policy-evidence.decide');
});

// CCR6E.2 — independent technical review of policy drafts, never formal SOP authorization.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/my/ccr-authorization-policy-reviews', [\App\Http\Controllers\CcrAuthorizationPolicyReviewController::class,'queue'])->name('ccr.authorization-policy.review.queue');
    Route::get('/change-controls/{id}/authorization-policy-review', [\App\Http\Controllers\CcrAuthorizationPolicyReviewController::class,'show'])->whereNumber('id')->name('ccr.authorization-policy.review.show');
    Route::post('/change-controls/{id}/authorization-policy-review/submit', [\App\Http\Controllers\CcrAuthorizationPolicyReviewController::class,'submit'])->whereNumber('id')->name('ccr.authorization-policy.review.submit');
    Route::post('/change-controls/{id}/authorization-policy-review/decision', [\App\Http\Controllers\CcrAuthorizationPolicyReviewController::class,'decide'])->whereNumber('id')->name('ccr.authorization-policy.review.decide');
});


// CCR7C: independent technical review of immutable questionnaire drafts; never formal approval.
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/my/ccr-questionnaire-reviews', [\App\Http\Controllers\CcrQuestionnaireReviewController::class, 'queue'])->name('ccr.questionnaires.review.queue');
    Route::get('/admin/ccr-questionnaires/{id}/review', [\App\Http\Controllers\CcrQuestionnaireReviewController::class, 'show'])->whereNumber('id')->name('ccr.questionnaires.review.show');
    Route::post('/admin/ccr-questionnaires/{id}/submit-review', [\App\Http\Controllers\CcrQuestionnaireReviewController::class, 'submit'])->whereNumber('id')->name('ccr.questionnaires.review.submit');
    Route::post('/admin/ccr-questionnaires/{id}/review-decision', [\App\Http\Controllers\CcrQuestionnaireReviewController::class, 'decide'])->whereNumber('id')->name('ccr.questionnaires.review.decide');
});

// CCR6F.1: read-only SOP governance evidence consistency; never authorization.
Route::middleware(['auth','active'])
    ->get('/change-controls/{id}/authorization-governance-readiness', \App\Http\Controllers\CcrAuthorizationGovernanceReadinessController::class)
    ->whereNumber('id')->name('ccr.authorization-governance.readiness');

// CCR6D.2 — scoped, GET-only implementation readiness and authorization-gaps preview.
Route::middleware(['auth','active'])
    ->get('/ccr-actions/{actionId}/implementation-readiness', \App\Http\Controllers\CcrImplementationReadinessController::class)
    ->whereNumber('actionId')->name('ccr.implementation-readiness.show');

// CCR6D.1 — owner-scoped implementation PLAN DRAFT; no execution, authorization or completion.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/ccr-actions/{actionId}/implementation-plan', [\App\Http\Controllers\CcrImplementationPlanController::class,'show'])->whereNumber('actionId')->name('ccr.implementation-plan.show');
    Route::post('/ccr-actions/{actionId}/implementation-plan', [\App\Http\Controllers\CcrImplementationPlanController::class,'save'])->whereNumber('actionId')->name('ccr.implementation-plan.save');
});

// CCR7A: Super Admin only draft questionnaire catalog preview; no activation or AI.
\Illuminate\Support\Facades\Route::middleware(['auth', 'active', 'role:super-admin'])
    ->get('/admin/ccr-questionnaires', \App\Http\Controllers\CcrQuestionnaireCatalogController::class)
    ->name('ccr.questionnaires.index');

// CCR7B — Super Admin controlled draft-only questionnaire entry; no release, AI or SME binding.
Route::middleware(['auth', 'active', 'role:super-admin'])->group(function () {
    Route::get('/admin/ccr-questionnaires/new', [\App\Http\Controllers\CcrQuestionnaireDraftController::class, 'create'])->name('ccr.questionnaires.create');
    Route::post('/admin/ccr-questionnaires', [\App\Http\Controllers\CcrQuestionnaireDraftController::class, 'store'])->name('ccr.questionnaires.store');
});
// CCR7E: draft-only questionnaire source evidence register; no document upload, verification or release.
Route::middleware(['auth', 'active', 'role:super-admin'])->group(function () {
    Route::get('/admin/ccr-questionnaires/{id}/evidence', [\App\Http\Controllers\CcrQuestionnaireSourceEvidenceController::class, 'show'])->whereNumber('id')->name('ccr.questionnaires.evidence.show');
    Route::post('/admin/ccr-questionnaires/{id}/evidence', [\App\Http\Controllers\CcrQuestionnaireSourceEvidenceController::class, 'store'])->whereNumber('id')->name('ccr.questionnaires.evidence.store');
});

// CCR7F: independent QA review of SOURCE EVIDENCE METADATA only; no authorization.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/my/ccr-questionnaire-evidence-reviews', [\App\Http\Controllers\CcrQuestionnaireEvidenceReviewController::class,'queue'])->name('ccr.questionnaires.evidence.review.queue');
    Route::get('/admin/ccr-questionnaire-evidence/{evidenceId}/review', [\App\Http\Controllers\CcrQuestionnaireEvidenceReviewController::class,'show'])->whereNumber('evidenceId')->name('ccr.questionnaires.evidence.review.show');
    Route::post('/admin/ccr-questionnaire-evidence/{evidenceId}/submit', [\App\Http\Controllers\CcrQuestionnaireEvidenceReviewController::class,'submit'])->whereNumber('evidenceId')->name('ccr.questionnaires.evidence.review.submit');
    Route::post('/admin/ccr-questionnaire-evidence/{evidenceId}/decision', [\App\Http\Controllers\CcrQuestionnaireEvidenceReviewController::class,'decide'])->whereNumber('evidenceId')->name('ccr.questionnaires.evidence.review.decide');
});

// CCR7D: read-only questionnaire governance & release blockers; never grants authorization.
Route::middleware(['auth','active'])->get('/admin/ccr-questionnaires/{id}/readiness', \App\Http\Controllers\CcrQuestionnaireReleaseReadinessController::class)->whereNumber('id')->name('ccr.questionnaires.readiness');

// CCR8B: read-only, assignee-only eligibility preview; no SME binding or release.
Route::middleware(['auth', 'active'])->get('/my/ccr-assessments/{assignmentId}/questionnaire-readiness',
    \App\Http\Controllers\CcrSmeQuestionnaireReadinessController::class)
    ->whereNumber('assignmentId')->name('ccr.sme-questionnaire.readiness');
// CCR8D: Super Admin-only release prerequisite matrix, strictly read-only.
Route::middleware(['auth', 'active', 'role:super-admin'])
    ->get('/ccr/questionnaires/{id}/release-matrix', \App\Http\Controllers\CcrQuestionnaireReleaseMatrixController::class)
    ->whereNumber('id')->name('ccr.questionnaires.release-matrix');

// CCR9: controlled knowledge metadata and independent QA technical review ONLY.
Route::middleware(['auth', 'active', 'role:super-admin'])->group(function () {
    Route::get('/admin/controlled-knowledge', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'index'])->name('ccr.kb.index');
    Route::get('/admin/controlled-knowledge/create', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'create'])->name('ccr.kb.create');
    Route::post('/admin/controlled-knowledge', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'store'])->name('ccr.kb.store');
    Route::post('/admin/controlled-knowledge/{id}/submit', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'submit'])->whereNumber('id')->name('ccr.kb.submit');
});
Route::middleware(['auth', 'active', 'role:qa-reviewer'])->group(function () {
    Route::get('/my/controlled-knowledge-reviews', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'queue'])->name('ccr.kb.queue');
    Route::post('/controlled-knowledge/{id}/decision', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'decide'])->whereNumber('id')->name('ccr.kb.decide');
});
Route::middleware(['auth', 'active'])->get('/controlled-knowledge/{id}', [\App\Http\Controllers\CcrKnowledgeBaseController::class, 'show'])->whereNumber('id')->name('ccr.kb.show');
// CCR10: synthetic-only AI assessment sandbox. Never binds knowledge or changes SME/CCR outcomes.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/ccr-sme-assignments/{assignmentId}/ai-drafts', [\App\Http\Controllers\CcrAiAssessmentController::class,'index'])->whereNumber('assignmentId')->name('ccr.ai.index');
    Route::post('/ccr-sme-assignments/{assignmentId}/ai-drafts/generate', [\App\Http\Controllers\CcrAiAssessmentController::class,'generate'])->whereNumber('assignmentId')->name('ccr.ai.generate');
    Route::get('/ccr-ai-drafts/{id}', [\App\Http\Controllers\CcrAiAssessmentController::class,'show'])->whereNumber('id')->name('ccr.ai.show');
    Route::post('/ccr-ai-drafts/{id}/human-edit', [\App\Http\Controllers\CcrAiAssessmentController::class,'revise'])->whereNumber('id')->name('ccr.ai.revise');
    Route::post('/ccr-ai-drafts/{id}/submit', [\App\Http\Controllers\CcrAiAssessmentController::class,'submit'])->whereNumber('id')->name('ccr.ai.submit');
    Route::get('/ccr-ai-reviews', [\App\Http\Controllers\CcrAiAssessmentController::class,'queue'])->name('ccr.ai.queue');
    Route::post('/ccr-ai-drafts/{id}/decision', [\App\Http\Controllers\CcrAiAssessmentController::class,'decide'])->whereNumber('id')->name('ccr.ai.decide');
});

// CCR11: local-only synthetic claim-to-reference metadata review; never real citations or releases.
Route::middleware(['auth','active'])->group(function () {
    Route::get('/ccr-ai-drafts/{draftId}/synthetic-evidence', [\App\Http\Controllers\CcrAiEvidenceController::class,'index'])->whereNumber('draftId')->name('ccr.ai.evidence.index');
    Route::post('/ccr-ai-drafts/{draftId}/synthetic-evidence', [\App\Http\Controllers\CcrAiEvidenceController::class,'store'])->whereNumber('draftId')->name('ccr.ai.evidence.store');
    Route::post('/ccr-ai-evidence/{claimId}/metadata-decision', [\App\Http\Controllers\CcrAiEvidenceController::class,'decide'])->whereNumber('claimId')->name('ccr.ai.evidence.decide');
});

// CCR12: restricted LOCAL SYNTHETIC source excerpts; never real content, licensing clearance, or AI retrieval.
Route::middleware(['auth','active','role:super-admin'])->group(function () {
    Route::get('/admin/controlled-knowledge/synthetic/search', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'search'])->name('ccr.kb.excerpts.search');
    Route::get('/admin/controlled-knowledge/{id}/synthetic-excerpts', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'index'])->whereNumber('id')->name('ccr.kb.excerpts.index');
    Route::post('/admin/controlled-knowledge/{id}/synthetic-excerpts', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'store'])->whereNumber('id')->name('ccr.kb.excerpts.store');
});
Route::middleware(['auth','active','role:qa-reviewer'])->group(function () {
    Route::get('/my/controlled-knowledge/synthetic-excerpt-reviews', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'queue'])->name('ccr.kb.excerpts.queue');
    Route::post('/controlled-knowledge/synthetic-excerpts/{excerptId}/decision', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'decide'])->whereNumber('excerptId')->name('ccr.kb.excerpts.decide');
});
Route::middleware(['auth','active'])->get('/controlled-knowledge/synthetic-excerpts/{excerptId}', [\App\Http\Controllers\CcrKbSyntheticExcerptController::class,'show'])->whereNumber('excerptId')->name('ccr.kb.excerpts.show');

// CCR13: strictly read-only synthetic provenance diagnostic; admin only.
Route::middleware(['auth','active','role:super-admin'])->get('/ccr-ai-drafts/{draftId}/synthetic-retrieval-readiness', \App\Http\Controllers\CcrSyntheticRetrievalReadinessController::class)->whereNumber('draftId')->name('ccr.ai.retrieval.readiness');

// CCR14: local-only immutable fictional citation metadata capture & independent QA.
Route::middleware(['auth','active','role:super-admin'])->group(function () {
    Route::get('/ccr-ai-drafts/{draftId}/synthetic-citation-snapshots', [\App\Http\Controllers\CcrSyntheticCitationSnapshotController::class,'index'])->whereNumber('draftId')->name('ccr.ai.citations.index');
    Route::post('/ccr-ai-drafts/{draftId}/synthetic-citation-snapshots', [\App\Http\Controllers\CcrSyntheticCitationSnapshotController::class,'store'])->whereNumber('draftId')->name('ccr.ai.citations.store');
});
Route::middleware(['auth','active','role:qa-reviewer'])->group(function () {
    Route::get('/my/synthetic-citation-snapshot-reviews', [\App\Http\Controllers\CcrSyntheticCitationSnapshotController::class,'queue'])->name('ccr.ai.citations.queue');
    Route::post('/synthetic-citation-snapshots/{snapshotId}/decision', [\App\Http\Controllers\CcrSyntheticCitationSnapshotController::class,'decide'])->whereNumber('snapshotId')->name('ccr.ai.citations.decide');
});
Route::middleware(['auth','active'])->get('/synthetic-citation-snapshots/{snapshotId}', [\App\Http\Controllers\CcrSyntheticCitationSnapshotController::class,'show'])->whereNumber('snapshotId')->name('ccr.ai.citations.show');

// CCR15: read-only consolidated synthetic evidence dossier. No release, model call, or source disclosure.
Route::middleware(['auth','active','role:super-admin'])->get('/ccr-ai-drafts/{draftId}/synthetic-evidence-dossier', [\App\Http\Controllers\CcrSyntheticEvidenceDossierController::class, '__invoke'])->whereNumber('draftId')->name('ccr.ai.dossier.show');

// CCR16: restricted metadata preflight only; never grants intake, source use, licensing or AI permission.
\Illuminate\Support\Facades\Route::middleware(['auth','active'])->group(function () {
    \Illuminate\Support\Facades\Route::get('/knowledge-versions/{versionId}/source-intake-preflight', [\App\Http\Controllers\CcrSourceIntakeGateController::class,'show'])->whereNumber('versionId')->name('ccr.source-intake.show');
    \Illuminate\Support\Facades\Route::post('/knowledge-versions/{versionId}/source-intake-preflight', [\App\Http\Controllers\CcrSourceIntakeGateController::class,'store'])->whereNumber('versionId')->name('ccr.source-intake.store');
    \Illuminate\Support\Facades\Route::post('/knowledge-versions/{versionId}/source-intake-preflight/decision', [\App\Http\Controllers\CcrSourceIntakeGateController::class,'decide'])->whereNumber('versionId')->name('ccr.source-intake.decide');
    \Illuminate\Support\Facades\Route::get('/my/source-intake-preflight-reviews', [\App\Http\Controllers\CcrSourceIntakeGateController::class,'queue'])->name('ccr.source-intake.queue');
});

// CCR18: local/testing-only human passage manifest, no persistence or external AI.
Route::middleware(['auth','active'])->get('/knowledge-versions/{versionId}/synthetic-passages',
    [\App\Http\Controllers\CcrSyntheticPassageController::class, 'show'])
    ->whereNumber('versionId')->name('ccr.synthetic-passages.show');

// CCR17: local/testing-only encrypted invented text experiment (never real document ingestion).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/knowledge-versions/{versionId}/private-synthetic-test', [\App\Http\Controllers\CcrPrivateSyntheticFileController::class, 'show'])->whereNumber('versionId')->name('ccr.synthetic-file.show');
    Route::post('/knowledge-versions/{versionId}/private-synthetic-test', [\App\Http\Controllers\CcrPrivateSyntheticFileController::class, 'store'])->whereNumber('versionId')->name('ccr.synthetic-file.store');
    Route::post('/knowledge-versions/{versionId}/private-synthetic-test/revoke', [\App\Http\Controllers\CcrPrivateSyntheticFileController::class, 'revoke'])->whereNumber('versionId')->name('ccr.synthetic-file.revoke');
});
