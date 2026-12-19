<?php
/**
 * Native-like behavioral proof for the finite collection deletion owner.
 *
 * These doubles do not prove actual SQL locks, reconnect replay or concurrency.
 *
 * @package FreeLibrary
 */

// phpcs:disable PEAR.NamingConventions.ValidClassName.StartWithCapital, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidVariableName, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, WordPress.WP.GlobalVariablesOverride.Prohibited -- One isolated CLI fixture keeps native WordPress names and finite prepared-SQL doubles together.

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Native-like finite error value. */
class WP_Error {
	/**
	 * Retain only finite public error fields.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}

	/**
	 * Read error data.
	 *
	 * @return array
	 */
	public function get_error_data(): array {
		return $this->data;
	}

	/**
	 * Replace error data like the native object.
	 *
	 * @param array $data Data.
	 * @return void
	 */
	public function add_data( array $data ): void {
		$this->data = $data;
	}
}

/**
 * Check a WordPress error.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Preserve the approved fixture message.
 *
 * @param string $text Message.
 * @param string $domain Domain.
 * @return string
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native signature.
	return $text;
}

/**
 * Resolve the independent current WordPress principal.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['cd_actor'];
}

/**
 * Model only the established management helper on its original locked preimage.
 *
 * @param object $row Raw target.
 * @param int    $actor_id Explicit current actor.
 * @return mixed
 */
function free_library_user_can_manage_collection( object $row, int $actor_id ): mixed {
	global $wpdb;
	cd_assert( $wpdb->state['active'] && $wpdb->state['locked'] && 7 === $actor_id, 'Management policy receives the explicit current principal after the target read.' );
	if ( ! $wpdb->state['foreign'] ) {
		cd_assert( (array) $row === $wpdb->snapshot['collections'][42], 'Owned management policy receives the exact original locked preimage, including after deletion.' );
	}
	$wpdb->effect( 'policy' );
	if ( ! empty( $wpdb->plan['deny_after_postimage'] ) && ! empty( $wpdb->state['postimage_complete'] ) ) {
		$wpdb->state['postimage_policy_denied'] = true;
		return false;
	}
	return $wpdb->result( 'policy', true );
}

/** Fixed passive map with no readiness, schema or mutation methods. */
class Free_Library_Database {
	/**
	 * Resolve the fixed map owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Resolve exactly the three reviewed storage keys.
	 *
	 * @param string $name Fixed table key.
	 * @return mixed
	 */
	public function get_table_name( string $name ): mixed {
		global $wpdb;
		cd_assert( in_array( $name, array( 'collections', 'collection_relationships', 'shared_access' ), true ), 'Deletion consumes only its three passive canonical maps.' );
		$wpdb->effect( 'map_' . $name );
		return $wpdb->result( 'map_' . $name, 'wp_' . $name );
	}
}

/** Native-like finite SQL/session double; not native locking or driver evidence. */
class wpdb {
	/**
	 * Native diagnostics independent of the returned shape.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Raw canonical target and control collections.
	 *
	 * @var array
	 */
	public array $collections = array();
	/**
	 * Exact target and control memberships.
	 *
	 * @var array
	 */
	public array $relations = array();
	/**
	 * Exact collection and non-collection invitations.
	 *
	 * @var array
	 */
	public array $grants = array();
	/**
	 * Unrelated canonical items, which deletion must preserve.
	 *
	 * @var array
	 */
	public array $items = array();
	/**
	 * Owned transaction preimages across all observed tables.
	 *
	 * @var array|null
	 */
	public ?array $snapshot = null;
	/**
	 * Native current connection and transaction state.
	 *
	 * @var array
	 */
	public array $state = array(
		'connection'       => 101,
		'token'            => null,
		'active'           => false,
		'foreign'          => false,
		'locked'           => false,
		'suppressed'       => false,
		'phase'            => 'initial',
		'foreign_controls' => 0,
	);
	/**
	 * Shared named fault protocol and independent result overrides.
	 *
	 * @var array
	 */
	public array $plan = array();
	/**
	 * Semantic boundary counters.
	 *
	 * @var array
	 */
	public array $calls = array();
	/**
	 * Actually executed SQL retained privately in memory.
	 *
	 * @var array
	 */
	public array $events = array();
	/**
	 * Native bound arguments by prepared SQL.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/**
	 * Actual persistent DML order.
	 *
	 * @var array
	 */
	public array $writes = array();

	/**
	 * Preserve native suppression and expose restoration failure boundaries.
	 *
	 * @param bool $value New suppression.
	 * @return mixed
	 */
	public function suppress_errors( bool $value ): mixed {
		$old                       = $this->state['suppressed'];
		$this->state['suppressed'] = $value;
		if ( ! $value ) {
			$stage = 'restore_' . $this->state['phase'];
			$this->effect( $stage );
			return $this->result( $stage, $old );
		}
		return $old;
	}

