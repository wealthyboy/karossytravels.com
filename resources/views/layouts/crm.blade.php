<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CRM') · Karossy Travels</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/css/crm.css', 'resources/css/crm-calls.css', 'resources/css/crm-customer.css', 'resources/css/crm-operations.css', 'resources/css/crm-travel.css', 'resources/css/crm-flight-quote.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/crm-actions.css').'?v='.filemtime(public_path('css/crm-actions.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/crm-visitor-chat.css').'?v='.filemtime(public_path('css/crm-visitor-chat.css')) }}">
    @stack('styles')
</head>
<body class="crm-body">
@php
    $route = request()->route()?->getName() ?? '';
    $workspace = request()->route('module');
    $roles = auth()->user()->roles()->with('permissions:id,name')->get();
    $isOwner = $roles->contains('name', 'super-admin');
    $permissions = $roles->pluck('permissions')->flatten()->pluck('name')->flip();
    $context = [
        'type' => request()->query('type') ?? request()->route('addon')?->type ?? request()->route('serviceEnquiry')?->type,
        'product' => request()->route('product') ?? request()->route('travelLog')?->product_type,
    ];
    $isActive = function (array $item) use ($workspace, $context): bool {
        if (!isset($item['route'])) {
            return $workspace === $item['module'];
        }

        return request()->routeIs($item['active'] ?? $item['route'])
            && collect($item['parameters'] ?? [])->every(fn ($value, $key) => $context[$key] === $value);
    };
    $navigationGroups = [
        ['id' => 'operations', 'label' => 'Operations', 'icon' => 'bi-calendar2-check', 'items' => [
            ['label' => 'Bookings', 'icon' => 'bi-calendar2-check', 'route' => 'crm.bookings.index', 'active' => 'crm.bookings.*', 'permission' => 'bookings.view'],
            ['label' => 'API Logs', 'icon' => 'bi-journal-text', 'route' => 'crm.travel-logs.index', 'active' => 'crm.travel-logs.*', 'parameters' => ['product' => 'all'], 'permission' => 'integrations.view'],
        ]],
        ...config('crm_travel_navigation'),
        ['id' => 'customers', 'label' => 'Customer & Sales', 'icon' => 'bi-people', 'items' => [
            ['label' => 'Customers', 'icon' => 'bi-people', 'route' => 'crm.customers.index', 'active' => 'crm.customers.*', 'permission' => 'customers.view'],
            ['label' => 'All Enquiries', 'icon' => 'bi-envelope', 'route' => 'crm.service-enquiries.index', 'parameters' => ['type' => null], 'permission' => 'services.view'],
            ['label' => 'Sales', 'icon' => 'bi-kanban', 'module' => 'sales'],
            ['label' => 'Activities', 'icon' => 'bi-check2-square', 'module' => 'activities'],
        ]],
        ['id' => 'communications', 'label' => 'Communications', 'icon' => 'bi-chat-dots', 'items' => [
            ['label' => 'Team chat', 'icon' => 'bi-chat-square-text', 'route' => 'crm.chat.index', 'active' => 'crm.chat.*'],
            ['label' => 'Inbox', 'icon' => 'bi-inboxes', 'route' => 'crm.inbox.index', 'active' => 'crm.inbox.*'],
            ['label' => 'Mailboxes', 'icon' => 'bi-envelope-gear', 'route' => 'crm.mailboxes.index', 'active' => 'crm.mailboxes.*', 'permission' => 'integrations.manage'],
            ['label' => 'Calls', 'icon' => 'bi-telephone', 'route' => 'crm.calls.index'],
            ['label' => 'Notifications', 'icon' => 'bi-bell', 'module' => 'notifications'],
            ['label' => 'Promotions', 'icon' => 'bi-megaphone', 'module' => 'promotions'],
        ]],
        ['id' => 'intelligence', 'label' => 'Intelligence', 'icon' => 'bi-bar-chart-line', 'items' => [
            ['label' => 'Analytics', 'icon' => 'bi-graph-up-arrow', 'module' => 'analytics'],
        ]],
        ['id' => 'people-system', 'label' => 'People & System', 'icon' => 'bi-gear', 'items' => [
            ['label' => 'Team activity', 'icon' => 'bi-people', 'route' => 'crm.team.index', 'active' => 'crm.team.*', 'permission' => 'team.manage'],
            ['label' => 'Staff users', 'icon' => 'bi-people', 'route' => 'crm.users.index', 'active' => 'crm.users.*', 'permission' => 'team.manage'],
            ['label' => 'Roles', 'icon' => 'bi-shield', 'route' => 'crm.roles.index', 'active' => 'crm.roles.*', 'permission' => 'team.manage'],
            ['label' => 'Permissions', 'icon' => 'bi-lock', 'route' => 'crm.permissions.index', 'active' => 'crm.permissions.*', 'permission' => 'team.manage'],
            ['label' => 'Tasks', 'icon' => 'bi-check2-square', 'route' => 'crm.tasks.index', 'active' => 'crm.tasks.*'],
            ['label' => 'HR', 'icon' => 'bi-person-workspace', 'module' => 'hr'],
            ['label' => 'Settings', 'icon' => 'bi-sliders', 'module' => 'settings'],
        ]],
    ];
