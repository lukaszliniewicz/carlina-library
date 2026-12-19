<?php
/**
 * Native connection for the fixed publication persistence fault protocol.
 *
 * @package FreeLibraryTests
 */

/** Execute native SQL, with only the named boundary faults. */
final class Editorial_Publication_Persistence_DB extends wpdb {
	/**
	 * Selected finite case.
	 *
	 * @var string
	 */
	public string $publication_fault = '';
	/**
	 * Selected fault reached its actual boundary.
	 *
	 * @var bool
	 */
	public bool $publication_fault_fired = false;
	/**
	 * Native COMMIT succeeded before acknowledgement loss.
	 *
	 * @var bool
	 */
	public bool $publication_native_commit = false;
	/**
	 * Successful native revision inserts.
	 *
	 * @var int
	 */
	public int $publication_revisions = 0;
	/**
	 * Successful native outbox inserts.
	 *
	 * @var int
	 */
	public int $publication_jobs = 0;
	/**
	 * Current course locks reached.
	 *
	 * @var int
	 */
	public int $publication_course_locks = 0;
	/**
	 * Current shared Library locks reached.
	 *
	 * @var int
	 */
	public int $publication_reference_locks = 0;
	/**
	 * Exact operation transaction controls.
	 *
	 * @var array
	 */
	public array $publication_controls = array();
	/**
	 * Observer action immediately before native START.
	 *
	 * @var callable|null
	 */
	public $publication_before_start = null;
	/**
	 * Observer action after the successful native shared read.
	 *
	 * @var callable|null
	 */
	public $publication_after_reference_lock = null;
	/**
	 * Native course snapshot reads completed before START.
	 *
	 * @var int
	 */
	public int $publication_snapshot_reads = 0;
	/**
	 * Actual status adoption reads after a native commit.
	 *
	 * @var int
	 */
	public int $publication_status_reads = 0;

	/** Owned course used by the guaranteed native missing-column count fault.
	 *
	 * @var int
	 */
	public int $publication_count_course = 0;
	/** Actual dependency count reads reached after revision insertion.
	 *
	 * @var int
	 */
	public int $publication_library_count_reads = 0;
	/** Actual integration count reads reached after revision insertion.
	 *
	 * @var int
	 */
	public int $publication_integration_count_reads = 0;
	/** Native missing-column reads executed for this operation.
	 *
	 * @var int
	 */
	public int $publication_count_failures = 0;
	/** Native missing-column driver error retained after rollback clears it.
	 *
	 * @var int
	 */
	public int $publication_count_error_code = 0;

