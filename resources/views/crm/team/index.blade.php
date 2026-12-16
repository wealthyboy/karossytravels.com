@extends('layouts.crm')
@section('title','Team activity')
@section('content')
<header class="crm-page-heading"><div><h1>Team activity</h1><p>Staff presence, workload and recorded actions.</p></div><a class="crm-button" href="{{ route('crm.tasks.index') }}">Assign task</a></header>
<p>Online means a browser check-in within 90 seconds. Away means no recent interaction for five minutes. Connected time counts check-ins today; it is not a measure of work completed. Times are shown in {{ config('crm.timezone') }}. Refresh for the latest status.</p>
<section class="crm-card crm-table-wrap"><table class="crm-table"><thead><tr><th>Staff</th><th>Presence</th><th>Sign-in / check-in today</th><th>Connected today</th><th>Call availability</th><th>Open tasks</th></tr></thead><tbody>
@foreach($staff as $member)
@php($live=$member->staffSessions->first(fn($s)=>!$s->ended_at && $s->last_seen_at->gte(now()->subSeconds(90))))
<tr><td><strong>{{ $member->name }}</strong><br>{{ $member->email }}<br><small>{{ $member->roles->pluck('label')->join(', ') }}</small></td><td>{{ $member->status !== 'active' ? ucfirst($member->status) : ($live ? ($live->last_active_at?->gte(now()->subMinutes(5)) ? 'Online' : 'Away') : 'Offline') }}</td><td>{{ $member->staffSessions->first()?->started_at->timezone(config('crm.timezone'))->format('H:i') ?? '—' }} / {{ $member->staffSessions->first()?->last_seen_at->timezone(config('crm.timezone'))->format('H:i:s') ?? '—' }}</td><td>{{ (int) floor($member->staffSessions->sum('connected_seconds')/60) }} min</td><td>{{ ucfirst($member->callExtension?->status ?? 'offline') }}<br><small>Ext. {{ $member->callExtension?->extension ?? '—' }}</small></td><td>{{ $member->assigned_crm_tasks_count }}</td></tr>
@endforeach
</tbody></table></section>
<section class="crm-card mt-4">
    <h2>Activity history</h2>
    @forelse($activities as $activity)
        <article class="border-bottom py-3">
            <strong>{{ $activity->subject }}</strong>
            @if($activity->email_message_id && !empty($activity->metadata['conversation_id']))
                <p><a href="{{ route('crm.inbox.show', $activity->metadata['conversation_id']) }}">{{ $activity->body }}</a></p>
            @else
                <p>{{ $activity->body }}</p>
            @endif
            <small>{{ $activity->actor?->name ?? ($activity->email_message_id ? 'Former staff member' : 'System') }} · Handler: {{ $activity->assignee?->name ?? 'Unassigned' }} · {{ $activity->occurred_at?->timezone(config('crm.timezone'))->format('d M Y H:i') }}</small>
        </article>
    @empty
        <p>No recorded activities yet.</p>
    @endforelse
    {{ $activities->links() }}
</section>
@endsection
