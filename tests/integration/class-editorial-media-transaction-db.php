<?php
/**
 * Native media transaction fault connection for the fixed completion protocol.
 *
 * @package FreeLibraryTests
 */

/** Lose only a course revision write or a successful native COMMIT acknowledgement. */
final class Editorial_Media_Transaction_DB extends wpdb {
	/**
	 * One finite fixture fault.
	 *
	 * @var string
	 */
	public string $media_fault = '';
	/**
	 * Whether the selected fault fired.
	 *
	 * @var bool
	 */
	public bool $media_fault_fired = false;
	/**
	 * Whether the native driver committed successfully.
	 *
	 * @var bool
	 */
	public bool $media_native_commit = false;
	/**
	 * Whether an earlier native track/source mutation succeeded.
	 *
	 * @var bool
	 */
	public bool $media_native_mutation = false;
	/**
	 * Exact prepared course revision statement for the owned operation.
	 *
	 * @var string
	 */
	public string $media_revision_query = '';
	/**
	 * Exact operation controls, excluding fixture setup and cleanup.
	 *
	 * @var array
	 */
	public array $media_controls = array();

	/**
	 * Execute ordinary SQL natively and inject only the selected finite fault.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|bool Native result or lost acknowledgement.
	 * @throws RuntimeException After a successful native commit in the throwing case.
	 */
	public function query( $query ) {
		$sql = strtoupper( trim( (string) $query ) );
		if ( preg_match( '/\A(?:START TRANSACTION|COMMIT|ROLLBACK)(?:\s|\z)/', $sql ) ) {
			$this->media_controls[] = $sql;
		}
		$unquoted_sql = str_replace( chr( 96 ), '', $sql );
		if ( 'revision_false' === $this->media_fault && ! $this->media_fault_fired && '' !== $this->media_revision_query && $this->media_revision_query === (string) $query ) {
			editorial_rehearsal_assert( $this->media_native_mutation, 'media_completion:revision_fault_precedes_native_mutation' );
			$this->flush();
			$this->media_fault_fired = true;
			$this->last_query        = (string) $query;
			$this->last_error        = 'Fixture course revision write failed.';
			$this->last_result       = array();
			$this->num_rows          = 0;
			$this->rows_affected     = 0;
			return false;
		}
		$result = parent::query( $query );
		if ( is_int( $result ) && 0 < $result && preg_match( '/\A(?:UPDATE|INSERT INTO|DELETE FROM) ' . preg_quote( strtoupper( $this->prefix . 'iarf_lms_media_' ), '/' ) . '(?:TRACKS|SOURCES)(?:\s|\z)/', $unquoted_sql ) ) {
			$this->media_native_mutation = true;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' !== $sql || ! is_int( $result ) || 0 > $result || '' !== $this->last_error ) {
			return $result;
		}
		$this->media_native_commit = true;
		if ( ! $this->media_fault_fired && in_array( $this->media_fault, array( 'commit_false', 'commit_throw' ), true ) ) {
			$this->media_fault_fired = true;
			if ( 'commit_throw' === $this->media_fault ) {
				throw new RuntimeException( 'Fixture lost a successful media COMMIT acknowledgement.' );
			}
			return false;
		}
		return $result;
	}
}
