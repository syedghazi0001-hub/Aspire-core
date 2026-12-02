(function ($) {
	'use strict';

	$(function () {
		var $uploadButton = $('#aspire-branch-image-upload');
		var $removeButton = $('#aspire-branch-image-remove');
		var $imageUrl = $('#aspire_core_default_branch_image_url');
		var $preview = $('#aspire-branch-image-preview');
		var mediaFrame = null;

		if (!$uploadButton.length || !$imageUrl.length || !$preview.length || !window.wp || !wp.media) {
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
			var fallbackUrl = $preview.attr('data-fallback-url');
			var previewUrl = value && isSafeWebImageUrl(value) ? value : fallbackUrl;

			if (previewUrl) {
				$preview.attr('src', previewUrl);
			}

			$removeButton.prop('disabled', !value);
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
	});
})(jQuery);
