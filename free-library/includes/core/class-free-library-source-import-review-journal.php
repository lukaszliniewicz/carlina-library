<?php
/**
 * Protected, immutable journal for a reviewed source-import snapshot.
 *
 * This declaration is deliberately transport-free.  It records a bounded
 * server-reproved review only; it neither imports a source object nor creates
 * a catalogue item, binding, blob, job, route, or policy decision.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}


if ( ! class_exists( 'Free_Library_Source_Import_Review_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-journal-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-authority-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Direct_Probe_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-direct-probe-authority-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

if ( ! class_exists( 'Free_Library_Source_Cursor_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-cursor-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Row_Admission', false ) ) {
	require_once __DIR__ . '/class-free-library-source-row-admission.php';
}

/**
 * Database-only owner of immutable reviewed import snapshots and their current reproof.
 */
final class Free_Library_Source_Import_Review_Journal {

	/**
		 * The journal deliberately keeps database rows as bounded associative
		 * arrays. The aliases document that boundary without pretending that the
		 * WordPress database port provides typed row objects.
		 *
		 * @phpstan-type Tables array<string,string>
		 * @phpstan-type Row array<string,mixed>
		 * @phpstan-type Rows array<int,array<string,mixed>>
		 */

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;

	/**
	 * Database port for acknowledged journal operations.
	 *
	 * @var object
	 */

	private $wpdb;

	/**
	 * Validated per-site table namespace.
	 *
	 * @var string
	 */

	private $table_prefix;

	/**
	 * Read-only readiness verifier; absence remains unavailable.
	 *
	 * @var callable|object|null
	 */

	private $schema_verifier;

	/**
	 * UUID factory whose result must pass canonical admission.
	 *
	 * @var callable
	 */

	private $uuid_factory;

	/**
	 * UTC SQL clock whose result must pass timestamp admission.
	 *
	 * @var callable
	 */

	private $clock;

	/**
	 * Whether this journal believes it owns an active transaction.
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
	 * Remembered advisory lock name, or null when none is retained.
	 *
	 * @var string|null
	 */

	private $lock_name = null;

	/**
	 * Configure the database journal and optional proof/time factories.
	 *
	 * @param object               $wpdb Database port.
	 * @param string               $table_prefix Per-site WordPress prefix.
	 * @param callable|object|null $schema_verifier Exact read-only schema verifier.
	 * @param callable|null        $uuid_factory Lowercase RFC-4122 UUID v4 factory.
	 * @param callable|null        $clock UTC SQL datetime factory.
	 * @throws InvalidArgumentException When a dependency or table prefix fails admission.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source import review journal dependency.' );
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
	 * Return the trusted composition identity for a journal that must share this
	 * exact connection and per-site namespace. This is deliberately an identity
	 * check only: it neither exposes journal rows nor performs any I/O.
	 *
	 * @return array{wpdb:object,table_prefix:string}
	 */
	public function composition_identity(): array {
		return array(
			'wpdb'         => $this->wpdb,
			'table_prefix' => $this->table_prefix,
		);
	}

