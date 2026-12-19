<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Preserve the contract-mandated standalone .test.php fixture name.
// phpcs:ignoreFile Universal.Files.SeparateFunctionsFromOO.Mixed -- This standalone fixture needs a global WordPress callback beside its synthetic database port.
/**
 * Focused synthetic coverage for upload staging persistence.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-upload-version-persistence.php';

/** Current synthetic WordPress principal callback. */
function get_current_user_id(): int {
	++$GLOBALS['upload_persistence_actor_calls'];
	if ( $GLOBALS['upload_persistence_actor_swap_on_call'] === $GLOBALS['upload_persistence_actor_calls'] ) {
		$GLOBALS['upload_persistence_actor'] = 99;
	}
	return $GLOBALS['upload_persistence_actor'];
}

/**
 * Small stateful database fake that records command boundaries and selected faults.
 */
final class Upload_Version_Persistence_Fake_Database {
	/**
	 * Current synthetic database diagnostic, including malformed injected values.
	 *
	 * @var mixed
	 */
	public $last_error = '';
	/**
	 * Synthetic last-insert ID cell, including stale and malformed values.
	 *
	 * @var mixed
	 */
	public $insert_id = 0;
	/**
	 * Current error suppression state.
	 *
	 * @var bool
	 */
	public bool $suppress_errors = false;
	/**
	 * Prefix consumed by the real fixed table registry.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';
	/**
	 * Persisted synthetic rows keyed by canonical ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $rows = array();
	/**
	 * Ordered callback and SQL command evidence.
	 *
	 * @var list<string>
	 */
	public array $events = array();
	/**
	 * Exact payloads received by synthetic inserts.
	 *
	 * @var list<array<string, mixed>>
	 */
	public array $insert_payloads = array();
	/**
	 * Exact payloads and predicates received by synthetic updates.
	 *
	 * @var list<array{data:array<string, mixed>,where:array<string, mixed>}>
	 */
	public array $update_payloads = array();
	/**
	 * Number of synthetic insert callbacks.
	 *
	 * @var int
	 */
	public int $insert_calls = 0;
	/**
	 * Number of synthetic update callbacks.
	 *
	 * @var int
	 */
	public int $update_calls = 0;
	/**
	 * Number of synthetic prepare callbacks.
	 *
	 * @var int
	 */
	public int $prepare_calls = 0;
	/**
	 * Number of selected-row reads, excluding transaction diagnostics.
	 *
	 * @var int
	 */
	public int $select_calls = 0;
	/**
	 * Native or malformed insert result to return.
	 *
	 * @var mixed
	 */
	public mixed $insert_return = 1;
	/**
	 * Native or malformed update result to return.
	 *
	 * @var mixed
	 */
	public mixed $update_return = 1;
	/**
	 * Whether the fake applies its insert before returning.
	 *
	 * @var bool
	 */
	public bool $apply_insert = true;
	/**
	 * Whether the fake applies its update before returning.
	 *
	 * @var bool
	 */
	public bool $apply_update = true;
	/**
	 * Whether insert publishes a fresh insert_id.
	 *
	 * @var bool
	 */
	public bool $set_insert_id = true;
	/**
	 * Whether insert throws after applying its write.
	 *
	 * @var bool
	 */
	public bool $throw_insert_after_apply = false;
	/**
	 * Whether update throws after applying its write.
	 *
	 * @var bool
	 */
	public bool $throw_update_after_apply = false;
	/**
	 * Whether insert returns a fresh database diagnostic.
	 *
	 * @var bool
	 */
	public bool $insert_diagnostic = false;
	/**
	 * Whether update returns a fresh database diagnostic.
	 *
	 * @var bool
	 */
	public bool $update_diagnostic = false;
	/**
	 * Whether update stores a partial metadata value.
	 *
	 * @var bool
	 */
	public bool $update_partial_metadata = false;
	/**
	 * Whether update removes its row before readback.
	 *
	 * @var bool
	 */
	public bool $update_drop_row = false;
	/**
	 * Whether the transaction-state fake reports an active transaction.
	 *
	 * @var bool
	 */
	public bool $transaction_active = false;
	/**
	 * Whether the transaction-state fake reports an unknown result.
	 *
	 * @var bool
	 */
	public bool $transaction_unknown = false;
	/**
	 * Native or malformed autocommit session result.
	 *
	 * @var mixed
	 */
	public mixed $autocommit = 1;
	/**
	 * Optional conversion of returned integer cells to canonical strings.
	 *
	 * @var string|null
	 */
	public ?string $row_integer_mode = null;
	/**
	 * Selected row fault or malformed prepare behavior.
	 *
	 * @var string|null
	 */
	public ?string $row_fault = null;
	/**
	 * Selected database-driver swap boundary.
	 *
	 * @var string|null
	 */
	public ?string $swap_driver_on = null;
	/**
	 * Selected principal swap boundary.
	 *
	 * @var string|null
	 */
	public ?string $swap_actor_on = null;
	/**
	 * Successor driver used by ownership fault cases.
	 *
	 * @var object|null
	 */
	public ?object $replacement_driver = null;
	/**
	 * Whether original suppression restore throws before applying.
	 *
	 * @var bool
	 */
	public bool $restore_throw_before_apply = false;
	/**
	 * Whether original suppression restore throws after applying.
	 *
	 * @var bool
	 */
	public bool $restore_throw_after_apply = false;
	/**
	 * Whether the fake saw insert_id reset immediately before insert.
	 *
	 * @var bool
	 */
	public bool $swap_saw_insert_id = false;
	/**
	 * Next synthetic primary key.
	 *
	 * @var int
	 */
	private int $next_id = 501;
	/**
	 * Exact primary key parsed from the last prepared SELECT.
	 *
	 * @var int
	 */
	private int $last_select_id = 0;

