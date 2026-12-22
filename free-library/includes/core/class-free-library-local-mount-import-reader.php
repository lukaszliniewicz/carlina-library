<?php
/**
 * Detached two-pass reader for one protected local-mount import target.
 *
 * This declaration is intentionally require-only.  It accepts only a
 * path-free scan/entry request, asks the analysis store for the protected
 * local target, and keeps the resolved pathname in a short-lived in-process
 * receipt.  No pathname, locator, handle, credential, or policy decision is
 * transport-safe, persisted, logged, or returned as a diagnostic.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Read bounded bytes through one protected local-mount import target.
 */
final class Free_Library_Local_Mount_Import_Reader {
	/**
	 * Schema version declared by the reader boundary.
	 */
	public const SCHEMA_VERSION = 1;
	/**
	 * Maximum bytes requested in one stream read.
	 */
	public const READ_CHUNK_BYTES = 65536;
	/**
	 * Maximum byte count accepted for one import read.
	 */
	public const MAX_IMPORT_BYTES = 2147483648;
	/**
	 * Cooperative time budget checked between reader operations.
	 */
	public const COOPERATIVE_BUDGET_SECONDS = 120.0;
	/**
	 * Lifetime assigned to an in-process prehash receipt.
	 */
	public const RECEIPT_TTL_SECONDS = 300.0;
	/**
	 * Maximum number of active in-process receipts.
	 */
	public const MAX_ACTIVE_RECEIPTS = 8;

	/**
	 * Source configuration UUID used for target requests.
	 *
	 * @var string
	 */
	private $source_uuid;
	/**
	 * Configuration generation bound to this reader instance.
	 *
	 * @var int
	 */
	private $configuration_generation;
	/**
	 * Configured mount alias bound to this reader.
	 *
	 * @var string
	 */
	private $mount_alias;
	/**
	 * Validated mount allowlist used to resolve local targets.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;
	/**
	 * Store that provides the reviewed local analysis target.
	 *
	 * @var object
	 */
	private $analysis_store;
	/**
	 * Filesystem operation overrides used for local reads.
	 *
	 * @var array
	 * @phpstan-var array<string,callable>
	 */
	private $filesystem;
	/**
	 * Monotonic clock seam used for cooperative deadline checks.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Factory for opaque in-process receipt references.
	 *
	 * @var callable
	 */
	private $receipt_factory;
	/**
	 * In-process map of receipt tokens to protected target evidence.
	 *
	 * @var array
	 * @phpstan-var array<string,array<string,mixed>>
	 */
	private $receipts = array();

