<?php
/**
 * Installed MCP composition private-page acceptance profile.
 *
 * @package FreeLibrary\Tests\Integration
 */

/**
 * Seed and measure a real installed-host private direct-grant page.
 *
 * @param array<string,int> $actors Existing native composition principals.
 * @return array<string,mixed> Numeric budgets/measurements and metadata-only controls.
 * @throws RuntimeException When a fixed contract assertion fails.
 */
function mcp_editor_composition_private_page_profile( array $actors ): array {
	global $wpdb;

	$failed           = false;
	$assert           = static function ( $ok, string $label ) use ( &$failed ): void {
		if ( ! $ok ) {
			$failed = true;
			printf( "FAIL mcp_editor.private_page stage=%s\n", esc_html( sanitize_key( $label ) ) );
			throw new RuntimeException( 'private_page_assertion_failed' );
		}
	};
	$db               = $wpdb;
	$previous_user    = get_current_user_id();
	$driver_ready     = false;
	$owns_transaction = false;
	$report           = array();

	try {
		$assert(
			$db instanceof wpdb && 'wpdb' === get_class( $db ) && $GLOBALS['wpdb'] === $db && 'mcp_editor' === (string) DB_NAME
			&& defined( 'WP_CLI' ) && true === WP_CLI && '1' === getenv( 'MCP_EDITOR_COMPOSITION' )
			&& '' === $db->last_error,
			'native_driver_precondition'
		);
		$assert( false === Free_Library_Transaction_State::is_active( $db ) && '' === $db->last_error, 'native_driver_idle' );
		$driver_ready = true;

		$approval_file = function_exists( 'iarf_user_is_approved' )
			? str_replace( '\\', '/', (string) ( new ReflectionFunction( 'iarf_user_is_approved' ) )->getFileName() )
			: '';
		$cache_flag    = $GLOBALS['_wp_using_ext_object_cache'] ?? null;
		$assert(
			class_exists( 'IARF_LMS_Library_Gateway' ) && class_exists( 'IARF_LMS_Library_Authoring_Gateway' )
			&& str_ends_with( $approval_file, '/iarf-network/inc/security-core.php' )
			&& defined( 'BP_VERSION' ) && function_exists( 'bp_is_active' ) && true === bp_is_active( 'groups' )
			&& function_exists( 'groups_get_user_groups' ) && true === Free_Library_Group_Adapter::has_management_provider()
			&& function_exists( 'wp_using_ext_object_cache' ) && in_array( wp_using_ext_object_cache(), array( null, false ), true )
			&& ( null === $cache_flag || false === $cache_flag )
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_file -- Prove the installed host has no object-cache drop-in.
			&& ! is_file( WP_CONTENT_DIR . '/object-cache.php' )
			&& isset( $GLOBALS['wp_object_cache'] ) && $GLOBALS['wp_object_cache'] instanceof WP_Object_Cache
			&& 'WP_Object_Cache' === get_class( $GLOBALS['wp_object_cache'] ),
			'real_network_groups_default_cache'
		);
		$assert( false === free_library_localization_feature_enabled() && false === free_library_variant_player_feature_enabled(), 'library_features_off' );

		$admin    = (int) ( $actors['admin'] ?? 0 );
		$learner  = (int) ( $actors['learner'] ?? 0 );
		$outsider = (int) ( $actors['outsider'] ?? 0 );
		$assert(
			min( $admin, $learner, $outsider ) > 0 && 3 === count( array_unique( array( $admin, $learner, $outsider ) ) )
			&& get_userdata( $admin ) instanceof WP_User,
			'distinct_native_actors'
		);
		foreach ( array( $learner, $outsider ) as $reader_id ) {
			$reader = get_userdata( $reader_id );
			$groups = groups_get_user_groups( $reader_id );
			$assert(
				$reader instanceof WP_User && (int) $reader->ID === $reader_id
				&& in_array( 'subscriber', (array) $reader->roles, true )
				&& ! user_can( $reader_id, 'manage_options' ) && ! user_can( $reader_id, 'edit_others_posts' )
				&& true === iarf_user_is_approved( $reader_id )
				&& true === Free_Library_Membership_Adapter::is_approved_principal( $reader_id )
				&& is_array( $groups ) && isset( $groups['groups'] ) && is_array( $groups['groups'] ) && array() === $groups['groups'],
				'approved_subscriber_without_groups'
			);
		}

		$library_db = Free_Library_Database::instance();
		$tables     = array();
		foreach ( array( 'items', 'item_versions', 'shared_access', 'collections', 'terms', 'term_relationships', 'collection_relationships' ) as $name ) {
			$tables[ $name ] = $library_db->get_table_name( $name );
			$assert( is_string( $tables[ $name ] ) && '' !== $tables[ $name ], 'library_table_map' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared read of the existing canonical Book term in the installed disposable database.
		$book_rows = $db->get_results(
			$db->prepare( 'SELECT term_id,logical_archetype,media_type FROM %i WHERE taxonomy = %s AND slug = %s', $tables['terms'], 'type', 'book' ),
			ARRAY_A
		);
		$assert(
			is_array( $book_rows ) && 1 === count( $book_rows ) && '' === $db->last_error
			&& (int) $book_rows[0]['term_id'] > 0 && 'singular' === $book_rows[0]['logical_archetype']
			&& 'document' === $book_rows[0]['media_type'],
			'canonical_book_term'
		);
		$book_id = (int) $book_rows[0]['term_id'];
		$insert  = static function ( string $suffix, array $row, string $label, bool $has_id = true ) use ( $assert, $db ): int {
			$id = 0;
			try {
				$id = mcp_editor_composition_insert( $suffix, $row );
			} catch ( Throwable ) {
				$assert( false, $label . '_insert' );
			}
			$assert( $GLOBALS['wpdb'] === $db && '' === $db->last_error && ( ! $has_id || $id > 0 ), $label . '_ack_identity' );
			return $id;
		};

		wp_set_current_user( $admin );
		$assert( get_current_user_id() === $admin, 'admin_seed_principal' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One bounded transaction owns the exact synthetic setup rows.
		$started          = $db->query( 'START TRANSACTION' );
		$started_error    = $db->last_error;
		$owns_transaction = true === Free_Library_Transaction_State::is_active( $db );
		$assert( false !== $started && '' === $started_error && $GLOBALS['wpdb'] === $db && $owns_transaction, 'setup_transaction_start' );

		$token            = bin2hex( random_bytes( 12 ) );
		$seed_date        = '2026-11-02 12:00:00';
		$item_ids         = array();
		$granted_ids      = array();
		$grant_ids        = array();
		$version_ids      = array();
		$versions_by_item = array();
		for ( $i = 1; $i <= 101; ++$i ) {
			$item_id    = $insert(
				'free_library_items',
				array(
					'parent_id'            => 0,
					'translation_group_id' => null,
					'language_code'        => 'en',
					'content_revision'     => 1,
					'title'                => 'Private page fixture ' . $i,
					'slug'                 => 'mcp-private-page-' . $token . '-' . $i,
					'description'          => 'Synthetic private page metadata.',
					'date_display'         => '1983',
					'date_start'           => '1983-01-01 00:00:00',
					'date_end'             => '1983-12-31 00:00:00',
					'author_id'            => $admin,
					'status'               => 'publish',
					'date_created'         => $seed_date,
					'date_modified'        => $seed_date,
					'item_author'          => 'Fixture Author',
					'publisher'            => 'Fixture publisher',
					'container_title'      => 'Fixture series',
					'identifier_1'         => 'MCP-1',
					'identifier_2'         => 'MCP-2',
					'part_detail_1'        => 'Part one',
					'part_detail_2'        => 'Part two',
					'extent'               => '10 pages',
					'is_recommendation'    => 0,
					'is_unlisted'          => 0,
					'post_to_activity'     => 0,
					'tags'                 => 'mcp,fixture',
					'access_level'         => 'default',
					'menu_order'           => 0,
					'lms_mode'             => 0,
					'extra_data'           => '{}',
					'visibility'           => 'private',
					'sharing_token'        => null,
				),
				'item_seed'
			);
			$item_ids[] = $item_id;
			$insert(
				'free_library_term_relationships',
				array(
					'item_id' => $item_id,
					'term_id' => $book_id,
				),
				'book_relation_seed',
				false
			);
			foreach ( array( 'en', 'de' ) as $language ) {
				$role      = 'en' === $language ? 'main' : 'translated_document';
				$reference = Free_Library_Local_Storage::PROTECTED_SCHEME . 'mcp-private-page/' . $token . '/' . $item_id . '/' . $language . '.pdf';
				$assert( true === Free_Library_Local_Storage::is_protected_reference( $reference ), 'protected_fixture_locator' );
				$version_id                     = $insert(
					'free_library_item_versions',
					array(
						'item_id'             => $item_id,
						'author_id'           => $admin,
						'file_type'           => 'pdf',
						'source_type'         => 'local_file',
						'source_value'        => $reference,
						'is_encrypted'        => 0,
						'original_filename'   => 'private-page-' . $language . '.pdf',
						'language_code'       => $language,
						'variant_label'       => '',
						'version_role'        => $role,
						'is_primary'          => 'en' === $language ? 1 : 0,
						'timeline_group'      => 'original',
						'source_version_id'   => null,
						'source_metadata'     => '{}',
						'readiness_status'    => 'ready',
						'playback_compatible' => 1,
						'provider_managed'    => 0,
						'source_hash'         => hash( 'sha256', 'local_file:' . $reference ),
						'date_created'        => $seed_date,
					),
					'version_seed'
				);
				$version_ids[]                  = $version_id;
				$versions_by_item[ $item_id ][] = array(
					'id'            => $version_id,
					'language_code' => $language,
					'version_role'  => $role,
				);
			}
			if ( $i <= 100 ) {
				$grant_ids[]   = $insert(
					'free_library_shared_access',
					array(
						'entity_type' => 'item',
						'entity_id'   => $item_id,
						'user_id'     => $learner,
						'date_shared' => $seed_date,
					),
					'direct_grant_seed'
				);
				$granted_ids[] = $item_id;
			}
		}
		$assert( count( $item_ids ) === count( array_unique( $item_ids ) ) && count( $grant_ids ) === count( array_unique( $grant_ids ) ), 'seed_ids_unique' );

		$select  = static function ( string $table, string $column, array $ids, string $order, string $filter = '', array $extra = array() ) use ( $assert, $db ): array {
			$sql = 'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')' . $filter . ' ORDER BY ' . $order;
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Ordering fragments are fixed here; table, column, row IDs and filter value are prepared.
			$prepared = $db->prepare( $sql, array_merge( array( $table, $column ), $ids, $extra ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Complete prepared row images of the owned synthetic cohort.
			$rows = $db->get_results( $prepared, ARRAY_A );
			$assert( is_array( $rows ) && '' === $db->last_error && $GLOBALS['wpdb'] === $db, 'owned_row_snapshot_read' );
			return $rows;
		};
		$capture = static function () use ( $select, $tables, $item_ids ): array {
			return array(
				'items'       => $select( $tables['items'], 'id', $item_ids, 'id' ),
				'versions'    => $select( $tables['item_versions'], 'item_id', $item_ids, 'id' ),
				'grants'      => $select( $tables['shared_access'], 'entity_id', $item_ids, 'id', ' AND entity_type = %s', array( 'item' ) ),
				'terms'       => $select( $tables['term_relationships'], 'item_id', $item_ids, 'item_id,term_id' ),
				'collections' => $select( $tables['collection_relationships'], 'item_id', $item_ids, 'item_id,collection_id' ),
			);
		};
		$before  = $capture();
		$assert(
			101 === count( $before['items'] ) && 202 === count( $before['versions'] )
			&& 100 === count( $before['grants'] ) && 101 === count( $before['terms'] ) && array() === $before['collections'],
			'owned_cohort_shape'
		);
		$assert(
			array_map( 'intval', array_column( $before['items'], 'id' ) ) === $item_ids
			&& array_map( 'intval', array_column( $before['versions'], 'id' ) ) === $version_ids
			&& array_map( 'intval', array_column( $before['grants'], 'id' ) ) === $grant_ids
			&& array_map( 'intval', array_column( $before['grants'], 'entity_id' ) ) === $granted_ids
			&& array_map( 'intval', array_column( $before['terms'], 'item_id' ) ) === $item_ids,
			'owned_row_identities'
		);
		foreach ( $before['items'] as $item ) {
			$assert(
				0 === (int) $item['parent_id'] && $admin === (int) $item['author_id']
				&& 'publish' === $item['status'] && 'private' === $item['visibility']
				&& $seed_date === $item['date_created'] && $seed_date === $item['date_modified']
				&& 0 === (int) $item['lms_mode'] && '{}' === $item['extra_data'] && '' === (string) ( $item['sharing_token'] ?? '' ),
				'private_owned_item_shape'
			);
		}
		foreach ( $before['grants'] as $grant ) {
			$assert( 'item' === $grant['entity_type'] && $learner === (int) $grant['user_id'] && $seed_date === $grant['date_shared'], 'direct_grant_shape' );
		}
		foreach ( $before['terms'] as $relation ) {
			$assert( $book_id === (int) $relation['term_id'], 'book_relation_shape' );
		}
		$version_counts = array();
		foreach ( $before['versions'] as $version ) {
			$item_id                    = (int) $version['item_id'];
			$lang                       = (string) $version['language_code'];
			$version_counts[ $item_id ] = ( $version_counts[ $item_id ] ?? 0 ) + 1;
			$assert(
				'pdf' === $version['file_type'] && 'local_file' === $version['source_type']
				&& true === Free_Library_Local_Storage::is_protected_reference( (string) $version['source_value'] )
				&& 'ready' === $version['readiness_status'] && 0 === (int) $version['provider_managed']
				&& '{}' === $version['source_metadata']
				&& ( ( 'en' === $lang && 'main' === $version['version_role'] && 1 === (int) $version['is_primary'] )
					|| ( 'de' === $lang && 'translated_document' === $version['version_role'] && 0 === (int) $version['is_primary'] ) ),
				'protected_pdf_metadata_shape'
			);
		}
		foreach ( $item_ids as $item_id ) {
			$assert( 2 === ( $version_counts[ $item_id ] ?? 0 ), 'two_versions_per_item' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Commit only the checked synthetic setup transaction.
		$committed = $db->query( 'COMMIT' );
		$assert( false !== $committed && '' === $db->last_error && $GLOBALS['wpdb'] === $db && false === Free_Library_Transaction_State::is_active( $db ), 'setup_transaction_commit' );
		$owns_transaction = false;

		$service = new Free_Library_Item_Read_Service();
		$assert( $service instanceof Free_Library_Item_Read_Service, 'real_item_read_service' );
		$params       = array(
			'include'     => $item_ids,
			'per_page'    => 100,
			'page'        => 1,
			'count_total' => true,
			'orderby'     => 'date_created',
			'order'       => 'DESC',
		);
		$expected_ids = $granted_ids;
		rsort( $expected_ids, SORT_NUMERIC );
		$assert_page = static function ( $result, array $ids, int $total ) use ( $assert, $versions_by_item ): void {
			$assert( is_array( $result ) && is_array( $result['data'] ?? null ) && (int) ( $result['total'] ?? -1 ) === $total && count( $result['data'] ) === count( $ids ), 'page_total_shape' );
			$actual_ids = array();
			foreach ( $result['data'] as $record ) {
				$record       = (array) $record;
				$item_id      = (int) ( $record['id'] ?? 0 );
				$actual_ids[] = $item_id;
				$assert(
					is_array( $record['versions'] ?? null ) && 'private' === ( $record['visibility'] ?? null )
					&& ! array_key_exists( 'source_hash', $record ) && ! array_key_exists( 'localizations', $record )
					&& array( 'en' ) === ( $record['resource_languages'] ?? null ) && array() === ( $record['media_tracks'] ?? array() ),
					'private_dto_boundary'
				);
				foreach ( array( 'edit', 'delete', 'share' ) as $operation ) {
					$assert( false === ( $record[ 'can_' . $operation ] ?? null ) && false === ( $record['capabilities'][ $operation ] ?? null ), 'private_management_capability_false' );
				}
				$actual_versions = array();
				foreach ( $record['versions'] as $version ) {
					$version = (array) $version;
					$url     = $version['url'] ?? null;
					$assert(
						'' === ( $version['source_value'] ?? null ) && 'ready' === ( $version['readiness_status'] ?? null )
						&& is_string( $url ) && '' !== $url,
						'ready_version_redaction_and_url'
					);
					$actual_versions[] = array(
						'id'            => (int) ( $version['id'] ?? 0 ),
						'language_code' => $version['language_code'] ?? null,
						'version_role'  => $version['version_role'] ?? null,
					);
				}
				$assert( 2 === count( $actual_versions ) && ( $versions_by_item[ $item_id ] ?? null ) === $actual_versions, 'exact_ready_version_pair' );
			}
			$assert( $ids === $actual_ids, 'exact_page_identity_order' );
		};

		wp_set_current_user( $learner );
		$assert( get_current_user_id() === $learner, 'learner_read_principal' );
		$budgets = array(
			'queries'               => 750,
			'schema_probes'         => 18,
			'direct_grant_selects'  => 400,
			'group_binding_selects' => 300,
			'service_elapsed_ms'    => 1000,
			'payload_bytes'         => 1048576,
			'peak_increment_bytes'  => 8388608,
		);
		$samples = array();
		foreach ( array( 'first', 'repeat' ) as $sample ) {
			$assert( true === wp_cache_flush(), 'sample_cache_flush' );
			$metrics        = array(
				'queries'                   => 0,
				'schema_probes'             => 0,
				'direct_grant_selects'      => 0,
				'group_binding_selects'     => 0,
				'non_string_queries'        => 0,
				'unexpected_statement_type' => 0,
			);
			$observer       = static function ( $query ) use ( &$metrics, $tables, $learner, $assert ) {
				if ( ! is_string( $query ) ) {
					++$metrics['non_string_queries'];
					$assert( false, 'observer_non_string_query' );
				}
				++$metrics['queries'];
				if ( 1 !== preg_match( '/\A\s*(?:SELECT|SHOW|DESCRIBE)\b/i', $query ) ) {
					++$metrics['unexpected_statement_type'];
					$assert( false, 'observer_non_read_statement' );
				}
				if ( 1 === preg_match( '/\A\s*SHOW\s+(?:TABLES|COLUMNS|INDEX|INDEXES|KEYS)\b|\binformation_schema\s*\./i', $query ) ) {
					++$metrics['schema_probes'];
				}
				$normalized  = strtolower( (string) preg_replace( '/[\s`]+/', '', $query ) );
				$grant_table = preg_quote( strtolower( $tables['shared_access'] ), '/' );
				if ( 1 === preg_match( '/\Aselect1ascan_accessfrom' . $grant_table . "whereentity_type='item'andentity_id=[1-9][0-9]*anduser_id=" . $learner . 'limit1\z/', $normalized ) ) {
					++$metrics['direct_grant_selects'];
				}
				$collections = preg_quote( strtolower( $tables['collections'] ), '/' );
				$relations   = preg_quote( strtolower( $tables['collection_relationships'] ), '/' );
				$group_query = '/\Aselectdistinctc\.bp_group_idfrom' . $collections . 'cjoin' . $relations . 'cronc.id=cr.collection_idwherecr.item_id=[1-9][0-9]*andc.bp_group_id>0\z/';
				if ( 1 === preg_match( $group_query, $normalized ) ) {
					++$metrics['group_binding_selects'];
				}
				return $query;
			};
			$observer_added = false;
			try {
				$observer_added = add_filter( 'query', $observer, PHP_INT_MAX, 1 );
				$assert( true === $observer_added, 'observer_install' );
				memory_reset_peak_usage();
				$heap_before = memory_get_usage( false );
				$started_at  = hrtime( true );
				$result      = $service->get_items( $params );
				$elapsed_ms  = ( hrtime( true ) - $started_at ) / 1000000;
				$heap_bytes  = max( 0, memory_get_peak_usage( false ) - $heap_before );
			} finally {
				$observer_removed = remove_filter( 'query', $observer, PHP_INT_MAX );
				$assert( ! $observer_added || true === $observer_removed, 'observer_remove' );
			}
			$assert(
				0 === $metrics['non_string_queries'] && 0 === $metrics['unexpected_statement_type']
				&& $GLOBALS['wpdb'] === $db && '' === $db->last_error && get_current_user_id() === $learner
				&& false === Free_Library_Transaction_State::is_active( $db ),
				'sample_read_only_driver_state'
			);
			$assert_page( $result, $expected_ids, 100 );
			$encoded = wp_json_encode( $result );
			$assert( is_string( $encoded ) && ! str_contains( str_replace( '\\/', '/', $encoded ), Free_Library_Local_Storage::PROTECTED_SCHEME ), 'payload_locator_redaction' );
			$payload = strlen( $encoded );
			$assert(
				$metrics['queries'] <= $budgets['queries'] && $metrics['schema_probes'] <= $budgets['schema_probes']
				&& $metrics['direct_grant_selects'] <= $budgets['direct_grant_selects']
				&& $metrics['group_binding_selects'] <= $budgets['group_binding_selects']
				&& $elapsed_ms <= $budgets['service_elapsed_ms'] && $payload <= $budgets['payload_bytes']
				&& $heap_bytes <= $budgets['peak_increment_bytes'],
				'sample_fixed_budgets'
			);
			$samples[ $sample ] = array(
				'queries'               => $metrics['queries'],
				'schema_probes'         => $metrics['schema_probes'],
				'direct_grant_selects'  => $metrics['direct_grant_selects'],
				'group_binding_selects' => $metrics['group_binding_selects'],
				'service_elapsed_ms'    => $elapsed_ms,
				'payload_bytes'         => $payload,
				'peak_increment_bytes'  => $heap_bytes,
			);
			echo esc_html(
				sprintf(
					'PASS mcp_editor.private_page.%s queries=%d,schema=%d,direct_grant=%d,group_binding=%d,service_ms=%.3f,payload_bytes=%d,heap_bytes=%d',
					$sample,
					$metrics['queries'],
					$metrics['schema_probes'],
					$metrics['direct_grant_selects'],
					$metrics['group_binding_selects'],
					$elapsed_ms,
					$payload,
					$heap_bytes
				)
			) . "\n";
			unset( $result, $encoded );
		}

		$page_two_params         = $params;
		$page_two_params['page'] = 2;
		$assert_page( $service->get_items( $page_two_params ), array(), 100 );
		wp_set_current_user( $outsider );
		$assert( get_current_user_id() === $outsider, 'outsider_read_principal' );
		$assert_page( $service->get_items( $params ), array(), 0 );
		$assert( $GLOBALS['wpdb'] === $db && '' === $db->last_error && get_current_user_id() === $outsider && false === Free_Library_Transaction_State::is_active( $db ), 'control_read_only_driver_state' );
		$after = $capture();
		$assert( $before === $after, 'owned_rows_unchanged_after_controls' );
		$report = array(
			'owned_rows'                => array(
				'items'                => count( $before['items'] ),
				'versions'             => count( $before['versions'] ),
				'grants'               => count( $before['grants'] ),
				'term_relationships'   => count( $before['terms'] ),
				'collection_relations' => count( $before['collections'] ),
			),
			'samples'                   => $samples,
			'limits'                    => $budgets,
			'approved_subscribers'      => 1,
			'readers_have_no_groups'    => 1,
			'private_metadata_only'     => 1,
			'page_two_empty_total_100'  => 1,
			'wrong_actor_empty_total_0' => 1,
			'owned_rows_unchanged'      => 1,
			'provider_io'               => 0,
			'file_bytes_created'        => 0,
			'object_cache_reset'        => 1,
			'same_process_samples'      => 1,
		);
	} catch ( Throwable ) {
		if ( ! $failed ) {
			$failed = true;
			printf( "FAIL mcp_editor.private_page stage=unexpected\n" );
		}
		throw new RuntimeException( 'private_page_failure' );
	} finally {
		try {
			if ( $driver_ready ) {
				$state = Free_Library_Transaction_State::is_active( $db );
				if ( $owns_transaction && true === $state ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Roll back only the still-active transaction created by this function.
					$rolled_back = $db->query( 'ROLLBACK' );
					$assert( false !== $rolled_back && '' === $db->last_error && $GLOBALS['wpdb'] === $db && false === Free_Library_Transaction_State::is_active( $db ), 'owned_transaction_rollback' );
				} elseif ( $owns_transaction && null === $state ) {
					$assert( false, 'owned_transaction_state_unknown' );
				}
				$assert( $GLOBALS['wpdb'] === $db && false === Free_Library_Transaction_State::is_active( $db ) && '' === $db->last_error, 'final_driver_idle_state' );
			}
		} finally {
			wp_set_current_user( $previous_user );
			$assert( get_current_user_id() === $previous_user, 'principal_restore' );
		}
	}

	return $report;
}
