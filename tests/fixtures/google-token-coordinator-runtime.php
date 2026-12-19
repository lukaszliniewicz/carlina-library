<?php
/**
 * Host-only Google token cache and atomic lease ownership regressions.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'HOUR_IN_SECONDS', 3600 );

/** Shared physical option images for deterministic independent-driver interleavings. */
final class Google_Token_Option_Images {
	/**
	 * Exact serialized physical values.
	 *
	 * @var array<string,string>
	 */
	public array $rows = array();
}

/** Native wpdb protocol double; transaction observation executes the real helper. */
class wpdb {
	/**
	 * Current options table binding.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';
	/**
	 * Native diagnostic fault surface.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';
	/**
	 * Actual native suppression state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Caller transaction state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/**
	 * Whether SHOW ERRORS can establish idle state.
	 *
	 * @var bool
	 */
	public bool $unknown = false;
	/**
	 * Shared physical rows.
	 *
	 * @var Google_Token_Option_Images
	 */
	public Google_Token_Option_Images $images;
	/**
	 * Actual SQL controls and prepared query tokens.
	 *
	 * @var list<string>
	 */
	public array $queries = array();
	/**
	 * Fixed native bindings.
	 *
	 * @var array<string,array{operation:string,template:string,args:array<mixed>}>
	 */
	public array $prepared = array();
	/**
	 * Observed native/callback point counts.
	 *
	 * @var array<string,int>
	 */
	public array $calls = array();
	/**
	 * Finite faults by actual occurrence.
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
	 * Bind a shared physical image or a new isolated one.
	 *
	 * @param Google_Token_Option_Images|null $images Existing physical options.
	 */
	public function __construct( ?Google_Token_Option_Images $images = null ) {
		$this->images = $images ?? new Google_Token_Option_Images();
	}

	/**
	 * Bind an isolated driver without touching external WordPress state.
	 *
	 * @param self $database Selected fixture driver.
	 */
	public static function bind( self $database ): void {
		$GLOBALS['wpdb'] = $database;
	}

