<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Questionnaire technical comparison | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-6xl p-6">
<a style="color:var(--ra-accent)" href="{{ $isAdmin ? route('ccr.questionnaires.index') : route('ccr.questionnaires.review.queue') }}">&larr; {{ $isAdmin ? 'Questionnaire library' : 'My questionnaire technical reviews' }}</a>
<h1 class="mt-5 text-2xl font-bold">Questionnaire version comparison & technical review</h1>
<p class="mt-2 text-sm">{{ $version->catalog_code }} · v{{ $version->version }} · {{ $version->title }} · <strong>{{ strtoupper($version->status) }}</strong></p>
<p class="mt-2 text-sm">Source: {{ $version->source_reference }} · Revision: {{ $version->source_revision }} · Area: {{ $version->area_code }}</p>
<p class="mt-2 text-sm">Draft creator ID: {{ $version->created_by_user_id ?? 'Missing provenance' }} · Submitted by: {{ $version->submitted_by_user_id ?? 'Not submitted' }} · Assigned reviewer ID: {{ $version->reviewer_user_id ?? 'Unassigned' }}</p>
<p class="mt-2 text-sm">Previous version: {{ $previous ? 'v'.$previous->version : 'None' }} · Latest version: v{{ $latest }}. Comparison is by question position; changes do not imply regulatory significance.</p>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3 text-green-900">{{ session('success') }}</div>@endif
<section class="mt-5 rounded-xl border bg-white p-5">
<h2 class="font-bold">Version comparison (read-only)</h2>
<div class="overflow-x-auto"><table class="mt-3 w-full text-left text-sm"><thead><tr><th class="p-2">#</th><th class="p-2">Previous {{ $previous ? 'v'.$previous->version : '' }}</th><th class="p-2">Current v{{ $version->version }}</th><th class="p-2">Difference</th></tr></thead>
<tbody>@foreach($comparison as $row)<tr class="border-t"><td class="p-2">{{ $row['position'] }}</td><td class="p-2">{{ $row['old'] ?? '—' }}</td><td class="p-2">{{ $row['new'] ?? '—' }}</td><td class="p-2">{{ $row['changed'] ? 'Changed' : 'Unchanged' }}</td></tr>@endforeach</tbody></table></div>
</section>
@if($isAdmin && $version->status === 'draft' && (int)$version->version === $latest)
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Submit for independent technical QA review</h2>
<form method="POST" action="{{ route('ccr.questionnaires.review.submit', $version->id) }}" class="mt-3 space-y-3">@csrf
<label class="block font-semibold" for="reviewer_user_id">Independent active QA reviewer</label>
<select class="w-full rounded border p-2" name="reviewer_user_id" id="reviewer_user_id" required><option value="">Select reviewer</option>@foreach($reviewers as $reviewer)<option value="{{ $reviewer->id }}">{{ $reviewer->name }}</option>@endforeach</select>
<button type="submit" class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Submit draft for technical review</button>
</form></section>
@endif
@if($isReviewer && $version->status === 'submitted')
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Independent QA technical review</h2>
@if($errors->any())<ul class="mt-2 text-red-700">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<form method="POST" action="{{ route('ccr.questionnaires.review.decide', $version->id) }}" class="mt-3 space-y-3">@csrf
<label class="block font-semibold" for="decision">Decision</label><select class="w-full rounded border p-2" id="decision" name="decision" required><option value="reviewed">Technically reviewed</option><option value="returned">Return for new corrected version</option></select>
<label class="block font-semibold" for="review_comment">Technical review reason (15–5000 characters)</label><textarea class="w-full rounded border p-2" id="review_comment" name="review_comment" rows="4" maxlength="5000" required>{{ old('review_comment') }}</textarea>
<button type="submit" class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Record technical review only</button>
</form></section>
@endif
@if($version->review_comment)<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Technical review record</h2><p class="mt-2 text-sm">{{ $version->review_comment }}</p><p class="text-xs mt-2">Reviewer ID: {{ $version->reviewed_by_user_id }} · {{ $version->reviewed_at }}</p></section>@endif
@if($version->status === 'returned')<p class="mt-4 text-sm">Returned version remains immutable. Super Admin must create the next corrected draft version; no overwrite or silent resubmission.</p>@endif
<section class="mt-5 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">Review is technical metadata only: NO questionnaire approval, release, SME binding, AI eligibility, CCR authorization, implementation permission or market release.</section>
</main></body></html>
