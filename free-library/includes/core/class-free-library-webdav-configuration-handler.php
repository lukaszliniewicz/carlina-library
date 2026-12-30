<?php
/**
 * Configuration of a source on a Nextcloud or another WebDAV server.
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

/**
 * Accepts exactly `{root, login, service}`, and `folder` when the
 * source is a folder below the root. The password is a credential of the
 * source and never part of this.
 */
final class Free_Library_WebDAV_Configuration_Handler implements Free_Library_Source_Configuration_Handler {
	const SOURCE_TYPE    = 'webdav';
	const SCHEMA_VERSION = 1;
	/** Kind under which the password is stored. */
	const SECRET_KIND = 'webdav_password';
	/** `nextcloud` was connected through its login page and can revoke the password; `webdav` is any other server. */
	const SERVICES = array( 'nextcloud', 'webdav' );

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
		$whole_root = array( 'login', 'root', 'service' );
		$folder     = array( 'folder', 'login', 'root', 'service' );
		if ( $whole_root !== $keys && ( $folder !== $keys || ! Free_Library_Local_Mount_Allowlist::valid_locator( $candidate['folder'] ) ) ) {
			return false;
		}
		return in_array( $candidate['service'], self::SERVICES, true )
			&& is_string( $candidate['login'] ) && 1 === preg_match( '/\A[^\x00-\x1f\x7f:]{1,255}\z/u', $candidate['login'] )
			&& is_string( $candidate['root'] ) && strlen( $candidate['root'] ) <= 2048
			&& 1 === preg_match( '~\Ahttps?://[^\x00-\x20\x7f/?#@\\\\]+/(?:[^\x00-\x20\x7f?#\\\\]*/)?\z~', $candidate['root'] );
	}

	/**
	 * The address a person knows the server by, which can be typed again to connect to it.
	 *
	 * @param array<string,mixed> $configuration Valid configuration.
	 */
	public static function server( array $configuration ): string {
		$address = rtrim( explode( '/remote.php/dav/', (string) $configuration['root'] )[0], '/' );
		return str_starts_with( $address, 'https://' ) ? substr( $address, 8 ) : $address;
	}

	/**
	 * Whether two configurations log in to the same account.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 */
	public static function same_account( array $one, array $other ): bool {
		return $one['root'] === $other['root'] && self::same_view( $one, $other );
	}

	/**
	 * How the folder of one configuration lies to that of another.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 * @return string|null `same`, `inside`, `contains`, or null when they are apart.
	 */
	public static function folder_relation( array $one, array $other ): ?string {
		list( $one, $other ) = self::by_account( $one, $other );

		$mine   = self::full_path( $one );
		$theirs = self::full_path( $other );
		$common = min( count( $mine ), count( $theirs ) );
		if ( ! self::same_view( $one, $other ) || array_slice( $mine, 0, $common ) !== array_slice( $theirs, 0, $common ) ) {
			return null;
		}
		if ( count( $mine ) === count( $theirs ) ) {
			return 'same';
		}
		return count( $mine ) > $common ? 'inside' : 'contains';
	}

	/**
	 * Both configurations with the account in their root, where that is the older address of a Nextcloud:
	 * `/remote.php/webdav/` shows each login its own files, which are those of `/remote.php/dav/files/` and the name of
	 * the account.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}
	 */
	private static function by_account( array $one, array $other ): array {
		$mine   = self::account( $one );
		$theirs = self::account( $other );
		if ( null !== $mine && null !== $theirs && $mine['files'] === $theirs['files'] && ( $mine['old'] || $theirs['old'] ) ) {
			// Capitals make no difference there. Whose files a mail address shows cannot be told, so they are taken for the other's.
			if ( 0 === strcasecmp( $mine['name'], $theirs['name'] ) || $one['login'] === $other['login']
				|| ( $mine['old'] && str_contains( $mine['name'], '@' ) ) || ( $theirs['old'] && str_contains( $theirs['name'], '@' ) ) ) {
				$mine['name'] = $theirs['name'];
			}
		}
		foreach ( array( $mine, $theirs ) as $which => $account ) {
			if ( null !== $account ) {
				$root = array( 'root' => $account['files'] . rawurlencode( $account['name'] ) . '/' . $account['below'] );
				0 === $which ? $one = $root + $one : $other = $root + $other;
			}
		}
		return array( $one, $other );
	}

	/**
	 * Whose files an address of a Nextcloud shows.
	 *
	 * @param array<string,mixed> $configuration Valid configuration.
	 * @return array{files:string,name:string,below:string,old:bool}|null Null for another server.
	 */
	private static function account( array $configuration ): ?array {
		$parts = explode( '/remote.php/webdav/', (string) $configuration['root'], 2 );
		if ( 2 === count( $parts ) ) {
			return array(
				'files' => $parts[0] . '/remote.php/dav/files/',
				'name'  => (string) $configuration['login'],
				'below' => $parts[1],
				'old'   => true,
			);
		}
		$parts = explode( '/remote.php/dav/files/', (string) $configuration['root'], 2 );
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		$path = explode( '/', $parts[1], 2 );
		return array(
			'files' => $parts[0] . '/remote.php/dav/files/',
			'name'  => rawurldecode( $path[0] ),
			'below' => $path[1] ?? '',
			'old'   => false,
		);
	}

	/**
	 * Whether the same address shows both logins the same files.
	 *
	 * The files root of a Nextcloud names the account in its path, so another way of writing the login changes nothing.
	 * Elsewhere one address can show each login its own.
	 *
	 * @param array<string,mixed> $one   Valid configuration.
	 * @param array<string,mixed> $other Valid configuration.
	 */
	private static function same_view( array $one, array $other ): bool {
		return $one['login'] === $other['login'] || str_contains( (string) $one['root'], '/remote.php/dav/files/' );
	}

	/**
	 * The server and the segments of the folder on it, decoded.
	 *
	 * @param array<string,mixed> $configuration Valid configuration.
	 * @return list<string>
	 */
	private static function full_path( array $configuration ): array {
		$root  = explode( '/', rtrim( (string) $configuration['root'], '/' ) );
		$below = isset( $configuration['folder'] ) ? explode( '/', (string) $configuration['folder'] ) : array();
		// The root is encoded, the folder is not.
		return array_merge( array_map( 'rawurldecode', array_slice( $root, 2 ) ), $below );
	}
}
