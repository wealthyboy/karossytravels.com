(() => {
    const alert = document.querySelector('[data-crm-mail-alert]');
    if (!alert || window.top !== window.self) return;

    const title = alert.querySelector('[data-mail-title]');
    const subject = alert.querySelector('[data-mail-subject]');
    const link = alert.querySelector('[data-mail-link]');
    const inbox = link.getAttribute('href');
    const key = `karossy-mail-alerts:${alert.dataset.user}`;
    const seen = new Set();
    const phone = document.querySelector('[data-phone-toast]');
    let fetching = false;

    function position() {
        const phoneBottom = phone?.getBoundingClientRect().bottom || 0;
        alert.style.top = phoneBottom > 0 ? `${phoneBottom + 12}px` : '';
    }

    function show(messages) {
        const newest = messages[0];
        alert.hidden = false;
        title.textContent = messages.length === 1 ? 'New email' : `${messages.length} new emails`;
        subject.textContent = newest.subject;
        link.href = messages.length === 1 ? newest.url : inbox;
        link.textContent = messages.length === 1 ? 'Open conversation' : 'Open inbox';
        position();
    }

    async function refresh() {
        if (fetching || document.hidden) return;
        fetching = true;
        try {
            const response = await fetch(alert.dataset.url, {
                credentials: 'same-origin',
                headers: {Accept: 'application/json'},
            });
            if (response.status === 401 || response.status === 403) {
                clearInterval(timer);
                alert.hidden = true;
            }
            if (!response.ok) return;
            const {messages} = await response.json();
            try {
                for (const id of JSON.parse(localStorage.getItem(key) || '[]')) seen.add(id);
            } catch {}
            const incoming = messages.filter(message => !seen.has(message.id));
            if (!incoming.length) return;

            incoming.forEach(message => seen.add(message.id));
            const snapshot = [...seen].slice(-200);
            seen.clear();
            snapshot.forEach(id => seen.add(id));
            try { localStorage.setItem(key, JSON.stringify(snapshot)); } catch {}
            show(incoming);
        } catch {
            // Polling resumes on the next interval after a network error.
        } finally {
            fetching = false;
        }
    }

    alert.querySelector('[data-mail-dismiss]').addEventListener('click', () => { alert.hidden = true; });
    link.addEventListener('click', event => {
        const workspace = window.karossyWorkspaceFrame;
        if (!workspace || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        workspace.src = link.href;
        alert.hidden = true;
    });
    if (phone && window.ResizeObserver) new ResizeObserver(position).observe(phone);
    window.addEventListener('resize', position);
    document.addEventListener('visibilitychange', refresh);
    const timer = setInterval(refresh, 12000);
    refresh();
})();
