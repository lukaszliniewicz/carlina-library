<?php
/**
 * Private configuration of a source in Google Drive (ADR-0229).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Local_Mount_Allowlist' => 'class-free-library-local-mount-allowlist.php',
		'Free_Library_Source_Canonical_JSON' => 'class-free-library-source-canonical-json.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );
if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
}

/**
 * Accepts exactly `{account, root, folder}`. `root` is the number of the folder at the top of the account's Drive,
 * so that another account that is connected later is not taken for this one. A folder has to be chosen, since the
 * top is where files lie that nobody has sorted, some of the library's own uploads among them. There is no
 * credential: the library's one connection to Drive is used, as for uploads.
 */
final class Free_Library_Drive_Configuration_Handler implements Free_Library_Source_Configuration_Handler {
	const SOURCE_TYPE    = 'gdrive';
	const SCHEMA_VERSION = 1;
	/** What a screen calls the server. */
	const SERVER = 'drive.google.com';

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
		return array( 'account', 'folder', 'root' ) === $keys
			&& Free_Library_Local_Mount_Allowlist::valid_locator( $candidate['folder'] )
			&& is_string( $candidate['account'] ) && 1 === preg_match( '/\A[^\x00-\x20\x7f]{3,255}\z/u', $candidate['account'] )
			&& is_string( $candidate['root'] ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{10,100}\z/', $candidate['root'] );
	}

	/**
	 * Whether two configurations are of the same Drive.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 */
	public static function same_account( array $one, array $other ): bool {
		return $one['root'] === $other['root'];
	}

	/**
	 * How the folder of one configuration lies to that of another.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 * @return string|null `same`, `inside`, `contains`, or null when they are apart.
	 */
	public static function folder_relation( array $one, array $other ): ?string {
		if ( ! self::same_account( $one, $other ) ) {
			return null;
		}
		$mine   = $one['folder'] . '/';
		$theirs = $other['folder'] . '/';
		if ( $mine === $theirs ) {
			return 'same';
		}
		if ( str_starts_with( $mine, $theirs ) ) {
			return 'inside';
		}
		return str_starts_with( $theirs, $mine ) ? 'contains' : null;
	}
}
