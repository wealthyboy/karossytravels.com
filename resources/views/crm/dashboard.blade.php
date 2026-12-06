@extends('layouts.crm')
@section('title', 'Overview')
@section('topbar-title', 'Dashboard')
@section('content')
<div class="crm-page-heading"><div><p class="crm-eyebrow">{{ $dashboardNow->format('l, F j') }}</p><h1>{{ $greeting }}, {{ explode(' ', auth()->user()?->name ?? 'Team')[0] }}.</h1><p>Your Karossy operations at a glance.</p></div><div class="crm-heading-actions"><a href="{{ route('crm.bookings.index') }}" class="crm-button crm-button-quiet"><i class="bi bi-calendar-plus"></i>View bookings</a><a href="{{ route('crm.workspace', 'sales') }}" class="crm-button"><i class="bi bi-plus-lg"></i>New deal</a></div></div>



<section class="crm-stat-grid">
    <article class="crm-stat-card"><div class="crm-stat-icon indigo"><i class="bi bi-calendar2-week"></i></div><div><span>Today’s bookings</span><strong>{{ number_format($todayBookings) }}</strong><small><i class="bi bi-arrow-up-right"></i> Live booking activity</small></div></article>
    <article class="crm-stat-card"><div class="crm-stat-icon mint"><i class="bi bi-wallet2"></i></div><div><span>Revenue today</span><strong>₦{{ number_format($todayRevenue / 100, 0) }}</strong><small><i class="bi bi-graph-up-arrow"></i> Paid transactions</small></div></article>
    <article class="crm-stat-card"><div class="crm-stat-icon coral"><i class="bi bi-lightning-charge"></i></div><div><span>Weekly conversion</span><strong>{{ $conversionRate }}%</strong><small><i class="bi bi-arrow-up-right"></i> Confirmed bookings</small></div></article>
    <article class="crm-stat-card"><div class="crm-stat-icon gold"><i class="bi bi-person-lines-fill"></i></div><div><span>Open leads</span><strong>{{ number_format($openLeads) }}</strong><small>From enquiries and services</small></div></article>
</section>

<section class="crm-dashboard-grid">
    <article class="crm-card crm-revenue-card"><div class="crm-card-heading"><div><span class="crm-card-kicker">Revenue</span><h2>Last 7 days</h2></div><span class="crm-chart-total">₦{{ number_format($revenueTrend->sum('value') / 100, 0) }}</span></div><div class="crm-bars">@foreach($revenueTrend as $day)<div class="crm-bar-column"><span class="crm-bar" style="height:{{ $day['height'] }}%"></span><small>{{ $day['label'] }}</small></div>@endforeach</div><div class="crm-chart-legend"><span><i></i>Paid booking revenue</span><a href="{{ route('crm.workspace', 'analytics') }}">View analytics <i class="bi bi-arrow-up-right"></i></a></div></article>
    <article class="crm-card crm-attention-card"><div class="crm-card-heading"><div><span class="crm-card-kicker">Work queue</span><h2>Needs attention</h2></div><a href="{{ route('crm.workspace', 'activities') }}">See all</a></div><div class="crm-attention-list">@foreach($attention as $item)<a href="{{ $item['url'] }}"><span class="crm-attention-icon {{ $item['tone'] }}"><i class="bi {{ $item['icon'] }}"></i></span><span>{{ $item['label'] }}</span><strong>{{ number_format($item['value']) }}</strong><i class="bi bi-chevron-right"></i></a>@endforeach</div></article>
</section>

<section class="crm-dashboard-activity" aria-labelledby="recent-activity-title">
    <div class="crm-card-heading"><div><span class="crm-card-kicker">Workspace</span><h2 id="recent-activity-title">Recent activity</h2></div><span class="crm-activity-caption">Latest updates across your CRM</span></div>
    <div class="crm-activity-grid">
        @foreach($activityGroups as $group)
        @if($group['allowed'])
        <article class="crm-card crm-activity-group">
            <div class="crm-card-heading"><h3><i class="bi {{ $group['icon'] }}"></i> {{ $group['title'] }}</h3><a href="{{ $group['url'] }}">View all <i class="bi bi-arrow-right"></i></a></div>
            <ul class="crm-recent-items">
                @forelse($group['items'] as $item)
                <li><a href="{{ $item['url'] }}"><strong>{{ $item['title'] }}</strong><span>{{ $item['detail'] }}</span><div><small>{{ ucfirst(str_replace('_', ' ', $item['status'])) }}</small><time datetime="{{ $item['at']?->toIso8601String() }}" title="{{ $item['at']?->timezone(config('crm.timezone', 'Africa/Lagos'))->format('j M Y, H:i') }}">{{ $item['at']?->diffForHumans() }}</time></div></a></li>
                @empty
                <li class="crm-activity-empty">No {{ strtolower($group['title']) }} recorded yet.</li>
                @endforelse
            </ul>
        </article>
        @endif
        @endforeach
    </div>
</section>
@endsection
