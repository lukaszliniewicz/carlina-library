<?php
/**
 * Native database rehearsal for the item read service SQL preparation boundary.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Rehearse real item reads, result identities, and native read-failure outcomes.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool|int|array<string,mixed>> Bounded native evidence, counts and nested projection measurements.
 */
function filecmd_item_read_sql_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database ),
		'Item-read SQL rehearsal requires its idle disposable database.'
	);
	filecmd_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'Item-read SQL rehearsal requires its fixture administrator.' );

	if ( ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-read-service.php';
	}
	filecmd_assert( class_exists( 'Free_Library_Item_Read_Service' ), 'The real item read service is unavailable.' );

	$previous_user = get_current_user_id();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls    = 0;
	$deny_http     = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX, 0 );

	try {
		wp_set_current_user( (int) $users['admin'] );
		// The shared harness preserves terms; initialize this fresh database explicitly.
		filecmd_assert(
			true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ),
			'Synthetic default types could not be initialized.'
		);
		$service = new Free_Library_Item_Read_Service();
		$token   = bin2hex( random_bytes( 8 ) );

		$items_table      = filecmd_table( 'items' );
		$versions_table   = filecmd_table( 'item_versions' );
		$terms_table      = filecmd_table( 'terms' );
		$term_rel_table   = filecmd_table( 'term_relationships' );
		$authors_table    = filecmd_table( 'authors' );
		$author_rel_table = filecmd_table( 'item_author_relationships' );
		$item_relations   = filecmd_table( 'item_relations' );
		$book_rows        = $database->get_results(
			$database->prepare(
				'SELECT term_id, logical_archetype, media_type FROM %i WHERE taxonomy = %s AND slug = %s',
				$terms_table,
				'type',
				'book'
			),
			ARRAY_A
		);
		filecmd_assert(
			is_array( $book_rows )
			&& 1 === count( $book_rows )
			&& '' === (string) $database->last_error
			&& (int) $book_rows[0]['term_id'] > 0
			&& 'singular' === (string) $book_rows[0]['logical_archetype']
			&& 'document' === (string) $book_rows[0]['media_type'],
			'The canonical Book type is missing or has an unexpected native projection.'
		);
		$book_term_id = (int) $book_rows[0]['term_id'];

		$root_id    = filecmd_item( 'item-read-sql-root-' . $token, (int) $users['admin'], 'publish', 'public' );
		$child_a_id = filecmd_item( 'item-read-sql-child-a-' . $token, (int) $users['admin'], 'publish', 'public' );
		$child_b_id = filecmd_item( 'item-read-sql-child-b-' . $token, (int) $users['admin'], 'publish', 'public' );
		$sibling_id = filecmd_item( 'item-read-sql-sibling-' . $token, (int) $users['admin'], 'publish', 'public' );
		$item_ids   = array( $root_id, $child_a_id, $child_b_id, $sibling_id );
		filecmd_assert( 4 === count( array_unique( $item_ids ) ) && '' === (string) $database->last_error, 'Synthetic item rows were not uniquely created.' );

		$translation_group_id = 'item-read-sql-' . $token;
		foreach (
			array(
				array(
					$root_id,
					array( 'translation_group_id' => $translation_group_id ),
				),
				array(
					$child_a_id,
					array(
						'parent_id'  => $root_id,
						'menu_order' => 2,
					),
				),
				array(
					$child_b_id,
					array(
						'parent_id'  => $root_id,
						'menu_order' => 1,
					),
				),
				array(
					$sibling_id,
					array(
						'translation_group_id' => $translation_group_id,
						'language_code'        => 'fr',
					),
				),
			) as $item_update
		) {
			$updated = $database->update( $items_table, $item_update[1], array( 'id' => $item_update[0] ) );
			filecmd_assert( 1 === (int) $updated && '' === (string) $database->last_error, 'Synthetic item relation fields could not be saved.' );
		}

		foreach ( $item_ids as $item_id ) {
			$inserted = $database->insert(
				$term_rel_table,
				array(
					'item_id' => $item_id,
					'term_id' => $book_term_id,
				),
				array( '%d', '%d' )
			);
			filecmd_assert( 1 === (int) $inserted && '' === (string) $database->last_error, 'A synthetic item-to-Book type relation could not be created.' );
		}

		$author_name = 'Item Read SQL Author ' . $token;
		$author_slug = sanitize_title( $author_name );
		$inserted    = $database->insert(
			$authors_table,
			array(
				'name'          => $author_name,
				'slug'          => $author_slug,
				'author_type'   => 'custom',
				'entity_type'   => 'person',
				'is_structured' => 0,
				'date_created'  => gmdate( 'Y-m-d H:i:s' ),
				'date_modified' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		$author_id   = (int) $database->insert_id;
		filecmd_assert( 1 === (int) $inserted && $author_id > 0 && '' === (string) $database->last_error, 'Synthetic custom author could not be created.' );

		$inserted           = $database->insert(
			$author_rel_table,
			array(
				'item_id'      => $root_id,
				'author_id'    => $author_id,
				'author_role'  => 'author',
				'display_name' => $author_name,
				'sort_order'   => 0,
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);
		$author_relation_id = (int) $database->insert_id;
		filecmd_assert( 1 === (int) $inserted && $author_relation_id > 0 && '' === (string) $database->last_error, 'Synthetic item-author relation could not be created.' );

		$inserted     = $database->insert(
			$item_relations,
			array(
				'parent_item_id' => $root_id,
				'child_item_id'  => $sibling_id,
				'relation_type'  => 'reference',
				'menu_order'     => 1,
			),
			array( '%d', '%d', '%s', '%d' )
		);
		$reference_id = (int) $database->insert_id;
		filecmd_assert( 1 === (int) $inserted && $reference_id > 0 && '' === (string) $database->last_error, 'Synthetic reference relation could not be created.' );

		$version_ids = array();
		foreach (
			array(
				'root'    => $root_id,
				'child-a' => $child_a_id,
				'child-b' => $child_b_id,
			) as $label => $item_id
		) {
			$version_id = filecmd_version(
				$item_id,
				(int) $users['admin'],
				'item-read-sql-' . $label . '.pdf',
				'https://example.invalid/item-read-sql-' . $token . '/' . $label . '.pdf',
				null,
				array(
					'source_type'      => 'url',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'main',
					'is_primary'       => 1,
				)
			);
			filecmd_assert( $version_id > 0 && '' === (string) $database->last_error, 'Synthetic ready URL version could not be created.' );
			$version_ids[ $label ] = $version_id;
		}

		$select_rows_by_id = static function ( string $table, array $ids ) use ( $database ): array {
			sort( $ids, SORT_NUMERIC );
			$rows = array();
			foreach ( $ids as $id ) {
				$selected = $database->get_results(
					$database->prepare( 'SELECT * FROM %i WHERE id = %d ORDER BY id ASC', $table, (int) $id ),
					ARRAY_A
				);
				filecmd_assert(
					is_array( $selected )
					&& 1 === count( $selected )
					&& '' === (string) $database->last_error,
					'Exact synthetic row image is unavailable.'
				);
				$rows[] = $selected[0];
			}
			return $rows;
		};
		$capture_image     = static function () use ( $database, $items_table, $versions_table, $authors_table, $author_rel_table, $item_relations, $term_rel_table, $terms_table, $item_ids, $book_term_id, $root_id, $child_a_id, $child_b_id, $sibling_id, $version_ids, $author_id, $author_relation_id, $reference_id, $select_rows_by_id ): array {
			$term_links = array();
			foreach ( $item_ids as $item_id ) {
				$selected = $database->get_results(
					$database->prepare(
						'SELECT * FROM %i WHERE item_id = %d AND term_id = %d ORDER BY item_id ASC, term_id ASC',
						$term_rel_table,
						$item_id,
						$book_term_id
					),
					ARRAY_A
				);
				filecmd_assert(
					is_array( $selected )
					&& 1 === count( $selected )
					&& '' === (string) $database->last_error,
					'Exact synthetic item-to-Book relation image is unavailable.'
				);
				$term_links[] = $selected[0];
			}
			$book = $database->get_results(
				$database->prepare( 'SELECT * FROM %i WHERE term_id = %d ORDER BY term_id ASC', $terms_table, $book_term_id ),
				ARRAY_A
			);
			filecmd_assert( is_array( $book ) && 1 === count( $book ) && '' === (string) $database->last_error, 'Canonical Book term image is unavailable.' );

			return array(
				'items'              => $select_rows_by_id( $items_table, array( $root_id, $child_a_id, $child_b_id, $sibling_id ) ),
				'versions'           => $select_rows_by_id( $versions_table, array_values( $version_ids ) ),
				'authors'            => $select_rows_by_id( $authors_table, array( $author_id ) ),
				'author_relations'   => $select_rows_by_id( $author_rel_table, array( $author_relation_id ) ),
				'references'         => $select_rows_by_id( $item_relations, array( $reference_id ) ),
				'term_relationships' => $term_links,
				'canonical_book'     => $book[0],
			);
		};
		$before_image      = $capture_image();

		$absent_id  = max( $item_ids ) + 1024;
		$absent_row = $database->get_results(
			$database->prepare( 'SELECT id FROM %i WHERE id = %d ORDER BY id ASC', $items_table, $absent_id ),
			ARRAY_A
		);
		filecmd_assert( is_array( $absent_row ) && array() === $absent_row && '' === (string) $database->last_error, 'Chosen positive item ID is not absent.' );

		$run_observed     = static function ( callable $read ): array {
			$queries = array();
			$observe = static function ( $query ) use ( &$queries ) {
				$queries[] = $query;
				return $query;
			};
			add_filter( 'query', $observe );
			try {
				$result = $read();
			} finally {
				remove_filter( 'query', $observe );
			}
			filecmd_assert( false === has_filter( 'query', $observe ), 'Item-read query observer was not restored.' );
			return array( $result, $queries );
		};
		$is_write_query   = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};
		$assert_read_only = static function ( array $queries, string $label ) use ( $database, $is_write_query ): int {
			global $wpdb;
			$writes = array_filter( $queries, $is_write_query );
			filecmd_assert( 0 === count( $writes ), 'Item-read operation issued a write or transaction statement: ' . $label );
			filecmd_assert( '' === (string) $database->last_error, 'Successful item-read operation left a native database error: ' . $label );
			filecmd_assert( $GLOBALS['wpdb'] === $database && $wpdb === $database, 'Item-read operation changed the ambient database driver: ' . $label );
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Item-read operation left a transaction active: ' . $label );
			return count( $queries );
		};
		$normalize_sql    = static function ( string $query ): string {
			return strtolower( (string) preg_replace( '/[\s`]+/', '', $query ) );
		};
		$ids_from_records = static function ( $records ): array {
			if ( ! is_array( $records ) ) {
				return array();
			}
			$ids = array();
			foreach ( $records as $record ) {
				if ( is_object( $record ) ) {
					$record = (array) $record;
				}
				$ids[] = is_array( $record ) && isset( $record['id'] ) ? (int) $record['id'] : 0;
			}
			return $ids;
		};

		$list_result = $run_observed(
			static function () use ( $service, $root_id, $child_a_id ) {
				return $service->get_items(
					array(
						'include'  => array( $root_id, $child_a_id ),
						'per_page' => 100,
					)
				);
			}
		);
		$list_data   = $list_result[0];
		$list_sql    = $list_result[1];
		filecmd_assert( is_array( $list_data ) && isset( $list_data['data'], $list_data['total'] ) && is_array( $list_data['data'] ), 'Item list did not return its established data wrapper.' );
		$list_ids = $ids_from_records( $list_data['data'] );
		sort( $list_ids, SORT_NUMERIC );
		$expected_list_ids = array( $root_id, $child_a_id );
		sort( $expected_list_ids, SORT_NUMERIC );
		filecmd_assert( $expected_list_ids === $list_ids && 2 === (int) $list_data['total'], 'Item list returned unexpected selected identities or total.' );
		$list_query_count = $assert_read_only( $list_sql, 'selected-item-list' );

		$terms_query_matches = array();
		foreach ( $list_sql as $query ) {
			$normalized = $normalize_sql( (string) $query );
			if (
				str_starts_with( $normalized, 'selectr.item_id,t.name,t.slug,t.taxonomy,' )
				&& str_contains( $normalized, 'from' . strtolower( $terms_table ) . 't' )
				&& str_contains( $normalized, 'join' . strtolower( $term_rel_table ) . 'r' )
				&& str_contains( $normalized, 'wherer.item_idin(' )
			) {
				$terms_query_matches[] = (string) $query;
			}
		}
		filecmd_assert( 1 === count( $terms_query_matches ), 'List enrichment did not execute exactly one native batch terms query.' );
		$batch_terms_sql = $terms_query_matches[0];

		$detail_result = $run_observed(
			static function () use ( $service, $root_id ) {
				return $service->get_item( $root_id );
			}
		);
		$detail        = $detail_result[0];
		$detail_sql    = $detail_result[1];
		filecmd_assert( is_array( $detail ) && (int) ( $detail['id'] ?? 0 ) === $root_id, 'Public item detail returned an unexpected root identity.' );
		filecmd_assert( array( $version_ids['root'] ) === $ids_from_records( $detail['versions'] ?? null ), 'Public item detail returned an unexpected root version identity.' );
		filecmd_assert( array( $author_id ) === $ids_from_records( $detail['authors_full'] ?? null ), 'Public item detail returned an unexpected root author identity.' );
		filecmd_assert( array( $sibling_id ) === $ids_from_records( $detail['references'] ?? null ), 'Public item detail returned an unexpected reference identity.' );
		filecmd_assert( array( $sibling_id ) === $ids_from_records( $detail['sibling_translations'] ?? null ), 'Public item detail returned an unexpected sibling translation identity.' );
		$detail_child_ids = array_merge(
			$ids_from_records( $detail['structure'] ?? null ),
			$ids_from_records( $detail['auxiliary'] ?? null )
		);
		filecmd_assert( array( $child_b_id, $child_a_id ) === $detail_child_ids, 'Public detail children did not preserve menu order across structure and auxiliary fields.' );
		$detail_query_count = $assert_read_only( $detail_sql, 'public-item-detail' );

		$edit_result = $run_observed(
			static function () use ( $service, $root_id ) {
				return $service->get_item_for_edit( $root_id );
			}
		);
		$edit        = $edit_result[0];
		$edit_sql    = $edit_result[1];
		filecmd_assert( is_array( $edit ) && (int) ( $edit['id'] ?? 0 ) === $root_id, 'Edit item detail returned an unexpected root identity.' );
		filecmd_assert( array( $version_ids['root'] ) === $ids_from_records( $edit['versions'] ?? null ), 'Edit item detail returned an unexpected root version identity.' );
		filecmd_assert( array( $author_id ) === $ids_from_records( $edit['authors'] ?? null ), 'Edit item detail returned an unexpected root author identity.' );
		$edit_children = array_merge(
			is_array( $edit['structure'] ?? null ) ? $edit['structure'] : array(),
			is_array( $edit['auxiliary'] ?? null ) ? $edit['auxiliary'] : array()
		);
		filecmd_assert( array( $child_b_id, $child_a_id ) === $ids_from_records( $edit_children ), 'Edit item detail returned unexpected child identities or order.' );
		$expected_child_versions = array(
			$child_b_id => array( $version_ids['child-b'] ),
			$child_a_id => array( $version_ids['child-a'] ),
		);
		foreach ( $edit_children as $edit_child ) {
			$edit_child_id = is_array( $edit_child ) ? (int) ( $edit_child['id'] ?? 0 ) : 0;
			filecmd_assert(
				isset( $expected_child_versions[ $edit_child_id ] )
				&& $expected_child_versions[ $edit_child_id ] === $ids_from_records( $edit_child['versions'] ?? null ),
				'Edit child detail returned an unexpected canonical version identity.'
			);
		}
		$edit_query_count = $assert_read_only( $edit_sql, 'edit-item-detail' );

		$empty_list_result = $run_observed(
			static function () use ( $service, $absent_id ) {
				return $service->get_items(
					array(
						'include'  => array( $absent_id ),
						'per_page' => 100,
					)
				);
			}
		);
		$empty_list        = $empty_list_result[0];
		filecmd_assert( is_array( $empty_list ) && array() === ( $empty_list['data'] ?? null ) && 0 === (int) ( $empty_list['total'] ?? -1 ), 'Absent positive include ID did not preserve a valid empty list.' );
		$empty_list_query_count = $assert_read_only( $empty_list_result[1], 'absent-item-list' );

		$absent_detail_result = $run_observed(
			static function () use ( $service, $absent_id ) {
				return $service->get_item( $absent_id );
			}
		);
		filecmd_assert(
			array(
				'error_code' => 'rest_item_not_found',
				'status'     => 404,
			) === filecmd_error( $absent_detail_result[0] ),
			'Absent item detail changed its established not-found result.'
		);
		$absent_detail_query_count = $assert_read_only( $absent_detail_result[1], 'absent-item-detail' );

		$batch_fault_sql = $database->prepare( 'SELECT %i FROM %i', 'fl_item_read_missing_probe', $items_table );
		filecmd_assert( is_string( $batch_fault_sql ), 'Native batch fault SQL could not be prepared.' );
		filecmd_required_read_fault(
			static function () use ( $service, $root_id, $child_a_id ) {
				return $service->get_items(
					array(
						'include'  => array( $root_id, $child_a_id ),
						'per_page' => 100,
					)
				);
			},
			$batch_terms_sql,
			$batch_fault_sql,
			'item-read-batch-terms',
			1,
			'catalogue_unavailable',
			503
		);

		$edit_fault_sql = $database->prepare( 'SELECT %i FROM %i', 'fl_item_read_missing_probe', $items_table );
		filecmd_assert( is_string( $edit_fault_sql ), 'Native edit-root fault SQL could not be prepared.' );
		$item_query_matches = array();
		foreach ( $edit_sql as $query ) {
			$normalized = $normalize_sql( (string) $query );
			if ( str_starts_with( $normalized, 'select*from' . strtolower( $items_table ) . 'whereid=' . $root_id ) ) {
				$item_query_matches[] = (string) $query;
			}
		}
		filecmd_assert( 1 === count( $item_query_matches ), 'Edit detail did not execute exactly one initial root item query.' );
		filecmd_required_read_fault(
			static function () use ( $service, $root_id ) {
				return $service->get_item_for_edit( $root_id );
			},
			$item_query_matches[0],
			$edit_fault_sql,
			'item-read-edit-root',
			1,
			'db_error',
			500
		);

		$notification_query_count   = filecmd_bp_notification_metadata_cases( $users, $run_observed, $assert_read_only );
		$projection_scaling         = filecmd_item_read_projection_scaling( $users, $book_term_id, $run_observed, $assert_read_only );
		$localized_scaling          = filecmd_item_read_projection_scaling( $users, $book_term_id, $run_observed, $assert_read_only, true );
		$private_grant_profile      = filecmd_item_read_private_grant_profile( $users, $book_term_id, $run_observed, $assert_read_only );
		$catalogue_plans            = filecmd_item_read_catalogue_plans( $users, $book_term_id, $run_observed, $assert_read_only );
		$private_grant_page_profile = filecmd_item_read_private_grant_profile( $users, $book_term_id, $run_observed, $assert_read_only, 100 );
		$after_image                = $capture_image();
		filecmd_assert( $before_image === $after_image, 'Item reads changed a seeded item, version, author, relation, or canonical type row.' );
		filecmd_assert(
			0 === $http_calls
			&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Item reads attempted external HTTP or mail.'
		);
		filecmd_assert(
			$GLOBALS['wpdb'] === $database
			&& $wpdb === $database
			&& '' === (string) $database->last_error
			&& false === Free_Library_Transaction_State::is_active( $database ),
			'Item-read SQL rehearsal did not finish on its clean idle database driver.'
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		wp_set_current_user( $previous_user );
	}

	filecmd_assert( get_current_user_id() === $previous_user && false === has_filter( 'pre_http_request', $deny_http ), 'Item-read SQL fixture context was not restored.' );
	return array(
		'list_projection'               => true,
		'public_detail_projection'      => true,
		'edit_detail_projection'        => true,
		'valid_empty_list'              => true,
		'absent_detail_404'             => true,
		'batch_terms_fault'             => true,
		'edit_root_fault'               => true,
		'seeded_rows_unchanged'         => true,
		'no_external_effects'           => true,
		'list_query_count'              => $list_query_count,
		'detail_query_count'            => $detail_query_count,
		'edit_query_count'              => $edit_query_count,
		'empty_list_query_count'        => $empty_list_query_count,
		'absent_detail_query_count'     => $absent_detail_query_count,
		'notification_current_metadata' => true,
		'notification_query_count'      => $notification_query_count,
		'projection_scaling'            => $projection_scaling,
		'localized_projection_scaling'  => $localized_scaling,
		'private_grant_profile'         => $private_grant_profile,
		'catalogue_plans'               => $catalogue_plans,
		'private_grant_page_profile'    => $private_grant_page_profile,
	);
}

/**
 * Characterize a finite private direct-grant profile in the existing disposable
 * native process.
 *
 * @param array<string,int> $users Synthetic native principals.
 * @param int               $book_term_id Existing canonical Book identity.
 * @param callable          $run_observed Existing shared query observer.
 * @param callable          $assert_read_only Existing shared read/driver audit.
 * @param int               $grant_count Direct-grant cohort size (10 or 100).
 * @return array<string,mixed> Compact metadata-only measurements and control results.
 */
function filecmd_item_read_private_grant_profile(
	array $users,
	int $book_term_id,
	callable $run_observed,
	callable $assert_read_only,
	int $grant_count = 10
): array {
	global $wpdb;
	filecmd_assert(
		in_array( $grant_count, array( 10, 100 ), true ),
		'Private-grant profile accepts only 10 or 100 direct grants.'
	);
	$item_count             = $grant_count + 1;
	$expected_version_count = 2 * $item_count;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database ),
		'Private-grant profile requires its idle disposable database.'
	);
	$previous_user       = get_current_user_id();
	$previous_installing = wp_installing();
	$grant_removed       = false;
	$restore_grant       = null;
	try {
		wp_installing( false );
		filecmd_assert( true === wp_cache_flush(), 'Private-grant profile could not reset its disposable object cache.' );
		filecmd_assert(
			false === wp_installing()
			&& false === free_library_localization_feature_enabled()
			&& false === free_library_variant_player_feature_enabled()
			&& false === Free_Library_Group_Adapter::has_management_provider()
			&& ! function_exists( 'iarf_user_is_approved' ),
			'Private-grant profile requires ordinary standalone WordPress with both features disabled.'
		);
		$admin_id   = (int) ( $users['admin'] ?? 0 );
		$generic_id = (int) ( $users['generic'] ?? 0 );
		$owner_id   = (int) ( $users['owner'] ?? 0 );
		filecmd_assert( min( $admin_id, $generic_id, $owner_id ) > 0 && 3 === count( array_unique( array( $admin_id, $generic_id, $owner_id ) ) ) && get_userdata( $admin_id ) instanceof WP_User, 'Private-grant profile requires distinct native fixture principals.' );
		foreach ( array( $generic_id, $owner_id ) as $principal_id ) {
			$principal = get_userdata( $principal_id );
			filecmd_assert(
				$principal instanceof WP_User
				&& (int) $principal->ID === $principal_id
				&& in_array( 'subscriber', (array) $principal->roles, true )
				&& ! user_can( $principal_id, 'manage_options' )
				&& ! user_can( $principal_id, 'edit_others_posts' )
				&& true === Free_Library_Membership_Adapter::is_approved_principal( $principal_id ),
				'Private-grant profile requires approved subscribers without editorial authority.'
			);
		}
		wp_set_current_user( $admin_id );
		$items_table          = filecmd_table( 'items' );
		$versions_table       = filecmd_table( 'item_versions' );
		$grants_table         = filecmd_table( 'shared_access' );
		$collections_table    = filecmd_table( 'collections' );
		$collection_rel_table = filecmd_table( 'collection_relationships' );
		$term_rel_table       = filecmd_table( 'term_relationships' );
		$token                = bin2hex( random_bytes( 8 ) );
		$item_ids             = array();
		$granted_ids          = array();
		$grant_ids            = array();
		$ready_versions       = array();
		for ( $index = 1; $index <= $item_count; ++$index ) {
			$item_id    = filecmd_item( 'read-private-grant-' . $token . '-' . $index, $admin_id, 'publish', 'private' );
			$item_ids[] = $item_id;
			$inserted   = $database->insert(
				$term_rel_table,
				array(
					'item_id' => $item_id,
					'term_id' => $book_term_id,
				),
				array( '%d', '%d' )
			);
			filecmd_assert( 1 === $inserted && '' === (string) $database->last_error, 'Private-grant Book relation seed failed.' );
			foreach ( array( 'en', 'de' ) as $language ) {
				$reference = Free_Library_Local_Storage::PROTECTED_SCHEME . 'read-private-grant/' . $token . '/' . $item_id . '/' . $language . '.pdf';
				$role      = 'en' === $language ? 'main' : 'translated_document';
				filecmd_assert( true === Free_Library_Local_Storage::is_protected_reference( $reference ), 'Private-grant fixture reference is not protected.' );
				$version_id = filecmd_version(
					$item_id,
					$admin_id,
					'private-grant-' . $language . '.pdf',
					$reference,
					null,
					array(
						'file_type'        => 'pdf',
						'source_type'      => 'local_file',
						'language_code'    => $language,
						'version_role'     => $role,
						'is_primary'       => 'en' === $language ? 1 : 0,
						'readiness_status' => 'ready',
						'source_metadata'  => '{}',
						'provider_managed' => 0,
					)
				);
				filecmd_assert( '' === (string) $database->last_error, 'Private-grant ready metadata seed left a native error.' );
				$ready_versions[ $item_id ][] = array(
					'id'            => $version_id,
					'language_code' => $language,
					'version_role'  => $role,
				);
			}
			if ( $index <= $grant_count ) {
				$inserted = $database->insert(
					$grants_table,
					array(
						'entity_type' => 'item',
						'entity_id'   => $item_id,
						'user_id'     => $generic_id,
						'date_shared' => '2026-09-12 12:00:00',
					),
					array( '%s', '%d', '%d', '%s' )
				);
				$grant_id = (int) $database->insert_id;
				filecmd_assert( 1 === $inserted && $grant_id > 0 && '' === (string) $database->last_error, 'Private direct-grant seed failed.' );
				$granted_ids[] = $item_id;
				$grant_ids[]   = $grant_id;
			}
		}
		filecmd_assert(
			count( array_unique( $item_ids ) ) === $item_count
			&& count( array_unique( $grant_ids ) ) === $grant_count,
			'Private-grant seed identities are not unique.'
		);
		$capture_images = static function () use ( $database, $items_table, $versions_table, $grants_table, $item_ids ): array {
			$images = array();
			foreach (
				array(
					'items'    => array( $items_table, 'id' ),
					'versions' => array( $versions_table, 'item_id' ),
					'grants'   => array( $grants_table, 'entity_id' ),
				) as $key => $selector
			) {
				$rows = $database->get_results(
					$database->prepare(
						'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ')' . ( 'grants' === $key ? " AND entity_type = 'item'" : '' ) . ' ORDER BY id ASC',
						array_merge( $selector, $item_ids )
					),
					ARRAY_A
				);
				filecmd_assert( is_array( $rows ) && '' === (string) $database->last_error, 'Private-grant row-image read failed.' );
				$images[ $key ] = $rows;
			}
			return $images;
		};
		$before_images  = $capture_images();
		filecmd_assert(
			count( $before_images['items'] ) === $item_count
			&& count( $before_images['versions'] ) === $expected_version_count
			&& count( $before_images['grants'] ) === $grant_count,
			'Private-grant row images do not match the finite setup identities.'
		);
		filecmd_assert( array_map( 'intval', array_column( $before_images['grants'], 'id' ) ) === $grant_ids, 'Private-grant row image lost an inserted grant identity.' );
		foreach ( $before_images['items'] as $item ) {
			filecmd_assert( 0 === (int) $item['parent_id'] && $admin_id === (int) $item['author_id'] && 'publish' === $item['status'] && 'private' === $item['visibility'] && 0 === (int) $item['lms_mode'] && '{}' === $item['extra_data'] && '' === (string) ( $item['sharing_token'] ?? '' ), 'Private-grant items must retain standalone ownership and no bearer.' );
		}
		$revoked_grant = $before_images['grants'][0];
		$revoked_id    = (int) $revoked_grant['entity_id'];
		$revoked_item  = (object) ( array_column( $before_images['items'], null, 'id' )[ $revoked_id ] ?? array() );
		filecmd_assert( 'item' === $revoked_grant['entity_type'] && $generic_id === (int) $revoked_grant['user_id'] && '2026-09-12 12:00:00' === $revoked_grant['date_shared'], 'Private-grant inverse has an unexpected captured tuple.' );
		filecmd_assert( (int) ( $revoked_item->id ?? 0 ) === $revoked_id, 'Private-grant policy control lost its exact captured item.' );
		$restore_grant     = static function () use ( $database, $grants_table, $revoked_grant, &$grant_removed ): void {
			$restored = $database->insert( $grants_table, $revoked_grant, array( '%d', '%s', '%d', '%d', '%s' ) );
			if ( 1 === $restored ) {
				$grant_removed = false;
			}
			filecmd_assert( 1 === $restored && '' === (string) $database->last_error, 'Private-grant exact inverse failed.' );
		};
		$assert_projection = static function ( $result, array $expected_ids, ?int $expected_total = null ) use ( $ready_versions ): array {
			if ( null === $expected_total ) {
				$expected_total = count( $expected_ids );
			}
			filecmd_assert( is_array( $result ) && is_array( $result['data'] ?? null ) && (int) ( $result['total'] ?? -1 ) === $expected_total, 'Private-grant list lost its selected data/total boundary.' );
			$actual_ids = array();
			foreach ( $result['data'] as $record ) {
				$record       = (array) $record;
				$item_id      = (int) ( $record['id'] ?? 0 );
				$actual_ids[] = $item_id;
				filecmd_assert( is_array( $record['versions'] ?? null ) && 'private' === ( $record['visibility'] ?? null ) && ! array_key_exists( 'source_hash', $record ) && ! array_key_exists( 'localizations', $record ) && array( 'en' ) === ( $record['resource_languages'] ?? null ) && array() === ( $record['media_tracks'] ?? array() ), 'Private-grant projection changed its private/off-state boundary.' );
				foreach ( array( 'edit', 'delete', 'share' ) as $operation ) {
					filecmd_assert( false === ( $record[ 'can_' . $operation ] ?? null ) && false === ( $record['capabilities'][ $operation ] ?? null ), 'Private named grant acquired a management capability.' );
				}
				$actual_versions = array();
				foreach ( $record['versions'] as $version ) {
					$version    = (array) $version;
					$version_id = (int) ( $version['id'] ?? 0 );
					filecmd_assert( '' === ( $version['source_value'] ?? null ) && 'ready' === ( $version['readiness_status'] ?? null ) && is_string( $version['url'] ?? null ), 'Private-grant version exposed its locator or lost ready delivery metadata.' );
					$url_parts       = wp_parse_url( $version['url'] );
					$canonical_parts = wp_parse_url( rest_url( 'free-library/v1/downloads/version/' . $version_id ) );
					filecmd_assert( is_array( $url_parts ) && is_array( $canonical_parts ), 'Private-grant delivery URL cannot be parsed locally.' );
					$url_query       = array();
					$canonical_query = array();
					parse_str( $url_parts['query'] ?? '', $url_query );
					parse_str( $canonical_parts['query'] ?? '', $canonical_query );
					$url_fields = array_fill_keys( array( 'scheme', 'host', 'port', 'path' ), true );
					filecmd_assert( array_intersect_key( $canonical_parts, $url_fields ) === array_intersect_key( $url_parts, $url_fields ) && array_intersect_key( $url_query, $canonical_query ) === $canonical_query && is_string( $url_query['media_cap'] ?? null ) && '' !== $url_query['media_cap'], 'Private-grant delivery lost its canonical version path or capability.' );
					$actual_versions[] = array(
						'id'            => $version_id,
						'language_code' => $version['language_code'] ?? null,
						'version_role'  => $version['version_role'] ?? null,
					);
				}
				filecmd_assert( ( $ready_versions[ $item_id ] ?? null ) === $actual_versions, 'Private-grant projection lost its exact two ready versions.' );
			}
			$sorted_ids = $actual_ids;
			sort( $sorted_ids, SORT_NUMERIC );
			sort( $expected_ids, SORT_NUMERIC );
			filecmd_assert( $expected_ids === $sorted_ids, 'Private-grant projection disclosed an ungranted identity or omitted a grant.' );
			return $actual_ids;
		};
		$service           = new Free_Library_Item_Read_Service();
		$params            = array(
			'include'     => $item_ids,
			'per_page'    => 100,
			'count_total' => true,
		);
		wp_set_current_user( $generic_id );
		$samples   = array();
		$first_ids = null;
		$budgets   = array(
			'first'         => 4 * $grant_count + 15,
			'repeat'        => 4 * $grant_count + 12,
			'schema_probes' => 3,
		);
		if ( 100 === $grant_count ) {
			$budgets['service_elapsed_ms']   = 500;
			$budgets['payload_bytes']        = 1048576;
			$budgets['peak_increment_bytes'] = 8388608;
		}
		foreach ( array( 'first', 'repeat' ) as $sample ) {
			$elapsed_ms  = 0.0;
			$peak_bytes  = 0;
			$observed    = $run_observed(
				static function () use ( $service, $params, &$elapsed_ms, &$peak_bytes ) {
					memory_reset_peak_usage();
					$heap_before = memory_get_usage( false );
					$started     = hrtime( true );
					$result      = $service->get_items( $params );
					$elapsed_ms  = ( hrtime( true ) - $started ) / 1000000;
					$peak_bytes  = max( 0, memory_get_peak_usage( false ) - $heap_before );
					return $result;
				}
			);
			$query_count = $assert_read_only( $observed[1], 'private-grant-' . $sample );
			$actual_ids  = $assert_projection( $observed[0], $granted_ids );
			if ( 'first' === $sample ) {
				$first_ids = $actual_ids;
			} else {
				filecmd_assert( $first_ids === $actual_ids, 'Private-grant repeat changed identity order.' );
			}
			$encoded = wp_json_encode( $observed[0] );
			filecmd_assert( is_string( $encoded ), 'Private-grant projection could not be encoded as JSON.' );
			filecmd_assert( ! str_contains( str_replace( '\\/', '/', $encoded ), Free_Library_Local_Storage::PROTECTED_SCHEME ), 'Private-grant projection exposed a protected locator outside its redacted versions.' );
			$metrics = array(
				'query_count'                => $query_count,
				'schema_probe_count'         => 0,
				'shared_access_mentions'     => 0,
				'direct_item_grant_selects'  => 0,
				'group_item_binding_selects' => 0,
				'service_elapsed_ms'         => $elapsed_ms,
				'payload_bytes'              => strlen( $encoded ),
				'peak_increment_bytes'       => $peak_bytes,
			);
			foreach ( $observed[1] as $query ) {
				filecmd_assert( is_string( $query ), 'Private-grant observer captured a non-string query.' );
				if ( 1 === preg_match( '/\A\s*SHOW\s+(?:TABLES|COLUMNS|INDEX|INDEXES|KEYS)\b|\binformation_schema\s*\./i', $query ) ) {
					++$metrics['schema_probe_count'];
				}
				if ( 1 === preg_match( '/(?<![a-z0-9_])' . preg_quote( $grants_table, '/' ) . '(?![a-z0-9_])/i', $query ) ) {
					++$metrics['shared_access_mentions'];
				}
				$normalized = strtolower( (string) preg_replace( '/[\s`]+/', '', $query ) );
				if ( 1 === preg_match( '/\Aselect1ascan_accessfrom' . preg_quote( strtolower( $grants_table ), '/' ) . "whereentity_type='item'andentity_id=[1-9][0-9]*anduser_id=" . $generic_id . 'limit1\z/', $normalized ) ) {
					++$metrics['direct_item_grant_selects'];
				}
				if ( 1 === preg_match( '/\Aselectdistinctc\.bp_group_idfrom' . preg_quote( strtolower( $collections_table ), '/' ) . 'cjoin' . preg_quote( strtolower( $collection_rel_table ), '/' ) . 'cronc.id=cr.collection_idwherecr.item_id=[1-9][0-9]*andc.bp_group_id>0\z/', $normalized ) ) {
					++$metrics['group_item_binding_selects'];
				}
			}
			if ( 100 === $grant_count ) {
				filecmd_assert(
					$elapsed_ms <= $budgets['service_elapsed_ms']
					&& $metrics['payload_bytes'] <= $budgets['payload_bytes']
					&& $peak_bytes <= $budgets['peak_increment_bytes'],
					'Private-grant reads exceeded the fixed service/payload/heap regression caps.'
				);
			}
			filecmd_assert( 0 === $metrics['group_item_binding_selects'], 'Private-grant reads queried unavailable group-management bindings.' );
			filecmd_assert( $query_count <= $budgets[ $sample ] && $metrics['schema_probe_count'] <= $budgets['schema_probes'], 'Private-grant reads exceeded the fixed query/schema regression caps.' );
			$samples[ $sample ] = $metrics;
			unset( $observed, $encoded );
		}
		$page_two_empty_total_100 = null;
		if ( 100 === $grant_count ) {
			$page_two_params         = $params;
			$page_two_params['page'] = 2;
			$page_two                = $run_observed( static fn() => $service->get_items( $page_two_params ) );
			$assert_read_only( $page_two[1], 'private-grant-page-two' );
			$page_two_ids             = $assert_projection( $page_two[0], array(), 100 );
			$page_two_empty_total_100 = array() === $page_two_ids;
			filecmd_assert( $page_two_empty_total_100, 'Private-grant second page must be empty while retaining the full-page total.' );
		}
		wp_set_current_user( $owner_id );
		$unrelated = $run_observed( static fn() => $service->get_items( $params ) );
		$assert_read_only( $unrelated[1], 'private-grant-unrelated-principal' );
		$assert_projection( $unrelated[0], array() );
		wp_set_current_user( $generic_id );
		$deleted       = $database->delete( $grants_table, array_intersect_key( $revoked_grant, array_fill_keys( array( 'id', 'entity_type', 'entity_id', 'user_id' ), true ) ), array( '%d', '%s', '%d', '%d' ) );
		$grant_removed = 1 === $deleted;
		filecmd_assert( 1 === $deleted && '' === (string) $database->last_error, 'Private-grant exact revocation failed.' );
		$single_params            = $params;
		$single_params['include'] = array( $revoked_id );
		$revoked                  = $run_observed(
			static function () use ( $service, $single_params, $revoked_item ) {
				return array(
					'list'     => $service->get_items( $single_params ),
					'read'     => Free_Library_Policy_Service::decide_item_content_read( $revoked_item, '' ),
					'download' => Free_Library_Policy_Service::decide_item_content_download( $revoked_item, '' ),
				);
			}
		);
		$assert_read_only( $revoked[1], 'private-grant-revoked' );
		$assert_projection( $revoked[0]['list'], array() );
		filecmd_assert( false === ( $revoked[0]['read']['allowed'] ?? null ) && false === ( $revoked[0]['download']['allowed'] ?? null ), 'Revoked private grant retained content or download authority.' );
		$revoked_full_page_exact_99 = null;
		if ( 100 === $grant_count ) {
			$expected_remaining_ids = array_values( array_diff( $granted_ids, array( $revoked_id ) ) );
			$revoked_full_page      = $run_observed( static fn() => $service->get_items( $params ) );
			$assert_read_only( $revoked_full_page[1], 'private-grant-revoked-full-page' );
			$revoked_full_ids           = $assert_projection( $revoked_full_page[0], $expected_remaining_ids, 99 );
			$revoked_full_page_exact_99 = 99 === count( $revoked_full_ids )
				&& false === in_array( $revoked_id, $revoked_full_ids, true );
			filecmd_assert( $revoked_full_page_exact_99, 'Revoked full page must contain the 99 remaining direct grants.' );
		}
		$restore_grant();
		$restored = $run_observed( static fn() => $service->get_items( $single_params ) );
		$assert_read_only( $restored[1], 'private-grant-restored' );
		$assert_projection( $restored[0], array( $revoked_id ) );
		$restored_full_page_original_order_100 = null;
		if ( 100 === $grant_count ) {
			$restored_full_page = $run_observed( static fn() => $service->get_items( $params ) );
			$assert_read_only( $restored_full_page[1], 'private-grant-restored-full-page' );
			$restored_full_ids                     = $assert_projection( $restored_full_page[0], $granted_ids, 100 );
			$restored_full_page_original_order_100 = $first_ids === $restored_full_ids;
			filecmd_assert( $restored_full_page_original_order_100, 'Restored full page changed the original grant order.' );
		}
		filecmd_assert( $before_images === $capture_images(), 'Private-grant controls changed an owned item, version or grant preimage.' );
	} finally {
		try {
			if ( $grant_removed ) {
				$restore_grant();
			}
		} finally {
			wp_set_current_user( $previous_user );
			wp_installing( $previous_installing );
		}
	}
	filecmd_assert( get_current_user_id() === $previous_user && wp_installing() === $previous_installing, 'Private-grant profile did not restore its principal/installing context.' );
	$profile = array(
		'fixture'                    => 10 === $grant_count
			? 'Ten direct private grants plus one ungranted control, each with two ready protected-local PDF metadata rows. No bytes are created; metadata readiness proves no storage or delivery outcome.'
			: 'One hundred direct private grants plus one ungranted control, each with two ready protected-local PDF metadata rows. No bytes are created; metadata readiness proves no storage or delivery outcome.',
		'instrumentation'            => 10 === $grant_count
			? 'Ordinary WordPress mode, both features off, warm shared native process after a disposable object-cache reset and untimed setup. Service time/peak include observer overhead; JSON encoding, row images and controls are outside measurements. The fixed ten-item profile has query/schema regression caps, with no latency or support ceiling.'
			: 'Ordinary WordPress mode, both features off, warm shared native process after a disposable object-cache reset and untimed setup. Service time/peak include observer overhead; JSON encoding, row images, pagination and authority controls are outside measurements. This 100-row page has fixed query/schema/time/payload/heap regression budgets; it does not establish independently cold, browser, integrated-host or support performance.',
		'samples'                    => $samples,
		'budgets'                    => $budgets,
		'approved_subscribers'       => true,
		'unrelated_principal_denied' => true,
		'revocation_rechecked'       => true,
		'exact_grant_restored'       => true,
		'owned_rows_unchanged'       => true,
	);
	if ( 100 === $grant_count ) {
		$profile['second_page_empty_total_100']                       = $page_two_empty_total_100;
		$profile['revoked_full_page_exact_remaining_grants_total_99'] = $revoked_full_page_exact_99;
		$profile['restored_full_page_original_order_total_100']       = $restored_full_page_original_order_100;
	}
	return $profile;
}

