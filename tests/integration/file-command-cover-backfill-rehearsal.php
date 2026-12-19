<?php
/**
 * Canonical cover backfill on an actually contracted disposable image schema.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Exercise read-only planning and checked canonical queue persistence.
 *
 * @param array<string,int> $users Bootstrapped synthetic principals.
 * @return array<string,bool> Fixed source/database evidence.
 */
function filecmd_cover_backfill_cases( array $users ): array {
	global $wpdb;
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-cover-derivatives.php';
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Cover backfill requires its idle disposable database.' );
	filecmd_assert( array() === Free_Library_Image_Marker_Schema::present_columns( 'items' ) && array() === Free_Library_Image_Marker_Schema::present_columns( 'authors' ), 'Cover backfill requires all six markers physically absent.' );
	filecmd_assert( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ), 'Synthetic cover setup requires GD.' );
	$root = '/tmp/fl-cover-backfill-' . bin2hex( random_bytes( 8 ) );
	filecmd_assert( wp_mkdir_p( $root . '/public' ), 'Synthetic cover root could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Only the newly created disposable fixture root.
	filecmd_assert( chmod( $root, 0700 ), 'Synthetic cover root could not be protected.' );
	$upload_filter  = static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root . '/public';
		$uploads['path']    = $uploads['basedir'];
		$uploads['baseurl'] = 'https://file-command-rehearsal.invalid/cover-backfill';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$private_filter = static function () use ( $root ): string {
		return $root . '/private';
	};
	add_filter( 'upload_dir', $upload_filter, 100 );
	add_filter( 'free_library_private_media_root', $private_filter, 100 );
	$original = $root . '/source.png';
	try {
		$image = imagecreatetruecolor( 32, 48 );
		filecmd_assert( $image instanceof GdImage && imagepng( $image, $original ), 'Synthetic cover pixels could not be written.' );
		$storage = new Free_Library_Local_Storage();
		$source  = $storage->upload_file(
			array(
				'name'     => 'source.png',
				'tmp_name' => $original,
				'type'     => 'image/png',
			),
			'items/native-cover-backfill',
			'source.png',
			'public'
		);
		filecmd_assert( is_string( $source ) && '' !== $source, 'Synthetic canonical cover could not be copied.' );
		$source_path = $storage->get_path( $source );
		$source_hash = hash_file( 'sha256', $original );
		filecmd_assert( is_string( $source_hash ) && hash_file( 'sha256', $source_path ) === $source_hash, 'Canonical source pixels differ from the synthetic original.' );
		$item_id = filecmd_item( 'native-cover-backfill-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'published', 'public' );
		$items   = filecmd_table( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed one synthetic canonical-path item.
		filecmd_assert(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed one synthetic canonical-path item.
			1 === $wpdb->update(
				$items,
				array(
					'thumbnail_path' => $source,
					'og_image_path'  => '',
				),
				array( 'id' => $item_id )
			) && '' === $wpdb->last_error,
			'Canonical cover seed failed.'
		);
		$before       = filecmd_row( $items, $item_id );
		$queue_before = get_option( Free_Library_Cover_Derivatives::QUEUE_OPTION, array() );
		$cron_before  = get_option( 'cron', array() );
		$dry_run      = Free_Library_Migration::migrate_and_generate_thumbnails( true, true );
		filecmd_assert( 1 === $dry_run['success'] && 0 === $dry_run['failed'], 'Canonical cover dry run did not plan its one candidate.' );
		filecmd_assert( filecmd_row( $items, $item_id ) === $before && get_option( Free_Library_Cover_Derivatives::QUEUE_OPTION, array() ) === $queue_before && get_option( 'cron', array() ) === $cron_before, 'Canonical cover planning mutated the item or scheduling state.' );
		$written = Free_Library_Migration::migrate_and_generate_thumbnails( false, true );
		filecmd_assert( 1 === $written['success'] && 0 === $written['failed'], 'Canonical cover backfill could not persist its candidate.' );
		$after = filecmd_row( $items, $item_id );
		$queue = get_option( Free_Library_Cover_Derivatives::QUEUE_OPTION, array() );
		filecmd_assert( $source === $after['thumbnail_path'] && $source === $after['og_image_path'] && $before['author_id'] === $after['author_id'] && $before['content_revision'] === $after['content_revision'], 'Canonical cover backfill changed identity or failed its path readback.' );
		filecmd_assert( is_array( $queue ) && isset( $queue[ $item_id ] ) && $source === $queue[ $item_id ]['source_path'], 'Canonical cover backfill did not retain the exact queued source.' );
		filecmd_assert( hash_file( 'sha256', $original ) === $source_hash && hash_file( 'sha256', $source_path ) === $source_hash, 'Cover backfill changed or removed original/source pixels.' );
		filecmd_assert( array() === Free_Library_Image_Marker_Schema::present_columns( 'items' ), 'Cover backfill recreated retired item markers.' );
		return array(
			'canonical_dry_run_inert'   => true,
			'canonical_write_and_queue' => true,
			'source_bytes_preserved'    => true,
			'absent_schema_preserved'   => true,
		);
	} finally {
		remove_filter( 'upload_dir', $upload_filter, 100 );
		remove_filter( 'free_library_private_media_root', $private_filter, 100 );
		// The runner destroys this fixture container, including its owned /tmp root.
	}
}
