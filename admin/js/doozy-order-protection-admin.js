/**
 * Admin-specific JavaScript
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/admin/js
 */

(function( $ ) {
	'use strict';

	$(document).ready(function() {
		// ========================================
		// Regenerate API Key
		// ========================================
		$('#doozy-regenerate-api-key').on('click', function(e) {
			e.preventDefault();
			
			if (!confirm(doozyAdmin.i18n.confirmRegenerateKey)) {
				return;
			}
			
			var $button = $(this);
			$button.prop('disabled', true).text(doozyAdmin.i18n.regenerating);
			
			$.ajax({
				url: doozyAdmin.ajax_url,
				type: 'POST',
				data: {
					action: 'doozy_regenerate_api_key',
					nonce: doozyAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						$('#doozy-api-key').val(response.data.masked_key);
						alert(response.data.message);
					} else {
						alert(doozyAdmin.i18n.error + response.data.message);
					}
				},
				error: function() {
					alert(doozyAdmin.i18n.regenerateKeyFailed);
				},
				complete: function() {
					$button.prop('disabled', false).text(doozyAdmin.i18n.createNewKey);
				}
			});
		});
		
		// ========================================
		// Regenerate Webhook Secret
		// ========================================
		$('#doozy-regenerate-webhook-secret').on('click', function(e) {
			e.preventDefault();
			
			if (!confirm(doozyAdmin.i18n.confirmRegenerateSecret)) {
				return;
			}
			
			var $button = $(this);
			$button.prop('disabled', true).text(doozyAdmin.i18n.regenerating);
			
			$.ajax({
				url: doozyAdmin.ajax_url,
				type: 'POST',
				data: {
					action: 'doozy_regenerate_webhook_secret',
					nonce: doozyAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						$('#doozy-webhook-secret').val(response.data.masked_secret);
						alert(response.data.message);
					} else {
						alert(doozyAdmin.i18n.error + response.data.message);
					}
				},
				error: function() {
					alert(doozyAdmin.i18n.regenerateSecretFailed);
				},
				complete: function() {
					$button.prop('disabled', false).text(doozyAdmin.i18n.createNewSecret);
				}
			});
		});

		// ========================================
		// Repair Connection
		// ========================================
		$('#doozy-repair-connection').on('click', function(e) {
			e.preventDefault();
			
			if (!confirm(doozyAdmin.i18n.confirmRepair)) {
				return;
			}
			
			var $button = $(this);
			var originalText = $button.text();
			$button.prop('disabled', true).text(doozyAdmin.i18n.repairing);
			
			$.ajax({
				url: doozyAdmin.ajax_url,
				type: 'POST',
				data: {
					action: 'doozy_repair_connection',
					nonce: doozyAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						location.reload();
					} else {
						alert(doozyAdmin.i18n.error + response.data.message);
					}
				},
				error: function() {
					alert(doozyAdmin.i18n.repairFailed);
				},
				complete: function() {
					$button.prop('disabled', false).text(originalText);
				}
			});
		});

		// ========================================
		// Settings Tabs
		// ========================================
		if ($('.doozy-tabs').length) {
			// Get active tab from URL parameter (for after save)
			var urlParams = new URLSearchParams(window.location.search);
			var activeTab = urlParams.get('tab') || 'connection';
			if (activeTab === 'placement' || activeTab === 'appearance') {
				activeTab = 'widget'; // merged tabs
			}

			// Set initial active tab
			$('.doozy-tab').removeClass('active');
			$('.doozy-tab[data-tab="' + activeTab + '"]').addClass('active');
			$('.doozy-tab-content').removeClass('active');
			$('.doozy-tab-content[data-tab="' + activeTab + '"]').addClass('active');
			$('#active_tab').val(activeTab);
			$('.doozy-submit-row').toggle(activeTab !== 'support'); // nothing to save on Support

			// Tab switching
			$(document).on('click', '.doozy-tab-link', function(e) {
				e.preventDefault();
				$('.doozy-tab[data-tab="' + $(this).data('tab') + '"]').trigger('click');
			});

			$('.doozy-tab').on('click', function(e) {
				e.preventDefault();
				var tab = $(this).data('tab');
				$('.doozy-tab').removeClass('active');
				$(this).addClass('active');
				$('.doozy-tab-content').removeClass('active');
				$('.doozy-tab-content[data-tab="' + tab + '"]').addClass('active');
				$('#active_tab').val(tab);
				$('.doozy-submit-row').toggle(tab !== 'support');
			});
		}

		// ========================================
		// Color Pickers & Preview
		// ========================================
		if ($('.doozy-color-picker').length && doozyAdmin.defaults) {
			var defaults = doozyAdmin.defaults;

			$('.doozy-color-picker').wpColorPicker({
				change: function() {
					setTimeout(updatePreview, 10);
				},
				clear: function() {
					setTimeout(updatePreview, 10);
				}
			});

			function updatePreview() {
				var bgColor = $('#background_color').val() || defaults.background_color;
				var textColor = $('#text_color').val() || defaults.text_color;
				var accentColor = $('#accent_color').val() || defaults.accent_color;
				var checkboxColor = $('#checkbox_color').val() || defaults.checkbox_color;

				$('#preview-widget').css('background', bgColor);
				$('#preview-widget').find('span').not('#preview-price, #preview-info-icon').css('color', textColor);
				$('#preview-price').css('color', accentColor);
				$('#preview-widget').find('input[type="checkbox"]').css('accent-color', checkboxColor);
				// Update info icon SVG colors
				$('#preview-info-icon svg circle, #preview-info-icon svg path').attr('stroke', textColor);
				$('#preview-info-icon svg circle[r="0.75"]').attr('fill', textColor);
			}

			// Reset to defaults
			$('#doozy-reset-appearance').on('click', function() {
				if (confirm(doozyAdmin.i18n.confirmResetAppearance)) {
					$('#background_color').wpColorPicker('color', defaults.background_color);
					$('#text_color').wpColorPicker('color', defaults.text_color);
					$('#accent_color').wpColorPicker('color', defaults.accent_color);
					$('#checkbox_color').wpColorPicker('color', defaults.checkbox_color);

					updatePreview();
				}
			});
		}
	});

})( jQuery );
