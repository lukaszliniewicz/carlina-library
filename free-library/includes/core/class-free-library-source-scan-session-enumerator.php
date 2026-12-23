<?php
/**
 * The paging of a source scan: one stored depth-first position, one bounded page at a time.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Scan_Enumerator', false ) ) {
	require_once __DIR__ . '/interface-free-library-source-scan-enumerator.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Holds everything between the cursor and the scan store. A subclass says only
 * how the entries of one kind of source are listed. The rules for names are
 * those of a server folder for every source.
 */
abstract class Free_Library_Source_Scan_Session_Enumerator implements Free_Library_Source_Scan_Enumerator {
	const SCHEMA_VERSION             = 1;
	const TRAVERSAL_CONTRACT_VERSION = 2;
	const CURSOR_SCHEMA_VERSION      = 2;
	const MAX_PAGE_SIZE              = 100;
	const MAX_DIRECTORY_ENTRIES      = 16384;
	const MAX_DIRECTORY_VISITS       = 32;
	const MAX_CURSOR_FRAMES          = 64;
	const MAX_AFTER_NAME_BYTES       = 4096;
	const FINDING_ENTRY_DOMAIN       = 'free-library/source-scan-finding-entry/v1';
	const FINDING_EVIDENCE_DOMAIN    = 'free-library/source-scan-finding-evidence/v1';

	/**
	 * Selected source identity.
	 *
	 * @var string
	 */
	protected $source_uuid;
	/**
	 * Selected source configuration generation.
	 *
	 * @var int
	 */
	private $configuration_generation;
	/**
	 * The source's folder below its root, or null for the whole root.
	 *
	 * @var string|null
	 */
	protected $folder;
	/**
	 * Generic scan-store object whose responses require admission.
	 *
	 * @var object
	 */
	private $scan_store;

	/**
	 * Construction validates supplied dependencies only; it does no I/O.
	 *
	 * @param string      $source_uuid Selected source UUID.
	 * @param int         $configuration_generation Selected source configuration generation.
	 * @param object      $scan_store Generic store object; returned values remain raw until admitted.
	 * @param string|null $folder Optional folder locator below the source's root.
	 * @throws InvalidArgumentException When the source or store is invalid.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, object $scan_store, ?string $folder ) {
		if ( ! self::valid_uuid( $source_uuid ) || ! self::positive( $configuration_generation ) || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) || ! method_exists( $scan_store, 'inspect_session' ) || ! method_exists( $scan_store, 'load_cursor' ) || ! method_exists( $scan_store, 'apply_discovery_page' ) ) {
			throw new InvalidArgumentException( 'Invalid source scan enumerator dependency.' );
		}
		$this->source_uuid              = $source_uuid;
		$this->configuration_generation = $configuration_generation;
		$this->folder                   = $folder;
		$this->scan_store               = $scan_store;
	}

	/** What a new scan session starts with. */
	final public function traversal(): array {
		return array(
			'contract_version'   => self::TRAVERSAL_CONTRACT_VERSION,
			'policy_fingerprint' => $this->policy_fingerprint(),
			'initial_cursor'     => self::initial_cursor( $this->folder ),
		);
	}