	/**
	 * Bind fixed native placeholders without executing SQL.
	 *
	 * @param string $template Fixed query shape.
	 * @param mixed  ...$args Native values.
	 * @return mixed
	 */
	public function prepare( string $template, mixed ...$args ): mixed {
		$this->effect( 'prepare' );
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
		return $this->result( 'prepare', $sql );
	}

	/**
	 * Execute only passive savepoints, owned controls and the three fixed DELETEs.
	 *
	 * @param string $sql Native query.
	 * @return mixed
	 */
	public function query( string $sql ): mixed {
		$this->events[] = $sql;
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			if ( in_array( $this->state['phase'], $this->plan['unknown'] ?? array(), true ) ) {
				$this->last_error = 'private probe diagnostic';
				return false;
			}
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->state['active'] ) {
				return 0;
			}
			$this->last_error = 'savepoint absent';
			return false;
		}
		if ( in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$stage                = 'START TRANSACTION' === $sql ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : 'rollback' );
			$this->state['phase'] = $stage;
			if ( 'start' === $stage ) {
				$this->snapshot        = $this->data();
				$this->state['active'] = true;
			} else {
				if ( $this->state['foreign'] ) {
					++$this->state['foreign_controls'];
				}
				if ( 'rollback' === $stage && null !== $this->snapshot ) {
					$this->restore_data();
				}
				$this->snapshot        = null;
				$this->state['active'] = false;
				$this->state['locked'] = false;
			}
			$this->effect( $stage );
			return $this->result( $stage, 0 );
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_starts_with( $template, 'SET @free_library_collection_deletion_owner' ) ) {
			$this->state['phase'] = 'setup';
			$this->state['token'] = $args[0];
			$this->effect( 'setup' );
			return $this->result( 'setup', 0 );
		}
		cd_assert( str_starts_with( $template, 'DELETE FROM ' ), 'Deletion executes only finite scoped DELETE DML.' );
		$stage                = 'wp_collection_relationships' === $args[0] ? 'relations' : ( 'wp_shared_access' === $args[0] ? 'grants' : 'collection' );
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		$this->writes[]   = $stage;
		$guard_connection = ! str_contains( $template, 'CONNECTION_ID() = %d' ) || $args[ count( $args ) - 2 ] === $this->state['connection'];
		$guard_token      = ! str_contains( $template, '@free_library_collection_deletion_owner = %s' ) || $args[ array_key_last( $args ) ] === $this->state['token'];
		if ( ! $guard_connection || ! $guard_token ) {
			return 0;
		}
		cd_assert( $this->state['locked'] && $this->state['active'], 'Every deletion follows the locked target in an active owned transaction.' );
		$affected = 0;
		if ( empty( $this->plan[ 'skip_' . $stage ] ) ) {
			if ( 'relations' === $stage ) {
				cd_assert( 42 === $args[1], 'Membership deletion uses only the exact collection predicate.' );
				foreach ( $this->relations as $key => $row ) {
					if ( (int) $row['collection_id'] === $args[1] ) {
						unset( $this->relations[ $key ] );
						++$affected;
					}
				}
			} elseif ( 'grants' === $stage ) {
				cd_assert( 'collection' === $args[1] && 42 === $args[2], 'Invitation deletion uses only the exact collection tuple.' );
				foreach ( $this->grants as $key => $row ) {
					if ( $row['entity_type'] === $args[1] && (int) $row['entity_id'] === $args[2] ) {
						unset( $this->grants[ $key ] );
						++$affected;
					}
				}
			} else {
				cd_assert( 'wp_collections' === $args[0] && 42 === $args[1], 'Target deletion uses only the captured exact primary identity.' );
				if ( isset( $this->collections[ $args[1] ] ) ) {
					unset( $this->collections[ $args[1] ] );
					$affected = 1;
				}
			}
		}
		$this->effect( 'after_' . $stage );
		return $this->result( $stage, $affected );
	}

	/**
	 * Return the passive probe's absent-savepoint native diagnostic.
	 *
	 * @return array
	 */
	public function get_row(): array {
		return array( 'Code' => 1305 );
	}

	/**
	 * Resolve only session scalars and finite read-only engine metadata.
	 *
	 * @param string $sql Native query.
	 * @return mixed
	 */
	public function get_var( string $sql ): mixed {
		$this->events[] = $sql;
		$phase          = $this->state['phase'];
		if ( 'SELECT CONNECTION_ID()' === $sql ) {
			$stage = 'connection_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, $this->state['connection'] );
		}
		if ( 'SELECT @free_library_collection_deletion_owner' === $sql ) {
			$stage = 'session_token_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, $this->state['token'] );
		}
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			$stage = 'autocommit_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, '1' );
		}
		$stage                = 'engine_' . $this->table_key( $this->prepared[ $sql ][1][0] );
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		return $this->result( $stage, 'InnoDB' );
	}

	/**
	 * Return only the required index, target, child and bounded absence lists.
	 *
	 * @param string $sql Native prepared query.
	 * @param string $output Native output selector.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed {
		cd_assert( ARRAY_A === $output, 'Every native list read requests associative output.' );
		$this->events[]          = $sql;
		list( $template, $args ) = $this->prepared[ $sql ];
		$table                   = $this->table_key( $args[0] );
		if ( str_starts_with( $template, 'SHOW INDEX ' ) ) {
			$stage                = 'index_' . $table . '_' . $args[1];
			$this->state['phase'] = $stage;
			$this->effect( $stage );
			return $this->result( $stage, cd_index( $table, $args[1] ) );
		}
		if ( str_starts_with( $template, 'SELECT * ' ) ) {
			cd_assert( 'collections' === $table && 42 === $args[1], 'The first transactional table read is the exact target collection primary row.' );
			$this->state['locked'] = true;
			$this->state['phase']  = 'target';
			$this->effect( 'target' );
			return $this->result( 'target', isset( $this->collections[42] ) ? array( $this->collections[42] ) : array() );
		}
		cd_assert( $this->state['locked'] && $this->state['active'], 'Child and absence reads follow the target lock.' );
		if ( str_contains( $template, 'WHERE parent_id = ' ) ) {
			$this->state['phase'] = 'child';
			$this->effect( 'child' );
			$rows = array_values( array_filter( $this->collections, static fn( array $row ): bool => (int) $row['parent_id'] === $args[1] ) );
			usort( $rows, static fn( array $left, array $right ): int => (int) $left['id'] <=> (int) $right['id'] );
			$rows = array_map(
				static fn( array $row ): array => array(
					'id'        => $row['id'],
					'parent_id' => $row['parent_id'],
				),
				array_slice( $rows, 0, 1 )
			);
			return $this->result( 'child', $rows );
		}
		$stage                = $table . '_post';
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		if ( 'collections' === $table ) {
			$rows = isset( $this->collections[ $args[1] ] ) ? array( array( 'id' => $this->collections[ $args[1] ]['id'] ) ) : array();
		} elseif ( 'relations' === $table ) {
			$rows = array_values( array_filter( $this->relations, static fn( array $row ): bool => (int) $row['collection_id'] === $args[1] ) );
		} else {
			$rows = array_values( array_filter( $this->grants, static fn( array $row ): bool => $row['entity_type'] === $args[1] && (int) $row['entity_id'] === $args[2] ) );
		}
		$result = $this->result( $stage, array_slice( $rows, 0, 1 ) );
		if ( 'grants_post' === $stage ) {
			$this->state['postimage_complete'] = true;
		}
		return $result;
	}

	/**
	 * Share one finite semantic fault protocol across native and policy boundaries.
	 *
	 * @param string $stage Named boundary.
	 * @return void
	 * @throws RuntimeException For injected native failures.
	 */
	public function effect( string $stage ): void {
		$this->calls[ $stage ] = ( $this->calls[ $stage ] ?? 0 ) + 1;
		if ( isset( $this->plan['at'][ $stage ] ) && $this->calls[ $stage ] !== $this->plan['at'][ $stage ] ) {
			return;
		}
		foreach ( array( 'replace', 'connection_only', 'lose_token' ) as $fault ) {
			if ( in_array( $stage, $this->plan[ $fault ] ?? array(), true ) ) {
				$this->replace_session( 'lose_token' !== $fault, 'connection_only' !== $fault );
			}
		}
		if ( in_array( $stage, $this->plan['swap_object'] ?? array(), true ) ) {
			$replacement                      = new self();
			$replacement->collections         = $this->collections;
			$replacement->relations           = $this->relations;
			$replacement->grants              = $this->grants;
			$replacement->items               = $this->items;
			$replacement->state['connection'] = 999;
			$replacement->state['active']     = true;
			$replacement->state['foreign']    = true;
			$GLOBALS['wpdb']                  = $replacement;
		}
		if ( in_array( $stage, $this->plan['actor'] ?? array(), true ) ) {
			$GLOBALS['cd_actor'] = 8;
		}
		if ( in_array( $stage, $this->plan['diagnostic'] ?? array(), true ) ) {
			$this->last_error = 'private native diagnostic';
		}
		if ( in_array( $stage, $this->plan['throw'] ?? array(), true ) ) {
			throw new RuntimeException( 'Private synthetic failure.' );
		}
	}

	/**
	 * Override native shapes independently from returned diagnostics.
	 *
	 * @param string $stage Boundary.
	 * @param mixed  $native Native value.
	 * @return mixed
	 */
	public function result( string $stage, mixed $native ): mixed {
		return array_key_exists( $stage, $this->plan['result'] ?? array() ) ? $this->plan['result'][ $stage ] : $native;
	}

	/**
	 * Capture exact observed raw table preimages.
	 *
	 * @return array
	 */
	public function data(): array {
		return array(
			'collections' => $this->collections,
			'relations'   => $this->relations,
			'grants'      => $this->grants,
			'items'       => $this->items,
		);
	}

	/**
	 * Resolve only fixed native table identifiers.
	 *
	 * @param string $table Native table.
	 * @return string
	 */
	private function table_key( string $table ): string {
		$keys = array(
			'wp_collections'              => 'collections',
			'wp_collection_relationships' => 'relations',
			'wp_shared_access'            => 'grants',
		);
		cd_assert( isset( $keys[ $table ] ), 'Native SQL addresses only the exact canonical table maps.' );
		return $keys[ $table ];
	}

	/**
	 * Restore only the fixture-owned transaction preimages.
	 *
	 * @return void
	 */
	private function restore_data(): void {
		$this->collections = $this->snapshot['collections'];
		$this->relations   = $this->snapshot['relations'];
		$this->grants      = $this->snapshot['grants'];
		$this->items       = $this->snapshot['items'];
	}

	/**
	 * Introduce independent active competitor work after losing either native fence.
	 *
	 * @param bool $change_connection Replace connection identity.
	 * @param bool $drop_token Drop the private marker.
	 * @return void
	 */
	private function replace_session( bool $change_connection, bool $drop_token ): void {
		if ( null !== $this->snapshot ) {
			$this->restore_data();
		}
		$this->snapshot = null;
		if ( $change_connection ) {
			++$this->state['connection'];
		}
		if ( $drop_token ) {
			$this->state['token'] = null;
		}
		$this->state['active']     = true;
		$this->state['foreign']    = true;
		$this->collections[42]     = cd_collection( array( 'unknown_column' => 'competitor retained' ) );
		$this->relations['42:100'] = array(
			'collection_id'  => '42',
			'item_id'        => '100',
			'unknown_column' => 'competitor retained',
		);
		$this->grants[1]           = cd_grant( 1, array( 'unknown_column' => 'competitor retained' ) );
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-collection-deletion-service.php';

/**
 * Stop at an unmet behavioral invariant.
 *
 * @param bool   $condition Invariant.
 * @param string $message Fixed explanation.
 * @return void
 * @throws RuntimeException For failed invariants.
 */
function cd_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Private CLI assertion, not HTML.
	}
}

