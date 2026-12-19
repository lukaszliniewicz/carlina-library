<?php
/**
 * Native-like behavioral proof for the finite shared item and collection sharing owner.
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
 * Resolve the current WordPress principal independently of the explicit actor.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['cs_actor'];
}

/**
 * Observe the existing sharing helper on its exact locked raw preimage.
 *
 * @param object $row Collection.
 * @param int    $actor_id Explicit actor.
 * @return mixed
 */
function free_library_user_can_share_collection( object $row, int $actor_id ): mixed {
	return cs_policy( 'collection', $row, $actor_id );
}

/**
 * Observe the distinct item policy dependency on the locked original item.
 *
 * @param object $row Item.
 * @param int    $actor_id Explicit actor.
 * @return mixed
 */
function free_library_user_can_share_item( object $row, int $actor_id ): mixed {
	return cs_policy( 'item', $row, $actor_id );
}

/**
 * Observe the editor-only item secret-link predicate on the locked row.
 *
 * @param object $row Item.
 * @param int    $actor_id Explicit actor.
 * @return mixed
 */
function free_library_user_can_issue_item_secret_link( object $row, int $actor_id ): mixed {
	global $wpdb;
	cs_assert( 'item' === $wpdb->kind && $wpdb->state['active'] && $wpdb->state['locked'] && 7 === $actor_id && (array) $row === $wpdb->snapshot['records'][42], 'The item secret-link predicate receives the exact locked original row and explicit principal.' );
	$wpdb->effect( 'issue_policy' );
	return $wpdb->result( 'issue_policy', ! empty( $wpdb->state['issue_allowed'] ) );
}

/**
 * Apply one shared policy fault protocol to the correct named dependency.
 *
 * @param string $kind Actual policy dependency.
 * @param object $row Full original row.
 * @param int    $actor_id Explicit actor.
 * @return mixed
 */
function cs_policy( string $kind, object $row, int $actor_id ): mixed {
	global $wpdb;
	cs_assert( $wpdb->kind === $kind && $wpdb->state['active'] && $wpdb->state['locked'] && 7 === $actor_id && (array) $row === $wpdb->snapshot['records'][42], 'The correct sharing policy receives the explicit principal and exact locked original row.' );
	$wpdb->effect( 'policy' );
	if ( ! empty( $wpdb->plan['deny_after_grant_postimage'] ) && ! empty( $wpdb->state['grant_postimage_complete'] ) ) {
		$wpdb->state['postimage_policy_denied'] = true;
		return false;
	}
	$result                      = $wpdb->result( 'policy', true );
	$wpdb->state['policy_proof'] = true === $result;
	return $result;
}

/**
 * Return a native clock result without any external work.
 *
 * @param string $format Required format.
 * @return mixed
 */
function current_time( string $format ): mixed {
	global $wpdb;
	cs_assert( 'mysql' === $format, 'New timestamps request only the native MySQL format.' );
	$wpdb->state['phase'] = 'clock';
	$wpdb->effect( 'clock' );
	return $wpdb->result( 'clock', '2026-10-16 14:00:00' );
}

/** Same-ABI boundary for explicitly requested native link-secret generation. */
final class Free_Library_Sharing_Token {
	/**
	 * Issue the selected token through the existing native fault stage.
	 *
	 * @return string Token.
	 */
	public static function generate(): string {
		global $wpdb;
		$wpdb->state['phase'] = 'token';
		$wpdb->effect( 'token' );
		return $wpdb->result( 'token', str_repeat( 'n', 32 ) );
	}
}

/** Fixed map only; no readiness, migration or schema mutation methods exist. */
class Free_Library_Database {
	/**
	 * Resolve the native map owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Resolve only the two fixed owned tables.
	 *
	 * @param string $name Exact key.
	 * @return mixed
	 */
	public function get_table_name( string $name ): mixed {
		global $wpdb;
		cs_assert( in_array( $name, array( $wpdb->table, 'shared_access', 'share_notifications' ), true ), 'Only the finite sharing storage map is consumed.' );
		$stage = 'share_notifications' === $name ? 'map_notifications' : ( 'shared_access' === $name ? 'map_shared_access' : 'map_records' );
		$wpdb->effect( $stage );
		return $wpdb->result( $stage, 'wp_' . $name );
	}
}

/** One finite native-shape SQL/session model, not actual driver or lock evidence. */
class wpdb {
	/**
	 * Native diagnostics, separate from the returned value.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Deliberately unusable insert identity: sharing must not depend on it.
	 *
	 * @var mixed
	 */
	public mixed $insert_id = null;
	/**
	 * Raw canonical collection rows.
	 *
	 * @var array
	 */
	public array $records = array();
	/**
	 * Selected finite entity kind for this independent scenario.
	 *
	 * @var string
	 */
	public string $kind = 'collection';
	/**
	 * Selected primary storage key for this independent scenario.
	 *
	 * @var string
	 */
	public string $table = 'collections';
	/**
	 * Raw grant rows keyed by their native primary identity.
	 *
	 * @var array
	 */
	public array $grants = array();
	/**
	 * Identifier-only outbox.
	 *
	 * @var array
	 */
	public array $notifications = array();
	/**
	 * Native non-reused identity counter.
	 *
	 * @var int
	 */
	public int $next_grant = 5;
	/**
	 * Owned rollback preimage of both tables.
	 *
	 * @var array|null
	 */
	public ?array $snapshot = null;
	/**
	 * Finite native connection/session state.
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
		'issue_allowed'    => true,
	);
	/**
	 * One semantic fault protocol and native return-shape overrides.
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
	 * Actual executed SQL, kept private in memory.
	 *
	 * @var array
	 */
	public array $events = array();
	/**
	 * Prepared fixed templates with native bound arguments.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/**
	 * Actual changed recipient order, independent of intent validation.
	 *
	 * @var array
	 */
	public array $written_users = array();

