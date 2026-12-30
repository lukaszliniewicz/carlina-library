<?php
/**
 * Private, bounded journal for the setup-adoption saga.
 *
 * This bounded journal owns preview/status and the separately confirmed
 * visibility stage.  It uses a dedicated
 * non-autoloaded option and a byte-exact compare-and-swap because WordPress
 * does not provide an option-level CAS primitive.  The journal is not a
 * generic option writer and never exposes its raw representation to REST.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private journal owner for exact option-byte transitions and validated readback.
 *
 * @phpstan-type RawRow array{exists:bool,raw:string|null}
 * @phpstan-type JournalState array{schema_version:int,revision:int,active:array<string,mixed>|null,summaries:list<array<string,mixed>>}
 */
final class Free_Library_Setup_Adoption_Journal {
	const OPTION_NAME            = 'free_library_setup_adoption_journal';
	const SCHEMA_VERSION         = 1;
	const MAX_TERMINAL_SUMMARIES = 20;

	/**
	 * Read the journal without creating a row or using the WordPress option
	 * API.  An absent option is the valid empty journal at revision zero;
	 * empty or malformed rows fail closed instead of being normalized on GET.
	 *
	 * @return JournalState|WP_Error
	 */
	public static function read() {
		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		if ( ! $row['exists'] ) {
			return self::empty_state();
		}

		$state = self::decode_state( $row['raw'] );
		return is_wp_error( $state ) ? $state : $state;
	}