/**
 * Reprove notification metadata against real WordPress rows and current policy.
 *
 * @param array<string,int> $users Synthetic native principals.
 * @param callable          $run_observed Existing shared query observer.
 * @param callable          $assert_read_only Existing shared read/driver audit.
 * @return int Measured queries across the finite current-authority cases.
 */
function filecmd_bp_notification_metadata_cases( array $users, callable $run_observed, callable $assert_read_only ): int {
	global $wpdb;
	filecmd_assert(
		$wpdb instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Notification metadata requires the owned idle disposable database.'
	);
	filecmd_assert( ! function_exists( 'bp_core_get_user_displayname' ) && ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Native notification fixture requires its absent optional providers.' );
	if ( ! class_exists( 'Free_Library_BP_Integration' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-bp-integration.php';
	}

	/**
	 * Use native synthetic WordPress users behind the controlled display provider.
	 *
	 * @param mixed $identity Synthetic user identity.
	 * @return string|false Native display name or absence.
	 */
	function bp_core_get_user_displayname( $identity ) {
		++$GLOBALS['filecmd_bp_display_calls'];
		$user = get_userdata( (int) $identity );
		return $user ? $user->display_name : false;
	}

	$previous_user                       = get_current_user_id();
	$items                               = filecmd_table( 'items' );
	$comments                            = filecmd_table( 'comments' );
	$item_id                             = 0;
	$comment_id                          = 0;
	$query_count                         = 0;
	$integration                         = null;
	$hooks                               = array(
		array( 'bp_setup_nav', 'setup_profile_nav', 100 ),
		array( 'bp_init', 'register_buddypress_action', 10 ),
		array( 'bp_init', 'register_notifications_handler', 10 ),
		array( 'bp_get_activity_content_body', 'render_library_activity_content', 10 ),
		array( 'groups_delete_group', 'on_group_deletion', 10 ),
	);
	$GLOBALS['filecmd_bp_display_calls'] = 0;
	try {
		$item_id    = filecmd_item( 'notification-metadata-' . bin2hex( random_bytes( 8 ) ), $users['owner'], 'publish', 'public' );
		$inserted   = $wpdb->insert(
			$comments,
			array(
				'item_id'      => $item_id,
				'user_id'      => $users['generic'],
				'content'      => 'Synthetic notification comment.',
				'type'         => 'comment',
				'status'       => 'approved',
				'date_created' => '2026-10-23 12:00:00',
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		$comment_id = (int) $wpdb->insert_id;
		filecmd_assert( 1 === $inserted && $comment_id > 0 && '' === $wpdb->last_error, 'Synthetic notification comment could not be created.' );
		$integration_class = new ReflectionClass( Free_Library_BP_Integration::class );
		$integration       = $integration_class->newInstanceWithoutConstructor();
		$integration_class->getConstructor()->invoke( $integration );
		foreach ( $hooks as $hook ) {
			$registered_priority = has_filter( $hook[0], array( $integration, $hook[1] ) );
			filecmd_assert( $hook[2] === $registered_priority, 'Native WordPress registration lost an integration callback.' );
		}
		filecmd_assert( false === has_action( 'groups_delete_group', array( $integration, 'handle_group_deletion' ) ), 'Operational cleanup result must not be the WordPress action callback.' );
		$owned_extra = wp_json_encode(
			array(
				'lms_course_id'   => 321,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
				'lms_entity_id'   => 321,
			)
		);
		filecmd_assert( is_string( $owned_extra ), 'Synthetic owned projection markers could not be encoded.' );
		$steps = array(
			array( 'public', $users['generic'], array(), array(), true ),
			array( 'visibility-revoked', $users['generic'], array( 'visibility' => 'private' ), array(), false ),
			array( 'private-owner', $users['owner'], array( 'visibility' => 'private' ), array(), true ),
			array(
				'ownership-revoked',
				$users['owner'],
				array(
					'visibility' => 'private',
					'author_id'  => $users['admin'],
				),
				array(),
				false,
			),
			array( 'pending-comment', $users['generic'], array(), array( 'status' => 'pending' ), false ),
			array( 'mismatched-comment', $users['generic'], array(), array( 'item_id' => $item_id + 1 ), false ),
			array(
				'owned-gateway-absent',
				$users['admin'],
				array(
					'lms_mode'   => 1,
					'extra_data' => $owned_extra,
				),
				array(),
				false,
			),
		);
		foreach ( $steps as $step ) {
			wp_set_current_user( $step[1] );
			$item_fields    = array_merge(
				array(
					'author_id'  => $users['owner'],
					'visibility' => 'public',
					'lms_mode'   => 0,
					'extra_data' => null,
				),
				$step[2]
			);
			$comment_fields = array_merge(
				array(
					'item_id' => $item_id,
					'status'  => 'approved',
				),
				$step[3]
			);
			foreach ( array( array( 'items', $items, $item_id, $item_fields ), array( 'comments', $comments, $comment_id, $comment_fields ) ) as $setup ) {
				$changed = $wpdb->update( $setup[1], $setup[3], array( 'id' => $setup[2] ) );
				filecmd_assert( is_int( $changed ) && $changed >= 0 && '' === $wpdb->last_error, 'Notification authority setup failed: ' . $step[0] );
				$row = filecmd_row( $setup[1], $setup[2] );
				foreach ( $setup[3] as $key => $value ) {
					filecmd_assert( null === $value ? null === $row[ $key ] : (string) $value === (string) $row[ $key ], 'Notification authority setup did not persist its exact fields: ' . $step[0] );
				}
			}
			if ( 'owned-gateway-absent' === $step[0] ) {
				filecmd_assert( 'owned' === Free_Library_LMS_Projection_Classifier::classify( filecmd_row( $items, $item_id ) )['kind'], 'Owned notification case must not be an ambiguous projection.' );
			}
			$display_before = $GLOBALS['filecmd_bp_display_calls'];
			$observed       = $run_observed(
				static function () use ( $integration, $comment_id, $item_id ) {
					return $integration->format_notifications( 'new_library_comment_rating', $comment_id, $item_id, 1, 'array' );
				}
			);
			$query_count   += $assert_read_only( $observed[1], 'notification-' . $step[0] );
			filecmd_assert( $step[4] ? is_array( $observed[0] ) && isset( $observed[0]['text'], $observed[0]['link'] ) : false === $observed[0], 'Notification did not honor current native row authority: ' . $step[0] );
			filecmd_assert( $display_before + ( $step[4] ? 1 : 0 ) === $GLOBALS['filecmd_bp_display_calls'], 'Refused notification reached the display provider: ' . $step[0] );
		}
	} finally {
		if ( $comment_id > 0 ) {
			filecmd_assert( 1 === $wpdb->delete( $comments, array( 'id' => $comment_id ), array( '%d' ) ) && '' === $wpdb->last_error, 'Synthetic notification comment cleanup failed.' );
		}
		if ( $item_id > 0 ) {
			filecmd_assert( 1 === $wpdb->delete( $items, array( 'id' => $item_id ), array( '%d' ) ) && '' === $wpdb->last_error, 'Synthetic notification item cleanup failed.' );
		}
		if ( null !== $integration ) {
			foreach ( $hooks as $hook ) {
				filecmd_assert( remove_filter( $hook[0], array( $integration, $hook[1] ), $hook[2] ), 'Native notification hook context was not restored.' );
			}
		}
		wp_set_current_user( $previous_user );
		unset( $GLOBALS['filecmd_bp_display_calls'] );
	}
	filecmd_assert( get_current_user_id() === $previous_user, 'Native notification principal context was not restored.' );
	return $query_count;
}

/**
 * Rehearse passive download selection, native SQL failures, and missing local media.
 *
 * This focused case exercises only the real REST upload controller's download
 * resolver and delivery callback. It seeds one owned public item, retains exact
 * row images around the operation window, and keeps all storage roots beneath a
 * private disposable parent. URL sources use the reserved .invalid domain and
 * external HTTP is blocked for the duration of the fixture.
 *
 * @param array<string,int> $users Disposable WordPress principals.
 * @return array<string,bool|int> Bounded native evidence and the measured query count.
 */
function filecmd_download_read_sql_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& '' === (string) $database->last_error
		&& false === Free_Library_Transaction_State::is_active( $database )
		&& '' === (string) $database->last_error
		&& isset( $users['admin'], $users['owner'] ),
		'Download SQL rehearsal requires its idle disposable database and fixture principals.'
	);

	$admin_id      = (int) $users['admin'];
	$owner_id      = (int) $users['owner'];
	$admin_user    = get_userdata( $admin_id );
	$owner_user    = get_userdata( $owner_id );
	$previous_user = get_current_user_id();
	filecmd_assert(
		$admin_id > 0
		&& $owner_id > 0
		&& $admin_id !== $owner_id
		&& $previous_user === $admin_id
		&& $admin_user instanceof WP_User
		&& $owner_user instanceof WP_User
		&& user_can( $admin_id, 'manage_options' )
		&& in_array( 'subscriber', (array) $owner_user->roles, true ),
		'Download SQL rehearsal requires its original administrator and subscriber principals.'
	);

	if ( ! class_exists( 'Free_Library_REST_Uploads_Controller' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php';
	}
	if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
	}
	filecmd_assert( class_exists( 'Free_Library_REST_Uploads_Controller' ), 'The real uploads REST controller is unavailable.' );

	$mail_before                = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls                 = 0;
	$http_observer              = static function ( $preempt, $arguments, $url ) use ( &$http_calls ) {
		unset( $preempt, $arguments, $url );
		++$http_calls;
		return new WP_Error( 'filecmd_http_blocked', 'External HTTP is blocked in this fixture.' );
	};
	$query_log                  = array();
	$query_observer             = null;
	$query_observing            = false;
	$upload_dir_filter          = null;
	$upload_dir_filter_active   = false;
	$private_root_filter        = null;
	$private_root_filter_active = false;
	$owned_parent               = '';
	$owned_parent_created       = false;
	$owned_parent_removed       = false;
	$fs_uid                     = -1;
	$fs_gid                     = -1;

	add_filter( 'pre_http_request', $http_observer, PHP_INT_MAX, 3 );
	try {
		wp_set_current_user( $admin_id );
		filecmd_assert( get_current_user_id() === $admin_id, 'Download rehearsal did not retain its original administrator.' );
		foreach ( array( 'auth', 'secure_auth', 'logged_in', 'nonce' ) as $salt_scheme ) {
			$salt = wp_salt( $salt_scheme );
			filecmd_assert( is_string( $salt ) && '' !== $salt, 'Core salt initialization failed before the download query census.' );
		}
		$actor = wp_get_current_user();
		filecmd_assert(
			$actor instanceof WP_User
			&& $admin_id === (int) $actor->ID
			&& true === user_can( $actor, 'manage_options' )
			&& true === user_can( $actor, 'edit_others_posts' ),
			'Download query census did not warm the actual administrator capability metadata.'
		);

		$items_table    = filecmd_table( 'items' );
		$versions_table = filecmd_table( 'item_versions' );
		$token          = bin2hex( random_bytes( 8 ) );
		$item_id        = filecmd_item( 'download-read-sql-' . $token, $admin_id, 'publish', 'public' );
		filecmd_assert( $item_id > 0 && '' === (string) $database->last_error, 'Published administrator-owned fixture item could not be seeded.' );

		$url_references = array(
			'ready_main'       => 'https://download-read.invalid/' . $token . '/ready-main.pdf',
			'ready_dub'        => 'https://download-read.invalid/' . $token . '/ready-dub.pdf',
			'quarantined_main' => 'https://download-read.invalid/' . $token . '/quarantined-main.pdf',
		);
		$version_specs  = array(
			'ready_main'        => array(
				$url_references['ready_main'],
				array(
					'source_type'      => 'url',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'main',
					'is_primary'       => 0,
				),
			),
			'ready_dub'         => array(
				$url_references['ready_dub'],
				array(
					'source_type'      => 'url',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'dub',
					'is_primary'       => 1,
				),
			),
			'quarantined_main'  => array(
				$url_references['quarantined_main'],
				array(
					'source_type'      => 'url',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'quarantined',
					'file_type'        => 'pdf',
					'version_role'     => 'main',
					'is_primary'       => 1,
				),
			),
			'blank_main'        => array(
				'',
				array(
					'source_type'      => 'url',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'main',
					'is_primary'       => 1,
				),
			),
			'missing_legacy'    => array(
				'free-library/missing.pdf',
				array(
					'source_type'      => 'local_file',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'dub',
					'is_primary'       => 0,
				),
			),
			'missing_protected' => array(
				Free_Library_Local_Storage::PROTECTED_SCHEME . 'missing.pdf',
				array(
					'source_type'      => 'local_file',
					'is_encrypted'     => 0,
					'provider_managed' => 0,
					'readiness_status' => 'ready',
					'file_type'        => 'pdf',
					'version_role'     => 'dub',
					'is_primary'       => 0,
				),
			),
		);
		$version_ids    = array();
		foreach ( $version_specs as $label => $spec ) {
			$version_id = filecmd_version(
				$item_id,
				$admin_id,
				'download-read-sql-' . $label . '.pdf',
				$spec[0],
				null,
				$spec[1]
			);
			filecmd_assert( $version_id > 0 && '' === (string) $database->last_error, 'A synthetic download version could not be seeded cleanly.' );
			$version_ids[ $label ] = $version_id;
		}
		filecmd_assert(
			count( $version_ids ) === count( array_unique( array_values( $version_ids ) ) ),
			'Synthetic download versions must have distinct native identities.'
		);

		$capture_image = static function () use ( $items_table, $versions_table, $item_id, $version_ids ): array {
			$version_rows = array();
			foreach ( $version_ids as $label => $version_id ) {
				$version_rows[ $label ] = filecmd_row( $versions_table, (int) $version_id );
			}
			return array(
				'item'     => filecmd_row( $items_table, $item_id ),
				'versions' => $version_rows,
			);
		};
		$before_image  = $capture_image();
		filecmd_assert(
			'publish' === $before_image['item']['status']
			&& 'public' === $before_image['item']['visibility']
			&& $admin_id === (int) $before_image['item']['author_id']
			&& 0 === (int) $before_image['versions']['ready_main']['is_primary']
			&& 'main' === $before_image['versions']['ready_main']['version_role']
			&& 1 === (int) $before_image['versions']['ready_dub']['is_primary']
			&& 'dub' === $before_image['versions']['ready_dub']['version_role']
			&& 'quarantined' === $before_image['versions']['quarantined_main']['readiness_status']
			&& '' === $before_image['versions']['blank_main']['source_value']
			&& 'local_file' === $before_image['versions']['missing_legacy']['source_type']
			&& 'local_file' === $before_image['versions']['missing_protected']['source_type'],
			'Synthetic download rows do not match the finite selector and missing-media cases.'
		);

		filecmd_assert(
			function_exists( 'posix_geteuid' )
			&& function_exists( 'posix_getegid' ),
			'Download filesystem rehearsal requires the native effective UID and GID.'
		);
		$fs_uid       = posix_geteuid();
		$fs_gid       = posix_getegid();
		$owned_parent = rtrim( sys_get_temp_dir(), '/\\' ) . '/fl-download-read-' . bin2hex( random_bytes( 8 ) );
		filecmd_assert( mkdir( $owned_parent, 0700 ), 'Private local-download parent could not be created.' );
		$owned_parent_created = true;
		$parent_stat          = stat( $owned_parent );
		filecmd_assert(
			is_array( $parent_stat )
			&& $fs_uid === (int) $parent_stat['uid']
			&& $fs_gid === (int) $parent_stat['gid']
			&& 0700 === ( $parent_stat['mode'] & 0777 )
			&& is_writable( $owned_parent ),
			'Private local-download parent is not owned and writable by the effective UID and GID.'
		);
		$uploads_root = $owned_parent . '/uploads';
		$uploads_path = $uploads_root . '/dated';
		$private_root = $owned_parent . '/private';
		filecmd_assert(
			! file_exists( $uploads_root )
			&& ! file_exists( $uploads_path )
			&& ! file_exists( $private_root )
			&& array( '.', '..' ) === scandir( $owned_parent ),
			'Local-download roots were created before the passive reads began.'
		);

		$empty_readiness_column  = 'filecmd_absent_' . $token;
		$readiness_query         = $database->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $versions_table, 'readiness_status' );
		$empty_probe_query       = $database->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $versions_table, $empty_readiness_column );
		$fault_select_query      = $database->prepare( 'SELECT %i FROM %i', 'fl_filecmd_download_' . $token . '_missing_probe', $versions_table );
		$item_row_prefix         = $database->prepare( 'SELECT * FROM %i WHERE item_id = %d', $versions_table, $item_id );
		$version_row_prefix      = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $version_ids['ready_main'] );
		$version_identity_prefix = $database->prepare( 'SELECT id, item_id FROM %i WHERE id = %d', $versions_table, $version_ids['ready_main'] );
		$absent_version_query    = $database->prepare( 'SELECT id FROM %i WHERE id = %d', $versions_table, max( array_map( 'intval', array_values( $version_ids ) ) ) + 1048576 );
		filecmd_assert(
			is_string( $readiness_query )
			&& is_string( $empty_probe_query )
			&& is_string( $fault_select_query )
			&& is_string( $item_row_prefix )
			&& is_string( $version_row_prefix )
			&& is_string( $version_identity_prefix )
			&& is_string( $absent_version_query ),
			'Download SQL rehearsal could not prepare its finite native selectors.'
		);
		$absent_version_id  = max( array_map( 'intval', array_values( $version_ids ) ) ) + 1048576;
		$absent_version_row = $database->get_var( $absent_version_query );
		filecmd_assert( null === $absent_version_row && '' === (string) $database->last_error, 'Selected positive exact-version ID is not absent.' );
		// Prove the native probe is a clean empty result; this is compatibility evidence, not schema migration evidence.
		$empty_column_result = $database->get_var( $empty_probe_query );
		filecmd_assert(
			null === $empty_column_result && '' === (string) $database->last_error,
			'The native clean-absence readiness probe did not return a clean NULL.'
		);

		$controller      = new Free_Library_REST_Uploads_Controller();
		$download_method = new ReflectionMethod( Free_Library_REST_Uploads_Controller::class, 'get_download_version' );
		$request_for     = static function ( string $type, int $id, string $method = 'GET' ): WP_REST_Request {
			$request = new WP_REST_Request( $method, '/free-library/v1/download' );
			$request->set_url_params(
				array(
					'type' => $type,
					'id'   => $id,
				)
			);
			return $request;
		};
		$write_query     = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};
		$query_observer  = static function ( $query ) use ( &$query_log ) {
			$query_log[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
		$query_observing   = true;
		$run_read          = static function ( callable $operation, string $label ) use ( $database, &$query_log, $write_query ): array {
			$query_start       = count( $query_log );
			$result            = $operation();
			$operation_queries = array_slice( $query_log, $query_start );
			foreach ( $operation_queries as $query ) {
				filecmd_assert( ! $write_query( (string) $query ), 'Download read issued a write or transaction statement: ' . $label );
			}
			filecmd_assert(
				$GLOBALS['wpdb'] === $database
				&& '' === (string) $database->last_error,
				'Download read changed its database origin or left a database error: ' . $label
			);
			return array( $result, count( $operation_queries ) );
		};
		$heal_native_error = static function () use ( $database, $query_observer, &$query_observing ): void {
			$restore_observer = $query_observing;
			if ( $restore_observer ) {
				remove_filter( 'query', $query_observer, PHP_INT_MAX );
				$query_observing = false;
			}
			try {
				$reset = $database->get_var( 'SELECT 1' );
				filecmd_assert( 1 === (int) $reset && '' === (string) $database->last_error, 'Native SQL diagnostic could not be cleared after its evidence was captured.' );
			} finally {
				if ( $restore_observer ) {
					add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
					$query_observing = true;
				}
			}
		};
		// Count only controller SQL; the shared fault helper runs its own transaction-state controls after capturing the native error.
		$run_fault = static function ( callable $operation, string|callable $selected_sql, string $fault_sql, string $label, int $occurrence, string $error_code, int $status ) use ( $query_observer, &$query_observing, &$query_log ): int {
			$restore_observer = $query_observing;
			if ( $restore_observer ) {
				remove_filter( 'query', $query_observer, PHP_INT_MAX );
				$query_observing = false;
			}
			$query_start   = count( $query_log );
			$observed_read = static function () use ( $operation, $query_observer ) {
				add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
				try {
					return $operation();
				} finally {
					remove_filter( 'query', $query_observer, PHP_INT_MAX );
				}
			};
			try {
				filecmd_required_read_fault( $observed_read, $selected_sql, $fault_sql, $label, $occurrence, $error_code, $status );
			} finally {
				if ( $restore_observer ) {
					add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
					$query_observing = true;
				}
			}
			return count( $query_log ) - $query_start;
		};

		$query_count  = 0;
		$main_request = $request_for( 'item', $item_id );
		$main_read    = $run_read(
			static fn() => $download_method->invoke( $controller, $main_request ),
			'item-main-resolver'
		);
		$query_count += $main_read[1];
		$main_seed    = $before_image['versions']['ready_main'];
		filecmd_assert(
			$main_read[0] instanceof stdClass
			&& (int) $main_read[0]->id === (int) $main_seed['id']
			&& (int) $main_read[0]->item_id === $item_id
			&& 'main' === (string) $main_read[0]->version_role
			&& (string) $main_read[0]->source_value === (string) $main_seed['source_value'],
			'Item download resolver did not select the exact ready main over primary dub and decoy rows.'
		);

		$dub_request  = $request_for( 'version', $version_ids['ready_dub'] );
		$dub_read     = $run_read(
			static fn() => $download_method->invoke( $controller, $dub_request ),
			'exact-dub-resolver'
		);
		$query_count += $dub_read[1];
		$dub_seed     = $before_image['versions']['ready_dub'];
		filecmd_assert(
			$dub_read[0] instanceof stdClass
			&& (int) $dub_read[0]->id === (int) $dub_seed['id']
			&& (int) $dub_read[0]->item_id === $item_id
			&& 'dub' === (string) $dub_read[0]->version_role
			&& (string) $dub_read[0]->source_value === (string) $dub_seed['source_value'],
			'Exact-version resolver did not select the requested dub row.'
		);

		$download_context = Free_Library_Download_Read_Context::capture();
		filecmd_assert( $download_context instanceof Free_Library_Download_Read_Context, 'Download read context could not be captured for identity projection.' );
		$identity_read = $run_read(
			static fn() => $download_context->read_version_identity( $version_ids['ready_main'] ),
			'version-identity-projection'
		);
		$query_count  += $identity_read[1];
		$identity_seed = $before_image['versions']['ready_main'];
		filecmd_assert(
			$identity_read[0] instanceof stdClass
			&& array( 'id', 'item_id', 'readiness_status' ) === array_keys( (array) $identity_read[0] )
			&& (int) $identity_read[0]->id === (int) $identity_seed['id']
			&& (int) $identity_read[0]->item_id === (int) $identity_seed['item_id']
			&& 'ready' === (string) $identity_read[0]->readiness_status
			&& ! property_exists( $identity_read[0], 'source_metadata' )
			&& ! property_exists( $identity_read[0], 'source_value' ),
			'Exact-version identity projection exposed fields outside its finite current-schema tuple.'
		);

		foreach (
			array(
				'quarantined'  => $version_ids['quarantined_main'],
				'blank_source' => $version_ids['blank_main'],
				'missing'      => $absent_version_id,
			) as $label => $version_id
		) {
			$exact_read   = $run_read(
				static fn() => $download_method->invoke( $controller, $request_for( 'version', (int) $version_id ) ),
				'exact-version-' . $label
			);
			$query_count += $exact_read[1];
			filecmd_assert(
				array(
					'error_code' => 'file_not_found',
					'status'     => 404,
				) === filecmd_error( $exact_read[0] ),
				'Exact-version resolver changed the ' . $label . ' not-found result.'
			);
		}

		$ready_permission = $run_read(
			static fn() => $controller->check_download_permissions( $request_for( 'version', $version_ids['ready_main'] ) ),
			'ready-version-permission'
		);
		$query_count     += $ready_permission[1];
		filecmd_assert( true === $ready_permission[0], 'Administrator lost permission for a ready version.' );

		$item_permission = $run_read(
			static fn() => $controller->check_download_permissions( $request_for( 'item', $item_id ) ),
			'published-item-permission'
		);
		$query_count    += $item_permission[1];
		filecmd_assert( true === $item_permission[0], 'Administrator lost permission for the published public item.' );

		$quarantined_permission = $run_read(
			static fn() => $controller->check_download_permissions( $request_for( 'version', $version_ids['quarantined_main'] ) ),
			'quarantined-version-permission'
		);
		$query_count           += $quarantined_permission[1];
		filecmd_assert( false === $quarantined_permission[0], 'Administrator retained permission for a quarantined version.' );

		$readiness_selector = static fn ( string $query ): bool => $query === $readiness_query;

		$query_count += $run_fault(
			static fn() => $download_method->invoke( $controller, $request_for( 'item', $item_id ) ),
			$readiness_selector,
			$fault_select_query,
			'download-item-readiness-probe',
			1,
			'download_unavailable',
			503
		);

		$permission_matches    = 0;
		$permission_injections = 0;
		$permission_injector   = static function ( string $query ) use ( $readiness_query, $fault_select_query, &$permission_matches, &$permission_injections ): string {
			if ( $query === $readiness_query ) {
				++$permission_matches;
				if ( 1 === $permission_matches ) {
					++$permission_injections;
					return $fault_select_query;
				}
			}
			return $query;
		};
		$permission_request    = $request_for( 'version', $version_ids['ready_main'] );
		$previous_suppression  = $database->suppress_errors( true );
		filecmd_assert( is_bool( $previous_suppression ), 'Native SQL error suppression could not be captured.' );
		$permission_fault_start = count( $query_log );
		add_filter( 'query', $permission_injector, 10, 1 );
		try {
			$permission_fault      = $controller->check_download_permissions( $permission_request );
			$permission_diagnostic = $database->last_error;
		} finally {
			remove_filter( 'query', $permission_injector, 10 );
			$database->suppress_errors( $previous_suppression );
		}
		$permission_fault_queries = array_slice( $query_log, $permission_fault_start );
		foreach ( $permission_fault_queries as $query ) {
			filecmd_assert( ! $write_query( (string) $query ), 'Permission probe failure issued a write or transaction statement.' );
		}
		filecmd_assert(
			false === $permission_fault
			&& 1 === $permission_matches
			&& 1 === $permission_injections
			&& is_string( $permission_diagnostic )
			&& '' !== $permission_diagnostic
			&& $database->suppress_errors === $previous_suppression
			&& $GLOBALS['wpdb'] === $database,
			'Permission readiness-probe failure did not preserve its native error and fail closed after one injection.'
		);
		$query_count += count( $permission_fault_queries );
		filecmd_assert( '' !== (string) $database->last_error, 'Native permission-probe diagnostic was healed before it was checked.' );
		$heal_native_error();

		$item_row_selector = static fn ( string $query ): bool => str_starts_with( $query, $item_row_prefix );

		$query_count += $run_fault(
			static fn() => $download_method->invoke( $controller, $request_for( 'item', $item_id ) ),
			$item_row_selector,
			$fault_select_query,
			'download-item-version-row',
			1,
			'download_unavailable',
			503
		);

		$version_row_selector = static fn ( string $query ): bool => str_starts_with( $query, $version_row_prefix );

		$query_count += $run_fault(
			static fn() => $download_method->invoke( $controller, $request_for( 'version', $version_ids['ready_main'] ) ),
			$version_row_selector,
			$fault_select_query,
			'download-exact-version-row',
			1,
			'download_unavailable',
			503
		);

		$clean_matches        = 0;
		$clean_injections     = 0;
		$clean_probe_injector = static function ( string $query ) use ( $readiness_query, $empty_probe_query, &$clean_matches, &$clean_injections ): string {
			if ( $query === $readiness_query ) {
				++$clean_matches;
				if ( 1 === $clean_matches ) {
					++$clean_injections;
					return $empty_probe_query;
				}
			}
			return $query;
		};
		$clean_probe_start    = count( $query_log );
		add_filter( 'query', $clean_probe_injector, 10, 1 );
		try {
			$clean_absence_read = $download_context->read_version_identity( $version_ids['ready_main'] );
		} finally {
			remove_filter( 'query', $clean_probe_injector, 10 );
		}
		$clean_probe_queries      = array_slice( $query_log, $clean_probe_start );
		$empty_probe_queries      = array_values( array_filter( $clean_probe_queries, static fn ( string $query ): bool => $query === $empty_probe_query ) );
		$selected_version_queries = array_values( array_filter( $clean_probe_queries, static fn ( string $query ): bool => str_starts_with( $query, $version_identity_prefix ) ) );
		$query_count             += count( $clean_probe_queries );
		filecmd_assert(
			1 === $clean_matches
			&& 1 === $clean_injections
			&& 1 === count( $empty_probe_queries )
			&& 1 === count( $selected_version_queries )
			&& false === str_contains( $selected_version_queries[0], 'readiness_status' )
			&& $clean_absence_read instanceof stdClass
			&& array( 'id', 'item_id' ) === array_keys( (array) $clean_absence_read )
			&& (int) $clean_absence_read->id === (int) $identity_seed['id']
			&& (int) $clean_absence_read->item_id === (int) $identity_seed['item_id']
			&& '' === (string) $database->last_error,
			'Clean missing-readiness compatibility did not use one native NULL probe and the ready row fallback without a readiness predicate.'
		);

		$upload_dir_filter   = static function ( array $upload_dir ) use ( $uploads_root, $uploads_path ): array {
			$upload_dir['basedir'] = $uploads_root;
			$upload_dir['path']    = $uploads_path;
			return $upload_dir;
		};
		$private_root_filter = static function ( $fallback_root ) use ( $private_root ): string {
			unset( $fallback_root );
			return $private_root;
		};
		add_filter( 'upload_dir', $upload_dir_filter, PHP_INT_MAX, 1 );
		$upload_dir_filter_active = true;
		add_filter( 'free_library_private_media_root', $private_root_filter, PHP_INT_MAX, 1 );
		$private_root_filter_active = true;
		foreach (
			array(
				'legacy-local'    => $version_ids['missing_legacy'],
				'protected-local' => $version_ids['missing_protected'],
			) as $label => $version_id
		) {
			foreach ( array( 'GET', 'HEAD' ) as $method ) {
				$local_read   = $run_read(
					static fn() => $controller->download_encrypted_file( $request_for( 'version', $version_id, $method ) ),
					$label . '-' . strtolower( $method )
				);
				$query_count += $local_read[1];
				filecmd_assert(
					array(
						'error_code' => 'file_not_found',
						'status'     => 404,
					) === filecmd_error( $local_read[0] )
					&& is_dir( $owned_parent )
					&& array( '.', '..' ) === scandir( $owned_parent ),
					'An absent local GET or HEAD initialized storage or changed its finite not-found result.'
				);
			}
		}
		$final_parent_stat = stat( $owned_parent );
		filecmd_assert(
			is_array( $final_parent_stat )
			&& $fs_uid === (int) $final_parent_stat['uid']
			&& $fs_gid === (int) $final_parent_stat['gid']
			&& 0700 === ( $final_parent_stat['mode'] & 0777 )
			&& ! file_exists( $uploads_root )
			&& ! file_exists( $uploads_path )
			&& ! file_exists( $private_root ),
			'Passive local GET/HEAD changed the owned parent or created a storage root.'
		);
	} finally {
		if ( $query_observing && null !== $query_observer ) {
			remove_filter( 'query', $query_observer, PHP_INT_MAX );
		}
		if ( $upload_dir_filter_active && null !== $upload_dir_filter ) {
			remove_filter( 'upload_dir', $upload_dir_filter, PHP_INT_MAX );
		}
		if ( $private_root_filter_active && null !== $private_root_filter ) {
			remove_filter( 'free_library_private_media_root', $private_root_filter, PHP_INT_MAX );
		}
		remove_filter( 'pre_http_request', $http_observer, PHP_INT_MAX );
		if ( get_current_user_id() !== $previous_user ) {
			wp_set_current_user( $previous_user );
		}
		if ( $owned_parent_created && is_dir( $owned_parent ) ) {
			$parent_entries = scandir( $owned_parent );
			if ( array( '.', '..' ) === $parent_entries ) {
				$owned_parent_removed = rmdir( $owned_parent );
			}
		}
	}

	$after_image    = $capture_image();
	$restored_actor = get_current_user_id();
	filecmd_assert(
		$before_image === $after_image,
		'Download operations changed one or more exact seeded item or version rows.'
	);
	filecmd_assert(
		$owned_parent_removed
		&& $previous_user === $restored_actor
		&& $database === $GLOBALS['wpdb']
		&& $database === $wpdb
		&& '' === (string) $database->last_error
		&& false === Free_Library_Transaction_State::is_active( $database )
		&& '' === (string) $database->last_error
		&& 0 === $http_calls
		&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before
		&& ( null === $query_observer || false === has_filter( 'query', $query_observer ) )
		&& ( null === $upload_dir_filter || false === has_filter( 'upload_dir', $upload_dir_filter ) )
		&& ( null === $private_root_filter || false === has_filter( 'free_library_private_media_root', $private_root_filter ) )
		&& false === has_filter( 'pre_http_request', $http_observer ),
		'Download read rehearsal did not restore its owner, idle database, empty temporary parent, or no-I/O envelope.'
	);
	filecmd_assert( count( $query_log ) === $query_count, 'Download query count diverged from its operation census.' );
	foreach ( $query_log as $query ) {
		filecmd_assert( ! $write_query( (string) $query ), 'Download operation census observed a write or transaction statement.' );
	}

	return array(
		'item_main_preferred'         => true,
		'exact_dub_selected'          => true,
		'finite_not_found'            => true,
		'permissions_preserved'       => true,
		'native_failures_fail_closed' => true,
		'clean_readiness_absence'     => true,
		'local_get_head_inert'        => true,
		'seed_rows_unchanged'         => true,
		'no_database_writes'          => true,
		'no_external_io'              => true,
		'fs_uid'                      => $fs_uid,
		'fs_gid'                      => $fs_gid,
		'query_count'                 => $query_count,
	);
}
/**
 * Rehearse native uploads resolver, permission, payload, and quota reads.
 *
 * @param array<string,int> $users Disposable WordPress principals.
 * @return array<string,bool|int> Finite native evidence and a measured query count.
 */
