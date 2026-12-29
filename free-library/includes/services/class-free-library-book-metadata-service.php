<?php
/**
 * Book metadata lookup and provider normalization for Free Library.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Bibliographic_Identifiers', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-bibliographic-identifiers.php';
}

/**
 * Searches book providers and assembles metadata for the REST controller.
 */
class Free_Library_Book_Metadata_Service {
	/**
	 * Overall provider time budget for one lookup chain, in seconds.
	 */
	const PROVIDER_TIME_BUDGET = 20;

	/**
	 * Native decoded JSON object from the most recent successful book response.
	 *
	 * @var stdClass|null
	 */
	private $book_json_native;

	/**
	 * Monotonic deadline shared by every provider call in one operation.
	 *
	 * @var float|null
	 */
	private $provider_deadline;

	/**
	 * Called before every provider request; a background job paces itself with it.
	 *
	 * @var callable|null
	 */
	private $pacer;

	/**
	 * The provider that asked to be left alone, in the last ISBN lookup.
	 *
	 * @var array{provider:string,retry_after:string}|null
	 */
	private $throttled;

	/**
	 * Fields of the last ISBN lookup that the second provider gave.
	 *
	 * @var array<string,string>
	 */
	private array $filled = array();

	/**
	 * Only identity fields are wanted, under a User-Agent that names no site.
	 *
	 * @var bool
	 */
	private $brief = false;

	/**
	 * Set what is called before every provider request.
	 *
	 * @param callable $pacer Receives the provider key.
	 */
	public function set_pacer( callable $pacer ): void {
		$this->pacer = $pacer;
	}

	/**
	 * The provider that answered 429 or 503 in the last ISBN lookup, with its Retry-After.
	 *
	 * @return array{provider:string,retry_after:string}|null
	 */
	public function throttled(): ?array {
		return $this->throttled;
	}

	/**
	 * The fields of the last ISBN lookup that the second provider gave, each with that provider.
	 *
	 * @return array<string,string>
	 */
	public function filled(): array {
		return $this->filled;
	}

	/**
	 * Search book catalogues after REST request admission.
	 *
	 * @param string $query Query sanitized and bounded by the REST controller.
	 * @param string $search_by Canonical search field.
	 * @param string $api Canonical provider selection.
	 * @param int    $page Bounded result page.
	 * @param bool   $exact Whether to require exact matching.
	 * @return array<string, mixed>|WP_Error Book-search data or a finite provider failure.
	 */
	public function search( $query, $search_by, $api, $page, $exact ) {
		$this->provider_deadline = null;
		if ( empty( $query ) ) {
			return new WP_Error( 'bad_request', __( 'Please provide a search term.', 'free-library' ), array( 'status' => 400 ) );
		}

		if ( 'isbn' === $search_by ) {
			$query = $this->normalize_book_isbn( $query, true );
			if ( is_wp_error( $query ) ) {
				return $query;
			}
		} elseif ( 'all' === $search_by ) {
			$isbn_query = $this->normalize_book_isbn( $query, false );
			if ( '' !== $isbn_query ) {
				$query     = $isbn_query;
				$search_by = 'isbn';
			}
		}

		if ( 'google' === $api ) {
			$results = $this->search_google_books( $query, $search_by, $page, $exact );
			if ( is_wp_error( $results ) ) {
				return $results;
			}
			return $this->book_search_with_provider( $results, 'google' );
		}

		if ( 'openlibrary' === $api ) {
			$results = $this->search_open_library( $query, $search_by, $page, $exact );
			if ( is_wp_error( $results ) ) {
				return $results;
			}
			return $this->book_search_with_provider( $results, 'openlibrary' );
		}

		// An unconfigured Google provider is skipped on every page in auto
		// mode; Open Library is then the effective provider for this search.
		if ( empty( get_option( 'free_library_google_api_key' ) ) ) {
			$open_library_results = $this->search_open_library( $query, $search_by, $page, $exact );
			if ( is_wp_error( $open_library_results ) ) {
				return $open_library_results;
			}
			return $this->book_search_with_provider( $open_library_results, 'openlibrary' );
		}

		// Page-one automatic search may use Open Library when Google fails or
		// returns no usable books. Later pages remain pinned to Google so the
		// pagination contract cannot silently switch providers.
		$google_results = $this->search_google_books( $query, $search_by, $page, $exact );
		if ( $page > 1 ) {
			if ( is_wp_error( $google_results ) ) {
				return $google_results;
			}
			return $this->book_search_with_provider( $google_results, 'google' );
		}

		if ( ! is_wp_error( $google_results ) && ! empty( $google_results['books'] ) ) {
			return $this->book_search_with_provider( $google_results, 'google' );
		}

		$open_library_results = $this->search_open_library( $query, $search_by, $page, $exact );
		if ( ! is_wp_error( $open_library_results ) && ! empty( $open_library_results['books'] ) ) {
			return $this->book_search_with_provider( $open_library_results, 'openlibrary' );
		}

		if ( is_wp_error( $google_results ) ) {
			return $google_results;
		}
		if ( is_wp_error( $open_library_results ) ) {
			return $open_library_results;
		}

		return $this->book_search_with_provider( $open_library_results, 'openlibrary' );
	}

	/**
	 * Ask Open Library which book an ISBN names, and no more than that.
	 *
	 * One request where that answers, the subtitle apart, under a User-Agent
	 * that names the software only. Google is asked only when Open Library gave
	 * nothing and the site has a key.
	 *
	 * @param string $isbn ISBN.
	 * @return array<string, mixed>|WP_Error As lookup_by_isbn().
	 */
	public function lookup_identity_by_isbn( $isbn ) {
		$this->brief = true;
		try {
			return $this->lookup_by_isbn( $isbn, 'openlibrary' );
		} finally {
			$this->brief = false;
		}
	}

