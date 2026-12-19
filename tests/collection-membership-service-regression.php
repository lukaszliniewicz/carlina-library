<?php
/**
 * Disposable behavioral proof for bounded direct collection membership.
 *
 * Real SQL, driver replay and concurrency require the parent's native proof.
 *
 * @package FreeLibrary
 */

// phpcs:disable PEAR.NamingConventions.ValidClassName.StartWithCapital, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidVariableName, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated native-like WordPress and wpdb doubles in one executable fixture.

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal native-style error value. */
class WP_Error {
	/**
	 * Retain only finite error properties.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}
}

/**
 * Identify a WordPress error.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Preserve the supplied fixture message.
 *
 * @param string $text Message.
 * @param string $domain Domain.
 * @return string
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native WordPress signature.
	return $text;
}

/**
 * Return the fixture's established current principal.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['cm_principal'];
}

/**
 * Return the configured native-style modification date.
 *
 * @param string $type Expected date format.
 * @return mixed
 * @throws RuntimeException For an injected clock failure.
 */
function current_time( string $type ): mixed {
	global $wpdb;
	cm_assert( 'mysql' === $type, 'The date request retains the native MySQL format.' );
	++$wpdb->time_calls;
	if ( ! empty( $wpdb->faults['clock_throw'] ) ) {
		throw new RuntimeException( 'Private clock diagnostic.' );
	}
	return $wpdb->now;
}

/**
 * Expose a tempting editor shortcut that cannot replace collection authority.
 *
 * @return bool
 */
function free_library_is_editor_or_admin(): bool {
	return true;
}

/** Fixed table map; no schema creation or application bootstrap. */
class Free_Library_Database {
	/**
	 * Resolve this isolated map owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Read only a named fixture table.
	 *
	 * @param string $name Finite table name.
	 * @return mixed
	 */
	public function get_table_name( string $name ): mixed {
		global $wpdb;
		++$wpdb->map_calls;
		return $wpdb->tables[ $name ] ?? null;
	}
}

/**
 * Observe current-principal collection authority under the collection lock.
 *
 * @param object $collection Raw locked row.
 * @param int    $actor Explicit principal.
 * @return mixed
 * @throws RuntimeException For an injected policy failure.
 */
function free_library_user_can_manage_collection( object $collection, int $actor ): mixed {
	global $wpdb;
	cm_assert( $wpdb->active && $wpdb->collection_locked && 7 === $actor && 10 === (int) $collection->id && $wpdb->suppressed, 'Collection policy is checked under the owned lock with the explicit current principal.' );
	$wpdb->trace[]        = 'manage';
	$wpdb->policy_calls[] = array( 'manage', (array) $collection, $actor );
	if ( ! empty( $wpdb->faults['manage_switch_principal'] ) ) {
		$GLOBALS['cm_principal'] = 8;
	}
	if ( ! empty( $wpdb->faults['manage_replace_db'] ) ) {
		$GLOBALS['wpdb'] = new wpdb();
	}
	if ( ! empty( $wpdb->faults['manage_throw'] ) ) {
		throw new RuntimeException( 'Private policy diagnostic.' );
	}
	if ( ! empty( $wpdb->faults['manage_diagnostic'] ) ) {
		$wpdb->last_error = 'private policy diagnostic';
	}
	return $wpdb->manage;
}

/**
 * Observe only the existing new-attachment policy without an existing-row bypass.
 *
 * @param object $item Raw locked item.
 * @param int    $collection_id Collection.
 * @param int    $actor Explicit principal.
 * @param bool   $existing Existing relationship shortcut.
 * @return mixed
 * @throws RuntimeException For an injected policy failure.
 */
function free_library_user_can_attach_item_to_collection( object $item, int $collection_id, int $actor, bool $existing ): mixed {
	global $wpdb;
	cm_assert( $wpdb->active && $wpdb->collection_locked && 10 === $collection_id && 7 === $actor && false === $existing && $wpdb->suppressed, 'New attachment policy receives the locked raw item and no existing-relationship shortcut.' );
	$wpdb->trace[]        = 'attach';
	$wpdb->policy_calls[] = array( 'attach', (array) $item, $collection_id, $actor, $existing );
	if ( ! empty( $wpdb->faults['attach_throw'] ) ) {
		throw new RuntimeException( 'Private attach diagnostic.' );
	}
	if ( ! empty( $wpdb->faults['attach_diagnostic'] ) ) {
		$wpdb->last_error = 'private attach diagnostic';
	}
	return $wpdb->attach[ (int) $item->id ] ?? false;
}

/** Native-like storage with finite checkpoint faults and rollback preimages. */
class wpdb {
	/** Last diagnostics, independently checked from returned shapes.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/** Suppression state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/** Current transaction state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/** Session-local owner token.
	 *
	 * @var string|null
	 */
	public ?string $token = null;
	/** Semantic checkpoint.
	 *
	 * @var string
	 */
	public string $phase = 'admission';
	/** Autocommit admission value.
	 *
	 * @var mixed
	 */
	public mixed $autocommit = '1';
	/** Fixed map values.
	 *
	 * @var array
	 */
	public array $tables = array(
		'items'                    => 'wp_items',
		'collections'              => 'wp_collections',
		'collection_relationships' => 'wp_collection_relationships',
	);
	/** Engine responses.
	 *
	 * @var array
	 */
	public array $engines = array(
		'wp_items'                    => 'InnoDB',
		'wp_collections'              => 'InnoDB',
		'wp_collection_relationships' => 'InnoDB',
	);
	/** Raw item rows.
	 *
	 * @var array
	 */
	public array $items = array();
	/** Raw collection rows.
	 *
	 * @var array
	 */
	public array $collections = array();
	/** Raw pair rows, including unrelated/hidden collections.
	 *
	 * @var array
	 */
	public array $pairs = array();
	/** Prepared SQL and its original bound arguments.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/** Executed SQL events, retained only in memory.
	 *
	 * @var array
	 */
	public array $events = array();
	/** Semantic ordering evidence.
	 *
	 * @var array
	 */
	public array $trace = array();
	/** Policy invocation evidence.
	 *
	 * @var array
	 */
	public array $policy_calls = array();
	/** Collection authority outcome.
	 *
	 * @var mixed
	 */
	public mixed $manage = true;
	/** Item attachment authority outcomes.
	 *
	 * @var array
	 */
	public array $attach = array(
		11 => true,
		13 => true,
		12 => false,
	);
	/** Modification date or malformed clock response.
	 *
	 * @var mixed
	 */
	public mixed $now = '2026-10-16 12:00:00';
	/** Controlled faults by semantic checkpoint.
	 *
	 * @var array
	 */
	public array $faults = array();
	/** Native transaction preimage.
	 *
	 * @var array|null
	 */
	public ?array $snapshot = null;
	/** Replacement-session competitor preimage.
	 *
	 * @var array|null
	 */
	public ?array $competitor = null;
	/** Read counters to distinguish preimages and postimages.
	 *
	 * @var array
	 */
	public array $reads = array();
	/** DML attempts.
	 *
	 * @var array
	 */
	public array $writes = array();
	/** Current collection fence held.
	 *
	 * @var bool
	 */
	public bool $collection_locked = false;
	/** Fixed map resolution count.
	 *
	 * @var int
	 */
	public int $map_calls = 0;
	/** Clock invocation count.
	 *
	 * @var int
	 */
	public int $time_calls = 0;

