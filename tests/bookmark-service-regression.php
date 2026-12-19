<?php
/**
 * Disposable behavioral proof for the finite bookmark storage owner.
 *
 * These stubs do not establish native SQL or concurrent-connection behavior.
 *
 * @package FreeLibrary
 */

// phpcs:disable PEAR.NamingConventions.ValidClassName.StartWithCapital, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, WordPress.Files.FileName, WordPress.NamingConventions.ValidFunctionName, WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidVariableName, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated executable fixture retains native WordPress names and direct storage assertions.

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal error value. */
class WP_Error {
	/** Error code.
	 *
	 * @var string
	 */
	public string $code;
	/** Neutral message.
	 *
	 * @var string
	 */
	public string $message;
	/** Error data.
	 *
	 * @var array
	 */
	public array $data;

	/**
	 * Construct a stub error.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( string $code, string $message, array $data ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** Return finite error data.
	 *
	 * @return array
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Identify an error value.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Pass through untranslated fixture text.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native WordPress signature.
	return $text;
}

/** In-memory connection with explicit fault controls and query history. */
class wpdb {
	/** Users table.
	 *
	 * @var string
	 */
	public string $users = 'wp_users';
	/** Usermeta table.
	 *
	 * @var string
	 */
	public string $usermeta = 'wp_usermeta';
	/** Last database diagnostic.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/** Diagnostic suppression state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/** Native transaction state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/** Session autocommit admission value.
	 *
	 * @var mixed
	 */
	public mixed $autocommit = '1';
	/** Engine admission responses.
	 *
	 * @var array
	 */
	public array $engines = array(
		'wp_users'    => 'InnoDB',
		'wp_usermeta' => 'InnoDB',
	);
	/** Bookmark metadata rows.
	 *
	 * @var array
	 */
	public array $rows = array();
	/** Unrelated metadata preservation witness.
	 *
	 * @var array
	 */
	public array $other = array( 'unrelated' => 'preserved' );
	/** Executed query and metadata events.
	 *
	 * @var array
	 */
	public array $events = array();
	/** Scenario fault settings.
	 *
	 * @var array
	 */
	public array $faults = array();
	/** Rollback preimage.
	 *
	 * @var array|null
	 */
	public ?array $snapshot = null;
	/** State probe sequence.
	 *
	 * @var int
	 */
	public int $probes = 0;
	/** Metadata read sequence.
	 *
	 * @var int
	 */
	public int $reads = 0;
	/** Current probe fault state.
	 *
	 * @var bool
	 */
	public bool $unknown_probe = false;
	/** Users-row existence.
	 *
	 * @var bool
	 */
	public bool $user_exists = true;
	/** Prepared private-key DML behavior.
	 *
	 * @var string
	 */
	public string $write_mode = 'normal';
	/** Private-key DML attempt count.
	 *
	 * @var int
	 */
	public int $writes = 0;
	/** WordPress metadata cache witness.
	 *
	 * @var array
	 */
	public array $cache = array();

	/** Current session-local ownership token.
	 *
	 * @var string|null
	 */
	public ?string $token = null;
	/** Prepared statements and their bound arguments.
	 *
	 * @var array
	 */
	public array $prepared = array();
	/** Semantic transaction checkpoint for fault injection.
	 *
	 * @var string
	 */
	public string $phase = 'admission';
	/** Applied DML branches, distinct from attempted statements.
	 *
	 * @var array
	 */
	public array $applied = array();
	/** Observed replacement sessions.
	 *
	 * @var int
	 */
	public int $session_changes = 0;

	/**
	 * Retain the previous diagnostic mode.
	 *
	 * @param bool $value New mode.
	 * @return bool
	 */
	public function suppress_errors( bool $value ): bool {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		return $previous;
	}

