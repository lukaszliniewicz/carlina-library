<?php
/**
 * What a limited account is told, on a real WordPress and MariaDB. Run by
 * run-invitations-rehearsal.sh, after the rehearsal that installs the site.
 *
 * Whatever has to stay hidden is called Zebra. Every route that can be read, the
 * pages and the reading apps are asked over HTTP as one reader: without a limit,
 * to know that the question finds the word, and then with one. A route that is
 * added later is asked as well, whoever adds it.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require '/var/www/html/wp-load.php';

const REACH_SITE = 'http://wordpress/index.php';
const REACH_WORD = 'zebra';

/** Stop with one message when a condition does not hold. */
function reach_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** Write one row and answer its number. */
function reach_row( string $table, array $row ): int {
	global $wpdb;
	reach_assert( 1 === $wpdb->insert( Free_Library_Database::instance()->get_table_name( $table ), $row ), "a row in {$table}: {$wpdb->last_error}" );
	return (int) $wpdb->insert_id;
}

/** Ask addresses, some at once, and answer status and everything that was said. */
function reach_ask( array $urls, array $headers ): array {
	$answers = array();
	foreach ( array_chunk( array_values( array_unique( $urls ) ), 6 ) as $some ) {
		$together = curl_multi_init();
		$handles  = array();
		foreach ( $some as $url ) {
			$handle = curl_init( $url );
			curl_setopt_array( $handle, array( CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30 ) );
			curl_multi_add_handle( $together, $handle );
			$handles[ $url ] = $handle;
		}
		do {
			curl_multi_exec( $together, $running );
			curl_multi_select( $together, 1 );
		} while ( $running );
		foreach ( $handles as $url => $handle ) {
			$answers[ $url ] = array( (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ), (string) curl_multi_getcontent( $handle ) );
			curl_multi_remove_handle( $together, $handle );
		}
	}
	return $answers;
}

/** The addresses whose answer has the word, beyond what the question itself said. */
function reach_told( array $answers ): array {
	$told = array();
	foreach ( $answers as $url => list( , $said ) ) {
		preg_match_all( '/' . REACH_WORD . '[\w-]*/i', rawurldecode( $url ), $own );
		usort( $own[0], static fn( $left, $right ) => strlen( $right ) <=> strlen( $left ) );
		foreach ( $own[0] as $mine ) {
			$said = preg_replace( '/' . preg_quote( $mine, '/' ) . '(?![\w-])/i', '', $said );
		}
		if ( preg_match( '/.{0,60}' . REACH_WORD . '.{0,60}/i', $said, $found ) ) {
			$told[ $url ] = $found[0];
		}
	}
	return $told;
}

global $wpdb;
$now    = current_time( 'mysql', true );
$owner  = get_user_by( 'login', 'rehearsal_admin' )->ID;
$reader = wp_insert_user( array( 'user_login' => 'reach_reader', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'reach@example.invalid', 'role' => 'subscriber' ) );
reach_assert( is_int( $reader ), 'the reader is there' );
update_option( 'free_library_catalogue_visibility', 'members_only' );
update_option( 'free_library_access_visibility', 'members_only' );
update_option( 'free_library_reading_apps_enabled', true );
update_option( 'free_library_comment_policy', 'members' );

