<?php
/**
 * Seed or verify one public browser marker in the owned disposable installation.
 *
 * @package FreeLibrary
 */

global $wpdb;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'mcp_editor' !== DB_NAME || 33 !== posix_geteuid() ) {
	exit( 1 );
}

$marker_title = 'M07 browser catalogue item';
$slug         = 'm07-browser-catalogue-item';
$admin        = get_user_by( 'login', 'fixture-admin' );
if ( ! $admin instanceof WP_User ) {
	exit( 1 );
}
$previous_actor = get_current_user_id();
try {
	wp_set_current_user( (int) $admin->ID );
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
		throw new RuntimeException( 'Browser fixture page authority is unavailable.' );
	}
	$catalogue_page_id = (int) get_option( 'free_library_page_id', 0 );
	$catalogue_page    = $catalogue_page_id > 0 ? get_post( $catalogue_page_id ) : null;
	if ( ! $catalogue_page instanceof WP_Post ) {
		$created_catalogue = wp_insert_post(
			array(
				'post_title'   => 'Catalogue',
				'post_name'    => 'catalogue',
				'post_content' => '[' . FREE_LIBRARY_PREFIX . ']',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_author'  => (int) $admin->ID,
			),
			true
		);
		if ( is_wp_error( $created_catalogue ) || ! is_int( $created_catalogue ) || $created_catalogue < 1
			|| true !== update_option( 'free_library_page_id', $created_catalogue ) ) {
			throw new RuntimeException( 'Browser fixture page setup failed.' );
		}
		$catalogue_page_id = (int) get_option( 'free_library_page_id', 0 );
		$catalogue_page    = get_post( $catalogue_page_id );
	}
	if ( ! $catalogue_page instanceof WP_Post || 'page' !== $catalogue_page->post_type
		|| 'publish' !== $catalogue_page->post_status || ! has_shortcode( $catalogue_page->post_content, FREE_LIBRARY_PREFIX ) ) {
		throw new RuntimeException( 'Browser fixture page readback failed.' );
	}
} finally {
	wp_set_current_user( $previous_actor );
}
$items = Free_Library_Database::instance()->get_table_name( 'items' );
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic CLI setup; ordinary product reads never run this file.
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $items, $slug ), ARRAY_A );
if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 1 ) {
	exit( 1 );
}
if ( array() === $rows ) {
	$now      = current_time( 'mysql', true );
	$inserted = $wpdb->insert(
		$items,
		array(
			'title'            => $marker_title,
			'slug'             => $slug,
			'author_id'        => (int) $admin->ID,
			'parent_id'        => 0,
			'status'           => 'publish',
			'visibility'       => 'public',
			'language_code'    => 'en',
			'content_revision' => 1,
			'lms_mode'         => 0,
			'extra_data'       => '{}',
			'date_created'     => $now,
			'date_modified'    => $now,
		)
	);
	if ( 1 !== $inserted || '' !== $wpdb->last_error ) {
		exit( 1 );
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $items, $slug ), ARRAY_A );
}
if ( '' !== $wpdb->last_error || ! is_array( $rows ) || 1 !== count( $rows ) ) {
	exit( 1 );
}
$terms = Free_Library_Database::instance()->get_table_name( 'terms' );
$links = Free_Library_Database::instance()->get_table_name( 'term_relationships' );
$book  = $wpdb->get_col( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s', $terms, 'type', 'book' ) );
if ( '' !== $wpdb->last_error || ! is_array( $book ) || 1 !== count( $book ) || (int) $book[0] < 1 ) {
	exit( 1 );
}
$linked = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND term_id = %d', $links, (int) $rows[0]['id'], (int) $book[0] ) );
if ( '' !== $wpdb->last_error || ! in_array( (string) $linked, array( '0', '1' ), true ) ) {
	exit( 1 );
}
if ( '0' === (string) $linked && ( 1 !== $wpdb->insert(
	$links,
	array(
		'item_id' => (int) $rows[0]['id'],
		'term_id' => (int) $book[0],
	)
) || '' !== $wpdb->last_error ) ) {
	exit( 1 );
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$row = $rows[0];
if ( $marker_title !== $row['title'] || 'publish' !== $row['status'] || 'public' !== $row['visibility']
	|| (int) $admin->ID !== (int) $row['author_id'] || 0 !== (int) $row['parent_id']
	|| 0 !== (int) $row['lms_mode'] || '{}' !== $row['extra_data'] ) {
	exit( 1 );
}
echo "PASS mcp_editor.browser.fixture public_marker=1\n";
