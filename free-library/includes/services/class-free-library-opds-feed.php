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
	 * The catalogue's lists, by path, in the order of the root. Further lists
	 * belong here. A list without a query is built by listing().
	 *
	 * @return array<string,array{title:string,about:string,rel:string,type:string,query?:array<string,string>}>
	 */
	public static function lists(): array {
		return array(
			'new'         => array(
				'title' => __( 'New', 'free-library' ),
				'about' => __( 'The latest additions', 'free-library' ),
				'rel'   => 'http://opds-spec.org/sort/new',
				'type'  => self::ACQUISITION,
				'query' => array(
					'orderby' => 'date_created',
					'order'   => 'desc',
				),
			),
			'shelf'       => array(
				'title' => __( 'My books', 'free-library' ),
				'about' => __( 'What you have saved', 'free-library' ),
				'rel'   => 'http://opds-spec.org/shelf',
				'type'  => self::ACQUISITION,
			),
			'authors'     => array(
				'title' => __( 'Authors', 'free-library' ),
				'about' => __( 'By author', 'free-library' ),
				'rel'   => 'subsection',
				'type'  => self::NAVIGATION,
			),
			'topics'      => array(
				'title' => __( 'Topics', 'free-library' ),
				'about' => __( 'By subject', 'free-library' ),
				'rel'   => 'subsection',
				'type'  => self::NAVIGATION,
			),
			'collections' => array(
				'title' => __( 'Collections', 'free-library' ),
				'about' => __( 'Put together by readers and editors', 'free-library' ),
				'rel'   => 'subsection',
				'type'  => self::NAVIGATION,
			),
			'all'         => array(
				'title' => __( 'All titles', 'free-library' ),
				'about' => __( 'Everything, from A to Z', 'free-library' ),
				'rel'   => 'subsection',
				'type'  => self::ACQUISITION,
				'query' => array(
					'orderby' => 'title',
					'order'   => 'asc',
				),
			),
		);
	}

	/**
	 * The navigation feed at the root, without the lists that would be empty.
	 *
	 * @return string|WP_Error XML, or why the catalogue could not be read.
	 */
	public function root(): string|WP_Error {
		$reader  = new Free_Library_Item_Read_Service();
		$entries = array();
		$works   = null;
		foreach ( self::lists() as $path => $list ) {
			if ( isset( $list['query'] ) ) {
				$works ??= $reader->get_document_file_ids( array(), 1 );
				$found   = $works;
			} elseif ( 'shelf' === $path ) {
				$found = get_current_user_id() > 0 ? Free_Library_OPDS_Groups::shelf() : array();
			} elseif ( 'authors' === $path ) {
				$found = $reader->get_document_file_authors( 1, 1 );
				$found = is_wp_error( $found ) ? $found : $found['rows'];
			} else {
				$found = 'topics' === $path ? Free_Library_OPDS_Groups::topics() : Free_Library_OPDS_Groups::collections();
			}
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( array() !== $found ) {
				$entries[ $path ] = $list;
			}
		}
		return $this->navigation( '', self::site_name(), $entries );
	}

	/**
	 * One page of a list.
	 *
	 * @param string $path Key of lists().
	 * @param int    $page Page number.
	 * @return string|WP_Error XML, or why there is none.
	 */
	public function listing( string $path, int $page ): string|WP_Error {
		$list = self::lists()[ $path ];
		if ( isset( $list['query'] ) ) {
			return $this->acquisition( $path, $list['title'], array(), $list['query'], $page );
		}
		if ( 'shelf' === $path ) {
			// Nobody has a shelf in the public tree.
			if ( get_current_user_id() <= 0 ) {
				return self::nothing();
			}
			$saved = Free_Library_OPDS_Groups::shelf();
			return is_wp_error( $saved ) ? $saved : $this->chosen( $path, $list['title'], $saved, $page, '' );
		}
		if ( 'authors' === $path ) {
			$page    = max( 1, $page );
			$authors = ( new Free_Library_Item_Read_Service() )->get_document_file_authors( $page, self::PER_PAGE );
			if ( is_wp_error( $authors ) ) {
				return $authors;
			}
			$entries = array();
			foreach ( $authors['rows'] as $author ) {
				$entries[ 'authors/' . (int) $author->id ] = array(
					'title' => self::plain( (string) $author->name ),
					'rel'   => 'subsection',
					'type'  => self::ACQUISITION,
				);
			}
			return $this->navigation( $path, $list['title'], $entries, '', $page, $authors['pages'] );
		}
		$groups = 'topics' === $path ? Free_Library_OPDS_Groups::topics() : Free_Library_OPDS_Groups::collections();
		return is_wp_error( $groups ) ? $groups : $this->navigation( $path, $list['title'], self::children( $path, $groups, 0 ) );
	}

	/**
	 * One author, topic or collection. A group with groups inside is a
	 * navigation feed; its own works are then one step further, under `works`.
	 *
	 * @param string $kind  `authors`, `topics` or `collections`.
	 * @param int    $id    Author, term or collection.
	 * @param bool   $works Whether the works are asked for by that longer address.
	 * @param int    $page  Page number.
	 * @return string|WP_Error XML, or why there is none.
	 */
	public function group( string $kind, int $id, bool $works, int $page ): string|WP_Error {
		$path = $kind . '/' . $id;
		if ( 'authors' === $kind ) {
			$name = $works ? null : Free_Library_OPDS_Groups::author_name( $id );
			if ( ! is_string( $name ) ) {
				return $name ?? self::nothing();
			}
			$query = array(
				'bibliographic_author_ids' => array( $id ),
				'orderby'                  => 'date_created',
				'order'                    => 'desc',
			);
			return $this->acquisition( $path, self::plain( $name ), array(), $query, $page, $kind );
		}

		$groups = 'topics' === $kind ? Free_Library_OPDS_Groups::topics() : Free_Library_OPDS_Groups::collections();
		if ( is_wp_error( $groups ) || ! isset( $groups[ $id ] ) ) {
			return is_wp_error( $groups ) ? $groups : self::nothing();
		}
		$group = $groups[ $id ];
		$title = self::plain( $group['title'] );
		$up    = $group['parent'] ? $kind . '/' . $group['parent'] : $kind;
		$own   = isset( $group['works'] ) ? array() !== $group['works'] : ! empty( $group['direct'] );
		$below = self::children( $kind, $groups, $id );
		if ( ! $works && $below ) {
			if ( $own ) {
				$first = array(
					'title' => 'topics' === $kind ? __( 'Works in this topic', 'free-library' ) : __( 'Works in this collection', 'free-library' ),
					'rel'   => 'subsection',
					'type'  => self::ACQUISITION,
				);
				$below = array( $path . '/works' => $first ) + $below;
			}
			return $this->navigation( $path, $title, $below, $up );
		}
		if ( ! $own ) {
			return self::nothing();
		}
		if ( $works ) {
			$up    = $path;
			$path .= '/works';
		}
		if ( isset( $group['works'] ) ) {
			return $this->chosen( $path, $title, $group['works'], $page, $up );
		}
		$query = array(
			'topic_id' => $id,
			'orderby'  => 'date_created',
			'order'    => 'desc',
		);
		return $this->acquisition( $path, $title, array(), $query, $page, $up );
	}

	/**
	 * Navigation entries for the groups directly inside one, by address.
	 *
	 * @param string                                    $kind      `topics` or `collections`.
	 * @param array<int,array{title:string,parent:int}> $groups    All listed groups.
	 * @param int                                       $parent_id Their parent, 0 for the top.
	 * @return array<string,array{title:string,rel:string,type:string}>
	 */
	private static function children( string $kind, array $groups, int $parent_id ): array {
		$parents = array_column( $groups, 'parent' );
		$entries = array();
		foreach ( $groups as $id => $group ) {
			if ( $group['parent'] === $parent_id ) {
				$entries[ $kind . '/' . $id ] = array(
					'title' => self::plain( $group['title'] ),
					'rel'   => 'subsection',
					'type'  => in_array( $id, $parents, true ) ? self::NAVIGATION : self::ACQUISITION,
				);
			}
		}
		return $entries;
	}

	/**
	 * A feed of further feeds.
	 *
	 * @param string                                                                $path    Path below the root.
	 * @param string                                                                $title   Feed title.
	 * @param array<string,array{title:string,rel:string,type:string,about?:string}> $entries By path.
	 * @param string                                                                $up      Path of the feed above.
	 * @param int                                                                   $page    Page number.
	 * @param int                                                                   $pages   Number of pages.
	 * @return string XML.
	 */
	private function navigation( string $path, string $title, array $entries, string $up = '', int $page = 1, int $pages = 1 ): string {
		$feed = $this->start_feed( $this->address( $path, array(), $page ), $title, self::NAVIGATION );
		if ( '' !== $path ) {
			$this->link( $feed, 'up', $this->base . $up, self::NAVIGATION );
			$this->pages( $feed, $path, array(), $page, $pages, self::NAVIGATION );
		}
		$updated = '1970-01-01T00:00:00Z';
		$feed->add( 'updated', array(), $updated );
		foreach ( $entries as $target => $link ) {
			$entry = $feed->add( 'entry' );
			$entry->add( 'title', array(), $link['title'] );
			$entry->add( 'id', array(), $this->base . $target );
			$entry->add( 'updated', array(), $updated );
			// Some apps show this under the title; better empty than the title again.
			$entry->add( 'content', array( 'type' => 'text' ), $link['about'] ?? '' );
			$this->link( $entry, $link['rel'], $this->base . $target, $link['type'] );
		}
		return $feed->document();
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
	 * Build one page of an acquisition feed from a catalogue query.
	 *
	 * @param string                   $path  Path below the root.
	 * @param string                   $title Feed title.
	 * @param array<string,string>     $keep  Query arguments every page link repeats.
	 * @param array<string,mixed>|null $query Catalogue query, or null for an empty result.
	 * @param int                      $page  Page number.
	 * @param string                   $up    Path of the feed above.
	 * @return string|WP_Error
	 */
	private function acquisition( string $path, string $title, array $keep, ?array $query, int $page, string $up = '' ): string|WP_Error {
		$page = max( 1, $page );
		$read = null === $query ? array( array(), 0 ) : $this->read( $query, $page );
		return is_wp_error( $read ) ? $read : $this->document( $path, $title, $keep, $read[0], $page, $read[1], $up );
	}

	/**
	 * Build one page of works that are already chosen and in order.
	 *
	 * @param string    $path  Path below the root.
	 * @param string    $title Feed title.
	 * @param list<int> $ids   Works, in the order to show them.
	 * @param int       $page  Page number.
	 * @param string    $up    Path of the feed above.
	 * @return string|WP_Error
	 */
	private function chosen( string $path, string $title, array $ids, int $page, string $up ): string|WP_Error {
		$page  = max( 1, $page );
		$slice = array_slice( $ids, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		// An empty `include` would not restrict the query at all.
		$read = $slice ? $this->read( array( 'include' => $slice ), 1 ) : array( array(), 0 );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$order = array_flip( $slice );
		usort( $read[0], static fn( array $left, array $right ): int => $order[ (int) $left[0]['id'] ] <=> $order[ (int) $right[0]['id'] ] );
		return $this->document( $path, $title, array(), $read[0], $page, (int) ceil( count( $ids ) / self::PER_PAGE ), $up );
	}

	/**
	 * The works of one page that have a file for this person.
	 *
	 * @param array<string,mixed> $query Catalogue query.
	 * @param int                 $page  Page number.
	 * @return array{0:list<array{0:array<string,mixed>,1:object,2:list<array<string,mixed>>}>,1:int}|WP_Error Works with their rows and files, and the number of pages.
	 */
	private function read( array $query, int $page ): array|WP_Error {
		$result = ( new Free_Library_Item_Read_Service() )->get_document_file_items(
			$query + array(
				'page'      => $page,
				'per_page'  => self::PER_PAGE,
				'hierarchy' => 'omit',
			)
		);
		if ( is_wp_error( $result ) ) {
			// Words the site cannot search for simply match nothing.
			return 400 === (int) ( $result->get_error_data()['status'] ?? 0 ) ? array( array(), 0 ) : $result;
		}
		$found = array();
		foreach ( $result['data'] as $work ) {
			$row   = $result['rows'][ (int) $work['id'] ] ?? null;
			$files = $row ? $this->files( $row, $work ) : array();
			if ( is_wp_error( $files ) ) {
				return $files;
			}
			if ( array() !== $files ) {
				$found[] = array( $work, $row, $files );
			}
		}
		return array( $found, (int) $result['pages'] );
	}

	/**
	 * The acquisition feed itself.
	 *
	 * @param string                                                                  $path  Path below the root.
	 * @param string                                                                  $title Feed title.
	 * @param array<string,string>                                                    $keep  Query arguments every page link repeats.
	 * @param list<array{0:array<string,mixed>,1:object,2:list<array<string,mixed>>}> $works Works with their rows and files.
	 * @param int                                                                     $page  Page number.
	 * @param int                                                                     $pages Number of pages.
	 * @param string                                                                  $up    Path of the feed above.
	 * @return string XML.
	 */
	private function document( string $path, string $title, array $keep, array $works, int $page, int $pages, string $up ): string {
		$feed = $this->start_feed( $this->address( $path, $keep, $page ), $title, self::ACQUISITION );
		$this->link( $feed, 'up', $this->base . $up, self::NAVIGATION );
		// Pages are counted before works are dropped, so a short page never ends the list.
		$this->pages( $feed, $path, $keep, $page, $pages, self::ACQUISITION );

		$updated = '1970-01-01T00:00:00Z';
		foreach ( $works as list( , $row ) ) {
			$updated = max( $updated, self::updated( $row ) );
		}
		$feed->add( 'updated', array(), $updated );
		foreach ( $works as list( $work, $row, $files ) ) {
			$this->entry( $feed, $work, $row, $files );
		}
		return $feed->document();
	}

	/**
	 * The address of one page of a feed.
	 *
	 * @param string               $path Path below the root.
	 * @param array<string,string> $keep Query arguments every page link repeats.
	 * @param int                  $page Page number.
	 * @return string
	 */
	private function address( string $path, array $keep, int $page ): string {
		return $this->base . $path . self::query_string( $keep + ( $page > 1 ? array( 'page' => (string) $page ) : array() ) );
	}

	/**
	 * Links between the pages of a feed.
	 *
	 * @param Free_Library_OPDS_XML $feed  Feed to add to.
	 * @param string                $path  Path below the root.
	 * @param array<string,string>  $keep  Query arguments every page link repeats.
	 * @param int                   $page  Page number.
	 * @param int                   $pages Number of pages.
	 * @param string                $type  Media type of the feed.
	 */
	private function pages( Free_Library_OPDS_XML $feed, string $path, array $keep, int $page, int $pages, string $type ): void {
		if ( $page > 1 ) {
			$this->link( $feed, 'first', $this->address( $path, $keep, 1 ), $type );
			$this->link( $feed, 'previous', $this->address( $path, $keep, $page - 1 ), $type );
		}
		if ( $page < $pages ) {
			$this->link( $feed, 'next', $this->address( $path, $keep, $page + 1 ), $type );
		}
	}

	/**
	 * There is nothing at this address for this person.
	 *
	 * @return WP_Error
	 */
	private static function nothing(): WP_Error {
		return new WP_Error( 'opds_not_found', '', array( 'status' => 404 ) );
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
	 * @return list<array<string,mixed>>|WP_Error An error when the rights could not be read.
	 */
	private function files( object $row, array $work ): array|WP_Error {
		global $wpdb;
		$projection = Free_Library_LMS_Projection_Classifier::classify( $row );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return array();
		}
		$view = Free_Library_Policy_Service::decide_item_metadata_view( $row );
		if ( empty( $view['allowed'] ) || empty( Free_Library_Policy_Service::decide_item_content_download( $row )['allowed'] ) ) {
			// A list must not look complete when a grant could not be looked up.
			$failed = 'legacy_item_metadata_unavailable' === ( $view['reason']['code'] ?? '' ) || ! empty( $wpdb->last_error );
			return $failed ? new WP_Error( 'db_error', '', array( 'status' => 500 ) ) : array();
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
		if ( null !== Free_Library_OPDS_Cover::source( $row, false ) ) {
			// No image extension: many web servers serve such addresses from disk only, and never ask WordPress.
			$cover = $this->base . 'cover/' . (int) $work['id'];
			$this->link( $entry, 'http://opds-spec.org/image', $cover, 'image/jpeg' );
			$this->link( $entry, 'http://opds-spec.org/image/thumbnail', $cover . '/small', 'image/jpeg' );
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