function filecmd_upload_read_sql_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database )
		&& '' === (string) $database->last_error
		&& isset( $users['admin'], $users['owner'] ),
		'Uploads SQL rehearsal requires its idle disposable database and fixture principals.'
	);

	$admin_id   = (int) $users['admin'];
	$owner_id   = (int) $users['owner'];
	$admin_user = get_userdata( $admin_id );
	$owner_user = get_userdata( $owner_id );
	filecmd_assert(
		$admin_id > 0
		&& $owner_id > 0
		&& $admin_id !== $owner_id
		&& $admin_user instanceof WP_User
		&& $owner_user instanceof WP_User
		&& user_can( $admin_id, 'manage_options' )
		&& in_array( 'subscriber', (array) $owner_user->roles, true ),
		'Uploads SQL rehearsal requires distinct valid admin and subscriber principals.'
	);

	if ( ! class_exists( 'Free_Library_REST_Uploads_Controller' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php';
	}
	filecmd_assert( class_exists( 'Free_Library_REST_Uploads_Controller' ), 'The real uploads REST controller is unavailable.' );

	$previous_user      = get_current_user_id();
	$mail_before        = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls         = 0;
	$http_observer      = static function ( $preempt, $arguments, $url ) use ( &$http_calls ) {
		unset( $preempt, $arguments, $url );
		++$http_calls;
		return new WP_Error( 'filecmd_http_blocked', 'External HTTP is blocked in this fixture.' );
	};
	$query_observer     = null;
	$query_observing    = false;
	$limit_observer     = null;
	$limit_observing    = false;
	$query_log          = array();
	$staged_limit       = 3;
	$limit_filter_calls = 0;

	add_filter( 'pre_http_request', $http_observer, PHP_INT_MAX, 3 );
	try {
		wp_set_current_user( $admin_id );
		filecmd_assert( get_current_user_id() === $admin_id, 'Fixture administrator could not become the current actor.' );
		$items_table    = filecmd_table( 'items' );
		$versions_table = filecmd_table( 'item_versions' );
		$token          = bin2hex( random_bytes( 8 ) );
		$item_id        = filecmd_item( 'uploads-read-sql-' . $token, $admin_id, 'publish', 'public' );
		filecmd_assert( $item_id > 0 && '' === (string) $database->last_error, 'Published admin-owned fixture item could not be seeded.' );

		$recent_date = current_time( 'mysql' );
		// Mirror the runtime's stored-clock cutoff for the stale quota decoy.
		$current_stamp = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp -- The runtime uses this stored-clock convention.
		$stale_date    = wp_date( 'Y-m-d H:i:s', $current_stamp - 3 * DAY_IN_SECONDS );
		$locator_root  = 'https://example.invalid/uploads-read/' . $token . '/';
		$filename_root = 'uploads-read-' . $token . '-';
		$main_locator  = $locator_root . 'ready_main.pdf';
		$dub_locator   = $locator_root . 'ready_dub.pdf';
		$main_filename = $filename_root . 'ready_main.pdf';
		$version_specs = array(
			'ready_dub'        => array(
				$item_id,
				$admin_id,
				array(
					'version_role' => 'dub',
					'is_primary'   => 1,
				),
			),
			'ready_main'       => array( $item_id, $admin_id, array() ),
			'quarantined_main' => array(
				$item_id,
				$admin_id,
				array(
					'is_primary'       => 1,
					'readiness_status' => 'quarantined',
				),
			),
			'blank_main'       => array( $item_id, $admin_id, array( 'is_primary' => 1 ) ),
			'owner_recent_a'   => array( 0, $owner_id, array() ),
			'owner_recent_b'   => array( 0, $owner_id, array() ),
			'owner_attached'   => array( $item_id, $owner_id, array( 'version_role' => 'dub' ) ),
			'owner_stale'      => array( 0, $owner_id, array( 'date_created' => $stale_date ) ),
			'admin_recent'     => array( 0, $admin_id, array() ),
		);
		$version_ids   = array();
		foreach ( $version_specs as $label => $spec ) {
			list( $version_item_id, $version_author_id, $overrides ) = $spec;
			$locator               = 'blank_main' === $label ? '' : $locator_root . $label . '.pdf';
			$version_ids[ $label ] = filecmd_version(
				$version_item_id,
				$version_author_id,
				$filename_root . $label . '.pdf',
				$locator,
				null,
				array_merge(
					array(
						'source_type'  => 'url',
						'is_primary'   => 0,
						'date_created' => $recent_date,
					),
					$overrides
				)
			);
			filecmd_assert( '' === (string) $database->last_error, 'A synthetic uploads version could not be seeded cleanly.' );
		}
		filecmd_assert(
			count( $version_ids ) === count( array_unique( array_values( $version_ids ) ) ),
			'Synthetic uploads versions must have distinct native identities.'
		);

		$capture_image = static function () use ( $items_table, $versions_table, $item_id, $version_ids ): array {
			$version_rows = array();
			$row_ids      = array_values( $version_ids );
			sort( $row_ids, SORT_NUMERIC );
			foreach ( $row_ids as $row_id ) {
				$version_rows[] = filecmd_row( $versions_table, (int) $row_id );
			}
			return array(
				'item'     => filecmd_row( $items_table, $item_id ),
				'versions' => $version_rows,
			);
		};
		$before_image  = $capture_image();
		$absent_id     = max( array_values( $version_ids ) ) + 1048576;
		$absent_row    = $database->get_var( $database->prepare( 'SELECT id FROM %i WHERE id = %d', $versions_table, $absent_id ) );
		filecmd_assert( null === $absent_row && '' === (string) $database->last_error, 'Selected positive version ID is not absent.' );

		$controller = new Free_Library_REST_Uploads_Controller();
		filecmd_upload_processing_resource_cases( $controller );
		$main_resolver    = new ReflectionMethod( Free_Library_REST_Uploads_Controller::class, 'get_download_version' );
		$payload_resolver = new ReflectionMethod( Free_Library_REST_Uploads_Controller::class, 'canonical_version_payload_from_row' );
		$capacity_check   = new ReflectionMethod( Free_Library_Upload_LMS_Context::class, 'assert_staging_capacity' );
		$request_for      = static function ( string $type, int $id ): WP_REST_Request {
			$request = new WP_REST_Request( 'GET', '/free-library/v1/download' );
			$request->set_url_params(
				array(
					'type' => $type,
					'id'   => $id,
				)
			);
			return $request;
		};
		$write_query      = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};
		$query_observer   = static function ( $query ) use ( &$query_log ) {
			$query_log[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
		$query_observing = true;
		$run_read        = static function ( callable $operation, string $label ) use ( $database, &$query_log, $write_query ): array {
			$query_start       = count( $query_log );
			$result            = $operation();
			$operation_queries = array_slice( $query_log, $query_start );
			foreach ( $operation_queries as $query ) {
				filecmd_assert( ! $write_query( (string) $query ), 'Uploads read issued a write or transaction statement: ' . $label );
			}
			filecmd_assert( '' === (string) $database->last_error, 'Uploads read left a native database error: ' . $label );
			filecmd_assert( $GLOBALS['wpdb'] === $database, 'Uploads read changed the ambient database driver: ' . $label );
			return array( $result, count( $operation_queries ) );
		};

		$query_count = 0;
		// Native request parameter precedence and strict actor binding add no LMS grant.
		$upload_context  = new ReflectionMethod( Free_Library_Upload_LMS_Context::class, 'get_lms_upload_context' );
		$upload_request  = static function ( array $params, bool $multipart = false, array $query = array(), string $route = '/free-library/v1/uploads/file' ): WP_REST_Request {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_query_params( $query );
			if ( $multipart ) {
				$request->set_header( 'Content-Type', 'multipart/form-data; boundary=fl-native-principal' );
				$request->set_body_params( $params );
			} else {
				$request->set_header( 'Content-Type', 'application/json' );
				$json = wp_json_encode( $params, JSON_PRESERVE_ZERO_FRACTION );
				filecmd_assert( is_string( $json ), 'Native principal request JSON could not be encoded.' );
				$request->set_body( $json );
			}
			return $request;
		};
		$principal_cases = array(
			'omitted'                  => array( $upload_request( array() ), null, false, null ),
			'json-admin'               => array( $upload_request( array( 'expected_user_id' => $admin_id ) ), null, false, null ),
			'multipart-admin'          => array( $upload_request( array( 'expected_user_id' => (string) $admin_id ), true ), null, false, null ),
			'json-null-query-decoy'    => array( $upload_request( array( 'expected_user_id' => null ), false, array( 'expected_user_id' => $admin_id ) ), 'rest_upload_principal_changed', false, null ),
			'json-float'               => array( $upload_request( array( 'expected_user_id' => (float) $admin_id ) ), 'rest_upload_principal_changed', false, null ),
			'json-owner'               => array( $upload_request( array( 'expected_user_id' => $owner_id ) ), 'rest_upload_principal_changed', false, null ),
			'multipart-query-decoy'    => array( $upload_request( array( 'expected_user_id' => (string) $owner_id ), true, array( 'expected_user_id' => $admin_id ) ), 'rest_upload_principal_changed', false, null ),
			'json-leading-zero'        => array( $upload_request( array( 'expected_user_id' => '0' . $admin_id ) ), 'rest_upload_principal_changed', false, null ),
			'explicit-owner'           => array( $upload_request( array( 'expected_user_id' => $owner_id ) ), null, false, $owner_id ),
			'explicit-admin-mismatch'  => array( $upload_request( array( 'expected_user_id' => $owner_id ) ), 'rest_upload_principal_changed', false, $admin_id ),
			'required-without-context' => array( $upload_request( array( 'expected_user_id' => $admin_id ) ), 'lms_upload_context_required', true, null ),
		);
		foreach ( $principal_cases as $principal_label => $principal_case ) {
			list( $principal_request, $principal_error, $principal_required, $principal_id ) = $principal_case;
			$principal_read = $run_read(
				static function () use ( $controller, $upload_context, $principal_label, $principal_request, $principal_required, $principal_id ) {
					if ( 'json-null-query-decoy' === $principal_label ) {
						$merged_params = $principal_request->get_params();
						filecmd_assert( array_key_exists( 'expected_user_id', $merged_params ) && null === $merged_params['expected_user_id'], 'Native JSON null did not retain precedence over the query actor decoy.' );
					}
					return $upload_context->invoke( $controller, $principal_request, $principal_required, $principal_id );
				},
				'upload-principal-' . $principal_label
			);
			$query_count   += $principal_read[1];
			// Native get_params may read permalink_structure; run_read still forbids every SQL write.
			filecmd_assert( get_current_user_id() === $admin_id, 'Native upload principal admission changed the ambient administrator.' );
			if ( null === $principal_error ) {
				filecmd_assert( null === $principal_read[0], 'An admitted native upload principal unexpectedly granted or refused LMS context: ' . $principal_label );
			} else {
				filecmd_assert(
					array(
						'error_code' => $principal_error,
						'status'     => $principal_required ? 400 : 403,
					) === filecmd_error( $principal_read[0] ),
					'Native request principal admission did not preserve its finite refusal: ' . $principal_label
				);
				if ( 'rest_upload_principal_changed' === $principal_error ) {
					filecmd_assert( 'The session changed. Reload before uploading.' === $principal_read[0]->get_error_message() && array( 'status' => 403 ) === $principal_read[0]->get_error_data(), 'Native upload principal refusal changed its message or exposed additional diagnostics.' );
				}
			}
		}

		$principal_memory_limit = ini_get( 'memory_limit' );
		filecmd_assert( is_string( $principal_memory_limit ) && wp_is_ini_value_changeable( 'memory_limit' ), 'Native callback admission requires its restorable process memory preimage.' );
		try {
			foreach ( array(
				'smart_upload_file'      => array( '/free-library/v1/uploads/file', true ),
				'get_gdrive_upload_url'  => array( '/free-library/v1/uploads/gdrive-url', false ),
				'get_youtube_upload_url' => array( '/free-library/v1/uploads/youtube-url', false ),
				'process_gdrive_file'    => array( '/free-library/v1/uploads/process-gdrive-file', false ),
				'adopt_gdrive_file'      => array( '/free-library/v1/uploads/gdrive-adopt', false ),
				'link_youtube_video'     => array( '/free-library/v1/uploads/youtube-link', false ),
			) as $principal_callback => $principal_transport ) {
				$callback_request = $upload_request( array( 'expected_user_id' => $principal_transport[1] ? (string) $owner_id : $owner_id ), $principal_transport[1], array(), $principal_transport[0] );
				$callback_read    = $run_read( static fn() => $controller->$principal_callback( $callback_request ), 'upload-callback-principal-' . $principal_callback );
				$query_count     += $callback_read[1];
				filecmd_assert(
					array(
						'error_code' => 'rest_upload_principal_changed',
						'status'     => 403,
					) === filecmd_error( $callback_read[0] ),
					'Native upload callback could not reach or preserve expected-principal refusal: ' . $principal_callback
				);
				filecmd_assert( 'The session changed. Reload before uploading.' === $callback_read[0]->get_error_message() && array( 'status' => 403 ) === $callback_read[0]->get_error_data() && get_current_user_id() === $admin_id, 'Native callback principal refusal changed the finite message, data or ambient actor.' );
			}
		} finally {
			// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- Restore only this disposable callback scope's exact owned process-memory preimage.
			filecmd_assert( false !== ini_set( 'memory_limit', $principal_memory_limit ) && ini_get( 'memory_limit' ) === $principal_memory_limit, 'Native upload callback admission did not restore its process memory preimage.' );
		}

		$main_request = $request_for( 'item', $item_id );
		$main_read    = $run_read(
			static fn() => $main_resolver->invoke( $controller, $main_request ),
			'item-main-resolver'
		);
		$query_count += $main_read[1];
		filecmd_assert(
			$main_read[0] instanceof stdClass
			&& (int) $main_read[0]->id === $version_ids['ready_main']
			&& 'main' === (string) $main_read[0]->version_role
			&& $main_locator === (string) $main_read[0]->source_value,
			'Item download resolver did not prefer the ready main over the primary dub.'
		);

		$dub_request  = $request_for( 'version', $version_ids['ready_dub'] );
		$dub_read     = $run_read(
			static fn() => $main_resolver->invoke( $controller, $dub_request ),
			'exact-dub-resolver'
		);
		$query_count += $dub_read[1];
		filecmd_assert(
			$dub_read[0] instanceof stdClass
			&& (int) $dub_read[0]->id === $version_ids['ready_dub']
			&& 'dub' === (string) $dub_read[0]->version_role
			&& $dub_locator === (string) $dub_read[0]->source_value,
			'Exact-version download resolver did not select the requested dub.'
		);

		foreach (
			array(
				'quarantined'  => $version_ids['quarantined_main'],
				'blank_source' => $version_ids['blank_main'],
				'absent'       => $absent_id,
			) as $label => $version_id
		) {
			$exact_request = $request_for( 'version', (int) $version_id );
			$exact_read    = $run_read(
				static fn() => $main_resolver->invoke( $controller, $exact_request ),
				'exact-version-' . $label
			);
			$query_count  += $exact_read[1];
			filecmd_assert(
				array(
					'error_code' => 'file_not_found',
					'status'     => 404,
				) === filecmd_error( $exact_read[0] ),
				'Exact-version resolver changed the ' . $label . ' not-found result.'
			);
		}

		$ready_permission_request = $request_for( 'version', $version_ids['ready_main'] );
		$ready_permission         = $run_read(
			static fn() => $controller->check_download_permissions( $ready_permission_request ),
			'ready-version-permission'
		);
		$query_count             += $ready_permission[1];
		filecmd_assert( true === $ready_permission[0], 'Administrator lost download permission for a ready version.' );

		$quarantined_permission_request = $request_for( 'version', $version_ids['quarantined_main'] );
		$quarantined_permission         = $run_read(
			static fn() => $controller->check_download_permissions( $quarantined_permission_request ),
			'quarantined-version-permission'
		);
		$query_count                   += $quarantined_permission[1];
		filecmd_assert( false === $quarantined_permission[0], 'Administrator retained download permission for a quarantined version.' );

		$item_permission_request = $request_for( 'item', $item_id );
		$item_permission         = $run_read(
			static fn() => $controller->check_download_permissions( $item_permission_request ),
			'item-download-permission'
		);
		$query_count            += $item_permission[1];
		filecmd_assert( true === $item_permission[0], 'Administrator lost download permission for the published item.' );

		$payload_rows = array_column( $before_image['versions'], null, 'id' );
		$payload_row  = $payload_rows[ $version_ids['ready_main'] ] ?? null;
		filecmd_assert( is_array( $payload_row ) && (int) $payload_row['id'] === $version_ids['ready_main'], 'Canonical payload lost its exact admitted row preimage.' );
		$payload_read     = $run_read(
			static fn() => $payload_resolver->invoke( $controller, $payload_row ),
			'canonical-main-payload'
		);
		$query_count     += $payload_read[1];
		$expected_payload = array(
			'library_version_id' => $version_ids['ready_main'],
			'library_version'    => array(
				'id'                  => $version_ids['ready_main'],
				'item_id'             => $item_id,
				'file_type'           => 'pdf',
				'original_filename'   => $main_filename,
				'version_role'        => 'main',
				'language_code'       => 'en',
				'timeline_group'      => 'original',
				'source_version_id'   => 0,
				'readiness_status'    => 'ready',
				'provider'            => 'url',
				'provider_ref'        => $main_locator,
				'playback_compatible' => true,
				'provider_managed'    => false,
				'source_hash'         => filecmd_provider_hash( 'url', $main_locator ),
			),
		);
		filecmd_assert( $expected_payload === $payload_read[0], 'Canonical version payload changed an existing projected field or identity.' );
		filecmd_assert( 0 === $payload_read[1], 'Canonical payload mapping reread an already admitted version.' );
		// Missing-version refusal remains covered by the exact-version resolver above.

		$limit_observer = static function ( $default_limit, $actor_id ) use ( &$staged_limit, &$limit_filter_calls, $owner_id ) {
			unset( $default_limit );
			++$limit_filter_calls;
			filecmd_assert( (int) $actor_id === $owner_id, 'Daily staged-upload limit filter received the wrong actor.' );
			return $staged_limit;
		};
		add_filter( 'free_library_daily_staged_upload_limit', $limit_observer, 10, 2 );
		$limit_observing = true;
		$actor_switch    = $run_read(
			static fn() => wp_set_current_user( $owner_id ),
			'subscriber-actor-switch'
		);
		$query_count    += $actor_switch[1];
		$owner_authority = $run_read(
			static function () use ( $owner_id ) {
				return array(
					'current_actor'     => get_current_user_id(),
					'editor_or_admin'   => free_library_is_editor_or_admin(),
					'edit_others_posts' => user_can( $owner_id, 'edit_others_posts' ),
					'manage_options'    => user_can( $owner_id, 'manage_options' ),
				);
			},
			'subscriber-authority'
		);
		$query_count    += $owner_authority[1];
		filecmd_assert(
			(int) $owner_authority[0]['current_actor'] === $owner_id
			&& false === $owner_authority[0]['editor_or_admin']
			&& false === $owner_authority[0]['edit_others_posts']
			&& false === $owner_authority[0]['manage_options'],
			'Quota rehearsal owner unexpectedly has editor or administrator authority.'
		);

		$capacity_three = $run_read(
			static fn() => $capacity_check->invoke( $controller ),
			'capacity-at-three'
		);
		$query_count   += $capacity_three[1];
		filecmd_assert( true === $capacity_three[0], 'Two recent unattached owner versions did not fit under the limit of three.' );

		$staged_limit  = 2;
		$capacity_two  = $run_read(
			static fn() => $capacity_check->invoke( $controller ),
			'capacity-at-two'
		);
		$query_count  += $capacity_two[1];
		$capacity_data = is_wp_error( $capacity_two[0] ) ? $capacity_two[0]->get_error_data() : null;
		filecmd_assert(
			array(
				'error_code' => 'staged_upload_limit',
				'status'     => 429,
			) === filecmd_error( $capacity_two[0] )
			&& is_array( $capacity_data )
			&& 2 === (int) ( $capacity_data['limit'] ?? 0 )
			&& 2 === $limit_filter_calls,
			'Quota rejection did not preserve its 429 status and configured limit.'
		);

		// Select this actor's COUNT without depending on the moving time cutoff.
		$capacity_prefix = $database->prepare(
			'SELECT COUNT(*) FROM %i WHERE item_id = 0 AND author_id = %d AND date_created >= ',
			$versions_table,
			$owner_id
		);
		$capacity_fault  = $database->prepare( 'SELECT %i FROM %i', 'fl_upload_capacity_missing_probe', $versions_table );
		filecmd_assert( is_string( $capacity_prefix ) && is_string( $capacity_fault ), 'Native capacity fault SQL could not be prepared.' );
		$fault_start = count( $query_log );
		filecmd_required_read_fault(
			static fn() => $capacity_check->invoke( $controller ),
			static fn( string $query ): bool => str_starts_with( $query, $capacity_prefix ),
			$capacity_fault,
			'uploads-staging-capacity',
			1,
			'staged_upload_capacity_unavailable',
			503
		);
		$query_count += count( $query_log ) - $fault_start;
		filecmd_assert( 2 === $limit_filter_calls, 'A failed quota read reached the limit filter.' );

		// Keep the real controller/wpdb and substitute only the provider ticket.
		$ticket_provider  = new class() extends Free_Library_Google_Drive_API {
			/**
			 * Raw synthetic provider result selected by the native case.
			 *
			 * @var mixed
			 */
			public $ticket;
			/**
			 * Native query count at the provider-return boundary.
			 *
			 * @var int
			 */
			public $queries_at_return = -1;
			/**
			 * Number of controlled provider calls.
			 *
			 * @var int
			 */
			public $calls = 0;

			/** Construct without credentials or a provider client. */
			public function __construct() {}

			/**
			 * Return the selected ticket without allocating a provider object.
			 *
			 * @param mixed $file_name Ignored synthetic name.
			 * @param mixed $file_mime_type Ignored synthetic MIME declaration.
			 * @param mixed $file_size Ignored synthetic byte declaration.
			 * @param mixed $origin_url Ignored synthetic origin.
			 * @param mixed $folder_id Ignored synthetic destination.
			 * @param mixed $private_archive_purpose Ignored synthetic archive purpose.
			 * @return mixed Selected raw result.
			 */
			public function get_resumable_upload_url( $file_name, $file_mime_type, $file_size, $origin_url, $folder_id = null, $private_archive_purpose = null ) {
				unset( $file_name, $file_mime_type, $file_size, $origin_url, $folder_id, $private_archive_purpose );
				global $wpdb;
				++$this->calls;
				$this->queries_at_return = (int) $wpdb->num_queries;
				return $this->ticket;
			}
		};
		$ticket_singleton = new ReflectionProperty( Free_Library_Google_Drive_API::class, '_instance' );
		$ticket_previous  = $ticket_singleton->getValue();
		$ticket_singleton->setValue( null, $ticket_provider );
		try {
			foreach ( array(
				null,
				(object) array(
					'file_id'    => 'drive-native-ticket',
					'upload_url' => 'https://upload.invalid/native',
				),
				array(
					'file_id'    => 'drive-native-ticket',
					'upload_url' => array( 'https://upload.invalid/native' ),
				),
				new WP_Error( 'synthetic_upload_failure', 'Synthetic provider upload refusal.' ),
			) as $ticket_case ) {
				$ticket_provider->ticket = $ticket_case;
				$ticket_calls_before     = $ticket_provider->calls;
				$ticket_read             = $run_read(
					static function () use ( $admin_id, $controller ) {
						wp_set_current_user( $admin_id );
						$request = new WP_REST_Request( 'POST', '/free-library/v1/uploads/gdrive-url' );
						$request->set_body_params(
							array(
								'file_name' => 'native-ticket.bin',
								'file_type' => 'application/octet-stream',
								'file_size' => 10,
							)
						);
						return $controller->get_gdrive_upload_url( $request );
					},
					'provider-ticket-admission'
				);
				$query_count            += $ticket_read[1];
				filecmd_assert(
					array(
						'error_code' => 'gdrive_error',
						'status'     => 500,
					) === filecmd_error( $ticket_read[0] ),
					'Native ticket admission must preserve its finite 500 refusal.'
				);
				filecmd_assert( $ticket_calls_before + 1 === $ticket_provider->calls && $ticket_provider->queries_at_return === (int) $database->num_queries, 'Native ticket refusal must occur after one provider result and before any subsequent query.' );
			}
		} finally {
			$ticket_singleton->setValue( null, $ticket_previous );
		}
		filecmd_assert( $ticket_previous === $ticket_singleton->getValue(), 'The native ticket fixture must restore the original provider singleton.' );

		foreach ( array( 'encrypted_download_stream_read', 'encrypted_download_stream_eof' ) as $closed_stream_method ) {
			foreach ( array( false, true ) as $closed_stream_provider ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- The native closed-resource fixture requires an owned in-memory PHP handle.
				$closed_stream = fopen( 'php://temp', 'w+b' );
				filecmd_assert( is_resource( $closed_stream ), 'Native stream admission requires its owned in-memory handle.' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only the fixture's handle to exercise native lifetime refusal.
				fclose( $closed_stream );
				$closed_arguments  = 'encrypted_download_stream_read' === $closed_stream_method ? array( $closed_stream, 1, $closed_stream_provider ) : array( $closed_stream, $closed_stream_provider );
				$closed_reflection = new ReflectionMethod( $controller, $closed_stream_method );
				$closed_read       = $run_read( static fn() => $closed_reflection->invokeArgs( $controller, $closed_arguments ), 'closed-encrypted-stream-admission' );
				$query_count      += $closed_read[1];
				filecmd_assert(
					0 === $closed_read[1] && array(
						'error_code' => $closed_stream_provider ? 'gdrive_stream_invalid' : 'file_not_readable',
						'status'     => $closed_stream_provider ? 502 : 500,
					) === filecmd_error( $closed_read[0] ),
					'Native closed-stream admission must return its finite refusal without SQL.'
				);
			}
		}

		remove_filter( 'query', $query_observer, PHP_INT_MAX );
		$query_observing = false;
		$after_image     = $capture_image();
		filecmd_assert( $before_image === $after_image, 'Uploads reads changed a seeded item or version row.' );
		filecmd_assert(
			$GLOBALS['wpdb'] === $database
			&& '' === (string) $database->last_error
			&& false === Free_Library_Transaction_State::is_active( $database ),
			'Uploads SQL rehearsal did not finish on its clean idle original database driver.'
		);
		filecmd_assert(
			0 === $http_calls
			&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Uploads reads attempted external HTTP or mail.'
		);
		filecmd_assert( count( $query_log ) === $query_count, 'Measured uploads query count does not match captured operations.' );
	} finally {
		if ( $query_observing && null !== $query_observer ) {
			remove_filter( 'query', $query_observer, PHP_INT_MAX );
		}
		if ( $limit_observing && null !== $limit_observer ) {
			remove_filter( 'free_library_daily_staged_upload_limit', $limit_observer, 10 );
		}
		try {
			wp_set_current_user( $previous_user );
		} finally {
			remove_filter( 'pre_http_request', $http_observer, PHP_INT_MAX );
		}
	}

	filecmd_assert(
		get_current_user_id() === $previous_user
		&& false === has_filter( 'query', $query_observer )
		&& false === has_filter( 'free_library_daily_staged_upload_limit', $limit_observer )
		&& false === has_filter( 'pre_http_request', $http_observer )
		&& 0 === $http_calls
		&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
		'Uploads SQL fixture did not restore actor, observers, and external-effect witnesses.'
	);

	return array(
		'item_prefers_ready_main'  => true,
		'exact_version_and_errors' => true,
		'download_permissions'     => true,
		'canonical_payload'        => true,
		'daily_staged_limit'       => true,
		'capacity_native_fault'    => true,
		'processing_resources'     => true,
		'upload_principal_bound'   => true,
		'seed_rows_unchanged'      => true,
		'no_external_effects'      => true,
		'read_query_count'         => $query_count,
	);
}

/**
 * Prove processing-memory configuration and bounded native stream behavior.
 *
 * @param Free_Library_REST_Uploads_Controller $controller Actual upload controller.
 * @return void
 */
function filecmd_upload_processing_resource_cases( Free_Library_REST_Uploads_Controller $controller ): void {
	global $wpdb;
	$queries_before = (int) $wpdb->num_queries;
	$original_limit = ini_get( 'memory_limit' );
	$context_hook   = 'free_library_processing_memory_limit';
	filecmd_assert( is_string( $original_limit ) && wp_is_ini_value_changeable( 'memory_limit' ) && false === has_filter( $context_hook ), 'Processing-memory probe requires a changeable disposable process with no pre-existing context hooks.' );
	filecmd_assert( 256 * MB_IN_BYTES === wp_convert_hr_to_bytes( WP_MAX_MEMORY_LIMIT ), 'Processing-memory probe requires the pinned core default 256M configured target.' );
	$memory_request   = new ReflectionMethod( $controller, 'raise_processing_memory_limit' );
	$operator_limit   = null;
	$inherited_target = null;
	$observed         = array();
	$throw_filter     = false;
	$filter_error     = new RuntimeException( 'Synthetic processing-memory filter refusal.' );
	$observer         = static function ( $limit ) use ( &$operator_limit, &$observed, &$throw_filter, $filter_error ) {
		$observed[] = $limit;
		if ( $throw_filter ) {
			throw $filter_error;
		}
		return null === $operator_limit ? $limit : $operator_limit;
	};
	$configuration    = static function ( $limit ) use ( &$inherited_target ) {
		return null === $inherited_target ? $limit : $inherited_target;
	};
	add_filter( $context_hook, $observer, 10 );
	add_filter( $context_hook, $configuration, -10 );
	try {
		foreach (
			array(
				array( '128M', null, 512 * MB_IN_BYTES, array( '512M' ) ),
				array( '512M', null, 512 * MB_IN_BYTES, array( '512M' ) ),
				array( '768M', null, 768 * MB_IN_BYTES, array( '512M' ) ),
				array( '-1', null, -1, array() ),
				array( '128M', '768M', 768 * MB_IN_BYTES, array( '512M' ) ),
				array( '128M', '-1', -1, array( '512M' ) ),
				array( '128M', '256M', 256 * MB_IN_BYTES, array( '512M' ) ),
				array( '128M', null, 768 * MB_IN_BYTES, array( '768M' ), '768M' ),
				array( '128M', null, -1, array( '-1' ), '-1' ),
			) as $memory_case
		) {
			// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- Set only this disposable fixture's input; the actual production request uses WordPress below.
			filecmd_assert( false !== ini_set( 'memory_limit', $memory_case[0] ), 'The disposable process memory input could not be set.' );
			$operator_limit   = $memory_case[1];
			$inherited_target = $memory_case[4] ?? null;
			$observed         = array();
			$memory_request->invoke( $controller );
			filecmd_assert( wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) === $memory_case[2] && $memory_case[3] === $observed, 'Processing allowance did not preserve the configured operator target or higher/unlimited process limit.' );
			filecmd_assert( 2 === count( $GLOBALS['wp_filter'][ $context_hook ]->callbacks ) && 10 === has_filter( $context_hook, $observer ) && -10 === has_filter( $context_hook, $configuration ), 'Processing memory left its temporary context filter installed or removed the operator filter.' );
		}

		// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- Reset only the disposable input so core reaches the intentionally throwing filter.
		filecmd_assert( false !== ini_set( 'memory_limit', '128M' ), 'The disposable exception-probe input could not be set.' );
		$inherited_target = null;
		$throw_filter     = true;
		$caught           = null;
		try {
			$memory_request->invoke( $controller );
		} catch ( RuntimeException $error ) {
			$caught = $error;
		}
		filecmd_assert( $filter_error === $caught && 2 === count( $GLOBALS['wp_filter'][ $context_hook ]->callbacks ) && 10 === has_filter( $context_hook, $observer ) && -10 === has_filter( $context_hook, $configuration ), 'A throwing operator filter did not preserve its error and remove only the temporary allowance callback.' );
	} finally {
		remove_filter( $context_hook, $observer, 10 );
		remove_filter( $context_hook, $configuration, -10 );
		// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- Restore this disposable process's exact preimage even on a failed assertion.
		filecmd_assert( false !== ini_set( 'memory_limit', $original_limit ) && ini_get( 'memory_limit' ) === $original_limit, 'Processing-memory probe did not restore the original process limit.' );
	}
	filecmd_assert( false === has_filter( $context_hook ), 'Processing-memory probe left a context callback installed.' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An owned four-byte in-memory resource proves native stream lifetime and binary byte limits.
	$stream = fopen( 'php://temp', 'w+b' );
	filecmd_assert( is_resource( $stream ), 'Native bounded-byte stream could not be opened.' );
	try {
		$content = "\0A\xffB";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only the owned in-memory probe resource.
		filecmd_assert( strlen( $content ) === fwrite( $stream, $content ) && rewind( $stream ), 'Native bounded-byte input could not be prepared.' );
		$reader = new ReflectionMethod( $controller, 'read_encrypted_download_stream' );
		filecmd_assert( $content === $reader->invoke( $controller, $stream, 4, 4, false ) && rewind( $stream ), 'Native encrypted stream did not preserve exactly admitted binary bytes.' );
		$overflow = $reader->invoke( $controller, $stream, 3, null, false );
		filecmd_assert(
			is_wp_error( $overflow ) && 'download_buffer_limit' === $overflow->get_error_code() && array(
				'status'        => 413,
				'maximum_bytes' => 3,
			) === $overflow->get_error_data(),
			'Native encrypted stream did not reject its one-byte oversize probe.'
		);
	} finally {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture's in-memory resource.
		fclose( $stream );
	}
	filecmd_assert( $queries_before === (int) $wpdb->num_queries, 'Processing-memory or native byte-limit checks issued database queries.' );
}

/**
 * Measure neutral public projections in the already bootstrapped native process.
 *
 * @param array<string,int> $users Synthetic native principals.
 * @param int               $book_term_id Existing canonical Book identity.
 * @param callable          $run_observed Existing shared query observer.
 * @param callable          $assert_read_only Existing shared read/driver audit.
 * @param bool              $features_enabled Whether to seed immutable published localizations and ready/unready media variants.
 * @return array<string,mixed> Compact measurements and bounded tabular plans.
 */
function filecmd_item_read_projection_scaling( array $users, int $book_term_id, callable $run_observed, callable $assert_read_only, bool $features_enabled = false ): array {
	global $wpdb;

	filecmd_assert( function_exists( 'memory_reset_peak_usage' ), 'Projection scaling requires PHP 8.2 peak reset support.' );
	$previous_user       = get_current_user_id();
	$previous_installing = wp_installing();
	$previous_options    = array(
		'free_library_localization_enabled'   => get_option( 'free_library_localization_enabled', null ),
		'free_library_variant_player_enabled' => get_option( 'free_library_variant_player_enabled', null ),
	);
	$token               = bin2hex( random_bytes( 8 ) );
	$tables              = array();
	foreach (
		array(
			'items',
			'terms',
			'term_relationships',
			'authors',
			'comments',
			'collections',
			'collection_relationships',
			'item_author_relationships',
			'item_versions',
			'version_tocs',
			'version_toc_authors',
			'item_localizations',
			'youtube_caption_bindings',
			'youtube_caption_sagas',
			'lms_projection_revisions',
			'lms_subtitle_revisions',
			'content_languages',
			'author_aliases',
			'item_relations',
			'shared_access',
			'share_notifications',
			'reading_progress',
			'reading_annotations',
		) as $table_key
	) {
		$tables[ $table_key ] = filecmd_table( $table_key );
	}
	$ids_from_records = static function ( array $records ): array {
		$ids = array();
		foreach ( $records as $record ) {
			if ( is_object( $record ) ) {
				$record = (array) $record;
			}
			filecmd_assert( is_array( $record ) && isset( $record['id'] ), 'Scaling projection contains a malformed record.' );
			$ids[] = (int) $record['id'];
		}
		return $ids;
	};
	$measurements     = array();
	$budgets          = array(
		'list'          => array(
			'queries'       => 16,
			'schema_probes' => 3,
		),
		'wide_tree_100' => array(
			'queries'       => 20,
			'schema_probes' => 4,
		),
	);
	if ( $features_enabled ) {
		$budgets = array(
			'list'          => array(
				'queries'       => 25,
				'schema_probes' => 10,
			),
			'wide_tree_100' => array(
				'queries'       => 40,
				'schema_probes' => 18,
			),
		);
	}
	$plans           = array();
	$missing         = array();
	$plan_statements = array();
	try {
		// The shared bootstrap installs WordPress; measure its ordinary option/cache behavior.
		wp_installing( false );
		filecmd_assert( true === wp_cache_flush(), 'Projection scaling could not reset its disposable object cache.' );
		if ( $features_enabled ) {
			update_option( 'free_library_localization_enabled', true );
			update_option( 'free_library_variant_player_enabled', true );
		}
		filecmd_assert(
			false === wp_installing()
			&& free_library_localization_feature_enabled() === $features_enabled
			&& free_library_variant_player_feature_enabled() === $features_enabled
			&& (bool) get_option( 'free_library_localization_enabled', false ) === $features_enabled
			&& (bool) get_option( 'free_library_variant_player_enabled', false ) === $features_enabled,
			'Projection scaling requires ordinary WordPress mode and its exact configured feature state.'
		);
		wp_set_current_user( (int) $users['admin'] );
		$cohorts = array();
		$seeds   = array();
		foreach ( array( 1, 10, 100 ) as $size ) {
			$cohorts[ $size ] = array();
			for ( $index = 1; $index <= $size; ++$index ) {
				$item_id            = filecmd_item( 'read-scaling-' . $token . '-' . $size . '-' . $index, (int) $users['admin'], 'publish', 'public' );
				$cohorts[ $size ][] = $item_id;
				$seeds[ $item_id ]  = array();
			}
		}
		$parent_id           = filecmd_item( 'read-scaling-' . $token . '-parent', (int) $users['admin'], 'publish', 'public' );
		$seeds[ $parent_id ] = array();
		$child_ids           = array();
		for ( $index = 1; $index <= 100; ++$index ) {
			$item_id           = filecmd_item( 'read-scaling-' . $token . '-child-' . $index, (int) $users['admin'], 'publish', 'public' );
			$child_ids[]       = $item_id;
			$seeds[ $item_id ] = array(
				'parent_id'  => $parent_id,
				'menu_order' => $index,
			);
		}
		foreach ( $seeds as $item_id => $fields ) {
			if ( $features_enabled ) {
				$fields['language_code'] = 'pl';
			}
			if ( array() !== $fields ) {
				$updated = $wpdb->update( $tables['items'], $fields, array( 'id' => $item_id ) );
				filecmd_assert( 1 === $updated && '' === (string) $wpdb->last_error, 'Scaling child hierarchy could not be seeded.' );
			}
			$inserted = $wpdb->insert(
				$tables['term_relationships'],
				array(
					'item_id' => $item_id,
					'term_id' => $book_term_id,
				),
				array( '%d', '%d' )
			);
			filecmd_assert( 1 === $inserted && '' === (string) $wpdb->last_error, 'Scaling Book relation could not be seeded.' );
			$author_name = 'Read Scaling Author ' . $token . ' ' . $item_id;
			$inserted    = $wpdb->insert(
				$tables['authors'],
				array(
					'name'          => $author_name,
					'slug'          => sanitize_title( $author_name ),
					'author_type'   => 'custom',
					'entity_type'   => 'person',
					'is_structured' => 0,
					'date_created'  => gmdate( 'Y-m-d H:i:s' ),
					'date_modified' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			$author_id   = (int) $wpdb->insert_id;
			filecmd_assert( 1 === $inserted && $author_id > 0 && '' === (string) $wpdb->last_error, 'Scaling distinct author could not be seeded.' );
			$inserted = $wpdb->insert(
				$tables['item_author_relationships'],
				array(
					'item_id'      => $item_id,
					'author_id'    => $author_id,
					'author_role'  => 'author',
					'display_name' => $author_name,
					'sort_order'   => 0,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			);
			filecmd_assert( 1 === $inserted && '' === (string) $wpdb->last_error, 'Scaling author relation could not be seeded.' );
		}
		unset( $seeds );
		$expected_sources  = array();
		$expected_versions = array();
		$version_snapshot  = array();
		if ( $features_enabled ) {
			$canonical_ids  = array_merge( $cohorts[1], $cohorts[10], $cohorts[100], array( $parent_id ), $child_ids );
			$canonical_rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, language_code, title, description FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $canonical_ids ), '%d' ) ) . ')',
					array_merge( array( $tables['items'] ), $canonical_ids )
				),
				ARRAY_A
			);
			filecmd_assert( is_array( $canonical_rows ) && count( $canonical_ids ) === count( $canonical_rows ) && '' === $wpdb->last_error, 'Localized scaling source snapshot failed.' );
			$hash_service = new Free_Library_Localization_Service();
			foreach ( $canonical_rows as $canonical_row ) {
				$item_id                      = (int) $canonical_row['id'];
				$expected_sources[ $item_id ] = $hash_service->get_source_hash( $canonical_row );
				foreach ( array( 'pl', 'de', 'fr' ) as $language ) {
					$role       = 'pl' === $language ? 'main' : 'translated_document';
					$version_id = filecmd_version(
						$item_id,
						(int) $users['admin'],
						'read-scaling-' . $language . '.pdf',
						'https://read-scaling.invalid/' . $token . '/' . $item_id . '/' . $language . '.pdf',
						null,
						array(
							'file_type'        => 'pdf',
							'source_type'      => 'url',
							'source_metadata'  => '{}',
							'provider_managed' => 0,
							'language_code'    => $language,
							'version_role'     => $role,
							'is_primary'       => 'pl' === $language ? 1 : 0,
							'readiness_status' => 'fr' === $language ? 'processing' : 'ready',
						)
					);
					if ( 'fr' !== $language ) {
						$expected_versions[ $item_id ][] = array(
							'id'            => $version_id,
							'language_code' => $language,
							'version_role'  => $role,
						);
					}
				}
				foreach ( ( $item_id === $cohorts[1][0] ? array( 'en' ) : array( 'en', 'en-GB' ) ) as $locale ) {
					$inserted = $wpdb->insert(
						$tables['item_localizations'],
						array(
							'item_id'               => $item_id,
							'language_code'         => $locale,
							'title'                 => 'Working text ' . $locale,
							'description'           => 'Working description',
							'workflow_status'       => 'draft',
							'source_hash'           => str_repeat( 'a', 64 ),
							'is_stale'              => 1,
							'content_revision'      => 9,
							'published_title'       => 'Published text ' . $locale,
							'published_description' => 'Published description',
							'published_source_hash' => str_repeat( 'b', 64 ),
							'published_revision'    => 7,
							'published_at'          => '2026-09-12 12:00:00',
							'date_created'          => '2026-09-12 12:00:00',
							'date_modified'         => '2026-09-12 12:00:00',
						)
					);
					filecmd_assert( 1 === $inserted && '' === $wpdb->last_error, 'Localized scaling published snapshot seed failed.' );
				}
			}
			$snapshot_versions = static function () use ( $wpdb, $tables, $canonical_ids ) {
				return $wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM %i WHERE item_id IN (' . implode( ',', array_fill( 0, count( $canonical_ids ), '%d' ) ) . ') ORDER BY id ASC',
						array_merge( array( $tables['item_versions'] ), $canonical_ids )
					),
					ARRAY_A
				);
			};
			$version_snapshot  = $snapshot_versions();
			filecmd_assert( is_array( $version_snapshot ) && 3 * count( $canonical_ids ) === count( $version_snapshot ) && '' === $wpdb->last_error, 'Scaling media snapshot failed.' );
			$hash_probe = $run_observed(
				static function () use ( $hash_service, $cohorts ) {
					return $hash_service->decorate_item(
						array(
							'id'            => $cohorts[1][0],
							'language_code' => 'pl',
						),
						'en-GB'
					);
				}
			);
			$assert_read_only( $hash_probe[1], 'localized-internal-hash' );
			filecmd_assert(
				is_array( $hash_probe[0] )
				&& ( $hash_probe[0]['source_hash'] ?? null ) === $expected_sources[ $cohorts[1][0] ]
				&& 'Published text en' === ( $hash_probe[0]['title'] ?? null )
				&& true === ( $hash_probe[0]['fallback_used'] ?? null ),
				'Localized internal projection lost its canonical hash or immutable base snapshot.'
			);
			unset( $canonical_rows, $canonical_row, $canonical_ids, $hash_probe, $hash_service );
		}

		wp_set_current_user( 0 );
		$service = new Free_Library_Item_Read_Service();
		$cases   = array();
		foreach ( $cohorts as $size => $cohort_ids ) {
			$cases[ 'list_' . $size ] = $cohort_ids;
		}
		if ( $features_enabled ) {
			$cases['available_de_100'] = $cohorts[100];
			$cases['available_fr_100'] = array();
		}
		$cases['wide_tree_100']      = array( $parent_id );
		$cases['single_parent_list'] = array( $parent_id );
		foreach ( $cases as $case => $expected_ids ) {
			$first_ids    = null;
			$include_ids  = 'available_fr_100' === $case ? $cohorts[100] : $expected_ids;
			$available_in = 'available_de_100' === $case ? 'de' : ( 'available_fr_100' === $case ? 'fr' : '' );
			foreach ( array( 'first', 'repeat' ) as $sample ) {
				$elapsed_ms = 0.0;
				$peak_bytes = 0;
				$observed   = $run_observed(
					static function () use ( $service, $case, $include_ids, $available_in, $parent_id, $features_enabled, &$elapsed_ms, &$peak_bytes ) {
						memory_reset_peak_usage();
						$heap_before = memory_get_usage( false );
						$started     = hrtime( true );
						$result      = 'wide_tree_100' === $case
							? $service->get_item( $parent_id, '', $features_enabled ? 'en-GB' : '' )
							: $service->get_items(
								array(
									'include'      => $include_ids,
									'per_page'     => 100,
									'lang'         => $features_enabled ? 'en-GB' : '',
									'available_in' => $available_in,
								)
							);
						$elapsed_ms  = ( hrtime( true ) - $started ) / 1000000;
						$peak_bytes  = max( 0, memory_get_peak_usage( false ) - $heap_before );
						return $result;
					}
				);
				$result     = $observed[0];
				$queries    = $observed[1];
				unset( $observed );
				$query_count = $assert_read_only( $queries, $case . '-' . $sample );
				filecmd_assert( is_array( $result ), 'Scaling read failed current anonymous policy or its array contract.' );
				if ( 'wide_tree_100' === $case ) {
					filecmd_assert( (int) ( $result['id'] ?? 0 ) === $parent_id && is_array( $result['structure'] ?? null ) && is_array( $result['auxiliary'] ?? null ), 'Wide projection lost its parent or child wrappers.' );
					$selected_ids = array_merge( $ids_from_records( $result['structure'] ), $ids_from_records( $result['auxiliary'] ) );
					filecmd_assert( $child_ids === $selected_ids, 'Wide projection lost child identities or menu order.' );
				} else {
					filecmd_assert( is_array( $result['data'] ?? null ) && isset( $result['total'] ), 'Scaling list lost its data/total wrapper.' );
					$selected_ids = $ids_from_records( $result['data'] );
					$sorted_ids   = $selected_ids;
					$expected_set = $expected_ids;
					sort( $sorted_ids, SORT_NUMERIC );
					sort( $expected_set, SORT_NUMERIC );
					filecmd_assert( $expected_set === $sorted_ids && count( $expected_ids ) === (int) $result['total'], 'Scaling list lost selected identities or total.' );
				}
				if ( 'single_parent_list' === $case ) {
					$single_parent = $result['data'][0];
					$flat_children = array_merge( $single_parent['structure'], $single_parent['auxiliary'] );
					filecmd_assert( $child_ids === $ids_from_records( $flat_children ), 'One-result parent list lost its direct child metadata order.' );
					foreach ( $flat_children as $flat_child ) {
						$flat_child = (array) $flat_child;
						filecmd_assert(
							array() === ( $flat_child['structure'] ?? null )
							&& array() === ( $flat_child['resources'] ?? null )
							&& ! array_key_exists( 'source_value', $flat_child )
							&& ! array_key_exists( 'versions', $flat_child ),
							'One-result parent list changed its metadata projection into detail delivery.'
						);
					}
					unset( $single_parent, $flat_children, $flat_child );
				}
				if ( 'first' === $sample ) {
					$first_ids = $selected_ids;
				} else {
					filecmd_assert( $first_ids === $selected_ids, 'Scaling repeat changed identity order.' );
				}
				if ( $features_enabled ) {
					$projected_records = 'wide_tree_100' === $case
						? array_merge( array( $result ), $result['structure'], $result['auxiliary'] )
						: $result['data'];
					foreach ( $projected_records as $projected_record ) {
						$projected_record = (array) $projected_record;
						$projected_id     = (int) ( $projected_record['id'] ?? 0 );
						$expected_locale  = $projected_id === $cohorts[1][0] ? 'en' : 'en-GB';
						$expected_title   = 'Published text ' . $expected_locale;
						$nested_child     = 'wide_tree_100' === $case && $projected_id !== $parent_id;
						filecmd_assert( is_array( $projected_record['versions'] ?? null ), 'Scaling media projection lost its version list.' );
						$projected_versions = array();
						foreach ( $projected_record['versions'] as $projected_version ) {
							$projected_version    = (array) $projected_version;
							$projected_versions[] = array(
								'id'            => (int) ( $projected_version['id'] ?? 0 ),
								'language_code' => $projected_version['language_code'] ?? null,
								'version_role'  => $projected_version['version_role'] ?? null,
							);
						}
						filecmd_assert(
							( $expected_versions[ $projected_id ] ?? null ) === $projected_versions
							&& array( 'pl', 'de' ) === ( $projected_record['resource_languages'] ?? null ),
							'Scaling media projection changed ready variant identities, roles, languages or unready exclusion.'
						);
						filecmd_assert(
							isset( $expected_sources[ $projected_id ] )
							&& ( $projected_record['title'] ?? null ) === $expected_title
							&& 'pl' === ( $projected_record['source_language'] ?? null )
							&& 'en-GB' === ( $projected_record['requested_language'] ?? null )
							&& ( $projected_record['resolved_language'] ?? null ) === $expected_locale
							&& ( 'en' === $expected_locale ) === ( $projected_record['fallback_used'] ?? null )
							&& ! array_key_exists( 'source_hash', $projected_record )
							&& ( $nested_child
								? ( array() === ( $projected_record['localizations'] ?? null ) && 'published' === ( $projected_record['edit_status'] ?? null ) )
								: ( ! array_key_exists( 'localizations', $projected_record ) && ! array_key_exists( 'edit_status', $projected_record ) ) )
							&& ! array_key_exists( 'content_revision', $projected_record ),
							'Localized public projection changed its snapshot, fallback or private-field boundary.'
						);
					}
						unset( $projected_records, $projected_record, $projected_id, $projected_versions, $projected_version, $expected_locale, $expected_title, $nested_child );
				}
				$encoded = wp_json_encode( $result );
				filecmd_assert( is_string( $encoded ), 'Scaling projection could not be encoded as JSON.' );
				filecmd_assert( false === strpos( $encoded, '_fl_has_published_children' ), 'Internal child-presence state escaped into a public projection.' );
				filecmd_assert( ! $features_enabled || false === strpos( $encoded, 'Working ' ), 'Localized public projection exposed stale working text.' );
				$metrics  = array(
					'query_count'                    => $query_count,
					'statement_kind_counts'          => array(),
					'schema_probe_count'             => 0,
					'canonical_table_query_mentions' => array_fill_keys( array_keys( $tables ), 0 ),
					'service_elapsed_ms'             => $elapsed_ms,
					'payload_bytes'                  => strlen( $encoded ),
					'peak_increment_bytes'           => $peak_bytes,
				);
				$families = array(
					'items'   => array(),
					'terms'   => array(),
					'authors' => array(),
				);
				foreach ( $queries as $query ) {
					filecmd_assert( is_string( $query ), 'Scaling observer captured a non-string query.' );
					$kind                                      = 1 === preg_match( '/\A\s*([A-Z]+)/i', $query, $matches ) ? strtoupper( $matches[1] ) : 'OTHER';
					$metrics['statement_kind_counts'][ $kind ] = ( $metrics['statement_kind_counts'][ $kind ] ?? 0 ) + 1;
					if ( 1 === preg_match( '/\A\s*SHOW\s+(?:TABLES|COLUMNS|INDEX|INDEXES|KEYS)\b|\binformation_schema\s*\./i', $query ) ) {
						++$metrics['schema_probe_count'];
					}
					foreach ( $tables as $table_key => $table_name ) {
						if ( 1 === preg_match( '/(?<![a-z0-9_])' . preg_quote( $table_name, '/' ) . '(?![a-z0-9_])/i', $query ) ) {
							++$metrics['canonical_table_query_mentions'][ $table_key ];
						}
					}
					if ( 'wide_tree_100' === $case && 'first' === $sample && str_contains( $query, '_fl_has_published_children' ) ) {
						$plan_statements['child_presence'][] = $query;
					}
					$normalized = strtolower( (string) preg_replace( '/[\s`]+/', '', $query ) );
					if ( 'available_de_100' === $case && 'first' === $sample
						&& str_starts_with( $normalized, 'selectdistincti.*from' . strtolower( $tables['items'] ) . 'iwhere' )
						&& str_contains( $normalized, 'exists(select1from' . strtolower( $tables['item_versions'] ) . "ivwhereiv.item_id=i.idandiv.language_code='de'andiv.readiness_status='ready'" )
						&& str_contains( $normalized, "iv.source_valueisnotnullandlower(trim(iv.source_value))notin('','0','null','undefined')" )
						&& str_contains( $normalized, '$.pdf_replacement.replaced_by' )
						&& str_contains( $normalized, '$.epub_replacement.replaced_by' ) ) {
						$plan_statements['availability'][] = $query;
					}
					if ( 'list_100' !== $case || 'first' !== $sample ) {
						continue;
					}
					// These three shapes come from catalogue_items/enrich_items prepared row reads.
					if ( str_starts_with( $normalized, 'selectdistincti.*from' . strtolower( $tables['items'] ) . 'iwhere' ) ) {
						$families['items'][] = $query;
					}
					if ( str_starts_with( $normalized, 'selectr.item_id,t.name,t.slug,t.taxonomy,' ) && str_contains( $normalized, 'from' . strtolower( $tables['terms'] ) . 'tjoin' . strtolower( $tables['term_relationships'] ) . 'ron' ) && str_contains( $normalized, 'wherer.item_idin(' ) ) {
						$families['terms'][] = $query;
					}
					if ( str_starts_with( $normalized, 'selectr.item_id,r.author_role,r.display_name,a.*from' . strtolower( $tables['item_author_relationships'] ) . 'rjoin' . strtolower( $tables['authors'] ) . 'aon' ) && str_contains( $normalized, 'wherer.item_idin(' ) ) {
						$families['authors'][] = $query;
					}
				}
				$budget = $budgets[ 'wide_tree_100' === $case ? 'wide_tree_100' : 'list' ];
				filecmd_assert(
					$metrics['query_count'] <= $budget['queries']
					&& $metrics['schema_probe_count'] <= $budget['schema_probes'],
					sprintf(
						'Normal-mode projection exceeds its configured query budget: %s-%s (%d queries/%d schema probes; limits %d/%d).',
						$case,
						$sample,
						$metrics['query_count'],
						$metrics['schema_probe_count'],
						$budget['queries'],
						$budget['schema_probes']
					)
				);
				filecmd_assert(
					( $features_enabled || ( 0 === $metrics['canonical_table_query_mentions']['item_localizations'] && 0 === $metrics['canonical_table_query_mentions']['lms_projection_revisions'] ) )
					&& $metrics['canonical_table_query_mentions']['content_languages'] <= 2,
					'Unexpected feature or current language-registry reads in one projection: ' . $case . '-' . $sample
				);
				$measurements[ $case ][ $sample ] = $metrics;
				unset( $result, $queries, $query, $encoded, $metrics );
				if ( 'list_100' === $case && 'first' === $sample ) {
					$plan_statements = $families;
				}
				unset( $families, $statements, $normalized, $selected_ids, $sorted_ids, $expected_set );
			}
		}
		// Explain the largest list, eligible German availability and wide-tree child presence after timed samples.
		foreach ( $plan_statements as $family => $statements ) {
			if ( 1 !== count( $statements ) ) {
				$missing[ $family ] = array() === $statements ? 'missing' : 'ambiguous';
				continue;
			}
			$plan_observed = $run_observed(
				static function () use ( $wpdb, $statements ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only EXPLAIN prefixes an already observed prepared SELECT matching a controlled service shape; SQL cannot be bound as a value.
					return $wpdb->get_results( 'EXPLAIN ' . $statements[0], ARRAY_A );
				}
			);
			$assert_read_only( $plan_observed[1], 'explain-' . $family );
			filecmd_assert( is_array( $plan_observed[0] ) && array() !== $plan_observed[0], 'Scaling native tabular EXPLAIN is unavailable.' );
			$fields = array_fill_keys( array( 'select_type', 'table', 'type', 'possible_keys', 'key', 'rows', 'filtered', 'Extra' ), true );
			foreach ( $plan_observed[0] as $plan_row ) {
				filecmd_assert( is_array( $plan_row ) && isset( $plan_row['select_type'] ) && array_key_exists( 'table', $plan_row ) && array_key_exists( 'type', $plan_row ), 'Scaling native EXPLAIN has an unsupported plan shape.' );
				$plans[ $family ][] = array_intersect_key( $plan_row, $fields );
			}
			unset( $plan_observed, $plan_row );
		}
		filecmd_assert( is_array( $plans['child_presence'] ?? null ) && ! isset( $missing['child_presence'] ), 'The child-presence query plan is missing or ambiguous.' );
		filecmd_assert( ! $features_enabled || ( is_array( $plans['availability'] ?? null ) && ! isset( $missing['availability'] ) ), 'The ready-variant availability query plan is missing or ambiguous.' );
		unset( $plan_statements, $statements );

		// Reuse four owned rows for a positive mixed tree outside timed samples.
		wp_set_current_user( (int) $users['admin'] );
		$mixed_moves = array(
			$cohorts[10][1] => $cohorts[10][0],
			$cohorts[10][2] => $cohorts[10][0],
			$cohorts[10][3] => $cohorts[10][1],
		);
		$moved_ids   = array();
		try {
			foreach ( $mixed_moves as $moved_id => $moved_parent ) {
				$updated = $wpdb->update( $tables['items'], array( 'parent_id' => $moved_parent ), array( 'id' => $moved_id ) );
				filecmd_assert( 1 === $updated && '' === $wpdb->last_error, 'Mixed-tree hierarchy setup failed.' );
				$moved_ids[] = $moved_id;
			}
			wp_set_current_user( 0 );
			$mixed_observed    = $run_observed(
				static function () use ( $service, $cohorts, $features_enabled ) {
					return $service->get_item( $cohorts[10][0], '', $features_enabled ? 'en-GB' : '' );
				}
			);
			$mixed_query_count = $assert_read_only( $mixed_observed[1], 'mixed-tree-positive-control' );
			$mixed_result      = $mixed_observed[0];
			filecmd_assert( is_array( $mixed_result ) && $mixed_query_count <= ( $features_enabled ? 55 : 25 ), 'Mixed-tree detail failed or exceeds its bounded query allowance.' );
			$mixed_children = array_merge( $mixed_result['structure'], $mixed_result['auxiliary'] );
			filecmd_assert( array( $cohorts[10][1], $cohorts[10][2] ) === $ids_from_records( $mixed_children ), 'Mixed-tree detail lost a positive parent, leaf or sibling order.' );
			$mixed_parent        = (array) $mixed_children[0];
			$mixed_leaf          = (array) $mixed_children[1];
			$mixed_grandchildren = array_merge( $mixed_parent['structure'], $mixed_parent['resources'] );
			filecmd_assert( array( $cohorts[10][3] ) === $ids_from_records( $mixed_grandchildren ) && array() === $mixed_leaf['structure'] && array() === $mixed_leaf['resources'], 'Child-presence optimization lost a real grandchild or invented leaf descendants.' );
			$mixed_encoded = wp_json_encode( $mixed_result );
			filecmd_assert( is_string( $mixed_encoded ) && false === strpos( $mixed_encoded, '_fl_has_published_children' ) && false === strpos( $mixed_encoded, 'Working ' ), 'Mixed-tree detail leaked internal presence or working text.' );
			if ( $features_enabled ) {
				$mixed_grandchild = (array) $mixed_grandchildren[0];
				filecmd_assert( 'Published text en-GB' === $mixed_grandchild['title'] && ! array_key_exists( 'source_hash', $mixed_grandchild ), 'Mixed-tree publication lost its nested public snapshot boundary.' );
			}
		} finally {
			wp_set_current_user( (int) $users['admin'] );
			foreach ( $moved_ids as $moved_id ) {
				$restored = $wpdb->update( $tables['items'], array( 'parent_id' => 0 ), array( 'id' => $moved_id ) );
				filecmd_assert( 1 === $restored && '' === $wpdb->last_error, 'Mixed-tree owned rows could not restore their pagination parents.' );
			}
		}
		unset( $mixed_moves, $moved_ids, $mixed_observed, $mixed_result, $mixed_children, $mixed_parent, $mixed_leaf, $mixed_grandchildren, $mixed_grandchild, $mixed_encoded );
		// Reuse one synthetic cohort after measurement for fixed-set pagination with tied keys.
		wp_set_current_user( (int) $users['admin'] );
		foreach ( $cohorts[10] as $item_id ) {
			$updated = $wpdb->update(
				$tables['items'],
				array(
					'title'        => 'Equal pagination title',
					'item_author'  => 'Equal pagination author',
					'date_created' => '2020-01-01 00:00:00',
				),
				array( 'id' => $item_id )
			);
			filecmd_assert( 1 === $updated && '' === (string) $wpdb->last_error, 'Pagination equal-key setup failed.' );
		}
		wp_set_current_user( 0 );
		$pagination_queries = array();
		foreach ( array( 'date_created', 'title', 'author' ) as $orderby ) {
			foreach ( array( 'ASC', 'DESC' ) as $direction ) {
				$expected_ids = $cohorts[10];
				sort( $expected_ids, SORT_NUMERIC );
				if ( 'DESC' === $direction ) {
					$expected_ids = array_reverse( $expected_ids );
				}
				$actual_ids = array();
				for ( $page = 1; $page <= 3; ++$page ) {
					$page_observed = $run_observed(
						static function () use ( $service, $cohorts, $orderby, $direction, $page ) {
							return $service->get_items(
								array(
									'include'  => $cohorts[10],
									'per_page' => 4,
									'page'     => $page,
									'orderby'  => $orderby,
									'order'    => $direction,
								)
							);
						}
					);
					$page_queries  = $assert_read_only( $page_observed[1], 'pagination-' . $orderby . '-' . $direction . '-' . $page );
					$page_result   = $page_observed[0];
					filecmd_assert(
						is_array( $page_result ) && is_array( $page_result['data'] ?? null )
						&& 10 === (int) ( $page_result['total'] ?? 0 )
						&& $page_queries <= $budgets['list']['queries'],
						'Equal-key pagination lost its result, matching total or query budget.'
					);
					$page_ids = $ids_from_records( $page_result['data'] );
					filecmd_assert( array_slice( $expected_ids, ( $page - 1 ) * 4, 4 ) === $page_ids, 'Equal-key pagination lost deterministic item-ID ordering.' );
					$actual_ids                                   = array_merge( $actual_ids, $page_ids );
					$pagination_queries[ $orderby ][ $direction ] = ( $pagination_queries[ $orderby ][ $direction ] ?? 0 ) + $page_queries;
					unset( $page_result, $page_observed, $page_ids );
				}
				filecmd_assert( $expected_ids === $actual_ids, 'Equal-key pages overlap or omit matching identities.' );
			}
		}
		if ( $features_enabled ) {
			$version_postimage = $snapshot_versions();
			filecmd_assert( '' === $wpdb->last_error && $version_snapshot === $version_postimage, 'Scaling reads changed seeded ready or processing media rows.' );
		}
	} finally {
		if ( $features_enabled ) {
			foreach ( $previous_options as $option => $value ) {
				if ( null === $value ) {
					delete_option( $option );
				} else {
					update_option( $option, $value );
				}
			}
		}
		wp_set_current_user( $previous_user );
		wp_installing( $previous_installing );
	}
	filecmd_assert( get_current_user_id() === $previous_user, 'Projection scaling did not restore its actor.' );
	filecmd_assert( wp_installing() === $previous_installing, 'Projection scaling did not restore the WordPress installation mode.' );
	return array(
		'actor_id'                            => 0,
		'features_enabled'                    => $features_enabled,
		'published_snapshot_fixture'          => $features_enabled ? 'Direct synthetic rows with distinct stale working drafts and immutable published text; not a publish-transition acceptance.' : null,
		'media_variant_fixture'               => $features_enabled ? 'Three synthetic URL PDFs per owned item: ready Polish main, ready German translated document and processing French translated document; no provider I/O.' : null,
		'media_variant_rows_unchanged'        => $features_enabled ? true : null,
		'cache_context'                       => 'Ordinary WordPress mode after a disposable object-cache reset and untimed setup; same bootstrapped process, warm shared metadata and fresh selected item identities. First/repeat are not independent cold PHP requests or cold database buffers.',
		'wordpress_installing_during_samples' => false,
		'instrumentation'                     => 'Service time and heap peak include query-observer/recording overhead. JSON encoding, audits and at most five tabular EXPLAIN calls are outside measurements. Three list SELECTs, one feature-on German availability SELECT and one wide-tree child-presence SELECT are explained only after every timed sample; their retained strings are part of the instrumentation.',
		'table_mentions'                      => 'Literal SQL mentions of each canonical mapped table; overlapping counts, not a partition. Escaped LIKE patterns are not normalized.',
		'samples'                             => $measurements,
		'budgets'                             => $budgets,
		'mixed_descendant_positive_control'   => array(
			'passed'      => true,
			'query_count' => $mixed_query_count,
		),
		'pagination'                          => array(
			'equal_key_pages' => true,
			'query_counts'    => $pagination_queries,
		),
		'explain'                             => $plans,
		'explain_missing'                     => $missing,
	);
}

