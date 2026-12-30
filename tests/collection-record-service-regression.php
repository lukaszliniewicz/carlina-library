<?php
/**
 * Native-like behavioral proof for the finite collection record owner.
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
function get_option( $name, $fallback = false ) { return $fallback; }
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
	return $GLOBALS['cc_actor'];
}

/**
 * Observe only the established capability check.
 *
 * @param string $capability Capability.
 * @return bool
 */
function current_user_can( string $capability ): bool {
	global $wpdb;
	cc_assert( 'manage_options' === $capability, 'Only the established group-admin capability is consulted.' );
	$wpdb->effect( 'admin_policy' );
	return $wpdb->policies['admin'];
}

/**
 * Model the actual existing current-principal group helper.
 *
 * @param int $group Group.
 * @return bool
 */
function free_library_user_can_manage_group( int $group ): bool {
	global $wpdb;
	$wpdb->effect( 'group_policy' );
	return $wpdb->policies['groups'][ $group ] ?? false;
}

/**
 * Model the existing current editor helper.
 *
 * @return bool
 */
function free_library_is_editor_or_admin(): bool {
	global $wpdb;
	$wpdb->effect( 'editor_policy' );
	return $wpdb->policies['editor'];
}

/**
 * Require a fresh locked raw parent before checking the existing policy.
 *
 * @param object $parent_row Raw parent.
 * @return bool
 */
function free_library_user_can_manage_collection( object $parent_row ): bool {
	global $wpdb;
	if ( ! empty( $wpdb->state['updating'] ) && 42 === (int) $parent_row->id ) {
		cc_assert( $wpdb->state['active'] && isset( $wpdb->state['locks'][42] ) && (array) $parent_row === $wpdb->snapshot[42], 'Target policy always receives the original locked full preimage, including after group detachment.' );
		$wpdb->effect( 'target_policy' );
		$group_bound = (int) $parent_row->bp_group_id > 0;
		$allowed     = $wpdb->policies['collection'] ?? (
			$wpdb->policies['editor']
			|| ( $group_bound
				? ( $wpdb->policies['groups'][ (int) $parent_row->bp_group_id ] ?? false )
				: 7 === (int) $parent_row->author_id )
		);
		return ( $wpdb->plan['deny_target_call'] ?? null ) !== $wpdb->calls['target_policy'] && ( $wpdb->policies['target'] ?? true ) && $allowed;
	}
	cc_assert( $wpdb->state['active'] && $wpdb->state['parent_locked'] && 5 === (int) $parent_row->id, 'Parent authority receives its exact locked primary row.' );
	$wpdb->effect( 'parent_policy' );
	return ( $wpdb->plan['deny_parent_call'] ?? null ) !== $wpdb->calls['parent_policy'] && $wpdb->policies['parent'];
}

/**
 * Preserve the normal native slug base boundary.
 *
 * @param string $title Title.
 * @return mixed
 */
function sanitize_title( string $title ): mixed {
	global $wpdb;
	$wpdb->effect( 'slug_base' );
	$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ), '-' );
	return $wpdb->result( 'slug_base', $slug );
}

/**
 * Return a checked native-style clock result.
 *
 * @param string $format Format.
 * @return mixed
 */
function current_time( string $format ): mixed {
	global $wpdb;
	cc_assert( 'mysql' === $format, 'The owner requests the native MySQL clock format.' );
	$wpdb->state['phase'] = 'clock';
	$wpdb->effect( 'clock' );
	return $wpdb->result( 'clock', '2026-10-16 12:00:00' );
}

/** Fixed map only, with no runtime or schema side effects. */
class Free_Library_Database {
	/**
	 * Resolve the finite fixture map.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Read the canonical table name.
	 *
	 * @param string $name Map key.
	 * @return mixed
	 */
	public function get_table_name( string $name ): mixed {
		global $wpdb;
		cc_assert( 'collections' === $name, 'Creation consumes only the canonical collection table.' );
		return $wpdb->result( 'table', 'wp_collections' );
	}
}

/** Narrow table-selection seam; the actual passive adapter is tested separately. */
class Free_Library_Group_Adapter {
	/**
	 * Resolve only the canonical synthetic host table without reading group rows.
	 *
	 * @return mixed
	 */
	public static function collection_enrollment_table(): mixed {
		global $wpdb;
		$wpdb->state['phase'] = 'group_adapter';
		$wpdb->effect( 'group_adapter' );
		$table = $wpdb->result( 'group_adapter', 'custom_bp_groups_42' );
		if ( ( $wpdb->state['inserts'] ?? 0 ) > 0 || ( $wpdb->state['updates'] ?? 0 ) > 0 ) {
			$wpdb->effect( 'group_adapter_final' );
			return $wpdb->result( 'group_adapter_final', $table );
		}
		return $table;
	}
}

/** One finite native-style storage/fault model with session replacement support. */
class wpdb {
	/** Current diagnostics, independent of returned shape.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/** Native insert identifier.
	 *
	 * @var mixed
	 */
	public mixed $insert_id = 0;
	/** Native rows, including the unrelated parent and collision fixtures.
	 *
	 * @var array
	 */
	public array $rows = array();
	/** Exact synthetic provider group rows; unknown IDs are always absent.
	 *
	 * @var array
	 */
	public array $groups = array(
		12 => array( 'id' => '12' ),
		13 => array( 'id' => '13' ),
	);
	/** Rollback preimage.
	 *
	 * @var array|null
	 */
	public ?array $snapshot = null;
	/** Finite native connection/session state.
	 *
	 * @var array
	 */
	public array $state = array(
		'connection'       => 101,
		'token'            => null,
		'active'           => false,
		'foreign'          => false,
		'parent_locked'    => false,
		'suppressed'       => false,
		'phase'            => 'initial',
		'inserts'          => 0,
		'foreign_controls' => 0,
	);
	/** Native read/capability responses.
	 *
	 * @var array
	 */
	public array $policies = array(
		'admin'  => false,
		'editor' => false,
		'groups' => array(),
		'parent' => true,
	);
	/** Named finite faults and return-shape overrides.
	 *
	 * @var array
	 */
	public array $plan = array();
	/** Semantic call counters.
	 *
	 * @var array
	 */
	public array $calls = array();
	/** SQL events retained only in memory, never printed.
	 *
	 * @var array
	 */
	public array $events = array();
	/** Bound templates and arguments.
	 *
	 * @var array
	 */
	public array $prepared = array();

	/**
	 * Preserve diagnostic suppression.
	 *
	 * @param bool $value New suppression.
	 * @return bool
	 */
	public function suppress_errors( bool $value ): bool {
		$old                       = $this->state['suppressed'];
		$this->state['suppressed'] = $value;
		return $old;
	}

