<?php
/**
 * Immutable, transport-free persistence for source-analysis evidence.
 *
 * This class is intentionally require-only.  It does not read source bytes,
 * invoke an analyzer or key provider, register a route/job, or infer any
 * catalogue ownership.  A later composition supplies the already-produced
 * finite analysis document to record().
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-storage.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Require-only persistence of immutable analysis and blinded duplicate evidence.
 */
final class Free_Library_Source_Scan_Analysis_Store {
	const SCHEMA_VERSION          = 1;
	const SOURCE_SCHEMA_VERSION   = 14;
	const MAX_COUNT               = 9007199254740991;
	const MAX_DUPLICATE_PEERS     = 100;
	const ANALYSIS_PREFIX         = 'analysis_v1_';
	const DUPLICATE_BASIS_KIND    = 'blinded_content_v1';
	const FINDING_EVIDENCE_DOMAIN = 'free-library/source-scan-finding-evidence/v1';

	/**
	 * Injected WordPress-compatible database port.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated prefix used for the storage table names.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Injected read-only source-schema readiness proof.
	 *
	 * @var callable|object|null
	 */
	private $schema_verifier;
	/**
	 * Injected analysis and candidate UUID source.
	 *
	 * @var callable
	 */
	private $uuid_factory;
	/**
	 * Injected UTC timestamp source.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Local flag recording this instance transaction attempt.
	 *
	 * @var bool
	 */
	private $in_transaction = false;
	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Capture the database, schema, identity and clock ports.
	 *
	 * @param object               $wpdb Database port.
	 * @param string               $table_prefix Per-site WordPress prefix.
	 * @param callable|object|null $schema_verifier Read-only source-schema proof.
	 * @param callable|null        $uuid_factory Lowercase RFC-4122 UUID v4 factory.
	 * @param callable|null        $clock UTC SQL datetime factory.
	 * @throws InvalidArgumentException Invalid database, prefix or schema-verifier dependency.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source scan analysis store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = 'free_library_' === substr( $table_prefix, -strlen( 'free_library_' ) ) ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->uuid_factory    = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$bytes    = random_bytes( 16 );
			$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
			$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
			$hex      = bin2hex( $bytes );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
		};
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Persist validated immutable evidence and bounded duplicate candidates.
	 *
	 * @param array<string,mixed> $request Scan, entry, policy, actor and finite analysis document.
	 * @return array<string,mixed>
	 */
	public function record( array $request ): array {
		$input = Free_Library_Source_Analysis_Evidence_Contract::validate_record_request( $request );
		if ( null === $input ) {
			return self::failure( 'invalid_request' );
		}
		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$session = $this->session_by_ref( $tables, $input['scan_ref'], true );
			if ( false === $session ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $session ) {
				return $this->abort( 'not_found' );
			}
			if ( 'completed' !== $session['lifecycle_state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$source = $this->source_for_session( $tables, $session, true );
			if ( false === $source ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $source ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$entry = $this->entry_by_fingerprint( $tables, $session['id'], $input['entry_fingerprint'], true );
			if ( false === $entry ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $entry ) {
				return $this->abort( 'not_found' );
			}
			if ( ! $this->valid_observed_entry( $entry ) || null === $entry['source_object_id'] || $entry['entry_fingerprint'] !== $input['entry_fingerprint'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$object = $this->object_by_id( $tables, $entry['source_object_id'], true, $source );
			if ( false === $object ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $object || ! $this->valid_current_object( $object, $source, $entry, $session['id'] ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$analysis = Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $input['analysis'], $object['size_bytes'] );
			if ( null === $analysis ) {
				return $this->abort( 'invalid_request' );
			}
			if ( null === $object['size_bytes'] && null !== $analysis['content_fingerprint'] ) {
				return $this->abort( 'invalid_request' );
			}
			$evidence = $this->evidence_material( $input, $session, $source, $entry, $object, $analysis );
			if ( null === $evidence ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$existing = $this->analysis_by_key( $tables, $session['id'], $entry['id'], $input['analysis_contract_version'], $input['analysis_policy_fingerprint'], true );
			if ( false === $existing ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( is_array( $existing ) ) {
				if ( ! $this->same_analysis( $existing, $evidence, $input['actor'], $session['id'], $entry['id'], $object['id'] ) ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( ! $this->commit() ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$post = $this->analysis_by_uuid( $tables, $existing['analysis_uuid'], false );
				return is_array( $post ) && $this->same_analysis( $post, $evidence, $input['actor'], $session['id'], $entry['id'], $object['id'] ) ? self::success( $this->descriptor( $post ) ) : self::failure( 'transient_failure', 'unavailable' );
			}

			$peers = 'complete' === $analysis['analysis_state'] && null !== $analysis['content_fingerprint'] ? $this->matching_analyses( $tables, $session['id'], $analysis ) : array();
			if ( false === $peers || count( $peers ) > self::MAX_DUPLICATE_PEERS ) {
				return $this->abort( false === $peers ? 'transient_failure' : 'conflict', false === $peers ? 'unavailable' : 'conflict' );
			}
			$analysis_uuid = $this->new_uuid();
			if ( null === $analysis_uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$new_row = $this->analysis_row( $analysis_uuid, $session, $entry, $source, $object, $input, $analysis, $evidence['evidence_fingerprint'], $timestamp );
			if ( ! $this->insert_analysis( $tables, $new_row ) ) {
				$race = $this->analysis_by_key( $tables, $session['id'], $entry['id'], $input['analysis_contract_version'], $input['analysis_policy_fingerprint'], true );
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				if ( is_array( $race ) && $this->same_analysis( $race, $evidence, $input['actor'], $session['id'], $entry['id'], $object['id'] ) ) {
					return self::success( $this->descriptor( $race ) );
				}
				return is_array( $race ) ? self::failure( 'conflict', 'conflict' ) : self::failure( 'transient_failure', 'unavailable' );
			}
			$inserted = $this->analysis_by_uuid( $tables, $analysis_uuid, true );
			if ( ! is_array( $inserted ) || ! $this->same_new_analysis( $inserted, $new_row ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$candidates = array();
			foreach ( $peers as $peer ) {
				if ( $peer['scan_entry_id'] === $entry['id'] ) {
					continue;
				}
				if ( ! $this->peer_authority( $tables, $peer, $session, $source ) ) {
					return $this->abort( 'conflict', 'conflict' );
				}
					$left      = $peer['id'] < $inserted['id'] ? $peer : $inserted;
					$right     = $peer['id'] < $inserted['id'] ? $inserted : $peer;
					$basis     = $this->duplicate_basis( $input['scan_ref'], $analysis );
					$candidate = $this->candidate_row( $input['scan_ref'], $left, $right, $basis, $input['actor'], $timestamp );
				if ( null === $candidate ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
					$existing_candidate = $this->candidate_by_pair( $tables, $session['id'], $left['id'], $right['id'], self::DUPLICATE_BASIS_KIND, true );
				if ( false === $existing_candidate ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( is_array( $existing_candidate ) ) {
					if ( ! $this->same_candidate( $existing_candidate, $candidate ) ) {
						return $this->abort( 'conflict', 'conflict' );
					}
					$candidates[] = $existing_candidate;
					continue;
				}
					$candidate['candidate_uuid'] = $this->new_uuid();
				if ( null === $candidate['candidate_uuid'] || ! $this->insert_candidate( $tables, $candidate ) ) {
					$race_candidate = $this->candidate_by_pair( $tables, $session['id'], $left['id'], $right['id'], self::DUPLICATE_BASIS_KIND, true );
					if ( is_array( $race_candidate ) && $this->same_candidate( $race_candidate, $candidate ) ) {
						$candidates[] = $race_candidate;
						continue;
					}
					return $this->abort( is_array( $race_candidate ) ? 'conflict' : 'transient_failure', is_array( $race_candidate ) ? 'conflict' : 'unavailable' );
				}
					$stored_candidate = $this->candidate_by_uuid( $tables, $candidate['candidate_uuid'], true );
				if ( ! is_array( $stored_candidate ) || ! $this->same_candidate( $stored_candidate, $candidate ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
					$candidates[] = $stored_candidate;
			}
			if ( ! $this->commit() ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$post = $this->analysis_by_uuid( $tables, $analysis_uuid, false );
			if ( ! is_array( $post ) || ! $this->same_new_analysis( $post, $new_row ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			foreach ( $candidates as $candidate ) {
				$check = $this->candidate_by_uuid( $tables, $candidate['candidate_uuid'], false );
				if ( ! is_array( $check ) || ! $this->same_candidate( $check, $candidate ) ) {
					return self::failure( 'transient_failure', 'unavailable' );
				}
			}
			return self::success( $this->descriptor( $post ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Inspect immutable evidence through its finite analysis locator.
	 *
	 * @param array<string,mixed> $request Exact analysis locator and expected evidence binding.
	 * @return array<string,mixed>
	 */
	public function inspect( array $request ): array {
		$input = Free_Library_Source_Analysis_Evidence_Contract::validate_inspect_request( $request );
		if ( null === $input ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		$row = $this->analysis_by_request( $tables, $input );
		if ( false === $row ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return is_array( $row ) ? self::success( $this->descriptor( $row ) ) : self::failure( 'not_found' );
	}

	/**
	 * Load one ephemeral local-mount analysis target for trusted in-process
	 * composition.  This is deliberately not the public inspection projection:
	 * it contains the protected locator needed by the detached analyzer and must
	 * never be exposed by a route, job payload, log, or browser response.
	 *
	 * @param array<string,mixed> $request Exact scan-entry binding for the local-analysis target.
	 * @return array<string,mixed>
	 */
	public function load_local_analysis_target( array $request ): array {
		$keys = array( 'schema_version', 'scan_ref', 'entry_fingerprint' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $request['scan_ref'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $request['entry_fingerprint'] ?? null ) ) {
			return self::target_failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->begin_transaction() ) {
			return self::target_failure( null !== $ready ? (string) $ready['reason_code'] : 'transient_failure', 'unavailable' );
		}
		try {
			$session = $this->session_by_ref( $tables, $request['scan_ref'], false );
			if ( false === $session ) {
				return $this->target_abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $session ) {
				return $this->target_abort( 'not_found' );
			}
			if ( 'completed' !== $session['lifecycle_state'] ) {
				return $this->target_abort( 'conflict', 'conflict' );
			}
			$source = $this->local_source_for_session( $tables, $session );
			if ( false === $source ) {
				return $this->target_abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $source ) {
				return $this->target_abort( 'conflict', 'conflict' );
			}
			$entry = $this->entry_by_fingerprint( $tables, $session['id'], $request['entry_fingerprint'], false );
			if ( false === $entry ) {
				return $this->target_abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $entry ) {
				return $this->target_abort( 'not_found' );
			}
			if ( ! $this->valid_observed_entry( $entry ) || null === $entry['source_object_id'] || $entry['entry_fingerprint'] !== $request['entry_fingerprint'] ) {
				return $this->target_abort( 'conflict', 'conflict' );
			}
			$object = $this->object_by_id( $tables, $entry['source_object_id'], false, $source );
			if ( false === $object ) {
				return $this->target_abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $object || ! $this->valid_current_object( $object, $source, $entry, $session['id'] ) || ! is_int( $object['size_bytes'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $object['etag_fingerprint'] ) ) {
				return $this->target_abort( 'conflict', 'conflict' );
			}
			$target = array(
				'schema_version'                  => self::SCHEMA_VERSION,
				'scan_ref'                        => $session['scan_ref'],
				'source_id'                       => $source['source_uuid'],
				'source_configuration_generation' => $source['configuration_generation'],
				'entry_fingerprint'               => $entry['entry_fingerprint'],
				'entry_evidence_fingerprint'      => $entry['evidence_fingerprint'],
				'source_object_uuid'              => $object['object_uuid'],
				'source_object_ref'               => array(
					'schema_version'                  => self::SCHEMA_VERSION,
					'source_id'                       => $source['source_uuid'],
					'source_configuration_generation' => $source['configuration_generation'],
					'identity_kind'                   => $object['identity_kind'],
					'identity_fingerprint'            => $object['identity_fingerprint'],
					'locator_ref'                     => $object['locator_ref'],
					'locator_fingerprint'             => $object['locator_fingerprint'],
					'observation_revision'            => $object['observation_revision'],
				),
				'size_bytes'                      => $object['size_bytes'],
				'etag_fingerprint'                => $object['etag_fingerprint'],
			);
			if ( ! $this->commit() ) {
				return $this->target_abort( 'transient_failure', 'unavailable' );
			}
			return self::target_success( $target );
		} catch ( Throwable $exception ) {
			return $this->target_abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Reprove completed scan evidence and report finite review counts.
	 *
	 * @param array<string,mixed> $request Scan reference and analysis-policy binding to review.
	 * @return array<string,mixed>
	 */
	public function review_status( array $request ): array {
		$input = Free_Library_Source_Analysis_Evidence_Contract::validate_review_request( $request );
		if ( null === $input ) {
			return self::review( 'invalid' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready ) {
			return self::review_failure( (string) $ready['reason_code'], (string) $ready['state'] );
		}
		if ( null === $tables || ! $this->begin_transaction() ) {
			return self::review_failure( 'transient_failure', 'unavailable' );
		}
		try {
			$session = $this->session_by_ref( $tables, $input['scan_ref'], true );
			if ( false === $session ) {
				return $this->review_abort_failure( 'transient_failure', 'unavailable' );
			}
			if ( null === $session ) {
				return $this->review_abort( 'not_found' );
			}
			$counts = array(
				'observed_count'    => 0,
				'analysed_count'    => 0,
				'complete_count'    => 0,
				'partial_count'     => 0,
				'unsupported_count' => 0,
			);
			if ( 'completed' !== $session['lifecycle_state'] ) {
				$analyses = $this->analysis_rows_for_scan( $tables, $session['id'], $input['analysis_contract_version'], $input['analysis_policy_fingerprint'], true );
				if ( false === $analyses ) {
					return $this->review_abort_failure( 'transient_failure', 'unavailable' );
				}
				$counts['analysed_count'] = count( $analyses );
				if ( ! $this->commit() ) {
					return $this->review_abort_failure( 'transient_failure', 'unavailable' );
				}
				return self::review_with_counts( 'incomplete', $counts );
			}
			$source = $this->source_for_session( $tables, $session, true );
			if ( false === $source ) {
				return $this->review_abort_failure( 'transient_failure', 'unavailable' );
			}
			if ( null === $source ) {
				return $this->review_abort( 'stale' );
			}
			$entries = $this->entries_for_scan( $tables, $session['id'], true );
			if ( false === $entries ) {
				return $this->review_abort_failure( 'transient_failure', 'unavailable' );
			}
			$observed = array();
			$findings = 0;
			foreach ( $entries as $entry ) {
				if ( 'finding' === $entry['entry_state'] ) {
					if ( null !== $entry['source_object_id'] || null !== $entry['source_object_observation_revision'] || ! $this->valid_finding_reason( $entry['reason_code'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $entry['evidence_fingerprint'] ) || ! hash_equals( self::finding_evidence_fingerprint( $entry['entry_fingerprint'], $entry['reason_code'] ), $entry['evidence_fingerprint'] ) ) {
						return $this->review_abort( 'invalid' );
					}
					++$findings;
					continue;
				}
				if ( ! $this->valid_observed_entry( $entry ) ) {
					return $this->review_abort( 'invalid' );
				}
				$object = $this->object_by_id( $tables, $entry['source_object_id'], true, $source );
				if ( false === $object ) {
					return $this->review_abort_failure( 'transient_failure', 'unavailable' );
				}
				if ( null === $object || ! $this->valid_current_object( $object, $source, $entry, $session['id'] ) ) {
					return $this->review_abort( 'stale' );
				}
				$observed[ $entry['id'] ] = array(
					'entry'  => $entry,
					'object' => $object,
				);
			}
			$counts['observed_count'] = count( $observed );
			// Discovery pages write membership only for new, changed, returning and
			// finding observations, so observed and total entry rows may be sparse
			// against the session counts; findings remain exact.
			if ( $session['examined_count'] !== $session['observed_count'] + $session['finding_count'] || $counts['observed_count'] > $session['observed_count'] || $findings !== $session['finding_count'] || count( $entries ) > $session['examined_count'] ) {
				return $this->review_abort( 'invalid' );
			}
			$analyses = $this->analysis_rows_for_scan( $tables, $session['id'], $input['analysis_contract_version'], $input['analysis_policy_fingerprint'], true );
			if ( false === $analyses ) {
				return $this->review_abort_failure( 'transient_failure', 'unavailable' );
			}
			$seen = array();
			foreach ( $analyses as $analysis ) {
				if ( ! isset( $observed[ $analysis['scan_entry_id'] ] ) || isset( $seen[ $analysis['scan_entry_id'] ] ) ) {
					return $this->review_abort( 'invalid' );
				}
				$entry  = $observed[ $analysis['scan_entry_id'] ]['entry'];
				$object = $observed[ $analysis['scan_entry_id'] ]['object'];
				if ( ! $this->analysis_matches_authority( $analysis, $session, $source, $entry, $object ) ) {
					return $this->review_abort( 'stale' );
				}
				$seen[ $analysis['scan_entry_id'] ] = true;
				++$counts['analysed_count'];
				++$counts[ $analysis['analysis_state'] . '_count' ];
			}
			if ( ! $this->commit() ) {
				return $this->review_abort_failure( 'transient_failure', 'unavailable' );
			}
			if ( $counts['analysed_count'] < $counts['observed_count'] ) {
				return self::review_with_counts( 'incomplete', $counts );
			}
			return self::review_with_counts( $counts['analysed_count'] === $counts['observed_count'] ? 'current' : 'invalid', $counts );
		} catch ( Throwable $exception ) {
			return $this->review_abort_failure( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Bind normalized analysis to the exact scan, source and object observations.
	 *
	 * @param array<string,mixed> $input Validated record request and actor identity.
	 * @param array<string,mixed> $session Validated scan-session row.
	 * @param array<string,mixed> $source Validated current source configuration.
	 * @param array<string,mixed> $entry Normalized scan entry and its observation evidence.
	 * @param array<string,mixed> $object Normalized current source-object evidence.
	 * @param array<string,mixed> $analysis Validated finite analysis fields.
	 * @return array<string,mixed>|null
	 */
	private function evidence_material( array $input, array $session, array $source, array $entry, array $object, array $analysis ): ?array {
		$document    = array(
			'domain'                             => Free_Library_Source_Analysis_Evidence_Contract::EVIDENCE_DOMAIN,
			'scan_ref'                           => $input['scan_ref'],
			'source_uuid'                        => $source['source_uuid'],
			'source_configuration_generation'    => $source['configuration_generation'],
			'entry_fingerprint'                  => $entry['entry_fingerprint'],
			'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
			'source_object_uuid'                 => $object['object_uuid'],
			'source_object_observation_revision' => $object['observation_revision'],
			'analysis_contract_version'          => $input['analysis_contract_version'],
			'analysis_policy_fingerprint'        => $input['analysis_policy_fingerprint'],
			'analysis'                           => $analysis,
		);
		$fingerprint = Free_Library_Source_Analysis_Evidence_Contract::evidence_fingerprint( $document );
		return null === $fingerprint ? null : array(
			'document'             => $document,
			'evidence_fingerprint' => $fingerprint,
		);
	}

	/**
	 * Build the immutable analysis row for persistence.
	 *
	 * @param string              $uuid Exact analysis UUID.
	 * @param array<string,mixed> $session Validated scan-session row.
	 * @param array<string,mixed> $entry Normalized scan entry and its observation evidence.
	 * @param array<string,mixed> $source Validated current source configuration.
	 * @param array<string,mixed> $object Normalized current source-object evidence.
	 * @param array<string,mixed> $input Validated record request and actor identity.
	 * @param array<string,mixed> $analysis Validated finite analysis fields.
	 * @param string              $evidence Immutable evidence fingerprint.
	 * @param string              $timestamp Validated persistence timestamp.
	 * @return array<string,mixed>
	 */
	private function analysis_row( string $uuid, array $session, array $entry, array $source, array $object, array $input, array $analysis, string $evidence, string $timestamp ): array {
		return array(
			'id'                                 => null,
			'analysis_uuid'                      => $uuid,
			'scan_id'                            => $session['id'],
			'scan_entry_id'                      => $entry['id'],
			'source_object_id'                   => $object['id'],
			'source_object_observation_revision' => $object['observation_revision'],
			'source_configuration_generation'    => $source['configuration_generation'],
			'entry_fingerprint'                  => $entry['entry_fingerprint'],
			'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
			'analysis_contract_version'          => 1,
			'analysis_policy_fingerprint'        => $input['analysis_policy_fingerprint'],
			'analysis_state'                     => $analysis['analysis_state'],
			'reason_code'                        => $analysis['reason_code'],
			'detected_media_type'                => $analysis['detected_media_type'],
			'classifier_kind'                    => $analysis['classifier_kind'],
			'classifier_version'                 => 1,
			'sniffed_bytes'                      => $analysis['sniffed_bytes'],
			'hashed_bytes'                       => $analysis['hashed_bytes'],
			'metadata_status'                    => $analysis['metadata_status'],
			'content_fingerprint_kind'           => $analysis['content_fingerprint_kind'],
			'content_fingerprint_key_version'    => $analysis['content_fingerprint_key_version'],
			'content_fingerprint'                => $analysis['content_fingerprint'],
			'evidence_fingerprint'               => $evidence,
			'created_by'                         => $input['actor'],
			'created_at'                         => $timestamp,
		);
	}

	/**
	 * Insert the bound analysis row with prepared values.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $row Validated stored analysis or candidate row.
	 * @return bool
	 */
	private function insert_analysis( array $tables, array $row ): bool {
		$sql = "INSERT INTO {$tables['analyses']} (analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at) VALUES (%s, %d, %d, %d, %d, %d, %s, %s, %d, %s, %s, %s, %s, %s, %d, %d, %d, %s, NULLIF(%s, ''), NULLIF(%d, 0), NULLIF(%s, ''), %s, %d, %s)";
		return $this->write( $sql, array( $row['analysis_uuid'], $row['scan_id'], $row['scan_entry_id'], $row['source_object_id'], $row['source_object_observation_revision'], $row['source_configuration_generation'], $row['entry_fingerprint'], $row['entry_evidence_fingerprint'], 1, $row['analysis_policy_fingerprint'], $row['analysis_state'], $row['reason_code'], $row['detected_media_type'], $row['classifier_kind'], 1, $row['sniffed_bytes'], $row['hashed_bytes'], $row['metadata_status'], $row['content_fingerprint_kind'], $row['content_fingerprint_key_version'], $row['content_fingerprint'], $row['evidence_fingerprint'], $row['created_by'], $row['created_at'] ) );
	}

	/**
	 * Insert a blinded duplicate candidate with prepared values.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $row Validated stored analysis or candidate row.
	 * @return bool
	 */
	private function insert_candidate( array $tables, array $row ): bool {
		$sql = "INSERT INTO {$tables['candidates']} (candidate_uuid, scan_id, left_analysis_id, right_analysis_id, basis_kind, basis_fingerprint, evidence_fingerprint, created_by, created_at) VALUES (%s, %d, %d, %d, %s, %s, %s, %d, %s)";
		return $this->write( $sql, array( $row['candidate_uuid'], $row['scan_id'], $row['left_analysis_id'], $row['right_analysis_id'], $row['basis_kind'], $row['basis_fingerprint'], $row['evidence_fingerprint'], $row['created_by'], $row['created_at'] ) );
	}

	/**
	 * Bind duplicate-candidate evidence to both ordered analyses.
	 *
	 * @param string              $scan_ref Exact scan reference.
	 * @param array<string,mixed> $left Analysis row with the lower numeric identity.
	 * @param array<string,mixed> $right Analysis row with the higher numeric identity.
	 * @param string              $basis Blinded duplicate-basis fingerprint.
	 * @param int                 $actor Explicit actor identifier recorded with the evidence.
	 * @param string              $timestamp Validated persistence timestamp.
	 * @return array<string,mixed>|null
	 */
	private function candidate_row( string $scan_ref, array $left, array $right, string $basis, int $actor, string $timestamp ): ?array {
		$evidence = Free_Library_Source_Analysis_Evidence_Contract::duplicate_evidence_fingerprint(
			array(
				'domain'                     => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_EVIDENCE_DOMAIN,
				'scan_ref'                   => $scan_ref,
				'basis_fingerprint'          => $basis,
				'left_analysis_uuid'         => $left['analysis_uuid'],
				'right_analysis_uuid'        => $right['analysis_uuid'],
				'left_evidence_fingerprint'  => $left['evidence_fingerprint'],
				'right_evidence_fingerprint' => $right['evidence_fingerprint'],
			)
		);
		return null === $evidence ? null : array(
			'id'                   => null,
			'candidate_uuid'       => null,
			'scan_id'              => $left['scan_id'],
			'left_analysis_id'     => $left['id'],
			'right_analysis_id'    => $right['id'],
			'basis_kind'           => self::DUPLICATE_BASIS_KIND,
			'basis_fingerprint'    => $basis,
			'evidence_fingerprint' => $evidence,
			'created_by'           => $actor,
			'created_at'           => $timestamp,
		);
	}

	/**
	 * Derive the blinded duplicate basis scoped to the scan.
	 *
	 * @param string              $scan_ref Exact scan reference.
	 * @param array<string,mixed> $analysis Validated finite analysis fields.
	 * @return string|null
	 */
	private static function duplicate_basis( string $scan_ref, array $analysis ): ?string {
		return Free_Library_Source_Analysis_Evidence_Contract::duplicate_basis_fingerprint(
			array(
				'domain'                          => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_BASIS_DOMAIN,
				'scan_ref'                        => $scan_ref,
				'content_fingerprint_kind'        => $analysis['content_fingerprint_kind'],
				'content_fingerprint_key_version' => $analysis['content_fingerprint_key_version'],
				'content_fingerprint'             => $analysis['content_fingerprint'],
			)
		);
	}

	/**
	 * Compare persisted analysis with immutable evidence and expected row identities.
	 *
	 * @param array<string,mixed> $row Validated stored analysis or candidate row.
	 * @param array<string,mixed> $evidence Prepared immutable evidence document and fingerprint.
	 * @param int                 $actor Explicit actor identifier recorded with the evidence.
	 * @param int|null            $scan_id Expected scan identity, or null when unconstrained.
	 * @param int|null            $scan_entry_id Expected scan-entry identity, or null when unconstrained.
	 * @param int|null            $source_object_id Expected object identity, or null when unconstrained.
	 * @return bool
	 */
	private function same_analysis( array $row, array $evidence, int $actor, ?int $scan_id = null, ?int $scan_entry_id = null, ?int $source_object_id = null ): bool {
		$document = $evidence['document'];
		$analysis = $document['analysis'];
		return ( null === $scan_id || $row['scan_id'] === $scan_id ) && ( null === $scan_entry_id || $row['scan_entry_id'] === $scan_entry_id ) && ( null === $source_object_id || $row['source_object_id'] === $source_object_id ) && $row['source_configuration_generation'] === $document['source_configuration_generation'] && $row['entry_fingerprint'] === $document['entry_fingerprint'] && $row['entry_evidence_fingerprint'] === $document['entry_evidence_fingerprint'] && $row['source_object_observation_revision'] === $document['source_object_observation_revision'] && $row['analysis_contract_version'] === $document['analysis_contract_version'] && $row['analysis_policy_fingerprint'] === $document['analysis_policy_fingerprint'] && $row['analysis_state'] === $analysis['analysis_state'] && $row['reason_code'] === $analysis['reason_code'] && $row['detected_media_type'] === $analysis['detected_media_type'] && $row['classifier_kind'] === $analysis['classifier_kind'] && $row['classifier_version'] === $analysis['classifier_version'] && $row['sniffed_bytes'] === $analysis['sniffed_bytes'] && $row['hashed_bytes'] === $analysis['hashed_bytes'] && $row['metadata_status'] === $analysis['metadata_status'] && $row['content_fingerprint_kind'] === $analysis['content_fingerprint_kind'] && $row['content_fingerprint_key_version'] === $analysis['content_fingerprint_key_version'] && $row['content_fingerprint'] === $analysis['content_fingerprint'] && hash_equals( $row['evidence_fingerprint'], $evidence['evidence_fingerprint'] ) && $row['created_by'] === $actor;
	}

	/**
	 * Compare inserted fields while allowing the database-assigned numeric identity.
	 *
	 * @param array<string,mixed> $row Validated stored analysis or candidate row.
	 * @param array<string,mixed> $expected Expected immutable row fields.
	 * @return bool
	 */
	private function same_new_analysis( array $row, array $expected ): bool {
		foreach ( array_keys( $expected ) as $key ) {
			if ( 'id' === $key ) {
				continue;
			}
			if ( $row[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		}
		return null !== $row['id'];
	}

	/**
	 * Compare the immutable duplicate-pair and evidence fields.
	 *
	 * @param array<string,mixed> $row Validated stored analysis or candidate row.
	 * @param array<string,mixed> $expected Expected immutable row fields.
	 * @return bool
	 */
	private function same_candidate( array $row, array $expected ): bool {
		foreach ( array( 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind', 'basis_fingerprint', 'evidence_fingerprint', 'created_by' ) as $key ) {
			if ( $row[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Reprove a peer entry, object and analysis against current source evidence.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $peer Stored peer-analysis row.
	 * @param array<string,mixed>  $session Validated scan-session row.
	 * @param array<string,mixed>  $source Validated current source configuration.
	 * @return bool
	 */
	private function peer_authority( array $tables, array $peer, array $session, array $source ): bool {
		$entry = $this->entry_by_id( $tables, $peer['scan_entry_id'], true );
		if ( ! is_array( $entry ) || ! $this->valid_observed_entry( $entry ) ) {
			return false;
		}
		$object = $this->object_by_id( $tables, $entry['source_object_id'], true, $source );
		return is_array( $object ) && $this->valid_current_object( $object, $source, $entry, $session['id'] ) && $this->analysis_matches_authority( $peer, $session, $source, $entry, $object );
	}

	/**
	 * Bind stored analysis evidence to the current source and object observations.
	 *
	 * @param array<string,mixed> $analysis Stored analysis row to reprove against current authority.
	 * @param array<string,mixed> $session Validated scan-session row.
	 * @param array<string,mixed> $source Validated current source configuration.
	 * @param array<string,mixed> $entry Normalized scan entry and its observation evidence.
	 * @param array<string,mixed> $object Normalized current source-object evidence.
	 * @return bool
	 */
	private function analysis_matches_authority( array $analysis, array $session, array $source, array $entry, array $object ): bool {
		$document = array(
			'domain'                             => Free_Library_Source_Analysis_Evidence_Contract::EVIDENCE_DOMAIN,
			'scan_ref'                           => $session['scan_ref'],
			'source_uuid'                        => $source['source_uuid'],
			'source_configuration_generation'    => $source['configuration_generation'],
			'entry_fingerprint'                  => $entry['entry_fingerprint'],
			'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
			'source_object_uuid'                 => $object['object_uuid'],
			'source_object_observation_revision' => $object['observation_revision'],
			'analysis_contract_version'          => $analysis['analysis_contract_version'],
			'analysis_policy_fingerprint'        => $analysis['analysis_policy_fingerprint'],
			'analysis'                           => array(
				'analysis_state'                  => $analysis['analysis_state'],
				'reason_code'                     => $analysis['reason_code'],
				'detected_media_type'             => $analysis['detected_media_type'],
				'classifier_kind'                 => $analysis['classifier_kind'],
				'classifier_version'              => $analysis['classifier_version'],
				'sniffed_bytes'                   => $analysis['sniffed_bytes'],
				'hashed_bytes'                    => $analysis['hashed_bytes'],
				'metadata_status'                 => $analysis['metadata_status'],
				'content_fingerprint_kind'        => $analysis['content_fingerprint_kind'],
				'content_fingerprint_key_version' => $analysis['content_fingerprint_key_version'],
				'content_fingerprint'             => $analysis['content_fingerprint'],
			),
		);
		$expected = Free_Library_Source_Analysis_Evidence_Contract::evidence_fingerprint( $document );
		return 1 === $analysis['analysis_contract_version'] && $analysis['scan_id'] === $session['id'] && $analysis['source_object_id'] === $object['id'] && $analysis['source_object_observation_revision'] === $object['observation_revision'] && $analysis['source_configuration_generation'] === $source['configuration_generation'] && $analysis['entry_fingerprint'] === $entry['entry_fingerprint'] && $analysis['entry_evidence_fingerprint'] === $entry['evidence_fingerprint'] && null !== $expected && hash_equals( $expected, $analysis['evidence_fingerprint'] ) && null !== Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $document['analysis'], $object['size_bytes'] );
	}

	/**
	 * Project the finite analysis descriptor without its content fingerprint.
	 *
	 * @param array<string,mixed> $row Verified stored analysis row.
	 * @return array<string,mixed>
	 */
	private function descriptor( array $row ): array {
		return array(
			'analysis_ref'                => self::ANALYSIS_PREFIX . $row['analysis_uuid'],
			'analysis_contract_version'   => $row['analysis_contract_version'],
			'analysis_policy_fingerprint' => $row['analysis_policy_fingerprint'],
			'analysis_state'              => $row['analysis_state'],
			'reason_code'                 => $row['reason_code'],
			'detected_media_type'         => $row['detected_media_type'],
			'classifier_kind'             => $row['classifier_kind'],
			'classifier_version'          => $row['classifier_version'],
			'sniffed_bytes'               => $row['sniffed_bytes'],
			'hashed_bytes'                => $row['hashed_bytes'],
			'metadata_status'             => $row['metadata_status'],
			'content_fingerprint_present' => null !== $row['content_fingerprint'],
			'evidence_fingerprint'        => $row['evidence_fingerprint'],
			'actor'                       => $row['created_by'],
			'created_at'                  => $row['created_at'],
		);
	}

	/**
	 * Build the finite accepted analysis result.
	 *
	 * @param array<string,mixed> $analysis Validated finite analysis fields.
	 * @return array<string,mixed>
	 */
	private static function success( array $analysis ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'analysis'       => $analysis,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Build a finite analysis failure without an analysis descriptor.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'analysis'       => null,
			'reason_code'    => $reason,
		);
	}
	/**
	 * Build the finite accepted local-analysis target result.
	 *
	 * @param array<string,mixed> $target Validated local-analysis target.
	 * @return array<string,mixed>
	 */
	private static function target_success( array $target ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'target'         => $target,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Build a finite local-analysis target failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private static function target_failure( string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'target'         => null,
			'reason_code'    => $reason,
		);
	}
	/**
	 * Build a review result with zero outcome counts.
	 *
	 * @param string $status Finite review-status label.
	 * @return array<string,mixed>
	 */
	private static function review( string $status ): array {
		return self::review_with_counts(
			$status,
			array(
				'observed_count'    => 0,
				'analysed_count'    => 0,
				'complete_count'    => 0,
				'partial_count'     => 0,
				'unsupported_count' => 0,
			)
		);
	}
	/**
	 * Build a finite review status with the supplied counts.
	 *
	 * @param string            $status Finite review-status label.
	 * @param array<string,int> $counts Accumulated review outcome counts.
	 * @return array<string,mixed>
	 */
	private static function review_with_counts( string $status, array $counts ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'review_status'  => in_array( $status, array( 'current', 'incomplete', 'stale', 'invalid', 'not_found' ), true ) ? $status : 'invalid',
			'counts'         => $counts,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Build a failed review result with zero outcome counts.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private static function review_failure( string $reason, string $state ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'unavailable',
			'review_status'  => 'invalid',
			'counts'         => array(
				'observed_count'    => 0,
				'analysed_count'    => 0,
				'complete_count'    => 0,
				'partial_count'     => 0,
				'unsupported_count' => 0,
			),
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure',
		);
	}
	/**
	 * Attempt rollback before returning an analysis failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}
	/**
	 * Attempt rollback before returning a local-target failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private function target_abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::target_failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::target_failure( $reason, $state );
	}
	/**
	 * Attempt rollback before returning the supplied review status.
	 *
	 * @param string $status Finite review-status label.
	 * @return array<string,mixed>
	 */
	private function review_abort( string $status ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::review_failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::review( $status );
	}
	/**
	 * Attempt rollback before returning a failed review result.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Finite result-state label.
	 * @return array<string,mixed>
	 */
	private function review_abort_failure( string $reason, string $state ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::review_failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::review_failure( $reason, $state );
	}

	/**
	 * Require source-schema readiness proof with no reported writes.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Resolve the analysis table names under the validated prefix.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ) {
			return null;
		}
		$tables = array(
			'sources'    => $this->table_prefix . 'catalogue_sources',
			'sessions'   => $this->table_prefix . 'source_scan_sessions',
			'entries'    => $this->table_prefix . 'source_scan_entries',
			'objects'    => $this->table_prefix . 'source_objects',
			'analyses'   => $this->table_prefix . 'source_scan_analyses',
			'candidates' => $this->table_prefix . 'source_scan_duplicates',
		);
		foreach ( $tables as $table ) {
			if ( strlen( $table ) > 64 ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Read and validate one scan session with optional row locking.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param string               $scan_ref Exact scan reference.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function session_by_ref( array $tables, string $scan_ref, bool $lock ) {
		$row = $this->row( "SELECT id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, traversal_contract_version, traversal_policy_fingerprint, lifecycle_state, revision, cursor_state, cursor_fingerprint, examined_count, observed_count, finding_count, created_by, updated_by, created_at, updated_at, completed_at FROM {$tables['sessions']} WHERE scan_fingerprint = %s AND scan_ref = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( hash( 'sha256', $scan_ref ), $scan_ref ) );
		if ( false === $row || null === $row ) {
			return $row;
		}
		$keys = array( 'id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_state', 'cursor_fingerprint', 'examined_count', 'observed_count', 'finding_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		if ( array_keys( $row ) !== $keys ) {
			return false;
		}
		$examined          = $this->count_db( $row['examined_count'] );
		$observed          = $this->count_db( $row['observed_count'] );
		$findings          = $this->count_db( $row['finding_count'] );
		$revision          = $this->positive_db( $row['revision'] );
		$traversal_version = $this->positive_db( $row['traversal_contract_version'] );
		$completed         = 'completed' === $row['lifecycle_state'];
		if ( $row['scan_ref'] !== $scan_ref || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $row['scan_ref'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['scan_fingerprint'] ) || hash( 'sha256', $scan_ref ) !== $row['scan_fingerprint'] || null === $this->positive_db( $row['id'] ) || null === $this->positive_db( $row['source_id'] ) || null === $this->positive_db( $row['source_configuration_generation'] ) || ! in_array( $traversal_version, array( 1, 2, 3 ), true ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['traversal_policy_fingerprint'] ) || null === $revision || ! is_string( $row['cursor_state'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['cursor_fingerprint'] ) || null === $this->cursor_from_payload( $row['cursor_state'], $row['cursor_fingerprint'], $traversal_version ) || null === $examined || null === $observed || null === $findings || $observed + $findings !== $examined || null === $this->positive_db( $row['created_by'] ) || null === $this->positive_db( $row['updated_by'] ) || ! $this->valid_timestamp( $row['created_at'] ) || ! $this->valid_timestamp( $row['updated_at'] ) || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed' ), true ) || ( null !== $row['completed_at'] && ! $this->valid_timestamp( $row['completed_at'] ) ) || ( $completed && null === $row['completed_at'] ) || ( ! $completed && null !== $row['completed_at'] ) || ( 'prepared' === $row['lifecycle_state'] && ( 1 !== $revision || 0 !== $examined ) ) || ( 'active' === $row['lifecycle_state'] && 2 > $revision ) || ( $completed && ( 3 > $revision || ! $this->cursor_completed( $row['cursor_state'], $row['cursor_fingerprint'], $traversal_version ) ) ) ) {
			return false;
		}
		return array(
			'id'                              => $this->positive_db( $row['id'] ),
			'scan_ref'                        => $row['scan_ref'],
			'scan_fingerprint'                => $row['scan_fingerprint'],
			'source_id'                       => $this->positive_db( $row['source_id'] ),
			'source_configuration_generation' => $this->positive_db( $row['source_configuration_generation'] ),
			'traversal_contract_version'      => $traversal_version,
			'traversal_policy_fingerprint'    => $row['traversal_policy_fingerprint'],
			'lifecycle_state'                 => $row['lifecycle_state'],
			'revision'                        => $revision,
			'cursor_state'                    => $row['cursor_state'],
			'cursor_fingerprint'              => $row['cursor_fingerprint'],
			'examined_count'                  => $examined,
			'observed_count'                  => $observed,
			'finding_count'                   => $findings,
			'created_by'                      => $this->positive_db( $row['created_by'] ),
			'updated_by'                      => $this->positive_db( $row['updated_by'] ),
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
			'completed_at'                    => $row['completed_at'],
		);
	}

	/**
	 * Reprove the scan store's closed cursor contract from its canonical payload.
	 * Analysis evidence must not authorize itself from a lifecycle label alone.
	 *
	 * @param mixed    $payload Stored canonical cursor JSON.
	 * @param mixed    $fingerprint Expected evidence fingerprint.
	 * @param int|null $expected_version Expected traversal contract version, or null.
	 * @return array<string,mixed>|null
	 */
	private function cursor_from_payload( $payload, $fingerprint, ?int $expected_version ): ?array {
		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $payload, $fingerprint );
		if ( 'accepted' !== ( $verified['state'] ?? null ) ) {
			return null;
		}
		try {
			$value = json_decode( $payload, true, 16, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		$canonical = is_array( $value ) ? $this->canonical_cursor( $value, $expected_version ) : null;
		return null !== $canonical && $canonical['payload'] === $payload && hash_equals( $canonical['fingerprint'], $fingerprint ) ? $value : null;
	}

	/**
	 * Validate a supported cursor and return its canonical JSON binding.
	 *
	 * @param array<string,mixed> $cursor Decoded closed cursor document.
	 * @param int|null            $expected_version Expected traversal contract version, or null.
	 * @return array{payload:string,fingerprint:string}|null
	 */
	private function canonical_cursor( array $cursor, ?int $expected_version ): ?array {
		$version = $cursor['schema_version'] ?? null;
		if ( ! is_int( $version ) ) {
			return null;
		}
		if ( ! in_array( $version, array( 1, 2, 3 ), true ) || $version !== $expected_version ) {
			return null;
		}
		if ( 3 === $version ) {
			return $this->canonical_ready_spool_cursor( $cursor );
		}
		if ( ! self::exact_keys( $cursor, array( 'schema_version', 'ordering', 'frames' ) ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ! is_array( $cursor['frames'] ?? null ) || count( $cursor['frames'] ) > 64 ) {
			return null;
		}
		foreach ( $cursor['frames'] as $index => $frame ) {
			if ( ! is_array( $frame ) || ! self::exact_keys( $frame, array( 'directory', 'after_name_b64url' ) ) || ( 0 === $index ? null !== $frame['directory'] : ! Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] ) ) || ! self::valid_after_name( $frame['after_name_b64url'], 2 === $version ? 4096 : 255 ) ) {
				return null;
			}
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		return 'accepted' === ( $encoded['state'] ?? null ) ? array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
		) : null;
	}

	/**
	 * Validate a ready-spool cursor and its canonical JSON binding.
	 *
	 * @param array<string,mixed> $cursor Decoded closed cursor document.
	 * @return array{payload:string,fingerprint:string}|null
	 */
	private function canonical_ready_spool_cursor( array $cursor ): ?array {
		$keys = array( 'schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete' );
		if ( ! self::exact_keys( $cursor, $keys ) || 3 !== ( $cursor['schema_version'] ?? null ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ( null !== $cursor['directory_locator'] && ! Free_Library_Local_Mount_Allowlist::valid_locator( $cursor['directory_locator'] ) ) || ! is_bool( $cursor['complete'] ?? null ) ) {
			return null;
		}
		$unbound = null === $cursor['spool_ref'] && null === $cursor['spool_revision'] && null === $cursor['manifest_fingerprint'] && null === $cursor['expected_entry_count'] && null === $cursor['expected_byte_count'];
		if ( $unbound ) {
			if ( 0 !== $cursor['after_ordinal'] || false !== $cursor['complete'] ) {
				return null;
			}
		} else {
			$entry_count   = $this->count_db( $cursor['expected_entry_count'] );
			$byte_count    = $this->count_db( $cursor['expected_byte_count'] );
			$after_ordinal = $this->count_db( $cursor['after_ordinal'] );
			if ( ! self::valid_spool_ref( $cursor['spool_ref'] ) || null === $this->positive_db( $cursor['spool_revision'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $cursor['manifest_fingerprint'] ) || null === $entry_count || null === $byte_count || ( 0 === $entry_count ? 0 !== $byte_count : $byte_count < $entry_count ) || null === $after_ordinal || $after_ordinal > $entry_count || ( $after_ordinal === $entry_count ) !== $cursor['complete'] ) {
				return null;
			}
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		return 'accepted' === ( $encoded['state'] ?? null ) ? array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
		) : null;
	}

	/**
	 * Validate absent or canonical bounded base64url continuation names.
	 *
	 * @param mixed $value Absent or canonical encoded continuation name.
	 * @param int   $max_bytes Maximum decoded continuation-name bytes.
	 * @return bool
	 */
	private static function valid_after_name( $value, int $max_bytes ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || false !== strpos( $value, '=' ) ) {
			return false;
		}
		$decoded = base64_decode( strtr( $value . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), '-_', '+/' ), true );
		return is_string( $decoded ) && strlen( $decoded ) >= 1 && strlen( $decoded ) <= $max_bytes && rtrim( strtr( base64_encode( $decoded ), '+/', '-_' ), '=' ) === $value;
	}

	/**
	 * Check the versioned spool-reference format.
	 *
	 * @param mixed $value Versioned spool-reference candidate.
	 * @return bool
	 */
	private static function valid_spool_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Confirm canonical cursor state represents completed traversal.
	 *
	 * @param mixed    $payload Stored canonical cursor JSON.
	 * @param mixed    $fingerprint Expected evidence fingerprint.
	 * @param int|null $expected_version Expected traversal contract version, or null.
	 * @return bool
	 */
	private function cursor_completed( $payload, $fingerprint, ?int $expected_version ): bool {
		$cursor = $this->cursor_from_payload( $payload, $fingerprint, $expected_version );
		return is_array( $cursor ) && ( 3 === ( $cursor['schema_version'] ?? null ) ? true === ( $cursor['complete'] ?? null ) : array() === ( $cursor['frames'] ?? null ) );
	}

	/**
	 * Compare sorted document keys with the expected key set.
	 *
	 * @param array<mixed>      $value Document whose complete key set is compared.
	 * @param array<int,string> $expected Complete expected document keys.
	 * @return bool
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Read the enabled source at the session configuration generation.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $session Validated scan-session row.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function source_for_session( array $tables, array $session, bool $lock ) {
		$row = $this->row( "SELECT id, source_uuid, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d AND configuration_generation = %d AND enabled = 1 LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $session['source_id'], $session['source_configuration_generation'] ) );
		if ( false === $row || null === $row ) {
			return $row;
		}
		if ( array_keys( $row ) !== array( 'id', 'source_uuid', 'configuration_generation', 'enabled' ) || $this->positive_db( $row['id'] ) !== $session['source_id'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['source_uuid'] ) || $this->positive_db( $row['configuration_generation'] ) !== $session['source_configuration_generation'] || 1 !== (int) $row['enabled'] ) {
			return false;
		}
		return array(
			'id'                       => $session['source_id'],
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => $session['source_configuration_generation'],
		);
	}

	/**
	 * Prove that the completed scan still belongs to an enabled local-mount
	 * source.  Other connector kinds may gain their own analyzers later; they
	 * cannot borrow this locator-bearing target projection.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $session Validated scan-session row.
	 * @return array<string,mixed>|null|false
	 */
	private function local_source_for_session( array $tables, array $session ) {
		$row = $this->row( "SELECT id, source_uuid, source_type, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d AND configuration_generation = %d AND enabled = 1 LIMIT 1", array( $session['source_id'], $session['source_configuration_generation'] ) );
		if ( false === $row || null === $row ) {
			return $row;
		}
		if ( array_keys( $row ) !== array( 'id', 'source_uuid', 'source_type', 'configuration_generation', 'enabled' ) || $this->positive_db( $row['id'] ) !== $session['source_id'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['source_uuid'] ) || ! is_string( $row['source_type'] ) || '' === $row['source_type'] || 32 < strlen( $row['source_type'] ) || 1 !== preg_match( '/^[a-z][a-z0-9_:-]*$/D', $row['source_type'] ) || $this->positive_db( $row['configuration_generation'] ) !== $session['source_configuration_generation'] || 1 !== (int) $row['enabled'] ) {
			return false;
		}
		if ( 'local_mount' !== $row['source_type'] ) {
			return null;
		}
		return array(
			'id'                       => $session['source_id'],
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => $session['source_configuration_generation'],
		);
	}

	/**
	 * Read and normalize one scan entry by its fingerprint.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param string               $fingerprint Expected evidence fingerprint.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function entry_by_fingerprint( array $tables, int $scan_id, string $fingerprint, bool $lock ) {
		return $this->normalize_entry( $this->row( "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d AND entry_fingerprint = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $scan_id, $fingerprint ) ) );
	}
	/**
	 * Read and normalize one entry by its numeric identity.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $entry_id Exact scan-entry numeric identity.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function entry_by_id( array $tables, int $entry_id, bool $lock ) {
		return $this->normalize_entry( $this->row( "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $entry_id ) ) );
	}
	/**
	 * Read and normalize the entries recorded for one scan.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function entries_for_scan( array $tables, int $scan_id, bool $lock ) {
		$rows = $this->rows( "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d ORDER BY id ASC" . ( $lock ? ' FOR UPDATE' : '' ), array( $scan_id ) );
		if ( false === $rows ) {
			return false;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$normalized = $this->normalize_entry( $row );
			if ( ! is_array( $normalized ) ) {
				return false;
			}
			$out[] = $normalized;
		}
		return $out;
	}

	/**
	 * Read the current source-object projection and normalize its evidence fields.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $object_id Exact source-object numeric identity.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @param array<string,mixed>  $source Validated current source configuration.
	 * @return array<string,mixed>|null|false
	 */
	private function object_by_id( array $tables, int $object_id, bool $lock, array $source ) {
		$sql = "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_object( $this->row( $sql, array( $object_id ) ), $source, $object_id );
	}

	/**
	 * Normalize the complete source-object observation, matching the source-scan
	 * store's identity and evidence construction.  Analysis authority cannot be
	 * established from object UUID/size alone: the locator, metadata, and source
	 * generation all participate in the immutable discovery evidence.
	 *
	 * @param array<string,mixed>|null|false $row Raw database source-object projection.
	 * @param array<string,mixed>            $source Validated current source configuration.
	 * @param int|null                       $expected_id Expected object identity, or null when unconstrained.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_object( $row, array $source, ?int $expected_id = null ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'object_uuid', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'created_at', 'updated_at' );
		if ( array_keys( $row ) !== $keys ) {
			return false;
		}
		$id         = $this->positive_db( $row['id'] );
		$generation = $this->positive_db( $row['source_configuration_generation'] );
		$revision   = $this->positive_db( $row['observation_revision'] );
		if ( null === $id || ( null !== $expected_id && $id !== $expected_id ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['object_uuid'] ) || $this->positive_db( $row['source_id'] ) !== $source['id'] || null === $generation || 'source_locator' !== $row['identity_kind'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['identity_fingerprint'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['locator_fingerprint'] ) || null === $revision || 'available' !== $row['observation_state'] || ! is_string( $row['display_name'] ) || 255 < strlen( $row['display_name'] ) || ! $this->valid_nullable_text( $row['media_type'], 191 ) || ! $this->valid_nullable_count( $row['size_bytes'] ) || ! $this->valid_nullable_timestamp( $row['modified_at'] ) || ! $this->valid_nullable_fingerprint( $row['etag_fingerprint'] ) || ! $this->valid_nullable_algorithm( $row['checksum_algorithm'] ) || ! $this->valid_nullable_fingerprint( $row['checksum_fingerprint'] ) || ( null === $row['checksum_algorithm'] ) !== ( null === $row['checksum_fingerprint'] ) || ! $this->valid_timestamp( $row['first_observed_at'] ) || ! $this->valid_timestamp( $row['last_observed_at'] ) || ! $this->valid_timestamp( $row['created_at'] ) || ! $this->valid_timestamp( $row['updated_at'] ) ) {
			return false;
		}
		$parts    = explode( '/', $row['locator_ref'] );
		$display  = end( $parts );
		$identity = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $row['locator_ref'],
				'schema_version' => 1,
				'source_id'      => $source['source_uuid'],
			)
		);
		$evidence = Free_Library_Source_Canonical_JSON::encode(
			array(
				'source_uuid'                     => $source['source_uuid'],
				'source_configuration_generation' => $generation,
				'identity_kind'                   => 'source_locator',
				'identity_fingerprint'            => $identity['fingerprint'] ?? null,
				'source_locator'                  => $row['locator_ref'],
				'locator_fingerprint'             => $row['locator_fingerprint'],
				'availability'                    => 'available',
				'display_name'                    => $row['display_name'],
				'media_type'                      => $row['media_type'],
				'size_bytes'                      => null === $row['size_bytes'] ? null : $this->count_db( $row['size_bytes'] ),
				'modified_at'                     => $row['modified_at'],
				'etag_fingerprint'                => $row['etag_fingerprint'],
				'checksum_algorithm'              => $row['checksum_algorithm'],
				'checksum_fingerprint'            => $row['checksum_fingerprint'],
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) || 'accepted' !== ( $evidence['state'] ?? null ) || $display !== $row['display_name'] || ! hash_equals( hash( 'sha256', $row['locator_ref'] ), $row['locator_fingerprint'] ) || ! hash_equals( (string) $identity['fingerprint'], $row['identity_fingerprint'] ) ) {
			return false;
		}
		return array(
			'id'                              => $id,
			'object_uuid'                     => $row['object_uuid'],
			'source_id'                       => $this->positive_db( $row['source_id'] ),
			'source_configuration_generation' => $generation,
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $row['identity_fingerprint'],
			'locator_ref'                     => $row['locator_ref'],
			'locator_fingerprint'             => $row['locator_fingerprint'],
			'observation_revision'            => $revision,
			'observation_state'               => 'available',
			'display_name'                    => $row['display_name'],
			'media_type'                      => $row['media_type'],
			'size_bytes'                      => null === $row['size_bytes'] ? null : $this->count_db( $row['size_bytes'] ),
			'modified_at'                     => $row['modified_at'],
			'etag_fingerprint'                => $row['etag_fingerprint'],
			'checksum_algorithm'              => $row['checksum_algorithm'],
			'checksum_fingerprint'            => $row['checksum_fingerprint'],
			'first_observed_at'               => $row['first_observed_at'],
			'last_observed_at'                => $row['last_observed_at'],
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
			'evidence_fingerprint'            => $evidence['fingerprint'],
		);
	}

	/**
	 * Read one analysis by its immutable scan-entry, contract and policy key.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param int                  $entry_id Exact scan-entry numeric identity.
	 * @param int                  $contract Exact analysis-contract version.
	 * @param string               $policy Exact analysis-policy fingerprint.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function analysis_by_key( array $tables, int $scan_id, int $entry_id, int $contract, string $policy, bool $lock ) {
		$sql = "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE scan_id = %d AND scan_entry_id = %d AND analysis_contract_version = %d AND analysis_policy_fingerprint = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_analysis( $this->row( $sql, array( $scan_id, $entry_id, $contract, $policy ) ) );
	}
	/**
	 * Read one analysis by UUID with optional row locking.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param string               $uuid Exact analysis UUID.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function analysis_by_uuid( array $tables, string $uuid, bool $lock ) {
		$sql = "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE analysis_uuid = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_analysis( $this->row( $sql, array( $uuid ) ) );
	}
	/**
	 * Resolve an analysis using the validated inspection request.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param array<string,mixed>  $input Validated record request and actor identity.
	 * @return array<string,mixed>|null|false
	 */
	private function analysis_by_request( array $tables, array $input ) {
		$row = $this->row( "SELECT a.id, a.analysis_uuid, a.scan_id, a.scan_entry_id, a.source_object_id, a.source_object_observation_revision, a.source_configuration_generation, a.entry_fingerprint, a.entry_evidence_fingerprint, a.analysis_contract_version, a.analysis_policy_fingerprint, a.analysis_state, a.reason_code, a.detected_media_type, a.classifier_kind, a.classifier_version, a.sniffed_bytes, a.hashed_bytes, a.metadata_status, a.content_fingerprint_kind, a.content_fingerprint_key_version, a.content_fingerprint, a.evidence_fingerprint, a.created_by, a.created_at FROM {$tables['analyses']} a INNER JOIN {$tables['sessions']} s ON s.id = a.scan_id WHERE s.scan_fingerprint = %s AND s.scan_ref = %s AND a.entry_fingerprint = %s AND a.analysis_contract_version = %d AND a.analysis_policy_fingerprint = %s LIMIT 1", array( hash( 'sha256', $input['scan_ref'] ), $input['scan_ref'], $input['entry_fingerprint'], $input['analysis_contract_version'], $input['analysis_policy_fingerprint'] ) );
		return $this->normalize_analysis( $row );
	}

	/**
	 * Read bounded candidate peers sharing the blinded content basis.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param array<string,mixed>  $analysis Validated finite analysis fields.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function matching_analyses( array $tables, int $scan_id, array $analysis ) {
		if ( null === $analysis['content_fingerprint'] ) {
			return array();
		}
		$rows = $this->rows( "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE scan_id = %d AND analysis_state = 'complete' AND content_fingerprint_kind = %s AND content_fingerprint_key_version = %d AND content_fingerprint = %s ORDER BY id ASC LIMIT %d FOR UPDATE", array( $scan_id, $analysis['content_fingerprint_kind'], $analysis['content_fingerprint_key_version'], $analysis['content_fingerprint'], self::MAX_DUPLICATE_PEERS + 1 ) );
		if ( false === $rows ) {
			return false;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$normalized = $this->normalize_analysis( $row );
			if ( ! is_array( $normalized ) ) {
				return false;
			}
			$out[] = $normalized;
		}
		return $out;
	}

	/**
	 * Read normalized analyses for the scan, contract and policy.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param int                  $contract Exact analysis-contract version.
	 * @param string               $policy Exact analysis-policy fingerprint.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function analysis_rows_for_scan( array $tables, int $scan_id, int $contract, string $policy, bool $lock ) {
		$rows = $this->rows( "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE scan_id = %d AND analysis_contract_version = %d AND analysis_policy_fingerprint = %s ORDER BY id ASC" . ( $lock ? ' FOR UPDATE' : '' ), array( $scan_id, $contract, $policy ) );
		if ( false === $rows ) {
			return false;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$normalized = $this->normalize_analysis( $row );
			if ( ! is_array( $normalized ) ) {
				return false;
			}
			$out[] = $normalized;
		}
		return $out;
	}

	/**
	 * Read one duplicate candidate by ordered analysis pair and basis kind.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param int                  $scan_id Exact scan-session numeric identity.
	 * @param int                  $left Analysis row with the lower numeric identity.
	 * @param int                  $right Analysis row with the higher numeric identity.
	 * @param string               $basis_kind Versioned blinded duplicate-basis kind.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function candidate_by_pair( array $tables, int $scan_id, int $left, int $right, string $basis_kind, bool $lock ) {
		$sql = "SELECT id, candidate_uuid, scan_id, left_analysis_id, right_analysis_id, basis_kind, basis_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['candidates']} WHERE scan_id = %d AND left_analysis_id = %d AND right_analysis_id = %d AND basis_kind = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_candidate( $this->row( $sql, array( $scan_id, $left, $right, $basis_kind ) ) );
	}
	/**
	 * Read and normalize one duplicate candidate by UUID.
	 *
	 * @param array<string,string> $tables Validated table identifiers keyed by storage role.
	 * @param string               $uuid Exact duplicate-candidate UUID.
	 * @param bool                 $lock Whether to append the row-lock clause.
	 * @return array<string,mixed>|null|false
	 */
	private function candidate_by_uuid( array $tables, string $uuid, bool $lock ) {
		$sql = "SELECT id, candidate_uuid, scan_id, left_analysis_id, right_analysis_id, basis_kind, basis_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['candidates']} WHERE candidate_uuid = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_candidate( $this->row( $sql, array( $uuid ) ) );
	}

	/**
	 * Validate the stored scan-entry identity and typed evidence fields.
	 *
	 * @param mixed $row Raw database scan-entry projection.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_entry( $row ) {
		if ( null === $row ) {
			return null;
		}
		if ( false === $row ) {
			return false;
		}
		$keys = array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === $this->positive_db( $row['id'] ) || null === $this->positive_db( $row['scan_id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_fingerprint'] ) || ( null !== $row['source_object_id'] && null === $this->positive_db( $row['source_object_id'] ) ) || ( null !== $row['source_object_observation_revision'] && null === $this->positive_db( $row['source_object_observation_revision'] ) ) || ! in_array( $row['entry_state'], array( 'observed', 'finding' ), true ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || ( null !== $row['reason_code'] && ( ! is_string( $row['reason_code'] ) || strlen( $row['reason_code'] ) > 64 ) ) || ! $this->valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		return array(
			'id'                                 => $this->positive_db( $row['id'] ),
			'scan_id'                            => $this->positive_db( $row['scan_id'] ),
			'entry_fingerprint'                  => $row['entry_fingerprint'],
			'source_object_id'                   => null === $row['source_object_id'] ? null : $this->positive_db( $row['source_object_id'] ),
			'source_object_observation_revision' => null === $row['source_object_observation_revision'] ? null : $this->positive_db( $row['source_object_observation_revision'] ),
			'entry_state'                        => $row['entry_state'],
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'reason_code'                        => $row['reason_code'],
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Validate stored analysis identity, evidence and finite analysis fields.
	 *
	 * @param mixed $row Raw database analysis projection.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_analysis( $row ) {
		if ( null === $row ) {
			return null;
		}
		if ( false === $row ) {
			return false;
		}
		$keys = array( 'id', 'analysis_uuid', 'scan_id', 'scan_entry_id', 'source_object_id', 'source_object_observation_revision', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === $this->positive_db( $row['id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['analysis_uuid'] ) || null === $this->positive_db( $row['scan_id'] ) || null === $this->positive_db( $row['scan_entry_id'] ) || null === $this->positive_db( $row['source_object_id'] ) || null === $this->positive_db( $row['source_object_observation_revision'] ) || null === $this->positive_db( $row['source_configuration_generation'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_fingerprint'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_evidence_fingerprint'] ) || 1 !== $this->positive_db( $row['analysis_contract_version'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['analysis_policy_fingerprint'] ) || ! is_string( $row['analysis_state'] ) || ! is_string( $row['reason_code'] ) || ! is_string( $row['detected_media_type'] ) || ! is_string( $row['classifier_kind'] ) || 1 !== $this->positive_db( $row['classifier_version'] ) || null === $this->count_db( $row['sniffed_bytes'] ) || null === $this->count_db( $row['hashed_bytes'] ) || ! is_string( $row['metadata_status'] ) || ( null !== $row['content_fingerprint_key_version'] && null === $this->positive_db( $row['content_fingerprint_key_version'] ) ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || null === $this->positive_db( $row['created_by'] ) || ! $this->valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		$analysis = array(
			'analysis_state'                  => $row['analysis_state'],
			'reason_code'                     => $row['reason_code'],
			'detected_media_type'             => $row['detected_media_type'],
			'classifier_kind'                 => $row['classifier_kind'],
			'classifier_version'              => $this->positive_db( $row['classifier_version'] ),
			'sniffed_bytes'                   => $this->count_db( $row['sniffed_bytes'] ),
			'hashed_bytes'                    => $this->count_db( $row['hashed_bytes'] ),
			'metadata_status'                 => $row['metadata_status'],
			'content_fingerprint_kind'        => $row['content_fingerprint_kind'],
			'content_fingerprint_key_version' => null === $row['content_fingerprint_key_version'] ? null : $this->positive_db( $row['content_fingerprint_key_version'] ),
			'content_fingerprint'             => $row['content_fingerprint'],
		);
		if ( null === Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $analysis ) ) {
			return false;
		}
		return array(
			'id'                                 => $this->positive_db( $row['id'] ),
			'analysis_uuid'                      => $row['analysis_uuid'],
			'scan_id'                            => $this->positive_db( $row['scan_id'] ),
			'scan_entry_id'                      => $this->positive_db( $row['scan_entry_id'] ),
			'source_object_id'                   => $this->positive_db( $row['source_object_id'] ),
			'source_object_observation_revision' => $this->positive_db( $row['source_object_observation_revision'] ),
			'source_configuration_generation'    => $this->positive_db( $row['source_configuration_generation'] ),
			'entry_fingerprint'                  => $row['entry_fingerprint'],
			'entry_evidence_fingerprint'         => $row['entry_evidence_fingerprint'],
			'analysis_contract_version'          => 1,
			'analysis_policy_fingerprint'        => $row['analysis_policy_fingerprint'],
			'analysis_state'                     => $analysis['analysis_state'],
			'reason_code'                        => $analysis['reason_code'],
			'detected_media_type'                => $analysis['detected_media_type'],
			'classifier_kind'                    => $analysis['classifier_kind'],
			'classifier_version'                 => $analysis['classifier_version'],
			'sniffed_bytes'                      => $analysis['sniffed_bytes'],
			'hashed_bytes'                       => $analysis['hashed_bytes'],
			'metadata_status'                    => $analysis['metadata_status'],
			'content_fingerprint_kind'           => $analysis['content_fingerprint_kind'],
			'content_fingerprint_key_version'    => $analysis['content_fingerprint_key_version'],
			'content_fingerprint'                => $analysis['content_fingerprint'],
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'created_by'                         => $this->positive_db( $row['created_by'] ),
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Validate the stored duplicate-pair identity and blinded evidence.
	 *
	 * @param mixed $row Raw database duplicate-candidate projection.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_candidate( $row ) {
		if ( null === $row ) {
			return null;
		}
		if ( false === $row ) {
			return false;
		}
		$keys = array( 'id', 'candidate_uuid', 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind', 'basis_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === $this->positive_db( $row['id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['candidate_uuid'] ) || null === $this->positive_db( $row['scan_id'] ) || null === $this->positive_db( $row['left_analysis_id'] ) || null === $this->positive_db( $row['right_analysis_id'] ) || $this->positive_db( $row['left_analysis_id'] ) >= $this->positive_db( $row['right_analysis_id'] ) || self::DUPLICATE_BASIS_KIND !== $row['basis_kind'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['basis_fingerprint'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || null === $this->positive_db( $row['created_by'] ) || ! $this->valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		return array(
			'id'                   => $this->positive_db( $row['id'] ),
			'candidate_uuid'       => $row['candidate_uuid'],
			'scan_id'              => $this->positive_db( $row['scan_id'] ),
			'left_analysis_id'     => $this->positive_db( $row['left_analysis_id'] ),
			'right_analysis_id'    => $this->positive_db( $row['right_analysis_id'] ),
			'basis_kind'           => $row['basis_kind'],
			'basis_fingerprint'    => $row['basis_fingerprint'],
			'evidence_fingerprint' => $row['evidence_fingerprint'],
			'created_by'           => $this->positive_db( $row['created_by'] ),
			'created_at'           => $row['created_at'],
		);
	}

	/**
	 * Require an observed entry bound to an object revision without a finding reason.
	 *
	 * @param array<string,mixed> $entry Normalized scan entry and its observation evidence.
	 * @return bool
	 */
	private function valid_observed_entry( array $entry ): bool {
		return 'observed' === $entry['entry_state'] && null !== $entry['source_object_id'] && null !== $entry['source_object_observation_revision'] && null === $entry['reason_code'];
	}
	/**
	 * Check the finite scan-finding reason set.
	 *
	 * @param mixed $value Scan-finding reason candidate.
	 * @return bool
	 */
	private function valid_finding_reason( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'invalid_utf8', 'locator_too_long', 'component_too_long', 'unsafe_locator', 'symlink', 'not_regular_file', 'unreadable', 'vanished', 'double_sighting' ), true );
	}
	/**
	 * Derive domain-separated finding evidence from the entry and reason.
	 *
	 * @param string $entry_fingerprint Domain-separated scan-entry fingerprint.
	 * @param string $reason_code Finite scan-finding reason.
	 * @return string
	 */
	private static function finding_evidence_fingerprint( string $entry_fingerprint, string $reason_code ): string {
		return hash( 'sha256', self::FINDING_EVIDENCE_DOMAIN . "\0" . $entry_fingerprint . "\0" . $reason_code );
	}
	/**
	 * Compare an available object with its source and observed scan entry.
	 *
	 * @param array<string,mixed> $object Normalized current source-object evidence.
	 * @param array<string,mixed> $source Validated current source configuration.
	 * @param array<string,mixed> $entry Normalized scan entry and its observation evidence.
	 * @param int|null            $scan_id Exact scan-session numeric identity.
	 * @return bool
	 */
	private function valid_current_object( array $object, array $source, array $entry, ?int $scan_id = null ): bool {
		$expected_entry = hash( 'sha256', 'free-library/source-scan-entry/v1' . "\0" . $object['object_uuid'] );
		return ( null === $scan_id || $entry['scan_id'] === $scan_id ) && $object['source_id'] === $source['id'] && $object['source_configuration_generation'] === $source['configuration_generation'] && 'available' === $object['observation_state'] && $object['observation_revision'] === $entry['source_object_observation_revision'] && hash_equals( $expected_entry, $entry['entry_fingerprint'] ) && hash_equals( $object['evidence_fingerprint'], $entry['evidence_fingerprint'] );
	}

	/**
	 * Validate absent or bounded nonempty control-free UTF-8 text.
	 *
	 * @param mixed $value Absent or bounded text candidate.
	 * @param int   $max Maximum permitted text bytes.
	 * @return bool
	 */
	private function valid_nullable_text( $value, int $max ): bool {
		return null === $value || ( is_string( $value ) && '' !== $value && strlen( $value ) <= $max && $this->valid_utf8( $value ) && false === strpos( $value, "\0" ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value ) );
	}
	/**
	 * Accept absent counts or supported database count values.
	 *
	 * @param mixed $value Absent or bounded count candidate.
	 * @return bool
	 */
	private function valid_nullable_count( $value ): bool {
		return null === $value || null !== $this->count_db( $value );
	}
	/**
	 * Accept absent values or canonical evidence fingerprints.
	 *
	 * @param mixed $value Absent or canonical fingerprint candidate.
	 * @return bool
	 */
	private function valid_nullable_fingerprint( $value ): bool {
		return null === $value || Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $value );
	}
	/**
	 * Validate absent or bounded algorithm identifiers.
	 *
	 * @param mixed $value Absent or bounded algorithm identifier.
	 * @return bool
	 */
	private function valid_nullable_algorithm( $value ): bool {
		return null === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-z0-9][a-z0-9._-]{0,31}$/D', $value ) );
	}
	/**
	 * Validate absent values or SQL timestamps accepted by this store.
	 *
	 * @param mixed $value Absent or SQL timestamp candidate.
	 * @return bool
	 */
	private function valid_nullable_timestamp( $value ): bool {
		return null === $value || $this->valid_timestamp( $value );
	}
	/**
	 * Check UTF-8 using the available native validation primitive.
	 *
	 * @param string $value Text whose UTF-8 encoding is checked.
	 * @return bool
	 */
	private function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}

	/**
	 * Attempt to begin only when the port reports no active transaction.
	 *
	 * @return bool
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->in_transaction = false !== $result && ! $this->has_error();
		return $this->in_transaction;
	}
	/**
	 * Issue the fixed commit statement and handle reported database failure.
	 *
	 * @return bool
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false;
		}
		$this->in_transaction = false;
		return true;
	}
	/**
	 * Attempt rollback without treating an unchecked return as acknowledgement.
	 *
	 * @return bool Whether rollback completed.
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->in_transaction        = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}
	/**
	 * Prepare and execute fixed write SQL with bound values.
	 *
	 * @param string           $sql SQL built from fixed fragments and validated identifiers.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return bool
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is fixed text plus constructor-validated table names; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return 1 === $result && ! $this->has_error();
	}
	/**
	 * Read one row using validated SQL fragments and bound values.
	 *
	 * @param string           $sql SQL built from fixed fragments and validated identifiers.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return array<string,mixed>|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is fixed text plus constructor-validated table names; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $result ? null : ( is_array( $result ) ? $result : false ) );
	}
	/**
	 * Read row results using validated SQL fragments and bound values.
	 *
	 * @param string           $sql SQL built from fixed fragments and validated identifiers.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function rows( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is fixed text plus constructor-validated table names; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( is_array( $result ) ? $result : false );
	}
	/**
	 * Reset an exposed database last-error field.
	 *
	 * @return void
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}
	/**
	 * Observe whether the database port retains a nonempty error.
	 *
	 * @return bool
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
	/**
	 * Generate and validate an identity through the injected UUID source.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $uuid ) ? $uuid : null;
	}
	/**
	 * Read and validate a UTC timestamp from the injected clock.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$time = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return $this->valid_timestamp( $time ) ? $time : null;
	}
	/**
	 * Normalize a strictly positive database count.
	 *
	 * @param mixed $value Database value expected to encode a positive count.
	 * @return int|null
	 */
	private function positive_db( $value ): ?int {
		$value = $this->count_db( $value );
		return null !== $value && $value > 0 ? $value : null;
	}
	/**
	 * Normalize a database count within the exact store bound.
	 *
	 * @param mixed $value Database value expected to encode a bounded count.
	 * @return int|null
	 */
	private function count_db( $value ): ?int {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_COUNT ? (int) $value : null );
	}
	/**
	 * Validate SQL UTC datetime syntax and calendar round-trip.
	 *
	 * @param mixed $value SQL UTC datetime candidate.
	 * @return bool
	 */
	private function valid_timestamp( $value ): bool {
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
