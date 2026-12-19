<?php
/**
 * Validate explicit item and collection invitation and secret-link intents.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Admits bounded named grants, link actions and explicit removal scopes. */
final class Free_Library_Sharing_Input {
	/**
	 * Normalize named grants and native boolean link actions without side effects.
	 *
	 * @param array<array-key,mixed> $params Supplied sharing intent.
	 * @param string                 $entity_type Fixed entity kind.
	 * @return array{scope:'share',user_ids:list<positive-int>,token_action:'none'|'create'|'rotate'|'revoke'}|WP_Error
	 */
	public static function share( array $params, string $entity_type ): array|WP_Error {
		if ( ! in_array( $entity_type, array( 'item', 'collection' ), true ) ) {
			return self::invalid_share();
		}
		$fields = 'item' === $entity_type ? array( 'user_ids', 'create_token', 'rotate_token', 'revoke_token' ) : array( 'user_ids', 'rotate_token', 'revoke_token' );
		if ( array_diff( array_keys( $params ), $fields ) ) {
			return self::invalid_share();
		}
		$users = array_key_exists( 'user_ids', $params ) ? $params['user_ids'] : array();
		if ( ! is_array( $users ) || ! array_is_list( $users ) || count( $users ) > 200 ) {
			return self::invalid_share();
		}
		$unique = array();
		foreach ( $users as $user_id ) {
			if ( ! is_int( $user_id ) || $user_id <= 0 ) {
				return self::invalid_share();
			}
			$unique[ $user_id ] = $user_id;
		}
		foreach ( 'item' === $entity_type ? array( 'create_token', 'rotate_token', 'revoke_token' ) : array( 'rotate_token', 'revoke_token' ) as $key ) {
			if ( array_key_exists( $key, $params ) && ! is_bool( $params[ $key ] ) ) {
				return self::invalid_share();
			}
		}
		$users = array_values( $unique );
		sort( $users, SORT_NUMERIC );
		return array(
			'scope'        => 'share',
			'user_ids'     => $users,
			'token_action' => ! empty( $params['revoke_token'] ) ? 'revoke' : ( ! empty( $params['rotate_token'] ) ? 'rotate' : ( 'item' === $entity_type && ! empty( $params['create_token'] ) ? 'create' : 'none' ) ),
		);
	}

	/** Return only the finite malformed-sharing error. */
	private static function invalid_share(): WP_Error {
		return new WP_Error(
			'bad_request',
			__( 'Sharing changes require bounded positive user IDs and boolean link actions.', 'free-library' ),
			array( 'status' => 400 )
		);
	}
}
