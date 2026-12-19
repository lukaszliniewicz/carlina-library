<?php
/**
 * Bounded current SQL facts for retiring a Library YouTube alias.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Owns admission and exact readback, never policy or transaction control. */
final class Free_Library_YouTube_Alias_Retirement {
	/**
	 * Account for an existing alias without changing storage.
	 *
	 * @param int  $item_id Owning item ID.
	 * @param bool $for_update Whether the caller requires current row locks.
	 * @return string|null|WP_Error Literal admitted alias or finite failure.
	 */
	public function inspect( int $item_id, bool $for_update = false ): string|null|WP_Error {
		$column_present = $this->youtube_column_present();
		if ( is_wp_error( $column_present ) ) {
			return $column_present;
		}
		if ( ! $column_present ) {
			$item = $this->verify_item_id( $item_id, $for_update );
			return is_wp_error( $item ) ? $item : null;
		}
		$items = Free_Library_Database::instance()->get_table_name( 'items' );
		$read  = $this->read(
			"SELECT id, youtube_id, (LOWER(TRIM(youtube_id)) NOT IN ('','0','null','undefined')) AS __fl_legacy_valid FROM %i WHERE id = %d LIMIT 2" . ( $for_update ? ' FOR UPDATE' : '' ),
			array( $items, $item_id )
		);
		$row   = $this->single_item( $read, $item_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! array_key_exists( '__fl_legacy_valid', $row ) || ( null !== $row['youtube_id'] && ! is_string( $row['youtube_id'] ) ) ) {
			return $this->unavailable();
		}
		$alias = $row['youtube_id'];
		$flag  = $row['__fl_legacy_valid'];
		if ( null === $alias ) {
			return null === $flag ? null : $this->unavailable();
		}
		if ( 0 === $flag || '0' === $flag ) {
			return $alias;
		}
		if ( 1 !== $flag && '1' !== $flag ) {
			return $this->unavailable();
		}
		$versions = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$read     = $this->read(
			"SELECT id, item_id, source_type, source_value, version_role, readiness_status FROM %i WHERE item_id = %d AND source_type = 'youtube' AND version_role IN ('main','dub') AND readiness_status = 'ready' AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined') AND CAST(source_value AS BINARY) = CAST(%s AS BINARY) ORDER BY is_primary DESC, id ASC LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ),
			array( $versions, $item_id, $alias )
		);
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( 0 === $read['count'] ) {
			return $this->conversion_required();
		}
		if ( 1 !== $read['count'] ) {
			return $this->unavailable();
		}
		$version = reset( $read['rows'] );
		if ( ! $version instanceof stdClass || stdClass::class !== get_class( $version ) ) {
			return $this->unavailable();
		}
		$fields = get_object_vars( $version );
		foreach ( array( 'id', 'item_id', 'source_type', 'source_value', 'version_role', 'readiness_status' ) as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				return $this->unavailable();
			}
		}
		if ( ! $this->database_id( $fields['id'] ) || ! $this->database_id( $fields['item_id'] ) || (int) $fields['item_id'] !== $item_id || ! is_string( $fields['source_value'] ) || ! is_string( $fields['source_type'] ) || ! is_string( $fields['version_role'] ) || ! is_string( $fields['readiness_status'] ) ) {
			return $this->unavailable();
		}
		if ( 'youtube' !== $fields['source_type'] || 'ready' !== $fields['readiness_status'] || ! in_array( $fields['version_role'], array( 'main', 'dub' ), true ) ) {
			return $this->conversion_required();
		}
		return $alias === $fields['source_value'] ? $alias : $this->unavailable();
	}

	/**
	 * Prove exact null readback after the caller's required metadata write.
	 *
	 * @param int $item_id Owning item ID.
	 * @return true|WP_Error Exact retired field or finite failure.
	 */
	public function verify_retired( int $item_id ): true|WP_Error {
		$column_present = $this->youtube_column_present();
		if ( is_wp_error( $column_present ) ) {
			return $column_present;
		}
		if ( ! $column_present ) {
			return $this->verify_item_id( $item_id, true );
		}
		$read = $this->read(
			'SELECT id, youtube_id FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			array( Free_Library_Database::instance()->get_table_name( 'items' ), $item_id )
		);
		$row  = $this->single_item( $read, $item_id );
		return ! is_wp_error( $row ) && null === $row['youtube_id'] ? true : $this->unavailable();
	}

	/**
	 * Prove the optional physical alias column is absent and the item still exists.
	 *
	 * @param int  $item_id Owning item ID.
	 * @param bool $for_update Whether the caller requires a current row lock.
	 * @return true|WP_Error Exact absence and item identity or finite failure.
	 */
	public function verify_column_absent( int $item_id, bool $for_update = false ): true|WP_Error {
		$column_present = $this->youtube_column_present();
		if ( is_wp_error( $column_present ) || $column_present ) {
			return $this->unavailable();
		}
		return $this->verify_item_id( $item_id, $for_update );
	}

	/**
	 * Read the physical column state from a fresh native SHOW result.
	 *
	 * @return bool|WP_Error True when the exact column is present, false when the checked result is empty.
	 */
	private function youtube_column_present(): bool|WP_Error {
		$read = $this->read(
			"SHOW COLUMNS FROM %i WHERE Field = 'youtube_id'",
			array( Free_Library_Database::instance()->get_table_name( 'items' ) )
		);
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( 0 === $read['count'] ) {
			return false;
		}
		if ( 1 !== $read['count'] ) {
			return $this->unavailable();
		}
		$row = reset( $read['rows'] );
		if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
			return $this->unavailable();
		}
		$fields = get_object_vars( $row );
		if ( ! array_key_exists( 'Field', $fields ) || ! is_string( $fields['Field'] ) || 'youtube_id' !== $fields['Field'] ) {
			return $this->unavailable();
		}
		return true;
	}

	/**
	 * Prove one exact native item identity without selecting the retired field.
	 *
	 * @param int  $item_id Requested item ID.
	 * @param bool $for_update Whether the caller requires a current row lock.
	 * @return true|WP_Error Exact item identity or finite failure.
	 */
	private function verify_item_id( int $item_id, bool $for_update ): true|WP_Error {
		$read = $this->read(
			'SELECT id FROM %i WHERE id = %d LIMIT 2' . ( $for_update ? ' FOR UPDATE' : '' ),
			array( Free_Library_Database::instance()->get_table_name( 'items' ), $item_id )
		);
		if ( is_wp_error( $read ) || 1 !== $read['count'] ) {
			return $this->unavailable();
		}
		$row = reset( $read['rows'] );
		if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
			return $this->unavailable();
		}
		$fields = get_object_vars( $row );
		if ( 1 !== count( $fields ) || ! array_key_exists( 'id', $fields ) || array_key_exists( 'youtube_id', $fields ) || ! $this->database_id( $fields['id'] ) || (int) $fields['id'] !== $item_id ) {
			return $this->unavailable();
		}
		return true;
	}

	/**
	 * Capture the native result and diagnostics before restoring suppression.
	 *
	 * @param string           $query Fixed SQL with prepared placeholders.
	 * @param list<int|string> $arguments Prepared values.
	 * @return array{count:int,rows:array<array-key,mixed>}|WP_Error Checked bounded envelope.
	 */
	private function read( string $query, array $arguments ): array|WP_Error {
		global $wpdb;
		$previous = null;
		try {
			$previous = $wpdb->suppress_errors( true );
			if ( ! is_bool( $previous ) ) {
				return $this->unavailable();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed bounded callers supply every typed placeholder; current facts must bypass cache.
			$count = $wpdb->query( $wpdb->prepare( $query, ...$arguments ) );
			$state = get_object_vars( $wpdb );
			$error = $state['last_error'] ?? null;
			$rows  = $state['last_result'] ?? null;
			if ( '' !== $error || ! is_int( $count ) || $count < 0 || $count > 2 || ! is_array( $rows ) || count( $rows ) !== $count ) {
				return $this->unavailable();
			}
		} catch ( Throwable $error ) {
			return $this->unavailable();
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					if ( ! is_bool( $wpdb->suppress_errors( $previous ) ) ) {
						return $this->unavailable();
					}
				} catch ( Throwable $error ) {
					return $this->unavailable();
				}
			}
		}
		return array(
			'count' => $count,
			'rows'  => $rows,
		);
	}

	/**
	 * Validate the required current item row.
	 *
	 * @param array{count:int,rows:array<array-key,mixed>}|WP_Error $read Native envelope.
	 * @param int                                                   $item_id Requested ID.
	 * @return array<string,mixed>|WP_Error Public ordinary row fields or finite failure.
	 */
	private function single_item( array|WP_Error $read, int $item_id ): array|WP_Error {
		if ( is_wp_error( $read ) || 1 !== $read['count'] ) {
			return $this->unavailable();
		}
		$row = reset( $read['rows'] );
		if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
			return $this->unavailable();
		}
		$fields = get_object_vars( $row );
		if ( ! array_key_exists( 'id', $fields ) || ! array_key_exists( 'youtube_id', $fields ) || ! $this->database_id( $fields['id'] ) || (int) $fields['id'] !== $item_id ) {
			return $this->unavailable();
		}
		return $fields;
	}

	/**
	 * Accept only positive native IDs or canonical wpdb digit strings.
	 *
	 * @param mixed $value Native field.
	 * @return bool Whether the ID is canonical.
	 */
	private function database_id( mixed $value ): bool {
		return ( is_int( $value ) && $value > 0 )
			|| ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value );
	}

	/**
	 * Return finite identity debt.
	 *
	 * @return WP_Error Finite identity debt.
	 */
	private function conversion_required(): WP_Error {
		return new WP_Error( 'library_youtube_conversion_required', __( 'This item needs an explicit legacy YouTube conversion before its media can be changed.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Return finite uncertainty.
	 *
	 * @return WP_Error Finite uncertainty.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error( 'library_youtube_retirement_unavailable', __( "The item's legacy YouTube identity could not be verified.", 'free-library' ), array( 'status' => 500 ) );
	}
}