	/**
	 * Bind only the known placeholders without executing a query.
	 *
	 * @param string $template Template.
	 * @param mixed  ...$args Values.
	 * @return string|false
	 */
	public function prepare( string $template, mixed ...$args ): string|false {
		if ( ! empty( $this->plan['prepare_false'] ) ) {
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
	 * Execute only finite controls, token setup and guarded INSERT SELECT.
	 *
	 * @param string $sql Statement.
	 * @return mixed
	 */
	public function query( string $sql ): mixed {
		$this->events[]   = $sql;
		$this->last_error = '';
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
		if ( str_starts_with( $sql, 'SET @free_library_collection_record_owner = ' ) ) {
			$this->state['phase'] = 'setup';
			$this->state['token'] = $this->prepared[ $sql ][1][0];
			$this->effect( 'setup' );
			return $this->result( 'setup', 0 );
		}
		if ( in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$stage                = 'START TRANSACTION' === $sql ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : 'rollback' );
			$this->state['phase'] = $stage;
			if ( 'start' === $stage ) {
				$this->snapshot        = $this->rows;
				$this->state['active'] = true;
			} else {
				$this->state[ 'group_locked_at_' . $stage ] = $this->state['group_locked'] ?? false;
				$this->state['group_locked']                = false;
				if ( $this->state['foreign'] ) {
					++$this->state['foreign_controls'];
				}
				if ( 'rollback' === $stage && null !== $this->snapshot ) {
					$this->rows = $this->snapshot;
				}
				$this->snapshot               = null;
				$this->state['active']        = false;
				$this->state['parent_locked'] = false;
			}
			$this->effect( $stage );
			return $this->result( $stage, 0 );
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_starts_with( $template, 'UPDATE ' ) ) {
			$this->state['phase']   = 'update';
			$this->state['updates'] = ( $this->state['updates'] ?? 0 ) + 1;
			$this->effect( 'update' );
			cc_assert( 'wp_collections' === $args[0], 'UPDATE addresses only the canonical collection table.' );
			if ( ! str_contains( $template, 'CONNECTION_ID() = %d' ) || ! str_contains( $template, '@free_library_collection_record_owner = %s' ) || $args[ count( $args ) - 2 ] !== $this->state['connection'] || $args[ array_key_last( $args ) ] !== $this->state['token'] ) {
				return 0;
			}
			$id     = $args[ count( $args ) - 3 ];
			$before = $this->rows[ $id ] ?? null;
			if ( empty( $this->plan['skip_update'] ) && null !== $before ) {
				preg_match( '/ SET (.+) WHERE id = /', $template, $matches );
				$index = 1;
				foreach ( explode( ', ', $matches[1] ) as $assignment ) {
					cc_assert( 1 === preg_match( '/^(title|description|term_id|parent_id|bp_group_id|display_mode|visibility|sharing_token|date_modified) = (%[ds]|NULL)$/', $assignment, $parts ), 'Every assignment belongs to the finite mutable record fields.' );
					$value                          = 'NULL' === $parts[2] ? null : $args[ $index++ ];
					$this->rows[ $id ][ $parts[1] ] = '%d' === $parts[2] ? (string) $value : $value;
				}
			}
			if ( ! empty( $this->plan['remove_updated_row'] ) ) {
				unset( $this->rows[ $id ] );
			}
			if ( ! empty( $this->plan['drift_updated_row'] ) ) {
				$this->rows[ $id ]['unknown_column'] = 'unexpected';
			}
			return $this->result( 'update', ( $this->rows[ $id ] ?? null ) === $before ? 0 : 1 );
		}
		$this->state['phase'] = 'insert';
		++$this->state['inserts'];
		$this->effect( 'insert' );
		$guard_connection = ! str_contains( $template, 'CONNECTION_ID() = %d' ) || $args[ count( $args ) - 2 ] === $this->state['connection'];
		$guard_token      = ! str_contains( $template, '@free_library_collection_record_owner = %s' ) || $args[ array_key_last( $args ) ] === $this->state['token'];
		if ( ! $guard_connection || ! $guard_token ) {
			return 0;
		}
		cc_assert( 'wp_collections' === $args[0], 'INSERT addresses only the fixed canonical collection table.' );
		$values = array_slice( $args, 1, -2 );
		if ( 11 === count( $values ) ) {
			array_splice( $values, 9, 0, array( null ) );
		}
		$fields = array( 'title', 'slug', 'description', 'author_id', 'term_id', 'parent_id', 'bp_group_id', 'display_mode', 'visibility', 'sharing_token', 'date_created', 'date_modified' );
		cc_assert( 12 === count( $values ), 'Exactly the known canonical fields are inserted.' );
		$row = array_combine( $fields, $values );
		foreach ( array( 'author_id', 'term_id', 'parent_id', 'bp_group_id' ) as $field ) {
			$row[ $field ] = (string) $row[ $field ];
		}
		$row['id']       = '42';
		$this->rows[42]  = $row;
		$this->insert_id = $this->result( 'insert_id', 42 );
		return $this->result( 'insert', 1 );
	}

	/**
	 * Return the probe's native absent-savepoint diagnostic.
	 *
	 * @return array
	 */
	public function get_row(): array {
		return array( 'Code' => 1305 );
	}

	/**
	 * Resolve current session scalars and read-only engine readiness.
	 *
	 * @param string $sql Query.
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
		if ( 'SELECT @free_library_collection_record_owner' === $sql ) {
			$stage = 'token_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, $this->state['token'] );
		}
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			$stage = 'autocommit_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, '1' );
		}
		$stage                = 'wp_collections' === $this->prepared[ $sql ][1][0] ? 'engine' : 'group_engine';
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		return $this->result( $stage, in_array( $this->prepared[ $sql ][1][0], array( 'wp_collections', 'custom_bp_groups_42' ), true ) ? 'InnoDB' : null );
	}

	/**
	 * Return exact native index, parent, slug or inserted-row reads.
	 *
	 * @param string $sql Prepared query.
	 * @param string $output Native output selector.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed {
		cc_assert( ARRAY_A === $output, 'Reads require native associative row lists.' );
		$this->events[]          = $sql;
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_starts_with( $template, 'SHOW INDEX' ) ) {
			$stage                = 'wp_collections' === $args[0] ? 'index' : 'group_index';
			$this->state['phase'] = $stage;
			$this->effect( $stage );
			return $this->result(
				$stage,
				array(
					array(
						'Key_name'     => 'PRIMARY',
						'Non_unique'   => '0',
						'Seq_in_index' => '1',
						'Column_name'  => 'id',
						'Sub_part'     => null,
						'Index_type'   => 'BTREE',
					),
				)
			);
		}
		if ( str_contains( $template, 'FORCE INDEX (PRIMARY)' ) ) {
			cc_assert( 'custom_bp_groups_42' === $args[0], 'Group enrollment locks only the exact selected synthetic provider table.' );
			$stage                = 'group_lock';
			$this->state['phase'] = $stage;
			$this->effect( $stage );
			$rows = isset( $this->groups[ $args[1] ] ) ? array( $this->groups[ $args[1] ] ) : array();
			if ( array() !== $rows ) {
				$this->state['group_locked'] = true;
			}
			if ( ( $this->state['inserts'] ?? 0 ) > 0 || ( $this->state['updates'] ?? 0 ) > 0 ) {
				$this->state['phase'] = 'group_lock_final';
				$this->effect( 'group_lock_final' );
				return $this->result( 'group_lock_final', $rows );
			}
			return $this->result( $stage, $rows );
		}
		if ( str_contains( $template, 'WHERE slug = ' ) ) {
			$stage                = 'slug';
			$this->state['phase'] = $stage;
			$this->effect( $stage );
			$rows = array();
			foreach ( $this->rows as $id => $row ) {
				if ( $row['slug'] === $args[1] ) {
					$rows[] = array( 'id' => (string) $id );
				}
			}
			return $this->result( $stage, ! empty( $this->plan['all_slugs_collide'] ) ? array( array( 'id' => '5' ) ) : $rows );
		}
		$id    = $args[1];
		$stage = 5 === $id ? 'parent' : 'readback';
		if ( ! empty( $this->state['updating'] ) ) {
			$stage                       = 42 === $id ? ( isset( $this->calls['target'] ) ? 'update_readback' : 'target' ) : ( 5 === $id ? 'parent' : 'ancestor' );
			$this->state['locks'][ $id ] = true;
		}
		if ( 'parent' === $stage && isset( $this->rows[ $id ] ) ) {
			$this->state['parent_locked'] = true;
		}
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		$rows = isset( $this->rows[ $id ] ) ? array( $this->rows[ $id ] ) : array();
		if ( 'readback' === $stage && ! empty( $this->plan['postimage_drift'] ) && isset( $rows[0] ) ) {
			$rows[0]['bp_group_id'] = '999';
		}
		return $this->result( $stage, $rows );
	}

	/**
	 * Apply a single shared fault protocol at a semantic boundary.
	 *
	 * @param string $stage Boundary.
	 * @return void
	 * @throws RuntimeException For injected failures.
	 */
	public function effect( string $stage ): void {
		$this->calls[ $stage ] = ( $this->calls[ $stage ] ?? 0 ) + 1;
		if ( in_array( $stage, $this->plan['lose_token'] ?? array(), true ) ) {
			$this->state['token']   = null;
			$this->state['foreign'] = true;
		}
		if ( in_array( $stage, $this->plan['replace'] ?? array(), true ) ) {
			$this->replace_session();
		}
		if ( in_array( $stage, $this->plan['swap_object'] ?? array(), true ) ) {
			$replacement                      = new self();
			$replacement->rows                = $this->rows;
			$replacement->state['connection'] = 999;
			$replacement->state['active']     = true;
			$replacement->state['foreign']    = true;
			$GLOBALS['wpdb']                  = $replacement;
		}
		if ( in_array( $stage, $this->plan['principal_drift'] ?? array(), true ) ) {
			$GLOBALS['cc_actor'] = 8;
		}
		if ( 'clock' === $stage && ! empty( $this->plan['drop_group'] ) ) {
			$this->policies['groups'] = array();
		}
		if ( in_array( $stage, $this->plan['diagnostic'] ?? array(), true ) ) {
			$this->last_error = 'private database diagnostic';
		}
		if ( in_array( $stage, $this->plan['throw'] ?? array(), true ) ) {
			throw new RuntimeException( 'Private storage diagnostic.' );
		}
	}

	/**
	 * Resolve a fault's native return shape separately from its diagnostic.
	 *
	 * @param string $stage Boundary.
	 * @param mixed  $native Native-like value.
	 * @return mixed
	 */
	public function result( string $stage, mixed $native ): mixed {
		return array_key_exists( $stage, $this->plan['result'] ?? array() ) ? $this->plan['result'][ $stage ] : $native;
	}

	/**
	 * Model a new session containing independent active foreign work.
	 *
	 * @return void
	 */
	private function replace_session(): void {
		if ( null !== $this->snapshot ) {
			$this->rows = $this->snapshot;
		}
		$this->snapshot = null;
		++$this->state['connection'];
		$this->state['token']         = null;
		$this->state['active']        = true;
		$this->state['foreign']       = true;
		$this->state['parent_locked'] = false;
		$this->rows[900]              = array(
			'id'          => '900',
			'title'       => 'foreign retained',
			'slug'        => 'foreign-retained',
			'author_id'   => '8',
			'bp_group_id' => '0',
		);
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-collection-record-service.php';

/**
 * Stop at an unmet behavioral invariant.
 *
 * @param bool   $condition Invariant.
 * @param string $message Fixed explanation.
 * @return void
 * @throws RuntimeException For an unmet invariant.
 */
function cc_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI assertion, not HTML.
	}
}

/**
 * Create a fresh independent scenario.
 *
 * @return wpdb
 */
function cc_reset(): wpdb {
	global $wpdb, $cc_actor, $cc_updating;
	$cc_updating   = false;
	$cc_actor      = 7;
	$wpdb          = new wpdb();
	$wpdb->rows[5] = array(
		'id'          => '5',
		'title'       => 'Parent',
		'slug'        => 'parent',
		'author_id'   => '7',
		'bp_group_id' => '99',
		'visibility'  => 'private',
	);
	return $wpdb;
}

/**
 * Supply the controller-normalized record, with optional explicit changes.
 *
 * @param array $changes Changes.
 * @return array
 */
function cc_input( array $changes = array() ): array {
	return array_replace(
		array(
			'title'         => 'New Collection',
			'description'   => 'canonical description',
			'term_id'       => 3,
			'parent_id'     => 0,
			'bp_group_id'   => 0,
			'display_mode'  => 'items',
			'visibility'    => 'private',
			'sharing_token' => null,
		),
		$changes
	);
}

/**
 * Require the exact identity-only acknowledged receipt.
 *
 * @param mixed $result Result.
 * @return void
 */
function cc_success( mixed $result ): void {
	cc_assert( array( 'id' => 42 ) === $result && is_int( $result['id'] ), 'Only the acknowledged positive native identity is returned.' );
}

/**
 * Require only the approved finite error fields and messages.
 *
 * @param mixed       $result Result.
 * @param string      $code Code.
 * @param int         $status Status.
 * @param string|null $outcome Expected completion evidence.
 * @param string|null $message Optional group/public variant.
 * @return void
 */
function cc_error( mixed $result, string $code = 'db_error', int $status = 500, ?string $outcome = null, ?string $message = null ): void {
	global $cc_updating;
	$messages = array(
		'forbidden'                        => 'You do not have permission to manage this collection.',
		'rest_collection_not_found'        => 'Collection not found.',
		'collection_parent_cycle'          => 'The selected parent would create a circular collection hierarchy.',
		'collection_parent_depth'          => 'The selected collection hierarchy is too deep.',
		'db_error'                         => $cc_updating ? 'The collection could not be updated.' : 'The collection could not be created.',
		'collection_storage_unavailable'   => 'The collection storage is not ready.',
		'rest_forbidden'                   => 'You do not have permission to create this collection.',
		'rest_parent_collection_forbidden' => 'You do not have permission to use the selected parent collection.',
	);
	cc_assert( is_wp_error( $result ) && $code === $result->code && ( $result->data['status'] ?? null ) === $status && ( $message ?? $messages[ $code ] ) === $result->message && ! array_diff( array_keys( $result->data ), array( 'status', 'transaction_outcome' ) ), 'Failure exposes only approved neutral fields, never a guessed identity.' );
	if ( null !== $outcome ) {
		cc_assert( ( $result->data['transaction_outcome'] ?? null ) === $outcome, 'Transaction outcome matches the available ownership evidence.' );
	}
}

/**
 * Inspect actual control execution without matching source formatting.
 *
 * @param wpdb $owner Fixture connection.
 * @return array
 */
function cc_controls( wpdb $owner ): array {
	return array_values( array_filter( $owner->events, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}

$db     = cc_reset();
$before = $db->rows;
cc_success( Free_Library_Collection_Record_Service::create( cc_input(), 7 ) );
cc_assert( ! $db->state['active'] && 1 === $db->state['inserts'] && null === $db->rows[42]['sharing_token'] && '7' === $db->rows[42]['author_id'] && $before[5] === $db->rows[5], 'Ordinary private creation preserves native fields and unrelated rows.' );
$db                     = cc_reset();
$db->policies['editor'] = true;
cc_success(
	Free_Library_Collection_Record_Service::create(
		cc_input(
			array(
				'visibility'    => 'public',
				'sharing_token' => 'normalized synthetic token',
			)
		),
		7
	)
);
$db                         = cc_reset();
$db->policies['groups'][12] = true;
cc_success(
	Free_Library_Collection_Record_Service::create(
		cc_input(
			array(
				'visibility'  => 'public',
				'bp_group_id' => 12,
				'parent_id'   => 5,
			)
		),
		7
	)
);
cc_assert( '12' === $db->rows[42]['bp_group_id'] && '99' === $db->rows[5]['bp_group_id'] && '3' === $db->rows[42]['term_id'] && '5' === $db->rows[42]['parent_id'], 'Submitted group and term survive a parent belonging to a different group.' );
$db                    = cc_reset();
$db->policies['admin'] = true;
cc_success( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ) );
foreach ( array(
	'author_id'     => 7,
	'slug'          => 'injected',
	'id'            => 1,
	'date_created'  => 'injected',
	'title'         => '',
	'description'   => null,
	'term_id'       => '3',
	'parent_id'     => -1,
	'bp_group_id'   => false,
	'display_mode'  => 'invalid',
	'visibility'    => 'invalid',
	'sharing_token' => new stdClass(),
) as $field => $value ) {
	$db = cc_reset();
	cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( $field => $value ) ), 7 ) );
	cc_assert( array() === $db->events && 0 === $db->state['inserts'], 'Malformed internal input cannot reach storage.' );
}
$db    = cc_reset();
$input = cc_input();
unset( $input['term_id'] );
cc_error( Free_Library_Collection_Record_Service::create( $input, 7 ) );
foreach ( array( 0, -1, 8 ) as $actor ) {
	$db = cc_reset();
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), $actor ), 'rest_forbidden', 403 );
	cc_assert( array() === cc_controls( $db ), 'Invalid or mismatched current principals never own a transaction.' );
}
$db = cc_reset();
cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ), 'forbidden', 403, null, 'You do not have permission to attach collections to this group.' );
$db = cc_reset();
cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'visibility' => 'public' ) ), 7 ), 'forbidden', 403, null, 'Only Library editors or group managers may publish collections.' );
foreach ( array( 'missing', 'denied' ) as $case ) {
	$db = cc_reset();
	if ( 'missing' === $case ) {
		unset( $db->rows[5] );
	} else {
		$db->policies['parent'] = false;
	}
	$before = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ), 'rest_parent_collection_forbidden', 403, 'rolled_back' );
	cc_assert( $before === $db->rows && 0 === $db->state['inserts'], 'Missing or denied locked parents cannot produce a child.' );
}
foreach ( array(
	'author_id'   => '-1',
	'bp_group_id' => false,
	'id'          => '05',
	'title'       => new stdClass(),
) as $field => $value ) {
	$db                    = cc_reset();
	$db->rows[5][ $field ] = $value;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ), 'db_error', 500, 'rolled_back' );
}
$db          = cc_reset();
$db->rows[2] = array(
	'id'   => '2',
	'slug' => 'new-collection',
);
$db->rows[3] = array(
	'id'   => '3',
	'slug' => 'new-collection-2',
);
cc_success( Free_Library_Collection_Record_Service::create( cc_input(), 7 ) );
cc_assert( 'new-collection-3' === $db->rows[42]['slug'] && 3 === $db->calls['slug'] && 1 === $db->state['inserts'], 'Normal base, -2, -3 discovery inserts exactly once.' );
$db          = cc_reset();
$db->rows[2] = array(
	'id'   => '2',
	'slug' => 'collection',
);
cc_success( Free_Library_Collection_Record_Service::create( cc_input( array( 'title' => '!!!' ) ), 7 ) );
cc_assert( 'collection-2' === $db->rows[42]['slug'], 'A title that sanitises to nothing gets the neutral base, then the normal suffix.' );
$db                            = cc_reset();
$db->plan['all_slugs_collide'] = true;
cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'rolled_back' );
cc_assert( 200 === $db->calls['slug'] && 0 === $db->state['inserts'], 'Slug exhaustion is bounded before any INSERT.' );

