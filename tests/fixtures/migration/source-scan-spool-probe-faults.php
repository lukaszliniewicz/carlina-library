<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The shared CLI fixture keeps its forwarding port and fault matrix together.
/**
 * Shared fault probes for the source-scan spool session-idle admission.
 *
 * The forwarding port records transaction/write attempts and injects only
 * synthetic failures selected by the bounded matrix below.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Keep the shared CLI fault matrix and its forwarding port in one fixture.

/**
 * Forward the controlled or native database port with selected probe faults.
 */
final class Free_Library_Source_Scan_Spool_Probe_Fault_Port {
	/**
	 * Underlying native WordPress database object.
	 *
	 * @var object
	 */
	private $database;

	/**
	 * One selected synthetic failure name.
	 *
	 * @var string
	 */
	private $fault;

	/**
	 * Prepared statement text indexed by the database port's returned value.
	 *
	 * @var array<string,string>
	 */
	private $prepared_queries = array();

	/**
	 * Number of attempted START TRANSACTION statements.
	 *
	 * @var int
	 */
	private $start_transaction_count = 0;

	/**
	 * Number of attempted persistent DML or DDL statements.
	 *
	 * @var int
	 */
	private $persistent_statement_count = 0;

	/**
	 * Whether the selected synthetic fault was reached.
	 *
	 * @var bool
	 */
	private $fault_triggered = false;

	/**
	 * Reference to the underlying public WordPress database error cell.
	 *
	 * @var string
	 */
	public $last_error;

	/**
	 * Forward selected database methods while observing bounded test effects.
	 *
	 * @param object $database Underlying native WordPress database object.
	 * @param string $fault Selected synthetic fault.
	 */
	public function __construct( object $database, string $fault ) {
		$this->database   = $database;
		$this->fault      = $fault;
		$this->last_error =& $database->last_error;
	}

	/**
	 * Forward statement preparation and remember its SQL for write counting.
	 *
	 * @param mixed ...$arguments Original database-port arguments.
	 * @return mixed
	 */
	public function prepare( ...$arguments ) {
		$query    = $arguments[0] ?? null;
		$prepared = $this->database->prepare( ...$arguments );
		if ( is_string( $query ) && is_string( $prepared ) ) {
			$this->prepared_queries[ $prepared ] = $query;
		}
		return $prepared;
	}

	/**
	 * Forward a query, recording persistence attempts and selected faults.
	 *
	 * @param mixed ...$arguments Original database-port arguments.
	 * @return mixed
	 * @throws RuntimeException When the selected synthetic query failure is reached.
	 */
	public function query( ...$arguments ) {
		$query = $arguments[0] ?? null;
		$sql   = is_string( $query ) && isset( $this->prepared_queries[ $query ] ) ? $this->prepared_queries[ $query ] : $query;
		$this->record_statement( $sql );

		if ( 'savepoint_throw' === $this->fault && is_string( $sql ) && 1 === preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			$this->fault_triggered = true;
			throw new RuntimeException( 'Synthetic SAVEPOINT failure.' );
		}
		if ( 'release_throw' === $this->fault && is_string( $sql ) && 1 === preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			$this->fault_triggered = true;
			throw new RuntimeException( 'Synthetic RELEASE SAVEPOINT failure.' );
		}

		return $this->database->query( ...$arguments );
	}

	/**
	 * Forward one row read or inject the selected synthetic diagnostic result.
	 *
	 * @param mixed ...$arguments Original database-port arguments.
	 * @return mixed
	 * @throws RuntimeException When the selected synthetic diagnostic read throws.
	 */
	public function get_row( ...$arguments ) {
		$query = $arguments[0] ?? null;
		if ( 'diagnostic_throw' === $this->fault && 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->fault_triggered = true;
			throw new RuntimeException( 'Synthetic diagnostic read failure.' );
		}

		$result = $this->database->get_row( ...$arguments );
		if ( 'diagnostic_error' === $this->fault && 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->fault_triggered = true;
			$this->last_error      = 'Synthetic diagnostic error.';
		}
		return $result;
	}