	/**
	 * Match wpdb suppression state transitions and optional restoration faults.
	 *
	 * @param bool $suppress Requested suppression state.
	 * @return bool Previous suppression state.
	 * @throws RuntimeException Injected suppression error.
	 */
	public function suppress_errors( bool $suppress = true ): bool {
		$this->events[] = 'suppress:' . ( $suppress ? 'true' : 'false' );
		if ( false === $suppress && $this->restore_throw_before_apply ) {
			throw new RuntimeException( 'Synthetic suppression restore failure before apply.' );
		}

		$previous              = $this->suppress_errors;
		$this->suppress_errors = $suppress;
		if ( false === $suppress && $this->restore_throw_after_apply ) {
			throw new RuntimeException( 'Synthetic suppression restore failure after apply.' );
		}
		return $previous;
	}

	/**
	 * Record the transaction-state helper's exact bounded probes.
	 *
	 * @param string $query SQL probe.
	 * @return int|false Synthetic database result.
	 */
	public function query( string $query ): int|false {
		$this->events[] = 'query:' . ( preg_match( '/^([A-Z ]+)/', $query, $match ) ? trim( $match[1] ) : 'other' );
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			return $this->transaction_active ? 0 : false;
		}
		return 0;
	}

	/**
	 * Return SHOW ERRORS evidence or one selected exact row.
	 *
	 * @param string $query Query text.
	 * @param mixed  $format Requested output format.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException Injected selected read failure.
	 */
	public function get_row( string $query, $format = null ): mixed {
		unset( $format );
		if ( str_starts_with( $query, 'SHOW ERRORS' ) ) {
			$this->events[]   = 'show-errors';
			$this->last_error = '';
			return array( 'Code' => $this->transaction_unknown ? 999 : 1305 );
		}

		$this->events[] = 'read';
		++$this->select_calls;
		$this->boundary_fault( 'read' );
		if ( 'throw_read' === $this->row_fault ) {
			throw new RuntimeException( 'Synthetic selected row failure.' );
		}
		if ( 'diagnostic' === $this->row_fault ) {
			$this->last_error = 'Synthetic read diagnostic.';
		}
		if ( ! array_key_exists( $this->last_select_id, $this->rows ) ) {
			return null;
		}

		$row = $this->rows[ $this->last_select_id ];
		if ( 'missing_key' === $this->row_fault ) {
			unset( $row['source_metadata'] );
		} elseif ( 'wrong_id' === $this->row_fault ) {
			$row['id'] = (string) ( $this->last_select_id + 1 );
		} elseif ( 'item' === $this->row_fault ) {
			$row['item_id'] = 1;
		} elseif ( 'metadata' === $this->row_fault ) {
			$row['source_metadata'] = 'different bytes';
		} elseif ( 'flags' === $this->row_fault ) {
			$row['is_encrypted'] = '2';
		} elseif ( 'canonical_integer' === $this->row_fault ) {
			$row['author_id'] = '042';
		} elseif ( 'null_vs_empty' === $this->row_fault ) {
			$row['original_filename'] = '';
		} elseif ( 'reference' === $this->row_fault ) {
			$row['source_version_id'] = '01';
		} elseif ( 'physical_extra' === $this->row_fault ) {
			$row['variant_label'] = 'physical-only';
		}

		return $this->format_row( $row );
	}

	/**
	 * Prepare the service's fixed identifier and exact ID query.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$arguments Fixed table and row ID.
	 * @return mixed Prepared SQL or an injected malformed result.
	 */
	public function prepare( string $query, ...$arguments ): mixed {
		$this->events[] = 'prepare';
		++$this->prepare_calls;
		$this->boundary_fault( 'prepare' );
		if ( 'empty_prepare' === $this->row_fault ) {
			return '';
		}
		$table                = (string) ( $arguments[0] ?? '' );
		$this->last_select_id = (int) ( $arguments[1] ?? 0 );
		$query                = str_replace( '%i', '`' . $table . '`', $query );
		return str_replace( '%d', (string) $this->last_select_id, $query );
	}

	/**
	 * Return the fixed-session autocommit state.
	 *
	 * @param string $query Fixed session query.
	 * @return mixed Native or malformed synthetic result.
	 */
	public function get_var( string $query ): mixed {
		$this->events[] = 'autocommit';
		unset( $query );
		return $this->autocommit;
	}

	/**
	 * Apply or fault one synthetic fixed-field insert.
	 *
	 * @param string               $table Mapped table.
	 * @param array<string, mixed> $data  Canonical field map.
	 * @return mixed Native or injected result count.
	 * @throws RuntimeException Injected post-apply uncertainty.
	 */
	public function insert( string $table, array $data ): mixed {
		unset( $table );
		$this->events[] = 'insert';
		++$this->insert_calls;
		$this->swap_saw_insert_id = 0 === $this->insert_id;
		$this->insert_payloads[]  = $data;
		$this->boundary_fault( 'insert' );
		$version_id = $this->next_id++;
		if ( $this->apply_insert ) {
			$this->rows[ $version_id ] = array_merge( array( 'id' => $version_id ), $data );
		}
		if ( $this->set_insert_id ) {
			$this->insert_id = $version_id;
		}
		if ( $this->insert_diagnostic ) {
			$this->last_error = 'Synthetic insert diagnostic.';
		}
		if ( $this->throw_insert_after_apply ) {
			throw new RuntimeException( 'Synthetic insert acknowledgment loss.' );
		}
		return $this->insert_return;
	}

	/**
	 * Apply or fault one synthetic fixed-field update.
	 *
	 * @param string               $table Mapped table.
	 * @param array<string, mixed> $data  Proposed update.
	 * @param array<string, mixed> $where Exact caller predicates.
	 * @return mixed Native or injected result count.
	 * @throws RuntimeException Injected post-apply uncertainty.
	 */
	public function update( string $table, array $data, array $where ): mixed {
		unset( $table );
		$this->events[] = 'update';
		++$this->update_calls;
		$this->update_payloads[] = array(
			'data'  => $data,
			'where' => $where,
		);
		$this->boundary_fault( 'update' );
		$version_id = (int) ( $where['id'] ?? 0 );
		if ( $this->apply_update && array_key_exists( $version_id, $this->rows ) ) {
			$this->rows[ $version_id ] = array_replace( $this->rows[ $version_id ], $data );
			if ( $this->update_partial_metadata && array_key_exists( 'source_metadata', $data ) ) {
				$this->rows[ $version_id ]['source_metadata'] = (string) $data['source_metadata'] . ' ';
			}
			if ( $this->update_drop_row ) {
				unset( $this->rows[ $version_id ] );
			}
		}
		if ( $this->update_diagnostic ) {
			$this->last_error = 'Synthetic update diagnostic.';
		}
		if ( $this->throw_update_after_apply ) {
			throw new RuntimeException( 'Synthetic update acknowledgment loss.' );
		}
		return $this->update_return;
	}

	/**
	 * Inject one selected current-driver or principal change.
	 *
	 * @param string $boundary Current synthetic callback boundary.
	 */
	private function boundary_fault( string $boundary ): void {
		if ( $this->swap_driver_on === $boundary && null !== $this->replacement_driver ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Inject the selected synthetic driver replacement for this ownership boundary case.
			$GLOBALS['wpdb'] = $this->replacement_driver;
		}
		if ( $this->swap_actor_on === $boundary ) {
			$GLOBALS['upload_persistence_actor'] = 99;
		}
	}

	/**
	 * Return native integer columns as either integers or canonical database strings.
	 *
	 * @param array<string, mixed> $row Selected or inserted row.
	 * @return array<string, mixed>
	 */
	private function format_row( array $row ): array {
		if ( 'strings' === $this->row_integer_mode ) {
			foreach ( array( 'id', 'item_id', 'author_id', 'is_encrypted', 'playback_compatible', 'provider_managed', 'source_version_id' ) as $field ) {
				if ( isset( $row[ $field ] ) ) {
					$row[ $field ] = (string) $row[ $field ];
				}
			}
		}
		return $row;
	}
}