	/**
	 * Observe and inject one finite native or trusted-callback result.
	 *
	 * @param string $point Fixed boundary.
	 * @return string Selected fault.
	 * @throws RuntimeException For an injected native/callback throw.
	 */
	public function step( string $point ): string {
		$this->calls[ $point ] = ( $this->calls[ $point ] ?? 0 ) + 1;
		$callback              = $this->callbacks[ $point ][ $this->calls[ $point ] ] ?? null;
		if ( $callback ) {
			$callback( $this );
		}
		$fault = $this->faults[ $point ][ $this->calls[ $point ] ] ?? '';
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'Synthetic native failure.' );
		}
		if ( 'error' === $fault ) {
			$this->last_error = 'Synthetic native diagnostic.';
		}
		if ( 'malformed_error' === $fault ) {
			$this->last_error = array( 'Malformed synthetic diagnostic.' );
		}
		if ( 'global' === $fault ) {
			self::bind( new self() );
		}
		if ( 'table' === $fault ) {
			$this->options = 'other_options';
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
	 * Preserve exact fixed templates and native argument types.
	 *
	 * @param string $template Fixed SQL template.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Prepared query token or injected invalid preparation.
	 */
	public function prepare( $template, ...$args ) {
		$operation                = str_starts_with( $template, 'INSERT IGNORE' ) ? 'insert' : ( str_starts_with( $template, 'UPDATE' ) ? 'replace' : 'delete' );
		$fault                    = $this->step( 'prepare_' . $operation );
		$query                    = 'prepared-' . count( $this->prepared );
		$this->prepared[ $query ] = array(
			'operation' => $operation,
			'template'  => $template,
			'args'      => $args,
		);
		return match ( $fault ) {
			'false' => false,
			'null' => null,
			'boolean' => true,
			'float' => 1.0,
			'array' => array(),
			'empty' => '',
			'whitespace' => '   ',
			default => $query,
		};
	}

	/**
	 * Execute the real helper's savepoint protocol or one atomic physical mutation.
	 *
	 * @param string $query Prepared token or exact transaction probe.
	 * @return mixed Native acknowledgment.
	 */
	public function query( $query ) {
		$this->queries[] = $query;
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			$fault = $this->step( 'probe_savepoint' );
			return 'false' === $fault ? false : 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			$this->step( 'probe_release' );
			return $this->active ? 0 : false;
		}
		$bound = $this->prepared[ $query ];
		$fault = $this->step( 'query_' . $bound['operation'] );
		if ( 'false' === $fault ) {
			return false;
		}
		$args = $bound['args'];
		if ( 'replace' === $bound['operation'] ) {
			$key = $args[3];
			$ack = ( $this->images->rows[ $key ] ?? null ) === $args[4] ? 1 : 0;
			if ( 1 === $ack ) {
				$this->images->rows[ $key ] = $args[1];
			}
		} elseif ( 'delete' === $bound['operation'] ) {
			$key = $args[1];
			$ack = ( $this->images->rows[ $key ] ?? null ) === $args[2] ? 1 : 0;
			if ( 1 === $ack ) {
				unset( $this->images->rows[ $key ] );
			}
		} else {
			$key = $args[1];
			$ack = array_key_exists( $key, $this->images->rows ) ? 0 : 1;
			if ( 1 === $ack ) {
				$this->images->rows[ $key ] = $args[2];
			}
		}
		return match ( $fault ) {
			'boolean' => true,
			'null' => null,
			'string' => (string) $ack,
			'float' => (float) $ack,
			'array' => array(),
			'negative' => -1,
			'multiple' => 2,
			'lost_ack' => false,
			default => $ack,
		};
	}

	/**
	 * Model the helper's precise missing-savepoint idle proof.
	 *
	 * @param string $query Fixed SHOW ERRORS query.
	 * @param mixed  $format Native output format.
	 * @return array<string,int> Native diagnostic row.
	 */
	public function get_row( $query, $format ) {
		google_token_assert( 'SHOW ERRORS LIMIT 1' === $query && ARRAY_A === $format, 'Real transaction helper consumes its fixed native diagnostic protocol.' );
		$this->queries[] = $query;
		$this->step( 'show_errors' );
		return array( 'Code' => $this->unknown ? 9999 : 1305 );
	}

	/**
	 * Record actual suppression changes and expose malformed acknowledgments.
	 *
	 * @param bool $value New suppression setting.
	 * @return mixed Previous suppression value or injected uncertainty.
	 */
	public function suppress_errors( $value ) {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		$fault            = $this->step( 'suppress' );
		return 'null' === $fault ? null : $previous;
	}
}

/**
 * Serialize fixture values using PHP's native representation used by WordPress arrays.
 *
 * @param mixed $value Option value.
 * @return mixed WordPress-compatible array serialization.
 */
function maybe_serialize( $value ) {
	return is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value;
}

/**
 * Return a deterministic unique request owner without sleeping or provider calls.
 *
 * @return string Opaque fixture owner.
 */
function wp_generate_uuid4() {
	$GLOBALS['google_token_owner_sequence'] = ( $GLOBALS['google_token_owner_sequence'] ?? 0 ) + 1;
	return 'fixture-owner-' . $GLOBALS['google_token_owner_sequence'];
}

/**
 * Model the three option cache views with deterministic callback seams.
 *
 * @param string $key Fixed option cache view.
 * @param string $group Cache group.
 * @return bool Whether a cache entry existed.
 */
function wp_cache_delete( $key, $group ) {
	$present = array_key_exists( $key, $GLOBALS['google_token_option_cache'] );
	unset( $GLOBALS['google_token_option_cache'][ $key ] );
	$GLOBALS['google_token_evictions'][] = array( $key, $group );
	$point                               = in_array( $key, array( 'notoptions', 'alloptions' ), true ) ? $key : 'name';
	$GLOBALS['wpdb']->step( 'cache_' . $point );
	return $present;
}

