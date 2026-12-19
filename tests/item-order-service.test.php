<?php
/**
 * Synthetic item-order persistence and ownership fixtures; no native DB claim.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile, PEAR.NamingConventions.ValidClassName -- One executable fixture provides the native-named WordPress doubles and assertions.
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/fixtures/taxonomy/class-free-library-public-cache-completion.php';

/** Finite synthetic WordPress error envelope. */
class WP_Error {
	/**
	 * Capture the synthetic error.
	 *
	 * @param string $code Finite error code.
	 * @param string $message Public message.
	 * @param array  $data Finite status data.
	 */
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
	/**
	 * Read the finite error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code(): string {
		return $this->code; }
	/**
	 * Read finite error metadata.
	 *
	 * @return array Status data.
	 */
	public function get_error_data(): array {
		return $this->data; }
}
/**
 * Return the synthetic translation unchanged.
 *
 * @param string $text Fixed source text.
 * @param string $domain Ignored fixture domain.
 * @return string Source text.
 */
function __( string $text, string $domain ): string {
	unset( $domain );
	return $text; }
/**
 * Recognize the fixture error envelope.
 *
 * @param mixed $value Observed result.
 * @return bool Whether the result is a fixture error.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error; }
/**
 * Complete the synthetic public-cache effect.
 *
 * @return string Synthetic token.
 */
function free_library_bump_public_cache_version(): string {
	return 'synthetic-token'; }
/**
 * Record scalar preflight and locked-row authority separately.
 *
 * @param mixed $item Scalar identity or complete locked row.
 * @return true|WP_Error Synthetic current authority.
 */
function free_library_assert_item_library_writable( mixed $item ): true|WP_Error {
	$id                             = is_object( $item ) ? (int) $item->id : $item;
	$GLOBALS['item_order_guards'][] = is_object( $item ) ? array( 'locked' => $id ) : $id;
	return $GLOBALS['item_order_refusals'][ $id ] ?? ( is_object( $item ) && ! empty( $item->lms_owned ) ? new WP_Error( 'library_item_managed_by_lms', 'LMS', array( 'status' => 409 ) ) : true );
}

/** A finite wpdb-compatible synthetic port, using the real shared state observer. */
class wpdb {
	/** Synthetic last error state.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/** Synthetic last result state.
	 *
	 * @var array
	 */
	public array $last_result = array();
	/** Synthetic rows state.
	 *
	 * @var array
	 */
	public array $rows = array();
	/** Synthetic events state.
	 *
	 * @var array
	 */
	public array $events = array();
	/** Synthetic updates state.
	 *
	 * @var array
	 */
	public array $updates = array();
	/** Synthetic locks state.
	 *
	 * @var array
	 */
	public array $locks = array();
	/** Synthetic savepoints state.
	 *
	 * @var array
	 */
	public array $savepoints = array();
	/** Synthetic snapshot state.
	 *
	 * @var array
	 */
	public array $snapshot = array();
	/** Synthetic active state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/** Synthetic suppressed state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/** Synthetic connection state.
	 *
	 * @var int
	 */
	public int $connection = 41;
	/** Synthetic autocommit state.
	 *
	 * @var mixed
	 */
	public mixed $autocommit = '1';
	/** Synthetic engine state.
	 *
	 * @var mixed
	 */
	public mixed $engine = 'InnoDB';
	/** Synthetic fault state.
	 *
	 * @var ?string
	 */
	public ?string $fault = null;
	/** Optional malformed authority field in one native query result.
	 *
	 * @var array
	 */
	public array $authority_fault = array();
	/** Synthetic fault used state.
	 *
	 * @var bool
	 */
	public bool $fault_used = false;
	/** Synthetic update result state.
	 *
	 * @var int|false
	 */
	public int|false $update_result = 1;

