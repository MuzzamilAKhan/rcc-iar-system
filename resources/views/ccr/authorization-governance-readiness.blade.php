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