foreach ( array( 'engine', 'index', 'setup', 'parent', 'slug', 'insert', 'readback', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( 'diagnostic', 'throw' ) as $fault ) {
		$db                 = cc_reset();
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['insert'] = false;
		}
		cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ) );
		cc_assert( 0 === $db->state['foreign_controls'], 'Storage faults never close foreign work.' );
	}
}
foreach ( array( null, false, '', 'MyISAM', array(), new stdClass() ) as $engine ) {
	$db                           = cc_reset();
	$db->plan['result']['engine'] = $engine;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'collection_storage_unavailable', 503 );
	cc_assert( array() === cc_controls( $db ), 'Missing or incompatible engines are read-only admission failures.' );
}
$valid_index = array(
	'Key_name'     => 'PRIMARY',
	'Non_unique'   => '0',
	'Seq_in_index' => '1',
	'Column_name'  => 'id',
	'Sub_part'     => null,
	'Index_type'   => 'BTREE',
);
foreach ( array( false, null, new stdClass(), array(), array( $valid_index, $valid_index ), array( array_replace( $valid_index, array( 'Non_unique' => 1 ) ) ), array( array_replace( $valid_index, array( 'Column_name' => 'parent_id' ) ) ), array( array_replace( $valid_index, array( 'Seq_in_index' => 2 ) ) ), array( array_replace( $valid_index, array( 'Sub_part' => 3 ) ) ), array( array_replace( $valid_index, array( 'unexpected' => new stdClass() ) ) ) ) as $index ) {
	$db                          = cc_reset();
	$db->plan['result']['index'] = $index;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'collection_storage_unavailable', 503 );
	cc_assert( array() === cc_controls( $db ), 'Malformed or compound primary keys never admit a transaction.' );
}
foreach ( array( 'active', 'unknown', 'autocommit', 'connection' ) as $case ) {
	$db = cc_reset();
	if ( 'active' === $case ) {
		$db->state['active']  = true;
		$db->state['foreign'] = true;
	} elseif ( 'unknown' === $case ) {
		$db->plan['unknown'] = array( 'initial' );
	} else {
		$db->plan['result'][ 'autocommit' === $case ? 'autocommit_initial' : 'connection_index' ] = 0;
	}
	$before = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ) );
	cc_assert( array() === cc_controls( $db ) && $before === $db->rows && 0 === $db->state['foreign_controls'], 'Borrowed, unknown and unverifiable sessions retain their preimages without controls.' );
}
foreach ( array( 'parent', 'slug', 'readback' ) as $stage ) {
	foreach ( array( false, null, new stdClass(), array( 'not-list' => array() ), array( array( 'id' => '00' ) ) ) as $shape ) {
		$db                           = cc_reset();
		$db->plan['result'][ $stage ] = $shape;
		$before                       = $db->rows;
		cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ), 'db_error', 500, 'rolled_back' );
		cc_assert( $before === $db->rows, 'Malformed reads cannot produce a durable row.' );
	}
}
foreach ( array( false, 0, null, true, '1', 2, array() ) as $affected ) {
	$db                           = cc_reset();
	$db->plan['result']['insert'] = $affected;
	$before                       = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'rolled_back' );
	cc_assert( $before === $db->rows && 1 === $db->state['inserts'], 'Invalid INSERT acknowledgement is never retried and its owned rollback restores the preimage.' );
}
foreach ( array( 0, -1, null, false, true, 42.0, '042', (string) PHP_INT_MAX . '0', array() ) as $id ) {
	$db                              = cc_reset();
	$db->plan['result']['insert_id'] = $id;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'rolled_back' );
}
$db                          = cc_reset();
$db->plan['postimage_drift'] = true;
$before                      = $db->rows;
cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'rolled_back' );
cc_assert( $before === $db->rows, 'Known persisted fields must match the exact planned values.' );
$db                           = cc_reset();
$db->plan['deny_parent_call'] = 2;
cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ), 'rest_parent_collection_forbidden', 403, 'rolled_back' );
cc_assert( 0 === $db->state['inserts'], 'Parent authority is freshly reproved immediately before insertion.' );
foreach ( array( 'clock', 'readback' ) as $stage ) {
	$db                          = cc_reset();
	$db->plan['principal_drift'] = array( $stage );
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'rest_forbidden', 403, 'rolled_back' );
	cc_assert( ! isset( $db->rows[42] ), 'Principal drift cannot produce an acknowledged or durable child.' );
}
$db                         = cc_reset();
$db->policies['groups'][12] = true;
$db->plan['drop_group']     = true;
cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ), 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
cc_assert( 0 === $db->state['inserts'], 'Submitted group authority is reproved before INSERT.' );

