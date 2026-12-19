<?php
/**
 * Ordinary image reads and cover admission on the contracted disposable schema.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Prove the actual SQL consumers without provider or browser requests.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool> Fixed source/database evidence.
 */
function filecmd_image_readers_cases( array $users ): array {
	global $wpdb;
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-image-marker-schema.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-anonymous-index-query-spec.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-searches-controller.php';
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Image reader setup requires its idle disposable database.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Identify the owned synthetic database before its fixed DDL.
	filecmd_assert( DB_NAME === $wpdb->get_var( 'SELECT DATABASE()' ) && '' === $wpdb->last_error, 'Image reader setup selected an unexpected database.' );
	$families = array(
		'items'   => array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
		'authors' => array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
	);
	foreach ( $families as $family => $markers ) {
		filecmd_assert( Free_Library_Image_Marker_Schema::present_columns( $family ) === $markers, 'Image reader setup did not start from its complete historical schema.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed three-column contraction only in the identified disposable database.
		$result = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Every identifier comes from the two fixed families above.
				'ALTER TABLE %i DROP COLUMN %i, DROP COLUMN %i, DROP COLUMN %i',
				filecmd_table( $family ),
				$markers[0],
				$markers[1],
				$markers[2]
			)
		);
		filecmd_assert( false !== $result && '' === $wpdb->last_error && array() === Free_Library_Image_Marker_Schema::present_columns( $family ), 'Image reader setup could not prove the contracted schema.' );
	}

	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	try {
		$spec  = new Free_Library_Anonymous_Index_Query_Spec();
		$query = $spec->item_query( 10 );
		filecmd_assert( $spec->is_valid() && isset( $query['sql'], $query['params'] ), 'Anonymous image query specification is unavailable.' );
		$item_sql = $query['sql'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Execute the real specification with its prepared values against the contracted schema.
		$rows = $wpdb->get_results( $wpdb->prepare( $item_sql, ...$query['params'] ) );
		filecmd_assert( is_array( $rows ) && '' === $wpdb->last_error, 'Anonymous item SQL requires a retired image column.' );

		$name = 'Native canonical photo ' . bin2hex( random_bytes( 6 ) );
		$path = 'free-library/native-photo/source.png';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Create one synthetic contributor in this owned database.
		$inserted  = $wpdb->insert(
			filecmd_table( 'authors' ),
			array(
				'name'        => $name,
				'slug'        => sanitize_title( $name ),
				'author_type' => 'custom',
				'photo_path'  => $path,
			)
		);
		$author_id = (int) $wpdb->insert_id;
		filecmd_assert( 1 === $inserted && $author_id > 0 && '' === $wpdb->last_error, 'Synthetic canonical photo contributor could not be created.' );
		$request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
		$request->set_param( 'term', $name );
		$searches = new Free_Library_REST_Searches_Controller();
		$response = $searches->search_authors( $request );
		filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && '' === $wpdb->last_error, 'Author search failed on contracted photo columns.' );
		$matches = array_values( array_filter( $response->get_data(), static fn( array $row ): bool => $author_id === (int) $row['id'] ) );
		filecmd_assert( 1 === count( $matches ) && free_library_get_local_file_url( $path ) === $matches[0]['photo_url'], 'Author search did not use its canonical photo path.' );

		$item_id = filecmd_item( 'native-cover-admission-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'published', 'public' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed a canonical path without historical marker properties.
		filecmd_assert( 1 === $wpdb->update( filecmd_table( 'items' ), array( 'thumbnail_path' => $path ), array( 'id' => $item_id ) ) && '' === $wpdb->last_error, 'Synthetic cover admission path could not be created.' );
		$before    = filecmd_row( filecmd_table( 'items' ), $item_id );
		$writer    = ( new ReflectionClass( Free_Library_Item_Write_Service::class ) )->newInstanceWithoutConstructor();
		$admission = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'validate_cover_claim' );
		filecmd_assert( true === $admission->invoke( $writer, array( 'thumbnail_path' => $path ), $item_id ) && '' === $wpdb->last_error && filecmd_row( filecmd_table( 'items' ), $item_id ) === $before, 'Current cover admission requires a retired marker or mutates its preimage.' );
		return array(
			'physical_columns_absent' => true,
			'anonymous_sql_executed'  => true,
			'canonical_author_photo'  => true,
			'cover_admission_inert'   => true,
		);
	} finally {
		wp_set_current_user( $previous_user );
	}
}
