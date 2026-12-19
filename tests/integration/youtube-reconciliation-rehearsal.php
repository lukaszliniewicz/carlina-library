<?php
/**
 * Disposable native-engine proof for the selected reconciliation family.
 *
 * @package Free_Library
 */

require_once __DIR__ . '/historical-translation-table-fixture.php';

/**
 * Own the retired translation table for one reconciliation rehearsal.
 *
 * @param array $users Synthetic fixture principals.
 * @return array Existing reconciliation evidence.
 */
function editorial_rehearsal_youtube_reconciliation( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	$table    = editorial_rehearsal_translation_retirement_table( $original );
	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Reconciliation retirement wrapper requires an idle original connection.' );
	$read_table_count = static function () use ( $original, $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact metadata census on the captured native connection guards owned DDL.
		return $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY %s', $table ) );
	};
	$table_count      = $read_table_count();
	editorial_rehearsal_assert( ( 0 === $table_count || '0' === $table_count ) && '' === $original->last_error, 'Reconciliation retirement wrapper found an existing table or could not prove exact absence.' );
	editorial_rehearsal_translation_retirement_create_table( $original, $table );
	try {
		$upgrade                                  = editorial_rehearsal_legacy_upgrade_identifiers();
		$database                                 = editorial_rehearsal_canonical_database_maintenance();
		$result                                   = editorial_rehearsal_youtube_reconciliation_protocols( $users );
		$result['legacy_upgrade_identifiers']     = $upgrade;
		$result['canonical_database_maintenance'] = $database;
		return $result;
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the caller's captured native connection before cleanup DDL.
		$GLOBALS['wpdb'] = $original;
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Reconciliation retirement cleanup requires an idle original connection.' );
		$drop_sql = $original->prepare( 'DROP TABLE %i', $table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Drop only the exact fixed table created by this wrapper, with its identifier prepared above.
		$drop_result = $original->query( $drop_sql );
		$drop_error  = $original->last_error;
		$table_count = $read_table_count();
		editorial_rehearsal_assert(
			true === $drop_result && '' === $drop_error &&
			( 0 === $table_count || '0' === $table_count ) && '' === $original->last_error,
			'Reconciliation retirement wrapper could not verify cleanup of its owned table.'
		);
	}
}

/**
 * Exercise prepared upgrade identifiers on owned legacy-shaped tables.
 *
 * @return array Bounded native schema and idempotency evidence.
 */
function editorial_rehearsal_legacy_upgrade_identifiers(): array {
	global $wpdb;
	$database = $wpdb;
	$prefix   = $database->prefix;
	$probe    = $prefix . 'flup_' . bin2hex( random_bytes( 4 ) ) . '_';
	$schemas  = array(
		'item_versions'             => array( 'item_id BIGINT UNSIGNED NOT NULL, is_primary TINYINT NOT NULL DEFAULT 0', array( 'item_id', 'author_id', 'is_primary', 'date_created' ), array( 'author_id', 'date_created' ) ),
		'collections'               => array( 'id BIGINT UNSIGNED NOT NULL', array( 'id', 'bp_group_id' ), array( 'bp_group_id' ) ),
		'item_author_relationships' => array( 'id BIGINT UNSIGNED NOT NULL, item_id BIGINT UNSIGNED NOT NULL, display_name VARCHAR(200)', array( 'id', 'item_id', 'display_name', 'sort_order' ), array( 'item_sort' ) ),
		'items'                     => array( 'id BIGINT UNSIGNED NOT NULL', array( 'id', 'thumbnail_path', 'og_image_path' ), array() ),
		'item_relations'            => array( 'id BIGINT UNSIGNED NOT NULL, relation_type VARCHAR(32)', array( 'id', 'relation_type', 'relation_metadata' ), array() ),
	);
	$owned    = array();
	$absent   = static function ( string $table ) use ( $database ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached metadata proof fences creation and cleanup of this fixture's tables.
		$count = $database->get_var( $database->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY %s', $table ) );
		return ( 0 === $count || '0' === $count ) && '' === $database->last_error;
	};

	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Legacy upgrade identifier proof requires an idle native connection.' );
	try {
		foreach ( $schemas as $family => $schema ) {
			$table = $probe . 'free_library_' . $family;
			editorial_rehearsal_assert( strlen( $table ) <= 64 && $absent( $table ), 'Legacy upgrade proof could not establish exact owned-table absence.' );
			$owned[] = $table;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Definitions are closed fixture literals above; the generated table identifier is separately prepared.
			$sql = $database->prepare( 'CREATE TABLE %i (' . $schema[0] . ')', $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Create only this proved-absent disposable table using the reviewed prepared statement above.
			$created = $database->query( $sql );
			editorial_rehearsal_assert( true === $created && '' === $database->last_error, 'Legacy upgrade proof could not create its owned table.' );
		}

		$database->prefix = $probe;
		for ( $pass = 0; $pass < 2; ++$pass ) {
			foreach ( array( 'update_versions_schema', 'ensure_author_relationship_order_schema', 'ensure_local_cover_columns', 'ensure_item_relations_metadata_schema' ) as $method ) {
				$database->last_error = '';
				$result               = ( new ReflectionMethod( Free_Library_Migration::class, $method ) )->invoke( null );
				editorial_rehearsal_assert( ( 'ensure_item_relations_metadata_schema' === $method ? true === $result : null === $result ) && '' === $database->last_error, 'A legacy upgrade identifier statement did not complete cleanly.' );
			}
			foreach ( $schemas as $family => $schema ) {
				$table = $probe . 'free_library_' . $family;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Native current schema admission proves every selected upgrade column in source order.
				$columns = $database->get_col( $database->prepare( 'SHOW COLUMNS FROM %i', $table ) );
				editorial_rehearsal_assert( $schema[1] === $columns && '' === $database->last_error, 'Legacy upgrade columns differ from the required postimage.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Native index inspection proves selected legacy indexes without a cache.
				$indexes = $database->get_results( $database->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $indexes ) && '' === $database->last_error, 'Legacy upgrade index inspection did not complete.' );
				$names = array_values( array_unique( array_column( $indexes, 'Key_name' ) ) );
				sort( $names );
				$expected = $schema[2];
				sort( $expected );
				editorial_rehearsal_assert( $expected === $names, 'Legacy upgrade indexes differ from the required postimage.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This fixture owns empty synthetic schema only, never application rows.
				editorial_rehearsal_assert( '0' === (string) $database->get_var( $database->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) && '' === $database->last_error, 'Legacy upgrade proof unexpectedly created rows.' );
			}
		}
	} finally {
		$database->prefix = $prefix;
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Legacy upgrade cleanup requires an idle native connection.' );
		foreach ( array_reverse( $owned ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Drop only exact tables proved absent before this fixture attempted their creation.
			$dropped = $database->query( $database->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
			editorial_rehearsal_assert( true === $dropped && '' === $database->last_error && $absent( $table ), 'Legacy upgrade proof could not verify its owned-table cleanup.' );
		}
	}
	return array(
		'real_wpdb'         => true,
		'schema_families'   => array_keys( $schemas ),
		'passes'            => 2,
		'idempotent'        => true,
		'owned_tables_gone' => true,
		'provider_io'       => false,
	);
}

/**
 * Prove canonical metadata, seed and index statements on owned native tables.
 *
 * @return array Bounded native database maintenance evidence.
 */
function editorial_rehearsal_canonical_database_maintenance(): array {
	global $wpdb;
	$database = $wpdb;
	$service  = Free_Library_Database::instance();
	$prefix   = $database->prefix;
	$probe    = $prefix . 'fldb_' . bin2hex( random_bytes( 4 ) ) . '_';
	$tables   = array();
	$absent   = static function ( string $table ) use ( $database ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact current absence fences this fixture's table ownership.
		$count = $database->get_var( $database->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND BINARY TABLE_NAME = BINARY %s', $table ) );
		return ( 0 === $count || '0' === $count ) && '' === $database->last_error;
	};
	$rows     = static function ( string $table ) use ( $database ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native observation preserves the exact synthetic row preimage.
		$result = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $result ) && '' === $database->last_error, 'Canonical database row observation failed.' );
		return $result;
	};
	$index    = static function ( string $table, string $name, array $columns ) use ( $database ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native index metadata proves full-column uniqueness after the actual upgrade statement.
		$result = $database->get_results( $database->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $name ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $result ) && '' === $database->last_error && array_column( $result, 'Column_name' ) === $columns, 'Canonical database index columns differ from the required postimage.' );
		foreach ( $result as $row ) {
			editorial_rehearsal_assert( 0 === (int) $row['Non_unique'] && null === $row['Sub_part'], 'Canonical database index is not a full-column unique key.' );
		}
	};

	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Canonical database proof requires an idle native connection.' );
	$toc         = $service->version_toc_schema_status();
	$toc_authors = $service->version_toc_authors_schema_status();
	editorial_rehearsal_assert( true === $toc['ready'] && false === $toc['probe_failed'] && true === $toc_authors['ready'] && false === $toc_authors['probe_failed'], 'Known native bootstrap must have ready canonical TOC schemas before this proof.' );
	foreach ( array( 'shared_access', 'item_author_relationships', 'terms', 'reading_progress', 'reading_annotations' ) as $family ) {
		$table = $probe . 'free_library_' . $family;
		editorial_rehearsal_assert( strlen( $table ) <= 64 && $absent( $table ), 'Canonical database proof could not establish exact owned-table absence.' );
		$tables[ $family ] = $table;
	}

	try {
		$database->prefix = $probe;
		$definitions      = array(
			'shared_access'             => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, entity_type VARCHAR(20) NOT NULL, entity_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, date_shared DATETIME NOT NULL, KEY entity_user (entity_type, entity_id, user_id)',
			'item_author_relationships' => 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, item_id BIGINT UNSIGNED NOT NULL, author_id BIGINT UNSIGNED NOT NULL, author_role VARCHAR(20) NOT NULL, UNIQUE KEY item_author (item_id, author_id)',
			'terms'                     => "term_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, taxonomy VARCHAR(32) NOT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, media_type VARCHAR(20) NOT NULL DEFAULT '', allowed_formats TEXT, allowed_roles TEXT, is_subsidiary TINYINT NOT NULL DEFAULT 0, show_in_catalogue TINYINT NOT NULL DEFAULT 1, parent BIGINT UNSIGNED NOT NULL DEFAULT 0",
		);
		foreach ( $definitions as $family => $definition ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only the closed fixture definitions above enter this DDL; each proved-absent table identifier is separately prepared.
			$sql = $database->prepare( 'CREATE TABLE %i (' . $definition . ')', $tables[ $family ] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Create only this fixture's proved-absent table with its prepared identifier and closed definition.
			$created = $database->query( $sql );
			editorial_rehearsal_assert( true === $created && '' === $database->last_error, 'Canonical database fixture table creation failed.' );
		}

		$workspace = $service->reading_workspace_schema_status();
		editorial_rehearsal_assert( array_fill_keys( array( 'progress_table', 'annotations_table', 'tags_column', 'sort_key_column', 'item_location_index', 'ready' ), false ) === $workspace && $absent( $tables['reading_progress'] ) && $absent( $tables['reading_annotations'] ), 'Reading status must preserve absent schemas without creating them.' );
		$workspace = $service->ensure_reading_workspace_schema();
		editorial_rehearsal_assert( array_fill_keys( array_keys( $workspace ), true ) === $workspace && true === $workspace['ready'], 'Explicit canonical reading schema creation did not establish readiness.' );
		editorial_rehearsal_assert( $workspace === $service->ensure_reading_workspace_schema(), 'Canonical reading schema ensure is not idempotent.' );

		foreach ( array( array( 10, 'item', 44, '2026-01-01 00:00:00' ), array( 11, 'item', 44, '2026-01-02 00:00:00' ), array( 14, 'collection', 44, '0000-00-00 00:00:00' ), array( 15, 'collection', 44, '0000-00-00 00:00:00' ), array( 20, 'item', 45, '2026-01-01 00:00:00' ) ) as $grant ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Synthetic grants are owned only by this disposable proof.
			$inserted = $database->insert(
				$tables['shared_access'],
				array(
					'id'          => $grant[0],
					'entity_type' => $grant[1],
					'entity_id'   => $grant[2],
					'user_id'     => 7,
					'date_shared' => $grant[3],
				)
			);
			editorial_rehearsal_assert( 1 === $inserted && '' === $database->last_error, 'Canonical database grant seed failed.' );
		}
		$before   = $rows( $tables['shared_access'] );
		$expected = array_values( array_filter( $before, static fn( array $row ): bool => in_array( (int) $row['id'], array( 11, 15, 20 ), true ) ) );
		editorial_rehearsal_assert( true === $service->ensure_shared_access_unique_index() && $expected === $rows( $tables['shared_access'] ), 'Canonical-present index promotion changed the retained effective grant postimage.' );
		$index( $tables['shared_access'], 'entity_user', array( 'entity_type', 'entity_id', 'user_id' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Remove only this owned synthetic index to exercise the separately changed missing-canonical rename branch.
		$dropped = $database->query( $database->prepare( 'ALTER TABLE %i DROP INDEX entity_user', $tables['shared_access'] ) );
		editorial_rehearsal_assert( true === $dropped && '' === $database->last_error, 'Canonical database missing-index control failed.' );
		editorial_rehearsal_assert( true === $service->ensure_shared_access_unique_index() && true === $service->ensure_shared_access_unique_index() && $expected === $rows( $tables['shared_access'] ), 'Canonical-missing index promotion or replay changed grants.' );
		$index( $tables['shared_access'], 'entity_user', array( 'entity_type', 'entity_id', 'user_id' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact metadata postimage proves staging was promoted rather than left as an extra index.
		$staging = $database->get_results( $database->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $tables['shared_access'], Free_Library_Database::SHARED_ACCESS_STAGING_INDEX ) );
		editorial_rehearsal_assert( array() === $staging && '' === $database->last_error, 'Canonical shared-access promotion retained a staging index.' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed a single owned legacy author/role tuple before native index conversion.
		$inserted = $database->insert(
			$tables['item_author_relationships'],
			array(
				'item_id'     => 44,
				'author_id'   => 7,
				'author_role' => 'author',
			)
		);
		editorial_rehearsal_assert( 1 === $inserted && '' === $database->last_error, 'Canonical author-role seed failed.' );
		$author_before = $rows( $tables['item_author_relationships'] );
		editorial_rehearsal_assert( null === $service->ensure_author_role_index() && $author_before === $rows( $tables['item_author_relationships'] ), 'Author-role index conversion changed the existing row.' );
		$index( $tables['item_author_relationships'], 'item_author_role', array( 'item_id', 'author_id', 'author_role' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- A second role proves the legacy pair-only unique index was actually removed.
		$inserted = $database->insert(
			$tables['item_author_relationships'],
			array(
				'item_id'     => 44,
				'author_id'   => 7,
				'author_role' => 'editor',
			)
		);
		editorial_rehearsal_assert( 1 === $inserted && '' === $database->last_error && null === $service->ensure_author_role_index(), 'Native author-role conversion or replay still prevents a second role.' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This customized seed is synthetic and belongs only to the owned temporary terms table.
		$inserted = $database->insert(
			$tables['terms'],
			array(
				'term_id'           => 41,
				'taxonomy'          => 'type',
				'name'              => 'Customized Book',
				'slug'              => 'book',
				'media_type'        => 'audio',
				'allowed_formats'   => 'wav',
				'allowed_roles'     => 'Narrator',
				'show_in_catalogue' => 0,
			)
		);
		editorial_rehearsal_assert( 1 === $inserted && '' === $database->last_error, 'Canonical customized term seed failed.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact private seed preimage proves administrator-owned values survive real native lookup/insert behavior.
		$custom = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE term_id = 41', $tables['terms'] ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $custom ) && '' === $database->last_error && null === $service->insert_default_terms(), 'Canonical default-term insertion failed.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native rows prove completeness, customization preservation and replay without provider data.
		$terms = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id', $tables['terms'] ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $terms ) && '' === $database->last_error && 24 === count( $terms ) && $custom === $terms[0], 'Canonical seed completeness or exact customized row preservation failed.' );
		editorial_rehearsal_assert( null === $service->insert_default_terms(), 'Canonical default-term replay did not complete.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Full postimage comparison proves the second seed pass writes no changed or duplicate rows.
		$replayed_terms = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id', $tables['terms'] ), ARRAY_A );
		editorial_rehearsal_assert( $terms === $replayed_terms && '' === $database->last_error, 'Canonical term replay changed the seed postimage.' );
		$types = $service->get_all_types();
		editorial_rehearsal_assert( is_array( $types ) && 22 === count( $types ), 'Canonical type projection did not preserve the type-only family.' );
		$handout = array_values( array_filter( $types, static fn( array $row ): bool => 'handout' === $row['slug'] ) );
		editorial_rehearsal_assert( 1 === count( $handout ) && 1 === (int) $handout[0]['is_subsidiary'] && 0 === (int) $handout[0]['show_in_catalogue'] && array_key_exists( 'parent_name', $handout[0] ), 'Canonical type projection lost subsidiary or parent-join fields.' );
		editorial_rehearsal_assert( null === $service->get_table_name( 'unknown_fixture_family' ), 'Unknown canonical table keys must remain null.' );
	} finally {
		$database->prefix = $prefix;
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Canonical database cleanup requires an idle native connection.' );
		foreach ( array_reverse( $tables ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Drop only exact table names proved absent before any fixture mutation.
			$dropped = $database->query( $database->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
			editorial_rehearsal_assert( true === $dropped && '' === $database->last_error && $absent( $table ), 'Canonical database proof could not verify its owned-table cleanup.' );
		}
	}
	return array(
		'real_wpdb'                     => true,
		'shared_access_both_promotions' => true,
		'author_role_upgrade'           => true,
		'seed_preservation_and_replay'  => true,
		'reading_schema_explicit_only'  => true,
		'toc_metadata_ready'            => true,
		'owned_tables_gone'             => true,
		'provider_io'                   => false,
	);
}

/**
 * Run the existing reconciliation protocol matrix on the owned historical table.
 *
 * @param array $users Synthetic fixture principals.
 * @return array Existing reconciliation protocol result.
 */
function editorial_rehearsal_youtube_reconciliation_protocols( array $users ): array {
	global $wpdb;
	class Editorial_Youtube_Reconciliation_WPDB extends wpdb {
		/**
		 * Synthetic item table.
		 *
		 * @var string
		 */
		public string $items_table = '';
		/**
		 * Synthetic version table.
		 *
		 * @var string
		 */
		public string $versions_table = '';
		/**
		 * Selected transaction fault.
		 *
		 * @var string
		 */
		public string $fault = '';
		/**
		 * Observed native transaction statements.
		 *
		 * @var list<string>
		 */
		public array $commands = array();
		/**
		 * Compatibility-column projection writes attempted by reconciliation.
		 *
		 * @var int
		 */
		public int $youtube_projection_writes = 0;
		/**
		 * Exact synthetic owner for canonical persistence faults.
		 *
		 * @var int
		 */
		public int $canonical_item = 0;
		/**
		 * Number of selected canonical writes.
		 *
		 * @var int
		 */
		public int $canonical_writes = 0;
		/**
		 * Number of selected injected faults.
		 *
		 * @var int
		 */
		public int $canonical_faults = 0;
		/**
		 * Capture only the selected conversion's filesystem callbacks.
		 *
		 * @var bool
		 */
		public bool $canonical_recording = false;
		/**
		 * Filesystem callbacks proven idle under the target advisory lock.
		 *
		 * @var int
		 */
		public int $canonical_io_observations = 0;
		/**
		 * Independent mutation after conversion and before its SQL transaction.
		 *
		 * @var Closure|null
		 */
		public ?Closure $canonical_drift = null;
		/**
		 * Exact synthetic binding table.
		 *
		 * @var string
		 */
		public string $bindings_table = '';
		/**
		 * Exact synthetic legacy table.
		 *
		 * @var string
		 */
		public string $translations_table = '';
		/**
		 * Selected main-family boundary.
		 *
		 * @var string
		 */
		public string $main_boundary = '';
		/**
		 * Selected controlled protocol fault.
		 *
		 * @var string
		 */
		public string $main_fault = '';
		/**
		 * Number of selected main-family write-boundary interceptions.
		 *
		 * @var int
		 */
		public int $main_faults = 0;
		/**
		 * Ordered main collection observations.
		 *
		 * @var string[]
		 */
		public array $main_reads = array();
		/**
		 * Selected audit or optional-Drive persistence fault.
		 *
		 * @var string
		 */
		public string $completion_fault = '';
		/**
		 * Count of actual selected fault injections.
		 *
		 * @var int
		 */
		public int $completion_faults = 0;
		/**
		 * Record only post-provider owner/version lock order.
		 *
		 * @var bool
		 */
		public bool $completion_recording = false;
		/**
		 * Ordered optional-Drive lock statements.
		 *
		 * @var string[]
		 */
		public array $completion_locks = array();
		/**
		 * Recognize only main collection statements, excluding migration/readback.
		 *
		 * @param string $sql Prepared native statement.
		 * @return string Exact selected family or empty string.
		 */
		private function main_collection( string $sql ): string {
			$sql = str_replace( '`', '', $sql );
			if ( preg_match( '/^SELECT\s+language_code\s+FROM\s+/', $sql ) ) {
				return 'languages';
			}
			if ( preg_match( '/^SELECT\s+id,\s*language_code,\s*(?:book_language|NULL\s+AS\s+book_language)\s+FROM\s+/', $sql ) ) {
				return 'items';
			}
			if ( str_contains( $sql, 'FROM ' . $this->versions_table ) && preg_match( '/^SELECT\s+\*\s+FROM\s+/', $sql ) && ! str_contains( $sql, 'WHERE' ) ) {
				return 'versions';
			}
			if ( str_contains( $sql, 'FROM ' . $this->bindings_table ) && str_contains( $sql, 'youtube_video_version_id' ) && ! preg_match( '/\bWHERE\s+id\s*=/', $sql ) ) {
				return 'bindings';
			}
			if ( str_contains( $sql, 'information_schema.TABLES' ) && str_contains( $sql, 'AS table_name' ) ) {
				return 'legacy_table';
			}
			if ( str_contains( $sql, 'FROM ' . $this->translations_table ) && str_contains( $sql, 'FOR UPDATE' ) ) {
				return 'legacy_rows';
			}
			if ( str_contains( $sql, 'FROM ' . $this->versions_table ) && str_contains( $sql, 'source_metadata' ) && preg_match( '/ORDER BY\s+id\s+DESC\s+FOR UPDATE/', $sql ) ) {
				return 'replay';
			}
			return '';
		}
		/**
		 * Exercise native query controls and selected collection faults.
		 *
		 * @param string $query Prepared statement.
		 * @return int|bool Native query protocol.
		 */
		public function query( $query ) {
			$sql   = ltrim( (string) $query );
			$plain = str_replace( '`', '', $sql );
			if ( $this->completion_recording && str_contains( $sql, 'FOR UPDATE' ) ) {
				$this->completion_locks[] = $plain;
			}
			if ( 0 === $this->completion_faults ) {
				if ( 'audit_column_absent' === $this->completion_fault && str_contains( $sql, 'information_schema.COLUMNS' ) && str_contains( $sql, "'language_code'" ) && str_contains( $sql, "'" . $this->items_table . "'" ) ) {
					++$this->completion_faults;
					$this->last_result = array();
					$this->last_error  = '';
					return 0;
				}
				if ( 'audit_count_false' === $this->completion_fault && str_contains( $sql, 'COUNT(' ) ) {
					++$this->completion_faults;
					$this->last_error = 'Synthetic private audit detail.';
					return false;
				}
				if ( 'drive_write_zero' === $this->completion_fault && $this->completion_recording && str_starts_with( $plain, 'UPDATE ' . $this->versions_table ) && str_contains( $sql, "'quarantined'" ) ) {
					++$this->completion_faults;
					$this->last_error = '';
					return 0;
				}
			}
			$boundary = $this->main_collection( $sql );
			if ( '' !== $boundary ) {
				$this->main_reads[] = $boundary;
			}
			if ( '' !== $boundary && $boundary === $this->main_boundary && 0 === $this->main_faults && in_array( $this->main_fault, array( 'read_false', 'read_diagnostic' ), true ) ) {
				++$this->main_faults;
				if ( 'read_false' === $this->main_fault ) {
					$this->last_error = 'Synthetic private collection detail.';
					return false;
				}
				$result           = parent::query( $query );
				$this->last_error = 'Synthetic private collection detail.';
				return $result;
			}
			if ( 'START TRANSACTION' === $sql && 0 < $this->canonical_io_observations && $this->canonical_drift instanceof Closure ) {
				$drift                 = $this->canonical_drift;
				$this->canonical_drift = null;
				++$this->canonical_faults;
				$drift();
			}
			if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)/', $sql ) ) {
				$this->commands[] = $sql;
			}
			if ( 'probe_unknown' === $this->fault && str_starts_with( $sql, 'SAVEPOINT free_library_command_guard_' ) ) {
				$this->last_error = '';
				return false;
			}
			if ( 'start_false' === $this->fault && 'START TRANSACTION' === $sql ) {
				$this->last_error = '';
				return false;
			}
			if ( 'commit_false' === $this->fault && in_array( $sql, array( 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE' ), true ) ) {
				$this->last_error = '';
				return false;
			}
			if ( 'audit_false' === $this->fault && str_contains( $sql, 'AS issue_count' ) ) {
				$this->last_error = 'password=synthetic-private-detail';
				return false;
			}
			return parent::query( $query );
		}
		/**
		 * Inject controlled faults around required native persistence.
		 *
		 * @param string     $table Target table.
		 * @param array      $data Intended fields.
		 * @param array      $where Exact selector.
		 * @param array|null $format Native field formats.
		 * @param array|null $where_format Native selector formats.
		 * @return int|bool Native update protocol.
		 */
		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			$boundary = '';
			if ( $table === $this->items_table && array( 'language_code' ) === array_keys( $data ) ) {
				$boundary = 'item_write';
			} elseif ( $table === $this->versions_table && 'quarantined' === ( $data['readiness_status'] ?? null ) && array_key_exists( 'provider_managed', $data ) && 0 === $data['provider_managed'] ) {
				$boundary = 'orphan_write';
			} elseif ( $table === $this->bindings_table && array( 'item_id' ) === array_keys( $data ) ) {
				$boundary = 'binding_write';
			}
			if ( '' !== $boundary && $boundary === $this->main_boundary && 0 === $this->main_faults ) {
				++$this->main_faults;
				if ( 'write_zero' === $this->main_fault ) {
					$this->last_error = '';
					return 0;
				}
				$result = parent::update( $table, $data, $where, $format, $where_format );
				editorial_rehearsal_assert( 1 === $result, 'Main-family fault must follow one real applied update.' );
				if ( 'write_diagnostic' === $this->main_fault ) {
					$this->last_error = 'Synthetic private write detail.';
				} elseif ( 'binding_ref_drift' === $this->main_fault ) {
					editorial_rehearsal_assert( 1 === parent::update( $table, array( 'subtitle_version_id' => 0 ), array( 'id' => $where['id'] ) ), 'Binding reference drift injection failed.' );
				}
				return $result;
			}
			if ( $table === $this->versions_table && 'text/vtt' === ( $data['file_type'] ?? null ) && 'local_file' === ( $data['source_type'] ?? null ) && 0 < $this->canonical_item && str_contains( (string) ( $data['source_value'] ?? '' ), '/item_' . $this->canonical_item . '/subtitles/' ) ) {
				++$this->canonical_writes;
				if ( 'canonical_zero' === $this->fault ) {
					++$this->canonical_faults;
					$this->last_error = '';
					return 0;
				}
				$result = parent::update( $table, $data, $where, $format, $where_format );
				if ( 'canonical_diagnostic' === $this->fault ) {
					editorial_rehearsal_assert( 1 === $result, 'Canonical diagnostic fault did not follow an applied native update.' );
					++$this->canonical_faults;
					$this->last_error = 'Synthetic private canonical diagnostic.';
				}
				return $result;
			}
			if ( $table === $this->items_table && array_key_exists( 'youtube_id', $data ) ) {
				++$this->youtube_projection_writes;
			}
			return parent::update( $table, $data, $where, $format, $where_format );
		}
	}
	$original     = $wpdb;
	$items        = editorial_rehearsal_table( 'items' );
	$versions     = editorial_rehearsal_table( 'item_versions' );
	$bindings     = editorial_rehearsal_table( 'youtube_caption_bindings' );
	$translations = editorial_rehearsal_translation_retirement_table( $original );
	$connect      = static function () use ( $original, $items, $versions, $bindings, $translations ) {
		$db = new Editorial_Youtube_Reconciliation_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->items_table        = $items;
		$db->versions_table     = $versions;
		$db->bindings_table     = $bindings;
		$db->translations_table = $translations;
		return $db;
	};
	$new_item     = static function ( ?string $value = null ) use ( $users, $original, $items ): int {
		$id = editorial_rehearsal_item( 'reconcile-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
		$original->update( $items, array( 'youtube_id' => $value ), array( 'id' => $id ) );
		return $id;
	};
	$seed         = static function ( int $id, string $value, array $extra = array() ) use ( $original, $versions ): int {
		$data = array_merge(
			array(
				'item_id'             => $id,
				'author_id'           => 0,
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => $value,
				'language_code'       => 'en',
				'version_role'        => 'main',
				'timeline_group'      => 'original',
				'readiness_status'    => 'ready',
				'is_primary'          => 0,
				'provider_managed'    => 0,
				'playback_compatible' => 1,
				'source_version_id'   => null,
				'source_hash'         => hash( 'sha256', 'youtube:' . $value ),
				'date_created'        => '2026-10-02 12:00:00',
			),
			$extra
		);
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'Reconciliation version seed failed.' );
		return (int) $original->insert_id;
	};
	$clear        = static function ( int $id ) use ( $original, $items, $versions ): void {
		$original->delete( $versions, array( 'item_id' => $id ) );
		$original->delete( $items, array( 'id' => $id ) );
	};
	$apply        = static function (): array {
		$result = Free_Library_Reconciliation::apply( false );
		editorial_rehearsal_assert( is_array( $result ) && 'apply' === $result['mode'], 'Reconciliation returned a malformed report.' );
		return $result;
	};
	$cases        = 0;
	editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $bindings ) ), 'Reconciliation fixture requires no caption bindings.' );
	$typed_apply_outcomes = array(
		'completed'       => 0,
		'finite_failures' => 0,
	);
	$assert_typed_apply   = static function ( array $report ) use ( &$typed_apply_outcomes ): void {
		editorial_rehearsal_assert( isset( $report['errors'] ) && is_array( $report['errors'] ), 'Typed-row normalization omitted its finite error report.' );
		foreach ( $report['errors'] as $error ) {
			editorial_rehearsal_assert(
				is_array( $error ) && is_string( $error['code'] ?? null ) && is_string( $error['stage'] ?? null ) && is_string( $error['message'] ?? null ),
				'Typed-row normalization failure did not return finite diagnostics.'
			);
		}
		++$typed_apply_outcomes[ empty( $report['errors'] ) ? 'completed' : 'finite_failures' ];
	};
	// Ordinary localization normalizes item fields but leaves bare YouTube
	// identity for selected conversion.
	$id     = $new_item( 'SyntheticCase-A' );
	$report = $apply();
	editorial_rehearsal_assert( array() === $report['errors'], 'Bare identity normalization failed.' );
	$before_item = editorial_rehearsal_row( $items, $id );
	for ( $repeat = 0; $repeat < 2; ++$repeat ) {
		$report = $apply();
		$audit  = Free_Library_Reconciliation::preflight( false );
		$verify = Free_Library_Reconciliation::verify( false );
		$count  = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) );
		editorial_rehearsal_assert(
			array() === $report['errors'] && editorial_rehearsal_row( $items, $id ) === $before_item &&
			0 === $count && 1 === $audit['counts']['legacy_youtube_without_version'] && false === $verify['verified'],
			'Repeated normalization changed a bare identity or cleared its readiness gate.'
		);
		++$cases;
	}
	$clear( $id );
	// Case-insensitive table collation must not merge opaque provider identities
	// or create a version.
	$id     = $new_item( 'SyntheticCase-A' );
	$lower  = $seed( $id, 'syntheticcase-a' );
	$report = $apply();
	editorial_rehearsal_assert( array() === $report['errors'], 'Differently cased identity setup normalization failed.' );
	$item_before    = editorial_rehearsal_row( $items, $id );
	$version_before = editorial_rehearsal_row( $versions, $lower );
	$audit          = Free_Library_Reconciliation::preflight( false );
	$verify         = Free_Library_Reconciliation::verify( false );
	editorial_rehearsal_assert(
		1 === $audit['counts']['legacy_youtube_without_version'] && false === $verify['verified'],
		'Census aliased differently cased provider IDs.'
	);
	$report = $apply();
	$audit  = Free_Library_Reconciliation::preflight( false );
	$verify = Free_Library_Reconciliation::verify( false );
	$count  = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) );
	editorial_rehearsal_assert(
		array() === $report['errors'] && editorial_rehearsal_row( $items, $id ) === $item_before &&
		editorial_rehearsal_row( $versions, $lower ) === $version_before &&
		1 === $count && 1 === $audit['counts']['legacy_youtube_without_version'] && false === $verify['verified'],
		'Normalization rewrote or deduplicated a differently cased opaque identity.'
	);
	++$cases;
	$clear( $id );
	// Existing eligible source facts, provider ownership and references survive normalization replay.
	$id        = $new_item( 'preserved-identity' );
	$reference = $seed( $id, 'reference-identity' );
	$existing  = $seed(
		$id,
		'preserved-identity',
		array(
			'source_version_id' => $reference,
			'author_id'         => $users['admin'],
			'provider_managed'  => 1,
			'version_role'      => 'dub',
			'is_primary'        => 1,
		)
	);
	$report    = $apply();
	editorial_rehearsal_assert( array() === $report['errors'], 'Eligible version setup normalization failed.' );
	$item_before = editorial_rehearsal_row( $items, $id );
	$before      = editorial_rehearsal_row( $versions, $existing );
	editorial_rehearsal_assert(
		$id === (int) $before['item_id'] && $users['admin'] === (int) $before['author_id'] &&
		$reference === (int) $before['source_version_id'] && '1' === (string) $before['provider_managed'],
		'Eligible exact identity did not retain its owner and source reference preimage.'
	);
	$report = $apply();
	editorial_rehearsal_assert(
		array() === $report['errors'] && editorial_rehearsal_row( $items, $id ) === $item_before &&
		editorial_rehearsal_row( $versions, $existing ) === $before &&
		2 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) ),
		'Existing canonical reference or ownership changed.'
	);
	++$cases;
	$clear( $id );
	foreach ( array( 'quarantined', 'trashed', 'processing' ) as $state ) {
		$id       = $new_item( 'conflict-identity' );
		$existing = $seed( $id, 'conflict-identity', array( 'readiness_status' => $state ) );
		$report   = $apply();
		editorial_rehearsal_assert( array() === $report['errors'], 'Ineligible version setup normalization failed.' );
		$item_before = editorial_rehearsal_row( $items, $id );
		$before      = editorial_rehearsal_row( $versions, $existing );
		$audit       = Free_Library_Reconciliation::preflight( false );
		$verify      = Free_Library_Reconciliation::verify( false );
		editorial_rehearsal_assert(
			1 === $audit['counts']['youtube_legacy_conflicts'] && false === $verify['verified'],
			'Ineligible exact identity did not block verification.'
		);
		$report = $apply();
		editorial_rehearsal_assert( array() === $report['errors'], 'Ineligible version replay normalization failed.' );
		$audit  = Free_Library_Reconciliation::preflight( false );
		$verify = Free_Library_Reconciliation::verify( false );
		$count  = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) );
		editorial_rehearsal_assert(
			1 === $audit['counts']['youtube_legacy_conflicts'] && false === $verify['verified'] &&
			editorial_rehearsal_row( $items, $id ) === $item_before && editorial_rehearsal_row( $versions, $existing ) === $before &&
			1 === $count,
			'Normalization promoted, cleared or duplicated an ineligible exact identity.'
		);
		++$cases;
		$clear( $id );
	}
	// Typed-row census blocks promotion before apply; shared normalization may
	// canonicalize eligible fields.
	foreach ( array(
		array( 'source_type' => 'YouTube' ),
		array( 'version_role' => 'MAIN' ),
		array( 'readiness_status' => 'READY' ),
	) as $alias ) {
		$id     = $new_item( 'typed-identity' );
		$typed  = $seed( $id, 'typed-identity', $alias );
		$audit  = Free_Library_Reconciliation::preflight( false );
		$verify = Free_Library_Reconciliation::verify( false );
		editorial_rehearsal_assert(
			1 === $audit['counts']['youtube_projection_mismatches'] && false === $verify['verified'],
			'Noncanonical selected candidate passed verification.'
		);
		$report = $apply();
		$assert_typed_apply( $report );
		$item_before    = editorial_rehearsal_row( $items, $id );
		$version_before = editorial_rehearsal_row( $versions, $typed );
		$after_audit    = Free_Library_Reconciliation::preflight( false );
		if ( 0 < (int) $after_audit['counts']['youtube_projection_mismatches'] ) {
			$verify = Free_Library_Reconciliation::verify( false );
			editorial_rehearsal_assert( false === $verify['verified'], 'An unresolved typed YouTube row passed verification.' );
		}
		$report = $apply();
		$assert_typed_apply( $report );
		$after_audit = Free_Library_Reconciliation::preflight( false );
		if ( 0 < (int) $after_audit['counts']['youtube_projection_mismatches'] ) {
			$verify = Free_Library_Reconciliation::verify( false );
			editorial_rehearsal_assert( false === $verify['verified'], 'Repeated normalization promoted an unresolved typed YouTube row.' );
		}
		$item_after    = editorial_rehearsal_row( $items, $id );
		$version_after = editorial_rehearsal_row( $versions, $typed );
		$count         = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) );
		editorial_rehearsal_assert(
			$item_before === $item_after && 'typed-identity' === $item_after['youtube_id'] &&
			$typed === (int) $version_after['id'] && $version_before === $version_after && 1 === $count,
			'Typed-row normalization changed the opaque identity or inserted a duplicate.'
		);
		++$cases;
		$clear( $id );
	}
	// Canonical media with a retired null alias permits readiness; apply performs no projection DML.
	$id                            = $new_item();
	$older                         = $seed( $id, 'older-main' );
	$primary                       = $seed(
		$id,
		'chosen-dub',
		array(
			'version_role' => 'dub',
			'is_primary'   => 1,
		)
	);
	$later                         = $seed( $id, 'later-primary', array( 'is_primary' => 1 ) );
	$excluded                      = $seed(
		$id,
		'excluded-primary',
		array(
			'is_primary'       => 2,
			'readiness_status' => 'quarantined',
		)
	);
	$db                            = $connect();
	$db->youtube_projection_writes = 0;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the owned native observer; the finally block restores the original connection.
	$GLOBALS['wpdb'] = $db;
	try {
		$report = $apply();
		editorial_rehearsal_assert( array() === $report['errors'], 'Projection mismatch setup normalization failed.' );
		$audit  = Free_Library_Reconciliation::preflight( false );
		$verify = Free_Library_Reconciliation::verify( false );
		editorial_rehearsal_assert(
			0 === $audit['counts']['youtube_projection_mismatches'] && true === $verify['verified'],
			'Retired alias with a canonical selected winner did not permit verification.'
		);
		$item_before     = editorial_rehearsal_row( $items, $id );
		$version_ids     = array( $older, $primary, $later, $excluded );
		$versions_before = array();
		foreach ( $version_ids as $version_id ) {
			$versions_before[ $version_id ] = editorial_rehearsal_row( $versions, $version_id );
		}
		$report     = $apply();
		$audit      = Free_Library_Reconciliation::preflight( false );
		$verify     = Free_Library_Reconciliation::verify( false );
		$item_after = editorial_rehearsal_row( $items, $id );
		editorial_rehearsal_assert(
			array() === $report['errors'] && null === $item_after['youtube_id'] &&
			$item_before === $item_after && 0 === $db->youtube_projection_writes &&
			0 === $audit['counts']['youtube_projection_mismatches'] && true === $verify['verified'],
			'Normalization changed the retired alias or refused canonical-only readiness.'
		);
		foreach ( $versions_before as $version_id => $row ) {
			editorial_rehearsal_assert( editorial_rehearsal_row( $versions, (int) $version_id ) === $row, 'Projection reconciliation changed a retained version.' );
		}
		++$cases;
	} finally {
		$db->close();
		$GLOBALS['wpdb'] = $original;
	}
	$clear( $id );
	// A failed owned transaction must roll back a real item-language normalization write.
	foreach ( array( 'start_false', 'commit_false' ) as $fault ) {
		$id = $new_item();
		editorial_rehearsal_assert(
			1 === $original->update(
				$items,
				array(
					'language_code' => 'German',
				),
				array( 'id' => $id )
			),
			'Could not seed the retained item-language normalization write.'
		);
		// apply() first runs the idempotent upgrade migration, outside its own
		// transaction; since 7119a63a that fills a raw-seeded item's NULL
		// localization_source_hash. Take the preimage in the migrated state, so
		// the exact row check measures only reconciliation's own writes.
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result(), 'Transaction fault preimage could not be migrated.' );
		$before = editorial_rehearsal_row( $items, $id );
		editorial_rehearsal_assert(
			is_string( $before['localization_source_hash'] ?? null ) && 64 === strlen( $before['localization_source_hash'] ),
			'Transaction fault preimage did not reach the migrated source-hash state.'
		);
		editorial_rehearsal_assert(
			'German' === $before['language_code'],
			'Transaction fault preimage is not a real language normalization candidate.'
		);
		$count             = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) );
		$db                = $connect();
		$db->fault         = $fault;
		$db->main_boundary = 'item_write';
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the owned fault observer; the finally block restores the original connection.
		$GLOBALS['wpdb'] = $db;
		try {
			$report                   = $apply();
			$expected_language_writes = 'commit_false' === $fault ? 1 : 0;
			$after_row                = editorial_rehearsal_row( $items, $id );
			$rollback_checks = array(
				'errors'      => array() !== $report['errors'],
				'not_updated' => array() === $report['updated'],
				'row'         => $after_row === $before,
				'versions'    => editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $id ) ) === $count,
				'boundary'    => $expected_language_writes === $db->main_faults,
				'closed'      => false === Free_Library_Transaction_State::is_active( $db ),
			);
			editorial_rehearsal_assert(
				! in_array( false, $rollback_checks, true ),
				'Native transaction failure lost exact item-language rollback or its real write boundary (' . $fault . ': ' . implode( ',', array_keys( $rollback_checks, false, true ) ) . '; changed columns: ' . implode( ',', array_filter( array_keys( $before + $after_row ), static fn( $column ): bool => ! array_key_exists( $column, $before ) || ! array_key_exists( $column, $after_row ) || $before[ $column ] !== $after_row[ $column ] ) ) . ').'
			);
			++$cases;
		} finally {
			$db->fault         = '';
			$db->main_boundary = '';
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
			$clear( $id );
		}
	}
		$db              = $connect();
		$db->fault       = 'audit_false';
		$GLOBALS['wpdb'] = $db;
	try {
		$report = Free_Library_Reconciliation::verify( false );
		editorial_rehearsal_assert( false === $report['verified'] && array() !== $report['errors'] && false === strpos( wp_json_encode( $report ), 'synthetic-private-detail' ), 'Incomplete audit promoted or leaked diagnostics.' );
		++$cases;
	} finally {
		$db->close();
		$GLOBALS['wpdb'] = $original;
	}
		// Preserve caller work and refuse schema work before owning a connection.
		$id              = $new_item();
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
	try {
		$db->query( 'START TRANSACTION' );
		$db->update( $items, array( 'title' => 'Uncommitted caller title' ), array( 'id' => $id ) );
		$db->commands = array();
		editorial_rehearsal_assert( array() !== $apply()['errors'] && array() === $db->commands && true === Free_Library_Transaction_State::is_active( $db ) && 'Legacy title' === $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $id ) ), 'Reconciliation took or committed caller work.' );
		++$cases;
		editorial_rehearsal_assert( false === Free_Library_Reconciliation::verify( false )['verified'] && array() === $db->commands && true === Free_Library_Transaction_State::is_active( $db ), 'Verification promoted inside caller transaction.' );
		++$cases;
		$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		$db->commands = array();
		$db->fault    = 'probe_unknown';
		editorial_rehearsal_assert( array() !== $apply()['errors'] && array() === $db->commands, 'Unknown connection state started reconciliation.' );
		++$cases;
	} finally {
		$db->fault = '';
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->close();
		$GLOBALS['wpdb'] = $original;
		$clear( $id );
	}
		editorial_rehearsal_assert( true === Free_Library_Reconciliation::verify( false )['verified'] && true === Free_Library_Reconciliation::verify( false )['verified'], 'Clean native promotion or unchanged option proof failed.' );
		++$cases;
		$legacy_healthy = editorial_rehearsal_legacy_translation_healthy_probe( $users );
		++$cases;
		$legacy_target = editorial_rehearsal_legacy_translation_target_probe( $users );
		++$cases;
		$canonical_persistence = editorial_rehearsal_reconciliation_canonical_persistence( $users, $connect );
		$cases                += $canonical_persistence['cases'];
		$main_proof            = editorial_rehearsal_reconciliation_main_proof( $users, $connect, $seed );
		$cases                += $main_proof['cases'];
		$completion_proof      = editorial_rehearsal_reconciliation_completion( $users, $connect, $seed );
		$cases                += $completion_proof['cases'];
		editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $bindings ) ), 'Reconciliation fixture introduced provider state.' );
		return array(
			'cases'                                 => $cases,
			'typed_row_normalization'               => $typed_apply_outcomes,
			'real_wpdb'                             => true,
			'provider_io'                           => false,
			'opaque_identity_preserved'             => true,
			'required_rollback_verified'            => true,
			'caller_transaction_retained'           => true,
			'legacy_import_current_target_verified' => $legacy_healthy['legacy_import_current_target_verified'],
			'legacy_import_replay_preserved'        => $legacy_healthy['legacy_import_replay_preserved'],
			'legacy_import_missing_target_refused'  => $legacy_target['legacy_import_missing_target_refused'],
			'canonical_persistence'                 => $canonical_persistence,
			'main_collection_persistence'           => $main_proof,
			'audit_drive_cache_completion'          => $completion_proof,
			'legacy_bridge_retired'                 => false,
			'reviewed_manifest_cutover'             => false,
		);
}

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Disposable connection substitution is restored in finally and an independent native connection observes persistence.
/**
 * Prove audit admission and local Drive/cache completion on native connections.
 *
 * @param array    $users Synthetic principals.
 * @param callable $connect Native controlled connection factory.
 * @param callable $seed Synthetic canonical version factory.
 * @throws RuntimeException Controlled cache failure.
 * @return array Bounded local evidence; no OAuth or remote requests.
 */