$database = Free_Library_Database::instance();
$type     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND is_subsidiary = 0 ORDER BY term_id LIMIT 1', $database->get_table_name( 'terms' ), 'type' ) );
reach_assert( $type > 0, 'there is a type of works' );
$subject = static fn( string $name, int $parent = 0 ): int => reach_row( 'terms', array( 'taxonomy' => 'content_category', 'name' => $name, 'slug' => sanitize_title( $name ), 'description' => "About {$name}", 'parent' => $parent ) );
$shelf   = static fn( string $title, int $parent = 0, string $visibility = 'public' ): int => reach_row( 'collections', array( 'title' => $title, 'slug' => sanitize_title( $title ), 'description' => "About {$title}", 'parent_id' => $parent, 'author_id' => $owner, 'visibility' => $visibility, 'date_created' => $now, 'date_modified' => $now ) );
$slugs   = array( 'items' => array(), 'authors' => array() );
$files   = array();
$work    = static function ( string $title, array $shelves, array $subjects = array(), array $more = array() ) use ( $owner, $now, $type, &$slugs, &$files ): int {
	$person = reach_row( 'authors', array( 'name' => "{$title} Writer", 'slug' => sanitize_title( "{$title} Writer" ), 'bio' => "Life of {$title} Writer" ) );
	$id     = reach_row( 'items', $more + array( 'title' => $title, 'slug' => sanitize_title( $title ), 'description' => "Text of {$title}", 'author_id' => $owner, 'status' => 'publish', 'visibility' => 'public', 'access_level' => 'default', 'item_author' => "{$title} Writer", 'date_created' => $now, 'date_modified' => $now ) );
	reach_row( 'item_author_relationships', array( 'item_id' => $id, 'author_id' => $person, 'author_role' => 'author' ) );
	foreach ( $shelves as $one ) {
		reach_row( 'collection_relationships', array( 'collection_id' => $one, 'item_id' => $id ) );
	}
	foreach ( array_merge( array( $type ), $subjects ) as $one ) {
		reach_row( 'term_relationships', array( 'term_id' => $one, 'item_id' => $id ) );
	}
	$slugs['items'][ $id ]       = sanitize_title( $title );
	$slugs['authors'][ $person ] = sanitize_title( "{$title} Writer" );
	$files[]                     = reach_row( 'item_versions', array( 'item_id' => $id, 'author_id' => $owner, 'file_type' => 'pdf', 'source_type' => 'local', 'source_value' => 'reach/' . sanitize_title( $title ) . '.pdf', 'original_filename' => sanitize_title( $title ) . '.pdf', 'is_primary' => 1, 'date_created' => $now ) );
	return $id;
};

$children = $subject( 'Children' );
$pictures = $subject( 'Picture books', $children );
$law      = $subject( 'Zebra Law' );
$family   = $shelf( 'Family shelf' );
$bedtime  = $shelf( 'Bedtime', $family );
$office   = $shelf( 'Zebra shelf' );
$beneath  = $shelf( 'Zebra beneath', $office );
$quiet    = $shelf( 'Zebra private choice', 0, 'private' );

// Within reach: a chosen shelf, one beneath it, a subject beneath a chosen one, a private shelf, a gift, and parts of what is and what is not.
$winter = $work( 'Winter Bread', array( $family, $office ) );
$river  = $work( 'River Stones', array( $bedtime ) );
$marsh  = $work( 'Marsh Birds', array(), array( $pictures ) );
$signs  = $work( 'Interpreting Signatures', array( $quiet ) );
$gift   = $work( 'Experiencing Becoming', array( $office ), array( $law ) );
reach_row( 'shared_access', array( 'entity_type' => 'item', 'entity_id' => $gift, 'user_id' => $reader, 'date_shared' => $now ) );
// Out of reach, and tied to what is within in every way there is.
$soul  = $work( 'Zebra De Anima', array( $office ), array( $law ) );
$death = $work( 'Zebra Death of Ivan', array( $office, $beneath ), array( $law ), array( 'language_code' => 'de', 'translation_group_id' => '11111111-1111-4111-8111-111111111111' ) );
$loose = $work( 'Zebra Loose Leaves', array() );
$work( 'Zebra First Part', array(), array(), array( 'parent_id' => $soul ) );
$part = $work( 'Heron Part', array(), array( $children ), array( 'parent_id' => $soul ) );
$wpdb->update( $database->get_table_name( 'items' ), array( 'translation_group_id' => '11111111-1111-4111-8111-111111111111' ), array( 'id' => $winter ) );
foreach ( array( 'reference', 'translation', 'related' ) as $kind ) {
	reach_row( 'item_relations', array( 'parent_item_id' => $winter, 'child_item_id' => $death, 'relation_type' => $kind ) );
	reach_row( 'item_relations', array( 'parent_item_id' => $death, 'child_item_id' => $winter, 'relation_type' => $kind ) );
}
reach_row( 'comments', array( 'item_id' => $death, 'user_id' => $owner, 'content' => 'Zebra comment', 'type' => 'comment', 'status' => 'approved', 'date_created' => $now ) );

