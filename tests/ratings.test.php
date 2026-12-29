<?php
/** What a person thinks of a work: kept for that person alone, and on where a library is somebody's own. */
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['options'] = array();
$GLOBALS['meta']    = array();
$GLOBALS['site']    = 0;
$GLOBALS['wpdb']    = (object) array( 'usermeta' => 'wp_usermeta' );

function is_multisite() {
	return $GLOBALS['site'] > 0;
}
function is_main_site() {
	return $GLOBALS['site'] < 2;
}
function get_current_blog_id() {
	return $GLOBALS['site'];
}
function get_option( $name, $fallback = false ) {
	return $GLOBALS['options'][ $name ] ?? $fallback;
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}
function get_user_meta( $user, $key = '', $single = false ) {
	$all = $GLOBALS['meta'][ $user ] ?? array();
	if ( '' === $key ) {
		return array_map( static fn( $value ) => array( $value ), $all );
	}
	return $all[ $key ] ?? ( $single ? '' : array() );
}
function update_user_meta( $user, $key, $value ) {
	$GLOBALS['meta'][ $user ][ $key ] = $value;
	return true;
}
function delete_user_meta( $user, $key ) {
	unset( $GLOBALS['meta'][ $user ][ $key ] );
	return true;
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-ratings.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-recommendations.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-settings-service.php';

$checks = 0;
function check( $condition, $message ) {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
/** A library of this kind that these people see. */
function library( ?string $kind, string $seen_by ): void {
	$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => $seen_by );
	if ( null !== $kind ) {
		$GLOBALS['options'][ Free_Library_Installation_Context::OPTION_NAME ] = array(
			'schema_version'        => Free_Library_Installation_Context::SCHEMA_VERSION,
			'setup_status'          => 'configured',
			'compatibility_profile' => 'neutral',
			'identity'              => array(
				'kind' => $kind,
				'name' => 'Books',
				'slug' => 'books',
			),
		);
	}
}

// Until somebody chooses, one's own closed library has ratings and no recommendations, and every other the reverse.
foreach ( array(
	array( 'personal', 'members_only', true ),
	array( 'personal', 'public', false ),
	array( 'organization', 'members_only', false ),
	array( null, 'members_only', false ),
) as list( $kind, $seen_by, $own ) ) {
	library( $kind, $seen_by );
	$name = ( $kind ?? 'a library from before the setup' ) . ', ' . $seen_by;
	check( Free_Library_Installation_Context::is_for_own_use() === $own, "whose library it is: {$name}" );
	check( Free_Library_Ratings::are_used() === $own, "ratings: {$name}" );
	check( Free_Library_Recommendations::are_used() === ! $own, "recommendations: {$name}" );
	check( Free_Library_Settings_Service::catalogue_paging() === ( $own ? 'scroll' : 'pages' ), "long lists: {$name}" );
	$GLOBALS['options']['free_library_personal_ratings']                      = $own ? 'off' : 'on';
	$GLOBALS['options'][ Free_Library_Recommendations::OPTION_NAME ]          = array( 'used' => $own );
	$GLOBALS['options']['free_library_catalogue_paging']                      = $own ? 'pages' : 'scroll';
	check( Free_Library_Settings_Service::catalogue_paging() === ( $own ? 'pages' : 'scroll' ), "what somebody chose counts for long lists: {$name}" );
	check( Free_Library_Ratings::are_used() === ! $own, "what somebody chose counts for ratings: {$name}" );
	check( Free_Library_Recommendations::are_used() === $own, "what somebody chose counts for recommendations: {$name}" );
}

// Stars are kept by person and work.
check( Free_Library_Ratings::set( 7, 12, 4 ) && Free_Library_Ratings::set( 7, 3, 5 ) && Free_Library_Ratings::set( 8, 12, 1 ), 'stars are kept' );
check( array( 3 => 5, 12 => 4 ) === Free_Library_Ratings::of( 7 ) && array( 12 => 1 ) === Free_Library_Ratings::of( 8 ), 'everybody has their own' );
check( Free_Library_Ratings::set( 7, 12, 2 ) && 2 === Free_Library_Ratings::of( 7 )[12], 'they can be changed' );
check( Free_Library_Ratings::set( 7, 12, 0 ) && array( 3 => 5 ) === Free_Library_Ratings::of( 7 ), 'and taken away' );
check( Free_Library_Ratings::set( 7, 99, 0 ), 'taking away what is not there is no failure' );
foreach ( array( array( 0, 12, 3 ), array( 7, 0, 3 ), array( 7, 12, 6 ), array( 7, 12, -1 ) ) as list( $user, $item, $stars ) ) {
	check( ! Free_Library_Ratings::set( $user, $item, $stars ), 'neither nobody, nor no work, nor six stars' );
}
$GLOBALS['meta'][7]['_free_library_bookmarks'] = array( 3 );
$GLOBALS['meta'][7]['_free_library_rating_4']  = '9';
$GLOBALS['meta'][7]['_free_library_rating_x']  = '3';
check( array( 3 => 5 ) === Free_Library_Ratings::of( 7 ), 'what is no rating is not read as one' );
check( array() === Free_Library_Ratings::of( 0 ), 'nobody has rated nothing' );
check( 1 === Free_Library_Ratings::erase( 7 ) && array() === Free_Library_Ratings::of( 7 ) && array( 12 => 1 ) === Free_Library_Ratings::of( 8 ), 'one person is forgotten, not the others' );
check( array( 3 ) === $GLOBALS['meta'][7]['_free_library_bookmarks'], 'and saved books stay' );

// The sites of a network share their people. The same number is another work on each.
Free_Library_Ratings::set( 7, 42, 5 );
$GLOBALS['site'] = 1;
check( array( 42 => 5 ) === Free_Library_Ratings::of( 7 ), 'the first site goes on with what a single one had' );
$GLOBALS['site'] = 3;
check( array() === Free_Library_Ratings::of( 7 ) && Free_Library_Ratings::set( 7, 42, 2 ), 'another site knows nothing of it' );
check( array( 42 => 2 ) === Free_Library_Ratings::of( 7 ) && str_contains( Free_Library_Ratings::select_sql( 7 ), "'_free_library_rating_3_'" ), 'and has its own' );
$GLOBALS['site'] = 1;
check( array( 42 => 5 ) === Free_Library_Ratings::of( 7 ), 'neither touches the other' );
$GLOBALS['site'] = 0;

$sql = Free_Library_Ratings::select_sql( 7 );
check( str_contains( $sql, 'user_id = 7 ' ) && str_ends_with( $sql, ' AS my_rating' ) && ! str_contains( $sql, '%' ), 'the list is sorted by the stars of one person' );

echo "Ratings: {$checks} checks passed.\n";
