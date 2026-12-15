/* The currency converter. The reference rates come with the page in a JSON
   block, so a change of the amount or of a currency needs no request. With no
   JavaScript the desk prints the first answer. No library. */
(function () {
	'use strict';

	var forms = document.querySelectorAll('form.change-convert');

	function decimals(value) {
		if (!value) {
			return 2;
		}

		if (value < 1) {
			return 6;
		}

		if (value < 1000) {
			return 2;
		}

		return 2;
	}

	function format(value) {
		var lang = (document.documentElement.getAttribute('lang') || 'en').replace('_', '-');

		try {
			return value.toLocaleString(lang, {
				minimumFractionDigits: decimals(value),
				maximumFractionDigits: decimals(value)
			});
		} catch (error) {
			return value.toFixed(decimals(value));
		}
	}

	Array.prototype.forEach.call(forms, function (form) {
		var node = form.querySelector('.change-convert__rates');
		var amount = form.querySelector('.change-convert__amount');
		var from = form.querySelector('.change-convert__from');
		var to = form.querySelector('.change-convert__to');
		var out = form.querySelector('.change-convert__value');
		var code = form.querySelector('.change-convert__code');
		var rates = {};

		if (!node || !amount || !from || !to || !out) {
			return;
		}

		try {
			rates = JSON.parse(node.textContent || '{}');
		} catch (error) {
			return;
		}

		function calc() {
			var value = parseFloat(String(amount.value).replace(',', '.')) || 0;
			var one = rates[from.value];
			var two = rates[to.value];

			if (code) {
				code.textContent = to.value;
			}

			if (!one || !two) {
				out.textContent = '—';
				return;
			}

			out.textContent = format(value * two / one);
		}

		form.addEventListener('input', calc);
		form.addEventListener('change', calc);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			calc();
		});
	});
})();

/* The copy button of the Markets screen. It copies the shortcode, so the code
   goes into any page or story of the site. */
(function () {
	'use strict';

	var buttons = document.querySelectorAll('[data-change-market-copy]');

	function flash(button) {
		var words = button.getAttribute('data-copied') || 'Copied';
		var old = button.textContent;

		button.textContent = words;
		window.setTimeout(function () {
			button.textContent = old;
		}, 1600);
	}

	Array.prototype.forEach.call(buttons, function (button) {
		var field = document.getElementById(button.getAttribute('data-change-market-copy'));

		if (!field) {
			return;
		}

		button.addEventListener('click', function () {
			var text = field.value || field.textContent || '';

			field.focus();

			if (field.select) {
				field.select();
			}

			if (window.navigator.clipboard && window.navigator.clipboard.writeText) {
				window.navigator.clipboard.writeText(text).then(function () {
					flash(button);
				}, function () {
					try {
						document.execCommand('copy');
						flash(button);
					} catch (error) {}
				});
				return;
			}

			try {
				document.execCommand('copy');
				flash(button);
			} catch (error) {}
		});
	});
})();