	/**
	 * Add one active operation, or return an exact existing active retry.
	 * The operation argument is already normalized by the adoption service.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return JournalState|WP_Error
	 */
	public static function create_active( array $operation ) {
		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$current = $row['exists'] ? self::decode_state( $row['raw'] ) : self::empty_state();
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( null !== $current['active'] ) {
			$same_retry = ( (string) ( $operation['plan_fingerprint'] ?? '' ) ) === ( (string) $current['active']['plan_fingerprint'] )
				&& ( (int) ( $operation['expected_setup_revision'] ?? -1 ) ) === ( (int) $current['active']['expected_setup_revision'] );
			if ( $same_retry ) {
				return $current;
			}

			return self::error( 'free_library_setup_adoption_operation_busy', __( 'The setup adoption operation is already in progress.', 'free-library' ), 409 );
		}

		if ( PHP_INT_MAX === $current['revision'] ) {
			return self::error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), 500 );
		}

		$operation['operation_revision'] = $current['revision'] + 1;
		$next                            = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => $operation,
			'summaries'      => $current['summaries'],
		);
		$validated_next                  = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = $row['exists']
			? self::compare_and_swap_update( (string) $row['raw'], $serialized, $operation )
			: self::insert_absent( $serialized, $operation );

		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}
		if ( is_array( $mutation ) ) {
			return $mutation;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), 500 );
		}
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			$winner = self::same_plan_winner( $verified, $operation );
			return is_array( $winner ) || is_wp_error( $winner ) ? $winner : self::unavailable();
		}

		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Replace the active operation through an exact journal/operation CAS.
	 *
	 * The caller supplies a fully validated, redacted operation transition;
	 * this method owns only revision allocation, byte-exact persistence, and
	 * readback.  Compatibility normalization is intentionally in-memory only.
	 *
	 * @param int                 $expected_journal_revision Exact journal revision required by this transition.
	 * @param int                 $expected_operation_revision Exact active-operation revision required by this transition.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return JournalState|WP_Error
	 */
	public static function update_active( int $expected_journal_revision, int $expected_operation_revision, array $operation ) {
		if ( $expected_journal_revision < 1 || $expected_operation_revision < 1 ) {
			return self::error( 'free_library_setup_adoption_journal_revision_conflict', __( 'The setup adoption journal changed. Reload and try again.', 'free-library' ), 409 );
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) || empty( $row['exists'] ) ) {
			return self::error( 'free_library_setup_adoption_journal_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), 500 );
		}
		$current = self::decode_state( $row['raw'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['revision'] !== $expected_journal_revision || null === $current['active'] || $current['active']['operation_revision'] !== $expected_operation_revision || ( $operation['operation_id'] ?? null ) !== ( $current['active']['operation_id'] ) ) {
			return self::error( 'free_library_setup_adoption_journal_revision_conflict', __( 'The setup adoption journal changed. Reload and try again.', 'free-library' ), 409 );
		}
		if ( PHP_INT_MAX === $current['revision'] || PHP_INT_MAX === $current['active']['operation_revision'] ) {
			return self::unavailable();
		}

		$operation['operation_revision'] = $current['active']['operation_revision'] + 1;
		$next                            = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => $operation,
			'summaries'      => $current['summaries'],
		);
		$validated_next                  = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = self::compare_and_swap_update( (string) $row['raw'], $serialized, $operation );
		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}
		if ( is_array( $mutation ) ) {
			// A coherent same-plan winner already advanced the journal; this
			// caller lost the CAS and must reload rather than report 500.
			return self::revision_conflict();
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) || ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			return self::unavailable();
		}
		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Archive one active operation after the service has positively proved a
	 * finite drift condition.
	 *
	 * This is deliberately a separate CAS path from update_active().  A
	 * recovery request must never be treated as a same-plan retry: the active
	 * operation is removed and a redacted terminal summary is appended in one
	 * byte-exact journal transition.
	 *
	 * @param int    $expected_journal_revision Exact journal revision required by this transition.
	 * @param int    $expected_operation_revision Exact active-operation revision required by this transition.
	 * @param string $operation_id Opaque identity selecting the adoption operation.
	 * @param string $plan_fingerprint Canonical fingerprint binding the selected declarative plan.
	 * @param string $reason_code Server-proved finite drift reason used for archival.
	 * @return JournalState|WP_Error
	 */
	public static function archive_drifted( int $expected_journal_revision, int $expected_operation_revision, string $operation_id, string $plan_fingerprint, string $reason_code ) {
		if ( $expected_journal_revision < 1 || $expected_operation_revision < 1 || ! preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $operation_id ) || ! preg_match( '/^[a-f0-9]{64}$/', $plan_fingerprint ) || ! in_array( $reason_code, array( 'state_drifted', 'option_precondition_conflict', 'rollback_drifted', 'catalogue_page_drifted', 'catalogue_page_rollback_drifted', 'catalogue_page_unresolved', 'role_capability_drifted' ), true ) ) {
			return self::error( 'free_library_setup_adoption_journal_revision_conflict', __( 'The setup adoption journal changed. Reload and try again.', 'free-library' ), 409 );
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) || empty( $row['exists'] ) ) {
			return self::unavailable();
		}
		$current = self::decode_state( $row['raw'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['revision'] !== $expected_journal_revision || null === $current['active'] || $current['active']['operation_revision'] !== $expected_operation_revision || $current['active']['operation_id'] !== $operation_id || $current['active']['plan_fingerprint'] !== $plan_fingerprint ) {
			return self::revision_conflict();
		}
		if ( PHP_INT_MAX === $current['revision'] || PHP_INT_MAX === $current['active']['operation_revision'] ) {
			return self::unavailable();
		}

		$summary   = array(
			'before_fingerprint' => $current['active']['before_fingerprint'],
			'operation_id'       => $current['active']['operation_id'],
			'operation_revision' => $current['active']['operation_revision'] + 1,
			'plan_fingerprint'   => $current['active']['plan_fingerprint'],
			'preset_id'          => $current['active']['preset_id'],
			'reason_codes'       => array( $reason_code ),
			'status'             => 'drifted',
			'target_fingerprint' => $current['active']['target_fingerprint'],
		);
		$summaries = array_merge( $current['summaries'], array( $summary ) );
		if ( count( $summaries ) > self::MAX_TERMINAL_SUMMARIES ) {
			$summaries = array_slice( $summaries, -self::MAX_TERMINAL_SUMMARIES );
		}
		$next           = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => null,
			'summaries'      => $summaries,
		);
		$validated_next = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = self::compare_and_swap_archive( (string) $row['raw'], $serialized );
		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::unavailable();
		}
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			$winner = self::decode_state( $verified['raw'] ?? null );
			return is_wp_error( $winner ) ? self::unavailable() : self::revision_conflict();
		}
		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Finalize one server-proved active operation into a redacted terminal
	 * summary.  This is intentionally a dedicated CAS path: callers cannot
	 * use the ordinary active-operation writer to choose a terminal status.
	 *
	 * @param int    $expected_journal_revision Exact journal revision required by this transition.
	 * @param int    $expected_operation_revision Exact active-operation revision required by this transition.
	 * @param string $operation_id Opaque identity selecting the adoption operation.
	 * @param string $plan_fingerprint Canonical fingerprint binding the selected declarative plan.
	 * @param string $status Finite status selected for comparison, mutation or error reporting.
	 * @return JournalState|WP_Error
	 */
	public static function finalize( int $expected_journal_revision, int $expected_operation_revision, string $operation_id, string $plan_fingerprint, string $status ) {
		if ( $expected_journal_revision < 1 || $expected_operation_revision < 1 || ! preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $operation_id ) || ! preg_match( '/^[a-f0-9]{64}$/', $plan_fingerprint ) || ! in_array( $status, array( 'verified', 'rolled_back' ), true ) ) {
			return self::revision_conflict();
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) || empty( $row['exists'] ) ) {
			return self::unavailable();
		}
		$current = self::decode_state( $row['raw'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['revision'] !== $expected_journal_revision || null === $current['active'] || $current['active']['operation_revision'] !== $expected_operation_revision || $current['active']['operation_id'] !== $operation_id || $current['active']['plan_fingerprint'] !== $plan_fingerprint ) {
			return self::revision_conflict();
		}
		if ( PHP_INT_MAX === $current['revision'] || PHP_INT_MAX === $current['active']['operation_revision'] ) {
			return self::unavailable();
		}

		$summary   = array(
			'before_fingerprint' => $current['active']['before_fingerprint'],
			'operation_id'       => $current['active']['operation_id'],
			'operation_revision' => $current['active']['operation_revision'] + 1,
			'plan_fingerprint'   => $current['active']['plan_fingerprint'],
			'preset_id'          => $current['active']['preset_id'],
			'reason_codes'       => $current['active']['reason_codes'],
			'status'             => $status,
			'target_fingerprint' => $current['active']['target_fingerprint'],
		);
		$summaries = array_merge( $current['summaries'], array( $summary ) );
		if ( count( $summaries ) > self::MAX_TERMINAL_SUMMARIES ) {
			$summaries = array_slice( $summaries, -self::MAX_TERMINAL_SUMMARIES );
		}
		$next           = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => null,
			'summaries'      => $summaries,
		);
		$validated_next = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = self::compare_and_swap_archive( (string) $row['raw'], $serialized );
		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::unavailable();
		}
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			$winner = self::decode_state( $verified['raw'] ?? null );
			return is_wp_error( $winner ) ? self::unavailable() : self::revision_conflict();
		}
		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Archive one active operation that has no applied stage.
	 *
	 * This is a dedicated CAS path like archive_drifted(): the active operation
	 * is removed and one terminal summary with status `abandoned` is appended.
	 * The service proves the no-applied-stage precondition while holding the
	 * operation lock; the journal owns only the exact revision transition.
	 *
	 * @param int    $expected_journal_revision Exact journal revision required by this transition.
	 * @param int    $expected_operation_revision Exact active-operation revision required by this transition.
	 * @param string $operation_id Opaque identity selecting the adoption operation.
	 * @param string $plan_fingerprint Canonical fingerprint binding the selected declarative plan.
	 * @return JournalState|WP_Error
	 */
	public static function abandon( int $expected_journal_revision, int $expected_operation_revision, string $operation_id, string $plan_fingerprint ) {
		if ( $expected_journal_revision < 1 || $expected_operation_revision < 1 || ! preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $operation_id ) || ! preg_match( '/^[a-f0-9]{64}$/', $plan_fingerprint ) ) {
			return self::revision_conflict();
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) || empty( $row['exists'] ) ) {
			return self::unavailable();
		}
		$current = self::decode_state( $row['raw'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['revision'] !== $expected_journal_revision || null === $current['active'] || $current['active']['operation_revision'] !== $expected_operation_revision || $current['active']['operation_id'] !== $operation_id || $current['active']['plan_fingerprint'] !== $plan_fingerprint ) {
			return self::revision_conflict();
		}
		if ( PHP_INT_MAX === $current['revision'] || PHP_INT_MAX === $current['active']['operation_revision'] ) {
			return self::unavailable();
		}

		$summary   = array(
			'before_fingerprint' => $current['active']['before_fingerprint'],
			'operation_id'       => $current['active']['operation_id'],
			'operation_revision' => $current['active']['operation_revision'] + 1,
			'plan_fingerprint'   => $current['active']['plan_fingerprint'],
			'preset_id'          => $current['active']['preset_id'],
			'reason_codes'       => $current['active']['reason_codes'],
			'status'             => 'abandoned',
			'target_fingerprint' => $current['active']['target_fingerprint'],
		);
		$summaries = array_merge( $current['summaries'], array( $summary ) );
		if ( count( $summaries ) > self::MAX_TERMINAL_SUMMARIES ) {
			$summaries = array_slice( $summaries, -self::MAX_TERMINAL_SUMMARIES );
		}
		$next           = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => null,
			'summaries'      => $summaries,
		);
		$validated_next = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = self::compare_and_swap_archive( (string) $row['raw'], $serialized );
		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::unavailable();
		}
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			$winner = self::decode_state( $verified['raw'] ?? null );
			return is_wp_error( $winner ) ? self::unavailable() : self::revision_conflict();
		}
		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Claim an unchanged pending visibility operation before resuming its
	 * external executor.  This has its own CAS recovery path: a concurrent
	 * valid winner must never be mistaken for an idempotent same-plan retry,
	 * because only the request that wins this claim may invoke the executor.
	 *
	 * @param int                 $expected_journal_revision Exact journal revision required by this transition.
	 * @param int                 $expected_operation_revision Exact active-operation revision required by this transition.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return JournalState|WP_Error
	 */
	public static function claim_pending( int $expected_journal_revision, int $expected_operation_revision, array $operation ) {
		if ( $expected_journal_revision < 1 || $expected_operation_revision < 1 || ! in_array( $operation['status'] ?? null, array( 'applying', 'rollback_pending' ), true ) ) {
			return self::revision_conflict();
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) || empty( $row['exists'] ) ) {
			return self::unavailable();
		}
		$current = self::decode_state( $row['raw'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['revision'] !== $expected_journal_revision || null === $current['active'] || $current['active']['operation_revision'] !== $expected_operation_revision || ( $operation['operation_id'] ?? null ) !== ( $current['active']['operation_id'] ) || ( $operation['plan_fingerprint'] ?? null ) !== ( $current['active']['plan_fingerprint'] ) || $current['active']['status'] !== $operation['status'] ) {
			return self::revision_conflict();
		}
		if ( PHP_INT_MAX === $current['revision'] || PHP_INT_MAX === $current['active']['operation_revision'] ) {
			return self::unavailable();
		}

		// Never persist caller-owned fields, even after matching the stable
		// operation identity above.  The journal row is the sole source of
		// truth for the claimed executor checkpoint.
		$operation                       = $current['active'];
		$operation['operation_revision'] = $current['active']['operation_revision'] + 1;
		$next                            = array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $current['revision'] + 1,
			'active'         => $operation,
			'summaries'      => $current['summaries'],
		);
		$validated_next                  = self::validate_state( $next );
		if ( false === $validated_next ) {
			return self::unavailable();
		}
		$serialized = self::serialize_value( $validated_next );
		$mutation   = self::compare_and_swap_claim( (string) $row['raw'], $serialized );
		if ( is_wp_error( $mutation ) ) {
			return $mutation;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::unavailable();
		}
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			$winner = self::decode_state( $verified['raw'] ?? null );
			return is_wp_error( $winner ) ? self::unavailable() : self::revision_conflict();
		}
		$verified_state = self::decode_state( $verified['raw'] );
		return is_wp_error( $verified_state ) ? $verified_state : $verified_state;
	}

	/**
	 * Return the canonical empty journal shape.
	 *
	 * @return JournalState
	 */
	public static function empty_state() {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => 0,
			'active'         => null,
			'summaries'      => array(),
		);
	}

	/**
	 * Read the private option directly while preserving absence and failure distinctions.
	 *
	 * @return RawRow|WP_Error
	 */
	private static function read_raw_row() {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; the option name remains prepared.
			$record = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s LIMIT 1", self::OPTION_NAME ), ARRAY_A );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		if ( self::db_error() ) {
			return self::unavailable();
		}
		if ( null !== $record && ( ! is_array( $record ) || ! array_key_exists( 'option_value', $record ) || ! is_string( $record['option_value'] ) ) ) {
			return self::unavailable();
		}

		return array(
			'exists' => null !== $record,
			'raw'    => null === $record ? null : $record['option_value'],
		);
	}

	/**
	 * Replace exact stored bytes and recover only a coherent same-plan winner.
	 *
	 * @param string              $raw Stored serialized bytes whose exact preimage or shape is required.
	 * @param string              $serialized Intended serialized journal bytes used for write and readback comparison.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return true|JournalState|WP_Error
	 */
	private static function compare_and_swap_update( $raw, $serialized, array $operation ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $serialized, self::OPTION_NAME, $raw ) );
		} catch ( Throwable $exception ) {
			self::invalidate_option_caches();
			return self::unavailable();
		}

		self::invalidate_option_caches();
		if ( false === $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			$winner = self::same_plan_winner( $readback, $operation );
			return is_array( $winner ) || is_wp_error( $winner ) ? $winner : self::unavailable();
		}
		if ( 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			$winner = self::same_plan_winner( $readback, $operation );
			return is_array( $winner ) || is_wp_error( $winner ) ? $winner : self::unavailable();
		}

		return true;
	}

	/**
	 * Persist the terminal recovery state without invoking same-plan retry
	 * recovery.  A valid competing journal state is always a revision
	 * conflict; only an exact readback of the intended terminal state can
	 * resolve an ambiguous SQL result as success.
	 *
	 * @param string $raw Stored serialized bytes whose exact preimage or shape is required.
	 * @param string $serialized Intended serialized journal bytes used for write and readback comparison.
	 * @return true|WP_Error
	 */
	private static function compare_and_swap_archive( $raw, $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $serialized, self::OPTION_NAME, $raw ) );
		} catch ( Throwable $exception ) {
			self::invalidate_option_caches();
			return self::unavailable();
		}

		self::invalidate_option_caches();
		if ( false === $result || 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			if ( is_wp_error( $readback ) || empty( $readback['exists'] ) ) {
				return self::unavailable();
			}
			$state = self::decode_state( $readback['raw'] );
			return is_wp_error( $state ) ? self::unavailable() : self::revision_conflict();
		}

		return true;
	}

	/**
	 * Claim exact stored bytes without adopting a competing executor claim.
	 *
	 * @param string $raw Stored serialized bytes whose exact preimage or shape is required.
	 * @param string $serialized Intended serialized journal bytes used for write and readback comparison.
	 * @return true|WP_Error
	 */
	private static function compare_and_swap_claim( $raw, $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $serialized, self::OPTION_NAME, $raw ) );
		} catch ( Throwable $exception ) {
			self::invalidate_option_caches();
			return self::unavailable();
		}

		self::invalidate_option_caches();
		if ( false === $result || 0 === (int) $result ) {
			$readback = self::read_raw_row();
			// An identical claim written by a concurrent request is byte-for-
			// byte indistinguishable from our own ambiguous SQL result.  It is
			// therefore unsafe for either caller to run the external executor.
			// Leave the durable pending checkpoint for a fresh resume request.
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return self::unavailable();
			}
			if ( is_wp_error( $readback ) || empty( $readback['exists'] ) ) {
				return self::unavailable();
			}
			$state = self::decode_state( $readback['raw'] );
			return is_wp_error( $state ) ? self::unavailable() : self::revision_conflict();
		}

		return true;
	}

	/**
	 * Insert the absent journal and reprove any competing same-plan winner.
	 *
	 * @param string              $serialized Intended serialized journal bytes used for write and readback comparison.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return true|JournalState|WP_Error
	 */
	private static function insert_absent( $serialized, array $operation ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, %s)", self::OPTION_NAME, $serialized, 'no' ) );
		} catch ( Throwable $exception ) {
			self::invalidate_option_caches();
			return self::unavailable();
		}

		self::invalidate_option_caches();
		if ( false === $result || 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			$winner = self::same_plan_winner( $readback, $operation );
			return is_array( $winner ) || is_wp_error( $winner ) ? $winner : self::unavailable();
		}

		return true;
	}

	/**
	 * Recover a coherent winner after an ambiguous or failed mutation.  A
	 * 409 is reserved for a valid, distinct active plan; an absent/terminal
	 * or malformed row remains an unavailable journal rather than a false
	 * conflict.
	 *
	 * @param RawRow|WP_Error     $row Direct option-read result retaining presence and raw bytes.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return JournalState|WP_Error|null
	 */
	private static function same_plan_winner( $row, array $operation ) {
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( empty( $row['exists'] ) ) {
			return null;
		}
		$state = self::decode_state( $row['raw'] );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( null === $state['active'] ) {
			return null;
		}
		if ( ( (string) ( $operation['plan_fingerprint'] ?? '' ) ) === ( (string) $state['active']['plan_fingerprint'] ) && ( (int) ( $operation['expected_setup_revision'] ?? -1 ) ) === ( (int) $state['active']['expected_setup_revision'] ) ) {
			return $state;
		}

		return self::error( 'free_library_setup_adoption_operation_busy', __( 'The setup adoption operation is already in progress.', 'free-library' ), 409 );
	}

	/**
	 * Compare a present raw row with the exact intended serialized bytes.
	 *
	 * @param array  $row Direct option-read result retaining presence and raw bytes.
	 * @phpstan-param RawRow $row
	 * @param string $serialized Intended serialized journal bytes used for write and readback comparison.
	 * @return bool
	 */
	private static function row_matches_serialized_state( array $row, $serialized ) {
		return ! empty( $row['exists'] )
			&& is_string( $row['raw'] )
			&& $row['raw'] === $serialized;
	}

	/**
	 * Decode and validate the private representation.  This is deliberately
	 * stricter than a normal WordPress option read: corrupt state is not
	 * silently repaired from a GET request.
	 *
	 * @param string|null $raw Stored serialized bytes whose exact preimage or shape is required.
	 * @return JournalState|WP_Error
	 */
	private static function decode_state( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return self::unavailable();
		}
		$state     = self::deserialize_value( $raw );
		$validated = self::validate_state( $state );
		return false === $validated ? self::unavailable() : $validated;
	}

	/**
	 * Validate a complete prospective journal state before it is serialized or
	 * handed to the compare-and-swap writer.  Returning the normalized state
	 * also keeps reads and writes on exactly the same schema boundary.
	 *
	 * @param mixed $state Prospective or decoded journal representation requiring complete validation.
	 * @return array<string,mixed>|false
	 */
	private static function validate_state( $state ) {
		if ( ! is_array( $state ) || array( 'active', 'revision', 'schema_version', 'summaries' ) !== self::sorted_keys( $state ) ) {
			return false;
		}
		if ( self::normalize_nonnegative_integer( $state['schema_version'] ) !== self::SCHEMA_VERSION ) {
			return false;
		}
		$revision = self::normalize_nonnegative_integer( $state['revision'] );
		if ( $revision < 0 || ! is_array( $state['summaries'] ) || ( array_values( $state['summaries'] ) ) !== ( $state['summaries'] ) || count( $state['summaries'] ) > self::MAX_TERMINAL_SUMMARIES ) {
			return false;
		}
		if ( null !== $state['active'] ) {
			$normalized_operation = self::normalize_operation( $state['active'] );
			if ( null === $normalized_operation ) {
				return false;
			}
			$state['active'] = $normalized_operation;
		}
		if ( null !== $state['active'] && ! self::valid_operation( $state['active'], $revision ) ) {
			return false;
		}
		$previous_summary_revision = 0;
		foreach ( $state['summaries'] as $summary ) {
			if ( ! self::valid_summary( $summary, $revision ) ) {
				return false;
			}
			if ( $summary['operation_revision'] <= $previous_summary_revision ) {
				return false;
			}
			$previous_summary_revision = $summary['operation_revision'];
		}
		if ( null !== $state['active'] && $state['active']['operation_revision'] <= $previous_summary_revision ) {
			return false;
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => $revision,
			'active'         => null === $state['active'] ? null : $state['active'],
			'summaries'      => $state['summaries'],
		);
	}

	/**
	 * Normalize the schema-v1 preview representation created before staged
	 * execution existed.  This function is deliberately read-only: callers
	 * must use update_active() to persist the additive execution fields.
	 *
	 * @param mixed $operation Operation facts evaluated or persisted by this boundary.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_operation( $operation ) {
		if ( ! is_array( $operation ) ) {
			return null;
		}
		$legacy_keys    = array(
			'actor_user_id',
			'apply_ready',
			'before_fingerprint',
			'command_version',
			'confirmation_token_hash',
			'created_at',
			'expected_setup_revision',
			'operation_id',
			'operation_revision',
			'plan_fingerprint',
			'preconditions',
			'preset_id',
			'reason_codes',
			'rollback',
			'schema_version',
			'status',
			'steps',
			'target',
			'target_fingerprint',
			'updated_at',
			'verification',
		);
		$execution_keys = array( 'confirmation_action', 'confirmation_bindings', 'confirmation_expires_at' );
		$page_keys      = array( 'catalogue_page' );
		$role_keys      = array( 'role_capability' );
		$keys           = self::sorted_keys( $operation );
		sort( $legacy_keys );
		$all_keys = array_merge( $legacy_keys, $execution_keys );
		sort( $all_keys );
		$page_all_keys = array_merge( $all_keys, $page_keys );
		sort( $page_all_keys );
		$role_all_keys = array_merge( $all_keys, $role_keys );
		sort( $role_all_keys );
		$page_role_all_keys = array_merge( $all_keys, $page_keys, $role_keys );
		sort( $page_role_all_keys );
		if ( $keys === $legacy_keys ) {
			$operation['confirmation_action']     = null;
			$operation['confirmation_bindings']   = null;
			$operation['confirmation_expires_at'] = null;
		} elseif ( $keys !== $all_keys && $keys !== $page_all_keys && $keys !== $role_all_keys && $keys !== $page_role_all_keys ) {
			return null;
		}

		// No page field is added by this read; original serialized bytes remain untouched.
		return $operation;
	}

	/**
	 * Check the complete active operation against its enclosing journal revision.
	 *
	 * @param mixed $operation Operation facts evaluated or persisted by this boundary.
	 * @param int   $journal_revision Enclosing journal revision used for comparison or response projection.
	 * @return bool
	 */
	private static function valid_operation( $operation, int $journal_revision ): bool {
		if ( ! is_array( $operation ) || ( array(
			'actor_user_id',
			'apply_ready',
			'before_fingerprint',
			'command_version',
			'confirmation_action',
			'confirmation_bindings',
			'confirmation_expires_at',
			'confirmation_token_hash',
			'created_at',
			'expected_setup_revision',
			'operation_id',
			'operation_revision',
			'plan_fingerprint',
			'preconditions',
			'preset_id',
			'reason_codes',
			'rollback',
			'schema_version',
			'status',
			'steps',
			'target',
			'target_fingerprint',
			'updated_at',
			'verification',
		) !== self::sorted_keys( $operation ) && array(
			'actor_user_id',
			'apply_ready',
			'before_fingerprint',
			'catalogue_page',
			'command_version',
			'confirmation_action',
			'confirmation_bindings',
			'confirmation_expires_at',
			'confirmation_token_hash',
			'created_at',
			'expected_setup_revision',
			'operation_id',
			'operation_revision',
			'plan_fingerprint',
			'preconditions',
			'preset_id',
			'reason_codes',
			'rollback',
			'schema_version',
			'status',
			'steps',
			'target',
			'target_fingerprint',
			'updated_at',
			'verification',
		) !== self::sorted_keys( $operation ) && array(
			'actor_user_id',
			'apply_ready',
			'before_fingerprint',
			'command_version',
			'confirmation_action',
			'confirmation_bindings',
			'confirmation_expires_at',
			'confirmation_token_hash',
			'created_at',
			'expected_setup_revision',
			'operation_id',
			'operation_revision',
			'plan_fingerprint',
			'preconditions',
			'preset_id',
			'reason_codes',
			'role_capability',
			'rollback',
			'schema_version',
			'status',
			'steps',
			'target',
			'target_fingerprint',
			'updated_at',
			'verification',
		) !== self::sorted_keys( $operation ) && array(
			'actor_user_id',
			'apply_ready',
			'before_fingerprint',
			'catalogue_page',
			'command_version',
			'confirmation_action',
			'confirmation_bindings',
			'confirmation_expires_at',
			'confirmation_token_hash',
			'created_at',
			'expected_setup_revision',
			'operation_id',
			'operation_revision',
			'plan_fingerprint',
			'preconditions',
			'preset_id',
			'reason_codes',
			'role_capability',
			'rollback',
			'schema_version',
			'status',
			'steps',
			'target',
			'target_fingerprint',
			'updated_at',
			'verification',
		) !== self::sorted_keys( $operation ) ) ) {
			return false;
		}
		$command_version = self::normalize_nonnegative_integer( $operation['command_version'] );
		if ( self::SCHEMA_VERSION !== self::normalize_nonnegative_integer( $operation['schema_version'] ) || ! in_array( $command_version, array( 1, 2, 3 ), true ) ) {
			return false;
		}
		if ( ! is_string( $operation['operation_id'] ) || ! preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $operation['operation_id'] ) ) {
			return false;
		}
		if ( self::normalize_nonnegative_integer( $operation['operation_revision'] ) < 1 || self::normalize_nonnegative_integer( $operation['expected_setup_revision'] ) < 0 || self::normalize_nonnegative_integer( $operation['actor_user_id'] ) < 1 ) {
			return false;
		}
		if ( $operation['operation_revision'] > $journal_revision ) {
			return false;
		}
		foreach ( array( 'before_fingerprint', 'target_fingerprint', 'plan_fingerprint' ) as $fingerprint ) {
			if ( ! is_string( $operation[ $fingerprint ] ) || ! preg_match( '/^[a-f0-9]{64}$/', $operation[ $fingerprint ] ) ) {
				return false;
			}
		}
		if ( ! class_exists( 'Free_Library_Setup_Adoption_Plan_Contract' ) || ! is_string( $operation['preset_id'] ) || ! in_array( $operation['preset_id'], self::preset_ids(), true ) || ! self::valid_preconditions( $operation['preconditions'], $command_version ) || ! self::valid_target( $operation['target'], $command_version ) || $operation['target']['preset_id'] !== $operation['preset_id'] || ! self::valid_reason_codes( $operation['reason_codes'] ) || ! self::valid_active_status( $operation['status'] ) || ! self::valid_steps( $operation['steps'] ) || ! self::valid_verification( $operation['verification'] ) || ! self::valid_rollback( $operation['rollback'] ) || ! is_bool( $operation['apply_ready'] ) || ( $operation['apply_ready'] && 'confirmation_issued' !== $operation['status'] ) || ! self::valid_lifecycle( $operation ) || ! Free_Library_Setup_Adoption_Plan_Contract::matches_operation( $operation ) ) {
			return false;
		}
		if ( 3 === $command_version && ( ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! isset( $operation['role_capability'] ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_stage_for_preset( $operation['role_capability'], $operation['preset_id'] ) ) ) {
			return false;
		}
		if ( null !== $operation['confirmation_token_hash'] && ( ! is_string( $operation['confirmation_token_hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $operation['confirmation_token_hash'] ) ) ) {
			return false;
		}
		if ( null !== $operation['confirmation_action'] && ! in_array( $operation['confirmation_action'], array( 'apply_visibility', 'rollback_visibility', 'apply_catalogue_page', 'rollback_catalogue_page', 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
			return false;
		}
		if ( null !== $operation['confirmation_expires_at'] && ! self::valid_timestamp( $operation['confirmation_expires_at'] ) ) {
			return false;
		}
		if ( null !== $operation['confirmation_bindings'] && ! self::valid_confirmation_bindings( $operation['confirmation_bindings'], $operation ) ) {
			return false;
		}
		if ( null === $operation['confirmation_token_hash'] && ( null !== $operation['confirmation_action'] || null !== $operation['confirmation_expires_at'] || null !== $operation['confirmation_bindings'] ) ) {
			return false;
		}
		if ( null !== $operation['confirmation_token_hash'] && ( null === $operation['confirmation_action'] || null === $operation['confirmation_expires_at'] || null === $operation['confirmation_bindings'] ) ) {
			return false;
		}
		return self::valid_timestamps( $operation['created_at'], $operation['updated_at'] );
	}

	/**
	 * Check the terminal summary against its enclosing journal revision.
	 *
	 * @param mixed $summary Terminal summary whose shape is checked or projected.
	 * @param int   $journal_revision Enclosing journal revision used for comparison or response projection.
	 * @return bool
	 */
	private static function valid_summary( $summary, int $journal_revision ): bool {
		if ( ! is_array( $summary ) || array( 'before_fingerprint', 'operation_id', 'operation_revision', 'plan_fingerprint', 'preset_id', 'reason_codes', 'status', 'target_fingerprint' ) !== self::sorted_keys( $summary ) ) {
			return false;
		}
		return is_string( $summary['operation_id'] )
			&& preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $summary['operation_id'] )
			&& self::normalize_nonnegative_integer( $summary['operation_revision'] ) > 0
			&& is_string( $summary['preset_id'] )
			&& in_array( $summary['preset_id'], self::preset_ids(), true )
			&& $summary['operation_revision'] <= $journal_revision
			&& self::valid_summary_status( $summary['status'] )
			&& self::valid_reason_codes( $summary['reason_codes'] )
			&& self::valid_fingerprint( $summary['before_fingerprint'] )
			&& self::valid_fingerprint( $summary['target_fingerprint'] )
			&& self::valid_fingerprint( $summary['plan_fingerprint'] );
	}

	/**
	 * Validate the precondition shape required by the recorded command version.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @param int   $command_version Recorded command version selecting the required schema shape.
	 * @return bool
	 */
	private static function valid_preconditions( $value, int $command_version = 1 ): bool {
		if ( ! is_array( $value ) || ! in_array( self::sorted_keys( $value ), array( array( 'setup', 'visibility' ), array( 'catalogue_page', 'setup', 'visibility' ), array( 'role_capability', 'setup', 'visibility' ), array( 'catalogue_page', 'role_capability', 'setup', 'visibility' ) ), true ) || ! is_array( $value['setup'] ) || array( 'compatibility_profile', 'identity_kind', 'revision', 'setup_status' ) !== self::sorted_keys( $value['setup'] ) || ! in_array( $value['setup']['compatibility_profile'], array( 'legacy', 'neutral', 'iarf' ), true ) || ! in_array( $value['setup']['setup_status'], array( 'legacy', 'unconfigured', 'configured' ), true ) || ( null !== $value['setup']['identity_kind'] && ! in_array( $value['setup']['identity_kind'], array( 'personal', 'organization' ), true ) ) || self::normalize_nonnegative_integer( $value['setup']['revision'] ) < 0 || ! is_array( $value['visibility'] ) || array( 'access_visibility', 'catalogue_visibility' ) !== array_values( array_diff( self::sorted_keys( $value['visibility'] ), array_keys( Free_Library_Setup_Adoption_Visibility::OPTIONAL ) ) ) ) {
			return false;
		}
		if ( 1 === $command_version && array( 'setup', 'visibility' ) !== self::sorted_keys( $value ) ) {
			return false;
		}
		if ( 2 === $command_version && ( array( 'catalogue_page', 'setup', 'visibility' ) !== self::sorted_keys( $value ) || ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $value['catalogue_page'] ) ) ) {
			return false;
		}
		if ( 3 === $command_version && ( ! in_array( self::sorted_keys( $value ), array( array( 'role_capability', 'setup', 'visibility' ), array( 'catalogue_page', 'role_capability', 'setup', 'visibility' ) ), true ) || ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_stage( $value['role_capability'] ) || ( isset( $value['catalogue_page'] ) && ( ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $value['catalogue_page'] ) ) ) ) ) {
			return false;
		}
		foreach ( self::sorted_keys( $value['visibility'] ) as $key ) {
			$entry = $value['visibility'][ $key ];
			if ( ! is_array( $entry ) || array( 'exists', 'value' ) !== self::sorted_keys( $entry ) || ! is_bool( $entry['exists'] ) || ( ! $entry['exists'] && null !== $entry['value'] ) || ( $entry['exists'] && ( ! is_string( $entry['value'] ) || ! in_array( $entry['value'], Free_Library_Setup_Adoption_Visibility::values_of( $key ), true ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate the target shape required by the recorded command version.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @param int   $command_version Recorded command version selecting the required schema shape.
	 * @return bool
	 */
	private static function valid_target( $value, int $command_version = 1 ): bool {
		foreach ( Free_Library_Setup_Adoption_Visibility::OPTIONAL_TARGETS as $key => $only ) {
			if ( is_array( $value ) && is_array( $value['exposure_target'] ?? null ) && array_key_exists( $key, $value['exposure_target'] ) ) {
				if ( $only !== $value['exposure_target'][ $key ] ) {
					return false;
				}
				unset( $value['exposure_target'][ $key ] );
			}
		}
		if ( ! is_array( $value ) || ! in_array( self::sorted_keys( $value ), array( array( 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'setup_status' ), array( 'catalogue_page', 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'setup_status' ), array( 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'role_capability', 'setup_status' ), array( 'catalogue_page', 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'role_capability', 'setup_status' ) ), true ) || ! in_array( $value['compatibility_profile'], array( 'neutral', 'iarf' ), true ) || ! in_array( $value['identity_kind'], array( 'personal', 'organization' ), true ) || ! in_array( $value['preset_id'], self::preset_ids(), true ) || 'configured' !== $value['setup_status'] || ! is_array( $value['exposure_target'] ) || array( 'access_visibility', 'catalogue_visibility', 'kind' ) !== self::sorted_keys( $value['exposure_target'] ) || ! in_array( $value['exposure_target']['kind'], array( 'explicit_choice', 'explicit_default', 'preserve_current' ), true ) ) {
			return false;
		}
		if ( 1 === $command_version && array( 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'setup_status' ) !== self::sorted_keys( $value ) ) {
			return false;
		}
		if ( 2 === $command_version && ( array( 'catalogue_page', 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'setup_status' ) !== self::sorted_keys( $value ) || ! is_array( $value['catalogue_page'] ) || array( 'choice' ) !== self::sorted_keys( $value['catalogue_page'] ) || ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || is_wp_error( Free_Library_Setup_Adoption_Page::validate_choice( $value['catalogue_page']['choice'] ) ) ) ) {
			return false;
		}
		if ( 3 === $command_version && ( ! in_array( self::sorted_keys( $value ), array( array( 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'role_capability', 'setup_status' ), array( 'catalogue_page', 'compatibility_profile', 'exposure_target', 'identity_kind', 'preset_id', 'role_capability', 'setup_status' ) ), true ) || ! is_array( $value['role_capability'] ) || ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_target( $value['role_capability'] ) ) ) {
			return false;
		}
		foreach ( array( 'catalogue_visibility', 'access_visibility' ) as $key ) {
			if ( null !== $value['exposure_target'][ $key ] && ! in_array( $value['exposure_target'][ $key ], array( 'public', 'members_only' ), true ) ) {
				return false;
			}
		}
		if ( 'preserve_current' === $value['exposure_target']['kind'] ) {
			return null === $value['exposure_target']['catalogue_visibility'] && null === $value['exposure_target']['access_visibility'];
		}
		return null !== $value['exposure_target']['catalogue_visibility'] && null !== $value['exposure_target']['access_visibility'];
	}

	/**
	 * Require the canonical lowercase hexadecimal fingerprint representation.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $value );
	}

	/**
	 * Admit only the finite active-operation status vocabulary.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_active_status( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'previewed', 'confirmation_issued', 'applying', 'awaiting_next_step', 'rollback_pending' ), true );
	}

	/**
	 * Return the preset ID allowlist owned by the preset contract.
	 *
	 * @return array<int,string>
	 */
	private static function preset_ids(): array {
		if ( class_exists( 'Free_Library_Preset_Contract' ) ) {
			$schema = Free_Library_Preset_Contract::get_schema();
			if ( isset( $schema['preset_ids'] ) && is_array( $schema['preset_ids'] ) ) {
				$ids = array_values(
					array_filter(
						$schema['preset_ids'],
						static function ( $preset_id ) {
							return is_string( $preset_id ) && '' !== $preset_id;
						}
					)
				);
				if ( array() !== $ids ) {
					return $ids;
				}
			}
		}
		return array( 'personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library', 'iarf_organization' );
	}

	/**
	 * Admit only the finite terminal-summary status vocabulary.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_summary_status( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'verified', 'failed', 'drifted', 'rolled_back', 'abandoned' ), true );
	}

	/**
	 * Require the canonical unique reason-code list.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_reason_codes( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}
		foreach ( $value as $reason ) {
			if ( ! is_string( $reason ) ) {
				return false;
			}
		}
		if ( array_values( array_unique( $value, SORT_STRING ) ) !== $value ) {
			return false;
		}
		$sorted = $value;
		sort( $sorted, SORT_STRING );
		if ( $value !== $sorted ) {
			return false;
		}
		foreach ( $value as $reason ) {
			if ( ! in_array( $reason, array( 'no_changes_required', 'iarf_preserve_current', 'invalid_command', 'setup_revision_conflict', 'operation_busy', 'journal_unavailable', 'multisite_unsupported', 'confirmation_required', 'confirmation_invalid', 'option_precondition_conflict', 'option_write_unverified', 'verification_failed', 'state_drifted', 'rollback_drifted', 'preview_expired', 'catalogue_page_precondition_conflict', 'catalogue_page_write_unverified', 'catalogue_page_drifted', 'catalogue_page_rollback_drifted', 'catalogue_page_unresolved', 'role_capability_drifted' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate the ordered plan-step representations and finite statuses.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_steps( $value ): bool {
		if ( ! is_array( $value ) || ( array_values( $value ) ) !== ( $value ) ) {
			return false;
		}
		$step_order = array( 'installation_identity', 'exposure_visibility', 'role_capability_adoption', 'catalogue_page_configuration' );
		$last_order = -1;
		foreach ( $value as $step ) {
			if ( ! is_array( $step ) || array( 'reason_codes', 'status', 'step_id' ) !== self::sorted_keys( $step ) || ! in_array( $step['status'], array( 'planned', 'verified', 'drifted', 'failed' ), true ) || ! in_array( $step['step_id'], array( 'installation_identity', 'exposure_visibility', 'role_capability_adoption', 'catalogue_page_configuration' ), true ) || ! self::valid_reason_codes( $step['reason_codes'] ) ) {
				return false;
			}
			$current_order = array_search( $step['step_id'], $step_order, true );
			if ( false === $current_order || $current_order <= $last_order ) {
				return false;
			}
			$last_order = $current_order;
		}
		return true;
	}

	/**
	 * Validate the bounded verification status and reason-code shape.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_verification( $value ): bool {
		return is_array( $value ) && array( 'reason_codes', 'status' ) === self::sorted_keys( $value ) && in_array( $value['status'], array( 'not_started', 'verified', 'failed', 'drifted' ), true ) && self::valid_reason_codes( $value['reason_codes'] );
	}

	/**
	 * Validate the bounded rollback status and reason-code shape.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_rollback( $value ): bool {
		return is_array( $value ) && array( 'reason_codes', 'status' ) === self::sorted_keys( $value ) && in_array( $value['status'], array( 'not_available', 'available', 'pending', 'rolled_back', 'drifted' ), true ) && self::valid_reason_codes( $value['reason_codes'] );
	}

	/**
	 * Keep persisted lifecycle states finite and internally coherent.  This
	 * is intentionally stricter than the public status vocabulary so a
	 * programmer cannot write an active operation that the service could never
	 * legitimately confirm or resume.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_lifecycle( array $operation ): bool {
		if ( 3 === (int) $operation['command_version'] ) {
			return self::valid_role_lifecycle( $operation );
		}
		if ( 2 === (int) $operation['command_version'] ) {
			return self::valid_page_lifecycle( $operation );
		}
		$visibility_step = null;
		foreach ( $operation['steps'] as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				$visibility_step = $step;
				break;
			}
		}

		$has_visibility_step  = null !== $visibility_step;
		$visibility_status    = $has_visibility_step ? $visibility_step['status'] : null;
		$confirmation_present = null !== $operation['confirmation_token_hash'];
		$rollback_status      = $operation['rollback']['status'];

		if ( 'previewed' === $operation['status'] ) {
			return ! $operation['apply_ready']
				&& ! $confirmation_present
				&& 'not_started' === $operation['verification']['status']
				&& ( ! $has_visibility_step || 'planned' === $visibility_status )
				&& 'not_available' === $rollback_status;
		}

		if ( 'confirmation_issued' === $operation['status'] ) {
			if ( ! $operation['apply_ready'] || ! $confirmation_present ) {
				return false;
			}
			if ( 'apply_visibility' === $operation['confirmation_action'] ) {
				return $has_visibility_step
					&& in_array( $visibility_status, array( 'planned', 'failed' ), true )
					&& 'not_available' === $rollback_status;
			}
			return 'rollback_visibility' === $operation['confirmation_action']
				&& $has_visibility_step
				&& 'verified' === $visibility_status
				&& 'available' === $rollback_status;
		}

		if ( 'applying' === $operation['status'] ) {
			return ! $operation['apply_ready']
				&& ! $confirmation_present
				&& $has_visibility_step
				&& in_array( $visibility_status, array( 'planned', 'failed' ), true )
				&& 'not_available' === $rollback_status;
		}

		if ( 'rollback_pending' === $operation['status'] ) {
			return ! $operation['apply_ready']
				&& ! $confirmation_present
				&& $has_visibility_step
				&& 'verified' === $visibility_status
				&& 'available' === $rollback_status;
		}

		if ( 'awaiting_next_step' === $operation['status'] ) {
			if ( $operation['apply_ready'] || $confirmation_present ) {
				return false;
			}
			if ( 'available' === $rollback_status ) {
				return $has_visibility_step && 'verified' === $visibility_status;
			}
			if ( 'rolled_back' === $rollback_status ) {
				return $has_visibility_step && 'verified' === $visibility_status && 'verified' === $operation['verification']['status'];
			}
			return $has_visibility_step
				&& in_array( $visibility_status, array( 'planned', 'failed' ), true )
				&& 'not_available' === $rollback_status;
		}

		return false;
	}

	/**
	 * Require internal coherence of the persisted page-stage lifecycle.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_page_lifecycle( array $operation ): bool {
		$visibility_step = null;
		$page_step       = null;
		foreach ( $operation['steps'] as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				$visibility_step = $step;
			} elseif ( 'catalogue_page_configuration' === $step['step_id'] ) {
				$page_step = $step;
			}
		}
		if ( null === $visibility_step || null === $page_step || ! isset( $operation['catalogue_page'] ) || ! is_array( $operation['catalogue_page'] ) ) {
			return false;
		}
		$page          = $operation['catalogue_page'];
		$page_status   = $page['status'];
		$page_rollback = $page['rollback']['status'];
		$has_token     = null !== $operation['confirmation_token_hash'];
		if ( in_array( $page_status, array( 'planned', 'create_pending', 'applying' ), true ) && 'planned' !== $page_step['status'] ) {
			return false;
		}
		if ( 'failed' === $page_status && 'failed' !== $page_step['status'] ) {
			return false;
		}
		if ( in_array( $page_status, array( 'verified', 'rollback_pending', 'rolled_back' ), true ) && 'verified' !== $page_step['status'] ) {
			return false;
		}
		if ( 'awaiting_next_step' === $operation['status'] ) {
			if ( $operation['apply_ready'] || $has_token || 'verified' !== $visibility_step['status'] ) {
				return false;
			}
			if ( 'planned' === $page_status ) {
				return 'not_available' === $page_rollback
					&& ( 'available' === $operation['rollback']['status']
						|| ( 'rolled_back' === $operation['rollback']['status'] && 'verified' === $operation['verification']['status'] ) );
			}
			if ( 'verified' === $page_status ) {
				return ( 'not_available' === $operation['rollback']['status'] && 'available' === $page_rollback )
					|| ( in_array( $operation['rollback']['status'], array( 'available', 'rolled_back' ), true )
						&& 'rolled_back' === $page_rollback
						&& ( 'available' === $operation['rollback']['status'] || 'verified' === $operation['verification']['status'] ) );
			}
			if ( 'rolled_back' === $page_status ) {
				return in_array( $operation['rollback']['status'], array( 'available', 'rolled_back' ), true ) && 'rolled_back' === $page_rollback && ( 'available' === $operation['rollback']['status'] || 'verified' === $operation['verification']['status'] );
			}
			return false;
		}
		if ( 'confirmation_issued' === $operation['status'] ) {
			if ( ! $operation['apply_ready'] || ! $has_token || ! in_array( $operation['confirmation_action'], array( 'apply_catalogue_page', 'rollback_catalogue_page', 'rollback_visibility' ), true ) ) {
				return false;
			}
			if ( 'apply_catalogue_page' === $operation['confirmation_action'] ) {
				return 'verified' === $visibility_step['status'] && in_array( $page_status, array( 'planned', 'failed' ), true ) && 'available' === $operation['rollback']['status'] && 'not_available' === $page_rollback;
			}
			if ( 'rollback_visibility' === $operation['confirmation_action'] ) {
				$page_no_effect = 'planned' === $page_status && 'not_available' === $page_rollback;
				return 'verified' === $visibility_step['status']
					&& 'available' === $operation['rollback']['status']
					&& ( $page_no_effect
						|| ( in_array( $page_status, array( 'verified', 'rolled_back' ), true ) && 'rolled_back' === $page_rollback ) );
			}
			return 'verified' === $page_status && 'available' === $page_rollback && 'not_available' === $operation['rollback']['status'];
		}
		if ( 'applying' === $operation['status'] ) {
			return ! $operation['apply_ready'] && ! $has_token && 'verified' === $visibility_step['status'] && in_array( $page_status, array( 'planned', 'create_pending', 'applying', 'failed' ), true ) && 'available' === $operation['rollback']['status'] && 'not_available' === $page_rollback;
		}
		if ( 'rollback_pending' === $operation['status'] ) {
			if ( ! $operation['apply_ready'] && ! $has_token && 'verified' === $page_status && 'pending' === $page_rollback && 'not_available' === $operation['rollback']['status'] ) {
				return true;
			}
			return ! $operation['apply_ready'] && ! $has_token && 'verified' === $visibility_step['status'] && 'available' === $operation['rollback']['status']
				&& ( ( in_array( $page_status, array( 'verified', 'rolled_back' ), true ) && 'rolled_back' === $page_rollback )
					|| ( 'planned' === $page_status && 'not_available' === $page_rollback ) );
		}
		return false;
	}

	/**
	 * Recognize the finite role states that permit base-stage work.
	 *
	 * @param array<string,mixed> $stage Recorded stage facts evaluated by this boundary.
	 * @return bool
	 */
	private static function stable_role_stage( array $stage ): bool {
		$status       = $stage['status'] ?? null;
		$rollback     = $stage['rollback']['status'] ?? null;
		$verification = $stage['verification']['status'] ?? null;
		return ( 'planned' === $status && 'not_available' === $rollback && 'not_started' === $verification )
			|| ( 'verified' === $status && 'available' === $rollback && 'verified' === $verification )
			|| ( 'rolled_back' === $status && 'rolled_back' === $rollback && 'verified' === $verification );
	}

	/**
	 * Validate v3 by composing the unchanged v1/v2 lifecycle with exactly one
	 * role stage.  When the role executor owns the operation, all older stages
	 * must be in a stable state; otherwise the role stage must be stable and
	 * the projected older lifecycle must validate unchanged.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_role_lifecycle( array $operation ): bool {
		if ( ! isset( $operation['role_capability'] ) || ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_stage( $operation['role_capability'] ) || 'previewed' === $operation['status'] ) {
			return false;
		}
		$stage             = $operation['role_capability'];
		$action            = $operation['confirmation_action'];
		$role_confirmation = 'confirmation_issued' === $operation['status'] && in_array( $action, array( 'apply_role_capabilities', 'rollback_role_capabilities' ), true );
		$role_apply        = 'applying' === $operation['status'] && in_array( $stage['status'], array( 'applying', 'drifted' ), true );
		$role_rollback     = 'rollback_pending' === $operation['status'] && in_array( $stage['status'], array( 'rollback_pending', 'drifted' ), true );

		if ( $role_confirmation || $role_apply || $role_rollback ) {
			if ( ! self::valid_stable_base_projection( $operation ) ) {
				return false;
			}
			if ( $role_confirmation ) {
				if ( ! $operation['apply_ready'] || null === $operation['confirmation_token_hash'] ) {
					return false;
				}
				if ( 'apply_role_capabilities' === $action ) {
					return 'planned' === $stage['status'] && 'not_available' === $stage['rollback']['status'];
				}
				return self::role_rollback_stage_is_eligible( $stage ) && self::role_rollback_page_order_is_safe( $operation );
			}
			if ( $operation['apply_ready'] || null !== $operation['confirmation_token_hash'] ) {
				return false;
			}
			if ( $role_apply ) {
				return 'not_available' === $stage['rollback']['status'];
			}
			return in_array( $stage['rollback']['status'], array( 'pending', 'drifted' ), true ) && self::role_rollback_page_order_is_safe( $operation );
		}

		return self::stable_role_stage( $stage )
			&& self::valid_lifecycle( self::base_projection( $operation ) )
			&& self::valid_base_action_role_order( $operation );
	}

	/**
	 * Validate the base lifecycle after removing role execution state in memory.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_stable_base_projection( array $operation ): bool {
		$base                            = self::base_projection( $operation );
		$base['apply_ready']             = false;
		$base['confirmation_action']     = null;
		$base['confirmation_bindings']   = null;
		$base['confirmation_expires_at'] = null;
		$base['confirmation_token_hash'] = null;
		$base['status']                  = 'awaiting_next_step';
		// The base lifecycle was verified before the role stage ran; the
		// operation-level verification now describes the role outcome.
		$base['verification']            = array(
			'reason_codes' => array(),
			'status'       => 'verified',
		);
		return self::valid_lifecycle( $base );
	}

	/**
	 * Remove the role stage from an in-memory copy for base-lifecycle validation.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return array<string,mixed>
	 */
	private static function base_projection( array $operation ): array {
		$base                    = $operation;
		$base['command_version'] = isset( $base['catalogue_page'] ) ? 2 : 1;
		unset( $base['role_capability'], $base['preconditions']['role_capability'], $base['target']['role_capability'] );
		return $base;
	}

	/**
	 * Require a role stage whose persisted status permits compensation.
	 *
	 * @param array<string,mixed> $stage Recorded stage facts evaluated by this boundary.
	 * @return bool
	 */
	private static function role_rollback_stage_is_eligible( array $stage ): bool {
		return ( 'planned' === ( $stage['status'] ?? null ) && 'not_available' === ( $stage['rollback']['status'] ?? null ) )
			|| ( 'verified' === ( $stage['status'] ?? null ) && 'available' === ( $stage['rollback']['status'] ?? null ) );
	}

	/**
	 * Require page compensation to precede role rollback when a page stage exists.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function role_rollback_page_order_is_safe( array $operation ): bool {
		if ( ! isset( $operation['catalogue_page'] ) ) {
			return true;
		}
		return 'planned' === ( $operation['catalogue_page']['status'] ?? null )
			|| 'rolled_back' === ( $operation['catalogue_page']['status'] ?? null )
			|| 'rolled_back' === ( $operation['catalogue_page']['rollback']['status'] ?? null );
	}

	/**
	 * Require role completion or compensation before dependent base actions.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_base_action_role_order( array $operation ): bool {
		$role_status = $operation['role_capability']['status'] ?? null;
		if ( 'confirmation_issued' === $operation['status'] ) {
			if ( 'apply_catalogue_page' === $operation['confirmation_action'] ) {
				return in_array( $role_status, array( 'verified', 'rolled_back' ), true );
			}
			if ( 'rollback_visibility' === $operation['confirmation_action'] ) {
				return 'rolled_back' === $role_status;
			}
		}
		if ( 'applying' === $operation['status'] && isset( $operation['catalogue_page'] ) ) {
			return in_array( $role_status, array( 'verified', 'rolled_back' ), true );
		}
		if ( 'rollback_pending' === $operation['status'] ) {
			$page_pending = isset( $operation['catalogue_page'] ) && 'pending' === ( $operation['catalogue_page']['rollback']['status'] ?? null );
			return $page_pending || 'rolled_back' === $role_status;
		}
		return true;
	}

	/**
	 * Require a round-tripping UTC timestamp in the stored representation.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return bool
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $value ) ) {
			return false;
		}
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $value, new DateTimeZone( 'UTC' ) );
		return false !== $parsed && $parsed->format( 'Y-m-d\TH:i:s\Z' ) === $value;
	}

	/**
	 * Validate confirmation identity and revision bindings against the operation.
	 *
	 * @param mixed               $value Input whose shape or representation is evaluated by this boundary.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return bool
	 */
	private static function valid_confirmation_bindings( $value, array $operation ): bool {
		if ( ! is_array( $value ) || array( 'expected_setup_revision', 'journal_revision', 'operation_id', 'operation_revision', 'plan_fingerprint' ) !== self::sorted_keys( $value ) ) {
			return false;
		}
		return is_int( $value['expected_setup_revision'] )
			&& $value['expected_setup_revision'] >= 0
			&& is_int( $value['journal_revision'] )
			&& $value['journal_revision'] >= 1
			&& is_string( $value['operation_id'] )
			&& $value['operation_id'] === $operation['operation_id']
			&& is_int( $value['operation_revision'] )
			&& $value['operation_revision'] === $operation['operation_revision']
			&& is_string( $value['plan_fingerprint'] )
			&& $value['plan_fingerprint'] === $operation['plan_fingerprint'];
	}

	/**
	 * Validate both UTC timestamps and their chronological order.
	 *
	 * @param mixed $created_at Recorded creation timestamp requiring UTC format admission.
	 * @param mixed $updated_at Recorded update timestamp requiring UTC format and ordering admission.
	 * @return bool
	 */
	private static function valid_timestamps( mixed $created_at, mixed $updated_at ): bool {
		foreach ( array( $created_at, $updated_at ) as $timestamp ) {
			if ( ! is_string( $timestamp ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $timestamp ) ) {
				return false;
			}
			$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $timestamp, new DateTimeZone( 'UTC' ) );
			if ( false === $parsed || $parsed->format( 'Y-m-d\TH:i:s\Z' ) !== $timestamp ) {
				return false;
			}
		}
		return $updated_at >= $created_at;
	}

	/**
	 * Retain a nonnegative integer input or return the invalid-integer sentinel.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return int
	 */
	private static function normalize_nonnegative_integer( $value ): int {
		if ( ! is_int( $value ) || $value < 0 ) {
			return -1;
		}
		return $value;
	}

	/**
	 * Return sorted keys for exact shape comparisons.
	 *
	 * @param array<mixed> $value Input whose shape or representation is evaluated by this boundary.
	 * @return list<int|string>
	 */
	private static function sorted_keys( array $value ): array {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}

	/**
	 * Serialize the validated journal through the available WordPress-compatible primitive.
	 *
	 * @param array<string,mixed> $value Input whose shape or representation is evaluated by this boundary.
	 * @return string
	 */
	private static function serialize_value( array $value ): string {
		return function_exists( 'maybe_serialize' ) ? maybe_serialize( $value ) : serialize( $value );
	}

	/**
	 * Decode private serialized state without admitting serialized classes.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @return mixed
	 */
	private static function deserialize_value( $value ): mixed {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$result = @unserialize( $value, array( 'allowed_classes' => false ) );
		if ( false === $result && 'b:0;' !== $value ) {
			return null;
		}
		return self::contains_disallowed_value( $result ) ? null : $result;
	}

	/**
	 * Reject objects, resources and recursively overdeep private state.
	 *
	 * @param mixed $value Input whose shape or representation is evaluated by this boundary.
	 * @param int   $depth Current nesting depth used to bound recursive value inspection.
	 * @return bool
	 */
	private static function contains_disallowed_value( $value, int $depth = 0 ): bool {
		if ( $depth > 64 || is_object( $value ) || is_resource( $value ) ) {
			return true;
		}
		if ( ! is_array( $value ) ) {
			return false;
		}
		foreach ( $value as $child ) {
			if ( self::contains_disallowed_value( $child, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve the current WordPress options table name.
	 *
	 * @return string
	 */
	private static function options_table() {
		global $wpdb;
		return isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options ? $wpdb->options : $wpdb->prefix . 'options';
	}

	/**
	 * Invalidate the option caches that may retain the changed private journal.
	 *
	 * @return void
	 */
	private static function invalidate_option_caches() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Clear the native diagnostic before the next database operation.
	 *
	 * @return void
	 */
	private static function clear_db_error() {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Observe whether the database port carries a nonempty diagnostic.
	 *
	 * @return bool
	 */
	private static function db_error() {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Return the finite unavailable result without claiming a completed journal transition.
	 *
	 * @return WP_Error
	 */
	private static function unavailable() {
		return self::error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), 500 );
	}

	/**
	 * Return the refusal for a journal or operation revision mismatch.
	 *
	 * @return WP_Error
	 */
	private static function revision_conflict() {
		return self::error( 'free_library_setup_adoption_journal_revision_conflict', __( 'The setup adoption journal changed. Reload and try again.', 'free-library' ), 409 );
	}

	/**
	 * Build the existing operation error with its supplied code, message and HTTP status.
	 *
	 * @param string $code Existing operation-specific error code.
	 * @param string $message Already translated error message.
	 * @param int    $status Finite status selected for comparison, mutation or error reporting.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
