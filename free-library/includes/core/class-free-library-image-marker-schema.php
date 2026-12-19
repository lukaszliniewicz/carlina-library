<?php
/**
 * Read-only proof of current image-marker columns for fixed Library tables.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read the current physical image-marker columns from fixed Library tables. */
final class Free_Library_Image_Marker_Schema {
	/**
	 * Return present optional image markers after proving the required table shape.
	 *
	 * @param string $table_family Fixed Library table family.
	 * @return list<string>|WP_Error Present markers in fixed family order, or unavailable proof.
	 */
	public static function present_columns( string $table_family ): array|WP_Error {
		$families = array(
			'items'   => array(
				'required' => array( 'id', 'thumbnail_path', 'og_image_path' ),
				'markers'  => array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
			),
			'authors' => array(
				'required' => array( 'id', 'photo_path', 'og_photo_path' ),
				'markers'  => array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
			),
		);
		if ( ! isset( $families[ $table_family ] ) ) {
			return self::unavailable();
		}

		global $wpdb;
		try {
			$table = Free_Library_Database::instance()->get_table_name( $table_family );
			if ( ! self::database_has_no_diagnostic() ) {
				return self::unavailable();
			}
			$schema_query = $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table );
			if ( ! is_string( $schema_query ) || '' === $schema_query || ! self::database_has_no_diagnostic() ) {
				return self::unavailable();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This fresh prepared schema proof is required before omitting any optional physical marker column.
			$columns = $wpdb->get_col( $schema_query, 0 );
			if ( ! self::database_has_no_diagnostic() || ! is_array( $columns ) || empty( $columns ) ) {
				return self::unavailable();
			}

			$seen_columns = array();
			foreach ( $columns as $column ) {
				if ( ! is_string( $column ) || '' === $column || isset( $seen_columns[ $column ] ) ) {
					return self::unavailable();
				}
				$seen_columns[ $column ] = true;
			}
			foreach ( $families[ $table_family ]['required'] as $required_column ) {
				if ( ! isset( $seen_columns[ $required_column ] ) ) {
					return self::unavailable();
				}
			}

			$present_markers = array();
			foreach ( $families[ $table_family ]['markers'] as $marker ) {
				if ( isset( $seen_columns[ $marker ] ) ) {
					$present_markers[] = $marker;
				}
			}
			return $present_markers;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Observe the current live wpdb error state without relying on a stub's literal default.
	 *
	 * @phpstan-impure
	 * @return bool Whether the current database has no diagnostic.
	 */
	private static function database_has_no_diagnostic(): bool {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return false;
		}
		$database_state = get_object_vars( $wpdb );
		return array_key_exists( 'last_error', $database_state )
			&& is_string( $database_state['last_error'] )
			&& '' === $database_state['last_error'];
	}

	/**
	 * Return the finite internal error for unavailable schema proof.
	 *
	 * @return WP_Error Empty-message internal schema failure.
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'library_image_marker_schema_unavailable' );
	}
}