	/**
	 * Seed complete synthetic native rows.
	 */
	public function __construct() {
		foreach ( array( 1, 2, 3 ) as $id ) {
			$this->rows[ $id ] = (object) array(
				'id'         => (string) $id,
				'parent_id'  => '9',
				'menu_order' => (string) $id,
				'lms_owned'  => false,
				'extra_data' => null,
				'lms_mode'   => '0',
			);
		}
	}
	/**
	 * Preserve the fixture suppression mode.
	 *
	 * @param bool $value Requested suppression.
	 * @return bool Previous suppression.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		return $previous;
	}
	/**
	 * Expand the finite SQL placeholders.
	 *
	 * @param string $sql Constant query shape.
	 * @param mixed  ...$args Admitted placeholder values.
	 * @return string Synthetic prepared query.
	 */
	public function prepare( string $sql, mixed ...$args ): string {
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				static fn( array $placeholder ): string => match ( $placeholder[0] ) {
				'%i' => '`' . $arg . '`', '%d' => (string) $arg, default => "'" . $arg . "'",
				},
				$sql,
				1
			);
		}
		return $sql;
	}
	/**
	 * Model physical-session and admission observations.
	 *
	 * @param string $sql Constant query shape.
	 * @return mixed Configured native scalar.
	 */
	public function get_var( string $sql ): mixed {
		$this->events[] = $sql;
		return match ( true ) {
			'SELECT CONNECTION_ID()' === $sql => $this->connection,
			'SELECT @@SESSION.autocommit' === $sql => $this->autocommit,
			str_starts_with( $sql, 'SELECT ENGINE' ) => $this->engine,
			default => null,
		};
	}
	/**
	 * Model the actual state observer diagnostic.
	 *
	 * @param string $sql Diagnostic query.
	 * @param mixed  $output Requested output format.
	 * @return array Absent-savepoint diagnostic.
	 */
	public function get_row( string $sql, mixed $output ): array {
		unset( $output );
		$this->events[] = $sql;
		return array( 'Code' => 1305 );
	}
	/**
	 * Execute the finite transaction and row-read protocol.
	 *
	 * @param string $sql Prepared fixed SQL.
	 * @return int|false Synthetic native result.
	 * @throws RuntimeException For an unexpected fixture query.
	 */
	public function query( string $sql ): int|false {
		$this->events[] = $sql;
		if ( 'START TRANSACTION' === $sql ) {
			if ( 'start' === $this->fault ) {
				$this->last_error = 'synthetic-private-start';
				return false;
			}
			$this->active   = true;
			$this->snapshot = array_map( static fn( object $row ): object => clone $row, $this->rows );
			return 0;
		}
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			if ( 'unknown' === $this->fault ) {
				$this->last_error = 'synthetic-unknown-state';
				return false;
			}
			if ( $this->active ) {
				$this->savepoints[ substr( $sql, 10 ) ] = true;
			}
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $sql, 18 );
			if ( ! isset( $this->savepoints[ $name ] ) ) {
				$this->last_error = 'synthetic-absent-savepoint';
				return false;
			}
			unset( $this->savepoints[ $name ] );
			return 0;
		}
		if ( str_starts_with( $sql, 'SELECT * FROM ' ) ) {
			preg_match( '/id = (\d+)/', $sql, $placeholder );
			$id     = (int) $placeholder[1];
			$locked = str_ends_with( $sql, ' FOR UPDATE' );
			if ( $locked ) {
				$this->locks[] = $id;
				if ( 'locked_lms' === $this->fault ) {
					$this->rows[ $id ]->lms_owned = true;
				}
			}
			$row               = $this->rows[ $id ] ?? null;
			$this->last_result = null === $row ? array() : array( clone $row );
			if ( array() !== $this->last_result && ( $this->authority_fault['locked'] ?? null ) === $locked ) {
				$column = $this->authority_fault['column'];
				if ( $this->authority_fault['missing'] ) {
					unset( $this->last_result[0]->$column );
				} else {
					$this->last_result[0]->$column = $this->authority_fault['value'];
				}
			}
			if ( ! $locked && 'missing_post' === $this->fault ) {
				$this->last_result = array();
			}
			if ( ! $locked && 'mismatched_post' === $this->fault ) {
				$this->last_result[0]->menu_order = '47';
			}
			if ( ! $locked && 'parent_post' === $this->fault ) {
				$this->last_result[0]->parent_id = '47';
			}
			return count( $this->last_result );
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			if ( in_array( $this->fault, array( 'commit', 'committed_false' ), true ) ) {
				if ( 'committed_false' === $this->fault ) {
					$this->active     = false;
					$this->savepoints = array();
				}
				$this->last_error = 'synthetic-private-commit';
				return false;
			}
			$this->active     = false;
			$this->savepoints = array();
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			$this->rows       = $this->snapshot;
			$this->active     = false;
			$this->savepoints = array();
			return 0;
		}
		throw new RuntimeException( 'Unexpected synthetic SQL.' );
	}
	/**
	 * Apply one guarded synthetic native update.
	 *
	 * @param string $table Registry-owned table.
	 * @param array  $data Desired order.
	 * @param array  $where Locked preimage predicates.
	 * @param array  $formats Native value formats.
	 * @param array  $where_formats Native predicate formats.
	 * @return int|false Native affected-row result.
	 */
	public function update( string $table, array $data, array $where, array $formats, array $where_formats ): int|false {
		unset( $table, $formats, $where_formats );
		$this->updates[] = array( $data, $where );
		if ( ! $this->fault_used ) {
			$this->fault_used = true;
			if ( 'replacement' === $this->fault ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Explicit synthetic ownership fixture.
				$GLOBALS['wpdb'] = new self();
			}
			if ( 'reconnect' === $this->fault ) {
				++$this->connection;
				$this->savepoints = array();
			}
			if ( 'successor' === $this->fault ) {
				$this->savepoints = array();
			}
		}
		if ( 'update' === $this->fault ) {
			$this->last_error = 'synthetic-private-update';
			return false;
		}
		$row = $this->rows[ $where['id'] ];
		if ( 1 === $this->update_result && $row->parent_id === $where['parent_id'] && $row->menu_order === $where['menu_order'] ) {
			$row->menu_order = (string) $data['menu_order'];
		}
		return $this->update_result;
	}
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-item-order-service.php';

