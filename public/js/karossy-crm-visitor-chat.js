(() => {
    const root = document.querySelector('[data-crm-visitor-chat]');
    if (!root || window.top !== window.self) return;

    const get = name => root.querySelector(`[data-chat-${name}]`);
    const panel = root.querySelector('.crm-visitor-chat-panel');
    const launcher = get('launcher');
    const thread = get('thread');
    const form = get('form');
    const reply = form.elements.body;
    const roomsSelect = get('rooms');
    const end = get('end');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const times = new Intl.DateTimeFormat(undefined, {timeStyle: 'short'});
    const notifiedKey = `crm-visitor-chat-notified:${root.dataset.user}`;
    const drafts = new Map();
    let rooms = [];
    let current;
    let renderedCount = null;
    let open = false;
    let audio;
    let refreshing;
    let stopped = false;
    let working = false;
    let notified = {};

    function storedNotifications() {
        try {
            return JSON.parse(localStorage.getItem(notifiedKey)) || {};
        } catch {
            return {};
        }
    }

    async function api(url, method = 'GET', data) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: data === undefined ? undefined : JSON.stringify(data),
        });
        const payload = response.status === 204 ? null : await response.json().catch(() => null);
        if (!response.ok) {
            const error = new Error(Object.values(payload?.errors || {}).flat()[0] || payload?.message || 'Could not connect to customer chat.');
            error.status = response.status;
            throw error;
        }
        return payload;
    }

    function roomUrl(id) {
        return `${root.dataset.rooms}/${encodeURIComponent(id)}`;
    }

    function error(message = '') {
        get('error').textContent = message;
        get('error').hidden = !message;
    }

    function unlockSound() {
        const Audio = window.AudioContext || window.webkitAudioContext;
        if (!Audio) return;
        try {
            audio ??= new Audio();
            if (audio.state !== 'running') audio.resume().catch(() => {});
        } catch {
            // The visible unread indicator also works with sound blocked.
        }
    }

    function ping() {
        if (audio?.state !== 'running') return;
        const start = audio.currentTime;
        [660, 880].forEach((frequency, index) => {
            const when = start + index * .11;
            const tone = audio.createOscillator();
            const volume = audio.createGain();
            tone.frequency.value = frequency;
            volume.gain.setValueAtTime(0, when);
            volume.gain.linearRampToValueAtTime(.10, when + .02);
            volume.gain.exponentialRampToValueAtTime(.001, when + .18);
            tone.connect(volume).connect(audio.destination);
            tone.start(when);
            tone.stop(when + .2);
        });
    }

    function renderUnread() {
        const unread = rooms.filter(room => room.unread > 0);
        const count = unread.reduce((total, room) => total + room.unread, 0);
        const badge = get('unread');
        badge.textContent = String(count);
        badge.hidden = count === 0;
        badge.setAttribute('aria-label', `${count} unread customer messages`);
        get('label').textContent = !open && unread.length === 1 ? `Message from ${unread[0].name}` : 'Customer chat';

        const stored = storedNotifications();
        const latest = Object.fromEntries(unread.map(room => [room.id, room.visitor_messages]));
        const incoming = unread.find(room => room.visitor_messages > Math.max(stored[room.id] || 0, notified[room.id] || 0));
        notified = latest;
        if (JSON.stringify(stored) !== JSON.stringify(latest)) {
            try { localStorage.setItem(notifiedKey, JSON.stringify(latest)); } catch {}
        }
        if (incoming) {
            get('announcement').textContent = `New message from ${incoming.name}. ${count} unread.`;
            ping();
        }
    }

    function renderRooms() {
        const options = rooms.map(room => new Option(room.unread ? `${room.name} (${room.unread} unread)` : room.name, room.id));
        const existing = [...roomsSelect.options].map(option => [option.value, option.text]);
        if (JSON.stringify(existing) !== JSON.stringify(options.map(option => [option.value, option.text]))) {
            roomsSelect.replaceChildren(...options);
        }
        roomsSelect.value = current || '';
        get('picker').hidden = rooms.length < 2;
    }

    function emptyThread(message) {
        const text = document.createElement('p');
        text.className = 'crm-visitor-chat-empty';
        text.textContent = message;
        thread.replaceChildren(text);
    }

    function select(room) {
        if (current === (room?.id || null)) return;
        current = room?.id || null;
        renderedCount = null;
        reply.value = drafts.get(current)?.body || '';
        get('customer').textContent = room?.name || 'Website conversations';
        get('phone').hidden = true;
        form.hidden = true;
        end.hidden = true;
        emptyThread(room ? 'Loading conversation…' : 'No website chats assigned to you. New customer messages will appear here.');
    }

    function renderMessages(room, messages) {
        const stickToBottom = renderedCount === null || thread.scrollHeight - thread.scrollTop - thread.clientHeight < 60;
        const fragment = document.createDocumentFragment();
        for (const message of messages) {
            const item = document.createElement('article');
            item.className = message.sender ? 'crm-visitor-chat-message is-staff' : 'crm-visitor-chat-message';
            const sender = document.createElement('strong');
            sender.textContent = message.sender?.name || room.name;
            const time = document.createElement('time');
            time.dateTime = message.created_at;
            time.textContent = times.format(new Date(message.created_at));
            item.append(sender);
            if (message.body) {
                const body = document.createElement('p');
                body.textContent = message.body;
                item.append(body);
            }
            for (const file of message.files || []) {
                const link = document.createElement('a');
                link.textContent = file.name;
                link.href = `${root.dataset.rooms.replace(/\/rooms$/, '')}/files/${encodeURIComponent(file.id)}`;
                item.append(link);
            }
            item.append(time);
            fragment.append(item);
        }
        thread.replaceChildren(fragment);
        if (stickToBottom) thread.scrollTop = thread.scrollHeight;
    }

    async function loadConversation(room) {
        if (renderedCount !== room.messages) {
            const firstLoad = renderedCount === null;
            const url = roomUrl(room.id);
            const [messages, details] = await Promise.all([
                api(`${url}/messages?latest=1`),
                firstLoad ? api(url) : null,
            ]);
            if (!open || current !== room.id) return;
            if (details?.guest_phone) {
                const phone = get('phone');
                phone.textContent = details.guest_phone;
                phone.href = `tel:${details.guest_phone}`;
                phone.hidden = false;
            }
            renderMessages(room, messages.data.reverse());
            renderedCount = room.messages;
            form.hidden = false;
            end.hidden = false;
        }

        if (room.unread && !document.hidden && thread.scrollHeight - thread.scrollTop - thread.clientHeight < 60) {
            await api(`${roomUrl(room.id)}/read`, 'POST', {visitor_messages: room.visitor_messages});
            room.unread = 0;
            renderRooms();
            renderUnread();
        }
    }

    async function poll() {
        if (stopped) return;
        try {
            ({rooms} = await api(root.dataset.inbox));
        } catch (failure) {
            if (failure.status === 401 || failure.status === 403) {
                stopped = true;
                root.hidden = true;
            } else {
                error(failure.message);
            }
            return;
        }

        renderUnread();
        if (!open) return;
        const room = rooms.find(item => item.id === current) || rooms.find(item => item.unread) || rooms[0];
        select(room);
        renderRooms();
        if (!room) return;
        try {
            await loadConversation(room);
        } catch (failure) {
            if (failure.status === 403 || failure.status === 404) {
                select(null);
            } else {
                error(failure.message);
            }
        }
    }

    function refresh() {
        refreshing ??= poll().finally(() => { refreshing = null; });
        return refreshing;
    }

    function toggle() {
        open = !open;
        panel.inert = !open;
        root.classList.toggle('is-open', open);
        launcher.setAttribute('aria-expanded', String(open));
        renderUnread();
        if (open) {
            error();
            select(rooms.find(room => room.unread) || rooms.find(room => room.id === current) || rooms[0]);
            renderRooms();
            get('minimize').focus();
            refresh();
        } else {
            launcher.focus();
        }
    }

    launcher.addEventListener('click', toggle);
    get('minimize').addEventListener('click', toggle);
    root.addEventListener('keydown', event => {
        if (event.key === 'Escape' && open) toggle();
    });
    roomsSelect.addEventListener('change', () => {
        error();
        select(rooms.find(room => room.id === roomsSelect.value));
        refresh();
    });
    reply.addEventListener('input', () => drafts.set(current, {body: reply.value}));

    async function act(task) {
        if (!current || working) return;
        const id = current;
        working = true;
        error();
        form.querySelector('[type="submit"]').disabled = true;
        end.disabled = true;
        try {
            await task(id);
            await refreshing;
            await refresh();
        } catch (failure) {
            error(failure.message);
        } finally {
            working = false;
            form.querySelector('[type="submit"]').disabled = false;
            end.disabled = false;
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!reply.value.trim()) return;
        act(async id => {
            const body = reply.value;
            const clientId = drafts.get(id)?.clientId || crypto.randomUUID();
            drafts.set(id, {body, clientId});
            await api(`${roomUrl(id)}/messages`, 'POST', {body, client_id: clientId});
            if (drafts.get(id)?.clientId === clientId) {
                drafts.delete(id);
                if (current === id) reply.value = '';
            }
        });
    });
    end.addEventListener('click', () => {
        if (!confirm('End this customer chat?')) return;
        act(async id => {
            await api(roomUrl(id), 'PATCH', {status: 'closed'});
            drafts.delete(id);
        });
    });

    function listenForSoundActivation(doc) {
        doc?.addEventListener('pointerdown', unlockSound, {passive: true});
        doc?.addEventListener('keydown', unlockSound);
    }

    listenForSoundActivation(document);
    if (window.karossyWorkspaceFrame) {
        const listenInWorkspace = () => listenForSoundActivation(window.karossyWorkspaceFrame.contentDocument);
        listenInWorkspace();
        window.addEventListener('karossy:workspace-loaded', listenInWorkspace);
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    root.hidden = false;
    setInterval(refresh, 4000);
    refresh();
})();