	/**
	 * Forward a bounded result-set read unchanged.
	 *
	 * @param mixed ...$arguments Original database-port arguments.
	 * @return mixed
	 */
	public function get_results( ...$arguments ) {
		return $this->database->get_results( ...$arguments );
	}

	/**
	 * Forward the database error-suppression call unchanged.
	 *
	 * @param mixed ...$arguments Original database-port arguments.
	 * @return mixed
	 */
	public function suppress_errors( ...$arguments ) {
		return $this->database->suppress_errors( ...$arguments );
	}

	/**
	 * Return the observed START TRANSACTION attempt count.
	 */
	public function start_transaction_count(): int {
		return $this->start_transaction_count;
	}

	/**
	 * Return the observed persistent DML/DDL attempt count.
	 */
	public function persistent_statement_count(): int {
		return $this->persistent_statement_count;
	}

	/**
	 * Return whether the selected synthetic failure was exercised.
	 */
	public function fault_triggered(): bool {
		return $this->fault_triggered;
	}

	/**
	 * Count transaction starts and persistent SQL without changing the query.
	 *
	 * @param mixed $sql Raw statement to classify.
	 */
	private function record_statement( $sql ): void {
		if ( ! is_string( $sql ) ) {
			return;
		}
		if ( 1 === preg_match( '/^\s*START\s+TRANSACTION\b/i', $sql ) ) {
			++$this->start_transaction_count;
		}
		if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $sql ) ) {
			++$this->persistent_statement_count;
		}
	}
}

/**
 * Exercise four synthetic probe faults with both initial suppression states.
 *
 * @param object                 $db Controlled or native WordPress database object.
 * @param callable               $verifier Read-only schema verifier supplied by the fixture.
 * @param array<array-key,mixed> $create_request Valid synthetic create request supplied by the fixture.
 * @throws RuntimeException When a precondition or fault assertion fails.
 */
function free_library_source_scan_spool_probe_faults( object $db, callable $verifier, array $create_request ): void {
	if ( ! property_exists( $db, 'prefix' ) || ! is_string( $db->prefix ) || ! property_exists( $db, 'suppress_errors' ) || ! is_bool( $db->suppress_errors ) || ! property_exists( $db, 'last_error' ) ) {
		throw new RuntimeException( 'The source-scan spool fault fixture requires native wpdb public cells.' );
	}

	$original_suppression = $db->suppress_errors;
	try {
		foreach ( array( 'savepoint_throw', 'release_throw', 'diagnostic_throw', 'diagnostic_error' ) as $fault ) {
			foreach ( array( false, true ) as $initial_suppression ) {
				try {
					$db->suppress_errors( $initial_suppression );
					$port   = new Free_Library_Source_Scan_Spool_Probe_Fault_Port( $db, $fault );
					$store  = new Free_Library_Source_Scan_Spool_Store(
						$port,
						$db->prefix,
						$verifier,
						static function (): string {
							return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
						},
						static function (): string {
							return '2026-10-23 12:00:00';
						}
					);
					$result = $store->create( $create_request );

					if ( 'unavailable' !== ( $result['state'] ?? null ) || 'transient_failure' !== ( $result['reason_code'] ?? null ) ) {
						throw new RuntimeException( 'The source-scan spool probe fault did not return unavailable/transient_failure.' );
					}
					if ( ! $port->fault_triggered() ) {
						throw new RuntimeException( 'The selected source-scan spool probe fault was not reached.' );
					}
					if ( $db->suppress_errors !== $initial_suppression ) {
						throw new RuntimeException( 'Suppression restoration failed for ' . $fault . ' with initial state ' . ( $initial_suppression ? 'true' : 'false' ) . '.' );
					}
					if ( 0 !== $port->start_transaction_count() || 0 !== $port->persistent_statement_count() ) {
						throw new RuntimeException( 'The source-scan spool probe fault attempted transaction start or persistent SQL.' );
					}
				} finally {
					$db->suppress_errors( $original_suppression );
				}
			}
		}
	} finally {
		$db->suppress_errors( $original_suppression );
	}
}
