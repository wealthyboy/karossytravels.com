<section class="public-cookie-banner" data-cookie-banner data-cookie-name="{{ \App\Support\PublicCookieConsent::NAME }}" aria-labelledby="cookie-banner-title" hidden inert>
    <div class="public-cookie-intro">
        <span class="public-cookie-icon" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
        <div><h2 id="cookie-banner-title">Your cookie choices</h2>
            <p>We use essential cookies to make Karossy work. With your permission, we also measure how people use flight and hotel search.</p></div>
    </div>
    <div class="public-cookie-actions">
        <button type="button" data-cookie-choice="necessary">Reject optional</button>
        <button type="button" data-cookie-settings>Preferences</button>
        <button type="button" data-cookie-choice="analytics">Accept all</button>
    </div>
</section>
<dialog class="public-cookie-dialog" data-cookie-dialog aria-labelledby="cookie-dialog-title">
    <form data-cookie-form>
        <header>
            <div><h2 id="cookie-dialog-title">Cookie preferences</h2><p>You can change your choices at any time.</p></div>
            <button type="button" class="public-cookie-close" data-cookie-close aria-label="Close cookie preferences"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="public-cookie-categories">
            <section>
                <div><h3>Necessary</h3><p>Keep sign-in, booking, live chat and your cookie choices working.</p></div>
                <span class="public-cookie-essential">Always on</span>
            </section>
            <section>
                <div><label for="public-cookie-analytics">Analytics</label><p id="cookie-analytics-help">Measure flight and hotel searches and fare checks to improve the website.</p></div>
                <div class="form-switch public-cookie-switch">
                    <input class="form-check-input" id="public-cookie-analytics" name="analytics" type="checkbox" role="switch" aria-describedby="cookie-analytics-help">
                </div>
            </section>
        </div>
        <div class="public-cookie-actions">
            <button type="button" data-cookie-choice="necessary">Reject optional</button>
            <button type="submit">Save preferences</button>
            <button type="button" data-cookie-choice="analytics">Accept all</button>
        </div>
    </form>
</dialog>
