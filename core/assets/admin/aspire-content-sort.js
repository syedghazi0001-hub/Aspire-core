(function () {
	'use strict';

	const config = window.AspireContentSortConfig;
	const list = document.getElementById('aspire-content-sort-list');
	const button = document.getElementById('aspire-content-sort-save');
	const status = document.getElementById('aspire-content-sort-status');
	if (!config || !list || !button || !status) return;

	let dirty = false;
	let draggedItem = null;
	let dragStartOrder = [];
	button.disabled = true;

	function orderedItems() {
		return Array.from(list.querySelectorAll('.aspire-content-sort-item[data-post-id]'));
	}

	function orderedIds() {
		return orderedItems().map((item) => item.getAttribute('data-post-id') || '');
	}

	function markChanged() {
		dirty = true;
		button.disabled = false;
		status.textContent = (config.i18n && config.i18n.changed) || 'Order changed. Save to apply it.';
	}

	list.addEventListener('dragstart', function (event) {
		const handle = event.target.closest('.aspire-content-sort-handle');
		if (!handle) {
			event.preventDefault();
			return;
		}
		draggedItem = handle.closest('.aspire-content-sort-item');
		if (!draggedItem) {
			event.preventDefault();
			return;
		}
		dragStartOrder = orderedIds();
		draggedItem.classList.add('aspire-content-sort-dragging');
		if (event.dataTransfer) {
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', draggedItem.getAttribute('data-post-id') || '');
		}
	});

	list.addEventListener('dragover', function (event) {
		if (!draggedItem) return;
		const target = event.target.closest('.aspire-content-sort-item');
		if (!target || target === draggedItem) return;
		event.preventDefault();
		const bounds = target.getBoundingClientRect();
		const insertAfter = event.clientY > bounds.top + (bounds.height / 2);
		if (insertAfter) target.after(draggedItem);
		else target.before(draggedItem);
	});

	list.addEventListener('drop', function (event) {
		if (draggedItem) event.preventDefault();
	});

	list.addEventListener('dragend', function () {
		if (!draggedItem) return;
		draggedItem.classList.remove('aspire-content-sort-dragging');
		draggedItem = null;
		if (JSON.stringify(dragStartOrder) !== JSON.stringify(orderedIds())) markChanged();
	});

	list.addEventListener('keydown', function (event) {
		const handle = event.target.closest('.aspire-content-sort-handle');
		if (!handle || (event.key !== 'ArrowUp' && event.key !== 'ArrowDown')) return;
		const item = handle.closest('.aspire-content-sort-item');
		if (!item) return;
		event.preventDefault();
		if (event.key === 'ArrowUp' && item.previousElementSibling) {
			item.parentNode.insertBefore(item, item.previousElementSibling);
			markChanged();
		} else if (event.key === 'ArrowDown' && item.nextElementSibling) {
			item.parentNode.insertBefore(item.nextElementSibling, item);
			markChanged();
		}
	});

	button.addEventListener('click', async function () {
		if (!dirty) return;
		const payload = new URLSearchParams();
		payload.append('action', config.action);
		payload.append('nonce', config.nonce || '');
		payload.append('post_type', list.getAttribute('data-post-type') || '');
		orderedItems().forEach((item) => payload.append('post_ids[]', item.getAttribute('data-post-id') || ''));

		button.disabled = true;
		status.textContent = (config.i18n && config.i18n.saving) || 'Saving order…';
		try {
			const response = await fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
				body: payload.toString()
			});
			const data = await response.json();
			if (!response.ok || !data || data.success !== true) {
				throw new Error(data && data.data && data.data.message ? data.data.message : (config.i18n && config.i18n.failed) || 'Save failed.');
			}
			dirty = false;
			status.textContent = data.data.message || (config.i18n && config.i18n.saved) || 'Order saved.';
		} catch (error) {
			dirty = true;
			button.disabled = false;
			status.textContent = error && error.message ? error.message : (config.i18n && config.i18n.failed) || 'Order could not be saved.';
		}
	});
})();
