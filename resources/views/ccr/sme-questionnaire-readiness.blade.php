<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>SME questionnaire eligibility preview | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.sme-drafts.edit', $assignment->id) }}" style="color:var(--ra-accent)">&larr; Back to SME workspace</a>
<h1 class="mt-5 text-2xl font-bold">Questionnaire release eligibility &amp; assignment preview</h1>
<p class="mt-2 text-sm">{{ $assignment->ccr_number }} · {{ $areaLabel }} · Assessment: {{ strtoupper($assignment->status) }}</p>
<section class="mt-5 rounded-xl border bg-white p-5 space-y-2">
<h2 class="font-bold">Eligibility: {{ $report['status'] }}</h2>
<p>Snapshot: {{ $report['snapshot_type'] }} — calculated on demand, not saved or bound to this assignment.</p>
<p>Area compatibility: {{ $report['details']['area_matches'] ? 'MATCHING_AREA' : 'NO_CATALOG_VERSION' }}</p>
<p>Technical review: {{ $report['details']['technical_review'] }}</p>
<p>Source metadata: {{ $report['details']['source_metadata'] }}</p>
<p>Evidence metadata: {{ $report['details']['evidence_metadata'] }}</p>
<p>Audit trace: {{ $report['details']['audit_trace'] }}</p>
</section>
{{-- CCR8C: metadata-only computed manifest for a specific assignment. Never a durable binding. --}}
<section class="mt-4 rounded-xl border bg-white p-5 space-y-2" aria-label="Candidate questionnaire snapshot preparation">
    <h2 class="font-bold">Candidate questionnaire snapshot preparation (read-only)</h2>
    <p>Manifest: <strong>{{ $manifest['kind'] }}</strong> · State: <strong>{{ $manifest['status'] }}</strong></p>
    <p>Candidate rule: {{ $manifest['candidate_selection'] }}</p>
    <p>Latest area version: {{ $manifest['candidate_version'] === null ? 'NONE' : 'v'.$manifest['candidate_version'] }} · Technical status: {{ strtoupper($manifest['candidate_status']) }}</p>
    <p>Catalog families in assigned area: {{ $manifest['catalog_families'] }} · Question count (text withheld): {{ $manifest['question_count'] }}</p>
    <p>Diagnostic metadata checksum: <code>{{ $manifest['diagnostic_checksum'] }}</code></p>
    <p class="text-sm text-slate-600">Checksum is only a reproducible preview indicator, NOT a signature, approval, persisted snapshot, or release authorization.</p>
    <h3 class="font-semibold">Snapshot preparation blockers</h3>
    <ul class="list-disc pl-6 text-sm space-y-1">@foreach($manifest['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
    <p class="font-semibold text-sm" style="color:#92400e">No questionnaire text is exposed; no version is bound to this SME assignment. Continue the existing starter screening workflow.</p>
</section>
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Release and binding blockers</h2>
<ul class="mt-2 list-disc pl-6 text-sm space-y-1">@foreach($report['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
@if($report['warnings'])<h3 class="mt-4 font-bold">Additional warnings</h3><ul class="mt-2 list-disc pl-6 text-sm">@foreach($report['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>@endif
</section>
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">
Read-only metadata preview. No questionnaire text, source document content, formal approval, version activation, binding, AI generation or CCR implementation permission.
</section>
</main></body></html>
