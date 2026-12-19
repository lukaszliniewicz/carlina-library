<?php
/**
 * Share Google access tokens and coordinate their bounded refresh leases.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/core/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Settings_Lock', false ) ) {
	require_once __DIR__ . '/core/class-free-library-settings-lock.php';
}

/**
 * Shares short-lived access tokens and admits one owner within a refresh lease.
 */
class Free_Library_Google_Token_Coordinator {
	const LOCK_TTL = 30;

	/**
	 * Exact grants issued in this request, separated by normalized service/owner.
	 *
	 * @var array<string,array<string,array{database:wpdb,table:string,payload:string}>>
	 */
	private static array $grants = array();

	/**
	 * Read a cached token only while its existing freshness margin remains.
	 *
	 * @param mixed $service Service selector; only exact youtube selects YouTube.
	 * @return array<mixed>|null Fresh cached token or no usable cached token.
	 */
	public static function get_cached_access_token( $service ) {
		$token = get_transient( self::cache_key( $service ) );
		if ( ! is_array( $token ) || ! self::is_token_fresh( $token ) ) {
			return null;
		}

		return $token;
	}

	/**
	 * Store only the existing access-token fields with the existing cache TTL.
	 *
	 * @param mixed $service Service selector.
	 * @param mixed $token Raw provider token result.
	 * @return bool Native transient write acknowledgment, or false for invalid input.
	 */
	public static function store_access_token( $service, $token ) {
		if ( ! is_array( $token ) || empty( $token['access_token'] ) ) {
			return false;
		}

		$cached               = array_intersect_key(
			$token,
			array_flip( array( 'access_token', 'expires_in', 'created', 'scope', 'token_type' ) )
		);
		$cached['created']    = isset( $cached['created'] ) ? (int) $cached['created'] : time();
		$cached['expires_in'] = isset( $cached['expires_in'] ) ? max( 60, (int) $cached['expires_in'] ) : HOUR_IN_SECONDS;
		$ttl                  = max( 60, $cached['expires_in'] - 60 );

		return set_transient( self::cache_key( $service ), $cached, $ttl );
	}

	/**
	 * Clear access-token cache without changing refresh-lease ownership.
	 *
	 * @param mixed $service Service selector.
	 * @return void
	 */
	public static function clear( $service ) {
		delete_transient( self::cache_key( $service ) );
	}

