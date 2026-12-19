<?php
/**
 * Disposable behavioral proof for the trusted group cleanup service.
 *
 * Driver replay and real locking require the parent's separate native proof.
 *
 * @package FreeLibrary
 */

// phpcs:disable PEAR.NamingConventions.ValidClassName.StartWithCapital, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidVariableName, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated native-like WordPress and wpdb doubles in one executable fixture.

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Finite native-style error value. */
class WP_Error {
	/**
	 * Retain the service's finite failure.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}
}

/**
 * Identify a native-style error.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Keep fixture error messages unchanged.
 *
 * @param string $text Message.
 * @param string $domain Domain.
 * @return string
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native WordPress signature.
	return $text;
}

/** Fixed table map without lifecycle or provider effects. */
class Free_Library_Database {
	/**
	 * Return the isolated map owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Resolve only a fixed table name.
	 *
	 * @param string $name Logical table.
	 * @return mixed
	 */
	public function get_table_name( string $name ): mixed {
		global $wpdb;
		++$wpdb->map_calls;
		return $wpdb->tables[ $name ] ?? null;
	}
}

/** Transactional native-like storage, including replacement-session replay. */
class wpdb {
	/** Native diagnostics.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/** Error suppression.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/** Transaction state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/** Autocommit admission response.
	 *
	 * @var mixed
	 */
	public mixed $autocommit = '1';
	/** Session owner.
	 *
	 * @var string|null
	 */
	public ?string $token = null;
	/** Semantic checkpoint.
	 *
	 * @var string
	 */
	public string $phase = 'admission';
	/** Fixed table map.
	 *
	 * @var array
	 */
	public array $tables = array(
		'collections'              => 'wp_collections',
		'collection_relationships' => 'wp_collection_relationships',
		'shared_access'            => 'wp_shared_access',
	);
	/** Exact engine responses.
	 *
	 * @var array
	 */
	public array $engines = array(
		'wp_collections'              => 'InnoDB',
		'wp_collection_relationships' => 'InnoDB',
		'wp_shared_access'            => 'InnoDB',
	);
	/** Collections keyed by ID.
	 *
	 * @var array
	 */
	public array $collections = array();
	/** Direct relationships.
	 *
	 * @var array
	 */
	public array $relations = array();
	/** Shared grants.
	 *
	 * @var array
	 */
	public array $grants = array();
	/** Prepared templates and bindings.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/** SQL evidence, held only in memory.
	 *
	 * @var array
	 */
	public array $events = array();
	/** DML family order.
	 *
	 * @var array
	 */
	public array $writes = array();
	/** Fault protocol.
	 *
	 * @var array
	 */
	public array $faults = array();
	/** Captured cohort lock.
	 *
	 * @var int[]
	 */
	public array $locked = array();
	/** Table-map call count.
	 *
	 * @var int
	 */
	public int $map_calls = 0;
	/** Transaction preimage.
	 *
	 * @var array|null
	 */
	private ?array $snapshot = null;

	/**
	 * Set native error suppression and return its previous value.
	 *
	 * @param bool $value Suppression.
	 * @return bool
	 */
	public function suppress_errors( bool $value ): bool {
		$old              = $this->suppressed;
		$this->suppressed = $value;
		return $old;
	}

	/**
	 * Bind the finite SQL placeholders without external storage.
	 *
	 * @param string $template Fixed template.
	 * @param mixed  ...$args Bound values.
	 * @return mixed
	 */
	public function prepare( string $template, mixed ...$args ): mixed {
		$index                  = 0;
		$sql                    = preg_replace_callback(
			'/%[ids]/',
			static function ( array $placeholder ) use ( &$index, $args ): string {
				$value = $args[ $index++ ];
				return '%i' === $placeholder[0] ? '`' . $value . '`' : ( '%d' === $placeholder[0] ? (string) $value : "'" . $value . "'" );
			},
			$template
		);
		$this->prepared[ $sql ] = array( $template, $args );
		return $this->fault( 'prepare_' . $this->phase, $sql );
	}

