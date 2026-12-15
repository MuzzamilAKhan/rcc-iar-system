<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Questionnaire source evidence drafts | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.questionnaires.index') }}" style="color:var(--ra-accent)">&larr; Questionnaire library</a>
<h1 class="mt-5 text-2xl font-bold">Questionnaire source evidence register — draft only</h1>
<p class="mt-2 text-sm">{{ $version->catalog_code }} · v{{ $version->version }} · {{ $version->title }} · {{ strtoupper($version->status) }}</p>
<p class="mt-1 text-sm">Questionnaire source: {{ $version->source_reference ?: 'Missing' }} · Revision: {{ $version->source_revision ?: 'Missing' }}</p>
<p class="mt-2 text-sm">Super Admin only. This records claimed source-check metadata, NOT verified authenticity, document approval, questionnaire release or AI permission.</p>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3 text-green-900">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg border border-red-400 bg-red-50 p-4 text-red-900"><strong>Validation errors</strong><ul class="mt-2 list-disc pl-6">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<section class="mt-5 rounded-xl border bg-white p-5">
<h2 class="font-bold">Recorded draft references ({{ $entries->count() }})</h2>
@if($entries->isEmpty())<p class="mt-2 text-sm">No source evidence metadata recorded yet.</p>
@else<div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-2">Reference</th><th class="p-2">Document / revision</th><th class="p-2">Custodian</th><th class="p-2">Location (reference only)</th><th class="p-2">Source checked on</th><th class="p-2">Status</th></tr></thead><tbody>
@foreach($entries as $entry)<tr class="border-t"><td class="p-2">{{ $entry->evidence_reference }}</td><td class="p-2">{{ $entry->document_identifier }} · {{ $entry->document_revision }}</td><td class="p-2">{{ $entry->custodian }}</td><td class="p-2">{{ $entry->reference_location }}</td><td class="p-2">{{ $entry->source_checked_on }}</td><td class="p-2">{{ strtoupper($entry->status) }} · <a style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.evidence.review.show',$entry->id) }}">Technical metadata review</a></td></tr>@endforeach
</tbody></table></div>@endif
</section>
<section class="mt-4 rounded-xl border bg-white p-5">
<h2 class="font-bold">Add reference-only draft evidence</h2>
<form method="POST" action="{{ route('ccr.questionnaires.evidence.store', $version->id) }}" class="mt-3 space-y-4">@csrf
@foreach(['document_identifier'=>'Document identifier','document_revision'=>'Document revision','evidence_reference'=>'Unique evidence reference','custodian'=>'Source custodian / department','reference_location'=>'Controlled repository reference (no secrets, URLs or uploads)'] as $name => $label)
<div><label for="{{ $name }}" class="block font-semibold">{{ $label }}</label><input id="{{ $name }}" name="{{ $name }}" type="text" required maxlength="{{ $name === 'reference_location' ? '255' : '160' }}" value="{{ old($name) }}" class="mt-1 w-full rounded border p-2"></div>
@endforeach
<div><label for="source_checked_on" class="block font-semibold">Date source was checked (metadata only)</label><input type="date" id="source_checked_on" name="source_checked_on" required max="{{ now()->toDateString() }}" value="{{ old('source_checked_on') }}" class="mt-1 w-full rounded border p-2"></div>
<label class="flex gap-2 items-start"><input type="checkbox" name="metadata_only_confirmation" value="1" required><span>I confirm this is reference metadata only and does not verify the document, grant approval, activate questions or authorize AI use.</span></label>
<button type="submit" class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Record draft reference only</button>
</form></section>
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-4 text-amber-900">Records are append-only drafts. No editing, deleting, file uploads, external document retrieval, approval, activation, SME binding or market release.</section>
</main></body></html>
