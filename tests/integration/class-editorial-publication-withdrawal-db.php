<?php
/**
 * Native fault connection for publication-withdrawal rehearsals.
 *
 * @package FreeLibraryTests
 */

/** Inject one bounded fault after all unrelated SQL uses the native driver. */
final class Editorial_Publication_Withdrawal_DB extends wpdb {

	/** Fixture fault witness.
	 *
	 * @var string One exact, finite fault mode. */
	public string $withdrawal_fault = '';

	/** Fixture fault witness.
	 *
	 * @var int Fixture-owned course identity used by the fault matcher. */
	public int $withdrawal_course_id = 0;

	/** Fixture fault witness.
	 *
	 * @var int Fixture-owned Library root identity used by write witnesses. */
	public int $withdrawal_root_id = 0;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the requested fault was reached. */
	public bool $withdrawal_fault_fired = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the native driver acknowledged a successful COMMIT. */
	public bool $withdrawal_native_commit_executed = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the exact Library root hide succeeded natively. */
	public bool $withdrawal_root_hide_executed = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the exact host course update succeeded natively. */
	public bool $withdrawal_course_update_executed = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the exact host localization update succeeded natively. */
	public bool $withdrawal_localization_update_executed = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the exact host course-language update succeeded natively. */
	public bool $withdrawal_language_update_executed = false;

	/** Fixture fault witness.
	 *
	 * @var bool Whether the host's update of the course's calendar sessions succeeded natively. */
	public bool $withdrawal_calendar_hide_executed = false;

	/**
	 * Execute every ordinary statement natively, injecting only the named fault.
	 *
	 * The language-write fault is deliberately returned before that one write.
	 * Lost-COMMIT modes call the native query first and then lose only its result.
	 *
	 * @param string $query Prepared SQL statement.
	 * @return int|bool Native result or the deliberately lost acknowledgement.
	 * @throws RuntimeException When the fixed native COMMIT acknowledgement is lost.
	 */
	public function query( $query ) {
		$sql = trim( (string) $query );
		if ( 'language_write_false' === $this->withdrawal_fault && ! $this->withdrawal_fault_fired && $this->is_language_update( $sql ) ) {
			$this->withdrawal_fault_fired = true;
			$this->last_error             = 'Fixture course-language write failed.';
			$this->last_result            = array();
			$this->num_rows               = 0;
			$this->rows_affected          = 0;
			return false;
		}

		$is_commit = 'COMMIT AND NO CHAIN NO RELEASE' === strtoupper( $sql );
		$result    = parent::query( $query );
		$success   = is_int( $result ) && 0 <= $result && '' === (string) $this->last_error;

		if ( $success && $this->matches_update( $sql, $this->prefix . 'free_library_items', 'id', $this->withdrawal_root_id ) ) {
			$this->withdrawal_root_hide_executed = true;
		}
		if ( $success && $this->matches_update( $sql, $this->prefix . 'iarf_lms_courses', 'id', $this->withdrawal_course_id ) ) {
			$this->withdrawal_course_update_executed = true;
		}
		if ( $success && $this->matches_update( $sql, $this->prefix . 'iarf_lms_localizations', 'course_id', $this->withdrawal_course_id ) ) {
			$this->withdrawal_localization_update_executed = true;
		}
		if ( $success && $this->is_language_update( $sql ) ) {
			$this->withdrawal_language_update_executed = true;
		}
		if ( $success && $this->matches_update( $sql, $this->prefix . 'iarf_cal_events', 'source_id', $this->withdrawal_course_id ) ) {
			$this->withdrawal_calendar_hide_executed = true;
		}

		if ( ! $is_commit || ! $success || $this->withdrawal_fault_fired || ! in_array( $this->withdrawal_fault, array( 'commit_false', 'commit_throw' ), true ) ) {
			return $result;
		}

		$this->withdrawal_native_commit_executed = true;
		$this->withdrawal_fault_fired            = true;
		if ( 'commit_throw' === $this->withdrawal_fault ) {
			throw new RuntimeException( 'Fixture lost the native COMMIT acknowledgement.' );
		}

		return false;
	}

	/**
	 * Match only the exact course-language UPDATE prepared by the owner.
	 *
	 * @param string $query Prepared SQL statement.
	 * @return bool Whether the fixed language write matches.
	 */
	private function is_language_update( string $query ): bool {
		// Newer versions of the host also write the time of the change.
		foreach ( array( '', ', updated_at = UTC_TIMESTAMP()' ) as $time ) {
			$expected = $this->prepare(
				"UPDATE %i SET workflow_status = 'approved'{$time} WHERE course_id = %d AND workflow_status = 'published'",
				$this->prefix . 'iarf_lms_course_languages',
				$this->withdrawal_course_id
			);
			if ( is_string( $expected ) && $expected === $query ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Match a known table and fixture-owned identity without storing SQL.
	 *
	 * @param string $query Prepared SQL statement.
	 * @param string $table Fixed native table.
	 * @param string $column Fixed identity column.
	 * @param int    $identity Fixture-owned row ID.
	 * @return bool Whether the exact identity matches.
	 */
	private function matches_update( string $query, string $table, string $column, int $identity ): bool {
		if ( $identity < 1 ) {
			return false;
		}

		$pattern = '/\AUPDATE\s+`?' . preg_quote( $table, '/' ) . '`?\s+SET\b.*\bWHERE\b.*\b' . preg_quote( $column, '/' ) . '\s*=\s*' . $identity . '(?:\s|\z)/is';
		return 1 === preg_match( $pattern, $query );
	}
}
