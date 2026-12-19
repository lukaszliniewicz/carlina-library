<?php
/**
 * Native subtitle reference completion and scope-recovery rehearsal.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Rehearse native subtitle reference admission, completion, and scope recovery.
 *
 * @param array<string,int> $users Disposable WordPress principals.
 * @return array<string,mixed> Finite native fixture measurements.
 */
function editorial_rehearsal_subtitle_reference_completion( array $users ): array {
	global $wpdb;
	$observer             = $wpdb;
	$original_user        = get_current_user_id();
	$original_suppression = (bool) $observer->suppress_errors;
	$versions_table       = editorial_rehearsal_table( 'item_versions' );
	$items_table          = editorial_rehearsal_table( 'items' );
	$service              = new Free_Library_Media_Service( false );
	$marker               = bin2hex( random_bytes( 8 ) );
	$seeded_items         = array();
	$seeded_versions      = array();
	$created_references   = array();
	$operation_databases  = array();
	$successor_databases  = array();
	$fixture_transactions = array();
	$http_attempts        = 0;
	$deny_http            = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'editorial_subtitle_reference_http_forbidden', 'Subtitle reference completion requires no provider HTTP.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );

	$cell_is_integer            = static function ( $value, int $expected ): bool {
		return ( is_int( $value ) && $expected === $value )
			|| ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) && (string) $expected === $value );
	};
	$read_row                   = static function ( wpdb $database, string $table, int $id ): ?array {
		$query = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native row reads prove the exact fixture preimage and postimage.
		$row = $database->get_row( $query, ARRAY_A );
		editorial_rehearsal_assert( '' === (string) $database->last_error, 'Subtitle reference fixture row read failed.' );
		return is_array( $row ) ? $row : null;
	};
	$read_item_versions         = static function ( wpdb $database, int $item_id ) use ( $versions_table ): array {
		$query = $database->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $versions_table, $item_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent current rows prove no reference duplication or competitor mutation.
		$rows = $database->get_results( $query, ARRAY_A );
		editorial_rehearsal_assert( '' === (string) $database->last_error && is_array( $rows ), 'Subtitle reference fixture collection read failed.' );
		return $rows;
	};
	$assert_reference           = static function ( array $row, array $scenario, array $source ) use ( $cell_is_integer ): void {
		$expected = array(
			'item_id'             => $scenario['target_item_id'],
			'author_id'           => $scenario['actor_id'],
			'file_type'           => $source['file_type'],
			'source_type'         => $source['source_type'],
			'source_value'        => $source['source_value'],
			'is_encrypted'        => 0,
			'original_filename'   => $source['original_filename'],
			'language_code'       => 'pt-BR',
			'variant_label'       => $source['variant_label'],
			'version_role'        => 'subtitle',
			'is_primary'          => 0,
			'timeline_group'      => 'cinema_main',
			'source_version_id'   => $scenario['source_version_id'],
			'source_metadata'     => $source['source_metadata'],
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => $source['source_hash'],
		);
		editorial_rehearsal_assert( isset( $row['id'] ) && $cell_is_integer( $row['id'], (int) $row['id'] ) && (int) $row['id'] > 0, 'Subtitle reference did not retain a native positive identity.' );
		foreach ( $expected as $field => $value ) {
			if ( is_int( $value ) ) {
				editorial_rehearsal_assert( array_key_exists( $field, $row ) && $cell_is_integer( $row[ $field ], $value ), 'Subtitle reference native integer postimage changed.' );
			} else {
				editorial_rehearsal_assert( array_key_exists( $field, $row ) && $row[ $field ] === $value, 'Subtitle reference exact postimage changed.' );
			}
		}
		editorial_rehearsal_assert(
			isset( $row['date_created'] )
			&& is_string( $row['date_created'] )
			&& 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['date_created'] ),
			'Subtitle reference native creation date is malformed.'
		);
	};
	$find_reference             = static function ( array $rows, array $scenario ): array {
		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $scenario ): bool {
					return (int) ( $row['source_version_id'] ?? 0 ) === $scenario['source_version_id']
						&& 'subtitle' === (string) ( $row['version_role'] ?? '' )
						&& 'pt-BR' === (string) ( $row['language_code'] ?? '' )
						&& 'cinema_main' === (string) ( $row['timeline_group'] ?? '' );
				}
			)
		);
	};
	$assert_idle_autocommit     = static function ( wpdb $database, string $message ): void {
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), $message . ' transaction remained active.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Native session state proves the fixture starts and ends in autocommit mode.
		$autocommit = $database->get_var( 'SELECT @@autocommit' );
		editorial_rehearsal_assert( in_array( $autocommit, array( 1, '1' ), true ) && '' === (string) $database->last_error, $message . ' autocommit was not enabled.' );
	};
	$assert_lock_free           = static function ( wpdb $database, int $item_id ): void {
		$lock_name = 'free_library_item_storage_' . $item_id;
		$query     = $database->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent session proves the operation released its item advisory lock.
		$free = $database->get_var( $query );
		editorial_rehearsal_assert( in_array( $free, array( 1, '1' ), true ) && '' === (string) $database->last_error, 'Subtitle reference item lock was not released.' );
	};
	$make_operation_database    = static function () use ( $observer, $versions_table ): wpdb {
		$database = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
			/**
			 * Exact native version table used by this probe.
			 *
			 * @var string
			 */
			public string $versions_table = '';
			/**
			 * One bounded post-write context drift mode.
			 *
			 * @var string
			 */
			public string $drift_mode = '';
			/**
			 * Preconstructed successor driver for the drift case.
			 *
			 * @var wpdb|null
			 */
			public ?wpdb $successor = null;
			/**
			 * Synthetic principal selected by the principal drift case.
			 *
			 * @var int
			 */
			public int $switch_user = 0;
			/**
			 * Number of DML statements issued on this operation connection.
			 *
			 * @var int
			 */
			public int $operation_writes = 0;
			/**
			 * Number of item-version DML statements observed during the operation.
			 *
			 * @var int
			 */
			public int $media_writes = 0;
			/**
			 * Number of forbidden subtitle retirement statements observed.
			 *
			 * @var int
			 */
			public int $retirement_queries = 0;
			/**
			 * Number of times the configured post-write drift was applied.
			 *
			 * @var int
			 */
			public int $drift_fired = 0;
			/**
			 * Whether the configured driver or principal change was applied.
			 *
			 * @var bool
			 */
			public bool $drift_context_applied = false;
			/**
			 * Principal observed immediately after the injected principal switch.
			 *
			 * @var int
			 */
			public int $drifted_principal_id = 0;
			/**
			 * Number of schema-changing statements observed on this operation connection.
			 *
			 * @var int
			 */
			public int $schema_changes = 0;
			/**
			 * Observed transaction-ownership statements; passive savepoint probes are allowed.
			 *
			 * @var array<int,string>
			 */
			public array $transaction_controls = array();
			/**
			 * Exact competitor-absence probes.
			 *
			 * @var array<int,array{excluded_id:int|null,result:int|null}>
			 */
			public array $completion_probes = array();

			/**
			 * Execute native SQL while observing exact subtitle completion boundaries.
			 *
			 * @param string $query Native SQL supplied by wpdb.
			 * @return mixed Native wpdb result.
			 */
			public function query( $query ) {
				$sql = ltrim( (string) $query );
				if ( 1 === preg_match( '/^(START TRANSACTION|COMMIT\b|ROLLBACK\b|SET AUTOCOMMIT\b|SET TRANSACTION\b)/i', $sql ) ) {
					$this->transaction_controls[] = $sql;
				}
				$is_versions = false !== strpos( $sql, $this->versions_table );
				$is_write    = 1 === preg_match( '/^(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql );
				if ( $is_write ) {
					++$this->operation_writes;
				}
				if ( 1 === preg_match( '/^(CREATE|ALTER|DROP|TRUNCATE|RENAME|OPTIMIZE|REPAIR)\b/i', $sql ) ) {
					++$this->schema_changes;
				}
				$is_write = $is_versions && $is_write;
				if ( $is_write ) {
					++$this->media_writes;
				}
				if ( $is_versions && 1 === preg_match( '/^UPDATE\b/i', $sql ) && false !== strpos( $sql, "SET readiness_status = 'quarantined'" ) ) {
					++$this->retirement_queries;
				}
				$is_completion_probe = $is_versions
					&& 1 === preg_match( '/^SELECT\s+id\s+FROM\b/i', $sql )
					&& false !== strpos( $sql, "version_role = 'subtitle'" )
					&& false !== strpos( $sql, "readiness_status = 'ready'" )
					&& false !== strpos( $sql, 'AND id <>' )
					&& false !== strpos( $sql, 'LIMIT 1 FOR UPDATE' );
				$excluded_id         = null;
				if ( $is_completion_probe && 1 === preg_match( '/AND\s+id\s*<>\s*([0-9]+)/i', $sql, $match ) ) {
					$excluded_id = (int) $match[1];
				}
				$result = parent::query( $query );
				if ( $is_completion_probe ) {
					$this->completion_probes[] = array(
						'excluded_id' => $excluded_id,
						'result'      => is_int( $result ) ? $result : null,
					);
					$probe_count               = count( $this->completion_probes );
					if ( 2 === $probe_count && null !== $excluded_id && $excluded_id > 0 && '' !== $this->drift_mode ) {
						++$this->drift_fired;
						if ( 'driver' === $this->drift_mode && $this->successor instanceof wpdb ) {
							// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Inject one driver swap after the native post-write absence proof.
							$GLOBALS['wpdb']             = $this->successor;
							$this->drift_context_applied = $this->successor === $GLOBALS['wpdb'];
						} elseif ( 'principal' === $this->drift_mode && $this->switch_user > 0 ) {
							wp_set_current_user( $this->switch_user );
							$this->drifted_principal_id  = get_current_user_id();
							$this->drift_context_applied = $this->switch_user === $this->drifted_principal_id;
						}
					}
				}
				return $result;
			}
		};
		$database->set_prefix( $observer->prefix );
		$database->versions_table = $versions_table;
		return $database;
	};
	$seed_scenario              = static function ( string $name, bool $occupied ) use ( $users, $observer, $items_table, $versions_table, $marker, &$seeded_items, &$seeded_versions, $read_row, $read_item_versions, $cell_is_integer ): array {
		// Scenario seeds are inserted on the unmodified bootstrap connection before an operation connection is selected.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed helper requires the original real wpdb connection.
		$GLOBALS['wpdb'] = $observer;
		wp_set_current_user( $users['admin'] );
		$suffix                       = $marker . '-' . $name;
		$source_item                  = editorial_rehearsal_item( 'subtitle-source-' . $suffix, $users['owner'], 'publish', 'public' );
		$target_item                  = editorial_rehearsal_item( 'subtitle-target-' . $suffix, $users['owner'], 'publish', 'public' );
		$seeded_items[ $source_item ] = $read_row( $observer, $items_table, $source_item );
		$seeded_items[ $target_item ] = $read_row( $observer, $items_table, $target_item );
		editorial_rehearsal_assert( is_array( $seeded_items[ $source_item ] ) && is_array( $seeded_items[ $target_item ] ), 'Subtitle reference item seeds have no native preimages.' );
		$source_data = array(
			'item_id'             => $source_item,
			'author_id'           => $users['owner'],
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => 'protected-local://subtitle-reference-completion/' . $suffix . '/source.vtt',
			'is_encrypted'        => 0,
			'original_filename'   => 'souŕce-' . $suffix . '\\subtitle.vtt',
			'language_code'       => 'pt_BR',
			'variant_label'       => 'Fonte de legendas',
			'version_role'        => 'subtitle',
			'is_primary'          => 0,
			'timeline_group'      => 'Cinema_Main',
			'source_version_id'   => null,
			'source_metadata'     => '{"fixture":"subtitle-reference-completion"}',
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => str_repeat( 'a', 64 ),
			'date_created'        => current_time( 'mysql' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed one inert native subtitle descriptor; no file or provider access occurs.
		editorial_rehearsal_assert( 1 === (int) $observer->insert( $versions_table, $source_data ) && '' === (string) $observer->last_error, 'Foreign subtitle seed failed.' );
		$source_version_id = (int) $observer->insert_id;
		$source_row        = $read_row( $observer, $versions_table, $source_version_id );
		editorial_rehearsal_assert( is_array( $source_row ), 'Foreign subtitle seed has no native postimage.' );
		$seeded_versions[ $source_version_id ] = array(
			'item_id' => $source_item,
			'row'     => $source_row,
		);
		$competitor_ids                        = array();
		$insert_seed_version                   = static function ( array $data ) use ( $observer, $versions_table, $read_row, &$seeded_versions ): int {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert one exact synthetic native subtitle row.
			editorial_rehearsal_assert( 1 === (int) $observer->insert( $versions_table, $data ) && '' === (string) $observer->last_error, 'Native subtitle track seed failed.' );
			$id  = (int) $observer->insert_id;
			$row = $read_row( $observer, $versions_table, $id );
			editorial_rehearsal_assert( is_array( $row ), 'Native subtitle track seed has no postimage.' );
			$seeded_versions[ $id ] = array(
				'item_id' => (int) $data['item_id'],
				'row'     => $row,
			);
			return $id;
		};
		$track_base                            = array(
			'author_id'           => $users['owner'],
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'is_encrypted'        => 0,
			'original_filename'   => 'competitor-' . $suffix . '\\subtitle.vtt',
			'language_code'       => 'pt-BR',
			'variant_label'       => 'Existing caption',
			'version_role'        => 'subtitle',
			'is_primary'          => 1,
			'timeline_group'      => 'cinema_main',
			'source_metadata'     => null,
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'date_created'        => current_time( 'mysql' ),
		);
		if ( $occupied ) {
			foreach ( array( array( 1000000001, str_repeat( 'a', 64 ) ), array( 1000000002, str_repeat( 'b', 64 ) ) ) as $index => $lineage ) {
				$competitor_ids[] = $insert_seed_version(
					array_merge(
						$track_base,
						array(
							'item_id'           => $target_item,
							'source_value'      => 'protected-local://subtitle-reference-completion/' . $suffix . '/ready-' . ( $index + 1 ) . '.vtt',
							'source_version_id' => $lineage[0],
							'source_hash'       => $lineage[1],
							'readiness_status'  => 'ready',
						)
					)
				);
			}
		} else {
			foreach ( array( 'pending', 'failed' ) as $index => $readiness ) {
				$competitor_ids[] = $insert_seed_version(
					array_merge(
						$track_base,
						array(
							'item_id'           => $target_item,
							'source_value'      => 'protected-local://subtitle-reference-completion/' . $suffix . '/unready-' . ( $index + 1 ) . '.vtt',
							'source_version_id' => null,
							'source_hash'       => str_repeat( (string) ( $index + 1 ), 64 ),
							'readiness_status'  => $readiness,
						)
					)
				);
			}
		}
		$other_track_id   = $insert_seed_version(
			array_merge(
				$track_base,
				array(
					'item_id'           => $target_item,
					'source_value'      => 'protected-local://subtitle-reference-completion/' . $suffix . '/other-track.vtt',
					'language_code'     => 'pt-BR',
					'timeline_group'    => 'commentary',
					'source_version_id' => null,
					'source_hash'       => str_repeat( 'c', 64 ),
					'readiness_status'  => 'ready',
				)
			)
		);
		$target_rows      = $read_item_versions( $observer, $target_item );
		$exact_track_rows = array_values(
			array_filter(
				$target_rows,
				static function ( array $row ): bool {
					return 'subtitle' === $row['version_role']
						&& 'pt-BR' === $row['language_code']
						&& 'cinema_main' === $row['timeline_group'];
				}
			)
		);
		if ( $occupied ) {
			editorial_rehearsal_assert( 2 === count( $exact_track_rows ), 'Occupied subtitle track seed is incomplete.' );
			editorial_rehearsal_assert(
				'ready' === $exact_track_rows[0]['readiness_status']
				&& 'ready' === $exact_track_rows[1]['readiness_status']
				&& $exact_track_rows[0]['source_version_id'] !== $exact_track_rows[1]['source_version_id']
				&& $cell_is_integer( $exact_track_rows[0]['source_version_id'], 1000000001 )
				&& $cell_is_integer( $exact_track_rows[1]['source_version_id'], 1000000002 )
				&& $source_row['source_hash'] === $exact_track_rows[0]['source_hash']
				&& $source_row['source_hash'] !== $exact_track_rows[1]['source_hash'],
				'Occupied competitor seeds did not prove independent lineages with equal and different hashes.'
			);
		} else {
			editorial_rehearsal_assert(
				2 === count( $exact_track_rows )
				&& array( 'pending', 'failed' ) === array_column( $exact_track_rows, 'readiness_status' ),
				'Healthy subtitle track seed did not retain both unready rows.'
			);
		}
		editorial_rehearsal_assert(
			'commentary' === (string) $read_row( $observer, $versions_table, $other_track_id )['timeline_group']
			&& 'ready' === (string) $read_row( $observer, $versions_table, $other_track_id )['readiness_status'],
			'Subtitle reference other-track seed is malformed.'
		);
		return array(
			'name'                => $name,
			'actor_id'            => $users['admin'],
			'source_item_id'      => $source_item,
			'target_item_id'      => $target_item,
			'source_version_id'   => $source_version_id,
			'source_row'          => $source_row,
			'competitor_ids'      => $competitor_ids,
			'other_track_id'      => $other_track_id,
			'initial_target_rows' => $target_rows,
		);
	};
	$assert_seed_rows_unchanged = static function ( wpdb $database, array $scenario ) use ( $read_row, $versions_table, &$seeded_versions ): void {
		$source_id       = $scenario['source_version_id'];
		$source_expected = $seeded_versions[ $source_id ]['row'];
		$source_actual   = $read_row( $database, $versions_table, $source_id );
		editorial_rehearsal_assert( is_array( $source_actual ) && $source_actual === $source_expected, 'Foreign subtitle source row changed.' );
		foreach ( array_merge( $scenario['competitor_ids'], array( $scenario['other_track_id'] ) ) as $id ) {
			$actual   = $read_row( $database, $versions_table, $id );
			$expected = $seeded_versions[ $id ]['row'];
			editorial_rehearsal_assert( is_array( $actual ) && $actual === $expected, 'Existing subtitle competitor or other track changed.' );
		}
	};
	$assert_control_delta       = static function ( wpdb $database, array $expected, int $offset, string $message ): void {
		$actual = array_slice( $database->transaction_controls, $offset );
		editorial_rehearsal_assert( $actual === $expected, $message );
	};
	$assert_finite_error        = static function ( $value, string $code, int $status ): void {
		editorial_rehearsal_assert( is_wp_error( $value ) && array( $code ) === $value->get_error_codes(), 'Subtitle reference operation returned an unexpected error family.' );
		$data = $value->get_error_data( $code );
		editorial_rehearsal_assert( is_array( $data ) && (int) ( $data['status'] ?? 0 ) === $status, 'Subtitle reference operation returned an unexpected finite status.' );
		if ( 500 === $status ) {
			editorial_rehearsal_assert( 'The linked media reference could not be saved.' === $value->get_error_message( $code ), 'Subtitle reference scope error message changed.' );
		}
	};

	try {
		editorial_rehearsal_assert( $observer instanceof wpdb, 'Subtitle reference rehearsal requires native WordPress wpdb.' );
		editorial_rehearsal_assert( isset( $users['admin'], $users['owner'], $users['generic'] ), 'Subtitle reference rehearsal principals are incomplete.' );
		wp_set_current_user( $users['admin'] );
		foreach ( array( $users['admin'], $users['owner'], $users['generic'] ) as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			editorial_rehearsal_assert( $user instanceof WP_User && (int) $user->ID === $user_id, 'Subtitle reference rehearsal user cache could not be warmed.' );
			$user->get_role_caps();
			get_user_meta( $user_id );
		}
		wp_set_current_user( $users['admin'] );
		$scenario_results = array();

		// Healthy owned transaction: inherit the source track and reuse one reference on repeat.
		$owned                 = $seed_scenario( 'healthy-owned', false );
		$owned_db              = $make_operation_database();
		$operation_databases[] = $owned_db;
		$owned_suppression     = (bool) $owned_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the operation's native connection for one real media-service call.
		$GLOBALS['wpdb'] = $owned_db;
		$assert_idle_autocommit( $owned_db, 'Owned healthy precondition' );
		$owned_control_offset = count( $owned_db->transaction_controls );
		$payload              = array( array( 'id' => $owned['source_version_id'] ) );
		$first                = $service->save_versions( $owned['target_item_id'], $payload );
		editorial_rehearsal_assert( true === $first, 'Owned subtitle reference insertion failed.' );
		editorial_rehearsal_assert( 0 === $owned_db->retirement_queries, 'Owned subtitle reference attempted competitor retirement.' );
		$assert_idle_autocommit( $owned_db, 'Owned healthy completion' );
		$assert_control_delta( $owned_db, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ), $owned_control_offset, 'Owned subtitle reference did not finish its exact transaction.' );
		$owned_rows = $read_item_versions( $observer, $owned['target_item_id'] );
		$owned_refs = $find_reference( $owned_rows, $owned );
		editorial_rehearsal_assert( 1 === count( $owned_refs ), 'Owned subtitle reference identity was not unique.' );
		$assert_reference( $owned_refs[0], $owned, $owned['source_row'] );
		$owned_reference_id = (int) $owned_refs[0]['id'];
		$assert_seed_rows_unchanged( $observer, $owned );
		$assert_lock_free( $observer, $owned['target_item_id'] );
		$owned_control_offset = count( $owned_db->transaction_controls );
		$second               = $service->save_versions( $owned['target_item_id'], $payload );
		editorial_rehearsal_assert( true === $second, 'Owned subtitle reference reuse failed.' );
		editorial_rehearsal_assert( 0 === $owned_db->retirement_queries, 'Repeated owned subtitle reference attempted competitor retirement.' );
		$assert_idle_autocommit( $owned_db, 'Owned repeated completion' );
		$assert_control_delta( $owned_db, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ), $owned_control_offset, 'Owned subtitle reference reuse changed transaction ownership.' );
		$owned_rows = $read_item_versions( $observer, $owned['target_item_id'] );
		$owned_refs = $find_reference( $owned_rows, $owned );
		editorial_rehearsal_assert( 1 === count( $owned_refs ) && $owned_reference_id === (int) $owned_refs[0]['id'], 'Owned repeated reference created a duplicate or changed identity.' );
		$assert_reference( $owned_refs[0], $owned, $owned['source_row'] );
		$assert_seed_rows_unchanged( $observer, $owned );
		$assert_lock_free( $observer, $owned['target_item_id'] );
		editorial_rehearsal_assert( $owned_suppression === (bool) $owned_db->suppress_errors, 'Owned healthy operation leaked wpdb error suppression.' );
		$created_references[ $owned_reference_id ] = array(
			'item_id' => $owned['target_item_id'],
			'row'     => $owned_refs[0],
		);
		$scenario_results['healthy_owned']         = true;

		// Healthy borrowed transaction: observer remains old until the fixture-owned commit.
		$borrowed              = $seed_scenario( 'healthy-borrowed', false );
		$borrowed_db           = $make_operation_database();
		$operation_databases[] = $borrowed_db;
		$borrowed_suppression  = (bool) $borrowed_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the caller-owned transaction connection for one real service call.
		$GLOBALS['wpdb'] = $borrowed_db;
		$assert_idle_autocommit( $borrowed_db, 'Borrowed healthy precondition' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Explicit fixture-owned caller transaction.
		editorial_rehearsal_assert( 0 === $borrowed_db->query( 'START TRANSACTION' ) && '' === (string) $borrowed_db->last_error, 'Borrowed healthy caller transaction did not start.' );
		$fixture_transactions[]  = $borrowed_db;
		$borrowed_control_offset = count( $borrowed_db->transaction_controls );
		$borrowed_payload        = array( array( 'id' => $borrowed['source_version_id'] ) );
		editorial_rehearsal_assert( true === $service->save_versions( $borrowed['target_item_id'], $borrowed_payload ), 'Borrowed subtitle reference insertion failed.' );
		editorial_rehearsal_assert( true === $service->save_versions( $borrowed['target_item_id'], $borrowed_payload ), 'Borrowed subtitle reference reuse failed.' );
		editorial_rehearsal_assert( 0 === $borrowed_db->retirement_queries, 'Borrowed subtitle reference attempted competitor retirement.' );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $borrowed_db ), 'Borrowed subtitle reference took caller transaction ownership.' );
		$assert_control_delta( $borrowed_db, array(), $borrowed_control_offset, 'Borrowed subtitle reference issued transaction ownership controls.' );
		$pending_rows = $read_item_versions( $borrowed_db, $borrowed['target_item_id'] );
		$pending_refs = $find_reference( $pending_rows, $borrowed );
		editorial_rehearsal_assert( 1 === count( $pending_refs ), 'Borrowed subtitle reference was not pending exactly once on its writer.' );
		$assert_reference( $pending_refs[0], $borrowed, $borrowed['source_row'] );
		$pending_seed_rows = array_values( array_filter( $pending_rows, static fn( array $row ): bool => (int) ( $row['source_version_id'] ?? 0 ) !== $borrowed['source_version_id'] ) );
		editorial_rehearsal_assert( $pending_seed_rows === $borrowed['initial_target_rows'], 'Borrowed healthy completion changed an unready or other-track row.' );
		$observer_old_rows = $read_item_versions( $observer, $borrowed['target_item_id'] );
		editorial_rehearsal_assert( $observer_old_rows === $borrowed['initial_target_rows'], 'Independent observer saw borrowed subtitle writes before caller commit.' );
		$assert_seed_rows_unchanged( $observer, $borrowed );
		$borrowed_reference_id = (int) $pending_refs[0]['id'];
		$assert_lock_free( $observer, $borrowed['target_item_id'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Explicit fixture-owned caller commit after proving independent invisibility.
		editorial_rehearsal_assert( 0 === $borrowed_db->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && '' === (string) $borrowed_db->last_error, 'Borrowed healthy caller commit failed.' );
		array_pop( $fixture_transactions );
		$assert_idle_autocommit( $borrowed_db, 'Borrowed healthy caller commit' );
		$borrowed_rows = $read_item_versions( $observer, $borrowed['target_item_id'] );
		$borrowed_refs = $find_reference( $borrowed_rows, $borrowed );
		editorial_rehearsal_assert( 1 === count( $borrowed_refs ) && $borrowed_reference_id === (int) $borrowed_refs[0]['id'], 'Borrowed commit did not expose the single exact reference.' );
		$assert_reference( $borrowed_refs[0], $borrowed, $borrowed['source_row'] );
		$assert_seed_rows_unchanged( $observer, $borrowed );
		$assert_lock_free( $observer, $borrowed['target_item_id'] );
		editorial_rehearsal_assert( $borrowed_suppression === (bool) $borrowed_db->suppress_errors, 'Borrowed healthy operation leaked wpdb error suppression.' );
		$created_references[ $borrowed_reference_id ] = array(
			'item_id' => $borrowed['target_item_id'],
			'row'     => $borrowed_refs[0],
		);
		$scenario_results['healthy_borrowed_commit']  = true;

		// Occupied owned track: both ready competitors remain byte-for-byte unchanged.
		$occupied_owned             = $seed_scenario( 'occupied-owned', true );
		$occupied_owned_db          = $make_operation_database();
		$operation_databases[]      = $occupied_owned_db;
		$occupied_owned_suppression = (bool) $occupied_owned_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind one disposable native operation connection.
		$GLOBALS['wpdb'] = $occupied_owned_db;
		$assert_idle_autocommit( $occupied_owned_db, 'Occupied owned precondition' );
		$control_offset  = count( $occupied_owned_db->transaction_controls );
		$occupied_result = $service->save_versions( $occupied_owned['target_item_id'], array( array( 'id' => $occupied_owned['source_version_id'] ) ) );
		$assert_finite_error( $occupied_result, 'media_reference_subtitle_track_conflict', 409 );
		$assert_idle_autocommit( $occupied_owned_db, 'Occupied owned conflict' );
		$assert_control_delta( $occupied_owned_db, array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $control_offset, 'Occupied owned conflict changed transaction ownership.' );
		editorial_rehearsal_assert( 0 === $occupied_owned_db->operation_writes && 0 === $occupied_owned_db->media_writes && 0 === $occupied_owned_db->retirement_queries, 'Occupied owned conflict issued a database write or retirement.' );
		editorial_rehearsal_assert( $occupied_owned_suppression === (bool) $occupied_owned_db->suppress_errors, 'Occupied owned conflict leaked wpdb error suppression.' );
		editorial_rehearsal_assert( $occupied_owned['initial_target_rows'] === $read_item_versions( $observer, $occupied_owned['target_item_id'] ), 'Occupied owned conflict changed a target version preimage.' );
		$assert_seed_rows_unchanged( $observer, $occupied_owned );
		editorial_rehearsal_assert( array() === $find_reference( $read_item_versions( $observer, $occupied_owned['target_item_id'] ), $occupied_owned ), 'Occupied owned conflict created a reference.' );
		$assert_lock_free( $observer, $occupied_owned['target_item_id'] );
		$scenario_results['occupied_owned_preserved'] = true;

		// Occupied borrowed track: the service cannot take the caller's transaction controls.
		$occupied_borrowed             = $seed_scenario( 'occupied-borrowed', true );
		$occupied_borrowed_db          = $make_operation_database();
		$operation_databases[]         = $occupied_borrowed_db;
		$occupied_borrowed_suppression = (bool) $occupied_borrowed_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind one disposable caller connection.
		$GLOBALS['wpdb'] = $occupied_borrowed_db;
		$assert_idle_autocommit( $occupied_borrowed_db, 'Occupied borrowed precondition' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Explicit fixture-owned caller transaction.
		editorial_rehearsal_assert( 0 === $occupied_borrowed_db->query( 'START TRANSACTION' ) && '' === (string) $occupied_borrowed_db->last_error, 'Occupied borrowed caller transaction did not start.' );
		$fixture_transactions[] = $occupied_borrowed_db;
		$control_offset         = count( $occupied_borrowed_db->transaction_controls );
		$occupied_result        = $service->save_versions( $occupied_borrowed['target_item_id'], array( array( 'id' => $occupied_borrowed['source_version_id'] ) ) );
		$assert_finite_error( $occupied_result, 'media_reference_subtitle_track_conflict', 409 );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $occupied_borrowed_db ), 'Occupied borrowed conflict changed caller transaction ownership.' );
		$assert_control_delta( $occupied_borrowed_db, array(), $control_offset, 'Occupied borrowed conflict issued transaction controls.' );
		editorial_rehearsal_assert( 0 === $occupied_borrowed_db->operation_writes && 0 === $occupied_borrowed_db->media_writes && 0 === $occupied_borrowed_db->retirement_queries, 'Occupied borrowed conflict issued a database write or retirement.' );
		editorial_rehearsal_assert( $occupied_borrowed_suppression === (bool) $occupied_borrowed_db->suppress_errors, 'Occupied borrowed conflict leaked wpdb error suppression.' );
		editorial_rehearsal_assert( $occupied_borrowed['initial_target_rows'] === $read_item_versions( $occupied_borrowed_db, $occupied_borrowed['target_item_id'] ), 'Occupied borrowed writer changed a version preimage.' );
		editorial_rehearsal_assert( $occupied_borrowed['initial_target_rows'] === $read_item_versions( $observer, $occupied_borrowed['target_item_id'] ), 'Occupied borrowed observer changed before caller rollback.' );
		$assert_seed_rows_unchanged( $observer, $occupied_borrowed );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- The fixture owns this caller rollback.
		editorial_rehearsal_assert( 0 === $occupied_borrowed_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === (string) $occupied_borrowed_db->last_error, 'Occupied borrowed caller rollback failed.' );
		array_pop( $fixture_transactions );
		$assert_idle_autocommit( $occupied_borrowed_db, 'Occupied borrowed caller rollback' );
		editorial_rehearsal_assert( $occupied_borrowed['initial_target_rows'] === $read_item_versions( $observer, $occupied_borrowed['target_item_id'] ), 'Occupied borrowed rollback changed a version preimage.' );
		$assert_lock_free( $observer, $occupied_borrowed['target_item_id'] );
		$scenario_results['occupied_borrowed_preserved'] = true;

		// Owned driver drift happens only after the successful post-write absence SELECT.
		$driver_drift          = $seed_scenario( 'driver-drift-owned', false );
		$driver_db             = $make_operation_database();
		$operation_databases[] = $driver_db;
		$successor             = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$successor->set_prefix( $observer->prefix );
		$successor_databases[] = $successor;
		$successor_before      = array(
			'num_queries'     => $successor->num_queries,
			'last_error'      => $successor->last_error,
			'suppress_errors' => (bool) $successor->suppress_errors,
		);
		$driver_db->drift_mode = 'driver';
		$driver_db->successor  = $successor;
		$driver_suppression    = (bool) $driver_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the admitted driver until the one post-write drift callback.
		$GLOBALS['wpdb'] = $driver_db;
		$assert_idle_autocommit( $driver_db, 'Owned driver-drift precondition' );
		$control_offset = count( $driver_db->transaction_controls );
		$driver_result  = $service->save_versions( $driver_drift['target_item_id'], array( array( 'id' => $driver_drift['source_version_id'] ) ) );
		$assert_finite_error( $driver_result, 'media_reference_save_failed', 500 );
		editorial_rehearsal_assert( 1 === $driver_db->drift_fired && true === $driver_db->drift_context_applied, 'Driver drift did not occur after the post-write absence proof.' );
		$probe_exclusions = array_column( $driver_db->completion_probes, 'excluded_id' );
		$probe_results    = array_column( $driver_db->completion_probes, 'result' );
		editorial_rehearsal_assert( 2 === count( $driver_db->completion_probes ) && 0 === $probe_exclusions[0] && is_int( $probe_exclusions[1] ) && $probe_exclusions[1] > 0, 'Driver drift did not observe the exact prewrite and postwrite competitor proofs.' );
		editorial_rehearsal_assert( array( 0, 0 ) === $probe_results, 'Driver drift callback followed a nonempty or failed competitor proof.' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the operation driver to inspect its rollback and cleanup evidence.
		$GLOBALS['wpdb'] = $driver_db;
		wp_set_current_user( $users['admin'] );
		$assert_idle_autocommit( $driver_db, 'Owned driver-drift cleanup' );
		$assert_control_delta( $driver_db, array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $control_offset, 'Owned driver drift committed or lost its original rollback.' );
		editorial_rehearsal_assert( 0 === $driver_db->retirement_queries && $driver_db->media_writes > 0, 'Driver drift did not follow a persisted reference postimage without retirement.' );
		editorial_rehearsal_assert( $driver_suppression === (bool) $driver_db->suppress_errors, 'Owned driver drift leaked original wpdb error suppression.' );
		editorial_rehearsal_assert(
			$successor_before['num_queries'] === $successor->num_queries
			&& $successor_before['last_error'] === $successor->last_error
			&& $successor_before['suppress_errors'] === (bool) $successor->suppress_errors,
			'Successor wpdb state changed after owned driver drift.'
		);
		editorial_rehearsal_assert( $driver_drift['initial_target_rows'] === $read_item_versions( $observer, $driver_drift['target_item_id'] ), 'Owned driver drift did not roll back the pending subtitle reference.' );
		$assert_seed_rows_unchanged( $observer, $driver_drift );
		editorial_rehearsal_assert( array() === $find_reference( $read_item_versions( $observer, $driver_drift['target_item_id'] ), $driver_drift ), 'Owned driver drift exposed a rolled-back subtitle reference.' );
		$assert_lock_free( $observer, $driver_drift['target_item_id'] );
		$scenario_results['owned_driver_drift_rolled_back'] = true;

		// Borrowed principal drift preserves caller ownership and is rolled back by this fixture.
		$principal_drift           = $seed_scenario( 'principal-drift-borrowed', false );
		$principal_db              = $make_operation_database();
		$operation_databases[]     = $principal_db;
		$principal_db->drift_mode  = 'principal';
		$principal_db->switch_user = $users['generic'];
		$principal_suppression     = (bool) $principal_db->suppress_errors;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the caller connection before its actor drift callback.
		$GLOBALS['wpdb'] = $principal_db;
		$assert_idle_autocommit( $principal_db, 'Borrowed principal-drift precondition' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Explicit fixture-owned caller transaction.
		editorial_rehearsal_assert( 0 === $principal_db->query( 'START TRANSACTION' ) && '' === (string) $principal_db->last_error, 'Principal-drift caller transaction did not start.' );
		$fixture_transactions[] = $principal_db;
		$control_offset         = count( $principal_db->transaction_controls );
		$principal_result       = $service->save_versions( $principal_drift['target_item_id'], array( array( 'id' => $principal_drift['source_version_id'] ) ) );
		$assert_finite_error( $principal_result, 'media_reference_save_failed', 500 );
		editorial_rehearsal_assert( 1 === $principal_db->drift_fired && true === $principal_db->drift_context_applied && $users['generic'] === $principal_db->drifted_principal_id, 'Principal drift did not occur after the post-write absence proof.' );
		$probe_exclusions = array_column( $principal_db->completion_probes, 'excluded_id' );
		$probe_results    = array_column( $principal_db->completion_probes, 'result' );
		editorial_rehearsal_assert( 2 === count( $principal_db->completion_probes ) && 0 === $probe_exclusions[0] && $probe_exclusions[1] > 0 && array( 0, 0 ) === $probe_results, 'Principal drift did not follow exact empty prewrite and postwrite proofs.' );
		wp_set_current_user( $users['admin'] );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $principal_db ), 'Borrowed principal drift took caller transaction ownership.' );
		$assert_control_delta( $principal_db, array(), $control_offset, 'Borrowed principal drift issued transaction controls.' );
		editorial_rehearsal_assert( 0 === $principal_db->retirement_queries && $principal_db->media_writes > 0, 'Principal drift did not follow a persisted reference postimage without retirement.' );
		editorial_rehearsal_assert( $principal_suppression === (bool) $principal_db->suppress_errors, 'Borrowed principal drift leaked wpdb error suppression.' );
		$pending_rows = $read_item_versions( $principal_db, $principal_drift['target_item_id'] );
		$pending_refs = $find_reference( $pending_rows, $principal_drift );
		editorial_rehearsal_assert( 1 === count( $pending_refs ), 'Principal drift lost the caller-owned pending reference before rollback.' );
		$assert_reference( $pending_refs[0], $principal_drift, $principal_drift['source_row'] );
		$pending_seed_rows = array_values( array_filter( $pending_rows, static fn( array $row ): bool => (int) ( $row['source_version_id'] ?? 0 ) !== $principal_drift['source_version_id'] ) );
		editorial_rehearsal_assert( $pending_seed_rows === $principal_drift['initial_target_rows'], 'Principal drift changed a seeded unready or other-track row before rollback.' );
		editorial_rehearsal_assert( $principal_drift['initial_target_rows'] === $read_item_versions( $observer, $principal_drift['target_item_id'] ), 'Principal drift exposed a borrowed write before caller rollback.' );
		$assert_seed_rows_unchanged( $observer, $principal_drift );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- The fixture, not the service, owns rollback of this caller transaction.
		editorial_rehearsal_assert( 0 === $principal_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === (string) $principal_db->last_error, 'Principal-drift caller rollback failed.' );
		array_pop( $fixture_transactions );
		wp_set_current_user( $users['admin'] );
		$assert_idle_autocommit( $principal_db, 'Borrowed principal-drift caller rollback' );
		editorial_rehearsal_assert( $principal_drift['initial_target_rows'] === $read_item_versions( $observer, $principal_drift['target_item_id'] ), 'Principal-drift caller rollback changed a version preimage.' );
		$assert_seed_rows_unchanged( $observer, $principal_drift );
		editorial_rehearsal_assert( array() === $find_reference( $read_item_versions( $observer, $principal_drift['target_item_id'] ), $principal_drift ), 'Principal-drift rollback left a subtitle reference.' );
		$assert_lock_free( $observer, $principal_drift['target_item_id'] );
		$scenario_results['borrowed_principal_drift_rolled_back'] = true;

		editorial_rehearsal_assert( 0 === $http_attempts, 'Subtitle reference completion attempted provider HTTP.' );
		$retirement_query_total = array_sum( array_map( static fn( wpdb $database ): int => $database->retirement_queries, $operation_databases ) );
		editorial_rehearsal_assert( 0 === $retirement_query_total, 'A subtitle reference path attempted competitor retirement.' );
		$schema_change_total = array_sum( array_map( static fn( wpdb $database ): int => $database->schema_changes, $operation_databases ) );
		editorial_rehearsal_assert( 0 === $schema_change_total, 'Subtitle reference operations attempted schema changes.' );
		foreach ( $seeded_versions as $id => $record ) {
			$actual = $read_row( $observer, $versions_table, (int) $id );
			editorial_rehearsal_assert( is_array( $actual ) && $actual === $record['row'], 'Fixture cleanup found an unexplained seeded-version postimage.' );
		}
		foreach ( $created_references as $id => $record ) {
			$actual = $read_row( $observer, $versions_table, (int) $id );
			editorial_rehearsal_assert( is_array( $actual ) && $actual === $record['row'], 'Fixture cleanup found an unexplained created-reference postimage.' );
		}
		foreach ( $seeded_items as $id => $row ) {
			$actual = $read_row( $observer, $items_table, (int) $id );
			editorial_rehearsal_assert( is_array( $actual ) && $actual === $row, 'Fixture cleanup found an unexplained item-row postimage.' );
		}
		foreach ( $created_references as $id => $record ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only an exact reference whose complete native postimage was proved above.
			editorial_rehearsal_assert(
				1 === (int) $observer->delete(
					$versions_table,
					array(
						'id'      => (int) $id,
						'item_id' => (int) $record['item_id'],
					)
				) && '' === (string) $observer->last_error,
				'Exact fixture reference cleanup failed.'
			);
		}
		foreach ( $seeded_versions as $id => $record ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only an exact seeded row after full-preimage verification.
			editorial_rehearsal_assert(
				1 === (int) $observer->delete(
					$versions_table,
					array(
						'id'      => (int) $id,
						'item_id' => (int) $record['item_id'],
					)
				) && '' === (string) $observer->last_error,
				'Exact fixture subtitle cleanup failed.'
			);
		}
		foreach ( $seeded_items as $id => $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only the exact fixture item after full-preimage verification.
			editorial_rehearsal_assert(
				1 === (int) $observer->delete(
					$items_table,
					array(
						'id'        => (int) $id,
						'slug'      => $row['slug'],
						'author_id' => (int) $row['author_id'],
					)
				) && '' === (string) $observer->last_error,
				'Exact fixture item cleanup failed.'
			);
		}
		foreach ( array_keys( $seeded_versions + array_fill_keys( array_keys( $created_references ), null ) ) as $id ) {
			editorial_rehearsal_assert( null === $read_row( $observer, $versions_table, (int) $id ), 'Exact fixture version cleanup left a row.' );
		}
		foreach ( array_keys( $seeded_items ) as $id ) {
			editorial_rehearsal_assert( null === $read_row( $observer, $items_table, (int) $id ), 'Exact fixture item cleanup left a row.' );
		}
		$observer->suppress_errors( $original_suppression );
		return array(
			'real_wpdb'                            => true,
			'provider_http_attempts'               => $http_attempts,
			'healthy_owned_idempotent'             => $scenario_results['healthy_owned'],
			'healthy_borrowed_committed'           => $scenario_results['healthy_borrowed_commit'],
			'occupied_owned_preserved'             => $scenario_results['occupied_owned_preserved'],
			'occupied_borrowed_preserved'          => $scenario_results['occupied_borrowed_preserved'],
			'owned_driver_drift_rolled_back'       => $scenario_results['owned_driver_drift_rolled_back'],
			'borrowed_principal_drift_rolled_back' => $scenario_results['borrowed_principal_drift_rolled_back'],
			'retirement_queries'                   => $retirement_query_total,
			'schema_changes'                       => $schema_change_total,
			'cleanup_verified'                     => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrap connection before fixture cleanup.
		$GLOBALS['wpdb'] = $observer;
		wp_set_current_user( $original_user );
		foreach ( $fixture_transactions as $database ) {
			if ( true === Free_Library_Transaction_State::is_active( $database ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Release only a caller transaction explicitly started by this fixture.
				$database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
		}
		foreach ( $operation_databases as $database ) {
			if ( $database instanceof wpdb ) {
				$database->close();
			}
		}
		foreach ( $successor_databases as $database ) {
			if ( $database instanceof wpdb ) {
				$database->close();
			}
		}
		$observer->suppress_errors( $original_suppression );
	}
}
