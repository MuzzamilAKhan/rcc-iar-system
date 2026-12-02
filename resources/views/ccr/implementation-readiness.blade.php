<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Implementation readiness | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.implementation-plan.show', $report['action']->id) }}" style="color:var(--ra-accent)">&larr; Action implementation planning</a>
<h1 class="mt-5 text-2xl font-bold">Action #{{ $report['action']->id }} — Implementation readiness preview</h1>
<p class="mt-2">{{ $report['ccr']->ccr_number }} · {{ $report['action']->title }}</p>
<section class="mt-5 rounded-xl border p-5" role="status" style="border-color:#e3aa62;background:#fff7e6;color:#704500">
<h2 class="font-bold">IMPLEMENTATION NOT AUTHORIZED</h2>
<p class="mt-2">{{ $report['notice'] }}</p>
<p class="mt-2">Total unresolved prerequisite checks: <strong>{{ $report['blocker_count'] }}</strong>. Preliminary assessment blockers: <strong>{{ $report['assessment_blockers'] }}</strong>.</p>
<p class="mt-2">Markets discovered: {{ $report['market_count'] }} · Plan: {{ strtoupper($report['plan']?->status ?? 'NOT STARTED') }} · Evidence preparation review: {{ strtoupper($report['evidence']?->status ?? 'NOT STARTED') }}</p>
</section>
@foreach($report['sections'] as $section)
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">{{ $section['title'] }} — {{ count($section['issues']) }} open item(s)</h2>
@if($section['issues'])
<ul class="mt-3 list-disc pl-5 space-y-2">@foreach($section['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@else<p class="mt-3">No preliminary gaps identified in this section. This does NOT indicate authorization.</p>@endif
</section>
@endforeach
<p class="mt-5 text-sm">No Start, Execute, Complete, Approve or Release operation is available from this report. No data is changed when viewing it.</p>
</main></body></html>
