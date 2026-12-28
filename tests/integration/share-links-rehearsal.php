<?php
/**
 * Share links on a real WordPress and MariaDB. Run by run-share-links-rehearsal.sh.
 *
 * Without arguments it is the rehearsal; with `install` it sets the site up, in a
 * process of its own because WordPress loads no plugins while it installs. What a
 * visitor gets is asked of the web server over HTTP, headers and caches included.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$installing = 'install' === ( $argv[1] ?? '' );
if ( $installing ) {
	define( 'WP_INSTALLING', true );
} else {
	passthru( PHP_BINARY . ' ' . escapeshellarg( __FILE__ ) . ' install', $installed );
	if ( 0 !== $installed ) {
		exit( 1 );
	}
}
require '/var/www/html/wp-load.php';

/** Stop with one message when a condition does not hold. */
function share_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

if ( $installing ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	// An option the site's approval reads, standing in for a host that approves members.
	wp_mkdir_p( WP_CONTENT_DIR . '/mu-plugins' );
	file_put_contents(
		WP_CONTENT_DIR . '/mu-plugins/rehearsal.php',
		"<?php\nfunction iarf_user_is_approved( \$user ) { return ! in_array( (int) \$user, (array) get_option( 'rehearsal_unapproved', array() ), true ); }\n"
	);
	wp_install( 'Share links rehearsal', 'rehearsal_admin', 'admin@example.invalid', false, '', wp_generate_password( 32 ) );
	share_assert( null === activate_plugin( 'free-library/free-library.php' ), 'the plugin is activated' );
	exit;
}

/** Dispatch a member's request inside WordPress. */
function share_call( int $user, string $method, string $route, array $params = array() ): array {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, '/free-library/v1' . $route );
	if ( 'POST' === $method ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $params ) );
	} else {
		$request->set_query_params( $params );
	}
	$response = rest_do_request( $request );
	wp_set_current_user( 0 );
	return array( $response->get_status(), rest_get_server()->response_to_data( $response, false ) );
}

function share_ok( int $user, string $method, string $route, array $params = array(), int $expected = 200 ): array {
	list( $status, $data ) = share_call( $user, $method, $route, $params );
	share_assert( $expected === $status, "{$method} {$route}: {$status} " . wp_json_encode( $data ) );
	return (array) $data;
}

/** A visitor's request over HTTP. */
function share_http( string $url, string $token = '' ): array {
	$context = stream_context_create(
		array(
			'http' => array(
				'header'          => '' === $token ? '' : "X-Free-Library-Share-Token: {$token}\r\n",
				'ignore_errors'   => true,
				'follow_location' => 0,
				'timeout'         => 60,
			),
		)
	);
	$body    = file_get_contents( $url, false, $context );
	share_assert( false !== $body && isset( $http_response_header[0] ), "no answer from {$url}" );
	$headers = array();
	foreach ( $http_response_header as $line ) {
		$pair = explode( ':', $line, 2 );
		if ( 2 === count( $pair ) ) {
			$headers[ strtolower( $pair[0] ) ] = trim( $pair[1] );
		}
	}
	return array(
		'status'  => (int) substr( $http_response_header[0], 9, 3 ),
		'headers' => $headers,
		'body'    => $body,
		'data'    => json_decode( $body, true ),
	);
}

function share_url( string $route, array $query = array() ): string {
	return add_query_arg( array_map( 'rawurlencode', $query ), 'http://wordpress/?rest_route=/free-library/v1' . $route );
}

wp_set_current_user( 0 );
do_action( 'rest_api_init' );
global $wpdb;
$table = "{$wpdb->prefix}free_library_share_links";
$items = "{$wpdb->prefix}free_library_items";
share_assert( $table === $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ), 'activation makes the table' );

$admin  = 1;
$author = wp_insert_user( array( 'user_login' => 'author', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'author@example.invalid', 'role' => 'author' ) );
$other  = wp_insert_user( array( 'user_login' => 'other', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'other@example.invalid', 'role' => 'subscriber' ) );
$editor = wp_insert_user( array( 'user_login' => 'second', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'second@example.invalid', 'role' => 'editor' ) );
update_option( 'rehearsal_unapproved', array() );

