(function ($) {
	'use strict';

	$(function () {
		function bindMediaField(buttonSelector, removeSelector, urlSelector, previewSelector) {
			var $uploadButton = $(buttonSelector);
			var $removeButton = $(removeSelector);
			var $imageUrl = $(urlSelector);
			var $preview = $(previewSelector);
			var mediaFrame = null;

			if (!$uploadButton.length || !$removeButton.length || !$imageUrl.length || !$preview.length || !window.wp || !wp.media) {
				return;
			}

			function isSafeWebImageUrl(value) {
				try {
					var parsedUrl = new URL(value);
					return 'http:' === parsedUrl.protocol || 'https:' === parsedUrl.protocol;
				} catch (error) {
					return false;
				}
			}

			function updatePreview(value) {
				var safeValue = value && isSafeWebImageUrl(value) ? value : '';
				var fallbackUrl = $preview.attr('data-fallback-url');
				var previewUrl = safeValue || fallbackUrl || '';

				if (previewUrl) {
					$preview.attr('src', previewUrl).prop('hidden', false);
				} else {
					$preview.removeAttr('src').prop('hidden', true);
				}
				$removeButton.prop('disabled', !safeValue);
			}

			$uploadButton.on('click', function (event) {
				event.preventDefault();

				if (mediaFrame) {
					mediaFrame.open();
					return;
				}

				mediaFrame = wp.media({
					title: $uploadButton.attr('data-uploader-title'),
					button: {
						text: $uploadButton.attr('data-uploader-button')
					},
					library: {
						type: 'image'
					},
					multiple: false
				});

				mediaFrame.on('select', function () {
					var selection = mediaFrame.state().get('selection');
					var attachment = selection && selection.first() ? selection.first().toJSON() : null;

					if (!attachment || 'string' !== typeof attachment.url || !isSafeWebImageUrl(attachment.url)) {
						return;
					}

					$imageUrl.val(attachment.url).trigger('change');
					updatePreview(attachment.url);
				});

				mediaFrame.open();
			});

			$imageUrl.on('change', function () {
				updatePreview($(this).val());
			});

			$removeButton.on('click', function (event) {
				event.preventDefault();
				$imageUrl.val('').trigger('change');
				updatePreview('');
			});

			updatePreview($imageUrl.val());
		}

		bindMediaField(
			'#aspire-branch-image-upload',
			'#aspire-branch-image-remove',
			'#aspire_core_default_branch_image_url',
			'#aspire-branch-image-preview'
		);
		bindMediaField(
			'#aspire-popup-image-upload',
			'#aspire-popup-image-remove',
			'#aspire_core_popup_image_url',
			'#aspire-popup-image-preview'
		);
	});
})(jQuery);
