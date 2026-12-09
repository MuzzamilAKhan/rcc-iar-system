<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Questionnaire technical reviews | CMSoftware</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
<main class="mx-auto max-w-5xl p-6">
<h1 class="mt-5 text-2xl font-bold">My questionnaire technical reviews</h1>
<p class="mt-2 text-sm">Assigned QA reviewer only. Technical assessment is NOT company authorization or questionnaire activation.</p>
<section class="mt-5 rounded-xl border bg-white p-5">
@if($items->isEmpty())<p>No questionnaire reviews assigned.</p>@endif
@foreach($items as $item)
<div class="border-b py-3"><a class="font-semibold" style="color:var(--ra-accent)" href="{{ route('ccr.questionnaires.review.show', $item->id) }}">{{ $item->catalog_code }} · v{{ $item->version }}</a>
<span class="ml-2 text-sm">{{ strtoupper($item->status) }} · {{ $item->title }}</span></div>
@endforeach
{{ $items->links() }}
</section>
</main></body></html>