/**
 * Fail the focused regression with a concise invariant.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Failed invariant.
 */
function upload_persistence_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- This CLI regression reports failures directly to STDERR.
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

/**
 * Build the minimal accepted staged upload input.
 *
 * @return array<string, mixed>
 */
function upload_persistence_input(): array {
	return array(
		'item_id'           => 0,
		'author_id'         => 42,
		'file_type'         => 'pdf',
		'source_type'       => 'local_file',
		'source_value'      => " ./private/raw.pdf\n",
		'is_encrypted'      => 0,
		'original_filename' => null,
		'readiness_status'  => 'pending',
		'provider_managed'  => 1,
		'date_created'      => '2026-10-31 09:08:07',
	);
}

/**
 * Build all 17 fields using the service's explicit storage defaults.
 *
 * @return array<string, mixed>
 */
function upload_persistence_complete_input(): array {
	return array_replace(
		array(
			'playback_compatible' => 0,
			'version_role'        => 'main',
			'language_code'       => null,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_hash'         => null,
			'source_metadata'     => null,
		),
		upload_persistence_input()
	);
}

/**
 * Return an independent service and its empty synthetic original driver.
 *
 * @return array{database:Upload_Version_Persistence_Fake_Database,service:Free_Library_Upload_Version_Persistence}
 */
