<?php
/**
 * Delegated result projection before either MCP serialization channel.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reusable credentials are returned only by their explicit sharing operation. */
final class Free_Library_MCP_OAuth_Projection {
	/**
	 * Project nested results, including preview echoes and mutation readbacks.
	 *
	 * @param mixed $value Native result.
	 * @param bool  $sharing Explicit entity-sharing operation already admitted.
	 * @return mixed
	 * @throws RuntimeException When a result exceeds bounded traversal.
	 */
	public static function project( $value, bool $sharing = false ): mixed {
		$visits = 0;
		return self::walk( $value, $sharing, 0, $visits );
	}

	/**
	 * Traverse bounded public data without interpreting user content as authority.
	 *
	 * @param mixed $value Current value.
	 * @param bool  $sharing Whether narrow entity sharing credentials are allowed.
	 * @param int   $depth Current depth.
	 * @param int   $visits Entries visited.
	 * @return mixed
	 * @throws RuntimeException When data is not safely projectable.
	 */
	private static function walk( $value, bool $sharing, int $depth, int &$visits ): mixed {
		if ( $depth > 32 || ++$visits > 20000 ) {
			throw new RuntimeException( 'Delegated result exceeds projection bounds.' );
		}
		if ( is_string( $value ) ) {
			// Provider errors can echo their session URI outside upload_url. Never
			// serialize an independently usable Google resumable-session locator.
			$value = preg_replace( '~https?://[^\s<>"\'\\\\]*(?:upload_id=|uploadType=resumable)[^\s<>"\'\\\\]*~i', '[upload session redacted]', $value );
			if ( ! is_string( $value ) ) {
				throw new RuntimeException( 'Delegated result projection failed.' );
			}
			$value = preg_replace( '~([?&]profile_sharing_token=)[^&\s<>"\']*~i', '$1[redacted]', $value );
			if ( ! $sharing && is_string( $value ) ) {
				$value = preg_replace( '~([?&](?:share_token|sharing_token)=)[^&\s<>"\']*~i', '$1[redacted]', $value );
			}
			return $value;
		}
		$object = is_object( $value );
		if ( $object ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$result = array();
		foreach ( $value as $key => $child ) {
			$name = is_string( $key ) ? strtolower( $key ) : '';
			if ( 'upload_url' === $name && ( ! class_exists( 'Free_Library_Delegated_Upload_Service' ) || ! Free_Library_Delegated_Upload_Service::is_local_url( $child ) )
				&& ( ! class_exists( 'Free_Library_Sent_Files' ) || ! Free_Library_Sent_Files::is_own_address( $child ) ) ) {
				throw new RuntimeException( 'Unmediated upload result refused.' );
			}
			if ( in_array( $name, array( 'profile_sharing_token', 'encrypted_upload_url', 'encryption_key', 'access_token', 'refresh_token', 'authorization' ), true )
				|| ( ! $sharing && in_array( $name, array( 'sharing_token', 'share_token', 'share_url' ), true ) ) ) {
				continue;
			}
			$result[ $key ] = self::walk( $child, $sharing, $depth + 1, $visits );
		}
		return $object ? (object) $result : $result;
	}
}
