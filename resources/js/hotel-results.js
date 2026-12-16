import { Modal } from 'bootstrap';

const page = document.querySelector('[data-public-hotel-results-page]');

if (page) {
    const results = page.querySelector('[data-hotel-results-content]');
    const message = page.querySelector('.hotel-search-message');
    const summary = page.querySelector('[data-hotel-results-summary]');
    const sort = page.querySelector('[data-hotel-sort]');
    const criteria = JSON.parse(page.querySelector('[data-hotel-search-criteria]')?.textContent || '{}');
    const modalElement = document.querySelector('#publicHotelSearchModal');
    const modal = Modal.getOrCreateInstance(modalElement);
    const status = modalElement.querySelector('[data-public-hotel-search-status]');
    const progress = modalElement.querySelector('[data-public-hotel-progress]');
    const phase = modalElement.querySelector('[data-public-search-phase]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let statusTimer = null;

    const setSearchState = (state) => {
        modalElement.classList.toggle('is-complete', state === 'complete');
        modalElement.classList.toggle('is-error', state === 'error');
        progress.removeAttribute('aria-valuenow');
        progress.setAttribute('aria-valuetext', state === 'complete' ? 'Search complete' : (state === 'error' ? 'Search unavailable' : 'Searching live hotel availability'));
        if (state === 'complete') progress.setAttribute('aria-valuenow', '100');
        phase.textContent = state === 'complete' ? 'Search complete' : (state === 'error' ? 'Search unavailable' : 'Search in progress');
    };

    const closeSearchModal = async (startedAt) => {
        if (statusTimer) window.clearInterval(statusTimer);
        statusTimer = null;
        // Let the opening transition finish even when a response is immediate.
        const remaining = Math.max(0, 700 - (Date.now() - startedAt));
        if (remaining) await new Promise(resolve => window.setTimeout(resolve, remaining));
        modal.hide();
    };

    const applyHotelFilters = () => {
        const shell = results.querySelector('[data-public-filter-shell]');
        const list = results.querySelector('.hotel-offer-list');
        if (!shell || !list) return;

        const minimumRating = Number(shell.querySelector('input[name="hotel_rating"]:checked')?.value || 0);
        const breakfastOnly = shell.querySelector('input[name="hotel_breakfast"]')?.checked || false;
        const refundableOnly = shell.querySelector('input[name="hotel_refundable"]')?.checked || false;
        const sortValue = sort.querySelector('select')?.value || 'recommended';
        const cards = [...list.querySelectorAll('[data-hotel-result-card]')];

        cards.sort((first, second) => {
            if (sortValue === 'price_asc') return Number(first.dataset.price) - Number(second.dataset.price);
            if (sortValue === 'rating_desc') return Number(second.dataset.rating) - Number(first.dataset.rating);
            return Number(first.dataset.originalIndex) - Number(second.dataset.originalIndex);
        });

        cards.forEach(card => {
            const visible = Number(card.dataset.rating) >= minimumRating
                && (!breakfastOnly || card.dataset.breakfast === '1')
                && (!refundableOnly || card.dataset.refundable === '1');
            card.classList.toggle('d-none', !visible);
            list.append(card);
        });

        const mobileAd = list.querySelector('[data-hotel-mobile-ad]');
        if (mobileAd) {
            const visibleCards = cards.filter(card => !card.classList.contains('d-none'));
            mobileAd.classList.toggle('d-none', visibleCards.length === 0);
            if (visibleCards.length) {
                visibleCards[Math.min(1, visibleCards.length - 1)].after(mobileAd);
            }
        }
    };

    const setLoadingCopy = () => {
        const messages = [
            `Checking rooms and live rates in ${criteria.destination_label || 'your destination'}…`,
            'Comparing room types and cancellation terms…',
            'Confirming taxes and displaying your total rate…',
            'Preparing the best available hotel options…',
        ];
        let index = 0;
        status.textContent = messages[index];
        statusTimer = window.setInterval(() => {
            index = Math.min(index + 1, messages.length - 1);
            status.textContent = messages[index];
        }, 1700);
    };

    const showError = (validationMessage) => {
        message.className = 'hotel-search-message alert alert-danger hotel-search-error';
        message.innerHTML = '<div><i class="bi bi-exclamation-circle"></i><span><strong></strong><small></small></span></div>';
        message.querySelector('strong').textContent = validationMessage ? 'Check your search' : 'Temporary network issue';
        message.querySelector('small').textContent = validationMessage || 'We could not connect to the hotel network. Please try again shortly.';
        if (!validationMessage) {
            message.insertAdjacentHTML('beforeend', '<button class="btn btn-karossy btn-sm" type="button" data-retry-hotel-search><i class="bi bi-arrow-clockwise"></i> Try again</button>');
        }
    };

    const performSearch = async () => {
        const startedAt = Date.now();
        message.className = 'hotel-search-message d-none';
        message.replaceChildren();
        results.classList.add('d-none');
        results.setAttribute('aria-busy', 'true');
        sort.classList.add('d-none');
        setSearchState('loading');
        setLoadingCopy();

        let validationMessage;
        try {
            const response = await fetch(page.dataset.searchUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify(criteria),
            });
            const body = await response.json();
            if (!response.ok) {
                if (response.status === 422) {
                    validationMessage = Object.values(body.errors || {}).flat()[0] || body.message;
                }
                throw new Error('Hotel search failed.');
            }

            const propertyCount = Number(body.meta?.property_count || 0);
            const offerCount = Number(body.meta?.offer_count || 0);
            results.innerHTML = body.data?.html || '';
            results.querySelectorAll('.hotel-result-enter').forEach((card, index) => {
                card.style.setProperty('--hotel-result-index', index);
                card.dataset.originalIndex = index;
            });
            applyHotelFilters();
            results.classList.remove('d-none');
            results.setAttribute('aria-busy', 'false');
            sort.classList.toggle('d-none', propertyCount < 2);
            summary.textContent = `${propertyCount} live ${propertyCount === 1 ? 'property' : 'properties'} · ${offerCount} ${offerCount === 1 ? 'rate' : 'rates'}`;

            setSearchState('complete');
            status.textContent = 'Search complete. Your hotel options are ready.';
            await closeSearchModal(startedAt);
            results.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            setSearchState('error');
            status.textContent = 'Search unavailable. Please try again.';
            await closeSearchModal(startedAt);
            showError(validationMessage);
        } finally {
            if (statusTimer) window.clearInterval(statusTimer);
            statusTimer = null;
        }
    };

    page.addEventListener('click', event => {
        if (event.target.closest('[data-retry-hotel-search]')) {
            modal.show();
            performSearch();
            return;
        }

        if (event.target.closest('[data-clear-hotel-filters]')) {
            results.querySelectorAll('.public-filter-panel input').forEach(input => { input.checked = false; });
            applyHotelFilters();
        }
    });

    page.addEventListener('change', event => {
        if (event.target.matches('.public-filter-panel input, [data-hotel-sort] select')) applyHotelFilters();
    });

    modalElement.addEventListener('shown.bs.modal', performSearch, { once: true });
    window.requestAnimationFrame(() => window.requestAnimationFrame(() => modal.show()));
}
