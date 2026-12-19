<?php
/**
 * Synthetic native-session tests for the existing settings advisory scope.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DB_NAME', 'synthetic_settings_database' );

/** Controlled native advisory ownership and unrelated persistent images. */
final class Settings_Lock_Images {
	/**
	 * Advisory owners by exact key.
	 *
	 * @var array<string,string>
	 */
	public array $owners = array();
	/**
	 * Unrelated option data that this helper cannot change.
	 *
	 * @var array<string,mixed>
	 */
	public array $options = array(
		'fixture_setting' => 'retained',
		'foreign_work'    => array( 'pending' => true ),
	);
}

/** Finite native wpdb protocol double used by the actual runtime/helper source. */
class wpdb {
	/**
	 * Native options binding.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';
	/**
	 * Native prefix binding.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';
	/**
	 * Native connection identifier.
	 *
	 * @var mixed
	 */
	public mixed $session = '101';
	/**
	 * Native diagnostic.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Native returned row count.
	 *
	 * @var mixed
	 */
	public mixed $num_rows = 0;
	/**
	 * Native returned object rows.
	 *
	 * @var mixed
	 */
	public mixed $last_result = array();
	/**
	 * Native suppression setting.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Caller-owned transaction.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/**
	 * Unavailable transaction-state diagnostic.
	 *
	 * @var bool
	 */
	public bool $unknown = false;
	/**
	 * Independent controlled images.
	 *
	 * @var Settings_Lock_Images
	 */
	public Settings_Lock_Images $images;
	/**
	 * Native bindings.
	 *
	 * @var array<string,array{operation:string,template:string,args:array<mixed>}>
	 */
	public array $prepared = array();
	/**
	 * Actual observed query calls.
	 *
	 * @var list<string>
	 */
	public array $queries = array();
	/**
	 * Boundary counts.
	 *
	 * @var array<string,int>
	 */
	public array $calls = array();
	/**
	 * Finite native faults.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $faults = array();
	/**
	 * Deterministic interleavings.
	 *
	 * @var array<string,array<int,Closure>>
	 */
	public array $callbacks = array();
	/**
	 * Actual GET_LOCK function executions after CASE admission.
	 *
	 * @var int
	 */
	public int $native_acquires = 0;
	/**
	 * Actual RELEASE_LOCK function executions after CASE admission.
	 *
	 * @var int
	 */
	public int $native_releases = 0;

	/**
	 * Create one controlled native connection.
	 */
	public function __construct() {
		$this->images = new Settings_Lock_Images();
	}

	/**
	 * Centralize the sole synthetic WordPress database binding.
	 *
	 * @param self $database Selected controlled native driver.
	 */
	public static function bind( self $database ): void {
		$GLOBALS['wpdb'] = $database;
	}

