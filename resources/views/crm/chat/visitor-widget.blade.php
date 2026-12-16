<aside class="crm-visitor-chat" data-crm-visitor-chat hidden
    data-inbox="{{ route('crm.functions.chat.visitor-inbox', absolute: false) }}"
    data-rooms="{{ route('crm.functions.chat.index', absolute: false) }}"
    data-user="{{ auth()->id() }}">
    <div class="crm-visitor-chat-panel" id="crm-visitor-chat-panel" aria-labelledby="crm-visitor-chat-title" inert>
        <header class="crm-visitor-chat-header">
            <div>
                <h2 id="crm-visitor-chat-title">Customer chat</h2>
                <p data-chat-customer>Website conversations</p>
                <a data-chat-phone hidden></a>
            </div>
            <button type="button" class="crm-visitor-chat-minimize" data-chat-minimize aria-label="Minimize customer chat"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        </header>
        <div class="crm-visitor-chat-picker" data-chat-picker hidden>
            <label for="crm-visitor-chat-room">Conversation</label>
            <select id="crm-visitor-chat-room" data-chat-rooms></select>
        </div>
        <div class="crm-visitor-chat-thread" data-chat-thread role="log" aria-label="Conversation messages" tabindex="0"></div>
        <form class="crm-visitor-chat-compose" data-chat-form hidden>
            <label class="visually-hidden" for="crm-visitor-chat-reply">Reply to customer</label>
            <textarea id="crm-visitor-chat-reply" name="body" rows="2" maxlength="12000" placeholder="Write a reply…" enterkeyhint="send" data-chat-enter-to-send required></textarea>
            <button type="submit" aria-label="Send reply"><i class="bi bi-send" aria-hidden="true"></i></button>
        </form>
        <p class="crm-visitor-chat-error" data-chat-error role="status" hidden></p>
        <footer class="crm-visitor-chat-footer">
            <a href="{{ route('crm.chat.index', ['tab' => 'customers']) }}">Chat history</a>
            <button type="button" data-chat-end hidden>End chat</button>
        </footer>
    </div>
    <div class="visually-hidden" role="status" data-chat-announcement></div>
    <button type="button" class="crm-visitor-chat-launcher" data-chat-launcher aria-expanded="false" aria-controls="crm-visitor-chat-panel">
        <i class="bi bi-chat-dots-fill" aria-hidden="true"></i>
        <span data-chat-label>Customer chat</span>
        <span class="crm-visitor-chat-badge" data-chat-unread hidden></span>
    </button>
</aside>
<script defer src="{{ asset('js/karossy-crm-visitor-chat.js').'?v='.filemtime(public_path('js/karossy-crm-visitor-chat.js')) }}"></script>