	/**
	 * Preserve diagnostic suppression.
	 *
	 * @param bool $value Desired suppression.
	 * @return bool
	 */
	public function suppress_errors( bool $value ): bool {
		$old              = $this->suppressed;
		$this->suppressed = $value;
		return $old;
	}

	/**
	 * Bind the placeholders consumed by this finite owner.
	 *
	 * @param string $template Query template.
	 * @param mixed  ...$args Arguments.
	 * @return string|false
	 */
	public function prepare( string $template, mixed ...$args ): string|false {
		if ( in_array( $this->phase, $this->faults['prepare'] ?? array(), true ) ) {
			return false;
		}
		$index                  = 0;
		$sql                    = preg_replace_callback(
			'/%[ids]/',
			static function ( array $placeholder ) use ( &$index, $args ): string {
				$value = $args[ $index++ ];
				if ( '%i' === $placeholder[0] ) {
					return '`' . $value . '`';
				}
				return '%d' === $placeholder[0] ? (string) $value : "'" . str_replace( "'", "''", (string) $value ) . "'";
			},
			$template
		);
		$this->prepared[ $sql ] = array( $template, $args );
		return $sql;
	}

	/**
	 * Apply only fixed controls, token setup and the three finite DML statements.
	 *
	 * @param string $sql Prepared statement or fixed control.
	 * @return mixed
	 * @throws RuntimeException For injected storage errors or unexpected SQL.
	 */
	public function query( string $sql ): mixed {
		$this->events[]   = $sql;
		$this->last_error = '';
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			if ( in_array( $this->phase, $this->faults['unknown'] ?? array(), true ) ) {
				$this->last_error = 'private probe diagnostic';
				return false;
			}
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->active ) {
				return 0;
			}
			$this->last_error = 'savepoint absent';
			return false;
		}
		if ( str_starts_with( $sql, 'SET @free_library_collection_membership_owner = ' ) ) {
			$this->phase = 'setup';
			$this->token = $this->prepared[ $sql ][1][0];
			return $this->fault_result( 'setup', 0 );
		}
		if ( in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->phase = 'START TRANSACTION' === $sql ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : 'rollback' );
			if ( in_array( $this->phase, $this->faults['reconnect'] ?? array(), true ) ) {
				$this->reconnect();
			}
			if ( 'start' === $this->phase ) {
				$this->snapshot = array( $this->collections, $this->pairs );
				$this->active   = true;
			} else {
				if ( 'rollback' === $this->phase && null !== $this->snapshot ) {
					list( $this->collections, $this->pairs ) = $this->snapshot;
				}
				$this->snapshot          = null;
				$this->active            = false;
				$this->collection_locked = false;
			}
			return $this->fault_result( $this->phase, 0 );
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		$kind                    = str_starts_with( $template, 'INSERT' ) ? 'insert' : ( str_starts_with( $template, 'DELETE' ) ? 'delete' : 'date' );
		$this->phase             = $kind;
		$this->trace[]           = $kind;
		$this->writes[]          = $kind;
		if ( in_array( $kind, $this->faults['reconnect'] ?? array(), true ) ) {
			$this->reconnect();
		}
		if ( in_array( $kind, $this->faults['lose_token'] ?? array(), true ) ) {
			$this->token = null;
		}
		if ( str_contains( $template, '@free_library_collection_membership_owner = %s' ) && $args[ array_key_last( $args ) ] !== $this->token ) {
			return 0;
		}
		if ( 'date' === $kind ) {
			cm_assert( 'wp_collections' === $args[0] && 10 === $args[2], 'Date DML addresses only the target collection.' );
			$affected                               = $this->collections[10]['date_modified'] === $args[1] ? 0 : 1;
			$this->collections[10]['date_modified'] = $args[1];
			if ( ! empty( $this->faults['date_drift'] ) ) {
				$this->collections[10]['title'] = 'unexpected drift';
			}
		} else {
			cm_assert( 'wp_collection_relationships' === $args[0] && 10 === $args[1] && is_int( $args[2] ), 'Pair DML addresses one explicit target pair.' );
			$pair = array(
				'collection_id' => (string) $args[1],
				'item_id'       => (string) $args[2],
			);
			if ( 'insert' === $kind ) {
				$this->pairs[] = $pair;
				$affected      = 1;
			} else {
				$old         = count( $this->pairs );
				$this->pairs = array_values( array_filter( $this->pairs, static fn( array $row ): bool => $row !== $pair ) );
				$affected    = $old - count( $this->pairs );
			}
		}
		return $this->fault_result( $kind, $affected );
	}

	/**
	 * Model the production probe's healthy absent-savepoint diagnostic.
	 *
	 * @return array
	 */
	public function get_row(): array {
		return array( 'Code' => 1305 );
	}

	/**
	 * Return current admission and ownership scalars.
	 *
	 * @param string $sql Query.
	 * @return mixed
	 */
	public function get_var( string $sql ): mixed {
		$this->events[] = $sql;
		if ( 'SELECT @free_library_collection_membership_owner' === $sql ) {
			if ( in_array( $this->phase, $this->faults['reconnect_token'] ?? array(), true ) ) {
				$this->reconnect();
			}
			return $this->fault_result( 'token_' . $this->phase, $this->token );
		}
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			return $this->fault_result( 'autocommit_' . $this->phase, $this->autocommit );
		}
		$args = $this->prepared[ $sql ][1];
		return $this->fault_result( 'engine', $this->engines[ $args[0] ] ?? null );
	}

	/**
	 * Return only the requested locked rows, with explicit shape-fault injection.
	 *
	 * @param string $sql Prepared query.
	 * @param string $output Native ARRAY_A selector.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed {
		cm_assert( ARRAY_A === $output, 'Reads request native associative rows.' );
		$this->events[]          = $sql;
		list( $template, $args ) = $this->prepared[ $sql ];
		$table                   = $args[0];
		if ( 'wp_items' === $table ) {
			$kind    = 'items';
			$ids     = array_slice( $args, 1 );
			$ordered = $ids;
			sort( $ordered, SORT_NUMERIC );
			cm_assert( $ids === $ordered && count( $ids ) === count( array_unique( $ids ) ), 'The item lock receives the sorted distinct requested union.' );
			$rows = array_values( array_intersect_key( $this->items, array_fill_keys( $ids, true ) ) );
			usort( $rows, static fn( array $left, array $right ): int => (int) $left['id'] <=> (int) $right['id'] );
		} elseif ( 'wp_collections' === $table ) {
			$kind = 'collection';
			cm_assert( 10 === $args[1], 'The collection lock retains the target identity.' );
			$rows                    = isset( $this->collections[10] ) ? array( $this->collections[10] ) : array();
			$this->collection_locked = true;
		} else {
			$kind = 'pairs';
			cm_assert( 'wp_collection_relationships' === $table && 10 === $args[1], 'Relationship reads stay on the target collection.' );
			$ids  = array_slice( $args, 2 );
			$rows = array_values( array_filter( $this->pairs, static fn( array $row ): bool => '10' === $row['collection_id'] && in_array( (int) $row['item_id'], $ids, true ) ) );
			usort( $rows, static fn( array $left, array $right ): int => (int) $left['item_id'] <=> (int) $right['item_id'] );
		}
		$this->reads[ $kind ] = ( $this->reads[ $kind ] ?? 0 ) + 1;
		$this->phase          = $this->reads[ $kind ] > 1 ? $kind . '_post' : $kind;
		$this->trace[]        = $this->phase;
		return $this->fault_result( $this->phase, $rows );
	}

	/**
	 * Return a configured shape, diagnostic or exception at one semantic checkpoint.
	 *
	 * @param string $kind Checkpoint.
	 * @param mixed  $native Native-like result.
	 * @return mixed
	 * @throws RuntimeException For injected faults.
	 */
	private function fault_result( string $kind, mixed $native ): mixed {
		if ( in_array( $kind, $this->faults['throw'] ?? array(), true ) ) {
			throw new RuntimeException( 'Private injected diagnostic.' );
		}
		if ( in_array( $kind, $this->faults['diagnostic'] ?? array(), true ) ) {
			$this->last_error = 'private database diagnostic';
		}
		return array_key_exists( $kind, $this->faults['result'] ?? array() ) ? $this->faults['result'][ $kind ] : $native;
	}

	/**
	 * Replace the session, roll back pending work and publish an independent result.
	 *
	 * @return void
	 */
	private function reconnect(): void {
		if ( null !== $this->snapshot ) {
			list( $this->collections, $this->pairs ) = $this->snapshot;
		}
		$this->snapshot                         = null;
		$this->active                           = false;
		$this->token                            = null;
		$this->collection_locked                = false;
		$this->pairs[]                          = array(
			'collection_id' => '10',
			'item_id'       => '777',
		);
		$this->collections[10]['title']         = 'competitor retained';
		$this->collections[10]['date_modified'] = '2099-01-01 00:00:00';
		$this->competitor                       = array( $this->collections, $this->pairs );
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-collection-membership-service.php';

/**
 * Stop at a meaningful behavioral failure.
 *
 * @param bool   $condition Required invariant.
 * @param string $message Invariant description.
 * @return void
 * @throws RuntimeException For an unmet invariant.
 */
function cm_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI fixture assertion, not HTML.
	}
}

