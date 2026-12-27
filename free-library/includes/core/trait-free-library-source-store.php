<?php
/**
 * What the stores of the folder import share.
 *
 * Both check the schema, read the completed scan they work for, own their
 * transaction and admit raw database cells. A class that uses this declares
 * SCHEMA_VERSION, SOURCE_SCHEMA_VERSION, MAX_COUNT and a static
 * failure( reason, state ) envelope.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

/**
 * Database port, scan admission and owned transaction of a source store.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
trait Free_Library_Source_Store {
	/**
	 * Generic database port with capability checks, not a native wpdb guarantee.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated canonical table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Optional raw verifier dependency whose report is admitted on use.
	 *
	 * @var mixed
	 */
	private $schema_verifier;
	/**
	 * Callable whose raw output is validated before timestamp use.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Whether this store retains its owned transaction state.
	 *
	 * @var bool
	 */
	private $in_transaction = false;

	/**
	 * Connection the transaction was started on, when it is known.
	 *
	 * @var int|null
	 */
	private $connection = null;
	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;
	/**
	 * Replaces the check of who may manage sources, or null.
	 *
	 * @var callable|null
	 */
	private $may;

	/**
	 * Configure the generic database port and optional raw dependency overrides.
	 *
	 * @param object $wpdb Generic object port; method results and public cells remain raw.
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @param mixed  $schema_verifier Raw optional read-only verifier dependency; its report is admitted later.
	 * @param mixed  $clock Raw optional clock factory; callback output is admitted later.
	 * @param callable|null $may Says whether an account may manage sources; the plugin's own rule by default.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $clock = null, ?callable $may = null ) {
		$this->set_store_ports( $wpdb, $table_prefix, $schema_verifier, $clock );
		$this->may = $may;
	}

	/**
	 * Admit and keep the ports, for the constructor and for a store that has its own.
	 *
	 * @param object $wpdb Database port.
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @param mixed  $schema_verifier Verifier dependency.
	 * @param mixed  $clock Clock factory.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	private function set_store_ports( object $wpdb, string $table_prefix, $schema_verifier, $clock ): void {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Whether an account may change what a person decides about sources.
	 *
	 * @param int $actor Account.
	 */
	private function may( int $actor ): bool {
		return (bool) ( $this->may ? call_user_func( $this->may, $actor ) : free_library_user_can_manage_sources( $actor ) );
	}

	/**
	 * Read a scan that may be analysed: completed, on its source's current generation.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_ref Validated scan reference.
	 * @return array{id:int,source_id:int}|array{failure:array<string,mixed>}
	 */
	private function read_scan( array $tables, string $scan_ref ): array {
		$row = $this->row( "SELECT ss.id, ss.source_id, ss.source_configuration_generation, ss.lifecycle_state, s.configuration_generation FROM {$tables['sessions']} ss INNER JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE ss.scan_fingerprint = %s LIMIT 1", array( hash( 'sha256', $scan_ref ) ) );
		if ( null === $row ) {
			return array( 'failure' => self::failure( 'not_found' ) );
		}
		$id        = is_array( $row ) ? self::positive_int( $row['id'] ?? null ) : null;
		$source_id = is_array( $row ) ? self::positive_int( $row['source_id'] ?? null ) : null;
		if ( false === $row || null === $id || null === $source_id ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		if ( 'completed' !== ( $row['lifecycle_state'] ?? null ) ) {
			return array( 'failure' => self::failure( 'scan_not_completed', 'conflict' ) );
		}
		if ( self::positive_int( $row['source_configuration_generation'] ?? null ) !== self::positive_int( $row['configuration_generation'] ?? null ) ) {
			return array( 'failure' => self::failure( 'superseded', 'conflict' ) );
		}
		return array(
			'id'        => $id,
			'source_id' => $source_id,
		);
	}

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Whether a table that the plugin's upgrade adds can be read yet.
	 *
	 * @param string $table Full table name.
	 */
	private function table_there( string $table ): bool {
		// Until the upgrade has run, a missing table is an answer and no error to log.
		$before = method_exists( $this->wpdb, 'suppress_errors' ) ? $this->wpdb->suppress_errors( true ) : null;
		$found  = null !== $this->rows( "SELECT id FROM {$table} WHERE id = %d", array( 0 ) );
		if ( null !== $before ) {
			$this->wpdb->suppress_errors( $before );
		}
		$this->clear_error();
		return $found;
	}

	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected keys.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Validate a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return null !== self::positive_int( $value ) && self::positive_int( $value ) <= self::MAX_COUNT;
	}

	/**
	 * Convert a nonnegative native or short decimal-text count.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function count_int( $value ): ?int {
		if ( is_int( $value ) && 0 <= $value ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 ? (int) $value : null;
	}

	/**
	 * Convert a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function positive_int( $value ): ?int {
		$count = self::count_int( $value );
		return null === $count || 0 === $count ? null : $count;
	}

	/**
	 * Validate a nullable lowercase hexadecimal value of one length.
	 *
	 * @param mixed $value Raw value to validate.
	 * @param int   $length Required length.
	 */
	private static function valid_nullable_hex( $value, int $length ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) === $length && 1 === preg_match( '/^[a-f0-9]+$/D', $value ) );
	}

	/**
	 * Validate the lowercase UUID spelling used by source records.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a scan reference as the scan store spells it.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $timestamp ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $timestamp ) ? $timestamp : null;
	}

	/**
	 * Start an owned transaction only after idle-session admission.
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed || ! method_exists( $this->wpdb, 'suppress_errors' ) || false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$started = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->connection     = Free_Library_Transaction_State::connection( $this->wpdb );
		$this->in_transaction = false !== $started && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Request commit and retain the existing uncertainty handling.
	 *
	 * @phpstan-impure
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
			// On another connection the transaction was gone before, and nothing was committed.
			$result = false !== $result && Free_Library_Transaction_State::connection( $this->wpdb ) === $this->connection;
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Request rollback while leaving explicit rereads authoritative.
	 *
	 * @phpstan-impure
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->in_transaction       = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Roll back and build a failure, reporting an unconfirmed rollback distinctly.
	 *
	 * @param string $reason Primary failure reason.
	 * @param string $state Primary result state.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * A condition for a write that belongs to the transaction. On a connection
	 * that came in place of the lost one the write would be kept without the others.
	 */
	private function on_this_connection(): string {
		return null === $this->connection ? '' : ' AND CONNECTION_ID() = ' . $this->connection;
	}

	/**
	 * Prepare and execute one write.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return int|null Affected rows, or null when the write failed.
	 */
	private function write( string $sql, array $args ): ?int {
		if ( $this->rollback_unconfirmed ) {
			return null;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return null;
		}
		return false === $result || $this->has_error() ? null : (int) $result;
	}

	/**
	 * Admit only an outer array row or the finite absence/failure sentinels.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = array() === $args ? $sql : $this->wpdb->prepare( $sql, $args ); // wpdb logs a notice for preparing without values.
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $row || false === $row ? null : ( is_array( $row ) ? $row : false ) );
	}

	/**
	 * Admit only outer array rows or a finite failure sentinel.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<int,RawRecord>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = array() === $args ? $sql : $this->wpdb->prepare( $sql, $args ); // wpdb logs a notice for preparing without values.
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( $this->has_error() || ! is_array( $rows ) ) {
			return null;
		}
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$normalized[] = $row;
		}
		return $normalized;
	}

	/**
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
}
