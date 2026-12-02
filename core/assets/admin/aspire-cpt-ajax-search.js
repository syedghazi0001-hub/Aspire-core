(function () {
	'use strict';

	const config = window.AspireCptAjaxSearch;
	if (!config || !config.ajaxUrl || !config.action) return;

	const panel = document.getElementById('aspire-admin-ajax-search');
	const input = document.getElementById('aspire-admin-ajax-search-input');
	const status = document.getElementById('aspire-admin-ajax-search-status');
	const results = document.getElementById('aspire-admin-ajax-search-results');
	const pagination = document.getElementById('aspire-admin-ajax-search-pagination');
	if (!panel || !input || !status || !results || !pagination) return;

	const nativeForm = document.getElementById('posts-filter');
	if (nativeForm && nativeForm.parentNode) nativeForm.parentNode.insertBefore(panel, nativeForm);

	let timer = null;
	let sequence = 0;
	let controller = null;
	let currentPage = 1;
	let currentSearch = '';

	function showStatus(message, busy) {
		status.textContent = String(message || '');
		status.setAttribute('aria-busy', busy ? 'true' : 'false');
	}

	async function runSearch(page) {
		const term = input.value.trim();
		currentSearch = term;
		if (!term) {
			sequence += 1;
			if (controller) controller.abort();
			document.body.classList.remove('aspire-admin-ajax-search-active');
			results.innerHTML = '';
			pagination.innerHTML = '';
			currentPage = 1;
			showStatus(config.strings?.enterSearch || 'Enter a search term to search Aspire content.', false);
			return;
		}

		document.body.classList.add('aspire-admin-ajax-search-active');
		const requestSequence = ++sequence;
		if (controller) controller.abort();
		controller = new AbortController();
		showStatus(config.strings?.loading || 'Searching…', true);
		const body = new URLSearchParams();
		body.set('action', config.action);
		body.set('nonce', config.nonce || '');
		body.set('post_type', config.postType || panel.getAttribute('data-post-type') || '');
		body.set('search', term);
		body.set('page', String(page || 1));
		try {
			const response = await fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
				body: body.toString(),
				signal: controller.signal
			});
			const payload = await response.json();
			if (!response.ok || !payload || payload.success !== true) {
				throw new Error(payload && payload.data && payload.data.message ? payload.data.message : (config.strings?.requestFailed || 'Search failed.'));
			}
			if (requestSequence !== sequence) return;
			const data = payload.data || {};
			results.innerHTML = typeof data.html === 'string' ? data.html : '';
			pagination.innerHTML = typeof data.pagination === 'string' ? data.pagination : '';
			currentPage = Number(data.page) > 0 ? Number(data.page) : 1;
			showStatus(typeof data.message === 'string' ? data.message : (config.strings?.empty || 'No matches found.'), false);
		} catch (error) {
			if (error && error.name === 'AbortError') return;
			if (requestSequence === sequence) {
				results.innerHTML = '';
				pagination.innerHTML = '';
				showStatus(error.message || config.strings?.requestFailed || 'Search failed.', false);
			}
		}
	}

	input.addEventListener('input', function () {
		if (timer) window.clearTimeout(timer);
		if (!input.value.trim()) {
			runSearch(1);
			return;
		}
		timer = window.setTimeout(function () { runSearch(1); }, 350);
	});

	pagination.addEventListener('click', function (event) {
		const button = event.target.closest('button[data-page]');
		if (!button || button.disabled) return;
		event.preventDefault();
		const page = Number(button.getAttribute('data-page')) || currentPage;
		runSearch(page);
	});

	showStatus(config.strings?.enterSearch || 'Enter a search term to find matching Aspire content.', false);
})();
