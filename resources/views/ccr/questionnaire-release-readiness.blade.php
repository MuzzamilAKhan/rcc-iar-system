<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Questionnaire release readiness | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-6xl p-6">
<a href="{{ route('ccr.questionnaires.index') }}" style="color:var(--ra-accent)">&larr; Questionnaire library</a>
<h1 class="mt-5 text-2xl font-bold">Questionnaire source governance & release readiness</h1>
<p class="mt-2">{{ $report['version']->catalog_code }} · v{{ $report['version']->version }} · {{ $report['version']->title }} · {{ strtoupper($report['version']->status) }}</p>
<section class="mt-5 rounded-xl border bg-white p-5 space-y-2">
<h2 class="font-bold">Release status: {{ $report['authorization_status'] }}</h2>
<p>Metadata trace: {{ $report['trace_status'] }} · Formal approval evidence: {{ $report['formal_approval_evidence'] }}</p>
<p>Source: {{ $report['version']->source_reference ?: 'Missing' }} · Source revision: {{ $report['version']->source_revision ?: 'Missing' }} · Effective date: {{ $report['version']->effective_date ?: 'Not assigned' }}</p>
<p class="text-sm">Source evidence: {{ $report['source_evidence_count'] }} references · Evidence metadata check: {{ $report['source_evidence_status'] }}. Reviewed status means metadata only, not authenticity.</p>
<p class="text-sm">Statuses: @foreach($report['source_evidence_status_counts'] as $state => $count) {{ strtoupper($state) }} {{ $count }}; @endforeach</p>
<p class="text-sm"><a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.evidence.show', $report['version']->id) }}">Open source evidence register (draft only)</a></p>
<p class="text-sm"><a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.release-matrix', $report['version']->id) }}">Release prerequisites &amp; governance matrix (read-only)</a></p>
@if(count($report['source_evidence_issues']))<ul class="list-disc pl-6 text-sm">@foreach($report['source_evidence_issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>@endif
<p class="text-sm">Regardless of technical review completeness, source/license validation and authorized company approval/release workflow have not been implemented. This report cannot authorize activation, SME assessments or AI use.</p>
</section>
<section class="mt-4 rounded-xl border bg-white p-5">
<h2 class="font-bold">Source and audit trace checks (read-only)</h2>
@if(count($report['issues']))<ul class="mt-2 list-disc pl-6 space-y-1">@foreach($report['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@else<p class="mt-2">Available metadata checks passed. This does not establish source authenticity, company approval or release readiness.</p>@endif
</section>
<section class="mt-4 rounded-xl border bg-white p-5">
<h2 class="font-bold">Question text comparison with {{ $report['previous'] ? 'v'.$report['previous']->version : 'no prior version' }}</h2>
<p class="mt-1 text-sm">Exact text matching: {{ $report['counts']['unchanged'] }} unchanged · {{ $report['counts']['added'] }} added · {{ $report['counts']['removed'] }} removed. Rewording appears as an addition and a removal, not a semantic judgment.</p>
<div class="overflow-x-auto"><table class="mt-3 w-full text-left text-sm"><thead><tr><th class="p-2">Classification</th><th class="p-2">Previous question</th><th class="p-2">Current question</th></tr></thead><tbody>
@forelse($report['comparison'] as $row)<tr class="border-t"><td class="p-2">{{ strtoupper($row['kind']) }}</td><td class="p-2">{{ $row['old'] ?? '—' }}</td><td class="p-2">{{ $row['new'] ?? '—' }}</td></tr>@empty<tr><td colspan="3" class="p-2">No questions in either version.</td></tr>@endforelse
</tbody></table></div>
</section>
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">NOT RELEASED. No formal approval, activation, AI generation, SME binding, CCR authorization, implementation permission or market release.</section>
</main></body></html>
