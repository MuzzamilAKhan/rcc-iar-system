<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My CRB Memberships | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6"><h1 class="text-2xl font-bold">My CCR board memberships</h1><p class="mt-2">CRB governance and provisional non-binding recommendation workspace. Voting is gated by valid QA pre-approval, complete readiness, quorum and unchanged snapshot; never implementation authorization.</p>
@forelse($items as $item)
<section class="mt-4 rounded-xl border bg-white p-5"><strong>{{ $item->ccr_number }} — {{ $item->title }}</strong><p class="mt-2">Board: {{ strtoupper($item->status) }} · Quorum: {{ $item->required_quorum }}</p><a class="mt-3 inline-block rounded-lg px-4 py-3 font-semibold" style="background:#0f8b8d;color:#fff" href="{{ route('ccr.crb.show',$item->change_control_record_id) }}">Open governance preview</a></section>
@empty<section class="mt-4 rounded-xl border bg-white p-5">No CRB boards assigned to your account.</section>@endforelse
</main></body></html>
