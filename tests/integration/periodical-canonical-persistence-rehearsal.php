<?php
/**
 * Native periodical persistence after disposable image-column contraction.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

/**
 * Exercise generated, unchanged and manual covers on the contracted schema.
 *
 * Rendering uses synthetic local pixels only. This does not claim provider,
 * browser, service-UID or production acceptance.
 *
 * @param array<string,int> $users Disposable bootstrap principals.
 * @return array<string,bool|int> Fixed native case evidence.
 * @throws Editorial_Command_Rehearsal_Failure When a fixture assertion fails.
 */
function editorial_rehearsal_periodical_canonical_persistence( array $users ): array {
	global $wpdb;
	editorial_rehearsal_assert( 1 === preg_match( '/^fl_editorial_[a-f0-9]{8}$/D', DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Periodical proof requires its idle disposable database.' );
	editorial_rehearsal_assert( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ), 'The actual periodical renderer requires GD.' );
	$items         = editorial_rehearsal_table( 'items' );
	$terms         = editorial_rehearsal_table( 'terms' );
	$relationships = editorial_rehearsal_table( 'term_relationships' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit disposable contracted-schema preflight.
	$columns = $wpdb->get_col( $wpdb->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $items ) );
	editorial_rehearsal_assert( is_array( $columns ) && '' === $wpdb->last_error && ! array_intersect( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), $columns ), 'Periodical proof requires absent retired item markers.' );
	$root = '/tmp/free-library-common-cover-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $root . '/public/free-library' ), 'Synthetic periodical root could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Newly created synthetic root only.
	editorial_rehearsal_assert( chmod( $root, 0700 ), 'Synthetic periodical root could not be protected.' );
	$upload_filter = static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root . '/public';
		$uploads['path']    = $uploads['basedir'];
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/periodical';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	add_filter( 'upload_dir', $upload_filter, 100 );
	$owned_items = array();
	$owned_terms = array();
	$observer    = null;
	$previous    = get_current_user_id();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the exact synthetic option row, including autoload.
	$cache_before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE option_name = %s', $wpdb->options, 'free_library_public_cache_version' ), ARRAY_A );
	editorial_rehearsal_assert( '' === $wpdb->last_error, 'Periodical cache preimage could not be read.' );
	try {
		wp_set_current_user( $users['admin'] );
		$observer      = editorial_rehearsal_prepare_child_db();
		$parent        = editorial_rehearsal_item( 'periodical-canonical-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$owned_items[] = $parent;
		$child         = editorial_rehearsal_item( 'issue-canonical-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$owned_items[] = $child;
		foreach ( array( array( $parent, 'periodical', true, false ), array( $child, 'periodical-issue', false, true ) ) as $type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Record only types introduced by this fixture.
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT term_id, show_in_catalogue, is_subsidiary FROM %i WHERE taxonomy = %s AND slug = %s', $terms, 'type', $type[1] ) );
			editorial_rehearsal_assert( '' === $wpdb->last_error, 'Periodical type preimage failed.' );
			editorial_rehearsal_assert( null === $existing || ( ( $type[2] ? 1 : 0 ) === (int) $existing->show_in_catalogue && ( $type[3] ? 1 : 0 ) === (int) $existing->is_subsidiary ), 'Existing periodical flags differ from the fixed fixture protocol.' );
			$term = editorial_rehearsal_item_type( $type[0], $type[1], $type[2], $type[3] );
			if ( null === $existing ) {
				$owned_terms[] = $term;
			}
		}
		$image = imagecreatetruecolor( 32, 48 );
		editorial_rehearsal_assert( false !== $image, 'Synthetic issue canvas failed.' );
		try {
			imagefill( $image, 0, 0, imagecolorallocate( $image, 45, 70, 95 ) );
			editorial_rehearsal_assert( imagepng( $image, $root . '/public/free-library/issue.png' ), 'Synthetic issue pixels could not be written.' );
		} finally {
			unset( $image );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed only this fixture's direct public issue.
		editorial_rehearsal_assert(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This fixture owns the target and source relationship.
			1 === $wpdb->update(
				$items,
				array(
					'parent_id'      => $parent,
					'thumbnail_path' => 'free-library/issue.png',
					'access_level'   => 'public',
				),
				array( 'id' => $child )
			),
			'Synthetic issue relationship failed.'
		);
		$child_before    = editorial_rehearsal_row( $items, $child );
		$source_hash     = hash_file( 'sha256', $root . '/public/free-library/issue.png' );
		$result          = Free_Library_Periodical_Cover_Collage::reconcile_parent( $parent );
		$observed_status = is_wp_error( $result ) ? $result->get_error_code() : ( is_array( $result ) ? ( $result['status'] ?? 'missing_status' ) : 'malformed' );
		editorial_rehearsal_assert( is_array( $result ) && 'generated' === $result['status'] && 1 === $result['covers'], 'Contracted-schema collage generation failed: ' . $observed_status );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent committed row proof.
		$generated = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $parent ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $generated ) && '' === $observer->last_error && '' !== $generated['thumbnail_path'] && '' !== $generated['og_image_path'], 'Independent collage paths could not be verified.' );
		$extra  = json_decode( $generated['extra_data'], true );
		$marker = $extra[ Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY ] ?? null;
		editorial_rehearsal_assert(
			is_array( $marker ) && $marker['fingerprint'] === $result['fingerprint'] && $marker['thumbnail_path'] === $generated['thumbnail_path'] && $marker['og_image_path'] === $generated['og_image_path'] && array(
				array(
					'item_id' => $child,
					'sha256'  => $source_hash,
				),
			) === $marker['selected'],
			'Generated collage provenance lost exact canonical sources.'
		);
		$storage = new Free_Library_Local_Storage( false );
		foreach ( array( 'thumbnail_path', 'og_image_path' ) as $field ) {
			$path = $storage->get_path( $generated[ $field ] );
			editorial_rehearsal_assert( is_string( $path ) && str_starts_with( $path, $root . '/' ) && is_array( getimagesize( $path ) ), 'Generated collage is not a valid owned local image.' );
		}
		$files  = editorial_common_cover_files( $root );
		$result = Free_Library_Periodical_Cover_Collage::reconcile_parent( $parent );
		editorial_rehearsal_assert( is_array( $result ) && 'current' === $result['status'] && editorial_rehearsal_row( $items, $parent ) === $generated && editorial_common_cover_files( $root ) === $files, 'Unchanged collage repeated a write or generated copy.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A separately supplied canonical cover keeps manual precedence.
		editorial_rehearsal_assert( 1 === $wpdb->update( $items, array( 'thumbnail_path' => 'free-library/issue.png' ), array( 'id' => $parent ) ), 'Manual canonical cover seed failed.' );
		$manual = editorial_rehearsal_row( $items, $parent );
		$result = Free_Library_Periodical_Cover_Collage::reconcile_parent( $parent );
		editorial_rehearsal_assert( array( 'status' => 'manual' ) === $result && editorial_rehearsal_row( $items, $parent ) === $manual && editorial_common_cover_files( $root ) === $files, 'Manual canonical cover was overwritten or cleaned.' );
		editorial_rehearsal_assert( editorial_rehearsal_row( $items, $child ) === $child_before && hash_file( 'sha256', $root . '/public/free-library/issue.png' ) === $source_hash && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Periodical persistence mutated its source or transaction boundary.' );
	} finally {
		foreach ( $owned_items as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic relationship/item identities only.
			editorial_rehearsal_assert( false !== $wpdb->delete( $relationships, array( 'item_id' => $id ) ) && 1 === $wpdb->delete( $items, array( 'id' => $id ) ), 'Periodical owned-row cleanup failed.' );
		}
		foreach ( $owned_terms as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact newly introduced synthetic type only.
			editorial_rehearsal_assert( 1 === $wpdb->delete( $terms, array( 'term_id' => $id ) ), 'Periodical owned-type cleanup failed.' );
		}
		if ( null === $cache_before ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the absent cache option preimage.
			$restored = $wpdb->delete( $wpdb->options, array( 'option_name' => 'free_library_public_cache_version' ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the exact cache option preimage.
			$restored = $wpdb->update( $wpdb->options, $cache_before, array( 'option_name' => 'free_library_public_cache_version' ) );
		}
		editorial_rehearsal_assert( false !== $restored, 'Periodical cache preimage restoration failed.' );
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		if ( $observer instanceof wpdb ) {
			$observer->close();
		}
		wp_set_current_user( $previous );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		editorial_common_cover_cleanup( $root );
	}
	return array(
		'cases'                  => 3,
		'real_wpdb'              => true,
		'provider_io'            => false,
		'retired_columns_absent' => true,
		'service_uid_claim'      => false,
	);
}