	/**
	 * Validate only the supplied dependencies. Construction performs no schema, database, policy, source,
	 * or filesystem operation.
	 *
	 * @param string                             $source_uuid UUID of the source configuration this reader serves.
	 * @param int                                $configuration_generation Configuration generation this reader is bound to.
	 * @param string                             $mount_alias Configured alias for the local mount.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Validated allowlist for protected local targets.
	 * @param object                             $analysis_store Store used to load the protected local analysis target.
	 * @param array                              $filesystem Native filesystem seams.
	 * @phpstan-param array<mixed,mixed> $filesystem
	 * @param mixed                              $clock Monotonic clock returning int/float.
	 * @param mixed                              $receipt_factory Opaque token factory for tests.
	 * @throws InvalidArgumentException When a reader dependency, clock, receipt factory, or filesystem seam is invalid.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, string $mount_alias, Free_Library_Local_Mount_Allowlist $allowlist, object $analysis_store, array $filesystem = array(), $clock = null, $receipt_factory = null ) {
		if ( ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $source_uuid ) || ! self::valid_positive_int( $configuration_generation ) || ! self::valid_alias( $mount_alias ) || ! method_exists( $analysis_store, 'load_local_analysis_target' ) ) {
			throw new InvalidArgumentException( 'Invalid local mount import reader dependency.' );
		}
		if ( null !== $clock && ! is_callable( $clock ) ) {
			throw new InvalidArgumentException( 'Invalid local mount import reader clock.' );
		}
		if ( null !== $receipt_factory && ! is_callable( $receipt_factory ) ) {
			throw new InvalidArgumentException( 'Invalid local mount import reader receipt factory.' );
		}

		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'fopen'          => 'fopen',
			'fread'          => 'fread',
			'fstat'          => 'fstat',
			'ftell'          => 'ftell',
			'fclose'         => 'fclose',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local mount import reader filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}

		$this->source_uuid              = $source_uuid;
		$this->configuration_generation = $configuration_generation;
		$this->mount_alias              = $mount_alias;
		$this->allowlist                = $allowlist;
		$this->analysis_store           = $analysis_store;
		$this->filesystem               = $defaults;
		$this->clock                    = is_callable( $clock ) ? $clock : static function (): float {
			return (float) hrtime( true ) / 1000000000;
		};
		$this->receipt_factory          = is_callable( $receipt_factory ) ? $receipt_factory : static function (): string {
			return bin2hex( random_bytes( 32 ) );
		};
	}

	/**
	 * Describe the internal boundary without advertising a transport surface.
	 *
	 * @return array The path-free declaration of the reader boundary.
	 * @phpstan-return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'posture'        => 'require_only_internal_trusted_import_reader',
			'transport_safe' => false,
			'passes'         => array( 'prehash', 'stream' ),
		);
	}

	/**
	 * Perform pass one: reprove the protected target, stream every byte, and compute the raw SHA-256
	 * storage-integrity digest. The returned prehash receipt is an in-process value only. Its opaque token
	 * indexes the resolved pathname held by this object; the pathname is never returned in the result.
	 *
	 * @param array $command Exact path-free scan/entry request.
	 * @phpstan-param array<string,mixed> $command
	 * @return array The first-pass result, including a path-free receipt when successful.
	 * @phpstan-return array<string,mixed>
	 */
	public function prehash( array $command ): array {
		$input = self::validate_command( $command );
		if ( null === $input ) {
			return self::prehash_failure( 'failed', 'invalid_request' );
		}

		$target_result = $this->load_target( $input );
		if ( 'ok' !== ( $target_result['state'] ?? null ) ) {
			return self::prehash_failure( $target_result['state'], $target_result['reason_code'] );
		}
		$target = $target_result['target'];
		if ( $target['scan_ref'] !== $input['scan_ref'] || $target['entry_fingerprint'] !== $input['entry_fingerprint'] ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		if ( $target['size_bytes'] < 1 || $target['size_bytes'] > self::MAX_IMPORT_BYTES ) {
			return self::prehash_failure( 'failed', 'invalid_request' );
		}

		$clock = $this->clock_now();
		if ( null === $clock || ! is_finite( $clock ) ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$deadline   = $clock + self::COOPERATIVE_BUDGET_SECONDS;
		$last_clock = $clock;
		if ( ! is_finite( $deadline ) ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}

		$resolved = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== $resolved['state'] ) {
			return self::prehash_failure( $resolved['state'], $resolved['reason_code'] );
		}
		if ( ! self::same_target_file( $target, $resolved['leaf_stat'] ) ) {
			return self::prehash_failure( 'conflict', 'conflict' );
		}
		$authority = array(
			'target'    => $target,
			'path'      => $resolved['path'],
			'root_stat' => $resolved['root_stat'],
			'leaf_stat' => $resolved['leaf_stat'],
		);

		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$this->filesystem_call( 'clearstatcache', true, $resolved['path'] );
		$handle = $this->filesystem_call( 'fopen', $resolved['path'], 'rb' );
		if ( ! is_resource( $handle ) ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$opened_stat = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
		}
		$opened_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( null === $opened_stat || 'ok' !== ( $opened_resolution['state'] ?? null ) || ! self::same_file_stat( $authority['leaf_stat'], $opened_stat ) || ! self::same_target_file( $target, $opened_stat ) || ! self::same_resolution( $authority, $opened_resolution ) ) {
			return $this->close_prehash_failure( $handle, 'conflict', 'conflict' );
		}

		$hash  = hash_init( 'sha256' );
		$count = 0;
		while ( $count < $target['size_bytes'] ) {
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
			}
			$requested = min( self::READ_CHUNK_BYTES, $target['size_bytes'] - $count );
			$chunk     = $this->filesystem_call( 'fread', $handle, $requested );
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
			}
			if ( ! is_string( $chunk ) || '' === $chunk || strlen( $chunk ) > $requested ) {
				return $this->close_prehash_failure( $handle, 'failed', false === $chunk ? 'transient_failure' : 'invalid_request' );
			}
			try {
				hash_update( $hash, $chunk );
			} catch ( Throwable $exception ) {
				return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
			}
			$count += strlen( $chunk );
		}
		$extra = $this->filesystem_call( 'fread', $handle, 1 );
		if ( false !== $extra && '' !== $extra ) {
			return $this->close_prehash_failure( $handle, 'failed', 'invalid_request' );
		}
		if ( false === $extra ) {
			return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
		}
		try {
			$digest = hash_final( $hash );
		} catch ( Throwable $exception ) {
			return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
		}

