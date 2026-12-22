<?php
/**
 * Lists a folder of a bucket into the scan store (ADR-0189).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Scan_Session_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-session-enumerator.php';
}
if ( ! class_exists( 'Free_Library_S3_Client', false ) ) {
	require_once __DIR__ . '/class-free-library-s3-client.php';
}

/**
 * A bucket has no folders to walk: the keys below a prefix are one list in
 * byte order. The cursor is one frame whose after-name is the last key passed,
 * so a scan that stops goes on after it, however long it waited. One request
 * brings up to 1,000 keys, which are kept while this object lives.
 *
 * Only an answer of the server that came whole ends the list. Anything else
 * ends the page unwritten.
 */
final class Free_Library_S3_Scan_Enumerator extends Free_Library_Source_Scan_Session_Enumerator {
	/** Most requests for one page of the scan, past pages that hold only markers of folders. */
	const MAX_REQUESTS = 32;

	/**
	 * Client of the source's bucket.
	 *
	 * @var Free_Library_S3_Client
	 */
	private $client;

	/**
	 * The page of the server last fetched: the key it was asked after, its keys, and where to go on.
	 *
	 * @var array{after:string,keys:list<array{0:string,1:array<string,mixed>|null}>,next:array{after:string}|null}|null
	 */
	private $page = null;

	/**
	 * Store the client; no request is made yet.
	 *
	 * @param string                 $source_uuid              Selected source UUID.
	 * @param int                    $configuration_generation Selected source configuration generation.
	 * @param Free_Library_S3_Client $client                   Client of the source's bucket.
	 * @param object                 $scan_store               Scan store.
	 * @param string|null            $folder                   The source's folder in the bucket.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, Free_Library_S3_Client $client, object $scan_store, ?string $folder ) {
		parent::__construct( $source_uuid, $configuration_generation, $scan_store, $folder );
		$this->client = $client;
	}

	/** Fingerprint of this source's traversal policy, its folder included. */
	protected function policy_fingerprint(): string {
		return self::fingerprint_of(
			self::common_policy() + array(
				'observation_kind' => 's3-etag-v1',
				'finding_reasons'  => array( 'invalid_utf8', 'component_too_long', 'locator_too_long', 'unsafe_locator', 'unreadable' ),
			),
			$this->folder
		);
	}

	/**
	 * Record one bounded page of keys.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Frames of the loaded cursor.
	 * @param int                                  $limit  Most entries to record.
	 * @return array<string,mixed> The page, or `refusal`: the envelope that ends it.
	 */
	protected function walk( array $frames, int $limit ): array {
		$observations = array();
		$findings     = array();
		$requests     = 0;
		$changed      = false;
		$at           = 0;

		// What was kept is of no use where the cursor stands elsewhere.
		if ( null !== $this->page && array() !== $frames && ! self::covers( $this->page, self::decoded( $frames[0]['after_name_b64url'] ) ) ) {
			$this->page = null;
		}

		while ( count( $observations ) + count( $findings ) < $limit && array() !== $frames ) {
			$after = self::decoded( $frames[0]['after_name_b64url'] );
			if ( null === $this->page ) {
				if ( self::MAX_REQUESTS === $requests ) {
					break;
				}
				++$requests;
				$fetched = $this->fetch( '' === $after ? null : array( 'after' => $after ) );
				if ( isset( $fetched['refusal'] ) ) {
					return $fetched;
				}
				$this->page = array( 'after' => $after ) + $fetched;
				$at         = 0;
			}
			$keys = $this->page['keys'];
			while ( $at < count( $keys ) && strcmp( $keys[ $at ][0], $after ) <= 0 ) {
				++$at;
			}
			if ( $at === count( $keys ) ) {
				$next       = $this->page['next'];
				$this->page = null;
				if ( null === $next ) {
					$frames  = array();
					$changed = true;
				} elseif ( strcmp( $next['after'], $after ) > 0 ) {
					// Markers of folders at the end of a page are passed too.
					$this->advance_frame( $frames, 0, $next['after'] );
					$changed = true;
				}
				continue;
			}
			list( $key, $entry ) = $keys[ $at ];
			$this->advance_frame( $frames, 0, $key );
			$changed = true;
			if ( null === $entry ) {
				$findings[] = $this->finding( $key, self::problem( $key ) );
			} elseif ( null === $entry['size'] || 9007199254740991 < $entry['size'] ) {
				$findings[] = $this->finding( $key, 'unreadable' );
			} else {
				// No time: the same bytes uploaded again keep their ETag and are no change.
				$observations[] = self::observed( $key, $entry['size'], null, Free_Library_Remote_Source_Files::fingerprint( $entry ) );
			}
		}

		return array(
			'frames'       => $frames,
			'observations' => $observations,
			'findings'     => $findings,
			'changed'      => $changed,
		);
	}

	/**
	 * Fetch one page of the server.
	 *
	 * @param array{after:string}|null $from The last key passed, or null to begin.
	 * @return array<string,mixed> `{keys, next}` or `{refusal}`.
	 */
	private function fetch( ?array $from ): array {
		$keys   = array();
		$result = $this->client->list_page(
			(string) $this->folder,
			static function ( array $entry ) use ( &$keys ): void {
				$keys[] = array( $entry['path'], $entry );
			},
			$from,
			static function ( string $key ) use ( &$keys ): void {
				$keys[] = array( $key, null );
			}
		);
		if ( 'ok' === $result['state'] ) {
			return array(
				'keys' => $keys,
				'next' => $result['next'],
			);
		}
		$refused = self::refusal( 'transient_failure', 'unavailable' );
		if ( isset( $result['retry_after'] ) ) {
			$refused['refusal']['retry_after'] = $result['retry_after'];
		}
		return $refused;
	}

	/**
	 * Whether a kept page still says what follows a key.
	 *
	 * @param array{after:string,keys:list<array{0:string,1:array<string,mixed>|null}>,next:array{after:string}|null} $page  Kept page.
	 * @param string                                                                                                 $after Last key passed.
	 */
	private static function covers( array $page, string $after ): bool {
		$last = end( $page['keys'] );
		return false !== $last && strcmp( $after, $page['after'] ) >= 0 && strcmp( $after, $last[0] ) <= 0;
	}

	/**
	 * The last key passed, from its place in the cursor.
	 *
	 * @param string|null $encoded Admitted after-name.
	 */
	private static function decoded( $encoded ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The cursor keeps a name as base64url.
		return null === $encoded ? '' : (string) base64_decode( strtr( $encoded, '-_', '+/' ) );
	}

	/**
	 * Why a key cannot be a file, in the words of the other enumerators.
	 *
	 * @param string $key Key that is no locator.
	 */
	private static function problem( string $key ): string {
		if ( ! self::valid_utf8( $key ) ) {
			return 'invalid_utf8';
		}
		if ( max( array_map( 'strlen', explode( '/', $key ) ) ) > Free_Library_Local_Mount_Allowlist::MAX_COMPONENT_BYTES ) {
			return 'component_too_long';
		}
		return strlen( $key ) > Free_Library_Local_Mount_Allowlist::MAX_LOCATOR_BYTES ? 'locator_too_long' : 'unsafe_locator';
	}
}