	/**
	 * Model checked native suppression including restoration faults.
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
	 * Bind the finite native placeholders without executing SQL.
	 *
	 * @param string $template Fixed query shape.
	 * @param mixed  ...$args Bound values.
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
	 * Execute only the passive probe, owned controls and fixed fenced DML shapes.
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
				$this->snapshot        = array(
					'records'       => $this->records,
					'grants'        => $this->grants,
					'notifications' => $this->notifications,
				);
				$this->state['active'] = true;
			} else {
				if ( $this->state['foreign'] ) {
					++$this->state['foreign_controls'];
				}
				if ( 'rollback' === $stage && null !== $this->snapshot ) {
					$this->records       = $this->snapshot['records'];
					$this->grants        = $this->snapshot['grants'];
					$this->notifications = $this->snapshot['notifications'];
				}
				$this->snapshot        = null;
				$this->state['active'] = false;
				$this->state['locked'] = false;
			}
			$this->effect( $stage );
			return $this->result( $stage, 0 );
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_starts_with( $template, 'SET @free_library_sharing_owner' ) ) {
			$this->state['phase'] = 'setup';
			$this->state['token'] = $args[0];
			$this->effect( 'setup' );
			return $this->result( 'setup', 0 );
		}
		if ( 'wp_share_notifications' === $args[0] ) {
			$this->state['phase'] = 'enqueue';
			$this->effect( 'enqueue' );
			cs_assert( $this->state['active'] && ! empty( $this->state['grant_postimage_complete'] ), 'Enqueue follows the verified grant postimage inside the same transaction.' );
			cs_assert( str_contains( $template, 'CONNECTION_ID() = %d' ) && str_contains( $template, '@free_library_sharing_owner = %s' ), 'Outbox writes carry the identical native session fences.' );
			if ( $args[5] !== $this->state['connection'] || $args[6] !== $this->state['token'] ) {
				return 0;
			}
			if ( isset( $this->notifications[ $args[1] ] ) ) {
				return false;
			}
			if ( empty( $this->plan['skip_enqueue'] ) ) {
				$this->notifications[ $args[1] ] = array(
					'id'              => (string) $args[1],
					'sender_id'       => (string) $args[2],
					'created_at'      => $args[3],
					'state'           => 'pending',
					'attempts'        => '0',
					'next_attempt_at' => $args[4],
					'lease_token'     => null,
					'lease_until'     => null,
					'email_status'    => 'pending',
					'in_app_status'   => 'pending',
					'push_status'     => 'pending',
				);
			}
			$this->effect( 'after_enqueue' );
			return $this->result( 'enqueue', 1 );
		}
		$stage                = str_starts_with( $template, 'INSERT INTO ' ) ? 'insert' : ( str_starts_with( $template, 'DELETE FROM ' ) ? 'delete' : 'update' );
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		cs_assert( str_contains( $template, 'CONNECTION_ID() = %d' ) && str_contains( $template, '@free_library_sharing_owner = %s' ), 'Every actual DML contains both native connection and private session fences.' );
		$guard_connection = ! str_contains( $template, 'CONNECTION_ID() = %d' ) || $args[ count( $args ) - 2 ] === $this->state['connection'];
		$guard_token      = ! str_contains( $template, '@free_library_sharing_owner = %s' ) || $args[ array_key_last( $args ) ] === $this->state['token'];
		if ( ! $guard_connection || ! $guard_token ) {
			return 0;
		}
		cs_assert( ! empty( $this->state['policy_proof'] ), 'Every actual DML has fresh sharing-policy proof on its original locked row.' );
		$this->state['policy_proof'] = false;
		cs_assert( $this->state['locked'] && $this->state['active'], 'Sharing DML follows its canonical collection lock.' );
		$affected = 0;
		if ( 'insert' === $stage ) {
			cs_assert( 'wp_shared_access' === $args[0] && $this->kind === $args[1] && 42 === $args[2], 'New grants address only the exact collection tuple.' );
			foreach ( $this->grants as $grant ) {
				if ( $grant['entity_type'] === $args[1] && (int) $grant['entity_id'] === $args[2] && (int) $grant['user_id'] === $args[3] ) {
					$this->last_error = 'private duplicate diagnostic';
					return false;
				}
			}
			if ( empty( $this->plan['skip_insert'] ) ) {
				$id                    = $this->next_grant++;
				$this->grants[ $id ]   = array(
					'id'             => (string) $id,
					'entity_type'    => $args[1],
					'entity_id'      => (string) $args[2],
					'user_id'        => (string) $args[3],
					'date_shared'    => $args[4],
					'native_default' => null,
				);
				$this->written_users[] = $args[3];
			}
			$affected = 1;
		} elseif ( 'delete' === $stage ) {
			cs_assert( 'wp_shared_access' === $args[0] && $this->kind === $args[2] && 42 === $args[3], 'Removal addresses only the captured grant identity and exact tuple.' );
			$grant = $this->grants[ $args[1] ] ?? null;
			if ( null !== $grant && $grant['entity_type'] === $args[2] && (int) $grant['entity_id'] === $args[3] && (int) $grant['user_id'] === $args[4] ) {
				if ( empty( $this->plan['skip_delete'] ) ) {
					unset( $this->grants[ $args[1] ] );
					$this->written_users[] = $args[4];
				}
				$affected = 1;
			}
		} else {
			cs_assert( 'wp_' . $this->table === $args[0], 'Secret-link writes address only the canonical collection row.' );
			$null_token = str_contains( $template, 'sharing_token = NULL' );
			$offset     = $null_token ? 1 : 2;
			$item       = 'item' === $this->kind;
			$id         = $args[ $offset + ( $item ? 2 : 1 ) ];
			cs_assert( 42 === $id, 'Each token assignment addresses only the locked original identity.' );
			$before           = $this->records[ $id ] ?? null;
			$revision_matches = true;
			if ( $item ) {
				cs_assert( str_contains( $template, 'content_revision = %d WHERE id = %d AND content_revision = %d AND CONNECTION_ID() = %d AND @free_library_sharing_owner = %s' ), 'Item token assignments increment only the exact old revision with both native fences.' );
				$revision_matches = null !== $before && (int) $before['content_revision'] === $args[ $offset + 3 ];
				cs_assert( $args[ $offset + 1 ] === $args[ $offset + 3 ] + 1, 'An item token change requests exactly one revision increment.' );
			}
			if ( null !== $before && $revision_matches && empty( $this->plan['skip_update'] ) ) {
				$this->records[ $id ]['sharing_token'] = $null_token ? null : $args[1];
				$this->records[ $id ]['date_modified'] = $args[ $offset ];
				if ( $item ) {
					$this->records[ $id ]['content_revision'] = (string) $args[ $offset + 1 ];
				}
			}
			if ( null !== $before && isset( $this->plan['update_changes'] ) ) {
				$this->records[ $id ] = array_replace( $this->records[ $id ], $this->plan['update_changes'] );
			}
			$affected = ( $this->records[ $id ] ?? null ) === $before ? 0 : 1;
		}
		$this->effect( 'after_' . $stage );
		return $this->result( $stage, $affected );
	}

	/**
	 * Return only the passive probe's native absent-savepoint result.
	 *
	 * @return array
	 */
	public function get_row(): array {
		return array( 'Code' => 1305 );
	}

	/**
	 * Return current session scalars and finite engine metadata.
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
		if ( 'SELECT @free_library_sharing_owner' === $sql ) {
			$stage = 'session_token_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, $this->state['token'] );
		}
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			$stage = 'autocommit_' . $phase;
			$this->effect( $stage );
			return $this->result( $stage, '1' );
		}
		$name                 = $this->prepared[ $sql ][1][0];
		$stage                = 'engine_' . ( 'wp_' . $this->table === $name ? 'records' : ( 'wp_share_notifications' === $name ? 'notifications' : 'grants' ) );
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		return $this->result( $stage, 'InnoDB' );
	}

	/**
	 * Return only exact index, collection and selected grant list shapes.
	 *
	 * @param string $sql Prepared query.
	 * @param string $output Native associative output.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed {
		cs_assert( ARRAY_A === $output, 'Every native list read requests associative rows.' );
		$this->events[]          = $sql;
		list( $template, $args ) = $this->prepared[ $sql ];
		if ( str_starts_with( $template, 'SHOW INDEX ' ) ) {
			$stage                = 'index_' . ( 'wp_' . $this->table === $args[0] ? 'records' : ( 'wp_share_notifications' === $args[0] ? 'notifications' : 'grants' ) ) . '_' . $args[1];
			$this->state['phase'] = $stage;
			$this->effect( $stage );
			$columns = 'PRIMARY' === $args[1] ? array( 'id' ) : array( 'entity_type', 'entity_id', 'user_id' );
			$rows    = array();
			foreach ( $columns as $index => $column ) {
				$rows[] = array(
					'Key_name'     => $args[1],
					'Column_name'  => $column,
					'Non_unique'   => '0',
					'Seq_in_index' => (string) ( $index + 1 ),
					'Sub_part'     => null,
				);
			}
			return $this->result( $stage, $rows );
		}
		if ( 'wp_share_notifications' === $args[0] ) {
			$this->state['phase'] = 'outbox_post';
			$this->effect( 'outbox_post' );
			return $this->result( 'outbox_post', isset( $this->notifications[ $args[1] ] ) ? array( $this->notifications[ $args[1] ] ) : array() );
		}
		if ( 'wp_' . $this->table === $args[0] ) {
			$stage                 = isset( $this->calls['target'] ) ? 'record_post' : 'target';
			$this->state['phase']  = $stage;
			$this->state['locked'] = true;
			$this->effect( $stage );
			$rows = isset( $this->records[ $args[1] ] ) ? array( $this->records[ $args[1] ] ) : array();
			if ( 'record_post' === $stage && ! empty( $this->plan['record_drift'] ) && isset( $rows[0] ) ) {
				$rows[0]['unknown_column'] = 'changed';
			}
			if ( 'record_post' === $stage && ! empty( $this->plan['integer_postimage'] ) && isset( $rows[0] ) ) {
				foreach ( array( 'id', 'author_id', 'item' === $this->kind ? 'content_revision' : 'bp_group_id' ) as $field ) {
					$rows[0][ $field ] = (int) $rows[0][ $field ];
				}
			}
			return $this->result( $stage, $rows );
		}
		cs_assert( $this->state['locked'] && 'wp_shared_access' === $args[0] && $this->kind === $args[1], 'Scoped grant reads occur only after the canonical collection lock.' );
		cs_assert( str_contains( $template, 'ORDER BY user_id ASC LIMIT 201 FOR UPDATE' ), 'Every selected grant census has the finite 201-row lock limit.' );
		$stage                = isset( $this->calls['grants_before'] ) ? 'grants_post' : 'grants_before';
		$this->state['phase'] = $stage;
		$this->effect( $stage );
		$users = str_contains( $template, 'user_id IN (' ) ? array_slice( $args, 3 ) : null;
		$rows  = array_values( array_filter( $this->grants, static fn( array $row ): bool => $row['entity_type'] === $args[1] && (int) $row['entity_id'] === $args[2] && ( null === $users || in_array( (int) $row['user_id'], $users, true ) ) ) );
		usort( $rows, static fn( array $left, array $right ): int => (int) $left['user_id'] <=> (int) $right['user_id'] );
		$rows = array_slice( $rows, 0, 201 );
		if ( 'grants_post' === $stage && ! empty( $this->plan['grant_drift'] ) && isset( $rows[0] ) ) {
			$rows[0]['unknown_column'] = 'changed';
		}
		if ( 'grants_post' === $stage && ! empty( $this->plan['integer_postimage'] ) ) {
			foreach ( $rows as &$row ) {
				foreach ( array( 'id', 'entity_id', 'user_id' ) as $field ) {
					$row[ $field ] = (int) $row[ $field ];
				}
			}
			unset( $row );
		}
		$result = $this->result( $stage, $rows );
		if ( 'grants_post' === $stage ) {
			$this->state['grant_postimage_complete'] = true;
		}
		return $result;
	}

	/**
	 * Apply one shared semantic fault protocol without ordinal assumptions.
	 *
	 * @param string $stage Named boundary.
	 * @return void
	 * @throws RuntimeException For synthetic native failures.
	 */
	public function effect( string $stage ): void {
		$this->calls[ $stage ] = ( $this->calls[ $stage ] ?? 0 ) + 1;
		if ( isset( $this->plan['at'][ $stage ] ) && $this->calls[ $stage ] !== $this->plan['at'][ $stage ] ) {
			return;
		}
		if ( in_array( $stage, $this->plan['replace'] ?? array(), true ) ) {
			$this->replace_session();
		}
		if ( in_array( $stage, $this->plan['swap_object'] ?? array(), true ) ) {
			$replacement                      = new self();
			$replacement->records             = $this->records;
			$replacement->kind                = $this->kind;
			$replacement->table               = $this->table;
			$replacement->grants              = $this->grants;
			$replacement->state['connection'] = 999;
			$replacement->state['active']     = true;
			$replacement->state['foreign']    = true;
			$GLOBALS['wpdb']                  = $replacement;
		}
		if ( in_array( $stage, $this->plan['lose_token'] ?? array(), true ) ) {
			$this->state['token']   = null;
			$this->state['foreign'] = true;
		}
		if ( in_array( $stage, $this->plan['actor'] ?? array(), true ) ) {
			$GLOBALS['cs_actor'] = 8;
		}
		if ( in_array( $stage, $this->plan['diagnostic'] ?? array(), true ) ) {
			$this->last_error = 'private storage diagnostic';
		}
		if ( in_array( $stage, $this->plan['throw'] ?? array(), true ) ) {
			throw new RuntimeException( 'Private synthetic failure.' );
		}
	}

