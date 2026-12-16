<form method="POST" action="{{ route('crm.inbox.reply', $conversation) }}" data-inbox-reply>
    @csrf
    <input type="hidden" name="message_id" value="{{ $replyTo->id }}">
    <input type="hidden" name="reply_id" value="{{ \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="body_html" data-reply-markup>
    <dl class="inbox-compose-addresses">
        <div><dt>From</dt><dd>{{ $mailbox }}</dd></div>
        <div><dt>To</dt><dd>{{ $replyTo->from_address }}</dd></div>
    </dl>
    <label class="visually-hidden" for="inbox-reply-body" data-reply-label>Reply message</label>
    <textarea class="form-control" id="inbox-reply-body" name="body" rows="6" maxlength="30000" placeholder="Write your reply…" data-reply-text required>{{ $draftText }}</textarea>

    <div class="inbox-editor" data-reply-editor-shell hidden>
        <div class="inbox-editor-tools" role="group" aria-label="Email formatting">
            @foreach([
                ['bold', 'Bold', 'bi-type-bold'],
                ['italic', 'Italic', 'bi-type-italic'],
                ['underline', 'Underline', 'bi-type-underline'],
                ['insertUnorderedList', 'Bulleted list', 'bi-list-ul'],
                ['insertOrderedList', 'Numbered list', 'bi-list-ol'],
            ] as [$command, $label, $icon])
                <button type="button" data-reply-format="{{ $command }}" aria-label="{{ $label }}" title="{{ $label }}" aria-pressed="false"><i class="bi {{ $icon }}" aria-hidden="true"></i></button>
            @endforeach
            <span class="inbox-editor-separator" aria-hidden="true"></span>
            <button type="button" data-reply-link aria-label="Insert link" title="Insert link"><i class="bi bi-link-45deg" aria-hidden="true"></i></button>
            <button type="button" data-reply-format="unlink" aria-label="Remove link" title="Remove link"><i class="bi bi-link" aria-hidden="true"></i><span class="inbox-editor-remove-mark" aria-hidden="true"></span></button>
            <span class="inbox-editor-separator" aria-hidden="true"></span>
            <button type="button" data-reply-format="undo" aria-label="Undo" title="Undo"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
            <button type="button" data-reply-format="redo" aria-label="Redo" title="Redo"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
        </div>
        <div class="inbox-editor-link" data-reply-link-fields hidden>
            <label for="inbox-editor-link-url">Link URL</label>
            <div>
                <input id="inbox-editor-link-url" type="text" inputmode="url" placeholder="https://example.com" maxlength="2000" class="form-control" data-reply-link-url>
                <button type="button" class="crm-button" data-reply-link-apply>Insert</button>
                <button type="button" class="crm-button crm-button-quiet" data-reply-link-cancel>Cancel</button>
            </div>
            <p class="inbox-editor-error" data-reply-link-error role="alert" hidden>Enter a valid web or email link.</p>
        </div>
        <div class="inbox-editor-content inbox-rich-text" contenteditable="true" role="textbox" aria-label="Reply message" aria-multiline="true" data-placeholder="Write your reply…" data-reply-editable>{!! $draftHtml !!}</div>
    </div>
    <p class="inbox-editor-error" data-reply-error role="alert" hidden></p>
    <footer class="inbox-compose-footer">
        <button class="crm-button" type="submit"><i class="bi bi-send" aria-hidden="true"></i> <span data-reply-send-label>Send reply</span></button>
    </footer>
</form>

@push('scripts')
<script defer src="{{ asset('js/karossy-crm-inbox-editor.js').'?v='.filemtime(public_path('js/karossy-crm-inbox-editor.js')) }}"></script>
@endpush