	/**
	 * Fetch and enrich book metadata for an admitted ISBN lookup.
	 *
	 * @param string $isbn Sanitized, bounded, non-empty ISBN request value.
	 * @param string $source Canonical primary provider selection.
	 * @return array<string, mixed>|WP_Error Book metadata or a finite request/provider failure.
	 */
	public function lookup_by_isbn( $isbn, $source ) {
		$this->provider_deadline = null;
		$this->throttled         = null;
		$this->filled            = array();
		$clean_isbn = $this->normalize_book_isbn( $isbn, true );
		if ( is_wp_error( $clean_isbn ) ) {
			return $clean_isbn;
		}

		$google_configured = ! empty( get_option( 'free_library_google_api_key' ) );
		$is_google_primary = $google_configured && ( 'google' === $source );

		$primary_fetch   = $is_google_primary ? array( $this, 'fetch_from_google_by_isbn' ) : array( $this, 'fetch_from_openlibrary_by_isbn' );
		$secondary_fetch = $google_configured
			? ( $is_google_primary ? array( $this, 'fetch_from_openlibrary_by_isbn' ) : array( $this, 'fetch_from_google_by_isbn' ) )
			: null;

		// Try the requested provider first. A secondary genuine not-found must
		// not hide an upstream failure from the primary provider.
		$primary_result = call_user_func( $primary_fetch, $clean_isbn );
		$result         = $primary_result;

		if ( is_wp_error( $primary_result ) ) {
			// In the background the second provider is asked only about a book that the first does not know.
			if ( null === $secondary_fetch || ( $this->brief && 'not_found' !== $primary_result->get_error_code() ) ) {
				return $primary_result;
			}
			$secondary_result = call_user_func( $secondary_fetch, $clean_isbn );
			if ( ! is_wp_error( $secondary_result ) ) {
				$result = $secondary_result;
			} elseif ( 'not_found' === $primary_result->get_error_code() ) {
				// A genuine primary miss may be replaced by a secondary
				// provider failure, while two genuine misses remain 404.
				$result = $secondary_result;
			} else {
				$result = $primary_result;
			}
		} else {
			// Merge missing data from secondary if primary was incomplete.
			// Description and cover are deliberately included: either may be
			// the only material field missing from an otherwise usable record.
			$needs_fallback = false;
			foreach ( array( 'publisher', 'page_count', 'publication_date', 'author', 'description', 'thumbnail_url' ) as $field ) {
				if ( $this->book_metadata_value_is_missing( $result[ $field ] ) ) {
					$needs_fallback = true;
					break;
				}
			}
			if ( $needs_fallback && ! $this->brief && null !== $secondary_fetch ) {
				$fallback_result = call_user_func( $secondary_fetch, $clean_isbn );
				if ( ! is_wp_error( $fallback_result ) ) {
					foreach ( $fallback_result as $key => $value ) {
						if ( in_array( $key, array( 'provider', 'isbn' ), true ) || $this->book_metadata_value_is_missing( $value ) ) {
							continue;
						}
						// Google frequently returns an opaque thumbnail URL
						// for a placeholder cover. When Google is primary and
						// enrichment is already needed, a real OL cover is a
						// better result even when that URL was non-empty.
						if ( 'thumbnail_url' === $key && $is_google_primary && 'openlibrary' === $fallback_result['provider'] ) {
							$result[ $key ]       = $value;
							$this->filled[ $key ] = $fallback_result['provider'];
							continue;
						}
						// When Google is primary and enrichment already ran,
						// the matched Open Library edition page is preferred
						// to the Google Books ISBN link. Keep the primary
						// provider and ISBN identity unchanged.
						if ( 'infoLink' === $key && $is_google_primary && 'openlibrary' === $fallback_result['provider'] ) {
							$result[ $key ] = $value;
							continue;
						}
						if ( $this->book_metadata_value_is_missing( $result[ $key ] ?? null ) ) {
							$result[ $key ]       = $value;
							$this->filled[ $key ] = $fallback_result['provider'];
						}
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Build the stable book-provider failure response.
	 *
	 * @param string $provider Provider key.
	 * @param string $code Error code.
	 * @param int    $status HTTP status.
	 * @return WP_Error Provider error with status and provider data.
	 */
	private function book_provider_error( $provider, $code = 'book_provider_unavailable', $status = 503 ) {
		return new WP_Error(
			$code,
			__( 'Book services are temporarily unavailable. Please try again.', 'free-library' ),
			array(
				'status'   => $status,
				'provider' => $provider,
			)
		);
	}

	/**
	 * Admit an optional provider author-name list and sanitize each name.
	 *
	 * @param mixed  $value Raw provider author list.
	 * @param string $provider Provider key.
	 * @return list<string>|WP_Error Sanitized names or a finite provider error.
	 */
	private function normalize_book_author_names( $value, $provider ) {
		if ( null === $value ) {
			return array();
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
		}

		$names = array();
		foreach ( $value as $name ) {
			if ( ! is_string( $name ) ) {
				return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
			}

			$name = trim( sanitize_text_field( $name ) );
			if ( '' === $name ) {
				return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
			}
			$names[] = $name;
		}

		return $names;
	}

	/**
	 * Admit Open Library author objects and normalize their required names.
	 *
	 * @param mixed $value Raw Open Library authors value.
	 * @return list<string>|WP_Error Sanitized names or a finite provider error.
	 */
	private function openlibrary_detail_author_names( $value ) {
		if ( null === $value ) {
			return array();
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
		}

		$names = array();
		foreach ( $value as $author ) {
			if ( ! is_array( $author ) || ! array_key_exists( 'name', $author ) || ! is_string( $author['name'] ) ) {
				return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
			}
			$names[] = $author['name'];
		}

		return $this->normalize_book_author_names( $names, 'openlibrary' );
	}

	/**
	 * Test whether an optional metadata value is absent without treating zero as missing.
	 *
	 * @param mixed $value Provider metadata value.
	 * @return bool Whether the value is null, an empty string, or an empty array.
	 */
	private function book_metadata_value_is_missing( $value ) {
		return null === $value || '' === $value || ( is_array( $value ) && array() === $value );
	}

	/**
	 * Normalize an ISBN request value while retaining strict request-error behavior.
	 *
	 * @param mixed $value Raw ISBN value.
	 * @param bool  $strict Whether invalid input returns a request error.
	 * @return string|WP_Error Normalized ISBN, empty string, or strict validation error.
	 * @phpstan-return ($strict is true ? string|WP_Error : string)
	 */
	private function normalize_book_isbn( $value, $strict = true ) {
		$isbn = trim( (string) $value );
		$isbn = preg_replace( '/^ISBN(?:-(?:10|13))?\s*:\s*/i', '', $isbn );
		if ( ! preg_match( '/^[0-9X\s-]+$/i', $isbn ) ) {
			return $strict
				? new WP_Error( 'bad_request', __( 'Please provide a valid ISBN-10 or ISBN-13.', 'free-library' ), array( 'status' => 400 ) )
				: '';
		}

		$clean_isbn = strtoupper( preg_replace( '/[^0-9X]/i', '', $isbn ) );
		if ( ! preg_match( '/^(?:[0-9]{9}[0-9X]|[0-9]{13})$/', $clean_isbn ) ) {
			return $strict
				? new WP_Error( 'bad_request', __( 'Please provide a valid ISBN-10 or ISBN-13.', 'free-library' ), array( 'status' => 400 ) )
				: '';
		}
		return $clean_isbn;
	}

	/**
	 * Normalize an ISBN for provider identity comparisons.
	 *
	 * Provider identifiers are accepted only when their check digit is valid;
	 * the request parser intentionally remains the existing shape-only gate.
	 *
	 * @param mixed $value Raw provider or request ISBN value.
	 * @return string Checksum-valid normalized ISBN, or an empty string.
	 */
	private function normalize_matching_book_isbn( $value ) {
		$isbn = $this->normalize_book_isbn( $value, false );
		if ( '' === $isbn || ! Free_Library_Bibliographic_Identifiers::valid_isbn( $isbn ) ) {
			return '';
		}
		return $isbn;
	}

	/**
	 * Check optional provider identifiers when they are present.
	 *
	 * @param mixed  $data Raw optional provider response data.
	 * @param string $requested Normalized requested ISBN.
	 * @return bool Whether no optional identifier contradicts the request.
	 */
	private function book_optional_isbn_matches( $data, $requested ) {
		if ( ! is_array( $data ) ) {
			return false;
		}

		$containers = array( $data );
		if ( array_key_exists( 'identifiers', $data ) ) {
			if ( ! is_array( $data['identifiers'] ) ) {
				return false;
			}
			$containers[] = $data['identifiers'];
		}

		$has_isbn = false;
		foreach ( $containers as $container ) {
			foreach ( array( 'isbn_13', 'isbn_10' ) as $identifier_key ) {
				if ( ! array_key_exists( $identifier_key, $container ) ) {
					continue;
				}
				$values = is_array( $container[ $identifier_key ] ) ? $container[ $identifier_key ] : array( $container[ $identifier_key ] );
				foreach ( $values as $value ) {
					$has_isbn = true;
					if ( is_string( $value ) && $this->book_isbn_equivalent( $requested, $value ) ) {
						return true;
					}
				}
			}
		}

		return ! $has_isbn;
	}

	/**
	 * Compare two raw ISBN values after checksum-valid normalization.
	 *
	 * @param mixed $requested Requested ISBN value.
	 * @param mixed $candidate Candidate provider ISBN value.
	 * @return bool Whether both values identify the same ISBN edition.
	 */
	private function book_isbn_equivalent( $requested, $candidate ) {
		$requested = $this->normalize_matching_book_isbn( $requested );
		$candidate = $this->normalize_matching_book_isbn( $candidate );
		if ( '' === $requested || '' === $candidate ) {
			return false;
		}
		if ( $requested === $candidate ) {
			return true;
		}

		if ( 10 === strlen( $requested ) ) {
			return Free_Library_Bibliographic_Identifiers::isbn10_to_13( $requested ) === $candidate;
		}
		if ( 10 === strlen( $candidate ) ) {
			return Free_Library_Bibliographic_Identifiers::isbn10_to_13( $candidate ) === $requested;
		}

		return false;
	}

	/**
	 * Build a provider catalogue/search link from checksum-valid ISBN data.
	 *
	 * Provider URLs are intentionally derived from normalized ISBN identity;
	 * arbitrary provider URLs are never copied into the consumer response.
	 *
	 * @param string $provider Provider key.
	 * @param string $isbn13 Candidate ISBN-13 value.
	 * @param string $isbn10 Candidate ISBN-10 value.
	 * @return string Safe provider catalogue link, or an empty string.
	 */
	private function book_isbn_info_link( $provider, $isbn13 = '', $isbn10 = '' ) {
		$normalized_isbn = '';
		foreach ( array( $isbn13, $isbn10 ) as $candidate ) {
			$normalized_isbn = $this->normalize_matching_book_isbn( $candidate );
			if ( '' !== $normalized_isbn ) {
				break;
			}
		}

		if ( '' === $normalized_isbn ) {
			return '';
		}

		if ( 'google' === $provider ) {
			return 'https://books.google.com/books?vid=ISBN' . rawurlencode( $normalized_isbn );
		}
		if ( 'openlibrary' === $provider ) {
			return 'https://openlibrary.org/isbn/' . rawurlencode( $normalized_isbn );
		}

		return '';
	}

	/**
	 * Read a description from a string or the provider's value wrapper.
	 *
	 * @param mixed $value Raw provider description.
	 * @return string Description text, or an empty string.
	 */
	private function book_description_value( $value ) {
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) && is_string( $value['value'] ?? null ) && '' !== trim( $value['value'] ) ) {
			return $value['value'];
		}
		return '';
	}

	/**
	 * Validate an Open Library edition or work key and return its path.
	 *
	 * @param mixed  $value Raw provider resource key or URL.
	 * @param string $resource Expected resource family.
	 * @return string Validated resource path, or an empty string.
	 */
	private function openlibrary_resource_path( $value, $resource ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value   = trim( $value );
		$pattern = 'books' === $resource
			? '#^/books/OL[0-9]+M$#'
			: '#^/works/OL[0-9]+W$#';
		if ( preg_match( $pattern, $value ) ) {
			return $value;
		}

		// The API commonly returns an absolute Open Library URL. Accept only
		// that fixed origin and the same strict path shape, then rebuild the
		// request URL from the validated path.
		$origin_pattern = 'books' === $resource
			? '#^https://openlibrary\.org(/books/OL[0-9]+M)$#i'
			: '#^https://openlibrary\.org(/works/OL[0-9]+W)$#i';
		if ( preg_match( $origin_pattern, $value, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Find the first valid Open Library resource path in a provider list.
	 *
	 * @param mixed  $values Raw provider resource list.
	 * @param string $resource Expected resource family.
	 * @return string Validated resource path, or an empty string.
	 */
	private function openlibrary_first_resource_path( $values, $resource ) {
		if ( ! is_array( $values ) ) {
			return '';
		}
		foreach ( $values as $value ) {
			if ( is_array( $value ) ) {
				$value = $value['key'] ?? '';
			}
			$path = $this->openlibrary_resource_path( $value, $resource );
			if ( '' !== $path ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Build a cover URL from the first valid Open Library cover identifier.
	 *
	 * @param mixed $data Raw provider metadata.
	 * @return string Cover URL, or an empty string.
	 */
	private function openlibrary_cover_url( $data ) {
		if ( ! is_array( $data ) || ! is_array( $data['covers'] ?? null ) ) {
			return '';
		}
		foreach ( $data['covers'] as $cover_id ) {
			if ( is_int( $cover_id ) || ( is_string( $cover_id ) && preg_match( '/^[0-9]+$/', $cover_id ) ) ) {
				$cover_id = (int) $cover_id;
				if ( $cover_id > 0 ) {
					return 'https://covers.openlibrary.org/b/id/' . $cover_id . '-L.jpg';
				}
			}
		}
		return '';
	}

	/**
	 * Admit a provider thumbnail URL as HTTPS with a host.
	 *
	 * @param mixed  $url Raw provider value.
	 * @param string $provider Provider key.
	 * @return string|WP_Error Trimmed URL, empty string, or invalid response.
	 */
	private function book_thumbnail_url( $url, $provider ) {
		if ( null === $url || '' === $url ) {
			return '';
		}
		if ( ! is_string( $url ) ) {
			return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
		}
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || '' === (string) ( $parts['host'] ?? '' ) ) {
			return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
		}
		return $url;
	}

	/**
	 * Sanitize a title and append a non-duplicated subtitle.
	 *
	 * @param mixed $title Raw provider title.
	 * @param mixed $subtitle Raw provider subtitle.
	 * @return string Sanitized composed title.
	 */
	private function compose_book_title( $title, $subtitle = '' ) {
		$title    = sanitize_text_field( $title );
		$subtitle = sanitize_text_field( $subtitle );
		if ( '' === $subtitle || false !== stripos( $title, $subtitle ) ) {
			return $title;
		}
		return $title . ': ' . $subtitle;
	}

	/**
	 * Title and subtitle apart, for a brief lookup; they stand in for the joined title.
	 *
	 * @param array<array-key,mixed> $info Provider record with a title.
	 * @return array<string,string> Empty unless the lookup is brief.
	 */
	private function brief_title( array $info ): array {
		return $this->brief ? array(
			'title'    => sanitize_text_field( $info['title'] ),
			'subtitle' => sanitize_text_field( $info['subtitle'] ?? '' ),
		) : array();
	}

	/**
	 * Attach the selected provider to a book search result and its books.
	 *
	 * @param array<string, mixed> $results Provider search result.
	 * @param string               $provider Selected provider key.
	 * @return array<string, mixed> Result with provider identity attached.
	 */
	private function book_search_with_provider( $results, $provider ) {
		$results['provider'] = $provider;
		foreach ( (array) ( $results['books'] ?? array() ) as $index => $book ) {
			if ( is_array( $book ) ) {
				$results['books'][ $index ]['provider'] = $provider;
			}
		}
		return $results;
	}

	/**
	 * Build the existing provider-specific ISBN not-found error.
	 *
	 * @param string $provider Provider key.
	 * @return WP_Error Provider-specific not-found error.
	 */
	private function book_not_found( $provider ) {
		$message = 'google' === $provider
			? __( 'No book found for this ISBN with Google Books.', 'free-library' )
			: __( 'No book found for this ISBN with Open Library.', 'free-library' );
		return new WP_Error(
			'not_found',
			$message,
			array(
				'status'   => 404,
				'provider' => $provider,
			)
		);
	}

	/**
	 * Search Google Books and validate its response envelope.
	 *
	 * @param string $query Sanitized book query.
	 * @param string $search_by Selected search field.
	 * @param int    $page Requested page.
	 * @param bool   $exact Whether to quote non-ISBN queries.
	 * @return array{books: list<array<string, mixed>>, pagination: array{total_pages: int, current_page: int}}|WP_Error Search result or provider error.
	 */
	private function search_google_books( $query, $search_by, $page, $exact = false ) {
		$books   = array();
		$api_key = get_option( 'free_library_google_api_key' );
		if ( empty( $api_key ) ) {
			return $this->book_provider_error( 'google', 'book_provider_unconfigured', 503 );
		}

		$items_per_page = 10;
		$start_index    = ( $page - 1 ) * $items_per_page;

		$search_query = ( $exact && 'isbn' !== $search_by ) ? '"' . $query . '"' : $query;
		$search_term  = '';
		switch ( $search_by ) {
			case 'author':
				$search_term = 'inauthor:' . ( $exact ? $search_query : '(' . $search_query . ')' );
				break;
			case 'isbn':
				$search_term = 'isbn:' . $query;
				break;
			case 'title':
				$search_term = 'intitle:' . ( $exact ? $search_query : '(' . $search_query . ')' );
				break;
			case 'all':
			default:
				$search_term = $search_query;
				break;
		}

		$request_url = 'https://www.googleapis.com/books/v1/volumes?q=' . urlencode( $search_term ) . '&key=' . urlencode( $api_key ) . '&printType=books&maxResults=' . $items_per_page . '&startIndex=' . $start_index;
		$data        = $this->book_json_get( 'google', $request_url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$pagination = array(
			'total_pages'  => 0,
			'current_page' => $page,
		);

		if ( ! array_key_exists( 'totalItems', $data ) || ! is_numeric( $data['totalItems'] ) || (float) $data['totalItems'] < 0 ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}

		$total_items               = (int) $data['totalItems'];
		$pagination['total_pages'] = (int) ceil( $total_items / $items_per_page );
		$has_items                 = array_key_exists( 'items', $data );
		$native_items_present      = is_object( $this->book_json_native ) && property_exists( $this->book_json_native, 'items' );
		if ( $has_items && ( ! $native_items_present || ! is_array( $this->book_json_native->items ) || ! is_array( $data['items'] ) ) ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}
		if ( ! $has_items ) {
			if ( $total_items > 0 && 1 === (int) $page ) {
				return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
			}
			return array(
				'books'      => array(),
				'pagination' => $pagination,
			);
		}
		if ( $total_items > 0 && empty( $data['items'] ) && 1 === (int) $page ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}

		foreach ( $data['items'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['volumeInfo'] ) || ! is_array( $item['volumeInfo'] ) || empty( $item['volumeInfo']['title'] ) ) {
				return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
			}

			$vol_info     = $item['volumeInfo'];
			$author_names = $this->normalize_book_author_names( $vol_info['authors'] ?? null, 'google' );
			if ( is_wp_error( $author_names ) ) {
				return $author_names;
			}

			$publication_date = '';
			if ( array_key_exists( 'publishedDate', $vol_info ) && null !== $vol_info['publishedDate'] ) {
				if ( ! is_string( $vol_info['publishedDate'] ) ) {
					return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
				}
				$publication_date = sanitize_text_field( $vol_info['publishedDate'] );
			}

			$isbn10 = '';
			$isbn13 = '';
			if ( array_key_exists( 'industryIdentifiers', $vol_info ) ) {
				if ( ! is_array( $vol_info['industryIdentifiers'] ) ) {
					return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
				}
				foreach ( $vol_info['industryIdentifiers'] as $identifier ) {
					if ( ! is_array( $identifier ) ) {
						return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
					}
					$identifier_type  = $identifier['type'] ?? '';
					$identifier_value = $identifier['identifier'] ?? null;
					if ( in_array( $identifier_type, array( 'ISBN_10', 'ISBN_13' ), true ) && ! is_string( $identifier_value ) ) {
						return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
					}
					if ( 'ISBN_10' === $identifier_type ) {
						$isbn10 = $identifier_value;
					}
					if ( 'ISBN_13' === $identifier_type ) {
						$isbn13 = $identifier_value;
					}
				}
			}

			// Keep the established behavior of omitting provider items that
			// have no ISBN, while treating malformed item envelopes as errors.
			if ( empty( $isbn10 ) && empty( $isbn13 ) ) {
				continue;
			}

			$image_links   = is_array( $vol_info['imageLinks'] ?? null ) ? $vol_info['imageLinks'] : array();
			$thumbnail_url = $this->book_thumbnail_url( $image_links['smallThumbnail'] ?? null, 'google' );
			if ( is_wp_error( $thumbnail_url ) ) {
				return $thumbnail_url;
			}
			$title   = $this->compose_book_title( $vol_info['title'], $vol_info['subtitle'] ?? '' );
			$books[] = array(
				'title'            => $title,
				'author_names'     => $author_names,
				'author'           => implode( ', ', $author_names ),
				'year'             => '' !== $publication_date ? substr( $publication_date, 0, 4 ) : '',
				'publication_date' => $publication_date,
				'isbn10'           => $isbn10,
				'isbn13'           => $isbn13,
				'thumbnail_url'    => $thumbnail_url,
				'infoLink'         => $this->book_isbn_info_link( 'google', $isbn13, $isbn10 ),
				'source'           => 'Google Books',
			);
		}
		return array(
			'books'      => $books,
			'pagination' => $pagination,
		);
	}

	/**
	 * Search Open Library and validate its response envelope.
	 *
	 * @param string $query Sanitized book query.
	 * @param string $search_by Selected search field.
	 * @param int    $page Requested page.
	 * @param bool   $exact Whether to quote non-ISBN queries.
	 * @return array{books: list<array<string, mixed>>, pagination: array{total_pages: int, current_page: int}}|WP_Error Search result or provider error.
	 */
	private function search_open_library( $query, $search_by, $page, $exact = false ) {
		$books          = array();
		$items_per_page = 10;

		$search_query = ( $exact && 'isbn' !== $search_by ) ? '"' . $query . '"' : $query;
		$search_param = '';
		switch ( $search_by ) {
			case 'author':
				$search_param = 'author=' . urlencode( $search_query );
				break;
			case 'isbn':
				$search_param = 'isbn=' . urlencode( str_replace( '-', '', $query ) );
				break;
			case 'title':
				$search_param = 'title=' . urlencode( $search_query );
				break;
			case 'all':
			default:
				$search_param = 'q=' . urlencode( $search_query );
				break;
		}

		$request_url = 'https://openlibrary.org/search.json?' . $search_param . '&page=' . $page . '&limit=' . $items_per_page . '&fields=title,subtitle,author_name,first_publish_year,isbn,cover_i';
		$data        = $this->book_json_get( 'openlibrary', $request_url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$pagination = array(
			'total_pages'  => 0,
			'current_page' => $page,
		);

		$native_docs_present = is_object( $this->book_json_native ) && property_exists( $this->book_json_native, 'docs' );
		if ( ! array_key_exists( 'numFound', $data ) || ! is_numeric( $data['numFound'] ) || (float) $data['numFound'] < 0 || ! array_key_exists( 'docs', $data ) || ! $native_docs_present || ! is_array( $this->book_json_native->docs ) || ! is_array( $data['docs'] ) ) {
			return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
		}

		$total_items               = (int) $data['numFound'];
		$pagination['total_pages'] = (int) ceil( $total_items / $items_per_page );
		foreach ( $data['docs'] as $doc ) {
			if ( ! is_array( $doc ) || empty( $doc['title'] ) ) {
				return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
			}
			$author_names = $this->normalize_book_author_names( $doc['author_name'] ?? null, 'openlibrary' );
			if ( is_wp_error( $author_names ) ) {
				return $author_names;
			}

			$year = $doc['first_publish_year'] ?? null;
			if ( null !== $year && ! is_int( $year ) && ! is_string( $year ) ) {
				return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
			}
			$publication_date = null === $year ? '' : sanitize_text_field( (string) $year );

			if ( empty( $doc['isbn'] ) || ! is_array( $doc['isbn'] ) ) {
				continue;
			}

			$isbn10 = '';
			$isbn13 = '';
			foreach ( $doc['isbn'] as $isbn_val ) {
				if ( ! is_string( $isbn_val ) && ! is_int( $isbn_val ) ) {
					return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
				}
				$clean_isbn = strtoupper( preg_replace( '/[^0-9X]/i', '', (string) $isbn_val ) );
				if ( strlen( $clean_isbn ) === 10 ) {
					$isbn10 = $clean_isbn;
				}
				if ( strlen( $clean_isbn ) === 13 ) {
					$isbn13 = $clean_isbn;
				}
			}

			if ( empty( $isbn10 ) && empty( $isbn13 ) ) {
				continue;
			}

			$cover_id = $doc['cover_i'] ?? null;
			if ( null !== $cover_id && ! is_int( $cover_id ) ) {
				return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
			}

			$books[] = array(
				'title'            => $this->compose_book_title( $doc['title'], $doc['subtitle'] ?? '' ),
				'author_names'     => $author_names,
				'author'           => implode( ', ', $author_names ),
				'year'             => null === $year ? '' : $year,
				'publication_date' => $publication_date,
				'isbn10'           => $isbn10,
				'isbn13'           => $isbn13,
				'thumbnail_url'    => null !== $cover_id && $cover_id > 0 ? 'https://covers.openlibrary.org/b/id/' . $cover_id . '-S.jpg' : '',
				'infoLink'         => $this->book_isbn_info_link( 'openlibrary', $isbn13, $isbn10 ),
				'source'           => 'Open Library',
			);
		}
		return array(
			'books'      => $books,
			'pagination' => $pagination,
		);
	}

	/**
	 * Fetch a matching Google Books edition by ISBN.
	 *
	 * @param string $isbn Validated requested ISBN.
	 * @return array{title: string, author_names: list<string>, author: string, publication_date: string, publisher: string, description: string, page_count: int|string, language: string, thumbnail_url: string, infoLink: string, isbn: string, provider: 'google'}|WP_Error Matching book data or a provider error.
	 */
	private function fetch_from_google_by_isbn( $isbn ) {
		$api_key = get_option( 'free_library_google_api_key' );
		if ( empty( $api_key ) ) {
			return $this->book_provider_error( 'google', 'book_provider_unconfigured', 503 );
		}

		$request_url = 'https://www.googleapis.com/books/v1/volumes?q=isbn:' . urlencode( $isbn ) . '&key=' . urlencode( $api_key );
		$data        = $this->book_json_get( 'google', $request_url );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! array_key_exists( 'totalItems', $data ) || ! is_numeric( $data['totalItems'] ) || (float) $data['totalItems'] < 0 ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}
		$native_items_present = is_object( $this->book_json_native ) && property_exists( $this->book_json_native, 'items' );
		if ( ! array_key_exists( 'items', $data ) || ! $native_items_present ) {
			if ( (float) $data['totalItems'] > 0 ) {
				return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
			}
			return $this->book_not_found( 'google' );
		}
		if ( ! is_array( $this->book_json_native->items ) || ! is_array( $data['items'] ) ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}
		if ( empty( $data['items'] ) ) {
			return (float) $data['totalItems'] > 0
				? $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 )
				: $this->book_not_found( 'google' );
		}
		// ISBN queries may return several editions. Select the first volume
		// with a valid identifier equivalent to the requested ISBN instead of
		// assuming Google's first item is the requested edition.
		$book_info    = null;
		$matched_isbn = '';
		foreach ( $data['items'] as $item ) {
			if ( ! is_array( $item ) || ! is_array( $item['volumeInfo'] ?? null ) || empty( $item['volumeInfo']['title'] ) ) {
				return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
			}

			$candidate_info = $item['volumeInfo'];
			if ( ! array_key_exists( 'industryIdentifiers', $candidate_info ) || ! is_array( $candidate_info['industryIdentifiers'] ) ) {
				continue;
			}

			$candidate_isbns = array();
			foreach ( $candidate_info['industryIdentifiers'] as $identifier ) {
				if ( ! is_array( $identifier ) || ! is_string( $identifier['identifier'] ?? null ) ) {
					continue;
				}
				if ( in_array( $identifier['type'] ?? '', array( 'ISBN_10', 'ISBN_13' ), true ) ) {
					$candidate_isbns[] = $identifier['identifier'];
				}
			}
			foreach ( $candidate_isbns as $candidate_isbn ) {
				if ( $this->book_isbn_equivalent( $isbn, $candidate_isbn ) ) {
					$book_info    = $candidate_info;
					$matched_isbn = $this->normalize_matching_book_isbn( $candidate_isbn );
					break 2;
				}
			}
		}

		if ( null === $book_info ) {
			return $this->book_not_found( 'google' );
		}

		$author_names = $this->normalize_book_author_names( $book_info['authors'] ?? null, 'google' );
		if ( is_wp_error( $author_names ) ) {
			return $author_names;
		}

		if ( array_key_exists( 'imageLinks', $book_info ) && null !== $book_info['imageLinks'] && ! is_array( $book_info['imageLinks'] ) ) {
			return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
		}

		$date = '';
		if ( array_key_exists( 'publishedDate', $book_info ) && null !== $book_info['publishedDate'] ) {
			if ( ! is_string( $book_info['publishedDate'] ) ) {
				return $this->book_provider_error( 'google', 'book_provider_invalid_response', 502 );
			}
			$date = sanitize_text_field( $book_info['publishedDate'] );
		}

		// Prefer a valid matching ISBN-13, then ISBN-10. The selected value is
		// always equivalent to the request because selecting the volume above
		// required a matching provider identifier.
		$isbn13 = '';
		$isbn10 = '';
		foreach ( $book_info['industryIdentifiers'] as $id ) {
			if ( ! is_array( $id ) || ! is_string( $id['identifier'] ?? null ) ) {
				continue;
			}
			if ( 'ISBN_13' === ( $id['type'] ?? '' ) ) {
				$isbn13 = $id['identifier'];
			}
			if ( 'ISBN_10' === ( $id['type'] ?? '' ) ) {
				$isbn10 = $id['identifier'];
			}
		}
		$final_isbn = '' !== $matched_isbn ? $matched_isbn : $isbn;
		foreach ( array( $isbn13, $isbn10 ) as $candidate_isbn ) {
			if ( '' !== $candidate_isbn && $this->book_isbn_equivalent( $isbn, $candidate_isbn ) ) {
				$final_isbn = $this->normalize_matching_book_isbn( $candidate_isbn );
				break;
			}
		}

		$description   = $this->book_description_value( $book_info['description'] ?? '' );
		$thumbnail_url = '';
		$image_links   = is_array( $book_info['imageLinks'] ?? null ) ? $book_info['imageLinks'] : array();
		$page_count    = is_numeric( $book_info['pageCount'] ?? null ) ? intval( $book_info['pageCount'] ) : '';
		$language      = free_library_normalize_language_code( $book_info['language'] ?? null, 'und' );
		if ( 'und' === $language ) {
			$language = '';
		}
		if ( is_string( $image_links['thumbnail'] ?? null ) ) {
			$thumbnail_url = str_replace( 'http://', 'https://', $image_links['thumbnail'] );
			if ( false !== stripos( $thumbnail_url, 'no_cover_thumb.gif' ) ) {
				$thumbnail_url = '';
			} else {
				$thumbnail_url = $this->book_thumbnail_url( $thumbnail_url, 'google' );
				if ( is_wp_error( $thumbnail_url ) ) {
					return $thumbnail_url;
				}
			}
		}

		return $this->brief_title( $book_info ) + array(
			'title'            => $this->compose_book_title( $book_info['title'], $book_info['subtitle'] ?? '' ),
			'author_names'     => $author_names,
			'author'           => implode( ', ', $author_names ),
			'publication_date' => $date,
			'publisher'        => ! empty( $book_info['publisher'] ) ? sanitize_text_field( $book_info['publisher'] ) : '',
			'description'      => '' !== $description ? wp_kses_post( $description ) : '',
			'page_count'       => $page_count,
			'language'         => $language,
			'thumbnail_url'    => $thumbnail_url,
			'infoLink'         => $this->book_isbn_info_link( 'google', $final_isbn ),
			'isbn'             => $final_isbn,
			'provider'         => 'google',
		);
	}

	/**
	 * Fetch an Open Library edition by ISBN and enrich sparse metadata.
	 *
	 * @param string $isbn Validated requested ISBN.
	 * @return array{title: string, author_names: list<string>, author: string, publication_date: string, publisher: string, description: string, page_count: int|string, language: string, thumbnail_url: string, infoLink: string, isbn: string, provider: 'openlibrary'}|WP_Error Matching book data or a provider error.
	 */
	private function fetch_from_openlibrary_by_isbn( $isbn ) {
		// Use the ISBN API directly via bibkeys.
		$ol_request_url = 'https://openlibrary.org/api/books?bibkeys=ISBN:' . urlencode( $isbn ) . '&format=json&jscmd=data';
		$ol_data        = $this->book_json_get( 'openlibrary', $ol_request_url );
		if ( is_wp_error( $ol_data ) ) {
			return $ol_data;
		}
		$ol_book_key = 'ISBN:' . $isbn;

		if ( empty( $ol_data ) || ! isset( $ol_data[ $ol_book_key ] ) ) {
			return $this->book_not_found( 'openlibrary' );
		}

		$ol_book_info     = $ol_data[ $ol_book_key ];
		$native_book_info = is_object( $this->book_json_native ) && property_exists( $this->book_json_native, $ol_book_key )
			? $this->book_json_native->{$ol_book_key}
			: null;
		if ( ( ! is_array( $native_book_info ) && ! is_object( $native_book_info ) ) || ! is_array( $ol_book_info ) || empty( $ol_book_info['title'] ) ) {
			return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
		}

		// The exact ISBN response key is authoritative. If the provider also
		// supplies ISBN identifiers, reject the record when none is
		// equivalent to the requested identity rather than importing a
		// contradictory edition.
		$returned_isbns    = array();
		$has_returned_isbn = false;
		$identifiers       = $ol_book_info['identifiers'] ?? null;
		if ( null !== $identifiers && ! is_array( $identifiers ) ) {
			return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
		}
		foreach ( array( 'isbn_13', 'isbn_10' ) as $identifier_key ) {
			if ( ! is_array( $identifiers ) || ! array_key_exists( $identifier_key, $identifiers ) ) {
				continue;
			}
			$values = is_array( $identifiers[ $identifier_key ] ) ? $identifiers[ $identifier_key ] : array( $identifiers[ $identifier_key ] );
			foreach ( $values as $value ) {
				$has_returned_isbn = true;
				if ( is_string( $value ) ) {
					$returned_isbns[] = $value;
				}
			}
		}
		$matched_isbn = '';
		foreach ( $returned_isbns as $returned_isbn ) {
			if ( $this->book_isbn_equivalent( $isbn, $returned_isbn ) ) {
				$matched_isbn = $this->normalize_matching_book_isbn( $returned_isbn );
				break;
			}
		}
		if ( $has_returned_isbn && '' === $matched_isbn ) {
			return $this->book_not_found( 'openlibrary' );
		}

		// Open Library authors are objects {name: "...", url: "..."}.
		$author_names = $this->openlibrary_detail_author_names( $ol_book_info['authors'] ?? null );
		if ( is_wp_error( $author_names ) ) {
			return $author_names;
		}

		$date = '';
		if ( array_key_exists( 'publish_date', $ol_book_info ) && null !== $ol_book_info['publish_date'] ) {
			if ( ! is_string( $ol_book_info['publish_date'] ) ) {
				return $this->book_provider_error( 'openlibrary', 'book_provider_invalid_response', 502 );
			}
			$date = sanitize_text_field( $ol_book_info['publish_date'] );
		}

		// Keep the request identity when the response has no ISBN list. Any
		// returned canonical value has already been proved equivalent above.
		$final_isbn = '' !== $matched_isbn ? $matched_isbn : $isbn;

		$description   = $this->book_description_value( $ol_book_info['description'] ?? '' );
		$thumbnail_url = '';
		$page_count    = is_numeric( $ol_book_info['number_of_pages'] ?? null ) ? intval( $ol_book_info['number_of_pages'] ) : '';
		if ( is_array( $ol_book_info['cover'] ?? null ) && is_string( $ol_book_info['cover']['large'] ?? null ) ) {
			$thumbnail_url = $ol_book_info['cover']['large'];
		}

		// jscmd=data often omits the full description. This fixed shape follows
		// at most two optional JSON lookups: one edition and, only when its
		// description remains missing, one work. Optional failures retain the
		// successful bibkeys metadata.
		$edition_path = '';
		foreach ( array( 'url', 'key', 'edition_key' ) as $edition_field ) {
			if ( '' !== ( $ol_book_info[ $edition_field ] ?? '' ) ) {
				$edition_path = $this->openlibrary_resource_path( $ol_book_info[ $edition_field ], 'books' );
				if ( '' !== $edition_path ) {
					break;
				}
			}
		}
		if ( '' === $edition_path && is_array( $identifiers['openlibrary'] ?? null ) ) {
			foreach ( $identifiers['openlibrary'] as $edition_id ) {
				if ( is_string( $edition_id ) && preg_match( '/^OL[0-9]+M$/', $edition_id ) ) {
					$candidate_path = $this->openlibrary_resource_path( '/books/' . $edition_id, 'books' );
					if ( '' !== $candidate_path ) {
						$edition_path = $candidate_path;
						break;
					}
				}
			}
		}
		if ( ! $this->brief && ( '' === $description || '' === $thumbnail_url ) && '' !== $edition_path ) {
			$edition_data = $this->book_json_get( 'openlibrary', 'https://openlibrary.org' . $edition_path . '.json' );
			if ( ! is_wp_error( $edition_data ) && ! $this->book_optional_isbn_matches( $edition_data, $isbn ) ) {
				// A contradicted edition must not become the book's source link.
				$edition_path = '';
			}
			if ( ! is_wp_error( $edition_data ) && $this->book_optional_isbn_matches( $edition_data, $isbn ) ) {
				if ( '' === $description ) {
					$description = $this->book_description_value( $edition_data['description'] ?? '' );
				}
				if ( '' === $thumbnail_url ) {
					$thumbnail_url = $this->openlibrary_cover_url( $edition_data );
				}

				// Only a missing description justifies following the first
				// strictly valid work key. Malformed or external keys cause
				// no request and leave the edition metadata intact.
				if ( '' === $description ) {
					$work_path = $this->openlibrary_first_resource_path( $edition_data['works'] ?? array(), 'works' );
					if ( '' !== $work_path ) {
						$work_data = $this->book_json_get( 'openlibrary', 'https://openlibrary.org' . $work_path . '.json' );
						if ( ! is_wp_error( $work_data ) ) {
							$description = $this->book_description_value( $work_data['description'] ?? '' );
							if ( '' === $thumbnail_url ) {
								$thumbnail_url = $this->openlibrary_cover_url( $work_data );
							}
						}
					}
				}
			}
		}

		$info_link = '' !== $edition_path
			? 'https://openlibrary.org' . $edition_path
			: $this->book_isbn_info_link( 'openlibrary', $final_isbn );

		return $this->brief_title( $ol_book_info ) + array(
			'title'            => $this->compose_book_title( $ol_book_info['title'], $ol_book_info['subtitle'] ?? '' ),
			'author_names'     => $author_names,
			'author'           => implode( ', ', $author_names ),
			'publication_date' => $date,
			'publisher'        => ! empty( $ol_book_info['publishers'][0]['name'] ) ? sanitize_text_field( $ol_book_info['publishers'][0]['name'] ) : '',
			'description'      => '' !== $description ? wp_kses_post( $description ) : '',
			'page_count'       => $page_count,
			'language'         => '', // Not reliably returned in jscmd=data top level.
			'thumbnail_url'    => $thumbnail_url,
			'infoLink'         => $info_link,
			'isbn'             => $final_isbn,
			'provider'         => 'openlibrary',
		);
	}

	/**
	 * Read the current time used by the provider budget.
	 *
	 * @return float Seconds.
	 */
	protected function provider_now(): float {
		return microtime( true );
	}

	/**
	 * Fetch and validate one provider JSON object with a finite retry budget.
	 *
	 * @param string $provider Provider key.
	 * @param string $url Safe provider URL.
	 * @return array<array-key, mixed>|WP_Error Associative JSON object or provider error.
	 */
	private function book_json_get( $provider, $url ) {
		$transient_statuses = array( 408, 500, 502, 503, 504 );
		// One deadline covers the whole lookup chain: a primary provider,
		// its edition and work enrichment and a secondary provider can
		// otherwise each spend their own retry timeouts.
		if ( null === $this->provider_deadline ) {
			$this->provider_deadline = $this->provider_now() + self::PROVIDER_TIME_BUDGET;
		}
		foreach ( array( 1, 2 ) as $attempt ) {
			// The wait counts, so it comes before the time left is read.
			if ( null !== $this->pacer ) {
				call_user_func( $this->pacer, $provider );
			}
			$remaining = $this->provider_deadline - $this->provider_now();
			$timeout   = (int) min( 'openlibrary' === $provider && 1 === $attempt ? 8 : 4, floor( max( 0, $remaining ) ) );
			if ( $timeout < 1 ) {
				return $this->book_provider_error( $provider );
			}
			$response = wp_safe_remote_get(
				$url,
				( $this->brief ? array( 'user-agent' => 'Carlina-Library/' . ( defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : '0' ) ) : array() ) + array(
					// OL occasionally needs more than four seconds to serve an
					// edition. Give its first attempt room; keep the retry short.
					'timeout'             => $timeout,
					'redirection'         => 3,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => 2 * 1024 * 1024,
					'headers'             => array( 'Accept' => 'application/json' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				if ( 1 === $attempt && $this->provider_deadline - $this->provider_now() > 0.2 ) {
					usleep( 200000 );
					continue;
				}
				return $this->book_provider_error( $provider );
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $status ) {
				if ( 429 === $status || 503 === $status ) {
					$retry_after     = function_exists( 'wp_remote_retrieve_header' ) ? wp_remote_retrieve_header( $response, 'retry-after' ) : '';
					$retry_after     = is_string( $retry_after ) ? $retry_after : '';
					$this->throttled = array(
						'provider'    => $provider,
						'retry_after' => $retry_after,
					);
					// A service that names a time is not asked again before it, and in the background never at once.
					if ( '' !== $retry_after || $this->brief ) {
						return $this->book_provider_error( $provider );
					}
				}
				if ( 1 === $attempt && in_array( $status, $transient_statuses, true ) && $this->provider_deadline - $this->provider_now() > 0.2 ) {
					usleep( 200000 );
					continue;
				}
				return $this->book_provider_error( $provider );
			}

			$body           = wp_remote_retrieve_body( $response );
			$decoded_object = json_decode( (string) $body );
			if ( JSON_ERROR_NONE !== json_last_error() || ! is_object( $decoded_object ) ) {
				return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
			}
			$decoded = json_decode( (string) $body, true );
			if ( ! is_array( $decoded ) ) {
				return $this->book_provider_error( $provider, 'book_provider_invalid_response', 502 );
			}
			$this->book_json_native = $decoded_object;
			return $decoded;
		}

		return $this->book_provider_error( $provider );
	}
}