/**
 * Fail the executable fixture on a missing invariant.
 *
 * @param bool   $passed Observed invariant.
 * @param string $message Fixed assertion explanation.
 * @return void
 * @throws RuntimeException When an invariant fails.
 */
function item_order_assert( bool $passed, string $message ): void {
	if ( ! $passed ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed CLI fixture assertion text, never an HTTP response.
		throw new RuntimeException( $message );
	}
	++$GLOBALS['item_order_assertions'];
}
/**
 * Reset the shared cache double and establish an isolated driver.
 *
 * @return wpdb Fresh fixture owner.
 */
function item_order_fixture(): wpdb {
	Free_Library_Public_Cache_Completion::reset();
	$GLOBALS['item_order_guards']   = array();
	$GLOBALS['item_order_refusals'] = array();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Explicit synthetic ownership fixture.
	$GLOBALS['wpdb'] = new wpdb();
	return $GLOBALS['wpdb'];
}
/**
 * Call the real service with fixed synthetic ownership.
 *
 * @param wpdb  $db Captured fixture driver.
 * @param mixed $items Request entries or default input.
 * @param mixed $parent_id Optional parent guard.
 * @return array|WP_Error Service result.
 */
function item_order_run( wpdb $db, mixed $items = null, mixed $parent_id = null ): array|WP_Error {
	return ( new Free_Library_Item_Order_Service() )->reorder(
		$db,
		'wp_free_library_items',
		$items ?? array(
			array(
				'id'         => 1,
				'menu_order' => -4,
			),
		),
		$parent_id
	);
}
/**
 * Retain only ownership-changing transaction commands.
 *
 * @param wpdb $db Observed fixture driver.
 * @return array Native transaction controls.
 */
