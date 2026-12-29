<?php
/**
 * Publish immutable LMS projections and coordinate managed caption lifecycles.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once __DIR__ . '/class-free-library-lms-projection-withdrawal.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-youtube-alias-retirement.php';
require_once __DIR__ . '/class-free-library-lms-caption-contract.php';
require_once __DIR__ . '/class-free-library-lms-caption-provider.php';
require_once __DIR__ . '/class-free-library-lms-caption-webvtt.php';

/**
 * Crash-safe Library projection boundary for LMS-owned course graphs.
 *
 * Staging stores and validates an immutable LMS revision without touching the
 * public Library graph, retaining current references in a caller transaction or
 * a short owned transaction when idle. Promotion performs database-only writes
 * while the LMS publisher owns the surrounding $wpdb transaction. These paths
 * do not call REST, provider or asset mutation APIs, queue transports or cache
 * invalidation. Only staging may control its own admitted transaction.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
class Free_Library_LMS_Projection_Service {
	const SCHEMA_VERSION             = 1;
	const LINK_RELATION_TYPE         = 'lms_linked';
	/** Upper bound for one materialized canonical caption (mirrors the media service). */
	const CAPTION_SUBTITLE_BYTE_LIMIT = 2097152;

	/**
	 * Optional dependency overrides; values are admitted by their consumers.
	 *
	 * @var array<array-key,mixed>
	 */
	private $dependencies = array();

	/**
	 * Whether current reads must reprove the staging scope.
	 *
	 * @var bool
	 */
	private $staging_scope = false;

	/**
	 * Whether the owned staging scope has become uncertain.
	 *
	 * @var bool
	 */
	private $staging_scope_lost = false;

	/**
	 * Per-instance memo of table existence probes.
	 *
	 * @var array<string,bool>
	 */
	private $table_exists_memo = array();

	/**
	 * Caption contract shared by this instance's reads.
	 *
	 * @var Free_Library_LMS_Caption_Contract|null
	 */
	private $caption_contract = null;

	/**
	 * Optional dependency injection is used by contract tests only.
	 *
	 * @param array<array-key,mixed> $dependencies Optional raw dependency overrides.
	 */
	public function __construct( array $dependencies = array() ) {
		$this->dependencies = $dependencies;
	}

	/**
	 * Retain canonical references while persisting one immutable revision.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param mixed $payload Raw snapshot input, admitted inside this boundary.
	 * @param mixed $checksum Raw optional checksum input.
	 * @param mixed $expected_active_revision_id Raw predecessor identity, coerced to a nonnegative integer.
	 * @return array{id:int,lms_course_id:int,lms_revision_id:int,expected_active_revision_id:int,root_item_id:int,projection_state:mixed,checksum:mixed,date_validated:mixed,date_promoted:mixed,result_map?:mixed,error?:array{code:mixed,message:mixed}}|WP_Error
	 */
	public function stage_projection( $lms_course_id, $lms_revision_id, $payload, $checksum = '', $expected_active_revision_id = 0 ) {
		global $wpdb;
		$lms_course_id               = (int) $lms_course_id;
		$lms_revision_id             = (int) $lms_revision_id;
		$expected_active_revision_id = max( 0, (int) $expected_active_revision_id );
		if ( $lms_course_id < 1 || $lms_revision_id < 1 ) {
			return new WP_Error( 'library_projection_identity_required', 'A positive LMS course and revision ID are required.', array( 'status' => 400 ) );
		}
		$normalized = $this->normalize_payload( $payload, $checksum );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		try {
			$admission = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$admission = null;
		}
		if ( null === $admission ) {
			return $this->database_error( 'library_projection_transaction_check_failed', 'Could not verify the caller transaction.' );
		}
		try {
			$previous = $wpdb->suppress_errors( true );
		} catch ( Throwable $error ) {
			return $this->stage_transaction_error( 'not_committed' );
		}
		$owned      = false;
		$committing = false;
		$started    = false;
		$result     = $this->stage_transaction_error( 'not_committed' );
		try {
			do {
				foreach ( array( 'items', 'item_versions', 'lms_projection_revisions' ) as $name ) {
					try {
						$engine = $this->published_caption_native_result( 'engine', $this->table( $name ) );
					} catch ( Throwable $error ) {
						$result = $this->database_error( 'library_projection_schema_read_failed', 'Could not verify the Library projection schema.' );
						break 2;
					}
					$rows = $this->projection_native_rows( $engine['result'], $engine, 2 );
					if ( ! is_array( $rows ) ) {
						$result = $this->database_error( 'library_projection_schema_read_failed', 'Could not verify the Library projection schema.' );
						break 2;
					}
					if ( array() === $rows ) {
						$result = new WP_Error( 'library_projection_schema_missing', 'The Library LMS projection table is not installed.', array( 'status' => 503 ) );
						break 2;
					}
					if ( 1 !== count( $rows ) || ( $rows[0]['table_name'] ?? null ) !== $this->table( $name ) || 'InnoDB' !== ( $rows[0]['engine'] ?? null ) ) {
						$result = $this->database_error( 'library_projection_schema_read_failed', 'Could not verify the Library projection schema.' );
						break 2;
					}
					if ( Free_Library_Transaction_State::is_active( $wpdb ) !== $admission ) {
						$result = $this->stage_transaction_error( 'unknown' );
						break 2;
					}
				}
				if ( false === $admission ) {
					$owned   = true;
					$started = $this->published_caption_control( 'start' );
					$state   = Free_Library_Transaction_State::is_active( $wpdb );
					if ( ! $started || true !== $state ) {
						$result = $this->stage_transaction_error( false === $state ? 'not_committed' : 'unknown' );
						break;
					}
				}
				$this->staging_scope = true;
				$result              = $this->validate_projection_snapshot( $lms_course_id, $normalized['payload'], true );
				if ( is_wp_error( $result ) ) {
					break;
				}
				$result = $this->stage_scope_check();
				if ( is_wp_error( $result ) ) {
					break;
				}
				$row = $this->stage_current_row( $lms_course_id, $lms_revision_id );
				if ( is_wp_error( $row ) ) {
					$result = $row;
					break;
				}
				if ( null === $row ) {
					$now              = current_time( 'mysql', true );
					$data             = array(
						'lms_course_id'               => $lms_course_id,
						'lms_revision_id'             => $lms_revision_id,
						'expected_active_revision_id' => $expected_active_revision_id,
						'projection_state'            => 'staged',
						'payload'                     => $normalized['json'],
						'checksum'                    => $normalized['checksum'],
						'result_map'                  => null,
						'error_code'                  => '',
						'error_message'               => null,
						'date_created'                => $now,
						'date_validated'              => $now,
						'date_modified'               => $now,
					);
					$wpdb->last_error = '';
					try {
						$inserted = $wpdb->insert( $this->table( 'lms_projection_revisions' ), $data );
					} catch ( Throwable $error ) {
						$inserted = false;
					}
					$envelope = get_object_vars( $wpdb );
					$result   = $this->stage_scope_check();
					if ( is_wp_error( $result ) ) {
						break;
					}
					if ( 1 !== $inserted || '' !== ( $envelope['last_error'] ?? null ) || ! $this->projection_canonical_integer( $envelope['insert_id'] ?? null, 1 ) ) {
						// Native failures, including deadlocks, require an external retry.
						$result = $this->database_error( 'library_projection_stage_failed', 'Could not stage the Library projection.' );
						break;
					}
					$row = $this->stage_current_row( $lms_course_id, $lms_revision_id );
					if ( is_wp_error( $row ) ) {
						$result = $row;
						break;
					}
					if ( null === $row || (int) $row['id'] !== (int) $envelope['insert_id'] || 0 !== (int) $row['root_item_id'] || null !== $row['date_promoted'] ) {
						$result = $this->database_error( 'library_projection_stage_read_failed', 'Could not read the newly staged Library projection.' );
						break;
					}
					foreach ( $data as $field => $value ) {
						$actual = in_array( $field, array( 'lms_course_id', 'lms_revision_id', 'expected_active_revision_id' ), true ) ? (int) $row[ $field ] : $row[ $field ];
						if ( $actual !== $value ) {
							$result = $this->database_error( 'library_projection_stage_read_failed', 'Could not read the newly staged Library projection.' );
							break 2;
						}
					}
				}
				if ( $row['payload'] !== $normalized['json'] || ! hash_equals( $row['checksum'], $normalized['checksum'] ) ) {
					$result = new WP_Error( 'library_projection_revision_conflict', 'That LMS revision was already staged with a different immutable payload.', array( 'status' => 409 ) );
					break;
				}
				if ( (int) $row['expected_active_revision_id'] !== $expected_active_revision_id ) {
					$result = new WP_Error( 'library_projection_predecessor_conflict', 'That LMS revision was staged against a different published predecessor.', array( 'status' => 409 ) );
					break;
				}
				$result = $this->format_stage( $row );
				if ( $owned ) {
					$committing = true;
					if ( ! $this->published_caption_control( 'commit' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
						$result = $this->stage_transaction_error( 'unknown' );
						break;
					}
					$owned = false;
				}
			} while ( false );
		} catch ( Throwable $error ) {
			$result = $this->stage_transaction_error( $committing || is_wp_error( $this->stage_scope_check() ) ? 'unknown' : 'not_committed' );
		} finally {
			if ( ! $committing && ! $this->staging_scope_lost ) {
				$scope = $this->stage_scope_check();
				if ( is_wp_error( $scope ) ) {
					$result = $scope;
				}
			}
			$this->staging_scope = false;
			if ( $owned && is_wp_error( $result ) ) {
				try {
					$state = Free_Library_Transaction_State::is_active( $wpdb );
				} catch ( Throwable $error ) {
					$state = null;
				}
				if ( $committing || $this->staging_scope_lost || null === $state || ( $started && false === $state ) ) {
					$result = $this->stage_transaction_error( 'unknown' );
				} elseif ( true === $state ) {
					try {
						$rolled_back = $this->published_caption_control( 'rollback' ) && false === Free_Library_Transaction_State::is_active( $wpdb );
					} catch ( Throwable $error ) {
						$rolled_back = false;
					}
					if ( ! $rolled_back ) {
						$result = $this->stage_transaction_error( 'unknown' );
					}
				}
			}
			$this->staging_scope_lost = false;
			try {
				$wpdb->suppress_errors( $previous );
			} catch ( Throwable $error ) {
				$result = $this->stage_transaction_error( 'unknown' );
			}
		}
		return $result;
	}

	/**
	 * Fixed completion uncertainty without driver diagnostics.
	 *
	 * @param string $outcome Proven noncommit or unknown completion.
	 * @return WP_Error Finite failure.
	 */
	private function stage_transaction_error( string $outcome ): WP_Error {
		return new WP_Error(
			'library_projection_stage_transaction_failed',
			'Could not stage the Library projection.',
			array(
				'status'  => 500,
				'outcome' => $outcome,
			)
		);
	}

	/**
	 * Reprove the retained staging scope, when staging is active.
	 *
	 * @return true|WP_Error Retained scope.
	 */
	private function stage_scope_check() {
		global $wpdb;
		try {
			$active = ! $this->staging_scope || true === Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$active = false;
		}
		if ( ! $active ) {
			$this->staging_scope_lost = true;
			return $this->stage_transaction_error( 'unknown' );
		}
		return true;
	}

	/**
	 * Admit a native current read before a transaction probe clears diagnostics.
	 *
	 * @param mixed                  $count Native integer SELECT row count.
	 * @param array<array-key,mixed> $envelope Captured wpdb public result and diagnostic envelope.
	 * @param int                    $limit Maximum admitted rows.
	 * @return list<RawRecord>|null Native associative rows or invalid evidence.
	 */
	private function projection_native_rows( $count, array $envelope, int $limit ): ?array {
		$rows  = $envelope['rows'] ?? $envelope['last_result'] ?? null;
		$error = $envelope['error'] ?? $envelope['last_error'] ?? null;
		if ( ! is_int( $count ) || $count < 0 || $count > $limit || '' !== $error || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return null;
		}
		$result = array();
		foreach ( $rows as $row ) {
			if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
				return null;
			}
			$result[] = get_object_vars( $row );
		}
		return $result;
	}

	/**
	 * Prove canonical database integer representation without coercion.
	 *
	 * @param mixed $value Database scalar.
	 * @param int   $minimum Lowest admitted identity.
	 * @return bool Exact decimal identity.
	 */
	private function projection_canonical_integer( $value, int $minimum ): bool {
		return ( is_int( $value ) || is_string( $value ) ) && (int) $value >= $minimum && (string) (int) $value === (string) $value;
	}

	/**
	 * Retain and admit one exact immutable stage including all formatter fields.
	 *
	 * @param int $course_id LMS course identity.
	 * @param int $revision_id LMS revision identity.
	 * @return RawRecord|null|WP_Error Exact current stage or clean absence.
	 */
	private function stage_current_row( int $course_id, int $revision_id ) {
		global $wpdb;
		$wpdb->last_error  = '';
		$wpdb->last_result = array();
		try {
			$count = $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE lms_course_id = %d AND lms_revision_id = %d LIMIT 2 FOR UPDATE', $this->table( 'lms_projection_revisions' ), $course_id, $revision_id ) );
			$rows  = $this->projection_native_rows( $count, get_object_vars( $wpdb ), 1 );
		} catch ( Throwable $error ) {
			$rows = null;
		}
		$scope = $this->stage_scope_check();
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( null === $rows ) {
			return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
		}
		if ( array() === $rows ) {
			return null;
		}
		$row = $rows[0];
		foreach ( array( 'id', 'lms_course_id', 'lms_revision_id', 'expected_active_revision_id', 'root_item_id' ) as $field ) {
			if ( ! $this->projection_canonical_integer( $row[ $field ] ?? null, in_array( $field, array( 'expected_active_revision_id', 'root_item_id' ), true ) ? 0 : 1 ) ) {
				return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
			}
		}
		foreach ( array( 'payload', 'checksum', 'projection_state', 'date_created', 'date_validated', 'date_modified', 'error_code' ) as $field ) {
			if ( ! is_string( $row[ $field ] ?? null ) ) {
				return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
			}
		}
		foreach ( array( 'date_promoted', 'result_map', 'error_message' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
				return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
			}
		}
		if ( $course_id !== (int) $row['lms_course_id'] || $revision_id !== (int) $row['lms_revision_id'] || ! preg_match( '/^[a-f0-9]{64}$/D', $row['checksum'] ) || ! hash_equals( $row['checksum'], hash( 'sha256', $row['payload'] ) ) || ! in_array( $row['projection_state'], array( 'staged', 'promoted', 'superseded', 'failed' ), true ) ) {
			return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
		}
		if ( null !== $row['result_map'] && ! is_array( json_decode( $row['result_map'], true ) ) ) {
			return $this->database_error( 'library_projection_stage_read_failed', 'Could not inspect the existing Library projection stage.' );
		}
		return $row;
	}

	/**
	 * Read a projection stage by its coerced course and revision identities.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return array{id:int,lms_course_id:int,lms_revision_id:int,expected_active_revision_id:int,root_item_id:int,projection_state:mixed,checksum:mixed,date_validated:mixed,date_promoted:mixed,result_map?:mixed,error?:array{code:mixed,message:mixed}}|WP_Error
	 */
	public function get_projection( $lms_course_id, $lms_revision_id ) {
		global $wpdb;
		$table           = $this->table( 'lms_projection_revisions' );
		$table_available = $this->table_exists( $table );
		if ( is_wp_error( $table_available ) ) {
			return $table_available;
		}
		if ( ! $table_available ) {
			return new WP_Error( 'library_projection_schema_missing', 'The Library LMS projection table is not installed.', array( 'status' => 503 ) );
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and revision IDs are typed placeholders.
				"SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d",
				(int) $lms_course_id,
				(int) $lms_revision_id
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_stage_read_failed', 'Could not read the Library projection stage.' );
		}
		return $row ? $this->format_stage( $row ) : new WP_Error( 'library_projection_not_found', 'The staged Library projection was not found.', array( 'status' => 404 ) );
	}

	/**
	 * Build the provider job contract for staged YouTube caption fan-out.
	 *
	 * Each ready subtitle Library version is paired with every ready YouTube
	 * main/dub Library version on the same entity and timeline. This method is
	 * read-only: a required worker creates revision-scoped draft candidates.
	 * The committed binding table remains the active pointer until promotion.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return array{lms_course_id:int,lms_revision_id:int,checksum:string,complete:bool,activated:bool,caption_delivery_policy:string,pending_insertion_count:int,estimated_insertion_units:int,quota_estimate_basis:string,skipped_optional_count:int,requirements:list<RawRecord>}|WP_Error
	 */
	public function get_staged_caption_requirements( $lms_course_id, $lms_revision_id ) {
		return $this->build_staged_caption_requirements( $lms_course_id, $lms_revision_id );
	}

	/**
	 * Build the caption contract using promotion's retained canonical facts.
	 *
	 * @param mixed                       $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed                       $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param array<array-key,mixed>|null $stage Already locked immutable stage, when supplied.
	 * @param array<int,RawRecord>|null   $admitted_versions Retained candidate version records.
	 * @return array{lms_course_id:int,lms_revision_id:int,checksum:string,complete:bool,activated:bool,caption_delivery_policy:string,pending_insertion_count:int,estimated_insertion_units:int,quota_estimate_basis:string,skipped_optional_count:int,requirements:list<RawRecord>}|WP_Error
	 */
	private function build_staged_caption_requirements( $lms_course_id, $lms_revision_id, $stage = null, $admitted_versions = null ) {
		return $this->caption_contract()->build( (int) $lms_course_id, (int) $lms_revision_id, $stage, $admitted_versions );
	}

	/**
	 * Return the shared caption contract helper.
	 *
	 * @return Free_Library_LMS_Caption_Contract
	 */
	private function caption_contract() {
		if ( null === $this->caption_contract ) {
			$this->caption_contract = new Free_Library_LMS_Caption_Contract(
				array(
					// The service owns canonical version reads: exact native
					// row-count/error proof, FOR UPDATE inside the promotion
					// transaction and the retained staging-scope check.
					'versions' => function ( array $ids, $for_update = false ) {
						return $this->rows_by_ids( $this->table( 'item_versions' ), $ids, $for_update );
					},
				)
			);
		}
		return $this->caption_contract;
	}


	/**
	 * Validate the staged caption contract.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return true|WP_Error
	 */
	public function validate_staged_captions( $lms_course_id, $lms_revision_id ) {
		$result = $this->get_staged_caption_requirements( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->check_caption_contract_complete( $result );
	}

	/**
	 * Check the finite caption contract's complete state.
	 *
	 * @param array{lms_course_id:int,lms_revision_id:int,checksum:string,complete:bool,activated:bool,requirements:list<RawRecord>} $result Caption contract.
	 * @return true|WP_Error
	 */
	private function check_caption_contract_complete( array $result ) {
		if ( ! empty( $result['complete'] ) ) {
			return true;
		}
		$pending = array_values(
			array_filter(
				$result['requirements'],
				function ( $row ) {
					return empty( $row['complete'] );
				}
			)
		);
		return new WP_Error(
			'library_projection_captions_pending',
			'Required YouTube captions are not fully published for this staged revision.',
			array(
				'status'               => 409,
				'pending_requirements' => $pending,
			)
		);
	}

	/**
	 * Validate the staged caption contract.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return true|WP_Error
	 */
	public function validate_staged_caption_activation( $lms_course_id, $lms_revision_id ) {
		$result = $this->get_staged_caption_requirements( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->check_caption_contract_activated( $result );
	}

	/**
	 * Check the finite caption contract's activated state.
	 *
	 * @param array{lms_course_id:int,lms_revision_id:int,checksum:string,complete:bool,activated:bool,requirements:list<RawRecord>} $result Caption contract.
	 * @return true|WP_Error
	 */
	private function check_caption_contract_activated( array $result ) {
		if ( ! empty( $result['activated'] ) ) {
			return true;
		}
		$pending = array_values(
			array_filter(
				$result['requirements'],
				function ( $row ) {
					return empty( $row['activated'] );
				}
			)
		);
		return new WP_Error(
			'library_projection_captions_not_activated',
			'Required YouTube caption candidates are not public yet.',
			array(
				'status'               => 409,
				'pending_requirements' => $pending,
			)
		);
	}

	/**
	 * Deferred-caption capability flag for the host-owned deferred job.
	 *
	 * The host probes this before using validate_deferred_caption_delivery(),
	 * promote_projection(..., ['defer_captions' => true]) and
	 * synchronize_published_captions(). It is a constant capability, never a
	 * per-course or per-revision state read.
	 *
	 * @return true Always true once this projection service is deployed.
	 */
	public function supports_deferred_captions() {
		return true;
	}

	/**
	 * Read-only Drive-first delivery gate for one staged revision. Safe
	 * inside the publisher transaction: it performs no YouTube call, no
	 * provider authorization, no Drive fetch, and no binding-pointer write.
	 *
	 * Two independent proofs, deliberately decoupled because subtitle
	 * language need not equal audio language (subtitled mode: English audio
	 * may play Japanese subtitles with no Japanese dub):
	 *
	 * - Every ready course/syllabus main/dub audio track carries its own
	 *   ready non-YouTube sibling source with static native-video proof
	 *   (local/Drive byte authority, actual MP4 MIME/type, stored probe
	 *   flag). A dub track cannot borrow another track's native source.
	 *   YouTube itself is never a native fallback.
	 * - Every ready subtitle validates its own language, same timeline,
	 *   canonical local form (local_file, text/vtt, exact staged digest),
	 *   and physical local WebVTT presence, readability, and digest.
	 *
	 * Works for both staged (pre-promotion) and promoted (host opt-in
	 * recheck) revisions without restaging or renaming anything.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return true|WP_Error
	 */
	public function validate_deferred_caption_delivery( $lms_course_id, $lms_revision_id ) {
		// Preflight the caption contract (through the extracted class) so a
		// missing language mapping, invalid policy, schema or checksum is
		// reported before the delivery-specific checks run.
		$contract = $this->get_staged_caption_requirements( (int) $lms_course_id, (int) $lms_revision_id );
		if ( is_wp_error( $contract ) ) {
			return $contract;
		}
		$stage = $this->projection_row( (int) $lms_course_id, (int) $lms_revision_id );
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		$payload = json_decode( (string) ( $stage['payload'] ?? '' ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The staged Library projection is not valid JSON.', array( 'status' => 409 ) );
		}
		$version_ids = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			if ( ! in_array( sanitize_key( $track['role'] ?? '' ), array( 'main', 'dub', 'subtitle' ), true ) ) {
				continue;
			}
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( 'ready' !== ( $source['readiness_status'] ?? '' ) || empty( $source['library_version_id'] ) ) {
					continue;
				}
				$version_ids[] = (int) $source['library_version_id'];
			}
		}
		$versions = $this->rows_by_ids( $this->table( 'item_versions' ), array_values( array_unique( $version_ids ) ) );
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}
		return $this->validate_deferred_caption_payload( $lms_course_id, $lms_revision_id, $payload, $versions );
	}

	/**
	 * Prove native tracks and physical subtitles from admitted version facts.
	 *
	 * @param mixed                  $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed                  $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param array<array-key,mixed> $payload Immutable candidate payload.
	 * @param array<int,RawRecord>   $versions Canonical version records.
	 * @return true|WP_Error
	 */
	private function validate_deferred_caption_payload( $lms_course_id, $lms_revision_id, array $payload, array $versions ) {
		$native_map = $this->deferred_native_track_map( $payload, $versions );
		$pending    = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			if ( ! in_array( sanitize_key( $track['role'] ?? '' ), array( 'main', 'dub' ), true ) ) {
				continue;
			}
			if ( ! in_array( sanitize_key( $track['entity_type'] ?? '' ), array( 'course', 'syllabus' ), true ) ) {
				continue;
			}
			$track_id = (int) ( $track['id'] ?? 0 );
			if ( empty( $native_map[ $track_id ] ) ) {
				$pending[] = array(
					'requirement_key' => 'track:' . $track_id,
					'code'            => 'library_projection_deferred_delivery_unavailable',
					'message'         => "Audio track {$track_id} has no verified non-YouTube native playable source.",
				);
			}
		}
		foreach ( $this->deferred_subtitle_choices( $payload ) as $choice ) {
			$track       = $choice['track'];
			$source      = $choice['source'];
			$subtitle_id = (int) ( $source['library_version_id'] ?? 0 );
			$version     = $versions[ $subtitle_id ] ?? null;
			$key         = 'subtitle:' . $subtitle_id;
			$expected    = $this->subtitle_choice_digest( $source, $version );
			if ( is_wp_error( $expected ) ) {
				$pending[] = array(
					'requirement_key' => $key,
					'code'            => $expected->get_error_code(),
					'message'         => $expected->get_error_message(),
				);
				continue;
			}
			if ( ! $this->is_deferred_canonical_subtitle( $version, $expected ) ) {
				$pending[] = array(
					'requirement_key' => $key,
					'code'            => 'library_projection_deferred_delivery_unavailable',
					'message'         => "Deferred subtitle version {$subtitle_id} is not a canonical local WebVTT matching the staged digest.",
				);
				continue;
			}
			$physical = $this->verify_deferred_local_vtt_bytes( $version, $expected );
			if ( is_wp_error( $physical ) ) {
				$pending[] = array(
					'requirement_key' => $key,
					'code'            => $physical->get_error_code(),
					'message'         => $physical->get_error_message(),
				);
			}
		}
		if ( $pending ) {
			return new WP_Error(
				'library_projection_deferred_delivery_unavailable',
				'Drive-first delivery is not verified for every audio track and subtitle.',
				array(
					'status'               => 409,
					'lms_course_id'        => (int) $lms_course_id,
					'lms_revision_id'      => (int) $lms_revision_id,
					'pending_requirements' => $pending,
				)
			);
		}
		return true;
	}

	/**
	 * Post-publication YouTube caption fan-out for one CURRENT promoted
	 * immutable revision. Driven by the host-owned deferred job.
	 *
	 * - Fails closed unless the revision is still the current promoted one;
	 *   a superseded/stale revision performs zero provider mutations and
	 *   changes or deletes no binding.
	 * - Retries the unchanged staged revision as-is: existing saga rows and
	 *   saved provider IDs are reused, never restaged or renamed. A legacy
	 *   partially activated candidate (e.g. 9/14 public after a failed
	 *   compensation) resumes from its saved IDs.
	 * - NEW deferred candidates are inserted directly public
	 *   (is_draft=false), saving the visibility update. EXISTING
	 *   draft/prepared/partially activated candidates are resumed by saved
	 *   ID without reupload; only still-draft tracks pay for activation.
	 * - Bindings commit only when every upsert is activated, fenced on the
	 *   current revision; predecessor cleanup runs after the binding commit
	 *   via the retained finalize path. Manual/untracked captions are never
	 *   touched.
	 * - Emits no publishing events and touches no Zoom/calendar state.
	 * - Quota/rate-limit failures preserve the saga candidate and surface
	 *   structured retry data (provider, reason, quota_kind, retryable,
	 *   retry_at, retry_at_source); auth failures distinguish permanent
	 *   (auth_kind=permanent) from stale credentials (auth_kind=stale).
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param mixed $lease_guard Raw optional host lease proof, checked before provider mutations.
	 *        A callable receives ($course_id, $revision_id) and must return
	 *        true while the lease is valid (false or WP_Error aborts before
	 *        the next provider mutation). An array shaped
	 *        ['valid' => bool] is honored literally. Null skips the check;
	 *        revision fencing still applies. Any other opaque value fails
	 *        closed: provider work must not proceed on a guard this service
	 *        cannot interpret.
	 * @return array{lms_course_id:int,lms_revision_id:int,synchronized:int,already_active:int,finalized:int}|WP_Error
	 */
	public function synchronize_published_captions( $lms_course_id, $lms_revision_id, $lease_guard = null ) {
		$outside = $this->require_no_caller_transaction();
		if ( is_wp_error( $outside ) ) {
			return $outside;
		}
		$stage = $this->assert_current_promoted_revision( (int) $lms_course_id, (int) $lms_revision_id );
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		$contract = $this->get_staged_caption_requirements( (int) $lms_course_id, (int) $lms_revision_id );
		if ( is_wp_error( $contract ) ) {
			return $contract;
		}

		$summary  = array(
			'lms_course_id'   => (int) $lms_course_id,
			'lms_revision_id' => (int) $lms_revision_id,
			'synchronized'    => 0,
			'already_active'  => 0,
			'finalized'       => 0,
		);
		$failures = array();
		$pending  = array();
		$removals = array();
		foreach ( (array) $contract['requirements'] as $requirement ) {
			if ( 'remove' === ( $requirement['operation_type'] ?? 'upsert' ) ) {
				if ( empty( $requirement['complete'] ) ) {
					$removals[] = $requirement;
				}
				continue;
			}
			if ( ! empty( $requirement['activated'] ) ) {
				++$summary['already_active'];
				continue; }
			$pending[] = $requirement;
		}

		// Removal intents are database-only: persist the immutable saga intent
		// now so the fenced binding commit below can retire them. No provider
		// call happens here; predecessor deletion stays in finalize.
		foreach ( $removals as $requirement ) {
			$fresh = $this->assert_current_promoted_revision( (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $fresh ) ) {
				$failures[] = $this->deferred_failure( '', $fresh );
				break; }
			$saga = $this->prepare_caption_saga( (int) $lms_course_id, (int) $lms_revision_id, $requirement );
			if ( is_wp_error( $saga ) ) {
				$failures[] = $this->caption_failure( $requirement, $this->normalize_caption_provider_error( $saga ) );
				break; }
		}

		$youtube     = null;
		$track_cache = array();
		foreach ( $pending as $requirement ) {
			$fresh = $this->assert_current_promoted_revision( (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $fresh ) ) {
				$failures[] = $this->deferred_failure( '', $fresh );
				break; }
			$lease = $this->check_deferred_lease( $lease_guard, (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $lease ) ) {
				$failures[] = $this->deferred_failure( (string) ( $requirement['requirement_key'] ?? '' ), $lease );
				break; }
			$saga = $this->prepare_caption_saga( (int) $lms_course_id, (int) $lms_revision_id, $requirement );
			if ( is_wp_error( $saga ) ) {
				$failures[] = $this->caption_failure( $requirement, $this->normalize_caption_provider_error( $saga ) );
				continue; }
			$requirement['candidate_name']       = (string) ( $saga['candidate_name'] ?? $requirement['candidate_name'] );
			$requirement['candidate_generation'] = max( 1, (int) ( $saga['candidate_generation'] ?? $requirement['candidate_generation'] ?? 1 ) );
			$ready                               = $this->assert_deferred_requirement_ready( $requirement, (int) $lms_course_id, (int) $lms_revision_id, null, $fresh );
			if ( is_wp_error( $ready ) ) {
				$this->update_caption_saga( (int) $saga['id'], array( 'last_error' => $ready->get_error_message() ) );
				$failures[] = $this->caption_failure( $requirement, $ready );
				continue;
			}
			if ( null === $youtube ) {
				$youtube = $this->youtube_api();
				if ( ! $youtube || ! method_exists( $youtube, 'is_authorized' ) || ! $youtube->is_authorized() ) {
					$failures[] = $this->caption_failure( $requirement, $this->youtube_auth_error( $youtube ) );
					break;
				}
			}
			$result = $this->prepare_published_caption_candidate( $youtube, $requirement, $saga, $track_cache, $lease_guard, (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $result ) ) {
				$failures[] = $this->caption_failure( $requirement, $result );
				continue; }
			++$summary['synchronized'];
		}

		if ( ! $failures ) {
			$fresh = $this->assert_current_promoted_revision( (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $fresh ) ) {
				$failures[] = $this->deferred_failure( '', $fresh );
			}
		}
		if ( ! $failures ) {
			$lease = $this->check_deferred_lease( $lease_guard, (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $lease ) ) {
				$failures[] = $this->deferred_failure( '', $lease );
			}
		}
		$committed = null;
		if ( ! $failures ) {
			// Short fenced transaction (no provider calls inside): the
			// locked commit re-locks the promoted row, reproves currency,
			// then lands pointers atomically. Caller-owned stage/promote
			// paths never open transactions; only this standalone sync
			// commit owns its short one.
			$committed = $this->commit_published_caption_bindings_locked( (int) $lms_course_id, (int) $lms_revision_id, $contract );
			if ( is_wp_error( $committed ) ) {
				$failures[] = $this->deferred_failure( '', $this->normalize_caption_provider_error( $committed ) );
			}
		}
		if ( ! $failures ) {
			// Pass the lease guard through: with three arguments finalize
			// fences each predecessor delete behind current-revision plus
			// lease proof. Quota-limited deletes surface structured retry
			// data instead of losing it.
			$finalized = $this->finalize_staged_captions( (int) $lms_course_id, (int) $lms_revision_id, $lease_guard );
			if ( is_wp_error( $finalized ) ) {
				$data                 = $finalized->get_error_data();
				$final_summary        = is_array( $data ) && isset( $data['summary'] ) && is_array( $data['summary'] ) ? $data['summary'] : array();
				$summary['finalized'] = (int) ( $final_summary['finalized'] ?? 0 );
				foreach ( (array) ( is_array( $data ) && isset( $data['failures'] ) ? $data['failures'] : array() ) as $failure ) {
					$failures[] = is_array( $failure ) ? $failure + array( 'data' => array() ) : array(
						'requirement_key' => '',
						'code'            => $finalized->get_error_code(),
						'message'         => $finalized->get_error_message(),
						'data'            => array(),
					);
				}
				if ( ! $failures ) {
					$failures[] = $this->deferred_failure( '', $finalized );
				}
			} else {
				$summary['finalized'] = (int) $finalized['finalized'] + (int) $finalized['already_finalized'];
			}
		}
		if ( $failures ) {
			return new WP_Error(
				'library_projection_published_caption_sync_pending',
				'One or more published captions could not be synchronized yet.',
				array(
					'status'          => 502,
					'lms_course_id'   => (int) $lms_course_id,
					'lms_revision_id' => (int) $lms_revision_id,
					'summary'         => $summary,
					'failures'        => $failures,
				)
			);
		}
		return $summary;
	}

	/**
	 * Publish the caption requirements for one immutable staged revision.
	 *
	 * This provider worker persists a saga intent before upload, then uploads a
	 * deterministic draft candidate. On retry it adopts only an exact matching
	 * video/language/name. It never changes or deletes an active binding.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return true|WP_Error
	 */
	public function publish_staged_captions( $lms_course_id, $lms_revision_id ) {
		$transaction_guard = $this->require_no_caller_transaction();
		if ( is_wp_error( $transaction_guard ) ) {
			return $transaction_guard;
		}
		$contract = $this->get_staged_caption_requirements( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $contract ) ) {
			return $contract;
		}
		if ( ! empty( $contract['complete'] ) ) {
			return true;
		}

		$youtube  = null;
		$failures = array();
		// Reuse provider lists within one publish pass, refreshing after writes.
		// Without this cache a
		// 2-video x 2-language revision would issue 4 identical list calls;
		// YouTube caption list/insert inherit the Google client default
		// timeout, so fanning out without dedup multiplies timeout exposure.
		$track_cache = array();
		foreach ( $contract['requirements'] as $requirement ) {
			if ( ! empty( $requirement['complete'] ) ) {
				continue;
			}
			$saga = $this->prepare_caption_saga( (int) $lms_course_id, (int) $lms_revision_id, $requirement );
			if ( is_wp_error( $saga ) ) {
				$failures[] = $this->caption_failure( $requirement, $saga );
				continue;
			}
			$requirement['candidate_name']       = (string) ( $saga['candidate_name'] ?? $requirement['candidate_name'] );
			$requirement['candidate_generation'] = max( 1, (int) ( $saga['candidate_generation'] ?? $requirement['candidate_generation'] ?? 1 ) );
			if ( 'remove' === ( $requirement['operation_type'] ?? 'upsert' ) ) {
				continue;
			}
			if ( null === $youtube ) {
				$youtube = $this->youtube_api();
				if ( ! $youtube || ! method_exists( $youtube, 'is_authorized' ) || ! $youtube->is_authorized() ) {
					$failures[] = $this->caption_failure( $requirement, new WP_Error( 'library_projection_youtube_unavailable', 'YouTube must be authorized before staged captions can be published.', array( 'status' => 503 ) ) );
					continue;
				}
			}
			$result = $this->prepare_provider_caption_candidate( $youtube, $requirement, $saga, $track_cache );
			if ( is_wp_error( $result ) ) {
				$failures[] = $this->caption_failure( $requirement, $result );
			}
		}

		$validated = $this->validate_staged_captions( $lms_course_id, $lms_revision_id );
		if ( ! $failures && true === $validated ) {
			return true;
		}
		if ( is_wp_error( $validated ) ) {
			$failures[] = array(
				'requirement_key' => '',
				'code'            => $validated->get_error_code(),
				'message'         => $validated->get_error_message(),
			);
		}
		return new WP_Error(
			'library_projection_caption_publication_pending',
			'One or more staged YouTube captions could not be published.',
			array(
				'status'          => 502,
				'lms_course_id'   => (int) $lms_course_id,
				'lms_revision_id' => (int) $lms_revision_id,
				'failures'        => $failures,
			)
		);
	}

	/**
	 * Make prepared candidates public. Provider calls happen without a caller
	 * transaction; active DB pointers still do not change here.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return array{lms_course_id:int,lms_revision_id:int,activated:int,already_active:int}|true|WP_Error
	 */
	public function activate_staged_captions( $lms_course_id, $lms_revision_id ) {
		global $wpdb;
		$outside = $this->require_no_caller_transaction();
		if ( is_wp_error( $outside ) ) {
			return $outside;
		}
		$contract = $this->get_staged_caption_requirements( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $contract ) ) {
			return $contract;
		}
		if ( empty( $contract['complete'] ) ) {
			return $this->validate_staged_captions( $lms_course_id, $lms_revision_id );
		}
		$summary = array(
			'lms_course_id'   => (int) $lms_course_id,
			'lms_revision_id' => (int) $lms_revision_id,
			'activated'       => 0,
			'already_active'  => 0,
		);
		$pending = array_values(
			array_filter(
				$contract['requirements'],
				function ( $requirement ) {
					return empty( $requirement['activated'] );
				}
			)
		);
		if ( ! $pending ) {
			$summary['already_active'] = count( $contract['requirements'] );
			return $summary;
		}
		$youtube = $this->youtube_api();
		if ( ! $youtube || ! method_exists( $youtube, 'is_authorized' ) || ! $youtube->is_authorized() ) {
			return new WP_Error( 'library_projection_youtube_unavailable', 'YouTube must be authorized before staged captions can be activated.', array( 'status' => 503 ) );
		}
		if ( ! method_exists( $youtube, 'set_subtitle_track_draft' ) ) {
			return new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot activate staged captions.', array( 'status' => 503 ) );
		}

		$failures = array();
		foreach ( $contract['requirements'] as $requirement ) {
			if ( ! empty( $requirement['activated'] ) ) {
				++$summary['already_active'];
				continue; }
			$saga_id      = (int) ( $requirement['saga_id'] ?? 0 );
			$candidate_id = (string) ( $requirement['candidate_caption_id'] ?? '' );
			if ( ! $saga_id || ! $candidate_id ) {
				$failures[] = $this->caption_failure( $requirement, new WP_Error( 'library_projection_caption_candidate_missing', 'The staged caption candidate is missing.', array( 'status' => 409 ) ) );
				continue;
			}
			// A resumed draft can predate (or sit outside) the upload-time
			// bounds proof, so primary activation re-proves cue bounds
			// against owner duration before the draft becomes public.
			if ( 'primary' === ( $requirement['caption_delivery_policy'] ?? 'all' ) ) {
				$cleanup = false;
				$path    = $this->resolve_caption_path( $requirement, $cleanup );
				if ( is_wp_error( $path ) ) {
					$failures[] = $this->caption_failure( $requirement, $path );
					continue;
				}
				try {
					$bounds = $this->assert_primary_caption_bounds( $youtube, $requirement, $path );
				} catch ( Throwable $error ) {
					$bounds = new WP_Error( 'caption_duration_evidence_unavailable', 'Destination duration verification failed; retry caption delivery.', array( 'status' => 503 ) );
				} finally {
					if ( $cleanup && is_file( $path ) ) {
						@unlink( $path );
					}
				}
				if ( is_wp_error( $bounds ) ) {
					$this->update_caption_saga( $saga_id, array( 'last_error' => $bounds->get_error_message() ) );
					$failures[] = $this->caption_failure( $requirement, $bounds );
					continue;
				}
			}
			try {
				$result = $youtube->set_subtitle_track_draft( $candidate_id, false ); } catch ( Throwable $error ) {
				$result = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
				if ( is_wp_error( $result ) ) {
					$this->update_caption_saga( $saga_id, array( 'last_error' => $result->get_error_message() ) );
					$failures[] = $this->caption_failure( $requirement, $result );
					continue;
				}
				$saved = $this->update_caption_saga(
					$saga_id,
					array(
						'saga_status'     => 'activated',
						'provider_status' => 'serving',
						'last_error'      => null,
						'date_activated'  => current_time( 'mysql', true ),
					)
				);
			if ( is_wp_error( $saved ) ) {
				$failures[] = $this->caption_failure( $requirement, $saved );
				continue; }
			++$summary['activated'];
		}
		if ( ! $failures ) {
			return $summary;
		}
		return new WP_Error(
			'library_projection_caption_activation_failed',
			'One or more staged caption candidates could not be activated.',
			array(
				'status'   => 502,
				'summary'  => $summary,
				'failures' => $failures,
			)
		);
	}

	/**
	 * Delete only uncommitted candidate IDs recorded by this revision's saga.
	 * Captured predecessors and manual captions are never touched.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @return array{lms_course_id:int,lms_revision_id:int,compensated:int,already_compensated:int}|WP_Error
	 */
	public function compensate_staged_captions( $lms_course_id, $lms_revision_id ) {
		global $wpdb;
		$outside = $this->require_no_caller_transaction();
		if ( is_wp_error( $outside ) ) {
			return $outside;
		}
		$rows = $this->caption_sagas( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$summary    = array(
			'lms_course_id'       => (int) $lms_course_id,
			'lms_revision_id'     => (int) $lms_revision_id,
			'compensated'         => 0,
			'already_compensated' => 0,
		);
		$candidates = array_filter(
			$rows,
			function ( $row ) {
				return 'upsert' === ( $row['operation_type'] ?? 'upsert' )
				&& ! empty( $row['candidate_caption_id'] )
				&& ! in_array( $row['saga_status'], array( 'committed', 'finalized' ), true );
			}
		);
		if ( ! $candidates ) {
			return $summary;
		}
		$youtube = $this->youtube_api();
		if ( ! $youtube || ! method_exists( $youtube, 'is_authorized' ) || ! $youtube->is_authorized() ) {
			return new WP_Error( 'library_projection_youtube_unavailable', 'YouTube must be authorized before staged captions can be compensated.', array( 'status' => 503 ) );
		}
		if ( ! method_exists( $youtube, 'delete_subtitle_track_by_id' ) ) {
			return new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot compensate staged captions.', array( 'status' => 503 ) );
		}
		$failures = array();
		foreach ( $candidates as $row ) {
			if ( 'compensated' === $row['saga_status'] ) {
				$reset = $this->reset_compensated_caption_saga( $row );
				if ( is_wp_error( $reset ) ) {
					$failures[] = array(
						'requirement_key' => $row['requirement_key'],
						'code'            => $reset->get_error_code(),
						'message'         => $reset->get_error_message(),
					);
					continue; }
				++$summary['already_compensated'];
				continue;
			}
			$candidate_id   = (string) $row['candidate_caption_id'];
			$bindings_table = $this->table( 'youtube_caption_bindings' );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; candidate ID remains a typed placeholder.
			$active_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$bindings_table} WHERE youtube_caption_id = %s AND sync_status = 'synced'", $candidate_id ) );
			if ( null === $active_count || false === $active_count || ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_caption_active_binding_read_failed', 'Could not verify the candidate caption binding.' );
			}
			$active_count = (int) $active_count;
			if ( $active_count ) {
				$failures[] = array(
					'requirement_key' => $row['requirement_key'],
					'code'            => 'library_projection_caption_candidate_active',
					'message'         => 'Refusing to compensate a caption referenced by an active binding.',
				);
				continue;
			}
			try {
				$deleted = $youtube->delete_subtitle_track_by_id( $candidate_id ); } catch ( Throwable $error ) {
				$deleted = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
				if ( is_wp_error( $deleted ) && ! $this->provider_not_found( $deleted ) ) {
					$this->update_caption_saga( (int) $row['id'], array( 'last_error' => $deleted->get_error_message() ) );
					$failures[] = array(
						'requirement_key' => $row['requirement_key'],
						'code'            => $deleted->get_error_code(),
						'message'         => $deleted->get_error_message(),
					);
					continue;
				}
				$reset = $this->reset_compensated_caption_saga( $row );
				if ( is_wp_error( $reset ) ) {
					$failures[] = array(
						'requirement_key' => $row['requirement_key'],
						'code'            => $reset->get_error_code(),
						'message'         => $reset->get_error_message(),
					);
					continue; }
				++$summary['compensated'];
		}
		if ( ! $failures ) {
			return $summary;
		}
		return new WP_Error(
			'library_projection_caption_compensation_failed',
			'One or more staged caption candidates could not be compensated.',
			array(
				'status'   => 502,
				'summary'  => $summary,
				'failures' => $failures,
			)
		);
	}

	/**
	 * Post-commit cleanup. Delete only the predecessor IDs captured from active
	 * bindings when the saga began, and only after the candidate is active.
	 *
	 * The optional third parameter is back-compatible: legacy callers keep
	 * passing two arguments and get the exact historical cleanup semantics.
	 * The deferred sync path passes its lease guard (possibly null) as the
	 * third argument, which additionally fences every predecessor provider
	 * delete behind a current-promoted plus lease proof. Cleanup failures
	 * carry normalized provider error data so the host job can reschedule
	 * quota-limited deletes instead of losing them.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param mixed $lease_guard Raw optional host lease proof, checked before provider mutations.
	 *        selects fenced deferred deletes; omission keeps legacy behavior.
	 * @return array{lms_course_id:int,lms_revision_id:int,finalized:int,already_finalized:int}|WP_Error
	 */
	public function finalize_staged_captions( $lms_course_id, $lms_revision_id, $lease_guard = null ) {
		global $wpdb;
		$fenced_deletes = func_num_args() >= 3;
		$outside        = $this->require_no_caller_transaction();
		if ( is_wp_error( $outside ) ) {
			return $outside;
		}
		$stage = $this->projection_row( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		if ( 'promoted' !== $stage['projection_state'] ) {
			return new WP_Error( 'library_projection_caption_finalize_too_early', 'Caption predecessors may be finalized only after Library promotion commits.', array( 'status' => 409 ) );
		}
		$rows = $this->caption_sagas( $lms_course_id, $lms_revision_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$summary        = array(
			'lms_course_id'     => (int) $lms_course_id,
			'lms_revision_id'   => (int) $lms_revision_id,
			'finalized'         => 0,
			'already_finalized' => 0,
		);
		$youtube        = $this->youtube_api();
		$bindings_table = $this->table( 'youtube_caption_bindings' );
		$failures       = array();
		foreach ( $rows as $row ) {
			if ( 'finalized' === $row['saga_status'] ) {
				++$summary['already_finalized'];
				continue; }
			if ( 'committed' !== $row['saga_status'] ) {
				continue;
			}
			$operation    = $row['operation_type'] ?? 'upsert';
			$candidate_id = (string) $row['candidate_caption_id'];
			if ( 'remove' === $operation ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; predecessor binding ID is a typed placeholder.
				$removed_binding = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$bindings_table} WHERE id = %d", (int) $row['predecessor_binding_id'] ), ARRAY_A );
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_predecessor_read_failed', 'Could not verify the captured caption predecessor.' );
				}
				if ( ! $removed_binding || 'superseded' !== ( $removed_binding['sync_status'] ?? '' ) || ! empty( $removed_binding['youtube_caption_id'] ) ) {
					$failures[] = $this->finalize_failure( $row, new WP_Error( 'library_projection_caption_removal_not_committed', 'The managed caption removal is not committed locally.', array( 'status' => 409 ) ) );
					continue;
				}
			} else {
				$active = $wpdb->get_row(
					$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; both version IDs are typed placeholders.
						"SELECT * FROM {$bindings_table} WHERE youtube_video_version_id = %d AND subtitle_version_id = %d",
						(int) $row['youtube_video_version_id'],
						(int) $row['subtitle_version_id']
					),
					ARRAY_A
				);
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not verify the committed caption binding.' );
				}
				if ( ! $active || 'synced' !== ( $active['sync_status'] ?? '' ) || ! hash_equals( $candidate_id, (string) ( $active['youtube_caption_id'] ?? '' ) ) ) {
					$failures[] = $this->finalize_failure( $row, new WP_Error( 'library_projection_caption_binding_not_committed', 'The candidate is not the committed active binding.', array( 'status' => 409 ) ) );
					continue;
				}
			}
			$predecessor_id = (string) ( $row['predecessor_caption_id'] ?? '' );
			if ( $predecessor_id && $predecessor_id !== $candidate_id ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; predecessor ID remains a typed placeholder.
				$still_active = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$bindings_table} WHERE youtube_caption_id = %s AND sync_status = 'synced'", $predecessor_id ) );
				if ( null === $still_active || false === $still_active || ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_active_binding_read_failed', 'Could not verify the predecessor caption binding.' );
				}
				$still_active = (int) $still_active;
				if ( $still_active ) {
					$failures[] = $this->finalize_failure( $row, new WP_Error( 'library_projection_caption_predecessor_active', 'The captured predecessor is still referenced by an active binding.', array( 'status' => 409 ) ) );
					continue;
				}
				if ( $fenced_deletes ) {
					$fresh = $this->assert_current_promoted_revision( (int) $lms_course_id, (int) $lms_revision_id );
					if ( is_wp_error( $fresh ) ) {
						$failures[] = $this->finalize_failure( $row, $fresh );
						continue; }
					$lease = $this->check_deferred_lease( $lease_guard, (int) $lms_course_id, (int) $lms_revision_id );
					if ( is_wp_error( $lease ) ) {
						$failures[] = $this->finalize_failure( $row, $lease );
						continue; }
				}
				if ( ! $youtube || ! method_exists( $youtube, 'is_authorized' ) || ! $youtube->is_authorized() ) {
					$failures[] = $this->finalize_failure( $row, $this->youtube_auth_error( $youtube ) );
					continue;
				}
				if ( ! method_exists( $youtube, 'delete_subtitle_track_by_id' ) ) {
					$failures[] = $this->finalize_failure(
						$row,
						new WP_Error(
							'library_projection_youtube_api_incompatible',
							'The YouTube adapter cannot delete managed caption predecessors.',
							array(
								'status'    => 503,
								'provider'  => 'youtube',
								'retryable' => false,
							)
						)
					);
					continue;
				}
				try {
					$deleted = $youtube->delete_subtitle_track_by_id( $predecessor_id ); } catch ( Throwable $error ) {
					$deleted = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
					if ( is_wp_error( $deleted ) && ! $this->provider_not_found( $deleted ) ) {
						$normalized = $this->normalize_caption_provider_error( $deleted );
						$this->update_caption_saga( (int) $row['id'], array( 'last_error' => $normalized->get_error_message() ) );
						$failures[] = $this->finalize_failure( $row, $normalized );
						continue;
					}
			}
			$saved = $this->update_caption_saga(
				(int) $row['id'],
				array(
					'saga_status'    => 'finalized',
					'last_error'     => null,
					'date_finalized' => current_time( 'mysql', true ),
				)
			);
			if ( is_wp_error( $saved ) ) {
				$failures[] = $this->finalize_failure( $row, $saved );
				continue; }
			++$summary['finalized'];
		}
		if ( ! $failures ) {
			return $summary;
		}
		return new WP_Error(
			'library_projection_caption_finalization_pending',
			'One or more managed predecessor captions still require cleanup.',
			array(
				'status'   => 502,
				'summary'  => $summary,
				'failures' => $failures,
			)
		);
	}

	/**
	 * Validate the immutable LMS snapshot and every referenced local Library ID.
	 * This method is provider-free and does not write.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $payload Raw snapshot input, admitted inside this boundary.
	 * @return true|WP_Error
	 */
	public function validate_projection( $lms_course_id, $payload ) {
		$result = $this->validate_projection_snapshot( $lms_course_id, $payload, false );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Promotion must retain current referenced items in the publisher transaction.
	 * Staging retains the same current references; public validation stays lock-free.
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $payload Raw snapshot input, admitted inside this boundary.
	 * @param bool  $lock_items Whether promotion needs current item locks.
	 * @return array<int,RawRecord>|WP_Error Admitted canonical version records.
	 */
	private function validate_projection_snapshot( $lms_course_id, $payload, $lock_items ) {
		global $wpdb;
		$lms_course_id = (int) $lms_course_id;
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The LMS projection payload must decode to an object.', array( 'status' => 400 ) );
		}
		if ( (int) ( $payload['schema'] ?? 0 ) !== self::SCHEMA_VERSION ) {
			return new WP_Error( 'library_projection_schema_invalid', 'Unsupported LMS projection payload schema.', array( 'status' => 400 ) );
		}
		$course = (array) ( $payload['course'] ?? array() );
		if ( (int) ( $course['id'] ?? 0 ) !== $lms_course_id || '' === trim( (string) ( $course['title'] ?? '' ) ) ) {
			return new WP_Error( 'library_projection_course_invalid', 'The projection must contain the matching LMS course and a non-empty title.', array( 'status' => 400 ) );
		}
		if ( ! $this->valid_language( $course['source_language'] ?? '' ) || 'published' !== ( $course['status'] ?? '' ) ) {
			return new WP_Error( 'library_projection_course_not_publishable', 'The projected course must have a valid source language and published candidate status.', array( 'status' => 409 ) );
		}
		$course_mode = $this->sync_mode( $course );
		if ( 'linked' === $course_mode && (int) ( $course['library_item_id'] ?? 0 ) < 1 ) {
			return new WP_Error( 'library_projection_link_required', 'A linked LMS course must reference its canonical Library item.', array( 'status' => 400 ) );
		}

		$syllabus            = $this->rows( $payload['syllabus'] ?? array() );
		$attachments         = $this->rows( $payload['attachments'] ?? array() );
		$syllabus_ids        = array();
		$attachment_ids      = array();
		$library_item_ids    = array();
		$library_item_claims = array();
		if ( ! empty( $course['library_item_id'] ) ) {
			$library_item_id                           = (int) $course['library_item_id'];
			$library_item_ids[]                        = $library_item_id;
			$library_item_claims[ $library_item_id ][] = array(
				'mode'   => $course_mode,
				'entity' => 'course:' . $lms_course_id,
			);
		}
		$linked_syllabus_ids = array();
		foreach ( $syllabus as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id < 1 || isset( $syllabus_ids[ $id ] ) ) {
				return new WP_Error( 'library_projection_syllabus_identity_invalid', 'Syllabus identities must be positive and unique.', array( 'status' => 400 ) );
			}
			if ( '' === trim( (string) ( $row['title'] ?? '' ) ) ) {
				return new WP_Error( 'library_projection_syllabus_title_required', "Syllabus item {$id} has no title.", array( 'status' => 400 ) );
			}
			$syllabus_ids[ $id ] = true;
			$row_mode            = $this->sync_mode( $row );
			if ( ! empty( $row['library_item_id'] ) ) {
				$library_item_id                           = (int) $row['library_item_id'];
				$library_item_ids[]                        = $library_item_id;
				$library_item_claims[ $library_item_id ][] = array(
					'mode'   => $row_mode,
					'entity' => 'syllabus:' . $id,
				);
			}
			if ( 'linked' === $row_mode ) {
				$linked_syllabus_ids[ $id ] = true;
				if ( (int) ( $row['library_item_id'] ?? 0 ) < 1 ) {
					return new WP_Error( 'library_projection_link_required', "Linked syllabus item {$id} has no Library item ID.", array( 'status' => 400 ) );
				}
			}
		}
		foreach ( $syllabus as $row ) {
			$parent_id = (int) ( $row['parent_id'] ?? 0 );
			if ( $parent_id && ! isset( $syllabus_ids[ $parent_id ] ) ) {
				return new WP_Error( 'library_projection_parent_invalid', "Syllabus parent {$parent_id} is not part of the same revision.", array( 'status' => 400 ) );
			}
			if ( $parent_id === (int) $row['id'] ) {
				return new WP_Error( 'library_projection_parent_cycle', 'A syllabus item cannot parent itself.', array( 'status' => 400 ) );
			}
			if ( $parent_id && isset( $linked_syllabus_ids[ $parent_id ] ) ) {
				return new WP_Error( 'library_projection_linked_parent_invalid', 'Course-owned occurrences cannot be nested under a canonical linked Library session.', array( 'status' => 409 ) );
			}
		}
		// Refuse a longer parent cycle here rather than after media and caption work.
		$parents_by_id = array();
		foreach ( $syllabus as $row ) {
			$parents_by_id[ (int) $row['id'] ] = (int) ( $row['parent_id'] ?? 0 );
		}
		foreach ( $parents_by_id as $id => $parent_id ) {
			$seen   = array( $id => true );
			$cursor = $parent_id;
			while ( $cursor > 0 && isset( $parents_by_id[ $cursor ] ) ) {
				if ( isset( $seen[ $cursor ] ) ) {
					return new WP_Error( 'library_projection_parent_cycle', 'Syllabus parent relationships contain a cycle.', array( 'status' => 400 ) );
				}
				$seen[ $cursor ] = true;
				$cursor          = $parents_by_id[ $cursor ];
			}
		}
		foreach ( $attachments as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id < 1 || isset( $attachment_ids[ $id ] ) ) {
				return new WP_Error( 'library_projection_attachment_identity_invalid', 'Attachment identities must be positive and unique.', array( 'status' => 400 ) );
			}
			$attachment_ids[ $id ] = true;
			$parent_id             = (int) ( $row['syllabus_id'] ?? 0 );
			if ( $parent_id && ! isset( $syllabus_ids[ $parent_id ] ) ) {
				return new WP_Error( 'library_projection_attachment_parent_invalid', "Attachment {$id} references a missing syllabus item.", array( 'status' => 400 ) );
			}
			if ( $parent_id && isset( $linked_syllabus_ids[ $parent_id ] ) ) {
				return new WP_Error( 'library_projection_linked_parent_invalid', 'Course-owned materials cannot be nested under a canonical linked Library session.', array( 'status' => 409 ) );
			}
			$row_mode = $this->sync_mode( $row );
			if ( ! empty( $row['library_item_id'] ) ) {
				$library_item_id                           = (int) $row['library_item_id'];
				$library_item_ids[]                        = $library_item_id;
				$library_item_claims[ $library_item_id ][] = array(
					'mode'   => $row_mode,
					'entity' => 'attachment:' . $id,
				);
			}
			if ( 'linked' === $row_mode && (int) ( $row['library_item_id'] ?? 0 ) < 1 ) {
				return new WP_Error( 'library_projection_link_required', "Linked attachment {$id} has no Library item ID.", array( 'status' => 400 ) );
			}
		}
		foreach ( $library_item_claims as $library_item_id => $claims ) {
			if ( count( $claims ) < 2 ) {
				continue;
			}
			$has_owned_claim = (bool) array_filter(
				$claims,
				function ( $claim ) {
					return 'owned' === $claim['mode'];
				}
			);
			if ( $has_owned_claim ) {
				return new WP_Error(
					'library_projection_item_identity_collision',
					"Library item {$library_item_id} is claimed by more than one entity and at least one claim is LMS-owned.",
					array(
						'status' => 409,
						'claims' => $claims,
					)
				);
			}
		}
		$existing_items = $this->existing_ids( $this->table( 'items' ), $library_item_ids, $lock_items );
		if ( is_wp_error( $existing_items ) ) {
			return $existing_items;
		}
		foreach ( array_unique( array_filter( array_map( 'intval', $library_item_ids ) ) ) as $item_id ) {
			if ( ! isset( $existing_items[ $item_id ] ) ) {
				return new WP_Error( 'library_projection_item_missing', "Referenced Library item {$item_id} does not exist.", array( 'status' => 409 ) );
			}
		}
		if ( 'linked' === $course_mode ) {
			$root_item_id = (int) $course['library_item_id'];
			$items_table  = $this->table( 'items' );
			if ( $lock_items ) {
				$wpdb->last_error  = '';
				$wpdb->last_result = array();
				try {
					$count     = $wpdb->query( $wpdb->prepare( 'SELECT id, lms_mode, extra_data FROM %i WHERE id = %d FOR UPDATE', $items_table, $root_item_id ) );
					$root_rows = $this->projection_native_rows( $count, get_object_vars( $wpdb ), 1 );
				} catch ( Throwable $error ) {
					return $this->database_error( 'library_projection_item_read_failed', 'Could not inspect the linked Library course root.' );
				}
				$scope = $this->stage_scope_check();
				if ( is_wp_error( $scope ) ) {
					return $scope;
				}
				if ( null === $root_rows ) {
					return $this->database_error( 'library_projection_item_read_failed', 'Could not inspect the linked Library course root.' );
				}
				$root_item = $root_rows[0] ?? null;
				if ( null !== $root_item && ( ! $this->projection_canonical_integer( $root_item['id'] ?? null, 1 ) || $root_item_id !== (int) $root_item['id'] || ! $this->projection_canonical_integer( $root_item['lms_mode'] ?? null, 0 ) || ! array_key_exists( 'extra_data', $root_item ) || ( null !== $root_item['extra_data'] && ! is_string( $root_item['extra_data'] ) ) ) ) {
					return $this->database_error( 'library_projection_item_read_failed', 'Could not inspect the linked Library course root.' );
				}
			} else {
				$root_item = $wpdb->get_row( $wpdb->prepare( 'SELECT id, lms_mode, extra_data FROM %i WHERE id = %d', $items_table, $root_item_id ), ARRAY_A );
			}
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_item_read_failed', 'Could not inspect the linked Library course root.' );
			}
			if ( ! $root_item ) {
				return new WP_Error( 'library_projection_item_missing', "Referenced Library item {$root_item_id} does not exist.", array( 'status' => 409 ) );
			}
			$root_marker = is_array( $root_item ) ? json_decode( (string) ( $root_item['extra_data'] ?? '' ), true ) : null;
			$marker_mode = is_array( $root_marker ) ? sanitize_key( $root_marker['lms_sync_mode'] ?? '' ) : '';
			if ( ! empty( $root_item['lms_mode'] ) || ( $marker_mode && 'linked' !== $marker_mode ) ) {
				return new WP_Error(
					'library_projection_root_mode_transition',
					"Library item {$root_item_id} is an LMS-owned projection and cannot become a linked course root implicitly.",
					array(
						'status'          => 409,
						'library_item_id' => $root_item_id,
					)
				);
			}
		}

		$relationships_valid = $this->validate_author_relationship_maps( $payload, $syllabus_ids );
		if ( is_wp_error( $relationships_valid ) ) {
			return $relationships_valid;
		}

		foreach ( $this->rows( $payload['languages'] ?? array() ) as $language ) {
			if ( ! $this->valid_language( $language['language'] ?? $language['language_code'] ?? '' ) ) {
				return new WP_Error( 'library_projection_language_invalid', 'A projected language is not a valid BCP 47 tag.', array( 'status' => 400 ) );
			}
			if ( empty( $language['source'] ) && 'published' !== ( $language['status'] ?? $language['workflow_status'] ?? '' ) ) {
				return new WP_Error( 'library_projection_working_language', 'Only published target-language declarations may enter a Library projection.', array( 'status' => 409 ) );
			}
		}

		foreach ( $this->rows( $payload['localizations'] ?? array() ) as $localization ) {
			$type      = sanitize_key( $localization['entity_type'] ?? '' );
			$entity_id = (int) ( $localization['entity_id'] ?? 0 );
			if ( ! $this->entity_exists( $type, $entity_id, $lms_course_id, $syllabus_ids, $attachment_ids ) ) {
				return new WP_Error( 'library_projection_localization_entity_missing', 'A localization references an entity outside this course revision.', array( 'status' => 400 ) );
			}
			if ( 'published' !== ( $localization['status'] ?? $localization['workflow_status'] ?? '' ) || ! empty( $localization['is_stale'] ) ) {
				return new WP_Error( 'library_projection_localization_not_published', 'Draft, review, or stale localizations cannot enter the public Library projection.', array( 'status' => 409 ) );
			}
			if ( ! $this->valid_language( $localization['language'] ?? $localization['language_code'] ?? '' ) || '' === trim( (string) ( $localization['title'] ?? '' ) ) ) {
				return new WP_Error( 'library_projection_localization_invalid', 'Every projected localization needs a language and translated title.', array( 'status' => 400 ) );
			}
			if ( ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $localization['source_hash'] ?? '' ) ) ) {
				return new WP_Error( 'library_projection_source_hash_invalid', 'Every projected localization needs its 64-character source hash.', array( 'status' => 400 ) );
			}
		}

		$version_ids          = array();
		$version_roles        = array();
		$version_entity_types = array();
		$track_ids            = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			$track_id  = (int) ( $track['id'] ?? 0 );
			$type      = sanitize_key( $track['entity_type'] ?? '' );
			$entity_id = (int) ( $track['entity_id'] ?? 0 );
			$role      = sanitize_key( $track['role'] ?? '' );
			if ( $track_id < 1 || isset( $track_ids[ $track_id ] ) ) {
				return new WP_Error( 'library_projection_track_identity_invalid', 'Media-track identities must be positive and unique.', array( 'status' => 400 ) );
			}
			$track_ids[ $track_id ] = true;
			if ( ! $this->entity_exists( $type, $entity_id, $lms_course_id, $syllabus_ids, $attachment_ids ) ) {
				return new WP_Error( 'library_projection_track_entity_missing', "Media track {$track_id} references an entity outside this course revision.", array( 'status' => 400 ) );
			}
			if ( ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
				return new WP_Error( 'library_projection_track_role_invalid', "Media track {$track_id} has an unsupported role.", array( 'status' => 400 ) );
			}
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) || ! $this->valid_language( $track['language_code'] ?? $track['language'] ?? 'und', true ) || '' === trim( (string) ( $track['timeline_group'] ?? '' ) ) ) {
				return new WP_Error( 'library_projection_track_not_ready', "Media track {$track_id} is incomplete or not ready.", array( 'status' => 409 ) );
			}
			$sources = $this->rows( $track['sources'] ?? array() );
			if ( ! $sources ) {
				return new WP_Error( 'library_projection_track_source_required', "Ready media track {$track_id} has no source.", array( 'status' => 409 ) );
			}
			foreach ( $sources as $source ) {
				if ( 'ready' !== ( $source['readiness_status'] ?? '' ) ) {
					return new WP_Error( 'library_projection_source_not_ready', "Media track {$track_id} contains a source that is not ready.", array( 'status' => 409 ) );
				}
				$provider = sanitize_key( $source['provider'] ?? '' );
				if ( ! in_array( $provider, array( 'library', 'youtube', 'google_drive', 'local', 'local_file', 'url' ), true ) ) {
					return new WP_Error( 'library_projection_provider_invalid', "Media track {$track_id} has an unsupported provider.", array( 'status' => 400 ) );
				}
				$version_id = (int) ( $source['library_version_id'] ?? 0 );
				if ( $version_id ) {
					$version_ids[]                         = $version_id;
					$version_roles[ $version_id ][]        = $role;
					$version_entity_types[ $version_id ][] = $type;
				}
				if ( ! $version_id ) {
					return new WP_Error( 'library_projection_version_required', "Ready source on track {$track_id} must reference its corresponding Library version.", array( 'status' => 409 ) );
				}
			}
		}
		$found = array();
		if ( $version_ids ) {
			$versions_table = $this->table( 'item_versions' );
			$ids            = array_values( array_unique( array_map( 'intval', $version_ids ) ) );
			$found          = $this->rows_by_ids( $versions_table, $ids, $lock_items );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			foreach ( $ids as $id ) {
				if ( ! isset( $found[ $id ] ) ) {
					return new WP_Error( 'library_projection_version_missing', "Referenced Library version {$id} does not exist.", array( 'status' => 409 ) );
				}
				if ( 'ready' !== ( $found[ $id ]['readiness_status'] ?? 'ready' ) ) {
					return new WP_Error( 'library_projection_version_not_ready', "Referenced Library version {$id} is not ready.", array( 'status' => 409 ) );
				}
				foreach ( array_unique( $version_roles[ $id ] ?? array() ) as $required_role ) {
					$actual_role = sanitize_key( $found[ $id ]['version_role'] ?? 'main' );
					if ( in_array( $required_role, array( 'main', 'dub' ), true ) && ! in_array( $actual_role, array( 'main', 'dub' ), true ) ) {
						return new WP_Error( 'library_projection_version_role_mismatch', "Library version {$id} is not a playable video version.", array( 'status' => 409 ) );
					}
					$document_source = ! array_diff( array_unique( $version_entity_types[ $id ] ?? array() ), array( 'attachment' ) );
					if ( in_array( $required_role, array( 'main', 'dub' ), true ) && ! $document_source && 'youtube' !== ( $found[ $id ]['source_type'] ?? '' ) && empty( $found[ $id ]['playback_compatible'] ) ) {
						return new WP_Error( 'library_projection_source_not_playable', "Library version {$id} is not marked playback compatible.", array( 'status' => 409 ) );
					}
					if ( 'subtitle' === $required_role && 'subtitle' !== $actual_role ) {
						return new WP_Error( 'library_projection_version_role_mismatch', "Library version {$id} is not a subtitle version.", array( 'status' => 409 ) );
					}
					if ( in_array( $required_role, array( 'transcript', 'translated_document' ), true ) && ! in_array( $actual_role, array( 'transcript', 'translated_document' ), true ) ) {
						return new WP_Error( 'library_projection_version_role_mismatch', "Library version {$id} is not a translated document/transcript version.", array( 'status' => 409 ) );
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Withdraw one authorized LMS root inside the host-owned transaction.
	 *
	 * @param int $course_id Locked host course identity.
	 * @param int $published_revision_id Retained immutable revision.
	 * @param int $root_item_id Exact root from the locked course.
	 * @return array{root_item_id:int,content_revision:int}|WP_Error Caller-pending result.
	 */
	public function withdraw_projection( int $course_id, int $published_revision_id, int $root_item_id ): array|WP_Error {
		return Free_Library_LMS_Projection_Withdrawal::withdraw( $course_id, $published_revision_id, $root_item_id );
	}

	/**
	 * Atomically apply one staged revision to the normalized Library graph.
	 * The caller owns transaction begin/commit/rollback.
	 *
	 * When $options['defer_captions'] is true (Drive-first publication), the
	 * projection/text/media graph still commits, but only after
	 * validate_deferred_caption_delivery() proves a verified native fallback
	 * plus canonical subtitles for every required language/timeline. YouTube
	 * caption bindings are left untouched: nothing is marked active, and no
	 * provider call is made. Post-publication caption fan-out belongs to
	 * synchronize_published_captions(), which the host-owned deferred job
	 * drives. Omitting the option preserves the strict legacy
	 * pre-publication path (prepare + activate before commit).
	 *
	 * @param mixed $lms_course_id Raw LMS course identity, coerced by the projection path.
	 * @param mixed $lms_revision_id Raw LMS revision identity, coerced by the projection path.
	 * @param mixed $options Raw options; defer_captions is inspected only for arrays.
	 * @return RawRecord|WP_Error Stable Library item/version mappings.
	 */
	public function promote_projection( $lms_course_id, $lms_revision_id, $options = array() ) {
		global $wpdb;
		$transaction = $this->require_caller_transaction();
		if ( is_wp_error( $transaction ) ) {
			return $transaction;
		}
		$table = $this->table( 'lms_projection_revisions' );
		$stage = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and revision IDs are typed placeholders.
				"SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d FOR UPDATE",
				(int) $lms_course_id,
				(int) $lms_revision_id
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_stage_lock_failed', 'Could not lock the staged Library projection.' );
		}
		if ( ! $stage ) {
			return new WP_Error( 'library_projection_not_found', 'Stage the Library projection before promoting it.', array( 'status' => 404 ) );
		}
		if ( 'promoted' === $stage['projection_state'] ) {
			// A publisher retry after COMMIT must still be told to resume the
			// retryable post-commit predecessor cleanup.
			$result  = $this->decode_result_map( $stage );
			$pending = $this->caption_finalization_pending_count( (int) $lms_course_id, (int) $lms_revision_id );
			if ( is_wp_error( $pending ) ) {
				return $pending;
			}
			$result['caption_finalization_required'] = $pending;
			return $result;
		}
		if ( 'staged' !== $stage['projection_state'] ) {
			return new WP_Error( 'library_projection_not_promotable', 'Only a staged Library projection can be promoted.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( (string) $stage['checksum'], hash( 'sha256', (string) $stage['payload'] ) ) ) {
			return new WP_Error( 'library_projection_checksum_mismatch', 'The staged Library projection checksum no longer matches its payload.', array( 'status' => 409 ) );
		}

		$payload = json_decode( (string) $stage['payload'], true );

		$admitted_versions = $this->validate_projection_snapshot( (int) $lms_course_id, $payload, true );
		if ( is_wp_error( $admitted_versions ) ) {
			return $admitted_versions;
		}
		$contract = $this->build_staged_caption_requirements( (int) $lms_course_id, (int) $lms_revision_id, $stage, $admitted_versions );
		if ( is_wp_error( $contract ) ) {
			return $contract;
		}
		$defer_captions = is_array( $options ) && ! empty( $options['defer_captions'] );
		if ( $defer_captions ) {
			// Drive-first publication proves delivery without provider I/O.
			$delivery = $this->validate_deferred_caption_payload( (int) $lms_course_id, (int) $lms_revision_id, $payload, $admitted_versions );
			if ( is_wp_error( $delivery ) ) {
				return $delivery;
			}
		} else {
			$captions = $this->check_caption_contract_complete( $contract );
			if ( is_wp_error( $captions ) ) {
				return $captions;
			}
			$activation = $this->check_caption_contract_activated( $contract );
			if ( is_wp_error( $activation ) ) {
				return $activation;
			}
		}
		$active = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and stage IDs are typed placeholders.
				"SELECT * FROM {$table} WHERE lms_course_id = %d AND projection_state = 'promoted' AND id <> %d ORDER BY lms_revision_id DESC LIMIT 1 FOR UPDATE",
				(int) $lms_course_id,
				(int) $stage['id']
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_active_read_failed', 'Could not inspect the active Library projection.' );
		}
		$active_revision_id = (int) ( $active['lms_revision_id'] ?? 0 );
		if ( $active_revision_id !== (int) $stage['expected_active_revision_id'] ) {
			return new WP_Error(
				'library_projection_stale_revision',
				'The staged projection no longer follows the active Library revision.',
				array(
					'status'             => 409,
					'active_revision_id' => $active_revision_id,
				)
			);
		}

		try {
			$course = (array) $payload['course'];
			if ( 'linked' === $this->sync_mode( $course ) ) {
				$result = array(
					'root_item_id'         => (int) $course['library_item_id'],
					'projection_mode'      => 'linked_validate',
					'entities'             => array(
						'course'     => array( (string) (int) $lms_course_id => (int) $course['library_item_id'] ),
						'syllabus'   => array(),
						'attachment' => array(),
					),
					'media_track_versions' => array(),
				);
			} else {
				$result = $this->apply_owned_graph( (int) $lms_course_id, (int) $lms_revision_id, $payload, $admitted_versions );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
			if ( $defer_captions ) {
				// Leave every YouTube binding pointer exactly as it was: a
				// deferred promotion must never mark a pending caption active.
				$result['captions_deferred']             = true;
				$result['caption_finalization_required'] = 0;
			} else {
				$caption_commit = $this->commit_staged_caption_bindings( (int) $lms_course_id, (int) $lms_revision_id );
				if ( is_wp_error( $caption_commit ) ) {
					return $caption_commit;
				}
				$result['caption_finalization_required'] = (int) $caption_commit['finalization_required'];
				$result['captions_deferred']             = false;
			}
			$encoded_result = wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $encoded_result ) ) {
				return new WP_Error( 'library_projection_result_failed', 'Could not encode the Library projection result.', array( 'status' => 500 ) );
			}
			if ( $active ) {
				$superseded = $wpdb->update(
					$table,
					array(
						'projection_state' => 'superseded',
						'date_modified'    => current_time( 'mysql', true ),
					),
					array(
						'id'               => (int) $active['id'],
						'projection_state' => 'promoted',
					)
				);
				if ( false === $superseded || 0 === $superseded ) {
					return $this->database_error( 'library_projection_supersede_failed', 'Could not supersede the prior Library projection.' );
				}
			}
			$promoted = $wpdb->update(
				$table,
				array(
					'root_item_id'     => (int) $result['root_item_id'],
					'projection_state' => 'promoted',
					'result_map'       => $encoded_result,
					'error_code'       => '',
					'error_message'    => null,
					'date_promoted'    => current_time( 'mysql', true ),
					'date_modified'    => current_time( 'mysql', true ),
				),
				array(
					'id'               => (int) $stage['id'],
					'projection_state' => 'staged',
				)
			);
			if ( false === $promoted || 0 === $promoted ) {
				return $this->database_error( 'library_projection_promote_failed', 'Could not mark the Library projection as promoted.' );
			}
			return $result;
		} catch ( Throwable $error ) {
			return new WP_Error( 'library_projection_apply_failed', 'The Library projection could not be applied.', array( 'status' => 500 ) );
		}
	}

	/**
	 * Apply the graph using retained canonical version facts.
	 *
	 * @param int                    $course_id Course identity.
	 * @param int                    $revision_id Revision identity.
	 * @param array<array-key,mixed> $payload Immutable candidate.
	 * @param array<int,RawRecord>   $admitted_versions Retained canonical versions.
	 * @return array{root_item_id:int,projection_mode:string,entities:array<string,array<array-key,int>>,media_track_versions:array<array-key,list<int>>}|WP_Error
	 */
	private function apply_owned_graph( $course_id, $revision_id, array $payload, array $admitted_versions ) {
		global $wpdb;
		$course      = (array) $payload['course'];
		$syllabus    = $this->rows( $payload['syllabus'] ?? array() );
		$attachments = $this->rows( $payload['attachments'] ?? array() );
		$current     = $this->projection_items( $course_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$used_item_ids    = array();
		$linked_relations = array();
		$entities         = array(
			'course'     => array(),
			'syllabus'   => array(),
			'attachment' => array(),
		);

		$root_id = $this->resolve_owned_item_id( $course_id, 'course', $course_id, (int) ( $course['library_item_id'] ?? 0 ), $current );
		if ( is_wp_error( $root_id ) ) {
			return $root_id;
		}
		$root_id = $this->upsert_owned_item( $root_id, 0, 0, $this->course_library_type_slug( $course ), $course_id, $course_id, $revision_id, $course, $course, 'course' );
		if ( is_wp_error( $root_id ) ) {
			return $root_id;
		}
		$used_item_ids[ $root_id ]                 = true;
		$entities['course'][ (string) $course_id ] = $root_id;

		$pending = array();
		foreach ( $syllabus as $row ) {
			$pending[ (int) $row['id'] ] = $row;
		}
		$guard = count( $pending ) + 1;
		while ( $pending && $guard-- > 0 ) {
			$progress = false;
			foreach ( $pending as $entity_id => $row ) {
				$lms_parent_id = (int) ( $row['parent_id'] ?? 0 );
				if ( $lms_parent_id && ! isset( $entities['syllabus'][ (string) $lms_parent_id ] ) ) {
					continue;
				}
				$parent_item_id = $lms_parent_id ? $entities['syllabus'][ (string) $lms_parent_id ] : $root_id;
				if ( 'linked' === $this->sync_mode( $row ) ) {
					$item_id            = (int) $row['library_item_id'];
					$linked_relations[] = array(
						'parent_item_id' => $parent_item_id,
						'child_item_id'  => $item_id,
						'menu_order'     => (int) ( $row['sort_order'] ?? 0 ),
					);
				} else {
					$item_id = $this->resolve_owned_item_id( $course_id, 'syllabus', $entity_id, (int) ( $row['library_item_id'] ?? 0 ), $current );
					if ( is_wp_error( $item_id ) ) {
						return $item_id;
					}
					$type_slug = $lms_parent_id ? 'occurrence' : 'session';
					$item_id   = $this->upsert_owned_item( $item_id, $parent_item_id, (int) ( $row['sort_order'] ?? 0 ), $type_slug, $course_id, $entity_id, $revision_id, $row, $course );
					if ( is_wp_error( $item_id ) ) {
						return $item_id;
					}
					$used_item_ids[ $item_id ] = true;
				}
				$entities['syllabus'][ (string) $entity_id ] = $item_id;
				unset( $pending[ $entity_id ] );
				$progress = true;
			}
			if ( ! $progress ) {
				return new WP_Error( 'library_projection_parent_cycle', 'The syllabus hierarchy contains a cycle.', array( 'status' => 400 ) );
			}
		}

		foreach ( $attachments as $row ) {
			$entity_id      = (int) $row['id'];
			$lms_parent_id  = (int) ( $row['syllabus_id'] ?? 0 );
			$parent_item_id = $lms_parent_id ? (int) $entities['syllabus'][ (string) $lms_parent_id ] : $root_id;
			if ( 'linked' === $this->sync_mode( $row ) ) {
				$item_id            = (int) $row['library_item_id'];
				$linked_relations[] = array(
					'parent_item_id' => $parent_item_id,
					'child_item_id'  => $item_id,
					'menu_order'     => (int) ( $row['sort_order'] ?? 0 ),
				);
			} else {
				$item_id = $this->resolve_owned_item_id( $course_id, 'attachment', $entity_id, (int) ( $row['library_item_id'] ?? 0 ), $current );
				if ( is_wp_error( $item_id ) ) {
					return $item_id;
				}
				$item_id = $this->upsert_owned_item( $item_id, $parent_item_id, (int) ( $row['sort_order'] ?? 0 ), 'handout', $course_id, $entity_id, $revision_id, $row, $course );
				if ( is_wp_error( $item_id ) ) {
					return $item_id;
				}
				$used_item_ids[ $item_id ] = true;
			}
			$entities['attachment'][ (string) $entity_id ] = $item_id;
		}

		$relation_parent_ids = array_merge(
			array_keys( $current['ids'] + $used_item_ids ),
			array_map(
				function ( $row ) {
					return (int) $row['parent_item_id'];
				},
				$linked_relations
			)
		);
		$relations           = $this->replace_linked_relations( $relation_parent_ids, $linked_relations );
		if ( is_wp_error( $relations ) ) {
			return $relations;
		}
		$archived = $this->archive_removed_owned_items( $course_id, $revision_id, $current, $used_item_ids, $root_id );
		if ( is_wp_error( $archived ) ) {
			return $archived;
		}
		$relationships = $this->apply_author_relationships( $payload, $entities, $used_item_ids );
		if ( is_wp_error( $relationships ) ) {
			return $relationships;
		}
		$localized = $this->apply_localizations( $course_id, $revision_id, $payload, $entities, $used_item_ids );
		if ( is_wp_error( $localized ) ) {
			return $localized;
		}
		$versions = $this->apply_media_tracks( $course_id, $revision_id, $payload, $entities, $used_item_ids, $admitted_versions, array_keys( $current['ids'] + $used_item_ids ) );
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}

		return array(
			'root_item_id'         => $root_id,
			'projection_mode'      => 'owned',
			'entities'             => $entities,
			'media_track_versions' => $versions,
		);
	}

	/**
	 * Create or update the owned item for one resolved projection entity.
	 *
	 * @param int                    $item_id Item id.
	 * @param int                    $parent_item_id Parent item id.
	 * @param int                    $menu_order Menu order.
	 * @param string                 $type_slug Type slug.
	 * @param int                    $course_id Course identity.
	 * @param int                    $entity_id Entity id.
	 * @param int                    $revision_id Revision identity.
	 * @param array<array-key,mixed> $source Source.
	 * @param array<array-key,mixed> $course Course.
	 * @param string                 $entity_type Entity type.
	 * @return int|WP_Error
	 */
	private function upsert_owned_item( $item_id, $parent_item_id, $menu_order, $type_slug, $course_id, $entity_id, $revision_id, array $source, array $course, $entity_type = '' ) {
		global $wpdb;
		$items    = $this->table( 'items' );
		$existing = $item_id ? $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Items table is the fixed canonical identifier; the item ID is a typed placeholder.
				"SELECT * FROM {$items} WHERE id = %d FOR UPDATE",
				(int) $item_id
			),
			ARRAY_A
		) : null;
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_item_read_failed', 'Could not lock the Library item for projection.' );
		}
		if ( $item_id && ! $existing ) {
			return new WP_Error( 'library_projection_item_missing', "Library item {$item_id} disappeared during promotion.", array( 'status' => 409 ) );
		}
		$entity_type = $entity_type ? $entity_type : ( 'handout' === $type_slug ? 'attachment' : 'syllabus' );
		if ( $existing ) {
			$identity = $this->admit_owned_item_identity( $existing, $course_id, $entity_type, $entity_id, 'course' === $entity_type );
			if ( is_wp_error( $identity ) ) {
				return $identity;
			}
			$retire_youtube_alias = false;
			$retirement           = new Free_Library_YouTube_Alias_Retirement();
			if ( ! array_key_exists( 'youtube_id', $existing ) ) {
				$column_absent = $retirement->verify_column_absent( (int) $item_id, true );
				if ( is_wp_error( $column_absent ) ) {
					return $column_absent;
				}
			} elseif ( null !== $existing['youtube_id'] && ! is_string( $existing['youtube_id'] ) ) {
				return new WP_Error( 'library_youtube_retirement_unavailable', __( "The item's legacy YouTube identity could not be verified.", 'free-library' ), array( 'status' => 500 ) );
			} elseif ( null !== $existing['youtube_id'] ) {
				$alias = $retirement->inspect( (int) $item_id, true );
				if ( is_wp_error( $alias ) ) {
					return $alias;
				}
				if ( $alias !== $existing['youtube_id'] ) {
					return new WP_Error( 'library_youtube_retirement_unavailable', __( "The item's legacy YouTube identity could not be verified.", 'free-library' ), array( 'status' => 500 ) );
				}
				$retire_youtube_alias = true;
			}
		}
		$extra = $existing ? json_decode( (string) ( $existing['extra_data'] ?? '' ), true ) : array();
		if ( ! is_array( $extra ) ) {
			$extra = array();
		}
		$extra['lms_course_id']       = (int) $course_id;
		$extra['lms_entity_type']     = $entity_type;
		$extra['lms_entity_id']       = (int) $entity_id;
		$extra['lms_source_id']       = (int) $entity_id;
		$extra['lms_sync_mode']       = 'owned';
		$extra['lms_revision_id']     = (int) $revision_id;
		$extra                        = $this->with_course_edit_url( $extra, $course, (int) $course_id );
		unset( $extra['lms_projection_detached_revision'] );
		$title           = 'attachment' === $entity_type ? ( $source['custom_title'] ?? $source['title'] ?? 'Resource' ) : ( $source['title'] ?? '' );
		$description     = (string) ( $source['description'] ?? '' );
		$source_language = $this->language( $source['source_language'] ?? $course['source_language'] ?? 'en', 'en' );
		$start           = $source['start_date'] ?? null;
		$access_mode     = sanitize_key( $course['access_mode'] ?? ( ! empty( $course['requires_enrollment'] ) ? 'enrollment' : 'members' ) );
		$access_level    = 'public' === $access_mode
			? 'public'
			: ( 'enrollment' === $access_mode && ! empty( $course['public_preview'] ) ? 'public_view_private_access' : 'members_only' );
		$data            = array(
			'parent_id'        => (int) $parent_item_id,
			'language_code'    => $source_language,
			'title'            => sanitize_text_field( $title ),
			'description'      => wp_kses_post( $description ),
			'date_display'     => $start ? (string) $start : ( $existing['date_display'] ?? null ),
			'date_start'       => $start ? (string) $start : ( $existing['date_start'] ?? null ),
			'author_id'        => $existing ? (int) $existing['author_id'] : max( 0, (int) ( $course['instructor_id'] ?? 0 ) ),
			'status'           => 'publish',
			'is_unlisted'      => 'course' === $entity_type ? ( empty( $course['show_in_library'] ) ? 1 : 0 ) : 1,
			'access_level'     => $access_level,
			// LMS access policy is authoritative for projections. Keep the
			// Library visibility gate open so a stale legacy `private` value
			// cannot reject an enrolled viewer before that policy runs.
			'visibility'       => 'public',
			'post_to_activity' => 0,
			'menu_order'       => (int) $menu_order,
			'lms_mode'         => 1,
			'extra_data'       => wp_json_encode( $extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'date_modified'    => current_time( 'mysql', true ),
		);
		if ( $existing ) {
			if ( $retire_youtube_alias ) {
				$data['youtube_id'] = null;
			}
			$data['content_revision'] = max( 1, (int) ( $existing['content_revision'] ?? 1 ) + 1 );
			if ( false === $wpdb->update( $items, $data, array( 'id' => (int) $item_id ) ) ) {
				return $this->database_error( 'library_projection_item_update_failed', "Could not update Library item {$item_id}." );
			}
		} else {
			$slug = $this->unique_slug( $title );
			if ( is_wp_error( $slug ) ) {
				return $slug;
			}
			$data['slug']             = $slug;
			$data['content_revision'] = 1;
			$data['date_created']     = current_time( 'mysql', true );
			if ( false === $wpdb->insert( $items, $data ) ) {
				return $this->database_error( 'library_projection_item_create_failed', 'Could not create a Library projection item.' );
			}
			$item_id = (int) $wpdb->insert_id;
			if ( $item_id < 1 ) {
				return $this->database_error( 'library_projection_item_create_failed', 'Could not identify the created Library projection item.' );
			}
		}
		// The item's stored English hash is what a review queue filters on, so
		// every projection write keeps it with the text it just stored.
		$stored_hash = ( new Free_Library_Localization_Service() )->write_item_source_hash(
			array(
				'id'            => (int) $item_id,
				'language_code' => (string) $data['language_code'],
				'title'         => (string) $data['title'],
				'description'   => (string) $data['description'],
			)
		);
		if ( is_wp_error( $stored_hash ) ) {
			return $this->database_error( 'library_projection_item_hash_failed', "Could not store the English hash of Library item {$item_id}." );
		}
		$retired = ( new Free_Library_YouTube_Alias_Retirement() )->verify_retired( (int) $item_id );
		if ( is_wp_error( $retired ) ) {
			return $retired;
		}
		$type = $this->set_item_type( $item_id, $type_slug );
		return is_wp_error( $type ) ? $type : (int) $item_id;
	}

	/**
	 * Merge the optional LMS editor link into one projected item's extra data.
	 *
	 * The URL comes from the projection payload, then the site filter, then
	 * the LMS adapter (which owns the integration route). With no supplied
	 * URL an already stored link is retained unchanged; a new projection
	 * stores none. Only the canonical key is written.
	 *
	 * @param array<array-key,mixed> $extra Existing extra data.
	 * @param array<array-key,mixed> $course Course snapshot.
	 * @param int                   $course_id Course identity.
	 * @return array<array-key,mixed>
	 */
	private function with_course_edit_url( array $extra, array $course, $course_id ) {
		$edit_url = trim( (string) ( $course['edit_url'] ?? '' ) );
		if ( '' === $edit_url ) {
			$filtered = apply_filters( 'free_library_lms_course_edit_url', '', $course, (int) $course_id );
			$edit_url = is_string( $filtered ) ? trim( $filtered ) : '';
		}
		if ( '' === $edit_url && class_exists( 'Free_Library_LMS_Adapter' ) ) {
			$course_slug = trim( (string) ( $course['slug'] ?? '' ) );
			// A slugless course keeps its editor link through the id route segment.
			$edit_url = Free_Library_LMS_Adapter::course_edit_url( (int) $course_id, '' !== $course_slug ? $course_slug : (string) (int) $course_id );
		}
		$edit_url = '' !== $edit_url ? esc_url_raw( $edit_url, array( 'http', 'https' ) ) : '';
		if ( '' !== $edit_url ) {
			$extra['lms_edit_url'] = $edit_url;
			unset( $extra['lms_course_edit_url'], $extra['source_edit_url'] );
		}
		return $extra;
	}

	/**
	 * Resolve the Library type for a raw course record.
	 *
	 * @param array<array-key,mixed> $course Course.
	 * @return string
	 */
	private function course_library_type_slug( array $course ) {
		$type = sanitize_key( $course['type'] ?? '' );
		if ( 'event' === $type ) {
			return 'event-recording';
		}
		if ( 'webinar' === $type ) {
			return 'webinar';
		}
		return 'course';
	}

	/**
	 * Replace the canonical item type relation.
	 *
	 * @param int    $item_id Item id.
	 * @param string $type_slug Type slug.
	 * @return true|WP_Error
	 */
	private function set_item_type( $item_id, $type_slug ) {
		global $wpdb;
		$terms     = $this->table( 'terms' );
		$relations = $this->table( 'term_relationships' );
		$term_id   = $wpdb->get_var(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Terms table is the fixed canonical identifier; the type slug is a prepared value.
				"SELECT term_id FROM {$terms} WHERE taxonomy = 'type' AND slug = %s",
				$type_slug
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_type_read_failed', 'Could not read the Library item type.' );
		}
		$term_id = (int) $term_id;
		if ( ! $term_id && 'course' !== $type_slug ) {
			$term_id = $wpdb->get_var(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Terms table is the fixed canonical identifier; the fallback type slug is a prepared value.
					"SELECT term_id FROM {$terms} WHERE taxonomy = 'type' AND slug = %s",
					'course'
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_type_read_failed', 'Could not read the fallback Library item type.' );
			}
			$term_id = (int) $term_id;
		}
		if ( ! $term_id ) {
			return new WP_Error( 'library_projection_type_missing', "Library type {$type_slug} is not installed.", array( 'status' => 503 ) );
		}
		$type_ids = $wpdb->get_col(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Terms table is the fixed canonical identifier; the taxonomy is a prepared value.
				"SELECT term_id FROM {$terms} WHERE taxonomy = %s",
				'type'
			)
		);
		if ( ! is_array( $type_ids ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_type_read_failed', 'Could not read the existing Library item types.' );
		}
		$type_ids = array_values( array_unique( array_filter( array_map( 'intval', $type_ids ) ) ) );
		if ( $type_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $type_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholder list is generated from the normalized integer IDs immediately above.
			$sql = $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Relations table is a fixed canonical mapping; item and normalized term IDs use typed placeholders.
				"DELETE FROM {$relations} WHERE item_id = %d AND term_id IN ({$placeholders})",
				(int) $item_id,
				...$type_ids
			);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql was prepared with the fixed relation table and normalized typed IDs above.
			if ( false === $wpdb->query( $sql ) ) {
				return $this->database_error( 'library_projection_type_clear_failed', 'Could not clear the prior Library item type.' );
			}
		}
		if ( false === $wpdb->query(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Relations table is the fixed canonical mapping; item and term IDs are typed placeholders.
				"INSERT IGNORE INTO {$relations} (item_id, term_id) VALUES (%d, %d)",
				(int) $item_id,
				$term_id
			)
		) ) {
			return $this->database_error( 'library_projection_type_save_failed', 'Could not assign the Library item type.' );
		}
		return true;
	}

	/**
	 * Replace the selected parents' linked projection relations.
	 *
	 * @param array<array-key,int>                                             $parent_ids Parent ids.
	 * @param list<array{parent_item_id:int,child_item_id:int,menu_order:int}> $desired Desired.
	 * @return true|WP_Error
	 */
	private function replace_linked_relations( array $parent_ids, array $desired ) {
		global $wpdb;
		$relations  = $this->table( 'item_relations' );
		$parent_ids = array_values( array_unique( array_filter( array_map( 'intval', $parent_ids ) ) ) );
		if ( $parent_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $parent_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholder list is generated from the normalized integer IDs immediately above.
			$sql = $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Relations table is a fixed canonical mapping; relation type and normalized parent IDs are prepared.
				"DELETE FROM {$relations} WHERE relation_type = %s AND parent_item_id IN ({$placeholders})",
				self::LINK_RELATION_TYPE,
				...$parent_ids
			);
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql was prepared with the fixed relation table and normalized typed IDs above.
			if ( false === $wpdb->query( $sql ) ) {
				return $this->database_error( 'library_projection_link_clear_failed', 'Could not clear prior linked-resource relations.' );
			}
		}
		foreach ( $desired as $relation ) {
			if ( false === $wpdb->insert(
				$relations,
				array(
					'parent_item_id' => (int) $relation['parent_item_id'],
					'child_item_id'  => (int) $relation['child_item_id'],
					'relation_type'  => self::LINK_RELATION_TYPE,
					'menu_order'     => (int) $relation['menu_order'],
				)
			) ) {
				return $this->database_error( 'library_projection_link_save_failed', 'Could not attach a linked Library resource.' );
			}
		}
		return true;
	}

	/**
	 * Detach current owned items absent from the candidate graph.
	 *
	 * @param int                                                                         $course_id Course identity.
	 * @param int                                                                         $revision_id Revision identity.
	 * @param array{keys:array<string,int>,ids:array<int,true>,rows:array<int,RawRecord>} $current Current.
	 * @param array<int,true>                                                             $used_item_ids Used item ids.
	 * @param int                                                                         $root_id Root id.
	 * @return true|WP_Error
	 */
	private function archive_removed_owned_items( $course_id, $revision_id, array $current, array $used_item_ids, $root_id ) {
		global $wpdb;
		$items = $this->table( 'items' );
		foreach ( $current['rows'] as $item_id => $row ) {
			if ( (int) $item_id === (int) $root_id || isset( $used_item_ids[ (int) $item_id ] ) ) {
				continue;
			}
			$marker   = $row['_lms_marker'];
			if ( isset( $marker['lms_projection_detached_revision'] ) && 0 === (int) ( $row['parent_id'] ?? 0 ) && 'draft' === ( $row['status'] ?? '' ) ) {
				// Already detached by an earlier promotion; keep its original
				// detachment revision instead of re-locking and rewriting it.
				continue;
			}
			$identity = $this->admit_owned_item_identity( $row, $course_id, $marker['lms_entity_type'] ?? '', $marker['lms_entity_id'] ?? 0 );
			if ( is_wp_error( $identity ) ) {
				return $identity;
			}
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reprove current ownership under the caller's transaction; cached evidence cannot protect retirement.
				$locked = $wpdb->get_row( $wpdb->prepare( 'SELECT id, parent_id, lms_mode, extra_data FROM %i WHERE id = %d FOR UPDATE', $items, (int) $item_id ), ARRAY_A );
			} catch ( Throwable $error ) {
				return $this->database_error( 'library_projection_item_read_failed', 'Could not lock the removed Library projection item.' );
			}
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_item_read_failed', 'Could not lock the removed Library projection item.' );
			}
			if ( ! $locked ) {
				return new WP_Error( 'library_projection_item_missing', "Library item {$item_id} disappeared during promotion.", array( 'status' => 409 ) );
			}
			$identity = $this->admit_owned_item_identity( $locked, $course_id, $marker['lms_entity_type'], $marker['lms_entity_id'] );
			if ( is_wp_error( $identity ) ) {
				return $identity;
			}
			foreach ( array( 'id', 'parent_id', 'lms_mode' ) as $field ) {
				if ( ! $this->projection_canonical_integer( $row[ $field ] ?? null, 'id' === $field ? 1 : 0 ) || ! $this->projection_canonical_integer( $locked[ $field ] ?? null, 'id' === $field ? 1 : 0 ) || (int) $row[ $field ] !== (int) $locked[ $field ] || ( 'id' === $field && (int) $item_id !== (int) $locked[ $field ] ) ) {
					return new WP_Error( 'library_projection_item_ownership_conflict', 'The removed Library projection identity changed during promotion.', array( 'status' => 409 ) );
				}
			}
			if ( ! array_key_exists( 'extra_data', $row ) || ! array_key_exists( 'extra_data', $locked ) || $row['extra_data'] !== $locked['extra_data'] ) {
				return new WP_Error( 'library_projection_item_ownership_conflict', 'The removed Library projection identity changed during promotion.', array( 'status' => 409 ) );
			}
			$alias = ( new Free_Library_YouTube_Alias_Retirement() )->inspect( (int) $item_id, true );
			if ( is_wp_error( $alias ) ) {
				return $alias;
			}
			$extra                                     = $row['_lms_marker'];
			$extra['lms_projection_detached_revision'] = (int) $revision_id;

			$data = array(
				'parent_id'     => 0,
				'status'        => 'draft',
				'is_unlisted'   => 1,
				'menu_order'    => 0,
				'extra_data'    => wp_json_encode( $extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'date_modified' => current_time( 'mysql', true ),
			);
			if ( null !== $alias ) {
				$data['youtube_id'] = null;
			}
			$updated = $wpdb->update( $items, $data, array( 'id' => (int) $item_id ) );
			if ( false === $updated ) {
				return $this->database_error( 'library_projection_archive_failed', "Could not detach removed LMS-owned Library item {$item_id}." );
			}
			$retired = ( new Free_Library_YouTube_Alias_Retirement() )->verify_retired( (int) $item_id );
			if ( is_wp_error( $retired ) ) {
				return $retired;
			}
		}
		return true;
	}

	/**
	 * Apply the candidate localizations to owned projection items.
	 *
	 * @param int                                $course_id Course identity.
	 * @param int                                $revision_id Revision identity.
	 * @param array<array-key,mixed>             $payload Decoded snapshot with raw cells.
	 * @param array<string,array<array-key,int>> $entities Entities.
	 * @param array<int,true>                    $owned_item_ids Owned item ids.
	 * @return true|WP_Error
	 */
	private function apply_localizations( $course_id, $revision_id, array $payload, array $entities, array $owned_item_ids ) {
		global $wpdb;
		$table         = $this->table( 'item_localizations' );
		$localizations = new Free_Library_Localization_Service();
		$desired       = array();
		foreach ( $this->rows( $payload['localizations'] ?? array() ) as $row ) {
			$type      = sanitize_key( $row['entity_type'] ?? '' );
			$entity_id = (int) ( $row['entity_id'] ?? 0 );
			$item_id   = (int) ( $entities[ $type ][ (string) $entity_id ] ?? 0 );
			if ( ! $item_id || ! isset( $owned_item_ids[ $item_id ] ) ) {
				continue; // Linked resources remain Library-owned.
			}
			$language                = $this->language( $row['language'] ?? $row['language_code'] ?? 'und', 'und' );
			$external_id             = "lms:{$course_id}:{$type}:{$entity_id}:{$language}";
			$desired[ $external_id ] = true;
			$existing                = $wpdb->get_row(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Localization table is the fixed canonical identifier; item ID and language are prepared values.
					"SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s",
					(int) $item_id,
					$language
				),
				ARRAY_A
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_localization_read_failed', 'Could not read the existing Library localization.' );
			}
			if ( $existing && 'library' === ( $existing['managed_by'] ?? 'library' ) ) {
				return new WP_Error( 'library_projection_localization_conflict', "Library item {$item_id} already has a standalone localization for {$language}.", array( 'status' => 409 ) );
			}
			$now   = current_time( 'mysql', true );
			$data  = array(
				'item_id'               => $item_id,
				'language_code'         => $language,
				'title'                 => sanitize_text_field( $row['title'] ),
				'description'           => wp_kses_post( $row['description'] ?? '' ),
				'workflow_status'       => 'published',
				'source_hash'           => strtolower( (string) $row['source_hash'] ),
				'is_stale'              => 0,
				'provenance'            => sanitize_key( $row['provenance'] ?? 'manual' ),
				'managed_by'            => 'lms',
				'external_source_id'    => $external_id,
				'content_revision'      => max( 1, (int) ( $existing['content_revision'] ?? 0 ) + 1 ),
				'translator_id'         => (int) ( $row['translator_user_id'] ?? 0 ),
				'reviewer_id'           => (int) ( $row['reviewer_user_id'] ?? 0 ),
				'published_title'       => sanitize_text_field( $row['title'] ),
				'published_description' => wp_kses_post( $row['description'] ?? '' ),
				'published_source_hash' => strtolower( (string) $row['source_hash'] ),
				'published_revision'    => max( 1, (int) ( $row['revision'] ?? $revision_id ) ),
				'published_at'          => $now,
				'handed_in'             => null,
				'returned'              => null,
				'date_modified'         => $now,
			);
			$saved = $existing ? $wpdb->update( $table, $data, array( 'id' => (int) $existing['id'] ) ) : $wpdb->insert( $table, $data + array( 'date_created' => $now ) );
			if ( false === $saved ) {
				return $this->database_error( 'library_projection_localization_save_failed', 'Could not save an LMS-managed Library localization.' );
			}
			$saved_id = $existing ? (int) $existing['id'] : (int) $wpdb->insert_id;
			if ( $saved_id < 1 ) {
				return $this->database_error( 'library_projection_localization_save_failed', 'Could not identify the saved LMS-managed Library localization.' );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Localization table is the fixed canonical identifier; the row id is a prepared value.
			$row_after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $saved_id ), ARRAY_A );
			if ( ! is_array( $row_after ) || ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_localization_read_failed', 'Could not read the saved LMS-managed Library localization.' );
			}
			$recorded = $localizations->record_projected_publication( $row_after );
			if ( is_wp_error( $recorded ) ) {
				return $this->database_error( 'library_projection_localization_record_failed', 'Could not record the LMS-managed localization version.' );
			}
		}
		$owned_ids = array_values( array_unique( array_filter( array_map( 'intval', array_keys( $owned_item_ids ) ) ) ) );
		if ( $owned_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $owned_ids ), '%d' ) );
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Localization table is fixed; the placeholder list is generated from normalized integer IDs immediately above.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, external_source_id, published_version_id FROM {$table} WHERE managed_by = 'lms' AND item_id IN ({$placeholders})",
					...$owned_ids
				),
				ARRAY_A
			);
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_localization_read_failed', 'Could not read existing LMS localizations.' );
			}
			foreach ( $rows as $row ) {
				if ( 0 !== strpos( (string) $row['external_source_id'], "lms:{$course_id}:" ) || isset( $desired[ $row['external_source_id'] ] ) ) {
					continue;
				}
				$retired = $localizations->retire_projected_publication( $row );
				if ( is_wp_error( $retired ) ) {
					return $this->database_error( 'library_projection_localization_remove_failed', 'Could not close the removed LMS localization version.' );
				}
				if ( false === $wpdb->delete( $table, array( 'id' => (int) $row['id'] ) ) ) {
					return $this->database_error( 'library_projection_localization_remove_failed', 'Could not remove an obsolete LMS localization projection.' );
				}
			}
		}
		return true;
	}

	/**
	 * Validate the optional contributor maps and referenced author identities.
	 *
	 * @param array<array-key,mixed> $payload Decoded snapshot with raw cells.
	 * @param array<int,true>        $syllabus_ids Syllabus ids.
	 * @return true|WP_Error
	 */
	private function validate_author_relationship_maps( array $payload, array $syllabus_ids ) {
		$has_course   = array_key_exists( 'course_relationships', $payload );
		$has_syllabus = array_key_exists( 'syllabus_relationships', $payload );
		if ( ! $has_course && ! $has_syllabus ) {
			return true;
		}

		$targets = array();
		if ( $has_course ) {
			if ( ! is_array( $payload['course_relationships'] ) ) {
				return new WP_Error( 'library_projection_course_relationships_invalid', 'Course relationships must be an object containing contributor and organiser lists.', array( 'status' => 400 ) );
			}
			$course = $payload['course_relationships'];
			foreach ( array( 'organisers', 'contributors' ) as $group ) {
				if ( isset( $course[ $group ] ) && ! is_array( $course[ $group ] ) ) {
					return new WP_Error( 'library_projection_course_relationships_invalid', "Course relationship group {$group} must be a list.", array( 'status' => 400 ) );
				}
			}
			$targets['course'] = array_merge( $this->rows( $course['organisers'] ?? array() ), $this->rows( $course['contributors'] ?? array() ) );
		}
		if ( $has_syllabus ) {
			if ( ! is_array( $payload['syllabus_relationships'] ) ) {
				return new WP_Error( 'library_projection_syllabus_relationships_invalid', 'Syllabus relationships must be keyed by syllabus identity.', array( 'status' => 400 ) );
			}
			foreach ( $payload['syllabus_relationships'] as $syllabus_id => $rows ) {
				$syllabus_id = (int) $syllabus_id;
				if ( $syllabus_id < 1 || ! isset( $syllabus_ids[ $syllabus_id ] ) ) {
					return new WP_Error( 'library_projection_relationship_entity_missing', "Contributor relationships reference syllabus item {$syllabus_id}, which is outside this revision.", array( 'status' => 400 ) );
				}
				if ( ! is_array( $rows ) ) {
					return new WP_Error( 'library_projection_syllabus_relationships_invalid', "Contributor relationships for syllabus item {$syllabus_id} must be a list.", array( 'status' => 400 ) );
				}
				$targets[ 'syllabus:' . $syllabus_id ] = $this->rows( $rows );
			}
		}

		$author_ids = array();
		foreach ( $targets as $target => $rows ) {
			$seen = array();
			foreach ( $rows as $index => $row ) {
				$author_id = (int) ( $row['library_author_id'] ?? $row['author_id'] ?? 0 );
				$raw_role  = trim( (string) ( $row['role'] ?? $row['author_role'] ?? '' ) );
				$role      = sanitize_key( $raw_role );
				if ( $author_id < 1 ) {
					return new WP_Error( 'library_projection_author_identity_required', "Contributor {$index} on {$target} has no canonical Library author ID.", array( 'status' => 400 ) );
				}
				if ( ! $role || strlen( $role ) > 20 || strtolower( $raw_role ) !== $role ) {
					return new WP_Error( 'library_projection_author_role_invalid', "Contributor {$author_id} on {$target} has an invalid role.", array( 'status' => 400 ) );
				}
				if ( isset( $row['sort_order'] ) && ( ! is_numeric( $row['sort_order'] ) || (int) $row['sort_order'] < 0 ) ) {
					return new WP_Error( 'library_projection_author_order_invalid', "Contributor {$author_id} on {$target} has an invalid sort order.", array( 'status' => 400 ) );
				}
				if ( strlen( (string) ( $row['display_name'] ?? '' ) ) > 255 ) {
					return new WP_Error( 'library_projection_author_display_name_invalid', "Contributor {$author_id} on {$target} has an overlong display name.", array( 'status' => 400 ) );
				}
				$identity = $author_id . ':' . $role;
				if ( isset( $seen[ $identity ] ) ) {
					return new WP_Error( 'library_projection_author_relationship_duplicate', "Contributor {$author_id} with role {$role} appears twice on {$target}.", array( 'status' => 409 ) );
				}
				$seen[ $identity ] = true;
				$author_ids[]      = $author_id;
			}
		}

		$author_ids = array_values( array_unique( $author_ids ) );
		$existing   = $this->existing_ids( $this->table( 'authors' ), $author_ids );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		foreach ( $author_ids as $author_id ) {
			if ( ! isset( $existing[ $author_id ] ) ) {
				return new WP_Error( 'library_projection_author_missing', "Referenced Library author {$author_id} does not exist.", array( 'status' => 409 ) );
			}
		}
		return true;
	}

	/**
	 * Apply canonical contributor relationships to owned projection items.
	 *
	 * @param array<array-key,mixed>             $payload Decoded snapshot with raw cells.
	 * @param array<string,array<array-key,int>> $entities Entities.
	 * @param array<int,true>                    $owned_item_ids Owned item ids.
	 * @return true|WP_Error
	 */
	private function apply_author_relationships( array $payload, array $entities, array $owned_item_ids ) {
		global $wpdb;
		$has_course   = array_key_exists( 'course_relationships', $payload );
		$has_syllabus = array_key_exists( 'syllabus_relationships', $payload );
		if ( ! $has_course && ! $has_syllabus ) {
			return true;
		}

		$course_relationships = is_array( $payload['course_relationships'] ?? null ) ? $payload['course_relationships'] : array();
		$inherited            = array_merge( $this->rows( $course_relationships['organisers'] ?? array() ), $this->rows( $course_relationships['contributors'] ?? array() ) );
		$assignments          = array();
		foreach ( (array) ( $entities['course'] ?? array() ) as $item_id ) {
			$item_id = (int) $item_id;
			if ( isset( $owned_item_ids[ $item_id ] ) ) {
				$assignments[ $item_id ] = $inherited;
			}
		}
		$syllabus_relationships = is_array( $payload['syllabus_relationships'] ?? null ) ? $payload['syllabus_relationships'] : array();
		foreach ( (array) ( $entities['syllabus'] ?? array() ) as $entity_id => $item_id ) {
			$item_id = (int) $item_id;
			if ( ! isset( $owned_item_ids[ $item_id ] ) ) {
				continue; // Never mutate a linked Library item.
			}
			$explicit = isset( $syllabus_relationships[ (string) $entity_id ] ) ? $this->rows( $syllabus_relationships[ (string) $entity_id ] ) : array();
			if ( ! $explicit && isset( $syllabus_relationships[ (int) $entity_id ] ) ) {
				$explicit = $this->rows( $syllabus_relationships[ (int) $entity_id ] );
			}
			$assignments[ $item_id ] = $explicit ? $explicit : $inherited;
		}

		$relations = $this->table( 'item_author_relationships' );
		$authors   = $this->table( 'authors' );
		$items     = $this->table( 'items' );
		foreach ( $assignments as $item_id => $rows ) {
			if ( false === $wpdb->delete( $relations, array( 'item_id' => (int) $item_id ) ) ) {
				return $this->database_error( 'library_projection_author_relationship_clear_failed', "Could not clear contributor relationships for Library item {$item_id}." );
			}
			foreach ( $rows as $row ) {
				$inserted = $wpdb->insert(
					$relations,
					array(
						'item_id'      => (int) $item_id,
						'author_id'    => (int) ( $row['library_author_id'] ?? $row['author_id'] ),
						'author_role'  => sanitize_key( $row['role'] ?? $row['author_role'] ),
						'display_name' => '' !== trim( (string) ( $row['display_name'] ?? '' ) ) ? sanitize_text_field( $row['display_name'] ) : null,
						'sort_order'   => max( 0, (int) ( $row['sort_order'] ?? 0 ) ),
					)
				);
				if ( false === $inserted ) {
					return $this->database_error( 'library_projection_author_relationship_save_failed', "Could not save a contributor relationship for Library item {$item_id}." );
				}
			}
			$author_rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT a.name, r.display_name FROM %i a INNER JOIN %i r ON r.author_id = a.id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC',
					$authors,
					$relations,
					(int) $item_id
				)
			);
			if ( ! is_array( $author_rows ) || ! array_is_list( $author_rows ) || ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_author_read_failed', 'Could not read contributors for the Library item.' );
			}
			$author_names = array();
			foreach ( $author_rows as $row ) {
				if ( ! is_object( $row ) || ! property_exists( $row, 'name' ) || ! property_exists( $row, 'display_name' )
					|| ( null !== $row->name && ! is_string( $row->name ) ) || ( null !== $row->display_name && ! is_string( $row->display_name ) ) ) {
					return $this->database_error( 'library_projection_author_read_failed', 'Could not read contributors for the Library item.' );
				}
				$display_name = trim( (string) $row->display_name );
				$name         = sanitize_text_field( '' !== $display_name ? $display_name : (string) $row->name );
				if ( '' !== $name ) {
					$author_names[] = $name;
				}
			}
			if ( false === $wpdb->update( $items, array( 'item_author' => implode( ', ', $author_names ) ), array( 'id' => (int) $item_id ) ) ) {
				return $this->database_error( 'library_projection_author_compatibility_save_failed', "Could not refresh contributors for Library item {$item_id}." );
			}
		}
		return true;
	}

	/**
	 * Copy admitted canonical media into owned projection versions.
	 *
	 * @param int                                $course_id Course identity.
	 * @param int                                $revision_id Revision identity.
	 * @param array<array-key,mixed>             $payload Immutable candidate.
	 * @param array<string,array<array-key,int>> $entities Resolved graph entities.
	 * @param array<int,true>                    $owned_item_ids Owned target identities.
	 * @param array<int,RawRecord>               $upstream Retained canonical versions.
	 * @param list<int>                          $version_scope_ids Item identities whose projected versions may need retirement (current items, used or detached).
	 * @return array<array-key,list<int>>|WP_Error
	 */
	private function apply_media_tracks( $course_id, $revision_id, array $payload, array $entities, array $owned_item_ids, array $upstream, array $version_scope_ids ) {
		global $wpdb;
		$table               = $this->table( 'item_versions' );
		$desired_version_ids = array();
		$track_map           = array();
		$existing            = $this->projection_versions( $course_id, $version_scope_ids );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}

		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			$type      = sanitize_key( $track['entity_type'] ?? '' );
			$entity_id = (int) ( $track['entity_id'] ?? 0 );
			$item_id   = (int) ( $entities[ $type ][ (string) $entity_id ] ?? 0 );
			if ( ! $item_id || ! isset( $owned_item_ids[ $item_id ] ) ) {
				continue;
			}
			$track_id                        = (int) $track['id'];
			$track_map[ (string) $track_id ] = array();
			foreach ( $this->rows( $track['sources'] ?? array() ) as $index => $source ) {
				$source_id   = (int) ( $source['id'] ?? 0 );
				$key         = $track_id . ':' . ( $source_id > 0 ? 'id-' . $source_id : 'index-' . (int) $index );
				$version_id  = (int) ( $existing[ $key ]['id'] ?? 0 );
				$upstream_id = (int) ( $source['library_version_id'] ?? 0 );
				if ( ! $upstream_id || ! isset( $upstream[ $upstream_id ] ) ) {
					return new WP_Error( 'library_projection_version_missing', "Referenced Library version {$upstream_id} does not exist.", array( 'status' => 409 ) );
				}

				$base = $upstream[ $upstream_id ];

				$provider     = sanitize_key( $source['provider'] ?? 'library' );
				$source_type  = $base['source_type'] ?? $this->provider_source_type( $provider );
				$source_value = $base['source_value'] ?? $this->source_reference( $source, $provider );
				$metadata     = is_string( $base['source_metadata'] ?? null ) ? json_decode( $base['source_metadata'], true ) : array();
				if ( ! is_array( $metadata ) ) {
					$metadata = array();
				}
				$metadata['lms_projection']  = true;
				$metadata['lms_course_id']   = (int) $course_id;
				$metadata['lms_revision_id'] = (int) $revision_id;
				$metadata['lms_track_id']    = $track_id;
				$metadata['lms_source_key']  = $key;
				$role                        = sanitize_key( $track['role'] );
				// Source-hash on a projected version is the actual admitted file
				// identity. A track's source_hash can instead describe its
				// translation/review basis and must not overwrite file identity.
				$projected_hash              = (string) ( $base['source_hash'] ?? '' );
				if ( 'subtitle' === $role ) {
					$projected_hash = $this->subtitle_content_hash( $source, $base );
					if ( is_wp_error( $projected_hash ) ) {
						return $projected_hash;
					}
					$metadata['lms_translation_source_hash'] = (string) ( $track['source_hash'] ?? '' );
				}
				$data = array(
					'item_id'             => $item_id,
					'author_id'           => (int) ( $base['author_id'] ?? 0 ),
					'file_type'           => (string) ( $base['file_type'] ?? $this->role_file_type( $role ) ),
					'source_type'         => $source_type,
					'source_value'        => $source_value,
					'is_encrypted'        => (int) ( $base['is_encrypted'] ?? 0 ),
					'original_filename'   => (string) ( $base['original_filename'] ?? $source['original_filename'] ?? '' ),
					'language_code'       => $this->language( $track['language_code'] ?? $track['language'] ?? 'und', 'und' ),
					'variant_label'       => sanitize_text_field( $track['label'] ?? '' ),
					'version_role'        => $role,
					'is_primary'          => ! empty( $track['is_default'] ) && ( ! array_key_exists( 'is_default', $source ) || ! empty( $source['is_default'] ) ) ? 1 : 0,
					'timeline_group'      => sanitize_key( $track['timeline_group'] ),
					'source_version_id'   => $upstream_id,
					'source_metadata'     => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'readiness_status'    => 'ready',
					'playback_compatible' => 'youtube' === $source_type ? 1 : (int) ( $source['playback_compatible'] ?? $base['playback_compatible'] ?? 0 ),
					'provider_managed'    => 0,
					'source_hash'         => $projected_hash,
				);
				if ( $version_id ) {
					if ( false === $wpdb->update( $table, $data, array( 'id' => $version_id ) ) ) {
						return $this->database_error( 'library_projection_version_update_failed', "Could not update projected Library version {$version_id}." );
					}
				} else {
					$data['date_created'] = current_time( 'mysql', true );
					if ( false === $wpdb->insert( $table, $data ) ) {
						return $this->database_error( 'library_projection_version_create_failed', 'Could not create a projected Library version.' );
					}
					$version_id = (int) $wpdb->insert_id;
					if ( $version_id < 1 ) {
						return $this->database_error( 'library_projection_version_create_failed', 'Could not identify the created projected Library version.' );
					}
				}
				$desired_version_ids[ $version_id ] = true;
				$track_map[ (string) $track_id ][]  = $version_id;
			}
		}
		// LMS-owned link attachments are canonical Library URL versions, not
		// missing file uploads. Keep each URL's identity immutable across
		// publications; a changed destination creates a new version and retires
		// its predecessor. Linked Library items are never modified here.
		$main_track_attachments = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'attachment' === sanitize_key( $track['entity_type'] ?? '' ) && 'main' === sanitize_key( $track['role'] ?? '' ) ) {
				$main_track_attachments[ (int) ( $track['entity_id'] ?? 0 ) ] = true;
			}
		}
		foreach ( $this->rows( $payload['attachments'] ?? array() ) as $attachment ) {
			$attachment_id = (int) ( $attachment['id'] ?? 0 );
			$item_id       = (int) ( $entities['attachment'][ (string) $attachment_id ] ?? 0 );
			if ( $attachment_id < 1 || $item_id < 1 || ! isset( $owned_item_ids[ $item_id ] ) || 'owned' !== $this->sync_mode( $attachment ) || isset( $main_track_attachments[ $attachment_id ] ) || 'link' !== sanitize_key( $attachment['context'] ?? '' ) ) {
				continue;
			}
			$url = $this->attachment_external_url( $attachment );
			if ( '' === $url ) {
				continue;
			}
			$url_hash  = hash( 'sha256', 'url:' . $url );
			$key       = 'attachment-link:' . $attachment_id . ':' . $url_hash;
			$version_id = (int) ( $existing[ $key ]['id'] ?? 0 );
			$metadata = array(
				'lms_projection'  => true,
				'lms_course_id'   => (int) $course_id,
				'lms_revision_id' => (int) $revision_id,
				'lms_source_key'  => $key,
				'lms_attachment_id' => $attachment_id,
			);
			$data = array(
				'item_id'             => $item_id,
				'author_id'           => 0,
				'file_type'           => 'url',
				'source_type'         => 'url',
				'source_value'        => $url,
				'is_encrypted'        => 0,
				'original_filename'   => '',
				'language_code'       => $this->language( $payload['course']['source_language'] ?? 'en', 'en' ),
				'variant_label'       => '',
				'version_role'        => 'main',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => $url_hash,
			);
			if ( $version_id > 0 ) {
				if ( false === $wpdb->update( $table, $data, array( 'id' => $version_id ) ) ) {
					return $this->database_error( 'library_projection_version_update_failed', 'Could not refresh the projected external link.' );
				}
			} else {
				$data['date_created'] = current_time( 'mysql', true );
				if ( false === $wpdb->insert( $table, $data ) ) {
					return $this->database_error( 'library_projection_version_create_failed', 'Could not project the external link.' );
				}
				$version_id = (int) $wpdb->insert_id;
				if ( $version_id < 1 ) {
					return $this->database_error( 'library_projection_version_create_failed', 'Could not identify the projected external link.' );
				}
			}
			$desired_version_ids[ $version_id ] = true;
		}

		foreach ( $existing as $row ) {
			$id = (int) $row['id'];
			if ( isset( $desired_version_ids[ $id ] ) ) {
				continue;
			}
			if ( false === $wpdb->update(
				$table,
				array(
					'readiness_status' => 'draft',
					'is_primary'       => 0,
				),
				array( 'id' => $id )
			) ) {
				return $this->database_error( 'library_projection_version_retire_failed', "Could not retire projected Library version {$id}." );
			}
		}
		return $track_map;
	}

	/**
	 * Validate a literal LMS external-link destination, without resolving it
	 * on the server or accepting generated download URLs as source metadata.
	 * URLs become canonical version entries only for explicitly marked links.
	 *
	 * @param array<string,mixed> $attachment LMS attachment snapshot row.
	 * @return string Validated URL, or empty string for an invalid/absent link.
	 */
	private function attachment_external_url( array $attachment ) {
		$url = trim( (string) ( $attachment['url'] ?? '' ) );
		if ( '' === $url || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return '';
		}
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		$routes = array( (string) ( $parts['path'] ?? '' ) );
		if ( isset( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
			if ( is_string( $query['rest_route'] ?? null ) ) $routes[] = $query['rest_route'];
		}
		foreach ( $routes as $route ) {
			if ( preg_match( '~/(?:wp-json/)?(?:iarf-lms/v1/courses/[^/]+/attachments/[^/]+/download|free-library/v1/downloads/)~i', $route ) ) return '';
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Collect current owned projection items and constructed lookup maps.
	 *
	 * @param int $course_id Course identity.
	 * @return array{keys:array<string,int>,ids:array<int,true>,rows:array<int,RawRecord>}|WP_Error
	 */
	private function projection_items( $course_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress items table is the fixed canonical runtime mapping; this query has no external values.
			"SELECT id, parent_id, status, lms_mode, extra_data FROM {$wpdb->prefix}free_library_items WHERE lms_mode = 1 AND extra_data IS NOT NULL",
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_item_read_failed', 'Could not read existing LMS-owned Library items.' );
		}
		$result = array(
			'keys' => array(),
			'ids'  => array(),
			'rows' => array(),
		);
		foreach ( $rows as $row ) {
			$classification = Free_Library_LMS_Projection_Classifier::classify( $row );
			if ( 'owned' !== $classification['kind'] || (int) $course_id !== $classification['course_id'] ) {
				continue;
			}
			$marker    = json_decode( (string) $row['extra_data'], true );
			$type      = $marker['lms_entity_type'] ?? '';
			$entity_id = $marker['lms_entity_id'] ?? 0;
			if ( ! $this->projection_canonical_integer( $row['id'] ?? null, 1 ) || is_wp_error( $this->admit_owned_item_identity( $row, $course_id, $type, $entity_id ) ) ) {
				continue;
			}
			$key = $type . ':' . (int) $entity_id;
			if ( isset( $result['keys'][ $key ] ) ) {
				return new WP_Error( 'library_projection_item_ownership_conflict', 'Multiple Library items claim the same LMS projection identity.', array( 'status' => 409 ) );
			}
			$id                     = (int) $row['id'];
			$row['_lms_marker']     = $marker;
			$result['keys'][ $key ] = $id;
			$result['ids'][ $id ]   = true;
			$result['rows'][ $id ]  = $row;
		}
		return $result;
	}

	/**
	 * Resolve and admit the canonical item identity for one projection entity.
	 *
	 * @param int                                                                         $course_id Course identity.
	 * @param string                                                                      $type Type.
	 * @param int                                                                         $entity_id Entity id.
	 * @param int                                                                         $explicit_id Explicit id.
	 * @param array{keys:array<string,int>,ids:array<int,true>,rows:array<int,RawRecord>} $current Current.
	 * @return int|WP_Error
	 */
	private function resolve_owned_item_id( $course_id, $type, $entity_id, $explicit_id, array $current ) {
		global $wpdb;
		$candidate = (int) $explicit_id;
		$candidate = $candidate ? $candidate : (int) ( $current['keys'][ $type . ':' . (int) $entity_id ] ?? 0 );
		if ( ! $candidate ) {
			return 0;
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress items table is the fixed canonical runtime mapping; the candidate ID is a typed placeholder.
				"SELECT id, lms_mode, extra_data FROM {$wpdb->prefix}free_library_items WHERE id = %d",
				$candidate
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_item_read_failed', 'Could not inspect the referenced Library item.' );
		}
		if ( ! $row ) {
			return new WP_Error( 'library_projection_item_missing', "Referenced Library item {$candidate} does not exist.", array( 'status' => 409 ) );
		}
		$identity = $this->admit_owned_item_identity( $row, $course_id, $type, $entity_id, (int) $explicit_id > 0 && 'course' === $type );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		return $candidate;
	}

	/**
	 * Admit the exact current owner and requested projection tuple.
	 *
	 * Only an explicit course root may omit optional entity identity fields.
	 *
	 * @param array<array-key,mixed> $row Current Library row.
	 * @param int                    $course_id Expected LMS course identity.
	 * @param mixed                  $type Expected canonical entity type.
	 * @param mixed                  $entity_id Expected canonical entity identity.
	 * @param bool                   $partial_root Whether an explicit course pointer admits absent optional fields.
	 * @return true|WP_Error Exact ownership admission or finite conflict.
	 */
	private function admit_owned_item_identity( array $row, $course_id, $type, $entity_id, $partial_root = false ) {
		$classification = Free_Library_LMS_Projection_Classifier::classify( $row );
		$item_id        = (int) ( $row['id'] ?? 0 );
		if ( $classification['course_id'] > 0 && (int) $course_id !== $classification['course_id'] ) {
			return new WP_Error( 'library_projection_item_owned_elsewhere', "Library item {$item_id} belongs to another LMS course.", array( 'status' => 409 ) );
		}
		if ( 'linked' === $classification['kind'] ) {
			return new WP_Error( 'library_projection_link_ownership_conflict', "Linked Library item {$item_id} cannot be converted to LMS-owned implicitly.", array( 'status' => 409 ) );
		}
		$marker = json_decode( (string) ( $row['extra_data'] ?? '' ), true );
		if ( 'owned' !== $classification['kind'] || (int) $course_id !== $classification['course_id'] || ! $this->projection_canonical_integer( $marker['lms_course_id'] ?? null, 1 ) || ! in_array( $type, array( 'course', 'syllabus', 'attachment' ), true ) || ! $this->projection_canonical_integer( $entity_id, 1 ) || ( 'course' === $type && (int) $course_id !== (int) $entity_id ) ) {
			return new WP_Error( 'library_projection_item_ownership_conflict', 'The Library item does not carry the requested explicit LMS projection identity.', array( 'status' => 409 ) );
		}
		foreach ( array(
			'lms_entity_type' => $type,
			'lms_entity_id'   => (int) $entity_id,
			'lms_source_id'   => (int) $entity_id,
		) as $field => $expected ) {
			if ( $partial_root && 'course' === $type && ! array_key_exists( $field, $marker ) ) {
				continue;
			}
			$value = $marker[ $field ] ?? null;
			if ( 'lms_entity_type' === $field ? $value !== $expected : ( ! $this->projection_canonical_integer( $value, 1 ) || (int) $value !== $expected ) ) {
				return new WP_Error( 'library_projection_item_ownership_conflict', 'The Library item does not carry the requested explicit LMS projection identity.', array( 'status' => 409 ) );
			}
		}
		return true;
	}

	/**
	 * Collect existing projected versions by their stored source key.
	 *
	 * @param int             $course_id Course identity.
	 * @param array<int|string> $item_ids Owned item identities bounding the read.
	 * @return array<string,RawRecord>|WP_Error
	 */
	private function projection_versions( $course_id, array $item_ids = array() ) {
		global $wpdb;
		$item_ids = array_values( array_unique( array_map( 'intval', $item_ids ) ) );
		if ( empty( $item_ids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- WordPress item-versions table is the fixed canonical runtime mapping; owned item IDs are prepared.
				"SELECT id, source_metadata FROM {$wpdb->prefix}free_library_item_versions WHERE source_metadata IS NOT NULL AND item_id IN ({$placeholders})",
				$item_ids
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_version_read_failed', 'Could not read existing LMS-projected Library versions.' );
		}
		$result = array();
		foreach ( $rows as $row ) {
			$meta = json_decode( (string) $row['source_metadata'], true );
			if ( ! is_array( $meta ) || empty( $meta['lms_projection'] ) || (int) ( $meta['lms_course_id'] ?? 0 ) !== (int) $course_id ) {
				continue;
			}
			$key = (string) ( $meta['lms_source_key'] ?? '' );
			if ( $key ) {
				$result[ $key ] = $row;
			}
		}
		return $result;
	}

	/**
	 * Require the publisher's active transaction without taking its ownership.
	 *
	 * @return true|WP_Error
	 */
	private function require_caller_transaction() {
		global $wpdb;
		$in_transaction = Free_Library_Transaction_State::is_active( $wpdb );
		if ( null === $in_transaction ) {
			return $this->database_error( 'library_projection_transaction_check_failed', 'Could not verify the caller transaction.' );
		}
		return true === $in_transaction
			? true
			: new WP_Error( 'library_projection_transaction_required', 'Promotion must run inside the LMS publisher\'s existing database transaction.', array( 'status' => 500 ) );
	}

	/**
	 * Keep provider work outside database transactions on MySQL and MariaDB.
	 *
	 * @return true|WP_Error
	 */
	private function require_no_caller_transaction() {
		global $wpdb;
		$in_transaction = Free_Library_Transaction_State::is_active( $wpdb );
		if ( null === $in_transaction ) {
			return $this->database_error( 'library_projection_transaction_check_failed', 'Could not verify the caller transaction.' );
		}
		return true === $in_transaction
			? new WP_Error( 'library_projection_provider_transaction_forbidden', 'YouTube provider calls must run outside the publication database transaction.', array( 'status' => 500 ) )
			: true;
	}

	/**
	 * Normalize raw payload input and verify its optional checksum.
	 *
	 * @param mixed $payload Raw snapshot input, admitted inside this boundary.
	 * @param mixed $checksum Raw optional checksum input.
	 * @return array{json:string,payload:RawRecord,checksum:string}|WP_Error
	 */
	private function normalize_payload( $payload, $checksum ) {
		if ( is_string( $payload ) ) {
			$json    = $payload;
			$decoded = json_decode( $json, true );
		} else {
			$json    = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$decoded = is_string( $json ) ? json_decode( $json, true ) : null;
		}
		if ( ! is_string( $json ) || ! is_array( $decoded ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The LMS projection is not valid JSON.', array( 'status' => 400 ) );
		}
		$actual = hash( 'sha256', $json );
		if ( $checksum ) {
			$checksum = strtolower( (string) $checksum );
			if ( ! preg_match( '/^[a-f0-9]{64}$/', $checksum ) || ! hash_equals( $checksum, $actual ) ) {
				return new WP_Error( 'library_projection_checksum_mismatch', 'The LMS projection checksum does not match its exact JSON payload.', array( 'status' => 409 ) );
			}
		}
		return array(
			'json'     => $json,
			'payload'  => $decoded,
			'checksum' => $actual,
		);
	}

	/**
	 * Cast each supplied array entry to a record and reindex the result.
	 *
	 * @param mixed $rows Rows.
	 * @return list<RawRecord>
	 */
	private function rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_values(
			array_map(
				function ( $row ) {
					return is_object( $row ) ? (array) $row : (array) $row;
				},
				$rows
			)
		);
	}

	/**
	 * Check an entity against the candidate identity sets.
	 *
	 * @param string          $type Type.
	 * @param int             $entity_id Entity id.
	 * @param int             $course_id Course identity.
	 * @param array<int,true> $syllabus_ids Syllabus ids.
	 * @param array<int,true> $attachment_ids Attachment ids.
	 * @return bool
	 */
	private function entity_exists( $type, $entity_id, $course_id, array $syllabus_ids, array $attachment_ids ) {
		if ( 'course' === $type ) {
			return (int) $entity_id === (int) $course_id;
		}
		if ( 'syllabus' === $type ) {
			return isset( $syllabus_ids[ (int) $entity_id ] );
		}
		if ( 'attachment' === $type ) {
			return isset( $attachment_ids[ (int) $entity_id ] );
		}
		return false;
	}

	/**
	 * Resolve the sync mode from a raw entity record.
	 *
	 * @param array<array-key,mixed> $row Row.
	 * @return 'linked'|'owned'
	 */
	private function sync_mode( array $row ) {
		return 'linked' === sanitize_key( $row['library_sync_mode'] ?? $row['sync_mode'] ?? 'owned' ) ? 'linked' : 'owned';
	}

	/**
	 * Check the coerced language value against the accepted syntax.
	 *
	 * @param mixed $language Language.
	 * @param bool  $allow_und Allow und.
	 * @return bool
	 */
	private function valid_language( $language, $allow_und = false ) {
		$language = trim( (string) $language );
		return strlen( $language ) <= 35 && preg_match( '/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $language ) && ( $allow_und || 'und' !== strtolower( $language ) );
	}

	/**
	 * Normalize a raw language value with the supplied fallback.
	 *
	 * @param mixed  $language Language.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private function language( $language, $fallback ) {
		$normalized = function_exists( 'free_library_normalize_language_code' ) ? free_library_normalize_language_code( $language, $fallback ) : strtolower( trim( (string) $language ) );
		return $normalized ? $normalized : $fallback;
	}

	/**
	 * Normalize one timeline key with the established falsey-value fallback.
	 *
	 * @param mixed $value Raw timeline value passed to WordPress sanitization.
	 * @return string Sanitized key or the original timeline default.
	 */
	private function timeline_group( $value ) {
		$normalized = sanitize_key( $value );
		return $normalized ? $normalized : 'original';
	}

	/**
	 * Map a normalized provider key to its canonical source type.
	 *
	 * @param string $provider Provider.
	 * @return string
	 */
	private function provider_source_type( $provider ) {
		return array(
			'local'        => 'local_file',
			'local_file'   => 'local_file',
			'google_drive' => 'google_drive',
			'youtube'      => 'youtube',
			'url'          => 'url',
		)[ $provider ] ?? '';
	}

	/**
	 * Normalize the source reference for the selected provider.
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param string                 $provider Provider.
	 * @return string
	 */
	private function source_reference( array $source, $provider ) {
		return 'url' === $provider ? esc_url_raw( $source['source_url'] ?? $source['provider_ref'] ?? '' ) : sanitize_text_field( $source['provider_ref'] ?? '' );
	}

	/**
	 * Choose the default file type for a normalized media role.
	 *
	 * @param string $role Role.
	 * @return string
	 */
	private function role_file_type( $role ) {
		if ( 'subtitle' === $role ) {
			return 'text/vtt';
		}
		if ( in_array( $role, array( 'transcript', 'translated_document' ), true ) ) {
			return 'document';
		}
		return 'video';
	}

	/**
	 * Reserve an available slug derived from the raw source title.
	 *
	 * @param mixed $title Title.
	 * @return string|WP_Error
	 */
	private function unique_slug( $title ) {
		global $wpdb;
		$base = sanitize_title( $title );
		if ( ! $base ) {
			$base = 'lms-resource';
		}
		// items.slug is VARCHAR(255); keep room for the uniqueness suffix.
		$base = mb_substr( $base, 0, 200, 'UTF-8' );
		$slug   = $base;
		$suffix = 2;
		while ( true ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress items table is the fixed canonical runtime mapping; slug is a prepared value.
					"SELECT id FROM {$wpdb->prefix}free_library_items WHERE slug = %s LIMIT 1",
					$slug
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return $this->database_error( 'library_projection_item_slug_read_failed', 'Could not reserve a Library item slug.' );
			}
			if ( ! $existing ) {
				break;
			}
			$slug = $base . '-' . ( $suffix++ );
		}
		return $slug;
	}

	/**
	 * Resolve a canonical database table mapping.
	 *
	 * @param string $name Name.
	 * @return string|null
	 */
	private function table( $name ) {
		return Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * Inspect whether the supplied canonical table mapping exists.
	 *
	 * Only a positive answer is memoised for the instance's life; a missing
	 * table may be installed later in the same request.
	 *
	 * @param string|null $table Table.
	 * @return bool|WP_Error
	 */
	private function table_exists( $table ) {
		global $wpdb;
		if ( ! $table ) {
			return false;
		}
		if ( isset( $this->table_exists_memo[ (string) $table ] ) ) {
			return true;
		}
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( (string) $table ) ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_schema_read_failed', 'Could not verify the Library projection schema.' );
		}
		if ( $found === $table ) {
			$this->table_exists_memo[ (string) $table ] = true;
			return true;
		}
		return false;
	}

	/**
	 * Prove exact requested identities, optionally with ordered current locks.
	 *
	 * @param string|null          $table Canonical table identifier.
	 * @param array<array-key,int> $ids Requested identities.
	 * @param bool                 $for_update Whether the publisher must retain current rows.
	 * @return array<int,true>|WP_Error
	 */
	private function existing_ids( $table, array $ids, $for_update = false ) {
		if ( ! $table || ! $ids ) {
			return array();
		}
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		sort( $ids, SORT_NUMERIC );
		try {
			$parameters = array_merge( array( $table ), $ids );
			if ( $for_update ) {
				$wpdb->last_error  = '';
				$wpdb->last_result = array();
				$count             = $wpdb->query(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE',
						$parameters
					)
				);
				$native_rows       = $this->projection_native_rows( $count, get_object_vars( $wpdb ), count( $ids ) );
				if ( is_array( $native_rows ) ) {
					foreach ( $native_rows as $native_row ) {
						if ( array( 'id' ) !== array_keys( $native_row ) ) {
							return $this->database_error( 'library_projection_item_read_failed', 'Could not read referenced Library items.' );
						}
					}
				}
				$found = null === $native_rows ? null : array_column( $native_rows, 'id' );
				if ( is_array( $native_rows ) && count( $found ) !== count( $native_rows ) ) {
					$found = null;
				}
			} else {
				$found = $wpdb->get_col(
					$wpdb->prepare(
						'SELECT id FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
						$parameters
					)
				);
			}
		} catch ( Throwable $error ) {
			return $this->database_error( 'library_projection_item_read_failed', 'Could not read referenced Library items.' );
		}
		$read_error = $wpdb->last_error;
		$scope      = $this->stage_scope_check();
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( ! is_array( $found ) || ! array_is_list( $found ) || ! empty( $read_error ) ) {
			return $this->database_error( 'library_projection_item_read_failed', 'Could not read referenced Library items.' );
		}
		$identities = array();
		foreach ( $found as $value ) {
			if ( ! is_int( $value ) && ! is_string( $value ) ) {
				return $this->database_error( 'library_projection_item_read_failed', 'Could not read referenced Library items.' );
			}
			$id = (int) $value;
			if ( $id < 1 || (string) $id !== (string) $value || ! in_array( $id, $ids, true ) || isset( $identities[ $id ] ) ) {
				return $this->database_error( 'library_projection_item_read_failed', 'Could not read referenced Library items.' );
			}
			$identities[ $id ] = true;
		}
		return $identities;
	}

	/**
	 * Read exact canonical versions, retaining current rows during promotion.
	 *
	 * @param string|null          $table Canonical table identifier.
	 * @param array<array-key,int> $ids Requested identities.
	 * @param bool                 $for_update Whether the publisher must retain current rows.
	 * @return array<int,RawRecord>|WP_Error
	 */
	private function rows_by_ids( $table, array $ids, $for_update = false ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		sort( $ids, SORT_NUMERIC );
		try {
			if ( $for_update && ! $this->staging_scope ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uncached canonical engine evidence is required before retaining current version rows.
				$engine = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
				if ( ! is_array( $engine ) || ( $engine['Name'] ?? null ) !== $table || 'InnoDB' !== ( $engine['Engine'] ?? null ) || ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
				}
			}
			$parameters = array_merge( array( $table ), $ids );
			if ( $for_update ) {
				$wpdb->last_error  = '';
				$wpdb->last_result = array();
				$count             = $wpdb->query(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE',
						$parameters
					)
				);
				$rows              = $this->projection_native_rows( $count, get_object_vars( $wpdb ), count( $ids ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Canonical version admission requires the database snapshot or retained current rows, never a cache.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
						$parameters
					),
					ARRAY_A
				);
			}
		} catch ( Throwable $error ) {
			return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
		}
		$read_error = $wpdb->last_error;
		$scope      = $this->stage_scope_check();
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || ! empty( $read_error ) ) {
			return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
		}
		$result = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ( ! is_int( $row['id'] ?? null ) && ! is_string( $row['id'] ?? null ) ) ) {
				return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
			}
			$id = (int) $row['id'];
			if ( $id < 1 || (string) $id !== (string) $row['id'] || ! in_array( $id, $ids, true ) || isset( $result[ $id ] ) ) {
				return $this->database_error( 'library_projection_version_read_failed', 'Could not read Library version records.' );
			}
			$result[ $id ] = $row;
		}
		return $result;
	}

	/**
	 * Persist immutable candidate intent before any provider call.
	 *
	 * @param int                    $course_id Course identity.
	 * @param int                    $revision_id Revision identity.
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @return RawRecord|WP_Error
	 */
	private function prepare_caption_saga( $course_id, $revision_id, array $requirement ) {
		global $wpdb;
		$table           = $this->table( 'youtube_caption_sagas' );
		$table_available = $this->table_exists( $table );
		if ( is_wp_error( $table_available ) ) {
			return $table_available;
		}
		if ( ! $table_available ) {
			return new WP_Error( 'library_projection_caption_schema_missing', 'The Library caption saga table is not installed.', array( 'status' => 503 ) );
		}
		$key       = (string) ( $requirement['requirement_key'] ?? '' );
		$operation = sanitize_key( $requirement['operation_type'] ?? 'upsert' );
		if ( ! in_array( $operation, array( 'upsert', 'remove' ), true ) ) {
			return new WP_Error(
				'library_projection_caption_operation_invalid',
				'The caption saga operation is invalid.',
				array(
					'status'          => 409,
					'requirement_key' => $key,
				)
			);
		}
		$existing = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Saga table is the fixed canonical identifier; course, revision, and requirement values are prepared.
				"SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d AND requirement_key = %s",
				(int) $course_id,
				(int) $revision_id,
				$key
			),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not read the caption saga.' );
		}
		if ( $existing ) {
			$conflict = ( $existing['operation_type'] ?? 'upsert' ) !== $operation
				|| (int) $existing['youtube_video_version_id'] !== (int) $requirement['youtube_video_version_id']
				|| (int) $existing['subtitle_version_id'] !== (int) $requirement['subtitle_version_id']
				|| ! hash_equals( (string) $existing['source_hash'], (string) $requirement['source_hash'] )
				|| ! hash_equals( (string) $existing['candidate_name'], (string) $requirement['candidate_name'] );
			if ( $conflict ) {
				return new WP_Error(
					'library_projection_caption_saga_conflict',
					'That revision requirement already has different immutable caption intent.',
					array(
						'status'          => 409,
						'requirement_key' => $key,
					)
				);
			}
			if ( 'finalized' === $existing['saga_status'] ) {
				return new WP_Error(
					'library_projection_caption_saga_closed',
					'That caption saga is already finalized.',
					array(
						'status'          => 409,
						'requirement_key' => $key,
					)
				);
			}
			if ( 'compensated' === $existing['saga_status'] ) {
				$existing = $this->reset_compensated_caption_saga( $existing );
				if ( is_wp_error( $existing ) ) {
					return $existing;
				}
			}
			$saved = $this->update_caption_saga( (int) $existing['id'], array( 'attempts' => (int) $existing['attempts'] + 1 ) );
			return is_wp_error( $saved ) ? $saved : array_merge( $existing, array( 'attempts' => (int) $existing['attempts'] + 1 ) );
		}

		if ( 'remove' === $operation ) {
			$predecessor = array(
				'id'                  => (int) ( $requirement['predecessor_binding_id'] ?? $requirement['active_binding_id'] ?? 0 ),
				'subtitle_version_id' => (int) ( $requirement['subtitle_version_id'] ?? 0 ),
				'youtube_caption_id'  => (string) ( $requirement['predecessor_caption_id'] ?? $requirement['active_caption_id'] ?? '' ),
			);
			if ( ! $predecessor['id'] || '' === $predecessor['youtube_caption_id'] ) {
				return new WP_Error(
					'library_projection_caption_removal_predecessor_missing',
					'A managed caption removal must capture its active binding and provider ID.',
					array(
						'status'          => 409,
						'requirement_key' => $key,
					)
				);
			}
		} else {
			$predecessor = $this->find_logical_caption_predecessor( $requirement );
			if ( is_wp_error( $predecessor ) ) {
				return $predecessor;
			}
		}
		$now  = current_time( 'mysql', true );
		$data = array(
			'lms_course_id'                   => (int) $course_id,
			'lms_revision_id'                 => (int) $revision_id,
			'requirement_key'                 => $key,
			'operation_type'                  => $operation,
			'item_id'                         => (int) ( $requirement['item_id'] ?? 0 ),
			'youtube_video_version_id'        => (int) $requirement['youtube_video_version_id'],
			'youtube_video_id'                => sanitize_text_field( $requirement['youtube_video_id'] ),
			'subtitle_version_id'             => (int) $requirement['subtitle_version_id'],
			'timeline_group'                  => $this->timeline_group( $requirement['timeline_group'] ?? 'original' ),
			'language_code'                   => $this->language( $requirement['language_code'] ?? 'und', 'und' ),
			'youtube_code'                    => sanitize_text_field( $requirement['youtube_code'] ),
			'source_hash'                     => (string) $requirement['source_hash'],
			'candidate_name'                  => (string) $requirement['candidate_name'],
			'candidate_generation'            => max( 1, (int) ( $requirement['candidate_generation'] ?? 1 ) ),
			'candidate_caption_id'            => null,
			'predecessor_binding_id'          => $predecessor ? (int) ( $predecessor['id'] ?? 0 ) : null,
			'predecessor_subtitle_version_id' => $predecessor ? (int) ( $predecessor['subtitle_version_id'] ?? 0 ) : null,
			'predecessor_caption_id'          => $predecessor ? (string) ( $predecessor['youtube_caption_id'] ?? '' ) : null,
			'saga_status'                     => 'remove' === $operation ? 'prepared' : 'pending',
			'provider_status'                 => 'remove' === $operation ? 'serving' : '',
			'attempts'                        => 1,
			'last_error'                      => null,
			'date_created'                    => $now,
			'date_modified'                   => $now,
		);
		if ( false !== $wpdb->insert( $table, $data ) ) {
			return $data + array( 'id' => (int) $wpdb->insert_id );
		}
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Saga table is the fixed canonical identifier; course, revision, and requirement values are prepared.
		$raced = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d AND requirement_key = %s",
				(int) $course_id,
				(int) $revision_id,
				$key
			),
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $raced && hash_equals( (string) $raced['source_hash'], (string) $requirement['source_hash'] ) && hash_equals( (string) $raced['candidate_name'], (string) $requirement['candidate_name'] ) ) {
			return $raced;
		}
		return $this->database_error( 'library_projection_caption_saga_save_failed', 'Could not persist caption saga intent.' );
	}

	/**
	 * Upload/adopt once, then poll status on later retries without reupload.
	 *
	 * Keep in step with prepare_published_caption_candidate(): this legacy
	 * path is frozen by ADR-0068 decision 1, while the deferred path adds
	 * lease/revision guards and provider-error normalization.
	 *
	 * @param mixed                       $youtube Raw optional provider dependency.
	 * @param array<array-key,mixed>      $requirement Requirement.
	 * @param array<array-key,mixed>      $saga Saga.
	 * @param array<array-key,mixed>|null $track_cache Optional cache with raw provider values.
	 * @param-out RawRecord $track_cache Normalized output on every return.
	 * @return true|WP_Error
	 */
	private function prepare_provider_caption_candidate( $youtube, array $requirement, array $saga, ?array &$track_cache = null ) {
		if ( ! is_array( $track_cache ) ) {
			$track_cache = array();
		}
		$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
		if ( is_wp_error( $tracks ) ) {
			return $this->fail_caption_saga( $saga, $tracks );
		}
		$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga );
		if ( is_wp_error( $track ) ) {
			return $this->fail_caption_saga( $saga, $track );
		}

		if ( is_array( $track ) && empty( $saga['candidate_caption_id'] ) ) {
			$saved = $this->update_caption_saga(
				(int) $saga['id'],
				array(
					'candidate_caption_id' => sanitize_text_field( $track['id'] ),
					'saga_status'          => 'syncing',
					'provider_status'      => sanitize_key( $track['status'] ?? '' ),
					'date_uploaded'        => current_time( 'mysql', true ),
					'last_error'           => null,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$saga['candidate_caption_id'] = (string) $track['id'];
		}

		if ( ! is_array( $track ) ) {
			if ( ! method_exists( $youtube, 'upload_subtitle_track' ) ) {
				return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot upload staged captions.', array( 'status' => 503 ) ) );
			}
			$cleanup = false;
			$path    = $this->resolve_caption_path( $requirement, $cleanup );
			if ( is_wp_error( $path ) ) {
				return $this->fail_caption_saga( $saga, $path );
			}
			// Primary delivery proves cue bounds against owner duration
			// before insertion, exactly like the deferred worker path.
			if ( 'primary' === ( $requirement['caption_delivery_policy'] ?? 'all' ) ) {
				try {
					$bounds = $this->assert_primary_caption_bounds( $youtube, $requirement, $path );
				} catch ( Throwable $error ) {
					$bounds = new WP_Error( 'caption_duration_evidence_unavailable', 'Destination duration verification failed; retry caption delivery.', array( 'status' => 503 ) );
				}
				if ( is_wp_error( $bounds ) ) {
					if ( $cleanup && is_file( $path ) ) {
						@unlink( $path );
					}
					return $this->fail_caption_saga( $saga, $bounds );
				}
			}
			try {
				$uploaded = $youtube->upload_subtitle_track(
					(string) $requirement['youtube_video_id'],
					$path,
					(string) $requirement['youtube_code'],
					(string) $requirement['candidate_name'],
					true
				);
			} catch ( Throwable $error ) {
				$uploaded = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) );
			}
			if ( $cleanup && is_file( $path ) ) {
				@unlink( $path );
			}

			if ( is_wp_error( $uploaded ) && $this->provider_conflict( $uploaded ) ) {
				// A prior upload may have completed before its ID was saved.
				// Adopt only the exact deterministic identity.
				unset( $track_cache[ (string) $requirement['youtube_video_id'] ] );
				$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
				if ( is_wp_error( $tracks ) ) {
					return $this->fail_caption_saga( $saga, $tracks );
				}
				$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga, true );
				if ( is_wp_error( $track ) ) {
					return $this->fail_caption_saga( $saga, $track );
				}
			} elseif ( is_wp_error( $uploaded ) ) {
				return $this->fail_caption_saga( $saga, $uploaded );
			} else {
				$caption_id = is_scalar( $uploaded ) ? trim( (string) $uploaded ) : '';
				if ( ! $caption_id ) {
					return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_caption_id_missing', 'YouTube did not return the candidate caption ID.', array( 'status' => 502 ) ) );
				}
				// Persist the candidate immediately. If this write fails, the
				// deterministic name lets the next retry adopt it exactly.
				$saved = $this->update_caption_saga(
					(int) $saga['id'],
					array(
						'candidate_caption_id' => sanitize_text_field( $caption_id ),
						'saga_status'          => 'syncing',
						'provider_status'      => 'syncing',
						'date_uploaded'        => current_time( 'mysql', true ),
						'last_error'           => null,
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$saga['candidate_caption_id'] = $caption_id;
				unset( $track_cache[ (string) $requirement['youtube_video_id'] ] );
				$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
				if ( is_wp_error( $tracks ) ) {
					return $this->fail_caption_saga( $saga, $tracks );
				}
				$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga );
				if ( is_wp_error( $track ) ) {
					return $this->fail_caption_saga( $saga, $track );
				}
			}
			if ( is_array( $track ) && empty( $saga['candidate_caption_id'] ) ) {
				$saved = $this->update_caption_saga(
					(int) $saga['id'],
					array(
						'candidate_caption_id' => sanitize_text_field( $track['id'] ),
						'date_uploaded'        => current_time( 'mysql', true ),
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$saga['candidate_caption_id'] = (string) $track['id'];
			}
		}

		if ( ! is_array( $track ) ) {
			return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_caption_candidate_missing', 'The deterministic caption candidate is not visible from YouTube yet.', array( 'status' => 409 ) ) );
		}
		$provider_status = sanitize_key( $track['status'] ?? '' );
		if ( 'failed' === $provider_status ) {
			$reason = trim( (string) ( $track['failure_reason'] ?? '' ) );
			$reason = $reason ? $reason : 'YouTube rejected the caption candidate.';
			$error  = new WP_Error(
				'library_projection_caption_provider_failed',
				$reason,
				array(
					'status'          => 502,
					'provider_status' => 'failed',
				)
			);
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'failed',
					'provider_status' => 'failed',
					'last_error'      => $reason,
				)
			);
			return $error;
		}
		if ( 'syncing' === $provider_status ) {
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'syncing',
					'provider_status' => 'syncing',
					'last_error'      => null,
				)
			);
			return new WP_Error(
				'library_projection_caption_provider_syncing',
				'YouTube is still processing the caption candidate; retry status polling without reuploading.',
				array(
					'status'          => 409,
					'provider_status' => 'syncing',
				)
			);
		}
		if ( 'serving' !== $provider_status ) {
			$message = 'YouTube returned an unsupported caption status: ' . ( $provider_status ? $provider_status : 'unknown' ) . '.';
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'pending',
					'provider_status' => $provider_status,
					'last_error'      => $message,
				)
			);
			return new WP_Error(
				'library_projection_caption_provider_pending',
				$message,
				array(
					'status'          => 409,
					'provider_status' => $provider_status,
				)
			);
		}
		$status = ! empty( $track['is_draft'] ) ? 'prepared' : 'activated';
		$saved  = $this->update_caption_saga(
			(int) $saga['id'],
			array(
				'candidate_caption_id' => sanitize_text_field( $track['id'] ),
				'saga_status'          => $status,
				'provider_status'      => 'serving',
				'last_error'           => null,
				'date_uploaded'        => $saga['date_uploaded'] ?? current_time( 'mysql', true ),
				'date_activated'       => 'activated' === $status ? current_time( 'mysql', true ) : ( $saga['date_activated'] ?? null ),
			)
		);
		return is_wp_error( $saved ) ? $saved : true;
	}

	/**
	 * Read caption tracks, retaining raw values already supplied in the cache.
	 *
	 * @param mixed                       $youtube Raw optional provider dependency.
	 * @param array<array-key,mixed>      $requirement Requirement.
	 * @param array<array-key,mixed>|null $track_cache Optional cache with raw provider values.
	 * @param-out RawRecord $track_cache Normalized output on every return.
	 * @return mixed
	 */
	private function provider_caption_tracks( $youtube, array $requirement, ?array &$track_cache = null ) {
		if ( ! is_array( $track_cache ) ) {
			$track_cache = array();
		}
		$video_id = (string) $requirement['youtube_video_id'];
		if ( array_key_exists( $video_id, $track_cache ) ) {
			return $track_cache[ $video_id ];
		}
		if ( ! method_exists( $youtube, 'list_caption_tracks' ) ) {
			return new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot list detailed caption state.', array( 'status' => 503 ) );
		}
		try {
			$tracks = $youtube->list_caption_tracks( $video_id ); } catch ( Throwable $error ) {
			return new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
			if ( is_wp_error( $tracks ) ) {
				return $tracks;
			}
			$tracks                   = is_array( $tracks ) ? $tracks : array();
			$track_cache[ $video_id ] = $tracks;
			return $tracks;
	}

	/**
	 * Match by ID when known, otherwise exact video call + language + name.
	 *
	 * @param array<array-key,mixed> $tracks Tracks.
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @param array<array-key,mixed> $saga Saga.
	 * @param bool                   $require_match Require match.
	 * @return RawRecord|null|WP_Error
	 */
	private function find_provider_caption_candidate( array $tracks, array $requirement, array $saga, $require_match = false ) {
		$candidate_id = (string) ( $saga['candidate_caption_id'] ?? '' );
		$matches      = array();
		foreach ( $tracks as $track ) {
			if ( ! is_array( $track ) ) {
				continue;
			}
			if ( $candidate_id ) {
				if ( hash_equals( $candidate_id, (string) ( $track['id'] ?? '' ) ) ) {
					$matches[] = $track;
				}
				continue;
			}
			if ( hash_equals( (string) $requirement['candidate_name'], (string) ( $track['name'] ?? '' ) )
				&& hash_equals( strtolower( (string) $requirement['youtube_code'] ), strtolower( (string) ( $track['language'] ?? '' ) ) ) ) {
				$matches[] = $track;
			}
		}
		if ( count( $matches ) > 1 ) {
			return new WP_Error( 'library_projection_caption_candidate_ambiguous', 'YouTube contains multiple captions with the exact deterministic candidate identity.', array( 'status' => 409 ) );
		}
		if ( ! $matches ) {
			if ( $candidate_id || $require_match ) {
				return new WP_Error( 'library_projection_caption_candidate_missing', 'The persisted deterministic caption candidate is missing from YouTube.', array( 'status' => 409 ) );
			}
			return null;
		}
		$track = reset( $matches );
		if ( ! hash_equals( (string) $requirement['candidate_name'], (string) ( $track['name'] ?? '' ) ) ) {
			return new WP_Error( 'library_projection_caption_candidate_identity_mismatch', 'The persisted caption ID no longer has the expected deterministic name.', array( 'status' => 409 ) );
		}
		return $track;
	}

	/**
	 * Record the caption failure and return the same error.
	 *
	 * @param array<array-key,mixed> $saga Saga.
	 * @param WP_Error               $error Error.
	 * @return WP_Error
	 */
	private function fail_caption_saga( array $saga, WP_Error $error ) {
		if ( ! empty( $saga['id'] ) ) {
			$this->update_caption_saga( (int) $saga['id'], array( 'last_error' => $error->get_error_message() ) );
		}
		return $error;
	}

	/**
	 * Reopen an uncommitted, compensated upsert for the same immutable LMS
	 * revision. A new deterministic generation prevents eventual-consistency
	 * reads from re-adopting the provider caption that compensation deleted.
	 * Intent and captured predecessor identity remain unchanged.
	 *
	 * @param array<array-key,mixed> $saga Saga.
	 * @return RawRecord|WP_Error Updated saga row.
	 */
	private function reset_compensated_caption_saga( array $saga ) {
		if ( 'upsert' !== ( $saga['operation_type'] ?? 'upsert' ) ) {
			return new WP_Error( 'library_projection_caption_reset_invalid', 'Only an uncommitted caption upsert can be reset after compensation.', array( 'status' => 409 ) );
		}
		$generation = max( 1, (int) ( $saga['candidate_generation'] ?? 1 ) ) + 1;
		$updates    = array(
			'candidate_generation' => $generation,
			'candidate_name'       => Free_Library_LMS_Caption_Contract::candidate_name( (int) $saga['lms_revision_id'], (string) $saga['requirement_key'], (string) $saga['source_hash'], $generation ),
			'candidate_caption_id' => null,
			'saga_status'          => 'pending',
			'provider_status'      => '',
			'last_error'           => null,
			'date_uploaded'        => null,
			'date_activated'       => null,
			'date_committed'       => null,
			'date_finalized'       => null,
		);
		$saved      = $this->update_caption_saga( (int) $saga['id'], $updates );
		return is_wp_error( $saved ) ? $saved : array_merge( $saga, $updates );
	}

	/**
	 * Persist the supplied saga updates with a modification timestamp.
	 *
	 * @param int                    $saga_id Saga id.
	 * @param array<array-key,mixed> $data Data.
	 * @return true|WP_Error
	 */
	private function update_caption_saga( $saga_id, array $data ) {
		global $wpdb;
		$data['date_modified'] = current_time( 'mysql', true );
		$saved                 = $wpdb->update( $this->table( 'youtube_caption_sagas' ), $data, array( 'id' => (int) $saga_id ) );
		return false === $saved ? $this->database_error( 'library_projection_caption_saga_save_failed', 'Could not persist the caption saga.' ) : true;
	}

	/**
	 * Locate the active managed predecessor by logical video/timeline/language.
	 *
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @return RawRecord|null|WP_Error
	 */
	private function find_logical_caption_predecessor( array $requirement ) {
		global $wpdb;
		$bindings = $this->table( 'youtube_caption_bindings' );
		$versions = $this->table( 'item_versions' );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding and version tables are fixed canonical mappings; video and subtitle IDs are typed placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT b.*, subtitle.timeline_group, subtitle.language_code
             FROM {$bindings} b
             LEFT JOIN {$versions} subtitle ON subtitle.id = b.subtitle_version_id
             WHERE b.youtube_video_version_id = %d
               AND b.youtube_caption_id IS NOT NULL
               AND b.youtube_caption_id <> ''
               AND b.sync_status = 'synced'
             ORDER BY (b.subtitle_version_id = %d) DESC, b.id DESC",
				(int) $requirement['youtube_video_version_id'],
				(int) $requirement['subtitle_version_id']
			),
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_predecessor_read_failed', 'Could not inspect the active caption predecessor.' );
		}
		$timeline = $this->timeline_group( $requirement['timeline_group'] ?? 'original' );
		$language = $this->language( $requirement['language_code'] ?? 'und', 'und' );
		foreach ( (array) $rows as $row ) {
			if ( ( $this->timeline_group( $row['timeline_group'] ?? 'original' ) ) !== $timeline ) {
				continue;
			}
			if ( $this->language( $row['language_code'] ?? 'und', 'und' ) !== $language ) {
				continue;
			}
			return $row;
		}
		return null;
	}

	/**
	 * Retain current caption source facts through the standalone binding commit.
	 *
	 * Provider work is already detached. Projection, ordered exact versions,
	 * ordered sagas and bindings use this local lock sequence. A null contract
	 * supports historical private reflection callers by resolving DB-only intent
	 * from the locked stage before version locks; it adds no historical locks.
	 *
	 * @param int                         $course_id Course identity.
	 * @param int                         $revision_id Promoted revision identity.
	 * @param array<array-key,mixed>|null $contract Original pre-provider caption contract.
	 * @return array{committed:int,finalization_required:int}|WP_Error Local binding result or finite refusal.
	 */
	private function commit_published_caption_bindings_locked( $course_id, $revision_id, ?array $contract = null ) {
		global $wpdb;
		$owned      = false;
		$started    = false;
		$committing = false;
		$previous   = $wpdb->suppress_errors( true );
		$result     = $this->database_error( 'library_projection_caption_commit_transaction_failed', 'Could not open the caption binding transaction.' );
		$unknown    = static function (): WP_Error {
			return new WP_Error(
				'library_projection_caption_commit_transaction_failed',
				'Could not verify the caption binding transaction outcome.',
				array(
					'status'              => 500,
					'transaction_outcome' => 'unknown',
				)
			);
		};
		try {
			do {
				$outside = $this->require_no_caller_transaction();
				if ( is_wp_error( $outside ) ) {
					$result = $outside;
					break; }
				foreach ( array( 'lms_projection_revisions', 'youtube_caption_sagas', 'youtube_caption_bindings' ) as $name ) {
					$table  = $this->table( $name );
					$native = $this->published_caption_native_result( 'engine', $table );
					if ( 1 !== $native['result'] || '' !== $native['error'] || ! is_array( $native['rows'] ) || array( 0 ) !== array_keys( $native['rows'] ) || ! $native['rows'][0] instanceof stdClass || stdClass::class !== get_class( $native['rows'][0] ) || array(
						'table_name' => $table,
						'engine'     => 'InnoDB',
					) !== get_object_vars( $native['rows'][0] ) ) {
						break 2; }
				}
				// A provider callback may have changed ownership since public entry.
				$outside = $this->require_no_caller_transaction();
				if ( is_wp_error( $outside ) ) {
					$result = $outside;
					break; }
				$owned = true;
				if ( ! $this->published_caption_control( 'start' ) || true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
					break; }
				$started          = true;
				$table            = $this->table( 'lms_projection_revisions' );
				$wpdb->last_error = '';
				$locked           = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE lms_course_id = %d AND lms_revision_id = %d FOR UPDATE', $table, (int) $course_id, (int) $revision_id ), ARRAY_A );
				if ( ! empty( $wpdb->last_error ) ) {
					$result = $this->database_error( 'library_projection_stage_lock_failed', 'Could not lock the promoted Library projection.' );
					break; }
				if ( ! is_array( $locked ) || 'promoted' !== ( $locked['projection_state'] ?? '' ) || ! hash_equals( (string) ( $locked['checksum'] ?? '' ), hash( 'sha256', (string) ( $locked['payload'] ?? '' ) ) ) ) {
					$result = new WP_Error( 'library_projection_caption_sync_not_promoted', 'Published captions commit only for the current promoted revision.', array( 'status' => 409 ) );
					break;
				}
				$wpdb->last_error = '';
				$current          = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE lms_course_id = %d AND projection_state = 'promoted' ORDER BY lms_revision_id DESC LIMIT 1 FOR UPDATE", $table, (int) $course_id ), ARRAY_A );
				if ( ! empty( $wpdb->last_error ) ) {
					$result = $this->database_error( 'library_projection_active_read_failed', 'Could not inspect the active Library projection.' );
					break; }
				if ( ! is_array( $current ) || (int) ( $current['lms_revision_id'] ?? 0 ) !== (int) $revision_id ) {
					$result = new WP_Error(
						'library_projection_caption_superseded',
						'A newer Library projection is active; stale caption work must not change or delete current provider bindings.',
						array(
							'status'             => 409,
							'active_revision_id' => (int) ( $current['lms_revision_id'] ?? 0 ),
						)
					);
					break;
				}
				if ( null === $contract ) {
					$contract = $this->build_staged_caption_requirements( (int) $course_id, (int) $revision_id, $locked ); }
				if ( is_wp_error( $contract ) ) {
					$result = $contract;
					break; }
				if ( (int) ( $contract['lms_course_id'] ?? 0 ) !== (int) $course_id || (int) ( $contract['lms_revision_id'] ?? 0 ) !== (int) $revision_id || ( $contract['checksum'] ?? null ) !== $locked['checksum'] || ! is_array( $contract['requirements'] ?? null ) ) {
					$result = $this->published_caption_source_changed();
					break;
				}
				$admitted = $this->retain_published_caption_versions( $locked, $contract );
				if ( is_wp_error( $admitted ) ) {
					$result = $admitted;
					break; }
				$active = $this->require_caller_transaction();
				if ( is_wp_error( $active ) ) {
					$result = $active;
					break; }
				$result = $this->commit_staged_caption_bindings( (int) $course_id, (int) $revision_id, $contract );
				if ( is_wp_error( $result ) ) {
					break; }
				$active = $this->require_caller_transaction();
				if ( is_wp_error( $active ) ) {
					$result = $active;
					break; }
				$committing = true;
				if ( ! $this->published_caption_control( 'commit' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
					$result = $unknown();
					break; }
				$owned = false;
			} while ( false );
		} catch ( Throwable $error ) {
			$result = $this->database_error( 'library_projection_caption_commit_failed', 'Could not commit the caption bindings.' );
		} finally {
			if ( $owned && is_wp_error( $result ) ) {
				$state = Free_Library_Transaction_State::is_active( $wpdb );
				if ( true === $state ) {
					if ( ! $this->published_caption_control( 'rollback' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
						$result = $unknown(); }
				} elseif ( null === $state || $started || $committing ) {
					$result = $unknown(); }
				if ( $committing ) {
					$result = $unknown(); }
			}
			$wpdb->suppress_errors( $previous );
		}
		return $result;
	}

	/**
	 * Capture exact native control acknowledgement before a passive SQL probe.
	 *
	 * @param string $command Finite owned control selection.
	 * @return bool Exact clean native zero.
	 */
	private function published_caption_control( string $command ): bool {
		try {
			$native = $this->published_caption_native_result( $command );
			return 0 === $native['result'] && '' === $native['error'];
		} catch ( Throwable $error ) {
			return false; }
	}

	/**
	 * Capture one finite native owned-caption operation and its diagnostics.
	 *
	 * @param string $operation Finite engine/start/commit/rollback selection.
	 * @param string $table Exact canonical table for the engine query only.
	 * @return array{result:int|bool,rows:mixed,error:mixed} Native SQL evidence.
	 */
	private function published_caption_native_result( string $operation, string $table = '' ): array {
		global $wpdb;
		$wpdb->last_error = '';
		if ( 'engine' === $operation ) {
			$wpdb->last_result = array(); }
		$result = match ( $operation ) {
			'engine' => $wpdb->query( $wpdb->prepare( 'SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) ),
			'start' => $wpdb->query( 'START TRANSACTION' ),
			'commit' => $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ),
			'rollback' => $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ),
			default => false,
		};
		$envelope = get_object_vars( $wpdb );
		return array(
			'result' => $result,
			'rows'   => $envelope['last_result'] ?? null,
			'error'  => $envelope['last_error'] ?? null,
		);
	}

	/**
	 * Refuse captured caption intent drift with the existing finite error.
	 *
	 * @return WP_Error Fixed source refusal.
	 */
	private function published_caption_source_changed(): WP_Error {
		return new WP_Error( 'library_projection_caption_source_changed', 'The canonical subtitle changed after this revision was staged.', array( 'status' => 409 ) );
	}

	/**
	 * Lock one exact current binding using native count, rows and diagnostics.
	 *
	 * @param int $video_id Direct YouTube version identity.
	 * @param int $subtitle_id Direct subtitle version identity.
	 * @return RawRecord|null|WP_Error Admitted current binding.
	 */
	private function published_caption_binding_row( int $video_id, int $subtitle_id ) {
		global $wpdb;
		$wpdb->last_error  = '';
		$wpdb->last_result = array();
		$result            = $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE youtube_video_version_id = %d AND subtitle_version_id = %d FOR UPDATE', $this->table( 'youtube_caption_bindings' ), $video_id, $subtitle_id ) );
		$envelope          = get_object_vars( $wpdb );
		$rows              = $envelope['last_result'] ?? null;
		if ( '' !== ( $envelope['last_error'] ?? null ) || ! is_array( $rows ) ) {
			return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not lock the target caption binding.' );
		}
		if ( 0 === $result && array() === $rows ) {
			return null;
		}
		if ( 1 !== $result || array( 0 ) !== array_keys( $rows ) || ! $rows[0] instanceof stdClass ) {
			return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not lock the target caption binding.' );
		}
		$binding = get_object_vars( $rows[0] );
		foreach ( array( 'id', 'item_id', 'youtube_video_version_id', 'subtitle_version_id' ) as $field ) {
			// Media of a course may belong to no item: its item_id is 0.
			if ( ( ! is_int( $binding[ $field ] ?? null ) && ! is_string( $binding[ $field ] ?? null ) ) || (int) $binding[ $field ] < ( 'item_id' === $field ? 0 : 1 ) || (string) (int) $binding[ $field ] !== (string) $binding[ $field ] ) {
				return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not lock the target caption binding.' );
			}
		}
		if ( (int) $binding['youtube_video_version_id'] !== $video_id || (int) $binding['subtitle_version_id'] !== $subtitle_id || ! is_string( $binding['source_hash'] ?? null ) || ! is_string( $binding['sync_status'] ?? null ) || ( ! is_string( $binding['youtube_caption_id'] ?? null ) && null !== ( $binding['youtube_caption_id'] ?? null ) ) ) {
			return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not lock the target caption binding.' );
		}
		return $binding;
	}

	/**
	 * Lock all immutable payload IDs and upsert pair IDs in one current read.
	 *
	 * Historical removal IDs are not expanded or required to be ready. No
	 * source-version chain, contract rebuild, provider or physical read occurs.
	 *
	 * @param array<array-key,mixed> $stage Locked immutable projection.
	 * @param array<array-key,mixed> $contract Original caption contract.
	 * @return true|WP_Error Current pair/native proof.
	 */
	private function retain_published_caption_versions( array $stage, array $contract ) {
		$payload = json_decode( (string) ( $stage['payload'] ?? '' ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The staged Library projection is not valid JSON.', array( 'status' => 409 ) ); }
		$ids = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( ! empty( $source['library_version_id'] ) ) {
					$ids[] = (int) $source['library_version_id']; }
			}
		}
		foreach ( $contract['requirements'] as $requirement ) {
			if ( ! is_array( $requirement ) ) {
				return $this->published_caption_source_changed(); }
			if ( 'remove' === ( $requirement['operation_type'] ?? 'upsert' ) ) {
				continue; }
			if ( 'upsert' !== ( $requirement['operation_type'] ?? 'upsert' ) ) {
				return $this->published_caption_source_changed(); }
			$ids[] = (int) ( $requirement['youtube_video_version_id'] ?? 0 );
			$ids[] = (int) ( $requirement['subtitle_version_id'] ?? 0 );
		}
		$versions = $this->rows_by_ids( $this->table( 'item_versions' ), $ids, true );
		if ( is_wp_error( $versions ) ) {
			return $versions; }
		foreach ( $ids as $id ) {
			if ( $id < 1 || ! isset( $versions[ $id ] ) ) {
				return new WP_Error( 'library_projection_version_missing', "Referenced Library version {$id} does not exist.", array( 'status' => 409 ) ); }
		}
		foreach ( $contract['requirements'] as $requirement ) {
			if ( 'remove' === ( $requirement['operation_type'] ?? 'upsert' ) ) {
				continue; }
			$ready = $this->assert_deferred_requirement_ready( $requirement, (int) $contract['lms_course_id'], (int) $contract['lms_revision_id'], $versions, $stage );
			if ( is_wp_error( $ready ) ) {
				return $ready; }
		}
		return true;
	}

	/**
	 * Commit candidate pointers and supersede captured predecessors locally.
	 *
	 * @param int                         $course_id Course identity.
	 * @param int                         $revision_id Revision identity.
	 * @param array<array-key,mixed>|null $contract Original standalone contract, otherwise caller-owned promotion.
	 * @return array{committed:int,finalization_required:int}|WP_Error Local binding summary or finite refusal.
	 */
	private function commit_staged_caption_bindings( $course_id, $revision_id, $contract = null ) {
		global $wpdb;
		$sagas_table    = $this->table( 'youtube_caption_sagas' );
		$bindings_table = $this->table( 'youtube_caption_bindings' );
		$rows           = $wpdb->get_results(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Saga table is the fixed canonical identifier; course and revision IDs are typed placeholders.
				"SELECT * FROM {$sagas_table} WHERE lms_course_id = %d AND lms_revision_id = %d ORDER BY id ASC FOR UPDATE",
				(int) $course_id,
				(int) $revision_id
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not lock the staged caption sagas.' );
		}
		if ( null !== $contract ) {
			$active = $this->require_caller_transaction();
			if ( is_wp_error( $active ) ) {
				return $active;
			}
			$intents     = array();
			$represented = array();
			foreach ( $contract['requirements'] as $requirement ) {
				if ( 'remove' === ( $requirement['operation_type'] ?? 'upsert' ) ) {
					continue;
				}
				$key = (string) ( $requirement['requirement_key'] ?? '' );
				if ( '' === $key || isset( $intents[ $key ] ) ) {
					return $this->published_caption_source_changed();
				}
				$intents[ $key ] = $requirement;
			}
			// Complete preflight precedes even an earlier valid removal/write.
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					return $this->published_caption_source_changed();
				}
				if ( 'remove' === ( $row['operation_type'] ?? 'upsert' ) ) {
					continue;
				}
				$key         = (string) ( $row['requirement_key'] ?? '' );
				$requirement = $intents[ $key ] ?? null;
				if ( ! is_array( $requirement ) && in_array( $row['saga_status'] ?? '', array( 'committed', 'finalized' ), true ) ) {
					continue;
				}
				if ( 'upsert' !== ( $row['operation_type'] ?? 'upsert' ) || ! is_array( $requirement ) || isset( $represented[ $key ] ) ) {
					return $this->published_caption_source_changed();
				}
				foreach ( array( 'item_id', 'youtube_video_version_id', 'subtitle_version_id' ) as $field ) {
					if ( ! isset( $row[ $field ], $requirement[ $field ] ) || ( ! is_int( $row[ $field ] ) && ! is_string( $row[ $field ] ) ) || (int) $row[ $field ] < ( 'item_id' === $field ? 0 : 1 ) || (string) (int) $row[ $field ] !== (string) $row[ $field ] || (int) $row[ $field ] !== (int) $requirement[ $field ] ) {
						return $this->published_caption_source_changed();
					}
				}
				foreach ( array( 'requirement_key', 'youtube_video_id', 'source_hash', 'language_code', 'timeline_group' ) as $field ) {
					if ( ! is_string( $row[ $field ] ?? null ) || ( $row[ $field ] ?? null ) !== ( $requirement[ $field ] ?? null ) ) {
						return $this->published_caption_source_changed();
					}
				}
				$represented[ $key ] = true;
			}
			foreach ( $intents as $key => $requirement ) {
				if ( isset( $represented[ $key ] ) ) {
					continue;
				}
				if ( empty( $requirement['activated'] ) || ! empty( $requirement['saga_id'] ) || ! empty( $requirement['candidate_caption_id'] ) ) {
					return new WP_Error(
						'library_projection_caption_not_activated',
						'A caption saga is not ready for binding promotion.',
						array(
							'status'          => 409,
							'requirement_key' => $key,
						)
					);
				}
				$binding = $this->published_caption_binding_row( (int) $requirement['youtube_video_version_id'], (int) $requirement['subtitle_version_id'] );
				if ( is_wp_error( $binding ) ) {
					return $binding;
				}
				if ( ! $binding || (int) ( $requirement['active_binding_id'] ?? 0 ) !== (int) $binding['id'] || (int) ( $binding['item_id'] ?? 0 ) !== (int) $requirement['item_id'] || 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $requirement['active_caption_id'] ) || ( $binding['youtube_caption_id'] ?? null ) !== $requirement['active_caption_id'] || ( $binding['source_hash'] ?? null ) !== $requirement['source_hash'] ) {
					return $this->published_caption_source_changed();
				}
			}
		}
		$summary = array(
			'committed'             => 0,
			'finalization_required' => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( 'committed' === $row['saga_status'] || 'finalized' === $row['saga_status'] ) {
				++$summary['committed'];
				if ( 'committed' === $row['saga_status'] ) {
					++$summary['finalization_required'];
				} continue; }
			$operation = $row['operation_type'] ?? 'upsert';
			if ( 'remove' === $operation ) {
				if ( 'prepared' !== $row['saga_status'] || empty( $row['predecessor_binding_id'] ) || empty( $row['predecessor_caption_id'] ) ) {
					return new WP_Error(
						'library_projection_caption_removal_not_prepared',
						'A managed caption removal is not ready for binding promotion.',
						array(
							'status'          => 409,
							'requirement_key' => $row['requirement_key'],
						)
					);
				}
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; predecessor binding ID is a typed placeholder.
				$predecessor = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$bindings_table} WHERE id = %d FOR UPDATE", (int) $row['predecessor_binding_id'] ), ARRAY_A );
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_predecessor_read_failed', 'Could not lock the captured caption predecessor.' );
				}
				if ( ! $predecessor
					|| (int) ( $predecessor['youtube_video_version_id'] ?? 0 ) !== (int) $row['youtube_video_version_id']
					|| (int) ( $predecessor['subtitle_version_id'] ?? 0 ) !== (int) $row['subtitle_version_id']
					|| 'synced' !== ( $predecessor['sync_status'] ?? '' )
					|| ! hash_equals( (string) $row['predecessor_caption_id'], (string) ( $predecessor['youtube_caption_id'] ?? '' ) ) ) {
					return new WP_Error(
						'library_projection_caption_removal_changed',
						'The managed caption binding changed before removal promotion.',
						array(
							'status'          => 409,
							'requirement_key' => $row['requirement_key'],
						)
					);
				}
				$now = current_time( 'mysql', true );
				if ( false === $wpdb->update(
					$bindings_table,
					array(
						'youtube_caption_id' => null,
						'sync_status'        => 'superseded',
						'last_error'         => null,
						'date_modified'      => $now,
					),
					array( 'id' => (int) $predecessor['id'] )
				) ) {
					return $this->database_error( 'library_projection_caption_removal_commit_failed', 'Could not commit the managed caption removal.' );
				}
				$saved = $this->update_caption_saga(
					(int) $row['id'],
					array(
						'saga_status'    => 'committed',
						'date_committed' => $now,
						'last_error'     => null,
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				++$summary['committed'];
				++$summary['finalization_required'];
				continue;
			}
			if ( 'activated' !== $row['saga_status'] || 'serving' !== $row['provider_status'] || empty( $row['candidate_caption_id'] ) ) {
				return new WP_Error(
					'library_projection_caption_not_activated',
					'A caption saga is not ready for binding promotion.',
					array(
						'status'          => 409,
						'requirement_key' => $row['requirement_key'],
					)
				);
			}
			if ( null !== $contract ) {
				$target = $this->published_caption_binding_row( (int) $row['youtube_video_version_id'], (int) $row['subtitle_version_id'] );
				if ( is_wp_error( $target ) ) {
					return $target;
				}
			} else {
				$target = $wpdb->get_row(
					$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; both version IDs are typed placeholders.
						"SELECT * FROM {$bindings_table} WHERE youtube_video_version_id = %d AND subtitle_version_id = %d FOR UPDATE",
						(int) $row['youtube_video_version_id'],
						(int) $row['subtitle_version_id']
					),
					ARRAY_A
				);
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_binding_read_failed', 'Could not lock the target caption binding.' );
				}
			}
			$now          = current_time( 'mysql', true );
			$binding_data = array(
				'item_id'                  => (int) $row['item_id'],
				'youtube_video_version_id' => (int) $row['youtube_video_version_id'],
				'subtitle_version_id'      => (int) $row['subtitle_version_id'],
				'youtube_caption_id'       => sanitize_text_field( $row['candidate_caption_id'] ),
				'source_hash'              => (string) $row['source_hash'],
				'sync_status'              => 'synced',
				'attempts'                 => (int) $row['attempts'],
				'last_error'               => null,
				'last_synced_at'           => $now,
				'date_modified'            => $now,
			);
			if ( $target ) {
				if ( false === $wpdb->update( $bindings_table, $binding_data, array( 'id' => (int) $target['id'] ) ) ) {
					return $this->database_error( 'library_projection_caption_binding_save_failed', 'Could not commit the candidate caption binding.' );
				}
				$target_id = (int) $target['id'];
			} else {
				if ( false === $wpdb->insert( $bindings_table, $binding_data + array( 'date_created' => $now ) ) ) {
					return $this->database_error( 'library_projection_caption_binding_save_failed', 'Could not create the candidate caption binding.' );
				}
				$target_id = (int) $wpdb->insert_id;
			}

			$predecessor_binding_id = (int) ( $row['predecessor_binding_id'] ?? 0 );
			$predecessor_caption_id = (string) ( $row['predecessor_caption_id'] ?? '' );
			if ( $predecessor_binding_id && $predecessor_binding_id !== $target_id ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Binding table is the fixed canonical identifier; predecessor binding ID is a typed placeholder.
				$predecessor = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$bindings_table} WHERE id = %d FOR UPDATE", $predecessor_binding_id ), ARRAY_A );
				if ( ! empty( $wpdb->last_error ) ) {
					return $this->database_error( 'library_projection_caption_predecessor_read_failed', 'Could not lock the captured caption predecessor.' );
				}
				if ( ! $predecessor ) {
					return new WP_Error(
						'library_projection_caption_predecessor_missing',
						'The captured active caption binding disappeared before promotion.',
						array(
							'status'          => 409,
							'requirement_key' => $row['requirement_key'],
						)
					);
				}
				$current_id = (string) ( $predecessor['youtube_caption_id'] ?? '' );
				if ( $current_id && ! hash_equals( $predecessor_caption_id, $current_id ) ) {
					return new WP_Error(
						'library_projection_caption_predecessor_changed',
						'The captured active caption binding changed before promotion.',
						array(
							'status'          => 409,
							'requirement_key' => $row['requirement_key'],
						)
					);
				}
				if ( $current_id && false === $wpdb->update(
					$bindings_table,
					array(
						'youtube_caption_id' => null,
						'sync_status'        => 'superseded',
						'last_error'         => null,
						'date_modified'      => $now,
					),
					array( 'id' => $predecessor_binding_id )
				) ) {
					return $this->database_error( 'library_projection_caption_binding_supersede_failed', 'Could not supersede the predecessor caption binding.' );
				}
			}
			$saved = $this->update_caption_saga(
				(int) $row['id'],
				array(
					'saga_status'    => 'committed',
					'date_committed' => $now,
					'last_error'     => null,
				)
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			++$summary['committed'];
			++$summary['finalization_required'];
		}
		return $summary;
	}
	/**
	 * Read the raw caption saga rows for one projection.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $revision_id Revision identity.
	 * @return array<array-key,RawRecord>|WP_Error
	 */
	private function caption_sagas( $course_id, $revision_id ) {
		global $wpdb;
		$table           = $this->table( 'youtube_caption_sagas' );
		$table_available = $this->table_exists( $table );
		if ( is_wp_error( $table_available ) ) {
			return $table_available;
		}
		if ( ! $table_available ) {
			return new WP_Error( 'library_projection_caption_schema_missing', 'The Library caption saga table is not installed.', array( 'status' => 503 ) );
		}
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Saga table is the fixed canonical identifier; course and revision IDs are typed placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d ORDER BY id ASC", (int) $course_id, (int) $revision_id ), ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not read the caption sagas.' );
		}
		return $rows;
	}

	/**
	 * Read the raw projection stage row.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $revision_id Revision identity.
	 * @return RawRecord|WP_Error
	 */
	private function projection_row( $course_id, $revision_id ) {
		global $wpdb;
		$table = $this->table( 'lms_projection_revisions' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course and revision IDs are typed placeholders.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d", (int) $course_id, (int) $revision_id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_stage_read_failed', 'Could not read the staged Library projection.' );
		}
		return $row ? $row : new WP_Error( 'library_projection_not_found', 'The staged Library projection was not found.', array( 'status' => 404 ) );
	}

	/**
	 * Count caption sagas awaiting predecessor finalization.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $revision_id Revision identity.
	 * @return int|WP_Error
	 */
	private function caption_finalization_pending_count( $course_id, $revision_id ) {
		global $wpdb;
		$table = $this->table( 'youtube_caption_sagas' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Saga table is the fixed canonical identifier; course and revision IDs are typed placeholders.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE lms_course_id = %d AND lms_revision_id = %d AND saga_status = 'committed'", (int) $course_id, (int) $revision_id ) );
		if ( null === $count || false === $count || ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_caption_saga_read_failed', 'Could not count caption finalization work.' );
		}
		return (int) $count;
	}

	/**
	 * Recognize the provider status or error-code marker.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private function provider_conflict( WP_Error $error ) {
		return Free_Library_LMS_Caption_Provider::conflict( $error );
	}

	/**
	 * Recognize the provider status or error-code marker.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private function provider_not_found( WP_Error $error ) {
		return Free_Library_LMS_Caption_Provider::not_found( $error );
	}

	/**
	 * Resolve the immutable physical-file digest, never a translation dependency.
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param array<array-key,mixed> $version Version.
	 * @return string|WP_Error
	 */
	private function subtitle_content_hash( array $source, array $version ) {
		return Free_Library_LMS_Caption_WebVTT::content_hash( $source, $version );
	}

	/**
	 * Resolve validated canonical WebVTT bytes to a private temp file.
	 *
	 * Canonical subtitles are local_file versions carrying source_hash plus a
	 * server-derived Drive archive envelope. The shared bounded hash-verified
	 * reader serves the protected local copy first and falls back to ONLY the
	 * exact canonical Drive object recorded in that version's own metadata
	 * (bounded fetch, size/digest/cue verification, temp file only, no
	 * persistent writes). This worker then materializes those bytes into its
	 * own private temp file for the YouTube upload and unlinks it immediately
	 * after (see prepare_provider_caption_candidate). The owned temporary requests
	 * permissions 0600 and never enters a snapshot, saga, log, or provider payload.
	 *
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @param mixed                  $cleanup Incoming cleanup flag, overwritten before return.
	 * @param-out bool $cleanup Normalized output on every return.
	 * @return string|WP_Error Private temp path with $cleanup=true, or a finite error.
	 */
	private function resolve_caption_path( array $requirement, &$cleanup ) {
		$cleanup = false;
		return $this->resolve_caption_path_via_canonical_reader( $requirement, $cleanup );
	}

	/**
	 * Resolve the canonical subtitle reader to a private upload path.
	 *
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @param mixed                  $cleanup Incoming cleanup flag, overwritten before return.
	 * @param-out bool $cleanup Normalized output on every return.
	 * @return string|WP_Error
	 */
	private function resolve_caption_path_via_canonical_reader( array $requirement, &$cleanup ) {
		$cleanup             = false;
		$subtitle_version_id = (int) ( $requirement['subtitle_version_id'] ?? 0 );
		if ( $subtitle_version_id < 1 ) {
			return new WP_Error( 'library_projection_caption_version_required', 'Every staged subtitle must reference a ready Library version before caption publication.', array( 'status' => 409 ) );
		}
		$versions = $this->rows_by_ids( $this->table( 'item_versions' ), array( $subtitle_version_id ) );
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}
		$version = $versions[ $subtitle_version_id ] ?? null;
		if ( ! is_array( $version ) ) {
			return new WP_Error( 'library_projection_caption_source_unavailable', 'The canonical WebVTT source is unavailable.', array( 'status' => 409 ) );
		}
		$expected_hash = strtolower( trim( (string) ( $requirement['source_hash'] ?? '' ) ) );
		$version_hash  = strtolower( trim( (string) ( $version['source_hash'] ?? '' ) ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_hash ) ) {
			return new WP_Error( 'library_projection_caption_source_unavailable', 'The staged caption requirement has no valid source digest.', array( 'status' => 409 ) );
		}
		// Versions require a canonical content digest. A digest that differs
		// from the immutable staged intent is stale and fails closed; the
		// next staged revision carries the new digest instead.
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $version_hash ) ) {
			return new WP_Error( 'library_projection_caption_version_legacy', 'The subtitle version predates canonical digest storage.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( $expected_hash, $version_hash ) ) {
			return new WP_Error( 'library_projection_caption_source_changed', 'The canonical subtitle changed after this revision was staged.', array( 'status' => 409 ) );
		}
		$service = $this->media_subtitle_service();
		if ( ! $service || ! method_exists( $service, 'read_canonical_subtitle_contents' ) ) {
			return new WP_Error( 'library_projection_caption_reader_unavailable', 'The canonical subtitle reader is unavailable.', array( 'status' => 503 ) );
		}
		try {
			$bytes = $service->read_canonical_subtitle_contents( $version ); } catch ( Throwable $error ) {
			return new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			if ( ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > self::CAPTION_SUBTITLE_BYTE_LIMIT ) {
				return new WP_Error( 'library_projection_caption_not_vtt', 'The canonical subtitle is not a UTF-8 WebVTT file.', array( 'status' => 409 ) );
			}
			if ( ! hash_equals( $expected_hash, hash( 'sha256', $bytes ) ) ) {
				return new WP_Error( 'library_projection_caption_not_vtt', 'The canonical subtitle does not match its staged digest.', array( 'status' => 409 ) );
			}
			$without_bom = preg_replace( '/^\xEF\xBB\xBF/', '', $bytes );
			if ( ! is_string( $without_bom ) || 0 !== strpos( ltrim( $without_bom ), 'WEBVTT' ) ) {
				return new WP_Error( 'library_projection_caption_not_vtt', 'The canonical subtitle is not a UTF-8 WebVTT file.', array( 'status' => 409 ) );
			}
			if ( ! function_exists( 'wp_tempnam' ) ) {
				$file_functions = ABSPATH . 'wp-admin/includes/file.php';
				if ( is_readable( $file_functions ) ) {
					require_once $file_functions;
				}
			}
			if ( ! function_exists( 'wp_tempnam' ) ) {
				return new WP_Error( 'library_projection_caption_temp_unavailable', 'WordPress could not allocate a temporary subtitle file.', array( 'status' => 500 ) );
			}
			$path = (string) wp_tempnam( 'free-library-caption.vtt' );
			if ( ! $path ) {
				return new WP_Error( 'library_projection_caption_temp_unavailable', 'WordPress could not allocate a temporary subtitle file.', array( 'status' => 500 ) );
			}
			if ( true !== @chmod( $path, 0600 ) ) {
				$failure = new WP_Error( 'library_projection_caption_temp_unavailable', 'WordPress could not stage the temporary subtitle file.', array( 'status' => 500 ) );
				try {
					if ( is_file( $path ) ) {
						@unlink( $path );
					}
				} catch ( Throwable $ignored ) {
					// Retain the owned candidate and the primary refusal on cleanup failure.
					return $failure;
				}
				return $failure;
			}
			$written = @file_put_contents( $path, $bytes );
			if ( ! is_int( $written ) || strlen( $bytes ) !== $written ) {
				if ( is_file( $path ) ) {
					@unlink( $path );
				}
				return new WP_Error( 'library_projection_caption_temp_unavailable', 'WordPress could not stage the temporary subtitle file.', array( 'status' => 500 ) );
			}
			$cleanup = true;
			return $path;
	}

	/**
	 * Return the raw injected dependency or the available default service.
	 *
	 * @return mixed
	 */
	private function youtube_api() {
		if ( array_key_exists( 'youtube_api', $this->dependencies ) ) {
			return $this->dependencies['youtube_api'];
		}
		return class_exists( 'Free_Library_YouTube_API' ) ? Free_Library_YouTube_API::instance() : null;
	}

	/**
	 * Return the raw injected dependency or the available default service.
	 *
	 * @return mixed
	 */
	private function local_storage() {
		if ( array_key_exists( 'local_storage', $this->dependencies ) ) {
			return $this->dependencies['local_storage'];
		}
		return class_exists( 'Free_Library_Local_Storage' ) ? new Free_Library_Local_Storage() : null;
	}

	/**
	 * Return the raw injected dependency or the available default service.
	 *
	 * @return mixed
	 */
	private function media_subtitle_service() {
		if ( array_key_exists( 'media_subtitle_service', $this->dependencies ) ) {
			return $this->dependencies['media_subtitle_service'];
		}
		return class_exists( 'Free_Library_Media_Service' ) ? new Free_Library_Media_Service() : null;
	}

	/**
	 * Build a caption failure envelope while retaining provider error data.
	 *
	 * @param array<array-key,mixed> $requirement Requirement.
	 * @param WP_Error               $error Error.
	 * @return array{requirement_key:string,code:int|string,message:string,data:RawRecord}
	 */
	private function caption_failure( array $requirement, WP_Error $error ) {
		// Structured provider data (reason/retry_at/retryable/quota_kind)
		// travels outward so the host-owned job can schedule retries
		// without re-probing the provider. Additive: older readers that only
		// look at code/message are unaffected.
		$data = $error->get_error_data();
		return array(
			'requirement_key' => (string) ( $requirement['requirement_key'] ?? '' ),
			'code'            => $error->get_error_code(),
			'message'         => $error->get_error_message(),
			'data'            => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * Build a deferred failure envelope while retaining provider error data.
	 *
	 * @param string   $requirement_key Requirement key.
	 * @param WP_Error $error Error.
	 * @return array{requirement_key:string,code:int|string,message:string,data:RawRecord}
	 */
	private function deferred_failure( $requirement_key, WP_Error $error ) {
		$data = $error->get_error_data();
		return array(
			'requirement_key' => (string) $requirement_key,
			'code'            => $error->get_error_code(),
			'message'         => $error->get_error_message(),
			'data'            => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * Cleanup failure with normalized provider data. Quota-limited deletes
	 * keep their retry schedule instead of collapsing to code/message.
	 *
	 * @param array<array-key,mixed> $row Row.
	 * @param WP_Error               $error Error.
	 * @return array{requirement_key:string,code:int|string,message:string,data:RawRecord}
	 */
	private function finalize_failure( array $row, WP_Error $error ) {
		return $this->deferred_failure( (string) ( $row['requirement_key'] ?? '' ), $this->normalize_caption_provider_error( $error ) );
	}

	/**
	 * Prove the revision is still the current promoted immutable one.
	 * Any superseded, staged, or checksum-drifted revision fails closed
	 * before the first provider byte moves.
	 *
	 * @param int $course_id Course identity.
	 * @param int $revision_id Revision identity.
	 * @return RawRecord|WP_Error The current promoted stage row.
	 */
	private function assert_current_promoted_revision( $course_id, $revision_id ) {
		global $wpdb;
		$stage = $this->projection_row( (int) $course_id, (int) $revision_id );
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		if ( 'promoted' !== ( $stage['projection_state'] ?? '' ) ) {
			return new WP_Error( 'library_projection_caption_sync_not_promoted', 'Published captions synchronize only for the current promoted revision.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( (string) $stage['checksum'], hash( 'sha256', (string) $stage['payload'] ) ) ) {
			return new WP_Error( 'library_projection_checksum_mismatch', 'The promoted Library projection checksum no longer matches its payload.', array( 'status' => 409 ) );
		}
		$table = $this->table( 'lms_projection_revisions' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Projection table is the fixed canonical identifier; course ID is a typed placeholder.
		$current = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE lms_course_id = %d AND projection_state = 'promoted' ORDER BY lms_revision_id DESC LIMIT 1", (int) $course_id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->database_error( 'library_projection_active_read_failed', 'Could not inspect the active Library projection.' );
		}
		if ( ! $current || (int) $current['lms_revision_id'] !== (int) $revision_id ) {
			return new WP_Error(
				'library_projection_caption_superseded',
				'A newer Library projection is active; stale caption work must not change or delete current provider bindings.',
				array(
					'status'             => 409,
					'active_revision_id' => (int) ( $current['lms_revision_id'] ?? 0 ),
				)
			);
		}
		return $stage;
	}

	/**
	 * Evaluate the host-supplied lease proof before a provider mutation.
	 * Null skips the check (revision fencing still applies). A callable
	 * receives ($course_id, $revision_id) and must return true while valid.
	 * An array shaped ['valid' => bool] is honored literally. Anything else
	 * is opaque and fails closed: provider work must not proceed on a guard
	 * this service cannot interpret.
	 *
	 * @param mixed $lease_guard Raw optional host lease proof, checked before provider mutations.
	 * @param int   $course_id Course identity.
	 * @param int   $revision_id Revision identity.
	 * @return true|WP_Error
	 */
	private function check_deferred_lease( $lease_guard, $course_id, $revision_id ) {
		if ( null === $lease_guard ) {
			return true;
		}
		if ( is_callable( $lease_guard ) ) {
			try {
				$valid = call_user_func( $lease_guard, (int) $course_id, (int) $revision_id );
			} catch ( Throwable $error ) {
				return new WP_Error( 'library_projection_lease_check_failed', 'The caption lease could not be checked.', array( 'status' => 500 ) );
			}
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			if ( false === $valid ) {
				return $this->lease_expired();
			}
			if ( true !== $valid ) {
				return $this->lease_invalid();
			}
			return true;
		}
		if ( is_array( $lease_guard ) && array_key_exists( 'valid', $lease_guard ) ) {
			if ( false === $lease_guard['valid'] ) {
				return $this->lease_expired();
			}
			if ( true !== $lease_guard['valid'] ) {
				return $this->lease_invalid();
			}
			return true;
		}
		return $this->lease_invalid();
	}

	/**
	 * The supplied lease proof is a well-formed boolean denial.
	 *
	 * @return WP_Error
	 */
	private function lease_expired(): WP_Error {
		return new WP_Error(
			'library_projection_lease_expired',
			'The deferred caption lease is no longer valid; retry after re-acquiring it.',
			array(
				'status'    => 409,
				'retryable' => true,
			)
		);
	}

	/**
	 * The supplied lease proof is not a recognized boolean proof.
	 *
	 * @return WP_Error
	 */
	private function lease_invalid(): WP_Error {
		return new WP_Error(
			'library_projection_lease_invalid',
			'The deferred caption lease guard is not a recognized callable or valid-flag proof; refusing provider work.',
			array(
				'status'    => 400,
				'retryable' => false,
			)
		);
	}

	/**
	 * Static proof for one native video version row. Every conjunct is
	 * required: ready main/dub role, a non-YouTube byte authority
	 * (local_file, media_library_id, or google_drive), unencrypted storage,
	 * actual native video MIME/type (mp4 file_type or .mp4 filename), and the
	 * stored fast-start/H.264 probe flag. YouTube itself is never a native
	 * fallback, and the probe flag alone without MIME/type is insufficient.
	 *
	 * @param mixed $version Version.
	 * @return bool
	 */
	private function is_deferred_native_video( $version ) {
		if ( ! is_array( $version ) ) {
			return false;
		}
		if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
			return false;
		}
		if ( ! in_array( sanitize_key( $version['version_role'] ?? '' ), array( 'main', 'dub' ), true ) ) {
			return false;
		}
		if ( ! in_array( $version['source_type'] ?? '', array( 'local_file', 'media_library_id', 'google_drive' ), true ) ) {
			return false;
		}
		if ( ! empty( $version['is_encrypted'] ) ) {
			return false;
		}
		$mime = strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) );
		$name = (string) ( $version['original_filename'] ?? '' );
		if ( ! in_array( $mime, array( 'mp4', 'video/mp4' ), true ) && 1 !== preg_match( '/\.mp4$/i', $name ) ) {
			return false;
		}
		if ( empty( $version['playback_compatible'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Static proof for one canonical subtitle version row: protected local
	 * WebVTT whose stored digest still equals the staged immutable intent.
	 * Byte-level WEBVTT/hash proof happens at sync time through the shared
	 * canonical reader; this gate keeps non-local or digest-drifted rows
	 * out of Drive-first promotion.
	 *
	 * @param mixed $version Version.
	 * @param mixed $expected_hash Expected hash.
	 * @return bool
	 */
	private function is_deferred_canonical_subtitle( $version, $expected_hash ) {
		if ( ! is_array( $version ) ) {
			return false;
		}
		if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
			return false;
		}
		if ( 'subtitle' !== sanitize_key( $version['version_role'] ?? '' ) ) {
			return false;
		}
		if ( 'local_file' !== ( $version['source_type'] ?? '' ) ) {
			return false;
		}
		if ( 'text/vtt' !== strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) ) ) {
			return false;
		}
		$expected = strtolower( trim( (string) $expected_hash ) );
		$stored   = strtolower( trim( (string) ( $version['source_hash'] ?? '' ) ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected ) ) {
			return false;
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $stored ) ) {
			return false;
		}
		return hash_equals( $expected, $stored );
	}

	/**
	 * Find the staged media track carrying one Library version ID.
	 *
	 * @param array<array-key,mixed> $payload Decoded snapshot with raw cells.
	 * @param int                    $version_id Version id.
	 * @return RawRecord|null
	 */
	private function staged_track_for_version( array $payload, $version_id ) {
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( (int) ( $source['library_version_id'] ?? 0 ) === (int) $version_id ) {
					return $track;
				}
			}
		}
		return null;
	}

	/**
	 * Per-pair Drive-first readiness for the sync path: the staged main/dub
	 * audio track holding the YouTube version must carry a ready non-YouTube
	 * native sibling in its own audio language, while the subtitle version
	 * independently validates its own language, same timeline, and canonical
	 * digest. Subtitle language need not equal audio language. Byte-level
	 * proof happens later in the provider phase through the canonical
	 * reader; this gate stays metadata-only. No generic gate bypass: an
	 * accepted upload alone never substitutes for these.
	 *
	 * @param array<array-key,mixed>      $requirement Captured caption pair.
	 * @param int                         $course_id Course identity.
	 * @param int                         $revision_id Revision identity.
	 * @param array<int,RawRecord>|null   $admitted_rows Retained current versions for standalone commit.
	 * @param array<array-key,mixed>|null $locked_stage Retained immutable projection for standalone commit.
	 * @return true|WP_Error
	 */
	private function assert_deferred_requirement_ready( array $requirement, $course_id, $revision_id, $admitted_rows = null, $locked_stage = null ) {
		$video_id    = (int) ( $requirement['youtube_video_version_id'] ?? 0 );
		$subtitle_id = (int) ( $requirement['subtitle_version_id'] ?? 0 );
		if ( $video_id < 1 || $subtitle_id < 1 ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'A deferred caption pair is missing its Library version references.', array( 'status' => 409 ) );
		}
		if ( null !== $admitted_rows ) {
			$video = $admitted_rows[ $video_id ] ?? null;
			if ( ! is_array( $video ) || ( ! is_int( $video['item_id'] ?? null ) && ! is_string( $video['item_id'] ?? null ) ) || (string) (int) $video['item_id'] !== (string) $video['item_id'] || ! is_string( $video['version_role'] ?? null ) ) {
				return $this->published_caption_source_changed();
			}
			// A course video may belong to no item. It has to be the item it was captured with, also when that is none.
			if ( (int) $video['item_id'] < 0 || ! isset( $requirement['item_id'] ) || (int) $requirement['item_id'] !== (int) $video['item_id'] || 'ready' !== ( $video['readiness_status'] ?? '' ) || 'youtube' !== ( $video['source_type'] ?? '' ) || ! in_array( sanitize_key( $video['version_role'] ), array( 'main', 'dub' ), true ) || ( $video['source_value'] ?? null ) !== ( $requirement['youtube_video_id'] ?? null ) ) {
				return $this->published_caption_source_changed();
			}
		}
		$rows = $this->assert_deferred_subtitle_rows( $requirement, $admitted_rows );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$stage = null === $locked_stage ? $this->projection_row( (int) $course_id, (int) $revision_id ) : $locked_stage;
		if ( is_wp_error( $stage ) ) {
			return $stage;
		}
		$payload = json_decode( (string) ( $stage['payload'] ?? '' ), true );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'library_projection_payload_invalid', 'The staged Library projection is not valid JSON.', array( 'status' => 409 ) );
		}
		$track = $this->staged_track_for_version( $payload, $video_id );
		if ( ! is_array( $track ) || ! in_array( sanitize_key( $track['role'] ?? '' ), array( 'main', 'dub' ), true ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', "Deferred caption video version {$video_id} is no longer on a staged main/dub audio track.", array( 'status' => 409 ) );
		}
		$sibling_ids = array();
		foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
			if ( 'ready' !== ( $source['readiness_status'] ?? '' ) || empty( $source['library_version_id'] ) ) {
				continue;
			}
			if ( (int) $source['library_version_id'] === $video_id ) {
				continue;
			}
			$sibling_ids[] = (int) $source['library_version_id'];
		}
		$siblings = null === $admitted_rows ? ( $sibling_ids ? $this->rows_by_ids( $this->table( 'item_versions' ), $sibling_ids ) : array() ) : array_intersect_key( $admitted_rows, array_flip( $sibling_ids ) );
		if ( is_wp_error( $siblings ) ) {
			return $siblings;
		}
		foreach ( $siblings as $sibling ) {
			if ( $this->is_deferred_native_video( $sibling ) ) {
				return true;
			}
		}
		return new WP_Error( 'library_projection_deferred_delivery_unavailable', "The staged audio track for video version {$video_id} has no verified non-YouTube native playable source.", array( 'status' => 409 ) );
	}
	/**
	 * Map staged audio-track IDs to native proof. Each course/syllabus
	 * main/dub track must prove its own non-YouTube sibling; tracks never
	 * borrow each other's sources. Attachment-entity mains are documents,
	 * not audio, and stay outside this map.
	 *
	 * @param array<array-key,mixed> $payload Decoded snapshot with raw cells.
	 * @param array<int,RawRecord>   $versions_by_id Versions by id.
	 * @return array<int,true>
	 */
	private function deferred_native_track_map( array $payload, array $versions_by_id ) {
		$map = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			if ( ! in_array( sanitize_key( $track['role'] ?? '' ), array( 'main', 'dub' ), true ) ) {
				continue;
			}
			if ( ! in_array( sanitize_key( $track['entity_type'] ?? '' ), array( 'course', 'syllabus' ), true ) ) {
				continue;
			}
			foreach ( $this->rows( $track['sources'] ?? array() ) as $source ) {
				if ( 'ready' !== ( $source['readiness_status'] ?? '' ) || empty( $source['library_version_id'] ) ) {
					continue;
				}
				if ( $this->is_deferred_native_video( $versions_by_id[ (int) $source['library_version_id'] ] ?? null ) ) {
					$map[ (int) ( $track['id'] ?? 0 ) ] = true;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * One chosen ready source per ready subtitle track, mirroring the
	 * caption-requirements default-first choice so the gate and the fan-out
	 * prove the same bytes.
	 *
	 * @param array<array-key,mixed> $payload Decoded snapshot with raw cells.
	 * @return list<array{track:RawRecord,source:RawRecord}>
	 */
	private function deferred_subtitle_choices( array $payload ) {
		$choices = array();
		foreach ( $this->rows( $payload['media_tracks'] ?? array() ) as $track ) {
			if ( 'ready' !== ( $track['readiness_status'] ?? '' ) ) {
				continue;
			}
			if ( 'subtitle' !== sanitize_key( $track['role'] ?? '' ) ) {
				continue;
			}
			$ready_sources = array_values(
				array_filter(
					$this->rows( $track['sources'] ?? array() ),
					function ( $source ) {
						return 'ready' === ( $source['readiness_status'] ?? '' ) && ! empty( $source['library_version_id'] );
					}
				)
			);
			usort(
				$ready_sources,
				function ( $left, $right ) {
					$left_default  = ! empty( $left['is_default'] ) || ! empty( $left['is_primary'] );
					$right_default = ! empty( $right['is_default'] ) || ! empty( $right['is_primary'] );
					if ( $left_default !== $right_default ) {
						return $left_default ? -1 : 1;
					}
					$left_order  = (int) ( $left['sort_order'] ?? $left['id'] ?? $left['library_version_id'] );
					$right_order = (int) ( $right['sort_order'] ?? $right['id'] ?? $right['library_version_id'] );
					return $left_order <=> $right_order;
				}
			);
			if ( $ready_sources ) {
				$choices[] = array(
					'track'  => $track,
					'source' => reset( $ready_sources ),
				);
			}
		}
		return $choices;
	}

	/**
	 * Resolve the immutable physical-file digest for one chosen subtitle
	 * source, never a translation dependency. Mirrors subtitle_content_hash.
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param mixed                  $version Version.
	 * @return string|WP_Error
	 */
	private function subtitle_choice_digest( array $source, $version ) {
		return Free_Library_LMS_Caption_WebVTT::choice_digest( $source, $version );
	}

	/**
	 * Physical proof for one canonical local subtitle version: resolve the
	 * protected local path only (never Drive/network), bounded-read the
	 * file, and verify UTF-8 WebVTT shape plus the exact staged digest. A
	 * metadata-only checksum cannot detect a missing or corrupt local file,
	 * so this runs inside the promotion gate before the graph commits.
	 *
	 * @param mixed  $version Version.
	 * @param string $expected_hash Expected hash.
	 * @return true|WP_Error
	 */
	private function verify_deferred_local_vtt_bytes( $version, $expected_hash ) {
		$expected = strtolower( trim( (string) $expected_hash ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'A deferred subtitle has no valid source digest.', array( 'status' => 409 ) );
		}
		$reference = (string) ( $version['source_value'] ?? '' );
		if ( str_starts_with( $reference, 'bucket://' ) ) {
			$content = ( new Free_Library_Bucket_Storage() )->read( $reference, 0, self::CAPTION_SUBTITLE_BYTE_LIMIT + 1 );
			if ( is_wp_error( $content ) ) {
				return 'library_file_missing' === $content->get_error_code()
					? new WP_Error( 'library_projection_deferred_delivery_unavailable', 'The canonical local subtitle file is missing or unreadable.', array( 'status' => 409 ) )
					: new WP_Error( 'library_projection_deferred_delivery_unavailable', 'The canonical subtitle store is unavailable for physical verification.', array( 'status' => 503 ) );
			}
		} else {
			$content = $this->read_deferred_local_vtt( $reference );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
		}
		if ( ! is_string( $content ) || '' === $content || strlen( $content ) > self::CAPTION_SUBTITLE_BYTE_LIMIT ) {
			return new WP_Error( 'library_projection_caption_not_vtt', 'The canonical subtitle is not a UTF-8 WebVTT file.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( $expected, hash( 'sha256', $content ) ) ) {
			return new WP_Error( 'library_projection_caption_source_changed', 'The canonical local subtitle bytes do not match the staged digest.', array( 'status' => 409 ) );
		}
		$without_bom = preg_replace( '/^\xEF\xBB\xBF/', '', $content );
		if ( ! preg_match( '//u', $content ) || ! is_string( $without_bom ) || 0 !== strpos( ltrim( $without_bom ), 'WEBVTT' ) ) {
			return new WP_Error( 'library_projection_caption_not_vtt', 'The canonical subtitle is not a UTF-8 WebVTT file.', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * The first bytes of a canonical subtitle on this server.
	 *
	 * @param string $reference Stored reference.
	 * @return string|false|WP_Error
	 */
	private function read_deferred_local_vtt( string $reference ) {
		$storage = $this->local_storage();
		if ( ! $storage || ! method_exists( $storage, 'get_path' ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'The canonical subtitle store is unavailable for physical verification.', array( 'status' => 503 ) );
		}
		try {
			$path = $storage->get_path( $reference );
		} catch ( Throwable $error ) {
			return new WP_Error( 'library_projection_caption_source_unavailable', 'The canonical WebVTT source is unavailable.', array( 'status' => 409 ) );
		}
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'The canonical local subtitle file is missing or unreadable.', array( 'status' => 409 ) );
		}
		return @file_get_contents( $path, false, null, 0, self::CAPTION_SUBTITLE_BYTE_LIMIT + 1 );
	}

	/**
	 * Prove canonical subtitle metadata using optional retained current rows.
	 *
	 * @param array<array-key,mixed>    $requirement Captured caption pair.
	 * @param array<int,RawRecord>|null $admitted_rows Retained standalone version records.
	 * @return true|WP_Error
	 */
	private function assert_deferred_subtitle_rows( array $requirement, $admitted_rows = null ) {
		$subtitle_id = (int) ( $requirement['subtitle_version_id'] ?? 0 );
		if ( $subtitle_id < 1 ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'A deferred caption pair is missing its subtitle version reference.', array( 'status' => 409 ) );
		}
		$rows = null === $admitted_rows ? $this->rows_by_ids( $this->table( 'item_versions' ), array( $subtitle_id ) ) : $admitted_rows;
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$subtitle = $rows[ $subtitle_id ] ?? null;
		if ( null !== $admitted_rows && ( ! is_array( $subtitle ) || ( ! is_int( $subtitle['item_id'] ?? null ) && ! is_string( $subtitle['item_id'] ?? null ) ) || (string) (int) $subtitle['item_id'] !== (string) $subtitle['item_id'] || ! is_string( $subtitle['version_role'] ?? null ) || ! is_string( $subtitle['file_type'] ?? null ) || ! is_string( $subtitle['language_code'] ?? null ) || ! is_string( $subtitle['timeline_group'] ?? null ) || ! is_string( $subtitle['source_hash'] ?? null ) ) ) {
			return $this->published_caption_source_changed();
		}
		if ( null !== $admitted_rows && ( (int) $subtitle['item_id'] < 0 || ( $subtitle['source_type'] ?? null ) !== ( $requirement['subtitle_source_type'] ?? null ) || ( $subtitle['source_value'] ?? null ) !== ( $requirement['subtitle_source_value'] ?? null ) ) ) {
			return $this->published_caption_source_changed();
		}
		if ( ! $this->is_deferred_canonical_subtitle( $subtitle, $requirement['source_hash'] ?? '' ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', "Deferred caption subtitle version {$subtitle_id} is not a canonical local WebVTT matching the staged digest.", array( 'status' => 409 ) );
		}
		$timeline          = sanitize_key( $subtitle['timeline_group'] ?? 'original' );
		$timeline          = $timeline ? $timeline : 'original';
		$expected_timeline = sanitize_key( $requirement['timeline_group'] ?? 'original' );
		$expected_timeline = $expected_timeline ? $expected_timeline : 'original';
		if ( $expected_timeline !== $timeline ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', "Deferred caption version {$subtitle_id} is on the wrong timeline.", array( 'status' => 409 ) );
		}
		if ( $this->language( $subtitle['language_code'] ?? 'und', 'und' ) !== $this->language( $requirement['language_code'] ?? 'und', 'und' ) ) {
			return new WP_Error( 'library_projection_deferred_delivery_unavailable', "Deferred caption version {$subtitle_id} is for the wrong language.", array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Check actual canonical bytes against verified owner video duration.
	 * This deferred insertion guard never gates native playback/publication.
	 *
	 * @param mixed               $youtube Optional provider adapter.
	 * @param array<string,mixed> $requirement Immutable pair.
	 * @param string              $path Hash-guarded private canonical bytes.
	 * @return true|WP_Error
	 */
	private function assert_primary_caption_bounds( $youtube, array $requirement, string $path ) {
		$bytes = @file_get_contents( $path, false, null, 0, self::CAPTION_SUBTITLE_BYTE_LIMIT + 1 );
		if ( ! is_string( $bytes ) || strlen( $bytes ) > self::CAPTION_SUBTITLE_BYTE_LIMIT || ! hash_equals( (string) $requirement['source_hash'], hash( 'sha256', $bytes ) ) ) {
			return new WP_Error( 'library_projection_caption_source_changed', 'The canonical caption bytes changed before duration verification.', array( 'status' => 409 ) );
		}
		$cue_end = $this->canonical_caption_end_ms( $bytes );
		if ( is_wp_error( $cue_end ) ) {
			return $cue_end;
		}
		$rows = $this->rows_by_ids( $this->table( 'item_versions' ), array( (int) $requirement['youtube_video_version_id'] ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$video = $rows[ (int) $requirement['youtube_video_version_id'] ] ?? null;
		if ( ! is_array( $video ) || 'youtube' !== ( $video['source_type'] ?? null ) || ( $video['source_value'] ?? null ) !== $requirement['youtube_video_id'] ) {
			return new WP_Error( 'caption_duration_evidence_unavailable', 'The destination video identity changed; retry caption delivery.', array( 'status' => 409 ) );
		}
		$metadata = json_decode( (string) ( $video['source_metadata'] ?? '' ), true );
		$proof    = $metadata['youtube_upload_attestation'] ?? null;
		$duration = is_array( $proof ) && ( $proof['video_id'] ?? null ) === $requirement['youtube_video_id'] && ( $proof['verification_basis'] ?? null ) === 'authenticated_owner_metadata' && ! empty( $proof['checked_at'] ) ? ( $proof['duration_ms'] ?? null ) : null;
		if ( ! is_int( $duration ) || $duration <= 0 ) {
			if ( ! is_object( $youtube ) || ! method_exists( $youtube, 'get_uploaded_video_descriptor' ) || ! method_exists( $youtube, 'get_authenticated_channel_id' ) ) {
				return new WP_Error( 'caption_duration_evidence_unavailable', 'Verify the destination video duration before retrying caption delivery.', array( 'status' => 409 ) );
			}
			$channel = $youtube->get_authenticated_channel_id();
			if ( is_wp_error( $channel ) ) {
				return $channel;
			}
			$descriptor = $youtube->get_uploaded_video_descriptor( (string) $requirement['youtube_video_id'] );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			}
			if ( ! is_string( $channel ) || '' === $channel || ! is_array( $descriptor ) || ( $descriptor['video_id'] ?? null ) !== $requirement['youtube_video_id'] || ( $descriptor['channel_id'] ?? null ) !== $channel || 'processed' !== ( $descriptor['upload_status'] ?? null ) || ( ! empty( $descriptor['processing_details_present'] ) && 'succeeded' !== ( $descriptor['processing_status'] ?? null ) ) ) {
				return new WP_Error( 'caption_duration_evidence_unavailable', 'YouTube did not supply successful owner duration evidence; retry after video processing.', array( 'status' => 409 ) );
			}
			$duration = $descriptor['duration_ms'] ?? null;
		}
		if ( ! is_int( $duration ) || $duration <= 0 ) {
			return new WP_Error( 'caption_duration_evidence_unavailable', 'A positive destination duration is required before caption insertion.', array( 'status' => 409 ) );
		}
		if ( $cue_end > $duration ) {
			return new WP_Error(
				'caption_timeline_bounds_invalid',
				'The canonical caption extends beyond the destination video; supply aligned captions before retrying.',
				array(
					'status'             => 409,
					'cue_end_ms'         => $cue_end,
					'duration_ms'        => $duration,
					'verification_basis' => 'canonical_cue_bounds_against_owner_duration',
					'alignment_basis'    => 'declared_timeline_group',
				)
			);
		}
		return true;
	}

	/**
	 * Parse only canonical WebVTT; preserve bytes and reject malformed cues.
	 *
	 * @param string $bytes Canonical source after digest verification.
	 * @return int|WP_Error Maximum cue end in milliseconds.
	 */
	private function canonical_caption_end_ms( string $bytes ) {
		return Free_Library_LMS_Caption_WebVTT::max_cue_end_ms( $bytes );
	}

	/**
	 * Prepare or resume ONE published caption candidate.
	 *
	 * New deferred candidates upload directly public (is_draft=false). Saved
	 * candidates are resumed by ID and only activated when still draft; they
	 * are never reuploaded. Quota/rate failures preserve the saga candidate
	 * for the host's retry; stale-revision and lease failures abort before
	 * the next provider mutation.
	 *
	 * The deferred twin of prepare_provider_caption_candidate(); the legacy
	 * path is frozen by ADR-0068 decision 1, so a shared fix must be made
	 * deliberately in both.
	 *
	 * @param mixed                       $youtube Raw optional provider dependency.
	 * @param array<array-key,mixed>      $requirement Requirement.
	 * @param array<array-key,mixed>      $saga Saga.
	 * @param array<array-key,mixed>|null $track_cache Optional cache with raw provider values.
	 * @param mixed                       $lease_guard Raw optional host lease proof, checked before provider mutations.
	 * @param int                         $course_id Course identity.
	 * @param int                         $revision_id Revision identity.
	 * @param-out RawRecord $track_cache Normalized output on every return.
	 * @return true|WP_Error
	 */
	private function prepare_published_caption_candidate( $youtube, array $requirement, array $saga, ?array &$track_cache = null, $lease_guard = null, $course_id = 0, $revision_id = 0 ) {
		if ( ! is_array( $track_cache ) ) {
			$track_cache = array();
		}
		$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
		if ( is_wp_error( $tracks ) ) {
			return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $tracks ) );
		}
		$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga );
		if ( is_wp_error( $track ) ) {
			return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $track ) );
		}

		if ( is_array( $track ) ) {
			if ( empty( $saga['candidate_caption_id'] ) ) {
				$saved = $this->update_caption_saga(
					(int) $saga['id'],
					array(
						'candidate_caption_id' => sanitize_text_field( $track['id'] ),
						'saga_status'          => 'syncing',
						'provider_status'      => sanitize_key( $track['status'] ?? '' ),
						'date_uploaded'        => current_time( 'mysql', true ),
						'last_error'           => null,
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$saga['candidate_caption_id'] = (string) $track['id'];
			}
		} else {
			if ( ! empty( $saga['candidate_caption_id'] ) ) {
				return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_caption_candidate_missing', 'The persisted deterministic caption candidate is missing from YouTube.', array( 'status' => 409 ) ) );
			}
			// NEW deferred candidate: insert directly public and skip the
			// draft-then-activate round trip entirely.
			if ( ! method_exists( $youtube, 'upload_subtitle_track' ) ) {
				return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot upload staged captions.', array( 'status' => 503 ) ) );
			}
			$fresh = $this->assert_current_promoted_revision( (int) $course_id, (int) $revision_id );
			if ( is_wp_error( $fresh ) ) {
				return $this->fail_caption_saga( $saga, $fresh );
			}
			$lease = $this->check_deferred_lease( $lease_guard, (int) $course_id, (int) $revision_id );
			if ( is_wp_error( $lease ) ) {
				return $this->fail_caption_saga( $saga, $lease );
			}
			$cleanup = false;
			$path    = $this->resolve_caption_path( $requirement, $cleanup );
			if ( is_wp_error( $path ) ) {
				return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $path ) );
			}
			if ( 'primary' === ( $requirement['caption_delivery_policy'] ?? 'all' ) ) {
				try {
					$bounds = $this->assert_primary_caption_bounds( $youtube, $requirement, $path );
				} catch ( Throwable $error ) {
					$bounds = new WP_Error( 'caption_duration_evidence_unavailable', 'Destination duration verification failed; retry caption delivery.', array( 'status' => 503 ) );
				}
				if ( is_wp_error( $bounds ) ) {
					if ( $cleanup && is_file( $path ) ) {
						@unlink( $path );
					}
					return $this->fail_caption_saga( $saga, $bounds );
				}
				$fresh = $this->assert_current_promoted_revision( (int) $course_id, (int) $revision_id );
				$lease = $this->check_deferred_lease( $lease_guard, (int) $course_id, (int) $revision_id );
				if ( is_wp_error( $fresh ) || is_wp_error( $lease ) ) {
					if ( $cleanup && is_file( $path ) ) {
						@unlink( $path );
					}
					return $this->fail_caption_saga( $saga, is_wp_error( $fresh ) ? $fresh : $lease );
				}
			}

			try {
				$uploaded = $youtube->upload_subtitle_track(
					(string) $requirement['youtube_video_id'],
					$path,
					(string) $requirement['youtube_code'],
					(string) $requirement['candidate_name'],
					false
				);
			} catch ( Throwable $error ) {
				$uploaded = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) );
			}
			if ( $cleanup && is_file( $path ) ) {
				@unlink( $path );
			}

			if ( is_wp_error( $uploaded ) && $this->provider_conflict( $uploaded ) ) {
				unset( $track_cache[ (string) $requirement['youtube_video_id'] ] );
				$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
				if ( is_wp_error( $tracks ) ) {
					return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $tracks ) );
				}
				$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga, true );
				if ( is_wp_error( $track ) ) {
					return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $track ) );
				}
			} elseif ( is_wp_error( $uploaded ) ) {
				return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $uploaded ) );
			} else {
				$caption_id = is_scalar( $uploaded ) ? trim( (string) $uploaded ) : '';
				if ( ! $caption_id ) {
					return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_caption_id_missing', 'YouTube did not return the candidate caption ID.', array( 'status' => 502 ) ) );
				}
				$saved = $this->update_caption_saga(
					(int) $saga['id'],
					array(
						'candidate_caption_id' => sanitize_text_field( $caption_id ),
						'saga_status'          => 'syncing',
						'provider_status'      => 'syncing',
						'date_uploaded'        => current_time( 'mysql', true ),
						'last_error'           => null,
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$saga['candidate_caption_id'] = $caption_id;
				unset( $track_cache[ (string) $requirement['youtube_video_id'] ] );
				$tracks = $this->provider_caption_tracks( $youtube, $requirement, $track_cache );
				if ( is_wp_error( $tracks ) ) {
					return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $tracks ) );
				}
				$track = $this->find_provider_caption_candidate( $tracks, $requirement, $saga );
				if ( is_wp_error( $track ) ) {
					return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $track ) );
				}
			}
			if ( ! is_array( $track ) ) {
				return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_caption_candidate_missing', 'The deterministic caption candidate is not visible from YouTube yet.', array( 'status' => 409 ) ) );
			}
		}

		$provider_status = sanitize_key( $track['status'] ?? '' );
		if ( 'failed' === $provider_status ) {
			$reason = trim( (string) ( $track['failure_reason'] ?? '' ) );
			$reason = $reason ? $reason : 'YouTube rejected the caption candidate.';
			$error  = new WP_Error(
				'library_projection_caption_provider_failed',
				$reason,
				array(
					'status'          => 502,
					'provider'        => 'youtube',
					'provider_status' => 'failed',
					'retryable'       => false,
				)
			);
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'failed',
					'provider_status' => 'failed',
					'last_error'      => $reason,
				)
			);
			return $error;
		}
		if ( 'syncing' === $provider_status ) {
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'syncing',
					'provider_status' => 'syncing',
					'last_error'      => null,
				)
			);
			return new WP_Error(
				'library_projection_caption_provider_syncing',
				'YouTube is still processing the caption candidate; retry status polling without reuploading.',
				array(
					'status'          => 409,
					'provider'        => 'youtube',
					'provider_status' => 'syncing',
					'retryable'       => true,
				)
			);
		}
		if ( 'serving' !== $provider_status ) {
			$message = 'YouTube returned an unsupported caption status: ' . ( $provider_status ? $provider_status : 'unknown' ) . '.';
			$this->update_caption_saga(
				(int) $saga['id'],
				array(
					'saga_status'     => 'pending',
					'provider_status' => $provider_status,
					'last_error'      => $message,
				)
			);
			return new WP_Error(
				'library_projection_caption_provider_pending',
				$message,
				array(
					'status'          => 409,
					'provider'        => 'youtube',
					'provider_status' => $provider_status,
					'retryable'       => true,
				)
			);
		}
		if ( ! empty( $track['is_draft'] ) ) {
			// Resume path: only still-draft candidates pay for activation.
			if ( ! method_exists( $youtube, 'set_subtitle_track_draft' ) ) {
				return $this->fail_caption_saga( $saga, new WP_Error( 'library_projection_youtube_api_incompatible', 'The YouTube adapter cannot activate staged captions.', array( 'status' => 503 ) ) );
			}
			$fresh = $this->assert_current_promoted_revision( (int) $course_id, (int) $revision_id );
			if ( is_wp_error( $fresh ) ) {
				return $this->fail_caption_saga( $saga, $fresh );
			}
			$lease = $this->check_deferred_lease( $lease_guard, (int) $course_id, (int) $revision_id );
			if ( is_wp_error( $lease ) ) {
				return $this->fail_caption_saga( $saga, $lease );
			}
			try {
				$activated = $youtube->set_subtitle_track_draft( (string) $track['id'], false ); } catch ( Throwable $error ) {
				$activated = new WP_Error( 'library_projection_caption_provider_exception', 'The YouTube caption provider request failed.', array( 'status' => 502 ) ); }
				if ( is_wp_error( $activated ) ) {
					return $this->fail_caption_saga( $saga, $this->normalize_caption_provider_error( $activated ) );
				}
		}
		$saved = $this->update_caption_saga(
			(int) $saga['id'],
			array(
				'candidate_caption_id' => sanitize_text_field( $track['id'] ),
				'saga_status'          => 'activated',
				'provider_status'      => 'serving',
				'last_error'           => null,
				'date_uploaded'        => $saga['date_uploaded'] ?? current_time( 'mysql', true ),
				'date_activated'       => current_time( 'mysql', true ),
			)
		);
		return is_wp_error( $saved ) ? $saved : true;
	}

	/**
	 * Preserve structured provider error data end to end.
	 *
	 * The YouTube adapter already classifies quota/rate/auth/transient
	 * failures (codes youtube_quota_exceeded / youtube_rate_limited /
	 * not_authorized with provider/reason/quota_kind/retryable/retry_at
	 * data). Pass that contract through untouched so the host can schedule
	 * retries. Legacy error shapes without data are sniffed for known
	 * provider reasons and classified the same way when the adapter
	 * classifier is available. Auth failures additionally carry
	 * auth_kind=permanent (deleted/disabled account: operator action) or
	 * auth_kind=stale (expired/revoked token: reconnect then retry).
	 *
	 * @param WP_Error $error Observed provider failure.
	 * @return WP_Error The same or a classified error, never a success.
	 */
	private function normalize_caption_provider_error( WP_Error $error ) {
		return Free_Library_LMS_Caption_Provider::normalize_error( $error );
	}

	/**
	 * Structured YouTube authorization failure without a provider call.
	 *
	 * @param mixed $youtube Raw optional provider dependency.
	 * @return WP_Error
	 */
	private function youtube_auth_error( $youtube ) {
		return Free_Library_LMS_Caption_Provider::auth_error( $youtube );
	}

	/**
	 * Format only the stage identities while preserving raw database and JSON cells.
	 *
	 * @param array<array-key,mixed> $row Row.
	 * @return array{id:int,lms_course_id:int,lms_revision_id:int,expected_active_revision_id:int,root_item_id:int,projection_state:mixed,checksum:mixed,date_validated:mixed,date_promoted:mixed,result_map?:mixed,error?:array{code:mixed,message:mixed}}
	 */
	private function format_stage( array $row ) {
		$result = array(
			'id'                          => (int) $row['id'],
			'lms_course_id'               => (int) $row['lms_course_id'],
			'lms_revision_id'             => (int) $row['lms_revision_id'],
			'expected_active_revision_id' => (int) $row['expected_active_revision_id'],
			'root_item_id'                => (int) $row['root_item_id'],
			'projection_state'            => $row['projection_state'],
			'checksum'                    => $row['checksum'],
			'date_validated'              => $row['date_validated'],
			'date_promoted'               => $row['date_promoted'],
		);
		if ( ! empty( $row['result_map'] ) ) {
			$result['result_map'] = json_decode( $row['result_map'], true );
		}
		if ( ! empty( $row['error_code'] ) ) {
			$result['error'] = array(
				'code'    => $row['error_code'],
				'message' => $row['error_message'],
			);
		}
		return $result;
	}

	/**
	 * Decode the stored raw result map or construct the fallback mapping.
	 *
	 * @param array<array-key,mixed> $stage Stage.
	 * @return RawRecord
	 */
	private function decode_result_map( array $stage ) {
		$result = json_decode( (string) ( $stage['result_map'] ?? '' ), true );
		return is_array( $result ) ? $result : array(
			'root_item_id'         => (int) $stage['root_item_id'],
			'projection_mode'      => 'owned',
			'entities'             => array(),
			'media_track_versions' => array(),
		);
	}

	/**
	 * Build a finite database failure with the supplied code and message.
	 *
	 * @param string $code Code.
	 * @param string $fallback Fallback.
	 * @return WP_Error
	 */
	private function database_error( $code, $fallback ) {
		return new WP_Error( $code, $fallback, array( 'status' => 500 ) );
	}
}
