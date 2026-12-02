<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Authorization Policy Draft | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.show',$ccr->id) }}" style="color:var(--ra-accent)">&larr; {{ $ccr->ccr_number }}</a>
<h1 class="mt-5 text-2xl font-bold">Controlled authorization policy — company draft</h1>
<p class="mt-2">Capture client-specific SOP policy requirements. This is a <strong>DRAFT configuration only</strong>, not company approval, QA/CRB authorization, implementation execution, controlled document release or market clearance.</p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" role="status" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" role="alert" style="background:#fff1f2;color:#9f1239"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<p>CCR status: <strong>{{ strtoupper($ccr->status) }}</strong></p>
<p class="mt-2">Policy status: <strong>{{ strtoupper($policy?->status ?? 'not configured') }}</strong> · Revision: <strong>{{ $policy?->revision ?? '—' }}</strong></p>
<p class="mt-2 text-sm">Draft metadata only; review the source SOP and authority matrix with qualified client representatives before any separate formal approval process.</p>
</section>
@php
$fields = [
 'approval_authorities'=>'Proposed approval authorities and signing sequence',
 'independence_rules'=>'Segregation of duties and conflict-of-interest rules',
 'required_evidence'=>'Required verified evidence and document controls',
 'market_release_rules'=>'Market-specific filing, clearance and release restrictions',
 'reassessment_triggers'=>'Material change, new evidence and reassessment triggers',
];
@endphp
@if(auth()->user()->hasRole('super-admin') && $ccr->status === 'draft' && (!$policy || in_array($policy->status,['draft','returned'],true)))
<form method="POST" action="{{ route('ccr.authorization-policy.save',$ccr->id) }}" class="mt-5 space-y-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">@csrf
<label class="block font-semibold">Controlled SOP identifier<input name="sop_identifier" required minlength="3" maxlength="120" class="mt-2 w-full rounded-lg border p-3" value="{{ old('sop_identifier',$policy?->sop_identifier) }}" placeholder="e.g. SOP-000016 (confirm applicability)"></label>
<label class="block font-semibold">SOP revision<input name="sop_revision" required maxlength="80" class="mt-2 w-full rounded-lg border p-3" value="{{ old('sop_revision',$policy?->sop_revision) }}" placeholder="Controlled revision identifier"></label>
@foreach($fields as $field=>$label)
<label class="block font-semibold">{{ $label }}<textarea name="{{ $field }}" required minlength="20" maxlength="5000" rows="4" class="mt-2 w-full rounded-lg border p-3" placeholder="Proposed requirement, source section and responsible client role. Not yet approved.">{{ old($field,$policy?->{$field}) }}</textarea></label>
@endforeach
<button type="submit" class="rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d!important;color:#fff!important">Save authorization policy draft</button>
</form>
@elseif($policy)
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><h2 class="font-bold">Recorded draft</h2>
<p class="mt-3"><strong>SOP:</strong> {{ $policy->sop_identifier }} · {{ $policy->sop_revision }}</p>
@foreach($fields as $field=>$label)<h3 class="mt-4 font-semibold">{{ $label }}</h3><p class="mt-1 whitespace-pre-wrap">{{ $policy->{$field} }}</p>@endforeach
</section>
@endif
@if($policy && $policy->review_comment && $policy->status==='returned')
<section class="mt-4 rounded-xl border p-4" style="background:#fff7e6;color:#704500;border-color:#e3aa62"><strong>Returned for corrections</strong><p class="mt-2 whitespace-pre-wrap">{{ $policy->review_comment }}</p></section>
@endif
@if(auth()->user()->hasRole('super-admin') && $policy && in_array($policy->status,['draft','returned'],true) && $ccr->status==='draft')
<form method="POST" action="{{ route('ccr.authorization-policy.review.submit',$ccr->id) }}" class="mt-4 space-y-3 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">@csrf
<h2 class="font-bold">Submit draft revision {{ $policy->revision }} for independent technical review</h2>
<label class="block font-semibold">Qualified independent QA reviewer<select name="reviewer_user_id" required class="mt-2 w-full rounded-lg border p-3"><option value="">Select reviewer</option>
@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}" @selected((int)old('reviewer_user_id',$policy->reviewer_user_id)===(int)$reviewer->id)>{{ $reviewer->name }}</option>@endforeach
</select></label>
<button type="submit" class="rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:#fff">Submit policy DRAFT for review</button>
</form>
@endif
@if($policy && $policy->reviewer_user_id)
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><p>Review state: <strong>{{ strtoupper($policy->status) }}</strong> · Reviewer ID {{ $policy->reviewer_user_id }}</p>
@if($policy->review_comment)<p class="mt-2 whitespace-pre-wrap">Review notes: {{ $policy->review_comment }}</p>@endif
<a style="color:var(--ra-accent)" href="{{ route('ccr.authorization-policy.review.show',$ccr->id) }}">Open technical review details</a></section>
@endif
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><h2 class="font-bold">CCR6E.3 — Company SOP approval source evidence</h2><p class="mt-2 text-sm">Record and independently verify references to separately approved company documents. This does not approve the policy or release any CCR.</p><a class="mt-3 inline-block rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83;color:#fff" href="{{ route('ccr.policy-evidence.show',$ccr->id) }}">Open SOP approval evidence register</a></section>
<p class="mt-5 text-sm">There is deliberately no Approve, Sign, Execute, Complete or Release action in this phase. Configuration does not remove existing readiness blockers.</p>
</main></body></html>
