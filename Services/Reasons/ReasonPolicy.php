<?php
/**
 * Reason policy
 *
 * @package EXT_SIA\Services\Reasons
 */

namespace EXT_SIA\Services\Reasons;

use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether a manual stock change needs a reason, and checks the
 * reason, note and photo given (SPEC 7.2).
 *
 * Screens (product, variation, quick edit, bulk edit) require a reason for
 * the roles chosen in settings. REST and WP-CLI accept a reason but never
 * require one by default, so existing integrations keep working; the
 * `ext_sia_reason_required` filter can change both.
 *
 * @package EXT_SIA\Services\Reasons
 * @since 1.0.0
 */
class ReasonPolicy {

	/**
	 * Contexts where the role setting applies.
	 */
	const SCREEN_CONTEXTS = array( 'product_screen', 'variation_screen', 'quick_edit', 'bulk_edit' );

	/**
	 * Whether a user must give a reason in a context.
	 *
	 * @param int    $user_id User id.
	 * @param string $context product_screen, variation_screen, quick_edit, bulk_edit, rest or cli.
	 * @return bool
	 */
	public static function isRequired( $user_id, $context ) {
		$required = false;
		if ( in_array( $context, self::SCREEN_CONTEXTS, true ) ) {
			$roles = (array) SettingsReader::value( 'reasons_and_approvals', 'reason_required_roles', array() );
			$user  = get_userdata( (int) $user_id );
			if ( $user && array_intersect( (array) $user->roles, array_map( 'strval', $roles ) ) ) {
				$required = true;
			}
		}

		/**
		 * Filters whether a reason is required for a manual stock change.
		 *
		 * @since 1.0.0
		 * @param bool   $required Whether a reason is required.
		 * @param int    $user_id  User making the change.
		 * @param string $context  product_screen, variation_screen, quick_edit, bulk_edit, rest or cli.
		 */
		return (bool) apply_filters( 'ext_sia_reason_required', $required, (int) $user_id, (string) $context );
	}

	/**
	 * Checks a reason for a stock change.
	 *
	 * @param array<string, mixed> $args reason (id, slug or ''), note, attachment_id, change (float; null when
	 *                    the direction is not known), context, user_id, allow_photo (bool:
	 *                    whether this screen can take a photo).
	 * @return array<string, mixed>|\WP_Error Clean values: reason_id (int|null), note (string), attachment_id (int|null).
	 */
	public static function validate( array $args ) {
		$args = array_merge(
			array(
				'reason'        => '',
				'note'          => '',
				'attachment_id' => 0,
				'change'        => null,
				'context'       => 'product_screen',
				'user_id'       => get_current_user_id(),
				'allow_photo'   => true,
			),
			$args
		);

		$note  = sanitize_textarea_field( (string) $args['note'] );
		$photo = absint( $args['attachment_id'] );
		$clean = array(
			'reason_id'     => null,
			'note'          => $note,
			'attachment_id' => $photo ? $photo : null,
		);

		$change = null === $args['change'] ? null : (float) $args['change'];
		if ( null !== $change && 0.0 === $change ) {
			return $clean;
		}

		if ( '' === $args['reason'] || null === $args['reason'] || 0 === $args['reason'] || '0' === $args['reason'] ) {
			if ( self::isRequired( $args['user_id'], $args['context'] ) ) {
				return self::error( 'ext_sia_reason_required', __( 'Choose a reason for this stock change.', 'stock-audit-for-woocommerce' ) );
			}
			return $clean;
		}

		$reason = ReasonRepository::resolve( $args['reason'] );
		if ( ! $reason || 'active' !== $reason->status ) {
			return self::error( 'ext_sia_reason_invalid', __( 'The chosen reason does not exist or is archived.', 'stock-audit-for-woocommerce' ) );
		}
		if ( null !== $change && 'in' === $reason->direction && $change < 0 ) {
			/* translators: %s: reason name */
			return self::error( 'ext_sia_reason_direction', sprintf( __( '"%s" is for stock coming in, but this change lowers stock.', 'stock-audit-for-woocommerce' ), $reason->label ) );
		}
		if ( null !== $change && 'out' === $reason->direction && $change > 0 ) {
			/* translators: %s: reason name */
			return self::error( 'ext_sia_reason_direction', sprintf( __( '"%s" is for stock going out, but this change raises stock.', 'stock-audit-for-woocommerce' ), $reason->label ) );
		}
		if ( $reason->note_required && '' === trim( $note ) ) {
			/* translators: %s: reason name */
			return self::error( 'ext_sia_note_required', sprintf( __( '"%s" needs a note.', 'stock-audit-for-woocommerce' ), $reason->label ) );
		}
		if ( $reason->photo_required ) {
			if ( ! $args['allow_photo'] ) {
				/* translators: %s: reason name */
				return self::error( 'ext_sia_photo_required', sprintf( __( '"%s" needs a photo. Change this stock on the product screen to add one.', 'stock-audit-for-woocommerce' ), $reason->label ) );
			}
			if ( ! $photo || ! wp_attachment_is_image( $photo ) ) {
				/* translators: %s: reason name */
				return self::error( 'ext_sia_photo_required', sprintf( __( '"%s" needs a photo.', 'stock-audit-for-woocommerce' ), $reason->label ) );
			}
		}
		if ( $photo && ! wp_attachment_is_image( $photo ) ) {
			return self::error( 'ext_sia_photo_invalid', __( 'The photo must be an image from the media library.', 'stock-audit-for-woocommerce' ) );
		}

		$clean['reason_id'] = (int) $reason->id;
		return $clean;
	}

	/**
	 * Builds a 400 error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	private static function error( $code, $message ) {
		return new \WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