/**
 * Read the controlled options through the same relevant cache precedence as WordPress.
 *
 * @param string $key Fixed option name.
 * @param mixed  $default_value Missing option result.
 * @return mixed Native unserialized marker.
 */
function get_option( $key, $default_value = false ) {
	$database = $GLOBALS['wpdb'];
	$database->step( 'get_option' );
	$cache = $GLOBALS['google_token_option_cache'];
	if ( isset( $cache['alloptions'][ $key ] ) ) {
		$raw = $cache['alloptions'][ $key ];
	} elseif ( isset( $cache['notoptions'][ $key ] ) ) {
		return $default_value;
	} else {
		$raw = $cache[ $key ] ?? ( $database->images->rows[ $key ] ?? null );
	}
	if ( null === $raw ) {
		$GLOBALS['google_token_option_cache']['notoptions'][ $key ] = true;
		return $default_value;
	}
	$GLOBALS['google_token_option_cache'][ $key ] = $raw;
	return unserialize( $raw, array( 'allowed_classes' => false ) );
}

/**
 * Read an isolated access-token transient.
 *
 * @param string $key Fixed transient key.
 * @return mixed Cached token or false.
 */
function get_transient( $key ) {
	return $GLOBALS['google_token_transients'][ $key ] ?? false;
}

/**
 * Store an isolated access-token transient and its native TTL argument.
 *
 * @param string $key Fixed transient key.
 * @param mixed  $value Cached fields.
 * @param int    $ttl Native TTL.
 * @return bool Native acknowledgment.
 */
function set_transient( $key, $value, $ttl ) {
	$GLOBALS['google_token_transients'][ $key ] = $value;
	$GLOBALS['google_token_ttls'][ $key ]       = $ttl;
	return $GLOBALS['google_token_transient_ack'] ?? true;
}

/**
 * Remove an isolated access-token transient.
 *
 * @param string $key Fixed transient key.
 * @return bool Native acknowledgment.
 */
function delete_transient( $key ) {
	unset( $GLOBALS['google_token_transients'][ $key ] );
	return true;
}

require_once __DIR__ . '/../../free-library/includes/class-free-library-google-token-coordinator.php';

/**
 * Assert behavior without a hand-maintained assertion-count gate.
 *
 * @param bool   $condition Required invariant.
 * @param string $message Failure detail.
 */
function google_token_assert( bool $condition, string $message ): void {
	$GLOBALS['google_token_assertions'] = ( $GLOBALS['google_token_assertions'] ?? 0 ) + 1;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

/**
 * Bind a fresh controlled native database and empty WordPress cache views.
 *
 * @param Google_Token_Option_Images|null $images Shared physical rows when interleaving.
 * @return wpdb Fresh current database.
 */
function google_token_context( ?Google_Token_Option_Images $images = null ): wpdb {
	$database = new wpdb( $images );
	wpdb::bind( $database );
	$GLOBALS['google_token_option_cache'] = array();
	$GLOBALS['google_token_evictions']    = array();
	return $database;
}

/**
 * Require no foreign SQL or transaction completion on an uncertain native boundary.
 *
 * @param wpdb   $database Original controlled database.
 * @param string $label Selected boundary.
 */
function google_token_fences( wpdb $database, string $label ): void {
	google_token_assert( array() === array_filter( $database->queries, static fn( string $query ): bool => 1 === preg_match( '/^(?:BEGIN|START TRANSACTION|COMMIT|ROLLBACK)/', $query ) ), 'Coordinator never takes or completes caller work: ' . $label );
	if ( $GLOBALS['wpdb'] !== $database ) {
		google_token_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared, 'Replacement never receives SQL or cleanup: ' . $label );
	}
	foreach ( array( 'insert', 'replace', 'delete' ) as $operation ) {
		google_token_assert( ( $database->calls[ 'query_' . $operation ] ?? 0 ) <= 1, 'Native mutations never retry: ' . $label . '/' . $operation );
	}
}