	/**
	 * Observe one selected native boundary, applying only fixed fixture faults.
	 *
	 * @param string $point Fixed protocol point.
	 * @return string Selected native fault.
	 * @throws RuntimeException For a selected native throw.
	 */
	public function step( string $point ): string {
		$this->calls[ $point ] = ( $this->calls[ $point ] ?? 0 ) + 1;
		$callback              = $this->callbacks[ $point ][ $this->calls[ $point ] ] ?? null;
		if ( $callback ) {
			$callback( $this );
		}
		$fault = $this->faults[ $point ][ $this->calls[ $point ] ] ?? '';
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'Synthetic advisory protocol failure.' );
		}
		if ( 'error' === $fault ) {
			$this->last_error = 'Synthetic native diagnostic.';
		}
		if ( 'malformed_error' === $fault ) {
			$this->last_error = array( 'Malformed native diagnostic.' );
		}
		if ( 'global' === $fault ) {
			self::bind( new self() );
		}
		if ( 'prefix' === $fault ) {
			$this->prefix = 'other_';
		}
		if ( 'options' === $fault ) {
			$this->options = 'other_options';
		}
		if ( 'blog' === $fault ) {
			$GLOBALS['settings_lock_blog'] = 8;
		}
		if ( 'active' === $fault ) {
			$this->active = true;
		}
		if ( 'unknown' === $fault ) {
			$this->unknown = true;
		}
		return $fault;
	}

	/**
	 * Model a replacement physical connection and its separate successor ownership.
	 *
	 * @param string $session New native connection identifier.
	 */
	public function reconnect( string $session ): void {
		foreach ( $this->images->owners as $key => $owner ) {
			if ( (string) $this->session === $owner ) {
				unset( $this->images->owners[ $key ] );
			}
		}
		$this->session = $session;
		$this->active  = false;
	}

	/**
	 * Place one exact native owner in the controlled image.
	 *
	 * @param string $key Fixed native advisory key.
	 * @param string $owner Native connection identifier.
	 */
	public function set_lock_owner( string $key, string $owner ): void {
		$this->images->owners[ $key ] = $owner;
	}

	/**
	 * Record the exact fixed SQL and prepared native values.
	 *
	 * @param string $template Fixed SQL template.
	 * @param mixed  ...$args Native bound values.
	 * @return mixed Prepared native token or invalid acknowledgment.
	 */
	public function prepare( $template, ...$args ) {
		$operation                = str_contains( $template, 'GET_LOCK' ) ? 'acquire' : ( str_contains( $template, 'RELEASE_LOCK' ) ? 'release' : 'snapshot' );
		$fault                    = $this->step( 'prepare_' . $operation );
		$token                    = 'native-' . count( $this->prepared );
		$this->prepared[ $token ] = array(
			'operation' => $operation,
			'template'  => $template,
			'args'      => $args,
		);
		return match ( $fault ) {
			'false' => false,
			'null' => null,
			'boolean' => true,
			'empty' => '',
			'whitespace' => '  ',
			default => $token,
		};
	}

	/**
	 * Execute only the actual transaction helper's savepoint observation protocol.
	 *
	 * @param string $sql Fixed observation SQL.
	 * @return int|false Native query acknowledgment.
	 */
	public function query( $sql ) {
		$this->queries[] = $sql;
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return 'false' === $this->step( 'savepoint' ) ? false : 0;
		}
		$this->step( 'release_savepoint' );
		return $this->active ? 0 : false;
	}

	/**
	 * Execute the selected finite native read and expose matching native metadata.
	 *
	 * @param string $sql Prepared native token or SHOW ERRORS.
	 * @param mixed  $format Native result format.
	 * @return mixed Actual ARRAY_A row or selected malformed result.
	 */
	public function get_row( $sql, $format ) {
		$this->queries[] = $sql;
		settings_lock_assert( ARRAY_A === $format, 'Fixed reads use native ARRAY_A output.' );
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			$this->step( 'show_errors' );
			return array( 'Code' => $this->unknown ? 9999 : 1305 );
		}
		// A real wpdb query starts a fresh diagnostic image before executing SQL.
		$this->last_error = '';

		$bound     = $this->prepared[ $sql ];
		$operation = $bound['operation'];
		$fault     = $this->step( 'read_' . $operation );
		if ( 'retained' === $fault ) {
			return array(
				'connection_id' => '101',
				'lock_owner'    => null,
			);
		}
		$args = $bound['args'];
		if ( 'snapshot' === $operation ) {
			$row = array(
				'connection_id' => $this->session,
				'lock_owner'    => $this->images->owners[ $args[0] ] ?? null,
			);
		} elseif ( 'acquire' === $operation ) {
			$ack = 0;
			if ( (string) $this->session === $args[0] && ! isset( $this->images->owners[ $args[1] ] ) ) {
				++$this->native_acquires;
				$this->images->owners[ $args[2] ] = (string) $this->session;
				$ack                              = 1;
			}
			$row = array( 'acquired' => $ack );
		} else {
			$ack = null;
			if ( (string) $this->session === $args[0] && ( $this->images->owners[ $args[1] ] ?? null ) === $args[2] ) {
				++$this->native_releases;
				unset( $this->images->owners[ $args[3] ] );
				$ack = 1;
			}
			$row = array( 'released' => $ack );
		}
		$column = 'snapshot' === $operation ? 'connection_id' : ( 'acquire' === $operation ? 'acquired' : 'released' );
		if ( in_array( $fault, array( 'string', 'boolean', 'float', 'negative', 'array', 'null', 'leading_zero' ), true ) ) {
			$row[ $column ] = match ( $fault ) {
				'string' => (string) $row[ $column ],
				'boolean' => true,
				'float' => (float) $row[ $column ],
				'negative' => -1,
				'array' => array(),
				'leading_zero' => '01',
				default => null,
			};
		}
		$this->num_rows    = 1;
		$this->last_result = array( (object) $row );
		if ( 'count_string' === $fault ) {
			$this->num_rows = '1';
		}
		if ( 'count_zero' === $fault ) {
			$this->num_rows = 0;
		}
		if ( 'mismatch' === $fault ) {
			$this->last_result = array( (object) array( 'unrelated' => 'retained' ) );
		}
		if ( 'nonobject' === $fault ) {
			$this->last_result = array( $row );
		}
		return 'row_false' === $fault ? false : $row;
	}

	/**
	 * Record real suppression state and inject malformed boundary acknowledgments.
	 *
	 * @param bool $value Selected native setting.
	 * @return mixed Prior native setting or uncertainty.
	 */
	public function suppress_errors( $value ) {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		$fault            = $this->step( 'suppress' );
		return 'null' === $fault ? null : $previous;
	}
}

