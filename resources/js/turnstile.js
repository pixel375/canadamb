const apiUrl = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const retryMessage = 'Verification could not be completed. Please submit again to retry.';
const expiredMessage = 'Verification expired. Please submit again for a fresh check.';
const attempts = new Map();
let loading;

function loadTurnstile() {
    loading ??= new Promise((resolve, reject) => {
        if (window.turnstile?.render) {
            resolve(window.turnstile);
            return;
        }

        const script = document.createElement('script');
        const fail = () => {
            clearTimeout(timeout);
            script.remove();
            reject(new Error('Turnstile could not load'));
        };
        const timeout = setTimeout(fail, 12000);
        script.src = apiUrl;
        script.async = true;
        script.addEventListener('error', fail, { once: true });
        script.addEventListener('load', () => {
            if (!window.turnstile?.ready) {
                fail();
                return;
            }
            window.turnstile.ready(() => {
                clearTimeout(timeout);
                resolve(window.turnstile);
            });
        }, { once: true });
        document.head.append(script);
    }).catch(error => {
        loading = undefined;
        throw error;
    });

    return loading;
}

function clearAttempt(container, attempt, message = '') {
    if (attempts.get(container) !== attempt) return;

    attempts.delete(container);
    clearTimeout(attempt.timeout);
    container.querySelector('[data-turnstile-status]').textContent = message;
    container.querySelector('[data-turnstile-response]').value = '';
    if (attempt.id != null) attempt.api.remove(attempt.id);
}

async function checkForm(form, container, submitter) {
    const attempt = {};
    attempts.set(container, attempt);
    const message = container.querySelector('[data-turnstile-status]');
    const response = container.querySelector('[data-turnstile-response]');
    response.value = '';
    message.textContent = 'Checking verification…';
    const retry = () => clearAttempt(container, attempt, retryMessage);

    try {
        const api = await loadTurnstile();
        if (attempts.get(container) !== attempt) return;

        attempt.api = api;
        const mount = container.querySelector('[data-turnstile-widget]');
        attempt.id = api.render(mount, {
            sitekey: container.dataset.turnstileSitekey,
            action: container.dataset.turnstileAction,
            appearance: 'interaction-only',
            execution: 'execute',
            theme: 'auto',
            size: container.clientWidth < 300 ? 'compact' : 'normal',
            retry: 'never',
            'refresh-expired': 'never',
            'refresh-timeout': 'never',
            'response-field': false,
            'before-interactive-callback': () => {
                message.textContent = 'Complete the verification check to submit this form.';
            },
            'error-callback': () => {
                retry();
                return true;
            },
            'expired-callback': () => clearAttempt(container, attempt, expiredMessage),
            'timeout-callback': () => clearAttempt(container, attempt, expiredMessage),
            'unsupported-callback': retry,
            callback: token => {
                if (attempts.get(container) !== attempt) return;
                if (typeof token !== 'string' || !token || (submitter && (submitter.form !== form || submitter.disabled))) {
                    retry();
                    return;
                }

                response.value = token;
                form.dataset.turnstileReplay = 'true';
                try {
                    if (submitter) form.requestSubmit(submitter);
                    else form.requestSubmit();
                } finally {
                    delete form.dataset.turnstileReplay;
                    clearAttempt(container, attempt);
                }
            },
        });
        attempt.timeout = setTimeout(retry, 180000);
        api.execute(mount);
    } catch {
        retry();
    }
}

// Let the form's native validity checks and any confirmation dialog run first.
window.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.dataset.turnstileReplay === 'true') return;

    const container = form.querySelector('[data-turnstile]');
    if (!container) return;

    event.preventDefault();
    if (!attempts.has(container)) checkForm(form, container, event.submitter);
});

window.addEventListener('pageshow', event => {
    if (!event.persisted) return;

    for (const [container, attempt] of attempts) clearAttempt(container, attempt);
    for (const response of document.querySelectorAll('[data-turnstile-response]')) response.value = '';
});
