<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CCR18 synthetic passages | RegAtlas</title>@vite(['resources/css/app.css','resources/js/app.js'])</head><body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><a href="{{ route('ccr.synthetic-file.show',$doc->id) }}" style="color:#0f766e">&larr; Encrypted source test</a>
<h1 class="mt-4 text-2xl font-bold">CCR18 — Restricted synthetic passage manifest</h1>
<p class="mt-2">{{ $doc->document_code }} v{{ $doc->version }} · Revision {{ $doc->source_revision }} · {{ strtoupper($doc->jurisdiction) }} · {{ $doc->area_code }}</p>
<section class="mt-5 rounded-xl border bg-white p-5"><h2 class="font-bold">Read-only provenance and security status</h2>
<p class="mt-2">State: <strong>{{ $report['state'] }}</strong> · Real verified citations: <strong>0</strong> · External AI: <strong>DISABLED</strong></p>
<p class="mt-2">Source SHA-256: <code class="break-all">{{ $report['source_sha256'] ?? 'NONE' }}</code></p>
<p class="mt-2">Manifest SHA-256: <code class="break-all">{{ $report['manifest_sha256'] ?? 'BLOCKED' }}</code></p>
<h3 class="mt-4 font-semibold">Outstanding safety blockers</h3><ul class="mt-1 list-disc pl-6">@foreach($report['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
</section>
@if($report['state'] === 'SYNTHETIC_PASSAGES_AVAILABLE')
<section class="mt-4 rounded-xl border bg-white p-5"><h2 class="font-bold">Human-only fictional passage lookup</h2><form method="GET" action="{{ route('ccr.synthetic-passages.show',$doc->id) }}" class="mt-3 space-y-2"><label class="block">Search must begin with TEST<input name="q" maxlength="76" value="{{ $query }}" placeholder="TEST" class="mt-1 block w-full rounded-lg border p-2"></label><button type="submit" style="background:#0f766e!important;color:white!important;border-radius:8px;border:2px solid #115e59;padding:10px 18px;font-weight:700">Search invented passages</button></form>
@if($searchError)<p class="mt-2 text-red-800">{{ $searchError }}</p>@endif
<p class="mt-4">Matching fictional passages: <strong>{{ count($visible) }}</strong> / {{ count($report['passages']) }}</p>
@foreach($visible as $passage)<article class="mt-3 rounded-lg border p-4"><h3 class="font-bold">{{ $passage['locator'] }}</h3><p class="mt-2 text-sm">SHA-256: <code class="break-all">{{ $passage['sha256'] }}</code> · {{ $passage['bytes'] }} bytes</p><p class="mt-2 whitespace-pre-wrap">{{ $passage['text'] }}</p></article>@endforeach
</section>
@endif
<section class="mt-4 rounded-xl border border-amber-400 bg-amber-50 p-5 text-amber-950"><strong>LOCAL SYNTHETIC DIAGNOSTIC ONLY.</strong> This report does not create verified citations, release a source, authorize an SME decision, approve any regulatory outcome, persist extracted plaintext, or send data to an AI provider. A revoked or stale source exposes no passages.</section></main></body></html>
