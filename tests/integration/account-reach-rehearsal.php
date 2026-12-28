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
	// What fails tells nothing, and looks the same twice. Only the review of translations is not set up here, and says so.
	$failed = array_filter( $answers, static fn( $answer ) => $answer[0] < 200 || ( $answer[0] >= 500 && ! str_contains( $answer[1], '"review_unavailable"' ) ) );
	reach_assert( array() === $failed, 'every address answers: ' . wp_json_encode( array_map( static fn( $answer ) => array( $answer[0], substr( $answer[1], -200 ) ), $failed ), JSON_PRETTY_PRINT ) );
	return $answers;
}

/**
 * The addresses whose answer has the word, beyond the question said back. Said
 * back, it stands by itself; in a title there are other words beside it.
 */
function reach_told( array $answers ): array {
	$told = array();
	foreach ( $answers as $url => list( , $said ) ) {
		preg_match_all( '/' . REACH_WORD . '[\w-]*/i', rawurldecode( $url ), $own );
		foreach ( $own[0] as $mine ) {
			$said = preg_replace( '/(?<![\w-])(?<![\w,.] )' . preg_quote( $mine, '/' ) . '(?![\w-])(?! \w)/i', '', $said );
		}
		if ( preg_match( '/.{0,60}' . REACH_WORD . '.{0,60}/i', $said, $found ) ) {
			$told[ $url ] = $found[0];
		}
	}
	return $told;
}

reach_assert(
	array( 'https://x/?search=zebra', 'https://x/item/zebra-law/' ) === array_keys(
		reach_told(
			array(
				'https://x/?search=zebra'   => array( 200, '{"title":"Zebra De Anima"}' ),
				'https://x/?term=zebra'     => array( 200, '{"term":"zebra","items":[]}' ),
				'https://x/item/zebra-law/' => array( 404, '<link href="/item/zebra-law/"><h1>Zebra Law</h1>' ),
				'https://x/item/zebra-old/' => array( 404, '<link href="/item/zebra-old/"><h1>Nothing here</h1>' ),
			)
		)
	),
	'a title is told from the question said back'
);

global $wpdb;
$now    = current_time( 'mysql', true );
$owner  = get_user_by( 'login', 'rehearsal_admin' )->ID;
$reader = wp_insert_user( array( 'user_login' => 'reach_reader', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'reach@example.invalid', 'role' => 'subscriber' ) );
reach_assert( is_int( $reader ), 'the reader is there' );
update_option( 'free_library_catalogue_visibility', 'members_only' );
// Translations are off to begin with, and their routes would only say so.
update_option( 'free_library_localization_enabled', true );
update_option( 'free_library_variant_player_enabled', true );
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
	$files[]                     = reach_row( 'item_versions', array( 'item_id' => $id, 'author_id' => $owner, 'file_type' => 'pdf', 'source_type' => 'local_file', 'source_value' => 'reach/' . sanitize_title( $title ) . '.pdf', 'original_filename' => sanitize_title( $title ) . '.pdf', 'is_primary' => 1, 'date_created' => $now ) );
	return $id;
};

