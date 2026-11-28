<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>QA Work Queue | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><h1 class="text-2xl font-bold">My QA pre-approval queue</h1><p class="mt-2">Independent review only, not CRB/implementation or market release.</p>
@forelse($items as $item)<section class="mt-4 rounded-xl border bg-white p-5"><strong>{{ $item->ccr_number }} — {{ $item->title }}</strong><p class="mt-2">QA state: {{ strtoupper($item->status) }}</p><a class="mt-3 inline-block rounded-lg px-4 py-2" style="background:#0f8b8d;color:white" href="{{ route('ccr.qa.show',$item->change_control_record_id) }}">Open QA package</a></section>
@empty<section class="mt-5 rounded-xl border bg-white p-5">No QA packages assigned to you.</section>@endforelse
<div class="mt-4">{{ $items->links() }}</div></main></body></html>
