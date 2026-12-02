<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Policy approval evidence | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><a href="{{ route('ccr.authorization-policy.show',$ccr->id) }}" style="color:var(--ra-accent)">&larr; Policy draft</a>
<h1 class="mt-5 text-2xl font-bold">{{ $ccr->ccr_number }} — SOP approval evidence verification</h1>
<p class="mt-2">CCR6E.3 records references to separately signed company documents. <strong>Metadata verification is NOT SOP activation, company authorization, QA/CRB approval, implementation permission or country market release.</strong></p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" style="background:#fff1f2;color:#9f1239"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p>CCR: <strong>{{ strtoupper($ccr->status) }}</strong> · Policy technical review: <strong>{{ strtoupper($policy->status) }}</strong> · Policy revision: {{ $policy->revision }}</p>
<p class="mt-2">Evidence: <strong>{{ strtoupper($evidence?->status ?? 'NOT RECORDED') }}</strong> @if($evidence) · Evidence revision {{ $evidence->revision }} · Policy snapshot {{ $evidence->policy_revision_snapshot }} @endif</p>
<p class="mt-2 text-sm">Controlled source and genuine signing authority must be independently checked outside this system. Do not enter confidential document contents.</p></section>
@if(auth()->user()->hasRole('super-admin') && $ccr->status==='draft' && $policy->status==='reviewed' && (int)$policy->reviewed_revision===(int)$policy->revision && (!$evidence || in_array($evidence->status,['draft','returned'],true)))
<form method="POST" action="{{ route('ccr.policy-evidence.save',$ccr->id) }}" class="mt-5 space-y-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">@csrf
<h2 class="font-bold">Source approval metadata (claim awaiting verification)</h2>
<label class="block">Approved SOP identifier<input required name="approved_sop_reference" maxlength="160" class="mt-2 w-full rounded-lg border p-3" value="{{ old('approved_sop_reference',$evidence?->approved_sop_reference ?? $policy->sop_identifier) }}"></label>
<label class="block">Approved SOP revision<input required name="approved_sop_revision" maxlength="80" class="mt-2 w-full rounded-lg border p-3" value="{{ old('approved_sop_revision',$evidence?->approved_sop_revision ?? $policy->sop_revision) }}"></label>
<label class="block">Controlled approval / sign-off record identifier<input required name="approval_record_reference" maxlength="160" class="mt-2 w-full rounded-lg border p-3" value="{{ old('approval_record_reference',$evidence?->approval_record_reference) }}" placeholder="TEST-APPROVAL-RECORD-001 (synthetic only)"></label>
<label class="block">Named approval authority / signatory on source<input required name="approval_authority" maxlength="160" class="mt-2 w-full rounded-lg border p-3" value="{{ old('approval_authority',$evidence?->approval_authority) }}" placeholder="Authorized Quality signatory — verify against company matrix"></label>
<label class="block">Source approval date<input required type="date" name="source_approval_date" class="mt-2 w-full rounded-lg border p-3" value="{{ old('source_approval_date',$evidence?->source_approval_date) }}"></label>
<label class="block">Scope, verification source and outstanding limitations<textarea required name="evidence_scope_and_limitations" minlength="30" maxlength="5000" rows="5" class="mt-2 w-full rounded-lg border p-3" placeholder="Record controlled source location, applicability and questions; references only">{{ old('evidence_scope_and_limitations',$evidence?->evidence_scope_and_limitations) }}</textarea></label>
<button class="rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:white">Save evidence metadata draft</button></form>
@endif
@if($evidence)
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><h2 class="font-bold">Recorded evidence reference</h2>
<p class="mt-3">SOP: {{ $evidence->approved_sop_reference }} · {{ $evidence->approved_sop_revision }}</p>
<p class="mt-2">Approval record: {{ $evidence->approval_record_reference }} · Signatory: {{ $evidence->approval_authority }} · Date: {{ $evidence->source_approval_date }}</p>
<p class="mt-2 whitespace-pre-wrap">{{ $evidence->evidence_scope_and_limitations }}</p>
@if($evidence->verification_comment)<p class="mt-3 whitespace-pre-wrap">Last verification note: {{ $evidence->verification_comment }}</p>@endif</section>
@endif
@if($evidence && in_array($evidence->status,['draft','returned'],true) && auth()->user()->hasRole('super-admin') && $ccr->status==='draft' && $policy->status==='reviewed' && (int)$evidence->policy_revision_snapshot===(int)$policy->revision)
<form class="mt-4" method="POST" action="{{ route('ccr.policy-evidence.submit',$ccr->id) }}">@csrf<button class="rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:white">Submit evidence reference for verification</button></form>
@endif
@if($evidence && $evidence->status==='submitted' && $ccr->status==='draft' && auth()->user()->hasRole('qa-reviewer') && auth()->id()===(int)$policy->reviewer_user_id && auth()->id()!==(int)$evidence->recorded_by_user_id)
<form class="mt-5 space-y-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)" method="POST" action="{{ route('ccr.policy-evidence.decide',$ccr->id) }}">@csrf
<h2 class="font-bold">Independent controlled-source verification</h2>
<label class="block"><input type="checkbox" name="source_checked" value="1"> I independently checked the controlled source, signatories, approval status and exact revision (required to verify)</label>
<label class="block">Verification findings / reasons<textarea required minlength="20" maxlength="5000" name="verification_comment" rows="4" class="mt-2 w-full rounded-lg border p-3"></textarea></label>
<button name="decision" value="verified" class="rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:white">Mark source evidence verified — NOT approval</button>
<button name="decision" value="returned" class="rounded-lg px-5 py-3 font-semibold" style="background:#a4442f;color:white">Return evidence for corrections</button></form>
@endif
<p class="mt-6 text-sm">No source files are uploaded, no signed approval is created and no release blockers are removed by this workflow.</p></main></body></html>