	/**
	 * Execute native probe/control statements or one captured-set delete.
	 *
	 * @param string $sql SQL.
	 * @return mixed
	 */
	public function query( string $sql ): mixed {
		$this->events[] = $sql;
		gc_assert( $this->suppressed, 'Every database execution suppresses diagnostics.' );
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return $this->fault( 'probe_' . $this->phase, 0 );
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->active ) {
				return 0;
			}
			$this->last_error = 'absent savepoint';
			return false;
		}
		if ( str_starts_with( $sql, 'SET @free_library_group_collection_cleanup_owner = ' ) ) {
			$this->phase = 'setup';
			$this->token = $this->prepared[ $sql ][1][0];
			gc_assert( 1 === preg_match( '/^[a-f0-9]{32}$/D', $this->token ), 'The admitted owner is a fresh 32-hex session token.' );
			return $this->fault( 'setup', 0 );
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->snapshot = $this->state();
			$this->active   = true;
			$this->phase    = 'start';
			return $this->fault( 'start', 0 );
		}
		if ( in_array( $sql, array( 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->phase = str_starts_with( $sql, 'COMMIT' ) ? 'commit' : 'rollback';
			if ( 'rollback' === $this->phase && null !== $this->snapshot ) {
				list( $this->collections, $this->relations, $this->grants ) = $this->snapshot;
			}
			$this->active   = false;
			$this->snapshot = null;
			return $this->fault( $this->phase, 0 );
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		gc_assert( str_starts_with( $template, 'DELETE FROM %i WHERE ' ), 'Only captured-set DELETE is permitted.' );
		$family         = $this->family( $args[0] );
		$this->phase    = 'delete_' . $family;
		$this->writes[] = $family;
		$tail           = 'collections' === $family ? 2 : 1;
		$ids            = array_slice( $args, 1, count( $args ) - 1 - $tail );
		gc_assert( $this->active && $ids === $this->locked, 'Every DML addresses exactly the locked captured cohort in an active transaction.' );
		gc_assert( str_contains( $template, '@free_library_group_collection_cleanup_owner = %s' ), 'Every mutation has a replay-suppressing session predicate.' );
		if ( in_array( $this->phase, $this->faults['replay'] ?? array(), true ) ) {
			$this->replace_session();
		}
		if ( end( $args ) !== $this->token ) {
			return 0;
		}
		if ( in_array( $this->phase, $this->faults['skip'] ?? array(), true ) ) {
			return 0;
		}
		$before = count( $this->$family );
		if ( 'collections' === $family ) {
			$group_id          = $args[ count( $args ) - 2 ];
			$this->collections = array_filter( $this->collections, static fn( array $row ): bool => ! ( in_array( (int) $row['id'], $ids, true ) && $group_id === (int) $row['bp_group_id'] ) );
		} elseif ( 'relations' === $family ) {
			$this->relations = array_values( array_filter( $this->relations, static fn( array $row ): bool => ! in_array( (int) $row['collection_id'], $ids, true ) ) );
		} else {
			gc_assert( str_contains( $template, "entity_type = 'collection'" ), 'Grant cleanup is restricted to collection resources.' );
			$this->grants = array_values( array_filter( $this->grants, static fn( array $row ): bool => ! ( 'collection' === $row['entity_type'] && in_array( (int) $row['entity_id'], $ids, true ) ) ) );
		}
		return $this->fault( $this->phase, $before - count( $this->$family ) );
	}

	/**
	 * Return the native absent-savepoint diagnostic for the real state probe.
	 *
	 * @return array
	 */
	public function get_row(): array {
		return array( 'Code' => 1305 );
	}

	/**
	 * Read admission, engine and ownership values.
	 *
	 * @param string $sql SQL.
	 * @return mixed
	 */
	public function get_var( string $sql ): mixed {
		$this->events[] = $sql;
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			return $this->fault( 'autocommit_' . $this->phase, $this->autocommit );
		}
		if ( 'SELECT @free_library_group_collection_cleanup_owner' === $sql ) {
			return $this->fault( 'token_' . $this->phase, $this->token );
		}
		$args = $this->prepared[ $sql ][1];
		return $this->fault( 'engine', $this->engines[ $args[0] ] ?? null );
	}

	/**
	 * Return bounded locked cohorts, children or existence results.
	 *
	 * @param string $sql Prepared SQL.
	 * @param string $output Native row format.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed {
		gc_assert( ARRAY_A === $output && $this->active, 'Reads use native rows inside the transaction.' );
		$this->events[]          = $sql;
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_contains( $template, 'WHERE bp_group_id = %d' ) ) {
			$this->phase = 'cohort';
			$group_id    = $args[1];
			$rows        = array_values( array_filter( $this->collections, static fn( array $row ): bool => $group_id === (int) $row['bp_group_id'] ) );
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
			$rows         = array_slice( array_map( static fn( array $row ): array => array( 'id' => $row['id'] ), $rows ), 0, 201 );
			$this->locked = array_map( static fn( array $row ): int => (int) $row['id'], $rows );
			return $this->fault( 'cohort', $rows );
		}
		if ( str_contains( $template, 'WHERE parent_id IN (' ) ) {
			$this->phase = 'children';
			$ids         = array_slice( $args, 1, ( count( $args ) - 1 ) / 2 );
			$rows        = array_values( array_filter( $this->collections, static fn( array $row ): bool => in_array( (int) $row['parent_id'], $ids, true ) && ! in_array( (int) $row['id'], $ids, true ) ) );
			usort( $rows, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
			return $this->fault( 'children', array_slice( array_map( static fn( array $row ): array => array( 'id' => $row['id'] ), $rows ), 0, 1 ) );
		}
		$family      = $this->family( $args[0] );
		$this->phase = 'post_' . $family;
		$ids         = array_slice( $args, 1 );
		$rows        = array_values(
			array_filter(
				$this->$family,
				static function ( array $row ) use ( $family, $ids ): bool {
					if ( 'collections' === $family ) {
						return in_array( (int) $row['id'], $ids, true );
					}
					if ( 'relations' === $family ) {
						return in_array( (int) $row['collection_id'], $ids, true );
					}
					return 'collection' === $row['entity_type'] && in_array( (int) $row['entity_id'], $ids, true );
				}
			)
		);
		return $this->fault( $this->phase, array() === $rows ? array() : array( array( 'id' => '10' ) ) );
	}

	/**
	 * Capture persistent records without transaction metadata.
	 *
	 * @return array
	 */
	public function state(): array {
		return array( $this->collections, $this->relations, $this->grants );
	}

	/**
	 * Resolve a finite table's fixture family.
	 *
	 * @param string $table Bound table.
	 * @return string
	 */
	private function family( string $table ): string {
		return array(
			'wp_collections'              => 'collections',
			'wp_collection_relationships' => 'relations',
			'wp_shared_access'            => 'grants',
		)[ $table ];
	}

	/**
	 * Inject a shape, diagnostic, exception or session replacement.
	 *
	 * @param string $phase Checkpoint.
	 * @param mixed  $native Native response.
	 * @return mixed
	 * @throws RuntimeException For an injected fault.
	 */
	private function fault( string $phase, mixed $native ): mixed {
		if ( in_array( $phase, $this->faults['replace_object'] ?? array(), true ) ) {
			$GLOBALS['wpdb'] = new wpdb();
		}
		if ( in_array( $phase, $this->faults['replace'] ?? array(), true ) ) {
			$this->replace_session();
		}
		if ( in_array( $phase, $this->faults['throw'] ?? array(), true ) ) {
			throw new RuntimeException( 'private fixture diagnostic' );
		}
		if ( in_array( $phase, $this->faults['diagnostic'] ?? array(), true ) ) {
			$this->last_error = 'private fixture diagnostic';
		}
		return array_key_exists( $phase, $this->faults['result'] ?? array() ) ? $this->faults['result'][ $phase ] : $native;
	}

	/**
	 * Simulate lost work and a competitor's independent active session.
	 *
	 * @return void
	 */
	private function replace_session(): void {
		if ( null !== $this->snapshot ) {
			list( $this->collections, $this->relations, $this->grants ) = $this->snapshot;
		}
		$this->snapshot       = null;
		$this->token          = null;
		$this->active         = true;
		$this->collections[9] = array(
			'id'          => '9',
			'bp_group_id' => '5',
			'parent_id'   => '0',
		);
		$this->relations[]    = array(
			'collection_id' => '9',
			'item_id'       => '99',
		);
		$this->grants[]       = array(
			'entity_type' => 'collection',
			'entity_id'   => '9',
		);
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-group-collection-cleanup.php';

/**
 * Stop on an unmet behavioral invariant.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Invariant.
 * @return void
 * @throws RuntimeException For an unmet invariant.
 */
function gc_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only fixture assertion text, never browser output.
	}
}

/**
 * Create a representative group, unrelated records and a same-cohort child.
 *
 * @return wpdb
 */
function gc_fixture(): wpdb {
	$db              = new wpdb();
	$db->collections = array(
		10 => array(
			'id'          => '10',
			'bp_group_id' => '5',
			'parent_id'   => '0',
		),
		20 => array(
			'id'          => 20,
			'bp_group_id' => '5',
			'parent_id'   => '10',
		),
		30 => array(
			'id'          => '30',
			'bp_group_id' => '6',
			'parent_id'   => '0',
		),
	);
	$db->relations   = array(
		array(
			'collection_id' => '10',
			'item_id'       => '1',
		),
		array(
			'collection_id' => '10',
			'item_id'       => '2',
		),
		array(
			'collection_id' => '20',
			'item_id'       => '2',
		),
		array(
			'collection_id' => '30',
			'item_id'       => '1',
		),
	);
	$db->grants      = array(
		array(
			'entity_type' => 'collection',
			'entity_id'   => '10',
		),
		array(
			'entity_type' => 'collection',
			'entity_id'   => '20',
		),
		array(
			'entity_type' => 'collection',
			'entity_id'   => '30',
		),
		array(
			'entity_type' => 'item',
			'entity_id'   => '10',
		),
	);
	return $db;
}

/**
 * Prove the finite neutral error and diagnostic containment.
 *
 * @param mixed  $result Result.
 * @param string $code Error code.
 * @param int    $status HTTP-style status.
 * @return void
 */
function gc_error( mixed $result, string $code = 'group_collection_cleanup_unavailable', int $status = 500 ): void {
	global $wpdb;
	gc_assert( $result instanceof WP_Error && $code === $result->code && $status === $result->data['status'], 'Failure retains its finite code and status.' );
	gc_assert( '' === $wpdb->last_error && ! $wpdb->suppressed, 'Diagnostics are cleared and suppression is restored.' );
	gc_assert( ! str_contains( $result->message, 'private' ), 'Failure conceals database diagnostics.' );
}

$wpdb   = gc_fixture();
$before = $wpdb->state();
$result = Free_Library_Group_Collection_Cleanup::remove( 5 );
gc_assert(
	array(
		'group_id'              => 5,
		'collection_ids'        => array( 10, 20 ),
		'removed_collections'   => 2,
		'removed_relationships' => 3,
		'removed_grants'        => 2,
	) === $result,
	'Success reports the captured ascending cohort and native measured counts.'
);
gc_assert( array( 30 => $before[0][30] ) === $wpdb->collections && array( $before[1][3] ) === $wpdb->relations && array( $before[2][2], $before[2][3] ) === $wpdb->grants, 'Success preserves all omitted collections, relations, and other resource grants exactly.' );
gc_assert( array( 'relations', 'grants', 'collections' ) === $wpdb->writes && ! $wpdb->active, 'The three store changes commit together.' );

$wpdb   = gc_fixture();
$before = $wpdb->state();
$result = Free_Library_Group_Collection_Cleanup::remove( 99 );
gc_assert( is_array( $result ) && array() === $result['collection_ids'] && 0 === $result['removed_collections'] && 0 === $result['removed_relationships'] && 0 === $result['removed_grants'], 'Empty cohorts return an acknowledged no-op receipt.' );
gc_assert( $before === $wpdb->state() && array() === $wpdb->writes && ! $wpdb->active, 'No-op preserves all stores and closes only its own transaction.' );

foreach ( array( 0, -1 ) as $invalid ) {
	$wpdb = gc_fixture();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( $invalid ), 'group_collection_cleanup_invalid', 400 );
	gc_assert( 0 === $wpdb->map_calls && array() === $wpdb->events, 'Invalid group IDs cause no SQL or table resolution.' );
}