	/**
	 * Override a native shape independently of its diagnostics.
	 *
	 * @param string $stage Boundary.
	 * @param mixed  $native Normal value.
	 * @return mixed
	 */
	public function result( string $stage, mixed $native ): mixed {
		return array_key_exists( $stage, $this->plan['result'] ?? array() ) ? $this->plan['result'][ $stage ] : $native;
	}

	/**
	 * Replace the native session with independent active competitor work.
	 *
	 * @return void
	 */
	private function replace_session(): void {
		if ( null !== $this->snapshot ) {
			$this->records               = $this->snapshot['records'];
			$this->grants                = $this->snapshot['grants'];
					$this->notifications = $this->snapshot['notifications'];
		}
		$this->snapshot = null;
		++$this->state['connection'];
		$this->state['token']               = null;
		$this->state['active']              = true;
		$this->state['foreign']             = true;
		$this->records[42]['sharing_token'] = 'competitor retained';
		$this->grants[1]['unknown_column']  = 'competitor retained';
		$this->grants[900]                  = cs_grant( 900, 999 );
	}
}

/** Observe only proven postcommit wakeups. */
final class Free_Library_Share_Notification_Queue {
	/**
	 * Observe a scheduler call only after proven completion.
	 *
	 * @return bool
	 */
	public static function kick(): bool {
		global $wpdb;
		cs_assert( ! $wpdb->state['active'] && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->events, true ), 'No scheduler runs before proven COMMIT.' );
		$wpdb->effect( 'kick' );
		return true;
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-sharing-service.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-sharing-input.php';

/**
 * Stop on an unmet behavioral invariant.
 *
 * @param bool   $condition Invariant.
 * @param string $message Fixed explanation.
 * @return void
 * @throws RuntimeException For failed invariants.
 */
function cs_assert( bool $condition, string $message ): void {
	$GLOBALS['cs_assertions'] = ( $GLOBALS['cs_assertions'] ?? 0 ) + 1;
	if ( ! $condition ) {
		$GLOBALS['cs_protocol_failures'][] = $message;
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Private CLI assertion, not HTML.
	}
}

/**
 * Supply one native raw invitation without invoking the owner under test.
 *
 * @param int   $id Grant primary identity.
 * @param int   $user_id Recipient.
 * @param array $changes Deliberate raw fields.
 * @return array
 */
function cs_grant( int $id, int $user_id, array $changes = array() ): array {
	return array_replace(
		array(
			'id'             => (string) $id,
			'entity_type'    => $GLOBALS['cs_kind'],
			'entity_id'      => '42',
			'user_id'        => (string) $user_id,
			'date_shared'    => '2020-01-01 00:00:00',
			'unknown_column' => 'raw \\ invitation',
		),
		$changes
	);
}

/**
 * Reset one independent database/session/principal scenario.
 *
 * @return wpdb
 */
function cs_reset(): wpdb {
	global $wpdb, $cs_actor, $cs_kind;
	$cs_actor          = 7;
	$wpdb              = new wpdb();
	$wpdb->kind        = $cs_kind;
	$wpdb->table       = 'item' === $cs_kind ? 'items' : 'collections';
	$wpdb->records[42] = array(
		'id'             => '42',
		'author_id'      => '7',
		'bp_group_id'    => '0',
		'visibility'     => 'private',
		'sharing_token'  => 'old synthetic token',
		'date_modified'  => '2020-01-01 00:00:00',
		'title'          => 'Raw \\ title',
		'unknown_column' => null,
	);
	if ( 'item' === $cs_kind ) {
		unset( $wpdb->records[42]['bp_group_id'] );
		$wpdb->records[42]['content_revision'] = '9';
	}
	$wpdb->records[43] = array(
		'id'             => '43',
		'unknown_column' => 'unrelated collection',
	);
	$wpdb->grants      = array(
		1 => cs_grant( 1, 11 ),
		2 => cs_grant( 2, 20 ),
		3 => cs_grant( 3, 11, array( 'entity_id' => '43' ) ),
		4 => cs_grant( 4, 11, array( 'entity_type' => 'item' === $cs_kind ? 'collection' : 'item' ) ),
	);
	return $wpdb;
}

/**
 * Supply the already normalized share intent.
 *
 * @param array  $users Ordered exact recipients.
 * @param string $token_action Explicit token intent.
 * @return array
 */
function cs_share( array $users = array(), string $token_action = 'none' ): array {
	return array(
		'scope'        => 'share',
		'user_ids'     => $users,
		'token_action' => $token_action,
	);
}

/**
 * Require an exact acknowledged identity without hydration or secret disclosure.
 *
 * @param mixed $result Native result.
 * @param bool  $token_changed Exact expected item token outcome.
 * @return void
 */
function cs_success( mixed $result, bool $token_changed = false ): void {
	$expected = 'item' === $GLOBALS['cs_kind'] ? array(
		'id'            => 42,
		'token_changed' => $token_changed,
	) : array( 'id' => 42 );
	cs_assert( $expected === $result, 'Success contains only the acknowledged target identity.' );
}

/**
 * Require finite approved errors and optional checked closure evidence.
 *
 * @param mixed       $result Native result.
 * @param string      $code Error code.
 * @param int         $status Status.
 * @param string|null $outcome Expected ownership outcome.
 * @return void
 */
function cs_error( mixed $result, string $code = 'db_error', int $status = 500, ?string $outcome = null ): void {
	$messages = array(
		'db_error'                           => 'The collection could not be updated.',
		'collection_storage_unavailable'     => 'The collection storage is not ready.',
		'rest_collection_not_found'          => 'Invalid collection ID.',
		'forbidden'                          => 'You do not have permission to share this collection.',
		'collection_token_requires_private'  => 'Secret links are only available for private collections.',
		'collection_sharing_scope_too_large' => 'This collection has too many invitations for one bulk removal. Remove named invitations instead.',
	);
	if ( 'item' === $GLOBALS['cs_kind'] ) {
		$codes    = array(
			'rest_collection_not_found'          => 'not_found',
			'collection_storage_unavailable'     => 'item_storage_unavailable',
			'collection_token_requires_private'  => 'item_token_requires_private',
			'collection_sharing_scope_too_large' => 'item_sharing_scope_too_large',
		);
		$code     = $codes[ $code ] ?? $code;
		$messages = array(
			'db_error'                     => 'The item sharing could not be updated.',
			'not_found'                    => 'Item not found.',
			'forbidden'                    => 'You do not have permission to share this item.',
			'item_token_requires_private'  => 'Secret links are only available for private items.',
			'item_storage_unavailable'     => 'The item sharing storage is not ready.',
			'item_sharing_scope_too_large' => 'This item has too many invitations for one bulk removal. Remove named invitations instead.',
		);
	}
	cs_assert( is_wp_error( $result ) && $code === $result->code && $messages[ $code ] === $result->message && ( $result->data['status'] ?? null ) === $status && ! array_diff( array_keys( $result->data ), array( 'status', 'transaction_outcome' ) ), 'Failures expose only approved neutral fields, with no identity, secret or raw diagnostics.' );
	if ( null !== $outcome ) {
		cs_assert( ( $result->data['transaction_outcome'] ?? null ) === $outcome, 'Completion evidence matches the positively proved native state.' );
	}
}

/**
 * Inspect actual explicit transaction controls.
 *
 * @param wpdb $owner Captured fixture handle.
 * @return array
 */
function cs_controls( wpdb $owner ): array {
	return array_values( array_filter( $owner->events, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}

/**
 * Inspect actual persistent DML rather than source formatting.
 *
 * @param wpdb $owner Captured fixture handle.
 * @return array
 */
function cs_writes( wpdb $owner ): array {
	return array_values( array_filter( $owner->events, static fn( string $sql ): bool => ! str_contains( $sql, '`wp_share_notifications`' ) && ( str_starts_with( $sql, 'INSERT INTO ' ) || str_starts_with( $sql, 'UPDATE ' ) || str_starts_with( $sql, 'DELETE FROM ' ) ) ) );
}

/**
 * Exercise the same business, native-shape and fault matrix for each finite kind.
 *
 * @param string $kind Selected fixed entity kind.
 * @return void
 */
function cs_matrix( string $kind ): void {
	$GLOBALS['cs_kind'] = $kind;
	$db                 = cs_reset();
	$before             = array( $db->records, $db->grants );
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ) );
	cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_writes( $db ) && ! isset( $db->calls['clock'] ) && ! isset( $db->calls['token'] ) && ! isset( $db->calls['grants_before'] ), 'Empty authorized sharing is a checked no-write success with no grant census or generated values.' );
	cs_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cs_controls( $db ) && ! $db->state['active'], 'Even no-ops acknowledge only a checked owned commit.' );
	$db     = cs_reset();
	$before = array( $db->records, $db->grants );
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12, 14 ) ), 7 ) );
	cs_assert( $before[0] === $db->records && array( 12, 14 ) === $db->written_users && 6 === count( $db->grants ), 'Missing invitations alone are inserted in ascending order with no collection metadata write.' );
	foreach ( $before[1] as $id => $grant ) {
		cs_assert( $grant === $db->grants[ $id ], 'Existing, omitted, item and other-collection grants preserve their full raw preimages.' );
	}
	cs_assert( '2026-10-16 14:00:00' === $db->grants[5]['date_shared'] && null === $db->grants[5]['native_default'], 'New grants carry exact checked timestamps and may retain native scalar/null defaults.' );
	$first_writes = count( cs_writes( $db ) );
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12, 14 ) ), 7 ) );
	cs_assert( count( cs_writes( $db ) ) === $first_writes, 'Repeated explicit sharing does not rewrite retained invitation dates or identities.' );
	$data_reads = array_values( array_filter( $db->events, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT * FROM ' ) ) );
	cs_assert( str_contains( $data_reads[0], 'FROM `wp_' . $db->table . '` WHERE id = 42 LIMIT 2 FOR UPDATE' ), 'The collection primary row is the first transactional data-table read.' );
	foreach ( array( 'user', 'all' ) as $scope ) {
		$db     = cs_reset();
		$before = array( $db->records, $db->grants );
		$intent = 'all' === $scope ? array( 'scope' => 'all' ) : array(
			'scope'   => 'user',
			'user_id' => 11,
		);
		cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ) );
		cs_assert( $before[0] === $db->records && $before[1][3] === $db->grants[3] && $before[1][4] === $db->grants[4] && ! isset( $db->grants[1] ), 'Removal preserves all collection bytes and grants for other entity tuples.' );
		cs_assert( ( 'all' === $scope ? array( 11, 20 ) : array( 11 ) ) === $db->written_users, 'Captured grants alone are deleted in ascending recipient order.' );
		$writes = count( cs_writes( $db ) );
		cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ) );
		cs_assert( count( cs_writes( $db ) ) === $writes, 'Repeated named or bulk removal is an idempotent no-write success.' );
	}
	$db = cs_reset();
	cs_success(
		Free_Library_Sharing_Service::mutate(
			$kind,
			42,
			array(
				'scope'   => 'user',
				'user_id' => 999,
			),
			7
		)
	);
	cs_assert( array() === cs_writes( $db ) && ! isset( $db->calls['clock'] ), 'Missing named recipients cause no DML or date write.' );
	foreach ( array( 'rotate', 'revoke' ) as $action ) {
		$db     = cs_reset();
		$before = array( $db->records, $db->grants );
		cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array(), $action ), 7 ), true );
		$expected                      = $before[0];
		$expected[42]['sharing_token'] = 'rotate' === $action ? str_repeat( 'n', 32 ) : null;
		$expected[42]['date_modified'] = '2026-10-16 14:00:00';
		if ( 'item' === $kind ) {
			$expected[42]['content_revision'] = '10';
		}
		cs_assert( $expected === $db->records && $before[1] === $db->grants && 1 === count( cs_writes( $db ) ), 'An explicit private link action changes only its secret and modification timestamp.' );
	}
	$db                               = cs_reset();
	$db->records[42]['sharing_token'] = null;
	$db->records[42]['date_modified'] = '2026-10-16 14:00:00';
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array(), 'revoke' ), 7 ) );
	cs_assert( ( 'item' === $kind ? 0 : 1 ) === count( cs_writes( $db ) ) && null === $db->records[42]['sharing_token'], 'Already-null revocation retains the collection timestamp-write contract and the item pure no-op contract.' );
	foreach ( array( 'public', null ) as $visibility ) {
		foreach ( array( 'rotate', 'revoke' ) as $action ) {
			$db                            = cs_reset();
			$db->records[42]['visibility'] = $visibility;
			$before                        = array( $db->records, $db->grants );
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ), $action ), 7 ), 'collection_token_requires_private', 400, 'rolled_back' );
			cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_writes( $db ), 'Non-private token actions fail before any grant or token DML.' );
		}
		$db                            = cs_reset();
		$db->records[42]['visibility'] = $visibility;
		$before                        = $db->records;
		cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ) );
		cs_assert( $before === $db->records && ! isset( $db->calls['token'] ), 'Grant-only sharing preserves nullable/public metadata and never generates a secret automatically.' );
	}
	foreach ( array(
		array(),
		array( 'scope' => 'unknown' ),
		array(
			'scope'   => 'all',
			'user_id' => 1,
		),
		array( 'scope' => 'user' ),
		array(
			'scope'   => 'user',
			'user_id' => '11',
		),
		array(
			'scope'   => 'user',
			'user_id' => 0,
		),
		array(
			'scope'   => 'user',
			'user_id' => 11,
			'extra'   => 1,
		),
		array(
			'scope'    => 'share',
			'user_ids' => array(),
		),
		cs_share( array( 12, 11 ) ),
		cs_share( array( 11, 11 ) ),
		cs_share( array( '11' ) ),
		cs_share( array( 11.0 ) ),
		cs_share( array( true ) ),
		cs_share( array( -1 ) ),
		cs_share( array( 0 ) ),
		cs_share( array( 1 => 11 ) ),
		cs_share( range( 1, 201 ) ),
		cs_share( array(), 'unknown' ),
		array_replace( cs_share(), array( 'extra' => 1 ) ),
	) as $intent ) {
		$db = cs_reset();
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ) );
		cs_assert( array() === $db->events, 'Invalid or noncanonical internal intents cannot reach storage.' );
	}
	if ( 'collection' === $kind ) {
		$db = cs_reset();
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array(), 'create' ), 7 ) );
		cs_assert( array() === $db->events, 'Collection semantics retain their existing finite token-action set.' );
	}
	foreach ( array( 0, -1 ) as $id ) {
		$db = cs_reset();
		cs_error( Free_Library_Sharing_Service::mutate( $kind, $id, cs_share(), 7 ) );
		cs_assert( array() === $db->events, 'Nonpositive internal targets do not reach storage.' );
	}
	foreach ( array( 0, -1, 8 ) as $actor ) {
		$db = cs_reset();
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), $actor ), 'forbidden', 403 );
		cs_assert( array() === cs_controls( $db ), 'Invalid or mismatched current actors cannot own a transaction.' );
	}
	$db = cs_reset();
	unset( $db->records[42] );
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ), 'rest_collection_not_found', 404, 'rolled_back' );
	foreach ( array( false, null, 1, '1', array() ) as $policy ) {
		foreach ( array( cs_share(), cs_share( array( 11 ) ), cs_share( array(), 'rotate' ) ) as $intent ) {
			$db                           = cs_reset();
			$db->plan['result']['policy'] = $policy;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'forbidden', 403, 'rolled_back' );
			cs_assert( array() === cs_writes( $db ), 'Only exact true from the existing sharing helper grants authority.' );
		}
	}
	foreach ( array( 'id', 'author_id', 'item' === $kind ? 'content_revision' : 'bp_group_id', 'visibility', 'sharing_token', 'date_modified', 'unknown_column' ) as $field ) {
		$db                        = cs_reset();
		$db->records[42][ $field ] = in_array( $field, array( 'id', 'author_id', 'bp_group_id', 'content_revision' ), true ) ? '00' : new stdClass();
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ), 'db_error', 500, 'rolled_back' );
	}
	foreach ( array( 'visibility', 'sharing_token', 'date_modified' ) as $field ) {
		$db = cs_reset();
		unset( $db->records[42][ $field ] );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ), 'db_error', 500, 'rolled_back' );
	}
	$db = cs_reset();
	for ( $user = 1000; $user < 1201; ++$user ) {
		$db->grants[ $user ] = cs_grant( $user, $user );
	}
	$before = $db->grants;
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, array( 'scope' => 'all' ), 7 ), 'collection_sharing_scope_too_large', 409, 'rolled_back' );
	cs_assert( $before === $db->grants && array() === cs_writes( $db ), 'Oversized bulk removal refuses its finite 201-row observation without deleting any invitation.' );
	cs_success(
		Free_Library_Sharing_Service::mutate(
			$kind,
			42,
			array(
				'scope'   => 'user',
				'user_id' => 1000,
			),
			7
		)
	);
	cs_assert( ! isset( $db->grants[1000] ) && isset( $db->grants[1001] ), 'Named removal remains scoped even when total invitations exceed the bulk bound.' );
	$db     = cs_reset();
	$before = $db->grants;
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( range( 1000, 1199 ) ), 7 ) );
	cs_assert( 204 === count( $db->grants ) && $before[1] === $db->grants[1] && range( 1000, 1199 ) === $db->written_users, 'The admitted 200-recipient bound retains omitted grants and has no recipient existence requirement.' );

	foreach ( array( 'target', 'record_post', 'grants_before', 'grants_post' ) as $stage ) {
		foreach ( array( false, null, new stdClass(), array( 'not-list' => array() ), array( array( 'id' => '00' ) ) ) as $shape ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $shape;
			$before                       = array( $db->records, $db->grants );
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
			cs_assert( array( $db->records, $db->grants ) === $before, 'Malformed list boundaries cannot preserve a partial mutation.' );
		}
	}
	foreach ( array(
		array( 'id' => '01' ),
		array( 'id' => (string) PHP_INT_MAX . '0' ),
		array( 'user_id' => 0 ),
		array( 'user_id' => '00' ),
		array( 'entity_type' => 'item' === $kind ? 'collection' : 'item' ),
		array( 'entity_id' => '43' ),
		array( 'user_id' => '999' ),
		array( 'date_shared' => null ),
		array( 'unknown_column' => new stdClass() ),
	) as $changes ) {
		$db                                  = cs_reset();
		$db->plan['result']['grants_before'] = array( cs_grant( 1, 11, $changes ) );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array() === cs_writes( $db ), 'Invalid grant identity, tuple, recipient or native metadata is refused before writes.' );
	}
	foreach ( array(
		array( cs_grant( 1, 11 ), cs_grant( 2, 11 ) ),
		array( cs_grant( 1, 11 ), cs_grant( 1, 12 ) ),
	) as $duplicates ) {
		$db                                  = cs_reset();
		$db->plan['result']['grants_before'] = $duplicates;
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array() === cs_writes( $db ), 'Duplicate grant primary identities or recipients are not repaired or overwritten.' );
	}
	foreach ( array( 'record_drift', 'grant_drift', 'skip_insert', 'skip_delete', 'skip_update' ) as $fault ) {
		$db                 = cs_reset();
		$db->plan[ $fault ] = true;
		$intent             = 'skip_delete' === $fault ? array(
			'scope'   => 'user',
			'user_id' => 11,
		) : cs_share( array( 11, 12 ), 'skip_update' === $fault ? 'rotate' : 'none' );
		$before             = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before, 'Lying acknowledgements and exact collection/existing-grant postimage drift roll back the entire owned change.' );
	}
	foreach ( array(
		'date_shared'    => 'wrong timestamp',
		'id'             => '0',
		'entity_id'      => '43',
		'native_default' => new stdClass(),
	) as $field => $bad ) {
		$db                                = cs_reset();
		$db->plan['result']['grants_post'] = array( cs_grant( 5, 12, array( $field => $bad ) ) );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
	}
	foreach ( array( 'insert', 'delete', 'update' ) as $stage ) {
		$intent = 'delete' === $stage ? array(
			'scope'   => 'user',
			'user_id' => 11,
		) : cs_share( 'insert' === $stage ? array( 12 ) : array(), 'update' === $stage ? 'rotate' : 'none' );
		foreach ( array( false, null, true, '0', '1', 2, array() ) as $affected ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $affected;
			$before                       = array( $db->records, $db->grants );
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'db_error', 500, 'rolled_back' );
			cs_assert( array( $db->records, $db->grants ) === $before, 'Malformed or failed DML acknowledgements cannot become partial durable success.' );
		}
		if ( 'update' !== $stage || 'item' === $kind ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = 0;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'db_error', 500, 'rolled_back' );
		}
	}
	foreach ( array( null, false, 1, '', str_repeat( 'n', 31 ), str_repeat( 'n', 33 ), 'old synthetic token' ) as $token ) {
		$db                          = cs_reset();
		$db->plan['result']['token'] = $token;
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array(), 'rotate' ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array() === cs_writes( $db ), 'Malformed native tokens cannot reach DML.' );
	}
	$db                               = cs_reset();
	$db->records[42]['sharing_token'] = str_repeat( 'n', 32 );
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array(), 'rotate' ), 7 ), 'db_error', 500, 'rolled_back' );
	cs_assert( array() === cs_writes( $db ), 'The token boundary cannot silently reuse the previous 32-character secret.' );
	foreach ( array( null, false, 1, '' ) as $clock ) {
		$db                          = cs_reset();
		$db->plan['result']['clock'] = $clock;
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ), 'rotate' ), 7 ), 'db_error', 500, 'rolled_back' );
	}
	foreach ( array( 'records', 'grants' ) as $table ) {
		foreach ( array( null, '', 'MyISAM' ) as $engine ) {
			$db                                       = cs_reset();
			$db->plan['result'][ 'engine_' . $table ] = $engine;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ), 'collection_storage_unavailable', 503 );
			cs_assert( array() === cs_controls( $db ), 'Clean absent or nontransactional storage is refused before transaction controls.' );
		}
		foreach ( array( false, 0, array(), new stdClass() ) as $engine ) {
			$db                                       = cs_reset();
			$db->plan['result'][ 'engine_' . $table ] = $engine;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ) );
			cs_assert( array() === cs_controls( $db ), 'Malformed native engine metadata is a generic read-only failure.' );
		}
	}
	foreach ( array( 'index_records_PRIMARY', 'index_grants_PRIMARY', 'index_grants_entity_user' ) as $stage ) {
		$columns = 'index_grants_entity_user' === $stage ? array( 'entity_type', 'entity_id', 'user_id' ) : array( 'id' );
		$name    = 'index_grants_entity_user' === $stage ? 'entity_user' : 'PRIMARY';
		$valid   = array();
		foreach ( $columns as $position => $column ) {
			$valid[] = array(
				'Key_name'     => $name,
				'Column_name'  => $column,
				'Non_unique'   => '0',
				'Seq_in_index' => (string) ( $position + 1 ),
				'Sub_part'     => null,
			);
		}
		foreach ( array( array(), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Column_name' => 'wrong' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Non_unique' => '1' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Seq_in_index' => '9' ) ) ) ), array_replace( $valid, array( 0 => array_replace( $valid[0], array( 'Sub_part' => '1' ) ) ) ) ) as $index ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $index;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ), 'collection_storage_unavailable', 503 );
			cs_assert( array() === cs_controls( $db ), 'Structurally valid incompatible or missing exact indexes are read-only storage refusals.' );
		}
		foreach ( array( false, null, new stdClass(), array( 'not-list' => $valid[0] ), array( array( 'Column_name' => 'id' ) ), array( array_replace( $valid[0], array( 'Seq_in_index' => '01' ) ) ), array( array_replace( $valid[0], array( 'unknown' => new stdClass() ) ) ) ) as $index ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $index;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ) );
			cs_assert( array() === cs_controls( $db ), 'Malformed native index metadata remains a generic read-only failure.' );
		}
	}
	foreach ( array( 'active', 'unknown', 'autocommit', 'connection' ) as $case ) {
		$db = cs_reset();
		if ( 'active' === $case ) {
			$db->state['active']  = true;
			$db->state['foreign'] = true;
		} elseif ( 'unknown' === $case ) {
			$db->plan['unknown'] = array( 'initial' );
		} else {
			$db->plan['result'][ 'autocommit' === $case ? 'autocommit_initial' : 'connection_index_grants_entity_user' ] = 0;
		}
		$before = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ) );
		cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_controls( $db ), 'Borrowed, unknown and unverifiable sessions retain exact bytes without transaction controls.' );
	}
	foreach ( array( 'setup', 'session_token_setup', 'connection_setup', 'autocommit_setup' ) as $stage ) {
		$db                           = cs_reset();
		$db->plan['result'][ $stage ] = false;
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 ) );
		cs_assert( array() === cs_controls( $db ), 'Failed session setup cannot acquire transaction ownership.' );
	}
	foreach ( array( 'map_records', 'map_shared_access', 'prepare', 'engine_records', 'engine_grants', 'index_records_PRIMARY', 'index_grants_PRIMARY', 'index_grants_entity_user', 'setup', 'start', 'target', 'policy', 'grants_before', 'clock', 'token', 'insert', 'after_insert', 'delete', 'after_delete', 'update', 'after_update', 'record_post', 'grants_post', 'commit', 'rollback', 'restore_insert' ) as $stage ) {
		foreach ( array( 'diagnostic', 'throw' ) as $fault ) {
			$db                 = cs_reset();
			$db->plan[ $fault ] = array( $stage );
			$intent             = str_contains( $stage, 'delete' ) ? array(
				'scope'   => 'user',
				'user_id' => 11,
			) : cs_share( array( 11, 12 ), 'rotate' );
			if ( 'rollback' === $stage ) {
				$db->plan['result']['insert'] = false;
			}
			$result = Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 );
			cs_error( $result );
			if ( 'token' === $stage && 'throw' === $fault ) {
				cs_error( $result, 'db_error', 500, 'rolled_back' );
				cs_assert( array() === cs_writes( $db ) && 'old synthetic token' === $db->records[42]['sharing_token'], 'A thrown token-generation failure rolls back rotation without token or grant writes.' );
			}
			cs_assert( 0 === $db->state['foreign_controls'], 'Native and callback faults never justify control of foreign work.' );
		}
	}
	foreach ( array( 'prepare', 'map_records', 'map_shared_access', 'restore_insert' ) as $stage ) {
		foreach ( array( false, null, 1, array() ) as $shape ) {
			if ( 'restore_insert' === $stage && false === $shape ) {
				continue;
			}
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $shape;
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ) );
		}
	}
	foreach ( array( 'start', 'policy', 'clock', 'token', 'insert', 'delete', 'update', 'record_post', 'grants_post', 'commit', 'rollback' ) as $stage ) {
		foreach ( array( 'replace', 'swap_object', 'lose_token' ) as $fault ) {
			$db                 = cs_reset();
			$db->plan[ $fault ] = array( $stage );
			$intent             = 'delete' === $stage ? array(
				'scope'   => 'user',
				'user_id' => 11,
			) : cs_share( array( 11, 12 ), 'rotate' );
			if ( 'rollback' === $stage ) {
				$db->plan['result']['insert'] = false;
			}
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'db_error', 500, 'unverified' );
			cs_assert( 0 === $db->state['foreign_controls'] && 0 === $GLOBALS['wpdb']->state['foreign_controls'], 'Lost object, connection or token ownership never ends replacement or unknown work.' );
			if ( 'replace' === $fault && in_array( $stage, array( 'insert', 'delete', 'update' ), true ) ) {
				cs_assert( 'competitor retained' === $db->records[42]['sharing_token'] && 'competitor retained' === $db->grants[1]['unknown_column'] && isset( $db->grants[900] ) && ! in_array( 12, array_map( static fn( array $grant ): int => (int) $grant['user_id'], $db->grants ), true ), 'Each actual DML branch refuses replay on a new session and preserves competitor bytes.' );
			}
		}
	}
	foreach ( array( 'start', 'insert', 'grants_post', 'commit', 'rollback' ) as $stage ) {
		$db                  = cs_reset();
		$db->plan['unknown'] = array( $stage );
		if ( 'rollback' === $stage ) {
			$db->plan['result']['insert'] = false;
		}
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'unverified' );
	}
	foreach ( array( 'policy', 'clock', 'token', 'connection_clock', 'after_insert', 'record_post', 'grants_post' ) as $stage ) {
		$db                = cs_reset();
		$db->plan['actor'] = array( $stage );
		$before            = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ), 'rotate' ), 7 ), 'forbidden', 403, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before, 'Principal drift before commit returns no identity and rolls back the owned mutation.' );
	}
	$db                = cs_reset();
	$db->plan['actor'] = array( 'commit' );
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'unverified' );
	cs_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cs_controls( $db ) && 5 === count( $db->grants ), 'A replacement principal after proved commit receives no target identity or speculative rollback.' );
	foreach ( array( false, null, true, '0', 2, array() ) as $ack ) {
		$db                           = cs_reset();
		$db->plan['result']['commit'] = $ack;
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'unverified' );
		cs_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cs_controls( $db ), 'Lost commit acknowledgement is never relabeled as a later rollback.' );
	}

	$db                           = cs_reset();
	$before                       = array( $db->records, $db->grants );
	$db->plan['result']['commit'] = false;
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ), 'rotate' ), 7 ), 'db_error', 500, 'unverified' );
	$expected                      = $before[0];
	$expected[42]['sharing_token'] = str_repeat( 'n', 32 );
	$expected[42]['date_modified'] = '2026-10-16 14:00:00';
	if ( 'item' === $kind ) {
		$expected[42]['content_revision'] = '10';
	}
	cs_assert( $expected === $db->records && ! $db->state['active'] && null === $db->snapshot && 5 === count( $db->grants ) && 12 === (int) $db->grants[5]['user_id'], 'An acknowledgement lost after actual commit retains the exact committed token, revision and new grant, but returns no identity.' );
	foreach ( $before[1] as $id => $grant ) {
		cs_assert( $grant === $db->grants[ $id ], 'Lost commit acknowledgement never compensates or changes pre-existing invitation bytes.' );
	}
	cs_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === cs_controls( $db ), 'A lost committed acknowledgement issues no speculative rollback.' );

	$db                      = cs_reset();
	$db->last_error          = 'stale private diagnostic';
	$db->state['suppressed'] = true;
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ) );
	cs_assert( true === $db->state['suppressed'] && '' === $db->last_error, 'Fresh checked calls discard stale diagnostics and preserve the caller suppression setting.' );
	foreach ( array( 'start', 'rollback' ) as $stage ) {
		foreach ( array( false, null, true, '0', 2, array() ) as $ack ) {
			$db                           = cs_reset();
			$db->plan['result'][ $stage ] = $ack;
			if ( 'rollback' === $stage ) {
				$db->plan['result']['insert'] = false;
			}
			cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'rollback' === $stage ? 'unverified' : 'rolled_back' );
			cs_assert( 0 === $db->state['foreign_controls'], 'Malformed control acknowledgement is never success or authority to close foreign work.' );
		}
	}
	foreach ( array( 2, 3, 4 ) as $policy_call ) {
		$db                       = cs_reset();
		$db->plan['at']['policy'] = $policy_call;
		$db->plan['actor']        = array( 'policy' );
		$before                   = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 12 ), 'rotate' ), 7 ), 'forbidden', 403, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before, 'Fresh sharing-policy callbacks before each DML preserve the whole preimage on principal drift.' );
	}

	$db                                     = cs_reset();
	$db->plan['deny_after_grant_postimage'] = true;
	$before                                 = array( $db->records, $db->grants );
	cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ) ), 7 ), 'forbidden', 403, 'rolled_back' );
	cs_assert( ! empty( $db->state['grant_postimage_complete'] ) && ! empty( $db->state['postimage_policy_denied'] ) && array( $db->records, $db->grants ) === $before && array( 12 ) === $db->written_users && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === cs_controls( $db ), 'Policy denied only after the selected grant postimage completes prevents commit and restores exact preimages without an identity receipt.' );

	foreach ( array(
		cs_share( array( 12 ) ),
		array(
			'scope'   => 'user',
			'user_id' => 11,
		),
		array( 'scope' => 'all' ),
	) as $intent ) {
		$db                   = cs_reset();
		$db->state['active']  = true;
		$db->state['foreign'] = true;
		$before               = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ) );
		cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_controls( $db ) && array() === cs_writes( $db ), 'Grant-only and removal intents cannot control or change caller-owned work.' );
	}
	foreach ( array( 'after_insert', 'after_delete', 'grants_post' ) as $stage ) {
		$db                = cs_reset();
		$db->plan['actor'] = array( $stage );
		$intent            = 'after_delete' === $stage ? array(
			'scope'   => 'user',
			'user_id' => 11,
		) : cs_share( array( 12 ) );
		$before            = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( $kind, 42, $intent, 7 ), 'forbidden', 403, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before, 'Grant-only and removal principal drift restores exact metadata and invitation preimages.' );
	}
	$db                            = cs_reset();
	$db->plan['integer_postimage'] = true;
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ), 'rotate' ), 7 ), true );
	cs_assert( 2 === count( cs_writes( $db ) ), 'Native integer postimages normalize only known integer fields and retain full unknown metadata.' );
	$writes = cs_writes( $db );
	cs_assert( str_starts_with( $writes[0], 'item' === $kind ? 'UPDATE ' : 'INSERT INTO ' ) && str_starts_with( $writes[1], 'item' === $kind ? 'INSERT INTO ' : 'UPDATE ' ), 'Item tokens precede grants while collection grants precede their token write.' );
	$db = cs_reset();
	foreach ( array( 'id', 'author_id', 'item' === $kind ? 'content_revision' : 'bp_group_id' ) as $field ) {
		$db->records[42][ $field ] = (int) $db->records[42][ $field ];
	}
	foreach ( $db->grants as &$grant ) {
		foreach ( array( 'id', 'entity_id', 'user_id' ) as $field ) {
			$grant[ $field ] = (int) $grant[ $field ];
		}
	}
	unset( $grant );
	$before = $db->records;
	cs_success( Free_Library_Sharing_Service::mutate( $kind, 42, cs_share( array( 11, 12 ) ), 7 ) );
	cs_assert( $before === $db->records, 'Native integer initial rows retain exact metadata during grant-only sharing.' );
}

