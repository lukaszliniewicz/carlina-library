<?php
/**
 * The details and the cover of an item, where they came from, and others in their place (ADR-0222).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What an item says of itself and where that came from; a look in the book
 * catalogues on the web; and taking over from what was found only what
 * somebody chose.
 *
 * The browser names fields and never sends values or addresses. So what is
 * noted as coming from a catalogue did come from there.
 */
final class Free_Library_Item_Details {
	/** Details with a column of their own, by their names in the records of origin. */
	const COLUMNS = array(
		'title'       => 'title',
		'published'   => 'date_display',
		'publisher'   => 'publisher',
		'language'    => 'language_code',
		'isbn'        => 'identifier_1',
		'doi'         => 'identifier_2',
		'container'   => 'container_title',
		'volume'      => 'part_detail_1',
		'issue'       => 'part_detail_2',
		'pages'       => 'extent',
		'description' => 'description',
	);

	/** What a lookup can give, by its names in the answer of the book service. */
	const LOOKED_UP = array(
		'cover'       => 'thumbnail_url',
		'title'       => 'title',
		'authors'     => 'author_names',
		'published'   => 'publication_date',
		'publisher'   => 'publisher',
		'language'    => 'language',
		'isbn'        => 'isbn',
		'pages'       => 'page_count',
		'description' => 'description',
	);

	/** How long what was found can still be taken over. */
	const KEPT = HOUR_IN_SECONDS;

	/**
	 * Collaborators: books (book metadata service), covers (cover fetcher),
	 * writer (item write service), stage and discard (a picture kept until the save).
	 *
	 * @var array<string,mixed>
	 */
	private array $ports;

	/**
	 * Take the collaborators.
	 *
	 * @param array<string,mixed> $ports Replacements for tests.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports + array(
			'books'   => null,
			'covers'  => null,
			'writer'  => null,
			'stage'   => array( Free_Library_EPUB_Extractor::class, 'store_preview' ),
			'discard' => static fn( string $path ) => ( new Free_Library_Local_Storage() )->delete_file( $path ),
		);
	}

	/**
	 * Whether the current person may see and replace the details of an item here.
	 *
	 * @param int $item_id Item.
	 */
	public function may_edit( int $item_id ): true|WP_Error {
		$item = $this->editable( $item_id );
		return is_wp_error( $item ) ? $item : true;
	}

	/**
	 * What an item says of itself, each detail with where it came from.
	 *
	 * @param int $item_id Item.
	 * @return array<string,mixed>|WP_Error
	 */
	public function read( int $item_id ): array|WP_Error {
		$item = $this->editable( $item_id );
		return is_wp_error( $item ) ? $item : $this->described( $item );
	}