foreach ( array( 200, 201 ) as $size ) {
	$wpdb              = gc_fixture();
	$wpdb->collections = array();
	for ( $id = 1; $id <= $size; ++$id ) {
		$wpdb->collections[ $id ] = array(
			'id'          => (string) $id,
			'bp_group_id' => '5',
			'parent_id'   => '0',
		);
	}
	$before = $wpdb->state();
	$result = Free_Library_Group_Collection_Cleanup::remove( 5 );
	if ( 200 === $size ) {
		gc_assert( is_array( $result ) && range( 1, 200 ) === $result['collection_ids'] && array() === $wpdb->collections, 'The admitted 200-row cohort is removed.' );
	} else {
		gc_error( $result );
		gc_assert( $before === $wpdb->state() && array() === $wpdb->writes, 'A 201-row cohort is rejected before DML.' );
	}
}

$wpdb                               = gc_fixture();
$wpdb->collections[30]['parent_id'] = '10';
$before                             = $wpdb->state();
gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ), 'group_collection_cleanup_children', 409 );
gc_assert( $before === $wpdb->state() && array() === $wpdb->writes, 'An outside child refuses the operation without reparenting, regrouping, or deleting it.' );

foreach ( array( 'active', 'autocommit' ) as $admission ) {
	$wpdb = gc_fixture();
	if ( 'active' === $admission ) {
		$wpdb->active = true;
	} else {
		$wpdb->autocommit = '0';
	}
	$before = $wpdb->state();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( $before === $wpdb->state() && ! in_array( 'START TRANSACTION', $wpdb->events, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->events, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'Pre-admission refusal never ends caller-owned state.' );
}

foreach ( array( 'wp_collections', 'wp_collection_relationships', 'wp_shared_access' ) as $table ) {
	foreach ( array( null, '', 'MyISAM' ) as $engine ) {
		$wpdb                    = gc_fixture();
		$wpdb->engines[ $table ] = $engine;
		gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ), 'collection_storage_unavailable', 503 );
		gc_assert( ! in_array( 'START TRANSACTION', $wpdb->events, true ), 'Missing or non-InnoDB stores are rejected before START.' );
	}
}