foreach ( array( 'collection', 'item' ) as $kind ) {
	cs_matrix( $kind );
}

/** Prove item-only action planning and revision semantics around the shared matrix. */
function cs_item_semantics(): void {
	$GLOBALS['cs_kind'] = 'item';
	foreach ( array( 'none', 'create', 'rotate', 'revoke' ) as $action ) {
		foreach ( array( null, '', 'old synthetic token' ) as $old ) {
			foreach ( array( array(), array( 12 ) ) as $users ) {
				$db                               = cs_reset();
				$db->records[42]['sharing_token'] = $old;
				$before                           = array( $db->records, $db->grants );
				$changed                          = 'rotate' === $action || ( 'create' === $action && ( null === $old || '' === $old ) ) || ( 'revoke' === $action && null !== $old && '' !== $old );
				cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( $users, $action ), 7 ), $changed );
				$expected = $before[0];
				if ( $changed ) {
					$expected[42]['sharing_token']    = 'revoke' === $action ? null : str_repeat( 'n', 32 );
					$expected[42]['date_modified']    = '2026-10-16 14:00:00';
					$expected[42]['content_revision'] = '10';
				}
				cs_assert( $expected === $db->records, 'Item action planning preserves the entire original row except its exact native token, timestamp and single revision increment.' );
				$expected_writes = ( $changed ? 1 : 0 ) + count( $users );
				cs_assert( count( cs_writes( $db ) ) === $expected_writes, 'Pure item no-ops never assign token metadata; missing grants alone receive DML.' );
				cs_assert( ( $db->calls['clock'] ?? 0 ) === ( $changed || array() !== $users ? 1 : 0 ), 'Only an actual link change or missing grant calls the native clock once.' );
				cs_assert( ( $db->calls['token'] ?? 0 ) === ( $changed && 'revoke' !== $action ? 1 : 0 ), 'Create generates only when absent, revoke never generates, and rotate generates a fresh secret.' );
				foreach ( $before[1] as $id => $grant ) {
					cs_assert( $grant === $db->grants[ $id ], 'Item link planning retains all prior full grant rows and unrelated scopes.' );
				}
				if ( array() !== $users ) {
					cs_assert( '2026-10-16 14:00:00' === $db->grants[5]['date_shared'], 'No-op link plus a missing grant timestamps only the new invitation.' );
				}
			}
		}
	}
	foreach ( array( 'public', null ) as $visibility ) {
		foreach ( array( array( 'create', 'old synthetic token' ), array( 'revoke', null ), array( 'revoke', '' ) ) as list( $action, $token ) ) {
			$db                               = cs_reset();
			$db->records[42]['visibility']    = $visibility;
			$db->records[42]['sharing_token'] = $token;
			$before                           = array( $db->records, $db->grants );
			cs_error( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array( 12 ), $action ), 7 ), 'item_token_requires_private', 400, 'rolled_back' );
			cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_writes( $db ), 'Requested non-private link actions fail before no-op planning or missing grant writes.' );
		}
	}
	foreach ( array( array( 'rotate', 'old synthetic token' ), array( 'revoke', 'old synthetic token' ), array( 'create', null ) ) as list( $action, $old ) ) {
		$db                                  = cs_reset();
		$db->records[42]['sharing_token']    = $old;
		$db->records[42]['content_revision'] = (string) PHP_INT_MAX;
		$before                              = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array( 12 ), $action ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before && array() === cs_writes( $db ) && ! isset( $db->calls['clock'] ) && ! isset( $db->calls['token'] ), 'An overflowing item revision refuses the whole intent before generators or writes.' );
	}
	$db                                  = cs_reset();
	$db->records[42]['content_revision'] = PHP_INT_MAX;
	$before                              = $db->records;
	cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array(), 'create' ), 7 ) );
	cs_assert( $before === $db->records && array() === cs_writes( $db ), 'A pure item no-op does not require a revision increment even at the maximum.' );
	foreach ( array( array( 'sharing_token' => 'wrong token' ), array( 'date_modified' => 'wrong date' ), array( 'content_revision' => '9' ), array( 'content_revision' => '11' ), array( 'unknown_column' => 'wrong metadata' ) ) as $changes ) {
		$db                         = cs_reset();
		$db->plan['update_changes'] = $changes;
		$before                     = array( $db->records, $db->grants );
		cs_error( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array( 12 ), 'rotate' ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants ) === $before, 'Exact item postimage proof rejects wrong token assignments, timestamps, revision counts and unknown metadata.' );
	}
	foreach ( array( -1, 0, '0', '00', '01', (string) PHP_INT_MAX . '0', true, null, 1.0 ) as $revision ) {
		$db                                  = cs_reset();
		$db->records[42]['content_revision'] = $revision;
		cs_error( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share(), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array() === cs_writes( $db ), 'Malformed or overflowed item revision input is refused before any sharing DML.' );
	}
	$db = cs_reset();
	unset( $db->records[42]['content_revision'] );
	cs_error( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share(), 7 ), 'db_error', 500, 'rolled_back' );
	$db     = cs_reset();
	$intent = Free_Library_Sharing_Input::share(
		array(
			'create_token' => true,
			'rotate_token' => true,
			'revoke_token' => true,
		),
		'item'
	);
	cs_assert( cs_share( array(), 'revoke' ) === $intent, 'The actual input parser collapses conflicting requested link flags into one revoke action.' );
	cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, $intent, 7 ), true );
	cs_assert( null === $db->records[42]['sharing_token'] && ! isset( $db->calls['token'] ) && 1 === count( cs_writes( $db ) ), 'The owner receives one revoke action and performs no contradictory token generation.' );
}

