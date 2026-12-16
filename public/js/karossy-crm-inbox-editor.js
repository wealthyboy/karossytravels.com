(() => {
    const form = document.querySelector('[data-inbox-reply]');
    if (!form || typeof document.execCommand !== 'function') return;

    const shell = form.querySelector('[data-reply-editor-shell]');
    const editor = form.querySelector('[data-reply-editable]');
    const plain = form.querySelector('[data-reply-text]');
    const markup = form.querySelector('[data-reply-markup]');
    const tools = [...form.querySelectorAll('[data-reply-format]')];
    const linkFields = form.querySelector('[data-reply-link-fields]');
    const linkUrl = form.querySelector('[data-reply-link-url]');
    const linkError = form.querySelector('[data-reply-link-error]');
    const error = form.querySelector('[data-reply-error]');
    const submit = form.querySelector('[type="submit"]');
    const submitLabel = submit.querySelector('[data-reply-send-label]');
    let lastRange;

    const messageText = () => editor.innerText.replace(/^[\s\p{Cf}]+|[\s\p{Cf}]+$/gu, '');

    function updateTools() {
        for (const button of tools) {
            if (button.hasAttribute('aria-pressed')) {
                button.setAttribute('aria-pressed', String(document.queryCommandState(button.dataset.replyFormat)));
            }
        }
    }

    function restoreSelection() {
        editor.focus();
        if (!lastRange || !editor.contains(lastRange.commonAncestorContainer)) return;

        const selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(lastRange);
    }

    function format(command, value = null) {
        restoreSelection();
        document.execCommand(command, false, value);
        updateTools();
    }

    function openLink() {
        linkFields.hidden = false;
        linkError.hidden = true;
        linkUrl.value = '';
        linkUrl.focus();
    }

    function closeLink() {
        linkFields.hidden = true;
        restoreSelection();
    }

    function insertLink() {
        const entered = linkUrl.value.trim();
        let url;
        try {
            url = new URL(entered);
        } catch {
            linkError.hidden = false;
            linkUrl.focus();
            return;
        }
        if (!['https:', 'http:', 'mailto:'].includes(url.protocol) ||
            (url.protocol === 'mailto:' && !/^[^\s@?]+@[^\s@?]+$/.test(entered.slice(7)))) {
            linkError.hidden = false;
            linkUrl.focus();
            return;
        }
        closeLink();
        if (!window.getSelection().isCollapsed) {
            format('createLink', url.href);
        } else {
            const link = document.createElement('a');
            link.href = url.href;
            link.textContent = entered;
            format('insertHTML', link.outerHTML);
        }
    }

    document.addEventListener('selectionchange', () => {
        const selection = window.getSelection();
        if (!selection.rangeCount) return;

        const range = selection.getRangeAt(0);
        if (!editor.contains(range.commonAncestorContainer)) return;

        lastRange = range.cloneRange();
        updateTools();
    });
    shell.querySelector('.inbox-editor-tools').addEventListener('pointerdown', event => {
        if (event.target.closest('button')) event.preventDefault();
    });
    for (const button of tools) {
        button.addEventListener('click', () => format(button.dataset.replyFormat));
    }
    form.querySelector('[data-reply-link]').addEventListener('click', openLink);
    form.querySelector('[data-reply-link-cancel]').addEventListener('click', closeLink);
    form.querySelector('[data-reply-link-apply]').addEventListener('click', insertLink);
    linkUrl.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Enter') {
            event.preventDefault();
            insertLink();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            closeLink();
        }
    });
    editor.addEventListener('keydown', event => {
        if (!event.isComposing && (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openLink();
        }
    });
    editor.addEventListener('paste', event => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
    });
    editor.addEventListener('drop', event => event.preventDefault());
    editor.addEventListener('input', () => {
        error.hidden = true;
        editor.classList.toggle('is-empty', messageText() === '');
        updateTools();
    });

    form.addEventListener('submit', event => {
        const text = messageText();
        if (!text || text.length > 30000) {
            event.preventDefault();
            error.textContent = text ? 'Keep the reply under 30,000 characters.' : 'Write a reply before sending.';
            error.hidden = false;
            editor.focus();
            return;
        }
        plain.value = text;
        markup.value = editor.innerHTML;
        submit.disabled = true;
        submitLabel.textContent = 'Sending…';
    });
    window.addEventListener('pageshow', () => {
        submit.disabled = false;
        submitLabel.textContent = 'Send reply';
    });
    document.querySelector('a[href="#inbox-reply"]')?.addEventListener('click', () => {
        editor.focus({preventScroll: true});
    });

    if (!editor.innerHTML.trim() && plain.value) editor.textContent = plain.value;
    plain.required = false;
    plain.hidden = true;
    shell.hidden = false;
    editor.classList.toggle('is-empty', messageText() === '');
})();
