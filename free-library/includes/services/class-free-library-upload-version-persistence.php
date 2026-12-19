<?php
/**
 * Persist and prove item-less upload staging versions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/../core/class-free-library-transaction-state.php';
}

/** Owns only fixed-field staging-version persistence and exact readback. */
final class Free_Library_Upload_Version_Persistence {
	/**
	 * The exact selected canonical version projection, excluding physical-only columns.
	 *
	 * @var list<string>
	 */
	private const VERSION_FIELDS = array(
		'item_id',
		'author_id',
		'file_type',
		'source_type',
		'source_value',
		'is_encrypted',
		'original_filename',
		'readiness_status',
		'playback_compatible',
		'provider_managed',
		'source_hash',
		'date_created',
		'version_role',
		'language_code',
		'timeline_group',
		'source_version_id',
		'source_metadata',
	);

	/**
	 * Integer fields whose database representation may be an integer or canonical decimal string.
	 *
	 * @var list<string>
	 */
	private const INTEGER_FIELDS = array(
		'id',
		'item_id',
		'author_id',
		'is_encrypted',
		'playback_compatible',
		'provider_managed',
		'source_version_id',
	);

	/**
	 * Nullable string fields in the selected projection.
	 *
	 * @var list<string>
	 */
	private const NULLABLE_STRING_FIELDS = array(
		'original_filename',
		'language_code',
		'source_hash',
		'source_metadata',
	);

	/**
	 * The explicitly supplied database owner; never rebound from the global.
	 *
	 * @var wpdb
	 */
	private object $database;

	/**
	 * The principal captured by the authorized caller.
	 *
	 * @var int
	 */
	private int $principal_id;

	/**
	 * Capture one original driver and positive WordPress principal without doing I/O.
	 *
	 * @param wpdb $database     Original WordPress database object.
	 * @param int  $principal_id Captured native positive principal ID.
	 */
	public function __construct( // phpcs:ignore Squiz.Commenting.FunctionComment.IncorrectTypeHint -- PHPDoc carries wpdb shape; native object admits compatible database ports.
		object $database,
		int $principal_id
	) {
		$this->database     = $database;
		$this->principal_id = $principal_id;
	}

	/**
	 * Check identity only for the caller's detached workflow boundaries.
	 *
	 * This grants no policy, transaction, readiness or persisted-row authority.
	 *
	 * @phpstan-impure
	 */
	public function is_current(): bool {
		return $this->context_matches();
	}

