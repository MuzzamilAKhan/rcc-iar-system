<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $record->ccr_number }} | CMSoftware</title>@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-100 text-slate-900">@include('partials.regatlas-navigation')
    <main class="mx-auto max-w-4xl p-6"><a href="{{ route('ccr.index') }}" class="text-indigo-700">&larr; Change
            Control</a>
        <section class="mt-5 rounded-xl bg-white p-6 shadow-sm">
            <h1 class="text-2xl font-bold">{{ $record->ccr_number }}</h1>
            <p class="mt-2 text-lg">{{ $record->title }}</p>
            <p class="text-sm text-slate-500">Status: {{ strtoupper($record->status) }} · Type:
                {{ $record->change_type }} · {{ $record->change_duration }}</p>
            @if(session('success'))
            <p class="mt-3 text-green-700">{{ session('success') }}</p>@endif
            <h2 class="mt-5 text-lg font-bold">Linked devices</h2>
            <ul class="mt-2 list-disc pl-5">@foreach($products as $product)
            <li>{{ $product->sap_code }} — {{ $product->product_name }}</li>@endforeach
            </ul>
            @foreach(['current_state' => 'Current state', 'proposed_state' => 'Proposed state', 'reason_for_change' => 'Reason for change', 'affected_scope' => 'Affected scope'] as $key => $label)
                <h2 class="mt-5 font-bold">{{ $label }}</h2>
            <p class="mt-1 whitespace-pre-wrap">{{ $record->$key ?: 'Not specified' }}</p>@endforeach
            <div class="mt-6">
                <a href="{{ route('ccr.impacts.edit', $record->id) }}"
                    class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm"
                    style="background-color:#0f8b8d !important; color:#ffffff !important; text-decoration:none;">
                    Select cross-functional impact areas
                </a>
            </div>
            <div class="mt-4"><a href="{{ route('ccr.sme.index', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0f8b8d!important;color:white!important;text-decoration:none">Assign SME assessments</a></div>
                        <div class="mt-4"><a href="{{ route('ccr.documents.index', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0f8b8d!important;color:#fff!important;text-decoration:none">Document &amp; evidence traceability</a></div>
            <div class="mt-4"><a href="{{ route('ccr.actions.index', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0f8b8d!important;color:#fff!important;text-decoration:none">Proposed action register</a></div>
            <div class="mt-4"><a href="{{ route('ccr.authorization-policy.show', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:#fff!important;text-decoration:none">Authorization policy (company draft)</a></div>
            <div class="mt-4"><a href="{{ route('ccr.crb.show', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:white!important;text-decoration:none">CRB governance &amp; readiness</a></div>
            <div class="mt-4"><a href="{{ route('ccr.qa.show', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:white!important;text-decoration:none">Controlled QA pre-approval</a></div>
            <div class="mt-4"><a href="{{ route('ccr.authorization-governance.readiness', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:#fff!important;text-decoration:none">SOP governance evidence readiness (read-only)</a></div>
            <div class="mt-4"><a href="{{ route('ccr.approval-readiness.show', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:#fff!important;text-decoration:none">Preliminary approval-readiness preview</a></div>
            <div class="mt-4"><a href="{{ route('ccr.regulatory-markets.index', $record->id) }}" class="inline-block rounded-lg px-5 py-3 font-semibold shadow-sm" style="background-color:#0e6b83!important;color:white!important;text-decoration:none">Mandatory regulatory market screening</a></div>
            <p class="mt-5 text-sm text-slate-500">SME draft, submission and independent assessment review are available. Regulatory market screening discovery is available; human regulatory conclusions, QA/CRB approval, implementation and closure are not enabled yet.</p>
        </section>
    </main>
</body>

</html>
