/**
 * Public-facing JavaScript
 *
 * Handles protection checkbox interactions for both block and classic themes.
 *
 * @package    Doozy_Order_Protection
 * @subpackage Doozy_Order_Protection/public/js
 */

(function( $ ) {
	'use strict';

	/**
	 * Check if we're using block-based checkout/cart
	 */
	function isBlockTheme() {
		return $( '.wp-block-woocommerce-checkout, .wc-block-checkout, .wp-block-woocommerce-cart, .wc-block-cart' ).length > 0;
	}

	/**
	 * Check if we're on the cart page
	 */
	function isCartPage() {
		return $( '.wp-block-woocommerce-cart, .wc-block-cart, .woocommerce-cart' ).length > 0;
	}

	/**
	 * Check if we're on the checkout page
	 */
	function isCheckoutPage() {
		return $( '.wp-block-woocommerce-checkout, .wc-block-checkout, .woocommerce-checkout' ).length > 0;
	}

	/**
	 * Format currency using WooCommerce settings
	 */
	function formatPrice( amount ) {
		var c = doozyProtection.currency;
		var parts = parseFloat( amount ).toFixed( c.decimals ).split( '.' );
		parts[0] = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousandSeparator );
		var number = parts.join( c.decimalSeparator );
		return c.format.replace( '%1$s', c.symbol ).replace( '%2$s', number );
	}

	/**
	 * Update the displayed protection price in the widget
	 */
	function updateProtectionPrice( newPrice ) {
		var $priceElement = $( '.doozy-protection-price' );
		if ( $priceElement.length && newPrice !== undefined ) {
			$priceElement.text( '(+' + formatPrice( newPrice ) + ')' );
			$priceElement.attr( 'data-fee-amount', newPrice );
		}
	}

	/**
	 * Update widget to show unavailable state
	 */
	function setWidgetUnavailable() {
		var $wrapper = $( '.doozy-order-protection-wrapper' );
		var $checkbox = $( '#doozy_order_protection' );
		var $priceElement = $( '.doozy-protection-price' );
		
		if ( $wrapper.length ) {
			// Add unavailable class and styling
			$wrapper.addClass( 'doozy-protection-unavailable' );
			$wrapper.css({
				'background': '#f5f5f5',
				'border-color': '#e0e0e0',
				'opacity': '0.7'
			});
			$wrapper.attr( 'data-protection-available', 'false' );
			
			// Disable and uncheck the checkbox
			$checkbox.prop( 'disabled', true ).prop( 'checked', false ).val( '0' ).css( 'cursor', 'not-allowed' );
			
			// Hide price element
			if ( $priceElement.length ) {
				$priceElement.hide();
			}
			
			// Update description - show both messages
			var $description = $wrapper.find( '.doozy-protection-description, span[style*="font-size: 13px"]:first' );
			if ( $description.length ) {
				$description.first().text( doozyProtection.i18n.protectionDescription ).css( 'color', '#666' );
			}
			
			// Add or update unavailable message in red
			var $unavailableMsg = $wrapper.find( '.doozy-protection-unavailable-message' );
			if ( ! $unavailableMsg.length ) {
				$description.first().after( '<span class="doozy-protection-unavailable-message" style="font-size: 13px; color: #dc3545; display: block; margin-top: 4px; line-height: 1.4;">' + doozyProtection.i18n.protectionUnavailable + '</span>' );
			} else {
				$unavailableMsg.show();
			}
			
			// Also update the session to reflect protection is disabled
			// This ensures the fee is removed from cart calculations
			$.ajax({
				type: 'POST',
				url: doozyProtection.ajax_url,
				data: {
					action: 'doozy_update_protection',
					protection_enabled: '0',
					nonce: doozyProtection.nonce
				}
			});
		}
	}

	/**
	 * Update widget to show available state
	 */
	function setWidgetAvailable( cost ) {
		var $wrapper = $( '.doozy-order-protection-wrapper' );
		var $checkbox = $( '#doozy_order_protection' );
		var $priceElement = $( '.doozy-protection-price' );
		var wasUnavailable = $wrapper.hasClass( 'doozy-protection-unavailable' );
		
		if ( $wrapper.length && ! wasUnavailable ) {
			// Widget was already available, just update price
			updateProtectionPrice( cost );
			return;
		}
		
		if ( $wrapper.length ) {
			// Remove unavailable class and restore styling
			$wrapper.removeClass( 'doozy-protection-unavailable' );
			$wrapper.css({
				'background': '#f8f9fa',
				'border-color': '#e2e4e7',
				'opacity': '1'
			});
			$wrapper.attr( 'data-protection-available', 'true' );
			
			// Re-enable the checkbox and check it (since it was previously unavailable)
			$checkbox.prop( 'disabled', false ).prop( 'checked', true ).val( '1' ).css( 'cursor', 'pointer' );
			
			// Show and update price
			if ( $priceElement.length ) {
				$priceElement.show();
				updateProtectionPrice( cost );
			} else {
				// Create price element if it doesn't exist
				var $nameSpan = $wrapper.find( 'span[style*="font-weight: 500"]' );
				if ( $nameSpan.length && ! $nameSpan.find( '.doozy-protection-price' ).length ) {
					$nameSpan.append( ' <span class="doozy-protection-price" style="color: #2e7d32; font-weight: 600;" data-fee-amount="' + cost + '">(+' + formatPrice( cost ) + ')</span>' );
				}
			}
			
			// Hide unavailable message
			$wrapper.find( '.doozy-protection-unavailable-message' ).hide();
			
			// Restore description text
			var $description = $wrapper.find( '.doozy-protection-description, span[style*="font-size: 13px"]:first' );
			if ( $description.length ) {
				$description.first().text( doozyProtection.i18n.protectionDescription ).css( 'color', '#666' );
			}
			
			// Update session to enable protection
			$.ajax({
				type: 'POST',
				url: doozyProtection.ajax_url,
				data: {
					action: 'doozy_update_protection',
					protection_enabled: '1',
					nonce: doozyProtection.nonce
				},
				success: function() {
					// Trigger cart refresh to add the fee
					if ( isBlockTheme() ) {
						refreshBlockCart();
					} else {
						$( document.body ).trigger( 'update_checkout' );
						$( document.body ).trigger( 'wc_update_cart' );
					}
				}
			});
		}
	}

	/**
	 * Fetch and update protection cost from API
	 */
	function fetchProtectionCost() {
		// Get current cart subtotal from the page
		fetch( '/wp-json/wc/store/v1/cart', {
			method: 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
			}
		}).then( function( response ) {
			return response.json();
		}).then( function( cart ) {
			if ( cart && cart.totals ) {
				// Get subtotal in cents, convert to dollars
				var subtotal = parseInt( cart.totals.total_items, 10 ) / 100;
				
				// Call our API to get updated protection cost
				$.ajax({
					type: 'POST',
					url: doozyProtection.ajax_url,
					data: {
						action: 'doozy_get_protection_cost',
						subtotal: subtotal,
						nonce: doozyProtection.nonce
					},
					success: function( response ) {
						if ( response.success && response.data ) {
							if ( response.data.enabled === false ) {
								$( '.doozy-order-protection-wrapper' ).hide();
								return;
							}
							$( '.doozy-order-protection-wrapper' ).show();
							var isAvailable = response.data.available !== false;
							var cost = response.data.cost || 0;
							
							if ( isAvailable && cost > 0 ) {
								setWidgetAvailable( cost );
							} else {
								setWidgetUnavailable();
							}
						}
					}
				});
			}
		}).catch( function( error ) {
			console.log( 'Doozy: Failed to fetch cart for price update' );
		});
	}

	/**
	 * Refresh WooCommerce Blocks cart (no page reload)
	 */
	function refreshBlockCart() {
		// Method 1: Use WooCommerce Blocks data store
		if ( typeof wp !== 'undefined' && wp.data && wp.data.dispatch ) {
			try {
				var cartStore = wp.data.dispatch( 'wc/store/cart' );
				if ( cartStore && typeof cartStore === 'object' ) {
					// Invalidate cart to force re-fetch
					if ( typeof cartStore.invalidateResolutionForStore === 'function' ) {
						cartStore.invalidateResolutionForStore();
					}
					// Also try invalidating specific selector
					if ( typeof cartStore.invalidateResolution === 'function' ) {
						cartStore.invalidateResolution( 'getCartData' );
					}
				}
			} catch ( e ) {
				// Silently handle - store might not be ready
			}
		}

		// Method 2: Fetch cart via Store API to trigger refresh
		fetch( '/wp-json/wc/store/v1/cart', {
			method: 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
			}
		}).then( function( response ) {
			return response.json();
		}).then( function( cart ) {
			// Dispatch custom event that blocks might listen to
			try {
				document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart' ) );
				document.body.dispatchEvent( new CustomEvent( 'wc-blocks_removed_from_cart' ) );
			} catch ( e ) {
				// Events might fail if listeners have errors
			}
			
			// Trigger jQuery events as fallback
			$( document.body ).trigger( 'wc_fragment_refresh' );
			$( document.body ).trigger( 'updated_cart_totals' );
		}).catch( function( error ) {
			// Don't reload on error - just log and continue
			console.log( 'Doozy: Cart refresh via API failed' );
		});
	}

	/**
	 * Update protection status via AJAX
	 */
	function updateProtection( isChecked, $checkbox ) {
		// Disable checkbox during update
		$checkbox.prop( 'disabled', true );
		
		$.ajax({
			type: 'POST',
			url: doozyProtection.ajax_url,
			data: {
				action: 'doozy_update_protection',
				protection_enabled: isChecked ? '1' : '0',
				nonce: doozyProtection.nonce
			},
			success: function( response ) {
				if ( response.success ) {
					if ( isBlockTheme() ) {
						// For block themes: refresh cart without page reload
						refreshBlockCart();
						// Re-enable checkbox after a short delay
						setTimeout( function() {
							$checkbox.prop( 'disabled', false );
						}, 1000 );
					} else {
						// For classic themes: trigger WooCommerce updates
						$( document.body ).trigger( 'update_checkout' );
						$( document.body ).trigger( 'wc_update_cart' );
						$checkbox.prop( 'disabled', false );
					}
				} else {
					console.error( 'Doozy Protection: Update failed', response );
					$checkbox.prop( 'disabled', false );
				}
			},
			error: function( xhr, status, error ) {
				console.error( 'Doozy Protection: AJAX error', error );
				$checkbox.prop( 'disabled', false );
			}
		});
	}

	/**
	 * Modal open/close (event delegation for block theme compatibility)
	 */
	document.addEventListener( 'click', function( e ) {
		// Open modal
		var infoBtn = e.target.closest( '.doozy-info-btn' );
		if ( infoBtn ) {
			var modalId = infoBtn.getAttribute( 'data-modal' );
			var modal = document.getElementById( modalId );
			if ( modal ) {
				modal.style.display = 'flex';
			}
			e.preventDefault();
			return;
		}

		// Close modal (X button or Got it button)
		var closeBtn = e.target.closest( '.doozy-modal-close' );
		if ( closeBtn ) {
			var closeBtnModalId = closeBtn.getAttribute( 'data-modal' );
			var closeBtnModal = document.getElementById( closeBtnModalId );
			if ( closeBtnModal ) {
				closeBtnModal.style.display = 'none';
			}
			e.preventDefault();
			return;
		}

		// Close modal on backdrop click
		if ( e.target.classList.contains( 'doozy-modal' ) ) {
			e.target.style.display = 'none';
		}
	});

	/**
	 * Initialize
	 */
	$( document ).ready( function() {
		// Handle checkbox change
		$( document ).on( 'change', '#doozy_order_protection', function() {
			var isChecked = $( this ).is( ':checked' );
			updateProtection( isChecked, $( this ) );
		});

		// Listen for cart updates on cart AND checkout pages to update protection price/availability
		if ( ( isCartPage() || isCheckoutPage() ) && isBlockTheme() ) {
			// Listen for WooCommerce Blocks cart updates
			if ( typeof wp !== 'undefined' && wp.data && wp.data.subscribe ) {
				var lastCartData = null;
				
				// Initial check for protection availability on page load
				setTimeout( function() {
					fetchProtectionCost();
				}, 500 );
				
				wp.data.subscribe( function() {
					try {
						var cartStore = wp.data.select( 'wc/store/cart' );
						if ( cartStore && typeof cartStore.getCartData === 'function' ) {
							var cartData = cartStore.getCartData();
							if ( cartData && cartData.totals && JSON.stringify( cartData.totals ) !== JSON.stringify( lastCartData ) ) {
								lastCartData = cartData.totals;
								// Debounce the price update
								clearTimeout( window.doozyPriceUpdateTimeout );
								window.doozyPriceUpdateTimeout = setTimeout( function() {
									fetchProtectionCost();
								}, 500 );
							}
						}
					} catch ( e ) {
						// Store not available yet or method doesn't exist
						// This prevents "Cannot read properties of undefined" errors
						console.log( 'Doozy: WC store not ready yet' );
					}
				});
			}
		}
		
		// Also listen for classic WooCommerce cart updates
		$( document.body ).on( 'updated_cart_totals updated_checkout', function() {
			fetchProtectionCost();
		});
	});

})( jQuery );
