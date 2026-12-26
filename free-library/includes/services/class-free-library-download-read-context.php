<?php
/**
 * Passive download selection under one original WordPress read origin.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

/**
 * Retain a download read origin without retaining authority decisions.
 */
final class Free_Library_Download_Read_Context {

	/**
	 * Original WordPress-compatible database port, never rebased to globals.
	 *
	 * @var object
	 */
	private readonly object $database;

	/**
	 * Native WordPress actor, including anonymous zero.
	 *
	 * @var int
	 */
	private readonly int $actor_id;

	/**
	 * Captured items table identifier.
	 *
	 * @var string
	 */
	private readonly string $items_table;

	/**
	 * Captured canonical versions table identifier.
	 *
	 * @var string
	 */
	private readonly string $versions_table;

	/**
	 * Retain the captured origin and table names without performing reads.
	 *
	 * @param object $database Original WordPress-compatible database port.
	 * @param int    $actor_id Native current WordPress actor.
	 * @param string $items_table Items table identifier.
	 * @param string $versions_table Canonical versions table identifier.
	 */
	private function __construct( object $database, int $actor_id, string $items_table, string $versions_table ) {
		$this->database       = $database;
		$this->actor_id       = $actor_id;
		$this->items_table    = $items_table;
		$this->versions_table = $versions_table;
	}