	/**
	 * Prepare only the placeholders consumed by this owner.
	 *
	 * @param string $sql Query.
	 * @param mixed  ...$args Arguments.
	 * @return string|false
	 */
	public function prepare( string $sql, mixed ...$args ): string|false {
		if ( isset( $this->faults['prepare'] ) || ( ! empty( $this->faults['prepare_dml'] ) && 1 === preg_match( '/^(INSERT INTO|UPDATE|DELETE FROM) /', $sql ) ) ) {
			return false;
		}
		$index                       = 0;
		$prepared                    = preg_replace_callback(
			'/%[ids]/',
			static function ( array $placeholder ) use ( &$index, $args ): string {
				$value = $args[ $index++ ];
				if ( '%i' === $placeholder[0] ) {
					return '`' . $value . '`';
				}
				return '%d' === $placeholder[0] ? (string) $value : "'" . str_replace( "'", "''", (string) $value ) . "'";
			},
			$sql
		);
		$this->prepared[ $prepared ] = array( $sql, $args );
		return $prepared;
	}

	/**
	 * Model controls and the production savepoint state probe.
	 *
	 * @throws RuntimeException For injected control failures or unexpected SQL.
	 *
	 * @param string $sql Query.
	 * @return mixed
	 */
	public function query( string $sql ): mixed {
		$this->events[]   = $sql;
		$this->last_error = '';
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			++$this->probes;
			$this->unknown_probe = in_array( $this->phase, $this->faults['unknown_phases'] ?? array(), true );
			if ( $this->unknown_probe ) {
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
		if ( str_starts_with( $sql, 'SET @free_library_bookmark_owner = ' ) ) {
			$this->phase = 'setup';
			$mode        = $this->faults['setup'] ?? 'normal';
			if ( 'throw' === $mode ) {
				throw new RuntimeException( 'Private setup failure.' );
			}
			if ( 'false' === $mode ) {
				return false;
			}
			$this->token = $this->prepared[ $sql ][1][0];
			if ( 'session_loss' === $mode ) {
				$this->reconnect();
			} elseif ( 'diagnostic' === $mode ) {
				$this->last_error = 'private setup diagnostic';
			} elseif ( 'active' === $mode ) {
				$this->active = true;
			}
			return array_key_exists( 'setup_result', $this->faults ) ? $this->faults['setup_result'] : 0;
		}
		if ( 1 === preg_match( '/^(INSERT INTO|UPDATE|DELETE FROM) /', $sql ) ) {
			return $this->write( $sql );
		}
		$name = match ( $sql ) {
			'START TRANSACTION' => 'start',
			'COMMIT AND NO CHAIN NO RELEASE' => 'commit',
			'ROLLBACK AND NO CHAIN NO RELEASE' => 'rollback',
			default => throw new RuntimeException( 'Unexpected SQL control.' ),
		};
		$this->phase = $name;
		$mode        = $this->faults[ $name ] ?? 'normal';
		if ( 'session_loss' === $mode ) {
			$this->reconnect( array( 101, 103 ) );
		}
		if ( 'start' === $name && ! in_array( $mode, array( 'false_idle', 'throw_idle' ), true ) ) {
			$this->snapshot = $this->rows;
			$this->active   = true;
		} elseif ( 'start' !== $name && ! in_array( $mode, array( 'false_active', 'throw_active', 'success_active' ), true ) ) {
			if ( 'rollback' === $name && null !== $this->snapshot ) {
				$this->rows = $this->snapshot;
			}
			$this->snapshot = null;
			$this->active   = false;
		}
		if ( str_starts_with( $mode, 'throw_' ) ) {
			throw new RuntimeException( 'Private storage exception.' );
		}
		if ( str_starts_with( $mode, 'false_' ) ) {
			return false;
		}
		if ( 'diagnostic' === $mode ) {
			$this->last_error = 'private diagnostic';
		}
		return 0;
	}

	/**
	 * Replace a session, rolling back its pending bytes before a competitor commits.
	 *
	 * @param array|null $competitor New committed IDs, if any.
	 * @return void
	 */
	public function reconnect( ?array $competitor = null ): void {
		if ( null !== $this->snapshot ) {
			$this->rows = $this->snapshot;
		}
		$this->active   = false;
		$this->snapshot = null;
		$this->token    = null;
		++$this->session_changes;
		if ( null !== $competitor ) {
			$this->rows = array(
				array(
					'umeta_id'   => '12',
					'meta_value' => serialize( $competitor ),
				),
			);
		}
	}

	/**
	 * Model prepared INSERT/UPDATE/DELETE, including the session predicate.
	 *
	 * @param string $sql Prepared statement.
	 * @return mixed Native affected count or an injected invalid result.
	 * @throws RuntimeException For an injected storage failure.
	 */
	private function write( string $sql ): mixed {
		bookmark_assert( $this->suppressed && ! isset( $this->cache[7] ), 'Writes suppress diagnostics and invalidate stale cache first.' );
		++$this->writes;
		$this->phase = 'write';
		$mode        = $this->write_mode;
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'Private DML failure.' );
		}
		if ( 'false' === $mode ) {
			return false;
		}
		if ( 'session_loss' === $mode ) {
			$this->reconnect( array( 101, 103 ) );
		} elseif ( 'guard_wrong' === $mode ) {
			$this->token = 'different session token';
		} elseif ( 'guard_missing' === $mode ) {
			$this->token = null;
		}
		list( $template, $args ) = $this->prepared[ $sql ];
		$insert                  = str_starts_with( $template, 'INSERT INTO ' );
		$erase                   = str_starts_with( $template, 'DELETE FROM ' );
		$table                   = $args[0];
		$user                    = $insert || $erase ? $args[1] : $args[2];
		$key                     = $insert || $erase ? $args[2] : $args[3];
		$raw                     = $erase ? null : ( $insert ? $args[3] : $args[1] );
		bookmark_assert( $this->usermeta === $table && 7 === $user && '_free_library_bookmarks' === $key, 'Only the supplied principal and private key reach DML.' );
		$guarded = str_contains( $template, '@free_library_bookmark_owner = %s' );
		if ( $guarded && $args[ array_key_last( $args ) ] !== $this->token ) {
			return 0;
		}
		if ( 'mismatch' === $mode ) {
			return 1;
		}
		$affected = $insert ? 1 : count( $this->rows );
		if ( $insert ) {
			$this->rows[] = array(
				'umeta_id'   => '12',
				'meta_value' => $raw,
			);
		} elseif ( $erase ) {
			$this->rows = array();
		} else {
			foreach ( $this->rows as &$row ) {
				$row['meta_value'] = $raw;
			}
			unset( $row );
		}
		$this->applied[] = $erase ? 'delete' : ( $insert ? 'insert' : 'update' );
		$this->cache[7]  = 'provisional cached state';
		if ( 'diagnostic' === $mode ) {
			$this->last_error = 'private DML diagnostic';
		}
		if ( array_key_exists( 'write_result', $this->faults ) ) {
			return $this->faults['write_result'];
		}
		return $affected;
	}

