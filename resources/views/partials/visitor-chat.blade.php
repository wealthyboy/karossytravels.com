<div class="visitor-chat" data-visitor-chat data-url="{{ route('visitor-chat.show', absolute: false) }}">
    <button class="visitor-chat-launch" type="button" data-chat-launch aria-expanded="false" aria-controls="visitor-chat-panel">
        <i class="bi bi-chat-dots-fill" aria-hidden="true"></i><span>Chat with us</span>
    </button>
    <section class="visitor-chat-panel" id="visitor-chat-panel" aria-labelledby="visitor-chat-title" data-chat-panel inert>
        <header class="visitor-chat-header">
            <span class="visitor-chat-logo"><img src="{{ asset('favicon.png') }}" alt="" width="30" height="30"></span>
            <div><h2 id="visitor-chat-title">Karossy support</h2><p data-chat-status role="status">Chat with our travel team</p></div>
            <button type="button" data-chat-minimize aria-label="Minimise live chat"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
        </header>
        <p class="visitor-chat-loading" data-chat-loading role="status" hidden>Connecting to chat…</p>
        <form class="visitor-chat-intake" data-chat-intake hidden>
            <h3>How can we help?</h3>
            <label>Full name<input name="name" autocomplete="name" maxlength="120" required></label>
            <div class="visitor-chat-phone">
                <label for="visitor-chat-phone-number">Phone number</label>
                <div class="visitor-chat-phone-fields">
                    <select class="form-select" name="phone_country" aria-label="Country calling code" autocomplete="country">
                        @foreach(\App\Support\InternationalPhone::countries() as $region => $country)
                            <option value="{{ $region }}" @selected($region === 'NG')>+{{ $country['code'] }} {{ $country['name'] }}</option>
                        @endforeach
                    </select>
                    <input id="visitor-chat-phone-number" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" maxlength="32" required>
                </div>
            </div>
            <label>Message<textarea name="body" rows="3" maxlength="4000" enterkeyhint="send" data-chat-enter-to-send required></textarea></label>
            <small>We use your name and number to help with this conversation.</small>
            <button class="btn btn-karossy" type="submit">Start chat <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </form>
        <div class="visitor-chat-thread" data-chat-thread hidden>
            <div class="visitor-chat-history" data-chat-history>
                <button class="visitor-chat-earlier" type="button" data-chat-earlier hidden>Load earlier messages</button>
                <div class="visitor-chat-messages" data-chat-messages role="log" aria-label="Chat messages"></div>
            </div>
            <form class="visitor-chat-compose" data-chat-reply>
                <label class="visually-hidden" for="visitor-chat-message">Message</label>
                <textarea id="visitor-chat-message" name="body" rows="2" maxlength="4000" placeholder="Write a message…" enterkeyhint="send" data-chat-enter-to-send required></textarea>
                <button type="submit" class="btn btn-karossy" aria-label="Send message"><i class="bi bi-send-fill" aria-hidden="true"></i></button>
            </form>
            <div class="visitor-chat-actions">
                <button type="button" data-chat-end>End chat</button>
                <button type="button" data-chat-new hidden>Start a new chat</button>
            </div>
        </div>
        <div class="visitor-chat-error" data-chat-error hidden><p role="alert"></p><button type="button" data-chat-retry>Retry connection</button></div>
    </section>
</div>
