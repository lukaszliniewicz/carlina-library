<?php
/**
 * Shared capped native census and exact-row delta/cleanup for disposable tests.
 *
 * @package FreeLibraryTests
 */

/**
 * Compare complete rows without relying on an `id` column.
 *
 * @param array<mixed> $rows Native rows.
 * @return array<mixed> Sorted scalar-preserving rows.
 */
function editorial_rehearsal_import_type_rows( array $rows ): array {
	foreach ( $rows as &$row ) {
		$row = (array) $row;
		foreach ( $row as &$value ) {
			$value = null === $value ? null : (string) $value;
		}
		unset( $value );
	}
	unset( $row );
	usort(
		$rows,
		static function ( array $a, array $b ): int {
			return strcmp( (string) wp_json_encode( $a ), (string) wp_json_encode( $b ) );
		}
	);
	return $rows;
}

/**
 * Apply an exact, guarded serialized-row delta to a complete census.
 *
 * @param array<mixed> $before Captured complete census.
 * @param array<mixed> $remove Exact old rows.
 * @param array<mixed> $add Exact new rows.
 * @return array<mixed> Expected complete postimage.
 */
function editorial_rehearsal_import_type_delta( array $before, array $remove, array $add ): array {
	foreach ( $remove as $key => $rows ) {
		foreach ( editorial_rehearsal_import_type_rows( $rows ) as $row ) {
			$index = array_search( $row, $before[ $key ], true );
			editorial_rehearsal_assert( false !== $index, 'import_type:delta_preimage_missing' );
			unset( $before[ $key ][ $index ] );
		}
	}
	foreach ( $add as $key => $rows ) {
		$before[ $key ] = array_merge( $before[ $key ], editorial_rehearsal_import_type_rows( $rows ) );
	}
	foreach ( $before as &$rows ) {
		$rows = editorial_rehearsal_import_type_rows( array_values( $rows ) );
	}
	unset( $rows );
	return $before;
}

/**
 * Include every installed prefixed relation, including options and reader joins.
 *
 * @param wpdb $database Independent disposable connection.
 * @return array<mixed> Complete capped relation census.
 */
function editorial_rehearsal_canonical_delivery_census( wpdb $database ): array {
	$tables = $database->get_col( $database->prepare( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME', $database->esc_like( $database->prefix ) . '%' ) );
	editorial_rehearsal_assert( is_array( $tables ) && count( $tables ) > 0 && count( $tables ) <= 256 && '' === $database->last_error, 'canonical_delivery:relation_inventory_failed' );
	$result = array();
	foreach ( $tables as $table ) {
		$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i LIMIT 1025', $table ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 1024 && '' === $database->last_error, 'canonical_delivery:bounded_census_required' );
		$result[ $table ] = editorial_rehearsal_import_type_rows( $rows );
	}
	return $result;
}

/**
 * Restore only named, exact expected option deltas; never reset all options.
 *
 * @param wpdb         $database Disposable connection.
 * @param array<mixed> $before Prior complete option rows.
 * @param array<mixed> $after Expected current option rows.
 * @param array<mixed> $names Explicit owned option identities.
 * @return void
 */
function editorial_rehearsal_canonical_delivery_options_restore( wpdb $database, array $before, array $after, array $names ): void {
	$before = array_column( $before, null, 'option_name' );
	$after  = array_column( $after, null, 'option_name' );
	foreach ( $names as $name ) {
		$current = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name=%s LIMIT 2', $database->options, $name ), ARRAY_A );
		editorial_rehearsal_assert( '' === $database->last_error && ( $after[ $name ] ?? null ) === $current, 'canonical_delivery:option_cleanup_drift' );
		$prior = $before[ $name ] ?? null;
		if ( $prior === $current ) {
			continue;
		}
		if ( null === $prior ) {
			editorial_rehearsal_assert( 1 === $database->delete( $database->options, $current ), 'canonical_delivery:option_delete_failed' );
		} elseif ( null === $current ) {
			editorial_rehearsal_assert( 1 === $database->insert( $database->options, $prior ), 'canonical_delivery:option_insert_failed' );
		} else {
			editorial_rehearsal_assert( 1 === $database->update( $database->options, $prior, $current ), 'canonical_delivery:option_update_failed' );
		}
		wp_cache_delete( $name, 'options' );
	}
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}