	/**
	 * Reprove a completed scan and atomically persist one immutable review.
	 *
	 * @param array<string,mixed> $intent Admitted request facts bound to this immutable review.
	 * @return array<string,mixed>
	 */
	public function create( array $intent ): array {
		$intent      = Free_Library_Source_Import_Review_Contract::validate_intent( $intent );
		$fingerprint = null === $intent ? null : Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent );
		if ( null === $intent || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $fingerprint ) ) {
			return self::failure( 'invalid_request' );
		}

		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp || ! $this->acquire_lock( $fingerprint ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			$proved = $this->prove_intent( $tables, $intent, true );
			if ( false === $proved ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			if ( 'not_found' === $proved ) {
				return $this->abort( 'not_found' );
			}

			if ( 'stale' === $proved ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			if ( 'incomplete' === $proved || 'unsupported_analysis' === $proved ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::review_result( $proved, null );
			}

			if ( ! is_array( $proved ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			$material = $this->snapshot_material( $intent, $proved );
			if ( null === $material ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			$existing = $this->review_by_snapshot( $tables, $material['snapshot_fingerprint'], true );
			if ( false === $existing ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			if ( is_array( $existing ) ) {
				$same_snapshot = $this->same_snapshot( $tables, $existing, $material, $intent, true );
				if ( null === $same_snapshot ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}

				if ( ! $same_snapshot ) {
					return $this->abort( 'conflict', 'conflict' );
				}

				if ( ! $this->commit() ) {
					if ( $this->rollback_unconfirmed ) {
						return $this->abort( 'rollback_unconfirmed', 'unavailable' );
					}
					return $this->replay_after_ambiguous_write( $tables, $material, $intent, $proved );
				}

				return self::review_result( $proved['duplicate'] ? 'duplicate_review_required' : 'current', $this->descriptor( $existing, $material['entries'] ) );
			}

			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			$header = $this->header_row( $uuid, $fingerprint, $material, $intent, $timestamp );
			if ( ! $this->insert_header( $tables, $header ) ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $this->replay_after_ambiguous_write( $tables, $material, $intent, $proved );
			}

			$stored = $this->review_by_uuid( $tables, $uuid, true );
			if ( ! is_array( $stored ) || ! $this->same_header( $stored, $header ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			foreach ( $material['entries'] as $entry ) {
				$row = $this->entry_row( $stored['id'], $entry, $timestamp );
				if ( ! $this->insert_entry( $tables, $row ) ) {
					if ( ! $this->rollback() ) {
						return self::failure( 'rollback_unconfirmed', 'unavailable' );
					}
					return $this->replay_after_ambiguous_write( $tables, $material, $intent, $proved );
				}
			}

			if ( true !== $this->same_snapshot( $tables, $stored, $material, $intent, true ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			if ( ! $this->commit() ) {
				if ( $this->rollback_unconfirmed ) {
					return $this->abort( 'rollback_unconfirmed', 'unavailable' );
				}
				return $this->replay_after_ambiguous_write( $tables, $material, $intent, $proved );
			}

			return self::review_result( $proved['duplicate'] ? 'duplicate_review_required' : 'current', $this->descriptor( $stored, $material['entries'] ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Inspect a review and dynamically reprove its recorded authority.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @return array<string,mixed>
	 */
	public function inspect( array $request ): array {
		$input = Free_Library_Source_Import_Review_Journal_Contract::validate_inspect_request( $request );
		if ( null === $input ) {
			return self::failure( 'invalid_request' );
		}

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}

		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			$review = $this->review_by_ref( $tables, $input['review_ref'], false );
			if ( false === $review ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			if ( null === $review ) {
				return self::failure( 'not_found' );
			}

			$stored = $this->review_entries( $tables, $review['id'], false );
			if ( false === $stored || count( $stored ) !== $review['entry_count'] || ! $this->valid_ordered_review_entries( $stored ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			$intent = $this->intent_from_review( $review, $stored );
			if ( null === $intent || ! hash_equals( $review['intent_fingerprint'], (string) Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent ) ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			/*
			* Authenticate the immutable journal snapshot before classifying current authority. A malformed-but-readable upstream row must not turn a forged stored snapshot into a harmless stale/incomplete result.
			*/

			$integrity = $this->verify_persisted_snapshot( $tables, $review, $stored, $intent );
			if ( false === $integrity ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			if ( 'missing' === $integrity || 'drift' === $integrity ) {
				return self::review_result( 'stale', $this->descriptor( $review, $stored ) );
			}

			$proved = $this->prove_intent( $tables, $intent, false );
			if ( false === $proved ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			if ( 'not_found' === $proved || 'stale' === $proved ) {
				return self::review_result( 'stale', $this->descriptor( $review, $stored ) );
			}

			if ( 'incomplete' === $proved || 'unsupported_analysis' === $proved ) {
				return self::review_result( $proved, $this->descriptor( $review, $stored ) );
			}

			if ( ! is_array( $proved ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			$material      = $this->snapshot_material( $intent, $proved );
			$same_snapshot = null === $material ? null : $this->same_snapshot( $tables, $review, $material, $intent, false );
			if ( null === $same_snapshot ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}

			if ( ! $same_snapshot ) {
				return self::review_result( 'stale', $this->descriptor( $review, $stored ) );
			}

			return self::review_result( $proved['duplicate'] ? 'duplicate_review_required' : 'current', $this->descriptor( $review, $stored ) );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure', 'unavailable' );
		} finally {
			$this->rollback();
		}
	}

	/**
	 * Load one exact reviewed entry for trusted in-process application
	 * composition. The shared connection must already be in the caller's SQL
	 * transaction. This method takes no transaction ownership: it never starts,
	 * commits, rolls back, or releases caller locks.
	 *
	 * The returned authority is deliberately not transport-safe. Callers must
	 * keep it in-process and must not project it to a route, browser, MCP, job,
	 * checkpoint, log, or diagnostic surface.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @return array<string,mixed>
	 */
	public function load_for_application( array $request ): array {
		$request = Free_Library_Source_Import_Review_Authority_Contract::validate_request( $request );
		if ( null === $request ) {
			return self::authority_failure( 'invalid_request' );
		}

		/*
		* The probe is deliberately first after pure validation. A failed probe leaves no opportunity for schema or authority reads outside the caller's transaction.
		*/

		if ( true !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return self::authority_failure( 'transient_failure', 'unavailable' );
		}

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return self::authority_failure( null !== $ready ? 'not_ready' : 'transient_failure', null !== $ready ? 'unavailable' : 'unavailable' );
		}

		try {
			$review = $this->review_by_ref( $tables, $request['review_ref'], true );
			if ( false === $review ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			if ( null === $review ) {
				return self::authority_failure( 'not_found' );
			}

			$stored = $this->review_entries( $tables, $review['id'], true );
			if ( false === $stored || count( $stored ) !== $review['entry_count'] || ! $this->valid_ordered_review_entries( $stored ) ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			$intent = $this->intent_from_review( $review, $stored );
			if ( null === $intent || ! hash_equals( $review['intent_fingerprint'], (string) Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent ) ) ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			/*
			* Snapshot authentication precedes every current-authority outcome.
			*/

			$integrity = $this->verify_persisted_snapshot( $tables, $review, $stored, $intent, true );
			if ( false === $integrity ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			if ( 'missing' === $integrity || 'drift' === $integrity ) {
				return self::authority_failure( 'conflict', 'conflict' );
			}

			$selected = $this->stored_entry_by_fingerprint( $stored, $request['entry_fingerprint'] );
			if ( null === $selected ) {
				return self::authority_failure( 'not_found' );
			}

			if ( 'eligible_for_import' !== $selected['disposition'] || $request['import_strategy'] !== $selected['import_strategy'] ) {
				return self::authority_failure( 'conflict', 'conflict' );
			}

			$proved = $this->prove_selected_application_authority( $tables, $review, $selected );
			if ( false === $proved ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			if ( 'missing' === $proved ) {
				return self::authority_failure( 'not_found' );
			}

			if ( 'drift' === $proved ) {
				return self::authority_failure( 'conflict', 'conflict' );
			}

			if ( ! is_array( $proved ) ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			$authority = $this->application_authority( $review, $selected, $proved );
			if ( null === $authority ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			$result = array(
				'schema_version' => Free_Library_Source_Import_Review_Authority_Contract::SCHEMA_VERSION,
				'state'          => 'ok',
				'authority'      => $authority,
				'reason_code'    => 'accepted',
			);
			return Free_Library_Source_Import_Review_Authority_Contract::valid_result( $result ) ? $result : self::authority_failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return self::authority_failure( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Load one exact reviewed entry for trusted direct-source probing.
	 *
	 * The legacy path-free authority is loaded first, unchanged, so this seam
	 * cannot weaken its complete review/snapshot/scan/analysis proof.  The
	 * additional source row and object read only enrich that already-proved
	 * authority with a local-mount locator and its current byte observation.
	 * The caller owns the surrounding transaction; this method never starts,
	 * commits, rolls back, or releases it.
	 *
	 * The returned locator is trusted-process material only.  It must never be
	 * placed in a route, browser, MCP response, job, checkpoint, log, or
	 * diagnostic document.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @return array<string,mixed>
	 */
	public function load_direct_probe_authority( array $request ): array {
		$validated = Free_Library_Source_Import_Direct_Probe_Authority_Contract::validate_request( $request );
		if ( null === $validated ) {
			return self::authority_failure( 'invalid_request' );
		}

		/*
		* Keep the complete old authority proof as the first and authoritative gate. In particular, do not reconstruct a smaller direct-only proof.
		*/

		$legacy = $this->load_for_application( $validated );
		if ( ! Free_Library_Source_Import_Review_Authority_Contract::valid_result( $legacy ) ) {
			return self::authority_failure( 'transient_failure', 'unavailable' );
		}

		if ( 'ok' !== $legacy['state'] ) {
			return $legacy;
		}

		$authority = $legacy['authority'];
		$tables    = $this->tables();
		if ( null === $tables ) {
			return self::authority_failure( 'transient_failure', 'unavailable' );
		}

		try {
			$source = $this->direct_source_by_id( $tables, $authority['source_id'], true );
			if ( false === $source ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			if ( null === $source ) {
				return self::authority_failure( 'not_found' );
			}

			if ( 'local_mount' !== $source['source_type']
				|| 1 !== $source['enabled']
				|| 'ready' !== $source['readiness_state']
				|| $source['source_uuid'] !== $authority['source_uuid']
				|| $source['configuration_generation'] !== $authority['source_configuration_generation']
			) {
				return self::authority_failure( 'conflict', 'conflict' );
			}

			$object = $this->source_object( $tables, $authority['source_object_id'], $source, true );
			if ( false === $object ) {
				return self::authority_failure( 'transient_failure', 'unavailable' );
			}

			if ( null === $object ) {
				return self::authority_failure( 'not_found' );
			}

			if ( $object['id'] !== $authority['source_object_id']
				|| $object['object_uuid'] !== $authority['source_object_uuid']
				|| $object['source_configuration_generation'] !== $authority['source_configuration_generation']
				|| $object['observation_revision'] !== $authority['source_object_observation_revision']
				|| $object['evidence_fingerprint'] !== $authority['entry_evidence_fingerprint']
				|| 'available' !== $object['observation_state']
				|| null === $object['size_bytes']
				|| ! is_int( $object['size_bytes'] )
				|| $object['size_bytes'] < 0
				|| $object['size_bytes'] > Free_Library_Source_Import_Direct_Probe_Authority_Contract::MAX_IDENTIFIER
				|| ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_locator( $object['locator_ref'] )
				|| ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $object['locator_fingerprint'] )
				|| ! hash_equals( hash( 'sha256', $object['locator_ref'] ), $object['locator_fingerprint'] )
				|| ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_fingerprint( $object['etag_fingerprint'] )
			) {
				return self::authority_failure( 'conflict', 'conflict' );
			}

			$direct                              = $authority;
			$direct['locator_ref']               = $object['locator_ref'];
			$direct['locator_fingerprint']       = $object['locator_fingerprint'];
			$direct['expected_size_bytes']       = $object['size_bytes'];
			$direct['expected_etag_fingerprint'] = $object['etag_fingerprint'];
			$result                              = array(
				'schema_version' => Free_Library_Source_Import_Direct_Probe_Authority_Contract::SCHEMA_VERSION,
				'state'          => 'ok',
				'authority'      => $direct,
				'reason_code'    => 'accepted',
			);
			return Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_result( $result )
				? $result
				: self::authority_failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return self::authority_failure( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Reprove the selected scan, source, objects and analysis before snapshotting.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $intent Admitted request facts bound to this immutable review.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|string|false
	 */
	private function prove_intent( array $tables, array $intent, bool $lock ) {
		$session = $this->session_by_ref( $tables, $intent['scan_ref'], $lock );
		if ( false === $session ) {
			return false;
		}

		if ( null === $session ) {
			return 'not_found';
		}

		if ( 'completed' !== $session['lifecycle_state'] ) {
			return 'stale';
		}

		$source = $this->source_for_session( $tables, $session, $lock );
		if ( false === $source ) {
			return false;
		}

		if ( null === $source ) {
			return 'stale';
		}

		$selected = array();
		foreach ( $intent['entries'] as $request_entry ) {
			$entry = $this->scan_entry( $tables, $session['id'], $request_entry['entry_fingerprint'], $lock );
			if ( false === $entry ) {
				return false;
			}

			if ( null === $entry ) {
				return 'not_found';
			}

			/*
			* A reason-bearing observed row is not a proved deletion or source change. It is malformed authority and must fail closed as unavailable.
			*/

			if ( ! $this->valid_observed_entry( $entry ) ) {
				return false;
			}

			$selected[] = array(
				'request' => $request_entry,
				'entry'   => $entry,
			);
		}

		$ids = array();
		foreach ( $selected as $item ) {
			$ids[ $item['entry']['source_object_id'] ] = true;
		}

		$objects = array();
		foreach ( array_keys( $ids ) as $id ) {
			$objects[] = (int) $id;
		}
		sort( $objects, SORT_NUMERIC );
		$object_map = array();
		foreach ( $objects as $id ) {
			$object = $this->source_object( $tables, $id, $source, $lock );
			if ( false === $object ) {
				return false;
			}

			if ( null === $object ) {
				return 'stale';
			}

			$object_map[ $id ] = $object;
		}

		/*
		* A single ordered query locks every matching analysis by its numeric ID.
		*/

		$selected_ids = array();
		foreach ( $selected as $item ) {
			$selected_ids[] = $item['entry']['id'];
		}

		$analyses = $this->analyses_for_selected_entries( $tables, $session['id'], $selected_ids, $intent['analysis_contract_version'], $intent['analysis_policy_fingerprint'], $lock );
		if ( false === $analyses ) {
			return false;
		}

		$analysis_by_entry = array();
		foreach ( $analyses as $analysis ) {
			if ( isset( $analysis_by_entry[ $analysis['scan_entry_id'] ] ) ) {
				return false;
			}

			$analysis_by_entry[ $analysis['scan_entry_id'] ] = $analysis;
		}

		$out    = array();
		$status = 'current';
		foreach ( $selected as $ordinal => $item ) {
			$entry  = $item['entry'];
			$object = $object_map[ $entry['source_object_id'] ];
			if ( ! $this->valid_current_object( $object, $source, $entry, $session['id'] ) ) {
				return 'stale';
			}

			$analysis = $analysis_by_entry[ $entry['id'] ] ?? null;
			if ( ! is_array( $analysis ) ) {
				$status = 'incomplete';
				continue;
			}

			if ( ! $this->analysis_matches_authority( $analysis, $session, $source, $entry, $object ) ) {
				return 'stale';
			}

			$eligibility = $this->entry_status( $item['request'], $analysis );
			if ( 'unsupported_analysis' === $eligibility ) {
				$status = 'unsupported_analysis';
			} elseif ( 'incomplete' === $eligibility && 'unsupported_analysis' !== $status ) {
				$status = 'incomplete';
			}

				$out[] = array(
					'ordinal'  => $ordinal + 1,
					'request'  => $item['request'],
					'entry'    => $entry,
					'object'   => $object,
					'analysis' => $analysis,
				);
		}

		if ( 'current' !== $status ) {
			return $status;
		}

		$analysis_ids = array();
		foreach ( $out as $item ) {
			$analysis_ids[ $item['analysis']['id'] ] = true;
		}

		$duplicate = $this->has_duplicate_candidate( $tables, $session['id'], $session['scan_ref'], $session, $source, array_keys( $analysis_ids ) );
		if ( null === $duplicate ) {
			return false;
		}

		return array(
			'session'   => $session,
			'source'    => $source,
			'entries'   => $out,
			'duplicate' => $duplicate,
		);
	}

	/**
	 * Classify the selected disposition against its recorded analysis outcome.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @param array<string,mixed> $analysis Stored analysis evidence selected by the review.
	 * @return string
	 */
	private function entry_status( array $request, array $analysis ): string {
		if ( 'defer' === $request['disposition'] ) {
			return 'current';
		}

		if ( 'application/pdf' !== $analysis['detected_media_type'] ) {
			return 'unsupported_analysis';
		}

		if ( 'complete' === $analysis['analysis_state'] && 'accepted' === $analysis['reason_code'] ) {
			return 'current';
		}

		if ( 'partial' === $analysis['analysis_state'] && 'hash_deferred' === $analysis['reason_code'] ) {
			return 'current';
		}

		if ( 'unsupported' === $analysis['analysis_state'] ) {
			return 'unsupported_analysis';
		}

		return 'incomplete';
	}

	/**
	 * Build canonical immutable review material from the reproof result.
	 *
	 * @param array<string,mixed> $intent Admitted request facts bound to this immutable review.
	 * @param array<string,mixed> $proved Current scan/source/entry proof used to build the snapshot.
	 * @return array<string,mixed>|null
	 */
	private function snapshot_material( array $intent, array $proved ): ?array {
		$entries = array();
		foreach ( $proved['entries'] as $item ) {
			$entry          = $item['entry'];
			$object         = $item['object'];
			$analysis       = $item['analysis'];
			$entry_material = array(
				'domain'                             => 'free-library/source-import-review-entry-snapshot/v1',
				'ordinal'                            => $item['ordinal'],
				'scan_ref'                           => $proved['session']['scan_ref'],
				'source_uuid'                        => $proved['source']['source_uuid'],
				'source_configuration_generation'    => $proved['source']['configuration_generation'],
				'scan_entry_id'                      => $entry['id'],
				'entry_fingerprint'                  => $entry['entry_fingerprint'],
				'source_object_id'                   => $object['id'],
				'source_object_uuid'                 => $object['object_uuid'],
				'source_object_observation_revision' => $object['observation_revision'],
				'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
				'analysis_id'                        => $analysis['id'],
				'analysis_uuid'                      => $analysis['analysis_uuid'],
				'analysis_evidence_fingerprint'      => $analysis['evidence_fingerprint'],
				'analysis_contract_version'          => $analysis['analysis_contract_version'],
				'analysis_policy_fingerprint'        => $analysis['analysis_policy_fingerprint'],
				'disposition'                        => $item['request']['disposition'],
				'import_strategy'                    => $item['request']['import_strategy'],
			);
			$fingerprint    = Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint( $entry_material );
			if ( ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $fingerprint ) ) {
				return null;
			}

			$entries[] = array(
				'ordinal'                            => $item['ordinal'],
				'scan_entry_id'                      => $entry['id'],
				'entry_fingerprint'                  => $entry['entry_fingerprint'],
				'source_object_id'                   => $object['id'],
				'source_object_observation_revision' => $object['observation_revision'],
				'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
				'analysis_id'                        => $analysis['id'],
				'analysis_uuid'                      => $analysis['analysis_uuid'],
				'analysis_evidence_fingerprint'      => $analysis['evidence_fingerprint'],
				'disposition'                        => $item['request']['disposition'],
				'import_strategy'                    => $item['request']['import_strategy'],
				'entry_snapshot_fingerprint'         => $fingerprint,
			);
		}

		$fingerprints = array();
		foreach ( $entries as $entry ) {
			$fingerprints[] = $entry['entry_snapshot_fingerprint'];
		}

		$header_material = array(
			'domain'                          => 'free-library/source-import-review-snapshot/v1',
			'intent_fingerprint'              => Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent ),
			'scan_id'                         => $proved['session']['id'],
			'scan_ref'                        => $proved['session']['scan_ref'],
			'scan_fingerprint'                => $proved['session']['scan_fingerprint'],
			'source_id'                       => $proved['source']['id'],
			'source_uuid'                     => $proved['source']['source_uuid'],
			'source_configuration_generation' => $proved['source']['configuration_generation'],
			'analysis_contract_version'       => $intent['analysis_contract_version'],
			'analysis_policy_fingerprint'     => $intent['analysis_policy_fingerprint'],
			'entry_snapshot_fingerprints'     => $fingerprints,
		);
		$fingerprint     = Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $header_material );
		return Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $fingerprint ) ? array(
			'snapshot_fingerprint' => $fingerprint,
			'header'               => $header_material,
			'entries'              => $entries,
		) : null;
	}

	/**
	 * Bind the new review header to its snapshot, actor and creation time.
	 *
	 * @param string              $uuid Immutable UUID used by the journal identity.
	 * @param string              $intent_fingerprint Canonical fingerprint of the admitted intent.
	 * @param array<string,mixed> $material Canonical immutable snapshot or opening material.
	 * @param array<string,mixed> $intent Admitted request facts bound to this immutable review.
	 * @param string              $time UTC SQL timestamp retained in the inserted row.
	 * @return array<string,mixed>
	 */
	private function header_row( string $uuid, string $intent_fingerprint, array $material, array $intent, string $time ): array {
		$header = $material['header'];
		return array(
			'review_uuid'                     => $uuid,
			'intent_fingerprint'              => $intent_fingerprint,
			'snapshot_fingerprint'            => $material['snapshot_fingerprint'],
			'scan_id'                         => $header['scan_id'],
			'scan_ref'                        => $header['scan_ref'],
			'scan_fingerprint'                => $header['scan_fingerprint'],
			'source_id'                       => $header['source_id'],
			'source_configuration_generation' => $header['source_configuration_generation'],
			'analysis_contract_version'       => $header['analysis_contract_version'],
			'analysis_policy_fingerprint'     => $header['analysis_policy_fingerprint'],
			'lifecycle_state'                 => 'reviewed',
			'revision'                        => 1,
			'entry_count'                     => count( $material['entries'] ),
			'created_by'                      => $intent['actor'],
			'updated_by'                      => $intent['actor'],
			'created_at'                      => $time,
			'updated_at'                      => $time,
		);
	}

	/**
	 * Attach the stored review identity and creation time to one snapshot entry.
	 *
	 * @param int                 $review_id Stored parent review identity for this entry.
	 * @param array<string,mixed> $entry Selected observation or immutable reviewed entry.
	 * @param string              $time UTC SQL timestamp retained in the inserted row.
	 * @return array<string,mixed>
	 */
	private function entry_row( int $review_id, array $entry, string $time ): array {
		$entry['review_id']  = $review_id;
		$entry['created_at'] = $time;
		return $entry;
	}

	/**
	 * Read the exact scan reference and distinguish absence from uncertainty.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param string               $scan_ref Exact stored scan reference.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function session_by_ref( array $tables, string $scan_ref, bool $lock ) {
		$sql = "SELECT id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, traversal_contract_version, traversal_policy_fingerprint, lifecycle_state, revision, cursor_state, cursor_fingerprint, examined_count, observed_count, finding_count, created_by, updated_by, created_at, updated_at, completed_at FROM {$tables['sessions']} WHERE scan_fingerprint = %s AND scan_ref = %s LIMIT 1";
		return $this->normalize_session( $this->row( $sql . ( $lock ? ' FOR UPDATE' : '' ), array( hash( 'sha256', $scan_ref ), $scan_ref ) ), $scan_ref );
	}

	/**
	 * Read a scan session by its immutable numeric identity.  Persisted review
	 * inspection must not let a changed fingerprint hide an existing row behind
	 * the filtered scan-ref lookup.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function session_by_id( array $tables, int $id, bool $lock ) {
		$sql = "SELECT id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, traversal_contract_version, traversal_policy_fingerprint, lifecycle_state, revision, cursor_state, cursor_fingerprint, examined_count, observed_count, finding_count, created_by, updated_by, created_at, updated_at, completed_at FROM {$tables['sessions']} WHERE id = %d LIMIT 1";
		return $this->normalize_session( $this->row( $sql . ( $lock ? ' FOR UPDATE' : '' ), array( $id ) ) );
	}

	/**
	 * Admit the scan-session row without treating malformed data as absence.
	 *
	 * @param mixed       $row Native row before shape and identity admission.
	 * @param string|null $expected_scan_ref Required scan reference when the caller supplies one.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_session( $row, ?string $expected_scan_ref = null ) {
		return Free_Library_Source_Row_Admission::normalize_review_session( $row, $expected_scan_ref );
	}

	/**
	 * Read and authenticate the source configuration recorded by this scan.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $session Authenticated scan-session facts.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function source_for_session( array $tables, array $session, bool $lock ) {
		$row = $this->row( "SELECT id, source_uuid, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $session['source_id'] ) );
		if ( null === $row || false === $row ) {
			return $row;
		}

		if ( array_keys( $row ) !== array( 'id', 'source_uuid', 'configuration_generation', 'enabled' )
			|| $this->positive_db( $row['id'] ) !== $session['source_id']
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['source_uuid'] )
			|| null === $this->positive_db( $row['configuration_generation'] )
			|| ! in_array( $row['enabled'], array( 0, 1, '0', '1' ), true )
		) {
			return false;
		}

		if ( 1 !== (int) $row['enabled'] || (int) $this->positive_db( $row['configuration_generation'] ) !== $session['source_configuration_generation'] ) {
			return null;
		}

		return array(
			'id'                       => $session['source_id'],
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => $session['source_configuration_generation'],
		);
	}

	/**
	 * Read the current source row by its immutable database identity.  This is
	 * intentionally separate from source_for_session(): snapshot verification
	 * must be able to distinguish an existing, reconfigured source from a
	 * genuinely missing historical row.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function source_by_id( array $tables, int $id, bool $lock = false ) {
		$row = $this->row( "SELECT id, source_uuid, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $id ) );
		if ( null === $row || false === $row ) {
			return $row;
		}

		if ( array_keys( $row ) !== array( 'id', 'source_uuid', 'configuration_generation', 'enabled' )
			|| $this->positive_db( $row['id'] ) !== $id
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['source_uuid'] )
			|| null === $this->positive_db( $row['configuration_generation'] )
			|| ! in_array( $row['enabled'], array( 0, 1, '0', '1' ), true )
		) {
			return false;
		}

		return array(
			'id'                       => $id,
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => (int) $this->positive_db( $row['configuration_generation'] ),
			'enabled'                  => (int) $row['enabled'],
		);
	}

	/**
	 * Read the source-registration facts required by direct-source probing.
	 * The ordinary review proof intentionally uses the smaller legacy source
	 * projection; this exact projection is only for the trusted direct seam.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function direct_source_by_id( array $tables, int $id, bool $lock ) {
		$row = $this->row(
			"SELECT id, source_uuid, source_type, enabled, configuration_generation, readiness_state FROM {$tables['sources']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ),
			array( $id )
		);
		if ( null === $row || false === $row ) {
			return $row;
		}

		$keys = array( 'id', 'source_uuid', 'source_type', 'enabled', 'configuration_generation', 'readiness_state' );
		if ( array_keys( $row ) !== $keys
			|| $this->positive_db( $row['id'] ) !== $id
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $row['source_uuid'] )
			|| ! is_string( $row['source_type'] )
			|| ! in_array( $row['source_type'], array( 'local_mount', 'webdav', 's3' ), true )
			|| ! in_array( $row['enabled'], array( 0, 1, '0', '1' ), true )
			|| null === $this->positive_db( $row['configuration_generation'] )
			|| ! is_string( $row['readiness_state'] )
			|| ! in_array( $row['readiness_state'], array( 'ready', 'disabled', 'unavailable', 'quarantined', 'incompatible' ), true )
		) {
			return false;
		}

		return array(
			'id'                       => $id,
			'source_uuid'              => $row['source_uuid'],
			'source_type'              => $row['source_type'],
			'enabled'                  => (int) $row['enabled'],
			'configuration_generation' => (int) $this->positive_db( $row['configuration_generation'] ),
			'readiness_state'          => $row['readiness_state'],
		);
	}

	/**
	 * Read one selected observation by scan identity and entry fingerprint.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $scan_id Immutable scan identity used to scope the read.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function scan_entry( array $tables, int $scan_id, string $fingerprint, bool $lock ) {
		$sql = "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d AND entry_fingerprint = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_scan_entry( $this->row( $sql, array( $scan_id, $fingerprint ) ) );
	}

	/**
	 * Fetch one scan entry by its stored identity for snapshot/peer reproof.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function scan_entry_by_id( array $tables, int $id, bool $lock ) {
		$sql   = "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		$entry = $this->normalize_scan_entry( $this->row( $sql, array( $id ) ) );
		return null === $entry || false === $entry || $entry['id'] === $id ? $entry : false;
	}

	/**
	 * Admit one observation row while retaining missing and failed-read distinctions.
	 *
	 * @param mixed $row Native row before shape and identity admission.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_scan_entry( $row ) {
		return Free_Library_Source_Row_Admission::normalize_scan_entry( $row, false );
	}

	/**
	 * Require observed evidence without a reason that would invalidate authority.
	 *
	 * @param array<string,mixed> $entry Selected observation or immutable reviewed entry.
	 * @return bool
	 */
	private function valid_observed_entry( array $entry ): bool {
		return 'observed' === $entry['entry_state'] && null === $entry['reason_code'] && null !== $entry['source_object_id'] && null !== $entry['source_object_observation_revision'];
	}

	/**
	 * Reprove object identity and evidence against its source registration.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param array<string,mixed>  $source Source registration/configuration facts used by reproof.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @param bool                 $allow_unavailable Whether an unavailable object observation is permitted for this reproof.
	 * @return array<string,mixed>|null|false
	 */
	private function source_object( array $tables, int $id, array $source, bool $lock, bool $allow_unavailable = false ) {
		$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $id ) );
		$normalized = Free_Library_Source_Row_Admission::normalize_scan_object( $row, $source, $id, $allow_unavailable );
		if ( ! is_array( $normalized ) ) {
			return $normalized;
		}
		return array(
			'id'                              => $normalized['id'],
			'object_uuid'                     => $normalized['object_uuid'],
			'source_id'                       => $normalized['source_id'],
			'source_configuration_generation' => $normalized['source_configuration_generation'],
			'observation_revision'            => $normalized['observation_revision'],
			'observation_state'               => $normalized['observation_state'],
			'size_bytes'                      => $normalized['size_bytes'],
			'etag_fingerprint'                => $normalized['etag_fingerprint'],
			'locator_ref'                     => $normalized['locator_ref'],
			'locator_fingerprint'             => $normalized['locator_fingerprint'],
			'evidence_fingerprint'            => $normalized['evidence_fingerprint'],
		);
	}

	/**
	 * Compare current object authority with the selected scan observation.
	 *
	 * @param array<string,mixed> $object Normalized source-object facts used for current authority checks.
	 * @param array<string,mixed> $source Source registration/configuration facts used by reproof.
	 * @param array<string,mixed> $entry Selected observation or immutable reviewed entry.
	 * @param int                 $scan_id Immutable scan identity used to scope the read.
	 * @return bool
	 */
	private function valid_current_object( array $object, array $source, array $entry, int $scan_id ): bool {
		$expected = hash( 'sha256', 'free-library/source-scan-entry/v1' . "\0" . $object['object_uuid'] );
		return $entry['scan_id'] === $scan_id && $object['source_id'] === $source['id'] && $object['source_configuration_generation'] === $source['configuration_generation'] && $object['observation_revision'] === $entry['source_object_observation_revision'] && hash_equals( $expected, $entry['entry_fingerprint'] ) && hash_equals( $object['evidence_fingerprint'], $entry['evidence_fingerprint'] );
	}

	/**
	 * Lock only analyses selected by the reviewed intent.  A completed scan may
	 * contain thousands of unrelated records; they cannot make this review
	 * unavailable or participate in its lock footprint.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $scan_id Immutable scan identity used to scope the read.
	 * @param array<int,int>       $entry_ids Selected entry identities, excluding unrelated scan rows.
	 * @param int                  $contract Required analysis contract version.
	 * @param string               $policy Exact analysis-policy fingerprint bound in the read.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function analyses_for_selected_entries( array $tables, int $scan_id, array $entry_ids, int $contract, string $policy, bool $lock ) {
		if ( count( $entry_ids ) < 1 || count( $entry_ids ) > Free_Library_Source_Import_Review_Contract::MAX_ENTRIES ) {
			return false;
		}

		$ids = array_values( array_unique( $entry_ids, SORT_REGULAR ) );
		foreach ( $ids as $id ) {
			if ( null === $this->positive_db( $id ) ) {
				return false;
			}
		}

		sort( $ids, SORT_NUMERIC );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$args         = array_merge( array( $scan_id, $contract, $policy ), $ids );
		$sql          = "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE scan_id = %d AND analysis_contract_version = %d AND analysis_policy_fingerprint = %s AND scan_entry_id IN ({$placeholders}) ORDER BY id ASC LIMIT " . Free_Library_Source_Import_Review_Contract::MAX_ENTRIES . ( $lock ? ' FOR UPDATE' : '' );
		$rows         = $this->rows( $sql, $args );
		if ( false === $rows || count( $rows ) > count( $ids ) ) {
			return false;
		}

		$out = array();
		foreach ( $rows as $row ) {
			$normalized = $this->normalize_analysis( $row );
			if ( ! is_array( $normalized ) || ! in_array( $normalized['scan_entry_id'], $ids, true ) ) {
				return false;
			}
			$out[] = $normalized;
		}

		return $out;
	}

	/**
	 * Admit one immutable analysis row or retain an unavailable result.
	 *
	 * @param mixed $row Native row before shape and identity admission.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_analysis( $row ) {
		return Free_Library_Source_Row_Admission::normalize_analysis( $row );
	}

	/**
	 * Bind analysis evidence to the current scan, source, entry and object tuple.
	 *
	 * @param array<string,mixed> $analysis Stored analysis evidence selected by the review.
	 * @param array<string,mixed> $session Authenticated scan-session facts.
	 * @param array<string,mixed> $source Source registration/configuration facts used by reproof.
	 * @param array<string,mixed> $entry Selected observation or immutable reviewed entry.
	 * @param array<string,mixed> $object Normalized source-object facts used for current authority checks.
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
		return $analysis['scan_id'] === $session['id'] && $analysis['source_object_id'] === $object['id'] && $analysis['source_object_observation_revision'] === $object['observation_revision'] && $analysis['source_configuration_generation'] === $source['configuration_generation'] && $analysis['entry_fingerprint'] === $entry['entry_fingerprint'] && $analysis['entry_evidence_fingerprint'] === $entry['evidence_fingerprint'] && null !== $expected && hash_equals( $expected, $analysis['evidence_fingerprint'] ) && null !== Free_Library_Source_Analysis_Evidence_Contract::validate_analysis( $document['analysis'], $object['size_bytes'] );
	}

	/**
	 * Reprove a duplicate candidate without expanding the selected analysis lock set.
	 *
	 * @param array<string,string>  $tables Validated per-site table identifier map.
	 * @param int                   $scan_id Immutable scan identity used to scope the read.
	 * @param string                $scan_ref Exact stored scan reference.
	 * @param array<string,mixed>   $session Authenticated scan-session facts.
	 * @param array<string,mixed>   $source Source registration/configuration facts used by reproof.
	 * @param array<int,int|string> $ids Selected immutable analysis identities.
	 * @return bool|null Null is malformed/uncertain evidence; false is a verified empty set.
	 */
	private function has_duplicate_candidate( array $tables, int $scan_id, string $scan_ref, array $session, array $source, array $ids ) {
		if ( count( $ids ) < 1 || count( $ids ) > Free_Library_Source_Import_Review_Contract::MAX_ENTRIES ) {
			return null;
		}

		sort( $ids, SORT_NUMERIC );
		$clauses = array();
		foreach ( $ids as $id ) {
			if ( null === $this->positive_db( $id ) ) {
				return null;
			}
			$clauses[] = '%d';
		}

		$in   = implode( ',', $clauses );
		$args = array_merge( array( $scan_id ), $ids, $ids );
		$rows = $this->rows( "SELECT id, candidate_uuid, scan_id, left_analysis_id, right_analysis_id, basis_kind, basis_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['candidates']} WHERE scan_id = %d AND (left_analysis_id IN ({$in}) OR right_analysis_id IN ({$in})) ORDER BY id ASC LIMIT 1", $args );
		if ( false === $rows ) {
			return null;
		}
		if ( array() === $rows ) {
			return false;
		}
		if ( 1 !== count( $rows ) ) {
			return null;
		}

		$candidate = $this->normalize_candidate( $rows[0], $scan_id, $ids );
		if ( ! is_array( $candidate ) ) {
			return null;
		}

		/*
		* Candidate and peer records are append-only immutable evidence. They are informational only, so this deliberately uses a consistent nonlocking read: selected analyses remain the sole locked authority footprint.
		*/

		$left  = $this->analysis_by_id( $tables, $candidate['left_analysis_id'], false );
		$right = $this->analysis_by_id( $tables, $candidate['right_analysis_id'], false );
		if ( ! is_array( $left ) || ! is_array( $right ) || $left['scan_id'] !== $scan_id || $right['scan_id'] !== $scan_id || ! $this->duplicate_peer_authority( $tables, $left, $session, $source ) || ! $this->duplicate_peer_authority( $tables, $right, $session, $source ) || ! $this->same_duplicate_content( $left, $right ) ) {
			return null;
		}

		$basis    = Free_Library_Source_Analysis_Evidence_Contract::duplicate_basis_fingerprint(
			array(
				'domain'                          => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_BASIS_DOMAIN,
				'scan_ref'                        => $scan_ref,
				'content_fingerprint_kind'        => $left['content_fingerprint_kind'],
				'content_fingerprint_key_version' => $left['content_fingerprint_key_version'],
				'content_fingerprint'             => $left['content_fingerprint'],
			)
		);
		$evidence = is_string( $basis ) ? Free_Library_Source_Analysis_Evidence_Contract::duplicate_evidence_fingerprint(
			array(
				'domain'                     => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_EVIDENCE_DOMAIN,
				'scan_ref'                   => $scan_ref,
				'basis_fingerprint'          => $basis,
				'left_analysis_uuid'         => $left['analysis_uuid'],
				'right_analysis_uuid'        => $right['analysis_uuid'],
				'left_evidence_fingerprint'  => $left['evidence_fingerprint'],
				'right_evidence_fingerprint' => $right['evidence_fingerprint'],
			)
		) : null;
		return is_string( $basis ) && is_string( $evidence ) && hash_equals( $basis, $candidate['basis_fingerprint'] ) && hash_equals( $evidence, $candidate['evidence_fingerprint'] ) ? true : null;
	}

	/**
	 * Reprove one candidate analysis against its canonical same-scan evidence.
	 * Candidate reads are informational and intentionally nonlocking; this is
	 * the same authority chain used by the analysis store's peer path.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $analysis Stored analysis evidence selected by the review.
	 * @param array<string,mixed>  $session Authenticated scan-session facts.
	 * @param array<string,mixed>  $source Source registration/configuration facts used by reproof.
	 * @return bool
	 */
	private function duplicate_peer_authority( array $tables, array $analysis, array $session, array $source ): bool {
		$entry = $this->scan_entry_by_id( $tables, $analysis['scan_entry_id'], false );
		if ( ! is_array( $entry ) || ! $this->valid_observed_entry( $entry ) ) {
			return false;
		}

		$object = $this->source_object( $tables, $entry['source_object_id'], $source, false );
		return is_array( $object )
			&& $this->valid_current_object( $object, $source, $entry, $session['id'] )
			&& $this->analysis_matches_authority( $analysis, $session, $source, $entry, $object );
	}

	/**
	 * Read and normalize one immutable analysis by database identity.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function analysis_by_id( array $tables, int $id, bool $lock ) {
		$sql = "SELECT id, analysis_uuid, scan_id, scan_entry_id, source_object_id, source_object_observation_revision, source_configuration_generation, entry_fingerprint, entry_evidence_fingerprint, analysis_contract_version, analysis_policy_fingerprint, analysis_state, reason_code, detected_media_type, classifier_kind, classifier_version, sniffed_bytes, hashed_bytes, metadata_status, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint, evidence_fingerprint, created_by, created_at FROM {$tables['analyses']} WHERE id = %d LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_analysis( $this->row( $sql, array( $id ) ) );
	}

	/**
	 * Require an exact same-scan candidate involving the selected analyses.
	 *
	 * @param mixed          $row Native row before shape and identity admission.
	 * @param int            $scan_id Immutable scan identity used to scope the read.
	 * @param array<int,int> $selected Selected analysis identities that a duplicate candidate must involve.
	 * @return array<string,mixed>|null
	 */
	private function normalize_candidate( $row, int $scan_id, array $selected ): ?array {
		$normalized = Free_Library_Source_Row_Admission::normalize_candidate( $row, $scan_id, $selected );
		return is_array( $normalized ) ? array(
			'left_analysis_id'     => $normalized['left_analysis_id'],
			'right_analysis_id'    => $normalized['right_analysis_id'],
			'basis_fingerprint'    => $normalized['basis_fingerprint'],
			'evidence_fingerprint' => $normalized['evidence_fingerprint'],
		) : null;
	}

	/**
	 * Compare the blinded content claims used by duplicate evidence.
	 *
	 * @param array<string,mixed> $left First authenticated evidence record.
	 * @param array<string,mixed> $right Second authenticated evidence record.
	 * @return bool
	 */
	private function same_duplicate_content( array $left, array $right ): bool {
		return 'complete' === $left['analysis_state'] && 'accepted' === $left['reason_code'] && 'complete' === $right['analysis_state'] && 'accepted' === $right['reason_code'] && 'hmac_sha256_installation_v1' === $left['content_fingerprint_kind'] && $left['content_fingerprint_kind'] === $right['content_fingerprint_kind'] && null !== $left['content_fingerprint_key_version'] && $left['content_fingerprint_key_version'] === $right['content_fingerprint_key_version'] && null !== $left['content_fingerprint'] && $left['content_fingerprint'] === $right['content_fingerprint'];
	}

	/**
	 * Resolve and validate the per-site table identifiers used by this journal.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ) {
			return null;
		}
		$tables = array(
			'sources'        => $this->table_prefix . 'catalogue_sources',
			'sessions'       => $this->table_prefix . 'source_scan_sessions',
			'entries'        => $this->table_prefix . 'source_scan_entries',
			'objects'        => $this->table_prefix . 'source_objects',
			'analyses'       => $this->table_prefix . 'source_scan_analyses',
			'candidates'     => $this->table_prefix . 'source_scan_duplicates',
			'reviews'        => $this->table_prefix . 'source_import_reviews',
			'review_entries' => $this->table_prefix . 'source_import_entries',
		);
		foreach ( $tables as $table ) {
			if ( strlen( $table ) > 64 ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Require the exact read-only schema verification report before journal work.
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

	/*
	* Immutable header and entry persistence/readback helpers.
	*/

	/**
	 * Insert one exact immutable review header through the checked write path.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $row Native row before shape and identity admission.
	 * @return bool
	 */
	private function insert_header( array $tables, array $row ): bool {
		return $this->write( "INSERT INTO {$tables['reviews']} (review_uuid, intent_fingerprint, snapshot_fingerprint, scan_id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, analysis_contract_version, analysis_policy_fingerprint, lifecycle_state, revision, entry_count, created_by, updated_by, created_at, updated_at) VALUES (%s,%s,%s,%d,%s,%s,%d,%d,%d,%s,%s,%d,%d,%d,%d,%s,%s)", array_values( $row ) );
	}

	/**
	 * Insert one exact immutable review entry through the checked write path.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $row Native row before shape and identity admission.
	 * @return bool
	 */
	private function insert_entry( array $tables, array $row ): bool {
		return $this->write( "INSERT INTO {$tables['review_entries']} (review_id, ordinal, scan_entry_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_evidence_fingerprint, analysis_id, analysis_uuid, analysis_evidence_fingerprint, disposition, import_strategy, entry_snapshot_fingerprint, created_at) VALUES (%d,%d,%d,%s,%d,%d,%s,%d,%s,%s,%s,NULLIF(%s, ''),%s,%s)", array( $row['review_id'], $row['ordinal'], $row['scan_entry_id'], $row['entry_fingerprint'], $row['source_object_id'], $row['source_object_observation_revision'], $row['entry_evidence_fingerprint'], $row['analysis_id'], $row['analysis_uuid'], $row['analysis_evidence_fingerprint'], $row['disposition'], $row['import_strategy'], $row['entry_snapshot_fingerprint'], $row['created_at'] ) );
	}

	/**
	 * Resolve a review reference and retain missing versus unavailable outcomes.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param string               $ref Exact reference used by this journal operation.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function review_by_ref( array $tables, string $ref, bool $lock ) {
		$uuid = Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $ref );
		if ( null === $uuid ) {
			return false;
		}

		$sql = "SELECT id, review_uuid, intent_fingerprint, snapshot_fingerprint, scan_id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, analysis_contract_version, analysis_policy_fingerprint, lifecycle_state, revision, entry_count, created_by, updated_by, created_at, updated_at FROM {$tables['reviews']} WHERE review_uuid = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_review( $this->row( $sql, array( $uuid ) ) );
	}

	/**
	 * Read and normalize the review selected by its immutable UUID.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param string               $uuid Immutable UUID used by the journal identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function review_by_uuid( array $tables, string $uuid, bool $lock ) {
		$sql = "SELECT id, review_uuid, intent_fingerprint, snapshot_fingerprint, scan_id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, analysis_contract_version, analysis_policy_fingerprint, lifecycle_state, revision, entry_count, created_by, updated_by, created_at, updated_at FROM {$tables['reviews']} WHERE review_uuid = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_review( $this->row( $sql, array( $uuid ) ) );
	}

	/**
	 * Look up the persisted review for this canonical snapshot fingerprint.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<string,mixed>|null|false
	 */
	private function review_by_snapshot( array $tables, string $fingerprint, bool $lock ) {
		$sql = "SELECT id, review_uuid, intent_fingerprint, snapshot_fingerprint, scan_id, scan_ref, scan_fingerprint, source_id, source_configuration_generation, analysis_contract_version, analysis_policy_fingerprint, lifecycle_state, revision, entry_count, created_by, updated_by, created_at, updated_at FROM {$tables['reviews']} WHERE snapshot_fingerprint = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' );
		return $this->normalize_review( $this->row( $sql, array( $fingerprint ) ) );
	}

	/**
	 * Admit a persisted review and its exact stored identity fields.
	 *
	 * @param mixed $row Native row before shape and identity admission.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_review( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'review_uuid', 'intent_fingerprint', 'snapshot_fingerprint', 'scan_id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_configuration_generation', 'analysis_contract_version', 'analysis_policy_fingerprint', 'lifecycle_state', 'revision', 'entry_count', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		if ( array_keys( $row ) !== $keys || null === $this->positive_db( $row['id'] ) || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $row['review_uuid'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['intent_fingerprint'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['snapshot_fingerprint'] ) || null === $this->positive_db( $row['scan_id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $row['scan_ref'] ) || hash( 'sha256', $row['scan_ref'] ) !== $row['scan_fingerprint'] || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['scan_fingerprint'] ) || null === $this->positive_db( $row['source_id'] ) || null === $this->positive_db( $row['source_configuration_generation'] ) || 1 !== $this->positive_db( $row['analysis_contract_version'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['analysis_policy_fingerprint'] ) || 'reviewed' !== $row['lifecycle_state'] || 1 !== $this->positive_db( $row['revision'] ) || null === $this->positive_db( $row['entry_count'] ) || $this->positive_db( $row['entry_count'] ) > Free_Library_Source_Import_Review_Contract::MAX_ENTRIES || null === $this->positive_db( $row['created_by'] ) || $this->positive_db( $row['updated_by'] ) !== $this->positive_db( $row['created_by'] ) || ! $this->valid_timestamp( $row['created_at'] ) || ! $this->valid_timestamp( $row['updated_at'] ) || $row['created_at'] !== $row['updated_at'] ) {
			return false;
		}
		return array(
			'id'                              => (int) $this->positive_db( $row['id'] ),
			'review_uuid'                     => $row['review_uuid'],
			'intent_fingerprint'              => $row['intent_fingerprint'],
			'snapshot_fingerprint'            => $row['snapshot_fingerprint'],
			'scan_id'                         => (int) $this->positive_db( $row['scan_id'] ),
			'scan_ref'                        => $row['scan_ref'],
			'scan_fingerprint'                => $row['scan_fingerprint'],
			'source_id'                       => (int) $this->positive_db( $row['source_id'] ),
			'source_configuration_generation' => (int) $this->positive_db( $row['source_configuration_generation'] ),
			'analysis_contract_version'       => 1,
			'analysis_policy_fingerprint'     => $row['analysis_policy_fingerprint'],
			'lifecycle_state'                 => 'reviewed',
			'revision'                        => 1,
			'entry_count'                     => (int) $this->positive_db( $row['entry_count'] ),
			'created_by'                      => (int) $this->positive_db( $row['created_by'] ),
			'updated_by'                      => (int) $this->positive_db( $row['updated_by'] ),
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
		);
	}

	/**
	 * Read the complete bounded entry set for one persisted review.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param int                  $id Selected immutable database identity.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function review_entries( array $tables, int $id, bool $lock ) {
		$sql  = "SELECT id, review_id, ordinal, scan_entry_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_evidence_fingerprint, analysis_id, analysis_uuid, analysis_evidence_fingerprint, disposition, import_strategy, entry_snapshot_fingerprint, created_at FROM {$tables['review_entries']} WHERE review_id = %d ORDER BY ordinal ASC LIMIT " . ( Free_Library_Source_Import_Review_Contract::MAX_ENTRIES + 1 ) . "" . ( $lock ? ' FOR UPDATE' : '' );
		$rows = $this->rows( $sql, array( $id ) );
		if ( false === $rows ) {
			return false;
		}

		if ( count( $rows ) > Free_Library_Source_Import_Review_Contract::MAX_ENTRIES ) {
			return false;
		}

		$out = array();
		foreach ( $rows as $row ) {
			$normalized = $this->normalize_review_entry( $row );
			if ( ! is_array( $normalized ) ) {
				return false;
			}

			$out[] = $normalized;
		}

		return $out;
	}

	/**
	 * Admit one immutable stored entry or preserve read uncertainty.
	 *
	 * @param mixed $row Native row before shape and identity admission.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_review_entry( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'review_id', 'ordinal', 'scan_entry_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_evidence_fingerprint', 'analysis_id', 'analysis_uuid', 'analysis_evidence_fingerprint', 'disposition', 'import_strategy', 'entry_snapshot_fingerprint', 'created_at' );
		if ( array_keys( $row ) !== $keys || null === $this->positive_db( $row['id'] ) || null === $this->positive_db( $row['review_id'] ) || null === $this->positive_db( $row['ordinal'] ) || $this->positive_db( $row['ordinal'] ) > Free_Library_Source_Import_Review_Contract::MAX_ENTRIES || null === $this->positive_db( $row['scan_entry_id'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_fingerprint'] ) || null === $this->positive_db( $row['source_object_id'] ) || null === $this->positive_db( $row['source_object_observation_revision'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_evidence_fingerprint'] ) || null === $this->positive_db( $row['analysis_id'] ) || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $row['analysis_uuid'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['analysis_evidence_fingerprint'] ) || ! in_array( $row['disposition'], array( 'defer', 'eligible_for_import' ), true ) || ( 'defer' === $row['disposition'] && null !== $row['import_strategy'] ) || ( 'eligible_for_import' === $row['disposition'] && ! in_array( $row['import_strategy'], array( 'bind_source_object', 'copy_to_managed_blob' ), true ) ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $row['entry_snapshot_fingerprint'] ) || ! $this->valid_timestamp( $row['created_at'] ) ) {
			return false;
		}
		return array(
			'id'                                 => (int) $this->positive_db( $row['id'] ),
			'review_id'                          => (int) $this->positive_db( $row['review_id'] ),
			'ordinal'                            => (int) $this->positive_db( $row['ordinal'] ),
			'scan_entry_id'                      => (int) $this->positive_db( $row['scan_entry_id'] ),
			'entry_fingerprint'                  => $row['entry_fingerprint'],
			'source_object_id'                   => (int) $this->positive_db( $row['source_object_id'] ),
			'source_object_observation_revision' => (int) $this->positive_db( $row['source_object_observation_revision'] ),
			'entry_evidence_fingerprint'         => $row['entry_evidence_fingerprint'],
			'analysis_id'                        => (int) $this->positive_db( $row['analysis_id'] ),
			'analysis_uuid'                      => $row['analysis_uuid'],
			'analysis_evidence_fingerprint'      => $row['analysis_evidence_fingerprint'],
			'disposition'                        => $row['disposition'],
			'import_strategy'                    => $row['import_strategy'],
			'entry_snapshot_fingerprint'         => $row['entry_snapshot_fingerprint'],
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Require a contiguous stored order without repeated entry identities.
	 *
	 * @param array<int,array<string,mixed>> $entries Stored review entries in their recorded order.
	 * @return bool
	 */
	private function valid_ordered_review_entries( array $entries ): bool {
		$previous = null;
		foreach ( $entries as $index => $entry ) {
			if ( $entry['ordinal'] !== $index + 1 || ( null !== $previous && strcmp( $previous, $entry['entry_fingerprint'] ) >= 0 ) ) {
				return false;
			}

			$previous = $entry['entry_fingerprint'];
		}

		return true;
	}

	/**
	 * Reconstruct the original admitted intent from immutable journal facts.
	 *
	 * @param array<string,mixed>            $review Authenticated persisted review header.
	 * @param array<int,array<string,mixed>> $entries Stored review entries in their recorded order.
	 * @return array<string,mixed>|null
	 */
	private function intent_from_review( array $review, array $entries ): ?array {
		$items = array();
		foreach ( $entries as $entry ) {
			$items[] = array(
				'entry_fingerprint' => $entry['entry_fingerprint'],
				'disposition'       => $entry['disposition'],
				'import_strategy'   => $entry['import_strategy'],
			);
		}

		$intent = array(
			'schema_version'              => 1,
			'scan_ref'                    => $review['scan_ref'],
			'analysis_contract_version'   => $review['analysis_contract_version'],
			'analysis_policy_fingerprint' => $review['analysis_policy_fingerprint'],
			'entries'                     => $items,
			'actor'                       => $review['created_by'],
		);
		return Free_Library_Source_Import_Review_Contract::validate_intent( $intent );
	}

	/**
	 * Reconstruct an entry snapshot from the immutable journal fields.  This is
	 * intentionally independent of the scan-entry, analysis, and session rows:
	 * their absence may make a review stale, but must not let a forged journal
	 * fingerprint pass as an authenticated historical snapshot.
	 *
	 * @param array<string,mixed> $review Authenticated persisted review header.
	 * @param array<string,mixed> $entry Selected observation or immutable reviewed entry.
	 * @param string              $source_uuid Immutable source UUID retained in the entry snapshot.
	 * @param string              $object_uuid Immutable object UUID retained in the entry snapshot.
	 * @return string|null
	 */
	private function stored_entry_snapshot_fingerprint( array $review, array $entry, string $source_uuid, string $object_uuid ): ?string {
		return Free_Library_Source_Import_Review_Journal_Contract::entry_snapshot_fingerprint(
			array(
				'domain'                             => Free_Library_Source_Import_Review_Journal_Contract::ENTRY_SNAPSHOT_DOMAIN,
				'ordinal'                            => $entry['ordinal'],
				'scan_ref'                           => $review['scan_ref'],
				'source_uuid'                        => $source_uuid,
				'source_configuration_generation'    => $review['source_configuration_generation'],
				'scan_entry_id'                      => $entry['scan_entry_id'],
				'entry_fingerprint'                  => $entry['entry_fingerprint'],
				'source_object_id'                   => $entry['source_object_id'],
				'source_object_uuid'                 => $object_uuid,
				'source_object_observation_revision' => $entry['source_object_observation_revision'],
				'entry_evidence_fingerprint'         => $entry['entry_evidence_fingerprint'],
				'analysis_id'                        => $entry['analysis_id'],
				'analysis_uuid'                      => $entry['analysis_uuid'],
				'analysis_evidence_fingerprint'      => $entry['analysis_evidence_fingerprint'],
				'analysis_contract_version'          => $review['analysis_contract_version'],
				'analysis_policy_fingerprint'        => $review['analysis_policy_fingerprint'],
				'disposition'                        => $entry['disposition'],
				'import_strategy'                    => $entry['import_strategy'],
			)
		);
	}

	/**
	 * Authenticate a persisted review against the current immutable evidence
	 * before inspect() classifies source drift or analysis completeness.
	 *
	 * `missing` is deliberately distinct from `false`: the former permits the
	 * documented stale result when an upstream historical row no longer exists;
	 * the latter means that a row exists but its canonical facts or stored
	 * journal snapshot no longer agree and must fail closed as unavailable.
	 *
	 * @param array<string,string>           $tables Validated per-site table identifier map.
	 * @param array<string,mixed>            $review Authenticated persisted review header.
	 * @param array<int,array<string,mixed>> $stored Persisted immutable entry material selected for reproof.
	 * @param array<string,mixed>            $intent Admitted request facts bound to this immutable review.
	 * @param bool                           $lock Whether selected rows are read with FOR UPDATE.
	 * @return bool|string
	 */
	private function verify_persisted_snapshot( array $tables, array $review, array $stored, array $intent, bool $lock = false ) {
		if ( count( $stored ) !== $review['entry_count'] || ! $this->valid_ordered_review_entries( $stored ) ) {
			return false;
		}

		foreach ( $stored as $entry ) {
			if ( $entry['created_at'] !== $review['created_at'] ) {
				return false;
			}
		}

		$source = $this->source_by_id( $tables, $review['source_id'], $lock );
		if ( false === $source ) {
			return false;
		}

		if ( null === $source ) {
			return 'missing';
		}

		/*
		* The header can be authenticated from the journal's own ordered entry fingerprints plus the stable source UUID. Do this before following mutable source/object/analysis state so a forged header cannot be hidden behind an otherwise legitimate stale result.
		*/

		$stored_entry_fingerprints = array();
		foreach ( $stored as $stored_entry ) {
			$stored_entry_fingerprints[] = $stored_entry['entry_snapshot_fingerprint'];
		}

		$header_material            = array(
			'domain'                          => Free_Library_Source_Import_Review_Journal_Contract::REVIEW_SNAPSHOT_DOMAIN,
			'intent_fingerprint'              => Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent ),
			'scan_id'                         => $review['scan_id'],
			'scan_ref'                        => $review['scan_ref'],
			'scan_fingerprint'                => $review['scan_fingerprint'],
			'source_id'                       => $review['source_id'],
			'source_uuid'                     => $source['source_uuid'],
			'source_configuration_generation' => $review['source_configuration_generation'],
			'analysis_contract_version'       => $review['analysis_contract_version'],
			'analysis_policy_fingerprint'     => $review['analysis_policy_fingerprint'],
			'entry_snapshot_fingerprints'     => $stored_entry_fingerprints,
		);
		$journal_header_fingerprint = Free_Library_Source_Import_Review_Journal_Contract::snapshot_fingerprint( $header_material );
		if ( ! is_string( $journal_header_fingerprint ) || ! hash_equals( $review['snapshot_fingerprint'], $journal_header_fingerprint ) ) {
			return false;
		}

		/*
		* Authenticate every entry snapshot while the stable source/object UUIDs are still available. Scan-session, scan-entry, and analysis rows are mutable authority dependencies; their absence may make the result stale, but must not bypass this journal-local cryptographic proof.
		*/

		$missing_authority = false;
		$drift             = false;
		$objects           = array();
		$object_drift      = array();
		foreach ( $stored as $index => $stored_entry ) {
			$object = $this->source_object( $tables, $stored_entry['source_object_id'], $source, $lock, true );
			if ( false === $object ) {
				return false;
			}

			if ( null === $object ) {
				$missing_authority = true;
				continue;
			}

			$entry_snapshot = $this->stored_entry_snapshot_fingerprint( $review, $stored_entry, $source['source_uuid'], $object['object_uuid'] );
			if ( ! is_string( $entry_snapshot ) || ! hash_equals( $stored_entry['entry_snapshot_fingerprint'], $entry_snapshot ) ) {
				return false;
			}

			$objects[ $index ] = $object;
			if ( 'available' !== $object['observation_state']
				|| $object['observation_revision'] !== $stored_entry['source_object_observation_revision']
				|| $object['source_configuration_generation'] !== $review['source_configuration_generation']
				|| $object['evidence_fingerprint'] !== $stored_entry['entry_evidence_fingerprint']
			) {
				$drift                  = true;
				$object_drift[ $index ] = true;
			}
		}

		$session = $this->session_by_id( $tables, $review['scan_id'], $lock );
		if ( false === $session ) {
			return false;
		}

		if ( null === $session ) {
			$missing_authority = true;
			$session           = array(
				'id'       => $review['scan_id'],
				'scan_ref' => $review['scan_ref'],
			);
		} elseif ( $session['id'] !== $review['scan_id']
			|| $session['scan_ref'] !== $review['scan_ref']
			|| $session['scan_fingerprint'] !== $review['scan_fingerprint']
			|| $session['source_id'] !== $review['source_id']
			|| $session['source_configuration_generation'] !== $review['source_configuration_generation']
		) {
			return false;
		}

		if ( 1 !== $source['enabled'] || $source['configuration_generation'] !== $review['source_configuration_generation'] ) {
			$drift = true;
		}

		$historical_source = array(
			'id'                       => $review['source_id'],
			'source_uuid'              => $source['source_uuid'],
			'configuration_generation' => $review['source_configuration_generation'],
		);
		foreach ( $stored as $index => $stored_entry ) {
			if ( ! isset( $objects[ $index ] ) ) {
				continue;
			}

			$object = $objects[ $index ];
			$entry  = $this->scan_entry_by_id( $tables, $stored_entry['scan_entry_id'], $lock );
			if ( false === $entry ) {
				return false;
			}

			if ( null === $entry ) {
				$missing_authority = true;
				continue;
			}

			if ( ! $this->valid_observed_entry( $entry )
				|| $entry['scan_id'] !== $review['scan_id']
				|| $entry['entry_fingerprint'] !== $stored_entry['entry_fingerprint']
				|| $entry['source_object_id'] !== $stored_entry['source_object_id']
				|| $entry['source_object_observation_revision'] !== $stored_entry['source_object_observation_revision']
				|| $entry['evidence_fingerprint'] !== $stored_entry['entry_evidence_fingerprint']
			) {
				$drift = true;
			}

			$analysis = $this->analysis_by_id( $tables, $stored_entry['analysis_id'], $lock );
			if ( false === $analysis ) {
				return false;
			}

			if ( null === $analysis ) {
				$missing_authority = true;
				continue;
			}

			if ( $analysis['id'] !== $stored_entry['analysis_id']
				|| $analysis['analysis_uuid'] !== $stored_entry['analysis_uuid']
				|| $analysis['scan_id'] !== $review['scan_id']
				|| $analysis['scan_entry_id'] !== $stored_entry['scan_entry_id']
				|| $analysis['source_object_id'] !== $stored_entry['source_object_id']
				|| $analysis['source_object_observation_revision'] !== $stored_entry['source_object_observation_revision']
				|| $analysis['source_configuration_generation'] !== $review['source_configuration_generation']
				|| $analysis['entry_fingerprint'] !== $stored_entry['entry_fingerprint']
				|| $analysis['entry_evidence_fingerprint'] !== $stored_entry['entry_evidence_fingerprint']
			) {
				if ( $analysis['evidence_fingerprint'] !== $stored_entry['analysis_evidence_fingerprint'] ) {
					$drift = true;
					continue;
				}

				return false;
			}

			if ( $analysis['evidence_fingerprint'] !== $stored_entry['analysis_evidence_fingerprint'] ) {
				$drift = true;
				continue;
			}

			/*
			* Reprove analysis evidence against the historical journal tuple. The current object/source may have moved on, so use the immutable values retained by the review while taking only the stable UUID and current size from the existing object row.
			*/

			$historical_entry  = array(
				'id'                                 => $stored_entry['scan_entry_id'],
				'scan_id'                            => $review['scan_id'],
				'entry_fingerprint'                  => $stored_entry['entry_fingerprint'],
				'source_object_id'                   => $stored_entry['source_object_id'],
				'source_object_observation_revision' => $stored_entry['source_object_observation_revision'],
				'entry_state'                        => 'observed',
				'evidence_fingerprint'               => $stored_entry['entry_evidence_fingerprint'],
				'reason_code'                        => null,
			);
			$historical_object = array(
				'id'                              => $stored_entry['source_object_id'],
				'object_uuid'                     => $object['object_uuid'],
				'source_id'                       => $review['source_id'],
				'source_configuration_generation' => $review['source_configuration_generation'],
				'observation_revision'            => $stored_entry['source_object_observation_revision'],
				'size_bytes'                      => $object['size_bytes'],
				'evidence_fingerprint'            => $stored_entry['entry_evidence_fingerprint'],
			);
			if ( ! isset( $object_drift[ $index ] ) && ! $this->analysis_matches_authority( $analysis, $session, $historical_source, $historical_entry, $historical_object ) ) {
				return false;
			}
		}

		return $missing_authority ? 'missing' : ( $drift ? 'drift' : true );
	}

	/**
	 * Find the exact stored entry selected for current authority reproof.
	 *
	 * @param array<int,array<string,mixed>> $stored Persisted immutable entry material selected for reproof.
	 * @param string                         $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return array<string,mixed>|null
	 */
	private function stored_entry_by_fingerprint( array $stored, string $fingerprint ): ?array {
		foreach ( $stored as $entry ) {
			if ( $fingerprint === $entry['entry_fingerprint'] ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Reprove the selected relation after the complete immutable snapshot has
	 * authenticated. Every mutable authority row is locked on the caller-owned
	 * transaction, so the following application prepare can use one coherent
	 * tuple without a public-inspect TOCTOU gap.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $review Authenticated persisted review header.
	 * @param array<string,mixed>  $stored Persisted immutable entry material selected for reproof.
	 * @return array<string,mixed>|string|false
	 */
	private function prove_selected_application_authority( array $tables, array $review, array $stored ) {
		$session = $this->session_by_id( $tables, $review['scan_id'], true );
		if ( false === $session ) {
			return false;
		}

		if ( null === $session ) {
			return 'missing';
		}

		if ( 'completed' !== $session['lifecycle_state']
			|| $session['scan_ref'] !== $review['scan_ref']
			|| $session['scan_fingerprint'] !== $review['scan_fingerprint']
			|| $session['source_id'] !== $review['source_id']
			|| $session['source_configuration_generation'] !== $review['source_configuration_generation']
		) {
			return 'drift';
		}

		$source = $this->source_for_session( $tables, $session, true );
		if ( false === $source ) {
			return false;
		}

		if ( null === $source || $source['id'] !== $review['source_id'] || $source['configuration_generation'] !== $review['source_configuration_generation'] ) {
			return 'drift';
		}

		$entry = $this->scan_entry_by_id( $tables, $stored['scan_entry_id'], true );
		if ( false === $entry ) {
			return false;
		}

		if ( null === $entry ) {
			return 'missing';
		}

		if ( ! $this->valid_observed_entry( $entry )
			|| $entry['scan_id'] !== $review['scan_id']
			|| $entry['entry_fingerprint'] !== $stored['entry_fingerprint']
			|| $entry['source_object_id'] !== $stored['source_object_id']
			|| $entry['source_object_observation_revision'] !== $stored['source_object_observation_revision']
			|| $entry['evidence_fingerprint'] !== $stored['entry_evidence_fingerprint']
		) {
			return 'drift';
		}

		$object = $this->source_object( $tables, $entry['source_object_id'], $source, true );
		if ( false === $object ) {
			return false;
		}

		if ( null === $object ) {
			return 'missing';
		}

		if ( ! $this->valid_current_object( $object, $source, $entry, $session['id'] )
			|| $object['id'] !== $stored['source_object_id']
			|| $object['observation_revision'] !== $stored['source_object_observation_revision']
			|| $object['evidence_fingerprint'] !== $stored['entry_evidence_fingerprint']
		) {
			return 'drift';
		}

		$analysis = $this->analysis_by_id( $tables, $stored['analysis_id'], true );
		if ( false === $analysis ) {
			return false;
		}

		if ( null === $analysis ) {
			return 'missing';
		}

		if ( $analysis['id'] !== $stored['analysis_id']
			|| $analysis['analysis_uuid'] !== $stored['analysis_uuid']
			|| $analysis['evidence_fingerprint'] !== $stored['analysis_evidence_fingerprint']
			|| $analysis['analysis_contract_version'] !== $review['analysis_contract_version']
			|| $analysis['analysis_policy_fingerprint'] !== $review['analysis_policy_fingerprint']
			|| ! $this->analysis_matches_authority( $analysis, $session, $source, $entry, $object )
		) {
			return 'drift';
		}

		return array(
			'session'  => $session,
			'source'   => $source,
			'entry'    => $entry,
			'object'   => $object,
			'analysis' => $analysis,
		);
	}

	/**
	 * Build trusted in-process application authority from the revalidated tuple.
	 *
	 * @param array<string,mixed> $review Authenticated persisted review header.
	 * @param array<string,mixed> $stored Persisted immutable entry material selected for reproof.
	 * @param array<string,mixed> $proved Current scan/source/entry proof used to build the snapshot.
	 * @return array<string,mixed>|null
	 */
	private function application_authority( array $review, array $stored, array $proved ): ?array {
		$session    = $proved['session'] ?? null;
		$source     = $proved['source'] ?? null;
		$entry      = $proved['entry'] ?? null;
		$object     = $proved['object'] ?? null;
		$analysis   = $proved['analysis'] ?? null;
		$review_ref = Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] );
		if ( ! is_array( $session ) || ! is_array( $source ) || ! is_array( $entry ) || ! is_array( $object ) || ! is_array( $analysis ) || ! is_string( $review_ref ) || ! isset( $stored['id'], $stored['review_id'] ) || $stored['review_id'] !== $review['id'] ) {
			return null;
		}

		return array(
			'review_id'                          => $review['id'],
			'review_entry_id'                    => $stored['id'],
			'review_ref'                         => $review_ref,
			'review_revision'                    => 1,
			'review_snapshot_fingerprint'        => $review['snapshot_fingerprint'],
			'review_created_by'                  => $review['created_by'],
			'scan_id'                            => $session['id'],
			'source_id'                          => $source['id'],
			'source_uuid'                        => $source['source_uuid'],
			'source_configuration_generation'    => $source['configuration_generation'],
			'scan_entry_id'                      => $entry['id'],
			'entry_fingerprint'                  => $entry['entry_fingerprint'],
			'source_object_id'                   => $object['id'],
			'source_object_uuid'                 => $object['object_uuid'],
			'source_object_observation_revision' => $object['observation_revision'],
			'entry_evidence_fingerprint'         => $entry['evidence_fingerprint'],
			'analysis_id'                        => $analysis['id'],
			'analysis_uuid'                      => $analysis['analysis_uuid'],
			'analysis_evidence_fingerprint'      => $analysis['evidence_fingerprint'],
			'analysis_contract_version'          => $analysis['analysis_contract_version'],
			'analysis_policy_fingerprint'        => $analysis['analysis_policy_fingerprint'],
			'analysis_state'                     => $analysis['analysis_state'],
			'analysis_reason_code'               => $analysis['reason_code'],
			'detected_media_type'                => $analysis['detected_media_type'],
			'disposition'                        => $stored['disposition'],
			'import_strategy'                    => $stored['import_strategy'],
			'entry_snapshot_fingerprint'         => $stored['entry_snapshot_fingerprint'],
		);
	}

	/**
	 * Compare all persisted header facts with the exact inserted material.
	 *
	 * @param array<string,mixed> $row Native row before shape and identity admission.
	 * @param array<string,mixed> $expect Exact server-derived header material expected in storage.
	 * @return bool
	 */
	private function same_header( array $row, array $expect ): bool {
		foreach ( $expect as $key => $value ) {
			if ( ! array_key_exists( $key, $row ) || $row[ $key ] !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Compare every persisted immutable fact with the server-derived snapshot.
	 *
	 * `false` is a definite, well-formed collision. `null` is malformed or
	 * unavailable journal evidence and must never be promoted to a conflict.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $review Authenticated persisted review header.
	 * @param array<string,mixed>  $material Canonical immutable snapshot or opening material.
	 * @param array<string,mixed>  $intent Admitted request facts bound to this immutable review.
	 * @param bool                 $lock Whether selected rows are read with FOR UPDATE.
	 * @return bool|null
	 */
	private function same_snapshot( array $tables, array $review, array $material, array $intent, bool $lock ): ?bool {
		$intent_fingerprint = Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent );
		$header             = $material['header'];
		if ( ! is_string( $intent_fingerprint ) || $review['snapshot_fingerprint'] !== $material['snapshot_fingerprint'] || $review['scan_id'] !== $header['scan_id'] || $review['scan_ref'] !== $header['scan_ref'] || $review['scan_fingerprint'] !== $header['scan_fingerprint'] || $review['source_id'] !== $header['source_id'] || $review['source_configuration_generation'] !== $header['source_configuration_generation'] || $review['analysis_contract_version'] !== $header['analysis_contract_version'] || $review['analysis_policy_fingerprint'] !== $header['analysis_policy_fingerprint'] || $review['intent_fingerprint'] !== $intent_fingerprint || count( $material['entries'] ) !== $review['entry_count'] || $review['created_by'] !== $intent['actor'] ) {
			return false;
		}

		$entries = $this->review_entries( $tables, $review['id'], $lock );
		if ( false === $entries ) {
			return null;
		}

		if ( count( $entries ) !== count( $material['entries'] ) ) {
			return false;
		}

		foreach ( $entries as $index => $row ) {
			if ( $row['created_at'] !== $review['created_at'] ) {
				return false;
			}

			foreach ( $material['entries'][ $index ] as $key => $value ) {
				if ( ! array_key_exists( $key, $row ) || $row[ $key ] !== $value ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Recover a result after an ambiguous database write/commit outcome.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $material Canonical immutable snapshot or opening material.
	 * @param array<string,mixed>  $intent Admitted request facts bound to this immutable review.
	 * @param array<string,mixed>  $proved Current scan/source/entry proof used to build the snapshot.
	 * @return array<string,mixed>
	 */
	private function replay_after_ambiguous_write( array $tables, array $material, array $intent, array $proved ): array {
		$existing = $this->review_by_snapshot( $tables, $material['snapshot_fingerprint'], false );
		if ( ! is_array( $existing ) || true !== $this->same_snapshot( $tables, $existing, $material, $intent, false ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		return self::review_result( $proved['duplicate'] ? 'duplicate_review_required' : 'current', $this->descriptor( $existing, $material['entries'] ) );
	}

	/**
	 * Project the reviewed snapshot without exposing its in-process source authority.
	 *
	 * @param array<string,mixed>            $review Authenticated persisted review header.
	 * @param array<int,array<string,mixed>> $entries Stored review entries in their recorded order.
	 * @return array<string,mixed>
	 */
	private function descriptor( array $review, array $entries ): array {
		$out = array();
		foreach ( $entries as $entry ) {
			$out[] = array(
				'entry_fingerprint' => $entry['entry_fingerprint'],
				'disposition'       => $entry['disposition'],
				'import_strategy'   => $entry['import_strategy'],
			);
		}

		return array(
			'review_ref'                  => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] ),
			'revision'                    => 1,
			'lifecycle_state'             => 'reviewed',
			'review_status'               => 'current',
			'scan_ref'                    => $review['scan_ref'],
			'analysis_contract_version'   => $review['analysis_contract_version'],
			'analysis_policy_fingerprint' => $review['analysis_policy_fingerprint'],
			'entry_count'                 => $review['entry_count'],
			'actor'                       => $review['created_by'],
			'created_at'                  => $review['created_at'],
			'updated_at'                  => $review['updated_at'],
			'entries'                     => $out,
		);
	}

	/**
	 * Wrap the current review classification and optional snapshot descriptor.
	 *
	 * @param string                   $status Review classification derived from current evidence.
	 * @param array<string,mixed>|null $review Authenticated persisted review header.
	 * @return array<string,mixed>
	 */
	private static function review_result( string $status, ?array $review ): array {
		if ( is_array( $review ) ) {
			unset( $review['review_status'] );
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'review_status'  => $status,
			'review'         => $review,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Build the journal failure envelope without claiming a completed transition.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'review_status'  => null,
			'review'         => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Build an unavailable or refused authority envelope without granting authority.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function authority_failure( string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, Free_Library_Source_Import_Review_Authority_Contract::FAILURE_REASONS, true ) ? $reason : 'transient_failure';
		$state  = in_array( $state, Free_Library_Source_Import_Review_Authority_Contract::FAILURE_STATES, true ) ? $state : 'failed';
		return array(
			'schema_version' => Free_Library_Source_Import_Review_Authority_Contract::SCHEMA_VERSION,
			'state'          => $state,
			'authority'      => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Attempt rollback and retain the primary operation failure.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * Acquire the operation-specific advisory lock on this database connection.
	 *
	 * @param string $intent Intent fingerprint used to scope the advisory lock name.
	 * @return bool
	 */
	private function acquire_lock( string $intent ): bool {
		$name  = 'flir1_' . substr( hash( 'sha256', $this->table_prefix . "\0" . $intent ), 0, 52 );
		$value = $this->var( 'SELECT GET_LOCK(%s, 0)', array( $name ) );
		if ( '1' !== (string) $value && 1 !== $value ) {
			return false;
		}
		$this->lock_name = $name;
		return true;
	}

	/**
	 * Release the remembered advisory lock without asserting acknowledgement.
	 *
	 * @return void
	 */
	private function release_lock(): void {
		if ( null === $this->lock_name ) {
			return;
		}
		$this->var( 'SELECT RELEASE_LOCK(%s)', array( $this->lock_name ) );
		$this->lock_name = null;
	}

	/**
	 * Start a journal transaction only after proving the connection is not already active.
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
	 * Check the commit result and preserve ambiguity when completion cannot be proved.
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
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Attempt owned rollback without replacing the primary failure on uncertainty.
	 *
	 * @return bool Whether rollback completed or no owned transaction remained.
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
	 * Prepare and execute one journal write, requiring its exact acknowledged row count.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Values bound to the fixed statement.
	 * @return bool
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers and bound values are prepared immediately below. */
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above. */
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return 1 === $result && ! $this->has_error();
	}

	/**
	 * Read one associative row while keeping absence distinct from failure.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Values bound to the fixed statement.
	 * @return array<string,mixed>|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers and bound values are prepared immediately below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}

		return $this->has_error() ? false : ( null === $result ? null : ( is_array( $result ) ? $result : false ) );
	}

	/**
	 * Read an associative row set without converting failed reads into an empty set.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Values bound to the fixed statement.
	 * @return array<int,array<string,mixed>>|false
	 */
	private function rows( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers and bound values are prepared immediately below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}

		return $this->has_error() ? false : ( is_array( $result ) ? $result : false );
	}

	/**
	 * Read a scalar value while preserving an uncertain result as null.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Values bound to the fixed statement.
	 * @return mixed
	 */
	private function var( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers and bound values are prepared immediately below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->get_var( $query );
		} catch ( Throwable $exception ) {
			return null;
		}

		return $this->has_error() ? null : $result;
	}

	/**
	 * Clear the available native diagnostic before the next acknowledged operation.
	 *
	 * @return void
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Observe whether the database port currently carries a nonempty diagnostic.
	 *
	 * @return bool
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}

	/**
	 * Call the configured UUID factory and admit only its canonical result.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $uuid ) ? $uuid : null;
	}

	/**
	 * Call the configured clock and admit only its UTC SQL timestamp.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return $this->valid_timestamp( $value ) ? $value : null;
	}


	/**
	 * Admit a bounded canonical positive native identity.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return int|null
	 */
	private function positive_db( $value ): ?int {
		return Free_Library_Source_Row_Admission::positive_db( $value );
	}



	/**
	 * Require an exact UTC SQL datetime without parser warnings or repair.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function valid_timestamp( $value ): bool {
		return Free_Library_Source_Row_Admission::valid_timestamp( $value );
	}












}
