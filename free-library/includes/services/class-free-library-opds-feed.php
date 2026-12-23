<?php
/**
 * The catalogue as OPDS 1.2 documents.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Feeds and entries for one tree (the member's or the public one), read as the
 * current user. Who sees what is decided by the read and policy services.
 */
final class Free_Library_OPDS_Feed {
	const NAVIGATION  = 'application/atom+xml;profile=opds-catalog;kind=navigation';
	const ACQUISITION = 'application/atom+xml;profile=opds-catalog;kind=acquisition';
	const SEARCH      = 'application/opensearchdescription+xml';
	const PER_PAGE    = 30;

	/**
	 * Longest summary, in characters.
	 */
	const SUMMARY_LENGTH = 1000;

	/**
	 * Start one tree.
	 *
	 * @param string $base Address of the tree's root, ending in a slash.
	 */
	public function __construct( private readonly string $base ) {}

	/**
	 * The catalogue's lists, by path. Further lists belong here.
	 *
	 * @return array<string,array{title:string,rel:string,query:array<string,string>}>
	 */
	public static function lists(): array {
		return array(
			'new' => array(
				'title' => __( 'New', 'free-library' ),
				'rel'   => 'http://opds-spec.org/sort/new',
				'query' => array(
					'orderby' => 'date_created',
					'order'   => 'desc',
				),
			),
			'all' => array(
				'title' => __( 'All titles', 'free-library' ),
				'rel'   => 'subsection',
				'query' => array(
					'orderby' => 'title',
					'order'   => 'asc',
				),
			),
		);
	}

	/**
	 * The navigation feed at the root.
	 *
	 * @return string XML.
	 */
	public function root(): string {
		$feed    = $this->start_feed( $this->base, self::site_name(), self::NAVIGATION );
		$updated = '1970-01-01T00:00:00Z';
		$feed->add( 'updated', array(), $updated );
		foreach ( self::lists() as $path => $list ) {
			$entry = $feed->add( 'entry' );
			$entry->add( 'title', array(), $list['title'] );
			$entry->add( 'id', array(), $this->base . $path );
			$entry->add( 'updated', array(), $updated );
			$entry->add( 'content', array( 'type' => 'text' ), $list['title'] );
			$this->link( $entry, $list['rel'], $this->base . $path, self::ACQUISITION );
		}
		return $feed->document();
	}

	/**
	 * One page of a list.
	 *
	 * @param string $path Key of lists().
	 * @param int    $page Page number.
	 * @return string|WP_Error XML, or why the catalogue could not be read.
	 */
	public function listing( string $path, int $page ): string|WP_Error {
		$list = self::lists()[ $path ];
		return $this->acquisition( $path, $list['title'], array(), $list['query'], $page );
	}

	/**
	 * One page of search results.
	 *
	 * @param string $terms What was typed.
	 * @param int    $page  Page number.
	 * @return string|WP_Error XML, or why the catalogue could not be read.
	 */
	public function search( string $terms, int $page ): string|WP_Error {
		$terms = trim( mb_substr( sanitize_text_field( $terms ), 0, 200 ) );
		$query = '' === $terms ? null : array(
			'search'           => $terms,
			'search_mode'      => 'terms',
			'search_in'        => 'all',
			'orderby'          => 'search_relevance',
			'search_rank_term' => $terms,
		);
		return $this->acquisition( 'search', __( 'Search results', 'free-library' ), array( 'q' => $terms ), $query, $page );
	}

	/**
	 * The OpenSearch description.
	 *
	 * @return string XML.
	 */
	public function search_description(): string {
		$root = new Free_Library_OPDS_XML( 'OpenSearchDescription', array( 'xmlns' => 'http://a9.com/-/spec/opensearch/1.1/' ) );
		$root->add( 'ShortName', array(), mb_substr( self::site_name(), 0, 16 ) );
		$root->add( 'Description', array(), __( 'Search the catalogue', 'free-library' ) );
		$root->add( 'InputEncoding', array(), 'UTF-8' );
		$root->add( 'OutputEncoding', array(), 'UTF-8' );
		$root->add(
			'Url',
			array(
				'type'     => self::ACQUISITION,
				'template' => $this->base . 'search?q={searchTerms}',
			)
		);
		return $root->document();
	}

