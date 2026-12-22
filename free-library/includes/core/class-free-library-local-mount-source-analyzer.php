<?php
/**
 * Detached, bounded analyzer for one completed local-mount scan entry.
 *
 * This declaration is intentionally require-only.  It has no WordPress,
 * transport, job, policy, or catalogue composition.  The caller supplies only
 * an opaque scan-entry command; the analysis store supplies the trusted local
 * target and remains the sole persistence authority.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Analysis_Content_Key_Provider' ) ) {
	require_once __DIR__ . '/interface-free-library-source-analysis-content-key-provider.php';
}
if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Analyze bounded content evidence for one completed local-mount scan entry.
 */
final class Free_Library_Local_Mount_Source_Analyzer {
	/**
	 * Schema version declared by this analyzer boundary.
	 */
	const SCHEMA_VERSION = 1;
	/**
	 * Version of the persisted analysis document contract.
	 */
	const ANALYSIS_CONTRACT_VERSION = 1;
	/**
	 * Stable classifier-kind value recorded in analysis results.
	 */
	const CLASSIFIER_KIND = 'signature';
	/**
	 * Version of the signature classification rules.
	 */
	const CLASSIFIER_VERSION = 1;
	/**
	 * Maximum prefix length used for signature sniffing.
	 */
	const SNIFF_CEILING_BYTES = 1048576;
	/**
	 * Maximum bytes requested in one file read.
	 */
	const READ_CHUNK_BYTES = 65536;
	/**
	 * Maximum declared content size accepted for hashing.
	 */
	const HASH_CEILING_BYTES = 536870912;
	/**
	 * Cooperative time budget checked between analyzer operations.
	 */
	const COOPERATIVE_BUDGET_SECONDS = 120.0;
	/**
	 * Stable kind value for installation-scoped HMAC fingerprints.
	 */
	const HMAC_KIND = 'hmac_sha256_installation_v1';
	/**
	 * Domain-separation prefix for installation-scoped content fingerprints.
	 */
	const HMAC_DOMAIN = "free-library/content-fingerprint/v1\0";
	/**
	 * Largest count accepted within the JavaScript safe-integer range.
	 */
	const MAX_COUNT = 9007199254740991;

	/**
	 * Source configuration UUID bound to this analyzer.
	 *
	 * @var string
	 */
	private $source_uuid;
	/**
	 * Configuration generation bound to this analyzer.
	 *
	 * @var int
	 */
	private $configuration_generation;
	/**
	 * Configured alias used for local target validation.
	 *
	 * @var string
	 */
	private $mount_alias;
	/**
	 * Validated allowlist used for local target checks.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;
	/**
	 * Store used to inspect and record analysis results.
	 *
	 * @var object
	 */
	private $analysis_store;
	/**
	 * Installation-scoped content-key provider, when configured.
	 *
	 * @var Free_Library_Source_Analysis_Content_Key_Provider|null
	 */
	private $key_provider;
	/**
	 * Filesystem operation overrides used for local file reads.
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
	 * Construction validates only the supplied seams and identities. No provider, store, clock, or
	 * filesystem operation occurs here.
	 *
	 * @param string                             $source_uuid UUID of the source configuration this analyzer serves.
	 * @param int                                $configuration_generation Configuration generation this analyzer is bound to.
	 * @param string                             $mount_alias Configured alias for the local mount.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Validated allowlist for local target checks.
	 * @param object                             $analysis_store Store used to inspect targets and record analysis.
	 * @param mixed                              $key_provider Optional installation key provider.
	 * @param array                              $filesystem Native filesystem seams.
	 * @phpstan-param array<mixed,mixed> $filesystem
	 * @param mixed                              $clock Monotonic clock returning int/float.
	 * @throws InvalidArgumentException When an analyzer dependency, key provider, clock, or filesystem seam is invalid.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, string $mount_alias, Free_Library_Local_Mount_Allowlist $allowlist, object $analysis_store, $key_provider = null, array $filesystem = array(), $clock = null ) {
		if ( ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $source_uuid ) || ! self::valid_positive_int( $configuration_generation ) || ! self::valid_alias( $mount_alias ) || ! method_exists( $analysis_store, 'inspect' ) || ! method_exists( $analysis_store, 'load_local_analysis_target' ) || ! method_exists( $analysis_store, 'record' ) ) {
			throw new InvalidArgumentException( 'Invalid local mount source analyzer dependency.' );
		}
		if ( null !== $key_provider && ! $key_provider instanceof Free_Library_Source_Analysis_Content_Key_Provider ) {
			throw new InvalidArgumentException( 'Invalid local mount source-analysis key provider.' );
		}
		if ( null !== $clock && ! is_callable( $clock ) ) {
			throw new InvalidArgumentException( 'Invalid local mount source analyzer clock.' );
		}

		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'fopen'          => 'fopen',
			'fread'          => 'fread',
			'fstat'          => 'fstat',
			'fclose'         => 'fclose',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local mount source analyzer filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}

		$this->source_uuid              = $source_uuid;
		$this->configuration_generation = $configuration_generation;
		$this->mount_alias              = $mount_alias;
		$this->allowlist                = $allowlist;
		$this->analysis_store           = $analysis_store;
		$this->key_provider             = $key_provider;
		$this->filesystem               = $defaults;
		$this->clock                    = is_callable( $clock ) ? $clock : static function (): float {
			return (float) hrtime( true ) / 1000000000;
		};
	}

	/**
	 * Return the exact policy document used by this analyzer. This helper is pure and never contacts the
	 * configured key provider.
	 *
	 * @param string|null $fingerprint_kind Key kind or null when hashing is not configured.
	 * @param int|null    $key_version Key version or null when hashing is not configured.
	 * @return array The policy fields included in the analysis request.
	 * @phpstan-return array<string,mixed>
	 */
	public static function analysis_policy( ?string $fingerprint_kind = null, ?int $key_version = null ): array {
		return array(
			'schema_version'                       => self::SCHEMA_VERSION,
			'analysis_contract_version'            => self::ANALYSIS_CONTRACT_VERSION,
			'classifier_kind'                      => self::CLASSIFIER_KIND,
			'classifier_version'                   => self::CLASSIFIER_VERSION,
			'signature_set'                        => array( 'pdf_v1', 'epub_ocf_prefix_v1', 'zip_archive_prefix_v1' ),
			'sniff_ceiling_bytes'                  => self::SNIFF_CEILING_BYTES,
			'read_chunk_bytes'                     => self::READ_CHUNK_BYTES,
			'full_hmac_ceiling_bytes'              => self::HASH_CEILING_BYTES,
			'cooperative_monotonic_budget_seconds' => self::COOPERATIVE_BUDGET_SECONDS,
			'content_fingerprint_kind'             => $fingerprint_kind,
			'content_fingerprint_key_version'      => $key_version,
		);
	}

