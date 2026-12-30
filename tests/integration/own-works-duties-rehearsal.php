<?php
/**
 * Whoever keeps books of their own can still look after them, and librarians after everybody's, on a real WordPress and
 * MariaDB (ADR-0226). Run by run-invitations-rehearsal.sh, after the rehearsal that installs the site.
 *
 * The rule hides what others keep. Where it is asked with too little, it hides too much, and a refusal looks like any
 * other. So each piece of work is done twice, without the switch and with it, and has to end the same.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	$_SERVER['HTTP_HOST']       = 'wordpress';
	$_SERVER['REQUEST_URI']     = '/';
	$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
	require '/var/www/html/wp-load.php';
}

/** Stop with one message when a condition does not hold. */
function duties_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** Write one row and answer its number. */
function duties_row( string $table, array $row ): int {
	global $wpdb;
	duties_assert( 1 === $wpdb->insert( Free_Library_Database::instance()->get_table_name( $table ), $row ), "a row in {$table}: {$wpdb->last_error}" );
	return (int) $wpdb->insert_id;
}

/** Ask one route as somebody, and answer the status with the refusal's code. */
function duties_ask( int $who, string $method, string $route, array $params = array() ): array {
	wp_set_current_user( $who );
	$request = new WP_REST_Request( $method, '/free-library/v1' . $route );
	if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );
	} else {
		$request->set_query_params( $params );
	}
	$answer = rest_do_request( $request );
	$data   = json_decode( (string) wp_json_encode( $answer->get_data() ), true );
	return array( $answer->get_status() . ( $answer->get_status() >= 400 ? ' ' . ( $data['code'] ?? '' ) : '' ), $data );
}

require_once ABSPATH . 'wp-admin/includes/user.php';
$run     = substr( md5( (string) wp_rand() ), 0, 8 );
$people  = array();
foreach ( array( 'administrator', 'editor', 'contributor' ) as $role ) {
	$people[ $role ] = wp_insert_user( array( 'user_login' => "duty-{$role}-{$run}", 'user_pass' => wp_generate_password( 24 ), 'role' => $role, 'display_name' => "Duty {$role}" ) );
	duties_assert( is_int( $people[ $role ] ), "an account for the {$role}" );
}
$before     = get_option( 'free_library_own_works', '' );
$translated = get_option( 'free_library_localization_enabled', '' );
update_option( 'free_library_localization_enabled', '1' );
$type   = (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT term_id FROM %i WHERE taxonomy = 'type' AND slug = 'book' LIMIT 1", Free_Library_Database::instance()->get_table_name( 'terms' ) ) );

/** A work of somebody, new for each piece of work. */
$work = static function ( int $owner, string $visibility, array $more = array() ) use ( $run, $type ): int {
	static $count = 0;
	++$count;
	$id = duties_row( 'items', $more + array( 'title' => "Duty {$run} {$count}", 'slug' => "duty-{$run}-{$count}", 'status' => 'publish', 'visibility' => $visibility, 'author_id' => $owner, 'date_created' => current_time( 'mysql' ), 'date_modified' => current_time( 'mysql' ) ) );
	if ( $type > 0 ) {
		duties_row( 'term_relationships', array( 'item_id' => $id, 'term_id' => $type ) );
	}
	return $id;
};
$shelf = static fn( int $owner, string $visibility ): int => duties_row( 'collections', array( 'title' => "Duty shelf {$run}", 'slug' => "duty-shelf-{$run}-" . wp_rand(), 'visibility' => $visibility, 'author_id' => $owner, 'date_created' => current_time( 'mysql' ) ) );

/** Every piece of work, done as one person with works of one kind. */
$author = duties_row( 'authors', array( 'name' => "Duty Author {$run}", 'slug' => "duty-author-{$run}" ) );
$duties = static function ( int $who, string $visibility ) use ( $work, $shelf, $author ): array {
	$done    = array();
	$new     = static fn( array $more = array() ): int => $work( $who, $visibility, $more );
	$changed = static fn( int $id ): int => (int) ( duties_ask( $who, 'GET', "/items/{$id}", array( 'context' => 'edit' ) )[1]['content_revision'] ?? 0 );

	$id = $new();
	$done['read it']             = duties_ask( $who, 'GET', "/items/{$id}" )[0];
	$done['read it to edit']     = duties_ask( $who, 'GET', "/items/{$id}", array( 'context' => 'edit' ) )[0];
	$done['change its title']    = duties_ask( $who, 'PATCH', "/items/{$id}", array( 'title' => 'Another title', 'expected_revision' => $changed( $id ) ) )[0];
	$done['its authors']         = duties_ask( $who, 'POST', "/items/{$id}/relations", array( 'expected_revision' => $changed( $id ), 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => $author ) ) ) )[0];
	$done['save the whole form'] = duties_ask( $who, 'PUT', "/items/{$id}", array( 'title' => 'By the form', 'description' => 'Text.', 'status' => 'publish' ) )[0];
	$done['details and cover']   = duties_ask( $who, 'GET', "/items/{$id}/details" )[0];
	$done['its files']           = duties_ask( $who, 'POST', "/items/{$id}/files/trash", array( 'version_id' => 999999999, 'expected_revision' => $changed( $id ), 'idempotency_key' => wp_generate_uuid4() ) )[0];
	$done['its translations']    = duties_ask( $who, 'GET', "/items/{$id}/localizations" )[0];
	$done['its links']           = duties_ask( $who, 'POST', "/items/{$id}/share", array( 'action' => 'nonsense' ) )[0];
	$part                        = $new( array( 'parent_id' => $id ) );
	$done['the order of parts']  = duties_ask( $who, 'POST', '/items/reorder', array( 'items' => array( array( 'id' => $part, 'menu_order' => 2 ) ) ) )[0];
	$own                         = $shelf( $who, 'private' );
	$done['put it on a shelf']   = duties_ask( $who, 'PATCH', "/collections/{$own}/items", array( 'add_item_ids' => array( $id ), 'remove_item_ids' => array() ) )[0];
	$done['take it off']         = duties_ask( $who, 'PATCH', "/collections/{$own}/items", array( 'add_item_ids' => array(), 'remove_item_ids' => array( $id ) ) )[0];
	$done['name the shelf']      = duties_ask( $who, 'PUT', "/collections/{$own}", array( 'title' => 'Another name' ) )[0];
	$done['delete the shelf']    = duties_ask( $who, 'DELETE', "/collections/{$own}" )[0];
	$done['delete the part']     = duties_ask( $who, 'DELETE', "/items/{$part}" )[0];
	$done['delete it']           = duties_ask( $who, 'DELETE', "/items/{$id}" )[0];
	return $done;
};