$bad_rows = array(
	false,
	null,
	'bad',
	array( 'id' => '10' ),
	array( array( 'id' => 0 ) ),
	array( array( 'id' => '01' ) ),
	array( array( 'id' => '92233720368547758080' ) ),
	array( array( 'id' => 1.5 ) ),
	array( array( 'id' => true ) ),
	array( array( 'id' => '10' ), array( 'id' => 10 ) ),
	array( array( 'id' => '20' ), array( 'id' => '10' ) ),
	array(
		array(
			'id'    => '10',
			'extra' => 1,
		),
	),
);
foreach ( $bad_rows as $rows ) {
	$wpdb                             = gc_fixture();
	$wpdb->faults['result']['cohort'] = $rows;
	$before                           = $wpdb->state();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( $before === $wpdb->state() && array() === $wpdb->writes, 'Malformed cohort results cause no DML.' );
}

foreach ( array( false, null, array( array( 'id' => 'bad' ) ), array( array( 'id' => '10' ) ), array( array( 'id' => '30' ), array( 'id' => '31' ) ) ) as $rows ) {
	$wpdb                               = gc_fixture();
	$wpdb->faults['result']['children'] = $rows;
	$before                             = $wpdb->state();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( $before === $wpdb->state() && array() === $wpdb->writes, 'Malformed child results fail closed before DML.' );
}