function upload_persistence_fixture(): array {
	$database = new Upload_Version_Persistence_Fake_Database();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the finite synthetic driver for this isolated service call.
	$GLOBALS['wpdb']                                  = $database;
	$GLOBALS['upload_persistence_actor']              = 42;
	$GLOBALS['upload_persistence_actor_calls']        = 0;
	$GLOBALS['upload_persistence_actor_swap_on_call'] = -1;
	return array(
		'database' => $database,
		'service'  => new Free_Library_Upload_Version_Persistence( $database, 42 ),
	);
}

/**
 * Test explicit defaults, canonical strings, exact readback, and stale ID reset.
 */
foreach ( array( 'native', 'strings' ) as $integer_mode ) {
	$fixture                    = upload_persistence_fixture();
	$database                   = $fixture['database'];
	$service                    = $fixture['service'];
	$database->insert_id        = 887;
	$database->row_integer_mode = 'strings' === $integer_mode ? 'strings' : null;
	$database->rows[998]        = array( 'id' => 998 ) + upload_persistence_complete_input();
	$row                        = $service->insert( upload_persistence_input() );

	upload_persistence_assert( is_array( $row ), 'Healthy ' . $integer_mode . ' insert should return a proved row.' );
	upload_persistence_assert( 501 === $database->insert_id || '501' === $database->insert_id, 'Insert must replace a stale ID with the fresh canonical ID.' );
	upload_persistence_assert( $database->swap_saw_insert_id, 'The service must reset insert_id immediately before insert.' );
	upload_persistence_assert( 17 === count( $database->insert_payloads[0] ), 'Insert must persist the complete 17-field projection.' );
	upload_persistence_assert( 0 === $database->insert_payloads[0]['playback_compatible'], 'Omitted playback compatibility must be explicit zero.' );
	upload_persistence_assert( 'main' === $database->insert_payloads[0]['version_role'], 'Omitted version role must be explicit main.' );
	upload_persistence_assert( null === $database->insert_payloads[0]['source_hash'] && null === $database->insert_payloads[0]['source_metadata'], 'Nullable defaults must be explicit NULL values.' );
	upload_persistence_assert( " ./private/raw.pdf\n" === $row['source_value'], 'Source strings must be preserved byte-for-byte.' );
	upload_persistence_assert( false === $database->suppress_errors, 'Original false suppression state must be restored.' );

	$expected_subset = array(
		'id'                => '501',
		'item_id'           => 0,
		'author_id'         => '42',
		'source_value'      => " ./private/raw.pdf\n",
		'original_filename' => null,
		'source_metadata'   => null,
	);
	$readback        = $service->read( 501, $expected_subset );
	upload_persistence_assert( is_array( $readback ) && $readback === $row, 'Healthy read must compare all supplied cells and return the raw row.' );
}

/**
 * Insert acknowledgment, diagnostics, ID, and uncertain-effect fault matrix.
 */
