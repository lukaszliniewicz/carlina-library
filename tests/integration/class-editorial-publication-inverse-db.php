<?php
/**
 * Exact native statement boundaries for publication versus conversion inverse.
 *
 * @package FreeLibraryTests
 */

/** Native wpdb connection; only the selected final boundary can fail. */
final class Editorial_Publication_Inverse_DB extends wpdb {
	/**
	 * Exact synthetic item identity.
	 *
	 * @var int
	 */
	public int $inverse_item = 0;
	/**
	 * Exact apply-created version identity.
	 *
	 * @var int
	 */
	public int $inverse_version = 0;
	/**
	 * Fixed operation, baseline, promotion or inverse.
	 *
	 * @var string
	 */
	public string $inverse_operation = '';
	/**
	 * Finite final-promotion fault.
	 *
	 * @var string
	 */
	public string $inverse_fault = '';
	/**
	 * Fault reached its real boundary.
	 *
	 * @var bool
	 */
	public bool $inverse_fault_fired = false;
	/**
	 * Actual native final commit succeeded.
	 *
	 * @var bool
	 */
	public bool $inverse_final_committed = false;
	/**
	 * Final commit was attempted.
	 *
	 * @var bool
	 */
	public bool $inverse_final_attempted = false;
	/**
	 * Transaction starts observed.
	 *
	 * @var int
	 */
	public int $inverse_starts = 0;
	/**
	 * Commits attempted, including the preflight.
	 *
	 * @var int
	 */
	public int $inverse_commits = 0;
	/**
	 * Exact native controls, without SQL contents.
	 *
	 * @var array
	 */
	public array $inverse_controls = array();
	/**
	 * Forbidden effects after acknowledgement loss.
	 *
	 * @var int
	 */
	public int $inverse_after_unknown = 0;
	/**
	 * First exact identity lock was observed.
	 *
	 * @var bool
	 */
	public bool $inverse_lock_observed = false;
	/**
	 * Callback immediately before native START.
	 *
	 * @var callable|null
	 */
	public $inverse_before_start = null;
	/**
	 * Callback immediately after native START.
	 *
	 * @var callable|null
	 */
	public $inverse_after_start = null;
	/**
	 * Callback immediately before exact identity lock.
	 *
	 * @var callable|null
	 */
	public $inverse_before_lock = null;
	/**
	 * Callback immediately after successful exact identity lock.
	 *
	 * @var callable|null
	 */
	public $inverse_after_lock = null;

	/**
	 * Execute real native SQL; faults never invent success or rollback.
	 *
	 * @param string $query Actual prepared SQL.
	 * @return int|bool Native result, except selected false/throw boundary.
	 * @throws RuntimeException After actual successful final commit only.
	 */
	public function query( $query ) {
		$sql = strtoupper( trim( (string) $query ) );
		$sql = str_replace( chr( 96 ), '', $sql );
		if ( $this->inverse_final_attempted && $this->inverse_fault_fired && in_array( $this->inverse_fault, array( 'commit_false', 'commit_throw' ), true ) && ( preg_match( '/\A(?:START|COMMIT|ROLLBACK|INSERT|UPDATE|DELETE|REPLACE)\b/', $sql ) || str_contains( $sql, strtoupper( $this->prefix . 'iarf_lms_' ) ) ) ) {
			++$this->inverse_after_unknown;
		}
		if ( preg_match( '/\A(?:START TRANSACTION|COMMIT|ROLLBACK)(?:\s|\z)/', $sql ) ) {
			$this->inverse_controls[] = $sql;
		}
		$start = 'START TRANSACTION' === $sql;
		if ( $start ) {
			++$this->inverse_starts;
			if ( is_callable( $this->inverse_before_start ) ) {
				$callback                   = $this->inverse_before_start;
				$this->inverse_before_start = null;
				$callback();
			}
		}
		$lock = false;
		if ( ! $this->inverse_lock_observed && str_starts_with( $sql, 'SELECT ID' ) && str_contains( $sql, strtoupper( $this->prefix . 'free_library_item_versions' ) ) ) {
			$lock = 'inverse' === $this->inverse_operation
				? str_ends_with( $sql, 'FOR UPDATE' ) && 1 === preg_match( '/\bITEM_ID\s*=\s*' . $this->inverse_item . '\b/', $sql )
				: str_ends_with( $sql, 'LOCK IN SHARE MODE' ) && 1 === preg_match( '/\bID\s*=\s*' . $this->inverse_version . '\b/', $sql );
		}
		if ( $lock ) {
			$this->inverse_lock_observed = true;
			if ( is_callable( $this->inverse_before_lock ) ) {
				( $this->inverse_before_lock )();
			}
		}
		if ( 'course_write_false' === $this->inverse_fault && ! $this->inverse_fault_fired && 2 === $this->inverse_starts && str_starts_with( $sql, 'UPDATE ' . strtoupper( $this->prefix . 'iarf_lms_courses' ) . ' SET ' ) && str_contains( $sql, 'PUBLISHED_REVISION_ID' ) ) {
			$this->inverse_fault_fired = true;
			$this->last_error          = 'Finite native publication pointer failure.';
			$this->last_result         = array();
			$this->num_rows            = 0;
			$this->rows_affected       = 0;
			return false;
		}
		$commit = 1 === preg_match( '/\ACOMMIT(?:\s|\z)/', $sql );
		$final  = $commit && 'promotion' === $this->inverse_operation && 2 === $this->inverse_starts;
		if ( $commit ) {
			++$this->inverse_commits;
		}
		if ( $final ) {
			$this->inverse_final_attempted = true;
		}
		$result = parent::query( $query );
		if ( $start && false !== $result && is_callable( $this->inverse_after_start ) ) {
			$callback                  = $this->inverse_after_start;
			$this->inverse_after_start = null;
			$callback();
		}
		if ( $lock && is_callable( $this->inverse_after_lock ) ) {
			editorial_rehearsal_assert( is_int( $result ) && 0 < $result && '' === $this->last_error, 'publication_inverse:first_identity_lock_missing' );
			( $this->inverse_after_lock )();
		}
		if ( $final && is_int( $result ) && 0 <= $result && '' === $this->last_error && 0 === $this->dbh->errno ) {
			$this->inverse_final_committed = true;
			if ( in_array( $this->inverse_fault, array( 'commit_false', 'commit_throw' ), true ) ) {
				$this->inverse_fault_fired = true;
				if ( 'commit_throw' === $this->inverse_fault ) {
					throw new RuntimeException( 'Finite lost native final COMMIT acknowledgement.' );
				}
				return false;
			}
		}
		return $result;
	}
}