function item_order_controls( wpdb $db ): array {
	return array_values( array_filter( $db->events, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}
$GLOBALS['item_order_assertions'] = 0;
$db                               = item_order_fixture();
$result                           = item_order_run(
	$db,
	array(
		array(
			'id'         => '2',
			'menu_order' => '-2147483648',
		),
		array(
			'id'         => 1,
			'menu_order' => 0,
		),
	)
);
item_order_assert(
	array(
		array(
			'id'         => 2,
			'parent_id'  => 9,
			'menu_order' => -2147483648,
		),
		array(
			'id'         => 1,
			'parent_id'  => 9,
			'menu_order' => 0,
		),
	) === $result,
	'Generic request preserves signed and native-zero order and caller acknowledgement order.'
);
item_order_assert( array( 1, 2 ) === $db->locks && 1 === Free_Library_Public_Cache_Completion::$calls && ! $db->active && ! $db->suppressed, 'Ascending locks, idle cache completion and restored suppression.' );
item_order_assert( array( 2, 1, array( 'locked' => 1 ), array( 'locked' => 2 ) ) === $GLOBALS['item_order_guards'], 'Complete ID admission precedes raw locked-row reproof.' );
$db                     = item_order_fixture();
$db->rows[1]->parent_id = null;
$result                 = item_order_run(
	$db,
	array(
		array(
			'id'                  => 1,
			'menu_order'          => 2147483647,
			'expected_menu_order' => '1',
		),
	),
	'0'
);
item_order_assert(
	array(
		array(
			'id'         => 1,
			'parent_id'  => 0,
			'menu_order' => 2147483647,
		),
	) === $result && null === $db->rows[1]->parent_id && null === $db->updates[0][1]['parent_id'],
	'Guarded root projects and preserves SQL NULL parent, binds raw parent and order.'
);
foreach ( array(
	array(),
	'invalid',
	array(
		4 => array(
			'id'         => 1,
			'menu_order' => 1,
		),
	),
	array( true ),
	array( array( 'id' => 1 ) ),
	array(
		array(
			'id'         => 1,
			'menu_order' => 0,
		),
		array(
			'id'         => '1',
			'menu_order' => 1,
		),
	),
) as $input ) {
	$db     = item_order_fixture();
	$result = item_order_run( $db, $input );
	item_order_assert( is_wp_error( $result ) && 'bad_request' === $result->code && array() === $db->events && array() === $GLOBALS['item_order_guards'], 'Malformed batch refuses before database or authority observation.' );
}
$oversized_db = item_order_fixture();
$oversized    = item_order_run(
	$oversized_db,
	array_map(
		static function ( $id ) {
			return array(
				'id'         => $id,
				'menu_order' => $id,
			);
		},
		range( 1, 501 )
	)
);
item_order_assert( is_wp_error( $oversized ) && 'item_order_batch_too_large' === $oversized->code && array() === $oversized_db->events && array() === $GLOBALS['item_order_guards'], 'A reorder batch above the shared cap refuses with a 400 before database or authority observation.' );
foreach ( array( true, false, 1.0, ' 1', '01', '+1', '-0', '9223372036854775808', null ) as $invalid ) {
	$db     = item_order_fixture();
	$result = item_order_run(
		$db,
		array(
			array(
				'id'         => $invalid,
				'menu_order' => 0,
			),
		)
	);
	item_order_assert( is_wp_error( $result ) && array() === $db->events, 'Noncanonical identity is refused.' );
}
foreach ( array( true, 1.0, ' 1', '01', '+1', '-0', '2147483648', '-2147483649', null ) as $invalid ) {
	foreach ( array( 'menu_order', 'expected_menu_order' ) as $field ) {
		$db     = item_order_fixture();
		$entry  = array(
			'id'         => 1,
			'menu_order' => 0,
			$field       => $invalid,
		);
		$result = item_order_run( $db, array( $entry ) );
		item_order_assert( is_wp_error( $result ) && array() === $db->events, 'Noncanonical signed order is refused.' );
	}
}
foreach ( array( true, 1.0, ' 9', '09', -1 ) as $invalid ) {
	$db     = item_order_fixture();
	$result = item_order_run( $db, parent_id: $invalid );
	item_order_assert( is_wp_error( $result ) && array() === $db->events, 'Noncanonical parent guard is refused.' );
}
$db                                = item_order_fixture();
$refusal                           = new WP_Error( 'library_item_managed_by_lms', 'LMS', array( 'status' => 409 ) );
$GLOBALS['item_order_refusals'][2] = $refusal;
$result                            = item_order_run(
	$db,
	array(
		array(
			'id'         => 1,
			'menu_order' => 0,
		),
		array(
			'id'         => 2,
			'menu_order' => 0,
		),
	)
);
item_order_assert( $refusal === $result && array() === $db->events && array( 1, 2 ) === $GLOBALS['item_order_guards'], 'Later preflight refusal prevents SQL ownership and every update.' );
foreach ( array( array( 8, 1 ), array( 9, 2 ) ) as $guard ) {
	$db     = item_order_fixture();
	$result = item_order_run(
		$db,
		array(
			array(
				'id'                  => 1,
				'menu_order'          => 0,
				'expected_menu_order' => $guard[1],
			),
		),
		$guard[0]
	);
	item_order_assert( is_wp_error( $result ) && 'item_order_conflict' === $result->code && array() === $db->updates && 0 === Free_Library_Public_Cache_Completion::$calls && ! $db->active, 'Parent/order drift refuses before writes and proves rollback.' );
}
$db = item_order_fixture();
unset( $db->rows[1] );
$result = item_order_run( $db );
item_order_assert( is_wp_error( $result ) && 'rest_item_not_found' === $result->code && array() === $db->updates && ! $db->active, 'Clean locked absence retains not-found error.' );
$db        = item_order_fixture();
$db->fault = 'locked_lms';
$result    = item_order_run( $db );
item_order_assert( is_wp_error( $result ) && 'library_item_managed_by_lms' === $result->code && array() === $db->updates && ! $db->active, 'Locked current LMS refusal preserves exact authority failure.' );
$db                = item_order_fixture();
$db->update_result = 0;
$result            = item_order_run(
	$db,
	array(
		array(
			'id'         => 1,
			'menu_order' => 1,
		),
	)
);
item_order_assert( is_array( $result ) && 1 === $result[0]['menu_order'] && 1 === Free_Library_Public_Cache_Completion::$calls, 'Zero native update succeeds only with exact stored order.' );
foreach ( array( true, false ) as $locked ) {
	foreach ( array(
		'extra_data' => 1,
		'lms_mode'   => true,
	) as $column => $malformed ) {
		foreach ( array( true, false ) as $missing ) {
			$db                  = item_order_fixture();
			$db->authority_fault = array(
				'locked'  => $locked,
				'column'  => $column,
				'missing' => $missing,
				'value'   => $malformed,
			);
			$result              = item_order_run( $db );
			item_order_assert( is_wp_error( $result ) && 'item_reorder_failed' === $result->code && array( 'status' => 500 ) === $result->data && ! $db->active && '1' === $db->rows[1]->menu_order && 0 === Free_Library_Public_Cache_Completion::$calls && ! $db->suppressed, 'Missing or malformed authority column cannot acknowledge a native row: ' . $column );
			if ( $locked ) {
				item_order_assert( array() === $db->updates && array( 1 ) === $GLOBALS['item_order_guards'], 'Malformed locked authority data cannot reach policy or persistence.' );
			}
		}
	}
}
foreach ( array( null, '' ) as $raw ) {
	$db                      = item_order_fixture();
	$db->rows[1]->extra_data = $raw;
	$db->rows[1]->lms_mode   = $raw;
	$result                  = item_order_run( $db );
	item_order_assert( is_array( $result ) && $raw === $db->rows[1]->extra_data && $raw === $db->rows[1]->lms_mode, 'Native null and empty authority fields remain present and unchanged.' );
}
foreach ( array( 'start', 'update', 'commit', 'missing_post', 'mismatched_post', 'parent_post' ) as $fault ) {
	$db        = item_order_fixture();
	$db->fault = $fault;
	$result    = item_order_run( $db );
	item_order_assert( is_wp_error( $result ) && 'item_reorder_failed' === $result->code && array( 'status' => 500 ) === $result->data && 0 === Free_Library_Public_Cache_Completion::$calls && ! $db->suppressed, 'Native failure or unproved postimage refuses without cache: ' . $fault );
	item_order_assert( 'start' === $fault || ( ! $db->active && '1' === $db->rows[1]->menu_order ), 'Proved rollback restores complete preimage: ' . $fault );
}
$db                = item_order_fixture();
$db->update_result = 0;
$result            = item_order_run( $db );
item_order_assert( is_wp_error( $result ) && ! $db->active, 'Mismatched native zero cannot acknowledge desired order.' );
foreach ( array( 'active', 'autocommit', 'unknown', 'engine', 'diagnostic' ) as $fault ) {
	$db = item_order_fixture();
	match ( $fault ) {
		'active' => $db->active         = true,
		'autocommit' => $db->autocommit = 0,
		'engine' => $db->engine         = 'MyISAM',
		'diagnostic' => $db->last_error = 'prior diagnostic',
		default => $db->fault           = 'unknown',
	};
	$result = item_order_run( $db );
	item_order_assert( is_wp_error( $result ) && array() === item_order_controls( $db ) && array() === $db->updates && 0 === Free_Library_Public_Cache_Completion::$calls, 'Borrowed/unsafe admission has no transaction control or cache: ' . $fault );
}
foreach ( array( 'replacement', 'reconnect', 'successor' ) as $fault ) {
	$db        = item_order_fixture();
	$db->fault = $fault;
	$result    = item_order_run( $db );
	$controls  = item_order_controls( $db );
	item_order_assert( is_wp_error( $result ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $controls, true ) && 0 === Free_Library_Public_Cache_Completion::$calls, 'Ownership loss cannot commit or complete cache: ' . $fault );
	item_order_assert( 'replacement' === $fault ? ! $db->active && array() === $GLOBALS['wpdb']->events : $db->active && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $controls, true ), 'Only surviving original witness can roll back; successor/reconnected ownership retained: ' . $fault );
}
$db        = item_order_fixture();
$db->fault = 'committed_false';
$result    = item_order_run( $db );
item_order_assert( is_wp_error( $result ) && ! $db->active && 1 === Free_Library_Public_Cache_Completion::$calls && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', item_order_controls( $db ), true ), 'Unacknowledged possible commit remains failure with one safe idle invalidation.' );
$db             = item_order_fixture();
$db->suppressed = true;
$result         = item_order_run( $db );
item_order_assert( is_array( $result ) && $db->suppressed, 'Originally enabled suppression survives the entire command.' );
$db                = item_order_fixture();
$db->update_result = 2;
$result            = item_order_run( $db );
item_order_assert( is_wp_error( $result ) && ! $db->active && 0 === Free_Library_Public_Cache_Completion::$calls, 'More than one affected row is uncertain and rolls back.' );
foreach ( array( 'false', 'throw' ) as $fault ) {
	$db = item_order_fixture();
	Free_Library_Public_Cache_Completion::$result = false;
	Free_Library_Public_Cache_Completion::$throws = 'throw' === $fault;
	$result                                       = item_order_run( $db );
	item_order_assert( is_wp_error( $result ) && 1 === Free_Library_Public_Cache_Completion::$calls && '-4' === $db->rows[1]->menu_order && ! $db->active && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', item_order_controls( $db ), true ), 'Postcommit cache failure is unconfirmed once, without rollback: ' . $fault );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Executable CLI fixture result.
fwrite( STDOUT, 'Item-order synthetic assertions: ' . $GLOBALS['item_order_assertions'] . " passed.\n" );