$children = $subject( 'Children' );
$pictures = $subject( 'Picture books', $children );
$law      = $subject( 'Zebra Law' );
$letters  = $subject( 'Letters' ); // Not chosen, but told, since the gift stands in it.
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
$gift   = $work( 'Experiencing Becoming', array( $office ), array( $letters ) );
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
// What a route is about, by its address.
$about = static function ( string $route ): string {
	foreach ( array( 'versions' => array( '/versions/', '/downloads/' ), 'collections' => array( '/collections/' ), 'accounts' => array( '/users/', '/accounts/' ), 'authors' => array( '/authors/' ) ) as $kind => $signs ) {
		foreach ( $signs as $sign ) {
			if ( str_contains( $route, $sign ) ) {
				return $kind;
			}
		}
	}
	return 'items';
};
$fill  = static function ( string $route, array $ids, array $own ): array {
	$all = array( $route );
	$run    = '00000000-0000-4000-8000-000000000000';
	$known  = array(
		'id'       => $ids,
		'slug'     => $own,
		'type'     => array( 'item', 'version' ),
		'profile'  => array( 'thumbnail', 'og' ),
		'taxonomy' => array( 'type', 'content_category', 'collection_type' ),
		'language' => array( 'de' ),
		'section'  => Free_Library_Catalogue_Export_Service::sections(),
		'run'      => array( $run ),
		'uuid'     => array( $run ),
		'ref'      => array_map( static fn( $id ) => "item.{$id}", $ids ),
		'version'  => array( 1 ),
		'page'     => array( 1 ),
	);
	foreach ( $known as $name => $values ) {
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
$all_ids  = array( 'versions' => $files, 'collections' => array_keys( $shelves ), 'accounts' => array( $owner, $reader ), 'authors' => array_keys( $slugs['authors'] ), 'items' => array_keys( $slugs['items'] ) );
$all_own  = array( 'versions' => $slugs['items'], 'collections' => array_column( $shelves, 'slug' ), 'accounts' => array(), 'authors' => $slugs['authors'], 'items' => $slugs['items'] );
$pairs    = array();
$unasked  = array();
$readable = 0;
foreach ( rest_get_server()->get_routes( 'free-library/v1' ) as $route => $handlers ) {
	foreach ( $handlers as $handler ) {
		if ( ! empty( $handler['methods']['GET'] ) ) {
			++$readable;
			$kind = $about( $route );
			$filled = $fill( $route, $all_ids[ $kind ], $all_own[ $kind ] );
			if ( array() === $filled ) {
				$unasked[] = $route;
			}
			foreach ( $filled as $one ) {
				$urls[] = $rest( $one );
			}
			if ( 'accounts' !== $kind && preg_match( '/\(\?P<(?:id|slug)>/', $route ) ) {
				$pairs[ $route ] = $kind;
			}
			break;
		}
	}
}
reach_assert( array() === $unasked, 'every readable route is asked: ' . wp_json_encode( $unasked, JSON_UNESCAPED_SLASHES ) );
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
	reach_assert( $found >= $least, "without a limit the word is found at {$where}: {$found} times. " . wp_json_encode( array_map( static fn( $answer ) => $answer[0], array_filter( $free, static fn( $url ) => str_contains( $url, $where ), ARRAY_FILTER_USE_KEY ) ) ) );
}

reach_assert( Free_Library_Account_Reach::set( $reader, array( 'collections' => array( $family, $quiet ), 'categories' => array( $children ) ) ), 'the account is limited' );
$limited = $crawl();
$told    = reach_told( $limited );
reach_assert( array() === $told, 'a limited account is told of what is out of reach: ' . wp_json_encode( $told, JSON_PRETTY_PRINT ) );

$status = static fn( string $url ): int => $limited[ $url ][0];
foreach ( array( $winter, $river, $marsh, $signs, $gift, $part ) as $id ) {
	reach_assert( 200 === $status( $rest( "{$base}/items/{$id}" ) ) && 200 === $status( $rest( "{$base}/items/slug/{$slugs['items'][ $id ]}" ) ), "what is within reach opens: {$slugs['items'][ $id ]}" );
}
// Out of reach is answered as what is not there, on every route.
$login  = array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$password}" ) );
$hidden = array(
	'versions'    => array( $files[ array_search( $loose, array_keys( $slugs['items'] ), true ) ], $slugs['items'][ $loose ] ),
	'collections' => array( $office, 'zebra-shelf' ),
	'authors'     => array( array_search( 'zebra-loose-leaves-writer', $slugs['authors'], true ), 'zebra-loose-leaves-writer' ),
	'items'       => array( $loose, $slugs['items'][ $loose ] ),
);
$there  = array();
$gone   = array();
foreach ( $pairs as $route => $kind ) {
	list( $id, $slug ) = $hidden[ $kind ];
	array_push( $there, ...array_map( $rest, array_values( $fill( $route, array( $id ), array( $slug ) ) ) ) );
	array_push( $gone, ...array_map( $rest, array_values( $fill( $route, array( 999999 ), array( 'nothing' ) ) ) ) );
}
$told = reach_ask( $there, $login ) + reach_ask( $gone, $login );
$tell = array();
foreach ( $there as $place => $url ) {
	$body = static fn( string $one ): string => (string) preg_replace( '/999999|nothing|zebra-[a-z-]+|(?<![0-9])(?:' . implode( '|', array_unique( array_column( $hidden, 0 ) ) ) . ')(?![0-9])/', '*', substr( $told[ $one ][1], (int) strrpos( $told[ $one ][1], "\r\n\r\n" ) ) );
	if ( $told[ $url ][0] !== $told[ $gone[ $place ] ][0] || $body( $url ) !== $body( $gone[ $place ] ) ) {
		$tell[ $url ] = array( $told[ $url ][0], substr( $body( $url ), 0, 160 ), $told[ $gone[ $place ] ][0], substr( $body( $gone[ $place ] ), 0, 160 ) );
	}
}
reach_assert( count( $there ) > 25 && array() === $tell, count( $there ) . ' routes answer for the hidden as for what is not there: ' . wp_json_encode( $tell, JSON_PRETTY_PRINT ) );