$shelves = $wpdb->get_results( $wpdb->prepare( 'SELECT id, slug FROM %i', $database->get_table_name( 'collections' ) ), OBJECT_K );
$rest    = static fn( string $route, string $query = '' ): string => REACH_SITE . '?rest_route=' . rawurlencode( $route ) . ( '' === $query ? '' : '&' . $query );
$urls    = array();
$base    = '/free-library/v1';
$fill    = static function ( string $route ) use ( &$slugs, $shelves, $files, $owner, $reader ): array {
	$ids = str_contains( $route, '/versions/' ) || str_contains( $route, '/downloads/' ) ? $files : ( str_contains( $route, '/collections/' ) ? array_keys( $shelves ) : ( str_contains( $route, '/users/' ) || str_contains( $route, '/accounts/' ) ? array( $owner, $reader ) : array_keys( $slugs['items'] ) ) );
	$own = str_contains( $route, '/authors/' ) ? $slugs['authors'] : ( str_contains( $route, '/collections/' ) ? array_column( $shelves, 'slug' ) : $slugs['items'] );
	$all = array( $route );
	foreach ( array( 'id' => $ids, 'slug' => $own, 'type' => array( 'item', 'version' ), 'profile' => array( 'thumbnail', 'og' ), 'taxonomy' => array( 'type', 'content_category', 'collection_type' ), 'language' => array( 'de' ) ) as $name => $values ) {
		$next = array();
		foreach ( $all as $one ) {
			// A pattern may have brackets in it, one deep.
			$pattern = '/\(\?P<' . $name . '>(?:[^()]|\([^()]*\))*\)/';
			if ( ! preg_match( $pattern, $one ) ) {
				$next[] = $one;
				continue;
			}
			foreach ( $values as $value ) {
				$next[] = preg_replace( $pattern, (string) $value, $one );
			}
		}
		$all = $next;
	}
	return array_filter( $all, static fn( $one ) => ! str_contains( $one, '(?P<' ) );
};
$readable = 0;
foreach ( rest_get_server()->get_routes( 'free-library/v1' ) as $route => $handlers ) {
	foreach ( $handlers as $handler ) {
		if ( ! empty( $handler['methods']['GET'] ) ) {
			++$readable;
			foreach ( $fill( $route ) as $one ) {
				$urls[] = $rest( $one );
			}
			break;
		}
	}
}
reach_assert( $readable > 60 && count( $urls ) > 200, "the routes are asked: {$readable} routes, " . count( $urls ) . ' addresses' );
foreach ( array_keys( $slugs['items'] ) as $id ) {
	$urls[] = $rest( "{$base}/items", "include={$id}" );
	$urls[] = $rest( "{$base}/items", "parent_id={$id}" );
	$urls[] = $rest( "{$base}/items/{$id}", 'include_hierarchy=1' );
	$urls[] = $rest( "{$base}/comments", "item_id={$id}" );
}
foreach ( array_keys( $shelves ) as $id ) {
	foreach ( array( 'items' => "collections={$id}", 'items/facets' => "collections={$id}", "collections/{$id}" => 'display_mode=subcollections' ) as $route => $query ) {
		$urls[] = $rest( "{$base}/{$route}", $query );
	}
}
foreach ( array( $children, $pictures, $law ) as $id ) {
	$urls[] = $rest( "{$base}/items", "content_category={$id}" );
	$urls[] = $rest( "{$base}/items/facets", "content_category={$id}" );
}
foreach ( array( 'items' => 'search=zebra', 'items/facets' => 'search=zebra', 'authors' => 'search=zebra', 'collections' => 'search=zebra', 'searches/items' => 'term=zebra', 'searches/authors' => 'term=zebra', 'tocs/entries' => 'search=zebra', 'digest' => 'days=3650' ) as $route => $query ) {
	$urls[] = $rest( "{$base}/{$route}", $query );
}
$urls[] = $rest( "{$base}/items", 'include_parts=1&per_page=50' );
$urls[] = $rest( '/wp/v2/search', 'search=zebra' );
$pages  = array( '', 'authors/', 'collections/', 'my-library/' );
foreach ( array( 'item' => $slugs['items'], 'author' => $slugs['authors'], 'collection' => array_column( $shelves, 'slug' ) ) as $kind => $names ) {
	foreach ( $names as $name ) {
		$pages[] = "{$kind}/{$name}/";
	}
}
$pages = array_map( static fn( $page ) => REACH_SITE . '/library/' . $page, $pages );
$apps  = array_map( static fn( $feed ) => REACH_SITE . '/library/opds/' . $feed, array( '', 'all', 'new', 'authors', 'collections', 'topics', "collections/{$family}", "collections/{$office}", "collections/{$quiet}", "topics/{$law}", "topics/{$children}", 'search?q=zebra' ) );