/**
 * Return the controlled WordPress blog binding, with an optional capture callback.
 *
 * @return int Native blog identifier.
 */
function get_current_blog_id() {
	$callback = $GLOBALS['settings_lock_blog_callback'] ?? null;
	if ( $callback ) {
		$GLOBALS['settings_lock_blog_callback'] = null;
		$callback();
	}
	return $GLOBALS['settings_lock_blog'];
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-settings-lock.php';

/**
 * Assert an invariant without hand-maintaining an assertion-count gate.
 *
 * @param bool   $condition Required behavior.
 * @param string $message Failure detail.
 */
function settings_lock_assert( bool $condition, string $message ): void {
	$GLOBALS['settings_lock_assertions'] = ( $GLOBALS['settings_lock_assertions'] ?? 0 ) + 1;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

/**
 * Start an independent native fixture only after consuming any preceding handle.
 *
 * @return wpdb New original native database.
 */
function settings_lock_context(): wpdb {
	$database = new wpdb();
	wpdb::bind( $database );
	$GLOBALS['settings_lock_blog']          = 7;
	$GLOBALS['settings_lock_blog_callback'] = null;
	return $database;
}

/**
 * Prove persistent data/foreign work were untouched and no transaction was completed.
 *
 * @param wpdb   $database Original native database.
 * @param string $label Scenario label.
 */
function settings_lock_fences( wpdb $database, string $label ): void {
	settings_lock_assert(
		array(
			'fixture_setting' => 'retained',
			'foreign_work'    => array( 'pending' => true ),
		) === $database->images->options,
		'Full unrelated persistent/foreign image remains unchanged: ' . $label
	);
	settings_lock_assert( array() === array_filter( $database->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:BEGIN|START TRANSACTION|COMMIT|ROLLBACK)/', $sql ) ), 'No caller transaction completion or acquisition: ' . $label );
	settings_lock_assert( ( $database->calls['read_acquire'] ?? 0 ) <= 1 && ( $database->calls['read_release'] ?? 0 ) <= 1, 'At most one native acquire and one finite cleanup, without retry: ' . $label );
	if ( $GLOBALS['wpdb'] !== $database ) {
		settings_lock_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared, 'Replacement receives no SQL or cleanup: ' . $label );
	}
}

$key      = 'free_library_settings_' . substr( hash( 'sha256', DB_NAME . '|wp_|7' ), 0, 40 );
$database = settings_lock_context();
$database->images->owners['foreign_native_scope'] = '101';
$handle = Free_Library_Settings_Lock::acquire();
settings_lock_assert( $handle instanceof Free_Library_Settings_Lock && Free_Library_Settings_Lock::current() === $handle && $handle->is_current(), 'Ordinary acquire/current reprove the same owned native handle.' );
settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && 1 === $database->native_acquires, 'Nested acquisition never recurses into native GET_LOCK.' );
$acquire = array_values( array_filter( $database->prepared, static fn( array $bound ): bool => 'acquire' === $bound['operation'] ) )[0];
settings_lock_assert( array( '101', $key, $key ) === $acquire['args'] && str_contains( $acquire['template'], 'THEN GET_LOCK(%s,0) ELSE 0 END AS acquired' ), 'Native acquire uses the exact existing installation key and zero-wait guarded call.' );
$handle->release();
settings_lock_assert( null === Free_Library_Settings_Lock::current() && ! $handle->is_current() && ! isset( $database->images->owners[ $key ] ) && 1 === $database->native_releases && ! $database->suppressed && array( 'foreign_native_scope' => '101' ) === $database->images->owners, 'Release consumes only its exact native scope and restores suppression.' );
$before = count( $database->queries );
$handle->release();
settings_lock_assert( count( $database->queries ) === $before, 'Release is idempotent.' );
settings_lock_fences( $database, 'ordinary' );

foreach ( array( '202', '101' ) as $owner ) {
	$database                         = settings_lock_context();
	$database->images->owners[ $key ] = $owner;
	settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && 0 === $database->native_acquires && $owner === $database->images->owners[ $key ], 'Existing foreign or self-native owner is never borrowed or recursively acquired.' );
	settings_lock_fences( $database, 'existing-owner' );
}
foreach ( array( 'active', 'unknown' ) as $state ) {
	$database         = settings_lock_context();
	$database->$state = true;
	settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::acquire() && $database->$state && array() === $database->prepared, 'Caller-owned active/unknown work is refused and retained.' );
	settings_lock_fences( $database, $state );
}

