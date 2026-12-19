<?php
/**
 * Native deferred-caption acceptance connection.
 *
 * @package FreeLibraryTests
 */

/** Native connection with one bounded hook and real lost-COMMIT injection. */
class Editorial_Caption_Coordination_DB extends wpdb {

	/**
	 * One-shot native query hook.
	 *
	 * @var Closure|null
	 */
	public $caption_hook = null;

	/**
	 * Lose only the acknowledged native COMMIT response.
	 *
	 * @var bool
	 */
	public bool $caption_lose_commit = false;

	/**
	 * Execute native SQL before injecting an observation or lost response.
	 *
	 * @param string $query Native statement.
	 * @return int|bool Native result or the deliberately lost response.
	 */
	public function query( $query ) {
		$result = parent::query( $query );
		if ( null !== $this->caption_hook ) {
			// Nested observation must preserve the outer wpdb result envelope.
			$fields   = array( 'last_result', 'last_query', 'col_info', 'num_rows', 'rows_affected', 'insert_id', 'last_error' );
			$envelope = array();
			foreach ( $fields as $field ) {
				$envelope[ $field ] = $this->$field;
			}
			try {
				( $this->caption_hook )( $this, (string) $query, $result );
			} finally {
				foreach ( $envelope as $field => $value ) {
					$this->$field = $value;
				}
			}
		}
		if ( $this->caption_lose_commit && 0 === $result && 'COMMIT AND NO CHAIN NO RELEASE' === trim( (string) $query ) ) {
			$this->caption_lose_commit = false;
			return false;
		}
		return $result;
	}
}
