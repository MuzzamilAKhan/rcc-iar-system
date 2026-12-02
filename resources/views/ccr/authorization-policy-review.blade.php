<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Policy Draft Technical Review | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><a style="color:var(--ra-accent)" href="{{ route('ccr.authorization-policy.review.queue') }}">&larr; Review queue</a>
<h1 class="mt-5 text-2xl font-bold">{{ $ccr->ccr_number }} — Independent policy draft review</h1>
<p class="mt-2">Status: <strong>{{ strtoupper($policy->status) }}</strong> · Revision {{ $policy->revision }} · Submitted revision {{ $policy->submitted_revision ?? '—' }}</p>
<p class="mt-2">This is a non-binding technical review of policy configuration, NOT approval or activation of the SOP.</p>
@if(session('success'))<div class="mt-4 rounded-lg p-4" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
<section class="mt-5 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><h2 class="font-bold">Submitted policy</h2>
<p class="mt-3"><strong>SOP:</strong> {{ $policy->sop_identifier }} · {{ $policy->sop_revision }}</p>
@foreach(['approval_authorities'=>'Authorities and signing sequence','independence_rules'=>'Independence rules','required_evidence'=>'Evidence controls','market_release_rules'=>'Market release restrictions','reassessment_triggers'=>'Reassessment triggers'] as $key=>$label)
<h3 class="mt-4 font-semibold">{{ $label }}</h3><p class="mt-1 whitespace-pre-wrap">{{ $policy->{$key} }}</p>@endforeach</section>
@if($policy->review_comment)<section class="mt-4 rounded-xl border p-5" style="border-color:var(--ra-stroke)"><strong>Last reviewer comment</strong><p class="mt-2 whitespace-pre-wrap">{{ $policy->review_comment }}</p></section>@endif
@if($policy->status==='submitted' && $ccr->status==='draft' && (int)$policy->reviewer_user_id===auth()->id() && auth()->user()->hasRole('qa-reviewer'))
<form class="mt-4 space-y-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)" method="POST" action="{{ route('ccr.authorization-policy.review.decide',$ccr->id) }}">@csrf
<label class="block font-semibold">Technical review rationale / corrections<textarea required minlength="15" maxlength="5000" rows="4" name="review_comment" class="mt-2 w-full rounded-lg border p-3" placeholder="Record specific gaps or the evidence for technical review"></textarea></label>
<button name="decision" value="reviewed" class="rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d;color:#fff">Mark technically reviewed (not approved)</button>
<button name="decision" value="returned" class="rounded-lg px-5 py-3 font-semibold" style="background:#a4442f;color:#fff">Return for corrections</button>
</form>@endif
<p class="mt-5 text-sm">No formal policy approval, activation, execution, release or completion is available here.</p></main></body></html>