foreach ( array( 'acquire', 'acquire_highlights', 'acquire_quick_filters' ) as $acquire_method ) {
	foreach ( array( 'prepare_snapshot', 'read_snapshot', 'prepare_acquire', 'read_acquire' ) as $point ) {
		$faults = str_starts_with( $point, 'prepare' ) ? array( 'false', 'empty', 'throw', 'error', 'global', 'prefix', 'options', 'blog' ) : array( 'boolean', 'float', 'negative', 'null', 'array', 'count_string', 'count_zero', 'mismatch', 'nonobject', 'row_false', 'retained', 'throw', 'error', 'malformed_error', 'global', 'prefix', 'options', 'blog' );
		foreach ( $faults as $index => $fault ) {
			$database                      = settings_lock_context();
			$prior                         = 0 === $index % 2;
			$database->suppressed          = $prior;
			$database->faults[ $point ][1] = $fault;
			$result                        = Free_Library_Settings_Lock::$acquire_method();
			settings_lock_assert( 'unavailable' === $result && $prior === $database->suppressed && null === Free_Library_Settings_Lock::current(), 'Malformed/faulted native acquisition has no grant and restores known suppression: ' . $point . '/' . $fault );
			settings_lock_fences( $database, $point . '/' . $fault );
		}
	}


	foreach ( array( 3, 4, 5, 8 ) as $call ) {
		foreach ( array( 'null', 'throw', 'error', 'global' ) as $fault ) {
			$database                              = settings_lock_context();
			$database->faults['suppress'][ $call ] = $fault;
			settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::$acquire_method() && null === Free_Library_Settings_Lock::current(), 'Uncertain native suppression entry/restoration cannot grant: ' . $call . '/' . $fault );
			settings_lock_fences( $database, 'suppression/' . $call . '/' . $fault );
		}
	}
}
foreach ( array( false, 0, '0', '01', 1.0, array() ) as $invalid_owner ) {
	$database                         = settings_lock_context();
	$database->images->owners[ $key ] = $invalid_owner;
	settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::acquire() && 0 === $database->native_acquires && 0 === $database->native_releases, 'Malformed native advisory owner is unknown, without grant or cleanup.' );
}