list( $password ) = WP_Application_Passwords::create_new_application_password( $reader, array( 'name' => 'Rehearsal' ) );
wp_set_current_user( $reader );
$ask = new WP_REST_Request( 'POST', "{$base}/reading-apps" );
$ask->set_body_params( array( 'name' => 'Rehearsal' ) );
$app = (array) rest_do_request( $ask )->get_data();
wp_set_current_user( 0 );
reach_assert( is_string( $password ) && is_string( $app['password'] ?? null ), 'the reader has a password for the routes and one for reading apps: ' . wp_json_encode( $app ) );
$ends   = time() + HOUR_IN_SECONDS;
$cookie = LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( $reader, $ends, 'logged_in', WP_Session_Tokens::get_instance( $reader )->create( $ends ) ) );
$crawl  = static fn(): array => reach_ask( $urls, array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$password}" ) ) )
	+ reach_ask( $pages, array( "Cookie: {$cookie}" ) )
	+ reach_ask( $apps, array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$app['password']}" ) ) );

$free  = $crawl();
$known = array_keys( reach_told( $free ) );
foreach ( array( 'rest_route=%2Ffree-library%2Fv1%2Fitems%2Fslug' => 5, 'rest_route=%2Ffree-library%2Fv1%2Fauthors' => 5, 'rest_route=%2Ffree-library%2Fv1%2Fcollections' => 4, 'rest_route=%2Ffree-library%2Fv1%2Ftaxonomies' => 1, 'rest_route=%2Ffree-library%2Fv1%2Fcomments' => 1, '/library/item/' => 4, '/library/collection/' => 2, '/library/author/' => 4, '/library/opds/' => 5 ) as $where => $least ) {
	$found = count( array_filter( $known, static fn( $url ) => str_contains( $url, $where ) ) );
	reach_assert( $found >= $least, "without a limit the word is found at {$where}: {$found} times. " . implode( ' ', array_keys( array_filter( $free, static fn( $answer, $url ) => str_contains( $url, $where ), ARRAY_FILTER_USE_BOTH ) ) ) );
}

reach_assert( Free_Library_Account_Reach::set( $reader, array( 'collections' => array( $family, $quiet ), 'categories' => array( $children ) ) ), 'the account is limited' );
$limited = $crawl();
$told    = reach_told( $limited );
reach_assert( array() === $told, 'a limited account is told of what is out of reach: ' . wp_json_encode( $told, JSON_PRETTY_PRINT ) );

$status = static fn( string $url ): int => $limited[ $url ][0];
foreach ( array( $winter, $river, $marsh, $signs, $gift, $part ) as $id ) {
	reach_assert( 200 === $status( $rest( "{$base}/items/{$id}" ) ) && 200 === $status( $rest( "{$base}/items/slug/{$slugs['items'][ $id ]}" ) ), "what is within reach opens: {$slugs['items'][ $id ]}" );
}
// Out of reach is answered as what is not there.
$gone = reach_ask( array( $rest( "{$base}/items/999999" ), $rest( "{$base}/items/slug/nothing" ), $rest( "{$base}/collections/999999" ), $rest( "{$base}/collections/slug/nothing" ), REACH_SITE . '/library/item/nothing/', REACH_SITE . '/library/collection/nothing/' ), array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$password}" ) ) );
$body = static fn( array $answer ): string => (string) substr( $answer[1], (int) strrpos( $answer[1], "\r\n\r\n" ) );
foreach ( array( "items/{$loose}" => 'items/999999', "items/slug/{$slugs['items'][ $loose ]}" => 'items/slug/nothing', "collections/{$office}" => 'collections/999999', 'collections/slug/zebra-shelf' => 'collections/slug/nothing' ) as $there => $nowhere ) {
	$hidden  = $limited[ $rest( "{$base}/{$there}" ) ];
	$missing = $gone[ $rest( "{$base}/{$nowhere}" ) ];
	reach_assert( 404 === $hidden[0] && $hidden[0] === $missing[0] && $body( $hidden ) === $body( $missing ), "{$there} is answered like {$nowhere}: {$hidden[0]} " . $body( $hidden ) . " / {$missing[0]} " . $body( $missing ) );
}
foreach ( array( "item/{$slugs['items'][ $loose ]}/", 'collection/zebra-shelf/', 'collection/zebra-private-choice/' ) as $page ) {
	reach_assert( 404 === $status( REACH_SITE . '/library/' . $page ), "the page of {$page} is not there: " . $status( REACH_SITE . '/library/' . $page ) );
}
// A new book on a chosen shelf appears by itself.
$fresh = $work( 'Fresh Snow', array( $bedtime ) );
$seen  = reach_ask( array( $rest( "{$base}/items/{$fresh}" ) ), array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$password}" ) ) );
reach_assert( 200 === reset( $seen )[0], 'a new work beneath a chosen shelf opens' );

printf( "Account reach: %d addresses, %d told of the hidden without a limit and none with it.\n", count( $limited ), count( $known ) );