foreach ( array( 'start', 'insert', 'readback', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( 'replace', 'swap_object' ) as $fault ) {
		$db                 = cc_reset();
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['insert'] = false;
		}
		cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'parent_id' => 5 ) ), 7 ), 'db_error', 500, 'unverified' );
		cc_assert( 0 === $db->state['foreign_controls'] && 0 === $GLOBALS['wpdb']->state['foreign_controls'] && $GLOBALS['wpdb']->state['active'], 'Lost session/object continuity cannot acknowledge an ID or close foreign active work.' );
		if ( 'insert' === $stage && 'replace' === $fault ) {
			cc_assert( isset( $db->rows[900] ) && ! isset( $db->rows[42] ), 'Replayed INSERT cannot apply on the replacement native session.' );
		}
	}
}
foreach ( array( 'start', 'readback', 'commit', 'rollback' ) as $stage ) {
	$db                  = cc_reset();
	$db->plan['unknown'] = array( $stage );
	if ( 'rollback' === $stage ) {
		$db->plan['result']['insert'] = false;
	}
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'unverified' );
}
$db                          = cc_reset();
$db->plan['principal_drift'] = array( 'commit' );
cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'unverified' );
cc_assert( isset( $db->rows[42] ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cc_controls( $db ), 'A post-commit replacement principal receives no ID and causes no speculative closure.' );
foreach ( array( false, null, true, '0', 2, array() ) as $ack ) {
	$db                           = cc_reset();
	$db->plan['result']['commit'] = $ack;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'unverified' );
	cc_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cc_controls( $db ), 'A lost commit acknowledgement cannot be misreported as a later rollback.' );
}
foreach ( array( 'setup', 'token_setup', 'connection_setup' ) as $stage ) {
	$db                           = cc_reset();
	$db->plan['result'][ $stage ] = false;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ) );
	cc_assert( array() === cc_controls( $db ), 'Failed ownership setup issues no transaction controls.' );
}
foreach ( array( 'admin_policy', 'group_policy', 'editor_policy', 'parent_policy' ) as $stage ) {
	$db                         = cc_reset();
	$db->policies['groups'][12] = true;
	$db->plan['diagnostic']     = array( $stage );
	cc_error(
		Free_Library_Collection_Record_Service::create(
			cc_input(
				array(
					'parent_id'   => 5,
					'bp_group_id' => 12,
					'visibility'  => 'public',
				)
			),
			7
		)
	);
}
foreach ( array( null, false, 1, '' ) as $clock ) {
	$db                          = cc_reset();
	$db->plan['result']['clock'] = $clock;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ), 'db_error', 500, 'rolled_back' );
}
$db                        = cc_reset();
$db->plan['prepare_false'] = true;
cc_error( Free_Library_Collection_Record_Service::create( cc_input(), 7 ) );


