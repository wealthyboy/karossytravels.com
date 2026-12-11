@extends('layouts.crm')
@section('title', 'Team chat')
@section('topbar-title', 'Team chat')
@section('content')
<link rel="stylesheet" href="{{ asset('css/crm-chat.css').'?v='.filemtime(public_path('css/crm-chat.css')) }}">
<div class="crm-page-heading"><div><p class="crm-eyebrow">Communications</p><h1>Team chat</h1><p>Work together in channels and handle customer conversations.</p></div><button class="crm-button" type="button" data-new-channel>New channel</button></div>
<div class="crm-card chat-workspace" data-chat-workspace data-base="{{ url(config('crm.domain') ? '/functions/chat' : '/crm/functions/chat') }}">
<aside class="chat-sidebar"><h2>Conversations</h2><div class="chat-filters"><button type="button" data-filter="staff" aria-pressed="true">Team</button><button type="button" data-filter="customer" aria-pressed="false">Customers</button></div><div data-room-list></div><h2>Staff</h2><div data-chat-presence></div></aside>
<section class="chat-main"><header><div><h2 data-room-name>Select a conversation</h2><p data-room-info>Choose a channel or customer chat to begin.</p><p data-room-contact hidden></p></div><button type="button" class="crm-button" data-room-close hidden>Close chat</button></header><p class="chat-error" data-chat-error role="status" hidden></p><div class="chat-messages" data-chat-messages aria-live="polite"></div><form data-chat-compose hidden><div data-reply-preview hidden><span></span><button type="button" data-cancel-reply>Cancel reply</button></div><div class="chat-composer" data-drop-zone><label for="chat-message" class="chat-visually-hidden">Message</label><div class="chat-attachments" data-attachments aria-live="polite" hidden></div><textarea id="chat-message" rows="3" maxlength="12000" placeholder="Write a message… or drop files here"></textarea><div class="chat-compose-actions"><input type="file" data-chat-files hidden multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.docx,.xlsx"><button type="button" class="chat-attach" data-add-files aria-label="Add attachments" title="Add attachments">+</button><button type="submit" class="crm-button">Send message</button></div></div><small>Drop files or use + · Up to 5 files, 10 MB each.</small></form></section>
</div>
<dialog data-channel-dialog><form data-channel-form><h2>Create a channel</h2><label>Channel name<input name="name" required maxlength="160" placeholder="e.g. Ticketing team"></label><label><input type="checkbox" name="is_private"> Private channel</label><label>Invite staff<select name="members" multiple data-channel-members></select></label><small>Use Command/Ctrl to select multiple staff. Public channels are available to all staff.</small><div><button type="button" data-channel-cancel>Cancel</button><button type="submit" class="crm-button">Create channel</button></div></form></dialog>
@endsection
@push('scripts')
<script src="{{ asset('js/karossy-chat.js').'?v='.filemtime(public_path('js/karossy-chat.js')) }}" defer></script>
@endpush