	/**
	 * The site's name as plain text.
	 *
	 * @return string
	 */
	public static function site_name(): string {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Build one page of an acquisition feed.
	 *
	 * @param string                    $path  Path below the root.
	 * @param string                    $title Feed title.
	 * @param array<string,string>      $keep  Query arguments every page link repeats.
	 * @param array<string,string>|null $query Catalogue query, or null for an empty result.
	 * @param int                       $page  Page number.
	 * @return string|WP_Error
	 */
	private function acquisition( string $path, string $title, array $keep, ?array $query, int $page ): string|WP_Error {
		$page    = max( 1, $page );
		$entries = array();
		$pages   = 0;
		if ( null !== $query ) {
			$result = ( new Free_Library_Item_Read_Service() )->get_document_file_items(
				$query + array(
					'page'      => $page,
					'per_page'  => self::PER_PAGE,
					'hierarchy' => 'omit',
				)
			);
			if ( is_wp_error( $result ) ) {
				// Words the site cannot search for simply match nothing.
				if ( 400 !== (int) ( $result->get_error_data()['status'] ?? 0 ) ) {
					return $result;
				}
			} else {
				$pages = (int) $result['pages'];
				foreach ( $result['data'] as $work ) {
					$row   = $result['rows'][ (int) $work['id'] ] ?? null;
					$files = $row ? $this->files( $row, $work ) : array();
					if ( array() !== $files ) {
						$entries[] = array( $work, $row, $files );
					}
				}
			}
		}

		$address = fn( int $number ): string => $this->base . $path . self::query_string( $keep + ( $number > 1 ? array( 'page' => (string) $number ) : array() ) );
		$feed    = $this->start_feed( $address( $page ), $title, self::ACQUISITION );
		$this->link( $feed, 'up', $this->base, self::NAVIGATION );
		if ( $page > 1 ) {
			$this->link( $feed, 'first', $address( 1 ), self::ACQUISITION );
			$this->link( $feed, 'previous', $address( $page - 1 ), self::ACQUISITION );
		}
		// Counted before works are dropped, so a short page never ends the list.
		if ( $page < $pages ) {
			$this->link( $feed, 'next', $address( $page + 1 ), self::ACQUISITION );
		}

		$updated = '1970-01-01T00:00:00Z';
		foreach ( $entries as list( $work, $row ) ) {
			$updated = max( $updated, self::updated( $row ) );
		}
		$feed->add( 'updated', array(), $updated );
		foreach ( $entries as list( $work, $row, $files ) ) {
			$this->entry( $feed, $work, $row, $files );
		}
		return $feed->document();
	}

	/**
	 * A feed with what every feed carries.
	 *
	 * @param string $address This feed's address, also its identifier.
	 * @param string $title   Feed title.
	 * @param string $type    Media type of this feed.
	 * @return Free_Library_OPDS_XML
	 */
	private function start_feed( string $address, string $title, string $type ): Free_Library_OPDS_XML {
		$feed = new Free_Library_OPDS_XML(
			'feed',
			array(
				'xmlns'      => 'http://www.w3.org/2005/Atom',
				'xmlns:dc'   => 'http://purl.org/dc/terms/',
				'xmlns:opds' => 'http://opds-spec.org/2010/catalog',
			)
		);
		$feed->add( 'id', array(), $address );
		$feed->add( 'title', array(), $title );
		$feed->add( 'author' )->add( 'name', array(), self::site_name() );
		$this->link( $feed, 'self', $address, $type );
		$this->link( $feed, 'start', $this->base, self::NAVIGATION );
		$this->link( $feed, 'search', $this->base . 'search.xml', self::SEARCH );
		return $feed;
	}

	/**
	 * Append a link element.
	 *
	 * @param Free_Library_OPDS_XML $parent_element Where to add it.
	 * @param string                $rel            Relation.
	 * @param string                $href           Address.
	 * @param string                $type           Media type.
	 * @param string                $title          Label, if any.
	 */
	private function link( Free_Library_OPDS_XML $parent_element, string $rel, string $href, string $type, string $title = '' ): void {
		$attributes = array(
			'rel'  => $rel,
			'href' => $href,
			'type' => $type,
		);
		if ( '' !== $title ) {
			$attributes['title'] = $title;
		}
		$parent_element->add( 'link', $attributes );
	}

	/**
	 * The files of one work the current user may download.
	 *
	 * @param object              $row  Stored item row.
	 * @param array<string,mixed> $work Read-service response.
	 * @return list<array<string,mixed>>
	 */
	private function files( object $row, array $work ): array {
		$projection = Free_Library_LMS_Projection_Classifier::classify( $row );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return array();
		}
		$decision = Free_Library_Policy_Service::decide_item_content_download( $row );
		if ( empty( $decision['allowed'] ) ) {
			return array();
		}
		return array_values( array_filter( (array) ( $work['versions'] ?? array() ), array( Free_Library_Document_Files::class, 'is_offered' ) ) );
	}

