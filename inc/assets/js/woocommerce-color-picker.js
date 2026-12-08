/**
 * Product color picker.
 *
 * Keeps the visible swatches in sync with the value the add to cart form
 * submits and blocks submission until a color has been chosen.
 */
(function ($) {
	'use strict';

	$(function () {
		var $picker = $('.product-color-picker');
		var $hidden = $('#lupalashes-color-value');

		if (!$picker.length || !$hidden.length) {
			return;
		}

		var $form = $hidden.closest('form');
		var $error = $picker.find('.product-color-error');

		function selectedColor() {
			return $picker.find('.product-color-input:checked');
		}

		function paint() {
			$picker.find('.product-color-option').removeClass('is-selected');
			selectedColor().closest('.product-color-option').addClass('is-selected');
			$hidden.val(selectedColor().val() || '');
		}

		function clearError() {
			$picker.removeClass('has-error');
			$error.attr('hidden', true);
		}

		$picker.on('change', '.product-color-input', function () {
			clearError();
			paint();
		});

		$form.on('submit', function (event) {
			if (selectedColor().length) {
				paint();
				return;
			}

			event.preventDefault();
			$picker.addClass('has-error');
			$error.removeAttr('hidden');

			if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
				$picker[0].scrollIntoView();
			} else {
				$picker[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
		});

		paint();
	});
})(jQuery);