$uploads = wp_upload_dir()['basedir'] . '/free-library/share';
wp_mkdir_p( $uploads );
file_put_contents( $uploads . '/book.pdf', "%PDF-1.4\n% rehearsal\n%%EOF\n" );
file_put_contents( $uploads . '/cover.png', base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );

/** An item with one file and a cover, set up through the item route. */
function share_item( int $by, array $fields, string $title, int $parent = 0 ): array {
	global $wpdb;
	$made = share_call( 1, 'POST', '/items', array( 'title' => $title ) + array( 'status' => 'publish', 'visibility' => 'private', 'item_type' => 'book' ) );
	share_assert( in_array( $made[0], array( 200, 201 ), true ), 'an item is made: ' . wp_json_encode( $made ) );
	$id = (int) $made[1]['id'];
	share_assert( null === $wpdb->get_var( $wpdb->prepare( "SELECT sharing_token FROM {$wpdb->prefix}free_library_items WHERE id = %d", $id ) ), 'a new private item gets no link nobody asked for' );
	$wpdb->update( "{$wpdb->prefix}free_library_items", $fields + array( 'status' => 'publish', 'author_id' => $by, 'parent_id' => $parent, 'thumbnail_path' => 'free-library/share/cover.png' ), array( 'id' => $id ) );
	share_assert( false !== $wpdb->insert( "{$wpdb->prefix}free_library_item_versions", array( 'item_id' => $id, 'author_id' => $by, 'file_type' => 'pdf', 'source_type' => 'local_file', 'source_value' => 'free-library/share/book.pdf', 'original_filename' => 'book.pdf', 'is_primary' => 1, 'date_created' => current_time( 'mysql' ) ) ), 'a file is added' );
	return array(
		'id'      => $id,
		'version' => (int) $wpdb->insert_id,
		'slug'    => (string) $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->prefix}free_library_items WHERE id = %d", $id ) ),
		'title'   => $title,
	);
}

$targets = array(
	'private' => share_item( $author, array(), 'Zephyr private' ),
	'members' => share_item( $author, array( 'visibility' => 'public', 'access_level' => 'members_only' ), 'Zephyr members' ),
	'draft'   => share_item( $author, array( 'status' => 'draft' ), 'Zephyr draft' ),
);
$targets['part'] = share_item( $author, array(), 'Zephyr part', $targets['private']['id'] );
$another         = share_item( $author, array(), 'Zephyr another' );
$earlier         = str_repeat( 'e', 32 );
$wpdb->update( $items, array( 'sharing_token' => $earlier ), array( 'id' => $targets['private']['id'] ) );

// Without a page to open, no link is made.
list( $status, $data ) = share_call( $author, 'POST', '/share-links', array( 'type' => 'item', 'id' => $targets['private']['id'] ) );
share_assert( 409 === $status && 'share_link_no_page' === $data['code'], 'a link needs a page: ' . wp_json_encode( $data ) );
const SHARE_PAGE = 'http://wordpress/index.php/library/shared/';
update_option( 'permalink_structure', '/index.php/%postname%/' );
$GLOBALS['wp_rewrite']->init();
update_option( 'free_library_page_id', wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'library', 'post_title' => 'Library', 'post_content' => '[free_library]' ) ) );
Free_Library_Router::instance()->init_rewrite();
flush_rewrite_rules( false );
$page = share_http( SHARE_PAGE );
share_assert( 200 === $page['status'] && str_contains( $page['body'], 'data-free-library-route="shared"' ), 'the page of the links is there: ' . $page['status'] );
share_assert( 'no-referrer' === ( $page['headers']['referrer-policy'] ?? '' ) && str_contains( $page['headers']['x-robots-tag'] ?? '', 'noindex' ) && str_contains( $page['headers']['cache-control'] ?? '', 'no-cache' ), 'it tells nobody where it was opened and is kept out of indexes' );
share_assert( 200 === share_http( SHARE_PAGE . 'item/anything/' )['status'], 'an address below it is the same page' );