foreach ( array( 'engine', 'setup', 'start', 'cohort', 'children', 'delete_relations', 'post_relations', 'delete_grants', 'post_grants', 'delete_collections', 'post_collections' ) as $phase ) {
	foreach ( array( 'throw', 'diagnostic' ) as $mode ) {
		$wpdb                  = gc_fixture();
		$wpdb->faults[ $mode ] = array( $phase );
		$before                = $wpdb->state();
		gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
		gc_assert( $before === $wpdb->state(), 'Checked exceptions and diagnostics restore the complete preimage.' );
	}
}

foreach ( array( 'delete_relations', 'delete_grants', 'delete_collections' ) as $phase ) {
	foreach ( array( false, null, '1', -1, 1.0, true ) as $shape ) {
		$wpdb                             = gc_fixture();
		$wpdb->faults['result'][ $phase ] = $shape;
		$before                           = $wpdb->state();
		gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
		gc_assert( $before === $wpdb->state(), 'Non-native integer mutation receipts roll all stores back.' );
	}
	$wpdb                 = gc_fixture();
	$wpdb->faults['skip'] = array( $phase );
	$before               = $wpdb->state();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( $before === $wpdb->state(), 'A lying empty mutation is caught by a postimage or exact cohort count.' );
	$wpdb                   = gc_fixture();
	$wpdb->faults['replay'] = array( $phase );
	$result                 = Free_Library_Group_Collection_Cleanup::remove( 5 );
	gc_error( $result );
	gc_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ) && $wpdb->active && isset( $wpdb->collections[9], $wpdb->collections[10], $wpdb->collections[20] ), 'Replacement-session DML is suppressed and competitor state is retained.' );
	gc_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->events, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'Token loss cannot close a competitor transaction.' );
}

