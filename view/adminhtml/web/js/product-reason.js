/**
 * Stock Audit: reason fields on the product screen, variations, quick edit and bulk edit.
 *
 * Shows the reason fields when stock changes, offers only reasons that fit the
 * direction of the change, and stops the save with an inline message when a
 * required reason, note or photo is missing. The server checks again.
 *
 * @param {Function} $ WordPress's jQuery.
 */
( function ( $ ) {
	'use strict';

	const settings = window.EXT_SIA_productReason || {};
	const messages = settings.messages || {};

	/**
	 * Parses a quantity; empty means 0.
	 *
	 * @param {*} value Raw value.
	 * @return {number} Number.
	 */
	function qty( value ) {
		const n = parseFloat( value );
		return isNaN( n ) ? 0 : n;
	}

	/**
	 * Shows or hides a reason box and filters reasons by direction.
	 *
	 * @param {jQuery} $box   Reason box.
	 * @param {number} change Stock change; NaN when unknown (bulk "set to").
	 */
	function sync( $box, change ) {
		const unknown = isNaN( change );
		const changed = unknown || 0 !== change;
		$box.prop( 'hidden', ! changed );
		$box.find( '.ext-sia-reason__select option' ).each( function () {
			const direction = $( this ).data( 'direction' );
			if ( ! direction ) {
				return;
			}
			const fits =
				unknown ||
				'either' === direction ||
				( 'in' === direction && change > 0 ) ||
				( 'out' === direction && change < 0 );
			$( this ).prop( 'disabled', ! fits ).prop( 'hidden', ! fits );
		} );
		const $select = $box.find( '.ext-sia-reason__select' );
		if ( $select.find( 'option:selected' ).prop( 'disabled' ) ) {
			$select.val( '' );
		}
		if ( ! changed ) {
			clearError( $box );
		}
	}

	/**
	 * Problem with a reason box, or ''.
	 *
	 * @param {jQuery} $box   Reason box.
	 * @param {number} change Stock change.
	 * @return {string} Message.
	 */
	function problem( $box, change ) {
		if ( ! $box.length || 0 === change ) {
			return '';
		}
		const $select = $box.find( '.ext-sia-reason__select' );
		if ( ! $select.val() ) {
			return '1' === String( $box.data( 'required' ) )
				? messages.required
				: '';
		}
		const $option = $select.find( 'option:selected' );
		if (
			'1' === String( $option.data( 'note' ) ) &&
			! $.trim( $box.find( '.ext-sia-reason__note' ).val() )
		) {
			return messages.note;
		}
		if (
			'1' === String( $option.data( 'photo' ) ) &&
			! $box.find( '.ext-sia-reason__photo-id' ).val()
		) {
			return messages.photo;
		}
		return '';
	}

	function showError( $box, text ) {
		$box.prop( 'hidden', false );
		$box.find( '.ext-sia-reason__error' )
			.text( text )
			.prop( 'hidden', false );
		$box.find( '.ext-sia-reason__select' ).trigger( 'focus' );
	}

	function clearError( $box ) {
		$box.find( '.ext-sia-reason__error' ).text( '' ).prop( 'hidden', true );
	}

	/**
	 * Stops an event completely.
	 *
	 * @param {Event} event Event.
	 */
	function stop( event ) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}

	// Any change in the reason fields clears the message.
	$( document ).on(
		'change input',
		'.ext-sia-reason__select, .ext-sia-reason__note, .ext-sia-reason__photo-id',
		function () {
			clearError( $( this ).closest( '.ext-sia-reason' ) );
		}
	);

	/*
	 * Product screen.
	 */

	function productBox() {
		return $( '.ext-sia-reason[data-context="product_screen"]' );
	}

	function productChange() {
		const $original = $( 'input[name="_original_stock"]' );
		if (
			'auto-draft' === $( '#original_post_status' ).val() ||
			! $original.length ||
			! $( '#_manage_stock' ).is( ':checked' )
		) {
			return 0;
		}
		return qty( $( '#_stock' ).val() ) - qty( $original.val() );
	}

	$( document ).on( 'input change', '#_stock, #_manage_stock', function () {
		sync( productBox(), productChange() );
	} );

	/*
	 * Variations (loaded by AJAX).
	 */

	function variationBox( loop ) {
		return $(
			'.ext-sia-reason[data-context="variation_screen"][data-loop="' +
				loop +
				'"]'
		);
	}

	function variationChange( loop ) {
		const $manage = $(
			'input[name="variable_manage_stock[' + loop + ']"]'
		);
		const $original = $(
			'input[name="variable_original_stock[' + loop + ']"]'
		);
		if ( ! $manage.is( ':checked' ) || ! $original.length ) {
			return 0;
		}
		return (
			qty( $( 'input[name="variable_stock[' + loop + ']"]' ).val() ) -
			qty( $original.val() )
		);
	}

	function loopOf( input ) {
		const match = /\[(\d+)\]/.exec( input.name || '' );
		return match ? match[ 1 ] : null;
	}

	$( document ).on(
		'input change',
		'input[name^="variable_stock["], input[name^="variable_manage_stock["]',
		function () {
			const loop = loopOf( this );
			if ( null !== loop ) {
				sync( variationBox( loop ), variationChange( loop ) );
			}
		}
	);

	/**
	 * First problem on the product screen (product, then variations).
	 *
	 * @return {boolean} True when the save may go on.
	 */
	function productScreenIsValid() {
		const $box = productBox();
		const text = problem( $box, productChange() );
		if ( text ) {
			$( '.inventory_options a' ).trigger( 'click' );
			showError( $box, text );
			return false;
		}
		let ok = true;
		$( '.ext-sia-reason[data-context="variation_screen"]' ).each(
			function () {
				const $variationBox = $( this );
				const loop = String( $variationBox.data( 'loop' ) );
				const message = problem(
					$variationBox,
					variationChange( loop )
				);
				if ( message ) {
					$( '.variations_options a' ).trigger( 'click' );
					$variationBox
						.closest( '.woocommerce_variation' )
						.find( '.woocommerce_variable_attributes' )
						.show();
					showError( $variationBox, message );
					ok = false;
					return false;
				}
			}
		);
		return ok;
	}

	// Capture phase on window runs before WordPress's and WooCommerce's own handlers.
	window.addEventListener(
		'submit',
		function ( event ) {
			if (
				event.target &&
				'post' === event.target.id &&
				productBox().length &&
				! productScreenIsValid()
			) {
				stop( event );
			}
		},
		true
	);

	window.addEventListener(
		'click',
		function ( event ) {
			if (
				$( event.target ).closest( '.save-variation-changes' ).length &&
				! productScreenIsValid()
			) {
				stop( event );
			}
		},
		true
	);

	/*
	 * Photo picker (product and variation).
	 */

	$( document ).on( 'click', '.ext-sia-reason__photo-add', function () {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const $field = $( this ).closest( '.ext-sia-reason__photo' );
		const frame = window.wp.media( {
			title: settings.photoTitle,
			button: { text: settings.photoButton },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', function () {
			const attachment = frame
				.state()
				.get( 'selection' )
				.first()
				.toJSON();
			$field
				.find( '.ext-sia-reason__photo-id' )
				.val( attachment.id )
				.trigger( 'change' );
			$field
				.find( '.ext-sia-reason__photo-name' )
				.text( attachment.filename || attachment.title || '' );
			$field
				.find( '.ext-sia-reason__photo-remove' )
				.prop( 'hidden', false );
		} );
		frame.open();
	} );

	$( document ).on( 'click', '.ext-sia-reason__photo-remove', function () {
		const $field = $( this ).closest( '.ext-sia-reason__photo' );
		$field
			.find( '.ext-sia-reason__photo-id' )
			.val( '' )
			.trigger( 'change' );
		$field.find( '.ext-sia-reason__photo-name' ).text( '' );
		$( this ).prop( 'hidden', true );
	} );

	/*
	 * Quick edit.
	 */

	function quickChange( $row ) {
		const $box = $row.find( '.ext-sia-reason[data-context="quick_edit"]' );
		const original = $box.attr( 'data-original' );
		if (
			undefined === original ||
			! $row.find( 'input[name="_manage_stock"]' ).is( ':checked' ) ||
			'' === $row.find( 'input[name="_stock"]' ).val()
		) {
			return 0;
		}
		return (
			qty( $row.find( 'input[name="_stock"]' ).val() ) - qty( original )
		);
	}

	$( '#the-list' ).on( 'click', '.editinline', function () {
		const id = String(
			$( this ).closest( 'tr' ).attr( 'id' ) || ''
		).replace( 'post-', '' );
		// WooCommerce fills the quick edit fields after this click; read after it.
		window.setTimeout( function () {
			const $row = $( '#edit-' + id );
			const $box = $row.find(
				'.ext-sia-reason[data-context="quick_edit"]'
			);
			$box.attr(
				'data-original',
				$.trim(
					$( '#woocommerce_inline_' + id )
						.find( '.stock' )
						.text()
				)
			);
			$box.find( '.ext-sia-reason__select' ).val( '' );
			$box.find( '.ext-sia-reason__note' ).val( '' );
			sync( $box, quickChange( $row ) );
		}, 0 );
	} );

	$( document ).on(
		'input change',
		'tr.inline-editor input[name="_stock"], tr.inline-editor input[name="_manage_stock"]',
		function () {
			const $row = $( this ).closest( 'tr' );
			if (
				$row.find( '.ext-sia-reason[data-context="quick_edit"]' ).length
			) {
				sync(
					$row.find( '.ext-sia-reason[data-context="quick_edit"]' ),
					quickChange( $row )
				);
			}
		}
	);

	function quickIsValid( $row ) {
		const $box = $row.find( '.ext-sia-reason[data-context="quick_edit"]' );
		const text = problem( $box, quickChange( $row ) );
		if ( text ) {
			showError( $box, text );
			return false;
		}
		return true;
	}

	window.addEventListener(
		'click',
		function ( event ) {
			const $save = $( event.target ).closest(
				'tr.inline-editor .inline-edit-save .save'
			);
			if ( $save.length && ! quickIsValid( $save.closest( 'tr' ) ) ) {
				stop( event );
			}
		},
		true
	);

	window.addEventListener(
		'keydown',
		function ( event ) {
			const $row = $( event.target ).closest( 'tr.inline-editor' );
			if (
				'Enter' === event.key &&
				$row.length &&
				$row.find( '.ext-sia-reason[data-context="quick_edit"]' )
					.length &&
				! $( event.target ).is( 'textarea' ) &&
				! quickIsValid( $row )
			) {
				stop( event );
			}
		},
		true
	);

	/*
	 * Bulk edit.
	 */

	function bulkChange( $row ) {
		const mode = String(
			$row.find( 'select[name="change_stock"]' ).val() || ''
		);
		if ( '1' === mode ) {
			return NaN;
		}
		const amount = qty( $row.find( 'input[name="_stock"]' ).val() );
		if ( '2' === mode ) {
			return amount;
		}
		if ( '3' === mode ) {
			return -amount;
		}
		return 0;
	}

	$( document ).on(
		'input change',
		'tr.bulk-edit-row select[name="change_stock"], tr.bulk-edit-row input[name="_stock"]',
		function () {
			const $row = $( this ).closest( 'tr' );
			sync(
				$row.find( '.ext-sia-reason[data-context="bulk_edit"]' ),
				bulkChange( $row )
			);
		}
	);

	window.addEventListener(
		'click',
		function ( event ) {
			if ( 'bulk_edit' !== event.target.id ) {
				return;
			}
			const $row = $( event.target ).closest( 'tr' );
			const $box = $row.find(
				'.ext-sia-reason[data-context="bulk_edit"]'
			);
			const change = bulkChange( $row );
			const text = problem( $box, isNaN( change ) ? 1 : change );
			if ( text ) {
				showError( $box, text );
				stop( event );
			}
		},
		true
	);
} )( jQuery );
