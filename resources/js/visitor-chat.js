const widget = document.querySelector('[data-visitor-chat]');

if (widget) {
    const find = name => widget.querySelector(`[data-chat-${name}]`);
    const launcher = find('launch');
    const panel = find('panel');
    const connectionStatus = find('loading');
    const intake = find('intake');
    const thread = find('thread');
    const reply = find('reply');
    const history = find('history');
    const messages = find('messages');
    const earlier = find('earlier');
    const errorBox = find('error');
    const end = find('end');
    const startNew = find('new');
    const endpoint = widget.dataset.url;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const displayed = new Set();
    const clock = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' });
    let room;
    let cursor;
    let loading = false;
    let open = false;
    let initialized = false;
    let hasOlderPage = false;
    let startingNew = false;
    let retryId;

    const api = async (url, data) => {
        const response = await fetch(url, {
            method: data ? 'POST' : 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: data ? JSON.stringify(data) : undefined,
            cache: 'no-store',
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (response.status === 419) throw new Error('Refresh this page to reconnect your chat.');
            if (response.status === 429) throw new Error('Please wait a moment and try again.');
            throw new Error(Object.values(body.errors || {}).flat()[0] || (response.status === 409 ? body.message : null) || 'Could not connect. Please try again.');
        }
        return body;
    };

    const showError = (message = '', disconnected = false) => {
        errorBox.querySelector('p').textContent = message;
        errorBox.hidden = !message;
        find('retry').hidden = !disconnected;
    };

    const setRoom = next => {
        if (room?.id !== next?.id) {
            displayed.clear();
            messages.replaceChildren();
            cursor = null;
            hasOlderPage = false;
            retryId = null;
            reply.reset();
        }
        room = next;
        const closed = room?.status === 'closed';
        intake.hidden = Boolean(room);
        thread.hidden = !room;
        reply.hidden = closed;
        end.hidden = closed;
        startNew.hidden = !closed;
        const status = find('status');
        const text = {
            waiting: 'In the queue · Waiting for an adviser',
            connected: 'Connected to an adviser',
            closed: 'Chat ended',
        }[room?.status] || 'Chat with our travel team';
        if (status.textContent !== text) status.textContent = text;
    };

    const render = (rows, prepend = false) => {
        const fragment = document.createDocumentFragment();
        const previousHeight = history.scrollHeight;
        const nearEnd = history.scrollHeight - history.scrollTop - history.clientHeight < 64;
        for (const row of rows) {
            if (displayed.has(row.id)) continue;
            displayed.add(row.id);
            const message = document.createElement('article');
            message.className = `visitor-chat-message${row.from_visitor ? ' is-visitor' : ''}`;
            message.dataset.messageOrder = `${row.sent_at}|${row.id}`;
            const author = document.createElement('strong');
            author.textContent = row.from_visitor ? 'You' : (row.sender || 'Karossy support');
            message.append(author);
            if (row.body) {
                const body = document.createElement('p');
                body.textContent = row.body;
                message.append(body);
            }
            for (const file of row.files) {
                const link = document.createElement('a');
                link.href = file.url;
                link.textContent = file.name;
                message.append(link);
            }
            const time = document.createElement('time');
            time.dateTime = row.sent_at;
            time.textContent = clock.format(new Date(row.sent_at));
            message.append(time);
            const last = messages.lastElementChild;
            if (!prepend && last && message.dataset.messageOrder < last.dataset.messageOrder) {
                const next = [...messages.children].find(item => item.dataset.messageOrder > message.dataset.messageOrder);
                messages.insertBefore(message, next);
            } else {
                fragment.append(message);
            }
        }
        if (prepend) {
            messages.prepend(fragment);
            history.scrollTop += history.scrollHeight - previousHeight;
        } else {
            messages.append(fragment);
            if (nearEnd) history.scrollTop = history.scrollHeight;
        }
    };

    const refresh = async (older = false) => {
        if (loading || startingNew) return;
        loading = true;
        if (!initialized) {
            showError();
            connectionStatus.hidden = false;
        }
        earlier.disabled = true;
        try {
            const suffix = older ? `?cursor=${encodeURIComponent(cursor)}` : '';
            const data = await api(endpoint + suffix);
            setRoom(data.room);
            if (older || !hasOlderPage) cursor = data.older_cursor;
            if (older) hasOlderPage = true;
            earlier.hidden = !cursor;
            render(data.messages, older);
            initialized = true;
            if (find('retry').hidden === false) showError();
        } catch (error) {
            showError(error.message, true);
        } finally {
            loading = false;
            connectionStatus.hidden = true;
            earlier.disabled = false;
        }
    };

    const changePanel = expanded => {
        open = expanded;
        if (!open) launcher.focus({ preventScroll: true });
        panel.inert = !open;
        panel.classList.toggle('is-open', open);
        launcher.setAttribute('aria-expanded', String(open));
        if (open) {
            refresh();
            find('minimize').focus({ preventScroll: true });
        }
    };

    launcher.addEventListener('click', () => changePanel(!open));
    find('minimize').addEventListener('click', () => changePanel(false));
    panel.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            changePanel(false);
        }
    });
    earlier.addEventListener('click', () => refresh(true));
    find('retry').addEventListener('click', () => refresh());
    startNew.addEventListener('click', () => {
        startingNew = true;
        setRoom(null);
        intake.elements.name.focus();
    });
    intake.addEventListener('submit', async event => {
        event.preventDefault();
        const button = intake.querySelector('button[type="submit"]');
        button.disabled = true;
        showError();
        try {
            const data = await api(endpoint, Object.fromEntries(new FormData(intake)));
            startingNew = false;
            intake.reset();
            setRoom(data.room);
            await refresh();
            reply.elements.body.focus();
        } catch (error) {
            showError(error.message);
        } finally {
            button.disabled = false;
        }
    });
    reply.elements.body.addEventListener('input', () => { retryId = null; });
    reply.addEventListener('submit', async event => {
        event.preventDefault();
        const body = reply.elements.body.value.trim();
        if (!body || !room) return;
        const button = reply.querySelector('button[type="submit"]');
        button.disabled = true;
        showError();
        try {
            retryId ||= crypto.randomUUID();
            const data = await api(room.send_url, { body, client_id: retryId });
            render([data.message]);
            if (reply.elements.body.value.trim() === body) reply.reset();
            retryId = null;
            history.scrollTop = history.scrollHeight;
        } catch (error) {
            showError(error.message);
            if (error.message === 'This conversation is closed.') await refresh();
        } finally {
            button.disabled = false;
        }
    });
    end.addEventListener('click', async () => {
        end.disabled = true;
        showError();
        try {
            const data = await api(room.close_url, {});
            setRoom(data.room);
            startNew.focus();
        } catch (error) {
            showError(error.message);
        } finally {
            end.disabled = false;
        }
    });
    const refreshOpenChat = () => {
        if (open && initialized && !document.hidden && room?.status !== 'closed') refresh();
    };
    document.addEventListener('visibilitychange', refreshOpenChat);
    window.setInterval(refreshOpenChat, 4000);
}