/** Ask for a link and give its token and public identifier. */
function share_make( int $by, string $type, int $id, array $more = array() ): array {
	$made = share_ok( $by, 'POST', '/share-links', array( 'type' => $type, 'id' => $id ) + $more, 201 );
	share_assert( SHARE_PAGE . '#' . $made['token'] === $made['url'], 'the address holds the token after the #: ' . $made['url'] );
	return array( $made['token'], $made['link']['id'] );
}

// One link per target that opens it when it may, by somebody who may make it.
$makers = array( 'private' => $author, 'members' => $editor, 'draft' => $editor, 'part' => $author );
$good   = array();
$ended  = array();
$past   = array();
// A draft gets none; links made while it was published stay with it.
list( $status, $data ) = share_call( $editor, 'POST', '/share-links', array( 'type' => 'item', 'id' => $targets['draft']['id'] ) );
share_assert( 403 === $status && 'share_link_forbidden' === $data['code'], 'a draft is not lent: ' . wp_json_encode( $data ) );
$wpdb->update( $items, array( 'status' => 'publish' ), array( 'id' => $targets['draft']['id'] ) );
foreach ( $targets as $name => $target ) {
	$on           = 'part' === $name ? $targets['private']['id'] : $target['id'];
	$good[ $name ]  = share_make( $makers[ $name ], 'item', $on )[0];
	$ended[ $name ] = share_make( $makers[ $name ], 'item', $on );
	share_ok( $makers[ $name ], 'DELETE', "/share-links/{$ended[$name][1]}" );
	$ended[ $name ] = $ended[ $name ][0];
	$past[ $name ]  = share_make( $makers[ $name ], 'item', $on );
	$wpdb->update( $table, array( 'ends_at' => '2020-01-01 00:00:00' ), array( 'link_uuid' => $past[ $name ][1] ) );
	$past[ $name ] = $past[ $name ][0];
}
$wpdb->update( $items, array( 'status' => 'draft' ), array( 'id' => $targets['draft']['id'] ) );
$other_objects = share_make( $author, 'item', $another['id'] )[0];

/** A collection with its members. */
function share_collection( int $by, string $title, array $members ): int {
	global $wpdb;
	$made = share_call( $by, 'POST', '/collections', array( 'title' => $title, 'visibility' => 'private' ) );
	share_assert( in_array( $made[0], array( 200, 201 ), true ), 'a collection is made: ' . wp_json_encode( $made ) );
	$id = (int) $made[1]['id'];
	share_assert( null === $wpdb->get_var( $wpdb->prepare( "SELECT sharing_token FROM {$wpdb->prefix}free_library_collections WHERE id = %d", $id ) ), 'a new private collection gets no link nobody asked for' );
	foreach ( $members as $member ) {
		$wpdb->insert( "{$wpdb->prefix}free_library_collection_relationships", array( 'collection_id' => $id, 'item_id' => $member ) );
	}
	return $id;
}

$shelf    = share_collection( $author, 'Shelf', array( $targets['private']['id'], $targets['draft']['id'], $targets['members']['id'] ) );
$elsewise = share_collection( $author, 'Elsewhere', array( $another['id'] ) );
$outside  = share_make( $author, 'collection', $elsewise )[0];
$inside   = share_make( $author, 'collection', $shelf )[0];

/** Every route that hands out one item. */
function share_routes( array $target ): array {
	$id      = $target['id'];
	$version = $target['version'];
	return array(
		'item'     => share_url( "/items/{$id}" ),
		'slug'     => share_url( "/items/slug/{$target['slug']}" ),
		'reader'   => share_url( "/reader/versions/{$version}" ),
		'asset'    => share_url( "/reader/assets/{$version}" ),
		'cover'    => share_url( "/media/items/{$id}/cover/thumbnail" ),
		'link'     => share_url( "/downloads/version/{$version}/link" ),
		'download' => share_url( "/downloads/version/{$version}" ),
		'outline'  => share_url( "/items/{$id}/outline" ),
		'contents' => share_url( "/tocs/versions/{$version}" ),
		'comments' => share_url( '/comments', array( 'item_id' => (string) $id ) ),
	);
}

