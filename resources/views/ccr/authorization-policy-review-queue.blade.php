<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Policy Draft Review Queue | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><h1 class="text-2xl font-bold">My authorization policy draft reviews</h1>
<p class="mt-2">Independent technical review only. Not SOP issuance, company authorization, QA/CRB approval or market release.</p>
@forelse($items as $item)<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)"><strong>{{ $item->ccr_number }} — {{ $item->title }}</strong><p class="mt-2">Status: {{ strtoupper($item->status) }} · Revision {{ $item->revision }}</p><a class="mt-3 inline-block rounded-lg px-4 py-2 font-semibold" style="background:#0f8b8d;color:#fff" href="{{ route('ccr.authorization-policy.review.show',$item->change_control_record_id) }}">Open review</a></section>
@empty<section class="mt-4 rounded-xl border bg-white p-5" style="border-color:var(--ra-stroke)">No policy draft reviews assigned.</section>@endforelse
<div class="mt-4">{{ $items->links() }}</div></main></body></html>