/**
 * Supply only the exact required native BTREE metadata.
 *
 * @param string $table Canonical short key.
 * @param string $name Required native key.
 * @return array
 */
function cd_index( string $table, string $name ): array {
	$columns = 'parent_id' === $name ? array( 'parent_id' ) : ( 'entity' === $name ? array( 'entity_type', 'entity_id' ) : ( 'relations' === $table ? array( 'collection_id', 'item_id' ) : array( 'id' ) ) );
	$rows    = array();
	foreach ( $columns as $position => $column ) {
		$rows[] = array(
			'Key_name'     => $name,
			'Column_name'  => $column,
			'Non_unique'   => 'PRIMARY' === $name ? '0' : '1',
			'Seq_in_index' => (string) ( $position + 1 ),
			'Sub_part'     => null,
			'Index_type'   => 'BTREE',
		);
	}
	return $rows;
}

/**
 * Supply a raw target collection with independent ownership and nullable metadata.
 *
 * @param array $changes Raw fixture overrides.
 * @return array
 */
function cd_collection( array $changes = array() ): array {
	return array_replace(
		array(
			'id'             => '42',
			'author_id'      => '7',
			'bp_group_id'    => '0',
			'parent_id'      => '0',
			'title'          => 'Raw \\ collection',
			'visibility'     => null,
			'sharing_token'  => null,
			'unknown_column' => 'retained \\ raw',
		),
		$changes
	);
}

