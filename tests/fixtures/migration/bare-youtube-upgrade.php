<?php
/**
 * Bare-only YouTube upgrade, replay and restore proof in disposable WordPress.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Uncached native preimages, immutable receipts and persisted readback are the disposable acceptance evidence.
// phpcs:disable WordPress.WP.AlternativeFunctions -- Exact private native file modes and held manifest bytes must be proved rather than abstracted through WP_Filesystem.
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'This fixture requires disposable WP-CLI.' );
}

global $wpdb;
$youtube_upgrade_phase = getenv( 'FL_BARE_YOUTUBE_PHASE' );
$option                = 'free_library_rehearsal_bare_youtube';
$database              = Free_Library_Database::instance();
$items                 = $database->get_table_name( 'items' );
$versions              = $database->get_table_name( 'item_versions' );
$assert                = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
};

if ( 'setup' === $youtube_upgrade_phase ) {
	$main = $wpdb->get_row(
		$wpdb->prepare( 'SELECT id, item_id, author_id, source_type, source_value FROM %i WHERE source_type = %s ORDER BY id ASC LIMIT 1', $versions, 'youtube' ),
		ARRAY_A
	);
	$assert( is_array( $main ) && '' === $wpdb->last_error, 'The existing matching synthetic version is absent.' );
	$inserted = $wpdb->insert(
		$items,
		array(
			'slug'             => 'synthetic-bare-youtube-item',
			'title'            => 'Synthetic bare-only legacy video',
			'author_id'        => 0,
			'status'           => 'draft',
			'visibility'       => 'private',
			'access_level'     => 'default',
			'book_language'    => 'English',
			'youtube_id'       => 'barevid1234',
			'content_revision' => 1,
			'date_created'     => '2020-02-01 00:00:00',
			'date_modified'    => '2020-02-01 00:00:00',
		)
	);
	$assert( 1 === $inserted, 'The bare-only synthetic item could not be seeded.' );
	$bare_id = (int) $wpdb->insert_id;
	$bare    = $wpdb->get_row( $wpdb->prepare( 'SELECT id, slug, title, author_id, status, visibility, access_level, book_language, youtube_id, content_revision, date_created, date_modified FROM %i WHERE id = %d', $items, $bare_id ), ARRAY_A );
	$assert( is_array( $bare ) && '' === $wpdb->last_error, 'The bare-only item preimage could not be read.' );
	$assert(
		add_option(
			$option,
			array(
				'bare_id'      => $bare_id,
				'bare_item'    => $bare,
				'main_version' => $main,
			),
			'',
			false
		),
		'The synthetic upgrade preimage already exists.'
	);
	$youtube_upgrade_phase = 'assert-legacy';
}

$snapshot = get_option( $option );
if ( ! is_array( $snapshot ) || ! is_int( $snapshot['bare_id'] ?? null ) || $snapshot['bare_id'] < 1 ) {
	throw new RuntimeException( 'The synthetic upgrade preimage is malformed.' );
}
$bare_id = $snapshot['bare_id'];
$bare    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $bare_id ), ARRAY_A );
$assert( is_array( $bare ) && '' === $wpdb->last_error, 'The selected item read is unavailable.' );
$main = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $snapshot['main_version']['id'] ), ARRAY_A );
$assert( is_array( $main ) && '' === $wpdb->last_error, 'The retained version read is unavailable.' );
foreach ( $snapshot['main_version'] as $key => $value ) {
	$assert( $main[ $key ] === $value, 'The retained canonical identity or ownership changed.' );
}
$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $versions, $bare_id ) );
$assert( '' === $wpdb->last_error && null !== $count, 'The bare-only version census is unavailable.' );
$persist              = static function () use ( $option, &$snapshot, $assert ): void {
	$assert( update_option( $option, $snapshot, false ), 'The synthetic proof could not be recorded.' );
};
$receipts             = static function () use ( $wpdb, $assert ): array {
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value, autoload FROM %i WHERE option_name LIKE %s OR option_name LIKE %s ORDER BY option_name', $wpdb->options, $wpdb->esc_like( 'free_library_youtube_conversion_receipt_v1_' ) . '%', $wpdb->esc_like( 'free_library_youtube_conversion_restore_v1_' ) . '%' ), ARRAY_A );
	$assert( is_array( $rows ) && '' === $wpdb->last_error, 'The immutable receipt census is unavailable.' );
	return $rows;
};
$assert_original_item = static function () use ( $bare, $snapshot, $assert ): void {
	foreach ( $snapshot['bare_item'] as $key => $value ) {
		$assert( $bare[ $key ] === $value, 'Unreviewed normalization changed the bare identity, content or revision.' );
	}
};

if ( 'assert-legacy' === $youtube_upgrade_phase || 'prepare-plan' === $youtube_upgrade_phase ) {
	$assert_original_item();
	$assert( 0 === (int) $count && ! isset( $snapshot['converted_version'] ), 'The original bare-only state was not retained or restored.' );
	$assert( '1.6.9' === get_option( 'free_library_version' ) && 'yes' === get_option( 'free_library_localization_migration_pending' ), 'Unreviewed YouTube debt promoted upgrade readiness.' );
	if ( 'prepare-plan' === $youtube_upgrade_phase ) {
		$assert( ! file_exists( '/private-youtube/review' ) && mkdir( '/private-youtube/review', 0700 ), 'The private synthetic review directory is unavailable.' );
		$snapshot['reviewed_item']      = $bare;
		$snapshot['reviewed_main']      = $main;
		$snapshot['reviewed_main_item'] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $main['item_id'] ), ARRAY_A );
		$assert( is_array( $snapshot['reviewed_main_item'] ) && '' === $wpdb->last_error && array() === $receipts(), 'The selected retained item or clean receipt preimage is unavailable.' );
		$persist();
	}
} elseif ( 'assert-plan' === $youtube_upgrade_phase ) {
	$reviewed_manifest_path = '/private-youtube/review/selection.json';
	$assert( 0600 === ( fileperms( $reviewed_manifest_path ) & 07777 ) && 0700 === ( fileperms( dirname( $reviewed_manifest_path ) ) & 07777 ), 'The reviewed artifact is not private.' );
	$plan = json_decode( file_get_contents( $reviewed_manifest_path ), true, 128, JSON_THROW_ON_ERROR );
	$assert( is_array( $plan ) && 2 === ( $plan['schema_version'] ?? null ) && count( $plan['items'] ?? array() ) === 2, 'The selected manifest is incomplete.' );
	$actions = array_column( $plan['items'], 'action', 'item_id' );
	$assert( 'backfill_and_retire' === ( $actions[ $bare_id ] ?? null ) && 'retire' === ( $actions[ (int) $main['item_id'] ] ?? null ), 'The reviewed manifest proposes an unexpected mutation.' );
	$snapshot['manifest_sha256'] = hash_file( 'sha256', $reviewed_manifest_path );
	$persist();
} elseif ( 'assert-reviewed-preimage' === $youtube_upgrade_phase ) {
	$assert( $bare === $snapshot['reviewed_item'] && $main === $snapshot['reviewed_main'] && 0 === (int) $count && array() === $receipts(), 'Rejected CLI arguments mutated the selected preimage.' );
} elseif ( in_array( $youtube_upgrade_phase, array( 'capture-converted', 'assert-replayed', 'capture-restored', 'assert-inverse-replayed', 'prepare-reapply', 'capture-reapplied' ), true ) ) {
	$restored                     = in_array( $youtube_upgrade_phase, array( 'capture-restored', 'assert-inverse-replayed', 'prepare-reapply' ), true );
	$expected_revision            = 'capture-reapplied' === $youtube_upgrade_phase ? 4 : ( $restored ? 3 : 2 );
	$expected                     = $snapshot['reviewed_item'];
	$expected['content_revision'] = (string) $expected_revision;
	$expected['date_modified']    = $bare['date_modified'];
	$expected['youtube_id']       = $restored ? $snapshot['reviewed_item']['youtube_id'] : null;
	$assert( $bare === $expected && preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $bare['date_modified'] ) === 1, 'Selected conversion changed facts outside the monotonic revision/date projection.' );
	$main_item                         = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $main['item_id'] ), ARRAY_A );
	$expected_main                     = $snapshot['reviewed_main_item'];
	$expected_main['youtube_id']       = $restored ? $snapshot['reviewed_main_item']['youtube_id'] : null;
	$expected_main['content_revision'] = (string) ( (int) $snapshot['reviewed_main_item']['content_revision'] + $expected_revision - 1 );
	$expected_main['date_modified']    = $main_item['date_modified'];
	$assert( '' === $wpdb->last_error && $main === $snapshot['reviewed_main'] && $main_item === $expected_main, 'Selected conversion changed canonical media or facts outside the monotonic alias retirement.' );
	$assert( hash_file( 'sha256', '/private-youtube/review/selection.json' ) === $snapshot['manifest_sha256'], 'The original reviewed manifest changed.' );
	if ( $restored ) {
		$assert( 0 === (int) $count, 'The inverse left an attachment behind.' );
		if ( 'capture-restored' === $youtube_upgrade_phase ) {
			$snapshot['restored_item']      = $bare;
			$snapshot['restored_main_item'] = $main_item;
			$snapshot['restored_receipts']  = $receipts();
			$assert( 2 === count( $snapshot['restored_receipts'] ), 'The inverse did not retain two immutable receipts.' );
			foreach ( $snapshot['converted_receipts'] as $receipt ) {
				$assert( in_array( $receipt, $snapshot['restored_receipts'], true ), 'The inverse rewrote its apply receipt.' );
			}
			$persist();
		} else {
			$assert( $bare === $snapshot['restored_item'] && $main_item === $snapshot['restored_main_item'] && $receipts() === $snapshot['restored_receipts'], 'The inverse replay changed its item or immutable receipts.' );
		}
	} else {
		$assert( 1 === (int) $count, 'Conversion must create exactly one canonical version.' );
		$converted = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d', $versions, $bare_id ), ARRAY_A );
		$assert( is_array( $converted ) && '' === $wpdb->last_error, 'The converted attachment is unavailable.' );
		$assert( 'youtube' === $converted['source_type'] && 'barevid1234' === $converted['source_value'] && 'main' === $converted['version_role'] && 'ready' === $converted['readiness_status'] && 1 === (int) $converted['is_primary'] && 0 === (int) $converted['author_id'] && 0 === (int) $converted['provider_managed'] && null === $converted['source_version_id'], 'Conversion changed source identity or standalone attachment defaults.' );
		if ( 'capture-converted' === $youtube_upgrade_phase ) {
			$snapshot['converted_item']      = $bare;
			$snapshot['converted_main_item'] = $main_item;
			$snapshot['converted_version']   = $converted;
			$snapshot['converted_receipts']  = $receipts();
			$assert( 1 === count( $snapshot['converted_receipts'] ), 'The selected apply did not insert one immutable receipt.' );
			$persist();
		} elseif ( 'assert-replayed' === $youtube_upgrade_phase ) {
			$assert( $bare === $snapshot['converted_item'] && $main_item === $snapshot['converted_main_item'] && $converted === $snapshot['converted_version'] && $receipts() === $snapshot['converted_receipts'], 'Apply replay changed or duplicated canonical state or receipt bytes.' );
		} else {
			$assert( 3 === count( $receipts() ) && $converted['id'] !== $snapshot['converted_version']['id'], 'The fresh reviewed reapply reused a retired attachment or receipt.' );
		}
	}
} else {
	throw new InvalidArgumentException( 'Unknown bare-only upgrade fixture phase.' );
}

WP_CLI::success( 'Synthetic reviewed YouTube upgrade phase passed.' );
