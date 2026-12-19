<?php
/**
 * Own the fixed settings, highlights and quick-filter advisory scopes on original sessions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

/**
 * One nonrecursive original-session advisory handle per request.
 *
 * First-party users must share this owner. Native advisory locks cannot identify
 * arbitrary raw release/reacquire generations on the same session outside it.
 */
final class Free_Library_Settings_Lock {
	/**
	 * Held handle or acquisition/release tombstone blocking nested acquisition.
	 *
	 * @var self|null
	 */
	private static ?self $held = null;

	/**
	 * Captured original native database.
	 *
	 * @var wpdb
	 */
	private wpdb $database;
	/**
	 * Captured options table binding.
	 *
	 * @var string
	 */
	private string $options;
	/**
	 * Captured native table prefix.
	 *
	 * @var string
	 */
	private string $prefix;
	/**
	 * Captured database-name input to the existing key algorithm.
	 *
	 * @var string
	 */
	private string $database_name;
	/**
	 * Captured current blog input to the existing key algorithm.
	 *
	 * @var string
	 */
	private string $blog = '0';
	/**
	 * Exact existing installation advisory key.
	 *
	 * @var string
	 */
	private string $key = '';
	/**
	 * Canonical positive original native connection identifier.
	 *
	 * @var string|null
	 */
	private ?string $connection_id = null;
	/**
	 * Whether one GET_LOCK execution was attempted after an absent-key proof.
	 *
	 * @var bool
	 */
	private bool $attempted = false;
	/**
	 * Whether all acquisition proofs succeeded.
	 *
	 * @var bool
	 */
	private bool $acquired = false;
	/**
	 * Whether this handle has been consumed or is being released.
	 *
	 * @var bool
	 */
	private bool $consumed = false;

	/**
	 * Whether this handle owns the fixed highlights scope instead of settings.
	 *
	 * @var bool
	 */
	private bool $highlights = false;
	/**
	 * Whether this handle owns the fixed quick-filter scope.
	 *
	 * @var bool
	 */
	private bool $quick_filters = false;


	/**
	 * Capture only already-admitted native fields, without invoking callbacks.
	 *
	 * @param wpdb   $database Original native database.
	 * @param string $options Original options table.
	 * @param string $prefix Original prefix.
	 * @param string $database_name Existing database-name key input.
	 */
	private function __construct( wpdb $database, string $options, string $prefix, string $database_name ) {
		$this->database      = $database;
		$this->options       = $options;
		$this->prefix        = $prefix;
		$this->database_name = $database_name;
	}

	/**
	 * Prevent an independent copy of an owned handle.
	 */
	private function __clone(): void {}

	/**
	 * Admit the existing zero-wait settings scope on one original idle session.
	 *
	 * @phpstan-impure
	 *
	 * @return self|'busy'|'unavailable' Owned handle or finite refusal.
	 */
	public static function acquire(): self|string {
		return self::acquire_scope( false );
	}

	/**
	 * Admit the existing highlights key through the shared ownership kernel.
	 *
	 * @phpstan-impure
	 *
	 * @return self|'busy'|'unavailable' Owned highlights handle or finite refusal.
	 */
	public static function acquire_highlights(): self|string {
		return self::acquire_scope( true );
	}

	/**
	 * Admit only the fixed quick-filter configuration scope.
	 *
	 * @phpstan-impure
	 *
	 * @return self|'busy'|'unavailable' Owned handle or finite refusal.
	 */
	public static function acquire_quick_filters(): self|string {
		return self::acquire_scope( false, true );
	}