$told = 0;
$bad  = array();
foreach ( array(
	array( 'contributor', 'private', 'a contributor with a private work of their own' ),
	array( 'editor', 'private', 'a librarian with a private work of their own' ),
	array( 'editor', 'public', 'a librarian with a work for everybody' ),
	array( 'administrator', 'public', 'an administrator with a work for everybody' ),
) as list( $role, $visibility, $words ) ) {
	$with = array();
	foreach ( array( '', 'on' ) as $switch ) {
		update_option( 'free_library_own_works', $switch );
		$with[ $switch ] = $duties( $people[ $role ], $visibility );
	}
	foreach ( $with[''] as $duty => $want ) {
		++$told;
		if ( $want !== $with['on'][ $duty ] ) {
			$bad[] = "{$words}: {$duty}: {$want} without the switch, {$with['on'][ $duty ]} with it";
		}
	}
	// Work that is refused both times would say nothing. There is no such file, and parts are put in order by librarians.
	$refused = array( 'its files' => '404 library_version_not_found' ) + ( 'contributor' === $role ? array( 'the order of parts' => '403 rest_forbidden' ) : array() );
	foreach ( $with[''] as $duty => $answer ) {
		duties_assert( isset( $refused[ $duty ] ) ? $refused[ $duty ] === $answer : str_starts_with( $answer, '2' ), "{$words} can do this without the switch: {$duty}: {$answer}" );
	}
}

// Everybody's works are looked after by librarians, whoever added them.
update_option( 'free_library_own_works', 'on' );
$others = $work( $people['contributor'], 'public' );
duties_assert( str_starts_with( duties_ask( $people['editor'], 'DELETE', "/items/{$others}" )[0], '2' ), 'a librarian deletes a work for everybody that a contributor added' );
$kept = $work( $people['contributor'], 'private' );
foreach ( array( 'editor', 'administrator' ) as $role ) {
	duties_assert( str_starts_with( duties_ask( $people[ $role ], 'DELETE', "/items/{$kept}" )[0], '40' ), "what somebody keeps is not deleted by the {$role}" );
}

update_option( 'free_library_own_works', $before );
update_option( 'free_library_localization_enabled', $translated );
global $wpdb;
$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE slug LIKE %s', Free_Library_Database::instance()->get_table_name( 'items' ), "duty-{$run}-%" ) );
foreach ( $ids as $id ) {
	$wpdb->delete( Free_Library_Database::instance()->get_table_name( 'items' ), array( 'id' => (int) $id ) );
	$wpdb->delete( Free_Library_Database::instance()->get_table_name( 'term_relationships' ), array( 'item_id' => (int) $id ) );
}
foreach ( $people as $account ) {
	wp_delete_user( $account );
}
duties_assert( array() === $bad, "the switch takes nothing from those who look after works:\n" . implode( "\n", $bad ) );
echo "Duties: {$told} pieces of work end the same with books of one's own as without.\nDuties rehearsal passed.\n";
