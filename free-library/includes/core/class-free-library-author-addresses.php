<?php
/**
 * The former addresses of people (ADR-0207).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A merged record's address leads to the person who remains. A living record
 * with the same slug goes first, so callers ask here only after that.
 */
final class Free_Library_Author_Addresses {
	/**
	 * Whose former address this is.
	 *
	 * @param string $slug Slug.
	 * @return int|null Null when nobody had it, or it could not be read.
	 */
	public static function find( string $slug ): ?int {
		global $wpdb;
		if ( '' === $slug ) {
			return null;
		}
		try {
			$authors = (string) Free_Library_Database::instance()->get_table_name( 'authors' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT former.author_id FROM %i former JOIN %i person ON person.id = former.author_id WHERE former.slug = %s', self::table(), $authors, $slug ) );
			return is_numeric( $found ) && (int) $found > 0 ? (int) $found : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Lead the addresses of people who are merged to the one who remains, their
	 * own former ones included. Runs inside the caller's transaction, before
	 * their rows are deleted.
	 *
	 * @param int          $to   Person who remains.
	 * @param array<mixed> $from People who are merged into them.
	 * @return true|WP_Error
	 */
	public static function take_over( int $to, array $from ): true|WP_Error {
		global $wpdb;
		$from = array_values( array_diff( array_unique( array_map( 'intval', $from ) ), array( $to, 0 ) ) );
		if ( $to <= 0 || array() === $from ) {
			return true;
		}
		try {
			$authors          = (string) Free_Library_Database::instance()->get_table_name( 'authors' );
			$placeholders     = implode( ',', array_fill( 0, count( $from ), '%d' ) );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			$slugs = $wpdb->get_col( $wpdb->prepare( "SELECT slug FROM %i WHERE id IN ({$placeholders})", $authors, ...$from ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::unavailable();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			if ( false === $wpdb->query( $wpdb->prepare( "UPDATE %i SET author_id = %d WHERE author_id IN ({$placeholders})", self::table(), $to, ...$from ) ) ) {
				return self::unavailable();
			}
			foreach ( $slugs as $slug ) {
				$kept = self::remember( $to, (string) $slug );
				if ( is_wp_error( $kept ) ) {
					return $kept;
				}
			}
			return true;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Lead an address to a person who no longer has it, because the name was
	 * corrected or the records were merged. Joins the caller's transaction.
	 *
	 * @param int    $author_id Author ID.
	 * @param string $slug      Slug until now.
	 * @return true|WP_Error
	 */
	public static function remember( int $author_id, string $slug ): true|WP_Error {
		global $wpdb;
		if ( $author_id <= 0 || '' === $slug ) {
			return true;
		}
		try {
			$kept = $wpdb->replace(
				self::table(),
				array(
					'slug'         => $slug,
					'author_id'    => $author_id,
					'date_created' => current_time( 'mysql' ),
				)
			);
			return false === $kept ? self::unavailable() : true;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Drop the former addresses of a person who is deleted.
	 *
	 * @param int $author_id Author ID.
	 * @return true|WP_Error
	 */
	public static function forget( int $author_id ): true|WP_Error {
		global $wpdb;
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			return false === $wpdb->delete( self::table(), array( 'author_id' => $author_id ) ) ? self::unavailable() : true;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/** Whether the table is there. */
	public static function exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/** The table's name. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'author_addresses' );
	}

	/** The one answer when the store cannot be read or written. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'author_addresses_unavailable', __( 'The former addresses could not be read or saved.', 'free-library' ), array( 'status' => 500 ) );
	}
}