/**
 * Initialize one independent storage/policy scenario.
 *
 * @return wpdb
 */
function cm_reset(): wpdb {
	global $wpdb, $cm_principal;
	$cm_principal      = 7;
	$wpdb              = new wpdb();
	$wpdb->items       = array(
		11 => array(
			'id'         => '11',
			'status'     => 'publish',
			'visibility' => 'public',
			'opaque'     => 'unchanged',
		),
		12 => array(
			'id'         => '12',
			'status'     => 'draft',
			'visibility' => 'private',
		),
		13 => array(
			'id'         => '13',
			'status'     => 'publish',
			'visibility' => 'public',
		),
	);
	$wpdb->collections = array(
		10 => array(
			'id'            => '10',
			'author_id'     => '7',
			'bp_group_id'   => '0',
			'date_modified' => '2020-01-01 00:00:00',
			'title'         => 'opaque original',
			'sharing_token' => null,
			'description'   => 'preserve',
			'parent_id'     => '0',
		),
		20 => array(
			'id'            => '20',
			'author_id'     => '9',
			'bp_group_id'   => '0',
			'date_modified' => '2020-01-01 00:00:00',
			'title'         => 'child',
		),
	);
	$wpdb->pairs       = array(
		array(
			'collection_id' => '10',
			'item_id'       => '12',
		),
		array(
			'collection_id' => '10',
			'item_id'       => '88',
		),
		array(
			'collection_id' => '20',
			'item_id'       => '11',
		),
		array(
			'collection_id' => '30',
			'item_id'       => '99',
		),
	);
	return $wpdb;
}