function editorial_rehearsal_reconciliation_completion( array $users, callable $connect, callable $seed ): array {
	global $wpdb;
	$create_api = static function () {
		return new class() extends Free_Library_Google_Drive_API {
			/**
			 * Fixed local response protocol.
			 *
			 * @var string
			 */
			public string $mode = 'healthy';
			/**
			 * Count of file inspections.
			 *
			 * @var int
			 */
			public int $calls = 0;
			/**
			 * Controlled native connection.
			 *
			 * @var Editorial_Youtube_Reconciliation_WPDB
			 */
			public Editorial_Youtube_Reconciliation_WPDB $db;
			/**
			 * Independent mutation after metadata collection.
			 *
			 * @var Closure|null
			 */
			public ?Closure $drift = null;
			/** Construct without initializing any OAuth client. */
			public function __construct() {}
			/**
			 * Return a synthetic authorization without touching provider options.
			 *
			 * @return bool Exact authorization contract.
			 */
			public function is_authorized() {
				return true;
			}
			/**
			 * Return only a real SDK object or a controlled local failure.
			 *
			 * @param string $file_id Synthetic opaque identifier.
			 * @param string $fields Requested fields, unused by this local fixture.
			 * @param mixed  $not_found Optional API output, preserved for signature parity.
			 * @throws RuntimeException Controlled provider failure.
			 * @return Google\Service\Drive\DriveFile|WP_Error Synthetic response.
			 */
			public function get_file_details( $file_id, $fields = 'webContentLink,mimeType,thumbnailLink', &$not_found = null ) {
				editorial_rehearsal_assert( is_string( $fields ) && str_contains( $fields, 'id' ), 'Drive audit omitted its consumed SDK identifier.' );
				$not_found = false;
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $this->db ), 'Drive metadata inspection entered an active or unknown transaction.' );
				++$this->calls;
				$this->db->completion_recording = true;
				if ( $this->drift instanceof Closure ) {
					$drift       = $this->drift;
					$this->drift = null;
					$drift();
				}
				if ( 'throw' === $this->mode ) {
					throw new RuntimeException( 'Synthetic private provider detail.' );
				}
				if ( 'provider_active' === $this->mode ) {
					$this->db->query( 'START TRANSACTION' );
				}
				if ( in_array( $this->mode, array( 'healthy', 'wrong_id' ), true ) ) {
					$file = new Google\Service\Drive\DriveFile();
					$file->setId( 'wrong_id' === $this->mode ? 'DifferentSyntheticId' : $file_id );
					return $file;
				}
				// The synthetic absence is a proved provider 404: since LIB-R-609
				// (f3513208) only that quarantines; any other failure fails closed.
				$not_found = true;
				return new WP_Error( 'synthetic_missing', 'Synthetic private provider detail.' );
			}
		};
	};
	$original   = $wpdb;
	$items      = editorial_rehearsal_table( 'items' );
	$versions   = editorial_rehearsal_table( 'item_versions' );
	$singleton  = new ReflectionProperty( Free_Library_Google_Drive_API::class, '_instance' );
	$prior_api  = $singleton->getValue();
	$cases      = 0;
	foreach ( array( 'audit_column_absent', 'audit_count_false' ) as $fault ) {
		$db                   = $connect();
		$db->completion_fault = $fault;
		$GLOBALS['wpdb']      = $db;
		try {
			$report = Free_Library_Reconciliation::verify( false );
			editorial_rehearsal_assert( false === $report['verified'] && 1 === $db->completion_faults, 'Incomplete native audit promoted or missed its selected fault.' );
			editorial_rehearsal_assert( ! str_contains( wp_json_encode( $report ), 'Synthetic private' ), 'Audit exposed a private database diagnostic.' );
			++$cases;
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
	}
	foreach ( array( 'healthy', 'missing', 'wrong_id', 'throw', 'drift', 'protected', 'disappear', 'drive_write_zero', 'cache_failure', 'cache_throw', 'borrowed', 'provider_active' ) as $mode ) {
		$db          = $connect();
		$item_ids    = array();
		$version_ids = array();
		$filter      = null;
		try {
			$GLOBALS['wpdb'] = $original;
			$item_id         = editorial_rehearsal_item( 'completion-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$other_id        = editorial_rehearsal_item( 'completion-other-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$item_ids        = array( $item_id, $other_id );
			editorial_rehearsal_assert(
				1 === $original->update(
					$items,
					array(
						'language_code' => 'German',
					),
					array( 'id' => $item_id )
				),
				'Completion main repair seed failed.'
			);
			// Reverse owner order in the selected version collection.
			foreach ( array( $other_id, $item_id ) as $owner ) {
				$version_ids[] = $seed(
					$owner,
					'SyntheticDrive-' . $owner,
					array(
						'source_type'         => 'google_drive',
						'file_type'           => 'pdf',
						'provider_managed'    => 1,
						'playback_compatible' => 0,
					)
				);
			}
			$before = array();
			foreach ( $version_ids as $id ) {
				$before[ $id ] = editorial_rehearsal_row( $versions, $id );
			}
			$api       = $create_api();
			$api->db   = $db;
			$api->mode = in_array( $mode, array( 'healthy', 'wrong_id', 'throw', 'provider_active' ), true ) ? $mode : 'missing';
			$singleton->setValue( null, $api );
			if ( in_array( $mode, array( 'drift', 'protected', 'disappear' ), true ) ) {
				$api->drift = static function () use ( $original, $versions, $version_ids, $mode ): void {
					$id = $version_ids[0];
					if ( 'disappear' === $mode ) {
						editorial_rehearsal_assert( 1 === $original->delete( $versions, array( 'id' => $id ) ), 'Drive disappearance control failed.' );
						return;
					}
					$data = 'drift' === $mode ? array( 'source_value' => 'ChangedSyntheticId' ) : array( 'readiness_status' => 'pending_delete' );
					editorial_rehearsal_assert( 1 === $original->update( $versions, $data, array( 'id' => $id ) ), 'Drive concurrent tuple control failed.' );
				};
			}
			if ( 'drive_write_zero' === $mode ) {
				$db->completion_fault = $mode;
			}
			update_option( 'free_library_public_cache_version', 'synthetic-before-' . $mode, false );
			if ( in_array( $mode, array( 'cache_failure', 'cache_throw' ), true ) ) {
				$filter = static function ( $value, $old ) use ( $mode ) {
					if ( 'cache_throw' === $mode ) {
						throw new RuntimeException( 'Synthetic private cache detail.' );
					}
					return $old;
				};
				add_filter( 'pre_update_option_free_library_public_cache_version', $filter, 10, 2 );
			}
			$GLOBALS['wpdb'] = $db;
			if ( 'borrowed' === $mode ) {
				$db->query( 'START TRANSACTION' );
				$db->commands = array();
				$report       = Free_Library_Reconciliation::verify( true );
				editorial_rehearsal_assert( false === $report['verified'] && 0 === $api->calls && array() === $db->commands && true === Free_Library_Transaction_State::is_active( $db ), 'Verify consumed provider authority or ended caller SQL.' );
			} else {
				$report = Free_Library_Reconciliation::apply( true );
				editorial_rehearsal_assert( 1 === $report['updated']['item_languages'] && 'de' === editorial_rehearsal_row( $items, $item_id )['language_code'], 'Optional failure erased or rolled back a confirmed main repair.' );
				editorial_rehearsal_assert( ! str_contains( wp_json_encode( $report ), 'Synthetic private' ), 'Completion report exposed provider or cache detail.' );
				if ( in_array( $mode, array( 'healthy', 'missing', 'protected', 'disappear' ), true ) ) {
					editorial_rehearsal_assert( array() === $report['errors'] && true === $report['drive']['checked'] && 2 === $api->calls, 'Admitted native Drive audit did not complete (' . $mode . ': errors ' . implode( ',', array_map( static fn( $error ): string => is_array( $error ) ? ( $error['code'] ?? '' ) . '@' . ( $error['stage'] ?? '' ) : 'malformed', $report['errors'] ) ) . '; checked ' . wp_json_encode( $report['drive']['checked'] ?? null ) . '; calls ' . $api->calls . ').' );
					$expected = 'healthy' === $mode ? 0 : ( 'missing' === $mode ? 2 : 1 );
					editorial_rehearsal_assert( ( $report['updated']['drive_versions_quarantined'] ?? 0 ) === $expected, 'Drive counted an unproved or protected quarantine.' );
				} else {
					editorial_rehearsal_assert( array() !== $report['errors'], 'Uncertain completion was reported as native success.' );
				}
				if ( 'missing' === $mode ) {
					editorial_rehearsal_assert( count( $db->completion_locks ) >= 4, 'Optional Drive locks were not observed.' );
					editorial_rehearsal_assert( str_contains( $db->completion_locks[0], 'FROM ' . $items ) && str_contains( $db->completion_locks[1], 'FROM ' . $items ) && str_contains( $db->completion_locks[2], 'FROM ' . $versions ), 'Drive locked a version before its complete owner set.' );
					preg_match( '/\bid\s*=\s*(\d+)/', $db->completion_locks[0], $first );
					preg_match( '/\bid\s*=\s*(\d+)/', $db->completion_locks[1], $second );
					editorial_rehearsal_assert( ( $first[1] ?? '' ) === (string) $item_id && ( $second[1] ?? '' ) === (string) $other_id, 'Optional Drive owner locks were not ascending.' );
				}
				foreach ( $version_ids as $index => $id ) {
					$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $id ), ARRAY_A );
					if ( 'disappear' === $mode && 0 === $index ) {
						editorial_rehearsal_assert( null === $row, 'Drive recreated a disappeared version.' );
						continue;
					}
					$expected = $before[ $id ];
					if ( 'drift' === $mode && 0 === $index ) {
						$expected['source_value'] = 'ChangedSyntheticId';
					} elseif ( 'protected' === $mode && 0 === $index ) {
						$expected['readiness_status'] = 'pending_delete';
					} elseif ( in_array( $mode, array( 'missing', 'protected', 'disappear', 'cache_failure', 'cache_throw' ), true ) ) {
						$expected['readiness_status']    = 'quarantined';
						$expected['is_primary']          = '0';
						$expected['playback_compatible'] = '0';
						$expected['provider_managed']    = '0';
					}
					editorial_rehearsal_assert( $expected === $row, 'Drive rewrote an unrelated tuple or lost independently committed state.' );
				}
				if ( 'drive_write_zero' === $mode ) {
					editorial_rehearsal_assert( 1 === $db->completion_faults && 0 === $report['updated']['drive_versions_quarantined'], 'Native zero quarantine was counted or did not exercise its control.' );
				}
				if ( 'provider_active' === $mode ) {
					editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $db ) && 'START TRANSACTION' === end( $db->commands ), 'Completion ended provider-created SQL.' );
				}
				if ( 'healthy' === $mode ) {
					$token = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $original->options, 'free_library_public_cache_version' ) );
						editorial_rehearsal_assert( is_string( $token ) && 'synthetic-before-healthy' !== $token && get_option( 'free_library_public_cache_version' ) === $token && wp_cache_get( 'last_changed', free_library_public_cache_group() ) === $token, 'Successful native cache completion missed fixed version effects.' );
				}
			}
			++$cases;
		} finally {
			if ( $filter instanceof Closure ) {
				remove_filter( 'pre_update_option_free_library_public_cache_version', $filter, 10 );
			}
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
			$singleton->setValue( null, $prior_api );
			foreach ( $version_ids as $id ) {
				$original->delete( $versions, array( 'id' => $id ) );
			}
			foreach ( $item_ids as $id ) {
				$original->delete( $items, array( 'id' => $id ) );
			}
		}
	}
	return array(
		'cases'                         => $cases,
		'audit_admission'               => true,
		'sdk_contract_local_only'       => true,
		'ordered_owner_version_locks'   => true,
		'exact_tuple_quarantine'        => true,
		'confirmed_main_retained'       => true,
		'provider_transaction_retained' => true,
		'fixed_cache_effects'           => true,
	);
}