	/**
	 * One work.
	 *
	 * @param Free_Library_OPDS_XML     $feed  Feed to add to.
	 * @param array<string,mixed>       $work  Read-service response.
	 * @param object                    $row   Stored item row.
	 * @param list<array<string,mixed>> $files Files to offer.
	 */
	private function entry( Free_Library_OPDS_XML $feed, array $work, object $row, array $files ): void {
		$title    = self::title( $work );
		$authors  = self::authors( $work );
		$language = (string) ( $work['language_code'] ?? '' );
		$entry    = $feed->add( 'entry' );
		$entry->add( 'id', array(), 'tag:' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ',2026:item:' . (int) $work['id'] );
		$entry->add( 'title', array(), $title );
		$entry->add( 'updated', array(), self::updated( $row ) );
		$published = self::time( (string) ( $row->date_created ?? '' ) );
		if ( '' !== $published ) {
			$entry->add( 'published', array(), $published );
		}
		foreach ( $authors as $name ) {
			$entry->add( 'author' )->add( 'name', array(), $name );
		}
		if ( '' !== $language && 'und' !== $language ) {
			$entry->add( 'dc:language', array(), $language );
		}
		$issued = self::issued( $row );
		if ( '' !== $issued ) {
			$entry->add( 'dc:issued', array(), $issued );
		}
		if ( '' !== (string) ( $work['publisher'] ?? '' ) ) {
			$entry->add( 'dc:publisher', array(), (string) $work['publisher'] );
		}
		foreach ( self::identifiers( $work ) as $identifier ) {
			$entry->add( 'dc:identifier', array(), $identifier );
		}
		foreach ( self::categories( $work ) as $category ) {
			$entry->add(
				'category',
				array(
					'term'  => $category,
					'label' => $category,
				)
			);
		}
		$summary = self::plain( (string) ( $work['description'] ?? '' ) );
		if ( '' !== $summary ) {
			$entry->add( 'summary', array( 'type' => 'text' ), mb_substr( $summary, 0, self::SUMMARY_LENGTH ) );
		}
		if ( '' !== (string) ( $work['permalink'] ?? '' ) ) {
			$this->link( $entry, 'alternate', (string) $work['permalink'], 'text/html' );
		}
		$name = sanitize_file_name( mb_substr( $title . ( $authors ? ' - ' . $authors[0] : '' ), 0, 100 ) );
		$name = rawurlencode( '' === $name ? 'book' : $name );
		foreach ( $files as $file ) {
			$format = (string) Free_Library_Document_Files::format_of( (string) $file['file_type'], (string) ( $file['original_filename'] ?? '' ) );
			$label  = '';
			if ( count( $files ) > 1 ) {
				$label = implode(
					', ',
					array_filter(
						array(
							strtoupper( $format ),
							(string) ( $file['language_label'] ?? '' ),
							(string) ( $file['variant_label'] ?? '' ),
						)
					)
				);
			}
			$this->link(
				$entry,
				'http://opds-spec.org/acquisition',
				$this->base . 'file/' . (int) $file['id'] . '/' . $name . '.' . $format,
				Free_Library_Document_Files::MEDIA_TYPES[ $format ],
				$label
			);
		}
	}

