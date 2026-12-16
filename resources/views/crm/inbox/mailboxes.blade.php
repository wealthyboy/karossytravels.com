@extends('layouts.crm')

@section('title', 'Mailboxes')
@section('topbar-title', 'Mailboxes')

@section('content')
<div class="crm-page-heading">
    <div><h1>Mailboxes</h1><p>Connect Zoho accounts staff can read and reply from in the inbox.</p></div>
    <a class="crm-button crm-button-quiet" href="{{ route('crm.inbox.index') }}">Back to inbox</a>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif

@unless($oauthConfigured)
    <div class="alert alert-info">Set the Zoho OAuth client ID and secret on the server to enable connections. Register <code>{{ route('crm.mailboxes.callback') }}</code> as the redirect URI.</div>
@endunless

<section class="crm-card p-3 p-md-4 mb-3" aria-labelledby="mailbox-add-heading">
    <h2 id="mailbox-add-heading" class="h5">Add mailbox</h2>
    <form class="row g-3 align-items-end" method="POST" action="{{ route('crm.mailboxes.store') }}">
        @csrf
        <div class="col-md">
            <label class="form-label" for="new-mailbox-label">Name</label>
            <input class="form-control" id="new-mailbox-label" name="label" value="{{ old('label') }}" maxlength="100" required>
        </div>
        <div class="col-md">
            <label class="form-label" for="new-mailbox-address">Email address</label>
            <input class="form-control" id="new-mailbox-address" name="address" type="email" value="{{ old('address') }}" maxlength="255" required>
        </div>
        <div class="col-md-auto"><button class="crm-button" type="submit">Add mailbox</button></div>
    </form>
</section>

<div class="row g-3">
    @foreach($mailboxes as $mailbox)
        <div class="col-lg-6">
            <section class="crm-card p-3 p-md-4 h-100" aria-labelledby="mailbox-{{ $mailbox->id }}-heading">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                    <div class="text-break">
                        <h2 class="h5 mb-1" id="mailbox-{{ $mailbox->id }}-heading">{{ $mailbox->label }}</h2>
                        <div>{{ $mailbox->address }}</div>
                    </div>
                    <span class="badge {{ $mailbox->enabled && $mailbox->connected() && !$mailbox->sync_error ? 'text-bg-success' : 'text-bg-warning' }}">
                        {{ !$mailbox->enabled ? 'Paused' : ($mailbox->sync_error ? 'Sync issue' : ($mailbox->connected() ? 'Connected' : 'Needs authorization')) }}
                    </span>
                </div>
                @if($mailbox->last_synced_at)
                    <p class="small text-muted">Last synced {{ $mailbox->last_synced_at->timezone(config('crm.timezone'))->format('M j, Y, g:i A') }}</p>
                @endif
                @if($mailbox->sync_error)
                    <p class="small text-danger">{{ $mailbox->sync_error }}</p>
                @endif
                <form method="POST" action="{{ route('crm.mailboxes.update', $mailbox) }}">
                    @csrf
                    @method('PATCH')
                    <label class="form-label" for="mailbox-label-{{ $mailbox->id }}">Display name</label>
                    <input class="form-control mb-2" id="mailbox-label-{{ $mailbox->id }}" name="label" value="{{ $mailbox->label }}" maxlength="100" required>
                    <div class="form-check mb-3">
                        <input type="hidden" name="enabled" value="0">
                        <input class="form-check-input" type="checkbox" id="mailbox-enabled-{{ $mailbox->id }}" name="enabled" value="1" @checked($mailbox->enabled)>
                        <label class="form-check-label" for="mailbox-enabled-{{ $mailbox->id }}">Allow sync and replies</label>
                    </div>
                    <button class="crm-button crm-button-quiet" type="submit">Save settings</button>
                    @if($oauthConfigured)
                        <button class="crm-button" type="submit" form="mailbox-connect-{{ $mailbox->id }}">
                            {{ $mailbox->connected() ? 'Reconnect Zoho' : 'Connect Zoho' }}
                        </button>
                    @endif
                </form>
                @if($oauthConfigured)
                    <form id="mailbox-connect-{{ $mailbox->id }}" method="POST" action="{{ route('crm.mailboxes.connect', $mailbox) }}" target="_top">@csrf</form>
                @endif
            </section>
        </div>
    @endforeach
</div>
@endsection