/**
 * Prove main-family persistence using synthetic rows and an independent observer.
 *
 * @param array    $users Fixture principals.
 * @param callable $connect Native controlled connection factory.
 * @param callable $seed Existing version seed with explicit overrides.
 * @return array Selected main-family evidence, never provider acceptance.
 */
function editorial_rehearsal_reconciliation_main_proof( array $users, callable $connect, callable $seed ): array {
	global $wpdb;
	$original     = $wpdb;
	$items        = editorial_rehearsal_table( 'items' );
	$versions     = editorial_rehearsal_table( 'item_versions' );
	$bindings     = editorial_rehearsal_table( 'youtube_caption_bindings' );
	$translations = editorial_rehearsal_translation_retirement_table( $original );
	$cases        = 0;
	$protocols    = array(
		array( 'healthy', '' ),
		array( 'read_false', 'languages' ),
		array( 'read_false', 'items' ),
		array( 'read_false', 'versions' ),
		array( 'read_false', 'bindings' ),
		array( 'read_false', 'legacy_table' ),
		array( 'read_false', 'legacy_rows' ),
		array( 'read_false', 'replay' ),
		array( 'read_diagnostic', 'legacy_rows' ),
		array( 'write_zero', 'item_write' ),
		array( 'write_diagnostic', 'item_write' ),
		array( 'write_zero', 'orphan_write' ),
		array( 'write_diagnostic', 'orphan_write' ),
		array( 'write_zero', 'binding_write' ),
		array( 'write_diagnostic', 'binding_write' ),
		array( 'binding_ref_drift', 'binding_write' ),
		array( 'malformed_marker', '' ),
	);
	foreach ( $protocols as list( $fault, $boundary ) ) {
		$item_ids    = array();
		$version_ids = array();
		$binding_ids = array();
		$legacy_id   = 0;
		$db          = $connect();
		try {
			$GLOBALS['wpdb'] = $original;
			$item_id         = editorial_rehearsal_item( 'main-proof-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$item_ids[]      = $item_id;
			$other_id        = editorial_rehearsal_item( 'main-proof-other-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$item_ids[]      = $other_id;
			$missing_owner   = editorial_rehearsal_item( 'main-proof-removed-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			editorial_rehearsal_assert( 1 === $original->delete( $items, array( 'id' => $missing_owner ) ), 'Main proof could not seed a missing positive owner.' );
			editorial_rehearsal_assert(
				1 === $original->update(
					$items,
					array(
						'language_code' => 'German',
					),
					array( 'id' => $item_id )
				),
				'Main proof canonical language seed failed.'
			);
			$video         = $seed( $item_id, 'MainProofVideo' );
			$version_ids[] = $video;
			$subtitle      = $seed(
				$other_id,
				'main-proof-canonical.vtt',
				array(
					'source_type'       => 'local_file',
					'file_type'         => 'text/vtt',
					'original_filename' => 'de-original.vtt',
					'version_role'      => 'subtitle',
					'language_code'     => 'de',
				)
			);
			$version_ids[] = $subtitle;
			$orphan        = $seed(
				$missing_owner,
				'main-proof-retained.mp4',
				array(
					'source_type'      => 'local_file',
					'file_type'        => 'video/mp4',
					'provider_managed' => 1,
				)
			);
			$version_ids[] = $orphan;
			$quarantined   = $seed(
				$missing_owner,
				'main-proof-quarantined',
				array(
					'readiness_status' => 'quarantined',
					'provider_managed' => 1,
				)
			);
			$version_ids[] = $quarantined;
			$retired       = $seed(
				$missing_owner,
				'main-proof-trashed',
				array(
					'readiness_status' => 'trashed',
					'provider_managed' => 1,
				)
			);
			$version_ids[] = $retired;
			$pending       = $seed(
				$missing_owner,
				'main-proof-pending',
				array(
					'readiness_status' => 'pending_delete',
					'provider_managed' => 1,
				)
			);
			$version_ids[] = $pending;
			$staging       = $seed(
				0,
				'main-proof-staging.mp4',
				array(
					'source_type'         => 'local_file',
					'file_type'           => 'video/mp4',
					'provider_managed'    => 1,
					'playback_compatible' => 0,
				)
			);
			$version_ids[] = $staging;
			$nullable      = $seed(
				$item_id,
				'',
				array(
					'source_type'   => null,
					'source_value'  => null,
					'file_type'     => 'document',
					'language_code' => null,
					'version_role'  => null,
					'source_hash'   => null,
				)
			);
			$version_ids[] = $nullable;
			foreach ( array(
				array( $video, $subtitle, 0 ),
				array( $staging, $subtitle, 0 ),
				array( 0, $subtitle, 0 ),
				array( 0, 0, 0 ),
				array( $video, $staging, $other_id ),
			) as list( $video_ref, $subtitle_ref, $owner ) ) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$bindings,
						array(
							'item_id'                  => $owner,
							'youtube_video_version_id' => $video_ref,
							'subtitle_version_id'      => $subtitle_ref,
							'source_hash'              => hash( 'sha256', 'main-proof-binding' ),
							'date_created'             => '2026-10-06 12:00:00',
							'date_modified'            => '2026-10-06 12:00:00',
						)
					),
					'Main proof exact binding seed failed.'
				);
				$binding_ids[] = (int) $original->insert_id;
			}
			editorial_rehearsal_assert(
				1 === $original->insert(
					$translations,
					array(
						'item_id'           => $item_id,
						'language'          => 'de',
						'type'              => 'document',
						'source_type'       => 'local_file',
						'source_value'      => 'main-proof-document',
						'notes'             => null,
						'original_filename' => null,
					)
				),
				'Main proof legacy seed failed.'
			);
			$legacy_id     = (int) $original->insert_id;
			$document      = $seed(
				$item_id,
				'main-proof-document',
				array(
					'source_type'     => 'local_file',
					'file_type'       => 'document',
					'version_role'    => 'translated_document',
					'language_code'   => 'de',
					'source_metadata' => wp_json_encode( array( 'legacy_translation' => array( 'id' => 'malformed_marker' === $fault ? $legacy_id . 'x' : $legacy_id ) ) ),
				)
			);
			$version_ids[] = $document;
			// As in the item-language fault cases: take the preimage after the
			// idempotent upgrade migration apply() runs first (7119a63a fills the
			// raw-seeded items' NULL localization_source_hash outside reconciliation).
			editorial_rehearsal_assert( true === Free_Library_Migration::run_result(), 'Main proof preimage could not be migrated.' );
			$before        = array();
			foreach ( array(
				$items        => $item_ids,
				$versions     => $version_ids,
				$bindings     => $binding_ids,
				$translations => array( $legacy_id ),
			) as $table => $ids ) {
				foreach ( $ids as $id ) {
					$before[ $table ][ $id ] = editorial_rehearsal_row( $table, $id );
				}
			}
			$db->main_boundary = $boundary;
			$db->main_fault    = $fault;
			$GLOBALS['wpdb']   = $db;
			$report            = Free_Library_Reconciliation::apply( false );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Main proof did not finish on an idle native connection.' );
			$GLOBALS['wpdb'] = $original;
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Main proof observer must remain idle.' );
			if ( 'healthy' === $fault ) {
				editorial_rehearsal_assert( array() === $report['errors'] && 1 === $report['updated']['item_languages'] && 2 === $report['updated']['orphan_versions_quarantined'] && 2 === $report['updated']['caption_binding_item_ids'] && 0 === $report['updated']['legacy_translation_versions_backfilled'], 'Native main-family successful counts were not exact.' );
				editorial_rehearsal_assert( 'de' === editorial_rehearsal_row( $items, $item_id )['language_code'], 'Native item language did not use canonical normalization.' );
				$null_row = editorial_rehearsal_row( $versions, $nullable );
				editorial_rehearsal_assert( null === $null_row['language_code'] && 'main' === $null_row['version_role'] && 'quarantined' === $null_row['readiness_status'] && null === $null_row['source_value'], 'Native invalid-source quarantine changed inherited NULL language or source identity.' );
				foreach ( array( $orphan, $quarantined ) as $id ) {
					$row = editorial_rehearsal_row( $versions, $id );
					editorial_rehearsal_assert( 'quarantined' === $row['readiness_status'] && '0' === (string) $row['provider_managed'] && $before[ $versions ][ $id ]['source_value'] === $row['source_value'], 'Native orphan repair did not retain an unmanaged source.' );
				}
				foreach ( array( $staging, $retired, $pending ) as $id ) {
					editorial_rehearsal_assert( editorial_rehearsal_row( $versions, $id ) === $before[ $versions ][ $id ], 'Native ownerless staging or retired version was changed.' );
				}
				foreach ( array( $item_id, 0, $other_id, 0, $other_id ) as $index => $owner ) {
					$row                 = editorial_rehearsal_row( $bindings, $binding_ids[ $index ] );
					$expected            = $before[ $bindings ][ $binding_ids[ $index ] ];
					$expected['item_id'] = (string) $owner;
					editorial_rehearsal_assert( $expected === $row, 'Native binding repair changed references or video-first ownership.' );
				}
				editorial_rehearsal_assert( editorial_rehearsal_row( $translations, $legacy_id ) === $before[ $translations ][ $legacy_id ] && editorial_rehearsal_row( $versions, $document ) === $before[ $versions ][ $document ], 'Native ID-only replay changed retained legacy provenance.' );
				$item_read    = array_search( 'items', $db->main_reads, true );
				$version_read = array_search( 'versions', $db->main_reads, true );
				editorial_rehearsal_assert( false !== $item_read && false !== $version_read && $item_read < $version_read, 'Native main admission acquired versions before its item collection.' );
				$GLOBALS['wpdb'] = $db;
				$replay          = Free_Library_Reconciliation::apply( false );
				editorial_rehearsal_assert( array() === $replay['errors'] && 0 === $replay['updated']['orphan_versions_quarantined'] && 0 === $replay['updated']['caption_binding_item_ids'] && 0 === $replay['updated']['legacy_translation_versions_backfilled'], 'Native main repair was not replay-safe.' );
				$GLOBALS['wpdb'] = $original;
			} else {
				editorial_rehearsal_assert( array() !== $report['errors'] && 'reconciliation_failed' === $report['errors'][0]['code'] && array() === $report['updated'], 'Native required main failure became success or retained unconfirmed counts.' );
				editorial_rehearsal_assert( 'malformed_marker' === $fault || 1 === $db->main_faults, 'Native main control did not inject exactly one fault.' );
				editorial_rehearsal_assert( ! str_contains( wp_json_encode( $report ), 'Synthetic private' ), 'Native main report exposed its private diagnostic.' );
				foreach ( $before as $table => $rows ) {
					foreach ( $rows as $id => $row ) {
						editorial_rehearsal_assert( editorial_rehearsal_row( $table, $id ) === $row, 'Native main rollback did not retain exact item/version/binding/legacy state.' );
					}
				}
			}
			++$cases;
		} finally {
			$db->main_fault = '';
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
			foreach ( array(
				$bindings     => $binding_ids,
				$translations => array_filter( array( $legacy_id ) ),
				$versions     => $version_ids,
				$items        => $item_ids,
			) as $table => $ids ) {
				foreach ( $ids as $id ) {
					editorial_rehearsal_assert( 1 === $original->delete( $table, array( 'id' => $id ) ), 'Main proof exact synthetic cleanup failed.' );
				}
			}
		}
	}
	return array(
		'cases'                             => $cases,
		'checked_collections'               => true,
		'exact_required_persistence'        => true,
		'independent_rollback_observer'     => true,
		'ownerless_staging_retained'        => true,
		'video_first_binding_compatibility' => true,
		'legacy_id_only_replay_preserved'   => true,
	);
}
// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