foreach ( array( 'string', '' ) as $ack ) {
	$database                            = settings_lock_context();
	$database->faults['read_acquire'][1] = $ack;
	$handle                              = Free_Library_Settings_Lock::acquire();
	settings_lock_assert( $handle instanceof Free_Library_Settings_Lock, 'Exact native string/int one acknowledgments are accepted.' );
	$handle->release();
}

foreach ( array( '', 'string' ) as $ack ) {
	$database                               = settings_lock_context();
	$database->faults['read_acquire'][1]    = $ack;
	$database->callbacks['read_acquire'][1] = static function ( wpdb $original ) use ( $key ): void {
		settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && null === Free_Library_Settings_Lock::current(), 'Acquisition tombstone blocks nested helpers before native execution.' );
		$original->images->owners[ $key ] = '202';
	};
	settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && '202' === $database->images->owners[ $key ] && 0 === $database->native_acquires && 0 === $database->native_releases, 'Guarded native integer/string zero on the unchanged original session retains the interleaved owner.' );
	settings_lock_fences( $database, 'guarded-zero' );
}

foreach ( array( 'prepare_acquire', 'read_acquire' ) as $point ) {
	$database                         = settings_lock_context();
	$database->callbacks[ $point ][1] = static function ( wpdb $original ) use ( $key ): void {
		$original->reconnect( '202' );
		$original->images->owners[ $key ] = '202';
	};
	settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::acquire() && '202' === $database->images->owners[ $key ] && 0 === $database->native_acquires && 0 === $database->native_releases, 'Before-execution reconnect cannot acquire or clean a new-session successor.' );
	settings_lock_fences( $database, $point . '/session' );
}

$database                            = settings_lock_context();
$database->callbacks['savepoint'][3] = static function ( wpdb $original ): void {
	$original->reconnect( '202' );
};
settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::acquire() && 0 === $database->native_releases, 'Final acquisition snapshot detects reconnect during the final idle reproof.' );
settings_lock_fences( $database, 'final-idle-reconnect' );

$database                            = settings_lock_context();
$handle                              = Free_Library_Settings_Lock::acquire();
$database->calls                     = array();
$database->callbacks['savepoint'][2] = static function ( wpdb $original ): void {
	$original->reconnect( '202' );
};
settings_lock_assert( ! $handle->is_current(), 'Current-handle final snapshot detects reconnect during its final idle reproof.' );
$handle->release();
settings_lock_assert( 0 === $database->native_releases, 'A reconnected handle cannot release a new native session.' );

$database = settings_lock_context();
$handle   = Free_Library_Settings_Lock::acquire();
$foreign  = new wpdb();
wpdb::bind( $foreign );
settings_lock_assert( null === Free_Library_Settings_Lock::current() && ! $handle->is_current(), 'A replacement global cannot borrow the held handle.' );
$database->callbacks['read_release'][1] = static function (): void {
	settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && null === Free_Library_Settings_Lock::current(), 'Release tombstone remains busy and is never exposed as current.' );
};
$database->active                       = true;
$handle->release();
settings_lock_assert( ! isset( $database->images->owners[ $key ] ) && 1 === $database->native_releases && $database->active, 'Original native cleanup works despite global replacement without completing an active transaction.' );
settings_lock_fences( $database, 'foreign-global-original-release' );

$database             = settings_lock_context();
$handle               = Free_Library_Settings_Lock::acquire();
$database->last_error = 'Synthetic failed metadata write.';
$handle->release();
settings_lock_assert( ! isset( $database->images->owners[ $key ] ) && 1 === $database->native_releases, 'Fresh original-session cleanup can release its own lock after a failed write diagnostic.' );
settings_lock_fences( $database, 'failed-write-original-release' );

foreach ( array( 'snapshot-successor', 'prepare-reconnect', 'execution-reconnect' ) as $movement ) {
	$database = settings_lock_context();
	$handle   = Free_Library_Settings_Lock::acquire();
	if ( 'snapshot-successor' === $movement ) {
		$database->images->owners[ $key ] = '202';
	} else {
		$point                            = 'prepare-reconnect' === $movement ? 'prepare_release' : 'read_release';
		$database->callbacks[ $point ][1] = static function ( wpdb $original ) use ( $key ): void {
			$original->reconnect( '202' );
			$original->images->owners[ $key ] = '202';
		};
	}
	$handle->release();
	settings_lock_assert( '202' === $database->images->owners[ $key ] && 0 === $database->native_releases, 'Cleanup cannot release a moved session or successor: ' . $movement );
	settings_lock_fences( $database, $movement );
}