	/**
	 * Capture the original database, actor and table names without SQL or I/O.
	 *
	 * @return self|WP_Error Captured context or finite unavailability.
	 */
	public static function capture(): self|WP_Error {
		global $wpdb;
		try {
			if ( ! is_object( $wpdb ) || ! is_callable( array( $wpdb, 'prepare' ) )
				|| ! is_callable( array( $wpdb, 'get_var' ) ) || ! is_callable( array( $wpdb, 'get_row' ) ) ) {
				return self::unavailable();
			}
			$database = $wpdb;
			$actor_id = get_current_user_id();
			if ( $wpdb !== $database || ! self::valid_actor( $actor_id ) ) {
				return self::unavailable();
			}
			$manager        = Free_Library_Database::instance();
			$items_table    = $manager->get_table_name( 'items' );
			$versions_table = $manager->get_table_name( 'item_versions' );
			if ( ! is_string( $items_table ) || '' === trim( $items_table )
				|| ! is_string( $versions_table ) || '' === trim( $versions_table ) ) {
				return self::unavailable();
			}
			$context = new self( $database, $actor_id, $items_table, $versions_table );
			$error   = $context->guard();
			return null !== $error ? $error : $context;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Reprove database identity before and after looking up the current actor.
	 *
	 * Each call observes ambient state again; a prior result cannot be retained.
	 *
	 * @phpstan-impure
	 * @return WP_Error|null Finite unavailability if the original origin drifted.
	 */
	public function guard(): ?WP_Error {
		global $wpdb;
		try {
			if ( $wpdb !== $this->database ) {
				return self::unavailable();
			}
			$actor_id = get_current_user_id();
			if ( $wpdb !== $this->database || ! self::valid_actor( $actor_id ) || $actor_id !== $this->actor_id ) {
				return self::unavailable();
			}
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		return null;
	}

	/**
	 * Select the existing preferred main or dub version for one item.
	 *
	 * @param int $item_id Requested positive item identifier.
	 * @return stdClass|WP_Error Untouched native row or finite refusal.
	 */
	public function read_item_version( int $item_id ): stdClass|WP_Error {
		return $this->read_selected_version( $item_id, true );
	}

	/**
	 * Select one exact existing version.
	 * Detached LMS working copies retain zero item identity; separate request
	 * permissions own their current authority before this passive selection.
	 *
	 * A caller that passes `$with_waiting` must ask
	 * Free_Library_Policy_Service::allows_version_state() before serving the row.
	 *
	 * @param int  $version_id Requested positive version identifier.
	 * @param bool $with_waiting Whether an edition that waits to be published is read too.
	 * @return stdClass|WP_Error Untouched native row or finite refusal.
	 */
	public function read_version( int $version_id, bool $with_waiting = false ): stdClass|WP_Error {
		return $this->read_selected_version( $version_id, false, false, $with_waiting );
	}

	/**
	 * Select only the exact version identity needed for ordinary permission reads.
	 *
	 * @param int  $version_id Requested positive version identifier.
	 * @param bool $with_waiting As for read_version().
	 * @return stdClass|WP_Error Untouched native identity row or finite refusal.
	 */
	public function read_version_identity( int $version_id, bool $with_waiting = false ): stdClass|WP_Error {
		return $this->read_selected_version( $version_id, false, true, $with_waiting );
	}

	/**
	 * Read the exact current item without changing its fields.
	 *
	 * @param int $item_id Requested positive item identifier.
	 * @return stdClass|WP_Error Untouched native row or finite refusal.
	 */
	public function read_item( int $item_id ): stdClass|WP_Error {
		if ( $item_id < 1 ) {
			return self::missing();
		}
		try {
			$error = $this->guard();
			if ( null !== $error ) {
				return $error;
			}
			$prepared_query = $this->database->prepare( 'SELECT * FROM %i WHERE id = %d', $this->items_table, $item_id );
			$error          = $this->guard();
			if ( null !== $error || ! is_string( $prepared_query ) || '' === trim( $prepared_query ) ) {
				return self::unavailable();
			}
			$record     = $this->database->get_row( $prepared_query );
			$diagnostic = $this->database->last_error ?? null;
			$error      = $this->guard();
			if ( null !== $error || ! is_string( $diagnostic ) || '' !== $diagnostic ) {
				return self::unavailable();
			}
			if ( null === $record ) {
				return self::missing();
			}
			if ( ! $record instanceof stdClass || self::positive_id( $record->id ?? null ) !== $item_id ) {
				return self::unavailable();
			}
			return $record;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Distinguish exact column presence from clean legacy absence.
	 *
	 * @return bool|WP_Error Whether readiness is supported, or finite unavailability.
	 */
	private function has_readiness(): bool|WP_Error {
		try {
			$error = $this->guard();
			if ( null !== $error ) {
				return $error;
			}
			$prepared_query = $this->database->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $this->versions_table, 'readiness_status' );
			$error          = $this->guard();
			if ( null !== $error || ! is_string( $prepared_query ) || '' === trim( $prepared_query ) ) {
				return self::unavailable();
			}
			$column     = $this->database->get_var( $prepared_query );
			$diagnostic = $this->database->last_error ?? null;
			$error      = $this->guard();
			if ( null !== $error || ! is_string( $diagnostic ) || '' !== $diagnostic ) {
				return self::unavailable();
			}
			if ( null === $column ) {
				return false;
			}
			return 'readiness_status' === $column ? true : self::unavailable();
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Apply the retained literal selectors through the captured database.
	 *
	 * @param int  $id Requested positive item or version identifier.
	 * @param bool $by_item Whether to select the preferred version for an item.
	 * @param bool $identity_only Whether to select only version identity fields.
	 * @param bool $with_waiting Whether the state `waiting` is admitted beside `ready`.
	 * @return stdClass|WP_Error Untouched native row or finite refusal.
	 */
	private function read_selected_version( int $id, bool $by_item, bool $identity_only = false, bool $with_waiting = false ): stdClass|WP_Error {
		if ( $id < 1 ) {
			return self::missing();
		}
		$has_readiness = $this->has_readiness();
		if ( is_wp_error( $has_readiness ) ) {
			return $has_readiness;
		}
		try {
			$error = $this->guard();
			if ( null !== $error ) {
				return $error;
			}
			$states = $with_waiting ? "readiness_status IN ('ready','waiting')" : "readiness_status='ready'";
			if ( $identity_only ) {
				if ( $has_readiness ) {
					$prepared_query = $this->database->prepare(
						"SELECT id, item_id, readiness_status FROM %i WHERE id = %d AND {$states} AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined')",
						$this->versions_table,
						$id
					);
				} else {
					$prepared_query = $this->database->prepare(
						"SELECT id, item_id FROM %i WHERE id = %d AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined')",
						$this->versions_table,
						$id
					);
				}
			} elseif ( $by_item ) {
				if ( $has_readiness ) {
					$prepared_query = $this->database->prepare(
						"SELECT * FROM %i WHERE item_id = %d AND version_role IN ('main','dub') AND readiness_status='ready' AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined') ORDER BY (version_role = 'main') DESC, is_primary DESC, id ASC LIMIT 1",
						$this->versions_table,
						$id
					);
				} else {
					$prepared_query = $this->database->prepare(
						"SELECT * FROM %i WHERE item_id = %d AND version_role IN ('main','dub') AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined') ORDER BY (version_role = 'main') DESC, is_primary DESC, id ASC LIMIT 1",
						$this->versions_table,
						$id
					);
				}
			} elseif ( $has_readiness ) {
				$prepared_query = $this->database->prepare(
					"SELECT * FROM %i WHERE id = %d AND {$states} AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined')",
					$this->versions_table,
					$id
				);
			} else {
				$prepared_query = $this->database->prepare(
					"SELECT * FROM %i WHERE id = %d AND source_value IS NOT NULL AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined')",
					$this->versions_table,
					$id
				);
			}
			$error = $this->guard();
			if ( null !== $error || ! is_string( $prepared_query ) || '' === trim( $prepared_query ) ) {
				return self::unavailable();
			}
			$record     = $this->database->get_row( $prepared_query );
			$diagnostic = $this->database->last_error ?? null;
			$error      = $this->guard();
			if ( null !== $error || ! is_string( $diagnostic ) || '' !== $diagnostic ) {
				return self::unavailable();
			}
			if ( null === $record ) {
				return self::missing();
			}
			if ( ! $record instanceof stdClass ) {
				return self::unavailable();
			}
			$version_id = self::positive_id( $record->id ?? null );
			// Only full exact-version selection admits the native detached-copy sentinel.
			$detached = ! $by_item && ! $identity_only && in_array( $record->item_id ?? null, array( 0, '0' ), true );
			$item_id  = $detached ? 0 : self::positive_id( $record->item_id ?? null );
			if ( null === $version_id || null === $item_id || ( $by_item ? $item_id : $version_id ) !== $id
				|| ( $has_readiness && ! in_array( $record->readiness_status ?? null, $with_waiting ? array( 'ready', 'waiting' ) : array( 'ready' ), true ) ) ) {
				return self::unavailable();
			}
			return $record;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Admit the native WordPress principal without coercion or delegation.
	 *
	 * @param mixed $actor_id Native current-principal value.
	 * @return bool Whether the value is a non-negative native integer.
	 */
	private static function valid_actor( mixed $actor_id ): bool {
		return is_int( $actor_id ) && $actor_id >= 0;
	}

	/**
	 * Admit a positive native integer or decimal string without changing the row.
	 *
	 * @param mixed $value Native identifier cell.
	 * @return int|null Positive identifier in the native integer range.
	 */
	private static function positive_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]+$/D', $value ) ) {
			return null;
		}
		$digits  = ltrim( $value, '0' );
		$maximum = (string) PHP_INT_MAX;
		if ( '' === $digits || strlen( $digits ) > strlen( $maximum )
			|| ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $digits;
	}

	/**
	 * Return the existing finite download-unavailable message.
	 *
	 * @return WP_Error Redacted read refusal.
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'download_unavailable', __( 'The download could not be verified. Please try again.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Preserve the clean missing-file result.
	 *
	 * @return WP_Error Existing missing-file refusal.
	 */
	private static function missing(): WP_Error {
		return new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
	}
}
