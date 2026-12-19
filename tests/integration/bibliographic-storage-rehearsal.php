<?php
/**
 * Native integration rehearsal for bibliographic storage compatibility.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- This opt-in fixture captures bounded uncached preimages and applies fixed DDL only on its idle disposable database.

/**
 * Opt-in native rehearsal for retired bibliographic storage aliases.
 *
 * The fixture uses only synthetic rows in the fixed disposable database,
 * reports bounded counts and refuses WordPress HTTP requests.
 */

/**
 * Verify the real WordPress connection before the generic bootstrap can run DDL.
 *
 * @return void
 * @throws RuntimeException When the connection is not the fixed idle fixture DB.
 */
function editorial_rehearsal_bibliographic_storage_preflight(): void {
	global $wpdb;

	$GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] = 0;
	add_filter( 'pre_http_request', 'editorial_rehearsal_bibliographic_storage_refuse_http', PHP_INT_MAX );
	// Core installation otherwise probes two permalink URLs over HTTP. This
	// database-only scope selects a deterministic fixture setting before install.
	add_filter( 'pre_option_permalink_structure', 'editorial_rehearsal_bibliographic_storage_install_permalinks', PHP_INT_MAX );
	if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
		$transaction_state_path = '/' . implode(
			'/',
			array( 'fixtures', 'free-library', 'includes', 'core', 'class-free-library-transaction-state.php' )
		);
		if ( ! is_file( $transaction_state_path ) ) {
			throw new RuntimeException( 'Bibliographic storage transaction tracker file is unavailable.' );
		}
		require_once $transaction_state_path;
	}
	editorial_rehearsal_assert( class_exists( 'Free_Library_Transaction_State', false ), 'Bibliographic storage transaction tracker is unavailable.' );
	editorial_rehearsal_assert(
		defined( 'DB_NAME' )
		&& 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) constant( 'DB_NAME' ) ),
		'Bibliographic storage requires the fixed disposable database name.'
	);
	editorial_rehearsal_bibliographic_storage_assert_connection();
}

/**
 * Select the fixture permalink setting during the synthetic core installation.
 *
 * @return string Deterministic setting; no loopback or provider request.
 */
function editorial_rehearsal_bibliographic_storage_install_permalinks(): string {
	return '/%postname%/';
}

/**
 * Refuse and count WordPress HTTP requests for the selected scope.
 *
 * @param mixed $_preempt Previous preemption result, deliberately ignored because this fixture always refuses HTTP.
 * @return WP_Error Finite local refusal result.
 */
function editorial_rehearsal_bibliographic_storage_refuse_http( $_preempt ): WP_Error {
	unset( $_preempt );
	$GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] = (int) ( $GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] ?? 0 ) + 1;
	return new WP_Error( 'fixture_http_forbidden', 'Bibliographic storage scope refuses WordPress HTTP requests.' );
}

/**
 * Verify the selected database, configured host and idle wpdb session.
 *
 * @return void
 * @throws RuntimeException When the actual database connection is unavailable or unsafe.
 */
function editorial_rehearsal_bibliographic_storage_assert_connection(): void {
	global $wpdb;

	editorial_rehearsal_assert( $wpdb instanceof wpdb, 'Bibliographic storage requires the actual WordPress wpdb connection.' );
	editorial_rehearsal_assert(
		defined( 'DB_NAME' )
		&& defined( 'DB_HOST' )
		&& in_array( (string) constant( 'DB_HOST' ), array( 'db', 'db:3306' ), true )
		&& constant( 'DB_NAME' ) === $wpdb->dbname
		&& constant( 'DB_HOST' ) === $wpdb->dbhost
		&& is_object( $wpdb->dbh ),
		'Bibliographic storage database identity could not be verified.'
	);

	$identity = $wpdb->get_row( 'SELECT DATABASE() AS selected_database', ARRAY_A );
	editorial_rehearsal_assert(
		editorial_rehearsal_bibliographic_storage_last_error_is_clear()
		&& is_array( $identity )
		&& constant( 'DB_NAME' ) === (string) ( $identity['selected_database'] ?? '' ),
		'Bibliographic storage requires the selected fixture database connection.'
	);

	editorial_rehearsal_assert(
		false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Bibliographic storage requires an idle WordPress transaction state.'
	);
}

/**
 * Return the fixed retired bibliography column definitions in contract order.
 *
 * @return array<string,string>
 */
function editorial_rehearsal_bibliographic_storage_legacy_columns(): array {
	return array(
		'publisher_name'        => 'TEXT',
		'book_isbn'             => 'VARCHAR(20)',
		'book_publication_date' => 'VARCHAR(50)',
		'book_publisher'        => 'TEXT',
		'book_page_count'       => 'INT(10) UNSIGNED',
		'article_journal'       => 'TEXT',
		'periodical_issn'       => 'VARCHAR(20)',
		'periodical_volume'     => 'VARCHAR(50)',
		'periodical_issue'      => 'VARCHAR(50)',
		'periodical_pages'      => 'VARCHAR(50)',
	);
}

/**
 * Read the current wpdb error field without relying on its initial stub value.
 *
 * @return bool Whether wpdb reports a clear last-error field.
 */
function editorial_rehearsal_bibliographic_storage_last_error_is_clear(): bool {
	global $wpdb;

	$wpdb_properties = get_object_vars( $wpdb );
	return array_key_exists( 'last_error', $wpdb_properties )
		&& is_string( $wpdb_properties['last_error'] )
		&& '' === $wpdb_properties['last_error'];
}

/**
 * Return the canonical fields required by this rehearsal.
 *
 * @return list<string>
 */
function editorial_rehearsal_bibliographic_storage_canonical_columns(): array {
	return array(
		'publisher',
		'container_title',
		'identifier_1',
		'identifier_2',
		'part_detail_1',
		'part_detail_2',
		'extent',
		'date_display',
		'date_end',
		'id',
		'author_id',
		'content_revision',
	);
}

/**
 * Read the complete fixed items-table column map with checked diagnostics.
 *
 * @return array<string,array<string,mixed>>
 * @throws RuntimeException When the schema query fails.
 */
function editorial_rehearsal_bibliographic_storage_columns(): array {
	global $wpdb;

	$table   = editorial_rehearsal_table( 'items' );
	$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
	editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_array( $columns ), 'Bibliographic storage schema proof failed.' );

	$by_name = array();
	foreach ( $columns as $column ) {
		if ( ! is_array( $column ) || ! isset( $column['Field'] ) ) {
			continue;
		}
		$by_name[ (string) $column['Field'] ] = $column;
	}
	return $by_name;
}

/**
 * Prove the required canonical and retired-column schema state.
 *
 * @param bool $legacy_present Whether the ten retired columns must be present.
 * @return void
 * @throws RuntimeException When the schema does not match the expected state.
 */
