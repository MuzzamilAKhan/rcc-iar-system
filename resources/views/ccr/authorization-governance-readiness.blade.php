<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>CCR SOP governance evidence | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.show', $ccr->id) }}" style="color:var(--ra-accent)">&larr; {{ $ccr->ccr_number }}</a>
<h1 class="mt-5 text-2xl font-bold">SOP authorization governance evidence preview</h1>
<p class="mt-2 text-sm">Read-only consistency assessment. Never a company approval or implementation authorization.</p>
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p class="font-bold">{{ $ccr->ccr_number }} — {{ $ccr->title }}</p>
<p class="mt-2">Evidence blockers: <strong>{{ $report['blocker_count'] }}</strong> · Authorization: <strong>NOT AUTHORIZED</strong></p>
@if($report['metadata_consistent'])
<p class="mt-3 text-sm">Recorded policy review and evidence metadata are internally consistent; formal authority is still unverified and no authorization is granted.</p>
@else
<p class="mt-3 text-sm">Unresolved technical review or evidence verification issues remain.</p>
@endif
</section>
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">Current revision-chain snapshot (read-only)</h2>
<p class="mt-2 text-sm">Status: <strong>{{ $report['snapshot_status'] }}</strong>. This is a live metadata comparison, not a persisted or signed approval snapshot.</p>
<div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm">
<thead><tr><th class="p-2">Record</th><th class="p-2">Current</th><th class="p-2">Submitted</th><th class="p-2">Reviewed / verified</th></tr></thead>
<tbody>
<tr><th class="p-2">Technical policy draft</th><td class="p-2">{{ $report['revision_snapshot']['policy_current'] ?? 'Missing' }}</td><td class="p-2">{{ $report['revision_snapshot']['policy_submitted'] ?? 'Missing' }}</td><td class="p-2">{{ $report['revision_snapshot']['policy_reviewed'] ?? 'Missing' }}</td></tr>
<tr><th class="p-2">SOP source approval evidence</th><td class="p-2">{{ $report['revision_snapshot']['evidence_current'] ?? 'Missing' }}</td><td class="p-2">{{ $report['revision_snapshot']['evidence_submitted'] ?? 'Missing' }}</td><td class="p-2">{{ $report['revision_snapshot']['evidence_verified'] ?? 'Missing' }}</td></tr>
</tbody></table></div>
<p class="mt-2 text-sm">Evidence policy revision reference: <strong>{{ $report['revision_snapshot']['evidence_policy_reference'] ?? 'Missing' }}</strong></p>
</section>
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">Audit-event trace completeness (advisory, read-only)</h2>
<p class="mt-2 text-sm">Trace status: <strong>{{ $report['audit_trace']['status'] }}</strong> · Gaps: <strong>{{ $report['audit_trace']['missing_count'] }}</strong></p>
<p class="mt-2 text-sm">{{ $report['audit_trace']['notice'] }}</p>
<ul class="mt-3 list-disc space-y-2 pl-5 text-sm">
@foreach($report['audit_trace']['checks'] as $check)
<li>{{ $check['label'] }}: <strong>{{ $check['status'] }}</strong></li>
@endforeach
</ul>
</section>
@foreach($report['sections'] as $section)
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">{{ $section['title'] }} — {{ count($section['issues']) }} blocker(s)</h2>
@if(count($section['issues']))
<ul class="mt-3 list-disc space-y-2 pl-5">@foreach($section['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@else<p class="mt-2 text-sm">No metadata consistency blockers detected in this section.</p>@endif
</section>
@endforeach
<section class="mt-5 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">
<h2 class="font-bold">Mandatory governance limitation</h2><p class="mt-2">{{ $report['notice'] }}</p>
</section>
</main></body></html>