/**
 * Check an exact finite error contract.
 *
 * @param mixed  $result Operation result.
 * @param string $code Expected code.
 * @param int    $status Expected status.
 * @param bool   $uncertain Require an unverified transaction outcome.
 * @return void
 */
function cm_error( mixed $result, string $code = 'collection_membership_unavailable', int $status = 500, bool $uncertain = false ): void {
	$messages = array(
		'collection_membership_invalid'     => 'Membership changes require bounded positive item IDs.',
		'rest_forbidden'                    => 'You do not have permission to manage this collection.',
		'rest_forbidden_collection_item'    => 'You do not have permission to add one or more items to this collection.',
		'rest_collection_not_found'         => 'Invalid collection ID.',
		'collection_storage_unavailable'    => 'The collection storage is not ready.',
		'collection_membership_unavailable' => 'The collection could not be updated.',
	);
	cm_assert( is_wp_error( $result ) && $code === $result->code && $status === $result->data['status'] && $messages[ $code ] === $result->message, 'Failure retains the exact finite neutral contract.' );
	if ( $uncertain ) {
		cm_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ), 'Unproved closure remains explicitly unverified.' );
	}
}

/**
 * Return only transaction controls, excluding passive state probes and token SET.
 *
 * @param wpdb $db Connection.
 * @return array
 */
