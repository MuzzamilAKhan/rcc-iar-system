<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Knowledge metadata review | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')<main class="mx-auto max-w-5xl p-6">
<a style="color:var(--ra-accent)" href="{{ $admin ? route('ccr.kb.index') : route('ccr.kb.queue') }}">&larr; {{ $admin ? 'Knowledge register' : 'My metadata reviews' }}</a>
<h1 class="mt-4 text-2xl font-bold">Controlled knowledge metadata — technical review</h1>
<p class="mt-2">{{ $document->document_code }} · v{{ $document->version }} · <strong>{{ strtoupper($document->status) }}</strong></p>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
<section class="mt-5 rounded-xl border bg-white p-5 space-y-2"><h2 class="font-bold">Immutable reference metadata</h2>
<p>Title: {{ $document->title }} · Type: {{ strtoupper($document->document_type) }}</p>
<p>Source: {{ $document->source_identifier }} · Revision: {{ $document->source_revision }}</p>
<p>Jurisdiction: {{ strtoupper($document->jurisdiction) }} · Impact area: {{ $document->area_code ?: 'Not assigned' }}</p>
<p>Confidentiality: {{ strtoupper($document->confidentiality) }} · Rights: {{ strtoupper($document->rights_basis) }} (unverified assertion)</p>
<p>Repository reference (opaque metadata only): {{ $document->repository_reference }}</p>
<p>Access scope: {{ strtoupper($document->access_scope) }}</p>
<p>Created by: {{ $document->created_by_user_id }} · Submitted by: {{ $document->submitted_by_user_id ?: 'Not submitted' }} · Reviewer: {{ $document->reviewer_user_id ?: 'Unassigned' }}</p>
@if($document->version < $latestVersion)<p class="text-amber-900">A newer version exists. Older versions cannot be reviewed or modified.</p>@endif
</section>
@if($admin && $document->status==='draft' && (int)$document->version===$latestVersion)
<form method="POST" action="{{ route('ccr.kb.submit',$document->id) }}" class="mt-4 rounded-xl border bg-white p-5">@csrf<h2 class="font-bold">Submit for independent QA technical metadata review</h2>
<label class="mt-2 block text-sm">Active independent QA reviewer<select name="reviewer_user_id" required class="mt-1 w-full rounded-lg border p-2"><option value="">Select reviewer</option>@foreach($reviewers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></label>
<button class="mt-3 rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Submit metadata for technical review</button></form>
@endif
@if($reviewer && $document->status==='submitted' && (int)$document->version===$latestVersion)
<form method="POST" action="{{ route('ccr.kb.decide',$document->id) }}" class="mt-4 rounded-xl border bg-white p-5 space-y-3">@csrf<h2 class="font-bold">Independent QA technical decision (metadata only)</h2>
<label class="block text-sm">Decision<select name="decision" class="mt-1 w-full rounded-lg border p-2"><option value="technically_reviewed">Technically reviewed (NOT approved)</option><option value="returned">Return for replacement revision</option></select></label>
<label class="block text-sm">Reason (15–5000 characters)<textarea required minlength="15" maxlength="5000" name="review_reason" class="mt-1 w-full rounded-lg border p-2" rows="4">{{ old('review_reason') }}</textarea></label>
<button class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Record technical metadata decision</button></form>
@endif
@if(in_array($document->status,['technically_reviewed','returned']))<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Recorded technical decision (read-only)</h2><p>{{ $document->review_reason }}</p><p class="mt-2 text-sm">Reviewer ID {{ $document->reviewed_by_user_id }} · {{ $document->reviewed_at }}</p></section>@endif
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">CCR16 — Secure source intake preflight</h2><p class="my-2">Rights, handling and AI boundary request metadata only. No actual document upload, AI authorization or source clearance.</p><a class="underline" style="color:#0f766e" href="{{ route('ccr.source-intake.show',$document->id) }}">Open source intake authorization preflight</a></section>
@if($admin)<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">CCR17 — Private fictional file sandbox</h2><p class="mt-2 text-sm">Local invented TEST text only; encrypted private disk, restricted review and access revocation. No real source ingestion.</p><a style="color:#0f766e" href="{{ route('ccr.synthetic-file.show',$document->id) }}">Open private fictional file test</a></section>@endif
@if($admin)<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">CCR12 — Synthetic source excerpt sandbox</h2><p class="my-2">Fictional local-only text with independent QA metadata review. NOT real source ingestion or AI eligibility.</p><a style="color:#0f766e" href="{{ route('ccr.kb.excerpts.index',$document->id) }}">Open fictional excerpt register</a></section>@endif
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900"><strong>NOT APPROVED / NOT AI ELIGIBLE.</strong> Metadata reviews do not verify source authenticity, permitted licensing, controlled content, access rights, effective revision or signatory authorization. No uploads, AI retrieval or operational use.</section>
</main></body></html>
