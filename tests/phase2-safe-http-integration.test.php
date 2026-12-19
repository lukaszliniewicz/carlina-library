<?php
/**
 * Source ownership and bounded HTTP invariants for book metadata and cover import.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

$root               = dirname( __DIR__ );
$searches_path      = $root . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';
$book_metadata_path = $root . '/free-library/includes/services/class-free-library-book-metadata-service.php';
$uploads_path       = $root . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
$searches           = (string) file_get_contents( $searches_path );
$book_metadata      = (string) file_get_contents( $book_metadata_path );
$uploads            = (string) file_get_contents( $uploads_path );

$passes = 0;
$assert = static function ( bool $condition, string $message ) use ( &$passes ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	++$passes;
};

$method_body = static function ( string $source, string $method ): string {
	$tokens        = token_get_all( $source );
	$function_seen = false;
	$selected      = false;
	$depth         = 0;
	$body          = '';
	foreach ( $tokens as $token ) {
		if ( is_array( $token ) ) {
			if ( T_FUNCTION === $token[0] && ! $selected ) {
				$function_seen = true;
			} elseif ( $function_seen && T_STRING === $token[0] ) {
				$selected      = $method === $token[1];
				$function_seen = false;
			}
			if ( $selected && $depth > 0 ) {
				if ( T_CURLY_OPEN === $token[0] || T_DOLLAR_OPEN_CURLY_BRACES === $token[0] ) {
					++$depth;
				}
				$body .= $token[1];
			}
			continue;
		}
		if ( ! $selected ) {
			continue;
		}
		if ( '{' === $token ) {
			++$depth;
		} elseif ( '}' === $token ) {
			--$depth;
			if ( 0 === $depth ) {
				return $body;
			}
		}
		if ( $depth > 0 ) {
			$body .= $token;
		}
	}
	return '';
};

$import        = $method_body( $searches, 'import_book' );
$external_json = $method_body( $searches, 'external_json_get' );
$lookup        = $method_body( $book_metadata, 'lookup_by_isbn' );

$assert( '' !== $import, 'book-import handler is present' );
$assert(
	str_contains( $import, '$this->cover_fetcher->fetch( $image_url )' ),
	'provider-supplied book covers use the Library-owned fetch boundary'
);
$assert(
	! preg_match( '/\bdownload_url\s*\(/', $import ),
	'book-cover import no longer uses redirect-following WordPress downloads'
);
$assert(
	! str_contains( $searches, 'iarf_fetch_safe_public_resource' ),
	'raw Network resource calls belong to the optional adapter rather than the controller'
);
$assert(
	1 === preg_match( '/current_user_can\s*\(\s*\'upload_files\'\s*\)/', $import ),
	'book metadata lookup cannot sideload a cover without the WordPress upload capability'
);
$assert(
	str_contains( $import, '$this->book_metadata->lookup_by_isbn( $isbn, $source )' )
		&& str_contains( $lookup, '$this->normalize_book_isbn( $isbn, true )' )
		&& str_contains( $method_body( $book_metadata, 'normalize_book_isbn' ), 'ISBN-10 or ISBN-13' )
		&& strpos( $lookup, 'normalize_book_isbn' ) < strpos( $lookup, '$primary_fetch' ),
	'book import validates a bounded ISBN shape before provider requests'
);

$assert( '' !== $external_json, 'bounded provider JSON helper is present' );
$assert(
	str_contains( $external_json, 'wp_safe_remote_get' )
		&& str_contains( $external_json, "'reject_unsafe_urls'" )
		&& str_contains( $external_json, "'limit_response_size'" ),
	'provider metadata requests use safe URL validation and an explicit response budget'
);
$assert(
	! preg_match( '/\bwp_remote_get\s*\(/', $searches . $book_metadata ),
	'search providers no longer issue unbounded generic HTTP GET requests'
);

foreach ( array( $external_json, $method_body( $book_metadata, 'book_json_get' ) ) as $provider_http ) {
	$assert( str_contains( $provider_http, 'wp_safe_remote_get' ) && str_contains( $provider_http, "'reject_unsafe_urls'" ) && str_contains( $provider_http, "'limit_response_size'" ), 'each provider HTTP helper retains URL validation and bounded responses' );
}

$assert(
	! str_contains( $uploads, '/author-photo-gdrive' )
		&& ! preg_match( '/\bfunction\s+upload_author_photo_to_gdrive\s*\(/', $uploads ),
	'retired author-photo Drive route and producer method are absent'
);

echo "Phase 2 Free Library safe-HTTP integration tests passed ({$passes} assertions).\n";
