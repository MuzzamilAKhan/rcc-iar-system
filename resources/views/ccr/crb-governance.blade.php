<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CRB Governance | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.index') }}" style="color:var(--ra-accent)">&larr; Change Control</a>
<h1 class="mt-5 text-2xl font-bold">{{ $ccr->ccr_number }} — CRB governance foundation</h1>
<p class="mt-2">Board configuration and membership only. No votes, CRB decision, QA approval, execution or market release are enabled.</p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" style="background:#fff1f2;color:#9f1239"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p>CCR state: <strong>{{ strtoupper($ccr->status) }}</strong></p>
<p class="mt-2">Preliminary assessment blockers: <strong>{{ $report['assessment']['blocker_count'] }}</strong> @if(auth()->user()->hasRole('super-admin') || (int)$ccr->created_by === auth()->id()) · <a href="{{ route('ccr.approval-readiness.show',$ccr->id) }}" style="color:var(--ra-accent)">Readiness report</a> @endif</p>
<p class="mt-2">QA state: <strong>{{ strtoupper($report['qa']?->status ?? 'unassigned') }}</strong></p>
<p class="mt-2">Board state: <strong>{{ strtoupper($board?->status ?? 'unconfigured') }}</strong> · Quorum: {{ $board?->required_quorum ?? 'not set' }} · Recorded members: {{ $memberNames->count() }}</p>
</section>
<section class="mt-4 rounded-xl border p-5" style="background:#fff7e6;color:#704500;border-color:#dfa64b"><h2 class="font-bold">CRB readiness blockers — {{ count($report['issues']) }}</h2>
@if($report['issues'])<ul class="mt-2 list-disc pl-5">@foreach($report['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>@else<p class="mt-2">No provisional governance blockers. This is NOT an authorization or SOP approval.</p>@endif</section>
@if($board)
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">Appointed CRB members</h2>
@if($memberNames->isEmpty())<p class="mt-2">No members appointed yet.</p>@else<ul class="mt-2 list-disc pl-5">@foreach($memberNames as $member)<li>{{ $member->name }} ({{ $member->is_active ? 'active account' : 'inactive account' }})</li>@endforeach</ul>@endif
<p class="mt-3 text-sm">Policy: {{ $board->governance_policy }} · Membership is not a CRB vote.</p></section>
@endif
@if(auth()->user()->hasRole('super-admin') && $ccr->status==='draft')
@if(!$board)
<form class="mt-5 rounded-xl border bg-white p-5" method="POST" action="{{ route('ccr.crb.configure',$ccr->id) }}">@csrf
<label class="block font-semibold">Provisional CRB quorum (2–7 members)<select name="required_quorum" required class="mt-2 w-full rounded-lg border p-3">@foreach(range(2,7) as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach</select></label>
<p class="mt-2 text-sm">Company SOP approval of board governance is still required; this selection does not authorize decisions.</p>
<button class="mt-4 rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:#fff">Configure CRB foundation</button></form>
@else
<form class="mt-5 rounded-xl border bg-white p-5" method="POST" action="{{ route('ccr.crb.appoint',$ccr->id) }}">@csrf
<label class="block font-semibold">Appoint independent CRB member<select name="user_id" required class="mt-2 w-full rounded-lg border p-3"><option value="">Select active member</option>@foreach($candidates as $candidate)@if(!$memberNames->contains('user_id',$candidate->id) && (!$report['qa'] || $report['qa']->reviewer_user_id != $candidate->id))<option value="{{ $candidate->id }}">{{ $candidate->name }}</option>@endif @endforeach</select></label>
<button class="mt-4 rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:#fff">Appoint CRB member</button></form>
@endif
@endif
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">CCR6C.2 — provisional CRB recommendations</h2>
<p class="mt-2">View individual non-binding member votes and snapshot gates. Ballot opening is blocked unless preliminary readiness, independent QA pre-approval and eligible member quorum are complete. This is not company-approved SOP board authorization.</p>
<a href="{{ route('ccr.crb.ballot.show', $ccr->id) }}" class="mt-3 inline-block rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:#fff">Open CRB recommendation workspace</a></section>
<p class="mt-5 text-sm">No approval, regulatory filing, implementation authorization, market-specific release or closure is granted in CCR6C.1.</p>
</main></body></html>