/**
 * Require the explicit group-item link refusal envelope.
 *
 * @param mixed  $result Result under test.
 * @param string $message Assertion explanation.
 * @return void
 */
function cs_assert_group_item_link_forbidden( mixed $result, string $message ): void {
	cs_assert(
		$result instanceof WP_Error
		&& 'free_library_group_item_link_forbidden' === $result->code
		&& 'Only editors can create a secret link for an item in a group collection.' === $result->message
		&& 403 === ( $result->data['status'] ?? null )
		&& 'rolled_back' === ( $result->data['transaction_outcome'] ?? null )
		&& ! array_diff( array_keys( $result->data ), array( 'status', 'transaction_outcome' ) ),
		$message
	);
}

/**
 * Prove editor-only secret-link issuance on group items without changing narrower actions.
 *
 * @return void
 */
function cs_group_item_secret_link_semantics(): void {
	$GLOBALS['cs_kind'] = 'item';
	foreach ( array( 'create', 'rotate' ) as $action ) {
		$db                            = cs_reset();
		$db->state['issue_allowed']    = false;
		$db->records[42]['sharing_token'] = 'group item token';
		$before                        = array( $db->records, $db->grants );
		$result                        = Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array(), $action ), 7 );
		cs_assert_group_item_link_forbidden( $result, 'A non-editor group item owner cannot ' . $action . ' a secret link.' );
		cs_assert( array( $db->records, $db->grants ) === $before && 'group item token' === $db->records[42]['sharing_token'] && array() === cs_writes( $db ) && ! isset( $db->calls['token'] ) && ! isset( $db->calls['clock'] ), 'A refused group item link action preserves the stored token and writes nothing.' );
	}
	$db                         = cs_reset();
	$db->state['issue_allowed'] = false;
	$db->records[42]['sharing_token'] = 'group item token';
	cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array(), 'revoke' ), 7 ), true );
	cs_assert( null === $db->records[42]['sharing_token'] && ! isset( $db->calls['issue_policy'] ), 'A group item member may revoke an existing secret link without consulting the issuance predicate.' );
	$db                         = cs_reset();
	$db->state['issue_allowed'] = false;
	cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array( 12 ), 'none' ), 7 ) );
	cs_assert( isset( $db->grants[5] ) && 12 === (int) $db->grants[5]['user_id'] && ! isset( $db->calls['issue_policy'] ), 'A group item member may still share with named users without issuing a link.' );
	$db                         = cs_reset();
	$db->state['issue_allowed'] = false;
	cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array(), 'none' ), 7 ) );
	cs_assert( array() === cs_writes( $db ) && ! isset( $db->calls['issue_policy'] ), 'The action-free none path never consults the issuance predicate.' );
	$db                         = cs_reset();
	$db->state['issue_allowed'] = false;
	$before                     = array( $db->records, $db->grants );
	$result                     = Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array( 12 ), 'create' ), 7 );
	cs_assert_group_item_link_forbidden( $result, 'A combined named-user and create-link request is refused whole for a non-editor.' );
	cs_assert( array( $db->records, $db->grants ) === $before && array() === $db->written_users && array() === cs_writes( $db ) && ! isset( $db->calls['clock'] ), 'A combined refused request writes no invitation or link metadata.' );
	foreach ( array( array( 'create', null ), array( 'rotate', 'old synthetic token' ) ) as list( $action, $old ) ) {
		$db                                  = cs_reset();
		$db->state['issue_allowed']          = true;
		$db->records[42]['sharing_token']    = $old;
		$before                              = array( $db->records, $db->grants );
		$changed                             = 'create' === $action || ! empty( $old );
		cs_success( Free_Library_Sharing_Service::mutate( 'item', 42, cs_share( array(), $action ), 7 ), $changed );
		cs_assert( isset( $db->calls['issue_policy'] ) && 'old synthetic token' !== $db->records[42]['sharing_token'], 'An editor may ' . $action . ' an item secret link through the issuance predicate.' );
	}
	$GLOBALS['cs_kind']         = 'collection';
	$db                         = cs_reset();
	$db->state['issue_allowed'] = false;
	cs_success( Free_Library_Sharing_Service::mutate( 'collection', 42, cs_share( array(), 'rotate' ), 7 ) );
	cs_assert( str_repeat( 'n', 32 ) === $db->records[42]['sharing_token'] && ! isset( $db->calls['issue_policy'] ), 'Collections retain their own secret-link mutation authority.' );
	$GLOBALS['cs_kind'] = 'item';
}