function cm_controls( wpdb $db ): array {
	return array_values( array_filter( $db->events, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}

// Input and current-principal admission must not touch storage.
foreach ( array(
	null,
	false,
	new stdClass(),
	array(),
	array( 11 ),
	array( 'other' => array() ),
	array( 'add_item_ids' => null ),
	array( 'add_item_ids' => array( '11' ) ),
	array( 'add_item_ids' => array( true ) ),
	array( 'add_item_ids' => array( 11.0 ) ),
	array( 'add_item_ids' => array( 0 ) ),
	array( 'add_item_ids' => array( -11 ) ),
	array( 'add_item_ids' => array( PHP_INT_MIN ) ),
	array( 'add_item_ids' => array( 2 => 11 ) ),
	array(
		'add_item_ids'    => array( 11 ),
		'remove_item_ids' => array( 11 ),
	),
	array( 'add_item_ids' => array_fill( 0, 201, 11 ) ),
	array(
		'add_item_ids'    => array_fill( 0, 150, 11 ),
		'remove_item_ids' => array_fill( 0, 51, 12 ),
	),
) as $input ) {
	$db = cm_reset();
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, $input, 7 ), 'collection_membership_invalid', 400 );
	cm_assert( array() === $db->events && 0 === $db->map_calls, 'Invalid input performs no storage work.' );
}
$db = cm_reset();
cm_error( Free_Library_Collection_Membership_Service::mutate( 0, array( 'add_item_ids' => array() ), 7 ), 'collection_membership_invalid', 400 );
cm_assert( array() === $db->events, 'Nonpositive collection IDs do not touch storage.' );
foreach ( array( 0, -1, 8 ) as $actor ) {
	$db = cm_reset();
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), $actor ), 'rest_forbidden', 403 );
	cm_assert( array() === $db->events && 0 === $db->map_calls, 'Actor admission cannot reuse another current principal.' );
}

$db = cm_reset();
$db->faults['manage_switch_principal'] = true;
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ), 'rest_forbidden', 403 );
cm_assert( ! $db->active && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->events, true ), 'A principal changed by a policy callback cannot reach commit.' );
$GLOBALS['cm_principal'] = 7;

$db = cm_reset();
$db->faults['manage_replace_db'] = true;
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) );
cm_assert( ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->events, true ) && array() === array_intersect( array( 'insert', 'delete', 'date' ), $db->writes ), 'A replaced database object receives no commit or membership write from the captured owner.' );
$GLOBALS['wpdb'] = $db;

