(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var repeater = document.querySelector('.aspire-license-variables');
		if (!repeater) {
			return;
		}

		var rows = repeater.querySelector('.aspire-license-variables__rows');
		var addButton = repeater.querySelector('[data-action="add"]');
		if (!rows || !addButton) {
			return;
		}

		var nextIndex = Number.parseInt(repeater.getAttribute('data-next-index') || '0', 10);
		if (!Number.isInteger(nextIndex) || nextIndex < 0) {
			nextIndex = rows.querySelectorAll('[data-variable-row]').length;
		}

		function makeLabeledInput(labelText, inputName, inputId, maximumLength) {
			var label = document.createElement('label');
			var caption = document.createElement('span');
			var input = document.createElement('input');

			label.setAttribute('for', inputId);
			caption.textContent = labelText;
			input.type = 'text';
			input.className = 'regular-text';
			input.id = inputId;
			input.name = inputName;
			input.maxLength = maximumLength;
			label.appendChild(caption);
			label.appendChild(input);
			return label;
		}

		function updateAddButton() {
			addButton.disabled = rows.querySelectorAll('[data-variable-row]').length >= 50;
		}

		function addRow() {
			if (rows.querySelectorAll('[data-variable-row]').length >= 50) {
				updateAddButton();
				return;
			}

			var index = nextIndex;
			nextIndex += 1;

			var row = document.createElement('div');
			row.className = 'aspire-license-variables__row';
			row.setAttribute('data-variable-row', '');

			var baseId = repeater.id.replace(/-repeater$/, '');
			var labelId = baseId + '-variable-' + index + '-label';
			var valueId = baseId + '-variable-' + index + '-value';
			var labelName = 'aspire_content_meta[variables][' + index + '][label]';
			var valueName = 'aspire_content_meta[variables][' + index + '][value]';

			row.appendChild(makeLabeledInput(
				repeater.getAttribute('data-label-label') || 'Label',
				labelName,
				labelId,
				100
			));
			row.appendChild(makeLabeledInput(
				repeater.getAttribute('data-value-label') || 'Value',
				valueName,
				valueId,
				500
			));

			var removeButton = document.createElement('button');
			removeButton.type = 'button';
			removeButton.className = 'button-link-delete aspire-license-variables__remove';
			removeButton.setAttribute('data-action', 'remove');
			removeButton.textContent = repeater.getAttribute('data-remove-label') || 'Remove Variable';
			row.appendChild(removeButton);
			rows.appendChild(row);
			updateAddButton();
		}

		repeater.addEventListener('click', function (event) {
			var target = event.target;
			if (!(target instanceof Element)) {
				return;
			}

			var button = target.closest('[data-action]');
			if (!button || !repeater.contains(button)) {
				return;
			}
			event.preventDefault();

			if ('add' === button.getAttribute('data-action')) {
				addRow();
				return;
			}

			if ('remove' === button.getAttribute('data-action')) {
				var row = button.closest('[data-variable-row]');
				if (row && rows.contains(row)) {
					row.remove();
					updateAddButton();
				}
			}
		});

		updateAddButton();
	});
})();