$wrong = array();
/** Ask everything with one token per target and compare with what the table says is open. */
function share_row( string $case, array $targets, array $tokens, array $open ): void {
	global $wrong;
	foreach ( $targets as $name => $target ) {
		$token = $tokens[ $name ] ?? '';
		$is    = in_array( $name, $open, true );
		foreach ( share_routes( $target ) as $route => $url ) {
			$answer = share_http( $url, $token );
			// A fresh download address is for someone signed in, with any token; no link opens comments.
			$expected = $is && 'link' !== $route && ( 'comments' !== $route || 'earlier' === $case );
			if ( ( $answer['status'] < 300 ) !== $expected || $answer['status'] >= 500 ) {
				$wrong[] = "{$case} / {$name} / {$route}: {$answer['status']} " . substr( $answer['body'], 0, 160 );
			}
			if ( str_starts_with( $token, 'fl_' ) && ! str_contains( $answer['headers']['cache-control'] ?? '', 'no-store' ) ) {
				$wrong[] = "{$case} / {$name} / {$route}: may be stored (" . ( $answer['headers']['cache-control'] ?? 'no header' ) . ')';
			}
			if ( $answer['status'] < 300 && str_starts_with( $token, 'fl_' ) && str_contains( $answer['body'], '"sharing_token"' ) ) {
				$wrong[] = "{$case} / {$name} / {$route}: names a sharing token";
			}
		}
		foreach ( array( 'list' => share_url( '/items' ), 'search' => share_url( '/items', array( 'search' => 'Zephyr' ) ), 'contents search' => share_url( '/tocs/entries', array( 'search' => 'Zephyr' ) ) ) as $route => $url ) {
			$answer = share_http( $url, $token );
			if ( str_contains( $answer['body'], $target['title'] ) || $answer['status'] >= 500 ) {
				$wrong[] = "{$case} / {$name} / {$route}: {$answer['status']} lists it";
			}
		}
		$answer = share_http( share_url( '/shared' ), $token );
		$found  = 200 === $answer['status'] && (int) ( $answer['data']['item']['id'] ?? 0 ) === $target['id'];
		// A part is reached through its whole, which is what /shared names.
		$expected = $is && 'earlier' !== $case && 'part' !== $name;
		if ( $found !== $expected ) {
			$wrong[] = "{$case} / {$name} / shared: {$answer['status']} " . substr( $answer['body'], 0, 160 );
		}
		if ( ! $is && ! in_array( $case, array( 'another object', 'a collection without it' ), true ) && ! ( 'part' === $name && 'a good link' === $case ) && 'share_link_closed' !== ( $answer['data']['code'] ?? '' ) ) {
			$wrong[] = "{$case} / {$name} / shared: not the one closed answer: " . substr( $answer['body'], 0, 160 );
		}
	}
}

$all = static fn( string $token ): array => array_fill_keys( array( 'private', 'members', 'draft', 'part' ), $token );

share_row( 'a good link', $targets, $good, array( 'private', 'members', 'part' ) );
// What opens the work once it is cleaned is a link for the caches, too.
$dressed = share_http( share_url( "/items/{$targets['private']['id']}" ), '<b>' . $good['private'] . '</b>' );
share_assert( 200 === $dressed['status'] && str_contains( $dressed['headers']['cache-control'] ?? '', 'no-store' ), 'a token that has to be cleaned first is kept out of caches: ' . $dressed['status'] . ' ' . ( $dressed['headers']['cache-control'] ?? 'no header' ) );
share_row( 'no token', $targets, array(), array() );
share_row( 'an ended link', $targets, $ended, array() );
share_row( 'a link past its day', $targets, $past, array() );
share_row( 'another object', $targets, $all( $other_objects ), array() );
share_row( 'a collection without it', $targets, $all( $outside ), array() );
share_row( 'earlier', $targets, $all( $earlier ), array( 'private' ) );