$db     = cm_reset();
$before = $db->pairs;
$raw    = $db->collections;
$result = Free_Library_Collection_Membership_Service::mutate(
	10,
	array(
		'add_item_ids'    => array( 13, 11, 13 ),
		'remove_item_ids' => array( 88, 99, 88 ),
	),
	7
);
cm_assert(
	array(
		'id'              => 10,
		'add_item_ids'    => array( 11, 13 ),
		'remove_item_ids' => array( 88, 99 ),
		'added_count'     => 2,
		'removed_count'   => 1,
		'changed'         => true,
	) === $result,
	'Success echoes sorted desired intent and counts only actual direct changes.'
);
cm_assert( array( 'items', 'collection', 'manage', 'pairs', 'attach', 'attach' ) === array_slice( $db->trace, 0, 6 ), 'Item, collection, policy and bounded relationship locking retain their required order.' );
cm_assert( in_array( $before[0], $db->pairs, true ) && in_array( $before[2], $db->pairs, true ) && in_array( $before[3], $db->pairs, true ) && ! in_array( $before[1], $db->pairs, true ), 'Hidden omitted, child and other-collection pairs are preserved; absent-item removal succeeds.' );
$raw[10]['date_modified'] = $db->now;
cm_assert( $raw === $db->collections && ! $db->active && false === $db->suppressed, 'Only date_modified changes and checked completion restores diagnostics.' );
$result = Free_Library_Collection_Membership_Service::mutate(
	10,
	array(
		'add_item_ids'    => array( 11, 13 ),
		'remove_item_ids' => array( 88, 99 ),
	),
	7
);
cm_assert( is_array( $result ) && false === $result['changed'] && 0 === $result['added_count'] && 0 === $result['removed_count'] && 1 === $db->time_calls, 'Repeated desired state is a checked no-write no-op.' );
$db     = cm_reset();
$result = Free_Library_Collection_Membership_Service::mutate(
	10,
	array(
		'add_item_ids'    => array(),
		'remove_item_ids' => array(),
	),
	7
);
cm_assert( is_array( $result ) && false === $result['changed'] && array() === $db->writes && array( 'collection', 'manage' ) === $db->trace, 'Explicit empty intent is authorized and committed without item/pair reads or DML.' );
$db        = cm_reset();
$db->items = array();
$result    = Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array_fill( 0, 200, 12 ) ), 7 );
cm_assert( is_array( $result ) && array( 12 ) === $result['add_item_ids'] && false === $result['changed'] && 1 === count( $db->policy_calls ), 'Present additions need no new item availability or attachment authority; the cap precedes deduplication.' );
$db                        = cm_reset();
$db->items[ PHP_INT_MAX ]  = array(
	'id'         => (string) PHP_INT_MAX,
	'status'     => 'publish',
	'visibility' => 'public',
);
$db->attach[ PHP_INT_MAX ] = true;
cm_assert( is_array( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( PHP_INT_MAX ) ), 7 ) ), 'Representable native positive IDs are not narrowed.' );
$db      = cm_reset();
$db->now = $db->collections[10]['date_modified'];
cm_assert( is_array( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) ), 'A zero affected date update is accepted only with its exact same-second postimage.' );

foreach ( array( false, 1, 'yes', null ) as $deny ) {
	foreach ( array( array( 'add_item_ids' => array( 11 ) ), array( 'remove_item_ids' => array( 88 ) ) ) as $intent ) {
		$db         = cm_reset();
		$db->manage = $deny;
		$before     = array( $db->collections, $db->pairs );
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, $intent, 7 ), 'rest_forbidden', 403 );
		cm_assert( array( $db->collections, $db->pairs ) === $before && 1 === count( $db->policy_calls ) && array() === $db->writes, 'Only exact collection authority allows membership; item authority gives no implicit bypass.' );
	}
}
foreach ( array( 'manage_throw', 'manage_diagnostic', 'attach_throw', 'attach_diagnostic' ) as $fault ) {
	$db                   = cm_reset();
	$db->faults[ $fault ] = true;
	$before               = array( $db->collections, $db->pairs );
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
	cm_assert( array( $db->collections, $db->pairs ) === $before && ! $db->active, 'Policy diagnostics and exceptions are unavailable and roll back only owned work.' );
}
foreach ( array( 'missing', 'denied', 'truthy' ) as $case ) {
	$db = cm_reset();
	if ( 'missing' === $case ) {
		unset( $db->items[11] );
	} else {
		$db->attach[11] = 'truthy' === $case ? 1 : false;
	}
	$before = array( $db->collections, $db->pairs );
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11, 13 ) ), 7 ), 'rest_forbidden_collection_item', 403 );
	cm_assert( array( $db->collections, $db->pairs ) === $before && ! $db->active, 'Missing and denied new items retain the same refusal and exact preimage.' );
}
foreach ( array( 'status', 'visibility' ) as $field ) {
	foreach ( array( null, false, 1, array() ) as $value ) {
		$db                      = cm_reset();
		$db->items[11][ $field ] = $value;
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
	}
}

