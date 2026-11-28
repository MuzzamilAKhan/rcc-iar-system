<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>QA Pre-Approval | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.qa.queue') }}" style="color:var(--ra-accent)">QA work queue</a>
<h1 class="mt-5 text-2xl font-bold">{{ $ccr->ccr_number }} — Controlled QA pre-approval</h1>
<p class="mt-2">This is an independent QA intake decision. NOT CRB approval, implementation permission, regulatory clearance or market release.</p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" style="background:#fff1f2;color:#9f1239"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p>CCR status: <strong>{{ strtoupper($ccr->status) }}</strong></p>
<p class="mt-2">Preliminary automated blockers: <strong>{{ $report['blocker_count'] }}</strong> · <a href="{{ route('ccr.approval-readiness.show', $ccr->id) }}" style="color:var(--ra-accent)">See readiness report</a></p>
<p class="mt-2">QA workflow: <strong>{{ strtoupper($row?->status ?? 'UNASSIGNED') }}</strong> · Reviewer: {{ $reviewerName ?? 'Not assigned' }}</p>
@if($stale)<p class="mt-3 rounded-lg p-3" style="background:#fff7e6;color:#704500">Assessment inputs changed after QA submission. Previous package or decision is STALE and must not be relied on for subsequent approvals.</p>@endif
@if($row?->decision_comment)<p class="mt-3"><strong>Last QA decision comment:</strong> {{ $row->decision_comment }}</p>@endif
</section>
@if(auth()->user()->hasRole('super-admin') && !$row && $ccr->status==='draft')
<form method="POST" action="{{ route('ccr.qa.assign',$ccr->id) }}" class="mt-5 rounded-xl border bg-white p-5">@csrf
<label class="block font-semibold">Assign independent QA reviewer
<select name="reviewer_user_id" required class="mt-2 w-full rounded-lg border p-3"><option value="">Select active QA user</option>@foreach($reviewers as $reviewer)@if($reviewer->id != $ccr->created_by)<option value="{{ $reviewer->id }}">{{ $reviewer->name }}</option>@endif @endforeach</select></label>
<button class="mt-4 rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:white">Assign QA reviewer</button></form>
@endif
@if($row && (int)$ccr->created_by===auth()->id() && in_array($row->status,['assigned','returned'],true) && $ccr->status==='draft')
<section class="mt-5 rounded-xl border bg-white p-5"><p>Submission is blocked until all preliminary checks are complete, and requires a qualified human QA reviewer.</p>
<form class="mt-3" method="POST" action="{{ route('ccr.qa.submit',$ccr->id) }}">@csrf
<button @disabled($report['blocker_count']>0) class="rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:white">Submit assessment to QA</button></form></section>
@endif
@if($row && $row->status==='submitted' && (int)$row->reviewer_user_id===auth()->id() && auth()->user()->hasRole('qa-reviewer'))
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">Independent QA decision</h2>
<form class="mt-3" method="POST" action="{{ route('ccr.qa.decide',$ccr->id) }}">@csrf
<label class="block font-semibold">Decision rationale (minimum 15 characters)<textarea name="decision_comment" minlength="15" maxlength="5000" required rows="4" class="mt-2 w-full rounded-lg border p-3"></textarea></label>
<div class="mt-3 flex flex-wrap gap-2"><button name="decision" value="preapproved" @disabled($stale || $report['blocker_count']>0) class="rounded-lg px-4 py-3 font-semibold" style="background:#0f8b8d;color:white">Grant QA pre-approval</button>
<button name="decision" value="returned" class="rounded-lg px-4 py-3 font-semibold" style="background:#a3452d;color:white">Return corrections</button>
<button name="decision" value="rejected" class="rounded-lg px-4 py-3 font-semibold" style="background:#713c48;color:white">Reject</button></div></form></section>
@endif
<section class="mt-5 rounded-xl border p-5" style="background:#fff7e6;color:#704500;border-color:#dfa64b"><strong>Limits of this phase</strong><p>Any zero-blocker result is only a preliminary completeness check. Evidence authenticity, SOP conformity, regulatory market releases, CRB authorization and implementation are not established here. An old QA decision becomes stale when source assessment data changes.</p></section>
</main></body></html>