update_option( 'rehearsal_unapproved', array( $author, $editor ) );
share_row( 'a maker who is not approved', $targets, $good, array() );
update_option( 'rehearsal_unapproved', array() );

// The author no longer owns the books and the editor is no longer one.
$wpdb->query( $wpdb->prepare( "UPDATE {$items} SET author_id = %d WHERE author_id = %d", $other, $author ) );
( new WP_User( $editor ) )->set_role( 'subscriber' );
share_row( 'a maker who lost the right', $targets, $good, array() );
$wpdb->query( $wpdb->prepare( "UPDATE {$items} SET author_id = %d WHERE author_id = %d", $author, $other ) );
( new WP_User( $editor ) )->set_role( 'editor' );
echo "Table asked.\n";

// In a closed library a cover that is kept from strangers comes with the link, also of a work that is not private.
update_option( 'free_library_catalogue_visibility', 'members_only' );
$wpdb->update( $items, array( 'thumbnail_path' => 'protected-local://share/cover.png' ), array( 'id' => $targets['members']['id'] ) );
$item = (array) share_http( share_url( "/items/{$targets['members']['id']}" ), $good['members'] )['data'];
foreach ( array( 'thumbnail_url', 'cover_url' ) as $field ) {
	if ( ! str_contains( (string) ( $item[ $field ] ?? '' ), 'media_cap=' ) ) {
		$wrong[] = "{$field} of a protected cover: " . wp_json_encode( $item[ $field ] ?? null );
	}
}

// Names are part of a closed catalogue: a stranger reads only those that stand with a work made public by itself.
$shown   = share_item( $author, array( 'visibility' => 'public', 'access_level' => 'public' ), 'Quokka shown' );
$shelves = array();
$terms   = array();
$kinds   = array();
foreach ( array( 'Kept' => $targets['members']['id'], 'Shown' => $shown['id'] ) as $name => $id ) {
	$shelves[ $name ] = (int) share_ok( $admin, 'POST', '/collections', array( 'title' => "{$name} shelf", 'visibility' => 'public' ), 201 )['id'];
	$wpdb->insert( "{$wpdb->prefix}free_library_collection_relationships", array( 'collection_id' => $shelves[ $name ], 'item_id' => $id ) );
	$wpdb->insert( "{$wpdb->prefix}free_library_terms", array( 'name' => "{$name} subject", 'slug' => strtolower( $name ) . '-subject', 'taxonomy' => 'content_category' ) );
	$terms[ $name ] = (int) $wpdb->insert_id;
	$wpdb->insert( "{$wpdb->prefix}free_library_terms", array( 'name' => "{$name} kind", 'slug' => strtolower( $name ) . '-kind', 'taxonomy' => 'collection_type' ) );
	$kinds[ $name ] = (int) $wpdb->insert_id;
	$wpdb->update( "{$wpdb->prefix}free_library_collections", array( 'term_id' => $kinds[ $name ] ), array( 'id' => $shelves[ $name ] ) );
	$wpdb->insert( "{$wpdb->prefix}free_library_term_relationships", array( 'item_id' => $id, 'term_id' => $terms[ $name ] ) );
	share_assert( '' === $wpdb->last_error && $terms[ $name ] > 0, 'a shelf and a subject are made: ' . $wpdb->last_error );
}
/** The shelves and subjects that somebody is told of, everywhere they are listed. */
function share_names( int $user, array $shelves ): array {
	wp_cache_flush();
	free_library_invalidate_public_cache();
	$told = array(
		'shelves'  => wp_list_pluck( share_ok( $user, 'GET', '/collections' ), 'title' ),
		'subjects' => wp_list_pluck( share_ok( $user, 'GET', '/taxonomies/content_category/terms' ), 'name' ),
		'kinds'    => wp_list_pluck( share_ok( $user, 'GET', '/taxonomies/collection_type/terms' ), 'name' ),
	);
	foreach ( $shelves as $name => $id ) {
		$told['opened'][ $name ] = share_call( $user, 'GET', "/collections/{$id}" )[0];
	}
	if ( 0 === $user ) {
		$sitemap          = new Free_Library_Sitemap_Provider();
		$told['sitemap']  = count( $sitemap->get_url_list( 1, 'collections' ) );
		$told['indexed']  = wp_list_pluck( free_library_get_public_collections_for_seo(), 'title' );
	}
	foreach ( array( 'shelves', 'subjects', 'kinds', 'indexed' ) as $list ) {
		if ( isset( $told[ $list ] ) ) {
			$told[ $list ] = implode( ', ', array_values( array_intersect( array( 'Kept shelf', 'Shown shelf', 'Kept subject', 'Shown subject', 'Kept kind', 'Shown kind' ), $told[ $list ] ) ) );
		}
	}
	return $told;
}
$both = array( 'shelves' => 'Kept shelf, Shown shelf', 'subjects' => 'Kept subject, Shown subject', 'kinds' => 'Kept kind, Shown kind', 'opened' => array( 'Kept' => 200, 'Shown' => 200 ) );
foreach ( array( 'a stranger' => array( 0, array( 'shelves' => 'Shown shelf', 'subjects' => 'Shown subject', 'kinds' => 'Shown kind', 'opened' => array( 'Kept' => 403, 'Shown' => 200 ), 'sitemap' => 1, 'indexed' => 'Shown shelf' ) ), 'a member' => array( $other, $both ) ) as $who => list( $user, $expected ) ) {
	$told = share_names( $user, $shelves );
	if ( $expected !== $told ) {
		$wrong[] = "what {$who} is told of a closed library: " . wp_json_encode( $told );
	}
}
delete_option( 'free_library_catalogue_visibility' );
$told = share_names( 0, $shelves );
if ( $both + array( 'sitemap' => 2, 'indexed' => 'Kept shelf, Shown shelf' ) !== $told ) {
	$wrong[] = 'what a stranger is told of an open library: ' . wp_json_encode( $told );
}
foreach ( $shelves as $name => $id ) {
	share_ok( $admin, 'DELETE', "/collections/{$id}" );
	$wpdb->delete( "{$wpdb->prefix}free_library_terms", array( 'term_id' => $terms[ $name ] ) );
	$wpdb->delete( "{$wpdb->prefix}free_library_terms", array( 'term_id' => $kinds[ $name ] ) );
	$wpdb->delete( "{$wpdb->prefix}free_library_term_relationships", array( 'term_id' => $terms[ $name ] ) );
}
echo "Names of a closed library asked.\n";

