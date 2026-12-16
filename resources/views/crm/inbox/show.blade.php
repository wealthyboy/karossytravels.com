@extends('layouts.crm')

@section('title', 'Email conversation')
@section('topbar-title', 'Inbox')

@section('content')
<div class="crm-page-heading">
    <div class="text-break">
        <h1>{{ $conversation->subject ?: '(No subject)' }}</h1>
        <p>{{ $conversation->metadata['mailbox'] ?? ucfirst($conversation->channel) }} · {{ $conversation->assignee?->name ?? 'Unassigned' }}</p>
    </div>
    <a class="crm-button crm-button-quiet" href="{{ route('crm.inbox.index', ['mailbox' => $conversation->metadata['mailbox'] ?? null]) }}">Back to inbox</a>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

<section class="crm-card p-3 p-md-4 mb-3" aria-labelledby="conversation-details-heading">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
        <div>
            <h2 id="conversation-details-heading" class="h5">Conversation</h2>
            @if($conversation->customer)
                <div>{{ $conversation->customer->full_name }}</div>
            @endif
            @if($conversation->booking?->order?->reference)
                <div>Booking {{ $conversation->booking->order->reference }}</div>
            @endif
        </div>
        <form class="d-flex flex-wrap align-items-end gap-2" method="POST" action="{{ route('crm.inbox.update', $conversation) }}">
            @csrf
            @method('PATCH')
            <div>
                <label class="form-label" for="inbox-conversation-status">Status</label>
                <select class="form-select" id="inbox-conversation-status" name="status">
                    @foreach(['open' => 'Open', 'pending' => 'Pending', 'closed' => 'Closed'] as $value => $label)
                        <option value="{{ $value }}" @selected($conversation->status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="crm-button crm-button-quiet" type="submit">Save status</button>
        </form>
    </div>
</section>

<section class="crm-card p-3 p-md-4 mb-3" aria-labelledby="conversation-messages-heading">
    <h2 id="conversation-messages-heading" class="h5">Messages</h2>
    @forelse($messages->getCollection()->reverse() as $message)
        <article class="rounded border p-3 mb-3 {{ $message->direction === 'outbound' ? 'bg-light' : '' }}">
            <header class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                <div class="text-break">
                    <strong>{{ $message->sender?->name ?? $message->from_address ?? 'Unknown sender' }}</strong>
                    <div class="small text-muted">From {{ $message->from_address }} · To {{ $message->to_address }}</div>
                </div>
                <div class="small text-muted">
                    <time datetime="{{ ($message->sent_at ?? $message->created_at)->toIso8601String() }}">{{ ($message->sent_at ?? $message->created_at)->timezone(config('crm.timezone'))->format('M j, Y, g:i A') }}</time>
                    @if($message->direction === 'outbound')
                        · {{ match ($message->status) { 'delivery_unknown' => 'Delivery unconfirmed', 'failed' => 'Send failed', default => ucfirst($message->status) } }}
                    @endif
                </div>
            </header>
            <p class="mt-2 mb-0 text-break" style="white-space: pre-wrap">{{ $message->body }}</p>
        </article>
    @empty
        <p class="text-muted">No messages in this conversation yet.</p>
    @endforelse
    {{ $messages->links() }}
</section>

@if($conversation->provider === 'zoho_mail')
    <section class="crm-card p-3 p-md-4" aria-labelledby="reply-heading">
        <h2 id="reply-heading" class="h5">Reply</h2>
        @if($replyTo && $mailbox)
            <p class="small text-muted text-break">From {{ $mailbox }} · To {{ $replyTo->from_address }}</p>
            <form method="POST" action="{{ route('crm.inbox.reply', $conversation) }}">
                @csrf
                <input type="hidden" name="message_id" value="{{ $replyTo->id }}">
                <input type="hidden" name="reply_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <label class="form-label" for="inbox-reply-body">Your message</label>
                <textarea class="form-control mb-3" id="inbox-reply-body" name="body" rows="5" maxlength="30000" required>{{ old('body') }}</textarea>
                <button class="crm-button" type="submit"><i class="bi bi-send" aria-hidden="true"></i> Send reply</button>
            </form>
        @elseif(!$mailbox)
            <p class="text-muted mb-0">This mailbox needs an active Zoho connection before you can reply.</p>
        @else
            <p class="text-muted mb-0">This conversation has no incoming email with a valid reply address.</p>
        @endif
    </section>
@endif
@endsection
