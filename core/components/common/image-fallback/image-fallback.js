/**
 * Swap an uploaded picture that failed to load for the placeholder, once.
 */
const useImageFallback = image => {
	const fallback = window.ajax_object?.noImage;
	const source = image.getAttribute('src') || '';

	if (!fallback || image.dataset.fallback || !source.includes('/uploads/')) return;

	image.dataset.fallback = '1';
	image.removeAttribute('srcset');
	image.removeAttribute('sizes');
	image.closest('picture')?.querySelectorAll('source').forEach(item => item.remove());
	image.src = fallback;
};

document.addEventListener('error', event => {
	if (event.target instanceof HTMLImageElement) useImageFallback(event.target);
}, true);

document.addEventListener('DOMContentLoaded', () => {
	[...document.images]
		.filter(image => image.complete && 0 === image.naturalWidth)
		.forEach(useImageFallback);
});
