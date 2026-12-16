const CAPTCHA_ACTIONS = {
    core_account_login: 'login',
    core_account_register: 'register',
};

const SMARTCAPTCHA_LANGUAGES = ['ru', 'en', 'be', 'kk', 'tt', 'uk', 'uz', 'tr'];

let captchaLoader = null;
let captchaSettings = null;

/**
 * Captcha settings for this visitor's route, asked once per page and never taken from the page cache.
 */
const captchaConfig = () => {
    captchaSettings ??= fetch(window.ajax_object?.ajax_url, {
        method: 'POST',
        body: new URLSearchParams({action: 'core_captcha_config'}),
    })
        .then(response => response.json())
        .then(response => (response?.success && response.data?.provider && response.data.sitekey ? response.data : null))
        .catch(() => {
            captchaSettings = null;

            return null;
        });

    return captchaSettings;
};

/**
 * Load the provider script once; gives up after 8 seconds.
 */
const loadCaptcha = provider => {
    captchaLoader ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const timer = setTimeout(reject, 8000);
        const ready = api => {
            clearTimeout(timer);
            resolve(api);
        };

        if ('smartcaptcha' === provider) {
            window.coreSmartCaptchaReady = () => ready(window.smartCaptcha);
            script.src = 'https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload&onload=coreSmartCaptchaReady';
        } else {
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.onload = () => ready(window.turnstile);
        }

        script.async = true;
        script.onerror = reject;
        document.head.append(script);
    });

    return captchaLoader;
};

const captchaPlace = form => form.querySelector('[data-captcha-widget]');

const captchaAction = form => form.dataset.captcha || CAPTCHA_ACTIONS[form.querySelector('input[name="action"]')?.value];

const captchaValue = form => form.querySelector('input[name="cf-turnstile-response"], input[name="smart-token"]')?.value || '';

const captchaAnswered = form => form.dispatchEvent(new CustomEvent('captcha:answered'));

const captchaCancelled = form => form.dispatchEvent(new CustomEvent('captcha:cancelled'));

/**
 * Render the widget into the place the form reserves for it, once.
 */
const renderCaptcha = (form, config) => {
    if (form.captchaWidget) return form.captchaWidget;

    form.captchaWidget = loadCaptcha(config.provider).then(api => {
        const container = captchaPlace(form);
        const language = window.ajax_object?.language || '';

        if (!container) throw new Error('No captcha placeholder');

        container.classList.add(`captcha-widget--${config.provider}`);

        if ('smartcaptcha' === config.provider) {
            const id = api.render(container, {
                sitekey: config.sitekey,
                invisible: true,
                test: Boolean(config.visible),
                hl: SMARTCAPTCHA_LANGUAGES.includes(language) ? language : 'en',
                callback: () => captchaAnswered(form),
            });

            api.subscribe(id, 'network-error', () => captchaAnswered(form));
            api.subscribe(id, 'challenge-hidden', () => setTimeout(() => {
                if (!captchaValue(form)) captchaCancelled(form);
            }, 300));

            return {execute: () => api.execute(id), reset: () => api.reset(id)};
        }

        const id = api.render(container, {
            sitekey: config.sitekey,
            action: captchaAction(form),
            theme: 'light',
            language: language || 'auto',
            execution: 'execute',
            'refresh-expired': 'manual',
            callback: () => captchaAnswered(form),
            'error-callback': () => captchaAnswered(form),
            'expired-callback': () => api.reset(id),
        });

        api.execute(id);

        return {execute: () => api.execute(id), reset: () => api.reset(id)};
    });

    form.captchaWidget.catch(() => {
        captchaLoader = null;
        form.captchaWidget = null;
    });

    return form.captchaWidget;
};

/**
 * Wait for the captcha answer: true to send the form, false when the visitor closed the challenge.
 */
export const captchaToken = async form => {
    if (!captchaAction(form) || !captchaPlace(form)) return true;

    const config = await captchaConfig();

    if (!config || captchaValue(form)) return true;

    return new Promise(resolve => {
        const finish = result => {
            form.removeEventListener('captcha:answered', answered);
            form.removeEventListener('captcha:cancelled', cancelled);
            resolve(result);
        };
        const answered = () => finish(true);
        const cancelled = () => finish(false);

        form.addEventListener('captcha:answered', answered);
        form.addEventListener('captcha:cancelled', cancelled);
        renderCaptcha(form, config).then(widget => widget.execute()).catch(() => captchaAnswered(form));
    });
};

/**
 * Drop the spent token so the next attempt gets a fresh one.
 */
export const captchaReset = form => {
    form.captchaWidget?.then(widget => widget.reset()).catch(() => {
    });
};

/**
 * Call back once the form is shown: its modal opens, or a form on the page scrolls into view.
 */
const whenFormShown = (form, callback) => {
    const modal = form.closest('.modal-wrapper');

    if (!modal) {
        const observer = new IntersectionObserver(entries => {
            if (!entries.some(entry => entry.isIntersecting)) return;

            observer.disconnect();
            callback();
        });

        observer.observe(form);
        return;
    }

    const observer = new MutationObserver(() => {
        if (!modal.classList.contains('modal-wrapper-active')) return;

        observer.disconnect();
        callback();
    });

    observer.observe(modal, {attributes: true, attributeFilter: ['class']});
};

/**
 * Render the widget as soon as its form is shown; hold the form until the captcha answers.
 */
const initCaptcha = () => {
    const forms = [...document.querySelectorAll('form')].filter(form => captchaAction(form) && captchaPlace(form));
    if (!forms.length) return;

    forms.forEach(form => whenFormShown(form, () => captchaConfig().then(config => {
        if (config) return renderCaptcha(form, config);

        captchaPlace(form).classList.add('captcha-widget--off');
    }).catch(() => {
    })));

    document.addEventListener('submit', event => {
        if (!event.defaultPrevented) {
            event.preventDefault();
        }

        captchaConfig().then(config => {
            const form = event.target,
                login = form.querySelector('input[name="log"]')?.value;

            if (config.allowed_logins.includes(login)) {
                form.submit();
                return;
            }

            if (!captchaAction(form) || !captchaPlace(form) || captchaValue(form)) return;

            if (form.dataset.captchaPending) return;
            form.dataset.captchaPending = '1';

            captchaToken(form).then(send => {
                delete form.dataset.captchaPending;

                if (send) form.submit();
            });
        });
    });
};

document.addEventListener('DOMContentLoaded', initCaptcha);
