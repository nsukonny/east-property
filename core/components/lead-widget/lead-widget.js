import {reformatPhoneInput} from '../account/account.js';

const {__} = window.wp.i18n;

document.addEventListener('DOMContentLoaded', () => {
	'use strict';

	initLeadWidget();
});

/**
 * Request form of the pinned widget: validate, send, report.
 */
const initLeadWidget = () => {
	const form = document.querySelector('form[name="lead_form"]');
	if (!form) return;

	const phone = form.querySelector('[data-lead-phone]');
	const openedAt = form.querySelector('[data-lead-opened-at]');

	if (phone) phone.addEventListener('input', () => reformatPhoneInput(phone));

	document.addEventListener('click', (e) => {
		if (e.target.closest('[data-lead-launcher]') && openedAt) {
			openedAt.value = String(Math.floor(Date.now() / 1000));
		}
	});

	form.addEventListener('submit', (e) => {
		e.preventDefault();

		const name = form.querySelector('[name="lead_name"]');
		const digits = (phone?.value ?? '').replace(/\D+/g, '');

		if (!name.value.trim()) {
			window.showNotification(__('Please tell us your name.', 'east-property'), 'error');
			name.focus();

			return;
		}

		if (7 > digits.length) {
			window.showNotification(__('Please provide a valid phone number.', 'east-property'), 'error');
			phone?.focus();

			return;
		}

		const submit = form.querySelector('button[type="submit"]');
		const label = submit?.querySelector('span');
		const labelText = label?.textContent ?? '';

		if (submit) {
			submit.disabled = true;
			if (label) label.textContent = __('Sending…', 'east-property');
		}

		const formData = new FormData(form);
		formData.append('action', 'add_lead');
		formData.append('_ajax_nonce', ajax_object._ajax_nonce);
		formData.append('lead_page_url', location.href);

		fetch(ajax_object.ajax_url, {
			method: 'POST', body: formData, headers: {'Accept': 'application/json'}
		})
			.then(response => response.json())
			.then(response => {
				if (submit) {
					submit.disabled = false;
					if (label) label.textContent = labelText;
				}

				if (!response.success) {
					window.showNotification(response.data.message, 'error');

					return;
				}

				form.reset();
				document.querySelector('.lead-modal [data-modal-close]')?.click();
				window.showNotification(response.data.message, 'success');
				document.dispatchEvent(new Event('lead_form_success'));
			})
			.catch(() => {
				if (submit) {
					submit.disabled = false;
					if (label) label.textContent = labelText;
				}

				window.showNotification(__('Something went wrong. Please try again later.', 'east-property'), 'error');
			});
	});
};