	/**
	 * Provide the actual state probe's expected idle diagnostic.
	 *
	 * @param string $sql Query.
	 * @param string $output Output format.
	 * @return array
	 */
	public function get_row( string $sql, string $output ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native wpdb signature.
		return array( 'Code' => 1305 );
	}

	/**
	 * Return only supported admission scalars.
	 *
	 * @param string $sql Query.
	 * @return mixed
	 */
	public function get_var( string $sql ): mixed {
		$this->events[] = $sql;
		if ( isset( $this->faults['get_var'] ) ) {
			$this->last_error = 'private scalar diagnostic';
		}
		if ( 'SELECT @free_library_bookmark_owner' === $sql ) {
			if ( in_array( $this->phase, $this->faults['token_diagnostics'] ?? array(), true ) ) {
				$this->last_error = 'private owner diagnostic';
			}
			if ( in_array( $this->phase, $this->faults['lose_token_at'] ?? array(), true ) ) {
				$this->reconnect( array( 101, 103 ) );
			}
			if ( array_key_exists( $this->phase, $this->faults['token_shapes'] ?? array() ) ) {
				return $this->faults['token_shapes'][ $this->phase ];
			}
			return $this->token;
		}
		if ( str_contains( $sql, '@@SESSION.autocommit' ) ) {
			return 'setup' === $this->phase ? ( $this->faults['autocommit_setup'] ?? $this->autocommit ) : $this->autocommit;
		}
		foreach ( $this->engines as $table => $engine ) {
			if ( str_contains( $sql, "'" . $table . "'" ) ) {
				return $engine;
			}
		}
		return null;
	}

