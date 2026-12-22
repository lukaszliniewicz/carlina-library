<?php
/**
 * Unavailable source-secret key provider for deployments without a secrets key.
 *
 * Server-folder sources need no credential. This provider lets the protected
 * source registry compose before the secrets-key slice without inventing a
 * key or weakening envelope validation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Secret_Key_Provider' ) ) {
	require_once __DIR__ . '/interface-free-library-source-secret-key-provider.php';
}

/**
 * Report that no source-secret key is configured.
 */
final class Free_Library_Unconfigured_Source_Secret_Key_Provider implements Free_Library_Source_Secret_Key_Provider {
	/**
	 * Report that no active key exists.
	 *
	 * @return array{status:string,reason_code:string}
	 */
	public function active_key(): array {
		return array(
			'status'      => 'error',
			'reason_code' => 'not_configured',
		);
	}

	/**
	 * Report that no retained key can be resolved.
	 *
	 * @param string $key_id Safe external key identifier.
	 * @return array{status:string,reason_code:string}
	 */
	public function resolve_key( string $key_id ): array {
		unset( $key_id );
		return array(
			'status'      => 'error',
			'reason_code' => 'not_configured',
		);
	}
}