$database                               = settings_lock_context();
$database->faults['read_acquire'][1]    = 'boolean';
$database->callbacks['read_release'][1] = static function (): void {
	settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && null === Free_Library_Settings_Lock::current(), 'Ambiguous acquisition cleanup retains its tombstone.' );
};
settings_lock_assert( 'unavailable' === Free_Library_Settings_Lock::acquire() && 1 === $database->native_acquires && 1 === $database->native_releases && ! isset( $database->images->owners[ $key ] ), 'Malformed acquisition acknowledgment gets one original-session owned cleanup without granting.' );
settings_lock_fences( $database, 'ambiguous-owned-cleanup' );


$database                      = settings_lock_context();
$handle                        = Free_Library_Settings_Lock::acquire();
$database->prefix              = 'other_';
$GLOBALS['settings_lock_blog'] = 8;
settings_lock_assert( null === Free_Library_Settings_Lock::current() && ! $handle->is_current(), 'Prefix/blog movement cannot expose an old installation scope as current.' );
$handle->release();
settings_lock_assert( ! isset( $database->images->owners[ $key ] ) && 1 === $database->native_releases, 'Cleanup retains the captured original key despite a changed current installation binding.' );

$database                            = settings_lock_context();
$handle                              = Free_Library_Settings_Lock::acquire();
$database->faults['read_release'][1] = 'boolean';
$handle->release();
$before = count( $database->queries );
$handle->release();
settings_lock_assert( count( $database->queries ) === $before && 1 === $database->native_releases && null === Free_Library_Settings_Lock::current(), 'An uncertain native release acknowledgment is consumed without retry or compensation.' );


$database                                = settings_lock_context();
$handle                                  = Free_Library_Settings_Lock::acquire();
$new_handle                              = null;
$database->calls                         = array();
$database->callbacks['read_snapshot'][1] = static function () use ( $handle, &$new_handle ): void {
	$handle->release();
	$new_handle = Free_Library_Settings_Lock::acquire();
};
settings_lock_assert( null === Free_Library_Settings_Lock::current() && $new_handle instanceof Free_Library_Settings_Lock && ! $handle->is_current(), 'A current proof cannot adopt a different helper-managed handle acquired by its callback on the same session.' );
settings_lock_assert( Free_Library_Settings_Lock::current() === $new_handle, 'The new helper-managed scope has its own fresh current proof.' );
$new_handle->release();

$database                               = settings_lock_context();
$GLOBALS['settings_lock_blog_callback'] = static function (): void {
	settings_lock_assert( 'busy' === Free_Library_Settings_Lock::acquire() && null === Free_Library_Settings_Lock::current(), 'Blog capture already owns the acquisition tombstone.' );
	$GLOBALS['settings_lock_blog'] = 8;
};
$handle                                 = Free_Library_Settings_Lock::acquire();
settings_lock_assert( $handle instanceof Free_Library_Settings_Lock, 'Stable admitted blog movement before key capture uses the exact current blog algorithm.' );
$handle->release();

/**
 * Exercise each additional fixed scope without duplicating the matrix.
 *
 * @param string $scope Fixed additional fixture scope.
 *
 * @return void
 */