	/**
	 * Read current rows, with faults independent from diagnostics.
	 *
	 * @throws RuntimeException For injected read failure.
	 *
	 * @param string $sql Query.
	 * @param string $output Output format.
	 * @return mixed
	 */
	public function get_results( string $sql, string $output ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Native wpdb signature.
		$this->events[] = $sql;
		if ( str_contains( $sql, 'SELECT ID ' ) ) {
			if ( isset( $this->faults['user_read'] ) ) {
				$this->last_error = 'private user read failure';
			}
			return $this->user_exists ? array( array( 'ID' => '7' ) ) : array();
		}
		++$this->reads;
		if ( in_array( $this->reads, $this->faults['read_diagnostics'] ?? array(), true ) ) {
			$this->last_error = 'private metadata read failure';
		}
		if ( isset( $this->faults['throw_reads'] ) ) {
			throw new RuntimeException( 'Private read exception.' );
		}
		if ( array_key_exists( $this->reads, $this->faults['read_shapes'] ?? array() ) ) {
			return $this->faults['read_shapes'][ $this->reads ];
		}
		return array_slice( $this->rows, 0, 2 );
	}
}

/**
 * Delete a cache entry; false is a legitimate cache miss.
 *
 * @param int    $user_id Principal.
 * @param string $group Cache group.
 * @return bool
 */
function wp_cache_delete( int $user_id, string $group ): bool {
	global $wpdb;
	$wpdb->events[] = 'cache:' . $user_id . ':' . $group;
	unset( $wpdb->cache[ $user_id ] );
	return false;
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-bookmark-service.php';

/**
 * Stop on the first failed behavioral invariant.
 *
 * @throws RuntimeException When an invariant fails.
 *
 * @param bool   $condition Required predicate.
 * @param string $message Invariant.
 * @return void
 */
function bookmark_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI fixture assertion, no HTML output.
	}
}

/**
 * Start one independent disposable scenario.
 *
 * @param array|null $ids Initial IDs or absent state.
 * @return wpdb
 */
function bookmark_reset( ?array $ids = null ): wpdb {
	global $wpdb;
	$wpdb = new wpdb();
	if ( null !== $ids ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Existing fixture metadata.
		$wpdb->rows = array(
			array(
				'umeta_id'   => '12',
				'meta_value' => serialize( $ids ),
			),
		);
	}
	$wpdb->cache[7] = 'stale prior state';
	return $wpdb;
}

/**
 * Verify a finite error and optional unverified outcome, with no leaked details.
 *
 * @param mixed $result Operation result.
 * @param bool  $uncertain Require unverified outcome.
 * @return void
 */
function bookmark_error( mixed $result, bool $uncertain = false ): void {
	bookmark_assert( is_wp_error( $result ), 'Expected finite storage error.' );
	bookmark_assert( 'bookmark_storage_unavailable' === $result->code && 500 === $result->data['status'], 'Stable neutral error contract.' );
	bookmark_assert( ! str_contains( $result->message, 'private' ), 'No diagnostic leak.' );
	if ( $uncertain ) {
		bookmark_assert( 'unverified' === ( $result->data['transaction_outcome'] ?? null ), 'Uncertain completion is explicit.' );
	}
}