/**
 * Prove real document import into a current item and unchanged replay.
 *
 * @param array $users Native fixture principals.
 * @return array Narrow current-target and replay proofs.
 */
function editorial_rehearsal_legacy_translation_healthy_probe( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$translations  = editorial_rehearsal_translation_retirement_table( $original );
	$item_id       = 0;
	$legacy_id     = 0;
	wp_set_current_user( $users['admin'] );
	try {
		editorial_rehearsal_assert( get_current_user_id() === $users['admin'] && false === Free_Library_Transaction_State::is_active( $original ), 'Healthy legacy probe requires the idle native admin connection.' );
		$engines = $original->get_results( $original->prepare( 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s)', $items, $versions, $translations ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $engines ) && 3 === count( $engines ) && '' === $original->last_error, 'Healthy legacy probe native table metadata is unavailable.' );
		$by_table = array_column( $engines, 'ENGINE', 'TABLE_NAME' );
		foreach ( array( $items, $versions, $translations ) as $table ) {
			editorial_rehearsal_assert( isset( $by_table[ $table ] ) && 'InnoDB' === $by_table[ $table ], 'Healthy legacy probe requires native InnoDB tables.' );
		}
		$item_id = editorial_rehearsal_item( 'legacy-healthy-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'public' );
		editorial_rehearsal_assert( false !== $original->update( $items, array( 'youtube_id' => null ), array( 'id' => $item_id ) ) && '' === $original->last_error, 'Healthy legacy probe item projection seed failed.' );
		$item = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert( $item_id > 0 && $item_id === (int) $item['id'] && $users['admin'] === (int) $item['author_id'] && 'publish' === $item['status'] && 'public' === $item['visibility'] && 0 === (int) $item['lms_mode'] && null === $item['youtube_id'] && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $item_id ) ) && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $translations, $item_id ) ), 'Healthy legacy probe current neutral target was not exact and unreferenced.' );
		$data = array(
			'item_id'           => $item_id,
			'language'          => 'English',
			'type'              => 'document',
			'source_type'       => 'local_file',
			'source_value'      => 'legacy-healthy-target-' . $item_id . '.pdf',
			'notes'             => '',
			'is_encrypted'      => 0,
			'original_filename' => 'fixture-healthy-translation.pdf',
		);
		editorial_rehearsal_assert( 1 === $original->insert( $translations, $data ) && '' === $original->last_error, 'Healthy legacy probe native translation seed failed.' );
		$legacy_id = (int) $original->insert_id;
		editorial_rehearsal_assert( $legacy_id > 0, 'Healthy legacy probe translation identity is absent.' );
		$legacy_before = editorial_rehearsal_row( $translations, $legacy_id );
		editorial_rehearsal_assert( $legacy_id === (int) $legacy_before['id'] && $item_id === (int) $legacy_before['item_id'] && 'English' === $legacy_before['language'] && 'document' === $legacy_before['type'] && 'local_file' === $legacy_before['source_type'] && $data['source_value'] === $legacy_before['source_value'] && '' === $legacy_before['notes'] && 0 === (int) $legacy_before['is_encrypted'] && $data['original_filename'] === $legacy_before['original_filename'], 'Healthy legacy probe translation readback changed the seed.' );
		$report = Free_Library_Reconciliation::apply( false );
		editorial_rehearsal_assert( is_array( $report ) && 'apply' === ( $report['mode'] ?? null ) && array() === ( $report['errors'] ?? null ) && 1 === ( $report['updated']['legacy_translation_versions_backfilled'] ?? null ) && $wpdb === $original && false === Free_Library_Transaction_State::is_active( $original ), 'Healthy legacy document import failed its real report or idle proof.' );
		$rows = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d', $versions, $item_id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $original->last_error, 'Healthy legacy document import did not create exactly one native attachment.' );
		$version = $rows[0];
		editorial_rehearsal_assert( (int) $version['id'] > 0 && $item_id === (int) $version['item_id'] && 0 === (int) $version['author_id'] && 0 === (int) $version['provider_managed'] && 0 === (int) $version['is_encrypted'] && 'pdf' === $version['file_type'] && 'translated_document' === $version['version_role'] && 'ready' === $version['readiness_status'] && 'en' === $version['language_code'] && 'original' === $version['timeline_group'] && 'local_file' === $version['source_type'] && $data['source_value'] === $version['source_value'] && hash( 'sha256', 'local_file:' . $data['source_value'] ) === $version['source_hash'] && $data['original_filename'] === $version['original_filename'] && null === $version['source_version_id'], 'Healthy legacy native attachment lost canonical identity or readiness.' );
		$metadata = json_decode( (string) $version['source_metadata'], true );
		$marker   = array(
			'id'           => $legacy_id,
			'source_type'  => 'local_file',
			'source_value' => $data['source_value'],
		);
		editorial_rehearsal_assert( is_array( $metadata ) && ( $metadata['legacy_translation'] ?? null ) === $marker && editorial_rehearsal_row( $translations, $legacy_id ) === $legacy_before, 'Healthy legacy import changed the legacy row or its exact marker.' );
		$replay = Free_Library_Reconciliation::apply( false );
		editorial_rehearsal_assert( is_array( $replay ) && 'apply' === ( $replay['mode'] ?? null ) && array() === ( $replay['errors'] ?? null ) && 0 === ( $replay['updated']['legacy_translation_versions_backfilled'] ?? null ) && 1 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $item_id ) ) && editorial_rehearsal_row( $versions, (int) $version['id'] ) === $version && editorial_rehearsal_row( $translations, $legacy_id ) === $legacy_before && $wpdb === $original && false === Free_Library_Transaction_State::is_active( $original ), 'Healthy legacy replay duplicated or changed the native attachment or retained row.' );
		return array(
			'legacy_import_current_target_verified' => true,
			'legacy_import_replay_preserved'        => true,
		);
	} finally {
		try {
			$cleanup_state = Free_Library_Transaction_State::is_active( $original );
			editorial_rehearsal_assert( in_array( $cleanup_state, array( false, true ), true ), 'Healthy legacy cleanup connection state is unknown.' );
			if ( true === $cleanup_state ) {
				editorial_rehearsal_assert( false !== $original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Healthy legacy cleanup could not establish an idle connection.' );
			}
			$cleanup_ok = true;
			if ( $item_id > 0 ) {
				$ids = $original->get_col( $original->prepare( 'SELECT id FROM %i WHERE item_id = %d', $versions, $item_id ) );
				editorial_rehearsal_assert( is_array( $ids ) && '' === $original->last_error, 'Healthy legacy cleanup native version census failed.' );
				foreach ( $ids as $id ) {
					editorial_rehearsal_assert( is_string( $id ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $id ) && (string) (int) $id === $id, 'Healthy legacy cleanup native version identity is malformed.' );
					$result     = $original->delete(
						$versions,
						array(
							'id'      => (int) $id,
							'item_id' => $item_id,
						)
					);
					$cleanup_ok = 1 === $result && '' === $original->last_error && $cleanup_ok;
				}
				$result     = $original->delete( $items, array( 'id' => $item_id ) );
				$cleanup_ok = 1 === $result && '' === $original->last_error && $cleanup_ok;
			}
			if ( $legacy_id > 0 ) {
				$result     = $original->delete( $translations, array( 'id' => $legacy_id ) );
				$cleanup_ok = 1 === $result && '' === $original->last_error && $cleanup_ok;
			}
			editorial_rehearsal_assert( $cleanup_ok, 'Healthy legacy probe exact synthetic cleanup failed.' );
		} finally {
			$GLOBALS['wpdb'] = $original;
			wp_set_current_user( $previous_user );
		}
	}
}

