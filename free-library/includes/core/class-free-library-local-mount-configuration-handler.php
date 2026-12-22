<?php
/**
 * Pure typed configuration handler for an allowlisted local mount.
 *
 * The handler deliberately knows nothing about the deployment filesystem. A
 * deployment alias is resolved by the source boundary only after composition
 * has supplied an explicit server-side allowlist.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler' ) ) {
	require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/** Validate the alias and optional folder configuration for the local-mount source type. */
final class Free_Library_Local_Mount_Configuration_Handler implements Free_Library_Source_Configuration_Handler {
	/** Source-type identifier handled by this configuration contract. */
	const SOURCE_TYPE = 'local_mount';
	/** Configuration schema version accepted by this handler. */
	const SCHEMA_VERSION = 1;

	/** Return the source-type identifier handled by this configuration. */
	public function source_type(): string {
		return self::SOURCE_TYPE;
	}

	/** Return the configuration schema version accepted by this handler. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Normalize the exact alias or alias-plus-folder configuration envelope.
	 *
	 * @param array<string,mixed> $candidate Candidate exact configuration.
	 * @return array<string,mixed> Accepted canonical payload or a finite rejection result.
	 */
	public function normalize( array $candidate ): array {
		$keys = array_keys( $candidate );
		sort( $keys, SORT_STRING );
		$whole_root = array( 'mount_alias' );
		$folder     = array( 'folder', 'mount_alias' );
		if ( ( $whole_root !== $keys && $folder !== $keys ) || ! self::valid_alias( $candidate['mount_alias'] ?? null ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'invalid_configuration',
			);
		}
		if ( $folder === $keys && ! Free_Library_Local_Mount_Allowlist::valid_locator( $candidate['folder'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'invalid_configuration',
			);
		}

		$encoded = Free_Library_Source_Canonical_JSON::encode( $candidate );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! isset( $encoded['payload'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'invalid_configuration',
			);
		}

		return array(
			'state'   => 'accepted',
			'reason'  => 'accepted',
			'payload' => $encoded['payload'],
		);
	}

	/**
	 * Check whether a value matches the local-mount alias format.
	 *
	 * @param mixed $value Candidate deployment alias to validate.
	 * @return bool True when the value matches the alias format.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}
}
