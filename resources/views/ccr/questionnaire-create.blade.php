<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>New CCR questionnaire draft | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-4xl p-6">
<a href="{{ route('ccr.questionnaires.index') }}" style="color:var(--ra-accent)">&larr; Questionnaire library</a>
<h1 class="mt-5 text-2xl font-bold">New controlled questionnaire draft version</h1>
<p class="mt-2 text-sm">Super Admin only. Manual draft entry; every save creates a new immutable draft version. No import, publication, AI generation or SME assignment.</p>
@if($errors->any())<div class="mt-4 rounded-lg border border-red-400 bg-red-50 p-4 text-red-900"><strong>Validation errors</strong><ul class="mt-2 list-disc pl-6">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('ccr.questionnaires.store') }}" class="mt-5 rounded-xl border bg-white p-5 space-y-5">@csrf
<div><label class="block font-semibold" for="area_code">Assessment area</label><select id="area_code" name="area_code" required class="mt-1 w-full rounded border p-2"><option value="">Select area</option>@foreach($areas as $code => $name)<option value="{{ $code }}" @selected(old('area_code') === $code)>{{ $name }}</option>@endforeach</select></div>
<div><label class="block font-semibold" for="catalog_code">Catalog code (e.g. TEST-DESIGN)</label><input id="catalog_code" name="catalog_code" required maxlength="80" value="{{ old('catalog_code') }}" class="mt-1 w-full rounded border p-2"><p class="text-xs mt-1">Reuse a catalog code with the same area to create the next numbered version. Uppercase A–Z, digits, hyphen and underscore only.</p></div>
<div><label class="block font-semibold" for="title">Draft title</label><input id="title" name="title" required maxlength="160" value="{{ old('title') }}" class="mt-1 w-full rounded border p-2"></div>
<div><label class="block font-semibold" for="source_reference">Source reference</label><input id="source_reference" name="source_reference" required maxlength="160" value="{{ old('source_reference') }}" class="mt-1 w-full rounded border p-2"></div>
<div><label class="block font-semibold" for="source_revision">Source revision</label><input id="source_revision" name="source_revision" required maxlength="80" value="{{ old('source_revision') }}" class="mt-1 w-full rounded border p-2"></div>
<div><label class="block font-semibold" for="scope_notes">Scope notes (optional)</label><textarea id="scope_notes" name="scope_notes" rows="3" maxlength="2000" class="mt-1 w-full rounded border p-2">{{ old('scope_notes') }}</textarea></div>
<div><label class="block font-semibold" for="questions">Questions — one per line (1–40)</label><textarea id="questions" name="questions" rows="9" maxlength="50000" required class="mt-1 w-full rounded border p-2" placeholder="Synthetic question one for testing?&#10;Synthetic question two for testing?">{{ old('questions') }}</textarea><p class="text-xs mt-1">Each question 10–1000 characters. Do not paste confidential/licensed content until its approved storage and access rights are confirmed. Use synthetic questions for local UAT.</p></div>
<div><label class="flex gap-2 items-start"><input type="checkbox" name="content_authorized" value="1" required @checked(old('content_authorized'))> <span>I confirm that I am authorized to enter this content in this local environment; this does not approve the questionnaire for operational use.</span></label></div>
<button type="submit" class="rounded-lg px-5 py-3 text-white font-semibold" style="background:var(--ra-accent)">Save draft version only</button>
</form>
<section class="mt-5 rounded-xl border border-amber-400 bg-amber-50 p-4 text-amber-900">The catalog is not an approved SOP, released questionnaire, validated assessment, or source for AI. Existing CCR / SME workflow remains independent.</section>
</main></body></html>
