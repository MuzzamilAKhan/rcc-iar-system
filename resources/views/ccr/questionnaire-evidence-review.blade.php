<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Source evidence technical metadata review</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><a style="color:var(--ra-accent)" href="{{ $isAdmin ? route('ccr.questionnaires.evidence.show',$version->id) : route('ccr.questionnaires.evidence.review.queue') }}">&larr; {{ $isAdmin ? 'Evidence register' : 'My evidence reviews' }}</a>
<h1 class="mt-5 text-2xl font-bold">Independent source evidence metadata review</h1>
<p class="mt-2">{{ $version->catalog_code }} v{{ $version->version }} · {{ $entry->evidence_reference }} · <strong>{{ strtoupper($entry->status) }}</strong></p>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3 text-green-900">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3 text-red-900"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5 space-y-2"><h2 class="font-bold">Read-only reference record</h2>
<p>Document: {{ $entry->document_identifier }} · Revision: {{ $entry->document_revision }}</p>
<p>Questionnaire source: {{ $version->source_reference }} · Revision: {{ $version->source_revision }}</p>
<p>Metadata matches questionnaire: <strong>{{ $matches ? 'MATCH' : 'MISMATCH' }}</strong></p>
<p>Custodian: {{ $entry->custodian }} · Repository reference: {{ $entry->reference_location }} · Source checked on: {{ $entry->source_checked_on }}</p>
<p>Recorded by user ID: {{ $entry->recorded_by_user_id }} · Reviewer ID: {{ $entry->reviewer_user_id ?? 'Not assigned' }}</p>
</section>
@if($isAdmin && $entry->status==='draft')
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Submit draft for independent QA metadata review</h2>
@if(!$matches)<p class="mt-2 text-red-700">Identifier/revision mismatch. Submission blocked until a separate matching draft reference is created.</p>@else
<form method="POST" action="{{ route('ccr.questionnaires.evidence.review.submit',$entry->id) }}" class="mt-3 space-y-3">@csrf
<label class="block font-semibold" for="reviewer_user_id">Independent active QA reviewer</label><select id="reviewer_user_id" name="reviewer_user_id" class="w-full rounded border p-2" required><option value="">Select reviewer</option>@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}">{{ $reviewer->name }}</option>@endforeach</select>
<button class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Submit draft metadata for QA review</button></form>@endif</section>@endif
@if($isReviewer && $entry->status==='submitted')
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Technical metadata decision</h2><form method="POST" action="{{ route('ccr.questionnaires.evidence.review.decide',$entry->id) }}" class="mt-3 space-y-3">@csrf
<label class="block font-semibold" for="decision">Decision</label><select id="decision" name="decision" class="w-full rounded border p-2" required><option value="verified">Metadata verified (NOT document authenticity)</option><option value="returned">Return metadata</option></select>
<label class="block font-semibold" for="review_comment">Review rationale (15–5000 characters)</label><textarea id="review_comment" name="review_comment" class="w-full rounded border p-2" rows="4" maxlength="5000" required>{{ old('review_comment') }}</textarea>
<button class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Record metadata-only decision</button></form></section>@endif
@if($entry->review_comment)<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Recorded decision</h2><p class="mt-2">{{ $entry->review_comment }}</p><p class="text-sm mt-2">Reviewer ID {{ $entry->reviewed_by_user_id }} · {{ $entry->reviewed_at }}</p></section>@endif
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-4 text-amber-900">Metadata-only review. Does NOT establish document authenticity, source licensing, company approval, questionnaire release, activation, SME binding or AI permission.</section>
</main></body></html>
