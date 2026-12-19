<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the established CLI test filename.
/**
 * Command-line coverage for the read-only transaction-state probe.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';

$failures       = array();
$record_failure = static function ( bool $passed, string $case_name, string $invariant ) use ( &$failures ): void {
	if ( ! $passed ) {
		$failures[] = $case_name . ': ' . $invariant;
	}
};

$scenario_expectations = array(
	'active'                     => array(
		'result'   => true,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT' ),
	),
	'idle'                       => array(
		'result'   => false,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'idle_numeric'               => array(
		'result'   => false,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'save_failed'                => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT' ),
	),
	'throw'                      => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT' ),
	),
	'missing'                    => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'other_error'                => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'release_throw'              => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT' ),
	),
	'diagnostic_throw'           => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'diagnostic_error'           => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'diagnostic_empty_error'     => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT', 'SHOW ERRORS LIMIT 1' ),
	),
	'initial_suppress_throw'     => array(
		'result'   => null,
		'commands' => array(),
	),
	'restore_throw_after_apply'  => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT' ),
	),
	'restore_throw_before_apply' => array(
		'result'   => null,
		'commands' => array( 'SAVEPOINT', 'RELEASE SAVEPOINT' ),
	),
);

$run_case = static function ( string $scenario, bool $initial_suppression ) use ( $record_failure, $scenario_expectations ): void {
	$case_name = sprintf(
		'%s (initial suppress_errors=%s)',
		$scenario,
		$initial_suppression ? 'true' : 'false'
	);
	$db        = new class( $scenario, $initial_suppression ) {
		/**
		 * Synthetic fault selected for this case.
		 *
		 * @var string
		 */
		public string $scenario;

		/**
		 * Native-style last database error cell, including the selected malformed value.
		 *
		 * @var string|int
		 */
		public $last_error = '';

		/**
		 * Native-style error-suppression state and method.
		 *
		 * @var bool
		 */
		public bool $suppress_errors;

		/**
		 * SQL commands received by the fake.
		 *
		 * @var list<string>
		 */
		public array $queries = array();

		/**
		 * Result formats requested by diagnostic reads.
		 *
		 * @var list<mixed>
		 */
		public array $row_formats = array();

		/**
		 * Suppression changes, including whether a selected call applied.
		 *
		 * @var list<array{requested: bool, previous: bool, applied: bool, threw: bool, returned: bool|null}>
		 */
		public array $suppression_calls = array();

		/**
		 * Suppression value returned by the successful initial call, if any.
		 *
		 * @var bool|null
		 */
		public ?bool $captured_suppression = null;

		/**
		 * Number of transaction-control statements seen by the fake.
		 *
		 * @var int
		 */
		public int $transaction_statement_count = 0;

		/**
		 * Number of persistent data or schema statements seen by the fake.
		 *
		 * @var int
		 */
		public int $persistent_statement_count = 0;

		/**
		 * Initialize this fake with one selected fault and suppression state.
		 *
		 * @param string $scenario Synthetic fault name.
		 * @param bool   $initial_suppression Initial wpdb suppression state.
		 */
		public function __construct( string $scenario, bool $initial_suppression ) {
			$this->scenario        = $scenario;
			$this->suppress_errors = $initial_suppression;
		}

		/**
		 * Match wpdb's old-state return and new-state assignment behavior.
		 *
		 * @param bool $suppress Whether to suppress errors.
		 * @return bool Previous suppression state.
		 * @throws RuntimeException When this case injects a suppression failure.
		 */
		public function suppress_errors( bool $suppress = true ): bool {
			$previous                  = $this->suppress_errors;
			$index                     = count( $this->suppression_calls );
			$this->suppression_calls[] = array(
				'requested' => $suppress,
				'previous'  => $previous,
				'applied'   => false,
				'threw'     => false,
				'returned'  => null,
			);

			if ( 0 === $index && 'initial_suppress_throw' === $this->scenario ) {
				$this->suppression_calls[ $index ]['threw'] = true;
				throw new RuntimeException( 'Synthetic initial suppression failure.' );
			}

			if ( 1 === $index && 'restore_throw_before_apply' === $this->scenario ) {
				$this->suppression_calls[ $index ]['threw'] = true;
				throw new RuntimeException( 'Synthetic restoration failure before apply.' );
			}

			$this->suppress_errors                        = $suppress;
			$this->suppression_calls[ $index ]['applied'] = true;
			if ( 0 === $index ) {
				$this->captured_suppression = $previous;
			}

			if ( 1 === $index && 'restore_throw_after_apply' === $this->scenario ) {
				$this->suppression_calls[ $index ]['threw'] = true;
				throw new RuntimeException( 'Synthetic restoration failure after apply.' );
			}

			$this->suppression_calls[ $index ]['returned'] = $previous;
			return $previous;
		}

		/**
		 * Record a query and apply only the selected synthetic fault.
		 *
		 * @param string $query Query text from the transaction-state probe.
		 * @return int|false Synthetic wpdb query result.
		 * @throws RuntimeException When this case injects a query failure.
		 */
		public function query( string $query ): int|false {
			$this->queries[] = $query;
			if ( preg_match( '/^(?:START TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $query ) ) {
				++$this->transaction_statement_count;
			}
			if ( preg_match( '/^(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $query ) ) {
				++$this->persistent_statement_count;
			}

			if ( 'SAVEPOINT' === substr( $query, 0, 9 ) ) {
				if ( 'throw' === $this->scenario ) {
					throw new RuntimeException( 'Synthetic SAVEPOINT failure.' );
				}
				if ( 'save_failed' === $this->scenario ) {
					$this->last_error = 'Synthetic SAVEPOINT error.';
					return false;
				}
			}

			if ( 'RELEASE SAVEPOINT' === substr( $query, 0, 17 ) ) {
				if ( 'release_throw' === $this->scenario ) {
					throw new RuntimeException( 'Synthetic RELEASE failure.' );
				}
				if ( in_array( $this->scenario, array( 'active', 'restore_throw_after_apply', 'restore_throw_before_apply' ), true ) ) {
					return 0;
				}
				$this->last_error = 'Synthetic RELEASE error.';
				return false;
			}

			return 0;
		}

		/**
		 * Match wpdb's diagnostic query clearing and selected result failures.
		 *
		 * @param string $query Diagnostic query text.
		 * @param mixed  $format Requested result format.
		 * @return array<string, int|string>|null Diagnostic row or no row.
		 * @throws RuntimeException When this case injects a diagnostic read failure.
		 */
		public function get_row( string $query, $format ): ?array {
			$this->queries[]     = $query;
			$this->row_formats[] = $format;
			$this->last_error    = '';

			if ( 'diagnostic_throw' === $this->scenario ) {
				throw new RuntimeException( 'Synthetic diagnostic read failure.' );
			}
			if ( 'diagnostic_error' === $this->scenario ) {
				$this->last_error = 'Synthetic diagnostic read error.';
				return array( 'Code' => 1305 );
			}
			if ( 'diagnostic_empty_error' === $this->scenario ) {
				$this->last_error = 0;
				return array( 'Code' => 1305 );
			}
			if ( 'missing' === $this->scenario ) {
				return null;
			}
			if ( 'idle' === $this->scenario ) {
				return array( 'Code' => '1305' );
			}
			if ( 'idle_numeric' === $this->scenario ) {
				return array( 'Code' => 1305 );
			}

			return array( 'Code' => 2006 );
		}
	};

	$escaped = false;
	$actual  = null;
	try {
		$actual = Free_Library_Transaction_State::is_active( $db );
	} catch ( Throwable ) {
		$escaped = true;
	}

	$record_failure( ! $escaped, $case_name, 'returns without an exception escaping' );
	if ( ! $escaped ) {
		$record_failure(
			$scenario_expectations[ $scenario ]['result'] === $actual,
			$case_name,
			'has the expected active, idle, or unavailable result'
		);
	}

	$expected_capture = 'initial_suppress_throw' === $scenario ? null : $initial_suppression;
	$record_failure(
		$expected_capture === $db->captured_suppression,
		$case_name,
		'captures the previous suppression state only after a successful initial call'
	);
	$expected_call_count = 'initial_suppress_throw' === $scenario ? 1 : 2;
	$record_failure(
		count( $db->suppression_calls ) === $expected_call_count,
		$case_name,
		'attempts the expected suppression changes'
	);

	$initial_call = $db->suppression_calls[0] ?? array();
	if ( 'initial_suppress_throw' === $scenario ) {
		$record_failure(
			true === ( $initial_call['requested'] ?? null )
				&& $initial_call['previous'] === $initial_suppression
			&& false === ( $initial_call['applied'] ?? null )
			&& true === ( $initial_call['threw'] ?? null )
			&& null === ( $initial_call['returned'] ?? null ),
			$case_name,
			'the initial fault occurs before changing or capturing suppression state'
		);
	} else {
		$record_failure(
			true === ( $initial_call['requested'] ?? null )
				&& $initial_call['previous'] === $initial_suppression
			&& true === ( $initial_call['applied'] ?? null )
			&& false === ( $initial_call['threw'] ?? null )
				&& $initial_call['returned'] === $initial_suppression,
			$case_name,
			'the initial suppression call applies true and returns the prior state'
		);

		$restore_call         = $db->suppression_calls[1] ?? array();
		$restore_before_apply = 'restore_throw_before_apply' === $scenario;
		$restore_after_apply  = 'restore_throw_after_apply' === $scenario;
		$record_failure(
			$restore_call['requested'] === $initial_suppression
			&& ( ! $restore_before_apply ) === ( $restore_call['applied'] ?? null )
			&& ( $restore_before_apply || $restore_after_apply ) === ( $restore_call['threw'] ?? null ),
			$case_name,
			'the restoration call is attempted with the captured state and records its selected fault timing'
		);

		if ( ! $restore_before_apply ) {
			$record_failure(
				$initial_suppression === $db->suppress_errors,
				$case_name,
				'restores the captured suppression state when restoration applied'
			);
		}
	}

	$record_failure( '' === $db->last_error, $case_name, 'clears the diagnostic error cell before returning' );

	$expected_commands = $scenario_expectations[ $scenario ]['commands'];
	$observed_commands = array();
	$savepoint_name    = null;
	$released_name     = null;
	foreach ( $db->queries as $query ) {
		if ( preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $query, $matches ) ) {
			$observed_commands[] = 'SAVEPOINT';
			$savepoint_name      = $matches[1];
		} elseif ( preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $query, $matches ) ) {
			$observed_commands[] = 'RELEASE SAVEPOINT';
			$released_name       = $matches[1];
		} elseif ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$observed_commands[] = 'SHOW ERRORS LIMIT 1';
		} else {
			$observed_commands[] = 'UNEXPECTED';
		}
	}
	$record_failure(
		$expected_commands === $observed_commands,
		$case_name,
		'uses only the expected nonpersistent probe command sequence'
	);
	if ( in_array( 'RELEASE SAVEPOINT', $expected_commands, true ) ) {
		$record_failure(
			is_string( $savepoint_name ) && $savepoint_name === $released_name,
			$case_name,
			'releases the same generated savepoint that it created'
		);
	}

	$record_failure( 0 === $db->transaction_statement_count, $case_name, 'does not start or complete a transaction' );
	$record_failure( 0 === $db->persistent_statement_count, $case_name, 'does not issue DML or DDL' );

	$expected_row_reads = in_array( 'SHOW ERRORS LIMIT 1', $expected_commands, true ) ? 1 : 0;
	$record_failure(
		count( $db->row_formats ) === $expected_row_reads,
		$case_name,
		'reads a diagnostic row only when the command sequence requires it'
	);
	foreach ( $db->row_formats as $format ) {
		$record_failure( ARRAY_A === $format, $case_name, 'requests the diagnostic row in ARRAY_A format' );
	}
};

foreach ( array( false, true ) as $initial_suppression ) {
	foreach ( array_keys( $scenario_expectations ) as $scenario ) {
		$run_case( $scenario, $initial_suppression );
	}
}

if ( ! empty( $failures ) ) {
	fprintf(
		STDERR,
		"transaction-state: %d failure(s) across %d cases\n%s\n",
		count( $failures ),
		2 * count( $scenario_expectations ),
		implode( "\n", $failures )
	);
	exit( 1 );
}

printf( "transaction-state: %d cases passed\n", 2 * count( $scenario_expectations ) );