foreach ( array( 'post_relations', 'post_grants', 'post_collections' ) as $phase ) {
	foreach ( array( false, null, array( array( 'id' => '10' ) ), 0 ) as $shape ) {
		$wpdb                             = gc_fixture();
		$wpdb->faults['result'][ $phase ] = $shape;
		$before                           = $wpdb->state();
		gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
		gc_assert( $before === $wpdb->state(), 'Only a clean empty postimage can acknowledge deletion.' );
	}
}

foreach ( array( 'commit', 'rollback' ) as $phase ) {
	foreach ( array( 'throw', 'diagnostic', 'result', 'replace' ) as $mode ) {
		$wpdb = gc_fixture();
		if ( 'rollback' === $phase ) {
			$wpdb->faults['result']['delete_grants'] = false;
		}
		$wpdb->faults[ $mode ] = 'result' === $mode ? array( $phase => false ) + ( $wpdb->faults['result'] ?? array() ) : array( $phase );
		$result                = Free_Library_Group_Collection_Cleanup::remove( 5 );
		gc_error( $result );
		gc_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ), 'Unproved commit or rollback is explicitly unverified.' );
	}
}

foreach ( array( 'probe_start', 'token_start', 'probe_post_collections', 'token_post_collections' ) as $phase ) {
	$wpdb                             = gc_fixture();
	$wpdb->faults['result'][ $phase ] = false;
	$result                           = Free_Library_Group_Collection_Cleanup::remove( 5 );
	gc_error( $result );
	gc_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->events, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'Unknown state or lost ownership is retained for explicit recovery without closing it.' );
}

$wpdb = gc_fixture();
$wpdb->faults['result']['delete_collections'] = 1;
$before                                       = $wpdb->state();
gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
gc_assert( $before === $wpdb->state(), 'Root deletion must report exactly the captured cohort size.' );


foreach ( array( 'prepare_admission', 'prepare_start', 'prepare_cohort', 'prepare_children', 'prepare_delete_relations', 'prepare_post_relations', 'prepare_delete_grants', 'prepare_post_grants', 'prepare_delete_collections' ) as $phase ) {
	$wpdb                             = gc_fixture();
	$wpdb->faults['result'][ $phase ] = false;
	$before                           = $wpdb->state();
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( $before === $wpdb->state(), 'Prepare failures preserve the complete preimage.' );
}

foreach ( array( null, '', false, array() ) as $mapping ) {
	$wpdb                        = gc_fixture();
	$wpdb->tables['collections'] = $mapping;
	gc_error( Free_Library_Group_Collection_Cleanup::remove( 5 ) );
	gc_assert( array() === $wpdb->events, 'Malformed table maps are refused before SQL.' );
}

foreach ( array( 'children', 'post_relations', 'post_grants' ) as $phase ) {
	foreach ( array( 'probe_', 'token_' ) as $prefix ) {
		$wpdb                                       = gc_fixture();
		$wpdb->faults['result'][ $prefix . $phase ] = false;
		$result                                     = Free_Library_Group_Collection_Cleanup::remove( 5 );
		gc_error( $result );
		gc_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ), 'State and ownership are checked before each mutation family.' );
		$expected = array(
			'children'       => array(),
			'post_relations' => array( 'relations' ),
			'post_grants'    => array( 'relations', 'grants' ),
		);
		gc_assert( $expected[ $phase ] === $wpdb->writes && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'An unknown connection is retained without further DML or transaction end.' );
	}
}

$wpdb                    = gc_fixture();
$wpdb->faults['replace'] = array( 'start' );
$result                  = Free_Library_Group_Collection_Cleanup::remove( 5 );
gc_error( $result );
gc_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ) && $wpdb->active && array() === $wpdb->writes && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'A replayed START leaves the replacement connection for explicit recovery.' );

$wpdb                          = gc_fixture();
$captured                      = $wpdb;
$wpdb->faults['replace_object'] = array( 'cohort' );
$result                        = Free_Library_Group_Collection_Cleanup::remove( 5 );
gc_assert(
	is_wp_error( $result ) && 'unverified' === ( $result->data['transaction_outcome'] ?? null ),
	'A replaced database object cannot acknowledge the captured owner transaction.'
);
gc_assert(
	! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $captured->events, true ) && ! $captured->suppressed,
	'The captured owner never commits and its diagnostic suppression is restored after replacement.'
);
$GLOBALS['wpdb'] = $captured;

echo "Group collection cleanup behavioral regression passed.\n";