function settings_lock_additional_scope_regression( string $scope ): void {
	$scope_key       = 'highlights' === $scope ? 'free_library_highlights' : 'fl_quick_filters_' . substr( hash( 'sha256', DB_NAME . '|wp_|7' ), 0, 40 );
	$acquire_scope   = 'highlights' === $scope ? 'acquire_highlights' : 'acquire_quick_filters';
	$predicate       = 'highlights' === $scope ? 'is_highlights_current' : 'is_quick_filters_current';
	$other_predicate = 'highlights' === $scope ? 'is_quick_filters_current' : 'is_highlights_current';
	$database        = settings_lock_context();
	$handle          = Free_Library_Settings_Lock::$acquire_scope();
	settings_lock_assert(
		$handle instanceof Free_Library_Settings_Lock
		&& $handle->$predicate()
		&& ! $handle->$other_predicate()
		&& ! $handle->is_current()
		&& null === Free_Library_Settings_Lock::current(),
		'Additional scope ownership uses only its dedicated predicate and never appears as the settings handle: ' . $scope
	);
	$highlight_acquire = array_values( array_filter( $database->prepared, static fn( array $bound ): bool => 'acquire' === $bound['operation'] ) )[0];
	settings_lock_assert(
		array( '101', $scope_key, $scope_key ) === $highlight_acquire['args']
		&& str_contains( $highlight_acquire['template'], 'THEN GET_LOCK(%s,0) ELSE 0 END AS acquired' ),
		'Additional scope acquisition uses its fixed key and the shared zero-wait native protocol: ' . $scope
	);
	settings_lock_assert(
		'busy' === Free_Library_Settings_Lock::$acquire_scope()
		&& 'busy' === Free_Library_Settings_Lock::acquire()
		&& 1 === $database->native_acquires,
		'Either nested helper scope is refused without a second native acquisition.'
	);
	$handle->release();
	settings_lock_assert(
		null === Free_Library_Settings_Lock::current()
		&& ! isset( $database->images->owners[ $scope_key ] )
		&& 1 === $database->native_releases,
		'Highlights release consumes only its exact native key.'
	);
	settings_lock_fences( $database, 'highlights-scope' );

	$database = settings_lock_context();
	$handle   = Free_Library_Settings_Lock::acquire();
	settings_lock_assert(
		$handle instanceof Free_Library_Settings_Lock
		&& $handle->is_current()
		&& ! $handle->$predicate()
		&& 'busy' === Free_Library_Settings_Lock::$acquire_scope()
		&& 1 === $database->native_acquires,
		'A settings handle cannot satisfy the other scope predicate or recursively acquire it: ' . $scope
	);
	$handle->release();

	foreach ( array( '202', '101' ) as $owner ) {
		$database = settings_lock_context();
		$database->set_lock_owner( $scope_key, $owner );
		settings_lock_assert(
			'busy' === Free_Library_Settings_Lock::$acquire_scope()
			&& 0 === $database->native_acquires
			&& 0 === $database->native_releases
			&& $owner === $database->images->owners[ $scope_key ],
			'Existing foreign or self highlights ownership is refused without borrowing or recursion.'
		);
		settings_lock_fences( $database, 'highlights-existing-owner' );
	}

	$database = settings_lock_context();
	$handle   = Free_Library_Settings_Lock::$acquire_scope();
	$foreign  = new wpdb();
	wpdb::bind( $foreign );
	settings_lock_assert(
		! $handle->$predicate() && null === Free_Library_Settings_Lock::current(),
		'A global database replacement invalidates a held additional scope: ' . $scope
	);
	$handle->release();
	settings_lock_assert(
		! isset( $database->images->owners[ $scope_key ] )
		&& 1 === $database->native_releases
		&& array() === $foreign->queries
		&& array() === $foreign->prepared,
		'Highlights cleanup reaches only the captured original native owner after global replacement.'
	);
	settings_lock_fences( $database, $scope . '-global-replacement' );

	$database = settings_lock_context();
	$handle   = Free_Library_Settings_Lock::$acquire_scope();
	$database->reconnect( '202' );
	$database->set_lock_owner( $scope_key, '202' );
	$handle->release();
	settings_lock_assert(
		'202' === $database->images->owners[ $scope_key ] && 0 === $database->native_releases,
		'Reconnect on the original object retains a successor highlights owner instead of releasing it.'
	);
	settings_lock_fences( $database, $scope . '-successor' );
}

settings_lock_additional_scope_regression( 'highlights' );
settings_lock_additional_scope_regression( 'quick_filters' );

fwrite( STDOUT, 'Settings lock regression passed (' . $GLOBALS['settings_lock_assertions'] . " assertions).\n" );
