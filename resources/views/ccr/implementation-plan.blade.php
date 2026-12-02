<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Action implementation plan | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.actions.my') }}" style="color:var(--ra-accent)">&larr; My CCR actions</a>
<h1 class="mt-5 text-2xl font-bold">Action #{{ $action->id }} — Implementation planning</h1>
<p class="mt-3"><a href="{{ route('ccr.implementation-readiness.show', $action->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold" style="background:#0e6b83!important;color:#fff!important">Read-only implementation readiness report</a></p>
<p class="mt-2">{{ $action->ccr_number }} · {{ $action->title }} · Action: <strong>{{ strtoupper($action->status) }}</strong> · CCR: <strong>{{ strtoupper($action->ccr_status) }}</strong></p>
<section class="mt-4 rounded-lg border p-4" style="border-color:#e3aa62;background:#fff7e6;color:#704500">
<strong>Planning only — implementation is NOT authorized.</strong>
<p class="mt-2">CRB policy is provisional. QA pre-approval and CRB recommendations do not constitute a formal release. No action execution, completion, document approval or market clearance can occur on this page.</p>
</section>
@if(session('success'))<div class="mt-4 rounded-lg p-4" role="status" style="background:#dcfce7;color:#166534">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg p-4" role="alert" style="background:#fff1f2;color:#9f1239"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">Read-only prerequisites</h2>
<p class="mt-2">Preliminary assessment blockers: <strong>{{ $report['assessment']['blocker_count'] }}</strong>. CRB readiness: <strong>{{ $report['candidate_complete'] ? 'PRELIMINARILY COMPLETE — NOT AUTHORIZED' : 'BLOCKED' }}</strong>.</p>
<p class="mt-2">Action evidence review: <strong>{{ strtoupper($evidence?->status ?? 'NOT STARTED') }}</strong>. Dependency: <strong>{{ $dependency ? '#'.$dependency->id.' — '.$dependency->title.' ('.$dependency->status.')' : 'None' }}</strong>.</p>
@if($report['issues'])<ul class="mt-3 list-disc pl-5">@foreach($report['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>@endif
<h3 class="mt-4 font-semibold">Registered market screenings (NOT release status)</h3>
@forelse($screenings as $screen)<p class="mt-1">{{ $screen->market_name }}: {{ $screen->status }}</p>@empty<p class="mt-1">No recorded market screenings. Regulatory discovery must be completed.</p>@endforelse
</section>
<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">
<h2 class="font-bold">Implementation plan — {{ strtoupper($plan?->status ?? 'NOT STARTED') }} @if($plan)(Revision {{ $plan->revision }})@endif</h2>
@if($canEdit)
<form class="mt-4 space-y-4" method="POST" action="{{ route('ccr.implementation-plan.save', $action->id) }}">@csrf
@foreach(['implementation_steps'=>'Proposed implementation steps','verification_criteria'=>'Verification / acceptance criteria','rollback_plan'=>'Rollback and contingency plan','dependency_notes'=>'Dependencies and prerequisites','market_restrictions'=>'Market-specific restrictions / explicit release holds'] as $key=>$label)
<label class="block font-semibold">{{ $label }}<textarea required minlength="{{ in_array($key,['dependency_notes','market_restrictions'],true) ? 15 : 20 }}" maxlength="{{ in_array($key,['dependency_notes','market_restrictions'],true) ? 5000 : 10000 }}" rows="4" name="{{ $key }}" class="mt-1 w-full rounded-lg border p-2" placeholder="Planning rationale only; do not claim completed execution">{{ old($key, $plan?->{$key}) }}</textarea></label>
@endforeach
<label class="block font-semibold">Proposed start (optional; NOT authorization)<input type="date" name="proposed_start_date" value="{{ old('proposed_start_date', $plan?->proposed_start_date) }}" class="mt-1 w-full rounded-lg border p-2"></label>
<label class="block font-semibold">Target end (optional)<input type="date" name="target_end_date" value="{{ old('target_end_date', $plan?->target_end_date) }}" class="mt-1 w-full rounded-lg border p-2"></label>
<button type="submit" class="rounded-lg px-5 py-3 font-semibold" style="background:#0f8b8d!important;color:#fff!important">Save planning draft</button>
</form>
@elseif($plan)
@foreach(['implementation_steps'=>'Proposed implementation steps','verification_criteria'=>'Verification criteria','rollback_plan'=>'Rollback / contingency','dependency_notes'=>'Dependencies','market_restrictions'=>'Market restrictions'] as $key=>$label)
<p class="mt-3 font-semibold">{{ $label }}</p><p class="whitespace-pre-wrap">{{ $plan->{$key} }}</p>
@endforeach
<p class="mt-3">Proposed dates: {{ $plan->proposed_start_date ?? 'Not set' }} → {{ $plan->target_end_date ?? 'Not set' }}</p>
@else<p class="mt-2">No implementation planning draft recorded. Only the assigned action owner may create one.</p>@endif
</section>
<p class="mt-4 text-sm">There is deliberately no Start, Execute, Complete, Approve or Release action on this screen.</p>
</main></body></html>
