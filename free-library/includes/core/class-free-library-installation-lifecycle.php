<?php
/**
 * Activation-only provenance marker for unequivocally fresh installations.
 *
 * This boundary is deliberately not used by bootstrap, REST, setup reads, or
 * upgrade checks. A missing or uncertain marker always leaves activation on
 * the established legacy path.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Classify fresh-install activation and verify lifecycle-marker transitions. */
final class Free_Library_Installation_Lifecycle {
	const OPTION_NAME         = 'free_library_installation_lifecycle';
	const SCHEMA_VERSION      = 1;
	const ORIGIN              = 'fresh_post_p2_06b';
	const STATUS_INITIALIZING = 'initializing';
	const STATUS_READY        = 'ready';
	const MODE_LEGACY         = 'legacy';

	/**
	 * Classify one explicit plugin activation.
	 *
	 * @return string One of MODE_LEGACY, STATUS_INITIALIZING, or STATUS_READY.
	 */
	public static function classify_activation() {
		$marker = self::read_marker();
		if ( 'valid' === $marker['state'] ) {
			return $marker['status'];
		}
		if ( 'absent' !== $marker['state'] ) {
			return self::MODE_LEGACY;
		}

		if ( ! self::has_no_prior_footprint() ) {
			return self::MODE_LEGACY;
		}

		$payload = array(
			'schema_version'   => self::SCHEMA_VERSION,
			'origin'           => self::ORIGIN,
			'bootstrap_status' => self::STATUS_INITIALIZING,
		);
		// The fourth argument is intentionally explicit: this private marker is
		// never part of the all-options autoload set.
		add_option( self::OPTION_NAME, $payload, '', false );

		$winner = self::read_marker();
		return 'valid' === $winner['state'] ? $winner['status'] : self::MODE_LEGACY;
	}

	/**
	 * Prove that the private activation marker is valid without changing state.
	 *
	 * This is intentionally a boolean boundary. It does not classify an
	 * installation, expose the marker status, normalize the option, or repair
	 * caches. Any missing, malformed, autoloaded, or ambiguous value is false.
	 *
	 * @return bool True when the private marker has a valid current status.
	 */
	public static function has_valid_marker() {
		try {
			$marker = self::read_marker();
		} catch ( Throwable $exception ) {
			return false;
		}

		return 'valid' === $marker['state']
			&& isset( $marker['status'] )
			&& in_array( $marker['status'], array( self::STATUS_INITIALIZING, self::STATUS_READY ), true );
	}