	/**
	 * Capture fresh private authorization state under the shared settings owner.
	 *
	 * This request-only context contains secrets. Never serialize, log or project it.
	 *
	 * @phpstan-impure
	 *
	 * @param mixed                      $service Service selector.
	 * @param Free_Library_Settings_Lock $lock Current settings coordination owner.
	 * @return array{credentials:array{client_id:string,client_secret:string,source:string},options:array<string,string|int|false>,refresh_token:string|false,expires_at:int}|null Private current context, or refusal.
	 */
	public static function capture_refresh_context( $service, Free_Library_Settings_Lock $lock ): ?array {
		try {
			if ( ! $lock->is_current() ) {
				return null;
			}
			$service     = self::normalize_service( $service );
			$prefix      = 'youtube' === $service ? 'free_library_youtube_' : 'free_library_google_drive_';
			$names       = array(
				'free_library_google_oauth_client_id',
				'free_library_google_oauth_client_secret',
				'free_library_google_drive_client_id',
				'free_library_google_drive_client_secret',
				'free_library_youtube_client_id',
				'free_library_youtube_client_secret',
				$prefix . 'refresh_token',
				$prefix . 'token_client_id',
				$prefix . 'refresh_token_expires_at',
			);
			$cache_views = array(
				'alloptions',
				'notoptions',
				'_transient_' . self::cache_key( $service ),
				'_transient_timeout_' . self::cache_key( $service ),
			);
			foreach ( array_merge( $cache_views, $names ) as $name ) {
				wp_cache_delete( $name, 'options' );
			}
			if ( ! $lock->is_current() ) {
				return null;
			}
			$options = array();
			foreach ( $names as $name ) {
				$value = get_option( $name, false );
				if ( false !== $value && ! is_string( $value ) && ! is_int( $value ) ) {
					return null;
				}
				$options[ $name ] = $value;
			}
			$credentials = Free_Library_Google_OAuth_Credentials::get_client_credentials( $service );
			$token       = $options[ $prefix . 'refresh_token' ];
			if ( false !== $token && ( ! is_string( $token ) || '' === $token ) ) {
				return null;
			}
			$expiry = $options[ $prefix . 'refresh_token_expires_at' ];
			if ( false === $expiry ) {
				$expiry = 0;
			} elseif ( is_string( $expiry ) && ctype_digit( $expiry ) ) {
				$expiry = filter_var( $expiry, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
			}
			if ( ! is_int( $expiry ) || $expiry < 0 || ! $lock->is_current() ) {
				return null;
			}
			return array(
				'credentials'   => array(
					'client_id'     => $credentials['client_id'],
					'client_secret' => $credentials['client_secret'],
					'source'        => $credentials['source'],
				),
				'options'       => $options,
				'refresh_token' => $token,
				'expires_at'    => $expiry,
			);
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Refuse stale SDK publication or cleanup after authorization state changes.
	 *
	 * @phpstan-impure
	 *
	 * @param mixed                      $service Service selector.
	 * @param array<mixed>               $context Exact private pre-call context.
	 * @param Free_Library_Settings_Lock $lock Original settings coordination owner.
	 * @return bool Whether the same owner and fresh authorization state remain.
	 */
	public static function refresh_context_is_current( $service, array $context, Free_Library_Settings_Lock $lock ): bool {
		return self::capture_refresh_context( $service, $lock ) === $context;
	}

	/**
	 * Acquire an initial or exactly observed expired lease without owning a SQL transaction.
	 *
	 * @param mixed $service Service selector.
	 * @return string Opaque owner, or empty when acquisition cannot be proved.
	 */
	public static function acquire_refresh_lock( $service ) {
		try {
			$database   = $GLOBALS['wpdb'] ?? null;
			$properties = is_object( $database ) ? get_object_vars( $database ) : array();
			$table      = $properties['options'] ?? null;
			if ( ! $database instanceof wpdb || ! is_string( $table ) || '' === trim( $table ) ) {
				return '';
			}
			$key        = self::lock_key( $service );
			$owner      = function_exists( 'wp_generate_uuid4' )
				? wp_generate_uuid4()
				: uniqid( 'free-library-', true );
			$payload    = array(
				'owner'      => $owner,
				'expires_at' => time() + self::LOCK_TTL,
			);
			$serialized = maybe_serialize( $payload );
			$inserted   = self::write_lock( $database, $table, 'insert', $key, $serialized );
			if ( ! self::invalidate_lock_cache( $database, $table, $key ) || false === $inserted ) {
				return '';
			}
			if ( 0 === $inserted ) {
				if ( ! self::driver_is_current( $database, $table ) ) {
					return '';
				}
				$current = get_option( $key, array() );
				if ( ! self::driver_is_current( $database, $table ) || ! is_array( $current ) || 2 !== count( $current )
					|| ! isset( $current['owner'], $current['expires_at'] ) || ! is_string( $current['owner'] ) || '' === $current['owner']
					|| ! is_int( $current['expires_at'] ) || $current['expires_at'] < 0 || $current['expires_at'] >= time() ) {
					return '';
				}
				$preimage = maybe_serialize( $current );
				$replaced = self::write_lock( $database, $table, 'replace', $key, $serialized, $preimage );
				if ( ! self::invalidate_lock_cache( $database, $table, $key ) || 1 !== $replaced ) {
					return '';
				}
			}
			if ( ! self::idle_driver_is_current( $database, $table ) || $payload['expires_at'] <= time() ) {
				return '';
			}
			self::$grants[ self::normalize_service( $service ) ][ $owner ] = array(
				'database' => $database,
				'table'    => $table,
				'payload'  => $serialized,
			);
			return $owner;
		} catch ( Throwable $error ) {
			return '';
		}
	}

	/**
	 * Consume only this request's exact grant and compare-delete its complete payload.
	 *
	 * @param mixed $service Service selector.
	 * @param mixed $owner Opaque owner returned to this request.
	 * @return void
	 */
	public static function release_refresh_lock( $service, $owner ) {
		if ( ! is_string( $owner ) || '' === $owner ) {
			return;
		}
		$service = self::normalize_service( $service );
		$grant   = self::$grants[ $service ][ $owner ] ?? null;
		unset( self::$grants[ $service ][ $owner ] );
		if ( null === $grant ) {
			return;
		}
		self::write_lock( $grant['database'], $grant['table'], 'delete', self::lock_key( $service ), $grant['payload'] );
		self::invalidate_lock_cache( $grant['database'], $grant['table'], self::lock_key( $service ) );
	}

	/**
	 * Prove the captured native driver still owns its exact options table binding.
	 *
	 * @phpstan-impure
	 *
	 * @param mixed  $database Captured original database.
	 * @param string $table Captured options table.
	 * @param bool   $require_clean Whether native diagnostics must be empty.
	 * @return bool Whether binding and required diagnostics are current.
	 */
	private static function driver_is_current( $database, string $table, bool $require_clean = true ): bool {
		if ( ! $database instanceof wpdb || ( $GLOBALS['wpdb'] ?? null ) !== $database || '' === trim( $table ) ) {
			return false;
		}
		$properties = get_object_vars( $database );
		return ( $properties['options'] ?? null ) === $table
			&& ( ! $require_clean || '' === ( $properties['last_error'] ?? null ) );
	}

	/**
	 * Observe idle state without taking or completing caller transactions.
	 *
	 * @phpstan-impure
	 *
	 * @param wpdb   $database Captured original database.
	 * @param string $table Captured options table.
	 * @return bool Whether the original idle binding remains proved.
	 */
	private static function idle_driver_is_current( $database, string $table ): bool {
		return self::driver_is_current( $database, $table )
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& self::driver_is_current( $database, $table );
	}

	/**
	 * Execute only initial insert, expired compare-replace or exact compare-delete.
	 *
	 * @phpstan-impure
	 *
	 * @param wpdb        $database Captured original database.
	 * @param string      $table Captured options table.
	 * @param string      $operation Finite lock mutation.
	 * @param string      $key One of the two fixed lock option names.
	 * @param string      $payload Exact serialized grant payload.
	 * @param string|null $preimage Exact observed expired payload for replacement.
	 * @return int|false Native zero/one acknowledgment or uncertainty.
	 */
	private static function write_lock( $database, string $table, string $operation, string $key, string $payload, ?string $preimage = null ) {
		$previous = null;
		$result   = false;
		try {
			if ( ! in_array( $key, array( self::lock_key( 'drive' ), self::lock_key( 'youtube' ) ), true ) || ! self::idle_driver_is_current( $database, $table ) ) {
				return false;
			}
			$previous = $database->suppress_errors( true );
			if ( ! self::valid_suppression( $previous ) || ! self::driver_is_current( $database, $table ) ) {
				return false;
			}
			$sql = match ( $operation ) {
				'insert' => $database->prepare( 'INSERT IGNORE INTO %i (option_name,option_value,autoload) VALUES(%s,%s,%s)', $table, $key, $payload, 'no' ),
				'replace' => null === $preimage ? false : $database->prepare( 'UPDATE %i SET option_value=%s,autoload=%s WHERE option_name=%s AND CAST(option_value AS BINARY)=CAST(%s AS BINARY)', $table, $payload, 'no', $key, $preimage ),
				'delete' => $database->prepare( 'DELETE FROM %i WHERE option_name=%s AND CAST(option_value AS BINARY)=CAST(%s AS BINARY)', $table, $key, $payload ),
				default => false,
			};
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! self::idle_driver_is_current( $database, $table ) ) {
				return false;
			}
			$native = $database->query( $sql );
			if ( in_array( $native, array( 0, 1 ), true ) && self::driver_is_current( $database, $table ) ) {
				$result = $native;
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					$restored = $database->suppress_errors( $previous );
					if ( ! self::valid_suppression( $restored ) || ! self::driver_is_current( $database, $table ) ) {
						$result = false;
					}
				} catch ( Throwable $error ) {
					$result = false;
				}
			}
		}
		return $result;
	}

	/**
	 * Validate the raw acknowledgment without trusting a declared native return type.
	 *
	 * @param mixed $value Native suppression acknowledgment.
	 * @return bool Whether the acknowledgment is an actual boolean.
	 */
	private static function valid_suppression( $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Evict each WordPress option cache view even when a compare-write loses.
	 *
	 * @param wpdb   $database Captured original database.
	 * @param string $table Captured options table.
	 * @param string $key Fixed lock option name.
	 * @return bool Whether cache callbacks preserved the original binding.
	 */
	private static function invalidate_lock_cache( $database, string $table, string $key ): bool {
		try {
			foreach ( array( $key, 'notoptions', 'alloptions' ) as $cache_key ) {
				if ( ! self::driver_is_current( $database, $table, false ) ) {
					return false;
				}
				wp_cache_delete( $cache_key, 'options' );
				if ( ! self::driver_is_current( $database, $table, false ) ) {
					return false;
				}
			}
			return true;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Apply the existing access-token freshness margin.
	 *
	 * @param array<mixed> $token Cached token fields.
	 * @return bool Whether the token remains fresh for more than one minute.
	 */
	private static function is_token_fresh( $token ) {
		$created    = (int) ( $token['created'] ?? 0 );
		$expires_in = (int) ( $token['expires_in'] ?? 0 );

		return ! empty( $token['access_token'] )
			&& $created > 0
			&& $expires_in > 0
			&& ( $created + $expires_in ) > ( time() + 60 );
	}

	/**
	 * Preserve the existing exact YouTube selector and Drive fallback.
	 *
	 * @param mixed $service Raw service selector.
	 * @return string Normalized service name.
	 */
	private static function normalize_service( $service ) {
		return 'youtube' === $service ? 'youtube' : 'drive';
	}

	/**
	 * Select one finite access-token cache key.
	 *
	 * @param mixed $service Raw service selector.
	 * @return string Fixed cache key.
	 */
	private static function cache_key( $service ) {
		return 'free_library_google_access_token_' . self::normalize_service( $service );
	}

	/**
	 * Select one finite refresh-lock option name.
	 *
	 * @param mixed $service Raw service selector.
	 * @return string Fixed lock key.
	 */
	private static function lock_key( $service ) {
		return 'free_library_google_refresh_lock_' . self::normalize_service( $service );
	}
}