/**
 * Return transaction controls excluding the passive state probe.
 *
 * @param wpdb $db Fixture connection.
 * @return array
 */
function bookmark_controls( wpdb $db ): array {
	return array_values( array_filter( $db->events, static fn( string $event ): bool => in_array( $event, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
}

$db = bookmark_reset();
bookmark_assert( array() === Free_Library_Bookmark_Service::read_ids( 7 ), 'Healthy absence is empty.' );
bookmark_assert( array() === bookmark_controls( $db ) && array() === $db->rows && 0 === $db->probes, 'Read paths have no transaction probe or persistent mutation.' );
$db = bookmark_reset( array( '04', -8, '-8', '+3', 0, '000', 4, PHP_INT_MAX ) );
bookmark_assert( array( 4, 8, 3, PHP_INT_MAX ) === Free_Library_Bookmark_Service::read_ids( 7 ), 'Legacy IDs normalize, deduplicate and preserve order.' );

foreach ( array( false, 2.0, array( 1 ), new stdClass(), PHP_INT_MIN, (string) PHP_INT_MIN, (string) PHP_INT_MAX . '0', '1.5', 'no', null ) as $bad ) {
	$db = bookmark_reset( array( 3, $bad ) );
	bookmark_error( Free_Library_Bookmark_Service::read_ids( 7 ) );
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
	bookmark_assert( 0 === $db->writes, 'Malformed values are retained, never overwritten.' );
}
foreach ( array( 'not serialized', 'a:0:{}junk', 'b:0;', 'O:8:"stdClass":0:{}', 'a:1:{i:0;i:3;', 'a:1:{s:1:"0";i:3;}' ) as $raw ) {
	$db       = bookmark_reset();
	$db->rows = array(
		array(
			'umeta_id'   => '12',
			'meta_value' => $raw,
		),
	);
	$handler  = static function (): bool {
		throw new RuntimeException( 'Existing handler must not receive decode warnings.' );
	};
	set_error_handler( $handler ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Verify restoration of the installed handler.
	bookmark_error( Free_Library_Bookmark_Service::read_ids( 7 ) );
	$previous = set_error_handler( static fn(): bool => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Inspect the restored fixture handler.
	restore_error_handler();
	restore_error_handler();
	bookmark_assert( $previous === $handler, 'The pre-existing error handler is preserved.' );
}
foreach ( array(
	null,
	false,
	new stdClass(),
	array( 'wrong' => array() ),
	array(
		array(
			'umeta_id'   => '0',
			'meta_value' => 'a:0:{}',
		),
	),
	array(
		array(
			'umeta_id'   => '12',
			'meta_value' => null,
		),
	),
) as $shape ) {
	$db                           = bookmark_reset();
	$db->faults['read_shapes'][1] = $shape;
	bookmark_error( Free_Library_Bookmark_Service::read_ids( 7 ) );
}
$db         = bookmark_reset( array( 3 ) );
$db->rows[] = $db->rows[0];
bookmark_error( Free_Library_Bookmark_Service::read_ids( 7 ) );
bookmark_error( Free_Library_Bookmark_Service::erase( 7 ) );
bookmark_assert( 0 === $db->writes && 2 === count( $db->rows ), 'Duplicate rows are not repaired or erased.' );
foreach ( array( 'read_diagnostics', 'throw_reads', 'prepare' ) as $fault ) {
	$db                   = bookmark_reset();
	$db->faults[ $fault ] = 'read_diagnostics' === $fault ? array( 1 ) : true;
	bookmark_error( Free_Library_Bookmark_Service::read_ids( 7 ) );
}

$db = bookmark_reset( array( 3, 9 ) );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 4, true ), 'Add succeeds after checked commit.' );
bookmark_assert( array( 3, 9, 4 ) === Free_Library_Bookmark_Service::read_ids( 7 ), 'Add preserves unrelated IDs and order.' );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 4, true ) && 1 === $db->writes, 'Repeated add is a no-write success.' );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 3, false ), 'Remove succeeds.' );
bookmark_assert( array( 9, 4 ) === Free_Library_Bookmark_Service::read_ids( 7 ), 'Remove preserves other IDs.' );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 3, false ) && 2 === $db->writes, 'Repeated remove is a no-write success.' );
bookmark_assert( array( 'unrelated' => 'preserved' ) === $db->other && ! $db->active && ! isset( $db->cache[7] ), 'Owned completion preserves other metadata, ends work and invalidates cache.' );
$db = bookmark_reset( array( '03', -9, 3 ) );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 3, true ) && 1 === $db->writes, 'A desired legacy state is canonicalized by checked private-key DML.' );
bookmark_assert( 'a:2:{i:0;i:3;i:1;i:9;}' === $db->rows[0]['meta_value'], 'Writes persist canonical serialized integer arrays.' );
$db = bookmark_reset();
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 3, false ) && 0 === $db->writes, 'Absent removal is idempotent without creating metadata.' );
bookmark_assert( true === Free_Library_Bookmark_Service::erase( 7 ) && 0 === $db->writes, 'Absent erasure is idempotent.' );
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 3, true ) && 1 === $db->writes, 'Absent add creates canonical metadata.' );
bookmark_assert( true === Free_Library_Bookmark_Service::erase( 7 ) && array() === $db->rows && 2 === $db->writes, 'Erasure requires absence and preserves unrelated metadata.' );