$insert_faults = array(
	'zero count'        => array(
		'return'     => 0,
		'apply'      => false,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'false count'       => array(
		'return'     => false,
		'apply'      => false,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'native true'       => array(
		'return'     => true,
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'string one'        => array(
		'return'     => '1',
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'wrong count'       => array(
		'return'     => 2,
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'false after apply' => array(
		'return'     => false,
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'throw after apply' => array(
		'return'     => 1,
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => false,
		'throw'      => true,
		'readback'   => false,
	),
	'fresh diagnostic'  => array(
		'return'     => 1,
		'apply'      => true,
		'set_id'     => true,
		'diagnostic' => true,
		'throw'      => false,
		'readback'   => false,
	),
	'missing fresh ID'  => array(
		'return'     => 1,
		'apply'      => true,
		'set_id'     => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
);
foreach ( $insert_faults as $name => $fault ) {
	$fixture                            = upload_persistence_fixture();
	$database                           = $fixture['database'];
	$database->insert_return            = $fault['return'];
	$database->apply_insert             = $fault['apply'];
	$database->set_insert_id            = $fault['set_id'];
	$database->insert_diagnostic        = $fault['diagnostic'];
	$database->throw_insert_after_apply = $fault['throw'];
	$result                             = $fixture['service']->insert( upload_persistence_input() );
	upload_persistence_assert( null === $result, 'Insert fault must be uncertain and return null: ' . $name );
	upload_persistence_assert( 0 === $database->select_calls, 'Insert fault must never use a readback to rescue its acknowledgment: ' . $name );
}

$fixture              = upload_persistence_fixture();
$database             = $fixture['database'];
$database->last_error = 17;
$result               = $fixture['service']->insert( upload_persistence_input() );
upload_persistence_assert( null === $result && 0 === $database->insert_calls && 0 === count( $database->events ), 'Malformed preexisting diagnostics must fail before any callback or query.' );

$fixture                 = upload_persistence_fixture();
$database                = $fixture['database'];
$database->insert_return = 1;
$database->apply_insert  = true;
$database->rows          = array();
$database->insert_id     = 0;
$database->row_fault     = 'physical_extra';
$result                  = $fixture['service']->insert( upload_persistence_input() );
upload_persistence_assert( null === $result, 'A selected physical-only column must fail the exact 18-key row contract.' );

/**
 * Invalid insert maps must be rejected before transaction probes or persistence.
 */
$invalid_inputs = array(
	'unknown column'      => array_replace( upload_persistence_input(), array( 'is_primary' => 1 ) ),
	'missing required'    => array_diff_key( upload_persistence_input(), array( 'date_created' => true ) ),
	'boolean flag'        => array_replace( upload_persistence_input(), array( 'is_encrypted' => true ) ),
	'floating flag'       => array_replace( upload_persistence_input(), array( 'is_encrypted' => 0.0 ) ),
	'wrong item'          => array_replace( upload_persistence_input(), array( 'item_id' => 2 ) ),
	'wrong actor'         => array_replace( upload_persistence_input(), array( 'author_id' => 43 ) ),
	'bad source type'     => array_replace( upload_persistence_input(), array( 'source_type' => 'remote_unknown' ) ),
	'bad readiness'       => array_replace( upload_persistence_input(), array( 'readiness_status' => 'complete' ) ),
	'string source ref'   => array_replace( upload_persistence_input(), array( 'source_version_id' => '2' ) ),
	'object source value' => array_replace( upload_persistence_input(), array( 'source_value' => new stdClass() ) ),
);
foreach ( $invalid_inputs as $name => $invalid ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	upload_persistence_assert( null === $fixture['service']->insert( $invalid ), 'Invalid insert map should be rejected: ' . $name );
	upload_persistence_assert( array() === $database->events && 0 === $database->insert_calls, 'Invalid insert map must cause no callbacks or queries: ' . $name );
}

/**
 * Selected read faults prove complete row validation, canonical integers, and exact NULL/string identity.
 */
$base_row    = array_merge( array( 'id' => 501 ), upload_persistence_complete_input() );
$read_faults = array(
	'missing row'          => array(
		'row_fault'       => null,
		'drop'            => true,
		'expected_author' => 42,
	),
	'missing key'          => array(
		'row_fault'       => 'missing_key',
		'drop'            => false,
		'expected_author' => 42,
	),
	'wrong ID'             => array(
		'row_fault'       => 'wrong_id',
		'drop'            => false,
		'expected_author' => 42,
	),
	'wrong item'           => array(
		'row_fault'       => 'item',
		'drop'            => false,
		'expected_author' => 42,
	),
	'wrong actor'          => array(
		'row_fault'       => null,
		'drop'            => false,
		'expected_author' => 43,
	),
	'wrong source ref'     => array(
		'row_fault'       => 'reference',
		'drop'            => false,
		'expected_author' => 42,
	),
	'metadata bytes'       => array(
		'row_fault'       => 'metadata',
		'drop'            => false,
		'expected_author' => 42,
	),
	'bad flag'             => array(
		'row_fault'       => 'flags',
		'drop'            => false,
		'expected_author' => 42,
	),
	'noncanonical integer' => array(
		'row_fault'       => 'canonical_integer',
		'drop'            => false,
		'expected_author' => 42,
	),
	'NULL versus empty'    => array(
		'row_fault'       => 'null_vs_empty',
		'drop'            => false,
		'expected_author' => 42,
	),
	'physical-only column' => array(
		'row_fault'       => 'physical_extra',
		'drop'            => false,
		'expected_author' => 42,
	),
);
foreach ( $read_faults as $name => $fault ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	if ( ! $fault['drop'] ) {
		$database->rows[501] = $base_row;
	}
	$database->row_fault = $fault['row_fault'];
	$expected            = array(
		'item_id'           => 0,
		'author_id'         => $fault['expected_author'],
		'original_filename' => null,
		'source_version_id' => null,
		'source_metadata'   => null,
	);
	$result              = $fixture['service']->read( 501, $expected );
	upload_persistence_assert( null === $result, 'Malformed or mismatched selected row must return null: ' . $name );
	upload_persistence_assert( 0 === $database->insert_calls && 0 === $database->update_calls, 'Read fault must not perform a data write: ' . $name );
}

/**
 * Read expectation shape is explicit and cannot silently default or widen.
 */
$invalid_expected = array(
	'empty'            => array(),
	'missing item'     => array( 'author_id' => 42 ),
	'missing actor'    => array( 'item_id' => 0 ),
	'zero actor'       => array(
		'item_id'   => 0,
		'author_id' => 0,
	),
	'unknown field'    => array(
		'item_id'       => 0,
		'author_id'     => 42,
		'variant_label' => 'no',
	),
	'mismatched ID'    => array(
		'id'        => 502,
		'item_id'   => 0,
		'author_id' => 42,
	),
	'boolean expected' => array(
		'item_id'      => 0,
		'author_id'    => 42,
		'is_encrypted' => false,
	),
);
foreach ( $invalid_expected as $name => $expected ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	upload_persistence_assert( null === $fixture['service']->read( 501, $expected ), 'Invalid read expectation must fail: ' . $name );
	upload_persistence_assert( array() === $database->events, 'Invalid read expectation must produce no callbacks: ' . $name );
}

/**
 * Constructor capture stays inert; a nonpositive captured principal fails before any database work.
 */
$fixture                   = upload_persistence_fixture();
$database                  = $fixture['database'];
$invalid_principal_service = new Free_Library_Upload_Version_Persistence( $database, 0 );
upload_persistence_assert( null === $invalid_principal_service->insert( upload_persistence_input() ), 'A zero captured principal must fail closed.' );
upload_persistence_assert( array() === $database->events && 0 === $database->insert_calls, 'A nonpositive principal must not trigger transaction probes, reads, or writes.' );

/**
 * Update verifies the complete postimage for native zero and one acknowledgment counts.
 */
foreach ( array( 0, 1 ) as $update_count ) {
	$fixture                     = upload_persistence_fixture();
	$database                    = $fixture['database'];
	$version_id                  = 601;
	$preimage                    = upload_persistence_complete_input();
	$preimage['source_metadata'] = 'old metadata bytes';
	$expected                    = Free_Library_Upload_Version_Persistence::postimage( $preimage, array( 'source_metadata' => 'new metadata bytes\n' ) );
	upload_persistence_assert( is_array( $expected ), 'A complete native preimage should produce an update postimage.' );
	if ( 0 === $update_count ) {
		$preimage['source_metadata'] = 'new metadata bytes\n';
	}
	$database->rows[ $version_id ] = array_merge( array( 'id' => $version_id ), $preimage );
	$database->update_return       = $update_count;
	$where                         = array(
		'id'      => $version_id,
		'item_id' => 0,
	);
	$row                           = $fixture['service']->update( $version_id, array( 'source_metadata' => 'new metadata bytes\n' ), $where, $expected );
	upload_persistence_assert( is_array( $row ) && 'new metadata bytes\n' === $row['source_metadata'], 'Native update count ' . $update_count . ' must be accepted only after complete postimage proof.' );
}

/**
 * Uncertain update outcomes never use a partial acknowledgment or an incomplete row as success.
 */
$update_faults = array(
	'false after apply' => array(
		'return'     => false,
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'boolean true'      => array(
		'return'     => true,
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'string one'        => array(
		'return'     => '1',
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'wrong count'       => array(
		'return'     => 2,
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => false,
	),
	'partial metadata'  => array(
		'return'     => 1,
		'apply'      => true,
		'partial'    => true,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => true,
	),
	'lost readback'     => array(
		'return'     => 1,
		'apply'      => true,
		'partial'    => false,
		'drop'       => true,
		'diagnostic' => false,
		'throw'      => false,
		'readback'   => true,
	),
	'diagnostic'        => array(
		'return'     => 1,
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => true,
		'throw'      => false,
		'readback'   => false,
	),
	'throw after apply' => array(
		'return'     => 1,
		'apply'      => true,
		'partial'    => false,
		'drop'       => false,
		'diagnostic' => false,
		'throw'      => true,
		'readback'   => false,
	),
);
foreach ( $update_faults as $name => $fault ) {
	$fixture                            = upload_persistence_fixture();
	$database                           = $fixture['database'];
	$version_id                         = 701;
	$preimage                           = upload_persistence_complete_input();
	$preimage['source_metadata']        = 'old metadata bytes';
	$database->rows[ $version_id ]      = array_merge( array( 'id' => $version_id ), $preimage );
	$database->update_return            = $fault['return'];
	$database->apply_update             = $fault['apply'];
	$database->update_partial_metadata  = $fault['partial'];
	$database->update_drop_row          = $fault['drop'];
	$database->update_diagnostic        = $fault['diagnostic'];
	$database->throw_update_after_apply = $fault['throw'];
	$expected                           = Free_Library_Upload_Version_Persistence::postimage( $preimage, array( 'source_metadata' => 'new metadata bytes' ) );
	$before_read_count                  = $database->select_calls;
	$result                             = $fixture['service']->update(
		$version_id,
		array( 'source_metadata' => 'new metadata bytes' ),
		array(
			'id'      => $version_id,
			'item_id' => 0,
		),
		$expected
	);
	upload_persistence_assert( null === $result, 'Uncertain update must return null: ' . $name );
	if ( ! $fault['readback'] ) {
		upload_persistence_assert( $before_read_count === $database->select_calls, 'Unconfirmed update must not use readback to rescue the outcome: ' . $name );
	}
}

/**
 * Update predicates, data, and complete postimage must be known and exact before any work.
 */
$invalid_updates = array(
	'unknown data'           => array(
		'data'     => array( 'unknown_column' => 'x' ),
		'where'    => array(
			'id'      => 801,
			'item_id' => 0,
		),
		'expected' => upload_persistence_complete_input(),
	),
	'empty where'            => array(
		'data'     => array( 'source_metadata' => 'x' ),
		'where'    => array(),
		'expected' => upload_persistence_complete_input(),
	),
	'missing item predicate' => array(
		'data'     => array( 'source_metadata' => 'x' ),
		'where'    => array( 'id' => 801 ),
		'expected' => upload_persistence_complete_input(),
	),
	'wrong row ID'           => array(
		'data'     => array( 'source_metadata' => 'x' ),
		'where'    => array(
			'id'      => 802,
			'item_id' => 0,
		),
		'expected' => upload_persistence_complete_input(),
	),
	'unknown predicate'      => array(
		'data'     => array( 'source_metadata' => 'x' ),
		'where'    => array(
			'id'            => 801,
			'item_id'       => 0,
			'variant_label' => 'x',
		),
		'expected' => upload_persistence_complete_input(),
	),
	'incomplete postimage'   => array(
		'data'     => array( 'source_metadata' => 'x' ),
		'where'    => array(
			'id'      => 801,
			'item_id' => 0,
		),
		'expected' => array(
			'item_id'   => 0,
			'author_id' => 42,
		),
	),
);
foreach ( $invalid_updates as $name => $input ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	upload_persistence_assert( null === $fixture['service']->update( 801, $input['data'], $input['where'], $input['expected'] ), 'Invalid update shape should be rejected: ' . $name );
	upload_persistence_assert( array() === $database->events, 'Invalid update shape must cause no callbacks: ' . $name );
}

/**
 * Driver/principal swaps at callback boundaries stop all later SQL and data writes.
 */
foreach ( array( 'prepare', 'insert', 'read' ) as $boundary ) {
	foreach ( array( 'driver', 'principal' ) as $kind ) {
		$fixture                      = upload_persistence_fixture();
		$database                     = $fixture['database'];
		$replacement                  = new Upload_Version_Persistence_Fake_Database();
		$replacement->last_error      = 'foreign diagnostic';
		$database->replacement_driver = $replacement;
		if ( 'driver' === $kind ) {
			$database->swap_driver_on = $boundary;
		} else {
			$database->swap_actor_on = $boundary;
		}
		if ( 'insert' === $boundary ) {
			$result = $fixture['service']->insert( upload_persistence_input() );
		} else {
			$database->rows[901] = array_merge( array( 'id' => 901 ), upload_persistence_complete_input() );
			$result              = $fixture['service']->read(
				901,
				array(
					'item_id'   => 0,
					'author_id' => 42,
				)
			);
		}
		upload_persistence_assert( null === $result, ucfirst( $kind ) . ' swap at ' . $boundary . ' must fail closed.' );
		upload_persistence_assert( 'foreign diagnostic' === $replacement->last_error && false === $replacement->suppress_errors, 'Foreign driver diagnostic and suppression must remain untouched.' );
		if ( 'prepare' === $boundary ) {
			upload_persistence_assert( 0 === $database->select_calls && 0 === $database->insert_calls, 'Prepare boundary swap must stop before read or write.' );
		} elseif ( 'insert' === $boundary ) {
			upload_persistence_assert( 1 === $database->insert_calls && 0 === $database->select_calls, 'Insert boundary swap must not issue a readback.' );
		} else {
			upload_persistence_assert( 1 === $database->select_calls, 'Read boundary swap must not issue later database probes.' );
		}
		upload_persistence_assert( false === $database->suppress_errors, "The captured original driver's suppression must be restored after a context swap." );
	}
}

/**
 * An actor callback that replaces the global driver must be noticed before any database work.
 */
$fixture                 = upload_persistence_fixture();
$database                = $fixture['database'];
$replacement             = new Upload_Version_Persistence_Fake_Database();
$replacement->last_error = 'foreign diagnostic';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured test driver before injecting replacement from the principal callback.
$GLOBALS['wpdb']                                  = $database;
$database->replacement_driver                     = $replacement;
$GLOBALS['upload_persistence_actor_swap_on_call'] = 1;
$result = $fixture['service']->insert( upload_persistence_input() );
upload_persistence_assert( null === $result && array() === $database->events, 'Driver replacement inside the principal callback must fail before any command.' );
upload_persistence_assert( 'foreign diagnostic' === $replacement->last_error, 'Principal callback replacement must not touch the foreign diagnostic.' );

/**
 * Idle autocommit admission fails closed before insert/update in active, unknown, or disabled sessions.
 */
$state_faults = array(
	'active transaction'             => static function ( Upload_Version_Persistence_Fake_Database $database ): void {
		$database->transaction_active = true;
	},
	'unknown transaction'            => static function ( Upload_Version_Persistence_Fake_Database $database ): void {
		$database->transaction_unknown = true;
	},
	'autocommit zero'                => static function ( Upload_Version_Persistence_Fake_Database $database ): void {
		$database->autocommit = 0;
	},
	'autocommit boolean'             => static function ( Upload_Version_Persistence_Fake_Database $database ): void {
		$database->autocommit = true;
	},
	'autocommit noncanonical string' => static function ( Upload_Version_Persistence_Fake_Database $database ): void {
		$database->autocommit = '01';
	},
);
foreach ( $state_faults as $name => $configure ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	$configure( $database );
	$result = $fixture['service']->insert( upload_persistence_input() );
	upload_persistence_assert( null === $result && 0 === $database->insert_calls, 'Unsafe connection state must prevent DML: ' . $name );
}

/**
 * Suppression is restored in finally, and an uncertain restoration invalidates a proved row.
 */
foreach ( array( 'false', 'true' ) as $initial_state ) {
	$fixture                   = upload_persistence_fixture();
	$database                  = $fixture['database'];
	$database->suppress_errors = 'true' === $initial_state;
	$row                       = $fixture['service']->insert( upload_persistence_input() );
	upload_persistence_assert( is_array( $row ), 'Healthy insert should work with initial suppression=' . $initial_state . '.' );
	upload_persistence_assert( ( 'true' === $initial_state ) === $database->suppress_errors, 'Initial suppression must be restored exactly.' );
}
foreach ( array( 'before', 'after' ) as $restore_fault ) {
	$fixture  = upload_persistence_fixture();
	$database = $fixture['database'];
	$database->{'restore_throw_' . $restore_fault . '_apply'} = true;
	$result = $fixture['service']->insert( upload_persistence_input() );
	upload_persistence_assert( null === $result && 1 === $database->insert_calls, 'Suppression restoration failure must invalidate the result: ' . $restore_fault );
	upload_persistence_assert( 1 === $database->select_calls, 'Restoration failure is discovered after the operation and exact readback.' );
}

/**
 * Static postimage projection preserves NULL and exact bytes, strips physical extras, and rejects omissions.
 */
$physical                    = array_merge(
	array(
		'id'            => 1001,
		'variant_label' => 'physical-only',
		'is_primary'    => 1,
	),
	upload_persistence_complete_input()
);
$physical['source_metadata'] = null;
$projected                   = Free_Library_Upload_Version_Persistence::postimage( $physical, array( 'source_metadata' => "opaque bytes\n" ) );
upload_persistence_assert( is_array( $projected ) && 17 === count( $projected ), 'Postimage must select exactly the 17 known fields.' );
upload_persistence_assert( "opaque bytes\n" === $projected['source_metadata'] && ! array_key_exists( 'id', $projected ), 'Postimage must overlay exact bytes and strip identity/physical columns.' );
upload_persistence_assert( null === Free_Library_Upload_Version_Persistence::postimage( array_diff_key( $physical, array( 'source_hash' => true ) ) ), 'Missing retained fields must never be invented as NULL/default.' );
upload_persistence_assert( null === Free_Library_Upload_Version_Persistence::postimage( $physical, array( 'is_primary' => 0 ) ), 'Unknown postimage changes must be rejected.' );
upload_persistence_assert( null === Free_Library_Upload_Version_Persistence::postimage( new stdClass() ), 'Object magic/default properties must not satisfy a missing native row field.' );
$preserved_null = Free_Library_Upload_Version_Persistence::postimage( $physical );
upload_persistence_assert( is_array( $preserved_null ) && null === $preserved_null['source_metadata'], 'Postimage must retain an existing NULL without inventing another value.' );

/**
 * Processing-claim writes require a native one-row acknowledgment even when zero-count readback matches.
 */
$fixture                       = upload_persistence_fixture();
$database                      = $fixture['database'];
$version_id                    = 1101;
$desired                       = upload_persistence_complete_input();
$desired['source_metadata']    = 'already desired claim bytes';
$database->rows[ $version_id ] = array_merge( array( 'id' => $version_id ), $desired );
$database->update_return       = 0;
$database->apply_update        = false;
$zero_result                   = $fixture['service']->update(
	$version_id,
	array( 'source_metadata' => 'already desired claim bytes' ),
	array(
		'id'      => $version_id,
		'item_id' => 0,
	),
	$desired,
	true
);
upload_persistence_assert( null === $zero_result && 0 === $database->select_calls, 'Require-changed mode must refuse zero even when the row already equals the postimage.' );

$fixture                       = upload_persistence_fixture();
$database                      = $fixture['database'];
$version_id                    = 1102;
$preimage                      = upload_persistence_complete_input();
$preimage['source_metadata']   = 'old claim bytes';
$database->rows[ $version_id ] = array_merge( array( 'id' => $version_id ), $preimage );
$expected_claim                = Free_Library_Upload_Version_Persistence::postimage( $preimage, array( 'source_metadata' => 'new claim bytes' ) );
$one_result                    = $fixture['service']->update(
	$version_id,
	array( 'source_metadata' => 'new claim bytes' ),
	array(
		'id'      => $version_id,
		'item_id' => 0,
	),
	$expected_claim,
	true
);
upload_persistence_assert( is_array( $one_result ) && 'new claim bytes' === $one_result['source_metadata'], 'Require-changed mode must accept one row only after complete postimage proof.' );

echo "PASS: upload staging persistence synthetic contracts\n";
