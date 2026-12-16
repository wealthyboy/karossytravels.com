document.querySelectorAll('[data-inbox-email-preview]').forEach(preview => {
    const frame = preview.querySelector('iframe');
    const button = preview.querySelector('[data-email-images]');
    let observer;

    function fitMessage() {
        observer?.disconnect();
        try {
            const body = frame.contentDocument?.body;
            if (!body) return;
            const resize = () => {
                const height = Math.ceil(body.getBoundingClientRect().height);
                frame.style.height = `${Math.min(800, Math.max(50, height + 4))}px`;
            };
            resize();
            if (window.ResizeObserver) {
                observer = new ResizeObserver(resize);
                observer.observe(body);
            }
        } catch {
            // The fixed-height frame remains scrollable if its layout is unavailable.
        }
    }

    frame.addEventListener('load', fitMessage);
    if (frame.contentDocument?.URL !== 'about:blank') fitMessage();
    button.addEventListener('click', () => {
        const url = new URL(frame.src);
        url.searchParams.set('images', '1');
        frame.src = url.href;
        button.hidden = true;
    });
    button.hidden = false;
});