/**
 * Seed a full raw target without using the owner under test.
 *
 * @param array $changes Deliberate stored preimage differences.
 * @return wpdb
 */
function cc_update_reset( array $changes = array() ): wpdb {
	$db                       = cc_reset();
	$GLOBALS['cc_updating']   = true;
	$db->state['updating']    = true;
	$db->rows[5]['parent_id'] = '0';
	$db->rows[42]             = array_replace(
		array(
			'id'             => '42',
			'title'          => 'Raw \\ title',
			'description'    => 'Raw \\ description',
			'slug'           => 'immutable-slug',
			'author_id'      => '7',
			'term_id'        => '3',
			'parent_id'      => '0',
			'bp_group_id'    => '0',
			'display_mode'   => 'items',
			'visibility'     => 'private',
			'sharing_token'  => 'Raw \\ token',
			'date_created'   => '2020-01-01 00:00:00',
			'date_modified'  => '2020-02-02 00:00:00',
			'unknown_column' => 'Raw \\ unknown',
		),
		$changes
	);
	return $db;
}

$db     = cc_update_reset();
$before = $db->rows;
cc_success( Free_Library_Collection_Record_Service::update( 42, array(), 7 ) );
$expected                      = $before;
$expected[42]['date_modified'] = '2026-10-16 12:00:00';
cc_assert( $expected === $db->rows && ! $db->state['active'], 'Empty normalized patches preserve every raw field except the explicit modification time.' );
$data_reads = array_values( array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT * FROM ' ) ) );
cc_assert( str_contains( $data_reads[0], 'WHERE id = 42 LIMIT 2 FOR UPDATE' ), 'The target primary lock precedes every other transactional table read.' );
foreach ( array(
	array(
		'description'   => null,
		'visibility'    => null,
		'sharing_token' => null,
	),
	array(
		'display_mode' => 'retained legacy',
		'visibility'   => 'retained legacy',
	),
	array(
		'title'         => '',
		'slug'          => '',
		'date_created'  => '',
		'date_modified' => '',
	),
) as $raw ) {
	$db     = cc_update_reset( $raw );
	$before = $db->rows[42];
	cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'term_id' => 8 ), 7 ) );
	$before['term_id']       = '8';
	$before['date_modified'] = '2026-10-16 12:00:00';
	cc_assert( $before === $db->rows[42], 'Healthy nullable or unusual stored metadata survives omitted fields without invented defaults.' );
}
foreach ( array(
	'title'         => 'Replacement \\ title',
	'description'   => 'Replacement \\ description',
	'term_id'       => 0,
	'parent_id'     => 5,
	'bp_group_id'   => 12,
	'display_mode'  => 'subcollections',
	'visibility'    => 'private',
	'sharing_token' => 'replacement \\ token',
) as $field => $value ) {
	$db                         = cc_update_reset();
	$db->policies['groups'][12] = true;
	$before                     = $db->rows;
	cc_success( Free_Library_Collection_Record_Service::update( 42, array( $field => $value ), 7 ) );
	$expected                      = $before;
	$expected[42][ $field ]        = in_array( $field, array( 'term_id', 'parent_id', 'bp_group_id' ), true ) ? (string) $value : $value;
	$expected[42]['date_modified'] = '2026-10-16 12:00:00';
	cc_assert( $expected === $db->rows, 'Each admitted sparse field changes only its intended raw column and the modification time.' );
}
$db                     = cc_update_reset();
$db->policies['editor'] = true;
cc_success(
	Free_Library_Collection_Record_Service::update(
		42,
		array(
			'visibility'    => 'public',
			'sharing_token' => 'must be revoked',
		),
		7
	)
);
cc_assert( 'public' === $db->rows[42]['visibility'] && null === $db->rows[42]['sharing_token'], 'Public visibility revokes a simultaneously submitted token.' );
$db = cc_update_reset( array( 'visibility' => 'public' ) );
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Still public' ), 7 ) );
cc_assert( null === $db->rows[42]['sharing_token'] && ! isset( $db->calls['editor_policy'] ), 'Resolved public rows revoke old tokens without expanding omitted publication policy.' );
$db = cc_update_reset( array( 'sharing_token' => null ) );
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'visibility' => 'private' ), 7 ) );
cc_assert( null === $db->rows[42]['sharing_token'], 'Omitted revoked private tokens remain null; no token is generated.' );
$db                         = cc_update_reset( array( 'bp_group_id' => '12' ) );
$db->policies['groups'][12] = true;
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'parent_id' => 5 ), 7 ) );
cc_assert( '12' === $db->rows[42]['bp_group_id'] && '3' === $db->rows[42]['term_id'] && ! isset( $db->calls['group_adapter'] ), 'Omitted group and term survive a parent in another group without requiring new attachment authority.' );
$db                         = cc_update_reset(
	array(
		'author_id'   => '8',
		'bp_group_id' => '12',
		'parent_id'   => '5',
	)
);
$db->policies['groups'][12] = true;
cc_success(
	Free_Library_Collection_Record_Service::update(
		42,
		array(
			'bp_group_id' => 0,
			'parent_id'   => 0,
		),
		7
	)
);
cc_assert( '0' === $db->rows[42]['bp_group_id'] && '0' === $db->rows[42]['parent_id'], 'The original group manager may detach group and parent; completion still checks the original preimage.' );
$db                         = cc_update_reset( array( 'bp_group_id' => '12' ) );
$db->policies['collection'] = true;
$before                     = $db->rows;
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 0 ), 7 ), 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
cc_assert( $before === $db->rows && empty( $db->state['updates'] ), 'Detaching a group collection requires authority over the current group.' );
$db                         = cc_update_reset( array( 'bp_group_id' => '12' ) );
$db->policies['collection'] = true;
$db->policies['groups'][13] = true;
$before                     = $db->rows;
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 13 ), 7 ), 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
cc_assert( $before === $db->rows && empty( $db->state['updates'] ), 'Reassigning a group collection requires authority over the current group as well as the new one.' );
$db                         = cc_update_reset(
	array(
		'author_id'   => '7',
		'bp_group_id' => '12',
	)
);
$before                     = $db->rows;
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Denied group author rename' ), 7 ), 'forbidden', 403, 'rolled_back' );
cc_assert( $before === $db->rows && empty( $db->state['updates'] ), 'Group-bound authorship alone no longer authorizes a collection update.' );
$db                         = cc_update_reset(
	array(
		'author_id'   => '8',
		'bp_group_id' => '12',
	)
);
$db->policies['groups'][12] = true;
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Current group manager rename' ), 7 ) );
cc_assert( 'Current group manager rename' === $db->rows[42]['title'], 'A current group manager who is not the author may rename a group collection.' );
$db                         = cc_update_reset(
	array(
		'author_id'   => '8',
		'bp_group_id' => '12',
	)
);
$db->policies['editor']     = true;
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 0 ), 7 ) );
cc_assert( '0' === $db->rows[42]['bp_group_id'], 'An editor may clear the group binding of a group collection.' );
foreach ( array(
	'author_id'     => 9,
	'slug'          => 'forbidden',
	'date_created'  => 'forbidden',
	'date_modified' => 'forbidden',
	'id'            => 8,
	'unknown'       => 'forbidden',
	'title'         => '',
	'description'   => null,
	'term_id'       => '0',
	'parent_id'     => -1,
	'bp_group_id'   => false,
	'display_mode'  => 'unknown',
	'visibility'    => null,
	'sharing_token' => null,
) as $field => $value ) {
	$db = cc_update_reset();
	cc_error( Free_Library_Collection_Record_Service::update( 42, array( $field => $value ), 7 ) );
	cc_assert( array() === $db->events, 'Malformed sparse internal fields cannot reach storage.' );
}
foreach ( array( 0, -1 ) as $id ) {
	$db = cc_update_reset();
	cc_error( Free_Library_Collection_Record_Service::update( $id, array(), 7 ) );
	cc_assert( array() === $db->events, 'Nonpositive internal targets do not reach storage.' );
}
foreach ( array( 0, -1, 8 ) as $actor ) {
	$db = cc_update_reset();
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), $actor ), 'forbidden', 403 );
	cc_assert( array() === cc_controls( $db ), 'Invalid current update principals cannot borrow a transaction.' );
}
$db                  = cc_update_reset();
$GLOBALS['cc_actor'] = 0;
cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 0 ), 'forbidden', 403 );
cc_assert( array() === $db->events, 'An anonymous matching principal cannot reach collection storage.' );
$db = cc_update_reset();
unset( $db->rows[42] );
cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'rest_collection_not_found', 404, 'rolled_back' );
$db = cc_update_reset( array( 'author_id' => '8' ) );
cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'forbidden', 403, 'rolled_back' );
$db = cc_update_reset();
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 12 ), 7 ), 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
$db = cc_update_reset();
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'visibility' => 'public' ), 7 ), 'forbidden', 403, 'rolled_back', 'Only Library editors or group managers may publish collections.' );
$db                         = cc_update_reset( array( 'bp_group_id' => '12' ) );
$db->policies['groups'][12] = true;
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'visibility' => 'public' ), 7 ) );
$db                    = cc_update_reset();
$db->policies['admin'] = true;
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 12 ), 7 ) );
foreach ( array( 'missing', 'denied' ) as $case ) {
	$db = cc_update_reset( array( 'parent_id' => '5' ) );
	if ( 'missing' === $case ) {
		unset( $db->rows[5] );
	} else {
		$db->policies['parent']   = false;
		$db->rows[5]['parent_id'] = '999';
	}
	$before = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'rest_parent_collection_forbidden', 403, 'rolled_back' );
	cc_assert( $before === $db->rows && empty( $db->state['updates'] ), 'Missing or denied immediate parents refuse omitted existing hierarchy before writes or deeper traversal.' );
}
foreach ( array( 'target', 'repeat', 'missing', 'malformed', 'fault', 'deep', 'bounded' ) as $case ) {
	$db                       = cc_update_reset( array( 'parent_id' => '5' ) );
	$db->rows[5]['parent_id'] = '6';
	$db->rows[6]              = array(
		'id'        => '6',
		'parent_id' => '0',
	);
	$code                     = 'db_error';
	$status                   = 500;
	if ( 'target' === $case || 'repeat' === $case ) {
		$db->rows[6]['parent_id'] = 'target' === $case ? '42' : '5';
		$code                     = 'collection_parent_cycle';
		$status                   = 409;
	} elseif ( 'missing' === $case ) {
		unset( $db->rows[6] );
	} elseif ( 'malformed' === $case ) {
		$db->rows[6]['parent_id'] = '00';
	} elseif ( 'fault' === $case ) {
		$db->plan['diagnostic'] = array( 'ancestor' );
	} elseif ( in_array( $case, array( 'deep', 'bounded' ), true ) ) {
		$db->rows[5]['parent_id'] = '1000';
		$length                   = 'deep' === $case ? 256 : 255;
		for ( $index = 0; $index < $length; ++$index ) {
			$id              = 1000 + $index;
			$db->rows[ $id ] = array(
				'id'        => (string) $id,
				'parent_id' => $index + 1 === $length ? '0' : (string) ( $id + 1 ),
			);
		}
		$code   = 'collection_parent_depth';
		$status = 409;
	}
	$before = $db->rows;
	$result = Free_Library_Collection_Record_Service::update( 42, array(), 7 );
	if ( 'bounded' === $case ) {
		cc_success( $result );
	} else {
		cc_error( $result, $code, $status, 'rolled_back' );
		cc_assert( $before === $db->rows, 'Invalid ancestry retains every exact raw row.' );
	}
}
$db = cc_update_reset();
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'parent_id' => 42 ), 7 ), 'collection_parent_cycle', 409, 'rolled_back' );
foreach ( array( 'id', 'author_id', 'term_id', 'parent_id', 'bp_group_id', 'title', 'description', 'slug', 'display_mode', 'visibility', 'sharing_token', 'date_created', 'date_modified', 'unknown_column' ) as $field ) {
	$db                     = cc_update_reset();
	$db->rows[42][ $field ] = in_array( $field, array( 'id', 'author_id', 'term_id', 'parent_id', 'bp_group_id' ), true ) ? '00' : new stdClass();
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'rolled_back' );
}
foreach ( array( 'description', 'visibility', 'sharing_token', 'date_modified' ) as $field ) {
	$db = cc_update_reset();
	unset( $db->rows[42][ $field ] );
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'rolled_back' );
}
$db = cc_update_reset( array( 'date_modified' => '2026-10-16 12:00:00' ) );
cc_success( Free_Library_Collection_Record_Service::update( 42, array( 'title' => $db->rows[42]['title'] ), 7 ) );
cc_assert( 1 === $db->state['updates'], 'Native zero affected rows succeed only with an exact full postimage.' );
foreach ( array( 'skip_update', 'remove_updated_row', 'drift_updated_row' ) as $fault ) {
	$db                           = cc_update_reset();
	$db->plan[ $fault ]           = true;
	$db->plan['result']['update'] = 0;
	$before                       = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Changed' ), 7 ), 'db_error', 500, 'rolled_back' );
	cc_assert( $before === $db->rows, 'Zero with wrong, absent or drifted postimage is not a successful update.' );
}
foreach ( array( false, true, null, '0', '1', 2, array() ) as $affected ) {
	$db                           = cc_update_reset();
	$db->plan['result']['update'] = $affected;
	$before                       = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Changed' ), 7 ), 'db_error', 500, 'rolled_back' );
	cc_assert( $before === $db->rows, 'Only strict native zero or one affected row is acknowledged.' );
}
foreach ( array( 'target', 'parent', 'update_readback' ) as $stage ) {
	foreach ( array( false, null, new stdClass(), array( 'bad-list' => array() ), array( array( 'id' => '00' ) ) ) as $shape ) {
		$db                           = cc_update_reset( array( 'parent_id' => '5' ) );
		$db->plan['result'][ $stage ] = $shape;
		$before                       = $db->rows;
		cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'rolled_back' );
		cc_assert( $before === $db->rows, 'Malformed target, parent or full postimage reads retain the preimage.' );
	}
}
foreach ( array( 'target', 'target_policy', 'parent_policy', 'update', 'update_readback', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( 'diagnostic', 'throw' ) as $fault ) {
		$db                 = cc_update_reset( array( 'parent_id' => '5' ) );
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['update'] = false;
		}
		cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ) );
		cc_assert( 0 === $db->state['foreign_controls'], 'Update storage and callback faults do not control foreign work.' );
	}
}
foreach ( array( 'start', 'update', 'update_readback', 'commit', 'rollback' ) as $stage ) {
	foreach ( array( 'replace', 'swap_object' ) as $fault ) {
		$db                 = cc_update_reset();
		$db->plan[ $fault ] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['update'] = false;
		}
		$before = $db->rows[42];
		cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Changed' ), 7 ), 'db_error', 500, 'unverified' );
		cc_assert( 0 === $db->state['foreign_controls'] && 0 === $GLOBALS['wpdb']->state['foreign_controls'] && $GLOBALS['wpdb']->state['active'], 'Update uncertainty returns no identity and never rolls back a replacement active transaction.' );
		if ( 'update' === $stage && 'replace' === $fault ) {
			cc_assert( $before === $db->rows[42] && isset( $db->rows[900] ), 'A guarded replay cannot apply the planned update on a replacement session.' );
		}
	}
}
foreach ( array( 'start', 'update', 'update_readback', 'commit', 'rollback' ) as $stage ) {
	$db                  = cc_update_reset();
	$db->plan['unknown'] = array( $stage );
	if ( 'rollback' === $stage ) {
		$db->plan['result']['update'] = false;
	}
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'unverified' );
}
foreach ( array( 'active', 'unknown', 'autocommit', 'engine', 'index' ) as $case ) {
	$db = cc_update_reset();
	if ( 'active' === $case ) {
		$db->state['active']  = true;
		$db->state['foreign'] = true;
	} elseif ( 'unknown' === $case ) {
		$db->plan['unknown'] = array( 'initial' );
	} else {
		$db->plan['result'][ 'autocommit' === $case ? 'autocommit_initial' : $case ] = 'engine' === $case ? 'MyISAM' : 0;
	}
	$before = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), in_array( $case, array( 'engine', 'index' ), true ) ? 'collection_storage_unavailable' : 'db_error', in_array( $case, array( 'engine', 'index' ), true ) ? 503 : 500 );
	cc_assert( $before === $db->rows && array() === cc_controls( $db ), 'Update admission remains read-only on borrowed or unready storage.' );
}
foreach ( array( 'clock', 'update_readback' ) as $stage ) {
	$db                          = cc_update_reset();
	$db->plan['principal_drift'] = array( $stage );
	$before                      = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'forbidden', 403, 'rolled_back' );
	cc_assert( $before === $db->rows, 'Precommit principal drift refuses the update and proves its rollback.' );
}
$db                           = cc_update_reset();
$db->plan['deny_target_call'] = 2;
cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'forbidden', 403, 'rolled_back' );
cc_assert( empty( $db->state['updates'] ), 'Target authority is reproved before DML.' );
$db                          = cc_update_reset();
$db->plan['principal_drift'] = array( 'commit' );
cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'unverified' );
cc_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cc_controls( $db ), 'Postcommit principal drift receives neither identity nor speculative rollback.' );
foreach ( array( false, null, true, '0', 2 ) as $ack ) {
	$db                           = cc_update_reset();
	$db->plan['result']['commit'] = $ack;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array(), 7 ), 'db_error', 500, 'unverified' );
	cc_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cc_controls( $db ), 'A lost update commit acknowledgement is never relabeled as a later rollback.' );
}