function editorial_rehearsal_bibliographic_storage_assert_schema( bool $legacy_present ): void {
	$columns = editorial_rehearsal_bibliographic_storage_columns();
	$legacy  = editorial_rehearsal_bibliographic_storage_legacy_columns();
	$missing = array_diff( editorial_rehearsal_bibliographic_storage_canonical_columns(), array_keys( $columns ) );
	editorial_rehearsal_assert( array() === $missing, 'Bibliographic storage canonical schema is incomplete.' );

	$found_legacy = array_values( array_intersect( array_keys( $columns ), array_keys( $legacy ) ) );
	if ( ! $legacy_present ) {
		editorial_rehearsal_assert( array() === $found_legacy, 'Fresh or contracted schema recreated retired bibliography columns.' );
		return;
	}

	editorial_rehearsal_assert( array_keys( $legacy ) === $found_legacy, 'Bibliographic storage historical schema order or membership changed.' );
	foreach ( $legacy as $name => $type ) {
		$column        = $columns[ $name ] ?? null;
		$actual_type   = is_array( $column )
			? strtolower( (string) preg_replace( '/\s+/', ' ', (string) ( $column['Type'] ?? '' ) ) )
			: '';
		$expected_type = strtolower( $type );
		$type_matches  = $actual_type === $expected_type;
		if ( 'int(10) unsigned' === $expected_type ) {
			// MySQL 8 omits legacy integer display widths from SHOW COLUMNS.
			$type_matches = in_array( $actual_type, array( 'int(10) unsigned', 'int unsigned' ), true );
		}
		editorial_rehearsal_assert(
			is_array( $column )
			&& $type_matches
			&& 'YES' === (string) ( $column['Null'] ?? '' )
			&& null === ( $column['Default'] ?? null ),
			'Historical bibliography column definition changed.'
		);
	}
}

/**
 * Read a fixed prepared ordered row set.
 *
 * @param string                $query Fixed SQL using prepared identifiers and values.
 * @param array<int,int|string> $arguments Prepared query arguments.
 * @return array<int,array<string,mixed>>
 * @throws RuntimeException When the query fails.
 */
function editorial_rehearsal_bibliographic_storage_rows( string $query, array $arguments ): array {
	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Call sites pass fixed SQL templates with the matching prepared arguments.
	$rows = $wpdb->get_results( $wpdb->prepare( $query, ...$arguments ), ARRAY_A );
	editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_array( $rows ), 'Bibliographic storage row snapshot failed.' );
	return array_values( $rows );
}

/**
 * Capture complete bounded item, version and author rows plus owned relationships.
 *
 * @param array<int,int> $item_ids Three witnesses plus the optional API item ID.
 * @param int            $author_id Synthetic bibliographic author ID.
 * @param int            $term_id Synthetic type term ID.
 * @return array<string,array<int,array<string,mixed>>>
 * @throws RuntimeException When bounds or row reads fail.
 */
function editorial_rehearsal_bibliographic_storage_snapshot( array $item_ids, int $author_id, int $term_id ): array {
	editorial_rehearsal_assert(
		count( $item_ids ) >= 3
		&& count( $item_ids ) <= 4
		&& count( $item_ids ) === count( array_unique( $item_ids ) ),
		'Bibliographic storage requires its three witnesses and at most one API item.'
	);
	$database          = Free_Library_Database::instance();
	$item_table        = $database->get_table_name( 'items' );
	$version_table     = $database->get_table_name( 'item_versions' );
	$author_table      = $database->get_table_name( 'authors' );
	$author_link_table = $database->get_table_name( 'item_author_relationships' );
	$term_link_table   = $database->get_table_name( 'term_relationships' );
	$term_table        = $database->get_table_name( 'terms' );
	$item_placeholders = implode( ', ', array_fill( 0, count( $item_ids ), '%d' ) );
	$author_args       = array_merge( array( $author_link_table ), $item_ids );
	$term_args         = array_merge( array( $term_link_table ), $item_ids );

	$snapshot            = array(
		'items'                     => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i ORDER BY id ASC LIMIT %d',
			array( $item_table, 5001 )
		),
		'versions'                  => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i ORDER BY item_id ASC, id ASC LIMIT %d',
			array( $version_table, 10001 )
		),
		'authors'                   => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i ORDER BY id ASC LIMIT %d',
			array( $author_table, 10001 )
		),
		'item_author_relationships' => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i WHERE item_id IN (' . $item_placeholders . ') ORDER BY item_id ASC, id ASC',
			$author_args
		),
		'term_relationships'        => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i WHERE item_id IN (' . $item_placeholders . ') ORDER BY item_id ASC, term_id ASC',
			$term_args
		),
		'terms'                     => editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i WHERE term_id = %d ORDER BY term_id ASC',
			array( $term_table, $term_id )
		),
	);
	$related_count       = count( $snapshot['versions'] )
		+ count( $snapshot['authors'] )
		+ count( $snapshot['item_author_relationships'] )
		+ count( $snapshot['term_relationships'] )
		+ count( $snapshot['terms'] );
	$captured_item_ids   = array_map( 'intval', array_column( $snapshot['items'], 'id' ) );
	$captured_author_ids = array_map( 'intval', array_column( $snapshot['authors'], 'id' ) );
	$encoded             = wp_json_encode( $snapshot, JSON_UNESCAPED_SLASHES );
	editorial_rehearsal_assert(
		count( $snapshot['items'] ) <= 5000
		&& $related_count <= 10000
		&& array() === array_diff( $item_ids, $captured_item_ids )
		&& in_array( $author_id, $captured_author_ids, true )
		&& is_string( $encoded )
		&& strlen( $encoded ) <= 8 * 1024 * 1024,
		'Bibliographic storage snapshot exceeded its bounds or omitted an owned identity.'
	);
	return $snapshot;
}

/**
 * Run one fixed DDL statement and verify the actual wpdb result contract.
 *
 * @param string $sql Prepared fixed DDL statement.
 * @return void
 * @throws RuntimeException When the query fails or returns an invalid result.
 */
function editorial_rehearsal_bibliographic_storage_run_ddl( string $sql ): void {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- This fixed native fixture deliberately exercises isolated prepared schema changes.
	$result = $wpdb->query( $sql );
	editorial_rehearsal_assert(
		( true === $result || ( is_int( $result ) && $result >= 0 ) )
		&& editorial_rehearsal_bibliographic_storage_last_error_is_clear(),
		'Bibliographic storage schema statement did not complete cleanly.'
	);
}

/**
 * Return a checked bounded count for the fixed rehearsal table.
 *
 * @param string $table Fixed table name.
 * @return int
 * @throws RuntimeException When the count query fails.
 */
function editorial_rehearsal_bibliographic_storage_table_count( string $table ): int {
	global $wpdb;

	$value = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_numeric( $value ), 'Bibliographic storage table count failed.' );
	return (int) $value;
}

/**
 * Assert an exact finite WordPress input rejection.
 *
 * @param mixed  $result Rejected writer result.
 * @param string $code Expected finite error code.
 * @param string $field Expected finite field address.
 * @return void
 * @throws RuntimeException When the writer does not preserve the current error contract.
 */
function editorial_rehearsal_bibliographic_storage_assert_alias_error( $result, string $code, string $field ): void {
	editorial_rehearsal_assert(
		is_wp_error( $result )
		&& $code === (string) $result->get_error_code()
		&& 400 === editorial_rehearsal_error( $result )['status']
		&& (string) ( $result->get_error_data()['field_path'] ?? '' ) === $field,
		'Bibliographic storage alias input lost its finite admission error.'
	);
}

/**
 * Run one item read while observing every WordPress SQL write statement.
 *
 * @param Free_Library_Item_Read_Service $service The real item read service.
 * @param int                            $item_id Synthetic item to read.
 * @return mixed The read service result.
 * @throws RuntimeException When the item read issues a SQL write.
 */