		$after_stat       = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		$after_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_prehash_failure( $handle, 'unavailable', 'transient_failure' );
		}
		if ( null === $after_stat || 'ok' !== ( $after_resolution['state'] ?? null ) || ! self::same_file_stat( $opened_stat, $after_stat ) || ! self::same_target_file( $target, $after_stat ) || ! self::same_resolution( $authority, $after_resolution ) ) {
			return $this->close_prehash_failure( $handle, 'conflict', 'conflict' );
		}
		if ( ! $this->close_handle( $handle ) ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$closed_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== ( $closed_resolution['state'] ?? null ) || ! self::same_resolution( $authority, $closed_resolution ) || ! self::same_target_file( $target, $closed_resolution['leaf_stat'] ) ) {
			return self::prehash_failure( 'conflict', 'conflict' );
		}
		if ( ! self::valid_fingerprint( $digest ) || $count !== $target['size_bytes'] ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}

		$issued_at = $this->clock_now();
		if ( null === $issued_at || $issued_at < $last_clock || $issued_at > $deadline ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$this->purge_receipts( $issued_at );
		if ( count( $this->receipts ) >= self::MAX_ACTIVE_RECEIPTS ) {
			return self::prehash_failure( 'unavailable', 'not_ready' );
		}
		$receipt_ref = $this->new_receipt_ref();
		if ( null === $receipt_ref ) {
			return self::prehash_failure( 'unavailable', 'transient_failure' );
		}
		$receipt                        = array(
			'schema_version' => self::SCHEMA_VERSION,
			'receipt_ref'    => $receipt_ref,
			'size_bytes'     => $count,
			'media_type'     => null,
			'integrity'      => $digest,
		);
		$this->receipts[ $receipt_ref ] = array(
			'receipt'           => $receipt,
			'issued_at'         => $issued_at,
			'target'            => $target,
			'path'              => $authority['path'],
			'root_stat'         => $authority['root_stat'],
			'leaf_stat'         => $authority['leaf_stat'],
			'scan_ref'          => $input['scan_ref'],
			'entry_fingerprint' => $input['entry_fingerprint'],
		);
		return self::prehash_success( $receipt );
	}

	/**
	 * Perform pass two for a receipt and expose the handle only to the trusted consumer callback. The
	 * callback receives the handle and immutable receipt metadata, and must return an exact success
	 * acknowledgement. Its result is deliberately not projected. The future handler must validate and
	 * retain its blob-store result inside the callback before returning the exact acknowledgement.
	 *
	 * @param array    $receipt Exact in-process prehash receipt.
	 * @phpstan-param array<string,mixed> $receipt
	 * @param callable $consumer Receives the open source handle and immutable receipt metadata, then returns an exact internal acknowledgement.
	 * @return array The second-pass result without projecting the consumer-specific value.
	 * @phpstan-return array<string,mixed>
	 */
	public function stream( array $receipt, callable $consumer ): array {
		$validated = self::validate_receipt( $receipt );
		if ( null === $validated ) {
			return self::stream_failure( 'failed', 'invalid_request' );
		}
		$receipt_clock = $this->clock_now();
		if ( null === $receipt_clock ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		$this->purge_receipts( $receipt_clock );
		if ( ! isset( $this->receipts[ $receipt['receipt_ref'] ] ) ) {
			return self::stream_failure( 'failed', 'invalid_request' );
		}
		$authority = $this->receipts[ $receipt['receipt_ref'] ];
		if ( $authority['receipt'] !== $receipt ) {
			return self::stream_failure( 'conflict', 'conflict' );
		}
		$target_result = $this->load_target(
			array(
				'schema_version'    => self::SCHEMA_VERSION,
				'scan_ref'          => $authority['scan_ref'],
				'entry_fingerprint' => $authority['entry_fingerprint'],
			)
		);
		if ( 'ok' !== ( $target_result['state'] ?? null ) ) {
			return self::stream_failure( $target_result['state'], $target_result['reason_code'] );
		}
		$target = $target_result['target'];
		if ( $target['scan_ref'] !== $authority['scan_ref'] || $target['entry_fingerprint'] !== $authority['entry_fingerprint'] ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		if ( ! self::same_target( $authority['target'], $target ) || $target['size_bytes'] < 1 || $target['size_bytes'] > self::MAX_IMPORT_BYTES ) {
			return self::stream_failure( 'conflict', 'conflict' );
		}

		$clock = $this->clock_now();
		if ( null === $clock || ! is_finite( $clock ) ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		$deadline   = $clock + self::COOPERATIVE_BUDGET_SECONDS;
		$last_clock = $clock;
		if ( ! is_finite( $deadline ) ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		$resolved = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== ( $resolved['state'] ?? null ) || ! self::same_resolution( $authority, $resolved ) || ! self::same_target_file( $target, $resolved['leaf_stat'] ) ) {
			return self::stream_failure( 'conflict', 'conflict' );
		}
		$this->filesystem_call( 'clearstatcache', true, $resolved['path'] );
		$handle = $this->filesystem_call( 'fopen', $resolved['path'], 'rb' );
		if ( ! is_resource( $handle ) ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		$opened_stat       = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		$opened_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( null === $opened_stat || 'ok' !== ( $opened_resolution['state'] ?? null ) || ! self::same_file_stat( $resolved['leaf_stat'], $opened_stat ) || ! self::same_target_file( $target, $opened_stat ) || ! self::same_resolution( $resolved, $opened_resolution ) ) {
			return $this->close_stream_failure( $handle, 'conflict', 'conflict' );
		}
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_stream_failure( $handle, 'unavailable', 'transient_failure' );
		}
		try {
			$consumer_result = call_user_func(
				$consumer,
				$handle,
				array(
					'schema_version' => self::SCHEMA_VERSION,
					'size_bytes'     => $receipt['size_bytes'],
					'media_type'     => $receipt['media_type'],
					'integrity'      => $receipt['integrity'],
				)
			);
		} catch ( Throwable $exception ) {
			return $this->close_stream_failure( $handle, 'failed', 'transient_failure' );
		}
		if ( ! self::is_open_handle( $handle ) ) {
			return self::stream_failure( 'failed', 'invalid_request' );
		}
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_stream_failure( $handle, 'unavailable', 'transient_failure' );
		}
		if ( ! self::valid_consumer_ack( $consumer_result, $receipt ) ) {
			return $this->close_stream_failure( $handle, 'failed', 'invalid_request' );
		}
		$position         = $this->filesystem_call( 'ftell', $handle );
		$extra            = $this->filesystem_call( 'fread', $handle, 1 );
		$after_stat       = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		$after_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_stream_failure( $handle, 'unavailable', 'transient_failure' );
		}
		if ( ! is_int( $position ) || $position !== $target['size_bytes'] || false === $extra || '' !== $extra || null === $after_stat || 'ok' !== ( $after_resolution['state'] ?? null ) || ! self::same_file_stat( $opened_stat, $after_stat ) || ! self::same_target_file( $target, $after_stat ) || ! self::same_resolution( $resolved, $after_resolution ) ) {
			return $this->close_stream_failure( $handle, 'conflict', 'conflict' );
		}
		if ( ! $this->close_handle( $handle ) ) {
			return self::stream_failure( 'unavailable', 'transient_failure' );
		}
		$closed_resolution = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== ( $closed_resolution['state'] ?? null ) || ! self::same_resolution( $resolved, $closed_resolution ) || ! self::same_target_file( $target, $closed_resolution['leaf_stat'] ) ) {
			return self::stream_failure( 'conflict', 'conflict' );
		}
		unset( $this->receipts[ $receipt['receipt_ref'] ] );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'consumed_bytes' => $target['size_bytes'],
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Load the protected local analysis target for one validated request.
	 *
	 * @param array $input Protected target request.
	 * @phpstan-param array<string,mixed> $input
	 * @return array The target-store result used by the reader, with no pathname in its public fields.
	 * @phpstan-return array<string,mixed>
	 */
	private function load_target( array $input ): array {
		try {
			$result = $this->analysis_store->load_local_analysis_target( $input );
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'target', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! is_string( $result['state'] ?? null ) || ! is_string( $result['reason_code'] ?? null ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		if ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && is_array( $result['target'] ?? null ) ) {
			$target = $this->validate_target( $result['target'] );
			return null === $target ? array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			) : array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
				'target'      => $target,
			);
		}
		if ( null !== ( $result['target'] ?? null ) || ! in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		return array(
			'state'       => $result['state'],
			'reason_code' => $result['reason_code'],
		);
	}

	/**
	 * Validate the protected local target returned by the analysis store.
	 *
	 * @param array $target Protected target candidate.
	 * @phpstan-param array<string,mixed> $target
	 * @return array|null Validated protected-target fields, or null when the record is malformed.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function validate_target( array $target ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'source_id', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'source_object_uuid', 'source_object_ref', 'size_bytes', 'etag_fingerprint' );
		if ( array_keys( $target ) !== $keys || self::SCHEMA_VERSION !== ( $target['schema_version'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $target['scan_ref'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $target['source_id'] ?? null ) || $this->source_uuid !== $target['source_id'] || ! self::valid_positive_int( $target['source_configuration_generation'] ?? null ) || $this->configuration_generation !== $target['source_configuration_generation'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['entry_fingerprint'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['entry_evidence_fingerprint'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $target['source_object_uuid'] ?? null ) || ! is_int( $target['size_bytes'] ?? null ) || $target['size_bytes'] < 1 || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['etag_fingerprint'] ?? null ) ) {
			return null;
		}
		$reference      = $target['source_object_ref'];
		$reference_keys = array( 'schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision' );
		if ( ! is_array( $reference ) || array_keys( $reference ) !== $reference_keys || self::SCHEMA_VERSION !== ( $reference['schema_version'] ?? null ) || ( $reference['source_id'] ?? null ) !== $this->source_uuid || ( $reference['source_configuration_generation'] ?? null ) !== $this->configuration_generation || 'source_locator' !== ( $reference['identity_kind'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $reference['identity_fingerprint'] ?? null ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $reference['locator_ref'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $reference['locator_fingerprint'] ?? null ) || ! self::valid_positive_int( $reference['observation_revision'] ?? null ) ) {
			return null;
		}
		$identity = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $reference['locator_ref'],
				'schema_version' => self::SCHEMA_VERSION,
				'source_id'      => $this->source_uuid,
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) || ! hash_equals( (string) ( $identity['fingerprint'] ?? '' ), $reference['identity_fingerprint'] ) || ! hash_equals( hash( 'sha256', $reference['locator_ref'] ), $reference['locator_fingerprint'] ) ) {
			return null;
		}
		return $target;
	}

	/**
	 * Validate the path-free reader command fields.
	 *
	 * @param array $command Reader command.
	 * @phpstan-param array<string,mixed> $command
	 * @return array|null Validated command fields, or null when the input is malformed.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_command( array $command ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'entry_fingerprint' );
		return array_keys( $command ) === $keys && self::SCHEMA_VERSION === ( $command['schema_version'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $command['scan_ref'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $command['entry_fingerprint'] ?? null ) ? $command : null;
	}

	/**
	 * Validate the in-process receipt fields before use.
	 *
	 * @param array $receipt In-process receipt.
	 * @phpstan-param array<string,mixed> $receipt
	 * @return array|null Validated receipt fields, or null when the input is malformed.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_receipt( array $receipt ): ?array {
		$keys = array( 'schema_version', 'receipt_ref', 'size_bytes', 'media_type', 'integrity' );
		if ( array_keys( $receipt ) !== $keys || self::SCHEMA_VERSION !== ( $receipt['schema_version'] ?? null ) || ! is_string( $receipt['receipt_ref'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $receipt['receipt_ref'] ) || ! is_int( $receipt['size_bytes'] ?? null ) || $receipt['size_bytes'] < 1 || $receipt['size_bytes'] > self::MAX_IMPORT_BYTES || null !== ( $receipt['media_type'] ?? null ) || ! self::valid_fingerprint( $receipt['integrity'] ?? null ) ) {
			return null;
		}
		return $receipt;
	}

	/**
	 * Validate the trusted consumer acknowledgement without interpreting the provider-specific result. The
	 * exact byte count and raw digest are reader-owned facts. The future handler must capture and validate
	 * its provider result before returning this acknowledgement.
	 *
	 * @param mixed $ack Acknowledgement returned by the trusted consumer callback.
	 * @param array $receipt Validated receipt for the stream operation.
	 * @phpstan-param array<string,mixed> $receipt
	 */
	private static function valid_consumer_ack( $ack, array $receipt ): bool {
		$keys = array( 'schema_version', 'state', 'consumed_bytes', 'integrity', 'reason_code' );
		return is_array( $ack ) && array_keys( $ack ) === $keys && self::SCHEMA_VERSION === ( $ack['schema_version'] ?? null ) && 'ok' === ( $ack['state'] ?? null ) && 'accepted' === ( $ack['reason_code'] ?? null ) && is_int( $ack['consumed_bytes'] ?? null ) && $ack['consumed_bytes'] === $receipt['size_bytes'] && self::valid_fingerprint( $ack['integrity'] ?? null ) && hash_equals( $receipt['integrity'], $ack['integrity'] );
	}

	/**
	 * Compare a target record with the current file stat.
	 *
	 * @param array $target Protected target.
	 * @phpstan-param array<string,mixed> $target
	 * @param mixed $stat Filesystem stat candidate.
	 */
	private static function same_target_file( array $target, $stat ): bool {
		$validated = self::validated_file_stat( $stat );
		return null !== $validated && $target['size_bytes'] === $validated['size'] && self::stat_fingerprint( $validated ) === $target['etag_fingerprint'];
	}

	/**
	 * Compare two protected target records.
	 *
	 * @param array $left First target.
	 * @phpstan-param array<string,mixed> $left
	 * @param array $right Second target.
	 * @phpstan-param array<string,mixed> $right
	 */
	private static function same_target( array $left, array $right ): bool {
		return $left === $right;
	}

	/**
	 * Compare two resolved target records.
	 *
	 * @param array $left First resolution.
	 * @phpstan-param array<string,mixed> $left
	 * @param array $right Second resolution.
	 * @phpstan-param array<string,mixed> $right
	 */
	private static function same_resolution( array $left, array $right ): bool {
		return isset( $left['path'], $right['path'] ) && $left['path'] === $right['path'] && self::same_root_stat( $left['root_stat'] ?? null, $right['root_stat'] ?? null ) && self::same_file_stat( $left['leaf_stat'] ?? array(), $right['leaf_stat'] ?? array() );
	}

	/**
	 * Compare the required identity fields in root stat records.
	 *
	 * @param mixed $left First root stat.
	 * @param mixed $right Second root stat.
	 */
	private static function same_root_stat( $left, $right ): bool {
		return self::validated_root_stat( $left ) === self::validated_root_stat( $right ) && null !== self::validated_root_stat( $left );
	}

	/**
	 * Compare the required identity and size fields in file stat records.
	 *
	 * @param mixed $left First file stat.
	 * @param mixed $right Second file stat.
	 */
	private static function same_file_stat( $left, $right ): bool {
		return self::validated_file_stat( $left ) === self::validated_file_stat( $right ) && null !== self::validated_file_stat( $left );
	}

	/**
	 * Return required root stat fields when the candidate is valid.
	 *
	 * @param mixed $candidate Root stat candidate.
	 * @return array|null Required integer root-stat fields, or null when invalid.
	 * @phpstan-return array<string,int>|null
	 */
	private static function validated_root_stat( $candidate ): ?array {
		if ( ! is_array( $candidate ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'dev', 'ino', 'mode' ) as $field ) {
			if ( ! array_key_exists( $field, $candidate ) || ! is_int( $candidate[ $field ] ) || $candidate[ $field ] < 0 ) {
				return null;
			}
			$out[ $field ] = $candidate[ $field ];
		}
		return 0040000 === ( $out['mode'] & 0170000 ) ? $out : null;
	}

	/**
	 * Return required file stat fields when the candidate is valid.
	 *
	 * @param mixed $candidate File stat candidate.
	 * @return array|null Required integer file-stat fields, or null when invalid.
	 * @phpstan-return array<string,int>|null
	 */
	private static function validated_file_stat( $candidate ): ?array {
		if ( ! is_array( $candidate ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
			if ( ! array_key_exists( $field, $candidate ) || ! is_int( $candidate[ $field ] ) || $candidate[ $field ] < 0 ) {
				return null;
			}
			$out[ $field ] = $candidate[ $field ];
		}
		return 0100000 === ( $out['mode'] & 0170000 ) ? $out : null;
	}

	/**
	 * Build a stable fingerprint from the accepted stat fields.
	 *
	 * @param array $stat Validated stat fields used to build the fingerprint.
	 * @phpstan-param array<string,int> $stat
	 */
	private static function stat_fingerprint( array $stat ): ?string {
		// The device number of a network or stacked file system changes at each mount.
		unset( $stat['dev'] );
		$encoded = Free_Library_Source_Canonical_JSON::encode( $stat );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? hash( 'sha256', (string) $encoded['payload'] ) : null;
	}

	/**
	 * Resolve a validated root-relative locator and inspect the file metadata.
	 *
	 * @param string $locator Protected root-relative locator.
	 * @param float  $deadline Cooperative monotonic deadline for this resolution.
	 * @param float  $last_clock Reference to the last accepted monotonic clock value.
	 * @return array Resolved file evidence and status for the validated locator.
	 * @phpstan-return array<string,mixed>
	 */
	private function resolve_file( string $locator, float $deadline, float &$last_clock ): array {
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		try {
			$resolved = $this->allowlist->resolve_file( $this->mount_alias, $locator );
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		if ( 'ok' !== ( $resolved['state'] ?? null ) || 'accepted' !== ( $resolved['reason_code'] ?? null ) || ! is_string( $resolved['path'] ?? null ) || ! self::valid_absolute_path( $resolved['path'] ) ) {
			if ( 'conflict' === ( $resolved['state'] ?? null ) && 'conflict' === ( $resolved['reason_code'] ?? null ) ) {
				return array(
					'state'       => 'conflict',
					'reason_code' => 'conflict',
				);
			}
			return array(
				'state'       => 'unavailable',
				'reason_code' => in_array( $resolved['reason_code'] ?? null, array( 'not_found', 'not_ready' ), true ) ? $resolved['reason_code'] : 'transient_failure',
			);
		}
		$root_stat = self::validated_root_stat( $resolved['root_stat'] ?? null );
		$leaf_stat = self::validated_file_stat( $resolved['leaf_stat'] ?? null );
		return null === $root_stat || null === $leaf_stat ? array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
		) : array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'path'        => $resolved['path'],
			'root_stat'   => $root_stat,
			'leaf_stat'   => $leaf_stat,
		);
	}

	/**
	 * Read and validate one sample from the monotonic clock seam.
	 *
	 * @return float|null A monotonic clock sample, or null when the seam fails or returns an invalid value.
	 */
	private function clock_now(): ?float {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		$value = (float) $value;
		return is_finite( $value ) ? $value : null;
	}

	/**
	 * Check the cooperative deadline using the monotonic clock seam.
	 *
	 * @param float $deadline Cooperative monotonic deadline for this operation.
	 * @param float $last_clock Reference to the last accepted monotonic clock value.
	 * @phpstan-impure
	 */
	private function within_deadline( float $deadline, float &$last_clock ): bool {
		$now = $this->clock_now();
		if ( null === $now || $now < $last_clock || $now > $deadline ) {
			return false;
		}
		$last_clock = $now;
		return true;
	}

	/**
	 * Request and validate an opaque in-process receipt reference.
	 *
	 * @return string|null An opaque receipt reference, or null when the factory fails or returns an invalid value.
	 */
	private function new_receipt_ref(): ?string {
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			try {
				$value = call_user_func( $this->receipt_factory );
			} catch ( Throwable $exception ) {
				return null;
			}
			if ( is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ) && ! isset( $this->receipts[ $value ] ) ) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * Expire abandoned privileged receipts before issuing or consuming one.
	 *
	 * @param float $now Current monotonic time used to expire receipts.
	 */
	private function purge_receipts( float $now ): void {
		foreach ( $this->receipts as $receipt_ref => $authority ) {
			$issued_at = $authority['issued_at'] ?? null;
			if ( ! is_float( $issued_at ) || $issued_at > $now || $now - $issued_at > self::RECEIPT_TTL_SECONDS ) {
				unset( $this->receipts[ $receipt_ref ] );
			}
		}
	}

	/**
	 * Invoke the configured filesystem seam with the supplied arguments.
	 *
	 * @param string $name Filesystem seam name.
	 * @param mixed  ...$arguments Native call arguments.
	 * @return mixed The seam result, or false when the operation throws.
	 */
	private function filesystem_call( string $name, ...$arguments ) {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native read failures become finite path-free results.
			return @call_user_func_array( $this->filesystem[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Close an open handle through the configured filesystem seam.
	 *
	 * @param resource $handle Resource to close when it is open.
	 */
	private function close_handle( $handle ): bool {
		return true === $this->filesystem_call( 'fclose', $handle );
	}

	/**
	 * Check whether a value is an open resource.
	 *
	 * @param mixed $handle Value to check for an open resource.
	 */
	private static function is_open_handle( $handle ): bool {
		return is_resource( $handle );
	}

	/**
	 * Close the source handle and build a pass-one failure result.
	 *
	 * @param resource $handle Open source handle.
	 * @param string   $state Finite first-pass failure state.
	 * @param string   $reason Finite first-pass failure reason code.
	 * @return array The first-pass failure result after handle cleanup.
	 * @phpstan-return array<string,mixed>
	 */
	private function close_prehash_failure( $handle, string $state, string $reason ): array {
		$this->close_handle( $handle );
		return self::prehash_failure( $state, $reason );
	}

	/**
	 * Close the source handle and build a pass-two failure result.
	 *
	 * @param resource $handle Open source handle.
	 * @param string   $state Finite second-pass failure state.
	 * @param string   $reason Finite second-pass failure reason code.
	 * @return array The second-pass failure result after handle cleanup.
	 * @phpstan-return array<string,mixed>
	 */
	private function close_stream_failure( $handle, string $state, string $reason ): array {
		$this->close_handle( $handle );
		return self::stream_failure( $state, $reason );
	}

	/**
	 * Build the success result for a completed first-pass read.
	 *
	 * @param array $receipt Valid receipt.
	 * @phpstan-param array<string,mixed> $receipt
	 * @return array The first-pass success result with its path-free receipt fields.
	 * @phpstan-return array<string,mixed>
	 */
	private static function prehash_success( array $receipt ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'prehash'        => $receipt,
			'reason_code'    => 'accepted',
		); }
	/**
	 * Build the stable result for a failed first-pass read.
	 *
	 * @param string $state Finite first-pass result state.
	 * @param string $reason Finite first-pass reason code.
	 * @return array The first-pass failure state and reason fields.
	 * @phpstan-return array<string,mixed>
	 */
	private static function prehash_failure( string $state, string $reason ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'unavailable',
			'prehash'        => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ? $reason : 'transient_failure',
		); }
	/**
	 * Build the stable result for a failed second-pass read.
	 *
	 * @param string $state Finite second-pass result state.
	 * @param string $reason Finite second-pass reason code.
	 * @return array The second-pass failure state and reason fields.
	 * @phpstan-return array<string,mixed>
	 */
	private static function stream_failure( string $state, string $reason ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'unavailable',
			'consumed_bytes' => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ? $reason : 'transient_failure',
		); }

	/**
	 * Check whether a value is a positive integer.
	 *
	 * @param mixed $value Value to check for a positive integer.
	 */
	private static function valid_positive_int( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991; }
	/**
	 * Validate a lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Fingerprint value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Validate a configured mount-alias token.
	 *
	 * @param mixed $value Mount-alias value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value ); }
	/**
	 * Check the reader-specific lexical rules for an absolute path.
	 *
	 * @param mixed $value Absolute path value to validate.
	 */
	private static function valid_absolute_path( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || '/' !== $value[0] || strlen( $value ) > Free_Library_Local_Mount_Allowlist::MAX_PATH_BYTES || false !== strpos( $value, "\0" ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		if ( '/' === $value ) {
			return true;
		}
		if ( '/' === substr( $value, -1 ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $value, 1 ) ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return false;
			}
		}
		return true;
	}
}