cs_group_item_secret_link_semantics();

$permission_fixture = proc_open(
	array( PHP_BINARY, __DIR__ . '/fixtures/sharing/item-secret-link-permissions.php' ),
	array(
		0 => array( 'pipe', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	),
	$permission_pipes,
	dirname( __DIR__ ),
	null,
	array( 'bypass_shell' => true )
);
cs_assert( is_resource( $permission_fixture ), 'The production item secret-link permission fixture starts.' );
fclose( $permission_pipes[0] );
$permission_stdout = stream_get_contents( $permission_pipes[1] );
$permission_stderr = stream_get_contents( $permission_pipes[2] );
fclose( $permission_pipes[1] );
fclose( $permission_pipes[2] );
$permission_exit = proc_close( $permission_fixture );
cs_assert( 0 === $permission_exit && '' === $permission_stderr && 'item secret-link permissions passed' === trim( (string) $permission_stdout ), 'The production predicate permits only editors and administrators for group items and preserves personal-item owner issuance.' );

foreach ( array( 'item', 'collection' ) as $cs_kind ) {
	foreach ( array( 'map_notifications', 'engine_notifications', 'index_notifications_PRIMARY' ) as $stage ) {
		$db       = cs_reset();
		$db->plan = array( 'diagnostic' => array( $stage ) );
		cs_error( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500 );
		cs_assert( array() === cs_controls( $db ) && array() === $db->notifications, 'Outbox admission failures precede transaction ownership and writes.' );
	}
	$db       = cs_reset();
	$db->plan = array( 'result' => array( 'engine_notifications' => 'MyISAM' ) );
	cs_error( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ), $cs_kind . '_storage_unavailable', 503 );
	cs_assert( array() === cs_controls( $db ), 'Nontransactional outbox storage is refused before START.' );
	$db = cs_reset();
	cs_success( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array(), 'rotate' ), 7 ), true );
	cs_assert( array() === $db->notifications && ! isset( $db->calls['kick'] ), 'Token-only operations create no event.' );
	$db = cs_reset();
	cs_success(
		Free_Library_Sharing_Service::mutate(
			$cs_kind,
			42,
			array(
				'scope'   => 'user',
				'user_id' => 11,
			),
			7
		)
	);
	cs_assert( array() === $db->notifications && ! isset( $db->calls['kick'] ), 'Removal creates no event.' );
	$db = cs_reset();
	cs_success( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 7, 11, 12 ) ), 7 ) );
	cs_assert( 1 === count( $db->notifications ) && isset( $db->notifications[6] ) && '12' === $db->grants[6]['user_id'], 'Only the new non-self grant creates its exact incarnation event.' );
	cs_assert( 1 === ( $db->calls['kick'] ?? 0 ), 'One postcommit kick serves the committed batch.' );
	$db->calls = array();
	cs_success( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 7, 11, 12 ) ), 7 ) );
	cs_assert( 1 === count( $db->notifications ) && ! isset( $db->calls['kick'] ), 'Repeats never replay an existing or historical invitation.' );
	$db->calls = array();
	cs_success(
		Free_Library_Sharing_Service::mutate(
			$cs_kind,
			42,
			array(
				'scope'   => 'user',
				'user_id' => 12,
			),
			7
		)
	);
	$db->calls = array();
	cs_success( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ) );
	cs_assert( isset( $db->notifications[7] ) && 2 === count( $db->notifications ), 'A regrant in the same second receives a fresh ID and event.' );
	foreach ( array( array( 'result' => array( 'enqueue' => false ) ), array( 'skip_enqueue' => true ), array( 'result' => array( 'outbox_post' => array() ) ), array( 'diagnostic' => array( 'outbox_post' ) ), array( 'throw' => array( 'enqueue' ) ) ) as $plan ) {
		$db       = cs_reset();
		$db->plan = $plan;
		$before   = array( $db->records, $db->grants, $db->notifications );
		cs_error( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'rolled_back' );
		cs_assert( array( $db->records, $db->grants, $db->notifications ) === $before && ! isset( $db->calls['kick'] ), 'Outbox failure rolls back both tables before any scheduling.' );
	}
	$db       = cs_reset();
	$db->plan = array( 'throw' => array( 'kick' ) );
	cs_success( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ) );
	cs_assert( 1 === count( $db->notifications ), 'A thrown postcommit kick retains a successful grant and durable event.' );
	$db       = cs_reset();
	$db->plan = array( 'result' => array( 'commit' => false ) );
	cs_error( Free_Library_Sharing_Service::mutate( $cs_kind, 42, cs_share( array( 12 ) ), 7 ), 'db_error', 500, 'unverified' );
	cs_assert( ! isset( $db->calls['kick'] ), 'Uncertain COMMIT cannot trigger a wakeup or outbound action.' );
}
$cs_kind = 'item';
cs_item_semantics();
foreach ( array( '', 'items', 'unknown', 'COLLECTION' ) as $kind ) {
	$db     = cs_reset();
	$result = Free_Library_Sharing_Service::mutate( $kind, 42, cs_share(), 7 );
	cs_assert( $result instanceof WP_Error && 'db_error' === $result->code && 'The sharing could not be updated.' === $result->message && array( 'status' => 500 ) === $result->data && array() === $db->events && array() === $db->calls, 'Unknown internal entity kinds return only the fixed neutral error before any database effects.' );
}
cs_assert( empty( $GLOBALS['cs_protocol_failures'] ), 'No production error catch masked a fake-protocol assertion failure.' );
echo "Shared sharing behavioral regression passed.\n";