/**
 * Supply a raw grant scoped independently from its user identity.
 *
 * @param int   $id Native primary identity.
 * @param array $changes Raw fixture overrides.
 * @return array
 */
function cd_grant( int $id, array $changes = array() ): array {
	return array_replace(
		array(
			'id'             => (string) $id,
			'entity_type'    => 'collection',
			'entity_id'      => '42',
			'user_id'        => '11',
			'date_shared'    => '2020-01-01 00:00:00',
			'unknown_column' => 'raw retained',
		),
		$changes
	);
}

/**
 * Reset one independent session, principal and raw-table scenario.
 *
 * @return wpdb
 */
function cd_reset(): wpdb {
	global $wpdb, $cd_actor;
	$cd_actor          = 7;
	$wpdb              = new wpdb();
	$wpdb->collections = array(
		42 => cd_collection(),
		43 => cd_collection(
			array(
				'id'             => '43',
				'author_id'      => '8',
				'unknown_column' => 'control collection',
			)
		),
	);
	$wpdb->relations   = array(
		'42:100' => array(
			'collection_id'  => '42',
			'item_id'        => '100',
			'unknown_column' => 'direct membership',
		),
		'42:101' => array(
			'collection_id' => '42',
			'item_id'       => '101',
		),
		'43:100' => array(
			'collection_id'  => '43',
			'item_id'        => '100',
			'unknown_column' => 'control membership',
		),
	);
	$wpdb->grants      = array(
		1 => cd_grant( 1 ),
		2 => cd_grant( 2, array( 'entity_id' => '43' ) ),
		3 => cd_grant( 3, array( 'entity_type' => 'item' ) ),
	);
	$wpdb->items       = array(
		100 => array(
			'id'    => '100',
			'title' => 'Retained item',
		),
		101 => array(
			'id'    => '101',
			'title' => 'Another retained item',
		),
	);
	return $wpdb;
}