foreach ( array( 'false', 'mismatch', 'diagnostic', 'throw' ) as $mode ) {
	foreach ( array( false, true ) as $erase ) {
		$db             = bookmark_reset( array( 3 ) );
		$db->write_mode = $mode;
		$preimage       = $db->rows;
		bookmark_error( $erase ? Free_Library_Bookmark_Service::erase( 7 ) : Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
		bookmark_assert( $preimage === $db->rows && ! $db->active && ! isset( $db->cache[7] ), 'Failed metadata mutation rolls back and invalidates cached provisional state.' );
	}
}
foreach ( array( false, 0, '1', true, null, array(), new stdClass(), 2 ) as $result ) {
	$db                         = bookmark_reset( array( 3 ) );
	$db->faults['write_result'] = $result;
	$preimage                   = $db->rows;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
	bookmark_assert( $preimage === $db->rows && ! $db->active, 'Only exact integer one can establish a changed write.' );
}
$db                             = bookmark_reset( array( 3 ) );
$db->faults['read_diagnostics'] = array( 2 );
bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
bookmark_assert( array( 3 ) === Free_Library_Bookmark_Service::read_ids( 7 ), 'Failed postread restores the preimage.' );

foreach ( array( 'active', 'unknown', 'autocommit', 'engine', 'scalar_error', 'missing_user', 'user_error' ) as $fault ) {
	$db = bookmark_reset( array( 3 ) );
	match ( $fault ) {
		'active' => $db->active                    = true,
		'unknown' => $db->faults['unknown_phases'] = array( 'admission' ),
		'autocommit' => $db->autocommit            = '0',
		'engine' => $db->engines['wp_usermeta']    = 'MyISAM',
		'scalar_error' => $db->faults['get_var']   = true,
		'missing_user' => $db->user_exists         = false,
		'user_error' => $db->faults['user_read']   = true,
	};
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
	bookmark_assert( 0 === $db->writes, 'Admission or user lock failure cannot write.' );
	if ( ! in_array( $fault, array( 'missing_user', 'user_error' ), true ) ) {
		bookmark_assert( array() === bookmark_controls( $db ), 'Caller-owned, unknown or unsupported admission never starts or ends work.' );
	}
}
foreach ( array( 'false_idle', 'false_active', 'throw_idle', 'throw_active', 'diagnostic' ) as $mode ) {
	$db                  = bookmark_reset( array( 3 ) );
	$db->faults['start'] = $mode;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ) );
	bookmark_assert( 0 === $db->writes && ! $db->active && ! isset( $db->cache[7] ), 'Failed or throwing owned start cannot write and invalidates cache.' );
}
foreach ( array( 'false_idle', 'false_active', 'throw_active', 'success_active', 'diagnostic' ) as $mode ) {
	$db                   = bookmark_reset( array( 3 ) );
	$db->faults['commit'] = $mode;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ), true );
	bookmark_assert( ! isset( $db->cache[7] ), 'Uncertain commit invalidates cache.' );
}
foreach ( array( 'false_idle', 'false_active', 'throw_active', 'success_active', 'diagnostic' ) as $mode ) {
	$db                     = bookmark_reset( array( 3 ) );
	$db->write_mode         = 'false';
	$db->faults['rollback'] = $mode;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ), true );
	bookmark_assert( ! isset( $db->cache[7] ), 'Unverified rollback invalidates cache.' );
}
foreach ( array( 'start', 'write', 'commit' ) as $phase ) {
	$db                           = bookmark_reset( array( 3 ) );
	$db->faults['unknown_phases'] = array( $phase );
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ), true );
	bookmark_assert( ! isset( $db->cache[7] ), 'Unknown owned completion invalidates cache.' );
}
$db                           = bookmark_reset( array( 3 ) );
$db->write_mode               = 'false';
$db->faults['unknown_phases'] = array( 'rollback' );
bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 4, true ), true );
bookmark_assert( ! isset( $db->cache[7] ), 'Unknown rollback completion invalidates cache.' );

