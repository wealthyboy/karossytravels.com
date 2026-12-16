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
    const setBannerVisible = visible => {
        banner.inert = !visible;
        banner.hidden = !visible;
    };
    const focusAfterBanner = () => document.querySelector('[data-chat-launch], .public-footer-cookies')?.focus({ preventScroll: true });
    setBannerVisible(!choice);

    const save = selected => {
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${cookieName}=${values[selected]}; Path=/; Max-Age=15552000; SameSite=Lax${secure}`;
        choice = selected;
        setBannerVisible(false);
        if (dialog.open) dialog.close();
        else focusAfterBanner();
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
        if (settingsTrigger?.closest('[hidden]')) focusAfterBanner();
        else settingsTrigger?.focus({ preventScroll: true });
    });
}
