/**
 * Cover picker for the gallery field: the first picture is the cover,
 * and one click moves any other picture into that place
 */
(function () {
	const labels = window.galleryCover || {cover: 'Cover', makeCover: 'Make cover'};

	/**
	 * Build the control that promotes a picture to the first place
	 */
	function createButton() {
		const button = document.createElement('button');
		const icon = document.createElement('span');

		icon.setAttribute('aria-hidden', 'true');

		button.type = 'button';
		button.className = 'ep-cover-button';
		button.append(icon);

		return button;
	}

	/**
	 * Build the badge that marks the current cover
	 */
	function createBadge() {
		const badge = document.createElement('span');

		badge.className = 'ep-cover-badge';
		badge.textContent = labels.cover;

		return badge;
	}

	/**
	 * Keep the badge and the buttons in step with the current order
	 */
	function render(list) {
		list.querySelectorAll(':scope > .acf-gallery-attachment').forEach(function (item, index) {
			const isCover = 0 === index;
			let button = item.querySelector('.ep-cover-button');

			if (!button) {
				button = createButton();
				(item.querySelector('.actions') || item).prepend(button);
			}

			if (!item.querySelector('.ep-cover-badge')) {
				(item.querySelector('.margin') || item).append(createBadge());
			}

			button.title = isCover ? labels.cover : labels.makeCover;
			button.setAttribute('aria-label', button.title);
			button.setAttribute('aria-pressed', isCover ? 'true' : 'false');
			button.firstElementChild.className = isCover
				? 'dashicons dashicons-star-filled'
				: 'dashicons dashicons-star-empty';
			item.classList.toggle('ep-is-cover', isCover);
		});
	}

	/**
	 * Move the picked image to the front, which is what makes it the cover
	 */
	function onClick(list, event) {
		const button = event.target.closest('.ep-cover-button');

		if (!button) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		const item = button.closest('.acf-gallery-attachment');

		if (item && item !== list.querySelector(':scope > .acf-gallery-attachment')) {
			list.prepend(item);
			render(list);
		}
	}

	/**
	 * Attach the picker to one gallery field
	 */
	function init(list) {
		list.addEventListener('click', onClick.bind(null, list));

		new MutationObserver(function () {
			render(list);
		}).observe(list, {childList: true});

		render(list);
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('.acf-gallery-attachments').forEach(init);
	});
}());
