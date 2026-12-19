<script>(function () { try { if (localStorage.getItem('regatlas-theme') === 'dark') document.documentElement.dataset.raTheme = 'dark' } catch (e) { } })();</script>
@auth
    <aside class="ra-sidebar" id="ra-sidebar" aria-label="Workspace navigation">
        <a class="ra-sidebar-brand" href="{{ route('dashboard') }}"><span
                class="ra-logo">R</span><span><strong>RegAtlas</strong><small>Regulatory Workspace</small></span></a>
        <p class="ra-sidebar-label">WORKSPACE</p>
        <nav class="ra-sidebar-menu" aria-label="Primary navigation">
            <a href="{{ route('ccr.index') }}" @if(request()->routeIs('ccr.*')) aria-current="page" @endif><span
                    aria-hidden="true">▣</span> Change control</a>
            <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif><span
                    aria-hidden="true">▦</span> Dashboard</a>
            @can('iar.create')<a href="{{ route('iar.create') }}" @if(request()->routeIs('iar.create')) aria-current="page"
            @endif><span aria-hidden="true">＋</span> New assessment</a>@endcan
            @if(auth()->user()->can('iar.view.own') || auth()->user()->can('iar.view.all') || auth()->user()->can('iar.view.assigned'))
                <a href="{{ route('iar.index') }}" @if(request()->routeIs('iar.index') || request()->routeIs('iar.edit') || request()->routeIs('iar.show') || request()->routeIs('iar.readiness')) aria-current="page" @endif><span
                        aria-hidden="true">▤</span> Impact assessments</a>
            @endif
            <a href="{{ route('ccr.sme-drafts.index') }}" @if(request()->routeIs('ccr.sme-drafts.*')) aria-current="page"
            @endif><span aria-hidden="true">✎</span> My CCR assessments</a>
            <a href="{{ route('ccr.actions.my') }}" @if(request()->routeIs('ccr.actions.my')) aria-current="page" @endif><span aria-hidden="true">☷</span> My CCR actions</a>
            <a href="{{ route('ccr.regulatory-drafts.my') }}" @if(request()->routeIs('ccr.regulatory-drafts.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> My regulatory assessments</a>
            @role('crb-member')
            <a href="{{ route('ccr.crb.queue') }}" @if(request()->routeIs('ccr.crb.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> My CRB memberships</a>
            @endrole
            @role('qa-reviewer')
            <a href="{{ route('ccr.qa.queue') }}" @if(request()->routeIs('ccr.qa.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> My QA pre-approvals</a>
            @endrole
            {{-- CCR5C: independent preliminary evidence-package review queue --}}
            @role('super-admin')
            <a href="{{ route('ccr.action-evidence.queue') }}" @if(request()->routeIs('ccr.action-evidence.queue','ccr.action-evidence.review')) aria-current="page" @endif><span aria-hidden="true">▤</span> Action evidence reviews</a>
            @endrole
            {{-- CCR4C: independent RA market review queue --}}
            @role('super-admin')
            <a href="{{ route('ccr.regulatory-reviews.index') }}" @if(request()->routeIs('ccr.regulatory-reviews.index','ccr.regulatory-reviews.show')) aria-current="page" @endif><span aria-hidden="true">▤</span> Regulatory review queue</a>
            @endrole
            {{-- CCR3C: Independent SME review queue — Super Admin only --}}
            @role('super-admin')
            <a href="{{ route('ccr.sme-reviews.index') }}" @if(request()->routeIs('ccr.sme-reviews.index', 'ccr.sme-reviews.show')) aria-current="page" @endif>
                <span aria-hidden="true">▤</span> CCR review queue
            </a>
            @endrole
            @can('assessment.edit.assigned')<a href="{{ route('assessment.index') }}"
                @if(request()->routeIs('assessment.*')) aria-current="page" @endif><span aria-hidden="true">✓</span> My
            assessments</a>@endcan
            @can('manage-master-data')
                <a href="{{ route('admin.master-data') }}" @if(request()->routeIs('admin.master-data')) aria-current="page"
                @endif><span aria-hidden="true">▣</span> Master data</a>
                <a href="{{ route('admin.products') }}" @if(request()->routeIs('admin.products') || request()->routeIs('admin.products.show')) aria-current="page" @endif><span aria-hidden="true">◈</span>
                    Product registry</a>
                <a href="{{ route('admin.products.import.requests') }}"
                    @if(request()->routeIs('admin.products.import.requests*') || request()->routeIs('admin.products.import.evidence')) aria-current="page" @endif><span
                        aria-hidden="true">◇</span> Import approvals</a>
            @endcan
            @if(auth()->user()->can('manage-master-data') || auth()->user()->hasRole('global-ra'))
                <a href="{{ route('admin.import-issues') }}" @if(request()->routeIs('admin.import-issues')) aria-current="page"
                @endif><span aria-hidden="true">⚑</span> Import issues</a>
            @endif
            {{-- CCR7A: Super Admin only; read-only questionnaire library. --}}
            @role('super-admin')
            <a href="{{ route('ccr.questionnaires.index') }}" @if(request()->routeIs('ccr.questionnaires.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Questionnaire library</a>
            @endrole
            {{-- CCR9: metadata-only knowledge register and restricted QA review. --}}
            @role('super-admin')
            <a href="{{ route('ccr.kb.index') }}" @if(request()->routeIs('ccr.kb.index','ccr.kb.create','ccr.kb.store')) aria-current="page" @endif><span aria-hidden="true">▤</span> Knowledge register</a>
            <a href="{{ route('ccr.kb.excerpts.search') }}" @if(request()->routeIs('ccr.kb.excerpts.search')) aria-current="page" @endif><span aria-hidden="true">▤</span> Synthetic source search</a>
            @endrole
            @role('qa-reviewer')
            <a href="{{ route('ccr.source-intake.queue') }}" @if(request()->routeIs('ccr.source-intake.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Source intake preflight reviews</a>
            <a href="{{ route('ccr.kb.queue') }}" @if(request()->routeIs('ccr.kb.queue')) aria-current="page" @endif><span aria-hidden="true">▤</span> Knowledge reviews</a>
            <a href="{{ route('ccr.ai.citations.queue') }}" @if(request()->routeIs('ccr.ai.citations.queue','ccr.ai.citations.show')) aria-current="page" @endif><span aria-hidden="true">▤</span> Fictional citation reviews</a>
            <a href="{{ route('ccr.kb.excerpts.queue') }}" @if(request()->routeIs('ccr.kb.excerpts.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Synthetic source reviews</a>
            @endrole
            {{-- CCR7C: restricted QA questionnaire review queue. --}}
            @role('qa-reviewer')
            <a href="{{ route('ccr.questionnaires.review.queue') }}" @if(request()->routeIs('ccr.questionnaires.review.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Questionnaire reviews</a>
            @endrole
            @role('qa-reviewer')
            <a href="{{ route('ccr.questionnaires.evidence.review.queue') }}" @if(request()->routeIs('ccr.questionnaires.evidence.review.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Source evidence reviews</a>
            @endrole
            @role('super-admin')
            <a href="{{ route('ccr.ai.queue') }}" @if(request()->routeIs('ccr.ai.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> AI draft reviews</a>
            @endrole
            @role('super-admin')<a href="{{ route('admin.users') }}" @if(request()->routeIs('admin.users'))
            aria-current="page" @endif><span aria-hidden="true">♙</span> Users</a>@endrole
            @role('qa-reviewer')<a href="{{ route('ccr.authorization-policy.review.queue') }}" @if(request()->routeIs('ccr.authorization-policy.review.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Policy draft reviews</a>@endrole
       </nav>
        <div class="ra-sidebar-bottom">
            <a href="{{ route('profile.timezone.edit') }}" @if(request()->routeIs('profile.timezone.*')) aria-current="page"
            @endif><span aria-hidden="true">◷</span> My timezone</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><span aria-hidden="true">↪</span>
                    Sign out</button></form>
        </div>
    </aside>
    <header class="ra-workspace-bar" role="banner">
        <button type="button" class="ra-menu-toggle" id="ra-menu-toggle" aria-controls="ra-sidebar" aria-expanded="false"
            aria-label="Toggle menu">☰</button>
        <div class="ra-workspace-context"><strong>RegAtlas</strong><span>Regulatory intelligence workspace</span></div>
        <div class="ra-workspace-tools">
            {{-- Phase 6B.4A: user-scoped unread in-app reminder count. --}}
            @php
                $raReminderCount = \Illuminate\Support\Facades\DB::table('notification_logs')
                    ->where('recipient_user_id', auth()->id())
                    ->whereIn('event_type', ['iar.reminder.creator', 'iar.reminder.assessor'])
                    ->whereNull('read_at')
                    ->count();
            @endphp
            <a href="{{ route('iar.reminders') }}" class="ra-reminder-bell" @if(request()->routeIs('iar.reminders'))
            aria-current="page" @endif aria-label="My IAR reminders, {{ $raReminderCount }} unread"
                title="My IAR reminders">
                <span aria-hidden="true">♧</span><span class="ra-reminder-bell-label">Reminders</span>
                @if($raReminderCount > 0)<span
                class="ra-reminder-bubble">{{ $raReminderCount > 99 ? '99+' : $raReminderCount }}</span>@endif
            </a>
            <span class="ra-user-id" title="Signed-in account">{{ auth()->user()->name }}</span>
            <button type="button" class="ra-theme-toggle" id="ra-theme-toggle" aria-label="Switch to dark mode"
                aria-pressed="false" title="Toggle light or dark appearance"><span id="ra-theme-icon"
                    aria-hidden="true">☾</span><span id="ra-theme-label">Dark mode</span></button>
        </div>
    </header>
    <div class="ra-mobile-scrim" id="ra-mobile-scrim" hidden></div>
@endauth

<script src="{{ asset('regatlas-ui.js') }}" defer></script>