	/**
	 * Return the policy fingerprint for one exact key namespace.
	 *
	 * @param string|null $fingerprint_kind Key kind or null.
	 * @param int|null    $key_version Key version or null.
	 */
	public static function analysis_policy_fingerprint( ?string $fingerprint_kind = null, ?int $key_version = null ): ?string {
		if ( ( null === $fingerprint_kind ) !== ( null === $key_version ) || ( null !== $fingerprint_kind && self::HMAC_KIND !== $fingerprint_kind ) || ( null !== $key_version && ! self::valid_positive_int( $key_version ) ) ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( self::analysis_policy( $fingerprint_kind, $key_version ) );
		return 'accepted' === ( $encoded['state'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Analyze one opaque completed-scan entry command.
	 *
	 * @param array $command Path-free command for one completed local-mount scan entry.
	 * @phpstan-param array<string,mixed> $command
	 * @return array The persisted analysis result or the analyzer failure result.
	 * @phpstan-return array<string,mixed>
	 */
	public function analyze( array $command ): array {
		$input = self::validate_command( $command );
		if ( null === $input ) {
			return self::failure( 'failed', 'invalid_request' );
		}

		$key = $this->active_key();
		if ( 'ok' !== $key['state'] ) {
			return self::failure( 'unavailable', $key['reason_code'] );
		}
		$policy_fingerprint = self::analysis_policy_fingerprint( $key['kind'], $key['key_version'] );
		if ( null === $policy_fingerprint ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}

		$inspect       = $this->invoke_store(
			'inspect',
			array(
				'schema_version'              => self::SCHEMA_VERSION,
				'scan_ref'                    => $input['scan_ref'],
				'entry_fingerprint'           => $input['entry_fingerprint'],
				'analysis_contract_version'   => self::ANALYSIS_CONTRACT_VERSION,
				'analysis_policy_fingerprint' => $policy_fingerprint,
			)
		);
		$inspect_state = self::validate_store_result( $inspect, $policy_fingerprint );
		if ( null === $inspect_state ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'accepted' === $inspect_state['kind'] ) {
			return $inspect_state['result'];
		}
		if ( 'not_found' !== $inspect_state['reason_code'] ) {
			return $inspect_state['result'];
		}

		$target_result = $this->invoke_store(
			'load_local_analysis_target',
			array(
				'schema_version'    => self::SCHEMA_VERSION,
				'scan_ref'          => $input['scan_ref'],
				'entry_fingerprint' => $input['entry_fingerprint'],
			)
		);
		$target_state  = $this->validate_target_result( $target_result );
		if ( null === $target_state ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		if ( 'accepted' !== $target_state['kind'] ) {
			return $target_state['result'];
		}

		$target = $target_state['target'];
		if ( $target['scan_ref'] !== $input['scan_ref'] || $target['entry_fingerprint'] !== $input['entry_fingerprint'] ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$clock = $this->clock_now();
		if ( null === $clock ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$deadline = $clock + self::COOPERATIVE_BUDGET_SECONDS;
		if ( ! is_finite( $deadline ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$last_clock = $clock;

		$resolved = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== $resolved['state'] ) {
			return self::failure( $resolved['state'], $resolved['reason_code'] );
		}
		$initial = $resolved;
		if ( ! self::same_target_file( $target, $resolved['leaf_stat'] ) ) {
			return self::failure( 'conflict', 'conflict' );
		}

		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$this->filesystem_call( 'clearstatcache', true, $resolved['path'] );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		$handle = $this->filesystem_call( 'fopen', $resolved['path'], 'rb' );
		if ( ! is_resource( $handle ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}

		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
		}
		$opened_stat = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
		}
		if ( null === $opened_stat || ! self::same_file_stat( $initial['leaf_stat'], $opened_stat ) || ! self::same_target_file( $target, $opened_stat ) ) {
			return $this->close_failure( $handle, 'conflict', 'conflict' );
		}

		$opened = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== $opened['state'] ) {
			return $this->close_failure( $handle, $opened['state'], $opened['reason_code'] );
		}
		if ( ! self::same_resolution( $initial, $opened ) || ! self::same_target_file( $target, $opened['leaf_stat'] ) ) {
			return $this->close_failure( $handle, 'conflict', 'conflict' );
		}

		$prefix_length = min( $target['size_bytes'], self::SNIFF_CEILING_BYTES );
		$prefix_read   = $this->read_bytes( $handle, $prefix_length, $deadline, $last_clock );
		if ( 'ok' !== $prefix_read['state'] ) {
			return $this->close_failure( $handle, $prefix_read['state'], $prefix_read['reason_code'] );
		}
		$prefix         = $prefix_read['bytes'];
		$classification = self::classify( $prefix );

		$analysis = null;
		if ( 'pdf' === $classification['kind'] && null !== $key['key'] && $target['size_bytes'] <= self::HASH_CEILING_BYTES ) {
			$context = null;
			try {
				$context = hash_init( 'sha256', HASH_HMAC, $key['key'] );
				hash_update( $context, self::HMAC_DOMAIN );
				hash_update( $context, $prefix );
			} catch ( Throwable $exception ) {
				return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
			}
			$hashed_bytes = strlen( $prefix );
			$remaining    = $target['size_bytes'] - $hashed_bytes;
			$tail         = $this->read_hashed_bytes( $handle, $remaining, $context, $hashed_bytes, $deadline, $last_clock );
			if ( 'ok' !== $tail['state'] ) {
				return $this->close_failure( $handle, $tail['state'], $tail['reason_code'] );
			}
			try {
				$digest = hash_final( $context );
			} catch ( Throwable $exception ) {
				return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
			}
			if ( ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $digest ) || $hashed_bytes !== $target['size_bytes'] ) {
				return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
			}
			$analysis = self::analysis_document( 'complete', 'accepted', $classification['media_type'], strlen( $prefix ), $hashed_bytes, 'not_attempted', self::HMAC_KIND, $key['key_version'], $digest );
		} elseif ( 'pdf' === $classification['kind'] ) {
			$analysis = self::analysis_document( 'partial', 'hash_deferred', $classification['media_type'], strlen( $prefix ), 0, 'not_attempted', null, null, null );
		} elseif ( 'archive' === $classification['kind'] ) {
			$analysis = self::analysis_document( 'unsupported', 'archive_inspection_deferred', $classification['media_type'], strlen( $prefix ), 0, 'deferred', null, null, null );
		} else {
			$analysis = self::analysis_document( 'unsupported', 'unsupported_media_type', $classification['media_type'], strlen( $prefix ), 0, 'unsupported', null, null, null );
		}

		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
		}
		$after_stat = self::validated_file_stat( $this->filesystem_call( 'fstat', $handle ) );
		if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
			return $this->close_failure( $handle, 'unavailable', 'transient_failure' );
		}
		$after = $this->resolve_file( $target['source_object_ref']['locator_ref'], $deadline, $last_clock );
		if ( 'ok' !== $after['state'] ) {
			return $this->close_failure( $handle, $after['state'], $after['reason_code'] );
		}
		if ( null === $after_stat || ! self::same_file_stat( $opened_stat, $after_stat ) || ! self::same_target_file( $target, $after_stat ) || ! self::same_resolution( $initial, $after ) || ! self::same_target_file( $target, $after['leaf_stat'] ) ) {
			return $this->close_failure( $handle, 'conflict', 'conflict' );
		}
		if ( ! $this->close_handle( $handle ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}

		$record       = $this->invoke_store(
			'record',
			array(
				'schema_version'              => self::SCHEMA_VERSION,
				'scan_ref'                    => $input['scan_ref'],
				'entry_fingerprint'           => $input['entry_fingerprint'],
				'analysis_contract_version'   => self::ANALYSIS_CONTRACT_VERSION,
				'analysis_policy_fingerprint' => $policy_fingerprint,
				'analysis'                    => $analysis,
				'actor'                       => $input['actor'],
			)
		);
		$record_state = self::validate_store_result( $record, $policy_fingerprint );
		if ( null === $record_state ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		return $record_state['result'];
	}

	/**
	 * Resolve the configured content-key status and key material for analysis.
	 *
	 * @return array|null The key-provider state and the active key fields when available.
	 * @phpstan-return array{state:string,reason_code:string,kind:string|null,key_version:int|null,key:string|null}
	 */
	private function active_key(): array {
		if ( null === $this->key_provider ) {
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
				'kind'        => null,
				'key_version' => null,
				'key'         => null,
			);
		}
		try {
			$key = $this->key_provider->active_key();
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
				'kind'        => null,
				'key_version' => null,
				'key'         => null,
			);
		}
		if ( array_keys( $key ) === array( 'status', 'kind', 'key_version', 'key' ) && 'ok' === ( $key['status'] ?? null ) && self::HMAC_KIND === ( $key['kind'] ?? null ) && self::valid_positive_int( $key['key_version'] ?? null ) && is_string( $key['key'] ?? null ) && 32 === strlen( $key['key'] ) ) {
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
				'kind'        => self::HMAC_KIND,
				'key_version' => $key['key_version'],
				'key'         => $key['key'],
			);
		}
		if ( array_keys( $key ) === array( 'status', 'reason_code' ) && 'unavailable' === ( $key['status'] ?? null ) && in_array( $key['reason_code'] ?? null, array( 'not_ready', 'transient_failure' ), true ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => $key['reason_code'],
				'kind'        => null,
				'key_version' => null,
				'key'         => null,
			);
		}
		return array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
			'kind'        => null,
			'key_version' => null,
			'key'         => null,
		);
	}

	/**
	 * Validate the path-free completed-scan command fields.
	 *
	 * @param array $command Path-free completed-scan command value.
	 * @phpstan-param array<string,mixed> $command
	 * @return array|null Validated command fields, or null when the input is malformed.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_command( array $command ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'entry_fingerprint', 'actor' );
		return array_keys( $command ) === $keys && self::SCHEMA_VERSION === ( $command['schema_version'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $command['scan_ref'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $command['entry_fingerprint'] ?? null ) && self::valid_positive_int( $command['actor'] ?? null ) ? $command : null;
	}

	/**
	 * Validate the analysis-store result and its reason fields.
	 *
	 * @param mixed  $result Value returned by the analysis store.
	 * @param string $policy_fingerprint Expected policy fingerprint for this analysis.
	 * @return array|null The accepted or failure store result, or null when malformed.
	 * @phpstan-return array{kind:'accepted',result:array<string,mixed>}|array{kind:'failure',reason_code:string,result:array<string,mixed>}|null
	 */
	private static function validate_store_result( $result, string $policy_fingerprint ): ?array {
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'analysis', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! is_string( $result['state'] ?? null ) || ! is_string( $result['reason_code'] ?? null ) ) {
			return null;
		}
		if ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && is_array( $result['analysis'] ?? null ) && self::valid_analysis_descriptor( $result['analysis'], $policy_fingerprint ) ) {
			return array(
				'kind'   => 'accepted',
				'result' => $result,
			);
		}
		if ( null !== ( $result['analysis'] ?? null ) || ! in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ) {
			return null;
		}
		return array(
			'kind'        => 'failure',
			'reason_code' => $result['reason_code'],
			'result'      => $result,
		);
	}

	/**
	 * Validate the result returned by the analysis store for a local target.
	 *
	 * @param mixed $result Value returned by the analysis store target lookup.
	 * @return array|null Validated local-target fields, or null when malformed.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function validate_target_result( $result ): ?array {
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'target', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! is_string( $result['state'] ?? null ) || ! is_string( $result['reason_code'] ?? null ) ) {
			return null;
		}
		if ( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && is_array( $result['target'] ?? null ) ) {
			$target = $this->validate_target_for_instance( $result['target'] );
			return null === $target ? null : array(
				'kind'   => 'accepted',
				'target' => $target,
				'result' => $result,
			);
		}
		if ( null !== ( $result['target'] ?? null ) || ! in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ) {
			return null;
		}
		return array(
			'kind'   => 'failure',
			'result' => self::failure( $result['state'], $result['reason_code'] ),
		);
	}

	/**
	 * Validate the exact analysis descriptor fields and policy fingerprint.
	 *
	 * @param array  $analysis Candidate analysis descriptor.
	 * @phpstan-param array<string,mixed> $analysis
	 * @param string $policy_fingerprint Expected policy fingerprint for the descriptor.
	 * @return bool True when the descriptor has its required fields and matching policy fingerprint.
	 */
	private static function valid_analysis_descriptor( array $analysis, string $policy_fingerprint ): bool {
		$keys = array( 'analysis_ref', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_present', 'evidence_fingerprint', 'actor', 'created_at' );
		if ( array_keys( $analysis ) !== $keys || ! is_string( $analysis['analysis_ref'] ?? null ) || 1 !== preg_match( '/^analysis_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $analysis['analysis_ref'] ) || 1 !== ( $analysis['analysis_contract_version'] ?? null ) || ( $analysis['analysis_policy_fingerprint'] ?? null ) !== $policy_fingerprint || ! is_string( $analysis['analysis_state'] ?? null ) || ! is_string( $analysis['reason_code'] ?? null ) || ! is_string( $analysis['detected_media_type'] ?? null ) || 'signature' !== ( $analysis['classifier_kind'] ?? null ) || 1 !== ( $analysis['classifier_version'] ?? null ) || ! self::valid_count( $analysis['sniffed_bytes'] ?? null ) || $analysis['sniffed_bytes'] > self::SNIFF_CEILING_BYTES || ! self::valid_count( $analysis['hashed_bytes'] ?? null ) || ! is_string( $analysis['metadata_status'] ?? null ) || ! in_array( $analysis['metadata_status'], array( 'not_attempted', 'deferred', 'unsupported' ), true ) || ! is_bool( $analysis['content_fingerprint_present'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $analysis['evidence_fingerprint'] ?? null ) || ! self::valid_positive_int( $analysis['actor'] ?? null ) || ! self::valid_timestamp( $analysis['created_at'] ?? null ) ) {
			return false;
		}
		if ( 'complete' === $analysis['analysis_state'] ) {
			return 'accepted' === $analysis['reason_code'] && $analysis['content_fingerprint_present'] && $analysis['hashed_bytes'] >= $analysis['sniffed_bytes'];
		}
		if ( 'partial' === $analysis['analysis_state'] ) {
			return in_array( $analysis['reason_code'], array( 'hash_deferred', 'metadata_deferred' ), true ) && ! $analysis['content_fingerprint_present'] && 0 === $analysis['hashed_bytes'];
		}
		return 'unsupported' === $analysis['analysis_state'] && in_array( $analysis['reason_code'], array( 'unsupported_media_type', 'archive_inspection_deferred' ), true ) && ! $analysis['content_fingerprint_present'] && 0 === $analysis['hashed_bytes'];
	}

	/**
	 * Validate that a target matches this analyzer instance.
	 *
	 * @param array $target Candidate target record loaded for this analyzer instance.
	 * @phpstan-param array<string,mixed> $target
	 * @return array|null The target fields bound to this instance, or null when they do not match.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function validate_target_for_instance( array $target ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'source_id', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'source_object_uuid', 'source_object_ref', 'size_bytes', 'etag_fingerprint' );
		if ( array_keys( $target ) !== $keys || self::SCHEMA_VERSION !== ( $target['schema_version'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $target['scan_ref'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $target['source_id'] ?? null ) || $this->source_uuid !== $target['source_id'] || ! self::valid_positive_int( $target['source_configuration_generation'] ?? null ) || $this->configuration_generation !== $target['source_configuration_generation'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['entry_fingerprint'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['entry_evidence_fingerprint'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $target['source_object_uuid'] ?? null ) || ! self::valid_count( $target['size_bytes'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $target['etag_fingerprint'] ?? null ) ) {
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
	 * Resolve one store-provided locator and inspect the local file metadata.
	 *
	 * @param string $locator Trusted locator from the store target.
	 * @param float  $deadline Cooperative monotonic deadline for this resolution.
	 * @param float  $last_clock Reference to the last accepted monotonic clock value.
	 * @return array Resolved local-file evidence and its finite state.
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
			return self::boundary_failure( $resolved );
		}
		$root_stat = self::validated_root_stat( $resolved['root_stat'] ?? null );
		$leaf_stat = self::validated_file_stat( $resolved['leaf_stat'] ?? null );
		if ( null === $root_stat || null === $leaf_stat ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'transient_failure',
			);
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'path'        => $resolved['path'],
			'root_stat'   => $root_stat,
			'leaf_stat'   => $leaf_stat,
		);
	}

	/**
	 * Close an open file handle and build a read-failure result.
	 *
	 * @param resource $handle Open file handle to close.
	 * @param string   $state Finite analyzer result state.
	 * @param string   $reason Finite analyzer reason code.
	 * @return array The stable read-failure result after handle cleanup.
	 * @phpstan-return array<string,mixed>
	 */
	private function close_failure( $handle, string $state, string $reason ): array {
		if ( ! $this->close_handle( $handle ) ) {
			return self::failure( 'unavailable', 'transient_failure' );
		}
		return self::failure( $state, $reason );
	}

	/**
	 * Close a handle through the configured filesystem seam.
	 *
	 * @param resource $handle Open resource passed to the configured close operation.
	 */
	private function close_handle( $handle ): bool {
		return true === $this->filesystem_call( 'fclose', $handle );
	}

	/**
	 * Read a bounded prefix from the open file handle.
	 *
	 * @param resource $handle Open local file handle.
	 * @param int      $length Maximum prefix length requested by this analysis step.
	 * @param float    $deadline Cooperative monotonic deadline for the read loop.
	 * @param float    $last_clock Reference to the last accepted monotonic clock value.
	 * @return array Read state, reason code, and the captured prefix bytes.
	 * @phpstan-return array{state:string,reason_code:string,bytes:string}
	 */
	private function read_bytes( $handle, int $length, float $deadline, float &$last_clock ): array {
		$bytes = '';
		while ( strlen( $bytes ) < $length ) {
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
					'bytes'       => '',
				);
			}
			$requested = min( self::READ_CHUNK_BYTES, $length - strlen( $bytes ) );
			$part      = $this->filesystem_call( 'fread', $handle, $requested );
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
					'bytes'       => '',
				);
			}
			if ( ! is_string( $part ) || '' === $part || strlen( $part ) > $requested ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
					'bytes'       => '',
				);
			}
			$bytes .= $part;
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'bytes'       => $bytes,
		);
	}

	/**
	 * Read the requested content bytes while updating the digest state.
	 *
	 * @param resource     $handle Open local file handle.
	 * @param int          $length Number of bytes requested for this hashing step.
	 * @param \HashContext $context Hash context updated with the bytes read.
	 * @param int          $hashed_bytes Reference to the cumulative number of hashed bytes.
	 * @param float        $deadline Cooperative monotonic deadline for the read loop.
	 * @param float        $last_clock Reference to the last accepted monotonic clock value.
	 * @return array Read state and reason code after updating the supplied hash context.
	 * @phpstan-return array{state:string,reason_code:string}
	 */
	private function read_hashed_bytes( $handle, int $length, $context, int &$hashed_bytes, float $deadline, float &$last_clock ): array {
		$read = 0;
		while ( $read < $length ) {
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
				);
			}
			$requested = min( self::READ_CHUNK_BYTES, $length - $read );
			$part      = $this->filesystem_call( 'fread', $handle, $requested );
			if ( ! $this->within_deadline( $deadline, $last_clock ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
				);
			}
			if ( ! is_string( $part ) || '' === $part || strlen( $part ) > $requested ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
				);
			}
			try {
				hash_update( $context, $part );
			} catch ( Throwable $exception ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'transient_failure',
				);
			}
			$read         += strlen( $part );
			$hashed_bytes += strlen( $part );
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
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
	 * Invoke one analysis-store method and capture its result.
	 *
	 * @param string $method Analysis-store method name to invoke.
	 * @param array  $request Validated path-free request passed to the store.
	 * @phpstan-param array<string,mixed> $request
	 * @return mixed The analysis-store method result, or its normalized failure value.
	 */
	private function invoke_store( string $method, array $request ) {
		try {
			return call_user_func( array( $this->analysis_store, $method ), $request );
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Invoke the configured filesystem seam with the supplied arguments.
	 *
	 * @param string $name Filesystem seam name.
	 * @param mixed  ...$arguments Arguments passed to the configured filesystem operation.
	 * @return mixed The filesystem seam result, or false when the operation throws.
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
	 * Compare a target record with the current file stat.
	 *
	 * @param array $target Protected local-target record.
	 * @phpstan-param array<string,mixed> $target
	 * @param mixed $stat Current file stat candidate.
	 */
	private static function same_target_file( array $target, $stat ): bool {
		$validated = self::validated_file_stat( $stat );
		return null !== $validated && $target['size_bytes'] === $validated['size'] && self::stat_fingerprint( $validated ) === $target['etag_fingerprint'];
	}

	/**
	 * Compare the required identity and size fields in file stat records.
	 *
	 * @param array $left First file stat candidate.
	 * @phpstan-param array<string,mixed> $left
	 * @param array $right Second file stat candidate.
	 * @phpstan-param array<string,mixed> $right
	 */
	private static function same_file_stat( array $left, array $right ): bool {
		return self::validated_file_stat( $left ) === self::validated_file_stat( $right );
	}

	/**
	 * Compare two resolved-file records.
	 *
	 * @param array $left First resolved-file record.
	 * @phpstan-param array<string,mixed> $left
	 * @param array $right Second resolved-file record.
	 * @phpstan-param array<string,mixed> $right
	 */
	private static function same_resolution( array $left, array $right ): bool {
		return array_key_exists( 'path', $left ) && array_key_exists( 'path', $right ) && $left['path'] === $right['path'] && self::same_root_stat( $left['root_stat'] ?? null, $right['root_stat'] ?? null ) && self::same_file_stat( $left['leaf_stat'] ?? array(), $right['leaf_stat'] ?? array() );
	}

	/**
	 * Compare the required identity fields in root stat records.
	 *
	 * @param mixed $left First root stat candidate.
	 * @param mixed $right Second root stat candidate.
	 */
	private static function same_root_stat( $left, $right ): bool {
		$left  = self::validated_root_stat( $left );
		$right = self::validated_root_stat( $right );
		return null !== $left && $left === $right;
	}

	/**
	 * Return required root stat fields when the candidate is valid.
	 *
	 * @param mixed $candidate Root stat value returned by the filesystem seam.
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
	 * @param mixed $candidate File stat value returned by the filesystem seam.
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
	 * Build a stable fingerprint from validated stat fields.
	 *
	 * @param array $stat Validated stat fields used to build the fingerprint.
	 * @phpstan-param array<string,int> $stat
	 */
	private static function stat_fingerprint( array $stat ): ?string {
		// The device number of a network or stacked file system changes at each mount.
		unset( $stat['dev'] );
		$encoded = Free_Library_Source_Canonical_JSON::encode( $stat );
		return 'accepted' === ( $encoded['state'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? hash( 'sha256', (string) $encoded['payload'] ) : null;
	}

	/**
	 * Build the analysis document from the scan, classification, and fingerprint results.
	 *
	 * @param string      $state Finite analysis state.
	 * @param string      $reason Finite analysis reason code.
	 * @param string      $media_type Media type selected by prefix classification.
	 * @param int         $sniffed_bytes Number of prefix bytes read for analysis.
	 * @param int         $hashed_bytes Number of content bytes included in the digest.
	 * @param string      $metadata_status Status assigned to optional analysis metadata.
	 * @param string|null $kind Classified content kind, or null when unavailable.
	 * @param int|null    $key_version Active key version, or null when unavailable.
	 * @param string|null $fingerprint Content fingerprint, or null when unavailable.
	 * @return array The stable document fields recorded by the analysis store.
	 * @phpstan-return array<string,mixed>
	 */
	private static function analysis_document( string $state, string $reason, string $media_type, int $sniffed_bytes, int $hashed_bytes, string $metadata_status, ?string $kind, ?int $key_version, ?string $fingerprint ): array {
		return array(
			'analysis_state'                  => $state,
			'reason_code'                     => $reason,
			'detected_media_type'             => $media_type,
			'classifier_kind'                 => self::CLASSIFIER_KIND,
			'classifier_version'              => self::CLASSIFIER_VERSION,
			'sniffed_bytes'                   => $sniffed_bytes,
			'hashed_bytes'                    => $hashed_bytes,
			'metadata_status'                 => $metadata_status,
			'content_fingerprint_kind'        => $kind,
			'content_fingerprint_key_version' => $key_version,
			'content_fingerprint'             => $fingerprint,
		);
	}

	/**
	 * Classify the available prefix using the analyzer signature rules.
	 *
	 * @param string $prefix Available prefix bytes supplied to the signature classifier.
	 * @return array The classified kind and media type for the available prefix.
	 * @phpstan-return array{kind:string,media_type:string}
	 */
	private static function classify( string $prefix ): array {
		if ( strlen( $prefix ) >= 8 && '%PDF-' === substr( $prefix, 0, 5 ) && self::ascii_digit( $prefix[5] ) && '.' === $prefix[6] && self::ascii_digit( $prefix[7] ) ) {
			return array(
				'kind'       => 'pdf',
				'media_type' => 'application/pdf',
			);
		}
		if ( self::epub_prefix( $prefix ) ) {
			return array(
				'kind'       => 'archive',
				'media_type' => 'application/epub+zip',
			);
		}
		if ( self::zip_prefix( $prefix ) ) {
			return array(
				'kind'       => 'archive',
				'media_type' => 'application/zip',
			);
		}
		return array(
			'kind'       => 'unknown',
			'media_type' => 'application/octet-stream',
		);
	}

	/**
	 * Check whether a byte is an ASCII decimal digit.
	 *
	 * @param string $value Single-byte string to check.
	 * @return bool True when the value is a one-byte ASCII decimal digit.
	 */
	private static function ascii_digit( string $value ): bool {
		return 1 === strlen( $value ) && $value >= '0' && $value <= '9';
	}

	/**
	 * Check the available prefix for the analyzer EPUB signature rule.
	 *
	 * @param string $prefix Available prefix bytes to check for the EPUB marker sequence.
	 * @return bool True when the available prefix matches the analyzer EPUB signature rule.
	 */
	private static function epub_prefix( string $prefix ): bool {
		if ( strlen( $prefix ) < 58 || "PK\x03\x04" !== substr( $prefix, 0, 4 ) || "\0\0" !== substr( $prefix, 6, 2 ) || "\0\0" !== substr( $prefix, 8, 2 ) || 8 !== unpack( 'v', substr( $prefix, 26, 2 ) )[1] || 0 !== unpack( 'v', substr( $prefix, 28, 2 ) )[1] || 'mimetype' !== substr( $prefix, 30, 8 ) ) {
			return false;
		}
		return 'application/epub+zip' === substr( $prefix, 38, 20 );
	}

	/**
	 * Check the available prefix for the analyzer ZIP signature rule.
	 *
	 * @param string $prefix Available prefix bytes to check for the ZIP local-file signature.
	 * @return bool True when the available prefix matches the analyzer ZIP signature rule.
	 */
	private static function zip_prefix( string $prefix ): bool {
		if ( strlen( $prefix ) >= 4 && "PK\x03\x04" === substr( $prefix, 0, 4 ) ) {
			return true;
		}
		if ( strlen( $prefix ) < 22 || "PK\x05\x06" !== substr( $prefix, 0, 4 ) ) {
			return false;
		}
		return 0 === unpack( 'v', substr( $prefix, 4, 2 ) )[1] && 0 === unpack( 'v', substr( $prefix, 6, 2 ) )[1] && 0 === unpack( 'v', substr( $prefix, 8, 2 ) )[1] && 0 === unpack( 'v', substr( $prefix, 10, 2 ) )[1] && 0 === unpack( 'V', substr( $prefix, 12, 4 ) )[1] && 0 === unpack( 'V', substr( $prefix, 16, 4 ) )[1] && 0 === unpack( 'v', substr( $prefix, 20, 2 ) )[1];
	}

	/**
	 * Convert a malformed store-boundary result into a stable analysis failure.
	 *
	 * @param mixed $result Value returned by the store boundary.
	 * @return array The normalized state and reason code for a malformed result.
	 * @phpstan-return array{state:string,reason_code:string}
	 */
	private static function boundary_failure( $result ): array {
		if ( is_array( $result ) && 'conflict' === ( $result['state'] ?? null ) && 'conflict' === ( $result['reason_code'] ?? null ) ) {
			return array(
				'state'       => 'conflict',
				'reason_code' => 'conflict',
			);
		}
		if ( is_array( $result ) && in_array( $result['reason_code'] ?? null, array( 'not_found', 'not_ready' ), true ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => $result['reason_code'],
			);
		}
		return array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
		);
	}

	/**
	 * Build the analyzer failure result with a finite state and reason.
	 *
	 * @param string $state Finite analysis state.
	 * @param string $reason Finite analysis reason code.
	 * @return array The stable analysis failure document.
	 * @phpstan-return array<string,mixed>
	 */
	private static function failure( string $state, string $reason ): array {
		$state  = in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'unavailable';
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'analysis'       => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Validate a configured mount-alias token.
	 *
	 * @param mixed $value Mount-alias value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}

	/**
	 * Check whether a value is a positive integer.
	 *
	 * @param mixed $value Value to check for a positive integer.
	 */
	private static function valid_positive_int( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT;
	}

	/**
	 * Check whether a value is a nonnegative safe-integer count.
	 *
	 * @param mixed $value Value to check against the safe-integer count range.
	 */
	private static function valid_count( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT;
	}

	/**
	 * Check the analyzer-specific lexical rules for an absolute path.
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

	/**
	 * Validate the UTC timestamp format and calendar values.
	 *
	 * @param mixed $value UTC timestamp value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}
}
