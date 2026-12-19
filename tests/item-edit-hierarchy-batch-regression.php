<?php
/**
 * Recursive edit hierarchy reads batch child enrichment per parent level.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

/**
 * Require one batched edit hierarchy assertion.
 *
 * @param bool   $condition Condition.
 * @param string $message Failure description.
 * @return void
 */
function item_edit_hierarchy_batch_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Item edit hierarchy batch regression failed: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Seed a root, three children and six grandchildren.
 *
 * @param Item_Read_Policy_DB $db Fixture database.
 * @return void
 */
function item_edit_hierarchy_batch_seed( Item_Read_Policy_DB $db ): void {
	$child_ids      = array( 2, 3, 4 );
	$grandchild_ids = array( 5, 6, 7, 8, 9, 10 );
	foreach ( array_merge( $child_ids, $grandchild_ids ) as $id ) {
		$db->child_types[] = (object) array(
			'item_id'           => $id,
			'term_id'           => $id + 100,
			'slug'              => 'chapter',
			'name'              => 'Chapter',
			'logical_archetype' => 'unit',
			'type_config'       => '',
			'media_type'        => 'document',
		);
		$db->versions[]    = array(
			'id'               => $id + 200,
			'item_id'          => $id,
			'source_type'      => 'url',
			'source_value'     => 'https://library.invalid/' . $id . '.pdf',
			'file_type'        => 'application/pdf',
			'is_encrypted'     => 0,
			'original_filename' => $id . '.pdf',
			'language_code'    => 'en',
			'version_role'     => 'main',
			'is_primary'       => 1,
			'readiness_status' => 'ready',
		);
	}
	foreach ( $child_ids as $index => $child_id ) {
		$grandchild_pair                    = array( $grandchild_ids[ $index * 2 ], $grandchild_ids[ $index * 2 + 1 ] );
		$db->children_by_parent[ $child_id ] = array_map(
			static fn( int $id ): array => (array) item_read_policy_item(
				array(
					'id'            => $id,
					'parent_id'     => $child_id,
					'title'         => 'Grandchild ' . $id,
					'slug'          => 'grandchild-' . $id,
					'visibility'    => 'private',
					'sharing_token' => 'opaque-child',
				)
			),
			$grandchild_pair
		);
	}
	$db->children_by_parent[1] = array_map(
		static fn( int $id ): array => (array) item_read_policy_item(
			array(
				'id'            => $id,
				'parent_id'     => 1,
				'title'         => 'Child ' . $id,
				'slug'          => 'child-' . $id,
				'visibility'    => 'private',
				'sharing_token' => 'opaque-child',
			)
		),
		$child_ids
	);
	foreach ( array_merge( $child_ids, $grandchild_ids ) as $id ) {
		$db->children_by_parent[ $id ] = $db->children_by_parent[ $id ] ?? array();
	}
}

item_read_policy_reset();
$GLOBALS['item_read_policy_state']['edit_allow']                = true;
$GLOBALS['item_read_policy_state']['localization_enabled']      = true;
$database                                                       = $GLOBALS['wpdb'];
$database->item                                                 = item_read_policy_item( array( 'id' => 1 ) );
item_edit_hierarchy_batch_seed( $database );
foreach ( array( 2, 3, 4, 5, 6, 7, 8, 9, 10 ) as $id ) {
	Free_Library_Localization_Service::$decorations_by_item[ $id ] = array(
		'source_hash'   => 'hash-' . $id,
		'localizations' => array( array( 'language_code' => 'fr', 'title' => 'Titre ' . $id ) ),
	);
}
$database->queries = array();
$service   = new Free_Library_Item_Read_Service();
$method    = new ReflectionMethod( $service, 'get_related_materials_for_edit_recursive' );
$children  = item_read_policy_with_edit_access(
	static function () use ( $service, $method ) {
		return $method->invoke( $service, 1 );
	}
);
item_edit_hierarchy_batch_assert( is_array( $children ) && 3 === count( $children ), 'The root level returns all three authorized children.' );
item_edit_hierarchy_batch_assert(
	3 === count( array_filter( $children, static fn( array $child ): bool => 2 === count( $child['structure'] ?? array() ) && array() === ( $child['auxiliary'] ?? array() ) ) ),
	'Each retained child receives its two grandchildren through the batched projection.'
);
item_edit_hierarchy_batch_assert(
	array( 'hash-2', 'hash-3', 'hash-4' ) === array_column( $children, 'source_hash' )
		&& array( array( 2, 3, 4 ), array( 5, 6 ), array( 7, 8 ), array( 9, 10 ) ) === Free_Library_Localization_Service::$batch_calls,
	'Localization is prepared once per parent batch rather than once per child.'
);
$normalized_queries = array_map(
	static fn( $query ): string => free_library_test_sql_unquote_identifiers( (string) $query ),
	$database->queries
);
$query_count        = static fn( string $fragment ): int => count( array_filter( $normalized_queries, static fn( string $query ): bool => str_contains( $query, $fragment ) ) );
item_edit_hierarchy_batch_assert( 10 === $query_count( 'SELECT * FROM wp_free_library_items WHERE parent_id =' ), 'Only direct child queries scale with the visited parent rows.' );
item_edit_hierarchy_batch_assert( 4 === $query_count( 'SELECT r.item_id, t.term_id, t.slug, t.name, t.logical_archetype, t.type_config, t.media_type FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t.term_id = r.term_id WHERE r.item_id IN (' ), 'Child types are fetched in one batch per parent level.' );
item_edit_hierarchy_batch_assert( 4 === $query_count( 'SELECT * FROM wp_free_library_item_versions WHERE item_id IN (' ), 'Child versions are fetched in one batch per parent level.' );
item_edit_hierarchy_batch_assert( 4 === $query_count( 'FROM wp_free_library_item_author_relationships r JOIN wp_free_library_authors a ON r.author_id = a.id WHERE r.item_id IN (' ), 'Child authors are fetched in one batch per parent level.' );
item_edit_hierarchy_batch_assert( 1 === $query_count( 'SHOW COLUMNS FROM wp_free_library_item_author_relationships' ), 'The optional author sort-order column is probed once at the root.' );
item_edit_hierarchy_batch_assert(
	array() === array_filter(
		$normalized_queries,
		static fn( string $query ): bool => str_contains( $query, "WHERE r.item_id = " ) || str_contains( $query, 'item_versions WHERE item_id = ' ) || str_contains( $query, 'SHOW COLUMNS FROM wp_free_library_item_author_relationships' ) && $query !== 'SHOW COLUMNS FROM wp_free_library_item_author_relationships LIKE \'sort_order\''
	),
	'No child runs its own type, version or author-order query.'
);

fwrite( STDOUT, "Item edit hierarchy batch regression passed.\n" );