/**
 * Require only the exact acknowledged target identity.
 *
 * @param mixed $result Native result.
 * @return void
 */
function cd_success( mixed $result ): void {
	cd_assert( array( 'id' => 42 ) === $result, 'Success contains only the proved committed collection identity.' );
}

/**
 * Require only approved finite failures and exact available closure evidence.
 *
 * @param mixed       $result Native result.
 * @param string      $code Error code.
 * @param int         $status Status.
 * @param string|null $outcome Available closure evidence.
 * @return void
 */
function cd_error( mixed $result, string $code = 'db_error', int $status = 500, ?string $outcome = null ): void {
	$messages = array(
		'db_error'                       => 'The collection could not be deleted.',
		'forbidden'                      => 'You do not have permission to manage this collection.',
		'rest_collection_not_found'      => 'Collection not found.',
		'has_children'                   => 'Cannot delete a collection that has subcollections. Please delete or move them first.',
		'collection_storage_unavailable' => 'The collection storage is not ready.',
	);
	cd_assert( is_wp_error( $result ) && $code === $result->code && $messages[ $code ] === $result->message && ( $result->data['status'] ?? null ) === $status && ! array_diff( array_keys( $result->data ), array( 'status', 'transaction_outcome' ) ), 'Failure contains only approved neutral fields, without an identity or raw diagnostics.' );
	if ( null !== $outcome ) {
		cd_assert( ( $result->data['transaction_outcome'] ?? null ) === $outcome, 'Reported transaction outcome matches proved current ownership.' );
	}
}

/**
 * Inspect actual explicit transaction controls without source-format assertions.
 *
 * @param wpdb $owner Captured native handle.
 * @return array
 */
