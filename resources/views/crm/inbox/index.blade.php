@extends('layouts.crm')

@section('title', 'Inbox')
@section('topbar-title', 'Inbox')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/crm-inbox.css').'?v='.filemtime(public_path('css/crm-inbox.css')) }}">
@endpush

@section('content')
<div class="crm-page-heading inbox-page-heading">
    <div>
        <h1>Central inbox</h1>
        <p>Read and reply to messages from your connected mailboxes.</p>
    </div>
    @if(auth()->user()->hasPermission('integrations.manage'))
        <a class="crm-button crm-button-quiet" href="{{ route('crm.mailboxes.index') }}"><i class="bi bi-gear" aria-hidden="true"></i> Manage mailboxes</a>
    @endif
</div>

<dl class="inbox-metrics" aria-label="Inbox summary">
    @foreach([
        ['open', 'Open conversations', 'bi-chat-square-text', 'open'],
        ['pending', 'Pending follow-up', 'bi-hourglass-split', 'pending'],
        ['unassigned', 'Needs assignment', 'bi-person-plus', 'assignment'],
    ] as [$key, $label, $icon, $tone])
        <div class="inbox-metric">
            <span class="inbox-icon inbox-icon-{{ $tone }}" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
            <div><dt>{{ $label }}</dt><dd>{{ number_format($summary[$key]) }}</dd></div>
        </div>
    @endforeach
</dl>

<section class="crm-card inbox-list" aria-labelledby="inbox-list-heading">
    <div class="inbox-list-heading">
        <h2 id="inbox-list-heading">Conversations</h2>
        <span>{{ number_format($conversations->total()) }} {{ Str::plural('conversation', $conversations->total()) }}</span>
    </div>
    <form method="GET" action="{{ route('crm.inbox.index') }}" class="inbox-filters">
        <div>
            <label for="inbox-mailbox">Mailbox</label>
            <select class="form-select" id="inbox-mailbox" name="mailbox">
                <option value="">All mailboxes</option>
                @foreach($mailboxes as $address)
                    <option value="{{ $address }}" @selected(request('mailbox') === $address)>{{ $address }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="inbox-channel">Channel</label>
            <select class="form-select" id="inbox-channel" name="channel">
                <option value="">All channels</option>
                @foreach(['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'website' => 'Website', 'in_app' => 'In-app'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('channel') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="inbox-status">Status</label>
            <select class="form-select" id="inbox-status" name="status">
                <option value="">All statuses</option>
                @foreach(['open' => 'Open', 'pending' => 'Pending', 'closed' => 'Closed'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="inbox-filter-actions">
            <button class="crm-button" type="submit">Apply filters</button>
            @if(request()->filled(['channel']) || request()->filled(['status']) || request()->filled(['mailbox']))
                <a href="{{ route('crm.inbox.index') }}">Clear</a>
            @endif
        </div>
    </form>

    @if($conversations->isNotEmpty())
        <div class="inbox-list-columns" aria-hidden="true">
            <span>Message</span><span>Mailbox / channel</span><span>Assigned to</span><span>Last message</span><span>Status</span>
        </div>
        <ul class="inbox-rows" aria-label="Conversations">
            @foreach($conversations as $conversation)
                @php
                    $message = $conversation->messages->first();
                    $sender = $conversation->customer?->full_name ?? ($message?->direction === 'outbound' ? $message->to_address : $message?->from_address) ?? 'Unknown sender';
                    $date = $conversation->last_message_at?->timezone(config('crm.timezone'));
                    $channel = ['email' => 'Email', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'website' => 'Website', 'in_app' => 'In-app'][$conversation->channel] ?? ucfirst($conversation->channel);
                    $icon = ['email' => 'bi-envelope', 'sms' => 'bi-chat-text', 'whatsapp' => 'bi-whatsapp', 'website' => 'bi-globe2', 'in_app' => 'bi-app-indicator'][$conversation->channel] ?? 'bi-chat-dots';
                @endphp
                <li class="inbox-row">
                    <div class="inbox-row-main">
                        <span class="inbox-icon inbox-icon-open" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
                        <div class="inbox-row-copy">
                            <a class="inbox-row-link" href="{{ route('crm.inbox.show', $conversation) }}">{{ $conversation->subject ?: '(No subject)' }}</a>
                            <span class="inbox-row-sender">{{ $sender }}</span>
                            @if($message?->body)
                                <span class="inbox-row-preview">{{ Str::limit(Str::squish($message->body), 110) }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="inbox-row-mailbox">{{ $conversation->metadata['mailbox'] ?? $channel }}</div>
                    <div class="inbox-row-assignee">{{ $conversation->assignee?->name ?? 'Unassigned' }}</div>
                    <div class="inbox-row-date">
                        @if($date)
                            <time datetime="{{ $date->toIso8601String() }}">{{ $date->format($date->isToday() ? 'g:i A' : ($date->isCurrentYear() ? 'M j' : 'M j, Y')) }}</time>
                        @else
                            <span aria-label="Date unavailable">—</span>
                        @endif
                    </div>
                    <div class="inbox-row-state">
                        <span class="inbox-state inbox-state-{{ $conversation->status }}">{{ ucfirst($conversation->status) }}</span>
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </div>
                </li>
            @endforeach
        </ul>
    @else
        <div class="inbox-empty">
            <span class="inbox-icon inbox-icon-open" aria-hidden="true"><i class="bi bi-inboxes"></i></span>
            <div><strong>No conversations to show</strong><p>Messages from connected Zoho mailboxes appear here after syncing.</p></div>
        </div>
    @endif

    @if($conversations->hasPages())
        <div class="inbox-pagination">{{ $conversations->links() }}</div>
    @endif
</section>
@endsection
