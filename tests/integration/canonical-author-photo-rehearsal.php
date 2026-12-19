<?php
/**
 * Native rehearsal for canonical author-photo persistence on disposable databases.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

/**
 * Prove canonical author-photo persistence and retirement on the disposable
 * editorial database. This function is intentionally not dispatched here.
 *
 * @param array<string,int> $users Existing editorial fixture principals.
 * @return array<string,bool> Bounded case flags with no fixture identifiers.
 * @throws Editorial_Command_Rehearsal_Failure When a native invariant or fixture cleanup fails.
 */
function editorial_rehearsal_canonical_author_photo( array $users ): array {
	global $wpdb;
	$photo_owner = $wpdb;

	editorial_rehearsal_assert( defined( 'ABSPATH' ) && defined( 'FREE_LIBRARY_PLUGIN_DIR' ), 'Author-photo rehearsal requires the installed disposable bootstrap.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-author-service.php';

	$authors_table        = editorial_rehearsal_table( 'authors' );
	$previous_user        = get_current_user_id();
	$previous_suppression = (bool) $wpdb->suppress_errors;
	$previous_error       = (string) $wpdb->last_error;
	$observer             = null;
	$owned_ids            = array();
	$entry_ids            = array();
	$legacy_slug          = '';
	$created_slug         = '';
	$transaction_started  = false;
	$columns_dropped      = false;
	$census_before        = array();
	$failure              = null;
	$results              = array(
		'structured_profile_primary'  => false,
		'caller_transaction_path_cas' => false,
		'stale_preimage_conflict'     => false,
		'retired_marker_column_drop'  => false,
		'photo_snapshot_owner'        => false,
		'photo_write_owner'           => false,
		'photo_write_owner_drift'     => false,
	);

	$read_row = static function ( wpdb $connection, string $table, int $author_id ): array {
		$row = $connection->get_row(
			$connection->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $author_id ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $row ) && '' === (string) $connection->last_error, 'Canonical author row read failed.' );
		return $row;
	};

	$read_census = static function ( wpdb $connection, string $table ): array {
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 10001', $table ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && '' === (string) $connection->last_error && count( $rows ) <= 10000, 'Bounded author-table census failed.' );
		return $rows;
	};

	$project_retired_columns = static function ( array $rows ): array {
		foreach ( $rows as &$row ) {
			foreach ( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) as $column ) {
				unset( $row[ $column ] );
			}
		}
		unset( $row );
		return $rows;
	};

	$read_columns = static function ( wpdb $connection, string $table ): array {
		$rows = $connection->get_results(
			$connection->prepare(
				'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION',
				DB_NAME,
				$table
			),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && '' === (string) $connection->last_error, 'Author column definitions could not be read.' );
		$columns = array();
		foreach ( $rows as $row ) {
			$columns[ (string) $row['COLUMN_NAME'] ] = $row;
		}
		return $columns;
	};

	$assert_schema = static function ( array $columns, bool $markers_present ) use ( $wpdb ): void {
		$mariadb_defaults       = str_contains( $wpdb->db_server_info(), 'MariaDB' );
		$normalize_integer_type = static function ( string $type ): string {
			$type = strtolower( $type );
			if ( 1 === preg_match( '/^bigint(?:\([0-9]+\))?( unsigned)?$/', $type, $matches ) ) {
				return 'bigint' . ( $matches[1] ?? '' );
			}
			return $type;
		};
		$expected               = array(
			'id'              => array( 'bigint(20) unsigned', 'NO', null, 'auto_increment' ),
			'slug'            => array( 'varchar(255)', 'NO', null, '' ),
			'author_type'     => array( 'varchar(20)', 'NO', 'network', '' ),
			'network_user_id' => array( 'bigint(20) unsigned', 'YES', '0', '' ),
			'photo_path'      => array( 'text', 'YES', null, '' ),
			'og_photo_path'   => array( 'text', 'YES', null, '' ),
		);
		if ( $markers_present ) {
			$expected['photo_id']        = array( 'bigint(20) unsigned', 'YES', '0', '' );
			$expected['photo_gdrive_id'] = array( 'text', 'YES', null, '' );
			$expected['og_photo_id']     = array( 'bigint(20) unsigned', 'YES', '0', '' );
		}
		foreach ( $expected as $name => $definition ) {
			editorial_rehearsal_assert( isset( $columns[ $name ] ), 'A required canonical author column is missing.' );
			$actual          = $columns[ $name ];
			$default         = null === $actual['COLUMN_DEFAULT'] ? null : (string) $actual['COLUMN_DEFAULT'];
			$default_matches = $default === $definition[2];
			if ( $mariadb_defaults ) {
				// MariaDB distinguishes SQL NULL from a quoted string default in this metadata field.
				$default_matches = $default_matches
					|| ( null === $definition[2] && 'NULL' === $default )
					|| ( 'network' === $definition[2] && "'network'" === $default );
			}
			editorial_rehearsal_assert(
				$normalize_integer_type( (string) $actual['COLUMN_TYPE'] ) === $normalize_integer_type( $definition[0] )
				&& strtoupper( (string) $actual['IS_NULLABLE'] ) === $definition[1]
				&& $default_matches
				&& strtolower( (string) $actual['EXTRA'] ) === $definition[3],
				'An author column definition differs from the disposable rehearsal schema.'
			);
		}
		if ( ! $markers_present ) {
			foreach ( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) as $retired ) {
				editorial_rehearsal_assert( ! isset( $columns[ $retired ] ), 'A retired marker column remains after contraction.' );
			}
		}
	};

	$normalize = static function ( ReflectionMethod $method, Free_Library_Author_Service $service, wpdb $connection, string $table, int $author_id ): array {
		$read = $connection->get_row( $connection->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $author_id ) );
		editorial_rehearsal_assert( $read instanceof stdClass && '' === (string) $connection->last_error, 'Canonical author normalization input could not be read.' );
		$snapshot = $method->invoke( $service, $read, $author_id );
		editorial_rehearsal_assert(
			is_array( $snapshot )
			&& array( 'id', 'slug', 'author_type', 'network_user_id', 'photo_path', 'og_photo_path' ) === array_keys( $snapshot ),
			'Canonical photo snapshot does not contain exactly its six current fields.'
		);
		return $snapshot;
	};

	$register_owned_id = static function ( $candidate ) use ( &$owned_ids, &$entry_ids ): void {
		$id = is_numeric( $candidate ) ? (int) $candidate : 0;
		editorial_rehearsal_assert( $id > 0 && ! in_array( $id, $entry_ids, true ), 'A fixture author ID is not uniquely owned by this rehearsal.' );
		if ( ! in_array( $id, $owned_ids, true ) ) {
			$owned_ids[] = $id;
		}
	};

	$register_by_slug = static function ( string $slug ) use ( $wpdb, $authors_table, $register_owned_id ): void {
		if ( '' === $slug ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup must discover only the exact unique fixture slug so it can delete that owned ID.
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $authors_table, $slug ) );
		editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Fixture author ownership lookup failed.' );
		if ( null !== $id && '' !== (string) $id ) {
			$register_owned_id( $id );
		}
	};

	try {
		editorial_rehearsal_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'Editorial admin principal is missing.' );
		editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) DB_NAME ), 'The current database is not the runner-owned disposable database.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Primary connection entered the rehearsal with an active transaction.' );
		$results['structured_profile_primary'] = editorial_rehearsal_author_primary_names( $users );

		$observer = editorial_rehearsal_prepare_child_db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The rehearsal proves that the observer uses a distinct native connection.
		$primary_connection_id = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The rehearsal proves that the observer uses a distinct native connection.
		$observer_connection_id = (int) $observer->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert(
			'' === (string) $wpdb->last_error
			&& '' === (string) $observer->last_error
			&& $primary_connection_id > 0
			&& $observer_connection_id > 0
			&& $primary_connection_id !== $observer_connection_id,
			'Independent native observer connection could not be established.'
		);
		$census_before = $read_census( $wpdb, $authors_table );
		$entry_ids     = array_map( 'intval', array_column( $census_before, 'id' ) );
		$assert_schema( $read_columns( $wpdb, $authors_table ), true );
		wp_set_current_user( (int) $users['admin'] );

		editorial_rehearsal_assert( defined( 'FREE_LIBRARY_PLUGIN_DIR' ), 'The mounted Free Library plugin path is unavailable.' );
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-author-service.php';
		editorial_rehearsal_assert( class_exists( Free_Library_Author_Service::class ), 'The mounted author service could not be loaded.' );
		$service          = new Free_Library_Author_Service();
		$normalize_method = new ReflectionMethod( $service, 'normalize_photo_snapshot' );
		$snapshot_method  = new ReflectionMethod( $service, 'read_photo_snapshot' );
		$persist_method   = new ReflectionMethod( $service, 'persist_photo_tuple' );
		$prepare_method   = new ReflectionMethod( $service, 'prepare_and_persist_primary_author' );

		$legacy_suffix = bin2hex( random_bytes( 5 ) );
		$legacy_name   = 'Canonical Photo Legacy ' . $legacy_suffix;
		$legacy_slug   = 'canonical-photo-legacy-' . $legacy_suffix;
		$legacy_id     = editorial_rehearsal_author( $legacy_name, $legacy_slug, 'custom', 0 );
		$register_owned_id( $legacy_id );
		$legacy_gdrive_marker = 'legacy-marker-' . $legacy_suffix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed the exact legacy marker preimage that this native retirement rehearsal must preserve.
		$seeded = $wpdb->update(
			$authors_table,
			array(
				'network_user_id' => null,
				'photo_path'      => 'rehearsal/primary-before-' . $legacy_suffix,
				'og_photo_path'   => null,
				'photo_id'        => 12345,
				'photo_gdrive_id' => $legacy_gdrive_marker,
				'og_photo_id'     => 23456,
			),
			array( 'id' => $legacy_id )
		);
		editorial_rehearsal_assert( 1 === $seeded && '' === (string) $wpdb->last_error, 'Legacy author preimage could not be seeded.' );
		$before_row = $read_row( $wpdb, $authors_table, $legacy_id );
		editorial_rehearsal_assert(
			(int) $before_row['photo_id'] > 0
			&& $legacy_gdrive_marker === (string) $before_row['photo_gdrive_id']
			&& (int) $before_row['og_photo_id'] > 0
			&& null === $before_row['network_user_id']
			&& null === $before_row['og_photo_path'],
			'Legacy marker or nullable canonical preimage was not retained.'
		);
		$before = $normalize( $normalize_method, $service, $wpdb, $authors_table, $legacy_id );
		editorial_rehearsal_assert( array( 'id', 'slug', 'author_type', 'network_user_id', 'photo_path', 'og_photo_path' ) === array_keys( $before ), 'Initial photo snapshot contains a retired marker alias.' );
		$updates      = array(
			'photo_path'    => 'rehearsal/primary-after-' . $legacy_suffix,
			'og_photo_path' => 'rehearsal/og-after-' . $legacy_suffix,
		);
		$owner_census = $read_census( $photo_owner, $authors_table );
		foreach ( array( 'snapshot_before', 'write_before', 'write_during' ) as $owner_point ) {
			$owner_suppression   = $photo_owner->suppress_errors;
			$foreign_suppression = $observer->suppress_errors;
			$owner_queries       = $photo_owner->num_queries;
			$foreign_queries     = $observer->num_queries;
			$owner_faults        = 0;
			$owner_filter        = static function ( string $query ) use ( $photo_owner, $observer, $authors_table, &$owner_faults ): string {
				if ( ( $GLOBALS['wpdb'] ?? null ) === $photo_owner && str_starts_with( $query, 'UPDATE `' . $authors_table . '` SET ' ) ) {
					++$owner_faults;
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace only the global during the captured actor's actual native write.
					$GLOBALS['wpdb'] = $observer;
				}
				return $query;
			};
			$owner_updates       = array(
				'photo_path'    => 'rehearsal/captured-primary-' . $legacy_suffix,
				'og_photo_path' => 'rehearsal/captured-original-' . $legacy_suffix,
			);
			try {
				if ( 'write_during' === $owner_point ) {
					add_filter( 'query', $owner_filter, PHP_INT_MAX );
				} else {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The explicitly passed original owner must refuse before touching this foreign connection.
					$wpdb = $observer;
				}
				$owner_result = 'snapshot_before' === $owner_point
					? $snapshot_method->invoke( $service, $photo_owner, $authors_table, $legacy_id )
					: $persist_method->invoke( $service, $photo_owner, $authors_table, $legacy_id, $before, $owner_updates );
			} finally {
				remove_filter( 'query', $owner_filter, PHP_INT_MAX );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original before independent images and every following native case.
				$wpdb = $photo_owner;
			}
			$owner_wrote = 'write_during' === $owner_point;
			editorial_rehearsal_assert(
				$owner_result instanceof WP_Error
				&& ( 'snapshot_before' === $owner_point ? 'rest_author_photo_state_unavailable' : 'rest_author_photo_save_failed' ) === $owner_result->get_error_code()
				&& ( 'snapshot_before' === $owner_point ? 'The author photo state could not be checked.' : 'The author photo could not be saved.' ) === $owner_result->get_error_message()
				&& array( 'status' => 'snapshot_before' === $owner_point ? 503 : 500 ) === $owner_result->get_error_data()
				&& $owner_suppression === $photo_owner->suppress_errors && $foreign_suppression === $observer->suppress_errors
				&& $foreign_queries === $observer->num_queries && $owner_queries + ( $owner_wrote ? 1 : 0 ) === $photo_owner->num_queries
				&& ( $owner_wrote ? 1 : 0 ) === $owner_faults && ( ! $owner_wrote || 1 === $photo_owner->rows_affected ),
				'Photo owner refusal lost its fixed error, original-handle acknowledgement or zero foreign operations: ' . $owner_point
			);
			$owner_expected = $owner_census;
			if ( $owner_wrote ) {
				foreach ( $owner_expected as &$owner_row ) {
					if ( (int) $owner_row['id'] === $legacy_id ) {
						$owner_row['photo_path']    = $owner_updates['photo_path'];
						$owner_row['og_photo_path'] = $owner_updates['og_photo_path'];
					}
				}
				unset( $owner_row );
			}
			editorial_rehearsal_assert( $owner_expected === $read_census( $photo_owner, $authors_table ) && $owner_expected === $read_census( $observer, $authors_table ), 'Photo owner refusal changed unexpected complete author data.' );
			if ( $owner_wrote ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore only the two fields on this fixture-owned row, then reprove the entire census independently.
				$owner_reset = $photo_owner->update(
					$authors_table,
					array(
						'photo_path'    => $before_row['photo_path'],
						'og_photo_path' => $before_row['og_photo_path'],
					),
					array( 'id' => $legacy_id )
				);
				editorial_rehearsal_assert( 1 === $owner_reset && '' === $photo_owner->last_error, 'Photo owner case could not restore its exact two-field preimage.' );
			}
			editorial_rehearsal_assert( $owner_census === $read_census( $photo_owner, $authors_table ) && $owner_census === $read_census( $observer, $authors_table ) && false === Free_Library_Transaction_State::is_active( $photo_owner ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Photo owner proof failed cleanup or changed transaction ownership.' );
			$owner_key = match ( $owner_point ) {
				'snapshot_before' => 'photo_snapshot_owner',
				'write_before' => 'photo_write_owner',
				default => 'photo_write_owner_drift',
			};
			$results[ $owner_key ] = true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This case must exercise a caller-owned native transaction.
		$start               = $wpdb->query( 'START TRANSACTION' );
		$transaction_started = false !== $start;
		editorial_rehearsal_assert( $transaction_started && true === Free_Library_Transaction_State::is_active( $wpdb ), 'Caller-owned author transaction could not be started.' );
		$suppression_before_cas = (bool) $wpdb->suppress_errors;
		$persisted              = $persist_method->invoke( $service, $photo_owner, $authors_table, $legacy_id, $before, $updates );
		editorial_rehearsal_assert( true === $persisted, 'Caller-transaction path CAS did not succeed.' );
		editorial_rehearsal_assert( $suppression_before_cas === (bool) $wpdb->suppress_errors, 'Successful path CAS changed error suppression.' );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $wpdb ), 'Path CAS completed the caller-owned transaction.' );
		$case1_expected                  = $before_row;
		$case1_expected['photo_path']    = $updates['photo_path'];
		$case1_expected['og_photo_path'] = $updates['og_photo_path'];
		editorial_rehearsal_assert( $case1_expected === $read_row( $wpdb, $authors_table, $legacy_id ), 'Path CAS changed a field outside the two canonical paths.' );
		editorial_rehearsal_assert( $before_row === $read_row( $observer, $authors_table, $legacy_id ), 'Independent observer saw an uncommitted author-photo write.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This case explicitly rolls back its caller-owned native transaction.
		$rollback = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		if ( false !== $rollback && '' === (string) $wpdb->last_error ) {
			$transaction_started = false;
		}
		editorial_rehearsal_assert( false !== $rollback && '' === (string) $wpdb->last_error, 'Caller rollback failed after path CAS.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Caller rollback left a transaction active.' );
		editorial_rehearsal_assert( $before_row === $read_row( $wpdb, $authors_table, $legacy_id ), 'Caller rollback did not restore the complete author preimage.' );
		editorial_rehearsal_assert( $before_row === $read_row( $observer, $authors_table, $legacy_id ), 'Independent observer did not see the rolled-back author preimage.' );
		$results['caller_transaction_path_cas'] = true;

		$stale_before = $normalize( $normalize_method, $service, $wpdb, $authors_table, $legacy_id );
		$winner_path  = 'rehearsal/observer-winner-' . $legacy_suffix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A separate connection must commit the stale-preimage winner.
		$winner_result = $observer->update( $authors_table, array( 'photo_path' => $winner_path ), array( 'id' => $legacy_id ) );
		editorial_rehearsal_assert( 1 === $winner_result && '' === (string) $observer->last_error, 'Independent stale-preimage writer did not commit.' );
		$winner_row = $read_row( $observer, $authors_table, $legacy_id );
		editorial_rehearsal_assert( $winner_path === (string) $winner_row['photo_path'], 'Independent stale-preimage writer did not persist its winner.' );
		$suppression_before_conflict = (bool) $wpdb->suppress_errors;
		$conflict                    = $persist_method->invoke( $service, $photo_owner, $authors_table, $legacy_id, $stale_before, $updates );
		editorial_rehearsal_assert(
			is_wp_error( $conflict )
			&& 'rest_author_photo_conflict' === $conflict->get_error_code()
			&& 'The author photo changed while it was being saved.' === $conflict->get_error_message()
			&& array( 'status' => 409 ) === $conflict->get_error_data(),
			'Stale path preimage did not retain the exact author-photo conflict.'
		);
		editorial_rehearsal_assert( $suppression_before_conflict === (bool) $wpdb->suppress_errors, 'Conflict path CAS changed error suppression.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Stale path conflict left a transaction active.' );
		$case2_expected               = $before_row;
		$case2_expected['photo_path'] = $winner_path;
		editorial_rehearsal_assert( $case2_expected === $read_row( $wpdb, $authors_table, $legacy_id ), 'Stale path CAS overwrote the winner or changed identity, OG path, or markers.' );
		editorial_rehearsal_assert( $case2_expected === $read_row( $observer, $authors_table, $legacy_id ), 'Independent observer saw a changed field beyond the committed winner path.' );
		$results['stale_preimage_conflict'] = true;

		$assert_schema( $read_columns( $wpdb, $authors_table ), true );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Primary connection is active before author-table contraction.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $observer ), 'Observer connection is active before author-table contraction.' );
		$observer->close();
		$observer = null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The disposable DDL gate requires a fresh native connection census.
		$other_connections = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE DB = %s AND ID <> CONNECTION_ID()',
				DB_NAME
			)
		);
		editorial_rehearsal_assert( is_numeric( $other_connections ) && 0 === (int) $other_connections && '' === (string) $wpdb->last_error, 'Another connection is attached to the disposable rehearsal database.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- This irreversible DDL is confined to the runner-verified disposable author table.
		$ddl = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN photo_id, DROP COLUMN photo_gdrive_id, DROP COLUMN og_photo_id', $authors_table ) );
		editorial_rehearsal_assert( false !== $ddl && '' === (string) $wpdb->last_error, 'Disposable author marker columns could not be contracted.' );
		$columns_dropped = true;
		$assert_schema( $read_columns( $wpdb, $authors_table ), false );
		$observer = editorial_rehearsal_prepare_child_db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The rehearsal re-establishes independent native visibility after DDL.
		$contracted_primary_id = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The rehearsal re-establishes independent native visibility after DDL.
		$contracted_observer_id = (int) $observer->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert(
			'' === (string) $wpdb->last_error
			&& '' === (string) $observer->last_error
			&& $contracted_primary_id > 0
			&& $contracted_observer_id > 0
			&& $contracted_primary_id !== $contracted_observer_id,
			'Independent observer could not be reopened after schema contraction.'
		);

		$created_suffix = bin2hex( random_bytes( 5 ) );
		$created_name   = 'Canonical Rehearsal Person ' . $created_suffix;
		$created_slug   = sanitize_title( $created_name );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm this unique fixture slug before the metadata-only insert.
		$slug_count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE slug = %s', $authors_table, $created_slug ) );
		editorial_rehearsal_assert( '0' === (string) $slug_count && '' === (string) $wpdb->last_error, 'Unique metadata-only author slug is already present.' );
		$create_context = $prepare_method->invoke(
			$service,
			array(
				'name'          => $created_name,
				'type'          => 'custom',
				'entity_type'   => 'person',
				'is_structured' => false,
			)
		);
		$register_by_slug( $created_slug );
		editorial_rehearsal_assert( is_array( $create_context ), 'Metadata-only custom author create failed after marker-column removal.' );
		$created_id = (int) ( $create_context['author_id'] ?? 0 );
		$register_owned_id( $created_id );
		editorial_rehearsal_assert( 0 < $created_id, 'Contracted-schema create did not return a positive primary ID.' );
		$created_row = $read_row( $observer, $authors_table, $created_id );
		editorial_rehearsal_assert(
			'custom' === (string) $created_row['author_type']
			&& 'person' === (string) $created_row['entity_type']
			&& '' === (string) $created_row['photo_path']
			&& '' === (string) $created_row['og_photo_path']
			&& ! array_key_exists( 'photo_id', $created_row )
			&& ! array_key_exists( 'photo_gdrive_id', $created_row )
			&& ! array_key_exists( 'og_photo_id', $created_row ),
			'Metadata-only custom author did not persist explicit empty canonical paths without marker columns.'
		);
		$created_before       = $normalize( $normalize_method, $service, $observer, $authors_table, $created_id );
		$created_updates      = array(
			'photo_path'    => 'rehearsal/contracted-primary-' . $created_suffix,
			'og_photo_path' => 'rehearsal/contracted-og-' . $created_suffix,
		);
		$contracted_persisted = $persist_method->invoke( $service, $photo_owner, $authors_table, $created_id, $created_before, $created_updates );
		editorial_rehearsal_assert( true === $contracted_persisted, 'Canonical path CAS failed after marker-column removal.' );
		$created_after = $read_row( $observer, $authors_table, $created_id );
		editorial_rehearsal_assert(
			$created_updates['photo_path'] === (string) $created_after['photo_path']
			&& $created_updates['og_photo_path'] === (string) $created_after['og_photo_path']
			&& 'custom' === (string) $created_after['author_type']
			&& 'person' === (string) $created_after['entity_type']
			&& ! array_key_exists( 'photo_id', $created_after )
			&& ! array_key_exists( 'photo_gdrive_id', $created_after )
			&& ! array_key_exists( 'og_photo_id', $created_after ),
			'Contracted-schema path CAS changed identity or required a retired marker column.'
		);
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Contracted-schema photo rehearsal left a transaction active.' );
		$results['retired_marker_column_drop'] = true;
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		try {
			$register_by_slug( $legacy_slug );
			$register_by_slug( $created_slug );
		} catch ( Throwable $cleanup_error ) {
			if ( null === $failure ) {
				$failure = $cleanup_error;
			}
		}
		if ( $transaction_started ) {
			try {
				$state = Free_Library_Transaction_State::is_active( $wpdb );
				if ( false !== $state ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Close only the fixture-owned caller transaction during cleanup.
					$rolled_back = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					if ( false === $rolled_back || '' !== (string) $wpdb->last_error || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
						throw new Editorial_Command_Rehearsal_Failure( 'Fixture caller transaction could not be closed.' );
					}
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		foreach ( $owned_ids as $owned_id ) {
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup deletes only an ID registered as owned by this fixture.
				$deleted = $wpdb->delete( $authors_table, array( 'id' => $owned_id ), array( '%d' ) );
				if ( 1 !== $deleted || '' !== (string) $wpdb->last_error ) {
					throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned author row could not be removed.' );
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		try {
			$census_connection = $observer instanceof wpdb ? $observer : $wpdb;
			$census_after      = $read_census( $census_connection, $authors_table );
			$expected_census   = $columns_dropped ? $project_retired_columns( $census_before ) : $census_before;
			$actual_census     = $columns_dropped ? $project_retired_columns( $census_after ) : $census_after;
			if ( $expected_census !== $actual_census ) {
				throw new Editorial_Command_Rehearsal_Failure( 'Author-table row census changed outside the fixture-owned rows and retired columns.' );
			}
		} catch ( Throwable $cleanup_error ) {
			if ( null === $failure ) {
				$failure = $cleanup_error;
			}
		}
		if ( $observer instanceof wpdb ) {
			$observer->close();
		}
		wp_set_current_user( $previous_user );
		$wpdb->suppress_errors( $previous_suppression );
		$wpdb->last_error = $previous_error;
	}

	if ( null !== $failure ) {
		throw $failure;
	}
	return $results;
}

/**
 * Prove structured author names are composed from the currently locked profile.
 *
 * @param array<string,int> $users Existing editorial fixture principals.
 * @return bool True after every bounded primary-write case passes.
 * @throws Editorial_Command_Rehearsal_Failure When a native author invariant fails.
 */
function editorial_rehearsal_author_primary_names( array $users ): bool {
	global $wpdb;
	$authors_table        = editorial_rehearsal_table( 'authors' );
	$previous_user        = get_current_user_id();
	$previous_suppression = (bool) $wpdb->suppress_errors;
	$previous_error       = (string) $wpdb->last_error;
	$observer             = null;
	$observer_suppression = false;
	$observer_error       = '';
	$owned_ids            = array();
	$owned_options        = array();
	$registered_filters   = array();
	$census_before        = null;
	$fixture_transaction  = false;
	$failure              = null;

	$read_row = static function ( wpdb $connection, int $author_id ) use ( $authors_table ): array {
		$row = $connection->get_row(
			$connection->prepare( 'SELECT * FROM %i WHERE id = %d', $authors_table, $author_id ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $row ) && '' === (string) $connection->last_error, 'Structured author row read failed.' );
		return $row;
	};

	$read_census = static function ( wpdb $connection ) use ( $authors_table ): array {
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 10001', $authors_table ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $rows ) && '' === (string) $connection->last_error && count( $rows ) <= 10000, 'Structured author census failed.' );
		return $rows;
	};

	$read_option = static function ( wpdb $connection, string $option_name ): ?string {
		$value = $connection->get_var(
			$connection->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $connection->options, $option_name )
		);
		editorial_rehearsal_assert( '' === (string) $connection->last_error, 'Structured author sentinel read failed.' );
		return null === $value ? null : (string) $value;
	};

	$read_mapping_count = static function ( wpdb $connection, int $user_id ) use ( $authors_table ): int {
		$count = $connection->get_var(
			$connection->prepare( 'SELECT COUNT(*) FROM %i WHERE network_user_id = %d', $authors_table, $user_id )
		);
		editorial_rehearsal_assert( is_numeric( $count ) && '' === (string) $connection->last_error, 'Structured author user mapping read failed.' );
		return (int) $count;
	};

	$assert_success = static function ( $result, int $author_id, array $row ): void {
		editorial_rehearsal_assert(
			is_array( $result )
			&& array( 'id', 'slug' ) === array_keys( $result )
			&& ( $result['id'] ?? null ) === $author_id
			&& is_string( $result['slug'] ?? null )
			&& (string) $row['slug'] === $result['slug'],
			'Structured author save did not retain the exact identity result.'
		);
	};

	$assert_components = static function ( array $row, string $name, array $components ): void {
		editorial_rehearsal_assert( $name === (string) $row['name'], 'Structured author name composition was incorrect.' );
		foreach ( $components as $field => $expected ) {
			editorial_rehearsal_assert( array_key_exists( $field, $row ) && $expected === $row[ $field ], 'Structured author component persistence was incorrect.' );
		}
	};

	$assert_finite_error = static function ( $result, int $status ): void {
		$data = is_wp_error( $result ) ? $result->get_error_data() : null;
		editorial_rehearsal_assert(
			is_wp_error( $result )
			&& 1 === preg_match( '/\Arest_(?:network_)?author_[a-z0-9_]+\z/D', (string) $result->get_error_code() )
			&& is_array( $data )
			&& (int) ( $data['status'] ?? 0 ) === $status,
			'Structured author save did not return a finite error.'
		);
	};

	$seed = static function ( string $label, string $type = 'custom', int $user_id = 0, bool $structured = true, array $component_overrides = array() ) use ( $wpdb, $authors_table, &$owned_ids, $read_row ): array {
		$suffix      = bin2hex( random_bytes( 5 ) );
		$slug        = 'structured-primary-' . $label . '-' . $suffix;
		$author_id   = editorial_rehearsal_author( 'Ada Lovelace', $slug, $type, $user_id );
		$owned_ids[] = $author_id;
		$components  = array_merge(
			array(
				'honorific_prefix' => '',
				'first_name'       => 'Ada',
				'middle_name'      => '',
				'last_name_prefix' => '',
				'last_name'        => 'Lovelace',
				'honorific_suffix' => '',
			),
			$component_overrides
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed only the exact author row owned by this native fixture.
		$seeded = $wpdb->update(
			$authors_table,
			array_merge(
				array(
					'entity_type'   => 'person',
					'is_structured' => $structured ? 1 : 0,
				),
				$components
			),
			array( 'id' => $author_id ),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
		editorial_rehearsal_assert( 1 === $seeded && '' === (string) $wpdb->last_error, 'Structured author preimage could not be seeded.' );
		return array(
			'id'         => $author_id,
			'slug'       => $slug,
			'components' => $components,
			'row'        => $read_row( $wpdb, $author_id ),
		);
	};

	$matches_id = static function ( string $query, int $author_id ): bool {
		return 1 === preg_match( "/\\bWHERE\\s+`?id`?\\s*=\\s*(?:'{$author_id}'|{$author_id})(?:\\s|$)/i", $query );
	};

	$matches_lock_select = static function ( string $query, int $author_id ) use ( $authors_table, $matches_id ): bool {
		return 1 === preg_match( '/\A\s*SELECT\b/i', $query )
			&& false !== stripos( $query, $authors_table )
			&& false !== stripos( $query, 'FOR UPDATE' )
			&& $matches_id( $query, $author_id );
	};

	$matches_author_update = static function ( string $query, int $author_id ) use ( $authors_table, $matches_id ): bool {
		return 1 === preg_match( '/\A\s*UPDATE\b/i', $query )
			&& false !== stripos( $query, $authors_table )
			&& $matches_id( $query, $author_id );
	};

	try {
		editorial_rehearsal_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'Structured author fixture admin is missing.' );
		editorial_rehearsal_assert( isset( $users['race'] ) && (int) $users['race'] > 0, 'Structured author fixture race principal is missing.' );
		editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) DB_NAME ), 'The structured author fixture requires a runner-owned disposable database.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Structured author fixture entered with an active transaction.' );

		$observer             = editorial_rehearsal_prepare_child_db();
		$observer_suppression = (bool) $observer->suppress_errors;
		$observer_error       = (string) $observer->last_error;
		$connection_id        = (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Establish the fixture's primary native connection identity.
		$observer_id          = (int) $observer->get_var( 'SELECT CONNECTION_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Establish that the native observer is a distinct connection.
		editorial_rehearsal_assert( $connection_id > 0 && $observer_id > 0 && $connection_id !== $observer_id && '' === (string) $wpdb->last_error && '' === (string) $observer->last_error, 'Structured author fixture could not establish its independent connection.' );
		$census_before = $read_census( $observer );
		wp_set_current_user( (int) $users['admin'] );
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-author-service.php';
		editorial_rehearsal_assert( class_exists( Free_Library_Author_Service::class ), 'Structured author service could not be loaded.' );
		$service = new Free_Library_Author_Service();

		$race_user        = (int) $users['race'];
		$race_user_exists = $observer->get_var( $observer->prepare( 'SELECT ID FROM %i WHERE ID = %d', $observer->users, $race_user ) );
		editorial_rehearsal_assert( (string) $race_user === (string) $race_user_exists && '' === (string) $observer->last_error, 'Synthetic linked-person principal is unavailable in the disposable scope.' );
		editorial_rehearsal_assert( 0 === $read_mapping_count( $observer, $race_user ), 'Synthetic linked-person control requires an initially unmapped race principal.' );

		$explicit        = $seed( 'explicit' );
		$explicit_result = $service->save_author_details(
			array(
				'author_id'     => $explicit['id'],
				'first_name'    => 'Augusta',
				'is_structured' => true,
			)
		);
		$explicit_row    = $read_row( $observer, $explicit['id'] );
		$assert_success( $explicit_result, $explicit['id'], $explicit_row );
		$explicit_components               = $explicit['components'];
		$explicit_components['first_name'] = 'Augusta';
		$assert_components( $explicit_row, 'Augusta Lovelace', $explicit_components );
		editorial_rehearsal_assert( '1' === (string) $explicit_row['is_structured'] && 'person' === (string) $explicit_row['entity_type'], 'Explicit structured author classification changed unexpectedly.' );

		$inherited        = $seed( 'inherited', 'custom', 0, true, array( 'middle_name' => null ) );
		$inherited_result = $service->save_author_details(
			array(
				'author_id'  => $inherited['id'],
				'first_name' => 'Augusta',
			)
		);
		$inherited_row    = $read_row( $observer, $inherited['id'] );
		$assert_success( $inherited_result, $inherited['id'], $inherited_row );
		$inherited_components               = $inherited['components'];
		$inherited_components['first_name'] = 'Augusta';
		$assert_components( $inherited_row, 'Augusta Lovelace', $inherited_components );
		editorial_rehearsal_assert( 'Lovelace' === (string) $inherited_row['last_name'], 'Inherited structured sparse update overwrote the omitted family name.' );

		$full_components = array(
			'honorific_prefix' => 'Dr',
			'first_name'       => 'Augusta',
			'middle_name'      => 'Ada',
			'last_name_prefix' => 'de',
			'last_name'        => 'Byron',
			'honorific_suffix' => 'Jr',
		);
		$full_result     = $service->save_author_details( array_merge( array( 'author_id' => $explicit['id'] ), $full_components ) );
		$full_row        = $read_row( $observer, $explicit['id'] );
		$assert_success( $full_result, $explicit['id'], $full_row );
		$assert_components( $full_row, 'Dr Augusta Ada de Byron, Jr', $full_components );

		$nullable_result = $service->save_author_details(
			array(
				'author_id'        => $explicit['id'],
				'middle_name'      => null,
				'last_name_prefix' => '',
				'honorific_suffix' => '',
			)
		);
		$nullable_row    = $read_row( $observer, $explicit['id'] );
		$assert_success( $nullable_result, $explicit['id'], $nullable_row );
		$nullable_components                     = $full_components;
		$nullable_components['last_name_prefix'] = '';
		$nullable_components['honorific_suffix'] = '';
		$assert_components( $nullable_row, 'Dr Augusta Ada Byron', $nullable_components );

		$linked        = $seed( 'linked', 'network', $race_user );
		$linked_result = $service->save_author_details(
			array(
				'author_id'  => $linked['id'],
				'first_name' => 'Augusta',
			)
		);
		$linked_row    = $read_row( $observer, $linked['id'] );
		$assert_success( $linked_result, $linked['id'], $linked_row );
		$linked_components               = $linked['components'];
		$linked_components['first_name'] = 'Augusta';
		$assert_components( $linked_row, 'Augusta Lovelace', $linked_components );
		editorial_rehearsal_assert(
			'network' === (string) $linked_row['author_type']
			&& (string) $race_user === (string) $linked_row['network_user_id']
			&& 1 === $read_mapping_count( $observer, $race_user ),
			'Linked structured sparse update changed or duplicated its existing user mapping.'
		);

		$stale             = $seed( 'stale', 'custom', 0, false );
		$stale_before      = $read_row( $observer, $stale['id'] );
		$stale_armed       = true;
		$stale_lock_seen   = false;
		$stale_peer_update = false;
		$stale_peer_image  = array();
		$stale_filter      = static function ( string $query ) use ( &$stale_armed, &$stale_lock_seen, &$stale_peer_update, &$stale_peer_image, $matches_lock_select, $observer, $stale, $stale_before ): string {
			if ( $stale_armed && $matches_lock_select( $query, $stale['id'] ) ) {
				$stale_armed     = false;
				$stale_lock_seen = true;
				$current         = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'authors' ), $stale['id'] ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $current ) && $stale_before === $current && '' === (string) $observer->last_error, 'Stale classification peer observed an unexpected author preimage.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Coherently change only the owned fixture author's classification before its locked service read.
				$changed           = $observer->update( editorial_rehearsal_table( 'authors' ), array( 'is_structured' => 1 ), array( 'id' => $stale['id'] ), array( '%d' ), array( '%d' ) );
				$stale_peer_update = 1 === $changed && '' === (string) $observer->last_error;
				$stale_peer_image  = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'authors' ), $stale['id'] ), ARRAY_A );
			}
			return $query;
		};
		add_filter( 'query', $stale_filter, PHP_INT_MAX );
		$registered_filters[] = array( 'query', $stale_filter, PHP_INT_MAX );
		try {
			$stale_result = $service->save_author_details(
				array(
					'author_id'  => $stale['id'],
					'first_name' => 'Augusta',
				)
			);
		} finally {
			remove_filter( 'query', $stale_filter, PHP_INT_MAX );
		}
		$stale_expected                  = $stale_before;
		$stale_expected['is_structured'] = '1';
		editorial_rehearsal_assert( $stale_lock_seen && $stale_peer_update && is_array( $stale_peer_image ) && $stale_expected === $stale_peer_image, 'Stale classification peer changed fields outside its owned marker.' );
		$stale_row = $read_row( $observer, $stale['id'] );
		$assert_success( $stale_result, $stale['id'], $stale_row );
		$stale_components               = $stale['components'];
		$stale_components['first_name'] = 'Augusta';
		$assert_components( $stale_row, 'Augusta Lovelace', $stale_components );
		editorial_rehearsal_assert( '1' === (string) $stale_row['is_structured'] && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Service did not consume the current locked structured classification.' );

		$locked           = $seed( 'locked' );
		$locked_before    = $read_row( $observer, $locked['id'] );
		$lock_attempted   = false;
		$lock_peer_failed = false;
		$lock_peer_idle   = false;
		$lock_peer_image  = array();
		$lock_armed       = true;
		$lock_filter      = static function ( string $query ) use ( &$lock_armed, &$lock_attempted, &$lock_peer_failed, &$lock_peer_idle, &$lock_peer_image, $matches_author_update, $observer, $locked, $locked_before ): string {
			if ( ! $lock_armed || ! $matches_author_update( $query, $locked['id'] ) ) {
				return $query;
			}
			$lock_armed     = false;
			$lock_attempted = true;
			editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ), 'Primary structured update did not hold its row transaction.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bound the exact independent peer's native row-lock wait to one second.
			$timeout_set = $observer->query( 'SET SESSION innodb_lock_wait_timeout = 1' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keep only the owned native peer in autocommit for the one-row lock probe.
			$autocommit_set   = $observer->query( 'SET SESSION autocommit = 1' );
			$timeout_value    = $observer->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the fixture peer's bounded wait before its single row update.
			$autocommit_value = $observer->get_var( 'SELECT @@SESSION.autocommit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify that the fixture peer cannot retain a transaction after its one update.
			editorial_rehearsal_assert( false !== $timeout_set && false !== $autocommit_set && '1' === (string) $timeout_value && '1' === (string) $autocommit_value && false === Free_Library_Transaction_State::is_active( $observer ), 'Row-lock peer session could not be bounded in autocommit.' );
			$peer_suppression = (bool) $observer->suppress_errors;
			$observer->suppress_errors( true );
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Attempt one fixture-owned same-row write while the service holds its native lock.
				$peer_result = $observer->update( editorial_rehearsal_table( 'authors' ), array( 'bio' => 'lock-probe-' . $locked['id'] ), array( 'id' => $locked['id'] ), array( '%s' ), array( '%d' ) );
				$peer_errno  = $observer->dbh instanceof mysqli ? $observer->dbh->errno : 0;
			} finally {
				$observer->suppress_errors( $peer_suppression );
			}
			$lock_peer_image  = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'authors' ), $locked['id'] ), ARRAY_A );
			$lock_peer_idle   = false === Free_Library_Transaction_State::is_active( $observer );
			$lock_peer_failed = false === $peer_result && 1205 === $peer_errno && is_array( $lock_peer_image ) && $locked_before === $lock_peer_image && '' === (string) $observer->last_error;
			return $query;
		};
		add_filter( 'query', $lock_filter, PHP_INT_MAX );
		$registered_filters[] = array( 'query', $lock_filter, PHP_INT_MAX );
		try {
			$locked_result = $service->save_author_details(
				array(
					'author_id'  => $locked['id'],
					'first_name' => 'Augusta',
				)
			);
		} finally {
			remove_filter( 'query', $lock_filter, PHP_INT_MAX );
		}
		editorial_rehearsal_assert( $lock_attempted, 'The native primary update did not reach the independent lock probe.' );
		editorial_rehearsal_assert( $lock_peer_failed, 'Independent row update did not fail on the held native lock.' );
		editorial_rehearsal_assert( $lock_peer_idle, 'Independent row-lock probe retained a transaction.' );
		$locked_row = $read_row( $observer, $locked['id'] );
		$assert_success( $locked_result, $locked['id'], $locked_row );
		$locked_components               = $locked['components'];
		$locked_components['first_name'] = 'Augusta';
		$assert_components( $locked_row, 'Augusta Lovelace', $locked_components );
		$second_locked_result = $service->save_author_details(
			array(
				'author_id' => $locked['id'],
				'last_name' => 'Byron',
			)
		);
		$second_locked_row    = $read_row( $observer, $locked['id'] );
		$assert_success( $second_locked_result, $locked['id'], $second_locked_row );
		$second_locked_components              = $locked_components;
		$second_locked_components['last_name'] = 'Byron';
		$assert_components( $second_locked_row, 'Augusta Byron', $second_locked_components );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Serialized structured updates left a native transaction active.' );

		$borrowed        = $seed( 'borrowed' );
		$empty           = $seed(
			'empty',
			'custom',
			0,
			true,
			array(
				'honorific_prefix' => '',
				'first_name'       => '',
				'middle_name'      => '',
				'last_name_prefix' => '',
				'last_name'        => '',
				'honorific_suffix' => '',
			)
		);
		$borrowed_before = $read_row( $observer, $borrowed['id'] );
		$empty_before    = $read_row( $observer, $empty['id'] );
		$borrowed_option = 'free_library_structured_primary_' . bin2hex( random_bytes( 8 ) );
		editorial_rehearsal_assert( null === $read_option( $wpdb, $borrowed_option ) && null === $read_option( $observer, $borrowed_option ), 'Structured caller sentinel was not initially absent.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This case explicitly owns and later rolls back the caller transaction.
		$borrowed_start      = $wpdb->query( 'START TRANSACTION' );
		$fixture_transaction = false !== $borrowed_start;
		editorial_rehearsal_assert( $fixture_transaction && true === Free_Library_Transaction_State::is_active( $wpdb ), 'Structured caller transaction could not be started.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Stage only the exact fixture-owned sentinel inside the caller transaction.
		$borrowed_option_inserted = 1 === $wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $borrowed_option,
				'option_value' => 'pending',
				'autoload'     => 'off',
			)
		);
		if ( $borrowed_option_inserted ) {
			$owned_options[] = $borrowed_option;
		}
		editorial_rehearsal_assert( $borrowed_option_inserted && '' === (string) $wpdb->last_error, 'Structured caller sentinel could not be staged.' );
		$borrowed_upload_calls    = 0;
		$borrowed_action_states   = array();
		$borrowed_upload_observer = static function () use ( &$borrowed_upload_calls ): void {
			++$borrowed_upload_calls;
			throw new Editorial_Command_Rehearsal_Failure( 'Metadata-only save reached image-storage initialization.' );
		};
		$borrowed_action_observer = static function ( $author_id ) use ( &$borrowed_action_states, $wpdb, $borrowed ): void {
			if ( (int) $author_id === $borrowed['id'] ) {
				$borrowed_action_states[] = Free_Library_Transaction_State::is_active( $wpdb );
			}
		};
		add_filter( 'upload_dir', $borrowed_upload_observer, PHP_INT_MAX );
		add_action( 'free_library_author_updated', $borrowed_action_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'upload_dir', $borrowed_upload_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'free_library_author_updated', $borrowed_action_observer, PHP_INT_MAX );
		try {
			$borrowed_result = $service->save_author_details(
				array(
					'author_id'  => $borrowed['id'],
					'first_name' => 'Augusta',
				)
			);
		} finally {
			remove_filter( 'upload_dir', $borrowed_upload_observer, PHP_INT_MAX );
			remove_action( 'free_library_author_updated', $borrowed_action_observer, PHP_INT_MAX );
		}
		$borrowed_row = $read_row( $wpdb, $borrowed['id'] );
		$assert_success( $borrowed_result, $borrowed['id'], $borrowed_row );
		$borrowed_components               = $borrowed['components'];
		$borrowed_components['first_name'] = 'Augusta';
		$assert_components( $borrowed_row, 'Augusta Lovelace', $borrowed_components );
		editorial_rehearsal_assert(
			true === Free_Library_Transaction_State::is_active( $wpdb )
			&& $borrowed_before === $read_row( $observer, $borrowed['id'] )
			&& 'pending' === $read_option( $wpdb, $borrowed_option )
			&& null === $read_option( $observer, $borrowed_option )
			&& 0 === $borrowed_upload_calls
			&& in_array( true, $borrowed_action_states, true )
			&& ! in_array( false, $borrowed_action_states, true )
			&& ! in_array( null, $borrowed_action_states, true ),
			'Successful borrowed metadata-only save did not retain the caller transaction through its action without storage.'
		);

		$empty_result = $service->save_author_details(
			array(
				'author_id'  => $empty['id'],
				'first_name' => '',
			)
		);
		$empty_data   = is_wp_error( $empty_result ) ? $empty_result->get_error_data() : null;
		editorial_rehearsal_assert(
			is_wp_error( $empty_result )
			&& 'rest_author_name_required' === $empty_result->get_error_code()
			&& is_array( $empty_data )
			&& 400 === (int) ( $empty_data['status'] ?? 0 )
			&& $empty_before === $read_row( $wpdb, $empty['id'] )
			&& $borrowed_row === $read_row( $wpdb, $borrowed['id'] )
			&& true === Free_Library_Transaction_State::is_active( $wpdb )
			&& 'pending' === $read_option( $wpdb, $borrowed_option )
			&& null === $read_option( $observer, $borrowed_option ),
			'Invalid borrowed empty name changed primary data or caller-owned pending work.'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back only the transaction started by this native fixture.
		$borrowed_rollback = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		editorial_rehearsal_assert( false !== $borrowed_rollback && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Structured caller transaction rollback failed.' );
		$fixture_transaction = false;
		editorial_rehearsal_assert(
			$borrowed_before === $read_row( $wpdb, $borrowed['id'] )
			&& $borrowed_before === $read_row( $observer, $borrowed['id'] )
			&& $empty_before === $read_row( $wpdb, $empty['id'] )
			&& $empty_before === $read_row( $observer, $empty['id'] )
			&& null === $read_option( $wpdb, $borrowed_option )
			&& null === $read_option( $observer, $borrowed_option ),
			'Fixture rollback did not restore the exact borrowed author images and sentinel absence.'
		);

		$input_shape_author = $seed( 'input-shape' );
		$input_photo_path   = 'protected-local://authors/profile-input-retained.jpg';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Set the owned author's retained-path preimage for this native admission rehearsal.
		$input_photo_update = $wpdb->update(
			$authors_table,
			array( 'photo_path' => $input_photo_path ),
			array( 'id' => $input_shape_author['id'] ),
			array( '%s' ),
			array( '%d' )
		);
		editorial_rehearsal_assert( 1 === $input_photo_update && '' === (string) $wpdb->last_error, 'Profile-input author photo preimage could not be seeded.' );
		$input_preimage          = $read_row( $wpdb, $input_shape_author['id'] );
		$input_observer_preimage = $read_row( $observer, $input_shape_author['id'] );
		editorial_rehearsal_assert(
			$input_preimage === $input_observer_preimage
			&& $input_photo_path === (string) $input_preimage['photo_path'],
			'Profile-input author row and retained photo path were not proved on both connections.'
		);
		$input_cases         = array(
			array(
				'field' => 'photo_path',
				'value' => array( 'synthetic' ),
			),
			array(
				'field' => 'photo_path',
				'value' => new stdClass(),
			),
			array(
				'field' => 'photo_path',
				'value' => false,
			),
			array(
				'field' => 'is_structured',
				'value' => array( 'synthetic' ),
			),
			array(
				'field' => 'override_bio',
				'value' => 0.5,
			),
			array(
				'field' => 'bio',
				'value' => array( 'synthetic' ),
			),
		);
		$input_observation   = array(
			'queries'          => 0,
			'sanitize_text'    => 0,
			'sanitize_title'   => 0,
			'upload_dir'       => 0,
			'http'             => 0,
			'attached_file'    => 0,
			'author_lifecycle' => 0,
		);
		$input_query_filter  = static function ( string $query ) use ( &$input_observation ): string {
			++$input_observation['queries'];
			return $query;
		};
		$input_text_filter   = static function ( $value ) use ( &$input_observation ) {
			++$input_observation['sanitize_text'];
			return $value;
		};
		$input_title_filter  = static function ( $value ) use ( &$input_observation ) {
			++$input_observation['sanitize_title'];
			return $value;
		};
		$input_upload_filter = static function ( $value ) use ( &$input_observation ) {
			++$input_observation['upload_dir'];
			return $value;
		};
		$input_http_filter   = static function ( $value ) use ( &$input_observation ) {
			++$input_observation['http'];
			return $value;
		};
		$input_file_filter   = static function ( $value ) use ( &$input_observation ) {
			++$input_observation['attached_file'];
			return $value;
		};
		$input_author_action = static function () use ( &$input_observation ): void {
			++$input_observation['author_lifecycle'];
		};
		$input_observers     = array(
			array(
				'hook'          => 'query',
				'callback'      => $input_query_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'sanitize_text_field',
				'callback'      => $input_text_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'sanitize_title',
				'callback'      => $input_title_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'upload_dir',
				'callback'      => $input_upload_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'pre_http_request',
				'callback'      => $input_http_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'get_attached_file',
				'callback'      => $input_file_filter,
				'action'        => false,
				'accepted_args' => 1,
			),
			array(
				'hook'          => 'free_library_author_created',
				'callback'      => $input_author_action,
				'action'        => true,
				'accepted_args' => 0,
			),
			array(
				'hook'          => 'free_library_author_updated',
				'callback'      => $input_author_action,
				'action'        => true,
				'accepted_args' => 0,
			),
		);
		foreach ( $input_observers as $input_observer ) {
			$registered_filters[] = array( $input_observer['hook'], $input_observer['callback'], PHP_INT_MAX );
		}
		foreach ( $input_cases as $input_case ) {
			foreach ( array( 'idle', 'borrowed' ) as $caller_state ) {
				$input_observation     = array(
					'queries'          => 0,
					'sanitize_text'    => 0,
					'sanitize_title'   => 0,
					'upload_dir'       => 0,
					'http'             => 0,
					'attached_file'    => 0,
					'author_lifecycle' => 0,
				);
				$input_primary_before  = $read_row( $wpdb, $input_shape_author['id'] );
				$input_observer_before = $read_row( $observer, $input_shape_author['id'] );
				editorial_rehearsal_assert( $input_preimage === $input_primary_before && $input_preimage === $input_observer_before, 'Profile-input case did not begin from the exact full author preimage.' );
				$input_driver_before     = $GLOBALS['wpdb'] ?? null;
				$input_user_before       = get_current_user_id();
				$input_suppression       = (bool) $wpdb->suppress_errors;
				$input_observer_suppress = (bool) $observer->suppress_errors;
				$input_option_name       = null;
				if ( 'borrowed' === $caller_state ) {
					$input_option_name = 'free_library_profile_input_' . bin2hex( random_bytes( 12 ) );
					editorial_rehearsal_assert( null === $read_option( $wpdb, $input_option_name ) && null === $read_option( $observer, $input_option_name ), 'Profile-input caller sentinel was not initially absent.' );
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Profile-input borrowed caller was not initially idle.' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Start the borrowed transaction whose ownership this fixture proves and restores.
					$borrowed_start      = $wpdb->query( 'START TRANSACTION' );
					$fixture_transaction = 0 === $borrowed_start;
					editorial_rehearsal_assert( 0 === $borrowed_start && '' === (string) $wpdb->last_error && $fixture_transaction, 'Profile-input borrowed transaction did not start with native zero success.' );
					$owned_options[] = $input_option_name;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Stage only the owned raw option sentinel inside this caller-owned fixture transaction.
					$sentinel_inserted = 1 === $wpdb->insert(
						$wpdb->options,
						array(
							'option_name'  => $input_option_name,
							'option_value' => 'native-profile-input-pending',
							'autoload'     => 'off',
						)
					);
					editorial_rehearsal_assert( $sentinel_inserted && '' === (string) $wpdb->last_error, 'Profile-input borrowed caller sentinel could not be staged.' );
					editorial_rehearsal_assert( 'native-profile-input-pending' === $read_option( $wpdb, $input_option_name ) && null === $read_option( $observer, $input_option_name ), 'Profile-input caller sentinel was not pending only on the primary connection.' );
				} else {
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Profile-input idle case entered with an active transaction.' );
				}
				$input_payload = array(
					'author_id'          => $input_shape_author['id'],
					'name'               => 'Ignored input edit',
					'photo_id'           => 61,
					'network_user_id'    => (int) $users['admin'],
					'user_email'         => 'native-profile@example.invalid',
					'aliases'            => array(
						array(
							'name' => 'Ignored input alias',
							'type' => 'alternative',
						),
					),
					$input_case['field'] => $input_case['value'],
				);
				foreach ( $input_observers as $input_observer ) {
					if ( $input_observer['action'] ) {
						add_action( $input_observer['hook'], $input_observer['callback'], PHP_INT_MAX, $input_observer['accepted_args'] );
					} else {
						add_filter( $input_observer['hook'], $input_observer['callback'], PHP_INT_MAX, $input_observer['accepted_args'] );
					}
				}
				try {
					$input_result = $service->save_author_details( $input_payload );
				} finally {
					foreach ( $input_observers as $input_observer ) {
						remove_filter( $input_observer['hook'], $input_observer['callback'], PHP_INT_MAX );
					}
				}
				$expected_input_code    = 'photo_path' === $input_case['field'] ? 'rest_author_photo_path_invalid' : 'rest_invalid_author';
				$expected_input_message = 'photo_path' === $input_case['field']
					? 'Select a Media Library attachment to change the author photo.'
					: 'Provide one value per author field.';
				$expected_input_data    = array( 'status' => 400 );
				if ( 'photo_path' !== $input_case['field'] ) {
					$expected_input_data['field'] = $input_case['field'];
				}
				$input_after_primary  = $read_row( $wpdb, $input_shape_author['id'] );
				$input_after_observer = $read_row( $observer, $input_shape_author['id'] );
				editorial_rehearsal_assert(
					is_wp_error( $input_result )
					&& array( $expected_input_code ) === $input_result->get_error_codes()
					&& $expected_input_message === $input_result->get_error_message()
					&& $expected_input_data === $input_result->get_error_data(),
					'Profile-input shape failure did not return its exact finite response.'
				);
				editorial_rehearsal_assert(
					array(
						'queries'          => 0,
						'sanitize_text'    => 0,
						'sanitize_title'   => 0,
						'upload_dir'       => 0,
						'http'             => 0,
						'attached_file'    => 0,
						'author_lifecycle' => 0,
					) === $input_observation,
					'Profile-input admission reached SQL, sanitization, storage, attachment, provider or author-action callbacks.'
				);
				editorial_rehearsal_assert(
					( $GLOBALS['wpdb'] ?? null ) === $input_driver_before
					&& $wpdb === $input_driver_before
					&& get_current_user_id() === $input_user_before
					&& $input_suppression === (bool) $wpdb->suppress_errors
					&& $input_observer_suppress === (bool) $observer->suppress_errors
					&& $input_preimage === $input_after_primary
					&& $input_preimage === $input_after_observer
					&& $input_photo_path === (string) $input_after_primary['photo_path'],
					'Profile-input refusal changed driver, principal, suppression, row preimage or retained photo path.'
				);
				if ( 'borrowed' === $caller_state ) {
					editorial_rehearsal_assert(
						true === Free_Library_Transaction_State::is_active( $wpdb )
						&& 'native-profile-input-pending' === $read_option( $wpdb, $input_option_name )
						&& null === $read_option( $observer, $input_option_name ),
						'Profile-input refusal did not preserve its borrowed caller transaction and sentinel.'
					);
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back only the caller transaction started by this fixture case.
					$input_rollback = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					editorial_rehearsal_assert( 0 === $input_rollback && '' === (string) $wpdb->last_error && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Profile-input caller rollback did not return native zero success.' );
					$fixture_transaction = false;
					editorial_rehearsal_assert(
						null === $read_option( $wpdb, $input_option_name )
						&& null === $read_option( $observer, $input_option_name )
						&& $input_preimage === $read_row( $wpdb, $input_shape_author['id'] )
						&& $input_preimage === $read_row( $observer, $input_shape_author['id'] ),
						'Profile-input caller rollback did not restore both exact row preimages and sentinel absence.'
					);
				} else {
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Profile-input idle refusal changed transaction ownership.' );
				}
			}
		}

		$field_length            = $seed( 'field-length' );
		$field_length_before     = $read_row( $observer, $field_length['id'] );
		$native_update_attempted = false;
		$effect_counts           = array(
			'aliases'       => 0,
			'attachments'   => 0,
			'author_tail'   => 0,
			'upload_dir'    => 0,
			'http'          => 0,
			'attached_file' => 0,
			'actions'       => 0,
		);
		$aliases_table           = editorial_rehearsal_table( 'author_aliases' );
		$field_filter            = static function ( string $query ) use ( &$native_update_attempted, &$effect_counts, $matches_author_update, $field_length, $aliases_table, $authors_table, $wpdb ): string {
			$is_dml = 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $query );
			if ( $matches_author_update( $query, $field_length['id'] ) && false !== stripos( $query, 'first_name' ) ) {
				$native_update_attempted = true;
				++$effect_counts['author_tail'];
			} elseif ( $matches_author_update( $query, $field_length['id'] ) ) {
				++$effect_counts['author_tail'];
			}
			if ( $is_dml && false !== stripos( $query, $aliases_table ) ) {
				++$effect_counts['aliases'];
			}
			if ( $is_dml && ( false !== stripos( $query, $wpdb->posts ) || false !== stripos( $query, $wpdb->postmeta ) ) ) {
				++$effect_counts['attachments'];
			}
			return $query;
		};
		$upload_failure_observer = static function ( $uploads ) use ( &$effect_counts ) {
			++$effect_counts['upload_dir'];
			return $uploads;
		};
		$http_failure_observer   = static function ( $preempt ) use ( &$effect_counts ) {
			++$effect_counts['http'];
			return $preempt;
		};
		$attached_file_observer  = static function ( $file ) use ( &$effect_counts ) {
			++$effect_counts['attached_file'];
			return $file;
		};
		$author_action_observer  = static function () use ( &$effect_counts ): void {
			++$effect_counts['actions'];
		};
		add_filter( 'query', $field_filter, PHP_INT_MAX );
		add_filter( 'upload_dir', $upload_failure_observer, PHP_INT_MAX );
		add_filter( 'pre_http_request', $http_failure_observer, PHP_INT_MAX, 1 );
		add_filter( 'get_attached_file', $attached_file_observer, PHP_INT_MAX, 1 );
		add_action( 'free_library_author_created', $author_action_observer, PHP_INT_MAX, 0 );
		add_action( 'free_library_author_updated', $author_action_observer, PHP_INT_MAX, 0 );
		$registered_filters[] = array( 'query', $field_filter, PHP_INT_MAX );
		$registered_filters[] = array( 'upload_dir', $upload_failure_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'pre_http_request', $http_failure_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'get_attached_file', $attached_file_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'free_library_author_created', $author_action_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'free_library_author_updated', $author_action_observer, PHP_INT_MAX );
		try {
			$field_result = $service->save_author_details(
				array(
					'author_id'  => $field_length['id'],
					'first_name' => str_repeat( 'X', 101 ),
				)
			);
		} finally {
			remove_filter( 'query', $field_filter, PHP_INT_MAX );
			remove_filter( 'upload_dir', $upload_failure_observer, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $http_failure_observer, PHP_INT_MAX );
			remove_filter( 'get_attached_file', $attached_file_observer, PHP_INT_MAX );
			remove_action( 'free_library_author_created', $author_action_observer, PHP_INT_MAX );
			remove_action( 'free_library_author_updated', $author_action_observer, PHP_INT_MAX );
		}
		$assert_finite_error( $field_result, 500 );
		editorial_rehearsal_assert(
			! $native_update_attempted
			&& 0 === $effect_counts['author_tail']
			&& 0 === $effect_counts['aliases']
			&& 0 === $effect_counts['attachments']
			&& 0 === $effect_counts['upload_dir']
			&& 0 === $effect_counts['http']
			&& 0 === $effect_counts['attached_file']
			&& 0 === $effect_counts['actions']
			&& false === Free_Library_Transaction_State::is_active( $wpdb )
			&& $field_length_before === $read_row( $wpdb, $field_length['id'] )
			&& $field_length_before === $read_row( $observer, $field_length['id'] ),
			'Native field-length failure changed the profile or entered a later author effect.'
		);

		$fault_owned           = $seed( 'callback-owned' );
		$fault_borrowed        = $seed( 'callback-borrowed' );
		$fault_owned_before    = $read_row( $observer, $fault_owned['id'] );
		$fault_borrowed_before = $read_row( $observer, $fault_borrowed['id'] );
		$fault_option          = 'free_library_structured_callback_' . bin2hex( random_bytes( 8 ) );
		$fault_state           = array(
			'armed'     => false,
			'locked'    => false,
			'thrown'    => false,
			'author_id' => 0,
		);
		$fault_query_filter    = static function ( string $query ) use ( &$fault_state, $matches_lock_select ): string {
			if ( $fault_state['armed'] && ! $fault_state['locked'] && $matches_lock_select( $query, (int) $fault_state['author_id'] ) ) {
				$fault_state['locked'] = true;
			}
			return $query;
		};
		$fault_sanitize_filter = static function ( string $title, string $raw_title = '', string $context = 'save' ) use ( &$fault_state ): string {
			unset( $context );
			if ( $fault_state['armed'] && $fault_state['locked'] && 'Augusta Lovelace' === $raw_title ) {
				$fault_state['armed']  = false;
				$fault_state['thrown'] = true;
				throw new RuntimeException( 'Synthetic author metadata callback failure.' );
			}
			return $title;
		};
		add_filter( 'query', $fault_query_filter, PHP_INT_MAX );
		add_filter( 'sanitize_title', $fault_sanitize_filter, PHP_INT_MAX, 3 );
		$registered_filters[] = array( 'query', $fault_query_filter, PHP_INT_MAX );
		$registered_filters[] = array( 'sanitize_title', $fault_sanitize_filter, PHP_INT_MAX );
		try {
			$fault_state = array(
				'armed'     => true,
				'locked'    => false,
				'thrown'    => false,
				'author_id' => $fault_owned['id'],
			);
			try {
				$fault_owned_result = $service->save_author_details(
					array(
						'author_id'  => $fault_owned['id'],
						'first_name' => 'Augusta',
					)
				);
			} catch ( Throwable $error ) {
				throw new Editorial_Command_Rehearsal_Failure( 'Owned structured metadata callback exception escaped the service boundary.' );
			}
			$assert_finite_error( $fault_owned_result, 500 );
			editorial_rehearsal_assert(
				$fault_state['locked']
				&& $fault_state['thrown']
				&& false === Free_Library_Transaction_State::is_active( $wpdb )
				&& $fault_owned_before === $read_row( $wpdb, $fault_owned['id'] )
				&& $fault_owned_before === $read_row( $observer, $fault_owned['id'] ),
				'Owned metadata callback failure did not restore the exact locked author preimage.'
			);

			editorial_rehearsal_assert( null === $read_option( $wpdb, $fault_option ) && null === $read_option( $observer, $fault_option ), 'Borrowed callback sentinel was not initially absent.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This case explicitly owns the borrowed caller transaction and rolls it back below.
			$fault_start         = $wpdb->query( 'START TRANSACTION' );
			$fixture_transaction = false !== $fault_start;
			editorial_rehearsal_assert( $fixture_transaction && true === Free_Library_Transaction_State::is_active( $wpdb ), 'Borrowed callback caller transaction could not be started.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Stage only this case's exact option sentinel in its caller transaction.
			$fault_option_inserted = 1 === $wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => $fault_option,
					'option_value' => 'pending',
					'autoload'     => 'off',
				)
			);
			if ( $fault_option_inserted ) {
				$owned_options[] = $fault_option;
			}
			editorial_rehearsal_assert( $fault_option_inserted && '' === (string) $wpdb->last_error, 'Borrowed callback sentinel could not be staged.' );
			$fault_state = array(
				'armed'     => true,
				'locked'    => false,
				'thrown'    => false,
				'author_id' => $fault_borrowed['id'],
			);
			try {
				$fault_borrowed_result = $service->save_author_details(
					array(
						'author_id'  => $fault_borrowed['id'],
						'first_name' => 'Augusta',
					)
				);
			} catch ( Throwable $error ) {
				throw new Editorial_Command_Rehearsal_Failure( 'Borrowed structured metadata callback exception escaped the service boundary.' );
			}
			$assert_finite_error( $fault_borrowed_result, 500 );
			editorial_rehearsal_assert(
				$fault_state['locked']
				&& $fault_state['thrown']
				&& true === Free_Library_Transaction_State::is_active( $wpdb )
				&& $fault_borrowed_before === $read_row( $wpdb, $fault_borrowed['id'] )
				&& $fault_borrowed_before === $read_row( $observer, $fault_borrowed['id'] )
				&& 'pending' === $read_option( $wpdb, $fault_option )
				&& null === $read_option( $observer, $fault_option ),
				'Borrowed metadata callback failure changed the author or caller-owned pending work.'
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back only the caller transaction started by this fixture.
			$fault_rollback = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			editorial_rehearsal_assert( false !== $fault_rollback && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Borrowed callback transaction rollback failed.' );
			$fixture_transaction = false;
			editorial_rehearsal_assert(
				$fault_borrowed_before === $read_row( $wpdb, $fault_borrowed['id'] )
				&& $fault_borrowed_before === $read_row( $observer, $fault_borrowed['id'] )
				&& null === $read_option( $wpdb, $fault_option )
				&& null === $read_option( $observer, $fault_option ),
				'Borrowed callback rollback did not restore its complete author preimage and sentinel absence.'
			);
		} finally {
			$fault_state['armed'] = false;
			remove_filter( 'query', $fault_query_filter, PHP_INT_MAX );
			remove_filter( 'sanitize_title', $fault_sanitize_filter, PHP_INT_MAX );
		}

		$owned_tail            = $seed( 'owned-tail' );
		$owned_upload_calls    = 0;
		$owned_action_states   = array();
		$owned_upload_observer = static function () use ( &$owned_upload_calls ): void {
			++$owned_upload_calls;
			throw new Editorial_Command_Rehearsal_Failure( 'Metadata-only save reached image-storage initialization.' );
		};
		$owned_action_observer = static function ( $author_id ) use ( &$owned_action_states, $wpdb, $owned_tail ): void {
			if ( (int) $author_id === $owned_tail['id'] ) {
				$owned_action_states[] = Free_Library_Transaction_State::is_active( $wpdb );
			}
		};
		add_filter( 'upload_dir', $owned_upload_observer, PHP_INT_MAX );
		add_action( 'free_library_author_updated', $owned_action_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'upload_dir', $owned_upload_observer, PHP_INT_MAX );
		$registered_filters[] = array( 'free_library_author_updated', $owned_action_observer, PHP_INT_MAX );
		try {
			$owned_tail_result = $service->save_author_details(
				array(
					'author_id'  => $owned_tail['id'],
					'first_name' => 'Augusta',
				)
			);
		} finally {
			remove_filter( 'upload_dir', $owned_upload_observer, PHP_INT_MAX );
			remove_action( 'free_library_author_updated', $owned_action_observer, PHP_INT_MAX );
		}
		$owned_tail_row = $read_row( $observer, $owned_tail['id'] );
		$assert_success( $owned_tail_result, $owned_tail['id'], $owned_tail_row );
		editorial_rehearsal_assert(
			0 === $owned_upload_calls
			&& in_array( false, $owned_action_states, true )
			&& ! in_array( true, $owned_action_states, true )
			&& ! in_array( null, $owned_action_states, true )
			&& false === Free_Library_Transaction_State::is_active( $wpdb ),
			'Owned structured metadata-only save did not reach its action after commit without storage.'
		);
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		foreach ( $registered_filters as $registered_filter ) {
			remove_filter( $registered_filter[0], $registered_filter[1], $registered_filter[2] );
		}
		if ( $fixture_transaction ) {
			try {
				if ( true === Free_Library_Transaction_State::is_active( $wpdb ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Close only the caller transaction started by this fixture.
					$cleanup_rollback = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					if ( false === $cleanup_rollback || '' !== (string) $wpdb->last_error || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
						throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned structured author transaction could not be closed.' );
					}
					$fixture_transaction = false;
				} else {
					throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned structured author transaction closed outside fixture rollback.' );
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		foreach ( $owned_options as $option_name ) {
			try {
				if ( null !== $read_option( $wpdb, $option_name ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only the exact unique option owned by this fixture.
					$deleted = $wpdb->delete( $wpdb->options, array( 'option_name' => $option_name ), array( '%s' ) );
					if ( 1 !== $deleted || '' !== (string) $wpdb->last_error ) {
						throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned structured author sentinel could not be removed.' );
					}
				}
				if ( null !== $read_option( $observer instanceof wpdb ? $observer : $wpdb, $option_name ) ) {
					throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned structured author sentinel remained visible after cleanup.' );
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		foreach ( $owned_ids as $owned_id ) {
			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only author IDs registered by this native fixture.
				$deleted = $wpdb->delete( $authors_table, array( 'id' => $owned_id ), array( '%d' ) );
				if ( 1 !== $deleted || '' !== (string) $wpdb->last_error ) {
					throw new Editorial_Command_Rehearsal_Failure( 'Fixture-owned structured author row could not be removed.' );
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		if ( is_array( $census_before ) ) {
			try {
				$census_connection = $observer instanceof wpdb ? $observer : $wpdb;
				if ( $census_before !== $read_census( $census_connection ) ) {
					throw new Editorial_Command_Rehearsal_Failure( 'Structured author rehearsal changed rows outside its owned fixture records.' );
				}
			} catch ( Throwable $cleanup_error ) {
				if ( null === $failure ) {
					$failure = $cleanup_error;
				}
			}
		}
		if ( $observer instanceof wpdb ) {
			$observer->suppress_errors( $observer_suppression );
			$observer->last_error = $observer_error;
			$observer->close();
		}
		wp_set_current_user( $previous_user );
		$wpdb->suppress_errors( $previous_suppression );
		$wpdb->last_error = $previous_error;
	}

	if ( null !== $failure ) {
		throw $failure;
	}
	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Structured author fixture exited with an active transaction.' );
	return true;
}