function cd_controls( wpdb $owner ): array {
	return array_values( array_filter( $owner->events, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}

$db     = cd_reset();
$before = $db->data();
cd_success( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
$expected = $before;
unset( $expected['collections'][42], $expected['relations']['42:100'], $expected['relations']['42:101'], $expected['grants'][1] );
cd_assert( $expected === $db->data() && array( 'relations', 'grants', 'collection' ) === $db->writes && ! $db->state['active'], 'Deletion removes only the exact target and scoped dependents, preserving control collections, memberships, item grants and all item bytes.' );
cd_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cd_controls( $db ), 'Success acknowledges exactly a checked owned commit.' );
$reads = array_values( array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT ' ) && str_contains( $sql, ' FROM `wp_' ) ) );
cd_assert( str_starts_with( $reads[0], 'SELECT * FROM `wp_collections` WHERE id = 42 LIMIT 2 FOR UPDATE' ) && str_contains( $reads[1], 'WHERE parent_id = 42 ORDER BY id ASC LIMIT 1 FOR UPDATE' ), 'The target primary lock is the first transactional table read and precedes the bounded direct-child lock.' );
$write_events = array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'DELETE FROM ' ) );
$first_write  = array_key_first( $write_events );
cd_assert( null !== $first_write && ! array_filter( array_slice( $db->events, 0, $first_write ), static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT ' ) && ( str_contains( $sql, ' FROM `wp_collection_relationships`' ) || str_contains( $sql, ' FROM `wp_shared_access`' ) ) ), 'Deletion does not census members or invitations before its exact scoped DML.' );
$db = cd_reset();
unset( $db->relations['42:100'], $db->relations['42:101'], $db->grants[1] );
cd_success( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
cd_assert( array( 'relations', 'grants', 'collection' ) === $db->writes && ! isset( $db->collections[42] ) && isset( $db->relations['43:100'], $db->grants[2], $db->grants[3] ), 'Zero existing memberships and invitations are legitimate native-zero deletions, while control tuples remain.' );
$db = cd_reset();
for ( $index = 1000; $index < 1512; ++$index ) {
	$db->relations[ '42:' . $index ] = array(
		'collection_id' => '42',
		'item_id'       => (string) $index,
	);
	$db->grants[ $index ]            = cd_grant( $index, array( 'user_id' => (string) $index ) );
}
cd_success( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
cd_assert( 1 === count( $db->relations ) && 2 === count( $db->grants ) && array( 'relations', 'grants', 'collection' ) === $db->writes, 'Dependent deletion has no inherited sharing-list cap or per-row census.' );
foreach ( array( 0, -1 ) as $id ) {
	$db = cd_reset();
	cd_error( Free_Library_Collection_Deletion_Service::delete( $id, 7 ) );
	cd_assert( array() === $db->events && array() === $db->writes, 'Nonpositive internal targets fail before storage.' );
}
foreach ( array( 0, -1, 8 ) as $actor ) {
	$db = cd_reset();
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, $actor ), 'forbidden', 403 );
	cd_assert( array() === cd_controls( $db ) && array() === $db->writes, 'Invalid or mismatched principals cannot acquire transaction ownership.' );
}
$db = cd_reset();
unset( $db->collections[42] );
$before = $db->data();
cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'rest_collection_not_found', 404, 'rolled_back' );
cd_assert( $before === $db->data() && array() === $db->writes, 'Healthy target absence is a checked missing result, not a storage failure or speculative write.' );
foreach ( array( false, null, 1, '1', array(), new stdClass() ) as $policy ) {
	$db                           = cd_reset();
	$db->plan['result']['policy'] = $policy;
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'forbidden', 403, 'rolled_back' );
	cd_assert( array() === $db->writes, 'Only exact true from current existing management policy authorizes deletion.' );
}
$db                  = cd_reset();
$db->collections[44] = cd_collection(
	array(
		'id'             => '44',
		'parent_id'      => '42',
		'unknown_column' => 'retained child',
	)
);
$before              = $db->data();
cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'has_children', 400, 'rolled_back' );
cd_assert( $before === $db->data() && array() === $db->writes, 'An actual direct child is retained with all siblings, dependents and target bytes unchanged.' );
foreach ( array(
	array( 'id' => '00' ),
	array( 'id' => (string) PHP_INT_MAX . '0' ),
	array( 'author_id' => -1 ),
	array( 'author_id' => false ),
	array( 'bp_group_id' => '01' ),
	array( 'unknown_column' => new stdClass() ),
) as $changes ) {
	$db                  = cd_reset();
	$db->collections[42] = cd_collection( $changes );
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
}
foreach ( array( 'author_id', 'bp_group_id' ) as $field ) {
	$db = cd_reset();
	unset( $db->collections[42][ $field ] );
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
}
foreach ( array( 'target', 'child', 'collections_post', 'relations_post', 'grants_post' ) as $stage ) {
	foreach ( array(
		null,
		false,
		new stdClass(),
		array( 'not-list' => array() ),
		array( array() ),
		array(
			array(
				'id'        => '44',
				'parent_id' => '42',
			),
			array(
				'id'        => '45',
				'parent_id' => '42',
			),
		),
	) as $shape ) {
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $shape;
		$before                       = $db->data();
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
		cd_assert( $before === $db->data(), 'Null, failed, malformed, non-list or oversized reads never prove absence or retain a partial deletion.' );
	}
}
foreach ( array(
	array(
		'id'        => '0',
		'parent_id' => '42',
	),
	array(
		'id'        => '044',
		'parent_id' => '42',
	),
	array(
		'id'        => (string) PHP_INT_MAX . '0',
		'parent_id' => '42',
	),
	array(
		'id'        => '44',
		'parent_id' => '43',
	),
	array(
		'id'         => '44',
		'parent_id'  => '42',
		'unexpected' => new stdClass(),
	),
) as $row ) {
	$db                          = cd_reset();
	$db->plan['result']['child'] = array( $row );
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
	cd_assert( array() === $db->writes, 'Only a valid canonical direct-child identity can produce the healthy child refusal.' );
}
foreach ( array( 'relations', 'grants', 'collection' ) as $stage ) {
	foreach ( array( false, null, true, '0', '1', -1, 1.0, array() ) as $affected ) {
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $affected;
		$before                       = $db->data();
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
		cd_assert( $before === $db->data(), 'Failed or malformed native DML acknowledgements roll back the whole owned deletion.' );
	}
	$db                           = cd_reset();
	$db->plan[ 'skip_' . $stage ] = true;
	if ( 'collection' === $stage ) {
		$db->plan['result']['collection'] = 1;
	}
	$before = $db->data();
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
	cd_assert( $before === $db->data(), 'A lying or no-effect DML operation cannot pass exact absence proofs.' );
}
foreach ( array( 0, 2 ) as $affected ) {
	$db                               = cd_reset();
	$db->plan['result']['collection'] = $affected;
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'rolled_back' );
}
foreach ( array( 'collections', 'relations', 'grants' ) as $table ) {
	foreach ( array( null, '', 'MyISAM' ) as $engine ) {
		$db                                       = cd_reset();
		$db->plan['result'][ 'engine_' . $table ] = $engine;
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'collection_storage_unavailable', 503 );
		cd_assert( array() === cd_controls( $db ), 'Clean absent or nontransactional storage is refused read-only.' );
	}
	foreach ( array( false, 0, array(), new stdClass() ) as $engine ) {
		$db                                       = cd_reset();
		$db->plan['result'][ 'engine_' . $table ] = $engine;
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
		cd_assert( array() === cd_controls( $db ), 'Malformed engine metadata is a generic failure before transaction control.' );
	}
}
foreach ( array( array( 'collections', 'PRIMARY' ), array( 'collections', 'parent_id' ), array( 'relations', 'PRIMARY' ), array( 'grants', 'PRIMARY' ), array( 'grants', 'entity' ) ) as list( $table, $name ) ) {
	$stage = 'index_' . $table . '_' . $name;
	$valid = cd_index( $table, $name );
	foreach ( array( array(), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Column_name' => 'wrong' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Non_unique' => 'PRIMARY' === $name ? '1' : '0' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Seq_in_index' => '9' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Sub_part' => '1' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Index_type' => 'HASH' ) ) ) ) ) as $index ) {
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $index;
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'collection_storage_unavailable', 503 );
		cd_assert( array() === cd_controls( $db ), 'Structurally valid incompatible indexes fail read-only without depending on entity_user readiness.' );
	}
	foreach ( array( false, null, new stdClass(), array( 'not-list' => $valid[0] ), array( array( 'Column_name' => 'id' ) ), array( array_replace( $valid[0], array( 'Seq_in_index' => '01' ) ) ), array( array_replace( $valid[0], array( 'Index_type' => null ) ) ), array( array_replace( $valid[0], array( 'unexpected' => new stdClass() ) ) ) ) as $index ) {
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $index;
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
		cd_assert( array() === cd_controls( $db ), 'Malformed native index metadata remains a generic read-only failure.' );
	}
}

foreach ( array( 'active', 'unknown', 'autocommit', 'connection' ) as $case ) {
	$db = cd_reset();
	if ( 'active' === $case ) {
		$db->state['active']  = true;
		$db->state['foreign'] = true;
	} elseif ( 'unknown' === $case ) {
		$db->plan['unknown'] = array( 'initial' );
	} else {
		$db->plan['result'][ 'autocommit' === $case ? 'autocommit_initial' : 'connection_index_grants_entity' ] = 0;
	}
	$before = $db->data();
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
	cd_assert( $before === $db->data() && array() === cd_controls( $db ) && 0 === $db->state['foreign_controls'], 'Borrowed, unknown and unverified native sessions retain exact raw data without transaction controls.' );
}
foreach ( array( 'setup', 'connection_setup', 'session_token_setup', 'autocommit_setup' ) as $stage ) {
	$db                           = cd_reset();
	$db->plan['result'][ $stage ] = false;
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
	cd_assert( array() === cd_controls( $db ), 'Failed session-marker setup never acquires or guesses transaction ownership.' );
}
foreach ( array( 'map_collections', 'map_collection_relationships', 'map_shared_access', 'prepare', 'engine_collections', 'engine_relations', 'engine_grants', 'index_collections_PRIMARY', 'index_collections_parent_id', 'index_relations_PRIMARY', 'index_grants_PRIMARY', 'index_grants_entity', 'setup', 'start', 'target', 'policy', 'child', 'relations', 'after_relations', 'grants', 'after_grants', 'collection', 'after_collection', 'collections_post', 'relations_post', 'grants_post', 'commit', 'rollback', 'restore_relations' ) as $stage ) {
	foreach ( array( 'diagnostic', 'throw' ) as $fault ) {
		$db                 = cd_reset();
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['relations'] = false;
		}
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
		cd_assert( 0 === $db->state['foreign_controls'], 'Native or callback exceptions and diagnostics never justify ending foreign work.' );
	}
}
foreach ( array( 'map_collections', 'map_collection_relationships', 'map_shared_access', 'prepare', 'restore_relations' ) as $stage ) {
	foreach ( array( null, false, 1, array() ) as $shape ) {
		if ( 'restore_relations' === $stage && false === $shape ) {
			continue;
		}
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $shape;
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
	}
}
foreach ( array( 'start', 'target', 'policy', 'child', 'relations', 'grants', 'collection', 'collections_post', 'relations_post', 'grants_post', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( 'replace', 'swap_object' ) as $fault ) {
		$db                 = cd_reset();
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['relations'] = false;
		}
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'unverified' );
		cd_assert( 0 === $db->state['foreign_controls'] && 0 === $GLOBALS['wpdb']->state['foreign_controls'], 'Lost object or native session continuity never returns identity or closes foreign work.' );
	}
}
foreach ( array( 'relations', 'grants', 'collection' ) as $stage ) {
	foreach ( array( 'replace', 'connection_only', 'lose_token' ) as $fault ) {
		$db                 = cd_reset();
		$db->plan[ $fault ] = array( $stage );
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'unverified' );
		cd_assert( 'competitor retained' === $db->collections[42]['unknown_column'] && 'competitor retained' === $db->relations['42:100']['unknown_column'] && 'competitor retained' === $db->grants[1]['unknown_column'] && 0 === $db->state['foreign_controls'], 'Each actual DELETE independently enforces both native predicates and preserves competitor scopes when connection, marker or both change.' );
	}
}
foreach ( array( 'start', 'relations', 'grants', 'collection', 'grants_post', 'commit', 'rollback' ) as $stage ) {
	$db                  = cd_reset();
	$db->plan['unknown'] = array( $stage );
	if ( 'rollback' === $stage ) {
		$db->plan['result']['relations'] = false;
	}
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'unverified' );
}
foreach ( array( 'policy', 'child', 'after_relations', 'after_grants', 'after_collection', 'collections_post', 'relations_post', 'grants_post' ) as $stage ) {
	$db                = cd_reset();
	$db->plan['actor'] = array( $stage );
	$before            = $db->data();
	cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'forbidden', 403, 'rolled_back' );
	cd_assert( $before === $db->data(), 'Principal drift before completion returns no identity and proves exact owned rollback.' );
}
$db                               = cd_reset();
$db->plan['deny_after_postimage'] = true;
$before                           = $db->data();
cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'forbidden', 403, 'rolled_back' );
cd_assert( ! empty( $db->state['postimage_complete'] ) && ! empty( $db->state['postimage_policy_denied'] ) && array( 'relations', 'grants', 'collection' ) === $db->writes && $before === $db->data() && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === cd_controls( $db ), 'Policy denied only after all successful absence reads rolls back the executed deletion, preserving every exact preimage without an identity receipt.' );
$db                = cd_reset();
$db->plan['actor'] = array( 'commit' );
cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'unverified' );
cd_assert( ! isset( $db->collections[42] ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cd_controls( $db ), 'A changed principal after commit receives no identity or speculative rollback.' );
foreach ( array( 'start', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( false, null, true, '0', 2, array() ) as $ack ) {
		$db                           = cd_reset();
		$db->plan['result'][ $stage ] = $ack;
		if ( 'rollback' === $stage ) {
			$db->plan['result']['relations'] = false;
		}
		cd_error( Free_Library_Collection_Deletion_Service::delete( 42, 7 ), 'db_error', 500, 'start' === $stage ? 'rolled_back' : 'unverified' );
		if ( 'commit' === $stage ) {
			cd_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cd_controls( $db ), 'A lost commit acknowledgement cannot be relabeled as a later rollback.' );
		}
	}
}
$db                      = cd_reset();
$db->state['suppressed'] = true;
$db->last_error          = 'stale private diagnostic';
cd_success( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );
cd_assert( true === $db->state['suppressed'] && '' === $db->last_error, 'Checked calls discard stale diagnostics and preserve caller diagnostic suppression.' );

$db                                 = cd_reset();
$db->collections[42]['id']          = 42;
$db->collections[42]['author_id']   = 7;
$db->collections[42]['bp_group_id'] = 0;
cd_success( Free_Library_Collection_Deletion_Service::delete( 42, 7 ) );

echo "Collection deletion behavioral regression passed.\n";
