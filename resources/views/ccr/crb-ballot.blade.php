<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CRB Recommendations | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.crb.show', $ccr->id) }}" style="color:var(--ra-accent)">&larr; CRB governance</a>
<h1 class="mt-5 text-2xl font-bold">{{ $ccr->ccr_number }} — Provisional CRB recommendations</h1>
<p class="mt-2">Independent member recommendations, NOT a formal CRB approval, SOP-governed authorization, implementation decision or market release. Governance policy remains {{ $board->governance_policy }}.</p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" style="background:#dcfce7;color:#166534" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" style="background:#fff1f2;color:#9f1239" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p>CCR: <strong>{{ strtoupper($ccr->status) }}</strong> · CRB quorum: <strong>{{ $board->required_quorum }}</strong> · Recorded votes: <strong>{{ $votes->count() }}</strong></p>
<p class="mt-2">Readiness: <strong>{{ $report['candidate_complete'] ? 'PRELIMINARY CHECKS COMPLETE' : 'BLOCKED' }}</strong> · Ballot: <strong>{{ strtoupper($ballot?->status ?? 'not opened') }}</strong></p>
@if($ballot)<p class="mt-2">Ballot snapshot: <strong>{{ $stale ? 'STALE — do not use for decisions' : 'unchanged' }}</strong></p>@endif
@if($ballot?->recommendation)<p class="mt-2">Recorded non-binding board recommendation: <strong>{{ strtoupper(str_replace('_',' ', $ballot->recommendation)) }}</strong></p>@endif
</section>
@if(!$report['candidate_complete'])<section class="mt-4 rounded-xl border p-4" style="background:#fff7e6;color:#704500;border-color:#dfa64b"><strong>Unresolved gate checks</strong><ul class="mt-2 list-disc pl-5">@foreach($report['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul></section>@endif
@if($ballot && $stale)<section class="mt-4 rounded-xl border p-4" style="background:#fff7e6;color:#704500;border-color:#dfa64b">Assessment or CRB membership changed since the ballot was opened. Voting and recommendation closure are blocked. Governance must be reassessed; this ballot cannot be silently refreshed.</section>@endif
@if(!$ballot && auth()->user()->hasRole('super-admin'))<form class="mt-5 rounded-xl border bg-white p-5" method="POST" action="{{ route('ccr.crb.ballot.open', $ccr->id) }}">@csrf
<p>Opening requires complete preliminary readiness, valid QA pre-approval and eligible quorum. No formal approval authority is granted.</p>
<button type="submit" class="mt-3 rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:white" @disabled(!$report['candidate_complete'])>Open non-binding CRB ballot</button></form>@endif
@if($ballot && $isMember && !$hasVoted && $ballot->status === 'open' && !$stale && $report['candidate_complete'])
<form class="mt-5 rounded-xl border bg-white p-5" method="POST" action="{{ route('ccr.crb.ballot.vote', $ccr->id) }}">@csrf
<label class="block font-semibold">Your individual recommendation<select required name="vote" class="mt-2 w-full rounded-lg border p-3"><option value="">Choose</option><option value="recommend">Recommend proceeding to further formal approval</option><option value="request_changes">Request changes</option><option value="oppose">Do not recommend</option></select></label>
<label class="mt-4 block font-semibold">Vote rationale<textarea required minlength="15" maxlength="5000" rows="4" name="rationale" class="mt-2 w-full rounded-lg border p-3" placeholder="Explain your individual assessment"></textarea></label>
<button class="mt-4 rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:white">Record individual recommendation</button></form>@endif
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">Recorded member recommendations</h2>
@forelse($votes as $vote)<div class="mt-3 border-t pt-3"><strong>{{ $vote->name }} — {{ strtoupper(str_replace('_',' ', $vote->vote)) }}</strong><p class="mt-2 whitespace-pre-wrap">{{ $vote->rationale }}</p></div>
@empty<p class="mt-2">No votes recorded.</p>@endforelse</section>
@if($ballot && $ballot->status === 'open' && auth()->user()->hasRole('super-admin'))
<form method="POST" class="mt-4 rounded-xl border bg-white p-5" action="{{ route('ccr.crb.ballot.close', $ccr->id) }}">@csrf
<p>Close only after eligible quorum votes and unchanged readiness. Output is a <strong>non-binding recommendation</strong>, not CRB approval.</p>
<button class="mt-3 rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:white" @disabled(!$report['candidate_complete'] || $stale || $votes->count() < $board->required_quorum)>Close and record provisional recommendation</button></form>@endif
<p class="mt-5 text-sm">No document revision approval, notified-body/authority filing, device implementation, market-specific release or CCR closure is authorized in CCR6C.2.</p>
</main></body></html>