// Signed media addresses work without the header while the link is open, and stop at once.
list( $token, $uuid ) = share_make( $author, 'item', $targets['private']['id'] );
$item      = (array) share_http( share_url( "/items/{$targets['private']['id']}" ), $token )['data'];
$reader    = (array) share_http( share_url( "/reader/versions/{$targets['private']['version']}" ), $token )['data'];
$addresses = array(
	'cover'    => (string) ( $item['thumbnail_url'] ?? '' ),
	'asset'    => (string) ( $reader['asset_url'] ?? '' ),
	'download' => (string) ( $item['download_url'] ?? '' ),
);
foreach ( $addresses as $name => $address ) {
	if ( ! str_contains( $address, 'media_cap=' ) ) {
		$wrong[] = "the {$name} address is not signed: " . $address;
		continue;
	}
	$answer = share_http( $address );
	if ( 200 !== $answer['status'] ) {
		$wrong[] = "the {$name} address does not open: {$answer['status']} " . substr( $answer['body'], 0, 160 );
	}
}
share_ok( $author, 'DELETE', "/share-links/{$uuid}" );
foreach ( $addresses as $name => $address ) {
	if ( ! str_contains( $address, 'media_cap=' ) ) {
		continue;
	}
	$status = share_http( $address )['status'];
	if ( $status < 400 || $status >= 500 ) {
		$wrong[] = "the {$name} address stays after the link ended: {$status}";
	}
}