/**
 * Measure ordinary anonymous catalogue/search reads over a fixed synthetic corpus.
 *
 * @param array<string,int> $users Synthetic native principals.
 * @param int               $book_term_id Existing canonical Book identity.
 * @param callable          $run_observed Existing shared query observer.
 * @param callable          $assert_read_only Existing shared read/driver audit.
 * @return array<string,mixed> Bounded cohort measurements, controls and tabular plans.
 */
function filecmd_item_read_catalogue_plans( array $users, int $book_term_id, callable $run_observed, callable $assert_read_only ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database ),
		'Ordinary catalogue profile requires its idle disposable database.'
	);
	filecmd_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0 && function_exists( 'memory_reset_peak_usage' ), 'Ordinary catalogue profile requires its fixture owner and PHP peak reset support.' );
	$previous_user       = get_current_user_id();
	$previous_installing = wp_installing();
	try {
		wp_installing( false );
		filecmd_assert( true === wp_cache_flush(), 'Ordinary catalogue profile could not reset its disposable object cache.' );
		filecmd_assert( false === wp_installing() && false === free_library_localization_feature_enabled() && false === free_library_variant_player_feature_enabled(), 'Ordinary catalogue profile requires normal WordPress mode with both features off.' );
		foreach ( array( 'iarf_user_is_approved', 'buddypress', 'bp_is_active', 'groups_get_user_groups', 'groups_is_user_admin', 'groups_is_user_mod', 'groups_is_user_member' ) as $provider ) {
			filecmd_assert( ! function_exists( $provider ), 'Ordinary catalogue profile requires absent optional membership/group providers.' );
		}
		wp_set_current_user( 0 );
		$service     = new Free_Library_Item_Read_Service();
		$base_params = array(
			'per_page'    => 20,
			'page'        => 1,
			'orderby'     => 'date_created',
			'order'       => 'DESC',
			'count_total' => true,
		);
		$baseline    = $run_observed( static fn() => $service->get_items( $base_params ) );
		$assert_read_only( $baseline[1], 'catalogue-existing-background' );
		filecmd_assert( is_array( $baseline[0] ) && is_array( $baseline[0]['data'] ?? null ) && is_int( $baseline[0]['total'] ?? null ) && $baseline[0]['total'] >= 0, 'Ordinary catalogue background lost its valid data/total wrapper.' );
		$background_total = $baseline[0]['total'];
		unset( $baseline );
		$tables = array();
		foreach ( array( 'items', 'authors', 'terms', 'item_author_relationships', 'term_relationships' ) as $key ) {
			$tables[ $key ] = filecmd_table( $key );
		}
		$book_preimage = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE term_id = %d ORDER BY term_id ASC', $tables['terms'], $book_term_id ), ARRAY_A );
		filecmd_assert( is_array( $book_preimage ) && 1 === count( $book_preimage ) && '' === (string) $database->last_error, 'Ordinary catalogue requires its exact canonical Book row.' );
		$token          = bin2hex( random_bytes( 8 ) );
		$title_needle   = 'm06' . $token . 'atlas';
		$author_needle  = 'm06' . $token . 'saffron';
		$absent_needle  = 'm06' . $token . 'absent';
		$author_ids     = array();
		$category_ids   = array();
		$category_slugs = array();
		for ( $index = 0; $index < 10; ++$index ) {
			$name      = 'M06 ' . $token . ' Author ' . $index . ( 0 === $index ? ' ' . $author_needle : '' );
			$inserted  = $database->insert(
				$tables['authors'],
				array(
					'name'          => $name,
					'slug'          => sanitize_title( $name ),
					'author_type'   => 'custom',
					'entity_type'   => 'person',
					'is_structured' => 0,
					'date_created'  => '2040-01-01 00:00:00',
					'date_modified' => '2040-01-01 00:00:00',
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			$author_id = (int) $database->insert_id;
			filecmd_assert( 1 === $inserted && $author_id > 0 && '' === (string) $database->last_error, 'Ordinary catalogue canonical author seed failed.' );
			$author_ids[] = $author_id;
		}
		for ( $index = 0; $index < 4; ++$index ) {
			$slug     = 'm06-' . $token . '-category-' . $index;
			$inserted = $database->insert(
				$tables['terms'],
				array(
					'taxonomy' => 'content_category',
					'name'     => 'M06 ' . $token . ' Category ' . $index,
					'slug'     => $slug,
				),
				array( '%s', '%s', '%s' )
			);
			$term_id  = (int) $database->insert_id;
			filecmd_assert( 1 === $inserted && $term_id > 0 && '' === (string) $database->last_error, 'Ordinary catalogue category seed failed.' );
			$category_ids[]   = $term_id;
			$category_slugs[] = $slug;
		}
		$capture_images  = static function ( array $item_ids ) use ( $database, $tables, $author_ids, $category_ids, $book_term_id ): array {
			$images = array();
			foreach (
				array(
					'items'        => array( $tables['items'], 'id', $item_ids, 'id' ),
					'authors'      => array( $tables['authors'], 'id', $author_ids, 'id' ),
					'terms'        => array( $tables['terms'], 'term_id', array_merge( array( $book_term_id ), $category_ids ), 'term_id' ),
					'author_links' => array( $tables['item_author_relationships'], 'item_id', $item_ids, 'id' ),
					'term_links'   => array( $tables['term_relationships'], 'item_id', $item_ids, 'item_id' ),
				) as $key => $selector
			) {
				$rows = $database->get_results(
					$database->prepare(
						'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $selector[2] ), '%d' ) ) . ') ORDER BY %i ASC' . ( 'term_links' === $key ? ', term_id ASC' : '' ),
						array_merge( array( $selector[0], $selector[1] ), $selector[2], array( $selector[3] ) )
					),
					ARRAY_A
				);
				filecmd_assert( is_array( $rows ) && '' === (string) $database->last_error, 'Ordinary catalogue bounded row image failed.' );
				$images[ $key ] = $rows;
			}
			return $images;
		};
		$model           = array();
		$stages          = array();
		$plan_statements = array();
		$plans           = array();
		$budgets         = array(
			'queries'       => 16,
			'schema_probes' => 3,
		);
		$plan_prefixes   = array(
			'main'           => 'selectdistincti.*from',
			'count'          => 'selectcount(distincti.id)from',
			'lms_candidates' => 'selectdistincti.id,i.lms_mode,i.extra_datafrom',
		);
		foreach ( array( 100, 1000 ) as $size ) {
			filecmd_assert( $GLOBALS['wpdb'] === $database && false === Free_Library_Transaction_State::is_active( $database ), 'Catalogue cohort setup requires its idle original driver.' );
			try {
				$began = $database->query( 'START TRANSACTION' );
				filecmd_assert( false !== $began && '' === $database->last_error && true === Free_Library_Transaction_State::is_active( $database ), 'Catalogue cohort setup could not begin its transaction.' );
				for ( $index = count( $model ); $index < $size; ++$index ) {
					$policy_index = $index % 20;
					$policy       = $policy_index < 16 ? 'visible' : ( $policy_index < 18 ? 'private' : ( 18 === $policy_index ? 'draft' : 'unlisted' ) );
					$status       = 'draft' === $policy ? 'draft' : 'publish';
					$visibility   = 'private' === $policy ? 'private' : 'public';
					$author_index = intdiv( $index, 20 ) % 10;
					$category     = intdiv( $index, 20 ) % 4;
					$has_title    = 0 === intdiv( $index, 20 ) % 5;
					$title        = ( $has_title ? $title_needle : 'm06' . $token . 'volume' ) . ' ' . str_pad( (string) $index, 4, '0', STR_PAD_LEFT );
					$item_id      = filecmd_item( 'read-catalogue-' . $token . '-' . $index, (int) $users['admin'], $status, $visibility );
					filecmd_assert( '' === (string) $database->last_error, 'Ordinary catalogue base item seed left a native error.' );
					$fields  = array(
						'title'         => $title,
						'description'   => 'Synthetic catalogue description',
						'item_author'   => 'Synthetic catalogue display credit',
						'date_created'  => '2040-01-01 00:00:00',
						'date_modified' => '2040-01-01 00:00:00',
						'date_start'    => '2040-01-01 00:00:00',
						'parent_id'     => 0,
						'is_unlisted'   => 'unlisted' === $policy ? 1 : 0,
					);
					$updated = $database->update(
						$tables['items'],
						$fields,
						array( 'id' => $item_id ),
						array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d' ),
						array( '%d' )
					);
					filecmd_assert( 1 === $updated && '' === (string) $database->last_error, 'Ordinary catalogue controlled item seed failed.' );
					foreach ( array( $book_term_id, $category_ids[ $category ] ) as $term_id ) {
						$inserted = $database->insert(
							$tables['term_relationships'],
							array(
								'item_id' => $item_id,
								'term_id' => $term_id,
							),
							array( '%d', '%d' )
						);
						filecmd_assert( 1 === $inserted && '' === (string) $database->last_error, 'Ordinary catalogue term relation seed failed.' );
					}
					$inserted = $database->insert(
						$tables['item_author_relationships'],
						array(
							'item_id'      => $item_id,
							'author_id'    => $author_ids[ $author_index ],
							'display_name' => '',
							'author_role'  => 'author',
							'sort_order'   => 0,
						),
						array( '%d', '%d', '%s', '%s', '%d' )
					);
					filecmd_assert( 1 === $inserted && '' === (string) $database->last_error, 'Ordinary catalogue canonical credit seed failed.' );
					$model[ $item_id ] = array(
						'fields'              => $fields,
						'status'              => $status,
						'visibility'          => $visibility,
						'canonical_author_id' => $author_ids[ $author_index ],
						'category_term_id'    => $category_ids[ $category ],
						'policy'              => $policy,
						'author_index'        => $author_index,
						'category_index'      => $category,
						'has_title'           => $has_title,
					);
				}
				$committed = $database->query( 'COMMIT' );
				filecmd_assert( false !== $committed && '' === $database->last_error && $GLOBALS['wpdb'] === $database && false === Free_Library_Transaction_State::is_active( $database ), 'Catalogue cohort setup did not commit before measurement.' );
			} finally {
				if ( true === Free_Library_Transaction_State::is_active( $database ) ) {
					$rolled_back = $database->query( 'ROLLBACK' );
					filecmd_assert( false !== $rolled_back && '' === $database->last_error && false === Free_Library_Transaction_State::is_active( $database ), 'Catalogue cohort setup did not restore its idle transaction state.' );
				}
			}
			$matches         = array_fill_keys( array( 'ordinary', 'title', 'author', 'category' ), array() );
			$counts          = array_fill_keys( array( 'visible', 'private', 'draft', 'unlisted' ), 0 );
			$policy_controls = array_fill_keys( array_keys( $matches ), $counts );
			foreach ( $model as $item_id => $seed ) {
				++$counts[ $seed['policy'] ];
				foreach (
					array(
						'ordinary' => true,
						'title'    => $seed['has_title'],
						'author'   => 0 === $seed['author_index'],
						'category' => 0 === $seed['category_index'],
					) as $family => $matches_seed
				) {
					if ( $matches_seed ) {
						++$policy_controls[ $family ][ $seed['policy'] ];
					}
				}
				if ( 'visible' !== $seed['policy'] ) {
					continue;
				}
				$matches['ordinary'][] = $item_id;
				if ( $seed['has_title'] ) {
					$matches['title'][] = $item_id;
				}
				if ( 0 === $seed['author_index'] ) {
					$matches['author'][] = $item_id;
				}
				if ( 0 === $seed['category_index'] ) {
					$matches['category'][] = $item_id;
				}
			}
			foreach ( $matches as &$matching_ids ) {
				rsort( $matching_ids, SORT_NUMERIC );
			}
			unset( $matching_ids );
			$expected_counts = array(
				'visible'  => intdiv( $size * 8, 10 ),
				'private'  => intdiv( $size, 10 ),
				'draft'    => intdiv( $size, 20 ),
				'unlisted' => intdiv( $size, 20 ),
			);
			filecmd_assert( $expected_counts === $counts, 'Ordinary catalogue policy distribution does not match its fixed seed model.' );
			foreach ( $policy_controls as $family => $policy_counts ) {
				foreach ( $policy_counts as $policy_count ) {
					filecmd_assert( 0 < $policy_count, 'Ordinary catalogue filter lacks a matching policy-class control: ' . $family );
				}
			}
			$before_images = $capture_images( array_keys( $model ) );
			filecmd_assert( count( $before_images['items'] ) === $size && 10 === count( $before_images['authors'] ) && 5 === count( $before_images['terms'] ) && count( $before_images['author_links'] ) === $size && count( $before_images['term_links'] ) === 2 * $size, 'Ordinary catalogue row images lost seeded identities or links.' );
			filecmd_assert( ( array_column( $before_images['terms'], null, 'term_id' )[ $book_term_id ] ?? null ) === $book_preimage[0], 'Ordinary catalogue setup changed the canonical Book row.' );
			$ordinary_total   = $background_total + count( $matches['ordinary'] );
			$title_filters    = array(
				'search'      => $title_needle,
				'search_mode' => 'terms',
				'search_in'   => 'title',
			);
			$author_filters   = array(
				'search'      => $author_needle,
				'search_mode' => 'terms',
				'search_in'   => 'author',
			);
			$category_filters = array(
				'type'             => 'book',
				'content_category' => $category_slugs[0],
			);
			$cases            = array(
				'ordinary_first'      => array(
					'match'   => 'ordinary',
					'page'    => 1,
					'filters' => array(),
				),
				'ordinary_deep'       => array(
					'match'   => 'ordinary',
					'page'    => (int) ( count( $matches['ordinary'] ) / 20 ),
					'filters' => array(),
				),
				'title_first'         => array(
					'match'   => 'title',
					'page'    => 1,
					'filters' => $title_filters,
				),
				'title_last'          => array(
					'match'   => 'title',
					'page'    => (int) ceil( count( $matches['title'] ) / 20 ),
					'filters' => $title_filters,
				),
				'canonical_author'    => array(
					'match'   => 'author',
					'page'    => 1,
					'filters' => $author_filters,
				),
				'author_identity'     => array(
					'match'   => 'author',
					'page'    => 1,
					'filters' => array( 'bibliographic_author_ids' => array( $author_ids[0] ) ),
				),
				'type_category_first' => array(
					'match'   => 'category',
					'page'    => 1,
					'filters' => $category_filters,
				),
				'type_category_last'  => array(
					'match'   => 'category',
					'page'    => (int) ceil( count( $matches['category'] ) / 20 ),
					'filters' => $category_filters,
				),
				'empty_title'         => array(
					'match'   => null,
					'page'    => 1,
					'filters' => array(
						'search'      => $absent_needle,
						'search_mode' => 'terms',
						'search_in'   => 'title',
					),
				),
			);
			foreach ( $cases as $case => $selection ) {
				$params         = array_merge( $base_params, $selection['filters'], array( 'page' => $selection['page'] ) );
				$expected_total = 'ordinary' === $selection['match'] ? $ordinary_total : ( null === $selection['match'] ? 0 : count( $matches[ $selection['match'] ] ) );
				$expected_ids   = null === $selection['match'] ? array() : array_slice( $matches[ $selection['match'] ], ( $selection['page'] - 1 ) * 20, 20 );
				$first_ids      = null;
				foreach ( array( 'first', 'repeat' ) as $sample ) {
					$elapsed_ms  = 0.0;
					$peak_bytes  = 0;
					$observed    = $run_observed(
						static function () use ( $service, $params, &$elapsed_ms, &$peak_bytes ) {
							memory_reset_peak_usage();
							$heap_before = memory_get_usage( false );
							$started     = hrtime( true );
							$result      = $service->get_items( $params );
							$elapsed_ms  = ( hrtime( true ) - $started ) / 1000000;
							$peak_bytes  = max( 0, memory_get_peak_usage( false ) - $heap_before );
							return $result;
						}
					);
					$query_count = $assert_read_only( $observed[1], 'catalogue-' . $size . '-' . $case . '-' . $sample );
					$result      = $observed[0];
					filecmd_assert( is_array( $result ) && is_array( $result['data'] ?? null ) && ( $result['total'] ?? null ) === $expected_total && (int) ceil( $expected_total / 20 ) === ( $result['pages'] ?? null ), 'Ordinary catalogue lost its independently modeled total/pages boundary.' );
					$actual_ids = array();
					foreach ( $result['data'] as $record ) {
						$record       = (array) $record;
						$item_id      = (int) ( $record['id'] ?? 0 );
						$actual_ids[] = $item_id;
						filecmd_assert( isset( $model[ $item_id ] ) && 'visible' === $model[ $item_id ]['policy'] && ( $record['title'] ?? null ) === $model[ $item_id ]['fields']['title'], 'Ordinary catalogue projected the wrong identity, policy control or title.' );
						foreach ( array( 'source_hash', 'localizations', 'content_revision', '_fl_has_published_children' ) as $private_key ) {
							filecmd_assert( ! array_key_exists( $private_key, $record ), 'Ordinary catalogue exposed private or internal projection state.' );
						}
					}
					filecmd_assert( $expected_ids === $actual_ids, 'Ordinary catalogue lost independently modeled identity order or pagination.' );
					if ( 'first' === $sample ) {
						$first_ids = $actual_ids;
					} else {
						filecmd_assert( $first_ids === $actual_ids, 'Ordinary catalogue repeat changed identity order.' );
					}
					$encoded = wp_json_encode( $result );
					filecmd_assert( is_string( $encoded ), 'Ordinary catalogue projection could not be encoded as JSON.' );
					$metrics      = array(
						'query_count'          => $query_count,
						'schema_probe_count'   => 0,
						'service_elapsed_ms'   => $elapsed_ms,
						'payload_bytes'        => strlen( $encoded ),
						'peak_increment_bytes' => $peak_bytes,
					);
					$capture_plan = 1000 === $size && 'first' === $sample && in_array( $case, array( 'ordinary_first', 'ordinary_deep', 'title_first', 'canonical_author', 'author_identity', 'type_category_first' ), true );
					$families     = array_fill_keys( array( 'main', 'count', 'lms_candidates' ), array() );
					foreach ( $observed[1] as $query ) {
						filecmd_assert( is_string( $query ), 'Ordinary catalogue observer captured a non-string query.' );
						if ( 1 === preg_match( '/\A\s*SHOW\s+(?:TABLES|COLUMNS|INDEX|INDEXES|KEYS)\b|\binformation_schema\s*\./i', $query ) ) {
							++$metrics['schema_probe_count'];
						}
						if ( ! $capture_plan ) {
							continue;
						}
						$normalized = strtolower( (string) preg_replace( '/[\s`]+/', '', $query ) );
						foreach ( $plan_prefixes as $family => $prefix ) {
							if ( str_starts_with( $normalized, $prefix . strtolower( $tables['items'] ) . 'i' ) ) {
								$families[ $family ][] = $query;
							}
						}
					}
					filecmd_assert( $query_count <= $budgets['queries'] && $metrics['schema_probe_count'] <= $budgets['schema_probes'], sprintf( 'Ordinary catalogue exceeds neutral caps at stage %d/%s/%s (%d queries/%d probes).', $size, $case, $sample, $query_count, $metrics['schema_probe_count'] ) );
					if ( $capture_plan ) {
						foreach ( $families as $family => $statements ) {
							filecmd_assert( 1 === count( $statements ), 'Ordinary catalogue required SELECT capture is missing or ambiguous: ' . $case . '/' . $family );
							$plan_statements[ $case ][ $family ] = $statements[0];
						}
					}
					$stages[ $size ]['samples'][ $case ][ $sample ] = $metrics;
					unset( $observed, $result, $record, $encoded, $families, $statements );
				}
			}
			filecmd_assert( $before_images === $capture_images( array_keys( $model ) ), 'Ordinary catalogue reads changed an owned item, author, term or relation image.' );
			$stages[ $size ]['cohort']                 = array_merge( array( 'items' => $size ), $counts );
			$stages[ $size ]['matching_totals']        = array(
				'ordinary' => $ordinary_total,
				'title'    => count( $matches['title'] ),
				'author'   => count( $matches['author'] ),
				'category' => count( $matches['category'] ),
			);
			$stages[ $size ]['owned_rows_unchanged']   = true;
			$stages[ $size ]['filter_policy_controls'] = $policy_controls;
		}
		foreach ( $plan_statements as $case => $families ) {
			foreach ( $families as $family => $statement ) {
				$explained = $run_observed(
					static function () use ( $database, $statement ) {
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prefix only EXPLAIN to one observed prepared SELECT admitted by a fixed service-controlled prefix; SQL cannot be bound as a value.
						return $database->get_results( 'EXPLAIN ' . $statement, ARRAY_A );
					}
				);
				$assert_read_only( $explained[1], 'catalogue-explain-' . $case . '-' . $family );
				filecmd_assert( is_array( $explained[0] ) && array() !== $explained[0], 'Ordinary catalogue native tabular EXPLAIN is unavailable.' );
				$fields = array_fill_keys( array( 'select_type', 'table', 'type', 'possible_keys', 'key', 'rows', 'filtered', 'Extra' ), true );
				foreach ( $explained[0] as $row ) {
					filecmd_assert( is_array( $row ) && isset( $row['select_type'] ) && array_key_exists( 'table', $row ) && array_key_exists( 'type', $row ), 'Ordinary catalogue tabular EXPLAIN has an unsupported plan shape.' );
					$plans[ $case ][ $family ][] = array_intersect_key( $row, $fields );
				}
			}
		}
		filecmd_assert( $before_images === $capture_images( array_keys( $model ) ), 'Ordinary catalogue plan reads changed an owned row image.' );
	} finally {
		wp_set_current_user( $previous_user );
		wp_installing( $previous_installing );
	}
	filecmd_assert( get_current_user_id() === $previous_user && wp_installing() === $previous_installing, 'Ordinary catalogue did not restore its principal/installing context.' );
	return array(
		'instrumentation'          => 'Anonymous, features off, warm shared native process after a disposable object-cache reset and untimed setup. A synthetic cumulative 100/1,000-item distribution precedes the retained background. Service time/heap include observer overhead; JSON encoding, row audits and 18 tabular EXPLAIN calls are outside measurements. Metadata only, no provider/storage/delivery or cold/production latency claim; plans are estimates.',
		'background_total'         => $background_total,
		'shared_author_count'      => 10,
		'category_count'           => 4,
		'budgets'                  => $budgets,
		'stages'                   => $stages,
		'explain'                  => $plans,
		'policy_controls_checked'  => true,
		'repeat_order_checked'     => true,
		'canonical_book_unchanged' => true,
		'owned_rows_unchanged'     => true,
	);
}