@endphp
<div class="crm-shell">
    <aside class="crm-sidebar" id="crmSidebar">
        <a class="crm-brand" href="{{ route('crm.dashboard') }}"><img src="{{ asset('favicon.png') }}" alt="Karossy"><span><strong>Karossy</strong><small>Travel CRM</small></span><i class="bi bi-layout-sidebar-inset crm-sidebar-collapse"></i></a>
        <div class="crm-workspace-pill"><span class="crm-pulse"></span><span><small>Active workspace</small><strong>Karossy Operations</strong></span><i class="bi bi-chevron-down"></i></div>
        <nav class="crm-nav" aria-label="CRM navigation">
            <span class="crm-nav-label">Workspace</span>
            @if($isOwner || $permissions->has('dashboard.view'))
                <a class="{{ $route === 'crm.dashboard' ? 'is-active' : '' }}" href="{{ route('crm.dashboard') }}"><i class="bi bi-grid-1x2"></i><span>Overview</span></a>
            @endif
            @foreach($navigationGroups as $group)
                @php
                    $items = collect($group['items'])->filter(fn ($item) => $isOwner || $permissions->has($item['permission'] ?? 'dashboard.view'));
                    $groupActive = $items->contains($isActive);
                    $panelId = 'crm-nav-'.$group['id'];
                @endphp
                @continue($items->isEmpty())
                <section class="crm-nav-group {{ $groupActive ? 'is-open' : '' }}" data-crm-nav-group>
                    <button type="button" class="crm-nav-group-toggle" data-crm-nav-toggle aria-controls="{{ $panelId }}" aria-expanded="{{ $groupActive ? 'true' : 'false' }}"><i class="bi {{ $group['icon'] }}"></i><span>{{ $group['label'] }}</span>@if($group['id'] === 'communications')<small class="badge text-bg-primary" data-crm-chat-count hidden></small>@endif<i class="bi bi-chevron-down crm-nav-chevron"></i></button>
                    <div class="crm-nav-group-panel" id="{{ $panelId }}" @unless($groupActive) inert @endunless>
                        <div class="crm-nav-group-items">
                            @foreach($items as $item)
                                @php($active = $isActive($item))
                                <a class="{{ $active ? 'is-active' : '' }}" @if($active) aria-current="page" @endif href="{{ isset($item['route']) ? route($item['route'], $item['parameters'] ?? []) : route('crm.workspace', $item['module']) }}"><i class="bi {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span></a>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endforeach
        </nav>
        <div class="crm-sidebar-footer"><div class="crm-avatar">{{ strtoupper(substr(auth()->user()?->name ?? 'A', 0, 1)) }}</div><div><strong>{{ auth()->user()?->name ?? 'Administrator' }}</strong><small>{{ $isOwner ? 'Owner access' : 'Team member' }}</small></div><form action="{{ route('logout') }}" method="post">@csrf<button title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></button></form></div>
    </aside>
    <main class="crm-main">
        <header class="crm-topbar"><button class="crm-menu-button" type="button" data-crm-menu aria-label="Toggle menu"><i class="bi bi-list"></i></button><h2 class="crm-topbar-title">@yield('topbar-title', $__env->yieldContent('title', 'Travel CRM'))</h2><div class="crm-search"><i class="bi bi-search"></i><input type="search" placeholder="Search here…" aria-label="Search CRM"><kbd>⌘ K</kbd></div><div class="crm-topbar-actions">
            @if(request()->is('travel/*', 'crm/travel/*'))
                @include('layouts.partials.display-currency')
            @endif
            <button class="crm-topbar-utility" type="button" aria-label="Apps"><i class="bi bi-grid-3x3-gap"></i></button><button class="crm-icon-button" type="button" aria-label="Notifications"><i class="bi bi-bell"></i><span></span></button><button class="crm-topbar-utility" type="button" aria-label="Help"><i class="bi bi-question-circle"></i></button><a class="crm-public-link" target="_blank" rel="noopener" href="{{ route('home') }}" title="Open website"><i class="bi bi-box-arrow-up-right"></i><span>Website</span></a></div></header>
        <div class="crm-content">
            @if(session('success'))<div class="crm-alert crm-alert-success"><i class="bi bi-check-circle-fill"></i>{{ session('success') }}</div>@endif
            @if(session('error'))<div class="crm-alert crm-alert-error"><i class="bi bi-exclamation-circle-fill"></i>{{ session('error') }}</div>@endif
            @yield('content')
        </div>
    </main>