function editorial_rehearsal_bibliographic_storage_read_without_writes( Free_Library_Item_Read_Service $service, int $item_id ) {
	$write_count = 0;
	$observer    = static function ( string $query ) use ( &$write_count ): string {
		if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|RENAME|LOAD\s+DATA|CALL)\b/i', $query ) ) {
			++$write_count;
		}
		return $query;
	};
	add_filter( 'query', $observer, PHP_INT_MAX );
	try {
		$result = $service->get_item( $item_id );
	} finally {
		remove_filter( 'query', $observer, PHP_INT_MAX );
	}
	editorial_rehearsal_assert( 0 === $write_count, 'Canonical item read issued a SQL write.' );
	return $result;
}

/**
 * Remove only rows created by this scope, including partially returned inserts.
 *
 * @param array<int,int>    $item_ids Returned IDs from this scope's item helpers.
 * @param array<int,string> $item_slugs Unique slugs generated by this scope.
 * @param int               $author_id Returned ID from this scope's author helper.
 * @param string            $author_slug Unique synthetic bibliographic-author slug.
 * @param int               $term_id Returned ID from this scope's type helper.
 * @param string            $term_slug Unique synthetic item-type slug.
 * @return void
 * @throws RuntimeException When bounded cleanup cannot be verified.
 */
function editorial_rehearsal_bibliographic_storage_cleanup(
	array $item_ids,
	array $item_slugs,
	int $author_id,
	string $author_slug,
	int $term_id,
	string $term_slug
): void {
	global $wpdb;

	$database              = Free_Library_Database::instance();
	$item_table            = $database->get_table_name( 'items' );
	$version_table         = $database->get_table_name( 'item_versions' );
	$author_table          = $database->get_table_name( 'authors' );
	$author_link_table     = $database->get_table_name( 'item_author_relationships' );
	$term_link_table       = $database->get_table_name( 'term_relationships' );
	$collection_link_table = $database->get_table_name( 'collection_relationships' );
	$localization_table    = $database->get_table_name( 'item_localizations' );
	$comment_table         = $database->get_table_name( 'comments' );
	$term_table            = $database->get_table_name( 'terms' );

	$item_ids = array_values( array_unique( array_filter( $item_ids, static fn( int $id ): bool => $id > 0 ) ) );

	foreach ( $item_ids as $item_id ) {
		$item_identity = $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE id = %d', $item_table, $item_id ) );
		editorial_rehearsal_assert(
			editorial_rehearsal_bibliographic_storage_last_error_is_clear()
			&& ( null === $item_identity || in_array( (string) $item_identity, $item_slugs, true ) ),
			'Bibliographic storage cleanup item identity changed.'
		);
		if ( null === $item_identity ) {
			continue;
		}
		foreach ( array( $version_table, $author_link_table, $term_link_table, $collection_link_table, $localization_table, $comment_table ) as $table ) {
			$result = $wpdb->delete( $table, array( 'item_id' => $item_id ), array( '%d' ) );
			editorial_rehearsal_assert( false !== $result && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage dependent-row cleanup failed.' );
		}
		$result = $wpdb->delete( $item_table, array( 'id' => $item_id ), array( '%d' ) );
		editorial_rehearsal_assert( false !== $result && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage item cleanup failed.' );
	}

	if ( $author_id > 0 ) {
		$author_identity = $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE id = %d', $author_table, $author_id ) );
		editorial_rehearsal_assert(
			editorial_rehearsal_bibliographic_storage_last_error_is_clear()
			&& ( null === $author_identity || $author_slug === (string) $author_identity ),
			'Bibliographic storage cleanup author identity changed.'
		);
		if ( null !== $author_identity ) {
			$result = $wpdb->delete(
				$author_table,
				array(
					'id'   => $author_id,
					'slug' => $author_slug,
				),
				array( '%d', '%s' )
			);
			editorial_rehearsal_assert( false !== $result && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage author cleanup failed.' );
		}
	}

	if ( $term_id > 0 ) {
		$term_identity = $wpdb->get_row( $wpdb->prepare( 'SELECT taxonomy, slug FROM %i WHERE term_id = %d', $term_table, $term_id ), ARRAY_A );
		editorial_rehearsal_assert(
			editorial_rehearsal_bibliographic_storage_last_error_is_clear()
			&& ( null === $term_identity || ( 'type' === (string) ( $term_identity['taxonomy'] ?? '' ) && (string) ( $term_identity['slug'] ?? '' ) === $term_slug ) ),
			'Bibliographic storage cleanup type identity changed.'
		);
		if ( is_array( $term_identity ) ) {
			$result = $wpdb->delete(
				$term_table,
				array(
					'term_id'  => $term_id,
					'taxonomy' => 'type',
					'slug'     => $term_slug,
				),
				array( '%d', '%s', '%s' )
			);
			editorial_rehearsal_assert( false !== $result && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage type cleanup failed.' );
		}
	}

	$remaining_items = 0;
	foreach ( $item_ids as $item_id ) {
		$remaining = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $item_table, $item_id ) );
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_numeric( $remaining ), 'Bibliographic storage item cleanup verification failed.' );
		$remaining_items += (int) $remaining;
	}
	$remaining_author = $author_id > 0
		? $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND slug = %s', $author_table, $author_id, $author_slug ) )
		: 0;
	editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_numeric( $remaining_author ), 'Bibliographic storage author cleanup verification failed.' );
	$remaining_term = $term_id > 0
		? $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE term_id = %d AND taxonomy = %s AND slug = %s', $term_table, $term_id, 'type', $term_slug ) )
		: 0;
	editorial_rehearsal_assert(
		editorial_rehearsal_bibliographic_storage_last_error_is_clear()
		&& is_numeric( $remaining_term )
		&& 0 === (int) $remaining_items
		&& 0 === (int) $remaining_author
		&& 0 === (int) $remaining_term,
		'Bibliographic storage cleanup did not remove its synthetic identities.'
	);
}

/**
 * Exercise the retired bibliography storage lifecycle on the isolated native DB.
 *
 * @param array<string,int> $users Fixed WordPress fixture principals.
 * @return array<string,int|bool> Finite counts and acceptance booleans.
 * @throws Throwable When any acceptance assertion, real service or cleanup fails.
 */