	/**
	 * Select the complete canonical postimage from an existing row and overlay exact changes.
	 *
	 * @param object|array<string, mixed> $row     Existing native database row.
	 * @param array<string, mixed>        $changes Exact fields to overlay.
	 * @return array<string, mixed>|null Complete canonical postimage, or null if any retained field is absent.
	 */
	public static function postimage( object|array $row, array $changes = array() ): ?array {
		$native   = is_object( $row ) ? get_object_vars( $row ) : $row;
		$preimage = array();

		foreach ( self::VERSION_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $native ) ) {
				return null;
			}
			$preimage[ $field ] = $native[ $field ];
		}

		foreach ( array_keys( $changes ) as $field ) {
			if ( ! in_array( $field, self::VERSION_FIELDS, true ) ) {
				return null;
			}
		}

		return array_replace( $preimage, $changes );
	}

	/**
	 * Insert one item-less version and return only its complete, exact database row.
	 *
	 * @param array<string, mixed> $data Proposed canonical fields.
	 * @return array<string, mixed>|null Proved row including its canonical ID.
	 */
	public function insert( array $data ): ?array {
		$intended = $this->insert_fields( $data );
		if ( null === $intended ) {
			return null;
		}

		return $this->operate(
			function () use ( $intended ): ?array {
				$table = $this->resolve_table();
				if ( null === $table ) {
					return null;
				}

				$insert = $this->invoke_database_callback(
					function () use ( $table, $intended ): mixed {
						$this->database->insert_id = 0;
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Persist the fixed canonical staging row so its exact result can be proved below.
						return $this->database->insert( $table, $intended );
					}
				);
				if ( ! $insert['ok'] || 1 !== $insert['value'] ) {
					return null;
				}

				$insert_id = self::positive_database_integer( $this->database_cell( 'insert_id' ) );
				if ( null === $insert_id ) {
					return null;
				}

				$row = $this->select_row( $table, $insert_id );
				if ( null === $row || ! self::row_matches_expected( $row, $insert_id, $intended ) ) {
					return null;
				}

				return $row;
			}
		);
	}

	/**
	 * Read one exact canonical row and compare every supplied expected cell.
	 *
	 * @param int                  $id       Positive canonical row ID.
	 * @param array<string, mixed> $expected Required item-less row expectations.
	 * @return array<string, mixed>|null Proved row, or null.
	 */
	public function read( int $id, array $expected ): ?array {
		if ( $id < 1 || ! self::valid_expected( $expected, false ) || ! self::expected_id_matches( $expected, $id ) ) {
			return null;
		}

		return $this->operate(
			function () use ( $id, $expected ): ?array {
				$table = $this->resolve_table();
				if ( null === $table ) {
					return null;
				}

				$row = $this->select_row( $table, $id );
				if ( null === $row || ! self::row_matches_expected( $row, $id, $expected ) ) {
					return null;
				}

				return $row;
			}
		);
	}

	/**
	 * If the expected subset supplies an ID, require it to name this exact row.
	 *
	 * @param array<string, mixed> $expected Expected subset.
	 * @param int                  $id       Queried ID.
	 */
	private static function expected_id_matches( array $expected, int $id ): bool {
		return ! array_key_exists( 'id', $expected ) || self::positive_database_integer( $expected['id'] ) === $id;
	}

	/**
	 * Attempt one fixed-field update and prove the complete intended postimage.
	 *
	 * @param int                  $id       Positive canonical row ID.
	 * @param array<string, mixed> $data     Exact fields to update.
	 * @param array<string, mixed> $where    Existing caller-authorized predicates.
	 * @param array<string, mixed> $expected Complete intended 17-field postimage.
	 * @param bool                 $require_changed_row Require native one-row acknowledgment.
	 * @return array<string, mixed>|null Proved row, or null when the outcome is uncertain.
	 */
	public function update( int $id, array $data, array $where, array $expected, bool $require_changed_row = false ): ?array {
		if (
			$id < 1
			|| empty( $data )
			|| ! self::valid_write_fields( $data )
			|| ! self::valid_expected( $expected, true )
			|| ! self::write_matches_expected( $data, $expected )
			|| ! self::valid_where( $where, $id )
		) {
			return null;
		}

		return $this->operate(
			function () use ( $id, $data, $where, $expected, $require_changed_row ): ?array {
				$table = $this->resolve_table();
				if ( null === $table ) {
					return null;
				}

				$updated = $this->invoke_database_callback(
					function () use ( $table, $data, $where ): mixed {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Apply the fixed staging fields only under the caller's exact supplied predicates.
						return $this->database->update( $table, $data, $where );
					}
				);
				if (
					! $updated['ok']
					|| ( 0 !== $updated['value'] && 1 !== $updated['value'] )
					|| ( $require_changed_row && 1 !== $updated['value'] )
				) {
					return null;
				}

				$row = $this->select_row( $table, $id );
				if ( null === $row || ! self::row_matches_expected( $row, $id, $expected ) ) {
					return null;
				}

				return $row;
			}
		);
	}

	/**
	 * Run one complete persistence operation under captured driver/principal and suppression guards.
	 *
	 * @param callable():(array<string, mixed>|null) $operation Fixed operation over the captured database.
	 * @return array<string, mixed>|null Operation result only after post-operation safety proof.
	 */
	private function operate( callable $operation ): ?array {
		$result               = null;
		$operation_proved     = false;
		$restoration_ok       = false;
		$return_context_ok    = false;
		$previous_suppression = null;

		if ( ! $this->context_matches() || ! $this->diagnostic_is_string() ) {
			return null;
		}

		$previous_suppression = $this->database_cell( 'suppress_errors' );
		if ( ! is_bool( $previous_suppression ) ) {
			return null;
		}

		try {
			$suppression = $this->invoke_database_callback(
				fn() => $this->database->suppress_errors( true )
			);
			if (
				$suppression['ok']
				&& is_bool( $suppression['value'] )
				&& $suppression['value'] === $previous_suppression
				&& $this->operation_state_is_safe()
			) {
				$result = $operation();
				if (
					$this->context_matches()
					&& $this->diagnostic_is_clean()
					&& $this->operation_state_is_safe()
				) {
					$operation_proved = true;
				}
			}
		} catch ( Throwable $error ) {
			$result = null;
		} finally {
			$restoration_ok    = $this->restore_suppression( $previous_suppression );
			$return_context_ok = $this->context_matches();
		}

		return $operation_proved && $restoration_ok && $return_context_ok ? $result : null;
	}

	/**
	 * Resolve the fixed table key while the original driver and principal remain current.
	 *
	 * @return string|null Canonical table name.
	 */
	private function resolve_table(): ?string {
		$instance_call = $this->invoke_database_callback( static fn(): object => Free_Library_Database::instance() );
		if ( ! $instance_call['ok'] || ! is_object( $instance_call['value'] ) ) {
			return null;
		}

		$table_call = $this->invoke_database_callback(
			static fn(): mixed => $instance_call['value']->get_table_name( 'item_versions' )
		);

		return $table_call['ok'] && is_string( $table_call['value'] ) && '' !== $table_call['value'] ? $table_call['value'] : null;
	}

	/**
	 * Select one fixed uncached canonical row by exact ID.
	 *
	 * @param string $table Fixed mapped versions table.
	 * @param int    $id    Exact canonical row ID.
	 * @return array<string, mixed>|null Selected ARRAY_A row.
	 */
	private function select_row( string $table, int $id ): ?array {
		$sql_call = $this->invoke_database_callback(
			fn(): mixed => $this->database->prepare(
				'SELECT id, item_id, author_id, file_type, source_type, source_value, is_encrypted, original_filename, readiness_status, playback_compatible, provider_managed, source_hash, date_created, version_role, language_code, timeline_group, source_version_id, source_metadata FROM %i WHERE id = %d LIMIT 1',
				$table,
				$id
			)
		);
		if ( ! $sql_call['ok'] || ! is_string( $sql_call['value'] ) || '' === trim( $sql_call['value'] ) ) {
			return null;
		}

		$format   = defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A';
		$row_call = $this->invoke_database_callback(
			function () use ( $sql_call, $format ): mixed {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The identifier and exact ID were prepared above; this uncached readback proves the canonical staging row.
				return $this->database->get_row( $sql_call['value'], $format );
			}
		);
		$row      = $row_call['ok'] ? self::array_row( $row_call['value'] ) : null;

		return null !== $row && self::valid_selected_row( $row, $id ) ? $row : null;
	}

	/**
	 * Prove known idle transaction state and native autocommit for this connection.
	 *
	 * @phpstan-impure
	 */
	private function operation_state_is_safe(): bool {
		if ( ! $this->context_matches() || ! $this->diagnostic_is_clean() ) {
			return false;
		}

		$transaction = $this->invoke_database_callback(
			fn(): mixed => Free_Library_Transaction_State::is_active( $this->database )
		);
		if ( ! $transaction['ok'] || false !== $transaction['value'] ) {
			return false;
		}

		$autocommit = $this->invoke_database_callback(
			fn(): mixed => $this->database->get_var( 'SELECT @@SESSION.autocommit' )
		);

		return $autocommit['ok'] && self::native_one( $autocommit['value'] );
	}

	/**
	 * Invoke one database/helper callback with fresh diagnostics and captured context on both sides.
	 *
	 * @param callable():mixed $callback One bounded callback.
	 * @return array{ok:bool,value:mixed} Callback result and its proof state.
	 * @phpstan-impure
	 */
	private function invoke_database_callback( callable $callback ): array {
		if ( ! $this->context_matches() || ! $this->diagnostic_is_string() ) {
			return array(
				'ok'    => false,
				'value' => null,
			);
		}

		$this->database->last_error = '';
		if ( ! $this->context_matches() || ! $this->diagnostic_is_clean() ) {
			return array(
				'ok'    => false,
				'value' => null,
			);
		}

		$value  = null;
		$thrown = false;
		try {
			$value = $callback();
		} catch ( Throwable $error ) {
			$thrown = true;
		}

		$clean_before_context = $this->diagnostic_is_clean();
		$context_matches      = $this->context_matches();
		$clean_after_context  = $this->diagnostic_is_clean();

		return array(
			'ok'    => ! $thrown && $clean_before_context && $context_matches && $clean_after_context,
			'value' => $value,
		);
	}

	/**
	 * Restore only the captured original driver's suppression state.
	 *
	 * This `finally` cleanup intentionally targets the captured object even if the global driver changed;
	 * it never reads or writes a successor driver's diagnostic or suppression state.
	 *
	 * @param bool|null $previous Original suppression state.
	 */
	private function restore_suppression( ?bool $previous ): bool {
		if ( null === $previous ) {
			return false;
		}

		try {
			$restored_from = $this->suppress_errors_for_restore( $previous );
			$final_state   = $this->database_cell( 'suppress_errors' );
			return is_bool( $restored_from ) && is_bool( $final_state ) && $final_state === $previous;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Keep the restore call's result dynamic so the runtime type check remains meaningful with WordPress stubs.
	 *
	 * @param bool $state Captured suppression state.
	 * @return mixed Native callback result.
	 * @phpstan-impure
	 */
	private function suppress_errors_for_restore( bool $state ): mixed {
		return $this->database->suppress_errors( $state );
	}

	/**
	 * Require the captured driver identity and principal before and after the principal callback.
	 *
	 * @phpstan-impure
	 */
	private function context_matches(): bool {
		if ( $this->principal_id < 1 || ( $GLOBALS['wpdb'] ?? null ) !== $this->database ) {
			return false;
		}

		$principal = null;
		$thrown    = false;
		try {
			$principal = get_current_user_id();
		} catch ( Throwable $error ) {
			$thrown = true;
		}

		return ! $thrown
			&& ( $GLOBALS['wpdb'] ?? null ) === $this->database
			&& $principal === $this->principal_id;
	}

	/**
	 * Read one public wpdb cell without invoking magic property access.
	 *
	 * @param string $name Public wpdb property name.
	 * @return mixed Cell value, or null when absent.
	 */
	private function database_cell( string $name ): mixed {
		$values = get_object_vars( $this->database );
		return array_key_exists( $name, $values ) ? $values[ $name ] : null;
	}

	/**
	 * The diagnostic must be a native string before this operation may clear it.
	 *
	 * @phpstan-impure
	 */
	private function diagnostic_is_string(): bool {
		return is_string( $this->database_cell( 'last_error' ) );
	}

	/**
	 * The current diagnostic must be an exactly empty native string.
	 *
	 * @phpstan-impure
	 */
	private function diagnostic_is_clean(): bool {
		return '' === $this->database_cell( 'last_error' );
	}

	/**
	 * Merge physical defaults with an insert map and validate the complete canonical input.
	 *
	 * @param array<string, mixed> $data Proposed insert map.
	 * @return array<string, mixed>|null Complete validated 17-field map.
	 */
	private function insert_fields( array $data ): ?array {
		$defaults = array(
			'playback_compatible' => 0,
			'version_role'        => 'main',
			'language_code'       => null,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_hash'         => null,
			'source_metadata'     => null,
		);

		foreach ( array_keys( $data ) as $field ) {
			if ( ! in_array( $field, self::VERSION_FIELDS, true ) ) {
				return null;
			}
		}

		$required = array_diff( self::VERSION_FIELDS, array_keys( $defaults ) );
		foreach ( $required as $field ) {
			if ( ! array_key_exists( $field, $data ) ) {
				return null;
			}
		}

		$fields = array_replace( $defaults, $data );
		if ( count( $fields ) !== count( self::VERSION_FIELDS ) || ! self::valid_insert_fields( $fields, $this->principal_id ) ) {
			return null;
		}

		return $fields;
	}

	/**
	 * Validate native insert/update values without coercing booleans, floats or objects.
	 *
	 * @param array<string, mixed> $fields Version fields to validate.
	 * @param int|null             $principal_id Captured principal for insert validation.
	 */
	private static function valid_insert_fields( array $fields, ?int $principal_id ): bool {
		if ( ! self::has_exact_fields( $fields, self::VERSION_FIELDS ) ) {
			return false;
		}

		if (
			! is_int( $fields['item_id'] )
			|| 0 !== $fields['item_id']
			|| ! is_int( $fields['author_id'] )
			|| $fields['author_id'] < 1
			|| ( null !== $principal_id && $fields['author_id'] !== $principal_id )
			|| ! in_array( $fields['source_type'], array( 'local_file', 'google_drive', 'youtube' ), true )
			|| ! in_array( $fields['readiness_status'], array( 'pending', 'ready' ), true )
		) {
			return false;
		}

		foreach ( array( 'is_encrypted', 'playback_compatible', 'provider_managed' ) as $field ) {
			if ( ! is_int( $fields[ $field ] ) || ! in_array( $fields[ $field ], array( 0, 1 ), true ) ) {
				return false;
			}
		}

		if ( null !== $fields['source_version_id'] && ( ! is_int( $fields['source_version_id'] ) || $fields['source_version_id'] < 1 ) ) {
			return false;
		}

		foreach ( self::VERSION_FIELDS as $field ) {
			if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
				continue;
			}
			if ( in_array( $field, self::NULLABLE_STRING_FIELDS, true ) && null === $fields[ $field ] ) {
				continue;
			}
			if ( ! is_string( $fields[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate a proposed update map; callers supply the complete expected postimage separately.
	 *
	 * @param array<string, mixed> $data Update map.
	 */
	private static function valid_write_fields( array $data ): bool {
		foreach ( array_keys( $data ) as $field ) {
			if ( ! in_array( $field, self::VERSION_FIELDS, true ) ) {
				return false;
			}
		}

		foreach ( $data as $field => $value ) {
			if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
				if ( 'source_version_id' === $field ) {
					if ( null !== $value && ( ! is_int( $value ) || $value < 1 ) ) {
						return false;
					}
				} elseif ( 'item_id' === $field ) {
					if ( ! is_int( $value ) || 0 !== $value ) {
						return false;
					}
				} elseif ( 'author_id' === $field ) {
					if ( ! is_int( $value ) || $value < 1 ) {
						return false;
					}
				} elseif ( ! is_int( $value ) || ! in_array( $value, array( 0, 1 ), true ) ) {
					return false;
				}
			} elseif ( in_array( $field, self::NULLABLE_STRING_FIELDS, true ) && null === $value ) {
				continue;
			} elseif ( ! is_string( $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate the exact expected-field set and its integer/string types.
	 *
	 * @param array<string, mixed> $expected Expected cells.
	 * @param bool                 $complete Whether all 17 version fields are required.
	 */
	private static function valid_expected( array $expected, bool $complete ): bool {
		if ( empty( $expected ) || ( $complete && ! self::has_exact_fields( $expected, self::VERSION_FIELDS ) ) ) {
			return false;
		}

		foreach ( array_keys( $expected ) as $field ) {
			if ( ! in_array( $field, array_merge( array( 'id' ), self::VERSION_FIELDS ), true ) ) {
				return false;
			}
		}

		if (
			! array_key_exists( 'item_id', $expected )
			|| ! array_key_exists( 'author_id', $expected )
			|| 0 !== self::nonnegative_database_integer( $expected['item_id'] )
			|| null === self::positive_database_integer( $expected['author_id'] )
		) {
			return false;
		}

		foreach ( $expected as $field => $value ) {
			if ( ! self::valid_expected_cell( $field, $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate one expected database cell with canonical integer normalization only.
	 *
	 * @param string $field Column name.
	 * @param mixed  $value Expected cell.
	 */
	private static function valid_expected_cell( string $field, mixed $value ): bool {
		if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
			if ( 'source_version_id' === $field ) {
				return null === $value || null !== self::positive_database_integer( $value );
			}
			if ( 'id' === $field || 'author_id' === $field ) {
				return null !== self::positive_database_integer( $value );
			}
			$integer = self::nonnegative_database_integer( $value );
			if ( null === $integer ) {
				return false;
			}
			return 'item_id' === $field ? 0 === $integer : in_array( $integer, array( 0, 1 ), true );
		}

		if ( in_array( $field, self::NULLABLE_STRING_FIELDS, true ) ) {
			return null === $value || is_string( $value );
		}
		if ( ! is_string( $value ) ) {
			return false;
		}
		if ( 'source_type' === $field ) {
			return in_array( $value, array( 'local_file', 'google_drive', 'youtube' ), true );
		}
		if ( 'readiness_status' === $field ) {
			return in_array( $value, array( 'pending', 'ready' ), true );
		}
		return true;
	}

	/**
	 * Require one complete selected row with exactly the fixed 18-column projection.
	 *
	 * @param array<string, mixed> $row Selected database row.
	 * @param int                  $id  Queried ID.
	 */
	private static function valid_selected_row( array $row, int $id ): bool {
		$columns = array_merge( array( 'id' ), self::VERSION_FIELDS );
		if ( ! self::has_exact_fields( $row, $columns ) || self::positive_database_integer( $row['id'] ) !== $id ) {
			return false;
		}

		$expected = array();
		foreach ( self::VERSION_FIELDS as $field ) {
			$expected[ $field ] = $row[ $field ];
		}
		return self::valid_expected( $expected, true );
	}

	/**
	 * Compare all supplied cells after validating the entire selected row.
	 *
	 * @param array<string, mixed> $row      Selected row.
	 * @param int                  $id       Queried ID.
	 * @param array<string, mixed> $expected Expected subset or complete postimage.
	 */
	private static function row_matches_expected( array $row, int $id, array $expected ): bool {
		if ( ! self::valid_selected_row( $row, $id ) ) {
			return false;
		}

		foreach ( $expected as $field => $expected_value ) {
			if ( 'id' === $field ) {
				if ( self::positive_database_integer( $expected_value ) !== $id ) {
					return false;
				}
				continue;
			}

			$actual = $row[ $field ];
			if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
				if ( self::normalized_integer_cell( $field, $actual ) !== self::normalized_integer_cell( $field, $expected_value ) ) {
					return false;
				}
			} elseif ( $actual !== $expected_value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Require caller predicates to include the exact ID and item-less staging condition.
	 *
	 * @param array<string, mixed> $where Caller-provided predicates.
	 * @param int                  $id    Exact target ID.
	 */
	private static function valid_where( array $where, int $id ): bool {
		if (
			! array_key_exists( 'id', $where )
			|| ! array_key_exists( 'item_id', $where )
			|| self::positive_database_integer( $where['id'] ) !== $id
			|| 0 !== self::nonnegative_database_integer( $where['item_id'] )
		) {
			return false;
		}

		foreach ( $where as $field => $value ) {
			if ( ! in_array( $field, array_merge( array( 'id' ), self::VERSION_FIELDS ), true ) || ! self::valid_expected_cell( $field, $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Require every update value to agree with its complete intended postimage cell.
	 *
	 * @param array<string, mixed> $data     Proposed update fields.
	 * @param array<string, mixed> $expected Complete expected postimage.
	 */
	private static function write_matches_expected( array $data, array $expected ): bool {
		foreach ( $data as $field => $value ) {
			if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
				if ( self::normalized_integer_cell( $field, $value ) !== self::normalized_integer_cell( $field, $expected[ $field ] ) ) {
					return false;
				}
			} elseif ( $value !== $expected[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Require precisely the supplied key set, independent of PHP array key order.
	 *
	 * @param array<string, mixed> $values Actual map.
	 * @param array<int, string>   $fields Required keys.
	 */
	private static function has_exact_fields( array $values, array $fields ): bool {
		if ( count( $values ) !== count( $fields ) ) {
			return false;
		}
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $values ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Parse a native nonnegative integer or canonical decimal string without coercion.
	 *
	 * @param mixed $value Database integer cell.
	 */
	private static function nonnegative_database_integer( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return 0 <= $value ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) ) {
			return null;
		}

		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}

		$integer = (int) $value;
		return (string) $integer === $value ? $integer : null;
	}

	/**
	 * Parse a native/canonical positive database identifier.
	 *
	 * @param mixed $value Database integer cell.
	 */
	private static function positive_database_integer( mixed $value ): ?int {
		$integer = self::nonnegative_database_integer( $value );
		return null !== $integer && $integer > 0 ? $integer : null;
	}

	/**
	 * Normalize a validated integer cell for exact integer comparison.
	 *
	 * @param string $field Column name.
	 * @param mixed  $value Validated integer cell.
	 */
	private static function normalized_integer_cell( string $field, mixed $value ): ?int {
		if ( 'source_version_id' === $field ) {
			return null === $value ? null : self::positive_database_integer( $value );
		}
		return self::nonnegative_database_integer( $value );
	}

	/**
	 * Accept exactly native one or the canonical WordPress result string.
	 *
	 * @param mixed $value Native autocommit result.
	 */
	private static function native_one( mixed $value ): bool {
		return 1 === $value || '1' === $value;
	}

	/**
	 * Keep WPDB's ARRAY_A result as a PHP associative array without object coercion.
	 *
	 * @param mixed $value Database row result.
	 * @return array<string, mixed>|null
	 */
	private static function array_row( mixed $value ): ?array {
		return is_array( $value ) ? $value : null;
	}
}