</div>
<script>
    document.querySelector('[data-crm-menu]')?.addEventListener('click', () => document.body.classList.toggle('crm-menu-open'));
    document.querySelectorAll('[data-crm-nav-toggle]').forEach(toggle => {
        const group = toggle.closest('[data-crm-nav-group]');
        const panel = document.getElementById(toggle.getAttribute('aria-controls'));
        toggle.addEventListener('click', () => {
            const open = group.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', String(open));
            panel.toggleAttribute('inert', !open);
        });
    });
    document.addEventListener('submit', event => {
        const message = event.submitter?.dataset.confirm ?? event.target.dataset.confirm;
        if (message !== undefined && !confirm(message || 'Are you sure?')) event.preventDefault();
    });
</script>
@stack('scripts')
@include('crm.partials-persistent-phone')
@if(auth()->user()->status === 'active' && ($isOwner || $permissions->has('dashboard.view')))
    @include('crm.chat.visitor-widget')
    @include('crm.inbox.notification')
@endif
<script>
(() => {
    if (window.karossyWorkspaceFrame) return;
    let lastActivity = Date.now();
    ['pointerdown','keydown','scroll','touchstart'].forEach(event => window.addEventListener(event, () => { lastActivity = Date.now(); }, {passive:true}));
    async function heartbeat() {
        try {
            const response = await fetch(@json(route('crm.presence')), {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())}, body:JSON.stringify({active:document.visibilityState === 'visible' && Date.now()-lastActivity<300000})});
            if (!response.ok) return;
            const count = Number(response.headers.get('X-CRM-Open-Chats')) || 0;
            const badge = document.querySelector('[data-crm-chat-count]');
            if (badge) {
                badge.textContent = String(count);
                badge.setAttribute('aria-label', count + ' assigned customer chats');
                badge.hidden = count === 0;
            }
        } catch (_) {}
    }
    heartbeat(); setInterval(heartbeat,30000);
})();
</script>
</body>
</html>
