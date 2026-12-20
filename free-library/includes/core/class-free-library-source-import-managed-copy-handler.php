<?php
/**
 * Require-only, trusted in-process composition for one reviewed managed copy.
 *
 * It is deliberately not a route, job, cron, CLI, or runtime registration.
 * Database transitions finish before source or blob I/O, and a physically
 * published blob is never forgotten merely because trailing source proof fails.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Managed_Blob_Stat_Probe', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-blob-stat-probe.php';
}

/**
 * Coordinate one reviewed managed-copy lifecycle through injected dependencies.
 */
final class Free_Library_Source_Import_Managed_Copy_Handler {
	const SCHEMA_VERSION = 1;
	const MAX_REVISION   = 4;

	/**
	 * Journal used for managed-copy application transitions.
	 *
	 * @var object
	 */
	private $journal;

	/**
	 * Source readers indexed by source UUID and configuration generation.
	 *
	 * @var array<string,object>
	 */
	private $readers;

	/**
	 * Construction is dependency-only and performs no schema, source, or store I/O.
	 *
	 * @param object              $journal Trusted application journal.
	 * @param array<string,mixed> $readers Server-configured source-generation readers.
	 * @throws InvalidArgumentException When a required dependency lacks the supported methods.
	 */
	public function __construct( object $journal, array $readers ) {
		if ( ! method_exists( $journal, 'begin_copy' ) || ! method_exists( $journal, 'load_copy_authority' ) || ! method_exists( $journal, 'record_blob_ready' ) || ! method_exists( $journal, 'finalize_binding' ) ) {
			throw new InvalidArgumentException( 'Invalid managed copy journal.' );
		}
		foreach ( $readers as $key => $reader ) {
			if ( ! self::valid_reader_key( $key ) || ! is_object( $reader ) || ! method_exists( $reader, 'prehash' ) || ! method_exists( $reader, 'stream' ) ) {
				throw new InvalidArgumentException( 'Invalid managed copy reader.' );
			}
		}
		$this->journal = $journal;
		$this->readers = $readers;
	}

