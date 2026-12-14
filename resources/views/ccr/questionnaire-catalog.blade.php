<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>CCR questionnaire draft catalog | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.index') }}" style="color:var(--ra-accent)">&larr; Change controls</a>
<h1 class="mt-5 text-2xl font-bold">Controlled assessment questionnaire library — draft preview</h1>
<p class="mt-2 text-sm">Super Admin only. Read-only; no questionnaire approval, activation, AI assessment or SME submission.</p>
<div class="mt-4"><a href="{{ route('ccr.questionnaires.create') }}" class="inline-block rounded-lg px-4 py-2 text-white font-semibold" style="background:var(--ra-accent)">+ New draft questionnaire version</a></div>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3 text-green-900">{{ session('success') }}</div>@endif
<section class="mt-5 rounded-xl border bg-white p-5">
<p>Impact areas: <strong>16</strong> · Catalog versions: <strong>{{ $report['version_count'] }}</strong> · Stored questions: <strong>{{ $report['question_count'] }}</strong></p>
<p class="mt-2 text-sm">Draft catalog entries must be separately sourced, validated, approved and scoped before use. No proprietary client questions are preloaded.</p>
</section>
@foreach($report['areas'] as $area)
<section class="mt-4 rounded-xl border bg-white p-5">
<h2 class="font-bold">{{ $area['area_label'] }} <span class="font-normal text-sm">({{ $area['area_code'] }})</span></h2>
@if(count($area['versions']) === 0)
<p class="mt-2 text-sm">No controlled questionnaire version imported for this area.</p>
@else
@foreach($area['versions'] as $entry)
<div class="mt-3 rounded-lg border p-3">
<p class="font-semibold">{{ $entry['version']->title }} — v{{ $entry['version']->version }} · {{ strtoupper($entry['version']->status) }}</p>
<p class="mt-1 text-sm"><a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.review.show', $entry['version']->id) }}">Compare versions / technical review status</a></p>
<p class="mt-1 text-sm"><a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.readiness', $entry['version']->id) }}">Source governance / release readiness (read-only)</a></p>
<p class="mt-1 text-sm"><a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.evidence.show', $entry['version']->id) }}">Source evidence register (draft metadata)</a></p>
<p class="mt-1 text-xs">Source reference: {{ $entry['version']->source_reference ?: 'Not specified' }} · Revision: {{ $entry['version']->source_revision ?: 'Not specified' }} · Effective date: {{ $entry['version']->effective_date ?: 'Not specified' }}</p>
@if(count($entry['questions']))
<ol class="mt-2 list-decimal space-y-1 pl-5">@foreach($entry['questions'] as $question)
<li>{{ $question->question_text }} <span class="text-xs">[{{ $question->question_key }}; {{ $question->response_type }}]</span></li>
@endforeach</ol>
@else<p class="mt-2 text-sm">No questions imported for this draft version.</p>@endif
</div>
@endforeach
@endif
</section>
@endforeach
@if(count($report['unknown_areas']))<section class="mt-4 border border-amber-400 bg-amber-50 p-4"><p>Unknown catalog area codes require review: {{ implode(', ', $report['unknown_areas']) }}</p></section>@endif
<section class="mt-5 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">{{ $report['notice'] }}</section>
</main></body></html>
