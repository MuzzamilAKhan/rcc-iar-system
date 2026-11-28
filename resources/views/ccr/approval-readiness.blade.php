<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CCR assessment readiness | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.show',$ccr->id) }}" style="color:var(--ra-accent)">&larr; {{ $ccr->ccr_number }}</a>
<h1 class="mt-5 text-2xl font-bold">Preliminary CCR approval-readiness preview</h1>
<p class="mt-2 text-sm">Read-only assessment completeness. No submission, QA/CRB vote, implementation, regulatory filing or market release is authorized here.</p>
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p class="font-bold">{{ $ccr->ccr_number }} — {{ $ccr->title }}</p>
<p class="mt-2">CCR state: <strong>{{ strtoupper($ccr->status) }}</strong> · Detected blockers: <strong>{{ $report['blocker_count'] }}</strong></p>
@if($report['blocker_count'] === 0)
<p class="mt-3 font-semibold" style="color:#08736f">No automated preliminary assessment blockers found. Human SOP/QA/CRB authorization is still required and is not implemented in this phase.</p>
@else
<p class="mt-3 font-semibold" style="color:#a34b12">Not ready for approval assessment: open blockers remain.</p>
@endif
<p class="mt-2 text-sm">Impact decisions: {{ $report['counts']['areas'] }} / 16 · Selected: {{ $report['counts']['selected'] }} · Markets: {{ $report['counts']['markets'] }} · Actions: {{ $report['counts']['actions'] }} · Documents: {{ $report['counts']['documents'] }}</p>
</section>
@foreach($report['sections'] as $section)
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">{{ $section['title'] }} — {{ count($section['issues']) }} blocker(s)</h2>
@if(count($section['issues']))
<ul class="mt-3 list-disc pl-5 space-y-2">@foreach($section['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@else<p class="mt-2 text-sm">No preliminary blockers identified in this section.</p>@endif
</section>
@endforeach
<section class="mt-5 rounded-xl border p-5" style="background:#fff7e6;border-color:#dfa64b;color:#704500">
<h2 class="font-bold">Important scope limits</h2><ul class="mt-2 list-disc pl-5 space-y-2">@foreach($report['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul>
</section>
</main></body></html>
