(function () {
	'use strict';

	function initializeFastingHoursToggle() {
		var fasting = document.getElementById('_aspire_fasting_required');
		var hours = document.querySelector('.aspire-fasting-hours-field');

		if (!fasting || !hours) {
			return;
		}

		function toggleFastingHours() {
			hours.style.display = fasting.checked ? '' : 'none';
		}

		fasting.addEventListener('change', toggleFastingHours);
		toggleFastingHours();
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', initializeFastingHoursToggle);
	} else {
		initializeFastingHoursToggle();
	}
})();