/**
 * Refuse a pre-existing legacy translation whose synthetic target is absent.
 *
 * @param array $users Native fixture principals.
 * @return array Narrow missing-target refusal proof.
 */
function editorial_rehearsal_legacy_translation_target_probe( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$translations  = editorial_rehearsal_translation_retirement_table( $original );
	$missing       = 0;
	$legacy_id     = 0;
	$target_owned  = false;
	wp_set_current_user( $users['admin'] );
	try {
		editorial_rehearsal_assert( get_current_user_id() === $users['admin'] && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy target probe requires the idle native admin connection.' );
		$engines = $original->get_results( $original->prepare( 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s, %s)', $items, $versions, $translations ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $engines ) && 3 === count( $engines ) && '' === $original->last_error, 'Legacy target probe native table metadata is unavailable.' );
		$by_table = array_column( $engines, 'ENGINE', 'TABLE_NAME' );
		foreach ( array( $items, $versions, $translations ) as $table ) {
			editorial_rehearsal_assert( isset( $by_table[ $table ] ) && 'InnoDB' === $by_table[ $table ], 'Legacy target probe requires native InnoDB tables.' );
		}
		$maximum = $original->get_var( $original->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $items ) );
		editorial_rehearsal_assert( is_string( $maximum ) && 1 === preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $maximum ) && (string) (int) $maximum === $maximum && (int) $maximum <= PHP_INT_MAX - 1000 && '' === $original->last_error, 'Legacy target probe cannot admit a representable synthetic target.' );
		$missing = (int) $maximum + 1000;
		editorial_rehearsal_assert( $missing > 0 && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $missing ) ) && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $missing ) ) && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $translations, $missing ) ), 'Legacy target probe synthetic target is not absent and unreferenced.' );
		$target_owned = true;
		$data         = array(
			'item_id'           => $missing,
			'language'          => 'en',
			'type'              => 'document',
			'source_type'       => 'local_file',
			'source_value'      => 'legacy-target-fixture.pdf',
			'notes'             => '',
			'is_encrypted'      => 0,
			'original_filename' => 'fixture-translation.pdf',
		);
		editorial_rehearsal_assert( 1 === $original->insert( $translations, $data ) && '' === $original->last_error, 'Legacy target probe native translation seed failed.' );
		$legacy_id = (int) $original->insert_id;
		editorial_rehearsal_assert( $legacy_id > 0, 'Legacy target probe translation identity is absent.' );
		$before = editorial_rehearsal_row( $translations, $legacy_id );
		editorial_rehearsal_assert( $legacy_id === (int) $before['id'] && $missing === (int) $before['item_id'] && 'en' === $before['language'] && 'document' === $before['type'] && 'local_file' === $before['source_type'] && $data['source_value'] === $before['source_value'] && '' === $before['notes'] && 0 === (int) $before['is_encrypted'] && $data['original_filename'] === $before['original_filename'], 'Legacy target probe native translation readback changed the seed.' );
		$report = Free_Library_Reconciliation::apply( false );
		editorial_rehearsal_assert( is_array( $report ) && 'apply' === ( $report['mode'] ?? null ) && is_array( $report['errors'] ?? null ) && is_array( $report['updated'] ?? null ) && $wpdb === $original, 'Legacy target probe real apply report or connection is malformed.' );
		$orphan_count = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $missing ) );
		$ready_count  = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND version_role = %s AND readiness_status = %s', $versions, $missing, 'translated_document', 'ready' ) );
		$item_count   = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $missing ) );
		$legacy_after = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $translations, $legacy_id ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error, 'Legacy target probe native translation observation failed.' );
		$retained   = $before === $legacy_after;
		$idle       = false === Free_Library_Transaction_State::is_active( $original );
		$backfilled = $report['updated']['legacy_translation_versions_backfilled'] ?? 0;
		editorial_rehearsal_assert( is_int( $backfilled ) && $backfilled >= 0, 'Legacy target probe backfill counter is malformed.' );
		editorial_rehearsal_assert(
			0 === $orphan_count && 0 === $ready_count && 0 === $item_count && 1 === count( $report['errors'] ) && 'reconciliation_legacy_target_missing' === ( $report['errors'][0]['code'] ?? null ) && 'legacy_translation_target' === ( $report['errors'][0]['stage'] ?? null ) && ( $report['errors'][0]['item_id'] ?? null ) === $missing && array() === $report['updated'] && $retained && $idle,
			sprintf( 'Legacy target refusal: orphan_count=%d ready_count=%d item_count=%d backfilled_count=%d legacy_retained=%d idle=%d', $orphan_count, $ready_count, $item_count, $backfilled, (int) $retained, (int) $idle )
		);
		return array( 'legacy_import_missing_target_refused' => true );
	} finally {
		try {
			$cleanup_state = Free_Library_Transaction_State::is_active( $original );
			editorial_rehearsal_assert( in_array( $cleanup_state, array( false, true ), true ), 'Legacy target probe cleanup connection state is unknown.' );
			if ( true === $cleanup_state ) {
				editorial_rehearsal_assert( false !== $original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy target probe cleanup could not establish an idle connection.' );
			}
			$cleanup_ok = true;
			if ( $target_owned ) {
				$result     = $original->delete( $versions, array( 'item_id' => $missing ) );
				$cleanup_ok = is_int( $result ) && $result >= 0 && '' === $original->last_error && $cleanup_ok;
			}
			if ( $legacy_id > 0 ) {
				$result     = $original->delete( $translations, array( 'id' => $legacy_id ) );
				$cleanup_ok = 1 === $result && '' === $original->last_error && $cleanup_ok;
			}
			editorial_rehearsal_assert( $cleanup_ok, 'Legacy target probe exact synthetic cleanup failed.' );
		} finally {
			$GLOBALS['wpdb'] = $original;
			wp_set_current_user( $previous_user );
		}
	}
}