	/**
	 * Construct the initial traversal cursor.
	 *
	 * @param string|null $folder Optional base folder locator.
	 * @return array{schema_version:int,ordering:string,frames:list<array{directory:string|null,after_name_b64url:null}>}
	 * @throws InvalidArgumentException When the folder is not a locator.
	 */
	public static function initial_cursor( ?string $folder = null ): array {
		if ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
			throw new InvalidArgumentException( 'Invalid source traversal folder.' );
		}
		return array(
			'schema_version' => self::CURSOR_SCHEMA_VERSION,
			'ordering'       => 'bytewise-v1',
			'frames'         => array(
				array(
					'directory'         => $folder,
					'after_name_b64url' => null,
				),
			),
		);
	}

	/**
	 * List one bounded page depth first and record it through the store.
	 *
	 * @param array<array-key,mixed> $request Raw request fields admitted by the owning operation.
	 * @return array<string,mixed>
	 */
	final public function enumerate_page( array $request ): array {
		if ( ! self::valid_request( $request ) ) {
			return self::failure( 'invalid_request' );
		}
		$inspection = $this->store_call(
			'inspect_session',
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'scan_ref'       => $request['scan_ref'],
			)
		);
		if ( ! self::valid_store_result( $inspection ) || 'ok' !== $inspection['state'] ) {
			return self::store_failure_or_conflict( $inspection );
		}
		if ( ! $this->session_matches( $inspection['session'] ?? null, $request ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$session = $inspection['session'];
		$loaded  = $this->store_call(
			'load_cursor',
			array(
				'schema_version'     => self::SCHEMA_VERSION,
				'scan_ref'           => $request['scan_ref'],
				'revision'           => $request['expected_revision'],
				'cursor_fingerprint' => $request['expected_cursor_fingerprint'],
			)
		);
		if ( ! is_array( $loaded ) || 'ok' !== ( $loaded['state'] ?? null ) || ! is_array( $loaded['cursor'] ?? null ) || ! is_string( $loaded['cursor_fingerprint'] ?? null ) || ! hash_equals( $request['expected_cursor_fingerprint'], $loaded['cursor_fingerprint'] ) || ! $this->valid_cursor( $loaded['cursor'] ) ) {
			return self::store_failure_or_conflict( $loaded );
		}

		$walked = $this->walk( $loaded['cursor']['frames'], $request['limit'] );
		if ( isset( $walked['refusal'] ) ) {
			return $walked['refusal'];
		}
		$observations = $walked['observations'];
		$findings     = $walked['findings'];
		if ( ! $walked['changed'] || ( isset( $walked['holds'] ) && ! $walked['holds']() ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$next_cursor = array(
			'schema_version' => self::CURSOR_SCHEMA_VERSION,
			'ordering'       => 'bytewise-v1',
			'frames'         => $walked['frames'],
		);
		$result      = $this->store_call(
			'apply_discovery_page',
			array(
				'schema_version'              => self::SCHEMA_VERSION,
				'scan_ref'                    => $request['scan_ref'],
				'expected_revision'           => $request['expected_revision'],
				'expected_cursor_fingerprint' => $request['expected_cursor_fingerprint'],
				'expected_counts'             => $session['counts'],
				'next_cursor'                 => $next_cursor,
				'observations'                => $observations,
				'findings'                    => $findings,
				'actor'                       => $request['actor'],
			)
		);
		if ( ! self::valid_store_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' !== $result['state'] ) {
			return self::sanitize_store_result( $result );
		}
		return $this->apply_result_matches( $result['session'], $session, $request, $next_cursor, count( $observations ), count( $findings ) ) ? self::sanitize_store_result( $result ) : self::failure( 'transient_failure', 'unavailable' );
	}

	/** Fingerprint of this source's traversal policy, its folder included. */
	abstract protected function policy_fingerprint(): string;

	/**
	 * Read one bounded page, changing nothing.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Frames of the loaded cursor.
	 * @param int                                  $limit  Most entries to record.
	 * @return array<string,mixed> `{frames, observations, findings, changed}`, with `holds` when the
	 *         page is to be checked once more before it is written; or `{refusal}`, the envelope to answer.
	 */
	abstract protected function walk( array $frames, int $limit ): array;

	/**
	 * The traversal policy that every kind of source shares.
	 *
	 * @return array<string,mixed>
	 */
	protected static function common_policy(): array {
		return array(
			'schema_version'             => self::SCHEMA_VERSION,
			'traversal_contract_version' => self::TRAVERSAL_CONTRACT_VERSION,
			'cursor_schema_version'      => self::CURSOR_SCHEMA_VERSION,
			'ordering'                   => 'bytewise-v1',
			'max_page_entries'           => self::MAX_PAGE_SIZE,
			'max_directory_entries'      => static::MAX_DIRECTORY_ENTRIES,
			'max_directory_visits'       => self::MAX_DIRECTORY_VISITS,
			'max_cursor_frames'          => self::MAX_CURSOR_FRAMES,
			'max_after_name_bytes'       => self::MAX_AFTER_NAME_BYTES,
		);
	}

	/**
	 * Fingerprint a traversal policy; a folder traversal names its base folder,
	 * so a session made for one folder cannot be continued for another.
	 *
	 * @param array<string,mixed> $policy Policy of one kind of source.
	 * @param string|null         $folder Base folder locator.
	 * @throws InvalidArgumentException When the folder is not a locator.
	 * @throws LogicException When the policy cannot be canonically encoded.
	 */
	protected static function fingerprint_of( array $policy, ?string $folder ): string {
		if ( null !== $folder ) {
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
				throw new InvalidArgumentException( 'Invalid source traversal folder.' );
			}
			$policy['base_folder'] = $folder;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $policy );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			throw new LogicException( 'Source traversal policy is not canonical.' );
		}
		return $encoded['fingerprint'];
	}

	/**
	 * Admit the exact raw enumeration request.
	 *
	 * @param array<array-key,mixed> $request Raw request fields admitted by the owning operation.
	 */
	private static function valid_request( array $request ): bool {
		return array_keys( $request ) === array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'actor', 'limit' ) && self::SCHEMA_VERSION === ( $request['schema_version'] ?? null ) && self::valid_scan_ref( $request['scan_ref'] ?? null ) && self::positive( $request['expected_revision'] ?? null ) && self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) && self::positive( $request['actor'] ?? null ) && is_int( $request['limit'] ?? null ) && $request['limit'] >= 1 && $request['limit'] <= self::MAX_PAGE_SIZE;
	}

	/**
	 * Check a raw store descriptor against the selected source and request.
	 *
	 * @param mixed               $session Raw store session descriptor to admit.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 */
	private function session_matches( $session, array $request ): bool {
		return self::valid_session_descriptor( $session ) && self::TRAVERSAL_CONTRACT_VERSION === $session['traversal_contract_version'] && hash_equals( $this->policy_fingerprint(), $session['traversal_policy_fingerprint'] ) && $session['scan_ref'] === $request['scan_ref'] && $this->source_uuid === $session['source_uuid'] && $this->configuration_generation === $session['source_configuration_generation'] && in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) && $request['expected_revision'] === $session['revision'] && hash_equals( $request['expected_cursor_fingerprint'], $session['cursor_fingerprint'] );
	}

	/**
	 * Prove that a successful store response is the exact postcondition of the
	 * command just submitted, rather than merely a valid unrelated descriptor.
	 *
	 * @param mixed               $candidate Raw candidate session descriptor to admit.
	 * @param array<string,mixed> $previous Previously admitted session descriptor.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 * @param array<string,mixed> $next_cursor Internally constructed next cursor.
	 * @param int                 $observed_delta Constructed count of emitted observations.
	 * @param int                 $finding_delta Constructed count of emitted findings.
	 */
	private function apply_result_matches( $candidate, array $previous, array $request, array $next_cursor, int $observed_delta, int $finding_delta ): bool {
		if ( ! self::valid_session_descriptor( $candidate ) ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $next_cursor );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return false;
		}
		return 'active' === $candidate['lifecycle_state']
			&& $candidate['scan_ref'] === $previous['scan_ref']
			&& $candidate['source_uuid'] === $previous['source_uuid']
			&& $candidate['source_configuration_generation'] === $previous['source_configuration_generation']
			&& $candidate['traversal_contract_version'] === $previous['traversal_contract_version']
			&& hash_equals( $candidate['traversal_policy_fingerprint'], $previous['traversal_policy_fingerprint'] )
			&& $candidate['revision'] === $previous['revision'] + 1
			&& hash_equals( $candidate['cursor_fingerprint'], $encoded['fingerprint'] )
			&& $candidate['counts']['examined_count'] === $previous['counts']['examined_count'] + $observed_delta + $finding_delta
			&& $candidate['counts']['observed_count'] === $previous['counts']['observed_count'] + $observed_delta
			&& $candidate['counts']['finding_count'] === $previous['counts']['finding_count'] + $finding_delta
			&& $candidate['created_by'] === $previous['created_by']
			&& $candidate['created_at'] === $previous['created_at']
			&& $candidate['updated_by'] === $request['actor']
			&& $candidate['updated_at'] >= $previous['updated_at']
			&& null === $candidate['completed_at'];
	}

	/**
	 * Admit the exact store envelope and its session descriptor.
	 *
	 * A success envelope has four keys; a failure envelope also carries
	 * active_scan_ref (the holding scan for scan_in_progress, otherwise null).
	 *
	 * @param mixed $result Raw store result to admit.
	 */
	private static function valid_store_result( $result ): bool {
		if ( ! is_array( $result ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return false;
		}
		if ( 'ok' === ( $result['state'] ?? null ) ) {
			return array_keys( $result ) === array( 'schema_version', 'state', 'session', 'reason_code' ) && 'accepted' === $result['reason_code'] && self::valid_session_descriptor( $result['session'] );
		}
		if ( array_keys( $result ) !== array( 'schema_version', 'state', 'session', 'active_scan_ref', 'reason_code' ) || ! in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'scan_in_progress', 'stale_session' ), true ) || null !== $result['session'] ) {
			return false;
		}
		if ( 'scan_in_progress' === $result['reason_code'] ) {
			return self::valid_scan_ref( $result['active_scan_ref'] );
		}
		return null === $result['active_scan_ref'];
	}

	/**
	 * Admit the raw session fields, counts and lifecycle consistency.
	 *
	 * @param mixed $session Raw store session descriptor to admit.
	 */
	private static function valid_session_descriptor( $session ): bool {
		$keys = array( 'scan_ref', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_fingerprint', 'counts', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		if ( ! is_array( $session ) || array_keys( $session ) !== $keys || ! self::valid_scan_ref( $session['scan_ref'] ) || ! self::valid_uuid( $session['source_uuid'] ) || ! self::positive( $session['source_configuration_generation'] ) || ! in_array( $session['traversal_contract_version'], array( 1, 2 ), true ) || ! self::valid_fingerprint( $session['traversal_policy_fingerprint'] ) || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || ! self::positive( $session['revision'] ) || ! self::valid_fingerprint( $session['cursor_fingerprint'] ) || ! self::valid_counts( $session['counts'] ) || ! self::positive( $session['created_by'] ) || ! self::positive( $session['updated_by'] ) || ! self::valid_timestamp( $session['created_at'] ) || ! self::valid_timestamp( $session['updated_at'] ) || $session['created_at'] > $session['updated_at'] ) {
			return false;
		}
		if ( 'prepared' === $session['lifecycle_state'] ) {
			return 1 === $session['revision'] && 0 === $session['counts']['examined_count'] && 0 === $session['counts']['observed_count'] && 0 === $session['counts']['finding_count'] && $session['created_by'] === $session['updated_by'] && $session['created_at'] === $session['updated_at'] && null === $session['completed_at'];
		}
		if ( 'active' === $session['lifecycle_state'] ) {
			return 2 <= $session['revision'] && null === $session['completed_at'];
		}
		return 3 <= $session['revision'] && self::valid_timestamp( $session['completed_at'] ) && $session['completed_at'] === $session['updated_at'];
	}

	/**
	 * Return an admitted redacted store result or the finite unavailable result.
	 *
	 * @param mixed $result Raw store result to admit.
	 * @return array<string,mixed>
	 */
	private static function store_failure_or_conflict( $result ): array {
		if ( self::valid_store_result( $result ) ) {
			return self::sanitize_store_result( $result );
		}
		return self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Project admitted store fields into the redacted result envelope.
	 *
	 * @param mixed $result Raw store result to admit.
	 * @return array<string,mixed>
	 */
	private static function sanitize_store_result( $result ): array {
		if ( ! self::valid_store_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' === $result['state'] ) {
			return array(
				'schema_version' => $result['schema_version'],
				'state'          => $result['state'],
				'session'        => $result['session'],
				'reason_code'    => $result['reason_code'],
			);
		}
		return array(
			'schema_version'  => $result['schema_version'],
			'state'           => $result['state'],
			'session'         => null,
			'active_scan_ref' => $result['active_scan_ref'],
			'reason_code'     => $result['reason_code'],
		);
	}

	/**
	 * Admit the supplied cursor fields and each bounded frame.
	 *
	 * @param array<array-key,mixed> $cursor Cursor fields supplied for admission.
	 */
	private function valid_cursor( array $cursor ): bool {
		if ( ! self::exact_keys( $cursor, array( 'schema_version', 'ordering', 'frames' ) ) || self::CURSOR_SCHEMA_VERSION !== $cursor['schema_version'] || 'bytewise-v1' !== $cursor['ordering'] || ! is_array( $cursor['frames'] ) || count( $cursor['frames'] ) > self::MAX_CURSOR_FRAMES ) {
			return false;
		}
		foreach ( $cursor['frames'] as $index => $frame ) {
			if ( ! is_array( $frame ) || ! self::exact_keys( $frame, array( 'directory', 'after_name_b64url' ) ) || ! self::valid_after_name( $frame['after_name_b64url'] ) ) {
				return false;
			}
			if ( 0 === $index ) {
				if ( $frame['directory'] !== $this->folder ) {
					return false;
				}
				continue;
			}
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] ) || ( null !== $this->folder && ! self::under_folder( $frame['directory'], $this->folder ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare exact key sets independently of canonical JSON key order.
	 *
	 * @param array<array-key,mixed> $value Candidate envelope.
	 * @param array<int,string>      $expected Expected keys.
	 * @return bool
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Check whether a locator lies strictly beneath a base folder.
	 *
	 * @param string $locator Candidate root-relative locator.
	 * @param string $folder  Base folder locator.
	 * @return bool
	 */
	private static function under_folder( string $locator, string $folder ): bool {
		return 0 === strpos( $locator, $folder . '/' ) && strlen( $locator ) > strlen( $folder ) + 1;
	}

	/**
	 * Validate the raw nullable bytewise continuation name.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_after_name( $value ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || false !== strpos( $value, '=' ) ) {
			return false;
		}
		$decoded = base64_decode( strtr( $value . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), '-_', '+/' ), true );
		return is_string( $decoded ) && strlen( $decoded ) >= 1 && strlen( $decoded ) <= self::MAX_AFTER_NAME_BYTES && rtrim( strtr( base64_encode( $decoded ), '+/', '-_' ), '=' ) === $value;
	}

	/**
	 * Select the first admitted name after the decoded continuation.
	 *
	 * @param array<int,string> $names Individually admitted directory names.
	 * @param string|null       $after Internally admitted nullable continuation encoding.
	 */
	protected static function next_name( array $names, $after ): ?string {
		$after = null === $after ? null : base64_decode( strtr( $after . str_repeat( '=', ( 4 - strlen( $after ) % 4 ) % 4 ), '-_', '+/' ), true );
		if ( null !== $after && ! is_string( $after ) ) {
			return null;
		}
		$low  = 0;
		$high = null === $after ? 0 : count( $names );
		while ( $low < $high ) {
			$middle = intdiv( $low + $high, 2 );
			if ( 0 < strcmp( $names[ $middle ], $after ) ) {
				$high = $middle;
			} else {
				$low = $middle + 1;
			}
		}
		return $names[ $low ] ?? null;
	}

	/**
	 * Advance the selected internally retained frame past an admitted name.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Internally retained cursor frames.
	 * @param int                                  $index Selected frame index.
	 * @param string                               $name Individually admitted directory name.
	 */
	protected function advance_frame( array &$frames, int $index, string $name ): void {
		$frames[ $index ]['after_name_b64url'] = rtrim( strtr( base64_encode( $name ), '+/', '-_' ), '=' );
	}

	/**
	 * Classify an admitted directory name before filesystem resolution.
	 *
	 * @param string $name Individually admitted directory name.
	 * @param string $locator Internally selected locator from an admitted frame or name.
	 * @return string|null
	 */
	protected static function preflight_finding( string $name, string $locator ): ?string {
		if ( ! self::valid_utf8( $name ) ) {
			return 'invalid_utf8';
		}
		if ( Free_Library_Local_Mount_Allowlist::MAX_COMPONENT_BYTES < strlen( $name ) ) {
			return 'component_too_long';
		}
		if ( Free_Library_Local_Mount_Allowlist::MAX_LOCATOR_BYTES < strlen( $locator ) ) {
			return 'locator_too_long';
		}
		return Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ? null : 'unsafe_locator';
	}

	/**
	 * Construct domain-separated finding evidence without exposing its locator.
	 *
	 * @param string $locator Internally selected locator from an admitted frame or name.
	 * @param string $reason Selected finite finding reason.
	 * @return array{entry_fingerprint:string,evidence_fingerprint:string,reason_code:string}
	 */
	protected function finding( string $locator, string $reason ): array {
		$entry = hash( 'sha256', self::FINDING_ENTRY_DOMAIN . "\0" . $this->source_uuid . "\0" . (string) $this->configuration_generation . "\0" . (string) strlen( $locator ) . "\0" . $locator );
		return array(
			'entry_fingerprint'    => $entry,
			'evidence_fingerprint' => hash( 'sha256', self::FINDING_EVIDENCE_DOMAIN . "\0" . $entry . "\0" . $reason ),
			'reason_code'          => $reason,
		);
	}

	/**
	 * One file as the scan store records it.
	 *
	 * @param string      $locator     Root-relative file locator.
	 * @param int         $size        Size in bytes.
	 * @param string|null $modified_at UTC time, when known.
	 * @param string      $fingerprint Changes whenever the file may have changed.
	 * @return array{source_locator:string,media_type:string,size_bytes:int,modified_at:string|null,etag_fingerprint:string,checksum_algorithm:null,checksum_fingerprint:null}
	 */
	protected static function observed( string $locator, int $size, ?string $modified_at, string $fingerprint ): array {
		return array(
			'source_locator'       => $locator,
			'media_type'           => 'application/octet-stream',
			'size_bytes'           => $size,
			'modified_at'          => $modified_at,
			'etag_fingerprint'     => $fingerprint,
			'checksum_algorithm'   => null,
			'checksum_fingerprint' => null,
		);
	}

	/**
	 * Return the raw store response, or null when the call throws.
	 *
	 * @param string              $method Selected store method.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 * @return mixed
	 */
	private function store_call( string $method, array $request ) {
		try {
			return $this->scan_store->{$method}( $request );
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Validate the raw lowercase source UUID.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }

	/**
	 * Validate the raw bounded scan reference.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }

	/**
	 * Validate the raw SHA-256 fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }

	/**
	 * Validate the raw positive bounded integer.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	protected static function positive( $value ): bool {
		return is_int( $value ) && $value >= 1 && $value <= 9007199254740991; }

	/**
	 * Validate raw count fields and their exact total.
	 *
	 * @param mixed $counts Raw count fields to admit.
	 */
	private static function valid_counts( $counts ): bool {
		return is_array( $counts ) && array_keys( $counts ) === array( 'examined_count', 'observed_count', 'finding_count' ) && is_int( $counts['examined_count'] ) && is_int( $counts['observed_count'] ) && is_int( $counts['finding_count'] ) && $counts['examined_count'] >= 0 && $counts['observed_count'] >= 0 && $counts['finding_count'] >= 0 && $counts['examined_count'] <= 9007199254740991 && $counts['observed_count'] <= 9007199254740991 && $counts['finding_count'] <= 9007199254740991 && $counts['examined_count'] === $counts['observed_count'] + $counts['finding_count']; }

	/**
	 * Check the supplied string for valid UTF-8.
	 *
	 * @param string $value Raw value to validate.
	 */
	protected static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ); }

	/**
	 * Validate the raw UTC SQL timestamp without normalization.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	protected static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false; }
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * A walk that ends the page without writing it.
	 *
	 * @param string $reason Finite reason.
	 * @param string $state State.
	 * @return array{refusal:array<string,mixed>}
	 */
	protected static function refusal( string $reason, string $state = 'failed' ): array {
		return array( 'refusal' => self::failure( $reason, $state ) );
	}

	/**
	 * Construct a finite redacted failure without a session payload.
	 *
	 * @param string $reason Selected finite finding reason.
	 * @param string $state State.
	 * @return array{schema_version:int,state:'failed'|'unavailable'|'conflict',session:null,active_scan_ref:null,reason_code:string}
	 */
	protected static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'session'         => null,
			'active_scan_ref' => null,
			'reason_code'     => in_array( $reason, array( 'invalid_request', 'not_ready', 'conflict', 'transient_failure', 'directory_limit', 'traversal_depth_limit', 'entry_name_limit' ), true ) ? $reason : 'transient_failure',
		);
	}
}
