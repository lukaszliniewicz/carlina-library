<?php
/**
 * Fixed historical image-marker schema setup for disposable rehearsals.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Restore the two fixed historical image-marker families for selected fixtures.
 */
final class Free_Library_Historical_Image_Marker_Fixture {
	/**
	 * Fixed historical marker columns and one prepared ALTER per family.
	 *
	 * @var array<string,array{markers:array<int,string>,alter:string}>
	 */
	private const FAMILIES = array(
		'items'   => array(
			'markers' => array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
			'alter'   => 'ALTER TABLE %i ADD COLUMN thumbnail_id BIGINT(20) UNSIGNED NULL DEFAULT 0, ADD COLUMN thumbnail_gdrive_id TEXT NULL, ADD COLUMN og_thumbnail_id BIGINT(20) UNSIGNED NULL DEFAULT 0',
		),
		'authors' => array(
			'markers' => array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
			'alter'   => 'ALTER TABLE %i ADD COLUMN photo_id BIGINT(20) UNSIGNED NULL DEFAULT 0, ADD COLUMN photo_gdrive_id TEXT NULL, ADD COLUMN og_photo_id BIGINT(20) UNSIGNED NULL DEFAULT 0',
		),
	);

	/**
	 * Prove that the current connection belongs to an admitted disposable rehearsal.
	 *
	 * The production-derived fixture database is admitted only when its exact
	 * expected name, WP-CLI execution and Compose database host all match before
	 * any SQL is issued.
	 *
	 * @return void
	 * @throws RuntimeException When the current connection is not admitted.
	 * @phpstan-impure
	 */
	public static function assert_disposable_database(): void {
		global $wpdb;

		if ( ! defined( 'DB_NAME' ) || ! is_string( DB_NAME ) ) {
			self::fail( 'Historical image marker fixture requires its exact disposable database name.' );
		}

		$known_rehearsal_database = 1 === preg_match( '/\Afl_(?:filecmd|editorial)_[a-f0-9]{8}\z/D', DB_NAME );
		if ( ! $known_rehearsal_database ) {
			$fixture_database = 1 === preg_match( '/\Afl_fixture_[a-f0-9]{8}\z/D', DB_NAME );
			$expected_name    = getenv( 'FL_FIXTURE_EXPECTED_DB_NAME' );
			$fixture_cli      = defined( 'WP_CLI' ) && true === WP_CLI;
			$fixture_host     = defined( 'DB_HOST' ) && is_string( DB_HOST ) && in_array( DB_HOST, array( 'db', 'db:3306' ), true );
			if ( ! $fixture_database || ! is_string( $expected_name ) || DB_NAME !== $expected_name || ! $fixture_cli || ! $fixture_host ) {
				self::fail( 'Historical image marker fixture requires the exact WP-CLI disposable database and Compose host.' );
			}
		}

		if ( ! self::diagnostic_is_clear( $wpdb ) ) {
			self::fail( 'Historical image marker fixture requires a clean current database diagnostic.' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the runner-owned disposable connection before any fixture DDL.
		$selected_database = $wpdb->get_var( 'SELECT DATABASE()' );
		if ( DB_NAME !== $selected_database || ! self::diagnostic_is_clear( $wpdb ) ) {
			self::fail( 'Historical image marker fixture selected a different database or left a diagnostic.' );
		}
		if ( ! class_exists( Free_Library_Transaction_State::class ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) || ! self::diagnostic_is_clear( $wpdb ) ) {
			self::fail( 'Historical image marker fixture requires an idle database with a clean diagnostic.' );
		}
	}

	/**
	 * Install historical markers only when the complete family is absent.
	 *
	 * @param array<int,mixed> $families Fixed family names: items and/or authors.
	 * @return void
	 */
	public static function install( array $families ): void {
		if ( count( $families ) > count( self::FAMILIES ) ) {
			self::fail( 'Historical image marker fixture received too many families.' );
		}

		$seen = array();
		foreach ( $families as $family ) {
			if ( ! is_string( $family ) || ! isset( self::FAMILIES[ $family ] ) ) {
				self::fail( 'Historical image marker fixture received an unknown family.' );
			}
			if ( isset( $seen[ $family ] ) ) {
				self::fail( 'Historical image marker fixture received a duplicate family.' );
			}
			$seen[ $family ] = true;
		}

		if ( array() === $families ) {
			return;
		}

		global $wpdb;
		self::assert_disposable_database();
		if ( ! class_exists( Free_Library_Database::class ) || ! class_exists( Free_Library_Image_Marker_Schema::class ) ) {
			self::fail( 'Historical image marker fixture schema helpers are unavailable.' );
		}

		$families_to_add = array();
		foreach ( $families as $family ) {
			$present = self::present_columns( $family );
			if ( self::FAMILIES[ $family ]['markers'] === $present ) {
				continue;
			}
			if ( array() !== $present ) {
				self::fail( 'Historical image marker fixture found a partial or malformed family.' );
			}
			$families_to_add[] = $family;
		}

		foreach ( $families_to_add as $family ) {
			$table = Free_Library_Database::instance()->get_table_name( $family );
			if ( ! is_string( $table ) || '' === $table || ! self::diagnostic_is_clear( $wpdb ) ) {
				self::fail( 'Historical image marker fixture could not resolve a fixed table.' );
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The finite family map contains only fixed ALTER statements with one %i table placeholder.
			$query = $wpdb->prepare( self::FAMILIES[ $family ]['alter'], $table );
			if ( ! is_string( $query ) || '' === $query || ! self::diagnostic_is_clear( $wpdb ) ) {
				self::fail( 'Historical image marker fixture could not prepare its fixed schema change.' );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- The checked prepared fixed ALTER restores a family only inside the named disposable database.
			$result = $wpdb->query( $query );
			if ( ( true !== $result && ( ! is_int( $result ) || $result < 0 ) ) || ! self::diagnostic_is_clear( $wpdb ) ) {
				self::fail( 'Historical image marker fixture schema change failed or left a diagnostic.' );
			}

			$after = self::present_columns( $family );
			if ( self::FAMILIES[ $family ]['markers'] !== $after ) {
				self::fail( 'Historical image marker fixture could not prove its ordered schema result.' );
			}
		}
	}

	/**
	 * Prove canonical identity/path columns and read fixed marker presence.
	 *
	 * @param string $family Fixed Library table family.
	 * @return array<int,string> Present markers in canonical family order.
	 */
	private static function present_columns( string $family ): array {
		global $wpdb;

		if ( ! self::diagnostic_is_clear( $wpdb ) ) {
			self::fail( 'Historical image marker fixture schema proof began with a diagnostic.' );
		}
		try {
			$columns = Free_Library_Image_Marker_Schema::present_columns( $family );
		} catch ( Throwable $error ) {
			self::fail( 'Historical image marker fixture schema proof failed.' );
		}
		if ( is_wp_error( $columns ) || ! self::diagnostic_is_clear( $wpdb ) ) {
			self::fail( 'Historical image marker fixture could not prove canonical identity and path columns.' );
		}
		return $columns;
	}

	/**
	 * Read the current diagnostic afresh without resetting or caching it.
	 *
	 * @param mixed $db Current connection to inspect.
	 * @return bool Whether the diagnostic is a known empty string.
	 * @phpstan-impure
	 */
	private static function diagnostic_is_clear( $db ): bool {
		return is_object( $db ) && isset( $db->last_error ) && is_string( $db->last_error ) && '' === $db->last_error;
	}

	/**
	 * Throw a fixed fixture failure without exposing database diagnostics.
	 *
	 * @param string $message Fixed finite failure message.
	 * @return never
	 * @throws RuntimeException Always, to stop a malformed historical fixture.
	 */
	private static function fail( string $message ): never {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This fixed test failure is thrown and never rendered as output.
		throw new RuntimeException( $message );
	}
}
