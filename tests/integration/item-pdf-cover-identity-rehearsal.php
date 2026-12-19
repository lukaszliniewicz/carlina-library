<?php
/**
 * Native SQL proof that PDF cover provenance preserves legacy item markers.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare(strict_types=1);

/**
 * Exercise five bounded PDF cover identity cases in a disposable WordPress DB.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array{positive_retained_markers:bool,all_null_markers:bool,pre_drop_diagnostic_rollback:bool,absent_markers_after_schema_drop:bool,post_drop_diagnostic_rollback:bool,case_flags:array<string,bool>,real_wpdb:bool,provider_io:false,schema_drop:bool,limits:array{pdf_rendered:false,provider_execution:false,production_deployment:false}}
 */
function editorial_rehearsal_item_pdf_cover_identity( array $users ): array {
	global $wpdb;

	$original             = $wpdb;
	$previous_user        = get_current_user_id();
	$previous_last_error  = $original instanceof wpdb ? (string) $original->last_error : '';
	$previous_suppression = $original instanceof wpdb ? (bool) $original->suppress_errors : false;
	$items_table          = '';
	$versions_table       = '';
	$terms_table          = '';
	$relations_table      = '';
	$observer             = null;
	$fault_db             = null;
	$fault_last_error     = '';
	$fault_suppression    = false;
	$root                 = '/tmp/free-library-common-cover-' . bin2hex( random_bytes( 6 ) );
	$root_created         = false;
	$upload_filter        = null;
	$private_filter       = null;
	$http_filter          = null;
	$upload_added         = false;
	$private_added        = false;
	$http_added           = false;
	$schema_dropped       = false;
	$census_captured      = false;
	$options_captured     = false;
	$options_restored     = false;
	$columns_before       = array();
	$pre_items            = array();
	$pre_versions         = array();
	$pre_terms            = array();
	$pre_relations        = array();
	$owned_items          = array();
	$owned_versions       = array();
	$owned_relations      = array();
	$book_type_id         = 0;
	$book_type_created    = false;
	$created_book_type    = null;
	$option_names         = array(
		'free_library_cover_derivative_queue',
		'free_library_periodical_cover_collage_queue',
		'free_library_public_cache_version',
		'cron',
	);
	$option_preimage      = array();
	$case_flags           = array();
	$http_attempts        = 0;
	$bytes                = '';
	$source_cover_hash    = '';

	$read_columns = static function ( wpdb $connection, string $table ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Strict schema preflight is scoped to the runner-owned disposable database.
		$rows = $connection->get_results(
			$connection->prepare(
				'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION',
				DB_NAME,
				$table
			),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && '' === (string) $connection->last_error, 'PDF cover identity column preflight failed.' );
		$columns = array();
		foreach ( $rows as $row ) {
			$columns[ (string) $row['COLUMN_NAME'] ] = $row;
		}
		return $columns;
	};

	$read_rows = static function ( wpdb $connection, string $table, array $order_columns ): array {
		$order_placeholders = implode( ', ', array_fill( 0, count( $order_columns ), '%i' ) );
		$arguments          = array_merge( array( $table ), $order_columns );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded preimage census of the four fixture tables.
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT * FROM %i ORDER BY ' . $order_placeholders . ' LIMIT 10001', ...$arguments ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 10000 && '' === (string) $connection->last_error, 'PDF cover identity census exceeded its bound or failed.' );
		return $rows;
	};

	$read_option = static function ( wpdb $connection, string $name ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the exact raw row, including absence, autoload and option ID.
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT option_id, option_name, option_value, autoload FROM %i WHERE option_name = %s ORDER BY option_id LIMIT 2', $connection->options, $name ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 1 && '' === (string) $connection->last_error, 'PDF cover identity option preimage is ambiguous or unreadable.' );
		if ( empty( $rows ) ) {
			return null;
		}
		return array(
			'option_id'    => (int) $rows[0]['option_id'],
			'option_name'  => (string) $rows[0]['option_name'],
			'option_value' => (string) $rows[0]['option_value'],
			'autoload'     => (string) $rows[0]['autoload'],
		);
	};

	$restore_options = static function ( wpdb $connection ) use ( $option_names, &$option_preimage, $read_option ): void {
		foreach ( $option_names as $name ) {
			$wanted  = $option_preimage[ $name ];
			$current = $read_option( $connection, $name );
			if ( null === $wanted ) {
				if ( null !== $current ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only an option absent from the exact captured preimage.
					$deleted = $connection->delete( $connection->options, array( 'option_name' => $name ), array( '%s' ) );
					editorial_rehearsal_assert( 1 === $deleted, 'PDF cover identity fixture-created option cleanup failed.' );
				}
			} else {
				editorial_rehearsal_assert(
					null !== $current && (int) $current['option_id'] === (int) $wanted['option_id'],
					'A captured PDF cover identity option disappeared or changed ID.'
				);
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the exact captured raw value and autoload flag on its original option row.
				$updated = $connection->update(
					$connection->options,
					array(
						'option_value' => $wanted['option_value'],
						'autoload'     => $wanted['autoload'],
					),
					array(
						'option_id'   => (int) $wanted['option_id'],
						'option_name' => $name,
					),
					array( '%s', '%s' ),
					array( '%d', '%s' )
				);
				editorial_rehearsal_assert( false !== $updated, 'PDF cover identity option preimage update failed.' );
			}
			editorial_rehearsal_assert( $wanted === $read_option( $connection, $name ), 'PDF cover identity option did not return to its exact raw preimage.' );
		}
	};

	$flush_option_caches = static function () use ( $option_names ): void {
		foreach ( $option_names as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	};

	$project_row = static function ( array $row, array $columns ): array {
		$projected = array();
		foreach ( $columns as $column ) {
			if ( array_key_exists( $column, $row ) ) {
				$projected[ $column ] = $row[ $column ];
			}
		}
		return $projected;
	};

	$project_rows = static function ( array $rows, array $columns ) use ( $project_row ): array {
		return array_map( static fn( array $row ): array => $project_row( $row, $columns ), $rows );
	};

	$assert_item_columns = static function ( array $columns, bool $markers_present ): void {
		$expected = array(
			'id'               => array( 'bigint', 'NO' ),
			'content_revision' => array( 'bigint', 'NO' ),
			'thumbnail_path'   => array( 'text', 'YES' ),
			'og_image_path'    => array( 'text', 'YES' ),
			'extra_data'       => array( 'longtext', 'YES' ),
		);
		if ( $markers_present ) {
			$expected['thumbnail_id']        = array( 'bigint', 'YES' );
			$expected['thumbnail_gdrive_id'] = array( 'text', 'YES' );
			$expected['og_thumbnail_id']     = array( 'bigint', 'YES' );
		} else {
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $retired ) {
				editorial_rehearsal_assert( ! isset( $columns[ $retired ] ), 'A retired PDF cover marker column remains after contraction.' );
			}
		}
		foreach ( $expected as $name => $definition ) {
			editorial_rehearsal_assert( isset( $columns[ $name ] ), 'A required PDF cover identity column is missing.' );
			$actual = $columns[ $name ];
			editorial_rehearsal_assert(
				strtolower( (string) $actual['DATA_TYPE'] ) === $definition[0]
				&& strtoupper( (string) $actual['IS_NULLABLE'] ) === $definition[1]
				&& ( 'bigint' !== $definition[0] || 1 === preg_match( '/\Abigint(?:\([0-9]+\))? unsigned\z/i', (string) $actual['COLUMN_TYPE'] ) ),
				'A PDF cover identity canonical or compatibility column definition differs from the supported disposable schema.'
			);
		}
	};

	$read_term = static function ( wpdb $connection, string $table, int $term_id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read back only the one book type seeded or reused by this fixture.
		$row = $connection->get_row( $connection->prepare( 'SELECT * FROM %i WHERE term_id = %d', $table, $term_id ), ARRAY_A );
		editorial_rehearsal_assert( '' === (string) $connection->last_error && ( null === $row || is_array( $row ) ), 'PDF cover identity book type read failed.' );
		return is_array( $row ) ? $row : null;
	};

	try {
		editorial_rehearsal_assert( $original instanceof wpdb, 'PDF cover identity rehearsal requires a bootstrapped WordPress database.' );
		editorial_rehearsal_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'PDF cover identity admin principal is missing.' );
		editorial_rehearsal_assert( defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) DB_NAME ), 'The current database is not the runner-owned disposable database.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm the actual selected database before any write or DDL.
		$active_database = $original->get_var( 'SELECT DATABASE()' );
		editorial_rehearsal_assert( DB_NAME === $active_database && '' === (string) $original->last_error, 'The active database does not match the runner-owned database name.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'PDF cover identity primary connection entered with an active transaction.' );
		editorial_rehearsal_assert(
			function_exists( 'editorial_rehearsal_assert' )
			&& function_exists( 'editorial_rehearsal_item' )
			&& function_exists( 'editorial_rehearsal_item_type' )
			&& function_exists( 'editorial_rehearsal_row' )
			&& function_exists( 'editorial_rehearsal_table' )
			&& function_exists( 'editorial_rehearsal_prepare_child_db' )
			&& function_exists( 'editorial_common_cover_files' )
			&& function_exists( 'editorial_common_cover_cleanup' )
			&& function_exists( 'editorial_common_cover_streams' ),
			'PDF cover identity rehearsal helpers are not loaded.'
		);
		editorial_rehearsal_assert(
			class_exists( Free_Library_Database::class )
			&& class_exists( Free_Library_Item_Write_Service::class )
			&& class_exists( Free_Library_Item_PDF_Cover_Service::class )
			&& class_exists( Free_Library_Transaction_State::class ),
			'PDF cover identity runtime services are not bootstrapped.'
		);

		$items_table     = editorial_rehearsal_table( 'items' );
		$versions_table  = editorial_rehearsal_table( 'item_versions' );
		$terms_table     = editorial_rehearsal_table( 'terms' );
		$relations_table = editorial_rehearsal_table( 'term_relationships' );
		$columns_before  = $read_columns( $original, $items_table );
		$assert_item_columns( $columns_before, true );
		$version_columns = $read_columns( $original, $versions_table );
		foreach ( array( 'id', 'item_id', 'file_type', 'source_type', 'source_value', 'is_encrypted', 'readiness_status', 'source_hash' ) as $required ) {
			editorial_rehearsal_assert( isset( $version_columns[ $required ] ), 'A PDF source fingerprint version column is missing.' );
		}

		$engine_rows   = $original->get_results(
			$original->prepare(
				'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN (%s, %s, %s, %s) ORDER BY TABLE_NAME',
				DB_NAME,
				$items_table,
				$versions_table,
				$terms_table,
				$relations_table
			),
			ARRAY_A
		);
		$engine_tables = array_fill_keys( array( $items_table, $versions_table, $terms_table, $relations_table ), true );
		editorial_rehearsal_assert( is_array( $engine_rows ) && 4 === count( $engine_rows ) && '' === (string) $original->last_error, 'PDF cover identity table engines could not be proven.' );
		foreach ( $engine_rows as $engine_row ) {
			editorial_rehearsal_assert(
				isset( $engine_tables[ $engine_row['TABLE_NAME'] ] ) && 'innodb' === strtolower( (string) $engine_row['ENGINE'] ),
				'A PDF cover identity fixture table is not InnoDB.'
			);
		}

		$pre_items       = $read_rows( $original, $items_table, array( 'id' ) );
		$pre_versions    = $read_rows( $original, $versions_table, array( 'id' ) );
		$pre_terms       = $read_rows( $original, $terms_table, array( 'term_id' ) );
		$pre_relations   = $read_rows( $original, $relations_table, array( 'item_id', 'term_id' ) );
		$census_captured = true;

		$book_rows = $original->get_results(
			$original->prepare( 'SELECT * FROM %i WHERE taxonomy = %s AND slug = %s ORDER BY term_id LIMIT 2', $terms_table, 'type', 'book' ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $book_rows ) && count( $book_rows ) <= 1 && '' === (string) $original->last_error, 'The book type fixture preimage is ambiguous or unreadable.' );
		$book_type_id    = $book_rows ? (int) $book_rows[0]['term_id'] : 0;
		$book_show       = $book_rows ? 1 === (int) $book_rows[0]['show_in_catalogue'] : true;
		$book_subsidiary = $book_rows ? 1 === (int) $book_rows[0]['is_subsidiary'] : false;

		foreach ( $option_names as $name ) {
			$option_preimage[ $name ] = $read_option( $original, $name );
		}
		$options_captured = true;

		$observer    = editorial_rehearsal_prepare_child_db();
		$primary_id  = (int) $original->get_var( 'SELECT CONNECTION_ID()' );
		$observer_id = (int) $observer->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert(
			$primary_id > 0
			&& $observer_id > 0
			&& $primary_id !== $observer_id
			&& '' === (string) $original->last_error
			&& '' === (string) $observer->last_error
			&& false === Free_Library_Transaction_State::is_active( $observer ),
			'PDF cover identity independent observer connection is unavailable.'
		);

		editorial_rehearsal_assert( ! file_exists( $root ), 'PDF cover identity private root unexpectedly exists.' );
		editorial_rehearsal_assert( wp_mkdir_p( $root ), 'PDF cover identity private root could not be created.' );
		$root_created = true;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only the new disposable fixture root.
		editorial_rehearsal_assert( chmod( $root, 0700 ), 'PDF cover identity root protection failed.' );
		editorial_rehearsal_assert( wp_mkdir_p( $root . '/public/free-library/temp' ) && wp_mkdir_p( $root . '/protected' ), 'PDF cover identity media roots could not be created.' );

		$upload_filter  = static function ( array $uploads ) use ( $root ): array {
			$uploads['basedir'] = $root . '/public';
			$uploads['path']    = $uploads['basedir'];
			$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/pdf-cover-identity';
			$uploads['url']     = $uploads['baseurl'];
			$uploads['subdir']  = '';
			$uploads['error']   = false;
			return $uploads;
		};
		$private_filter = static function () use ( $root ): string {
			return $root . '/protected';
		};
		$http_filter    = static function ( $preempt, $args, $url ) use ( &$http_attempts ) {
			unset( $preempt, $args, $url );
			++$http_attempts;
			return new WP_Error( 'editorial_pdf_cover_http_blocked', 'The PDF cover rehearsal blocks all HTTP.' );
		};
		add_filter( 'upload_dir', $upload_filter, 100 );
		$upload_added = true;
		add_filter( 'free_library_private_media_root', $private_filter, 100 );
		$private_added = true;
		add_filter( 'pre_http_request', $http_filter, PHP_INT_MAX, 3 );
		$http_added = true;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the fixed synthetic one-pixel PNG used by this byte-copy proof.
		$bytes    = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
		$png_info = is_string( $bytes ) ? getimagesizefromstring( $bytes ) : false;
		editorial_rehearsal_assert(
			is_string( $bytes )
			&& 68 === strlen( $bytes )
			&& is_array( $png_info )
			&& 'image/png' === ( $png_info['mime'] ?? '' )
			&& 1 === (int) ( $png_info[0] ?? 0 )
			&& 1 === (int) ( $png_info[1] ?? 0 ),
			'PDF cover identity fixed PNG bytes are not a valid one-pixel PNG.'
		);
		$source_cover_hash = hash( 'sha256', $bytes );

		$cases = array(
			'positive'     => array(
				'markers'         => array(
					'thumbnail_id'        => 71,
					'thumbnail_gdrive_id' => 'synthetic-retained-drive-marker',
					'og_thumbnail_id'     => 73,
				),
				'fault'           => false,
				'drop_markers'    => false,
				'markers_retired' => false,
			),
			'null'         => array(
				'markers'         => array(
					'thumbnail_id'        => null,
					'thumbnail_gdrive_id' => null,
					'og_thumbnail_id'     => null,
				),
				'fault'           => false,
				'drop_markers'    => false,
				'markers_retired' => false,
			),
			'fault'        => array(
				'markers'         => array(
					'thumbnail_id'        => 81,
					'thumbnail_gdrive_id' => 'synthetic-retained-drive-cover-marker',
					'og_thumbnail_id'     => 83,
				),
				'fault'           => true,
				'drop_markers'    => false,
				'markers_retired' => false,
			),
			'absent'       => array(
				'markers'         => null,
				'fault'           => false,
				'drop_markers'    => true,
				'markers_retired' => true,
			),
			'absent_fault' => array(
				'markers'         => null,
				'fault'           => true,
				'drop_markers'    => false,
				'markers_retired' => true,
			),
		);

		$storage = new Free_Library_Local_Storage();
		foreach ( $cases as $case_name => $scenario ) {
			if ( $scenario['drop_markers'] ) {
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ) && false === Free_Library_Transaction_State::is_active( $observer ), 'A PDF cover identity connection is active before marker contraction.' );
				$observer->close();
				$observer = null;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Require all sessions to close before exact disposable item-table contraction.
				$other_connections = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB = %s AND ID <> CONNECTION_ID()', DB_NAME ) );
				editorial_rehearsal_assert( is_numeric( $other_connections ) && 0 === (int) $other_connections && '' === (string) $original->last_error, 'Another connection is attached to the disposable PDF cover identity database.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Remove exactly the three legacy marker columns in this runner-owned disposable schema.
				$ddl = $original->query( $original->prepare( 'ALTER TABLE %i DROP COLUMN thumbnail_id, DROP COLUMN thumbnail_gdrive_id, DROP COLUMN og_thumbnail_id', $items_table ) );
				editorial_rehearsal_assert( false !== $ddl && '' === (string) $original->last_error, 'Disposable PDF cover marker columns could not be contracted.' );
				$schema_dropped = true;
				$columns_after  = $read_columns( $original, $items_table );
				$assert_item_columns( $columns_after, false );
				$expected_columns = array_values( array_diff( array_keys( $columns_before ), array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) ) );
				// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both arrays are runtime schema projections with preserved ordinal order.
				editorial_rehearsal_assert( $expected_columns === array_keys( $columns_after ), 'PDF cover contraction changed an item column beyond the three declared markers.' );
				$observer    = editorial_rehearsal_prepare_child_db();
				$primary_id  = (int) $original->get_var( 'SELECT CONNECTION_ID()' );
				$observer_id = (int) $observer->get_var( 'SELECT CONNECTION_ID()' );
				editorial_rehearsal_assert(
					$primary_id > 0
					&& $observer_id > 0
					&& $primary_id !== $observer_id
					&& '' === (string) $original->last_error
					&& '' === (string) $observer->last_error
					&& false === Free_Library_Transaction_State::is_active( $observer ),
					'PDF cover identity observer did not reopen independently after contraction.'
				);
			}

			$suffix                      = bin2hex( random_bytes( 6 ) );
			$item_id                     = editorial_rehearsal_item( 'pdf-cover-identity-' . $case_name . '-' . $suffix, (int) $users['admin'], 'private', 'private' );
			$before                      = editorial_rehearsal_row( $items_table, $item_id );
			$owned_items[ $item_id ]     = $before;
			$type_id                     = editorial_rehearsal_item_type( $item_id, 'book', $book_show, $book_subsidiary );
			$owned_relations[ $item_id ] = $type_id;
			if ( 0 === $book_type_id ) {
				$book_type_id = $type_id;
				$known_term   = false;
				foreach ( $pre_terms as $term_row ) {
					if ( (int) $term_row['term_id'] === $book_type_id ) {
						$known_term = true;
						break;
					}
				}
				$book_type_created = ! $known_term;
				if ( $book_type_created ) {
					$created_book_type = $read_term( $original, $terms_table, $book_type_id );
					editorial_rehearsal_assert( is_array( $created_book_type ), 'The fixture-created book type row could not be captured.' );
				}
			}
			editorial_rehearsal_assert( $type_id === $book_type_id, 'The item helper did not retain the one captured book type.' );

			if ( is_array( $scenario['markers'] ) ) {
				$marker_seed = array_merge(
					array(
						'thumbnail_path' => '',
						'og_image_path'  => '',
						'extra_data'     => wp_json_encode( array( 'pdf_cover_identity_fixture' => $case_name ) ),
					),
					$scenario['markers']
				);
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Set only this newly seeded item's known marker preimage.
				$seeded = $original->update( $items_table, $marker_seed, array( 'id' => $item_id ) );
				editorial_rehearsal_assert( 1 === $seeded && '' === (string) $original->last_error, 'PDF cover identity marker preimage could not be seeded.' );
			}
			$before                  = editorial_rehearsal_row( $items_table, $item_id );
			$owned_items[ $item_id ] = $before;

			$version_source_hash = hash( 'sha256', 'synthetic-source-pdf-' . $suffix );
			$version_data        = array(
				'item_id'          => $item_id,
				'file_type'        => 'pdf',
				'source_type'      => 'google_drive',
				'source_value'     => 'synthetic-drive-pdf-' . $suffix,
				'is_encrypted'     => 1,
				'readiness_status' => 'ready',
				'source_hash'      => $version_source_hash,
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed a local ready source version with a fake locator; no provider is invoked.
			$inserted = $original->insert( $versions_table, $version_data );
			editorial_rehearsal_assert( 1 === $inserted && '' === (string) $original->last_error, 'PDF cover identity source version could not be seeded.' );
			$version_id                    = (int) $original->insert_id;
			$version                       = editorial_rehearsal_row( $versions_table, $version_id );
			$owned_versions[ $version_id ] = $version;
			$source_fingerprint            = Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( $item_id, $version_id, (object) $version );
			editorial_rehearsal_assert( 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $source_fingerprint ), 'PDF cover identity source fingerprint is malformed.' );
			$stage      = 'temp/pdf-cover-identity-' . $case_name . '-' . $suffix . '.png';
			$stage_path = $root . '/public/free-library/' . $stage;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact fresh synthetic stage file under this private fixture root.
			editorial_rehearsal_assert( strlen( $bytes ) === file_put_contents( $stage_path, $bytes, LOCK_EX ), 'PDF cover identity stage could not be written.' );
			$files_before = editorial_common_cover_files( $root );

			$fault_db = null;
			if ( $scenario['fault'] ) {
				$fault_db = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
					/** Exact canonical item table.
					 *
					 * @var string
					 */
					public $identity_items = '';
					/** Exact target item ID.
					 *
					 * @var int
					 */
					public $identity_target = 0;
					/** Number of injected diagnostics.
					 *
					 * @var int
					 */
					public $identity_injected = 0;
					/** Exact normalized row-lock query.
					 *
					 * @var string
					 */
					public $identity_query = '';

					/**
					 * Inject one fixed diagnostic after the exact row-lock read succeeds.
					 *
					 * @param string $query SQL statement.
					 * @return int|bool Native result with the fixed diagnostic applied.
					 */
					public function query( $query ) {
						$result     = parent::query( $query );
						$normalized = preg_replace( '/\s+/', ' ', trim( str_replace( chr( 96 ), '', (string) $query ) ) );
						$pattern    = '/\ASELECT \* FROM ' . preg_quote( $this->identity_items, '/' ) . ' WHERE id = ' . (int) $this->identity_target . ' FOR UPDATE\z/i';
						if ( 0 === $this->identity_injected && 1 === preg_match( $pattern, (string) $normalized ) ) {
							$read_succeeded = 1 === $result && is_array( $this->last_result ) && isset( $this->last_result[0] ) && $this->last_result[0] instanceof stdClass;
							if ( $read_succeeded ) {
								++$this->identity_injected;
								$this->identity_query = (string) $normalized;
								$this->last_error     = 'Synthetic native PDF cover row-lock diagnostic.';
							}
						}
						return $result;
					}
				};
				$fault_db->set_prefix( $original->prefix );
				$fault_db->identity_items  = $items_table;
				$fault_db->identity_target = $item_id;
				$fault_last_error          = (string) $fault_db->last_error;
				$fault_suppression         = (bool) $fault_db->suppress_errors;
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $fault_db ) && '' === $fault_last_error && false === $fault_suppression, 'PDF cover identity fault connection did not begin idle.' );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Route only this fault case through its one-shot native wpdb diagnostic observer.
				$GLOBALS['wpdb'] = $fault_db;
			}

			wp_set_current_user( (int) $users['admin'] );
			$writer  = new Free_Library_Item_Write_Service();
			$payload = array(
				'expected_revision' => (int) $before['content_revision'],
				'extra_data'        => array(
					Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY => array(
						'version_id'   => $version_id,
						'fingerprint'  => $source_fingerprint,
						'cover_sha256' => $source_cover_hash,
					),
				),
				'thumbnail_path'    => $stage,
			);
			ob_start();
			try {
				$result = $writer->update_item(
					$item_id,
					$payload,
					array(
						'operation'          => 'item_pdf_cover',
						'version_id'         => $version_id,
						'source_fingerprint' => $source_fingerprint,
					)
				);
			} finally {
				$output = ob_get_clean();
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Return the writer to the runner-owned connection before observing committed state.
				$GLOBALS['wpdb'] = $original;
				wp_set_current_user( (int) $users['admin'] );
			}

			editorial_rehearsal_assert(
				'' === $output
				&& false === Free_Library_Transaction_State::is_active( $original )
				&& false === Free_Library_Transaction_State::is_active( $observer )
				&& $previous_suppression === (bool) $original->suppress_errors,
				'PDF cover identity write did not close cleanly or changed database error suppression.'
			);
			editorial_rehearsal_assert( 0 === $http_attempts, 'PDF cover identity fixture attempted HTTP/provider I/O.' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently observe only this seeded item and version.
			$after = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $item_id ), ARRAY_A );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recompute provenance from the independently observed committed version row.
			$version_after = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $version_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $after ) && is_array( $version_after ) && '' === (string) $observer->last_error, 'PDF cover identity independent readback failed.' );

			if ( $scenario['fault'] ) {
				$expected_query = 'SELECT * FROM ' . $items_table . ' WHERE id = ' . $item_id . ' FOR UPDATE';
				editorial_rehearsal_assert(
					editorial_rehearsal_error( $result ) === array(
						'error_code' => 'item_pdf_cover_provenance_invalid',
						'status'     => 500,
					)
					&& 1 === $fault_db->identity_injected
					&& $expected_query === $fault_db->identity_query
					&& $before === $after
					&& $version === $version_after
					&& hash_equals( $source_fingerprint, Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( $item_id, $version_id, (object) $version_after ) )
					&& false === Free_Library_Transaction_State::is_active( $fault_db )
					&& false === Free_Library_Transaction_State::is_active( $observer )
					&& $fault_last_error === (string) $fault_db->last_error
					&& $fault_suppression === (bool) $fault_db->suppress_errors,
					'PDF cover identity diagnostic did not retain the exact item/version preimages and close its transaction.'
				);
				$files_after   = editorial_common_cover_files( $root );
				$added_files   = array_diff_assoc( $files_after, $files_before );
				$removed_files = array_diff_assoc( $files_before, $files_after );
				editorial_rehearsal_assert(
					! file_exists( $stage_path )
					&& array( 'public/free-library/' . $stage => $source_cover_hash ) === $removed_files
					&& 1 === count( $added_files )
					&& hash_equals( $source_cover_hash, (string) reset( $added_files ) )
					&& 1 === preg_match( '~\Aprotected/staged-covers/[^/]+\z~D', (string) key( $added_files ) ),
					'PDF cover identity failure did not retain exactly one secured retry after compensating its permanent copy.'
				);
			} else {
				editorial_rehearsal_assert( $item_id === $result, 'PDF cover identity successful write returned the wrong item ID.' );
				$committed_fingerprint = Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( $item_id, $version_id, (object) $version_after );
				$extra                 = json_decode( (string) ( $after['extra_data'] ?? '' ), true );
				$marker                = is_array( $extra ) ? ( $extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ] ?? null ) : null;
				$marker_keys           = is_array( $marker ) ? array_keys( $marker ) : array();
				sort( $marker_keys );
				$stored_identity     = is_array( $marker ) ? (string) ( $marker['cover_identity'] ?? '' ) : '';
				$recomputed_identity = Free_Library_Item_PDF_Cover_Service::cover_identity_fingerprint( $after, $committed_fingerprint );
				editorial_rehearsal_assert(
					(int) $after['content_revision'] === (int) $before['content_revision'] + 1
					&& '' !== (string) $after['thumbnail_path']
					&& '' !== (string) $after['og_image_path']
					&& (int) ( $marker['version_id'] ?? 0 ) === $version_id
					&& hash_equals( $source_fingerprint, $committed_fingerprint )
					&& hash_equals( $committed_fingerprint, (string) ( $marker['fingerprint'] ?? '' ) )
					&& hash_equals( $source_cover_hash, (string) ( $marker['cover_sha256'] ?? '' ) )
					&& array( 'cover_identity', 'cover_sha256', 'fingerprint', 'version_id' ) === $marker_keys
					&& '' !== $stored_identity
					&& hash_equals( $stored_identity, $recomputed_identity ),
					'PDF cover identity success did not retain the exact source and recomputed committed cover identity.'
				);

				if ( $scenario['markers_retired'] ) {
					foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
						editorial_rehearsal_assert( ! array_key_exists( $field, $after ), 'PDF cover identity contracted-schema save recreated a retired marker.' );
					}
				} else {
					foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
						editorial_rehearsal_assert( $before[ $field ] === $after[ $field ], 'PDF cover identity save changed a retained compatibility marker.' );
					}
				}

				$thumbnail_path = $storage->get_path( (string) $after['thumbnail_path'] );
				$og_path        = $storage->get_path( (string) $after['og_image_path'] );
				$thumbnail_hash = is_string( $thumbnail_path ) && is_file( $thumbnail_path ) ? hash_file( 'sha256', $thumbnail_path ) : false;
				$og_hash        = is_string( $og_path ) && is_file( $og_path ) ? hash_file( 'sha256', $og_path ) : false;
				$files_after    = editorial_common_cover_files( $root );
				editorial_rehearsal_assert(
					is_string( $thumbnail_path )
					&& '' !== $thumbnail_path
					&& is_file( $thumbnail_path )
					&& is_string( $thumbnail_hash )
					&& hash_equals( $source_cover_hash, $thumbnail_hash )
					&& is_string( $og_path )
					&& '' !== $og_path
					&& is_file( $og_path )
					&& is_string( $og_hash )
					&& hash_equals( $source_cover_hash, $og_hash )
					&& ! file_exists( $stage_path )
					&& ! array_key_exists( 'public/free-library/' . $stage, $files_after ),
					'PDF cover identity persisted paths do not contain the source bytes or retain the public stage.'
				);
				$owned_items[ $item_id ] = $after;
			}

			editorial_rehearsal_assert( $version === $version_after, 'PDF cover identity save changed its ready source version.' );
			$owned_versions[ $version_id ] = $version_after;
			$case_flags[ $case_name ]      = true;
			if ( $fault_db instanceof wpdb ) {
				$fault_db->close();
				$fault_db = null;
			}
		}

		editorial_rehearsal_assert( 5 === count( $case_flags ) && 0 === $http_attempts, 'PDF cover identity fixed case loop did not complete without HTTP.' );
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrapped WordPress connection before owned cleanup.
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		if ( $fault_db instanceof wpdb ) {
			if ( true === Free_Library_Transaction_State::is_active( $fault_db ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back only this fixture-owned fault transaction.
				$fault_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$fault_db->close();
		}
		if ( $observer instanceof wpdb ) {
			$observer->close();
		}
		if ( $upload_added ) {
			remove_filter( 'upload_dir', $upload_filter, 100 );
		}
		if ( $private_added ) {
			remove_filter( 'free_library_private_media_root', $private_filter, 100 );
		}
		if ( $http_added ) {
			remove_filter( 'pre_http_request', $http_filter, PHP_INT_MAX, 3 );
		}

		try {
			if ( $census_captured ) {
				$cleanup_columns = $schema_dropped ? array_values( array_diff( array_keys( $columns_before ), array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) ) ) : array_keys( $columns_before );
				foreach ( $owned_versions as $version_id => $expected_version ) {
					$current_version = editorial_rehearsal_row( $versions_table, (int) $version_id );
					editorial_rehearsal_assert( $expected_version === $current_version, 'PDF cover identity cleanup refused a changed fixture version row.' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only a seeded version after exact full-row comparison.
					$deleted = $original->delete( $versions_table, array( 'id' => (int) $version_id ), array( '%d' ) );
					editorial_rehearsal_assert( 1 === $deleted, 'PDF cover identity owned version cleanup failed.' );
				}
				foreach ( $owned_items as $item_id => $expected_item ) {
					$current_item = editorial_rehearsal_row( $items_table, (int) $item_id );
					editorial_rehearsal_assert( $project_row( $expected_item, $cleanup_columns ) === $current_item, 'PDF cover identity cleanup refused a changed fixture item row.' );
					if ( isset( $owned_relations[ $item_id ] ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this newly seeded item's exact book-type relationship.
						$relation_deleted = $original->delete(
							$relations_table,
							array(
								'item_id' => (int) $item_id,
								'term_id' => (int) $owned_relations[ $item_id ],
							),
							array( '%d', '%d' )
						);
						editorial_rehearsal_assert( 1 === $relation_deleted, 'PDF cover identity owned type relationship cleanup failed.' );
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only a seeded item after surviving-column projection comparison.
					$deleted = $original->delete( $items_table, array( 'id' => (int) $item_id ), array( '%d' ) );
					editorial_rehearsal_assert( 1 === $deleted, 'PDF cover identity owned item cleanup failed.' );
				}
				if ( $book_type_created && $book_type_id > 0 ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm that only this new fixture type has no remaining relationships.
					$references = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE term_id = %d', $relations_table, $book_type_id ) );
					editorial_rehearsal_assert( '0' === (string) $references && '' === (string) $original->last_error, 'PDF cover identity fixture-created book type still has references.' );
					editorial_rehearsal_assert( $created_book_type === $read_term( $original, $terms_table, $book_type_id ), 'PDF cover identity cleanup refused a changed fixture-created book type.' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only the exact fixture-created book type after full-row comparison.
					$deleted = $original->delete( $terms_table, array( 'term_id' => $book_type_id ), array( '%d' ) );
					editorial_rehearsal_assert( 1 === $deleted, 'PDF cover identity fixture-created book type cleanup failed.' );
				}
				$after_items     = $read_rows( $original, $items_table, array( 'id' ) );
				$after_versions  = $read_rows( $original, $versions_table, array( 'id' ) );
				$after_terms     = $read_rows( $original, $terms_table, array( 'term_id' ) );
				$after_relations = $read_rows( $original, $relations_table, array( 'item_id', 'term_id' ) );
				editorial_rehearsal_assert(
					$project_rows( $pre_items, $cleanup_columns ) === $after_items
					&& $pre_versions === $after_versions
					&& $pre_terms === $after_terms
					&& $pre_relations === $after_relations,
					'PDF cover identity cleanup did not restore the surviving four-table census.'
				);
			}
		} finally {
			try {
				if ( $options_captured ) {
					$restore_options( $original );
					$options_restored = true;
				}
			} finally {
				try {
					if ( $options_restored ) {
						$flush_option_caches();
					}
				} finally {
					try {
						if ( $root_created && is_dir( $root ) ) {
							editorial_rehearsal_assert( 0 === editorial_common_cover_streams( $root ), 'PDF cover identity cleanup found a held file stream.' );
							editorial_common_cover_cleanup( $root );
						}
					} finally {
						$original->last_error = $previous_last_error;
						$original->suppress_errors( $previous_suppression );
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Ensure fixture cleanup leaves the runner on its original wpdb object.
						$GLOBALS['wpdb'] = $original;
						wp_set_current_user( $previous_user );
					}
				}
			}
		}
	}

	editorial_rehearsal_assert( $previous_last_error === (string) $original->last_error && $previous_suppression === (bool) $original->suppress_errors, 'PDF cover identity cleanup did not restore wpdb diagnostics.' );
	// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both operands are runtime identity values; swapping them does not improve safety.
	editorial_rehearsal_assert( true === ( $original === $GLOBALS['wpdb'] && $previous_user === get_current_user_id() ), 'PDF cover identity cleanup did not restore the WordPress principal or connection.' );

	return array(
		'positive_retained_markers'        => $case_flags['positive'],
		'all_null_markers'                 => $case_flags['null'],
		'pre_drop_diagnostic_rollback'     => $case_flags['fault'],
		'absent_markers_after_schema_drop' => $case_flags['absent'],
		'post_drop_diagnostic_rollback'    => $case_flags['absent_fault'],
		'case_flags'                       => $case_flags,
		'real_wpdb'                        => true,
		'provider_io'                      => false,
		'schema_drop'                      => $schema_dropped,
		'limits'                           => array(
			'pdf_rendered'          => false,
			'provider_execution'    => false,
			'production_deployment' => false,
		),
	);
}
