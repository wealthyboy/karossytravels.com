const banner = document.querySelector('[data-cookie-banner]');

if (banner) {
    const dialog = document.querySelector('[data-cookie-dialog]');
    const analytics = dialog.querySelector('input[name="analytics"]');
    const cookieName = banner.dataset.cookieName;
    const values = { necessary: 'v1.necessary', analytics: 'v1.analytics' };
    const readChoice = () => {
        const prefix = `${cookieName}=`;
        const value = document.cookie.split('; ').find(cookie => cookie.startsWith(prefix))?.slice(prefix.length);
        return Object.keys(values).find(choice => values[choice] === value);
    };
    let choice = readChoice();
    let settingsTrigger;
    banner.hidden = Boolean(choice);

    const save = selected => {
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${cookieName}=${values[selected]}; Path=/; Max-Age=15552000; SameSite=Lax${secure}`;
        choice = selected;
        banner.hidden = true;
        if (dialog.open) dialog.close();
        else document.querySelector('.public-footer-cookies')?.focus({ preventScroll: true });
    };

    document.querySelectorAll('[data-cookie-settings]').forEach(button => {
        button.addEventListener('click', () => {
            settingsTrigger = button;
            analytics.checked = (readChoice() || choice) === 'analytics';
            dialog.showModal();
        });
    });
    document.querySelectorAll('[data-cookie-choice]').forEach(button => {
        button.addEventListener('click', () => save(button.dataset.cookieChoice));
    });
    dialog.querySelector('[data-cookie-form]').addEventListener('submit', event => {
        event.preventDefault();
        save(analytics.checked ? 'analytics' : 'necessary');
    });
    dialog.querySelector('[data-cookie-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        const trigger = settingsTrigger?.closest('[hidden]') ? document.querySelector('.public-footer-cookies') : settingsTrigger;
        trigger?.focus({ preventScroll: true });
    });
}