foreach ( array( 'items', 'collection', 'pairs', 'pairs_post', 'collection_post' ) as $kind ) {
	foreach ( array( false, null, new stdClass(), array( 'not-list' => array() ) ) as $shape ) {
		$db                            = cm_reset();
		$db->faults['result'][ $kind ] = $shape;
		$before                        = array( $db->collections, $db->pairs );
		cm_error(
			Free_Library_Collection_Membership_Service::mutate(
				10,
				array(
					'add_item_ids'    => array( 11 ),
					'remove_item_ids' => array( 88 ),
				),
				7
			)
		);
		cm_assert( array( $db->collections, $db->pairs ) === $before && ! $db->active, 'Invalid database result shapes cannot establish membership or postimages.' );
	}
	foreach ( array( 'diagnostic', 'throw' ) as $fault ) {
		$db                   = cm_reset();
		$db->faults[ $fault ] = array( $kind );
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
		cm_assert( ! $db->active, 'Read failures have checked owned rollback.' );
	}
}
$db              = cm_reset();
$db->collections = array();
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ), 'rest_collection_not_found', 404 );
foreach ( array(
	'id'            => '010',
	'author_id'     => '-1',
	'bp_group_id'   => false,
	'date_modified' => null,
	'title'         => new stdClass(),
) as $field => $value ) {
	$db                            = cm_reset();
	$db->collections[10][ $field ] = $value;
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) );
}
foreach ( array( '0', '-1', '011', '999', (string) PHP_INT_MAX . '0', true, 11.0 ) as $id ) {
	$db                            = cm_reset();
	$db->faults['result']['items'] = array(
		array(
			'id'         => $id,
			'status'     => 'publish',
			'visibility' => 'public',
		),
	);
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
}
$db                            = cm_reset();
$db->faults['result']['items'] = array( $db->items[11], $db->items[11] );
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
foreach ( array(
	array(
		'collection_id' => '20',
		'item_id'       => '12',
	),
	array(
		'collection_id' => '10',
		'item_id'       => '999',
	),
	array(
		'collection_id' => '10',
		'item_id'       => '012',
	),
	array(
		'collection_id' => '10',
		'item_id'       => true,
	),
) as $row ) {
	$db                            = cm_reset();
	$db->faults['result']['pairs'] = array( $row );
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 12 ) ), 7 ) );
}
$db                            = cm_reset();
$db->faults['result']['pairs'] = array( $db->pairs[0], $db->pairs[0] );
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 12 ) ), 7 ) );
$db                                 = cm_reset();
$db->faults['result']['pairs_post'] = array();
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
$db                       = cm_reset();
$db->faults['date_drift'] = true;
$before                   = array( $db->collections, $db->pairs );
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
cm_assert( array( $db->collections, $db->pairs ) === $before, 'Full collection postimage comparison rejects unrelated field drift.' );

foreach ( array( 'insert', 'delete', 'date' ) as $kind ) {
	foreach ( array( false, null, true, '1', 2, array() ) as $result ) {
		$db                            = cm_reset();
		$db->faults['result'][ $kind ] = $result;
		$before                        = array( $db->collections, $db->pairs );
		cm_error(
			Free_Library_Collection_Membership_Service::mutate(
				10,
				array(
					'add_item_ids'    => array( 11 ),
					'remove_item_ids' => array( 88 ),
				),
				7
			)
		);
		cm_assert( array( $db->collections, $db->pairs ) === $before, 'Invalid DML return values cannot establish completion.' );
	}
	foreach ( array( 'throw', 'diagnostic' ) as $fault ) {
		$db                   = cm_reset();
		$db->faults[ $fault ] = array( $kind );
		$before               = array( $db->collections, $db->pairs );
		cm_error(
			Free_Library_Collection_Membership_Service::mutate(
				10,
				array(
					'add_item_ids'    => array( 11 ),
					'remove_item_ids' => array( 88 ),
				),
				7
			)
		);
		cm_assert( array( $db->collections, $db->pairs ) === $before && ! $db->active, 'Throwing and diagnostic writes do not leak or leave unproved success.' );
	}
	foreach ( array( 'reconnect', 'lose_token' ) as $fault ) {
		$db                   = cm_reset();
		$db->faults[ $fault ] = array( $kind );
		$before               = array( $db->collections, $db->pairs );
		cm_error(
			Free_Library_Collection_Membership_Service::mutate(
				10,
				array(
					'add_item_ids'    => array( 11 ),
					'remove_item_ids' => array( 88 ),
				),
				7
			),
			'collection_membership_unavailable',
			500,
			true
		);
		cm_assert( ( $db->competitor ?? $before ) === array( $db->collections, $db->pairs ) && ! $db->active, 'Each DML token predicate preserves replacement-session or original bytes.' );
	}
}
foreach ( array( 'start', 'commit', 'rollback' ) as $kind ) {
	foreach ( array( 'throw', 'diagnostic', 'result', 'unknown', 'reconnect', 'reconnect_token' ) as $fault ) {
		$db = cm_reset();
		if ( 'rollback' === $kind ) {
			$db->faults['result']['insert'] = false;
		}
		if ( 'result' === $fault ) {
			$db->faults['result'][ $kind ] = false;
		} else {
			$db->faults[ $fault ] = array( $kind );
		}
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ), 'collection_membership_unavailable', 500, 'start' !== $kind || in_array( $fault, array( 'unknown', 'reconnect', 'reconnect_token' ), true ) );
	}
}
// Session proof is required immediately before commit, including an empty no-op.
foreach ( array( false, true ) as $empty ) {
	$db                            = cm_reset();
	$db->faults['reconnect_token'] = array( $empty ? 'collection' : 'collection_post' );
	$intent                        = array( 'add_item_ids' => $empty ? array() : array( 11 ) );
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, $intent, 7 ), 'collection_membership_unavailable', 500, true );
	cm_assert( array( $db->collections, $db->pairs ) === $db->competitor && ! $db->active, 'Precommit session loss preserves independent committed bytes.' );
	cm_assert( ! $empty || ( array() === $db->writes && 0 === $db->time_calls ), 'No-op failure still performs no DML or date write.' );
}
$db                                 = cm_reset();
$db->faults['result']['collection'] = array( $db->collections[10], $db->collections[10] );
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) );
$db                                 = cm_reset();
$db->collections[10]['author_id']   = 0;
$db->collections[10]['bp_group_id'] = 0;
cm_assert( is_array( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) ), 'Canonical nonnegative ownership fields are not reinterpreted by a new schema policy.' );
$db                          = cm_reset();
$db->items[12]['status']     = false;
$db->items[12]['visibility'] = null;
$result                      = Free_Library_Collection_Membership_Service::mutate( 10, array( 'remove_item_ids' => array( 12 ) ), 7 );
cm_assert( is_array( $result ) && 1 === $result['removed_count'] && 1 === count( $db->policy_calls ), 'Removing an inaccessible item uses collection authority without new-attachment policy.' );

