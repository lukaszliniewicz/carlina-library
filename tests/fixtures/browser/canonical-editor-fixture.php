<?php
/**
 * Private synthetic media records for the disposable packaged editor rehearsal.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'The editor fixture requires disposable WP-CLI.' );
}

global $wpdb;
$database      = Free_Library_Database::instance();
$items         = $database->get_table_name( 'items' );
$versions      = $database->get_table_name( 'item_versions' );
$terms         = $database->get_table_name( 'terms' );
$relationships = $database->get_table_name( 'term_relationships' );
$editor_phase  = getenv( 'FL_BROWSER_EDITOR_PHASE' );
if ( false === $editor_phase || '' === $editor_phase ) {
	$editor_phase = 'setup';
}
if ( 'verify-retirement' === $editor_phase ) {
	$fixture  = get_option( 'free_library_browser_editor_fixture' );
	$preimage = get_option( 'free_library_browser_editor_bare_preimage' );
	if ( ! is_array( $fixture ) || ! is_array( $preimage ) ) {
		throw new RuntimeException( 'The private editor proof state is absent.' );
	}
	foreach ( array( 'video', 'unit' ) as $key ) {
		$editor_item_id = $fixture[ $key ] ?? null;
		if ( ! is_int( $editor_item_id ) || $editor_item_id < 1 ) {
			throw new RuntimeException( 'The editor retirement identity is invalid.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent uncached persisted proof follows the actual browser save.
		$count = $wpdb->query( $wpdb->prepare( 'SELECT id, youtube_id FROM %i WHERE id = %d LIMIT 2', $items, $editor_item_id ) );
		$rows  = $wpdb->last_result;
		if ( 1 !== $count || '' !== $wpdb->last_error || ! is_array( $rows ) || 1 !== count( $rows ) || ! $rows[0] instanceof stdClass || (int) $rows[0]->id !== $editor_item_id || ! property_exists( $rows[0], 'youtube_id' ) || null !== $rows[0]->youtube_id ) {
			throw new RuntimeException( 'The browser save did not retire its accounted alias.' );
		}
	}
	$bare_id = $fixture['bare'] ?? null;
	if ( ! is_int( $bare_id ) || $bare_id < 1 ) {
		throw new RuntimeException( 'The refused editor identity is invalid.' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic preimage must survive the refused browser save.
	$bare = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $bare_id ), ARRAY_A );
	if ( '' !== $wpdb->last_error || $bare !== $preimage ) {
		throw new RuntimeException( 'The refused browser save changed its item preimage.' );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Refusal must create no canonical media.
	$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $bare_id ) );
	if ( '' !== $wpdb->last_error || '0' !== $count ) {
		throw new RuntimeException( 'The refused browser save created media.' );
	}
	$faults = get_option( 'free_library_browser_recovery_faults' );
	if ( ! is_array( $faults ) || 4 !== count( $faults ) ) {
		throw new RuntimeException( 'The four private recovery faults are not accounted for.' );
	}
	foreach ( array( 'partial', 'response', 'update_lost', 'create_lost' ) as $recovery_mode ) {
		$fault = $faults[ $recovery_mode ] ?? null;
		if ( ! is_array( $fault ) || true !== ( $fault['fired'] ?? null )
			|| ( 'create_lost' === $recovery_mode ? 1 : 2 ) !== ( $fault['attempts'] ?? null )
			|| ( str_ends_with( $recovery_mode, '_lost' ) ) !== ( $fault['applied'] ?? null )
			|| ! is_int( $fault['item_id'] ?? null ) || $fault['item_id'] < 1
		) {
			throw new RuntimeException( 'The private recovery fault or reviewed retry proof is invalid.' );
		}
		$recovery_id = $fault['item_id'];
		if ( 'create_lost' !== $recovery_mode && $recovery_id !== $fixture[ 'recovery_' . $recovery_mode ] ) {
			throw new RuntimeException( 'The recovery fault changed its root identity.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent persisted proof after real HTTP faults and explicitly reviewed retry.
		$row            = $wpdb->get_row( $wpdb->prepare( 'SELECT title, content_revision, author_id FROM %i WHERE id = %d', $items, $recovery_id ), ARRAY_A );
		$recovery_title = 'create_lost' === $recovery_mode ? 'browser-editor-lost-create' : 'browser-editor-recovery-' . $recovery_mode . '-reviewed';
		if ( '' !== $wpdb->last_error || ! is_array( $row ) || $recovery_title !== $row['title']
			|| ( 'create_lost' === $recovery_mode ? 1 : 3 ) !== (int) $row['content_revision']
			|| (int) get_user_by( 'login', 'fl_rehearsal_admin' )->ID !== (int) $row['author_id']
		) {
			throw new RuntimeException( 'The browser recovery writes did not preserve identity, ownership and revision.' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve seeded canonical media and prove that the unacknowledged create stopped before version persistence.
		$media = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_value, version_role, readiness_status FROM %i WHERE item_id = %d ORDER BY id', $versions, $recovery_id ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $media )
			|| ( 'create_lost' === $recovery_mode ? 0 : 1 ) !== count( $media )
			|| ( 'create_lost' !== $recovery_mode && ( (int) $media[0]['id'] !== $fixture[ 'recovery_' . $recovery_mode . '_main' ]
				|| 'recover1234' !== $media[0]['source_value'] || 'main' !== $media[0]['version_role'] || 'ready' !== $media[0]['readiness_status'] ) )
		) {
			throw new RuntimeException( 'The browser recovery changed canonical media or continued after the unknown create.' );
		}
	}
	WP_CLI::success( 'Browser retirement and refused-save preimages independently verified.' );
	WP_CLI::success( 'Four real REST recovery faults, retained writes and reviewed retry independently verified.' );
	return;
}
if ( 'setup' !== $editor_phase ) {
	throw new RuntimeException( 'The editor fixture phase is invalid.' );
}
$admin = get_user_by( 'login', 'fl_rehearsal_admin' );
if ( ! $admin ) {
	throw new RuntimeException( 'The disposable administrator is absent.' );
}
// Keep core's optional administrator toolbar outside this application journey.
update_user_option( $admin->ID, 'show_admin_bar_front', 'false', true );

// Exercise the installed native picker with an owned local image, never a provider.
wp_set_current_user( $admin->ID );
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
$image_source = ABSPATH . 'wp-admin/images/w-logo-blue.png';
$image_temp   = wp_tempnam( 'browser-owned-picker.png' );
if ( ! is_string( $image_temp ) || ! copy( $image_source, $image_temp ) ) {
	throw new RuntimeException( 'Could not prepare the local native-picker image.' );
}
$image_id = media_handle_sideload(
	array(
		'name'     => 'browser-owned-picker.png',
		'tmp_name' => $image_temp,
	),
	0,
	'Browser owned picker image'
);
if ( is_wp_error( $image_id ) || $image_id < 1 ) {
	throw new RuntimeException( 'Could not seed the local native-picker attachment.' );
}

$make_type  = static function ( string $slug, string $archetype, string $media, array $config = array() ) use ( $wpdb, $terms ): int {
	$inserted = $wpdb->insert(
		$terms,
		array(
			'taxonomy'          => 'type',
			'name'              => $slug,
			'slug'              => $slug,
			'logical_archetype' => $archetype,
			'media_type'        => $media,
			'type_config'       => wp_json_encode( $config ),
			'show_in_catalogue' => 0,
			'is_subsidiary'     => 'singular' === $archetype || 'container' === $archetype ? 0 : 1,
		)
	);
	if ( 1 !== $inserted ) {
		throw new RuntimeException( 'Could not create a synthetic editor type.' );
	}
	return (int) $wpdb->insert_id;
};
$video_type = $make_type( 'browser-editor-video', 'singular', 'video' );
$unit_type  = $make_type( 'browser-editor-unit', 'unit', 'video' );
$aux_type   = $make_type( 'browser-editor-auxiliary', 'auxiliary', 'document' );
$root_type  = $make_type(
	'browser-editor-container',
	'container',
	'video',
	array(
		'allowed_child_types'     => array( 'browser-editor-unit' ),
		'allowed_auxiliary_types' => array( 'browser-editor-auxiliary' ),
		'media_type'              => 'video',
	)
);

$make_item = static function ( string $slug, int $type, int $parent_id = 0 ) use ( $wpdb, $items, $relationships, $admin ): int {
	$timestamp = current_time( 'mysql', true );
	$inserted  = $wpdb->insert(
		$items,
		array(
			'title'            => $slug,
			'slug'             => $slug,
			'author_id'        => $admin->ID,
			'parent_id'        => $parent_id,
			'status'           => 'draft',
			'visibility'       => 'private',
			'access_level'     => 'default',
			'language_code'    => 'en',
			'content_revision' => 1,
			'extra_data'       => '{}',
			'date_created'     => $timestamp,
			'date_modified'    => $timestamp,
		)
	);
	if ( 1 !== $inserted ) {
		throw new RuntimeException( 'Could not create a private synthetic editor item.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( 1 !== $wpdb->insert(
		$relationships,
		array(
			'item_id' => $id,
			'term_id' => $type,
		)
	) ) {
		throw new RuntimeException( 'Could not assign the synthetic editor type.' );
	}
	return $id;
};
$video     = $make_item( 'browser-editor-video-item', $video_type );
$container = $make_item( 'browser-editor-container-item', $root_type );
$unit      = $make_item( 'browser-editor-unit-item', $unit_type, $container );
$auxiliary = $make_item( 'browser-editor-auxiliary-item', $aux_type, $container );
$bare      = $make_item( 'browser-editor-bare-video-item', $video_type );

$make_version = static function ( int $item, array $fields ) use ( $wpdb, $versions ): int {
	$inserted = $wpdb->insert(
		$versions,
		array_merge(
			array(
				'item_id'          => $item,
				'file_type'        => 'youtube',
				'source_type'      => 'youtube',
				'source_value'     => 'fixture1234',
				'version_role'     => 'main',
				'readiness_status' => 'ready',
				'language_code'    => 'en',
				'timeline_group'   => 'original',
				'is_primary'       => 1,
				'provider_managed' => 0,
			),
			$fields
		)
	);
	if ( 1 !== $inserted ) {
		throw new RuntimeException( 'Could not create a synthetic canonical media row.' );
	}
	return (int) $wpdb->insert_id;
};
$fixture      = array(
	'image'     => (int) $image_id,
	'video'     => $video,
	'container' => $container,
	'unit'      => $unit,
	'auxiliary' => $auxiliary,
	'bare'      => $bare,
	'main'      => $make_version( $video, array() ),
	'dub'       => $make_version(
		$video,
		array(
			'version_role'  => 'dub',
			'source_value'  => 'dubvideo123',
			'language_code' => 'fr',
		)
	),
	'history'   => $make_version(
		$video,
		array(
			'readiness_status' => 'superseded',
			'source_value'     => 'history1234',
			'is_primary'       => 2,
		)
	),
	'blocked'   => $make_version(
		$video,
		array(
			'readiness_status' => 'quarantined',
			'source_value'     => 'blocked1234',
			'is_primary'       => 3,
		)
	),
	'unit_main' => $make_version( $unit, array() ),
	'unit_dub'  => $make_version(
		$unit,
		array(
			'version_role'  => 'dub',
			'source_value'  => 'dubvideo123',
			'language_code' => 'fr',
		)
	),
	'aux_main'  => $make_version(
		$auxiliary,
		array(
			'file_type'    => 'pdf',
			'source_type'  => 'url',
			'source_value' => 'https://example.invalid/editor-original.pdf',
		)
	),
	'aux_kept'  => $make_version(
		$auxiliary,
		array(
			'file_type'    => 'pdf',
			'source_type'  => 'url',
			'source_value' => 'https://example.invalid/editor-transcript.pdf',
			'version_role' => 'transcript',
			'is_primary'   => 0,
		)
	),
);
foreach ( array( 'partial', 'response', 'update_lost' ) as $recovery_mode ) {
	$fixture[ 'recovery_' . $recovery_mode ]           = $make_item( 'browser-editor-recovery-' . $recovery_mode, $video_type );
	$fixture[ 'recovery_' . $recovery_mode . '_main' ] = $make_version( $fixture[ 'recovery_' . $recovery_mode ], array( 'source_value' => 'recover1234' ) );
}
foreach (
	array(
		$video => 'fixture1234',
		$unit  => 'fixture1234',
		$bare  => 'barevideo12',
	) as $item_id => $alias
) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Synthetic historical state for actual browser retirement/refusal.
	if ( 1 !== $wpdb->update( $items, array( 'youtube_id' => $alias ), array( 'id' => $item_id ) ) ) {
		throw new RuntimeException( 'Could not seed the private historical editor identity.' );
	}
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Retain exact synthetic refusal preimage outside browser responses.
$bare_preimage = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $bare ), ARRAY_A );
if ( ! is_array( $bare_preimage ) || '' !== $wpdb->last_error || ! add_option( 'free_library_browser_editor_bare_preimage', $bare_preimage, '', false ) ) {
	throw new RuntimeException( 'Could not retain the private refused-save preimage.' );
}
if ( ! add_option( 'free_library_browser_editor_fixture', $fixture, '', false ) ) {
	throw new RuntimeException( 'The synthetic editor fixture already exists.' );
}
if ( ! preg_match( '/^fl_rehearsal_[a-f0-9]{8}$/D', DB_NAME ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'The recovery fault installation requires the owned loopback database.' );
}
$mu_directory = WP_CONTENT_DIR . '/mu-plugins';
if ( ! wp_mkdir_p( $mu_directory )
	|| file_exists( $mu_directory . '/fl-editor-save-recovery.php' )
	|| ! copy( __DIR__ . '/save-recovery-io-guard.php', $mu_directory . '/fl-editor-save-recovery.php' )
) {
	throw new RuntimeException( 'Could not install the private save-recovery guard.' );
}
free_library_bump_public_cache_version();
WP_CLI::success( 'Private synthetic canonical editor fixture prepared.' );