// Nor can the account let itself in, or learn a name by giving its number.
$do = static function ( string $method, string $route, array $body ) use ( $base, $reader ): array {
	wp_set_current_user( $reader );
	$ask = new WP_REST_Request( $method, "{$base}/{$route}" );
	$ask->set_header( 'Content-Type', 'application/json' );
	$ask->set_body( (string) wp_json_encode( $body ) );
	$answer = rest_do_request( $ask );
	wp_set_current_user( 0 );
	return array( $answer->get_status(), json_decode( (string) wp_json_encode( $answer->get_data() ), true ) );
};
list( , $mine ) = $do( 'POST', 'collections', array( 'title' => 'My own shelf', 'visibility' => 'private' ) );
$put            = static fn( int $id ): array => $do( 'PATCH', 'collections/' . (int) ( $mine['id'] ?? 0 ) . '/items', array( 'add_item_ids' => array( $id ) ) );
reach_assert( 200 === $put( $winter )[0], 'the account keeps a shelf of its own: ' . wp_json_encode( array( $mine, $put( $winter ) ) ) );
reach_assert( 200 !== $put( $loose )[0] && $put( $loose ) === $put( 999999 ), 'but puts nothing on it that it does not see: ' . wp_json_encode( $put( $loose ) ) );
$suggest = static fn( array $more ): array => $do( 'POST', 'items', $more + array( 'title' => 'Suggestion', 'is_recommendation' => 1, 'versions' => array( array( 'source_type' => 'url', 'source_value' => 'https://example.org/book', 'is_primary' => 1 ) ) ) );
$by      = static fn( int $id ): array => $suggest( array( 'authors' => array( array( 'author_id' => $id, 'role' => 'author' ) ) ) );
reach_assert( 400 === $by( $hidden['authors'][0] )[0] && ( $by( $hidden['authors'][0] )[1]['code'] ?? '' ) === ( $by( 999999 )[1]['code'] ?? null ), 'a hidden author is nobody: ' . wp_json_encode( $by( $hidden['authors'][0] ) ) );
$filed = $suggest( array( 'taxonomies' => array( 'content_category' => array( $law, $children ) ) ) );
reach_assert( 201 === $filed[0] && ! str_contains( strtolower( (string) wp_json_encode( $filed ) ), REACH_WORD ) && str_contains( (string) wp_json_encode( $filed ), 'Children' ), 'a hidden category is none: ' . wp_json_encode( $filed ) );

foreach ( array( "item/{$slugs['items'][ $loose ]}/", 'collection/zebra-shelf/', 'collection/zebra-private-choice/' ) as $page ) {
	reach_assert( 404 === $status( REACH_SITE . '/library/' . $page ), "the page of {$page} is not there: " . $status( REACH_SITE . '/library/' . $page ) );
}
// A new book on a chosen shelf appears by itself.
$fresh = $work( 'Fresh Snow', array( $bedtime ) );
$seen  = reach_ask( array( $rest( "{$base}/items/{$fresh}" ) ), array( 'Authorization: Basic ' . base64_encode( "reach_reader:{$password}" ) ) );
reach_assert( 200 === reset( $seen )[0], 'a new work beneath a chosen shelf opens' );

printf( "Account reach: %d addresses, %d told of the hidden without a limit and none with it; %d answer for it as for what is not there.\n", count( $limited ), count( $known ), count( $there ) );