	/**
	 * Admit one of the three fixed scopes on one original idle session.
	 *
	 * @phpstan-impure
	 *
	 * @param bool $highlights Whether to use the fixed highlights key.
	 * @param bool $quick_filters Whether to use the fixed quick-filter key.
	 * @return self|'busy'|'unavailable' Owned handle or finite refusal.
	 */
	private static function acquire_scope( bool $highlights, bool $quick_filters = false ): self|string {
		if ( null !== self::$held ) {
			return 'busy';
		}
		$handle   = null;
		$accepted = false;
		try {
			$database   = $GLOBALS['wpdb'] ?? null;
			$properties = is_object( $database ) ? get_object_vars( $database ) : array();
			$options    = $properties['options'] ?? null;
			$prefix     = $properties['prefix'] ?? null;
			if ( ! $database instanceof wpdb || ! is_string( $options ) || '' === trim( $options ) || ! is_string( $prefix ) ) {
				return 'unavailable';
			}
			$handle                = new self( $database, $options, $prefix, defined( 'DB_NAME' ) ? (string) DB_NAME : '' );
			$handle->highlights    = $highlights;
			$handle->quick_filters = $quick_filters;
			self::$held            = $handle;
			$handle->blog          = self::blog_id();
			$handle->key           = $highlights ? 'free_library_highlights' : ( $quick_filters ? 'fl_quick_filters_' : 'free_library_settings_' ) . substr( hash( 'sha256', $handle->database_name . '|' . $prefix . '|' . $handle->blog ), 0, 40 );
			if ( ! $handle->idle_is_current() ) {
				return 'unavailable';
			}
			$snapshot = $handle->snapshot( true );
			if ( null === $snapshot ) {
				return 'unavailable';
			}
			$handle->connection_id = $snapshot['connection_id'];
			if ( null !== $snapshot['lock_owner'] ) {
				return 'busy';
			}
			$row = $handle->native_row( 'acquire', true );
			$ack = self::acknowledgment( $row, 'acquired' );
			if ( 0 === $ack ) {
				// A proved zero did not acquire; never compensate another scope.
				$handle->attempted = false;
			}
			if ( null === $ack ) {
				return 'unavailable';
			}
			$after = $handle->snapshot( true );
			if ( null === $after || $handle->connection_id !== $after['connection_id'] || ! $handle->idle_is_current() ) {
				return 'unavailable';
			}
			$final = $handle->snapshot( true );
			if ( null === $final || $handle->connection_id !== $final['connection_id'] || ! $handle->binding_is_current( true ) ) {
				return 'unavailable';
			}
			if ( 0 === $ack ) {
				return 'busy';
			}
			if ( $handle->connection_id !== $after['lock_owner'] || $handle->connection_id !== $final['lock_owner'] ) {
				return 'unavailable';
			}
			$handle->acquired = true;
			$accepted         = true;
			return $handle;
		} catch ( Throwable $error ) {
			return 'unavailable';
		} finally {
			if ( ! $accepted && $handle instanceof self ) {
				$handle->release();
			}
		}
	}

	/**
	 * Return only an already-held handle after fresh native ownership proof.
	 *
	 * @phpstan-impure
	 *
	 * @return self|null Current original handle, without acquisition or adoption.
	 */
	public static function current(): ?self {
		$held = self::$held;
		return null !== $held && $held->is_current() && self::$held === $held ? $held : null;
	}

	/**
	 * Reprove binding, idle state, native session and advisory ownership.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether the original handle remains current and owned.
	 */
	public function is_current(): bool {
		return ! $this->highlights && ! $this->quick_filters && $this->owns_current_scope();
	}

	/**
	 * Reprove ownership only for a highlights handle.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether the original highlights handle remains owned.
	 */
	public function is_highlights_current(): bool {
		return $this->highlights && $this->owns_current_scope();
	}

	/**
	 * Reprove ownership only for a quick-filter handle.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether the original quick-filter handle remains owned.
	 */
	public function is_quick_filters_current(): bool {
		return $this->quick_filters && $this->owns_current_scope();
	}