// What a collection link and a list link show.
$shown = (array) share_http( share_url( '/shared' ), $inside )['data'];
if ( array( $targets['private']['id'] ) !== array_column( (array) ( $shown['items'] ?? array() ), 'id' ) || 1 !== ( $shown['total'] ?? null ) || 'Shelf' !== ( $shown['title'] ?? null ) ) {
	$wrong[] = 'a collection link shows: ' . substr( (string) wp_json_encode( $shown ), 0, 600 );
}
update_user_meta( $author, '_free_library_bookmarks', array( $targets['private']['id'], $targets['members']['id'], $targets['draft']['id'] ) );
$list  = share_make( $author, 'list', $author )[0];
$shown = (array) share_http( share_url( '/shared' ), $list )['data'];
if ( array( $targets['private']['id'] ) !== array_column( (array) ( $shown['items'] ?? array() ), 'id' ) || 'list' !== ( $shown['type'] ?? null ) ) {
	$wrong[] = 'a list link shows: ' . substr( (string) wp_json_encode( $shown ), 0, 600 );
}

share_assert( array() === $wrong, "the table does not hold:\n" . implode( "\n", $wrong ) );

// Examples of the answers, for whoever builds the screens.
list( $example, $example_uuid ) = share_make( $author, 'item', $targets['private']['id'], array( 'name' => 'Ada' ) );
$examples = array(
	'POST'           => share_ok( $author, 'POST', '/share-links', array( 'type' => 'item', 'id' => $targets['private']['id'] ), 201 ),
	'GET of object'  => share_ok( $author, 'GET', '/share-links', array( 'type' => 'collection', 'id' => $shelf ) ),
	'GET all'        => share_ok( $admin, 'GET', '/share-links', array( 'state' => 'open' ) ),
	'DELETE'         => share_ok( $author, 'DELETE', "/share-links/{$example_uuid}" ),
	'DELETE earlier' => share_ok( $author, 'DELETE', '/share-links/earlier', array( 'type' => 'item', 'id' => $targets['private']['id'] ) ),
	'closed'         => share_http( share_url( '/shared' ), $example )['data'],
	'shared list'    => $shown,
);
$examples['GET all']['links'] = array_slice( $examples['GET all']['links'], 0, 1 );
foreach ( $examples as $name => $answer ) {
	echo "EXAMPLE {$name}: " . substr( (string) wp_json_encode( $answer, JSON_UNESCAPED_SLASHES ), 0, 1500 ) . "\n";
}
$member_view = share_ok( $admin, 'GET', "/items/{$targets['private']['id']}" );
share_assert( '' === ( $member_view['sharing_token'] ?? '' ), 'an ordinary read carries no sharing token' );

// A site that upgrades gets the table.
$wpdb->query( "DROP TABLE {$table}" );
update_option( 'free_library_version', '1.7.193' );
$outcome = Free_Library::instance()->upgrade_now();
share_assert( 'upgraded' === $outcome, 'the upgrade ends well: ' . $outcome );
share_assert( $table === $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ), 'an upgrade makes the table' );
share_assert( 404 === share_http( share_url( '/shared' ), $list )['status'], 'and it starts empty' );
Free_Library_Share_Links::reset();

// Deletion takes the links with it.
$count = static fn( string $where ): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
share_make( $author, 'item', $another['id'] );
share_make( $author, 'collection', $shelf );
share_make( $author, 'list', $author );
share_make( $editor, 'item', $targets['members']['id'] );
$deleted = share_call( $admin, 'DELETE', "/items/{$another['id']}" );
share_assert( 200 === $deleted[0] && 0 === $count( "object_type = 'item' AND object_id = {$another['id']}" ), 'a deleted item takes its links: ' . wp_json_encode( $deleted ) );
$deleted = share_call( $admin, 'DELETE', "/collections/{$shelf}" );
share_assert( 200 === $deleted[0] && 0 === $count( "object_type = 'collection' AND object_id = {$shelf}" ), 'a deleted collection takes its links: ' . wp_json_encode( $deleted ) );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $author, $admin );
share_assert( 0 === $count( "created_by = {$author}" ) && 0 === $count( "object_type = 'list' AND object_id = {$author}" ) && 1 === $count( "created_by = {$editor}" ), 'a deleted account takes its links and nobody else\'s' );
echo "Share links hold on WordPress and MariaDB.\n";
