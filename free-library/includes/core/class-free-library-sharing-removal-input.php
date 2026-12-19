<?php
/**
 * Validate named and all-user sharing removal intent.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admits explicit, bounded sharing-removal scopes for supported entities. */
final class Free_Library_Sharing_Removal_Input {
	/**
	 * Normalize exact removal fields without runtime side effects.
	 *
	 * @param array<array-key,mixed> $params Supplied removal intent.
	 * @param string                 $entity_type Exact entity kind.
	 * @return array{scope:'user',user_id:positive-int}|array{scope:'all'}|WP_Error Normalized intent or finite error.
	 */
	public static function normalize( array $params, string $entity_type ): array|WP_Error {
		if ( ! in_array( $entity_type, array( 'item', 'collection' ), true ) ) {
			return self::invalid_intent( __( 'Invalid unsharing intent.', 'free-library' ) );
		}

		$invalid_message = 'item' === $entity_type
			? __( 'Invalid item unsharing intent.', 'free-library' )
			: __( 'Invalid collection unsharing intent.', 'free-library' );

		foreach ( array_keys( $params ) as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, array( 'user_id', 'all_users' ), true ) ) {
				return self::invalid_intent( $invalid_message );
			}
		}

		$has_user_id   = array_key_exists( 'user_id', $params );
		$has_all_users = array_key_exists( 'all_users', $params );

		if ( ! $has_user_id && ! $has_all_users ) {
			if ( 'item' === $entity_type ) {
				return new WP_Error(
					'item_unshare_intent_required',
					__( 'Choose a user or explicitly request removing all item invitations.', 'free-library' ),
					array( 'status' => 410 )
				);
			}

			return new WP_Error(
				'collection_unshare_intent_required',
				__( 'Choose a user or explicitly request removing all collection invitations.', 'free-library' ),
				array( 'status' => 410 )
			);
		}

		if ( $has_user_id && $has_all_users ) {
			return self::invalid_intent( $invalid_message );
		}

		if ( $has_user_id ) {
			$user_id = $params['user_id'];
			if ( is_int( $user_id ) ) {
				if ( $user_id <= 0 ) {
					return self::invalid_intent( $invalid_message );
				}

				return array(
					'scope'   => 'user',
					'user_id' => $user_id,
				);
			}

			if ( ! is_string( $user_id ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $user_id ) ) {
				return self::invalid_intent( $invalid_message );
			}

			$maximum_id     = (string) PHP_INT_MAX;
			$user_id_length = strlen( $user_id );
			$maximum_length = strlen( $maximum_id );
			if (
				$user_id_length > $maximum_length
				|| ( $user_id_length === $maximum_length && strcmp( $user_id, $maximum_id ) > 0 )
			) {
				return self::invalid_intent( $invalid_message );
			}

			return array(
				'scope'   => 'user',
				'user_id' => (int) $user_id,
			);
		}

		if ( true !== $params['all_users'] ) {
			return self::invalid_intent( $invalid_message );
		}

		return array( 'scope' => 'all' );
	}

	/**
	 * Return only the finite malformed-intent error.
	 *
	 * @param string $message Entity-specific or generic error message.
	 * @return WP_Error Malformed removal intent.
	 */
	private static function invalid_intent( string $message ): WP_Error {
		return new WP_Error(
			'bad_request',
			$message,
			array( 'status' => 400 )
		);
	}
}