	/**
	 * A part is named after the whole as well, unless its title already is.
	 *
	 * @param array<string,mixed> $work Read-service response.
	 * @return string
	 */
	private static function title( array $work ): string {
		$title = (string) ( $work['title'] ?? '' );
		$whole = self::plain( (string) ( $work['parent_title'] ?? '' ) );
		return '' === $whole || 0 === mb_stripos( $title, $whole ) ? $title : $whole . ': ' . $title;
	}

	/**
	 * Names of the authors, or of everyone credited when none is an author.
	 *
	 * @param array<string,mixed> $work Read-service response.
	 * @return list<string>
	 */
	private static function authors( array $work ): array {
		$all     = array();
		$authors = array();
		foreach ( (array) ( $work['authors_full'] ?? array() ) as $person ) {
			$name = self::plain( (string) ( $person['display_name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$all[] = $name;
			if ( in_array( $person['role'] ?? 'author', array( 'author', 'corporate_author' ), true ) ) {
				$authors[] = $name;
			}
		}
		$names = $authors ? $authors : $all;
		if ( $names ) {
			return $names;
		}
		$written = self::plain( (string) ( $work['item_author'] ?? '' ) );
		return '' === $written ? array() : array( $written );
	}

	/**
	 * ISBNs and DOIs as URNs.
	 *
	 * @param array<string,mixed> $work Read-service response.
	 * @return list<string>
	 */
	private static function identifiers( array $work ): array {
		$found = array();
		foreach ( array( 'identifier_1', 'identifier_2' ) as $field ) {
			$value = (string) ( $work[ $field ] ?? '' );
			$isbn  = Free_Library_Bibliographic_Identifiers::isbn13( $value );
			$doi   = Free_Library_Bibliographic_Identifiers::doi( $value );
			if ( null !== $isbn ) {
				$found[] = 'urn:isbn:' . $isbn;
			} elseif ( null !== $doi ) {
				$found[] = 'urn:doi:' . $doi;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * Content categories and tags.
	 *
	 * @param array<string,mixed> $work Read-service response.
	 * @return list<string>
	 */
	private static function categories( array $work ): array {
		$names = array_merge(
			array_column( (array) ( $work['terms']['content_category'] ?? array() ), 'name' ),
			explode( ',', (string) ( $work['tags'] ?? '' ) )
		);
		return array_values( array_unique( array_filter( array_map( array( self::class, 'plain' ), $names ) ) ) );
	}

	/**
	 * Stored or projected markup as one line of text.
	 *
	 * @param string $value Text that may hold markup and entities.
	 * @return string
	 */
	private static function plain( string $value ): string {
		// A space before each tag keeps the words of two paragraphs apart.
		$text = wp_strip_all_tags( str_replace( '<', ' <', $value ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * A stored local time as Atom's UTC form, or nothing for an empty one.
	 *
	 * @param string $stored Database time.
	 * @return string
	 */
	private static function time( string $stored ): string {
		return '' === $stored || str_starts_with( $stored, '0000' ) ? '' : get_gmt_from_date( $stored, 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * When a work last changed.
	 *
	 * @param object $row Stored item row.
	 * @return string
	 */
	private static function updated( object $row ): string {
		$updated = self::time( (string) ( $row->date_modified ?? '' ) );
		if ( '' === $updated ) {
			$updated = self::time( (string) ( $row->date_created ?? '' ) );
		}
		return '' === $updated ? '1970-01-01T00:00:00Z' : $updated;
	}

	/**
	 * When the work itself was issued: a bare year stays a year.
	 *
	 * @param object $row Stored item row.
	 * @return string
	 */
	private static function issued( object $row ): string {
		$written = trim( (string) ( $row->date_display ?? '' ) );
		if ( 1 === preg_match( '/^[0-9]{4}$/', $written ) ) {
			return $written;
		}
		$start = (string) ( $row->date_start ?? '' );
		return '' === $start || str_starts_with( $start, '0000' ) ? '' : substr( $start, 0, 10 );
	}

	/**
	 * A query string, or nothing.
	 *
	 * @param array<string,string> $arguments Query arguments.
	 * @return string
	 */
	private static function query_string( array $arguments ): string {
		return $arguments ? '?' . http_build_query( $arguments, '', '&', PHP_QUERY_RFC3986 ) : '';
	}
}
