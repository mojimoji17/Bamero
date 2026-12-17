/**
 * Bamero Commerce UX: live coverage calculator.
 */
(function () {
	'use strict';

	function initCoverageCalculator() {
		var box = document.querySelector('.bamero-coverage-estimator');
		if (!box) {
			return;
		}

		var input = box.querySelector('#bamero-surface-area');
		var resultEl = box.querySelector('.bamero-coverage-result');
		if (!input || !resultEl) {
			return;
		}

		var coverage = parseFloat(box.getAttribute('data-coverage') || '0');
		var pkgSize = parseFloat(box.getAttribute('data-package') || '0');
		var unitLabel = box.getAttribute('data-unit') || '';

		if (!(coverage > 0 && pkgSize > 0 && unitLabel)) {
			return;
		}

		input.addEventListener('input', function () {
			var area = parseFloat(input.value);
			if (!input.value) {
				resultEl.textContent = '';
				return;
			}
			if (!isFinite(area) || area <= 0) {
				resultEl.textContent = 'لطفاً متراژ معتبر بزرگ‌تر از صفر وارد کنید.';
				return;
			}
			var requiredUnits = area / coverage;
			var packages = Math.max(1, Math.ceil(requiredUnits / pkgSize));
			if (!isFinite(requiredUnits) || !isFinite(packages) || packages > Number.MAX_SAFE_INTEGER) {
				resultEl.textContent = 'این متراژ با داده‌های ثبت‌شده قابل محاسبه نیست.';
				return;
			}
			var formatter = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
			resultEl.textContent =
				'مقدار تقریبی موردنیاز: ' +
				formatter.format(requiredUnits) +
				' ' +
				unitLabel +
				' (' +
				formatter.format(packages) +
				' بسته)';
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initCoverageCalculator);
	} else {
		initCoverageCalculator();
	}
})();