	/**
	 * Reprove binding, idle state, native session and the captured fixed key.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether the original handle remains current and owned.
	 */
	private function owns_current_scope(): bool {
		try {
			if ( $this->consumed || ! $this->acquired || self::$held !== $this || ! $this->idle_is_current() ) {
				return false;
			}
			$snapshot = $this->snapshot( true );
			if ( null === $snapshot || $this->connection_id !== $snapshot['connection_id'] || $this->connection_id !== $snapshot['lock_owner'] || ! $this->idle_is_current() ) {
				return false;
			}
			$final = $this->snapshot( true );
			return null !== $final && $this->connection_id === $final['connection_id']
				&& $this->connection_id === $final['lock_owner'] && $this->binding_is_current( true )
				&& ! $this->consumed && self::$held === $this;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Consume only this handle, retaining its tombstone throughout finite cleanup.
	 *
	 * @return void
	 */
	public function release(): void {
		if ( $this->consumed ) {
			return;
		}
		$this->consumed = true;
		try {
			if ( ! $this->attempted || null === $this->connection_id ) {
				return;
			}
			$snapshot = $this->snapshot( false );
			if ( null === $snapshot || $this->connection_id !== $snapshot['connection_id'] || $this->connection_id !== $snapshot['lock_owner'] ) {
				return;
			}
			// The CASE also checks the original session/owner at native execution.
			$released = self::acknowledgment( $this->native_row( 'release', false ), 'released' );
			if ( null === $released ) {
				return;
			}
		} catch ( Throwable $error ) {
			// Unknown ownership is left to connection teardown, without retry.
			return;
		} finally {
			if ( self::$held === $this ) {
				self::$held = null;
			}
		}
	}

	/**
	 * Capture the exact existing blog key input.
	 *
	 * @return string Existing string-normalized blog identifier.
	 */
	private static function blog_id(): string {
		return function_exists( 'get_current_blog_id' ) ? (string) get_current_blog_id() : '0';
	}

	/**
	 * Prove current native diagnostics and, when required, every captured binding.
	 *
	 * @phpstan-impure
	 *
	 * @param bool $current Whether current global/prefix/blog/table bindings are required.
	 * @param bool $require_clean Whether existing diagnostics must already be clean.
	 * @return bool Whether the selected original proof remains valid.
	 */
	private function binding_is_current( bool $current, bool $require_clean = true ): bool {
		if ( $current && ( $GLOBALS['wpdb'] ?? null ) !== $this->database ) {
			return false;
		}
		$blog       = $current ? self::blog_id() : $this->blog;
		$properties = get_object_vars( $this->database );
		return ( ! $require_clean || '' === ( $properties['last_error'] ?? null ) )
			&& ( ! $current || ( ( $GLOBALS['wpdb'] ?? null ) === $this->database
				&& ( $properties['options'] ?? null ) === $this->options && ( $properties['prefix'] ?? null ) === $this->prefix
				&& $blog === $this->blog && ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) === $this->database_name ) );
	}

	/**
	 * Observe idle state without taking or completing caller work.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether the original current binding remains idle.
	 */
	private function idle_is_current(): bool {
		return $this->binding_is_current( true )
			&& false === Free_Library_Transaction_State::is_active( $this->database )
			&& $this->binding_is_current( true );
	}

	/**
	 * Read the fixed session/advisory snapshot through fresh native metadata.
	 *
	 * @param bool $current Whether ordinary current binding is required.
	 * @return array{connection_id:string,lock_owner:string|null}|null Admitted snapshot.
	 */
	private function snapshot( bool $current ): ?array {
		$row = $this->native_row( 'snapshot', $current );
		if ( null === $row || 2 !== count( $row ) || ! array_key_exists( 'connection_id', $row ) || ! array_key_exists( 'lock_owner', $row ) ) {
			return null;
		}
		$connection = self::positive_id( $row['connection_id'] );
		$owner      = null === $row['lock_owner'] ? null : self::positive_id( $row['lock_owner'] );
		if ( null === $connection || ( null !== $row['lock_owner'] && null === $owner ) ) {
			return null;
		}
		return array(
			'connection_id' => $connection,
			'lock_owner'    => $owner,
		);
	}

	/**
	 * Execute only fixed snapshot, guarded GET_LOCK or guarded RELEASE_LOCK reads.
	 *
	 * @phpstan-impure
	 *
	 * @param string $operation Finite native operation.
	 * @param bool   $current Whether ordinary current binding is required.
	 * @return array<string,mixed>|null One fresh admitted native row or uncertainty.
	 */
	private function native_row( string $operation, bool $current ): ?array {
		$previous = null;
		$result   = null;
		try {
			if ( ! $this->binding_is_current( $current, $current ) ) {
				return null;
			}
			$previous = $this->database->suppress_errors( true );
			if ( ! self::valid_suppression( $previous ) || ! $this->binding_is_current( $current, $current ) ) {
				return null;
			}
			$sql = match ( $operation ) {
				'snapshot' => $this->database->prepare( 'SELECT CONNECTION_ID() AS connection_id, IS_USED_LOCK(%s) AS lock_owner', $this->key ),
				'acquire' => null === $this->connection_id ? false : $this->database->prepare( 'SELECT CASE WHEN CAST(CONNECTION_ID() AS CHAR)=%s AND IS_USED_LOCK(%s) IS NULL THEN GET_LOCK(%s,0) ELSE 0 END AS acquired', $this->connection_id, $this->key, $this->key ),
				'release' => null === $this->connection_id ? false : $this->database->prepare( 'SELECT CASE WHEN CAST(CONNECTION_ID() AS CHAR)=%s AND CAST(IS_USED_LOCK(%s) AS CHAR)=%s THEN RELEASE_LOCK(%s) ELSE NULL END AS released', $this->connection_id, $this->key, $this->connection_id, $this->key ),
				default => false,
			};
			if ( ! is_string( $sql ) || '' === trim( $sql ) || ! $this->binding_is_current( $current, $current )
				|| ( 'acquire' === $operation && ! $this->idle_is_current() ) ) {
				return null;
			}
			$this->database->num_rows    = 0;
			$this->database->last_result = array();
			if ( 'acquire' === $operation ) {
				$this->attempted = true;
			}
			$row        = $this->database->get_row( $sql, ARRAY_A );
			$properties = get_object_vars( $this->database );
			$rows       = $properties['last_result'] ?? null;
			if ( $this->binding_is_current( $current ) && is_array( $row ) && 1 === ( $properties['num_rows'] ?? null )
				&& is_array( $rows ) && array_is_list( $rows ) && 1 === count( $rows ) && $rows[0] instanceof stdClass && get_object_vars( $rows[0] ) === $row ) {
				$result = $row;
			}
		} catch ( Throwable $error ) {
			$result = null;
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					$restored = $this->database->suppress_errors( $previous );
					if ( ! self::valid_suppression( $restored ) || ! $this->binding_is_current( $current ) ) {
						$result = null;
					}
				} catch ( Throwable $error ) {
					$result = null;
				}
			}
		}
		return $result;
	}

	/**
	 * Admit only the actual boolean suppression acknowledgment.
	 *
	 * @param mixed $value Raw native acknowledgment.
	 * @return bool Whether the value is an actual boolean.
	 */
	private static function valid_suppression( $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Admit only exact native numeric zero/one scalar acknowledgments.
	 *
	 * @param array<string,mixed>|null $row Native one-column row.
	 * @param string                   $column Fixed native result column.
	 * @return int|null Zero/one acknowledgment or uncertainty.
	 */
	private static function acknowledgment( ?array $row, string $column ): ?int {
		if ( null === $row || 1 !== count( $row ) || ! array_key_exists( $column, $row ) || ! in_array( $row[ $column ], array( 0, '0', 1, '1' ), true ) ) {
			return null;
		}
		return (int) $row[ $column ];
	}

	/**
	 * Keep positive native session identifiers canonical without integer truncation.
	 *
	 * @param mixed $value Raw native connection identifier.
	 * @return string|null Canonical positive decimal identifier.
	 */
	private static function positive_id( $value ): ?string {
		if ( is_int( $value ) ) {
			return 0 < $value ? (string) $value : null;
		}
		return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]*\z/', $value ) ? $value : null;
	}
}
