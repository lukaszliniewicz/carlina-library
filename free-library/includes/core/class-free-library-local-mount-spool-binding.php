<?php
/**
 * Path-free association for a local-mount directory and an ordered spool.
 *
 * This helper deliberately accepts an already resolved allowlist descriptor.
 * It performs no filesystem work and does not return paths.  The producer and
 * the cursor-v3 consumer use the same domain bytes through this boundary so a
 * directory cannot be interpreted differently by the two sides of a spool.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Derives a path-free association for an accepted local-mount directory.
 */
final class Free_Library_Local_Mount_Spool_Binding {
	/** Largest integer accepted by the positive-value check. */
	const MAX_COUNT = 9007199254740991;

	/**
	 * Derive the exact path-free directory association used by the Linux find
	 * producer and the ready-spool consumer.
	 *
	 * The supplied descriptor must be the accepted result of
	 * Free_Library_Local_Mount_Allowlist::resolve_directory().  The path is
	 * checked for shape but is never returned.  Returning null is the only
	 * failure signal, keeping configured paths out of transport-facing data.
	 *
	 * @param string              $source_uuid Lowercase source UUID.
	 * @param int                 $configuration_generation Source generation.
	 * @param string              $mount_alias Allowlist alias.
	 * @param string|null         $directory_locator Root-relative locator.
	 * @param array<string,mixed> $directory Accepted allowlist descriptor.
	 * @return array{fingerprint:string,identity_fingerprint:string}|null
	 */
	public static function derive( string $source_uuid, int $configuration_generation, string $mount_alias, ?string $directory_locator, array $directory ): ?array {
		if ( ! self::valid_uuid( $source_uuid ) || ! self::positive( $configuration_generation ) || ! self::valid_alias( $mount_alias ) || ( null !== $directory_locator && ! Free_Library_Local_Mount_Allowlist::valid_locator( $directory_locator ) ) || ! self::accepted_directory( $directory ) ) {
			return null;
		}

		$document = Free_Library_Source_Canonical_JSON::encode(
			array(
				'domain'                   => 'free-library/linux-sqlite-find-directory/v1',
				'source_uuid'              => $source_uuid,
				'configuration_generation' => $configuration_generation,
				'mount_alias'              => $mount_alias,
				'directory_locator'        => $directory_locator,
			)
		);
		if ( 'accepted' !== ( $document['state'] ?? null ) || ! is_string( $document['fingerprint'] ?? null ) ) {
			return null;
		}

		$root     = $directory['root_stat'];
		$leaf     = $directory['directory_stat'];
		$identity = hash(
			'sha256',
			'free-library/linux-sqlite-find-directory-identity/v1' . "\0" .
			$document['fingerprint'] . "\0" .
			$root['dev'] . "\0" . $root['ino'] . "\0" . $root['mode'] . "\0" .
			$leaf['dev'] . "\0" . $leaf['ino'] . "\0" . $leaf['mode']
		);

		return array(
			'fingerprint'          => $document['fingerprint'],
			'identity_fingerprint' => $identity,
		);
	}

	/**
	 * Checks the accepted descriptor shape and lexical path containment.
	 *
	 * @param mixed $directory Descriptor to inspect.
	 */
	private static function accepted_directory( $directory ): bool {
		return is_array( $directory )
			&& 'ok' === ( $directory['state'] ?? null )
			&& 'accepted' === ( $directory['reason_code'] ?? null )
			&& self::valid_absolute_path( $directory['root_path'] ?? null )
			&& self::valid_absolute_path( $directory['path'] ?? null )
			&& self::valid_directory_stat( $directory['root_stat'] ?? null )
			&& self::valid_directory_stat( $directory['directory_stat'] ?? null )
			&& self::contained( $directory['root_path'], $directory['path'] );
	}

	/**
	 * Checks whether a value has the accepted lowercase UUID form.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Checks whether a value has the accepted mount-alias form.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}

	/**
	 * Checks whether a value is a positive integer within the supported limit.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function positive( $value ): bool {
		return is_int( $value ) && $value >= 1 && $value <= self::MAX_COUNT;
	}

	/**
	 * Checks whether a value has the accepted absolute-path text form.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_absolute_path( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > Free_Library_Local_Mount_Allowlist::MAX_PATH_BYTES || '/' !== $value[0] || ( strlen( $value ) > 1 && '/' === $value[1] ) || ! self::valid_utf8( $value ) || false !== strpos( $value, "\0" ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		if ( '/' === $value ) {
			return true;
		}
		if ( '/' === substr( $value, -1 ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $value, 1 ) ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks whether a stat array describes a directory by its mode bits.
	 *
	 * @param mixed $stat Stat value to check.
	 */
	private static function valid_directory_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['dev'], $stat['ino'], $stat['mode'] ) && is_int( $stat['dev'] ) && is_int( $stat['ino'] ) && is_int( $stat['mode'] ) && 0040000 === ( $stat['mode'] & 0170000 );
	}

	/**
	 * Checks whether a candidate path is equal to or lexically beneath a root.
	 *
	 * @param string $root Root path.
	 * @param string $candidate Candidate path.
	 */
	private static function contained( string $root, string $candidate ): bool {
		return '/' === $root ? '/' === $candidate[0] : $root === $candidate || 0 === strpos( $candidate, $root . '/' );
	}

	/**
	 * Checks whether a string contains valid UTF-8.
	 *
	 * @param string $value String to check.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}
}
