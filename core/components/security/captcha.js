const CAPTCHA_ACTIONS = {
	core_account_login: 'login',
	core_account_register: 'register',
};

const SMARTCAPTCHA_LANGUAGES = ['ru', 'en', 'be', 'kk', 'tt', 'uk', 'uz', 'tr'];

let captchaLoader = null;

const captchaConfig = () => {
	const config = window.ajax_object?.captcha;

	return config?.provider && config.sitekey ? config : null;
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

const captchaAction = form => form.dataset.captcha || CAPTCHA_ACTIONS[form.querySelector('input[name="action"]')?.value];

const captchaValue = form => form.querySelector('input[name="cf-turnstile-response"], input[name="smart-token"]')?.value || '';

const captchaAnswered = form => form.dispatchEvent(new CustomEvent('captcha:answered'));

/**
 * Render the widget into the place the form reserves for it, once.
 */
const renderCaptcha = (form, config) => {
	if (form.captchaWidget) return form.captchaWidget;

	form.captchaWidget = loadCaptcha(config.provider).then(api => {
		const container = form.querySelector('[data-captcha-widget]');
		const language = window.ajax_object?.language || '';

		if (!container) throw new Error('No captcha placeholder');

		if ('smartcaptcha' === config.provider) {
			const id = api.render(container, {
				sitekey: config.sitekey,
				invisible: true,
				test: Boolean(config.visible),
				hl: SMARTCAPTCHA_LANGUAGES.includes(language) ? language : 'en',
				callback: () => captchaAnswered(form),
			});

			api.subscribe(id, 'network-error', () => captchaAnswered(form));

			return {execute: () => api.execute(id), reset: () => api.reset(id)};
		}

		const id = api.render(container, {
			sitekey: config.sitekey,
			action: captchaAction(form),
			theme: 'light',
			language: language || 'auto',
			callback: () => captchaAnswered(form),
			'error-callback': () => captchaAnswered(form),
		});

		return {execute: () => {}, reset: () => api.reset(id)};
	});

	form.captchaWidget.catch(() => {
		captchaLoader = null;
		form.captchaWidget = null;
	});

	return form.captchaWidget;
};

/**
 * Wait until the form carries a captcha answer; resolves at once when no captcha is configured.
 */
export const captchaToken = form => new Promise(resolve => {
	const config = captchaConfig();

	if (!config || !captchaAction(form) || captchaValue(form)) {
		resolve();
		return;
	}

	form.addEventListener('captcha:answered', () => resolve(), {once: true});
	renderCaptcha(form, config).then(widget => widget.execute()).catch(() => captchaAnswered(form));
});

/**
 * Drop the spent token so the next attempt gets a fresh one.
 */
export const captchaReset = form => {
	form.captchaWidget?.then(widget => widget.reset()).catch(() => {});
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
	const config = captchaConfig();
	if (!config) return;

	document.querySelectorAll('form').forEach(form => {
		if (!captchaAction(form) || !form.querySelector('[data-captcha-widget]')) return;

		whenFormShown(form, () => renderCaptcha(form, config).catch(() => {}));
	});

	document.addEventListener('submit', event => {
		const form = event.target;

		if (!captchaAction(form) || event.defaultPrevented || captchaValue(form)) return;

		event.preventDefault();

		if (form.dataset.captchaPending) return;
		form.dataset.captchaPending = '1';

		captchaToken(form).then(() => {
			delete form.dataset.captchaPending;
			form.submit();
		});
	});
};

document.addEventListener('DOMContentLoaded', initCaptcha);
