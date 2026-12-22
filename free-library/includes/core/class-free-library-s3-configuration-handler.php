<?php
/**
 * Configuration of a source in a bucket of S3-compatible storage.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}
if ( ! class_exists( 'Free_Library_S3_Client', false ) ) {
	require_once __DIR__ . '/class-free-library-s3-client.php';
}

/**
 * Accepts exactly `{endpoint, region, bucket, addressing}`, and `folder` when
 * the source is a prefix of the bucket. The access key and the secret are the
 * credential of the source and never part of this, so keys can be rotated.
 */
final class Free_Library_S3_Configuration_Handler implements Free_Library_Source_Configuration_Handler {
	const SOURCE_TYPE    = 's3';
	const SCHEMA_VERSION = 1;
	/** Kind under which `<access key>:<secret>` is stored. */
	const SECRET_KIND = 's3_key';

	/** The source type. */
	public function source_type(): string {
		return self::SOURCE_TYPE;
	}

	/** The configuration schema version. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Check a configuration and write it as canonical JSON.
	 *
	 * @param array<string,mixed> $candidate Candidate configuration.
	 * @return array<string,mixed>
	 */
	public function normalize( array $candidate ): array {
		$encoded = self::valid( $candidate ) ? Free_Library_Source_Canonical_JSON::encode( $candidate ) : array();
		return 'accepted' === ( $encoded['state'] ?? null ) && isset( $encoded['payload'] ) ? array(
			'state'   => 'accepted',
			'reason'  => 'accepted',
			'payload' => $encoded['payload'],
		) : array(
			'state'  => 'rejected',
			'reason' => 'invalid_configuration',
		);
	}

	/**
	 * Whether a decoded configuration is one of this type.
	 *
	 * @param array<array-key,mixed> $candidate Configuration.
	 */
	public static function valid( array $candidate ): bool {
		$keys = array_keys( $candidate );
		sort( $keys, SORT_STRING );
		$whole_bucket = array( 'addressing', 'bucket', 'endpoint', 'region' );
		$folder       = array( 'addressing', 'bucket', 'endpoint', 'folder', 'region' );
		if ( $whole_bucket !== $keys && ( $folder !== $keys || ! Free_Library_Local_Mount_Allowlist::valid_locator( $candidate['folder'] ) ) ) {
			return false;
		}
		foreach ( $whole_bucket as $key ) {
			if ( ! is_string( $candidate[ $key ] ) ) {
				return false;
			}
		}
		try {
			$place = Free_Library_S3_Client::place( $candidate['endpoint'], $candidate['region'], $candidate['bucket'], $candidate['addressing'] );
		} catch ( InvalidArgumentException $exception ) {
			return false;
		}
		// Written one way only, so that two sources can be compared.
		return $place['endpoint'] === $candidate['endpoint'];
	}

	/**
	 * The host of the endpoint, with its port.
	 *
	 * @param array<string,mixed> $configuration Valid configuration.
	 */
	public static function server( array $configuration ): string {
		$endpoint = (string) $configuration['endpoint'];
		return str_starts_with( $endpoint, 'https://' ) ? substr( $endpoint, 8 ) : $endpoint;
	}

	/**
	 * Whether two configurations read the same bucket. The addressing and the region are only ways of asking.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 */
	public static function same_account( array $one, array $other ): bool {
		return $one['endpoint'] === $other['endpoint'] && $one['bucket'] === $other['bucket'];
	}

	/**
	 * How the folder of one configuration lies to that of another.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 * @return string|null `same`, `inside`, `contains`, or null when they are apart.
	 */
	public static function folder_relation( array $one, array $other ): ?string {
		$mine   = isset( $one['folder'] ) ? explode( '/', (string) $one['folder'] ) : array();
		$theirs = isset( $other['folder'] ) ? explode( '/', (string) $other['folder'] ) : array();
		$common = min( count( $mine ), count( $theirs ) );
		if ( ! self::same_account( $one, $other ) || array_slice( $mine, 0, $common ) !== array_slice( $theirs, 0, $common ) ) {
			return null;
		}
		if ( count( $mine ) === count( $theirs ) ) {
			return 'same';
		}
		return count( $mine ) > $common ? 'inside' : 'contains';
	}
}