	/**
	 * Describe the handler schema and its require-only posture.
	 *
	 * @return array<string,mixed> The finite schema and posture descriptor.
	 */
	public static function schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'posture'              => 'require_only_trusted_managed_copy_composition',
			'transport_safe'       => false,
			'runtime_registration' => false,
		);
	}

	/**
	 * Execute or resume one exact application revision.
	 *
	 * @param array<string,mixed> $request Exact internal request.
	 * @param mixed               $actor Authenticated actor supplied out-of-band.
	 * @return array<string,mixed> Finite result descriptor for the application operation.
	 */
	public function execute( array $request, $actor ): array {
		if ( ! self::valid_actor( $actor ) || ! self::valid_request( $request ) ) {
			return self::result( 'failed', null, null, 'invalid_request' );
		}

		if ( 1 === $request['expected_revision'] ) {
			$started = $this->call_journal( 'begin_copy', $request, $actor );
			if ( ! self::journal_success( $started, 'copying', 2 ) ) {
				return self::from_journal( $started );
			}
			$request['expected_revision'] = 2;
		}

		$loaded = $this->load_authority( $request, $actor );
		if ( 'recovery_required' === $loaded['state'] ) {
			$recovery = $loaded['authority'];
			return $this->recover_known_blob(
				$recovery['application'],
				$recovery['managed_blob_ref'],
				$recovery['stat_probe'],
				$loaded['reason_code']
			);
		}
		if ( 'ok' !== $loaded['state'] ) {
			return $loaded['result'];
		}
		$authority   = $loaded['authority'];
		$application = $authority['application'];
		$known_blob  = $authority['managed_blob_ref'];

		if ( is_array( $known_blob ) ) {
			return $this->checkpoint_known_blob( $application, $known_blob, $actor, $authority['store'], true, 'accepted' );
		}
		if ( 'copying' !== $application['lifecycle_state'] || 2 !== $application['revision'] ) {
			return self::result( 'conflict', $application, null, 'conflict' );
		}

		$reader_key = $authority['source_uuid'] . ':' . $authority['source_configuration_generation'];
		$reader     = $this->readers[ $reader_key ] ?? null;
		if ( ! is_object( $reader ) ) {
			return self::result( 'unavailable', $application, null, 'not_ready' );
		}

		try {
			$prehash_result = $reader->prehash(
				array(
					'schema_version'    => self::SCHEMA_VERSION,
					'scan_ref'          => $authority['scan_ref'],
					'entry_fingerprint' => $authority['entry_fingerprint'],
				)
			);
		} catch ( Throwable $exception ) {
			return self::result( 'unavailable', $application, null, 'transient_failure' );
		}
		$prehash = self::parse_prehash_result( $prehash_result );
		if ( 'ok' !== $prehash['state'] ) {
			return self::result( $prehash['state'], $application, null, $prehash['reason_code'] );
		}

		/*
		 * The prehash may consume the full two-gigabyte ceiling. Reprove every
		 * application/source/policy/store fact after it and immediately before the
		 * provider can mutate durable state.
		 */
		$fresh = $this->load_authority( $request, $actor );
		if ( 'recovery_required' === $fresh['state'] ) {
			$recovery = $fresh['authority'];
			return $this->recover_known_blob(
				$recovery['application'],
				$recovery['managed_blob_ref'],
				$recovery['stat_probe'],
				$fresh['reason_code']
			);
		}
		if ( 'ok' !== $fresh['state'] ) {
			return $fresh['result'];
		}
		$fresh_authority = $fresh['authority'];
		if ( is_array( $fresh_authority['managed_blob_ref'] ) ) {
			return $this->checkpoint_known_blob( $fresh_authority['application'], $fresh_authority['managed_blob_ref'], $actor, $fresh_authority['store'], true, 'accepted' );
		}
		if ( ! self::same_copy_authority( $authority, $fresh_authority ) ) {
			return self::result( 'conflict', $fresh_authority['application'], null, 'conflict' );
		}
		$authority   = $fresh_authority;
		$application = $authority['application'];
		$published   = null;

		try {
			$stream_result = $reader->stream(
				$prehash['prehash'],
				function ( $handle, array $metadata ) use ( $authority, $prehash, &$published ): array {
					if ( ! self::valid_stream_metadata( $metadata, $prehash['prehash'] ) ) {
						throw new RuntimeException( 'Invalid managed copy stream metadata.' );
					}
					$put       = $authority['store']->put(
						array(
							'schema_version'          => self::SCHEMA_VERSION,
							'content_handle'          => $handle,
							'media_type'              => null,
							'size_bytes'              => $metadata['size_bytes'],
							'integrity'               => $metadata['integrity'],
							'idempotency_fingerprint' => $authority['application_fingerprint'],
						)
					);
					$available = self::available_blob_from_store_result( $put );
					if ( is_array( $available ) ) {
						$published = $available;
					}
					if ( ! self::store_success( $put, $metadata['integrity'] ) ) {
						throw new RuntimeException( 'Managed blob put failed.' );
					}
					return array(
						'schema_version' => self::SCHEMA_VERSION,
						'state'          => 'ok',
						'consumed_bytes' => $metadata['size_bytes'],
						'integrity'      => $metadata['integrity'],
						'reason_code'    => 'accepted',
					);
				}
			);
		} catch ( Throwable $exception ) {
			$stream_result = array();
		}

		$stream = self::parse_stream_result( $stream_result, $prehash['prehash']['size_bytes'] );
		if ( ! is_array( $published ) ) {
			return 'ok' === $stream['state']
				? self::result( 'unavailable', $application, null, 'transient_failure' )
				: self::result( $stream['state'], $application, null, $stream['reason_code'] );
		}

		/*
		 * Publication is now durable provider state. A failed trailing source
		 * reproof may checkpoint that exact blob, but it must not materialize the
		 * catalogue binding until a later clean retry reproves authority.
		 */
		$stream_ok = 'ok' === $stream['state'];
		return $this->checkpoint_known_blob(
			$application,
			$published,
			$actor,
			$authority['store'],
			$stream_ok,
			$stream_ok ? 'accepted' : $stream['reason_code']
		);
	}

	/**
	 * Stat, checkpoint, and optionally finalize one exact known published blob.
	 *
	 * @param array<string,mixed> $application Application descriptor being checked or returned.
	 * @param array<string,mixed> $blob Managed blob reference to check.
	 * @param mixed               $actor Authenticated actor supplied out of band.
	 * @param object              $store Blob-store object used for the stat operation.
	 * @param bool                $allow_finalize Whether this call may finalize the binding.
	 * @param string              $failure_reason Finite reason to report when finalization is not allowed.
	 * @return array<string,mixed> Finite result descriptor after stat and journal handling.
	 */
	private function checkpoint_known_blob( array $application, array $blob, $actor, object $store, bool $allow_finalize, string $failure_reason ): array {
		if ( ! $this->stat_matches( $store, $blob ) ) {
			return self::result( 'recovery_required', $application, $blob, 'transient_failure' );
		}

		if ( 'copying' === $application['lifecycle_state'] && 2 === $application['revision'] ) {
			$recorded = $this->call_journal(
				'record_blob_ready',
				array(
					'schema_version'    => self::SCHEMA_VERSION,
					'application_ref'   => $application['application_ref'],
					'expected_revision' => 2,
					'managed_blob_ref'  => $blob,
				),
				$actor
			);
			if ( ! self::journal_success( $recorded, 'blob_ready', 3 ) ) {
				return self::result( 'recovery_required', $application, $blob, self::journal_failure_reason( $recorded ) );
			}
			$application = $recorded['application'];
		}

		if ( ! $allow_finalize ) {
			return self::result( 'recovery_required', $application, $blob, self::finite_reason( $failure_reason ) );
		}
		if ( 'applied' === $application['lifecycle_state'] && 4 === $application['revision'] ) {
			return self::result( 'ok', $application, $blob, 'accepted' );
		}
		if ( 'blob_ready' !== $application['lifecycle_state'] || 3 !== $application['revision'] ) {
			return self::result( 'conflict', $application, $blob, 'conflict' );
		}

		/*
		 * Re-stat after the blob-ready database transition, immediately before the
		 * final journal transaction materializes the binding.
		 */
		if ( ! $this->stat_matches( $store, $blob ) ) {
			return self::result( 'recovery_required', $application, $blob, 'transient_failure' );
		}
		$finalized = $this->call_journal(
			'finalize_binding',
			array(
				'schema_version'    => self::SCHEMA_VERSION,
				'application_ref'   => $application['application_ref'],
				'expected_revision' => 3,
				'managed_blob_ref'  => $blob,
			),
			$actor
		);
		return self::journal_success( $finalized, 'applied', 4 )
			? self::result( 'ok', $finalized['application'], $blob, 'accepted' )
			: self::result( 'recovery_required', $application, $blob, self::journal_failure_reason( $finalized ) );
	}

	/**
	 * Reconfirm an exact application-keyed durable blob without granting a
	 * lifecycle transition after current source/import authority has drifted.
	 *
	 * @param array<string,mixed>                  $application Application descriptor being checked or returned.
	 * @param array<string,mixed>                  $blob Managed blob reference to check.
	 * @param Free_Library_Managed_Blob_Stat_Probe $stat_probe Probe used to stat the known managed blob.
	 * @param string                               $reason Reason code to validate or return.
	 * @return array<string,mixed> Recovery-required result for the known blob.
	 */
	private function recover_known_blob( array $application, array $blob, Free_Library_Managed_Blob_Stat_Probe $stat_probe, string $reason ): array {
		return self::probe_matches( $stat_probe, $blob )
			? self::result( 'recovery_required', $application, $blob, self::finite_reason( $reason ) )
			: self::result( 'recovery_required', $application, $blob, 'transient_failure' );
	}

	/**
	 * Load and validate the journal authority for this request.
	 *
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @param mixed               $actor Authenticated actor supplied out of band.
	 * @return array<string,mixed> Validated authority state and its associated result data.
	 */
	private function load_authority( array $request, $actor ): array {
		try {
			$result = $this->journal->load_copy_authority( $request, $actor );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'unavailable',
				'result' => self::result( 'unavailable', null, null, 'transient_failure' ),
			);
		}
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'authority', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return array(
				'state'  => 'unavailable',
				'result' => self::result( 'unavailable', null, null, 'transient_failure' ),
			);
		}
		if ( 'recovery_required' === ( $result['state'] ?? null ) ) {
			if ( ! self::valid_recovery_authority( $result['authority'] ?? null, $request ) || ! in_array( $result['reason_code'] ?? null, array( 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ) {
				return array(
					'state'  => 'unavailable',
					'result' => self::result( 'unavailable', null, null, 'transient_failure' ),
				);
			}
			return array(
				'state'       => 'recovery_required',
				'authority'   => $result['authority'],
				'reason_code' => $result['reason_code'],
			);
		}
		if ( 'ok' !== ( $result['state'] ?? null ) ) {
			if ( null !== ( $result['authority'] ?? null ) || ! in_array( $result['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true ) || ! self::finite_reason_value( $result['reason_code'] ?? null ) || 'accepted' === $result['reason_code'] ) {
				return array(
					'state'  => 'unavailable',
					'result' => self::result( 'unavailable', null, null, 'transient_failure' ),
				);
			}
			return array(
				'state'  => $result['state'],
				'result' => self::result( $result['state'], null, null, $result['reason_code'] ),
			);
		}
		$authority = $result['authority'] ?? null;
		if ( 'accepted' !== ( $result['reason_code'] ?? null ) || ! self::valid_authority( $authority, $request ) ) {
			return array(
				'state'  => 'unavailable',
				'result' => self::result( 'unavailable', null, null, 'transient_failure' ),
			);
		}
		return array(
			'state'     => 'ok',
			'authority' => $authority,
		);
	}

	/**
	 * Check the store result against the exact blob reference.
	 *
	 * @param object              $store Blob-store object used for the stat operation.
	 * @param array<string,mixed> $blob Managed blob reference to check.
	 * @phpstan-impure
	 * @return bool Whether the store reported the exact blob and integrity.
	 */
	private function stat_matches( object $store, array $blob ): bool {
		try {
			$stat = $store->stat( $blob );
		} catch ( Throwable $exception ) {
			return false;
		}
		return self::store_success( $stat, $blob['integrity']['fingerprint'] ) && $stat['managed_blob_ref'] === $blob;
	}

	/**
	 * Call a journal method and return its array result.
	 *
	 * @param string              $method Journal method name to invoke.
	 * @param array<string,mixed> $command Command data passed to the journal method.
	 * @param mixed               $actor Authenticated actor supplied out of band.
	 * @return array<string,mixed> Array result returned by the journal method.
	 */
	private function call_journal( string $method, array $command, $actor ): array {
		try {
			$result = $this->journal->{$method}( $command, $actor );
			return is_array( $result ) ? $result : array();
		} catch ( Throwable $exception ) {
			return array();
		}
	}

	/**
	 * Validate the current journal authority for the request.
	 *
	 * @param mixed               $authority Journal authority value to validate.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether the journal authority matches the request.
	 */
	private static function valid_authority( $authority, array $request ): bool {
		$keys = array( 'application', 'application_fingerprint', 'scan_ref', 'entry_fingerprint', 'source_uuid', 'source_configuration_generation', 'store', 'managed_blob_ref' );
		return is_array( $authority )
			&& array_keys( $authority ) === $keys
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $authority['application'] ?? null )
			&& $authority['application']['application_ref'] === $request['application_ref']
			&& $authority['application']['revision'] === $request['expected_revision']
			&& self::valid_fingerprint( $authority['application_fingerprint'] ?? null )
			&& self::valid_scan_ref( $authority['scan_ref'] ?? null )
			&& self::valid_fingerprint( $authority['entry_fingerprint'] ?? null )
			&& self::valid_uuid( $authority['source_uuid'] ?? null )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authority['source_configuration_generation'] ?? null )
			&& is_object( $authority['store'] ?? null )
			&& method_exists( $authority['store'], 'put' )
			&& method_exists( $authority['store'], 'stat' )
			&& ( null === ( $authority['managed_blob_ref'] ?? null ) || self::valid_blob( $authority['managed_blob_ref'] ) );
	}

	/**
	 * Validate recovery authority for the request.
	 *
	 * @param mixed               $authority Journal authority value to validate.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether recovery authority has the required shape and values.
	 */
	private static function valid_recovery_authority( $authority, array $request ): bool {
		return is_array( $authority )
			&& array_keys( $authority ) === array( 'application', 'stat_probe', 'managed_blob_ref' )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $authority['application'] ?? null )
			&& $authority['application']['application_ref'] === $request['application_ref']
			&& $authority['application']['revision'] === $request['expected_revision']
			&& ( $authority['stat_probe'] ?? null ) instanceof Free_Library_Managed_Blob_Stat_Probe
			&& self::valid_blob( $authority['managed_blob_ref'] ?? null );
	}

	/**
	 * Check the stat probe result against the exact blob reference.
	 *
	 * @param Free_Library_Managed_Blob_Stat_Probe $stat_probe Probe used to stat the known managed blob.
	 * @param array<string,mixed>                  $blob Managed blob reference to check.
	 * @phpstan-impure
	 * @return bool Whether the stat probe reported the exact blob and integrity.
	 */
	private static function probe_matches( Free_Library_Managed_Blob_Stat_Probe $stat_probe, array $blob ): bool {
		try {
			$stat = $stat_probe->stat( $blob );
		} catch ( Throwable $exception ) {
			return false;
		}
		return self::store_success( $stat, $blob['integrity']['fingerprint'] ) && $stat['managed_blob_ref'] === $blob;
	}

	/**
	 * Compare the authority snapshots surrounding source work.
	 *
	 * @param array<string,mixed> $before Authority snapshot captured before source work.
	 * @param array<string,mixed> $after Authority snapshot captured after source work.
	 * @return bool Whether the two authority snapshots match.
	 */
	private static function same_copy_authority( array $before, array $after ): bool {
		return $before['application'] === $after['application']
			&& hash_equals( $before['application_fingerprint'], $after['application_fingerprint'] )
			&& $before['scan_ref'] === $after['scan_ref']
			&& hash_equals( $before['entry_fingerprint'], $after['entry_fingerprint'] )
			&& $before['source_uuid'] === $after['source_uuid']
			&& $before['source_configuration_generation'] === $after['source_configuration_generation']
			&& $before['store'] === $after['store']
			&& null === $before['managed_blob_ref']
			&& null === $after['managed_blob_ref'];
	}

	/**
	 * Validate and normalize a source prehash result.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @return array<string,mixed> Normalized prehash result fields.
	 */
	private static function parse_prehash_result( $result ): array {
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'prehash', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return array(
				'state'       => 'unavailable',
				'prehash'     => null,
				'reason_code' => 'transient_failure',
			);
		}
		if ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && self::valid_prehash( $result['prehash'] ?? null ) ) {
			return $result;
		}
		if ( in_array( $result['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true ) && null === ( $result['prehash'] ?? null ) && self::finite_reason_value( $result['reason_code'] ?? null ) && 'accepted' !== $result['reason_code'] ) {
			return $result;
		}
		return array(
			'state'       => 'unavailable',
			'prehash'     => null,
			'reason_code' => 'transient_failure',
		);
	}

	/**
	 * Validate and normalize a source stream result.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @param int   $size Expected source byte count.
	 * @return array<string,mixed> Normalized stream result fields.
	 */
	private static function parse_stream_result( $result, int $size ): array {
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'consumed_bytes', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return array(
				'state'          => 'unavailable',
				'consumed_bytes' => null,
				'reason_code'    => 'transient_failure',
			);
		}
		if ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && ( $result['consumed_bytes'] ?? null ) === $size ) {
			return $result;
		}
		if ( in_array( $result['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true ) && null === ( $result['consumed_bytes'] ?? null ) && self::finite_reason_value( $result['reason_code'] ?? null ) && 'accepted' !== $result['reason_code'] ) {
			return $result;
		}
		return array(
			'state'          => 'unavailable',
			'consumed_bytes' => null,
			'reason_code'    => 'transient_failure',
		);
	}

	/**
	 * Validate the prehash descriptor fields and limits.
	 *
	 * @param mixed $prehash Prehash descriptor to validate.
	 * @return bool Whether the descriptor has the accepted fields and values.
	 */
	private static function valid_prehash( $prehash ): bool {
		return is_array( $prehash )
			&& array_keys( $prehash ) === array( 'schema_version', 'receipt_ref', 'size_bytes', 'media_type', 'integrity' )
			&& self::SCHEMA_VERSION === ( $prehash['schema_version'] ?? null )
			&& self::valid_fingerprint( $prehash['receipt_ref'] ?? null )
			&& is_int( $prehash['size_bytes'] ?? null )
			&& $prehash['size_bytes'] > 0
			&& $prehash['size_bytes'] <= 2147483648
			&& null === ( $prehash['media_type'] ?? null )
			&& self::valid_fingerprint( $prehash['integrity'] ?? null );
	}

	/**
	 * Check stream metadata against the accepted prehash.
	 *
	 * @param array<string,mixed> $metadata Source stream metadata to validate.
	 * @param array<string,mixed> $prehash Prehash descriptor to validate.
	 * @return bool Whether stream metadata matches the prehash.
	 */
	private static function valid_stream_metadata( array $metadata, array $prehash ): bool {
		return array_keys( $metadata ) === array( 'schema_version', 'size_bytes', 'media_type', 'integrity' )
			&& self::SCHEMA_VERSION === ( $metadata['schema_version'] ?? null )
			&& $metadata['size_bytes'] === $prehash['size_bytes']
			&& null === ( $metadata['media_type'] ?? null )
			&& is_string( $metadata['integrity'] ?? null )
			&& hash_equals( $prehash['integrity'], $metadata['integrity'] );
	}

	/**
	 * Extract a valid blob reference from a store result.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @return array<string,mixed>|null Valid blob reference, or null when none is available.
	 */
	private static function available_blob_from_store_result( $result ): ?array {
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'forbidden', 'transient_failure', 'permanent_failure', 'quarantined' );
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'managed_blob_ref', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, array( 'ok', 'failed', 'conflict', 'unavailable' ), true ) || ! in_array( $result['reason_code'] ?? null, $reasons, true ) ) {
			return null;
		}
		return self::valid_blob( $result['managed_blob_ref'] ?? null ) ? $result['managed_blob_ref'] : null;
	}

	/**
	 * Check the store result and expected integrity fingerprint.
	 *
	 * @param mixed  $result Dependency result to validate or normalize.
	 * @param string $integrity Expected integrity fingerprint.
	 * @return bool Whether the store accepted the expected integrity.
	 */
	private static function store_success( $result, string $integrity ): bool {
		$blob = self::available_blob_from_store_result( $result );
		return is_array( $blob )
			&& 'ok' === $result['state']
			&& 'accepted' === $result['reason_code']
			&& hash_equals( $integrity, $blob['integrity']['fingerprint'] );
	}

	/**
	 * Check the journal state and application revision.
	 *
	 * @param mixed  $result Dependency result to validate or normalize.
	 * @param string $state Expected or returned lifecycle state.
	 * @param int    $revision Expected application revision.
	 * @return bool Whether the journal reports the expected state and revision.
	 */
	private static function journal_success( $result, string $state, int $revision ): bool {
		return is_array( $result )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_result( $result )
			&& 'ok' === $result['state']
			&& $state === $result['application']['lifecycle_state']
			&& $revision === $result['application']['revision'];
	}

	/**
	 * Return a finite failure reason from a journal result.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @return string Finite non-success reason from the journal result.
	 */
	private static function journal_failure_reason( $result ): string {
		return is_array( $result ) && isset( $result['reason_code'] ) && self::finite_reason_value( $result['reason_code'] ) && 'accepted' !== $result['reason_code'] ? $result['reason_code'] : 'transient_failure';
	}

	/**
	 * Convert a journal result to the handler result descriptor.
	 *
	 * @param mixed $result Dependency result to validate or normalize.
	 * @return array<string,mixed> Handler result descriptor derived from the journal result.
	 */
	private static function from_journal( $result ): array {
		if ( is_array( $result ) && Free_Library_Source_Import_Application_Journal_Contract::valid_result( $result ) && 'ok' !== $result['state'] ) {
			return self::result( $result['state'], null, null, $result['reason_code'] );
		}
		return self::result( 'unavailable', null, null, 'transient_failure' );
	}

	/**
	 * Check the request accepted by this handler.
	 *
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether the request satisfies the execution contract and revision limit.
	 */
	private static function valid_request( array $request ): bool {
		return null !== Free_Library_Source_Import_Application_Execution_Contract::validate_begin_copy( $request ) && $request['expected_revision'] <= self::MAX_REVISION;
	}

	/**
	 * Check whether the actor is a positive integer.
	 *
	 * @param mixed $actor Authenticated actor supplied out of band.
	 * @return bool Whether the actor is a positive integer.
	 */
	private static function valid_actor( $actor ): bool {
		return Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $actor );
	}

	/**
	 * Validate a source UUID and generation reader key.
	 *
	 * @param mixed $key Reader map key to validate.
	 * @return bool Whether the key contains a valid UUID and generation.
	 */
	private static function valid_reader_key( $key ): bool {
		if ( ! is_string( $key ) ) {
			return false;
		}
		$split = strrpos( $key, ':' );
		if ( false === $split ) {
			return false;
		}
		$uuid       = substr( $key, 0, $split );
		$generation = substr( $key, $split + 1 );
		return self::valid_uuid( $uuid ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $generation ) && (int) $generation <= 9007199254740991 && (string) (int) $generation === $generation;
	}

	/**
	 * Validate an available local-private blob reference.
	 *
	 * @param mixed $blob Managed blob reference to check.
	 * @return bool Whether the value is an available local-private blob reference.
	 */
	private static function valid_blob( $blob ): bool {
		return Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $blob );
	}

	/**
	 * Validate a canonical version-four UUID string.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a canonical version-four UUID string.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a versioned scan reference.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a versioned scan reference.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^scan_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a lowercase hexadecimal fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Check whether the reason is in the journal reason list.
	 *
	 * @param mixed $reason Reason code to validate or return.
	 * @return bool Whether the reason belongs to the journal reason list.
	 */
	private static function finite_reason_value( $reason ): bool {
		return is_string( $reason ) && in_array( $reason, Free_Library_Source_Import_Application_Journal_Contract::REASONS, true );
	}

	/**
	 * Return a finite failure reason or the transient fallback.
	 *
	 * @param string $reason Reason code to validate or return.
	 * @return string Accepted non-success reason or transient fallback.
	 */
	private static function finite_reason( string $reason ): string {
		return self::finite_reason_value( $reason ) && 'accepted' !== $reason ? $reason : 'transient_failure';
	}

	/**
	 * Return only a transport-redacted recovery descriptor. The full managed
	 * reference, integrity, application fingerprint, source identity, and store
	 * object remain inside this trusted composition boundary.
	 *
	 * @param string                   $state Expected or returned lifecycle state.
	 * @param array<string,mixed>|null $application Application descriptor being checked or returned.
	 * @param array<string,mixed>|null $blob Managed blob reference to check.
	 * @param string                   $reason Reason code to validate or return.
	 * @return array<string,mixed> Transport-redacted result descriptor.
	 */
	private static function result( string $state, $application, $blob, string $reason ): array {
		$states = array( 'ok', 'failed', 'conflict', 'unavailable', 'recovery_required' );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, $states, true ) ? $state : 'unavailable',
			'application'    => Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $application ) ? $application : null,
			'managed_blob'   => self::valid_blob( $blob ) ? array(
				'schema_version'  => self::SCHEMA_VERSION,
				'blob_id'         => $blob['blob_id'],
				'store_kind'      => $blob['store_kind'],
				'lifecycle_state' => 'available',
			) : null,
			'reason_code'    => 'ok' === $state ? 'accepted' : self::finite_reason( $reason ),
		);
	}
}