function editorial_rehearsal_bibliographic_storage( array $users ): array {
	global $wpdb;

	$http_attempts = $GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] ?? null;
	editorial_rehearsal_assert( 0 === $http_attempts, 'Bibliographic storage bootstrap attempted WordPress HTTP.' );
	$previous_user = get_current_user_id();
	$item_ids      = array();
	$author_slug   = 'bibliographic-storage-author-' . bin2hex( random_bytes( 4 ) );
	$term_slug     = 'bibliographic-storage-type-' . bin2hex( random_bytes( 4 ) );
	$item_slugs    = array(
		'bibliographic-storage-a-' . bin2hex( random_bytes( 4 ) ),
		'bibliographic-storage-b-' . bin2hex( random_bytes( 4 ) ),
		'bibliographic-storage-c-' . bin2hex( random_bytes( 4 ) ),
		'bibliographic-storage-api-' . bin2hex( random_bytes( 4 ) ),
	);
	$author_id     = 0;
	$type_id       = 0;
	$report        = array();
	$primary_error = null;

	try {
		editorial_rehearsal_bibliographic_storage_assert_connection();
		editorial_rehearsal_bibliographic_storage_assert_schema( false );

		$terms_table   = editorial_rehearsal_table( 'terms' );
		$existing_type = $wpdb->get_var(
			$wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s LIMIT 1', $terms_table, 'type', $term_slug )
		);
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && null === $existing_type, 'Bibliographic storage synthetic type identity already exists.' );
		$author_table    = editorial_rehearsal_table( 'authors' );
		$existing_author = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s LIMIT 1', $author_table, $author_slug ) );
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && null === $existing_author, 'Bibliographic storage synthetic author identity already exists.' );
		$items_table    = editorial_rehearsal_table( 'items' );
		$existing_items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE slug IN (%s, %s, %s, %s) ORDER BY id ASC',
				$items_table,
				$item_slugs[0],
				$item_slugs[1],
				$item_slugs[2],
				$item_slugs[3]
			),
			ARRAY_A
		);
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_last_error_is_clear() && is_array( $existing_items ) && array() === $existing_items, 'Bibliographic storage synthetic item identity already exists.' );

		$author_id        = editorial_rehearsal_author( 'Bibliographic Storage Witness', $author_slug );
		$canonical_values = array(
			array(
				'publisher'       => 'Canonical publisher A',
				'container_title' => 'Canonical journal A',
				'identifier_1'    => '978-0-00-000001-0',
				'identifier_2'    => null,
				'part_detail_1'   => 'Volume 3',
				'part_detail_2'   => 'Issue 4',
				'extent'          => '17 pages',
				'date_display'    => '1983',
				'date_end'        => null,
			),
			array(
				'publisher'       => null,
				'container_title' => '',
				'identifier_1'    => null,
				'identifier_2'    => '0',
				'part_detail_1'   => '',
				'part_detail_2'   => null,
				'extent'          => '',
				'date_display'    => '',
				'date_end'        => null,
			),
			array(
				'publisher'       => '0',
				'container_title' => null,
				'identifier_1'    => '0',
				'identifier_2'    => '',
				'part_detail_1'   => null,
				'part_detail_2'   => '0',
				'extent'          => '0',
				'date_display'    => null,
				'date_end'        => null,
			),
		);
		foreach ( $canonical_values as $index => $values ) {
			$item_id    = editorial_rehearsal_item( $item_slugs[ $index ], $users['admin'], 'draft', 'private' );
			$item_ids[] = $item_id;
			$updated    = $wpdb->update( $items_table, $values, array( 'id' => $item_id ) );
			editorial_rehearsal_assert( 1 === $updated && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Canonical bibliography witness seed failed.' );
			$current_type_id = editorial_rehearsal_item_type( $item_id, $term_slug );
			if ( 0 === $type_id ) {
				$type_id = $current_type_id;
			} else {
				editorial_rehearsal_assert( $type_id === $current_type_id, 'Bibliographic storage type helper changed the synthetic type identity.' );
			}
			$author_link = $wpdb->insert(
				editorial_rehearsal_table( 'item_author_relationships' ),
				array(
					'item_id'      => $item_id,
					'author_id'    => $author_id,
					'author_role'  => 'author',
					'display_name' => null,
					'sort_order'   => $index,
				)
			);
			editorial_rehearsal_assert( 1 === $author_link && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage author relationship seed failed.' );
		}

		$versions_table = editorial_rehearsal_table( 'item_versions' );
		$version_source = 'https://example.invalid/bibliographic-storage-' . $item_ids[0] . '.pdf';
		$version_insert = $wpdb->insert(
			$versions_table,
			array(
				'item_id'             => $item_ids[0],
				'author_id'           => $users['admin'],
				'file_type'           => 'url',
				'source_type'         => 'url',
				'source_value'        => $version_source,
				'is_encrypted'        => 0,
				'original_filename'   => 'bibliographic-storage.pdf',
				'language_code'       => 'en',
				'variant_label'       => 'Bibliographic storage witness',
				'version_role'        => 'main',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => '{}',
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', $version_source ),
				'date_created'        => '2026-10-14 12:00:00',
			)
		);
		editorial_rehearsal_assert( 1 === $version_insert && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Bibliographic storage canonical version seed failed.' );
		$version_id = (int) $wpdb->insert_id;
		editorial_rehearsal_assert( $version_id > 0, 'Bibliographic storage canonical version identity was not assigned.' );

		$canonical_before      = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		$canonical_item_ids    = array_map( 'intval', array_column( $canonical_before['items'], 'id' ) );
		$canonical_version_ids = array_map( 'intval', array_column( $canonical_before['versions'], 'id' ) );
		$canonical_author_ids  = array_map( 'intval', array_column( $canonical_before['authors'], 'id' ) );
		editorial_rehearsal_assert(
			3 === count( array_intersect( $item_ids, $canonical_item_ids ) )
			&& in_array( $version_id, $canonical_version_ids, true )
			&& in_array( $author_id, $canonical_author_ids, true )
			&& 3 === count( $canonical_before['item_author_relationships'] )
			&& 3 === count( $canonical_before['term_relationships'] )
			&& 1 === count( $canonical_before['terms'] ),
			'Bibliographic storage canonical preimage was incomplete.'
		);

		$legacy_columns = editorial_rehearsal_bibliographic_storage_legacy_columns();
		$alias_values   = array(
			array(
				'publisher_name'        => 'Historical publisher name',
				'book_isbn'             => 'LEGACY-ISBN-001',
				'book_publication_date' => '1901-04-03',
				'book_publisher'        => 'Historical book publisher',
				'book_page_count'       => 37,
				'article_journal'       => 'Historical article journal',
				'periodical_issn'       => '0000-0001',
				'periodical_volume'     => 'Legacy volume 17',
				'periodical_issue'      => 'Legacy issue 4',
				'periodical_pages'      => '3-19',
			),
			array_fill_keys( array_keys( $legacy_columns ), null ),
			array(
				'publisher_name'        => '',
				'book_isbn'             => '',
				'book_publication_date' => '',
				'book_publisher'        => '',
				'book_page_count'       => 0,
				'article_journal'       => '',
				'periodical_issn'       => '',
				'periodical_volume'     => '',
				'periodical_issue'      => '',
				'periodical_pages'      => '',
			),
		);
		editorial_rehearsal_bibliographic_storage_assert_connection();
		$add_columns = array();
		foreach ( $legacy_columns as $name => $type ) {
			$add_columns[] = '`' . $name . '` ' . $type . ' NULL DEFAULT NULL';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Alias definitions come from the fixed internal column map; only the table identifier is variable.
		$add_sql = $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN ' . implode( ', ADD COLUMN ', $add_columns ), $items_table );
		editorial_rehearsal_bibliographic_storage_run_ddl( $add_sql );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_bibliographic_storage_assert_schema( true );

		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Synthetic alias witnesses are bounded to three owned rows.
		foreach ( $alias_values as $index => $values ) {
			$updated = $wpdb->update( $items_table, $values, array( 'id' => $item_ids[ $index ] ) );
			editorial_rehearsal_assert( false !== $updated && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Historical bibliography alias witness update failed.' );
		}
		$expanded_before = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		$migration = Free_Library_Migration::run_result();
		editorial_rehearsal_assert( true === $migration, 'Additive bibliography storage migration did not complete.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_bibliographic_storage_assert_schema( true );
		$expanded_after = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( $expanded_before === $expanded_after, 'Additive migration changed canonical rows or historical bibliography values.' );

		editorial_rehearsal_bibliographic_storage_assert_connection();
		$drop_columns = array();
		foreach ( array_keys( $legacy_columns ) as $name ) {
			$drop_columns[] = 'DROP COLUMN `' . $name . '`';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The dropped identifiers come from the fixed internal column map; only the table identifier is variable.
		$drop_sql = $wpdb->prepare( 'ALTER TABLE %i ' . implode( ', ', $drop_columns ), $items_table );
		editorial_rehearsal_bibliographic_storage_run_ddl( $drop_sql );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_bibliographic_storage_assert_schema( false );
		$contracted_before = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( $canonical_before === $contracted_before, 'Bibliographic contraction changed canonical item, version, author or relationship rows.' );

		editorial_rehearsal_bibliographic_storage_assert_connection();
		$rerun = Free_Library_Migration::run_result();
		editorial_rehearsal_assert( true === $rerun, 'Post-contraction schema builders did not complete.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_bibliographic_storage_assert_schema( false );
		$contracted_after = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( $contracted_before === $contracted_after, 'Post-contraction schema builders recreated aliases or changed retained data.' );

		$read_service = new Free_Library_Item_Read_Service();
		wp_set_current_user( $users['admin'] );
		$read_preimage       = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		$expected_projection = array(
			1 => array(
				'publisher'       => '',
				'container_title' => '',
				'identifier_1'    => '',
				'identifier_2'    => '0',
				'part_detail_1'   => '',
				'part_detail_2'   => '',
				'extent'          => '',
				'date_display'    => '',
				'date_end'        => '',
			),
			2 => array(
				'publisher'       => '0',
				'container_title' => '',
				'identifier_1'    => '0',
				'identifier_2'    => '',
				'part_detail_1'   => '',
				'part_detail_2'   => '0',
				'extent'          => '0',
				'date_display'    => '',
				'date_end'        => '',
			),
		);
		foreach ( $expected_projection as $index => $expected_fields ) {
			$item_id    = $item_ids[ $index ];
			$projection = editorial_rehearsal_bibliographic_storage_read_without_writes( $read_service, $item_id );
			editorial_rehearsal_assert( is_array( $projection ), 'Canonical bibliography read returned an invalid result.' );
			$legacy_in_projection = array_intersect( array_keys( editorial_rehearsal_bibliographic_storage_legacy_columns() ), array_keys( $projection ) );
			$stored_item          = null;
			foreach ( $contracted_after['items'] as $candidate ) {
				if ( (int) ( $candidate['id'] ?? 0 ) === $item_id ) {
					$stored_item = $candidate;
					break;
				}
			}
			editorial_rehearsal_assert(
				(int) ( $projection['id'] ?? 0 ) === $item_id
				&& (int) ( $projection['author_id'] ?? 0 ) === $users['admin']
				&& is_array( $stored_item )
				&& (int) ( $projection['content_revision'] ?? 0 ) === (int) $stored_item['content_revision']
				&& array() === $legacy_in_projection,
				'Canonical bibliography read changed identity or exposed retired fields.'
			);
			foreach ( $expected_fields as $field => $expected ) {
				editorial_rehearsal_assert(
					array_key_exists( $field, $projection ) && $expected === (string) $projection[ $field ],
					'Canonical bibliography read omitted a canonical field, revived a retired value or changed canonical presentation.'
				);
			}
		}
		$read_after = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( $read_preimage === $read_after, 'Canonical bibliography read wrote to retained item, version, author or relationship rows.' );

		$writer      = new Free_Library_Item_Write_Service();
		$api_item_id = 0;
		$api_payload = array(
			// The real writer derives a create slug from title; it has no slug input.
			'title'           => $item_slugs[3],
			'status'          => 'draft',
			'visibility'      => 'private',
			'publisher'       => 'Canonical publisher',
			'container_title' => '',
			'identifier_1'    => '0',
			'identifier_2'    => null,
			'part_detail_1'   => 'Volume 9',
			'part_detail_2'   => '',
			'extent'          => '0',
			'date_display'    => '1983',
		);
		$created     = $writer->create_item( $api_payload );
		editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'Canonical no-media create did not return a new item ID.' );
		$api_item_id = $created;
		$item_ids[]  = $api_item_id;
		$items_table = editorial_rehearsal_table( 'items' );
		$api_row     = editorial_rehearsal_row( $items_table, $api_item_id );
		editorial_rehearsal_assert(
			$users['admin'] === (int) $api_row['author_id']
			&& $item_slugs[3] === (string) $api_row['slug']
			&& 1 === (int) $api_row['content_revision']
			&& '1983' === (string) $api_row['date_display']
			&& 'Canonical publisher' === (string) $api_row['publisher']
			&& '' === (string) $api_row['container_title']
			&& '0' === (string) $api_row['identifier_1']
			&& '' === (string) $api_row['identifier_2']
			&& 'Volume 9' === (string) $api_row['part_detail_1']
			&& '' === (string) $api_row['part_detail_2']
			&& '0' === (string) $api_row['extent'],
			'Canonical no-media create did not retain its supported canonical values.'
		);
		$api_versions = editorial_rehearsal_table( 'item_versions' );
		editorial_rehearsal_assert(
			0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $api_versions, $api_item_id ) )
			&& editorial_rehearsal_bibliographic_storage_last_error_is_clear(),
			'Canonical no-media create unexpectedly wrote a version.'
		);

		$api_before_read = editorial_rehearsal_row( $items_table, $api_item_id );
		$api_read        = editorial_rehearsal_bibliographic_storage_read_without_writes( $read_service, $api_item_id );
		editorial_rehearsal_assert( is_array( $api_read ), 'Canonical no-media read returned an invalid result.' );
		editorial_rehearsal_assert(
			(int) ( $api_read['id'] ?? 0 ) === $api_item_id
			&& (int) ( $api_read['author_id'] ?? 0 ) === $users['admin']
			&& array() === array_intersect( array_keys( $legacy_columns ), array_keys( $api_read ) ),
			'Canonical no-media read changed precision or exposed retired aliases.'
		);
		$api_expected_read = array(
			'publisher'       => 'Canonical publisher',
			'container_title' => '',
			'identifier_1'    => '0',
			'identifier_2'    => '',
			'part_detail_1'   => 'Volume 9',
			'part_detail_2'   => '',
			'extent'          => '0',
			'date_display'    => '1983',
			'date_end'        => '',
		);
		foreach ( $api_expected_read as $field => $expected ) {
			editorial_rehearsal_assert(
				array_key_exists( $field, $api_read ) && $expected === (string) $api_read[ $field ],
				'Canonical no-media read omitted or changed a canonical field.'
			);
		}
		editorial_rehearsal_assert( editorial_rehearsal_row( $items_table, $api_item_id ) === $api_before_read, 'Canonical no-media read changed its stored row.' );

		$update_one = $writer->update_item(
			$api_item_id,
			array(
				'expected_revision' => 1,
				'title'             => 'Bibliographic storage updated blank',
				'publisher'         => null,
				'date_display'      => '',
				'identifier_2'      => '0',
			)
		);
		editorial_rehearsal_assert( $api_item_id === $update_one, 'Canonical no-media update did not retain its current return contract.' );
		$updated_row_one = editorial_rehearsal_row( $items_table, $api_item_id );
		// Full-form NULL is omission and retains the current publisher. Stored
		// NULL preservation is separately proved by the canonical row witnesses.
		editorial_rehearsal_assert(
			2 === (int) $updated_row_one['content_revision']
			&& 'Canonical publisher' === (string) $updated_row_one['publisher']
			&& '' === (string) $updated_row_one['date_display']
			&& '0' === (string) $updated_row_one['identifier_2'],
			'Canonical no-media update changed the established null, blank, zero or revision behavior.'
		);
		$update_two = $writer->update_item(
			$api_item_id,
			array(
				'expected_revision' => 2,
				'title'             => 'Bibliographic storage updated canonical',
				'publisher'         => '0',
				'date_display'      => '1983',
				'container_title'   => null,
				'identifier_1'      => '0',
				'identifier_2'      => '',
				'part_detail_1'     => '',
				'part_detail_2'     => '0',
				'extent'            => '0',
			)
		);
		editorial_rehearsal_assert( $api_item_id === $update_two, 'Canonical no-media second update did not retain its current return contract.' );
		$updated_row_two = editorial_rehearsal_row( $items_table, $api_item_id );
		editorial_rehearsal_assert(
			3 === (int) $updated_row_two['content_revision']
			&& '0' === (string) $updated_row_two['publisher']
			&& '1983' === (string) $updated_row_two['date_display']
			&& '' === (string) $updated_row_two['container_title']
			&& '0' === (string) $updated_row_two['identifier_1']
			&& '' === (string) $updated_row_two['identifier_2']
			&& '' === (string) $updated_row_two['part_detail_1']
			&& '0' === (string) $updated_row_two['part_detail_2']
			&& '0' === (string) $updated_row_two['extent'],
			'Canonical no-media update did not retain its canonical values or monotonic revisions.'
		);
		$api_after_read = editorial_rehearsal_row( $items_table, $api_item_id );
		$updated_read   = editorial_rehearsal_bibliographic_storage_read_without_writes( $read_service, $api_item_id );
		editorial_rehearsal_assert( is_array( $updated_read ), 'Canonical no-media updated read returned an invalid result.' );
		editorial_rehearsal_assert(
			(int) ( $updated_read['id'] ?? 0 ) === $api_item_id
			&& (int) ( $updated_read['author_id'] ?? 0 ) === $users['admin']
			&& 3 === (int) ( $updated_read['content_revision'] ?? 0 )
			&& array() === array_intersect( array_keys( $legacy_columns ), array_keys( $updated_read ) ),
			'Canonical no-media updated read lost values or exposed retired aliases.'
		);
		$updated_expected_read = array(
			'publisher'       => '0',
			'container_title' => '',
			'identifier_1'    => '0',
			'identifier_2'    => '',
			'part_detail_1'   => '',
			'part_detail_2'   => '0',
			'extent'          => '0',
			'date_display'    => '1983',
			'date_end'        => '',
		);
		foreach ( $updated_expected_read as $field => $expected ) {
			editorial_rehearsal_assert(
				array_key_exists( $field, $updated_read ) && $expected === (string) $updated_read[ $field ],
				'Canonical no-media updated read omitted or changed a canonical field.'
			);
		}
		editorial_rehearsal_assert( editorial_rehearsal_row( $items_table, $api_item_id ) === $api_after_read, 'Canonical updated read changed its stored row.' );

		$before_create_alias = array(
			'items'    => editorial_rehearsal_bibliographic_storage_table_count( $items_table ),
			'versions' => editorial_rehearsal_bibliographic_storage_table_count( $api_versions ),
		);
		$rejected_create     = $writer->create_item(
			array(
				'title'     => 'Rejected bibliography alias create',
				'book_isbn' => 'LEGACY-REJECTED',
			)
		);
		editorial_rehearsal_bibliographic_storage_assert_alias_error( $rejected_create, 'rest_legacy_isbn_input', 'book_isbn' );
		editorial_rehearsal_assert(
			array(
				'items'    => editorial_rehearsal_bibliographic_storage_table_count( $items_table ),
				'versions' => editorial_rehearsal_bibliographic_storage_table_count( $api_versions ),
			) === $before_create_alias,
			'Rejected canonical create alias reached persistent writes.'
		);

		$before_update_alias    = editorial_rehearsal_row( $items_table, $api_item_id );
		$before_update_versions = editorial_rehearsal_bibliographic_storage_rows(
			'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC',
			array( $api_versions, $api_item_id )
		);
		$rejected_update        = $writer->update_item(
			$api_item_id,
			array(
				'expected_revision' => 3,
				'publisher_name'    => 'LEGACY-REJECTED',
			)
		);
		editorial_rehearsal_bibliographic_storage_assert_alias_error( $rejected_update, 'rest_legacy_date_publisher_input', 'publisher_name' );
		editorial_rehearsal_assert(
			editorial_rehearsal_row( $items_table, $api_item_id ) === $before_update_alias
			&& editorial_rehearsal_bibliographic_storage_rows(
				'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC',
				array( $api_versions, $api_item_id )
			) === $before_update_versions,
			'Rejected canonical update alias reached persistent writes.'
		);

		$report = array(
			'cases'                               => 6,
			'witness_items'                       => 3,
			'legacy_columns'                      => count( $legacy_columns ),
			'preserved_versions'                  => count( $canonical_before['versions'] ),
			'preserved_authors'                   => count( $canonical_before['authors'] ),
			'fresh_schema_absence'                => true,
			'additive_values_preserved'           => true,
			'contraction_retained_canonical_data' => true,
			'migration_rerun_did_not_recreate'    => true,
			'canonical_read_write_passed'         => true,
			'read_did_not_write'                  => true,
			'alias_rejection_before_write'        => true,
		);
	} catch ( Throwable $error ) {
		$primary_error = $error;
		throw $error;
	} finally {
		try {
			wp_set_current_user( $previous_user );
			editorial_rehearsal_bibliographic_storage_cleanup( $item_ids, $item_slugs, $author_id, $author_slug, $type_id, $term_slug );
		} catch ( Throwable $error ) {
			// Retain the first acceptance failure if cleanup also refuses its proof.
			throw $primary_error instanceof Throwable ? $primary_error : $error;
		} finally {
			remove_filter( 'pre_http_request', 'editorial_rehearsal_bibliographic_storage_refuse_http', PHP_INT_MAX );
		}
	}
	$http_attempts = $GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] ?? null;
	editorial_rehearsal_assert( 0 === $http_attempts, 'Bibliographic storage attempted WordPress HTTP.' );
	$report['http_attempts'] = $http_attempts;
	return $report;
}

/**
 * Assert the server session is idle and, once loaded, the Library tracker agrees.
 *
 * @return void
 * @throws RuntimeException When a transaction remains open.
 */
function editorial_rehearsal_bibliographic_storage_assert_idle(): void {
	global $wpdb;

	editorial_rehearsal_assert(
		false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Bibliographic storage requires an idle Library transaction state.'
	);
}

/**
 * Rehearse canonical item-language storage with complete bounded native censuses.
 *
 * @param array<string,int> $users Existing native fixture principals.
 * @return array<string,int|bool> Finite language-storage acceptance record.
 * @throws Throwable When an actual service, retained-row assertion or cleanup fails.
 */
function editorial_rehearsal_item_language_storage( array $users ): array {
	global $wpdb;

	$previous_user = get_current_user_id();
	$item_ids      = array();
	$author_id     = 0;
	$type_id       = 0;
	$author_slug   = 'item-language-author-' . bin2hex( random_bytes( 4 ) );
	$term_slug     = 'item-language-type-' . bin2hex( random_bytes( 4 ) );
	$item_slugs    = array();
	foreach ( array( 'a', 'b', 'c', 'api' ) as $suffix ) {
		$item_slugs[] = 'item-language-' . $suffix . '-' . bin2hex( random_bytes( 4 ) );
	}
	$primary_error = null;
	$report        = array();
	add_filter( 'pre_http_request', 'editorial_rehearsal_bibliographic_storage_refuse_http', PHP_INT_MAX );
	try {
		editorial_rehearsal_bibliographic_storage_assert_connection();
		editorial_rehearsal_assert( defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) constant( 'DB_NAME' ) ), 'Item-language storage requires the fixed disposable database name.' );
		editorial_rehearsal_assert( 0 === ( $GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] ?? null ), 'Item-language storage inherited an HTTP attempt.' );
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result(), 'Fresh item-language schema builders failed.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		$columns = editorial_rehearsal_bibliographic_storage_columns();
		editorial_rehearsal_assert( isset( $columns['language_code'] ) && ! array_key_exists( 'book_language', $columns ), 'Fresh item-language schema retained the retired physical column.' );
		wp_set_current_user( $users['admin'] );
		$items_table    = editorial_rehearsal_table( 'items' );
		$versions_table = editorial_rehearsal_table( 'item_versions' );
		$terms_table    = editorial_rehearsal_table( 'terms' );
		$authors_table  = editorial_rehearsal_table( 'authors' );
		$existing_type  = $wpdb->get_var( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s LIMIT 1', $terms_table, 'type', $term_slug ) );
		editorial_rehearsal_assert( null === $existing_type && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language synthetic type already exists.' );
		$existing_author = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s LIMIT 1', $authors_table, $author_slug ) );
		editorial_rehearsal_assert( null === $existing_author && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language synthetic author already exists.' );
		foreach ( $item_slugs as $slug ) {
			$present = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s LIMIT 1', $items_table, $slug ) );
			editorial_rehearsal_assert( null === $present && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language synthetic slug already exists.' );
		}
		$author_id       = editorial_rehearsal_author( 'Item Language Witness', $author_slug );
		$language_arrays = array( array( 'DE', 'fr' ), array(), array( 'EN', 'de' ) );
		$opaque_metadata = array();
		foreach ( array( 'FR', 'und', 'en' ) as $index => $code ) {
			$item_id                   = editorial_rehearsal_item( $item_slugs[ $index ], $users['admin'], 'draft', 'private' );
			$item_ids[]                = $item_id;
			$opaque_metadata[ $index ] = array(
				'bibliography_language_codes' => $language_arrays[ $index ],
				'book_language'               => 'opaque extra data',
			);
			$encoded                   = wp_json_encode( $opaque_metadata[ $index ] );
			editorial_rehearsal_assert( is_string( $encoded ), 'Item-language opaque metadata encoding failed.' );
			$updated = $wpdb->update(
				$items_table,
				array(
					'language_code' => $code,
					'extra_data'    => $encoded,
					'item_author'   => 'Item Language Witness',
				),
				array( 'id' => $item_id )
			);
			editorial_rehearsal_assert( false !== $updated && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language witness seed failed.' );
			$current_type = editorial_rehearsal_item_type( $item_id, $term_slug );
			if ( 0 === $type_id ) {
				$type_id = $current_type;
			}
			editorial_rehearsal_assert( $type_id === $current_type, 'Item-language synthetic type identity changed.' );
			$link = $wpdb->insert(
				editorial_rehearsal_table( 'item_author_relationships' ),
				array(
					'item_id'      => $item_id,
					'author_id'    => $author_id,
					'author_role'  => 'author',
					'display_name' => null,
					'sort_order'   => $index,
				)
			);
			editorial_rehearsal_assert( 1 === $link && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language canonical author relation seed failed.' );
		}
		$before_apply = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( array() === $before_apply['versions'] && 3 === count( $before_apply['item_author_relationships'] ), 'Item-language apply requires exactly three author relations and no seeded versions.' );
		$expected_apply = $before_apply;
		foreach ( $expected_apply['items'] as &$row ) {
			if ( (int) $row['id'] === $item_ids[0] ) {
				$row['language_code'] = 'fr';
			}
		}
		unset( $row );
		$applied       = Free_Library_Reconciliation::apply( false );
		$other_updates = $applied['updated'] ?? array();
		unset( $other_updates['item_languages'] );
		editorial_rehearsal_assert( array() === $applied['errors'] && 1 === $applied['updated']['item_languages'] && 0 === array_sum( $other_updates ), 'Absent-column item-language reconciliation changed unexpected families.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id ) === $expected_apply, 'Item-language reconciliation changed fields beyond the one canonical language value.' );

		// Seed NULL version inheritance only after the historical normalization command.
		$version_source = 'https://example.invalid/item-language-storage-' . $item_ids[0] . '.pdf';
		$inserted       = $wpdb->insert(
			$versions_table,
			array(
				'item_id'             => $item_ids[0],
				'author_id'           => $users['admin'],
				'file_type'           => 'url',
				'source_type'         => 'url',
				'source_value'        => $version_source,
				'is_encrypted'        => 0,
				'original_filename'   => 'item-language-storage.pdf',
				'language_code'       => null,
				'variant_label'       => 'Item language witness',
				'version_role'        => 'main',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => '{}',
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', $version_source ),
				'date_created'        => '2026-10-14 12:00:00',
			)
		);
		editorial_rehearsal_assert( 1 === $inserted && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language NULL version witness seed failed.' );
		$version_id = (int) $wpdb->insert_id;
		editorial_rehearsal_assert( $version_id > 0, 'Item-language version identity was not assigned.' );
		$canonical = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_assert( 1 === count( $canonical['versions'] ) && null === $canonical['versions'][0]['language_code'], 'Item-language canonical census omitted the nullable version.' );

		editorial_rehearsal_bibliographic_storage_assert_connection();
		editorial_rehearsal_bibliographic_storage_run_ddl( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN book_language TEXT NULL DEFAULT NULL', $items_table ) );
		foreach ( array( 'German', 'French', null ) as $index => $legacy_value ) {
			$updated = $wpdb->update( $items_table, array( 'book_language' => $legacy_value ), array( 'id' => $item_ids[ $index ] ) );
			editorial_rehearsal_assert( false !== $updated && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Item-language historical value seed failed.' );
		}
		$expanded = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result(), 'Additive item-language migration failed.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id ) === $expanded, 'Additive migration changed canonical data or retained legacy language values.' );
		editorial_rehearsal_bibliographic_storage_assert_connection();
		editorial_rehearsal_bibliographic_storage_run_ddl( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN book_language', $items_table ) );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_assert( editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id ) === $canonical, 'Physical language contraction changed complete retained rows.' );
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result(), 'Post-contraction item-language schema builders failed.' );
		editorial_rehearsal_bibliographic_storage_assert_idle();
		editorial_rehearsal_assert( ! array_key_exists( 'book_language', editorial_rehearsal_bibliographic_storage_columns() ) && editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id ) === $canonical, 'Post-contraction migration recreated the language field or changed retained rows.' );

		$read_service = new Free_Library_Item_Read_Service();
		$read_writes  = 0;
		$observer     = static function ( string $query ) use ( &$read_writes ): string {
			if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|RENAME|LOAD\s+DATA|CALL)\b/i', $query ) ) {
				++$read_writes;
			}
			return $query;
		};
		add_filter( 'query', $observer, PHP_INT_MAX );
		try {
			foreach ( array( 'fr', 'und', 'en' ) as $index => $expected_language ) {
				$projection = editorial_rehearsal_bibliographic_storage_read_without_writes( $read_service, $item_ids[ $index ] );
				editorial_rehearsal_assert(
					is_array( $projection ) && ( $projection['language_code'] ?? null ) === $expected_language
					&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $projection ) )
					&& ( $projection['extra_data'] ?? null ) === $opaque_metadata[ $index ],
					'Canonical item read changed language, opaque metadata or retired scalar alias absence.'
				);
				if ( 0 === $index ) {
					$versions = array_values( array_filter( $projection['versions'], static fn( array $version ): bool => $version_id === (int) $version['id'] ) );
					editorial_rehearsal_assert( 1 === count( $versions ) && array_key_exists( 'language_code', $versions[0] ) && null === $versions[0]['language_code'], 'Public version DTO changed stored NULL language inheritance.' );
				}
			}
			if ( ! class_exists( 'Free_Library_Anonymous_Index_Query_Spec', false ) ) {
				require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-anonymous-index-query-spec.php';
			}
			$index_spec = ( new Free_Library_Anonymous_Index_Query_Spec() )->item_query( 10, 0 );
			editorial_rehearsal_assert( is_string( $index_spec['sql'] ?? null ) && is_array( $index_spec['params'] ?? null ), 'Anonymous index query specification is malformed.' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Execute the actual bounded canonical anonymous-index specification with its own prepared parameters.
			$index_sql = $wpdb->prepare( $index_spec['sql'], ...$index_spec['params'] );
			editorial_rehearsal_assert( is_string( $index_sql ) && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Anonymous index query preparation failed.' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The real query specification was prepared and checked immediately above.
			$index_rows = $wpdb->get_results( $index_sql );
			editorial_rehearsal_assert( is_array( $index_rows ) && count( $index_rows ) <= 10 && editorial_rehearsal_bibliographic_storage_last_error_is_clear(), 'Anonymous index query failed after physical language retirement.' );
			$structure   = ( new ReflectionClass( Free_Library_Structure_Service::class ) )->newInstanceWithoutConstructor();
			$parent_read = ( new ReflectionClass( $structure ) )->getMethod( 'read_hierarchy_item' );
			$parent      = $parent_read->invoke( $structure, $item_ids[0], true );
			editorial_rehearsal_assert( is_object( $parent ) && (int) ( $parent->id ?? 0 ) === $item_ids[0] && 'fr' === ( $parent->language_code ?? null ) && ! property_exists( $parent, 'book_language' ) && ! property_exists( $parent, 'item_book_language' ), 'Physical hierarchy parent query lost canonical identity or language.' );
			$preflight = Free_Library_Reconciliation::preflight( false );
			editorial_rehearsal_assert( array() === $preflight['errors'] && 0 === $preflight['counts']['non_bcp47_item_languages'], 'Post-retirement reconciliation preflight queried a missing language field or reported canonical drift.' );
		} finally {
			remove_filter( 'query', $observer, PHP_INT_MAX );
		}
		editorial_rehearsal_assert( 0 === $read_writes && editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id ) === $canonical, 'Post-retirement reads wrote data or changed NULL version language.' );

		$writer  = new Free_Library_Item_Write_Service();
		$created = $writer->create_item(
			array(
				'title'         => $item_slugs[3],
				'status'        => 'draft',
				'visibility'    => 'private',
				'language_code' => 'DE',
			)
		);
		if ( is_int( $created ) && $created > 0 ) {
			$item_ids[] = $created;
		}
		editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'Canonical item-language writer create failed.' );
		$created_row = editorial_rehearsal_row( $items_table, $created );
		editorial_rehearsal_assert( 'de' === $created_row['language_code'] && 1 === (int) $created_row['content_revision'] && $users['admin'] === (int) $created_row['author_id'] && $item_slugs[3] === $created_row['slug'] && array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $created_row ) ), 'Canonical language create lost normalized code, revision or ownership.' );
		$updated = $writer->update_item(
			$created,
			array(
				'expected_revision' => 1,
				'language_code'     => 'PL',
			)
		);
		editorial_rehearsal_assert( $created === $updated, 'Canonical item-language writer update failed.' );
		$updated_row = editorial_rehearsal_row( $items_table, $created );
		editorial_rehearsal_assert( 'pl' === $updated_row['language_code'] && 2 === (int) $updated_row['content_revision'] && $users['admin'] === (int) $updated_row['author_id'] && array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $updated_row ) ), 'Canonical language update lost normalized code, revision or ownership.' );
		$updated_read = editorial_rehearsal_bibliographic_storage_read_without_writes( $read_service, $created );
		editorial_rehearsal_assert( is_array( $updated_read ) && 'pl' === ( $updated_read['language_code'] ?? null ) && array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $updated_read ) ), 'Canonical writer read revived retired language aliases.' );
		$writer_census          = editorial_rehearsal_bibliographic_storage_snapshot( $item_ids, $author_id, $type_id );
		$writer_census['items'] = array_values( array_filter( $writer_census['items'], static fn( array $row ): bool => $created !== (int) $row['id'] ) );
		foreach ( array( 'item_author_relationships', 'term_relationships' ) as $relation_family ) {
			$writer_census[ $relation_family ] = array_values( array_filter( $writer_census[ $relation_family ], static fn( array $row ): bool => $created !== (int) $row['item_id'] ) );
		}
		editorial_rehearsal_assert( $canonical === $writer_census, 'Canonical language writes changed witness rows, relationships or NULL version inheritance.' );
		$report = array(
			'cases'                           => 5,
			'absent_column_apply'             => true,
			'historical_values_retained'      => true,
			'contraction_preserved_rows'      => true,
			'migration_did_not_recreate'      => true,
			'canonical_read_queries'          => true,
			'read_did_not_write'              => true,
			'opaque_metadata_preserved'       => true,
			'null_version_language_preserved' => true,
			'canonical_writer_language'       => true,
		);
	} catch ( Throwable $error ) {
		$primary_error = $error;
		throw $error;
	} finally {
		try {
			wp_set_current_user( $previous_user );
			editorial_rehearsal_bibliographic_storage_cleanup( $item_ids, $item_slugs, $author_id, $author_slug, $type_id, $term_slug );
		} catch ( Throwable $error ) {
			throw $primary_error instanceof Throwable ? $primary_error : $error;
		} finally {
			remove_filter( 'pre_http_request', 'editorial_rehearsal_bibliographic_storage_refuse_http', PHP_INT_MAX );
		}
	}
	$http_attempts = $GLOBALS['editorial_rehearsal_bibliographic_http_attempts'] ?? null;
	editorial_rehearsal_assert( 0 === $http_attempts, 'Item-language storage attempted WordPress HTTP.' );
	$report['http_attempts'] = $http_attempts;
	return $report;
}