	/**
	 * Advance an activation marker only after a successful storage bootstrap.
	 *
	 * @param string $expected_version Exact plugin version that storage bootstrap
	 *     must have persisted before provenance can advance.
	 * @return bool True when the exact marker is ready (including an already
	 *     ready marker); false leaves an initializing marker unchanged.
	 */
	public static function mark_ready( $expected_version ) {
		$marker = self::read_marker();
		if ( 'valid' !== $marker['state'] ) {
			return false;
		}
		if ( self::STATUS_READY === $marker['status'] ) {
			return true;
		}
		if ( self::STATUS_INITIALIZING !== $marker['status'] ) {
			return false;
		}
		if ( '' === $expected_version || ! self::has_bootstrap_postconditions( $expected_version ) ) {
			return false;
		}

		return self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY );
	}

	/**
	 * Put a marked-ready installation back into resumable bootstrap state before
	 * recovery DDL. Failure or ambiguity that cannot be proved by exact readback
	 * must suppress recovery work.
	 *
	 * @return bool True when the marker is verified in initializing state.
	 */
	public static function prepare_storage_recovery() {
		$marker = self::read_marker();
		if ( 'valid' !== $marker['state'] || self::STATUS_READY !== $marker['status'] ) {
			return false;
		}
		return self::compare_and_swap_marker( self::STATUS_READY, self::STATUS_INITIALIZING );
	}

	/**
	 * Compare and verify one exact lifecycle-marker status transition.
	 *
	 * @param string $from_status Exact current bootstrap status.
	 * @param string $to_status Exact target bootstrap status.
	 * @return bool True when exact readback confirms the target status.
	 */
	private static function compare_and_swap_marker( $from_status, $to_status ) {
		$from = self::marker_payload( $from_status );
		$to   = self::marker_payload( $to_status );

		global $wpdb;
		$wpdb->last_error = '';
		try {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s AND autoload IN ('no', 'off', 'auto-off')",
					serialize( $to ),
					self::OPTION_NAME,
					serialize( $from )
				)
			);
		} catch ( Throwable $exception ) {
			// Readback below remains authoritative even when the mutation result is
			// ambiguous (for example, a connection failure after commit).
		}

		self::invalidate_option_caches();
		$verified = self::read_marker();
		return 'valid' === $verified['state'] && $to_status === $verified['status'];
	}

	/**
	 * Build the exact schema-v1 marker payload for one bootstrap status.
	 *
	 * @param string $status Closed bootstrap status.
	 * @return array{schema_version:int,origin:string,bootstrap_status:string} Marker fields in canonical order.
	 */
	private static function marker_payload( $status ) {
		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'origin'           => self::ORIGIN,
			'bootstrap_status' => $status,
		);
	}

	/**
	 * Require the two legacy lifecycle values that make a completed storage
	 * bootstrap observable. Raw reads avoid treating a stale option cache as a
	 * successful write and deliberately accept update_option() no-op results.
	 *
	 * @param string $expected_version Exact current plugin version.
	 * @return bool True when both raw storage postconditions match.
	 */
	private static function has_bootstrap_postconditions( $expected_version ) {
		$version = self::read_raw_option( 'free_library_version' );
		$pending = self::read_raw_option( 'free_library_localization_migration_pending' );
		return is_array( $version )
			&& is_array( $pending )
			&& array_key_exists( 'option_value', $version )
			&& array_key_exists( 'option_value', $pending )
			&& is_string( $version['option_value'] )
			&& is_string( $pending['option_value'] )
			&& $expected_version === $version['option_value']
			&& 'no' === $pending['option_value'];
	}

	/**
	 * Read one exact option value directly from the options table.
	 *
	 * @param string $option_name Exact owned lifecycle state option.
	 * @return array<string,mixed>|null Row containing the raw option value, an empty array when absent, or null on error/ambiguity.
	 */
	private static function read_raw_option( $option_name ) {
		global $wpdb;
		$query = $wpdb->prepare(
			"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			$option_name
		);
		return self::query_row( $query, $wpdb );
	}

	/**
	 * Determine whether the items table is present for a marked-ready recovery.
	 *
	 * @param mixed $database Optional database manager. The argument is
	 *     intentionally structural so activation can retain the existing table
	 *     naming owner without making this class depend on that class.
	 * @return bool|null True or false when verified; null on database error or ambiguity.
	 */
	public static function items_table_exists( $database = null ) {
		global $wpdb;
		if ( null === $database || ! is_object( $database ) || ! method_exists( $database, 'get_table_name' ) ) {
			return null;
		}

		$table = $database->get_table_name( 'items' );
		if ( ! is_string( $table ) || '' === $table ) {
			return null;
		}

		$result = self::query_rows(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ),
			$wpdb
		);
		if ( null === $result ) {
			return null;
		}

		return ! empty( $result );
	}

	/**
	 * Read and validate the raw non-autoloaded lifecycle marker.
	 *
	 * @return array{state:'absent'|'valid'|'invalid'|'error',status?:string} Marker state and status when valid.
	 */
	private static function read_marker() {
		global $wpdb;
		$query = $wpdb->prepare(
			"SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
			self::OPTION_NAME
		);
		$row   = self::query_row( $query, $wpdb );
		if ( null === $row ) {
			return array( 'state' => 'error' );
		}
		if ( array() === $row ) {
			return array( 'state' => 'absent' );
		}
		if ( ! isset( $row['option_value'], $row['autoload'] ) || ! self::is_non_autoloaded( $row['autoload'] ) ) {
			return array( 'state' => 'invalid' );
		}

		$decoded = self::decode_marker( $row['option_value'] );
		if ( ! is_array( $decoded ) || array( 'schema_version', 'origin', 'bootstrap_status' ) !== array_keys( $decoded ) ) {
			return array( 'state' => 'invalid' );
		}
		if ( self::SCHEMA_VERSION !== $decoded['schema_version'] || self::ORIGIN !== $decoded['origin'] ) {
			return array( 'state' => 'invalid' );
		}
		if ( ! in_array( $decoded['bootstrap_status'], array( self::STATUS_INITIALIZING, self::STATUS_READY ), true ) ) {
			return array( 'state' => 'invalid' );
		}

		return array(
			'state'  => 'valid',
			'status' => $decoded['bootstrap_status'],
		);
	}

	/**
	 * Decode only raw serialized scalar/array option data. Serialized classes
	 * are never allowed to enter the activation decision boundary.
	 *
	 * @param mixed $raw Raw database option value.
	 * @return mixed Native decoded value, with null also representing rejected input.
	 */
	private static function decode_marker( $raw ) {
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$decoded = @unserialize( $raw, array( 'allowed_classes' => false ) );
		if ( false === $decoded && 'b:0;' !== $raw ) {
			return null;
		}
		return $decoded;
	}

	/**
	 * Check whether a database autoload value is outside WordPress autoload sets.
	 *
	 * @param mixed $autoload Database autoload value.
	 * @return bool True when the stored value is non-autoloaded.
	 */
	private static function is_non_autoloaded( $autoload ) {
		return is_string( $autoload ) && in_array( strtolower( $autoload ), array( 'no', 'off', 'auto-off' ), true );
	}

	/**
	 * Invalidate option caches before the exact raw marker readback.
	 *
	 * @return void
	 */
	private static function invalidate_option_caches() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * All probes are bounded and fail closed. The result intentionally contains
	 * no SQL, row contents, or other database data.
	 *
	 * @return bool True only when bounded raw probes find no prior footprint.
	 */
	private static function has_no_prior_footprint() {
		global $wpdb;

		$option_pattern = $wpdb->esc_like( 'free_library_' ) . '%';
		$option_query   = $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s LIMIT 1",
			$option_pattern,
			self::OPTION_NAME
		);
		$option_rows    = self::query_rows( $option_query, $wpdb );
		if ( null === $option_rows ) {
			return false;
		}
		if ( ! empty( $option_rows ) ) {
			return false;
		}

		$table_prefixes = array();
		foreach ( array( $wpdb->prefix, $wpdb->base_prefix ) as $prefix ) {
			if ( is_string( $prefix ) && '' !== $prefix && ! in_array( $prefix, $table_prefixes, true ) ) {
				$table_prefixes[] = $prefix;
			}
		}
		if ( array() === $table_prefixes ) {
			return false;
		}
		foreach ( $table_prefixes as $prefix ) {
			$table_query = $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'free_library_' ) . '%' );
			$table_rows  = self::query_rows( $table_query, $wpdb );
			if ( null === $table_rows || ! empty( $table_rows ) ) {
				return false;
			}
		}

		$page_query = $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_content LIKE %s LIMIT 1",
			'page',
			'%' . $wpdb->esc_like( '[free_library' ) . '%'
		);
		$page_rows  = self::query_rows( $page_query, $wpdb );
		if ( null === $page_rows || ! empty( $page_rows ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Run a prepared bounded query and return its rows when the database result is clear.
	 *
	 * @param mixed $query Prepared query.
	 * @param mixed $database WordPress database object.
	 * @return array<int,array<string,mixed>>|null Query rows, an empty array when none exist, or null on error/ambiguity.
	 */
	private static function query_rows( $query, $database ) {
		if ( ! is_string( $query ) || '' === $query || ! is_object( $database ) || ! method_exists( $database, 'get_results' ) ) {
			return null;
		}
		try {
			$database->last_error = '';
			$rows                 = $database->get_results( $query, ARRAY_A );
			if ( ! empty( $database->last_error ) || ! is_array( $rows ) ) {
				return null;
			}
		} catch ( Throwable $exception ) {
			return null;
		}

		return $rows;
	}

	/**
	 * Run a prepared bounded query and return its row when the database result is clear.
	 *
	 * @param mixed $query Prepared query.
	 * @param mixed $database WordPress database object.
	 * @return array<string,mixed>|null Query row, an empty array when absent, or null on error/ambiguity.
	 */
	private static function query_row( $query, $database ) {
		if ( ! is_string( $query ) || '' === $query || ! is_object( $database ) || ! method_exists( $database, 'get_row' ) ) {
			return null;
		}
		try {
			$database->last_error = '';
			$row                  = $database->get_row( $query, ARRAY_A );
			if ( ! empty( $database->last_error ) ) {
				return null;
			}
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( null === $row ) {
			return array();
		}
		return is_array( $row ) ? $row : null;
	}
}
