@extends('layouts.crm')

@section('title', 'Email conversation')
@section('topbar-title', 'Inbox')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/crm-inbox.css').'?v='.filemtime(public_path('css/crm-inbox.css')) }}">
@endpush

@push('scripts')
<script defer src="{{ asset('js/karossy-crm-inbox-preview.js').'?v='.filemtime(public_path('js/karossy-crm-inbox-preview.js')) }}"></script>
@endpush

@section('content')
@php
    $canReply = $conversation->provider === 'zoho_mail' && $replyTo && $mailbox;
@endphp

<a class="inbox-back" href="{{ route('crm.inbox.index', ['mailbox' => $conversation->metadata['mailbox'] ?? null]) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to inbox</a>
<div class="crm-page-heading inbox-page-heading">
    <div>
        <h1>{{ $conversation->subject ?: '(No subject)' }}</h1>
        <p>{{ $conversation->metadata['mailbox'] ?? ucfirst($conversation->channel) }}</p>
    </div>
    @if($canReply)
        <a class="crm-button" href="#inbox-reply"><i class="bi bi-reply" aria-hidden="true"></i> Reply</a>
    @endif
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

<div class="inbox-thread-layout">
    <section class="crm-card inbox-thread-details" aria-labelledby="conversation-details-heading">
        <h2 id="conversation-details-heading">Conversation details</h2>
        <dl>
            <div><dt>Assigned to</dt><dd>{{ $conversation->assignee?->name ?? 'Unassigned' }}</dd></div>
            @if($conversation->customer)
                <div><dt>Customer</dt><dd>{{ $conversation->customer->full_name }}</dd></div>
            @endif
            @if($conversation->booking?->order?->reference)
                <div><dt>Booking reference</dt><dd>{{ $conversation->booking->order->reference }}</dd></div>
            @endif
        </dl>
        <form method="POST" action="{{ route('crm.inbox.update', $conversation) }}">
            @csrf
            @method('PATCH')
            <label class="form-label" for="inbox-conversation-status">Status</label>
            <select class="form-select" id="inbox-conversation-status" name="status">
                @foreach(['open' => 'Open', 'pending' => 'Pending', 'closed' => 'Closed'] as $value => $label)
                    <option value="{{ $value }}" @selected($conversation->status === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="crm-button crm-button-quiet" type="submit">Save status</button>
        </form>
    </section>

    <div class="inbox-thread-main">
        <section class="crm-card inbox-thread" aria-labelledby="conversation-messages-heading">
            <div class="inbox-list-heading">
                <h2 id="conversation-messages-heading">Messages</h2>
                <span>{{ number_format($messages->total()) }} {{ Str::plural('message', $messages->total()) }}</span>
            </div>
            @forelse($messages->getCollection()->reverse() as $message)
                @php
                    $outbound = $message->direction === 'outbound';
                    $author = $message->sender?->name ?? $message->from_address ?? 'Unknown sender';
                    $time = ($message->sent_at ?? $message->created_at)->timezone(config('crm.timezone'));
                    $inboundEmail = $message->channel === 'email' && $message->direction === 'inbound';
                    $formatted = $outbound && is_string($message->metadata['body_html'] ?? null)
                        ? \App\Support\EmailReplyMarkup::clean($message->metadata['body_html']) : '';
                @endphp
                <article class="inbox-message {{ $outbound ? 'inbox-message-outbound' : '' }}">
                    <header class="inbox-message-header">
                        <span class="inbox-icon inbox-icon-open" aria-hidden="true"><i class="bi {{ $outbound ? 'bi-reply' : 'bi-person' }}"></i></span>
                        <div class="inbox-message-person">
                            <strong>{{ $author }}</strong>
                            <span>From {{ $message->from_address }} · To {{ $message->to_address }}</span>
                        </div>
                        <div class="inbox-message-time">
                            <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('M j, Y, g:i A') }}</time>
                            @if($outbound)
                                <span>{{ match ($message->status) { 'delivery_unknown' => 'Delivery unconfirmed', 'failed' => 'Send failed', default => ucfirst($message->status) } }}</span>
                            @endif
                        </div>
                    </header>
                    @if($inboundEmail && $message->provider === 'zoho_mail')
                        <div class="inbox-email-preview" data-inbox-email-preview>
                            <iframe title="{{ $message->subject ?: 'Email message' }}"
                                src="{{ route('crm.inbox.preview', [$conversation, $message]) }}"
                                sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                                referrerpolicy="no-referrer" loading="lazy"></iframe>
                            <button type="button" data-email-images hidden>Show remote images</button>
                        </div>
                    @elseif($formatted !== '')
                        <div class="inbox-message-body inbox-rich-text">{!! $formatted !!}</div>
                    @else
                        <div class="inbox-message-body inbox-plain-text">{{ $message->body }}</div>
                    @endif
                    @if($inboundEmail && $message->openActivities->isNotEmpty())
                        <details class="inbox-email-opens">
                            <summary>
                                <i class="bi bi-eye" aria-hidden="true"></i>
                                @if($message->openActivities->count() === 1)
                                    Opened by {{ $message->openActivities->first()->actor?->name ?? 'Former staff member' }}
                                @else
                                    Opened by {{ $message->openActivities->count() }} staff members
                                @endif
                            </summary>
                            <ul>
                                @foreach($message->openActivities as $activity)
                                    <li>
                                        <strong>{{ $activity->actor?->name ?? 'Former staff member' }}</strong>
                                        <time datetime="{{ $activity->occurred_at->toIso8601String() }}">{{ $activity->occurred_at->timezone(config('crm.timezone'))->format('M j, Y, g:i A') }}</time>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </article>
            @empty
                <p class="inbox-empty">No messages in this conversation yet.</p>
            @endforelse
            @if($messages->hasPages())
                <div class="inbox-pagination">{{ $messages->links() }}</div>
            @endif
        </section>

        @if($conversation->provider === 'zoho_mail')
            <section class="crm-card inbox-compose" id="inbox-reply" aria-labelledby="reply-heading">
                <h2 id="reply-heading"><i class="bi bi-reply" aria-hidden="true"></i> Reply</h2>
                @if($canReply)
                    @include('crm.inbox.reply-editor')
                @elseif(!$mailbox)
                    <p class="inbox-compose-note">This mailbox needs an active Zoho connection before you can reply.</p>
                @else
                    <p class="inbox-compose-note">This conversation has no incoming email with a valid reply address.</p>
                @endif
            </section>
        @endif
    </div>
</div>
@endsection