	/**
	 * Keep ordinary reads, writes and controls native.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|bool Native result or the specified lost acknowledgement.
	 * @throws RuntimeException Only after a successful native COMMIT.
	 */
	public function query( $query ) {
		$sql   = strtoupper( trim( (string) $query ) );
		$plain = str_replace( chr( 96 ), '', $sql );
		if ( $this->publication_native_commit && str_starts_with( $plain, 'SELECT ID, COURSE_ID, CONTENT_REVISION, REVISION_STATE, CHECKSUM, PAYLOAD' ) ) {
			++$this->publication_status_reads;
		}
		if ( array() === $this->publication_controls && str_starts_with( $plain, 'SELECT * FROM ' . strtoupper( $this->prefix . 'iarf_lms_courses' ) . ' ' ) && ! str_contains( $plain, 'FOR UPDATE' ) ) {
			++$this->publication_snapshot_reads;
		}
		if ( preg_match( '/\A(?:START TRANSACTION|COMMIT|ROLLBACK)(?:\s|\z)/', $sql ) ) {
			$this->publication_controls[] = $sql;
		}
		if ( 'START TRANSACTION' === $sql && is_callable( $this->publication_before_start ) ) {
			$callback                       = $this->publication_before_start;
			$this->publication_before_start = null;
			$callback();
			$this->publication_fault_fired = true;
		}
		if ( 'START TRANSACTION' === $sql ) {
			editorial_rehearsal_assert( 0 < $this->publication_snapshot_reads, 'publication_persistence:actual_snapshot_read_before_start_required' );
		}
		if ( str_contains( $plain, strtoupper( $this->prefix . 'iarf_lms_courses' ) ) && str_ends_with( $plain, 'FOR UPDATE' ) ) {
			++$this->publication_course_locks;
		}
		if ( 'course_write_false' === $this->publication_fault && ! $this->publication_fault_fired && str_starts_with( $plain, 'UPDATE ' . strtoupper( $this->prefix . 'iarf_lms_courses' ) . ' SET ' ) ) {
			editorial_rehearsal_assert( 1 === $this->publication_revisions, 'publication_persistence:course_fault_before_native_revision' );
			$this->publication_fault_fired = true;
			$this->last_error              = 'Fixture course write failed.';
			$this->last_result             = array();
			$this->num_rows                = 0;
			$this->rows_affected           = 0;
			return false;
		}
		$compact           = preg_replace( '/\s+/', ' ', $plain );
		$library_count     = str_starts_with( $compact, 'SELECT (SELECT COUNT(*) FROM ' . strtoupper( $this->prefix . 'iarf_lms_syllabus' ) . ' WHERE COURSE_ID = ' ) && str_contains( $compact, 'MS.LIBRARY_VERSION_ID > 0)' );
		$integration_count = str_starts_with( $compact, 'SELECT COUNT(*) FROM ' . strtoupper( $this->prefix . 'iarf_lms_syllabus' ) . ' WHERE COURSE_ID = ' ) && str_contains( $compact, '(PUBLISH_TO_CALENDAR = 1 OR CALENDAR_EVENT_ID > 0 OR ZOOM_MODE' );
		if ( $library_count ) {
			++$this->publication_library_count_reads;
		}
		if ( $integration_count ) {
			++$this->publication_integration_count_reads;
		}
		if ( ! $this->publication_fault_fired && ( ( $library_count && 'library_count_failed' === $this->publication_fault ) || ( $integration_count && 'integration_count_failed' === $this->publication_fault ) ) ) {
			editorial_rehearsal_assert( 1 === $this->publication_revisions && 0 === $this->publication_jobs && 2 === $this->publication_course_locks && $this->publication_count_course > 0, 'publication_persistence:count_fault_wrong_boundary' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This guaranteed missing-column read supplies native errno1054 and its real false result; no schema mutation.
			$failed                             = parent::query( $this->prepare( 'SELECT publication_fixture_missing_count_column FROM %i WHERE course_id=%d', $this->prefix . 'iarf_lms_syllabus', $this->publication_count_course ) );
			$this->publication_count_error_code = $this->dbh->errno;
			editorial_rehearsal_assert( false === $failed && 1054 === $this->publication_count_error_code && '' !== $this->last_error, 'publication_persistence:actual_count_errno1054_required' );
			++$this->publication_count_failures;
			$this->publication_fault_fired = true;
			return $failed;
		}
		$result = parent::query( $query );
		if ( 1 === $result && str_starts_with( $plain, 'INSERT INTO ' . strtoupper( $this->prefix . 'iarf_lms_course_revisions' ) . ' ' ) ) {
			++$this->publication_revisions;
		}
		if ( 1 === $result && str_starts_with( $plain, 'INSERT INTO ' . strtoupper( $this->prefix . 'iarf_lms_sync_jobs' ) . ' ' ) ) {
			++$this->publication_jobs;
		}
		if ( preg_match( '/\ASELECT ID,\s*ITEM_ID FROM ' . preg_quote( strtoupper( $this->prefix . 'free_library_item_versions' ), '/' ) . '\s/', $plain ) && str_ends_with( $plain, 'LOCK IN SHARE MODE' ) && false !== $result && '' === $this->last_error ) {
			++$this->publication_reference_locks;
			if ( is_callable( $this->publication_after_reference_lock ) ) {
				$callback                               = $this->publication_after_reference_lock;
				$this->publication_after_reference_lock = null;
				$callback();
				$this->publication_fault_fired = true;
			}
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql && is_int( $result ) && 0 <= $result && '' === $this->last_error ) {
			$this->publication_native_commit = true;
			if ( in_array( $this->publication_fault, array( 'commit_false', 'commit_throw' ), true ) ) {
				$this->publication_fault_fired = true;
				if ( 'commit_throw' === $this->publication_fault ) {
					throw new RuntimeException( 'Fixture lost a successful publication COMMIT acknowledgement.' );
				}
				return false;
			}
		}
		return $result;
	}
}