foreach ( array( 'setup', 'autocommit_setup', 'token_setup' ) as $kind ) {
	foreach ( array( 'throw', 'diagnostic' ) as $fault ) {
		$db                   = cm_reset();
		$db->faults[ $fault ] = array( $kind );
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
		cm_assert( array() === cm_controls( $db ), 'Failed session setup never issues transaction controls.' );
	}
}
foreach ( array( 'active', 'unknown', 'autocommit', 'setup_autocommit', 'setup_unknown', 'setup_token' ) as $case ) {
	$db = cm_reset();
	match ( $case ) {
		'active' => $db->active             = true,
		'unknown' => $db->faults['unknown'] = array( 'admission' ),
		'autocommit' => $db->autocommit     = '0',
		'setup_autocommit' => $db->faults['result']['autocommit_setup'] = '0',
		'setup_unknown' => $db->faults['unknown']                       = array( 'setup' ),
		'setup_token' => $db->faults['result']['token_setup']           = 'wrong owner',
	};
	$before = array( $db->collections, $db->pairs );
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
	cm_assert( array() === cm_controls( $db ) && array( $db->collections, $db->pairs ) === $before, 'Caller/unknown state and unsupported session settings never start or end work.' );
	cm_assert( 'active' !== $case || $db->active, 'An existing caller transaction remains active.' );
}
foreach ( array( 'wp_items', 'wp_collections', 'wp_collection_relationships' ) as $table ) {
	foreach ( array( null, 'MyISAM' ) as $engine ) {
		$db                    = cm_reset();
		$db->engines[ $table ] = $engine;
		cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ), 'collection_storage_unavailable', 503 );
		cm_assert( array() === cm_controls( $db ), 'Unavailable transactional storage cannot admit controls.' );
	}
}
foreach ( array( false, array(), '' ) as $engine ) {
	$db                             = cm_reset();
	$db->faults['result']['engine'] = $engine;
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) );
}
foreach ( array( false, null, array(), '' ) as $table ) {
	$db                  = cm_reset();
	$db->tables['items'] = $table;
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array() ), 7 ) );
	cm_assert( array() === $db->events, 'Invalid table maps do not execute SQL.' );
}
foreach ( array( null, false, 1, '' ) as $clock ) {
	$db      = cm_reset();
	$db->now = $clock;
	cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );
}
$db                        = cm_reset();
$db->faults['clock_throw'] = true;
cm_error( Free_Library_Collection_Membership_Service::mutate( 10, array( 'add_item_ids' => array( 11 ) ), 7 ) );

echo "Collection membership behavioral regression passed.\n";