foreach ( array( 'before_write', 'completion' ) as $boundary ) {
	$db                           = cc_update_reset( array( 'parent_id' => '5' ) );
	$db->plan['deny_parent_call'] = 'before_write' === $boundary ? 2 : 3;
	$before                       = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'title' => 'Changed' ), 7 ), 'rest_parent_collection_forbidden', 403, 'rolled_back' );
	cc_assert( $before === $db->rows, 'Immediate-parent policy is reproved both before DML and before completion.' );
}
$db                         = cc_update_reset();
$db->policies['groups'][12] = true;
$db->plan['drop_group']     = true;
cc_error( Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 12 ), 7 ), 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
cc_assert( empty( $db->state['updates'] ), 'Explicit positive group authority is freshly reproved before update DML.' );
$db        = cc_update_reset();
$canonical = $db->rows[42];
foreach ( array( 'id', 'author_id', 'term_id', 'parent_id', 'bp_group_id' ) as $field ) {
	$canonical[ $field ] = (int) $canonical[ $field ];
}
$canonical['date_modified']            = '2026-10-16 12:00:00';
$db->plan['result']['update_readback'] = array( $canonical );
cc_success( Free_Library_Collection_Record_Service::update( 42, array(), 7 ) );



// Group enrollment uses its narrow table seam; real adapter behavior is tested independently.
foreach ( array( 'create', 'omitted', 'zero' ) as $mode ) {
	$db                = 'create' === $mode ? cc_reset() : cc_update_reset( array( 'bp_group_id' => '999' ) );
	$db->plan['throw'] = array( 'group_adapter' );
	if ( 'create' !== $mode ) {
		$db->policies['groups'][999] = true;
	}
	$result            = 'create' === $mode ? Free_Library_Collection_Record_Service::create( cc_input(), 7 ) : Free_Library_Collection_Record_Service::update( 42, 'zero' === $mode ? array( 'bp_group_id' => 0 ) : array( 'description' => 'Preserved existing group' ), 7 );
	cc_success( $result );
	cc_assert( ! isset( $db->calls['group_adapter'] ) && ! isset( $db->calls['group_engine'] ) && ! isset( $db->calls['group_index'] ) && ! isset( $db->calls['group_lock'] ), 'Zero and omitted group enrollment never resolve or query optional group storage, including an existing unknown stored group.' );
}
foreach ( array( 'create', 'update', 'same' ) as $mode ) {
	$db                         = 'create' === $mode ? cc_reset() : cc_update_reset(
		array(
			'bp_group_id' => '12',
			'parent_id'   => '5',
		)
	);
	$db->policies['groups'][12] = true;
	$db->policies['groups'][13] = true;
	$group_id                   = 'update' === $mode ? 13 : 12;
	if ( 'create' !== $mode ) {
		$db->rows[5]['parent_id'] = '6';
		$db->rows[6]              = array(
			'id'        => '6',
			'parent_id' => '0',
		);
	}
	$result = 'create' === $mode ? Free_Library_Collection_Record_Service::create(
		cc_input(
			array(
				'bp_group_id' => $group_id,
				'parent_id'   => 5,
			)
		),
		7
	) : Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => $group_id ), 7 );
	cc_success( $result );
	cc_assert( (string) $group_id === $db->rows[42]['bp_group_id'] && true === $db->state['group_locked_at_commit'] && false === $db->state['group_locked'], 'Positive enrollment, reassignment and explicit same-group intents lock an exact existing group through owned commit.' );
	$data_events = array_values( array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT ' ) && str_contains( $sql, ' FROM `' ) ) );
	$group_event = array_key_first( array_filter( $data_events, static fn( string $sql ): bool => str_contains( $sql, 'FORCE INDEX (PRIMARY)' ) ) );
	cc_assert( null !== $group_event && str_contains( $data_events[0], 'FROM `wp_collections` WHERE id = ' ), 'The existing parent or target remains the first transactional data-table lock.' );
	if ( 'create' !== $mode ) {
		$ancestor_event = array_key_first( array_filter( $data_events, static fn( string $sql ): bool => str_contains( $sql, 'WHERE id = 6 LIMIT 2 FOR UPDATE' ) ) );
		cc_assert( null !== $ancestor_event && $ancestor_event < $group_event, 'The group data lock follows all existing target, parent and ancestor locks.' );
	}
	$first_group = array_key_first( array_filter( $db->events, static fn( string $sql ): bool => str_contains( $sql, 'FORCE INDEX (PRIMARY)' ) ) );
	$first_write = array_key_first( array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'INSERT INTO ' ) || str_starts_with( $sql, 'UPDATE ' ) ) );
	cc_assert( null !== $first_group && null !== $first_write && $first_group < $first_write && isset( $db->calls['group_lock_final'] ), 'Existing group identity is locked before DML and freshly reproved after exact postimage reads.' );
}
foreach ( array( 'create', 'update' ) as $mode ) {
	$db                         = 'create' === $mode ? cc_reset() : cc_update_reset();
	$db->policies['groups'][99] = true;
	$before                     = $db->rows;
	$groups_before              = $db->groups;
	$result                     = 'create' === $mode ? Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 99 ) ), 7 ) : Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 99 ), 7 );
	cc_error( $result, 'forbidden', 403, 'rolled_back', 'You do not have permission to attach collections to this group.' );
	cc_assert( $before === $db->rows && $groups_before === $db->groups && empty( $db->state['updates'] ) && 0 === $db->state['inserts'], 'A policy grant alone cannot enroll a healthy absent group or invent an unknown group row.' );
}
foreach ( array( null, false, 1, '', 'bad-name', str_repeat( 'a', 65 ), array(), new stdClass() ) as $table ) {
	$db                                  = cc_reset();
	$db->policies['groups'][12]          = true;
	$db->plan['result']['group_adapter'] = $table;
	$before                              = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ), null === $table ? 'collection_storage_unavailable' : 'db_error', null === $table ? 503 : 500, 'rolled_back' );
	cc_assert( $before === $db->rows && 0 === $db->state['inserts'], 'Unavailable or malformed adapter selection cannot produce enrollment DML.' );
}
foreach ( array( 'group_engine', 'group_index' ) as $stage ) {
	foreach ( array( 'clean', 'diagnostic', 'throw' ) as $fault ) {
		$db                         = cc_reset();
		$db->policies['groups'][12] = true;
		if ( 'clean' === $fault ) {
			$db->plan['result'][ $stage ] = 'group_engine' === $stage ? 'MyISAM' : array(
				array(
					'Key_name'     => 'PRIMARY',
					'Column_name'  => 'id',
					'Non_unique'   => '0',
					'Seq_in_index' => '1',
					'Sub_part'     => null,
					'Index_type'   => 'HASH',
				),
			);
		} else {
			$db->plan[ $fault ] = array( $stage );
		}
		$before = $db->rows;
		cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ), 'clean' === $fault ? 'collection_storage_unavailable' : 'db_error', 'clean' === $fault ? 503 : 500, 'rolled_back' );
		cc_assert( $before === $db->rows && 0 === $db->state['inserts'], 'The extracted checked metadata proof admits only the provider table transactional key and retains old schema/error classifications.' );
	}
}
foreach ( array(
	null,
	false,
	new stdClass(),
	array( 'not-list' => array() ),
	array( array( 'id' => '12' ), array( 'id' => '12' ) ),
	array( array( 'id' => '012' ) ),
	array( array( 'id' => '13' ) ),
	array( array( 'id' => (string) PHP_INT_MAX . '0' ) ),
	array( array( 'id' => true ) ),
	array(
		array(
			'id'         => '12',
			'unexpected' => null,
		),
	),
) as $shape ) {
	$db                               = cc_reset();
	$db->policies['groups'][12]       = true;
	$db->plan['result']['group_lock'] = $shape;
	$before                           = $db->rows;
	cc_error( Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
	cc_assert( $before === $db->rows && 0 === $db->state['inserts'], 'Malformed group cardinality, projection or bounded canonical identity never becomes absence or a write.' );
}
foreach ( array( 'create', 'update' ) as $mode ) {
	foreach ( array( 'group_lock_final', 'group_adapter_final' ) as $stage ) {
		$db                           = 'create' === $mode ? cc_reset() : cc_update_reset();
		$db->policies['groups'][12]   = true;
		$db->plan['result'][ $stage ] = 'group_lock_final' === $stage ? array() : 'different_bp_groups';
		$before                       = $db->rows;
		$result                       = 'create' === $mode ? Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 ) : Free_Library_Collection_Record_Service::update( 42, array( 'bp_group_id' => 12 ), 7 );
		cc_error( $result, 'group_lock_final' === $stage ? 'forbidden' : 'db_error', 'group_lock_final' === $stage ? 403 : 500, 'rolled_back', 'group_lock_final' === $stage ? 'You do not have permission to attach collections to this group.' : null );
		cc_assert( $before === $db->rows && true === $db->state['group_locked_at_rollback'] && ! array_filter( $db->events, static fn( string $sql ): bool => str_contains( $sql, 'different_bp_groups' ) ), 'Final group existence or table-identity drift rolls back complete DML preimages and never switches the invocation table.' );
	}
}
foreach ( array( 'group_adapter', 'group_engine', 'group_lock' ) as $stage ) {
	foreach ( array( 'diagnostic', 'throw', 'replace', 'swap_object', 'lose_token', 'principal_drift' ) as $fault ) {
		$db                         = cc_reset();
		$db->policies['groups'][12] = true;
		$db->plan[ $fault ]         = array( $stage );
		$before                     = $db->rows;
		$result                     = Free_Library_Collection_Record_Service::create( cc_input( array( 'bp_group_id' => 12 ) ), 7 );
		if ( 'principal_drift' === $fault ) {
			cc_error( $result, 'rest_forbidden', 403, 'rolled_back' );
		} else {
			cc_error( $result, 'db_error', 500, in_array( $fault, array( 'replace', 'swap_object', 'lose_token' ), true ) ? 'unverified' : 'rolled_back' );
		}
		cc_assert( 0 === $db->state['inserts'] && 0 === $db->state['foreign_controls'] && 0 === $GLOBALS['wpdb']->state['foreign_controls'], 'Group callback/read faults never continue DML or close foreign transaction state.' );
		if ( in_array( $fault, array( 'diagnostic', 'throw', 'principal_drift' ), true ) ) {
			cc_assert( $before === $db->rows, 'Proved group-guard rollback restores complete collection preimages.' );
		}
	}
}

echo "Collection record behavioral regression passed.\n";
