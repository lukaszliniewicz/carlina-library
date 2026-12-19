<?php
/**
 * Disposable before-activation fixture phases for the packaged matrix.
 *
 * This file is deliberately small and finite.  It is invoked by WP-CLI only
 * after WordPress has been installed and before the Library archive is
 * activated for the legacy/recovery rows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function free_library_matrix_fixture_fail( $message ) {
	fwrite( STDERR, "matrix fixture failed: {$message}\n" );
	exit( 1 );
}

$phase = getenv( 'FL_MATRIX_PHASE' );
if ( ! in_array( $phase, array( 'legacy_seed', 'ready_missing_items_seed' ), true ) ) {
	free_library_matrix_fixture_fail( 'unknown or missing fixture phase' );
}

global $wpdb;

if ( 'legacy_seed' === $phase ) {
	$option_name = 'free_library_matrix_legacy_sentinel';
	if ( null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option_name ) ) ) {
		free_library_matrix_fixture_fail( 'legacy sentinel already exists' );
	}

	$inserted = $wpdb->insert(
		$wpdb->options,
		array(
			'option_name'  => $option_name,
			'option_value' => 'packaged-matrix-legacy',
			'autoload'     => 'no',
		),
		array( '%s', '%s', '%s' )
	);
	if ( 1 !== $inserted ) {
		free_library_matrix_fixture_fail( 'could not persist legacy sentinel' );
	}

	printf( "legacy fixture phase seeded %s.\n", $option_name );
	return;
}

$marker_name = 'free_library_installation_lifecycle';
$items_table = $wpdb->prefix . 'free_library_items';
$items_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $items_table ) ) );
if ( $items_table === $items_exists ) {
	free_library_matrix_fixture_fail( 'ready-recovery fixture requires the items table to be absent' );
}
if ( null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $marker_name ) ) ) {
	free_library_matrix_fixture_fail( 'ready lifecycle marker already exists' );
}

$marker = array(
	'schema_version'   => 1,
	'origin'           => 'fresh_post_p2_06b',
	'bootstrap_status' => 'ready',
);
$inserted = $wpdb->insert(
	$wpdb->options,
	array(
		'option_name'  => $marker_name,
		'option_value' => serialize( $marker ),
		'autoload'     => 'no',
	),
	array( '%s', '%s', '%s' )
);
if ( 1 !== $inserted ) {
	free_library_matrix_fixture_fail( 'could not persist ready lifecycle marker' );
}

if ( function_exists( 'wp_cache_delete' ) ) {
	wp_cache_delete( $marker_name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}

printf( "ready-recovery fixture phase seeded a byte-valid ready marker with no items table.\n" );