	/**
	 * Ask the book catalogues about one book, and keep the answer for the person who asked.
	 *
	 * @param int    $item_id  Item it is for.
	 * @param string $isbn     ISBN.
	 * @param string $provider Whom to ask first: google or openlibrary.
	 * @return array<string,mixed>|WP_Error
	 */
	public function look_up( int $item_id, string $isbn, string $provider ): array|WP_Error {
		$item = $this->editable( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$service = $this->ports['books'] ?? new Free_Library_Book_Metadata_Service();
		$answer  = $service->lookup_by_isbn( $isbn, $provider );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$filled = $service->filled();
		$found  = array();
		$from   = array();
		foreach ( self::LOOKED_UP as $field => $key ) {
			$value = $answer[ $key ] ?? '';
			if ( 'language' === $field ) {
				$value = free_library_normalize_language_code( (string) $value, 'und' );
				$value = 'und' === $value ? '' : $value;
			}
			$value = is_array( $value ) ? array_values( array_filter( $value, 'is_string' ) ) : trim( (string) $value );
			if ( '' !== $value && array() !== $value ) {
				$found[ $field ] = $value;
				$from[ $field ]  = (string) ( $filled[ $key ] ?? $answer['provider'] );
			}
		}
		$token = wp_generate_password( 20, false );
		set_transient(
			self::kept_as( $item_id ),
			array(
				'token' => $token,
				'at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'found' => $found,
				'from'  => $from,
			),
			self::KEPT
		);
		$values = $this->values( $item );
		$rows   = array();
		foreach ( $found as $field => $value ) {
			$rows[] = array(
				'field'    => $field,
				'value'    => $value,
				'provider' => $from[ $field ],
				'same'     => 'cover' !== $field && self::plain( $value ) === self::plain( $values[ $field ] ?? '' ),
			);
		}
		return array(
			'token' => $token,
			'link'  => (string) ( $answer['infoLink'] ?? '' ),
			'found' => $rows,
		);
	}

	/**
	 * Take over some of what was found, in place of what the item says.
	 *
	 * @param int                  $item_id Item.
	 * @param string               $token   Names the answer that was shown.
	 * @param array<string,string> $take    Each field to replace, with the mark of the value the person saw there.
	 * @return array<string,mixed>|WP_Error The item as it is then.
	 */
	public function replace( int $item_id, string $token, array $take ): array|WP_Error {
		$item = $this->editable( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$kept = get_transient( self::kept_as( $item_id ) );
		if ( ! is_array( $kept ) || ! hash_equals( (string) ( $kept['token'] ?? '' ), $token ) ) {
			return new WP_Error( 'details_lookup_expired', __( 'What was found is no longer kept. Look the book up again.', 'free-library' ), array( 'status' => 410 ) );
		}
		if ( ! $take || array_diff_key( $take, $kept['found'] ) ) {
			return new WP_Error( 'details_invalid_choice', __( 'Choose at least one of the details that were found.', 'free-library' ), array( 'status' => 400 ) );
		}
		// Fetched before the item is locked: another server may take its time.
		$staged = isset( $take['cover'] ) ? $this->staged_cover( (string) $kept['found']['cover'] ) : null;
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		$lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			$this->discard( $staged );
			return $lock;
		}
		try {
			return $this->replaced( $item_id, $kept, $take, $staged );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Replace, with the item locked.
	 *
	 * @param int                  $item_id Item.
	 * @param array<string,mixed>  $kept    What was found.
	 * @param array<string,string> $take    Each field to replace, with the mark that was seen.
	 * @param string|null          $staged  Path of the new cover.
	 * @return array<string,mixed>|WP_Error
	 */
	private function replaced( int $item_id, array $kept, array $take, ?string $staged ): array|WP_Error {
		$item = $this->editable( $item_id );
		if ( is_wp_error( $item ) ) {
			$this->discard( $staged );
			return $item;
		}
		$before = $this->marks( $item );
		foreach ( $take as $field => $seen ) {
			if ( ! hash_equals( $before[ $field ], $seen ) ) {
				$this->discard( $staged );
				return new WP_Error( 'details_changed', __( 'Somebody has changed one of these details meanwhile. Look at them again.', 'free-library' ), array( 'status' => 409 ) );
			}
		}
		$data = array( 'expected_revision' => (int) $item->content_revision );
		// The writer unslashes these three, also when they are the stored ones.
		foreach ( array( 'title', 'description', 'submission_reason' ) as $column ) {
			if ( is_string( $item->$column ?? null ) ) {
				$data[ $column ] = wp_slash( $item->$column );
			}
		}
		$credits = isset( $take['authors'] ) ? $this->credits( $item_id ) : array();
		if ( null === $credits ) {
			// Without them the translators and editors would be lost.
			$this->discard( $staged );
			return self::unavailable();
		}
		foreach ( array_intersect_key( $kept['found'], $take ) as $field => $value ) {
			if ( 'authors' === $field ) {
				$data['authors'] = self::credits_with( $credits, $value );
			} elseif ( 'cover' === $field ) {
				$data['thumbnail_path'] = $staged;
			} else {
				$data[ self::COLUMNS[ $field ] ] = in_array( $field, array( 'title', 'description' ), true ) ? wp_slash( $value ) : $value;
			}
		}
		$written = ( $this->ports['writer'] ?? new Free_Library_Item_Write_Service() )->update_item( $item_id, $data );
		$item    = $this->editable( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		// The writer also reports what went wrong after the save, so look at what is there.
		$after = $this->marks( $item );
		$taken = is_wp_error( $written ) ? array_filter( $take, static fn( string $field ): bool => $before[ $field ] !== $after[ $field ], ARRAY_FILTER_USE_KEY ) : $take;
		if ( $taken ) {
			// As with files, a record that cannot be written does not undo what was saved.
			Free_Library_Origins::record_taken(
				$item_id,
				array(
					'fields'    => array_map( static fn(): string => 'lookup', $taken ),
					'providers' => array_intersect_key( $kept['from'], $taken ),
					'marks'     => array_intersect_key( $after, $taken ),
					'lookups'   => array_map(
						static fn( string $provider ): array => array(
							'provider' => $provider,
							'at'       => (string) $kept['at'],
						),
						array_values( array_unique( array_intersect_key( $kept['from'], $taken ) ) )
					),
				)
			);
		}
		if ( is_wp_error( $written ) ) {
			if ( ! isset( $taken['cover'] ) ) {
				$this->discard( $staged );
			}
			return $written;
		}
		delete_transient( self::kept_as( $item_id ) );
		return $this->described( $item );
	}

	/**
	 * The marks of what an item says now, for a record of where it came from.
	 *
	 * @param int $item_id Item.
	 * @return array<string,string> Empty when it cannot be read.
	 */
	public function marks_of( int $item_id ): array {
		$item = $this->row( $item_id );
		return is_object( $item ) ? $this->marks( $item ) : array();
	}

	/**
	 * An item that the current person may edit here.
	 *
	 * A recommendation of a group goes back for approval when its form is saved,
	 * so only editors change one here.
	 *
	 * @param int $item_id Item.
	 */
	private function editable( int $item_id ): object {
		$item = $this->row( $item_id );
		if ( null === $item ) {
			return self::unavailable();
		}
		$editor = free_library_is_editor_or_admin();
		if ( $item && $editor ) {
			$writable = free_library_assert_item_library_writable( $item );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
		}
		if ( ! $item || ! free_library_user_can_edit_item( $item ) || ( ! $editor && ! empty( $item->is_recommendation ) ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return $item;
	}

	/**
	 * The row of an item.
	 *
	 * @param int $item_id Item.
	 * @return object|false|null False for none, null when it cannot be read.
	 */
	private function row( int $item_id ): object|false|null {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read as it is now.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'items' ), $item_id ) );
		return '' !== (string) $wpdb->last_error ? null : ( is_object( $row ) ? $row : false );
	}

	/**
	 * The credits of an item in their order.
	 *
	 * @param int $item_id Item.
	 * @return list<array{author_id:int,role:string,display_name:string|null,name:string}>|null Null when they cannot be read.
	 */
	private function credits( int $item_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read as they are now.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT r.author_id, r.author_role, r.display_name, a.name FROM %i r INNER JOIN %i a ON a.id = r.author_id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC', self::table( 'item_author_relationships' ), self::table( 'authors' ), $item_id ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return array_map(
			static fn( array $row ): array => array(
				'author_id'    => (int) $row['author_id'],
				'role'         => '' === (string) $row['author_role'] ? 'author' : strtolower( (string) $row['author_role'] ),
				'display_name' => null === $row['display_name'] ? null : (string) $row['display_name'],
				'name'         => Free_Library_Stored_Text::read( '' === (string) $row['display_name'] ? $row['name'] : $row['display_name'] ),
			),
			array_values( $rows )
		);
	}

	/**
	 * The credits with other authors. Translators, editors and everybody else stay.
	 *
	 * @param list<array<string,mixed>> $credits The credits there are.
	 * @param list<string>              $names   The new authors.
	 * @return list<array<string,mixed>> As the writer takes them.
	 */
	private static function credits_with( array $credits, array $names ): array {
		$others = array();
		$place  = null;
		foreach ( $credits as $credit ) {
			if ( 'author' === $credit['role'] ) {
				$place ??= count( $others );
				continue;
			}
			unset( $credit['name'] );
			$others[] = array_filter( $credit, static fn( $value ): bool => null !== $value );
		}
		$authors = array_map(
			static fn( string $name ): array => array(
				'name' => $name,
				'role' => 'author',
			),
			$names
		);
		array_splice( $others, $place ?? 0, 0, $authors );
		return $others;
	}

	/**
	 * What an item says, as it is shown.
	 *
	 * @param object $item Row.
	 * @return array<string,string|list<string>>
	 */
	private function values( object $item ): array {
		$values = array(
			'title'   => '',
			'authors' => $this->authors( $item ),
		);
		foreach ( self::COLUMNS as $field => $column ) {
			$value            = $item->$column ?? '';
			$values[ $field ] = in_array( $field, array( 'title', 'description' ), true ) ? Free_Library_Stored_Text::read( $value ) : (string) $value;
		}
		if ( 'und' === $values['language'] ) {
			$values['language'] = '';
		}
		return $values;
	}

	/**
	 * The names of the authors.
	 *
	 * @param object $item Row.
	 * @return list<string>
	 */
	private function authors( object $item ): array {
		return array_column( array_filter( $this->credits( (int) $item->id ) ?? array(), static fn( array $credit ): bool => 'author' === $credit['role'] ), 'name' );
	}

	/**
	 * A short mark of each detail, by which a later look can tell whether it is still the same.
	 *
	 * @param object $item Row.
	 * @return array<string,string>
	 */
	private function marks( object $item ): array {
		$marks = array();
		foreach ( self::COLUMNS as $field => $column ) {
			$marks[ $field ] = self::mark( (string) ( $item->$column ?? '' ) );
		}
		$marks['authors'] = self::mark( implode( "\n", $this->authors( $item ) ) );
		$marks['cover']   = self::mark( Free_Library_Cover_Derivatives::source_of( $item, self::extra( $item ) ) );
		return $marks;
	}

	/**
	 * The mark of one value.
	 *
	 * @param string $value Value.
	 */
	private static function mark( string $value ): string {
		return substr( hash( 'sha256', $value ), 0, 16 );
	}

	/**
	 * A value to compare by: its text without markup, with single spaces.
	 *
	 * @param string|array<array-key,string> $value Value.
	 */
	private static function plain( string|array $value ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( implode( "\n", (array) $value ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * The item as the answer of a read.
	 *
	 * @param object $item Row.
	 * @return array<string,mixed>
	 */
	private function described( object $item ): array {
		$item_id = (int) $item->id;
		$records = Free_Library_Origins::of_details( $item_id ) ?? array();
		$marks   = $this->marks( $item );
		$work    = $this->proposed_work( $item_id );
		$read    = self::values_of_work( $work );
		$fields  = array();
		foreach ( $this->values( $item ) as $field => $value ) {
			$fields[] = array(
				'field'  => $field,
				'value'  => $value,
				'mark'   => $marks[ $field ],
				'origin' => '' === $value || array() === $value ? null : self::origin( $field, $marks[ $field ], $records, self::plain( $value ) === ( $read[ $field ] ?? null ) ),
			);
		}
		$cover = (string) free_library_get_item_cover_url( $item );
		$taken = self::origin( 'cover', $marks['cover'], $records );
		// What is known of the cover there is now goes before a note of an earlier one.
		$taken = true === ( $taken['still'] ?? null ) ? $taken : ( self::cover_from_file( $item, $work ) ?? $taken );
		$added = null;
		foreach ( $records as $record ) {
			$added = 'lookup' === $record['route'] ? $added : array_intersect_key( $record, array_flip( array( 'route', 'place', 'name', 'by', 'at' ) ) );
		}
		return array(
			'title'   => Free_Library_Stored_Text::read( $item->title ),
			'fields'  => $fields,
			'cover'   => array(
				'url'    => $cover,
				'mark'   => $marks['cover'],
				'origin' => '' === $cover ? null : $taken,
			),
			'added'   => $added,
		) + $this->type( $item_id );
	}

	/**
	 * Where one detail came from: the newest record of the value it has. When none has it,
	 * the newest that names the detail, which then says where another value came from.
	 *
	 * @param string                    $field   Detail.
	 * @param string                    $mark    Mark of its value.
	 * @param list<array<string,mixed>> $records Records, the newest first.
	 * @param bool                      $as_read Whether it is what was read when the item was made. This tells for
	 *                                           records from before there were marks.
	 * @return array{from:string,provider:string,at:string,by:mixed,still:bool|null}|null `still` is whether the
	 *         value is the one that came from there, and null when the record does not tell.
	 */
	private static function origin( string $field, string $mark, array $records, bool $as_read = false ): ?array {
		$newest = null;
		foreach ( $records as $record ) {
			// The title of a series is kept where that of a periodical is.
			$from = $record['fields'][ $field ] ?? ( 'container' === $field ? ( $record['fields']['series'] ?? null ) : null );
			if ( null === $from ) {
				continue;
			}
			$lookup = 'lookup' === $from ? ( $record['lookups'][0] ?? array() ) : array();
			$theirs = $record['marks'][ $field ] ?? null;
			$origin = array(
				'from'     => $from,
				'provider' => (string) ( $record['providers'][ $field ] ?? $lookup['provider'] ?? '' ),
				'at'       => (string) ( $lookup['at'] ?? $record['at'] ),
				'by'       => $record['by'],
				'still'    => null === $theirs ? ( $as_read ? true : null ) : $theirs === $mark,
			);
			if ( $origin['still'] ) {
				return $origin;
			}
			$newest ??= $origin;
		}
		return $newest;
	}

	/**
	 * What a cover was made from that still is the one made from the item's file.
	 *
	 * @param object                  $item Row.
	 * @param array<array-key,mixed> $work The work it was made from.
	 * @return array{from:string,provider:string,at:string,by:null,still:true}|null
	 */
	private static function cover_from_file( object $item, array $work ): ?array {
		$extra = self::extra( $item );
		if ( ! Free_Library_Item_PDF_Cover_Service::has_marked_cover( $item, $extra ) ) {
			return null;
		}
		$from = isset( $extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['version_id'] ) ? 'pdf_page' : self::cover_of_work( $work );
		return null === $from ? null : array(
			'from'     => $from,
			'provider' => '',
			'at'       => '',
			'by'       => null,
			'still'    => true,
		);
	}

	/**
	 * The work of a source that an item was made from, as it was found there.
	 *
	 * @param int $item_id Item.
	 * @return array<array-key,mixed> Empty when it has none any more.
	 */
	private function proposed_work( int $item_id ): array {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		// The tables of sources are only there where sources were set up.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether the plugin's own table exists.
		if ( null === $tables || null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tables['source_version_links'] ) ) ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read for an editor.
		$payload = $wpdb->get_var( $wpdb->prepare( "SELECT p.payload FROM %i l INNER JOIN %i o ON o.source_object_id = l.source_object_id INNER JOIN %i r ON r.proposal_id = o.proposal_id AND r.item_id = l.item_id AND r.reservation_state = 'applied' INNER JOIN %i p ON p.id = r.proposal_id WHERE l.item_id = %d ORDER BY r.id ASC LIMIT 1", $tables['source_version_links'], $tables['source_proposal_objects'], $tables['source_apply_reservations'], $tables['source_proposals'], $item_id ) );
		$payload = json_decode( (string) $payload, true );
		return is_array( $payload ) ? $payload : array();
	}

	/**
	 * What the details of a new item were taken from, to compare by.
	 *
	 * @param array<array-key,mixed> $work Work.
	 * @return array<string,string>
	 */
	private static function values_of_work( array $work ): array {
		$fields = array_merge( (array) ( $work['fields'] ?? array() ), (array) ( $work['edits'] ?? array() ) );
		$values = array();
		foreach ( $fields as $field => $value ) {
			if ( 'authors' === $field ) {
				$value = array_column( (array) $value, 'name' );
			} elseif ( 'isbn' === $field ) {
				$value = (string) ( ( (array) $value )[0] ?? '' );
			} elseif ( 'language' === $field ) {
				$value = free_library_normalize_language_code( (string) $value, 'und' );
			}
			$values[ $field ] = is_array( $value ) || is_scalar( $value ) ? self::plain( is_array( $value ) ? array_filter( $value, 'is_string' ) : (string) $value ) : '';
		}
		return $values;
	}

	/**
	 * What the cover of a work was: `epub`, `pdf_page` or `beside`.
	 *
	 * @param array<array-key,mixed> $work Work.
	 */
	private static function cover_of_work( array $work ): ?string {
		$cover = $work['cover'] ?? null;
		if ( ! isset( $cover['embedded_in'] ) ) {
			return isset( $cover['object_uuid'] ) ? 'beside' : null;
		}
		$formats = array_column( (array) ( $work['files'] ?? array() ), 'format', 'object_uuid' );
		return array(
			'epub' => 'epub',
			'pdf'  => 'pdf_page',
		)[ $formats[ $cover['embedded_in'] ] ?? '' ] ?? null;
	}

	/**
	 * What the type of an item says: the names of its details, and whether the book catalogues know such works.
	 *
	 * @param int $item_id Item.
	 * @return array{labels:object,books:bool}
	 */
	private function type( int $item_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables, read for an editor.
		$config = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT t.type_config FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1", self::table( 'term_relationships' ), self::table( 'terms' ), $item_id ) ), true );
		$labels = array();
		foreach ( self::COLUMNS as $field => $column ) {
			$label = $config['fields'][ $column ]['label'] ?? '';
			if ( is_string( $label ) && '' !== $label ) {
				$labels[ $field ] = $label;
			}
		}
		return array(
			'labels' => (object) $labels,
			'books'  => in_array( 'google_books_import', (array) ( $config['capabilities'] ?? array() ), true ),
		);
	}

	/**
	 * Fetch a cover and keep it until the save.
	 *
	 * @param string $address Address that a catalogue gave.
	 */
	private function staged_cover( string $address ): string|WP_Error {
		$picture = ( $this->ports['covers'] ?? new Free_Library_Cover_Fetcher() )->fetch( $address );
		$path    = is_wp_error( $picture ) ? null : call_user_func( $this->ports['stage'], $picture['body'] );
		return is_string( $path ) ? $path : new WP_Error( 'details_cover_unavailable', __( 'The cover could not be fetched, so nothing was changed. Try again, or leave the cover out.', 'free-library' ), array( 'status' => 502 ) );
	}

	/**
	 * Remove a cover that is not needed after all.
	 *
	 * @param string|null $path Path.
	 */
	private function discard( ?string $path ): void {
		if ( null !== $path ) {
			call_user_func( $this->ports['discard'], $path );
		}
	}

	/** The answer when the database gives none. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'details_unavailable', __( 'The details could not be read. Please try again.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * The decoded further data of an item.
	 *
	 * @param object $item Row.
	 * @return array<array-key,mixed>
	 */
	private static function extra( object $item ): array {
		$extra = json_decode( (string) ( $item->extra_data ?? '' ), true );
		return is_array( $extra ) ? $extra : array();
	}

	/**
	 * Where the answer to one person's lookup for one item is kept. A new lookup takes its place.
	 *
	 * @param int $item_id Item.
	 */
	private static function kept_as( int $item_id ): string {
		return 'free_library_found_' . get_current_user_id() . '_' . $item_id;
	}

	/**
	 * One of the plugin's tables.
	 *
	 * @param string $name Logical name.
	 */
	private static function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}
}
