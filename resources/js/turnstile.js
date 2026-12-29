const apiUrl = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=canadambTurnstileReady';
const retryMessage = 'Verification could not be completed. Please submit again to retry.';
const configurationErrors = new Set(['110100', '110110', '110200', '200100', '400020', '400021', '400070']);
const forms = new Map();
let loading;

function loadScript() {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const fail = () => {
            clearTimeout(timeout);
            delete window.canadambTurnstileReady;
            script.remove();
            reject(new Error('Turnstile could not load'));
        };
        const timeout = setTimeout(fail, 15000);
        // The script's load event can fire before Cloudflare is ready to render.
        window.canadambTurnstileReady = () => {
            const api = window.turnstile;
            if (!api?.render) {
                fail();
                return;
            }
            clearTimeout(timeout);
            delete window.canadambTurnstileReady;
            resolve(api);
        };
        script.src = apiUrl;
        script.async = true;
        script.addEventListener('error', fail, { once: true });
        document.head.append(script);
    });
}

function loadTurnstile() {
    loading ??= loadScript().catch(loadScript).catch(error => {
        loading = undefined;
        throw error;
    });

    return loading;
}

function widgetSize(container) {
    let width = container.clientWidth;
    const disclosure = width === 0 ? container.closest('details:not([open])') : null;
    if (disclosure) {
        const style = getComputedStyle(disclosure);
        width = disclosure.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    }

    return width < 300 ? 'compact' : 'flexible';
}

function prepare(form, container) {
    const mount = container.querySelector('[data-turnstile-widget]');
    const status = container.querySelector('[data-turnstile-status]');
    const response = container.querySelector('[data-turnstile-response]');
    let api, widget, starting, waiting, waitTimeout, validUntil;
    let failed = false;
    let submitting = false;

    const clearToken = () => {
        response.value = '';
        validUntil = 0;
    };
    const finishWaiting = (message = '') => {
        waiting = undefined;
        clearTimeout(waitTimeout);
        status.textContent = message;
    };
    const unavailable = () => {
        failed = true;
        clearToken();
        finishWaiting(retryMessage);
    };
    const refreshing = () => {
        clearToken();
        if (waiting) status.textContent = 'Refreshing verification…';
    };
    const verified = token => {
        if (submitting || typeof token !== 'string' || !token) return;

        response.value = token;
        // Leave time for a slow POST to reach Siteverify before the five-minute expiry.
        validUntil = Date.now() + 270000;
        failed = false;
        const request = waiting;
        finishWaiting();
        if (!request) return;

        const { submitter } = request;
        if (submitter && (submitter.form !== form || submitter.disabled)) return;

        form.dataset.turnstileReplay = 'true';
        try {
            if (submitter) form.requestSubmit(submitter);
            else form.requestSubmit();
        } finally {
            delete form.dataset.turnstileReplay;
        }
    };
    const start = () => {
        if (starting || widget != null) return;
        starting = loadTurnstile().then(provider => {
            api = provider;
            widget = api.render(mount, {
                sitekey: container.dataset.turnstileSitekey,
                action: container.dataset.turnstileAction,
                appearance: 'always',
                execution: 'render',
                theme: 'auto',
                size: widgetSize(container),
                retry: 'auto',
                'refresh-expired': 'auto',
                'refresh-timeout': 'auto',
                'response-field': false,
                'before-interactive-callback': () => {
                    if (waiting) status.textContent = 'Complete the Cloudflare check to submit this form.';
                },
                'error-callback': code => {
                    if (configurationErrors.has(String(code))) unavailable();
                    else refreshing();
                    return true;
                },
                'expired-callback': refreshing,
                'timeout-callback': refreshing,
                'unsupported-callback': unavailable,
                callback: verified,
            });
        }).catch(unavailable).finally(() => { starting = undefined; });
    };
    const reset = () => {
        refreshing();
        failed = false;
        try {
            if (widget == null) start();
            else api.reset(widget);
        } catch {
            unavailable();
        }
    };

    clearToken();
    start();

    return {
        submit(event) {
            if (submitting || waiting) {
                event.preventDefault();
                return;
            }
            if (response.value && Date.now() < validUntil) {
                // Keep the token and submitter intact until the browser serializes the POST.
                submitting = true;
                setTimeout(() => {
                    if (event.defaultPrevented) submitting = false;
                }, 0);
                return;
            }

            event.preventDefault();
            waiting = { submitter: event.submitter };
            status.textContent = 'Waiting for verification…';
            waitTimeout = setTimeout(() => finishWaiting(retryMessage), 120000);
            if (failed || response.value) reset();
            else start();
        },
        restore() {
            submitting = false;
            finishWaiting();
            reset();
        },
    };
}

for (const container of document.querySelectorAll('[data-turnstile]')) {
    const form = container.closest('form');
    if (form) forms.set(form, prepare(form, container));
}

// Let native validity checks and existing confirmation handlers run first.
window.addEventListener('submit', event => {
    if (!event.defaultPrevented) forms.get(event.target)?.submit(event);
});

window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    for (const form of forms.values()) form.restore();
});