// Session setup is not transaction ownership: every failed reproof refuses controls.
foreach ( array( 'false', 'throw', 'diagnostic', 'session_loss', 'active' ) as $mode ) {
	$db                  = bookmark_reset( array( 101 ) );
	$db->faults['setup'] = $mode;
	$preimage            = $db->rows;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ) );
	bookmark_assert( array() === bookmark_controls( $db ) && 0 === $db->writes && $preimage === $db->rows, 'Failed token setup never starts, ends or writes a transaction.' );
}
foreach ( array( false, null, '0', true, 2, array(), new stdClass() ) as $result ) {
	$db                         = bookmark_reset( array( 101 ) );
	$db->faults['setup_result'] = $result;
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ) );
	bookmark_assert( array() === bookmark_controls( $db ) && 0 === $db->writes, 'Malformed SET result does not admit transaction controls.' );
}
$db                             = bookmark_reset( array( 101 ) );
$db->faults['autocommit_setup'] = '0';
bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ) );
bookmark_assert( array() === bookmark_controls( $db ) && 0 === $db->writes, 'Session setup must reprove autocommit.' );
$db                           = bookmark_reset( array( 101 ) );
$db->faults['unknown_phases'] = array( 'setup' );
bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ) );
bookmark_assert( array() === bookmark_controls( $db ) && 0 === $db->writes, 'Unknown post-SET transaction state refuses controls.' );

foreach ( array( 'setup', 'start', 'write', 'commit', 'rollback' ) as $phase ) {
	foreach ( array( null, false, 1, true, array(), new stdClass(), 'different owner' ) as $shape ) {
		$db                                   = bookmark_reset( array( 101 ) );
		$db->faults['token_shapes'][ $phase ] = $shape;
		if ( 'rollback' === $phase ) {
			$db->write_mode = 'false';
		}
		bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ), 'setup' !== $phase );
		bookmark_assert( ! isset( $db->cache[7] ) || 'setup' === $phase, 'Unproved owned completion clears metadata caches.' );
		if ( 'setup' === $phase ) {
			bookmark_assert( array() === bookmark_controls( $db ), 'Invalid setup token never admits a transaction.' );
		}
	}
	$db                              = bookmark_reset( array( 101 ) );
	$db->faults['token_diagnostics'] = array( $phase );
	if ( 'rollback' === $phase ) {
		$db->write_mode = 'false';
	}
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ), 'setup' !== $phase );
}

