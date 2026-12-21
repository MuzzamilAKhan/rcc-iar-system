<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CCR17 private fictional file | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<a href="{{ route('ccr.source-intake.show', $doc->id) }}" style="color:#0f766e">&larr; Intake preflight</a>
<h1 class="mt-4 text-2xl font-bold">CCR17 — Private encrypted fictional source test</h1>
<p class="mt-2">{{ $doc->document_code }} v{{ $doc->version }} · Local-only invented TEST text · No regulated document ingestion</p>
@if(session('success'))<div class="mt-4 rounded-lg border border-green-300 bg-green-50 p-3">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mt-4 rounded-lg border border-red-300 bg-red-50 p-3">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">Security gate — permanently fail closed for real sources</h2>
<p class="mt-2">CCR16 metadata preflight: <strong>{{ $gateReport['preflight'] }}</strong> · Real file intake: <strong>DISABLED</strong> · AI processing: <strong>DISABLED</strong> · License clearance: <strong>NOT VERIFIED</strong></p>
<p class="mt-2 text-sm">Only locally invented ASCII TEST: text can be stored. This is an encryption, authorization, integrity and revocation engineering test—not an approved content library.</p>
</section>
@if($record)
<section class="mt-4 rounded-xl border bg-white p-5 space-y-2"><h2 class="font-bold">Encrypted fictional object (restricted)</h2>
<p>State: <strong>{{ strtoupper($record->status) }}</strong> · SHA-256: <code class="break-all">{{ $record->plaintext_sha256 }}</code></p>
<p>Plaintext size: {{ $record->plaintext_bytes }} bytes · Live check: <strong>{{ $integrity['state'] }}</strong></p>
@if($integrity['text'] !== null)<div class="rounded-lg border bg-slate-50 p-3 whitespace-pre-wrap text-sm">{{ $integrity['text'] }}</div>@endif
@if($admin && $record->status === 'stored_synthetic')<form method="POST" action="{{ route('ccr.synthetic-file.revoke', $doc->id) }}" class="mt-3">@csrf<button type="submit" style="background:#9f1239;color:white;border:2px solid #881337;border-radius:8px;padding:12px 18px;font-weight:700">Revoke synthetic file access</button></form>@endif
</section>
@elseif($admin && $gateReport['preflight'] === 'METADATA_CHECKED_ONLY')
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Store invented local TEST text (4 KB max)</h2>
<p class="mt-2 text-sm">Create a plaintext .txt file beginning with <code>TEST: </code>. No real client information, licensed text, URLs, emails, names, patients, product records or secrets. The server encrypts this text before private storage.</p>
<form method="POST" enctype="multipart/form-data" action="{{ route('ccr.synthetic-file.store', $doc->id) }}" class="mt-3 space-y-3">@csrf
<label class="block">Invented text file (.txt only)<input type="file" accept=".txt,text/plain" name="synthetic_file" required class="mt-2 block w-full rounded-lg border p-2"></label>
<label class="block text-sm"><input type="checkbox" name="synthetic_only_confirmed" value="1" required> I confirm this is wholly fictional, locally created test data and contains no client or licensed content.</label>
<button type="submit" style="background:#0f766e;color:white;border:2px solid #115e59;border-radius:8px;padding:12px 18px;font-weight:700">Encrypt and store synthetic test file</button></form>
</section>
@endif
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">CCR18 — Fictional passage manifest and restricted search</h2>
<p class="mt-2 text-sm">Local-only deterministic passages from the existing encrypted TEST object; no indexed plaintext, verified citations, source release or AI use.</p>
<a href="{{ route('ccr.synthetic-passages.show',$doc->id) }}" class="underline" style="color:#0f766e">Open restricted fictional passage manifest</a></section>
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-950"><strong>NOT FOR REAL CLIENT FILES OR PRODUCTION.</strong> No download endpoint, public URL, embedding, AI retrieval, actual source verification, licensing clearance or corporate approval.</section>
</main></body></html>
