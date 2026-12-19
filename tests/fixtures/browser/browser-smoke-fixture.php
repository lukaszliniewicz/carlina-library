<?php
/**
 * Creates one provider-free public item after migration assertions have passed.
 *
 * This fixture is synthetic and may run only inside the disposable browser
 * rehearsal. It deliberately avoids media, remote thumbnails, and provider IDs
 * so a successful catalogue render never needs an external network request.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'The browser smoke fixture must run through WP-CLI in disposable WordPress.' );
}

global $wpdb;

// Catalogue-page adoption is explicit; activation no longer creates this page.
$catalogue_page_id = wp_insert_post( array(
    'post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'Library', 'post_name' => 'library',
    'post_content' => '[free_library]',
), true );
if ( is_wp_error( $catalogue_page_id ) || ! $catalogue_page_id ) {
    throw new RuntimeException( 'Could not seed the disposable catalogue page.' );
}
update_option( 'free_library_page_id', (int) $catalogue_page_id );

$database = Free_Library_Database::instance();
$items_table = $database->get_table_name( 'items' );
$versions_table = $database->get_table_name( 'item_versions' );
$terms_table = $database->get_table_name( 'terms' );
$relationships_table = $database->get_table_name( 'term_relationships' );
$item_id = (int) $wpdb->get_var(
	$wpdb->prepare( "SELECT id FROM {$items_table} WHERE slug = %s", 'synthetic-legacy-item' )
);

if ( $item_id < 1 ) {
	throw new RuntimeException( 'The post-migration synthetic item was not found.' );
}

if ( false === $wpdb->delete( $versions_table, array( 'item_id' => $item_id ), array( '%d' ) ) ) {
	throw new RuntimeException( 'The browser fixture could not remove synthetic provider versions.' );
}

$updated = $wpdb->update(
	$items_table,
	array(
		'title'             => 'Browser smoke catalogue item',
		'slug'              => 'browser-smoke-item',
		'description'       => 'Synthetic local catalogue evidence for the disposable Chromium rehearsal.',
		'youtube_id'        => null,
		'thumbnail_path'    => null,
		'og_image_path'     => null,
		'status'            => 'publish',
		'visibility'        => 'public',
		'access_level'      => 'public',
		'parent_id'         => 0,
		'language_code'     => 'en',
		'is_unlisted'       => 0,
		'is_recommendation' => 0,
		'lms_mode'          => 0,
		'extra_data'        => null,
		'date_modified'     => current_time( 'mysql', true ),
	),
	array( 'id' => $item_id ),
	array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s' ),
	array( '%d' )
);

if ( 1 !== $updated ) {
	throw new RuntimeException( 'The browser fixture did not replace exactly one synthetic catalogue item.' );
}

// The historical fixture deliberately makes the original Book type hidden and
// subsidiary. Preserve that sentinel and create our own public browser type.
if ( false === $wpdb->insert( $terms_table, array(
    'taxonomy' => 'type', 'name' => 'Browser smoke book', 'slug' => 'browser-smoke-book',
    'media_type' => 'document', 'is_subsidiary' => 0, 'show_in_catalogue' => 1,
) ) ) {
    throw new RuntimeException( 'The browser fixture could not create its public type.' );
}
$book_term_id = (int) $wpdb->insert_id;
if ( false === $wpdb->delete( $relationships_table, array( 'item_id' => $item_id ), array( '%d' ) ) ) {
	throw new RuntimeException( 'The browser fixture could not clear synthetic taxonomy relationships.' );
}
if ( false === $wpdb->insert(
	$relationships_table,
	array( 'item_id' => $item_id, 'term_id' => $book_term_id ),
	array( '%d', '%d' )
) ) {
	throw new RuntimeException( 'The browser fixture could not assign the public Book type.' );
}

// Prove the actual directory and author-resource projections without a provider.
if ( 1 !== $wpdb->insert(
	$database->get_table_name( 'authors' ),
	array(
		'name'          => 'Browser smoke contributor',
		'slug'          => 'browser-smoke-contributor',
		'author_type'   => 'custom',
		'entity_type'   => 'person',
		'bio'           => 'Browser directory biography.',
		'date_created'  => current_time( 'mysql', true ),
		'date_modified' => current_time( 'mysql', true ),
	)
) ) {
	throw new RuntimeException( 'Could not seed the public browser contributor.' );
}
$browser_author_id = (int) $wpdb->insert_id;
if ( $browser_author_id < 1 ) {
	throw new RuntimeException( 'The browser contributor identity is unavailable.' );
}
if ( 1 !== $wpdb->insert(
	$database->get_table_name( 'item_author_relationships' ),
	array(
		'item_id'     => $item_id,
		'author_id'   => $browser_author_id,
		'author_role' => 'author',
	),
	array( '%d', '%d', '%s' )
) ) {
	throw new RuntimeException( 'Could not seed the browser contributor relationship.' );
}

free_library_bump_public_cache_version();

$public_result = ( new Free_Library_Item_Read_Service() )->get_items(
	array(
		'is_recommendation' => false,
		'orderby'           => 'date_created',
		'order'             => 'desc',
		'page'              => 1,
		'per_page'          => 10,
	)
);
$public_titles = array_map(
	static fn( $item ) => (string) ( $item['title'] ?? '' ),
	is_array( $public_result['data'] ?? null ) ? $public_result['data'] : array()
);
if ( ! in_array( 'Browser smoke catalogue item', $public_titles, true ) ) {
	throw new RuntimeException( 'The provider-free browser item is not anonymously discoverable.' );
}

WP_CLI::success( 'Provider-free browser smoke fixture prepared.' );

// Exercise the actual shortcode, REST callbacks and HTTP cache headers together.
$collection_table = $database->get_table_name( 'collections' );
if ( false === $wpdb->insert( $collection_table, array(
    'title' => 'Browser smoke public preview',
    'slug' => 'browser-smoke-preview',
    'description' => '<p>Public preview <strong>description</strong>.</p><script>untrusted()</script>',
    'author_id' => 1,
    'visibility' => 'public',
    'date_created' => current_time( 'mysql', true ),
    'date_modified' => current_time( 'mysql', true ),
) ) ) {
    throw new RuntimeException( 'Could not seed preview collection.' );
}
$collection_id = (int) $wpdb->insert_id;
if ( false === $wpdb->insert( $database->get_table_name( 'collection_relationships' ), array( 'collection_id' => $collection_id, 'item_id' => $item_id ), array( '%d', '%d' ) ) ) {
    throw new RuntimeException( 'Could not seed preview membership.' );
}
$preview_page = wp_insert_post( array(
    'post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'Browser smoke preview', 'post_name' => 'browser-smoke-preview',
    'post_content' => '[free_library_collection id="' . $collection_id . '" limit="1"]',
), true );
if ( is_wp_error( $preview_page ) || ! $preview_page ) {
    throw new RuntimeException( 'Could not seed preview page.' );
}
WP_CLI::success( 'Public collection preview fixture prepared.' );
