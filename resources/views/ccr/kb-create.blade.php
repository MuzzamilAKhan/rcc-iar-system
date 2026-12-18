<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>New knowledge metadata version | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-4xl p-6"><a style="color:var(--ra-accent)" href="{{ route('ccr.kb.index') }}">&larr; Knowledge register</a>
<h1 class="mt-4 text-2xl font-bold">New controlled knowledge metadata revision</h1>
<p class="mt-2 text-sm">Same document code creates a new immutable numbered version only after the previous version is technically reviewed or returned. Do not enter document bodies, classified secrets, credentials, URLs or full repository paths.</p>
@if($errors->any())<section class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3 text-red-900"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<form method="POST" action="{{ route('ccr.kb.store') }}" class="mt-5 rounded-xl border bg-white p-5 space-y-4">@csrf
@php $fields = [
['document_code','Document code (e.g. TEST-KB-DESIGN)','TEST-KB-DESIGN'],
['title','Reference title (synthetic for UAT)','Synthetic Design Control SOP'],
['source_identifier','Source identifier (reference only)','TEST-SOP-001'],
['source_revision','Source revision','Rev A'],
['repository_reference','Opaque repository locator (not a URL/path)','TEST-VAULT/QA/001'],
]; @endphp
@foreach($fields as $field)<label class="block text-sm font-medium">{{ $field[1] }}<input required name="{{ $field[0] }}" value="{{ old($field[0]) }}" placeholder="{{ $field[2] }}" class="mt-1 block w-full rounded-lg border p-2"></label>@endforeach
<div class="grid gap-4 md:grid-cols-2">
<label class="block text-sm font-medium">Document type<select name="document_type" class="mt-1 w-full rounded-lg border p-2">@foreach(['sop'=>'SOP','standard'=>'Standard','regulation'=>'Regulation','guidance'=>'Guidance','technical_file'=>'Technical file','other'=>'Other'] as $k=>$v)<option value="{{ $k }}" @selected(old('document_type')===$k)>{{ $v }}</option>@endforeach</select></label>
<label class="block text-sm font-medium">Jurisdiction<select name="jurisdiction" class="mt-1 w-full rounded-lg border p-2">@foreach(['global','eu','gb','ni','us','other'] as $k)<option value="{{ $k }}" @selected(old('jurisdiction')===$k)>{{ strtoupper($k) }}</option>@endforeach</select></label>
<label class="block text-sm font-medium">Impact area (optional)<select name="area_code" class="mt-1 w-full rounded-lg border p-2"><option value="">Not area-specific</option>@foreach($areas as $k=>$v)<option value="{{ $k }}" @selected(old('area_code')===$k)>{{ $v }}</option>@endforeach</select></label>
<label class="block text-sm font-medium">Confidentiality<select name="confidentiality" class="mt-1 w-full rounded-lg border p-2">@foreach(['internal','confidential','restricted','public_reference'] as $k)<option value="{{ $k }}" @selected(old('confidentiality')===$k)>{{ strtoupper(str_replace('_',' ',$k)) }}</option>@endforeach</select></label>
<label class="block text-sm font-medium">Rights assertion (NOT verified)<select name="rights_basis" class="mt-1 w-full rounded-lg border p-2">@foreach(['not_recorded','internal_claimed','licensed_claimed','public_claimed'] as $k)<option value="{{ $k }}" @selected(old('rights_basis')===$k)>{{ strtoupper(str_replace('_',' ',$k)) }}</option>@endforeach</select></label>
</div>
<label class="flex gap-2 text-sm"><input type="checkbox" name="metadata_only_confirmed" value="1" required> I confirm this is metadata-only and contains no licensed document text, secrets or confidential content. It does not grant access or AI use.</label>
<button class="rounded-lg px-4 py-2 text-white" style="background:var(--ra-accent)">Save immutable draft metadata version</button>
</form><div class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-900">No source authenticity verification, company approval, operational release, SME binding, vectorization, AI ingestion or retrieval.</div></main></body></html>