/**
 * Exercise real local canonical conversion and its required database patch.
 *
 * @param array    $users   Synthetic principals.
 * @param callable $connect Existing native fault connection factory.
 * @return array Bounded local-only persistence evidence.
 */
function editorial_rehearsal_reconciliation_canonical_persistence( array $users, callable $connect ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$translations  = editorial_rehearsal_translation_retirement_table( $original );
	$root          = '/tmp/free-library-reconciliation-' . bin2hex( random_bytes( 6 ) );
	$bytes         = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nSynthetic subtitle.\n";
	editorial_rehearsal_assert( wp_mkdir_p( $root . '/public/free-library' ) && wp_mkdir_p( $root . '/protected' ), 'Canonical reconciliation roots could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Protect only this fresh disposable root.
	editorial_rehearsal_assert( chmod( $root, 0700 ), 'Canonical reconciliation root protection failed.' );
	$root_identity = lstat( $root );
	editorial_rehearsal_assert( is_array( $root_identity ), 'Canonical root identity is unavailable.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact synthetic source inside the owned fixture root.
	editorial_rehearsal_assert( strlen( $bytes ) === file_put_contents( $root . '/public/free-library/source.srt', $bytes ), 'Canonical synthetic source write failed.' );
	$upload_filter  = static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root . '/public';
		$uploads['path']    = $uploads['basedir'];
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/reconciliation';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$private_filter = static function () use ( $root, $original ): string {
		global $wpdb;
		if ( $wpdb instanceof Editorial_Youtube_Reconciliation_WPDB && $wpdb->canonical_recording ) {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Selected canonical filesystem work occurred inside SQL.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent observation of this fixture's exact advisory lock.
			$lock_owner = $original->get_var( $original->prepare( 'SELECT IS_USED_LOCK(%s)', 'free_library_item_storage_' . $wpdb->canonical_item ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Identify only this disposable writer connection.
			$connection_id = $wpdb->get_var( 'SELECT CONNECTION_ID()' );
			editorial_rehearsal_assert( null !== $lock_owner && (string) $lock_owner === (string) $connection_id, 'Selected canonical filesystem work lacks its item advisory lock.' );
			++$wpdb->canonical_io_observations;
		}
		return $root . '/protected';
	};
	$cases          = 0;
	editorial_rehearsal_assert( '' === (string) get_option( 'free_library_google_drive_folder_id', '' ), 'Local reconciliation fixture requires absent provider archive configuration.' );
	wp_set_current_user( $users['admin'] );
	add_filter( 'upload_dir', $upload_filter, 100 );
	add_filter( 'free_library_private_media_root', $private_filter, 100 );
	try {
		foreach ( array( 'existing', 'legacy' ) as $route ) {
			foreach ( array( 'healthy', 'canonical_zero', 'canonical_diagnostic', 'snapshot_metadata', 'snapshot_item_revision', 'completion_chain', 'completion_release' ) as $fault ) {
				$item_id = editorial_rehearsal_item( 'canonical-reconciliation-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
				$original->update( $items, array( 'youtube_id' => null ), array( 'id' => $item_id ) );
				$data = array(
					'item_id'           => $item_id,
					'source_type'       => 'local_file',
					'source_value'      => 'source.srt',
					'is_encrypted'      => 0,
					'original_filename' => 'source.srt',
				);
				if ( 'legacy' === $route ) {
					$data  = array_merge(
						$data,
						array(
							'type'     => 'subtitle',
							'language' => 'English',
							'notes'    => '',
						)
					);
					$table = $translations;
				} else {
					$data  = array_merge(
						$data,
						array(
							'author_id'        => 0,
							'file_type'        => 'text/plain',
							'language_code'    => 'en',
							'version_role'     => 'subtitle',
							'timeline_group'   => 'original',
							'readiness_status' => 'processing',
							'provider_managed' => 0,
							'source_hash'      => hash( 'sha256', 'local_file:source.srt' ),
							'date_created'     => '2026-10-06 12:00:00',
						)
					);
					$table = $versions;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed only the exact disposable owner and local source.
				editorial_rehearsal_assert( 1 === $original->insert( $table, $data ), 'Canonical reconciliation seed failed.' );
				$seed_id                 = (int) $original->insert_id;
				$before                  = editorial_rehearsal_row( $table, $seed_id );
				$db                      = $connect();
				$db->canonical_item      = $item_id;
				$db->fault               = $fault;
				$db->canonical_recording = true;
				if ( in_array( $fault, array( 'completion_chain', 'completion_release' ), true ) ) {
					$completion = 'completion_chain' === $fault ? 1 : 2;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared -- Fixed native session setting on this disposable connection only.
					editorial_rehearsal_assert( 0 === $db->query( 'SET SESSION completion_type = ' . $completion ), 'Selected completion_type setting failed.' );
				}
				if ( in_array( $fault, array( 'snapshot_metadata', 'snapshot_item_revision' ), true ) ) {
					$db->canonical_drift = static function () use ( $original, $items, $versions, $item_id, $fault ): void {
						if ( 'snapshot_metadata' === $fault ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent writer changes this exact synthetic version after conversion.
							$rows = $original->get_results( $original->prepare( 'SELECT id, source_metadata FROM %i WHERE item_id = %d', $versions, $item_id ), ARRAY_A );
							editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $original->last_error, 'Native drift target is not exact.' );
							$metadata                          = json_decode( (string) $rows[0]['source_metadata'], true );
							$metadata                          = is_array( $metadata ) ? $metadata : array();
							$metadata['native_snapshot_drift'] = true;
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Exact synthetic metadata mutation deliberately bypasses the advisory lock, as the REST metadata writer can.
							editorial_rehearsal_assert(
								1 === $original->update(
									$versions,
									array( 'source_metadata' => wp_json_encode( $metadata ) ),
									array(
										'id'      => (int) $rows[0]['id'],
										'item_id' => $item_id,
									)
								),
								'Native metadata drift was not applied.'
							);
						} else {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic item revision drift after conversion and before locking reproof.
							editorial_rehearsal_assert( 1 === $original->query( $original->prepare( 'UPDATE %i SET content_revision = content_revision + 1 WHERE id = %d', $items, $item_id ) ), 'Native item revision drift was not applied.' );
						}
					};
				}
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporarily select the exact disposable native fault connection.
				$GLOBALS['wpdb'] = $db;
				try {
					$report                  = Free_Library_Reconciliation::apply( false );
					$db->canonical_recording = false;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent default-path proof that this exact effect released its advisory lock.
					editorial_rehearsal_assert( null === $original->get_var( $original->prepare( 'SELECT IS_USED_LOCK(%s)', 'free_library_item_storage_' . $item_id ) ) && '' === $original->last_error, 'Canonical effect retained its target advisory lock.' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent observer proves committed native state, not the writer's buffered row.
					$rows    = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d', $versions, $item_id ), ARRAY_A );
					$drifted = in_array( $fault, array( 'snapshot_metadata', 'snapshot_item_revision' ), true );
					editorial_rehearsal_assert( is_array( $rows ) && '' === $original->last_error && ( $drifted ? 0 : 1 ) === $db->canonical_writes && 0 < $db->canonical_io_observations && false === Free_Library_Transaction_State::is_active( $db ), 'Canonical reconciliation lost its observed idle boundary, patch envelope or transaction completion.' );
					$commits = array_filter( $db->commands, static fn( string $command ): bool => str_starts_with( $command, 'COMMIT' ) );
					editorial_rehearsal_assert( $commits && ! array_diff( $commits, array( 'COMMIT AND NO CHAIN NO RELEASE' ) ), 'Native conversion used an implicit chaining/releasing commit.' );
					if ( in_array( $fault, array( 'healthy', 'completion_chain', 'completion_release' ), true ) ) {
						editorial_rehearsal_assert( array() === $report['errors'] && 1 === count( $rows ) && 1 === $report['updated']['subtitles_canonicalized'], 'Healthy canonical reconciliation did not confirm persistence.' );
						$row     = $rows[0];
						$storage = new Free_Library_Local_Storage( false );
						$path    = $storage->get_path( $row['source_value'] );
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspect only the actual synthetic canonical destination.
						editorial_rehearsal_assert( '' !== $path && file_get_contents( $path ) === $bytes && hash( 'sha256', $bytes ) === $row['source_hash'] && 'text/vtt' === $row['file_type'] && 'local_file' === $row['source_type'] && 'ready' === $row['readiness_status'] && null === $row['source_version_id'], 'Canonical source tuple or decoded bytes drifted.' );
						$metadata = json_decode( $row['source_metadata'], true );
						editorial_rehearsal_assert( is_array( $metadata ) && 'source.srt' === $metadata['original_source_value'] && hash( 'sha256', $bytes ) === $metadata['canonical_sha256'], 'Canonical source metadata did not preserve exact provenance.' );
						if ( 'legacy' === $route ) {
							editorial_rehearsal_assert( $seed_id === $metadata['legacy_translation']['id'], 'Canonical legacy identity marker was lost.' );
						}
					} else {
						editorial_rehearsal_assert( 1 === $db->canonical_faults && array() !== $report['errors'] && 0 === $report['updated']['subtitles_canonicalized'] && 1 === count( $rows ) && 'source.srt' === $rows[0]['source_value'] && 'processing' === $rows[0]['readiness_status'] && false === strpos( wp_json_encode( $report ), 'private canonical diagnostic' ), 'Failed canonical effect counted success, lost retained source or leaked a diagnostic.' );
						if ( 'legacy' === $route ) {
							$metadata = json_decode( $rows[0]['source_metadata'], true );
							editorial_rehearsal_assert( 1 === $report['updated']['legacy_translation_versions_backfilled'] && $seed_id === $metadata['legacy_translation']['id'], 'Detached failure lost its confirmed import or retry marker.' );
						}
						if ( 'snapshot_metadata' === $fault ) {
							editorial_rehearsal_assert( true === json_decode( $rows[0]['source_metadata'], true )['native_snapshot_drift'], 'Stale effect overwrote the independent metadata writer.' );
						}
					}
					if ( 'legacy' === $route ) {
						editorial_rehearsal_assert( editorial_rehearsal_row( $translations, $seed_id ) === $before, 'Canonical reconciliation mutated its legacy source.' );
					}
					if ( in_array( $fault, array( 'healthy', 'canonical_zero', 'canonical_diagnostic' ), true ) ) {
						$version_id              = (int) $rows[0]['id'];
						$writes_before           = $db->canonical_writes;
						$db->fault               = '';
						$db->canonical_recording = true;
						$retry                   = Free_Library_Reconciliation::apply( false );
						$db->canonical_recording = false;
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent replay observation for the same retained synthetic identity.
						$replayed             = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d', $versions, $item_id ), ARRAY_A );
						$expected_conversions = 'healthy' === $fault ? 0 : 1;
						editorial_rehearsal_assert( array() === $retry['errors'] && 0 === $retry['updated']['legacy_translation_versions_backfilled'] && $expected_conversions === $retry['updated']['subtitles_canonicalized'] && $writes_before + $expected_conversions === $db->canonical_writes && 1 === count( $replayed ) && $version_id === (int) $replayed[0]['id'] && 'ready' === $replayed[0]['readiness_status'], 'Replay duplicated the retained import, lost its identity or repeated canonical conversion.' );
						if ( 'healthy' === $fault ) {
							editorial_rehearsal_assert( $rows === $replayed, 'Canonical replay changed its durable fields.' );
						}
					}
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Prove retained retry bytes only inside the owned synthetic root.
					editorial_rehearsal_assert( file_get_contents( $root . '/public/free-library/source.srt' ) === $bytes, 'Canonical reconciliation changed its retry source bytes.' );
					++$cases;
				} finally {
					$db->fault               = '';
					$db->canonical_recording = false;
					if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					}
					$db->close();
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original native observer after each case.
					$GLOBALS['wpdb'] = $original;
					// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Remove only this fixture's exact owner and retained legacy row.
					$original->delete( $versions, array( 'item_id' => $item_id ) );
					$original->delete( $translations, array( 'item_id' => $item_id ) );
					$original->delete( $items, array( 'id' => $item_id ) );
					// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
				}
			}
		}
	} finally {
		wp_set_current_user( $previous_user );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		remove_filter( 'free_library_private_media_root', $private_filter, 100 );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Always restore the original native observer.
		$GLOBALS['wpdb'] = $original;
		$current_root    = lstat( $root );
		editorial_rehearsal_assert( is_array( $current_root ) && $root_identity['dev'] === $current_root['dev'] && $root_identity['ino'] === $current_root['ino'] && $root_identity['uid'] === $current_root['uid'] && is_dir( $root ) && ! is_link( $root ) && 0700 === ( $current_root['mode'] & 0777 ), 'Canonical cleanup root identity drifted.' );
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		$count   = 0;
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( ++$count <= 256 && ! $entry->isLink(), 'Canonical cleanup exceeded its owned fixture envelope.' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.WP.AlternativeFunctions.unlink_unlink -- Bounded contents of the fresh private synthetic root only.
			editorial_rehearsal_assert( $entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() ), 'Canonical fixture cleanup failed.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Exact fresh validated synthetic root.
		editorial_rehearsal_assert( rmdir( $root ), 'Canonical fixture root cleanup failed.' );
	}
	return array(
		'cases'                        => $cases,
		'real_local_conversion'        => true,
		'independent_native_readback'  => true,
		'provider_io'                  => false,
		'provider_detachment_verified' => false,
		'local_io_detachment_verified' => true,
		'item_lock_observed'           => true,
		'stale_snapshot_refused'       => true,
		'explicit_completion_verified' => true,
		'retained_import_replay'       => true,
	);
}
