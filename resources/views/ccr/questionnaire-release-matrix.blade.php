<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Questionnaire release prerequisites | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-6xl p-6">
<a href="{{ route('ccr.questionnaires.readiness', $report['version']->id) }}" style="color:var(--ra-accent)">&larr; Source governance readiness</a>
<h1 class="mt-5 text-2xl font-bold">Questionnaire release prerequisites &amp; governance matrix</h1>
<p class="mt-2 text-sm">{{ $report['version']->catalog_code }} · v{{ $report['version']->version }} · {{ $report['version']->title }} · {{ strtoupper($report['version']->status) }}</p>
<section class="mt-5 rounded-xl border bg-white p-5 space-y-2">
<h2 class="font-bold">Release status: {{ $report['status'] }}</h2>
<p class="text-sm">Company authorization: {{ $report['approval_status'] }} · SME binding: NOT CONFIGURED · AI use: NOT AUTHORIZED</p>
<p class="text-sm">Latest family version: {{ $report['latest_version'] ?? 'None' }} · Catalog families in area: {{ $report['catalog_families_in_area'] }} · Stored questions: {{ $report['question_count'] }}</p>
<p class="text-sm">Matching independently reviewed source metadata references: {{ $report['matching_reviewed_metadata'] }} · Revision mismatches: {{ $report['mismatched_references'] }}</p>
<p class="text-xs text-slate-600">A recorded technical/metadata check does not constitute authentic source validation, licensing clearance or formal release.</p>
</section>
<section class="mt-4 rounded-xl border bg-white p-5">
<h2 class="font-bold">Required evidence and responsible function (read-only)</h2>
<div class="mt-3 overflow-x-auto"><table class="w-full text-sm text-left"><thead><tr class="border-b bg-slate-50"><th class="p-2">Requirement</th><th class="p-2">Status</th><th class="p-2">Responsible function (proposed)</th><th class="p-2">Required record / evidence category</th></tr></thead>
<tbody>@foreach($report['checks'] as $check)
<tr class="border-b"><td class="p-2"><strong>{{ $check['label'] }}</strong><div class="text-xs text-slate-500">{{ $check['code'] }}</div></td>
<td class="p-2">{{ $check['status'] }}</td><td class="p-2">{{ $check['owner'] }}</td><td class="p-2">{{ $check['evidence'] }}</td></tr>
@endforeach</tbody></table></div>
</section>
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">
<strong>NOT RELEASED.</strong> This is an advisory checklist, not an executable authorization process. Proposed owner labels require client agreement. No source authenticity, license clearance, company signatory approval, activation, SME binding, AI generation, CCR implementation or market release is granted.
</section>
</main></body></html>
