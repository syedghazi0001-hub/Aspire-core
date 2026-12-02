(function () {
	'use strict';

	const config = window.AspireRateListAjax;
	if (!config || !config.ajaxUrl || !config.actions) return;

	const byId = (id) => document.getElementById(id);
	const category = byId('aspire-rate-list-category');
	const search = byId('aspire-rate-list-product-search');
	const tbody = byId('aspire-rate-list-table-body');
	const table = byId('aspire-rate-list-table');
	const count = byId('aspire-rate-list-count');
	const pagination = byId('aspire-rate-list-pagination');
	const feedback = byId('aspire-rate-list-feedback');
	const percentInput = byId('aspire-rate-list-percentage');
	const directionInput = byId('aspire-rate-list-direction');
	const uploadNotice = byId('aspire-rate-list-import-notice');
	const statusBox = byId('aspire-csv-batch-status');
	const fileInput = byId(config.fileField || 'aspire_rate_list_csv');
	const importButton = byId('aspire-rate-list-import');
	const dryRunInput = byId('aspire-rate-list-dry-run');
	if (!category || !search || !tbody || !table) return;

	let currentPage = 1;
	let filterTimer = null;
	let filterSequence = 0;
	let filterController = null;
	let statusTimer = null;
	let mutationBusy = false;

	function setNotice(element, type, message) {
		if (!element) return;
		element.hidden = false;
		element.classList.remove('notice-success', 'notice-warning', 'notice-error', 'notice-info');
		element.classList.add('notice', 'inline', 'notice-' + type);
		element.textContent = String(message || '');
	}

	function setBusy(busy) {
		mutationBusy = busy;
		[
			byId('aspire-rate-list-save'),
			byId('aspire-rate-list-apply-filtered'),
			byId('aspire-rate-list-apply-all'),
			importButton
		].forEach((button) => {
			if (button) button.disabled = busy;
		});
		if (table) table.setAttribute('aria-busy', busy ? 'true' : 'false');
	}

	async function post(action, fields, signal) {
		const body = new URLSearchParams();
		body.set('action', action);
		body.set('nonce', config.nonce || '');
		Object.keys(fields || {}).forEach((key) => {
			const value = fields[key];
			if (value !== undefined && value !== null) body.set(key, String(value));
		});
		const response = await fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
			body: body.toString(),
			signal: signal
		});
		let payload;
		try {
			payload = await response.json();
		} catch (error) {
			throw new Error(config.strings?.requestFailed || 'The request could not be completed.');
		}
		if (!response.ok || !payload || payload.success !== true) {
			const message = payload && payload.data && payload.data.message;
			throw new Error(message || config.strings?.requestFailed || 'The request could not be completed.');
		}
		return payload.data || {};
	}

	function filtersForRequest(page) {
		return {
			aspire_rate_list_category: category.value || '0',
			aspire_rate_list_search: search.value || '',
			paged: String(page || currentPage || 1)
		};
	}

	async function refreshTable(page, quiet) {
		const requestedPage = Number(page) > 0 ? Number(page) : 1;
		const sequence = ++filterSequence;
		if (filterController) filterController.abort();
		filterController = new AbortController();
		if (!quiet && count) count.textContent = config.strings?.loading || 'Loading matching products…';
		table.setAttribute('aria-busy', 'true');
		try {
			const result = await post(config.actions.filter, filtersForRequest(requestedPage), filterController.signal);
			if (sequence !== filterSequence) return;
			tbody.innerHTML = typeof result.rows === 'string' ? result.rows : '';
			if (pagination) pagination.innerHTML = typeof result.pagination === 'string' ? result.pagination : '';
			if (count) count.textContent = typeof result.count === 'string' ? result.count : '';
			currentPage = Number(result.page) > 0 ? Number(result.page) : 1;
		} catch (error) {
			if (error && error.name === 'AbortError') return;
			if (sequence === filterSequence) setNotice(feedback, 'error', error.message || config.strings?.requestFailed);
		} finally {
			if (sequence === filterSequence) table.setAttribute('aria-busy', mutationBusy ? 'true' : 'false');
		}
	}

	function currentRows() {
		return Array.from(tbody.querySelectorAll('tr[data-product-id]'));
	}

	function currentSkuSet() {
		return currentRows().map((row) => ({
			id: row.getAttribute('data-product-id') || '',
			sku: row.getAttribute('data-sku') || ''
		}));
	}

	function priceEdits() {
		return currentRows().map((row) => {
			const regular = row.querySelector('[data-price-field="regular_price"]');
			const sale = row.querySelector('[data-price-field="sale_price"]');
			return {
				id: row.getAttribute('data-product-id') || '',
				regular_price: regular ? regular.value : '',
				sale_price: sale ? sale.value : ''
			};
		});
	}

	function percentageFields() {
		const percentage = percentInput ? percentInput.value.trim() : '';
		const number = Number(percentage);
		if (!percentage || !Number.isFinite(number) || number <= 0 || number > 100) {
			throw new Error(config.strings?.percentageRequired || 'Enter a percentage greater than 0 and no more than 100.');
		}
		return { percentage, direction: directionInput ? directionInput.value : 'increase' };
	}

	async function saveCurrentPage() {
		if (mutationBusy) return;
		const products = priceEdits();
		if (!products.length) {
			setNotice(feedback, 'info', config.strings?.noProducts || 'No products are displayed in the current table.');
			return;
		}
		setBusy(true);
		try {
			const result = await post(config.actions.save, {
				...filtersForRequest(currentPage),
				products: JSON.stringify(products)
			});
			await refreshTable(currentPage, true);
			setNotice(feedback, Number(result.failed) > 0 ? 'warning' : 'success', result.message || config.strings?.saveComplete);
		} catch (error) {
			setNotice(feedback, 'error', error.message || config.strings?.requestFailed);
		} finally {
			setBusy(false);
		}
	}

	async function applyFiltered() {
		if (mutationBusy) return;
		let price;
		try {
			price = percentageFields();
		} catch (error) {
			setNotice(feedback, 'error', error.message);
			return;
		}
		const products = currentSkuSet();
		if (!products.length) {
			setNotice(feedback, 'info', config.strings?.noProducts || 'No products are displayed in the current table.');
			return;
		}
		setBusy(true);
		try {
			const result = await post(config.actions.bulk, {
				scope: 'filtered',
				...price,
				...filtersForRequest(currentPage),
				products: JSON.stringify(products)
			});
			await refreshTable(currentPage, true);
			setNotice(feedback, Number(result.failed) > 0 ? 'warning' : 'success', result.message || 'Percentage update completed.');
		} catch (error) {
			setNotice(feedback, 'error', error.message || config.strings?.requestFailed);
		} finally {
			setBusy(false);
		}
	}

	async function applyAll() {
		if (mutationBusy) return;
		let price;
		try {
			price = percentageFields();
		} catch (error) {
			setNotice(feedback, 'error', error.message);
			return;
		}
		if (!window.confirm(config.strings?.confirmAll || 'Apply this percentage to every simple product?')) return;
		setBusy(true);
		let page = 1;
		let maxPages = 1;
		let updated = 0;
		let failed = 0;
		let matched = 0;
		let completedPages = 0;
		try {
			for (;;) {
				const result = await post(config.actions.bulk, {
					scope: 'all',
					...price,
					batch_page: String(page)
				});
				updated += Number(result.updated) || 0;
				failed += Number(result.failed) || 0;
				matched += Number(result.matched) || 0;
				maxPages = Number(result.max_pages) > 0 ? Number(result.max_pages) : 1;
				completedPages = page;
				if (count) count.textContent = 'Applying percentage to all simple products: batch ' + page + ' of ' + maxPages + '…';
				if (result.done || page >= maxPages) break;
				page += 1;
			}
			await refreshTable(currentPage, true);
			const message = 'Updated ' + updated + ' of ' + matched + ' simple products; ' + failed + ' could not be updated.';
			setNotice(feedback, failed > 0 ? 'warning' : 'success', message);
		} catch (error) {
			const stopped = completedPages > 0
				? ' The operation stopped after batch ' + completedPages + ' of ' + maxPages + '; ' + updated + ' price(s) were reported saved. Inspect prices before retrying to avoid applying the percentage twice.'
				: '';
			setNotice(feedback, completedPages > 0 ? 'warning' : 'error', (error.message || config.strings?.requestFailed) + stopped);
		} finally {
			setBusy(false);
		}
	}

	async function importCsv() {
		if (mutationBusy) return;
		const file = fileInput && fileInput.files ? fileInput.files[0] : null;
		if (!file) {
			setNotice(uploadNotice, 'error', config.strings?.uploadRequired || 'Choose a CSV file before importing.');
			return;
		}
		if (file.size > 10 * 1024 * 1024) {
			setNotice(uploadNotice, 'error', 'The CSV file exceeds the 10 MiB upload limit.');
			return;
		}
		setBusy(true);
		setNotice(uploadNotice, 'info', 'Uploading and checking the CSV…');
		try {
			const form = new FormData();
			form.append('action', config.actions.import);
			form.append('nonce', config.nonce || '');
			form.append(config.fileField || 'aspire_rate_list_csv', file);
			form.append('aspire_csv_dry_run', dryRunInput && dryRunInput.checked ? '1' : '0');
			const response = await fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: form
			});
			const payload = await response.json();
			if (!response.ok || !payload || payload.success !== true) {
				throw new Error(payload && payload.data && payload.data.message ? payload.data.message : (config.strings?.requestFailed || 'The upload could not be completed.'));
			}
			const result = payload.data || {};
			setNotice(uploadNotice, result.dry_run ? 'info' : 'success', result.message || (result.dry_run ? config.strings?.dryRunQueued : config.strings?.importQueued));
			if (statusBox && typeof result.status_html === 'string') statusBox.innerHTML = result.status_html;
			if (result.active) scheduleStatusPoll(1000);
			if (fileInput) fileInput.value = '';
		} catch (error) {
			setNotice(uploadNotice, 'error', error.message || config.strings?.requestFailed);
		} finally {
			setBusy(false);
		}
	}

	async function refreshStatus() {
		if (!statusBox) return;
		try {
			const result = await post(config.actions.status, {});
			if (typeof result.html === 'string') statusBox.innerHTML = result.html;
			if (result.active) scheduleStatusPoll(5000);
		} catch (error) {
			// Batch processing continues on the server; a temporary status failure is non-fatal.
		}
	}

	function scheduleStatusPoll(delay) {
		if (statusTimer) window.clearTimeout(statusTimer);
		statusTimer = window.setTimeout(refreshStatus, delay);
	}

	search.addEventListener('input', function () {
		if (filterTimer) window.clearTimeout(filterTimer);
		filterTimer = window.setTimeout(function () { refreshTable(1, false); }, 500);
	});
	category.addEventListener('change', function () { refreshTable(1, false); });
	if (pagination) {
		pagination.addEventListener('click', function (event) {
			const link = event.target.closest('a');
			if (!link) return;
			event.preventDefault();
			try {
				const url = new URL(link.href, window.location.href);
				const page = Number(url.searchParams.get('paged')) || 1;
				refreshTable(page, false);
			} catch (error) {
				refreshTable(1, false);
			}
		});
	}
	const saveButton = byId('aspire-rate-list-save');
	const filteredButton = byId('aspire-rate-list-apply-filtered');
	const allButton = byId('aspire-rate-list-apply-all');
	if (saveButton) saveButton.addEventListener('click', saveCurrentPage);
	if (filteredButton) filteredButton.addEventListener('click', applyFiltered);
	if (allButton) allButton.addEventListener('click', applyAll);
	if (importButton) importButton.addEventListener('click', importCsv);

	refreshStatus();
})();