// All changed statements must evaluate their token predicate in the replacement session.
foreach ( array( 'insert', 'update', 'delete' ) as $branch ) {
	foreach ( array( 'session_loss', 'guard_missing', 'guard_wrong' ) as $mode ) {
		$db             = bookmark_reset( 'insert' === $branch ? null : array( 101 ) );
		$db->write_mode = $mode;
		$preimage       = $db->rows;
		$result         = 'delete' === $branch ? Free_Library_Bookmark_Service::erase( 7 ) : Free_Library_Bookmark_Service::set_state( 7, 102, true );
		bookmark_error( $result, true );
		bookmark_assert( array() === $db->applied && 1 === $db->writes && ! isset( $db->cache[7] ), 'Missing or wrong token cannot apply any DML branch.' );
		if ( 'session_loss' === $mode ) {
			bookmark_assert( array( 101, 103 ) === Free_Library_Bookmark_Service::read_ids( 7 ) && 1 === $db->session_changes && ! $db->active, 'Replayed SQL preserves competitor bytes on a replacement session.' );
		} else {
			bookmark_assert( $preimage === $db->rows, 'Wrong in-session ownership cannot change stored bytes.' );
		}
	}
	$db                        = bookmark_reset( 'insert' === $branch ? null : array( 101 ) );
	$db->faults['prepare_dml'] = true;
	$preimage                  = $db->rows;
	bookmark_error( 'delete' === $branch ? Free_Library_Bookmark_Service::erase( 7 ) : Free_Library_Bookmark_Service::set_state( 7, 102, true ) );
	bookmark_assert( $preimage === $db->rows && array() === $db->applied && ! $db->active, 'Each DML branch refuses failed preparation.' );
}
foreach ( array( 'start', 'commit', 'rollback' ) as $phase ) {
	$db                   = bookmark_reset( array( 101 ) );
	$db->faults[ $phase ] = 'session_loss';
	if ( 'rollback' === $phase ) {
		$db->write_mode = 'false';
	}
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ), true );
	bookmark_assert( array( 101, 103 ) === Free_Library_Bookmark_Service::read_ids( 7 ) && ! $db->active && ! isset( $db->cache[7] ), 'Control replay on a replacement session cannot confirm completion or damage competitor bytes.' );
}
foreach ( array( 'start', 'write', 'commit', 'rollback' ) as $phase ) {
	$db                          = bookmark_reset( array( 101 ) );
	$db->faults['lose_token_at'] = array( $phase );
	if ( 'rollback' === $phase ) {
		$db->write_mode = 'false';
	}
	bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 102, true ), true );
	bookmark_assert( array( 101, 103 ) === Free_Library_Bookmark_Service::read_ids( 7 ) && ! $db->active && ! isset( $db->cache[7] ), 'Boundary reproof detects replacement sessions, including before commit and after completion.' );
}
$db        = bookmark_reset();
$db->token = 'old invocation';
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 101, true ), 'Fresh setup replaces a previous invocation token.' );
$first_token = $db->token;
bookmark_assert( true === Free_Library_Bookmark_Service::set_state( 7, 102, true ) && $first_token !== $db->token, 'Every admitted mutation receives a distinct token.' );
bookmark_assert( true === Free_Library_Bookmark_Service::erase( 7 ) && array( 'insert', 'update', 'delete' ) === $db->applied, 'All three prepared DML branches complete normally.' );

$db = bookmark_reset();
bookmark_error( Free_Library_Bookmark_Service::read_ids( 0 ) );
bookmark_error( Free_Library_Bookmark_Service::set_state( 7, 0, true ) );
bookmark_error( Free_Library_Bookmark_Service::set_state( 0, 3, true ) );
bookmark_error( Free_Library_Bookmark_Service::erase( -1 ) );
bookmark_assert( array() === $db->events, 'Invalid public IDs do not touch storage.' );

echo "Bookmark storage behavioral regression passed.\n";
