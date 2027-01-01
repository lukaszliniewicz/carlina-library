<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone regression keeps its strict database double beside its assertions.
/**
 * Verifies editable child media aliases and retained version history.
 *
 * Playback eligibility is stubbed here; the native rehearsal uses the real service.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require_once __DIR__ . '/fixtures/test-sql-identifiers.php';

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This isolated protocol combines one SQL double with assertions.

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

/**
 * Keep the optional host present; this caller gates on presence, not activity.
 *
 * @param mixed $component Unused component name.
 * @return bool No active component is needed by the thumbnail caller.
 */
function bp_is_active( $component ): bool {
	unset( $component );
	return false;
}

/**
 * Observe only the explicitly armed thumbnail provider cell and arguments.
 *
 * @param array $args Native provider arguments.
 * @return mixed Exact selected result.
 * @throws RuntimeException For the selected provider exception case.
 */
function bp_core_fetch_avatar( $args ) {
	$GLOBALS['editable_avatar_calls'][] = $args;
	if ( ! empty( $GLOBALS['editable_avatar_throw'] ) ) {
		throw new RuntimeException( 'Selected thumbnail failure.' );
	}
	return $GLOBALS['editable_avatar_cell'] ?? null;
}

/**
 * Finite parser shim for this isolated caller fixture.
 *
 * @param string $url URL to parse.
 * @return array|false Parsed components or failure.
 */
function wp_parse_url( $url ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Isolated unit substitute for the WordPress parser.
	return parse_url( $url );
}

/**
 * Require one behavioral assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure context.
 * @return void
 */
function item_read_editable_canonical_media_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Editable canonical media regression failed: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Finite standalone CLI failure output.
	exit( 1 );
}

/**
 * Small, strict read-only wpdb double for the recursive edit projection.
 */
final class Item_Read_Editable_Canonical_Media_DB {
	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';
	/**
	 * Native diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Observed reads.
	 *
	 * @var list<string>
	 */
	public $queries = array();
	/**
	 * Ordered child rows.
	 *
	 * @var array<int, list<array<string, mixed>>>
	 */
	public $items_by_parent = array();
	/**
	 * Type projections.
	 *
	 * @var array<int, object>
	 */
	public $types_by_item = array();
	/**
	 * Ordered version rows.
	 *
	 * @var array<int, list<array<string, mixed>>>
	 */
	public $versions_by_item = array();
	/**
	 * Ordered raw author rows, including malformed refusal witnesses.
	 *
	 * @var array<int, list<mixed>>
	 */
	public $authors_by_item = array();

	/**
	 * Compose only the placeholders used by this fixture, including native %i.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Placeholder values.
	 * @return string
	 * @throws RuntimeException When placeholder arguments are incomplete.
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index  = 0;
		$result = preg_replace_callback(
			'/%([ids])/',
			static function ( $matches ) use ( $args, &$index ): string {
				if ( ! array_key_exists( $index, $args ) ) {
					throw new RuntimeException( 'Missing SQL placeholder argument.' );
				}
				$value = $args[ $index++ ];
				switch ( $matches[1] ) {
					case 'i':
						return '`' . str_replace( '`', '``', (string) $value ) . '`';
					case 'd':
						return (string) (int) $value;
					case 's':
						return "'" . addslashes( (string) $value ) . "'";
				}
				throw new RuntimeException( 'Unsupported SQL placeholder.' );
			},
			(string) $query
		);
		if ( ! is_string( $result ) || count( $args ) !== $index ) {
			throw new RuntimeException( 'Unexpected SQL placeholder count.' );
		}
		return $result;
	}

	/**
	 * Read a recognized collection.
	 *
	 * @param string $query Prepared SQL.
	 * @param mixed  $format Requested output shape.
	 * @return array
	 * @throws RuntimeException When the query is outside this protocol.
	 */
	public function get_results( $query, $format = null ): array {
		unset( $format );
		$query      = $this->record_read( (string) $query );
		$normalized = $this->normalize_sql( $query );

		if ( str_starts_with( $normalized, 'SELECT * FROM wp_free_library_items WHERE parent_id =' ) ) {
			if ( ! preg_match( '/^SELECT \* FROM wp_free_library_items WHERE parent_id = (\d+) ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/', $normalized, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected editable child query.' );
			}
			return array_slice( $this->items_by_parent[ (int) $matches[1] ] ?? array(), 0, (int) $matches[2] );
		}
		if ( preg_match( '/^SELECT r\.item_id, t\.term_id, t\.slug, t\.name, t\.logical_archetype, t\.type_config, t\.media_type FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t\.term_id = r\.term_id WHERE r\.item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) AND t\.taxonomy = \'type\'$/', $normalized, $matches ) ) {
			$types = array();
			foreach ( array_map( 'intval', explode( ',', $matches[1] ) ) as $item_id ) {
				if ( isset( $this->types_by_item[ $item_id ] ) ) {
					$type          = clone $this->types_by_item[ $item_id ];
					$type->item_id = $item_id;
					$types[]       = $type;
				}
			}
			return $types;
		}
		if ( preg_match( '/^SELECT \* FROM wp_free_library_item_versions WHERE item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) ORDER BY id ASC$/', $normalized, $matches ) ) {
			$versions = array();
			foreach ( array_map( 'intval', explode( ',', $matches[1] ) ) as $item_id ) {
				$versions = array_merge( $versions, $this->versions_by_item[ $item_id ] ?? array() );
			}
			return $versions;
		}
		// No file here was made by machine.
		if ( str_contains( $normalized, 'wp_free_library_derived_editions' ) ) {
			return array();
		}
		if ( preg_match( '/^SELECT r\.item_id, r\.author_role, r\.display_name, a\.\* FROM wp_free_library_item_author_relationships r JOIN wp_free_library_authors a ON r\.author_id = a\.id WHERE r\.item_id IN \(([1-9][0-9]*(?:,[1-9][0-9]*)*)\) ORDER BY r\.item_id ASC, r\.id ASC$/', $normalized, $matches ) ) {
			$authors = array();
			foreach ( array_map( 'intval', explode( ',', $matches[1] ) ) as $item_id ) {
				foreach ( $this->authors_by_item[ $item_id ] ?? array() as $author ) {
					if ( is_array( $author ) ) {
						$author['item_id'] = $item_id;
						$authors[]         = $author;
					} else {
						$authors[] = $author;
					}
				}
			}
			return $authors;
		}
		throw new RuntimeException( 'Unexpected collection query.' );
	}

	/**
	 * Read a recognized type projection.
	 *
	 * @param string $query Prepared SQL.
	 * @param mixed  $format Requested output shape.
	 * @return object|null
	 * @throws RuntimeException When the query is outside this protocol.
	 */
	public function get_row( $query, $format = null ) {
		unset( $format );
		$query                = $this->record_read( (string) $query );
		$normalized           = $this->normalize_sql( $query );
		$allowed_type_queries = array(
			"SELECT t.term_id, t.slug, t.logical_archetype, t.media_type FROM wp_free_library_terms t JOIN wp_free_library_term_relationships r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type'",
		);
		foreach ( $allowed_type_queries as $template ) {
			$pattern = '/^' . str_replace( '%d', '(\\d+)', preg_quote( $this->normalize_sql( $template ), '/' ) ) . '$/';
			if ( preg_match( $pattern, $normalized, $matches ) ) {
				return $this->types_by_item[ (int) $matches[1] ] ?? null;
			}
		}
		throw new RuntimeException( 'Unexpected row query.' );
	}

	/**
	 * Report absence of the optional author-order column.
	 *
	 * @param string $query Prepared SQL.
	 * @return int
	 * @throws RuntimeException When the query is outside this protocol.
	 */
	public function get_var( $query ) {
		$query = $this->record_read( (string) $query );
		if ( "SHOW COLUMNS FROM wp_free_library_item_author_relationships LIKE 'sort_order'" !== $this->normalize_sql( $query ) ) {
			throw new RuntimeException( 'Unexpected scalar query.' );
		}
		return 0;
	}

	/**
	 * Reject ordinary queries and writes.
	 *
	 * @param string $query Unpermitted SQL.
	 * @return never
	 * @throws RuntimeException Always.
	 */
	public function query( $query ) {
		unset( $query );
		throw new RuntimeException( 'Unexpected query/write.' );
	}

	/**
	 * Record one SQL read.
	 *
	 * @param string $query SQL input.
	 * @return string
	 */
	private function record_read( string $query ): string {
		$this->queries[] = $query;
		return $query;
	}

	/**
	 * Normalize whitespace for exact query matching.
	 *
	 * @param string $query SQL input.
	 * @return string
	 */
	private function normalize_sql( string $query ): string {
		return preg_replace( '/\s+/', ' ', trim( free_library_test_sql_unquote_identifiers( $query ) ) );
	}
}

/**
 * Build a complete editable child input.
 *
 * @param int    $id Item identity.
 * @param int    $parent_id Parent identity.
 * @param string $title Fixture title.
 * @param string $youtube_id Stored compatibility alias.
 * @return array<string,mixed>
 */
function item_read_editable_canonical_media_item( int $id, int $parent_id, string $title, string $youtube_id ): array {
	return array(
		'id'                         => $id,
		'parent_id'                  => $parent_id,
		'title'                      => $title,
		'slug'                       => 'editable-child-' . $id,
		'description'                => '',
		'extra_data'                 => '{}',
		'status'                     => 'publish',
		'source_type'                => 'google_drive',
		'source_value'               => 'legacy-drive-source-' . $id,
		'subtitle_source_type'       => 'google_drive',
		'subtitle_source_value'      => 'legacy-drive-caption-' . $id,
		'subtitle_language'          => 'fr',
		'date_display'               => 'Canonical display date',
		'publisher'                  => 'Canonical publisher',
		'date'                       => 'Legacy date',
		'publication_date'           => 'Legacy publication date',
		'book_date'                  => 'Legacy book date',
		'book_publication_date'      => 'Legacy book publication date',
		'item_book_publication_date' => 'Legacy item book publication date',
		'publisher_name'             => 'Legacy publisher name',
		'book_publisher'             => 'Legacy book publisher',
		'item_book_publisher'        => 'Legacy item book publisher',
		'youtube_id'                 => $youtube_id,
		'is_encrypted'               => 1,
		'original_filename'          => 'legacy-source-' . $id . '.pdf',
		'language_code'              => 'en',
		'container_title'            => 'Canonical journal',
		'identifier_1'               => 'Canonical ISSN',
		'identifier_2'               => 'Canonical DOI',
		'book_isbn'                  => 'Retired ISBN',
		'periodical_issn'            => 'Retired ISSN',
		'part_detail_1'              => '0',
		'part_detail_2'              => '',
		'extent'                     => null,
		'article_journal'            => 'Retired journal',
		'periodical_volume'          => 'Retired volume',
		'periodical_issue'           => 'Retired issue',
		'periodical_pages'           => 'Retired pages',
		'book_page_count'            => 999,
	);
}

/**
 * Build a version with explicit readiness and source facts.
 *
 * @param int   $id Version identity.
 * @param int   $item_id Item identity.
 * @param array $overrides Selected changed facts.
 * @return array<string,mixed>
 */
function item_read_editable_canonical_media_version( int $id, int $item_id, array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                  => $id,
			'item_id'             => $item_id,
			'author_id'           => 0,
			'source_type'         => 'youtube',
			'source_value'        => 'youtube-source-' . $id,
			'file_type'           => 'video',
			'is_encrypted'        => 0,
			'original_filename'   => 'editable-source-' . $id . '.mp4',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'source_metadata'     => '',
			'provider_managed'    => 0,
			'source_hash'         => 'editable-hash-' . $id,
			'date_created'        => '2026-10-30 00:00:00',
		),
		$overrides
	);
}

/**
 * Retain original non-trashed rows without rewriting version roles.
 *
 * @param array $versions Original version rows.
 * @return array
 */
function item_read_editable_canonical_media_expected_history( array $versions ): array {
	$history = array();
	foreach ( $versions as $version ) {
		if ( 'trashed' === ( $version['readiness_status'] ?? '' ) ) {
			continue;
		}
		// An editor is told what each file was made of (ADR-0209).
		$history[] = $version + array( 'edition' => null, 'recording' => null );
	}
	return $history;
}

item_read_policy_reset();
$database      = new Item_Read_Editable_Canonical_Media_DB();
$root_id       = 1;
$session_id    = 2;
$occurrence_id = 3;
$auxiliary_id  = 4;
$no_primary_id = 5;

$root_item                        = item_read_editable_canonical_media_item( $root_id, 0, 'Root', 'root-stored-alias' );
$session_item                     = item_read_editable_canonical_media_item( $session_id, $root_id, 'Session', 'stale-session-alias' );
$session_item['content_revision'] = '41';

$session_item = array_merge(
	$session_item,
	array(
		'language_code'      => 'FR',
		'book_language'      => 'DE',
		'item_book_language' => 'DE',
		'extra_data'         => wp_json_encode(
			array(
				'bibliography_language_codes' => array( 'DE', 'fr' ),
				'book_language'               => 'opaque extra data',
			),
			JSON_UNESCAPED_SLASHES
		),
	)
);

$session_item['date_display'] = addslashes( 'Canonical "date"' );
$session_item['publisher']    = addslashes( 'Canonical "publisher"' );

$occurrence_item = item_read_editable_canonical_media_item( $occurrence_id, $session_id, 'Occurrence', 'stale-occurrence-alias' );

$occurrence_item = array_merge(
	$occurrence_item,
	array(
		'language_code'      => null,
		'book_language'      => 'DE',
		'item_book_language' => 'DE',
	)
);

$occurrence_item['date_display'] = $session_item['date_display'];
$occurrence_item['publisher']    = $session_item['publisher'];
$retired_date_publisher_aliases  = array(
	'date',
	'publication_date',
	'book_date',
	'book_publication_date',
	'item_book_publication_date',
	'publisher_name',
	'book_publisher',
	'item_book_publisher',
);
foreach ( $retired_date_publisher_aliases as $alias ) {
	unset( $occurrence_item[ $alias ] );
}
$auxiliary_item = item_read_editable_canonical_media_item( $auxiliary_id, $session_id, 'Auxiliary resource', 'stale-auxiliary-alias' );

$auxiliary_item = array_merge(
	$auxiliary_item,
	array(
		'language_code'      => '',
		'book_language'      => 'DE',
		'item_book_language' => 'DE',
	)
);

$auxiliary_item['date_display'] = '';
$auxiliary_item['publisher']    = '';
$unknown_item_row_canaries      = array(
	'future_private_locator'  => 'editable-private-locator-value',
	'future_provider_secret'  => 'editable-provider-secret-value',
	'future_nested_item_data' => array( 'private_locator' => 'editable-unknown-column-value' ),
);
$session_item                   = array_merge( $session_item, $unknown_item_row_canaries );
$occurrence_item                = array_merge( $occurrence_item, $unknown_item_row_canaries );
$auxiliary_item                 = array_merge( $auxiliary_item, $unknown_item_row_canaries );
$no_primary_item                = item_read_editable_canonical_media_item( $no_primary_id, $session_id, 'No usable primary', 'stale-empty-alias' );
unset( $no_primary_item['language_code'] );
$no_primary_item = array_merge(
	$no_primary_item,
	array(
		'book_language'      => 'DE',
		'item_book_language' => 'DE',
	)
);

unset( $no_primary_item['date_display'], $no_primary_item['publisher'] );

$database->items_by_parent = array(
	$root_id       => array( $session_item ),
	$session_id    => array( $occurrence_item, $auxiliary_item, $no_primary_item ),
	$occurrence_id => array(),
	$auxiliary_id  => array(),
	$no_primary_id => array(),
);
$database->types_by_item   = array(
	$session_id    => (object) array(
		'term_id'           => 2,
		'slug'              => 'session',
		'logical_archetype' => 'unit',
		'media_type'        => 'video',
	),
	$occurrence_id => (object) array(
		'term_id'           => 3,
		'slug'              => 'unit',
		'logical_archetype' => 'unit',
		'media_type'        => 'video',
	),
	$auxiliary_id  => (object) array(
		'term_id'           => 4,
		'slug'              => 'resource',
		'logical_archetype' => 'singular',
		'media_type'        => 'video',
	),
	$no_primary_id => (object) array(
		'term_id'           => 5,
		'slug'              => 'resource',
		'logical_archetype' => 'singular',
		'media_type'        => 'video',
	),
);

$session_versions           = array(
	item_read_editable_canonical_media_version( 201, $session_id, array( 'source_value' => 'canonical-session-youtube' ) ),
	item_read_editable_canonical_media_version(
		202,
		$session_id,
		array(
			'source_value' => 'canonical-session-youtube',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		203,
		$session_id,
		array(
			'source_value' => 'higher-id-equal-primary',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		204,
		$session_id,
		array(
			'source_value'     => 'processing-must-not-win',
			'is_primary'       => 1,
			'readiness_status' => 'processing',
		)
	),
	item_read_editable_canonical_media_version(
		205,
		$session_id,
		array(
			'source_value'     => 'quarantined-must-not-win',
			'is_primary'       => 1,
			'readiness_status' => 'quarantined',
		)
	),
	item_read_editable_canonical_media_version(
		206,
		$session_id,
		array(
			'source_value'    => 'superseded-must-not-win',
			'is_primary'      => 1,
			'source_metadata' => '{"pdf_replacement":{"replaced_by":299}}',
		)
	),
	item_read_editable_canonical_media_version(
		207,
		$session_id,
		array(
			'source_type'       => 'local_file',
			'source_value'      => 'private://canonical-session-caption',
			'file_type'         => 'text/vtt',
			'original_filename' => 'session-caption.vtt',
			'language_code'     => 'EN',
			'is_primary'        => 1,
			'version_role'      => 'subtitle',
		)
	),
	item_read_editable_canonical_media_version(
		208,
		$session_id,
		array(
			'source_value' => '0',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		209,
		$session_id,
		array(
			'source_value' => 'undefined',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		210,
		$session_id,
		array(
			'source_value'     => 'trashed-must-not-win',
			'is_primary'       => 1,
			'readiness_status' => 'trashed',
		)
	),
	item_read_editable_canonical_media_version(
		211,
		$session_id,
		array(
			'source_type'   => 'local_file',
			'source_value'  => 'private://session-translation',
			'language_code' => null,
			'version_role'  => 'translation',
		)
	),
);
$occurrence_versions        = array(
	item_read_editable_canonical_media_version(
		301,
		$occurrence_id,
		array(
			'source_value' => 'canonical-occurrence-youtube',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		302,
		$occurrence_id,
		array(
			'source_value' => 'occurrence-dub-youtube',
			'version_role' => 'dub',
		)
	),
);
$auxiliary_versions         = array(
	item_read_editable_canonical_media_version(
		401,
		$auxiliary_id,
		array(
			'source_type'  => 'local_file',
			'source_value' => 'private://selected-primary-local',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version( 402, $auxiliary_id, array( 'source_value' => 'secondary-youtube' ) ),
);
$no_primary_versions        = array(
	item_read_editable_canonical_media_version(
		501,
		$no_primary_id,
		array(
			'source_value'     => 'processing-without-primary',
			'is_primary'       => 1,
			'readiness_status' => 'processing',
		)
	),
	item_read_editable_canonical_media_version(
		502,
		$no_primary_id,
		array(
			'source_value'     => 'quarantined-without-primary',
			'is_primary'       => 1,
			'readiness_status' => 'quarantined',
		)
	),
	item_read_editable_canonical_media_version(
		503,
		$no_primary_id,
		array(
			'source_value'    => 'superseded-without-primary',
			'is_primary'      => 1,
			'source_metadata' => '{"pdf_replacement":{"replaced_by":599}}',
		)
	),
	item_read_editable_canonical_media_version(
		507,
		$no_primary_id,
		array(
			'source_type'       => 'local_file',
			'source_value'      => 'superseded-epub-without-primary',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'replaced.epub',
			'is_primary'        => 1,
			'source_metadata'   => '{"epub_replacement":{"replaced_by":598}}',
		)
	),
	item_read_editable_canonical_media_version(
		504,
		$no_primary_id,
		array(
			'source_value' => 'subtitle-without-primary',
			'is_primary'   => 1,
			'version_role' => 'subtitle',
		)
	),
	item_read_editable_canonical_media_version(
		505,
		$no_primary_id,
		array(
			'source_value' => 'null',
			'is_primary'   => 1,
		)
	),
	item_read_editable_canonical_media_version(
		506,
		$no_primary_id,
		array(
			'source_value'     => 'trashed-without-primary',
			'is_primary'       => 1,
			'readiness_status' => 'trashed',
		)
	),
);
$database->versions_by_item = array(
	$session_id    => $session_versions,
	$occurrence_id => $occurrence_versions,
	$auxiliary_id  => $auxiliary_versions,
	$no_primary_id => $no_primary_versions,
);

$version_row_canaries = array(
	'file_size'                      => 123,
	'future_private_version_locator' => 'private://unknown-edit-version-locator',
	'future_nested_version_column'   => array( 'private_marker' => 'unknown-edit-version-secret' ),
);
foreach ( $database->versions_by_item as $item_id => $rows ) {
	$database->versions_by_item[ $item_id ] = array_map( static fn( array $version ): array => $version + $version_row_canaries, $rows );
}

$child_author_profile   = array(
	'id'               => '71',
	'name'             => 'Canonical "Author" \\ Name',
	'slug'             => 'canonical-author',
	'author_type'      => 'network',
	'entity_type'      => 'person',
	'is_structured'    => '0',
	'honorific_prefix' => '',
	'first_name'       => 'First',
	'middle_name'      => null,
	'last_name_prefix' => '0',
	'last_name'        => 'Last',
	'honorific_suffix' => null,
	'date_of_birth'    => null,
	'date_of_death'    => '2000-01-01',
	'network_user_id'  => '19',
	'bio'              => 'Stored "bio" \\ text',
	'override_bio'     => '0',
	'photo_path'       => 'authors/raw\\photo.jpg',
	'og_photo_path'    => null,
	'override_photo'   => '1',
	'date_created'     => '2026-10-30 00:00:00',
	'date_modified'    => null,
);
$child_author_canaries  = array(
	'future_private_author_locator' => 'private://unknown-author',
	'future_nested_author_column'   => array( 'private_marker' => 'unknown-author-secret' ),
	'photo_id'                      => 777,
	'photo_url'                     => 'https://provider.invalid/unreviewed-avatar',
	'network_user_avatar'           => 'https://provider.invalid/unreviewed-network-avatar',
	'role'                          => 'unreviewed-physical-role',
);
$child_credit_cells     = array(
	array(
		'author_role'  => 'Co-Editor / RAW',
		'display_name' => null,
	),
	array(
		'author_role'  => '',
		'display_name' => '',
	),
	array(
		'author_role'  => '0',
		'display_name' => '0',
	),
	array(
		'author_role'  => 'Speaker "A" \\ RAW',
		'display_name' => 'Credit "A" \\ literal',
	),
	array(
		'author_role'  => 'author',
		'display_name' => " <b>Exact</b>\tcredit ",
	),
);
$expected_child_authors = array();
foreach ( $child_credit_cells as $index => $credit ) {
	$profile                                    = array_replace( $child_author_profile, array( 'id' => (string) ( 71 - $index ) ) );
	$database->authors_by_item[ $session_id ][] = $profile + $credit + $child_author_canaries;
	$expected_child_authors[]                   = $profile + array(
		'role'         => $credit['author_role'],
		'display_name' => $credit['display_name'],
	);
}
$database->authors_by_item[ $occurrence_id ] = array( $database->authors_by_item[ $session_id ][3] );

$original_items    = $database->items_by_parent;
$original_versions = $database->versions_by_item;
$original_authors  = $database->authors_by_item;
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned isolated SQL double.
$GLOBALS['wpdb'] = $database;

$service  = new Free_Library_Item_Read_Service();
$children = item_read_policy_invoke( $service, 'get_related_materials_for_edit_recursive', array( $root_id ) );

item_read_editable_canonical_media_assert( 1 === count( $children ), 'root child is returned' );
$session = $children[0] ?? array();
item_read_editable_canonical_media_assert( (int) ( $session['id'] ?? 0 ) === $session_id, 'the representative session remains the root child' );
item_read_editable_canonical_media_assert( 41 === ( $session['content_revision'] ?? null ), 'child revision remains an integer with localization disabled' );
item_read_editable_canonical_media_assert(
	'fr' === ( $session['language_code'] ?? null )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $session ) )
		&& array( 'DE', 'fr' ) === ( $session['extra_data']['bibliography_language_codes'] ?? null )
		&& 'opaque extra data' === ( $session['extra_data']['book_language'] ?? null ),
	'editable recursive child normalizes its canonical language, omits retired scalars and preserves opaque bibliography metadata'
);
item_read_editable_canonical_media_assert( 'canonical-session-youtube' === ( $session['youtube_id'] ?? null ), 'session youtube_id is replaced by the lowest-id equal-primary canonical YouTube version' );
item_read_editable_canonical_media_assert( 'youtube' === ( $session['source_type'] ?? null ) && 'canonical-session-youtube' === ( $session['source_value'] ?? null ), 'child main aliases use canonical media instead of stale root pointers' );
item_read_editable_canonical_media_assert( 0 === ( $session['is_encrypted'] ?? null ) && 'editable-source-202.mp4' === ( $session['original_filename'] ?? null ) && 'editable-source-202.mp4' === ( $session['source_media_filename'] ?? null ), 'child encryption and filename aliases use the selected canonical version' );
item_read_editable_canonical_media_assert( 'local_file' === ( $session['subtitle_source_type'] ?? null ) && 'private://canonical-session-caption' === ( $session['subtitle_source_value'] ?? null ) && 'en' === ( $session['subtitle_language'] ?? null ) && 'session-caption.vtt' === ( $session['subtitle_filename'] ?? null ), 'child subtitle aliases use the canonical ready track and normalized language' );

$structure = $session['structure'] ?? array();
$auxiliary = $session['auxiliary'] ?? array();
foreach ( array_merge( array( $session ), $structure, $auxiliary ) as $editable_child_row ) {
	item_read_editable_canonical_media_assert(
		array() === array_intersect( array_keys( $unknown_item_row_canaries ), array_keys( $editable_child_row ) ),
		'editable recursive projection omits unknown item-row canaries from children and descendants'
	);
}
item_read_editable_canonical_media_assert(
	array( $occurrence_id ) === array_map(
		static function ( $item ) {
			return (int) $item['id'];
		},
		$structure
	),
	'the nested occurrence remains in the session structure bucket'
);
item_read_editable_canonical_media_assert(
	array( $auxiliary_id, $no_primary_id ) === array_map(
		static function ( $item ) {
			return (int) $item['id'];
		},
		$auxiliary
	),
	'singular children remain in the auxiliary bucket in database order'
);
item_read_editable_canonical_media_assert( 'canonical-occurrence-youtube' === ( $structure[0]['youtube_id'] ?? null ), 'nested occurrence youtube_id is normalized from its canonical YouTube version' );
item_read_editable_canonical_media_assert(
	'und' === ( $structure[0]['language_code'] ?? null )
		&& 'und' === ( $auxiliary[0]['language_code'] ?? null )
		&& 'und' === ( $auxiliary[1]['language_code'] ?? null ),
	'editable recursive children with null, empty or absent canonical codes use und despite populated legacy aliases'
);
item_read_editable_canonical_media_assert( array_key_exists( 'youtube_id', $auxiliary[0] ) && null === $auxiliary[0]['youtube_id'], 'a selected non-YouTube primary clears the stale child youtube_id' );
item_read_editable_canonical_media_assert( array_key_exists( 'youtube_id', $auxiliary[1] ) && null === $auxiliary[1]['youtube_id'], 'a child without a usable canonical primary clears the stale child youtube_id' );
item_read_editable_canonical_media_assert( 'local_file' === ( $auxiliary[0]['source_type'] ?? null ) && 'private://selected-primary-local' === ( $auxiliary[0]['source_value'] ?? null ), 'non-YouTube primary aliases also use the canonical version' );
item_read_editable_canonical_media_assert( null === $auxiliary[1]['source_type'] && null === $auxiliary[1]['source_value'] && 0 === $auxiliary[1]['is_encrypted'] && '' === $auxiliary[1]['original_filename'] && '' === $auxiliary[1]['source_media_filename'], 'missing usable main media never falls back to stale source, encryption or filename roots' );
item_read_editable_canonical_media_assert( null === $structure[0]['subtitle_source_type'] && null === $structure[0]['subtitle_source_value'] && null === $structure[0]['subtitle_language'] && '' === $structure[0]['subtitle_filename'], 'missing ready subtitles clear all stale caption aliases' );

$session_history = item_read_editable_canonical_media_expected_history( $session_versions );
foreach ( array_merge( array( $session ), $structure, $auxiliary ) as $bibliographic_child ) {
	item_read_editable_canonical_media_assert(
		array() === array_intersect( array( 'article_journal', 'book_isbn', 'periodical_issn', 'periodical_volume', 'periodical_issue', 'periodical_pages', 'book_page_count' ), array_keys( $bibliographic_child ) ),
		'editable children and grandchildren omit retired bibliographic aliases'
	);
	item_read_editable_canonical_media_assert(
		array() === array_intersect( array_merge( $retired_date_publisher_aliases, array( 'book_language', 'item_book_language' ) ), array_keys( $bibliographic_child ) ),
		'editable children and grandchildren omit retired date, publisher and language aliases'
	);
	item_read_editable_canonical_media_assert(
		'Canonical journal' === ( $bibliographic_child['container_title'] ?? '' )
			&& 'Canonical ISSN' === ( $bibliographic_child['identifier_1'] ?? null )
			&& 'Canonical DOI' === ( $bibliographic_child['identifier_2'] ?? null )
			&& '0' === ( $bibliographic_child['part_detail_1'] ?? null )
			&& '' === ( $bibliographic_child['part_detail_2'] ?? null )
			&& array_key_exists( 'extent', $bibliographic_child )
			&& null === $bibliographic_child['extent'],
		'editable children preserve canonical journal, zero, empty and null metadata'
	);
}
item_read_editable_canonical_media_assert(
	'Canonical "date"' === ( $session['date_display'] ?? null )
		&& 'Canonical "publisher"' === ( $session['publisher'] ?? null ),
	'canonical display date and publisher are unescaped without reading conflicting legacy values'
);
item_read_editable_canonical_media_assert(
	( $session['date_display'] ?? null ) === ( $structure[0]['date_display'] ?? null )
		&& ( $session['publisher'] ?? null ) === ( $structure[0]['publisher'] ?? null ),
	'canonical child response is unchanged when every retired date and publisher column is absent'
);
item_read_editable_canonical_media_assert(
	'' === ( $auxiliary[0]['date_display'] ?? null )
		&& '' === ( $auxiliary[0]['publisher'] ?? null ),
	'blank canonical child date and publisher values never revive conflicting legacy fields'
);
item_read_editable_canonical_media_assert(
	array_key_exists( 'date_display', $auxiliary[1] )
		&& '' === $auxiliary[1]['date_display']
		&& array_key_exists( 'publisher', $auxiliary[1] )
		&& '' === $auxiliary[1]['publisher'],
	'missing canonical child columns project as empty values without legacy fallbacks'
);
item_read_editable_canonical_media_assert( ( $session['versions'] ?? null ) === $session_history, 'session editor history retains every non-trashed version and exact stored role values' );
$session_history_ids = array_map(
	static function ( $version ) {
		return (int) $version['id'];
	},
	$session['versions'] ?? array()
);
item_read_editable_canonical_media_assert( array( 201, 202, 203, 204, 205, 206, 207, 208, 209, 211 ) === $session_history_ids, 'trashed session versions are excluded while processing, quarantined, superseded, subtitle and sentinel rows remain in history' );
item_read_editable_canonical_media_assert( 'translation' === ( $session['versions'][9]['version_role'] ?? null ), 'full edit history leaves an unsupported stored role value unchanged for review' );
item_read_editable_canonical_media_assert(
	array_key_exists( 'language_code', $session['versions'][9] ?? array() ) && null === $session['versions'][9]['language_code'],
	'item language normalization leaves a null version.language_code unchanged'
);
item_read_editable_canonical_media_assert( 'local_file' === ( $session['versions'][9]['source_type'] ?? null ) && 'private://session-translation' === ( $session['versions'][9]['source_value'] ?? null ), 'version history retains source type and source value alongside the unsupported role value' );
item_read_editable_canonical_media_assert( item_read_editable_canonical_media_expected_history( $occurrence_versions ) === ( $structure[0]['versions'] ?? null ), 'nested occurrence retains its complete non-trashed version history' );
item_read_editable_canonical_media_assert( item_read_editable_canonical_media_expected_history( $auxiliary_versions ) === ( $auxiliary[0]['versions'] ?? null ), 'selected non-YouTube item retains all media versions in history' );
item_read_editable_canonical_media_assert( item_read_editable_canonical_media_expected_history( $no_primary_versions ) === ( $auxiliary[1]['versions'] ?? null ), 'no-primary item retains all non-trashed versions in history' );

item_read_editable_canonical_media_assert( $original_items === $database->items_by_parent, 'recursive projection leaves input item rows unchanged' );
item_read_editable_canonical_media_assert( $original_versions === $database->versions_by_item, 'recursive projection leaves input version rows unchanged' );
item_read_editable_canonical_media_assert( $expected_child_authors === $session['authors'], 'child authors preserve row order, exact physical profile values and raw nullable/empty/zero/text credits while emitting only finite fields' );
item_read_editable_canonical_media_assert( array( $expected_child_authors[3] ) === $structure[0]['authors'], 'descendant authors preserve literal quotes and backslashes without formatting or provider enrichment' );
item_read_editable_canonical_media_assert( array() === $auxiliary[0]['authors'], 'an empty child author read remains an explicit empty list' );
item_read_editable_canonical_media_assert( $original_authors === $database->authors_by_item, 'recursive author projection leaves every producer row unchanged' );

$valid_child_author = $original_authors[ $occurrence_id ][0];
$missing_role       = $valid_child_author;
$missing_credit     = $valid_child_author;
unset( $missing_role['author_role'], $missing_credit['display_name'] );
$invalid_child_authors = array(
	'missing role'   => $missing_role,
	'missing credit' => $missing_credit,
	'null row'       => null,
	'string row'     => 'malformed-author',
	'integer row'    => 1,
	'boolean row'    => false,
	'object row'     => (object) $valid_child_author,
);
foreach ( array( null, 0, false, array(), (object) array() ) as $index => $invalid_role ) {
	$invalid_child_authors[ 'malformed role ' . $index ] = array_replace( $valid_child_author, array( 'author_role' => $invalid_role ) );
}
foreach ( array( 0, false, array(), (object) array() ) as $index => $invalid_credit ) {
	$invalid_child_authors[ 'malformed credit ' . $index ] = array_replace( $valid_child_author, array( 'display_name' => $invalid_credit ) );
}
foreach ( $invalid_child_authors as $case => $invalid_author ) {
	$database->authors_by_item[ $occurrence_id ] = array( $valid_child_author, $invalid_author );
	$authors_preimage                            = $database->authors_by_item;
	$refused_children                            = item_read_policy_invoke( $service, 'get_related_materials_for_edit_recursive', array( $root_id ) );
	item_read_editable_canonical_media_assert( is_wp_error( $refused_children ) && 'catalogue_unavailable' === $refused_children->get_error_code() && array( 'status' => 503 ) === $refused_children->get_error_data(), 'a descendant ' . $case . ' refuses the whole recursive response with the existing availability error' );
	item_read_editable_canonical_media_assert( $authors_preimage === $database->authors_by_item, 'refusing a descendant ' . $case . ' leaves all producer author rows unchanged' );
}
$database->authors_by_item = $original_authors;
item_read_editable_canonical_media_assert( item_read_policy_invoke( $service, 'get_related_materials_for_edit_recursive', array( $root_id ) ) === $children, 'restoring valid descendant authors yields the complete original tree after refusals' );

foreach ( $database->items_by_parent as &$item_rows ) {
	foreach ( $item_rows as &$item_row ) {
		foreach ( array( 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'subtitle_source_type', 'subtitle_source_value', 'subtitle_language', 'book_language', 'item_book_language' ) as $root_field ) {
			unset( $item_row[ $root_field ] );
		}
	}
	unset( $item_row );
}
unset( $item_rows );
$without_root_columns = item_read_policy_invoke( $service, 'get_related_materials_for_edit_recursive', array( $root_id ) );
item_read_editable_canonical_media_assert( $children === $without_root_columns, 'the full child projection is unchanged when retired language aliases and legacy source columns are absent' );
item_read_editable_canonical_media_assert( ! empty( $database->queries ), 'the fixture records SQL reads' );
foreach ( $database->queries as $query ) {
	$normalized = preg_replace( '/\s+/', ' ', trim( $query ) );
	item_read_editable_canonical_media_assert( 1 === preg_match( '/^(SELECT|SHOW COLUMNS)\b/', $normalized ), 'every database operation is a read: ' . $normalized );
}

item_read_policy_reset();
$root_service              = new Free_Library_Item_Read_Service();
$root_item_with_aliases    = item_read_policy_item(
	array(
		'id'                         => 91,
		'parent_id'                  => 23,
		'content_revision'           => 7,
		'translation_group_id'       => 'canonical-image-group',
		'language_code'              => 'PL',
		'book_language'              => 'DE',
		'item_book_language'         => 'DE',
		'extra_data'                 => array(
			'bibliography_language_codes' => array( 'DE', 'fr' ),
			'book_language'               => 'opaque root extra data',
			'item_book_language'          => 'opaque root extra data',
		),
		'container_title'            => 'Canonical root container',
		'identifier_1'               => 'ROOT-IDENTIFIER-1',
		'identifier_2'               => 'ROOT-IDENTIFIER-2',
		'part_detail_1'              => 'Root part one',
		'part_detail_2'              => 'Root part two',
		'extent'                     => '9 pages',
		'future_private_locator'     => 'root-private-locator-value',
		'future_provider_secret'     => 'root-provider-secret-value',
		'future_nested_item_data'    => array( 'private_locator' => 'root-unknown-column-value' ),
		'is_recommendation'          => 0,
		'is_unlisted'                => 1,
		'lms_mode'                   => 0,
		'access_level'               => 'members',
		'visibility'                 => 'private',
		'sharing_token'              => 'private-image-token',
		'thumbnail_id'               => 901,
		'thumbnail_gdrive_id'        => 'legacy-thumbnail-drive-id',
		'thumbnail_path'             => 'items/canonical-thumbnail.jpg',
		'og_thumbnail_id'            => 902,
		'og_image_path'              => 'items/canonical-og.jpg',
		'date_display'               => 'Canonical root date',
		'date_end'                   => '2027-02-03 16:45:12',
		'publisher'                  => 'Canonical root publisher',
		'date'                       => 'Legacy date',
		'publication_date'           => 'Legacy publication date',
		'book_date'                  => 'Legacy book date',
		'book_publication_date'      => 'Legacy book publication date',
		'item_book_publication_date' => 'Legacy item book publication date',
		'publisher_name'             => 'Legacy publisher name',
		'book_publisher'             => 'Legacy book publisher',
		'item_book_publisher'        => 'Legacy item book publisher',
	)
);
$root_item_preimage        = (array) $root_item_with_aliases;
$root_edit_author          = (object) array(
	'id'              => 17,
	'slug'            => 'canonical-photo-author',
	'name'            => 'Canonical Photo Author',
	'display_name'    => 'Canonical Display Name',
	'author_type'     => 'custom',
	'author_role'     => 'editor',
	'network_user_id' => 0,
	'bio'             => 'Canonical author biography',
	'override_bio'    => 1,
	'override_photo'  => 1,
	'photo_id'        => 991,
	'photo_gdrive_id' => 'legacy-author-drive-id',
	'photo_path'      => 'authors/canonical-photo.jpg',
	'og_photo_id'     => 992,
	'og_photo_path'   => 'authors/canonical-og-photo.jpg',
);
$root_edit_author_preimage = (array) $root_edit_author;
$GLOBALS['wpdb']->authors  = array( $root_edit_author );
$GLOBALS['wpdb']->item     = $root_item_with_aliases;

$ctx_child = item_read_policy_item(
	array(
		'id'        => 92,
		'parent_id' => 91,
		'title'     => 'Editable root media child',
	)
);

$ctx_grandchild = item_read_policy_item(
	array(
		'id'        => 93,
		'parent_id' => 92,
		'title'     => 'Editable root media grandchild',
	)
);

$GLOBALS['wpdb']->children_by_parent = array(
	91 => array( (array) $ctx_child ),
	92 => array( (array) $ctx_grandchild ),
);

$GLOBALS['wpdb']->child_types = array(
	(object) array(
		'item_id'           => 92,
		'term_id'           => 920,
		'slug'              => 'session',
		'logical_archetype' => 'unit',
		'media_type'        => 'video',
	),
	(object) array(
		'item_id'           => 93,
		'term_id'           => 930,
		'slug'              => 'resource',
		'logical_archetype' => 'singular',
		'media_type'        => 'document',
	),
);

$GLOBALS['wpdb']->authors_by_item = array(
	92 => array(),
	93 => array(),
);

$root_edit_with_aliases = item_read_policy_read_for_edit( $root_service, 91 );
$root_edit_author_data  = $root_edit_with_aliases['authors'][0] ?? array();

$root_versions_before      = $GLOBALS['wpdb']->versions;
$root_version_owned        = item_read_editable_canonical_media_version(
	991,
	91,
	array(
		'source_type'       => 'google_drive',
		'source_value'      => 'opaque-drive-selector',
		'is_encrypted'      => 1,
		'original_filename' => 'Encrypted source.pdf',
		'source_metadata'   => '{"opaque_source":["0",null,{"nested":"keep"}]}',
	)
);
$root_versions_raw         = array( $root_version_owned + $version_row_canaries + array( 'source_media_filename' => 'untrusted-physical-filename' ) );
$GLOBALS['wpdb']->versions = $root_versions_raw;
$bounded_root              = item_read_policy_read_for_edit( $root_service, 91 );
item_read_editable_canonical_media_assert( is_array( $bounded_root ) && array( $root_version_owned + array( 'edition' => null, 'recording' => null, 'source_media_filename' => 'Encrypted source.pdf' ) ) === $bounded_root['versions'], 'Root edit versions retain every declared raw cell and opaque metadata while rejecting unknown physical columns and deriving the encrypted source filename' );
item_read_editable_canonical_media_assert( $root_versions_raw === $GLOBALS['wpdb']->versions, 'Finite root version projection leaves producer rows untouched' );
$GLOBALS['wpdb']->versions = $root_versions_before;

item_read_editable_canonical_media_assert(
	'Canonical root date' === ( $root_edit_with_aliases['date_display'] ?? null )
		&& '2027-02-03 16:45:12' === ( $root_edit_with_aliases['date_end'] ?? null )
		&& 'Canonical root publisher' === ( $root_edit_with_aliases['publisher'] ?? null )
		&& array() === array_intersect( array_merge( $retired_date_publisher_aliases, array( 'book_language', 'item_book_language' ) ), array_keys( $root_edit_with_aliases ) )
		&& array() === array_intersect( array( 'image_id', 'gdrive_image_id', 'og_image_id' ), array_keys( $root_edit_with_aliases ) )
		&& 'items/canonical-thumbnail.jpg' === ( $root_edit_with_aliases['thumbnail_path'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $root_edit_with_aliases['image_url'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $root_edit_with_aliases['thumbnail_url'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $root_edit_with_aliases['cover_url'] ?? null )
		&& 91 === ( $root_edit_with_aliases['id'] ?? null )
		&& 23 === ( $root_edit_with_aliases['parent_id'] ?? null )
		&& 7 === ( $root_edit_with_aliases['content_revision'] ?? null )
		&& 'canonical-image-group' === ( $root_edit_with_aliases['translation_group_id'] ?? null )
		&& 'pl' === ( $root_edit_with_aliases['language_code'] ?? null )
		&& 'Canonical root container' === ( $root_edit_with_aliases['container_title'] ?? null )
		&& 'ROOT-IDENTIFIER-1' === ( $root_edit_with_aliases['identifier_1'] ?? null )
		&& 'ROOT-IDENTIFIER-2' === ( $root_edit_with_aliases['identifier_2'] ?? null )
		&& 'Root part one' === ( $root_edit_with_aliases['part_detail_1'] ?? null )
		&& 'Root part two' === ( $root_edit_with_aliases['part_detail_2'] ?? null )
		&& '9 pages' === ( $root_edit_with_aliases['extent'] ?? null )
		&& array( 'DE', 'fr' ) === ( $root_edit_with_aliases['extra_data']['bibliography_language_codes'] ?? null )
		&& 'opaque root extra data' === ( $root_edit_with_aliases['extra_data']['book_language'] ?? null )
		&& 'opaque root extra data' === ( $root_edit_with_aliases['extra_data']['item_book_language'] ?? null )
		&& 0 === ( $root_edit_with_aliases['is_recommendation'] ?? null )
		&& 1 === ( $root_edit_with_aliases['is_unlisted'] ?? null )
		&& 0 === ( $root_edit_with_aliases['lms_mode'] ?? null )
		&& 'members' === ( $root_edit_with_aliases['access_level'] ?? null )
		&& 'private' === ( $root_edit_with_aliases['visibility'] ?? null )
		&& 'private-image-token' === ( $root_edit_with_aliases['sharing_token'] ?? null ),
	'root edit projection retains identity, revision, privacy, flags and canonical image values while omitting stored image aliases'
);
item_read_policy_assert_no_unknown_item_columns( $root_edit_with_aliases, 'root editor projection' );
item_read_editable_canonical_media_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $root_edit_author_data ) )
		&& 17 === ( $root_edit_author_data['id'] ?? null )
		&& 'canonical-photo-author' === ( $root_edit_author_data['slug'] ?? null )
		&& 'Canonical Photo Author' === ( $root_edit_author_data['name'] ?? null )
		&& 'Canonical Display Name' === ( $root_edit_author_data['display_name'] ?? null )
		&& 'editor' === ( $root_edit_author_data['role'] ?? null )
		&& true === ( $root_edit_author_data['is_editor'] ?? null )
		&& true === ( $root_edit_author_data['override_photo'] ?? null )
		&& 'authors/canonical-photo.jpg' === ( $root_edit_author_data['photo_path'] ?? null )
		&& 'authors/canonical-og-photo.jpg' === ( $root_edit_author_data['og_photo_path'] ?? null )
		&& 'https://library.invalid/files/authors%2Fcanonical-photo.jpg' === ( $root_edit_author_data['photo_url'] ?? null )
		&& $root_item_preimage === (array) $root_item_with_aliases
		&& $root_edit_author_preimage === (array) $root_edit_author,
	'item edit nested authors omit stored photo markers while preserving canonical data and both database preimages'
);
$GLOBALS['item_read_policy_state']['editor'] = true;

// Execute the distinct item-edit thumbnail caller without changing its photo authority.
$avatar_author                  = clone $root_edit_author;
$avatar_author->author_type     = 'network';
$avatar_author->network_user_id = 42;
$avatar_author->override_photo  = 0;
$avatar_author_preimage         = (array) $avatar_author;
$GLOBALS['wpdb']->authors       = array( $avatar_author );
foreach ( array( 'https://cdn.example/thumb.jpg?signature=a%2Bb', false, null, array( 'private' => 'excluded' ), 'https://0@cdn.example/thumb.jpg' ) as $avatar_cell ) {
	$GLOBALS['editable_avatar_cell']  = $avatar_cell;
	$GLOBALS['editable_avatar_calls'] = array();
	$avatar_result                    = item_read_policy_read_for_edit( $root_service, 91 );
	$avatar_output                    = $avatar_result['authors'][0] ?? array();
	$expected_avatar                  = is_array( $avatar_cell ) || 'https://0@cdn.example/thumb.jpg' === $avatar_cell ? '' : $avatar_cell;
	$actual_photo                     = $avatar_output['photo_url'] ?? null;
	$photo_matches                    = empty( $expected_avatar ) ? ! array_key_exists( 'photo_url', $avatar_output ) : $expected_avatar === $actual_photo;
	item_read_editable_canonical_media_assert(
		17 === $avatar_output['id'] && 'editor' === $avatar_output['role']
			&& 'Canonical Display Name' === $avatar_output['display_name']
			&& $expected_avatar === $avatar_output['network_user_avatar']
			&& $photo_matches
			&& array(
				array(
					'item_id' => 42,
					'type'    => 'thumb',
					'html'    => false,
				),
			) === $GLOBALS['editable_avatar_calls']
			&& $avatar_author_preimage === (array) $avatar_author,
		'item edit admits the returned thumbnail while preserving canonical attribution, raw rows and the existing nonempty promotion rule'
	);
}
$avatar_author->override_photo   = 1;
$GLOBALS['editable_avatar_cell'] = array( 'private' => 'excluded' );
$avatar_override                 = item_read_policy_read_for_edit( $root_service, 91 );
item_read_editable_canonical_media_assert(
	'https://library.invalid/files/authors%2Fcanonical-photo.jpg' === $avatar_override['authors'][0]['photo_url']
		&& '' === $avatar_override['authors'][0]['network_user_avatar'],
	'item edit retains the stored-photo override when the independently requested thumbnail is malformed'
);
$GLOBALS['editable_avatar_throw'] = true;
$avatar_threw                     = false;
try {
	item_read_policy_read_for_edit( $root_service, 91 );
} catch ( RuntimeException $exception ) {
	$avatar_threw = 'Selected thumbnail failure.' === $exception->getMessage();
}
item_read_editable_canonical_media_assert( $avatar_threw, 'the item-edit thumbnail provider exception still stops the read' );
$GLOBALS['wpdb']->authors = array( $root_edit_author );
unset( $GLOBALS['editable_avatar_cell'], $GLOBALS['editable_avatar_calls'], $GLOBALS['editable_avatar_throw'] );

$root_response_with_aliases = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_item_with_aliases, array(), array(), array( $root_edit_author ), array(), array(), null, '', '' )
);
item_read_editable_canonical_media_assert(
	'Canonical root date' === ( $root_response_with_aliases['date_display'] ?? null )
		&& 'Canonical root publisher' === ( $root_response_with_aliases['publisher'] ?? null )
		&& 'Canonical root container' === ( $root_response_with_aliases['container_title'] ?? null )
		&& 'ROOT-IDENTIFIER-1' === ( $root_response_with_aliases['identifier_1'] ?? null )
		&& 'ROOT-IDENTIFIER-2' === ( $root_response_with_aliases['identifier_2'] ?? null )
		&& 'Root part one' === ( $root_response_with_aliases['part_detail_1'] ?? null )
		&& 'Root part two' === ( $root_response_with_aliases['part_detail_2'] ?? null )
		&& '9 pages' === ( $root_response_with_aliases['extent'] ?? null )
		&& false === ( $root_response_with_aliases['lms_mode'] ?? null )
		&& array( 'DE', 'fr' ) === ( $root_response_with_aliases['extra_data']['bibliography_language_codes'] ?? null )
		&& 'opaque root extra data' === ( $root_response_with_aliases['extra_data']['book_language'] ?? null )
		&& 'opaque root extra data' === ( $root_response_with_aliases['extra_data']['item_book_language'] ?? null )
		&& array() === array_intersect( array_merge( $retired_date_publisher_aliases, array( 'book_language', 'item_book_language' ) ), array_keys( $root_response_with_aliases ) )
		&& array() === array_intersect( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), array_keys( $root_response_with_aliases ) )
		&& 'items/canonical-thumbnail.jpg' === ( $root_response_with_aliases['thumbnail_path'] ?? null )
		&& 'items/canonical-og.jpg' === ( $root_response_with_aliases['og_image_path'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $root_response_with_aliases['thumbnail_url'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $root_response_with_aliases['cover_url'] ?? null )
		&& 91 === ( $root_response_with_aliases['id'] ?? null )
		&& 23 === ( $root_response_with_aliases['parent_id'] ?? null )
		&& 7 === ( $root_response_with_aliases['content_revision'] ?? null )
		&& 'canonical-image-group' === ( $root_response_with_aliases['translation_group_id'] ?? null )
		&& 'pl' === ( $root_response_with_aliases['language_code'] ?? null )
		&& array( 'DE', 'fr' ) === ( $root_response_with_aliases['extra_data']['bibliography_language_codes'] ?? null )
		&& 'opaque root extra data' === ( $root_response_with_aliases['extra_data']['book_language'] ?? null )
		&& 'opaque root extra data' === ( $root_response_with_aliases['extra_data']['item_book_language'] ?? null )
		&& false === ( $root_response_with_aliases['is_recommendation'] ?? null )
		&& true === ( $root_response_with_aliases['is_unlisted'] ?? null )
		&& false === ( $root_response_with_aliases['lms_mode'] ?? null )
		&& 'private' === ( $root_response_with_aliases['visibility'] ?? null )
		&& '' === ( $root_response_with_aliases['sharing_token'] ?? null )
		&& 17 === ( $root_response_with_aliases['authors_full'][0]['id'] ?? null )
		&& 'editor' === ( $root_response_with_aliases['authors_full'][0]['role'] ?? null )
		&& true === ( $root_response_with_aliases['authors_full'][0]['is_editor'] ?? null )
		&& 1 === ( $root_response_with_aliases['authors_full'][0]['override_photo'] ?? null )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $root_response_with_aliases['authors_full'][0] ?? array() ) )
		&& 'authors/canonical-photo.jpg' === ( $root_response_with_aliases['authors_full'][0]['photo_path'] ?? null )
		&& 'https://library.invalid/files/authors%2Fcanonical-photo.jpg' === ( $root_response_with_aliases['authors_full'][0]['photo_url'] ?? null ),
	'editor detail/list formatter retains canonical item and nested author data while stripping every stored media marker'
);
item_read_policy_assert_no_unknown_item_columns( $root_response_with_aliases, 'root formatted public projection' );

$response_reference                          = (object) array(
	'id'            => 77,
	'relation_type' => 'reference',
);
$GLOBALS['item_read_policy_state']['editor'] = true;
$editor_media_response                       = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array(
		$root_item_with_aliases,
		array(),
		array(),
		array( $root_edit_author ),
		array(),
		array( $response_reference ),
		array(
			'title' => 'Parent title',
			'slug'  => 'parent-slug',
		),
		'private-image-token',
		'',
	)
);
item_read_editable_canonical_media_assert(
	array( $response_reference ) === ( $editor_media_response['references'] ?? null )
		&& 'Parent title' === ( $editor_media_response['parent_title'] ?? null )
		&& 'parent-slug' === ( $editor_media_response['parent_slug'] ?? null ),
	'editor serialization preserves the reference relationship and parent identity alongside canonical image data'
);

$GLOBALS['item_read_policy_state']['editor'] = false;
$public_media_response                       = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array(
		$root_item_with_aliases,
		array(),
		array(),
		array( $root_edit_author ),
		array(),
		array( $response_reference ),
		array(
			'title' => 'Parent title',
			'slug'  => 'parent-slug',
		),
		'private-image-token',
		'',
	)
);
item_read_editable_canonical_media_assert(
	array() === array_intersect( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), array_keys( $public_media_response ) )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $public_media_response['authors_full'][0] ?? array() ) )
		&& 'https://library.invalid/cover.jpg' === ( $public_media_response['thumbnail_url'] ?? null )
		&& 'https://library.invalid/cover.jpg' === ( $public_media_response['cover_url'] ?? null )
		&& 91 === ( $public_media_response['id'] ?? null )
		&& 17 === ( $public_media_response['authors_full'][0]['id'] ?? null )
		&& 'editor' === ( $public_media_response['authors_full'][0]['role'] ?? null )
		&& true === ( $public_media_response['authors_full'][0]['is_editor'] ?? null )
		&& 'https://library.invalid/files/authors%2Fcanonical-photo.jpg' === ( $public_media_response['authors_full'][0]['photo_url'] ?? null ),
	'public detail/list formatter omits stored markers while retaining canonical image URLs and contributor identity'
);
$root_public_role_versions = array(
	item_read_editable_canonical_media_version(
		901,
		91,
		array(
			'source_type'  => 'local_file',
			'source_value' => 'private://canonical-root-translation',
			'file_type'    => 'application/pdf',
			'version_role' => 'translated_document',
		)
	),
	item_read_editable_canonical_media_version(
		902,
		91,
		array(
			'source_type'  => 'local_file',
			'source_value' => 'private://role-alias-root-translation',
			'file_type'    => 'application/pdf',
			'version_role' => 'translation',
		)
	),
);

$ctx_versions_before       = $GLOBALS['wpdb']->versions;
$GLOBALS['wpdb']->versions = $root_public_role_versions;

$GLOBALS['wpdb']->queries = array();

$ctx_full_edit = item_read_policy_read_for_edit( $root_service, 91 );

$ctx_full_children = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		static fn( $query ): bool => false !== strpos( (string) $query, 'WHERE parent_id' )
	)
);

item_read_editable_canonical_media_assert( is_array( $ctx_full_edit ), 'full edit read remains available with the seeded nested child tree' );
item_read_editable_canonical_media_assert( count( $ctx_full_children ) >= 2, 'full edit read traverses direct children and a recursive descendant query' );
item_read_editable_canonical_media_assert( array( 901, 902 ) === array_column( $ctx_full_edit['versions'] ?? array(), 'id' ), 'full edit root media retains the selected version history' );

$GLOBALS['wpdb']->queries = array();

$ctx_edit = item_read_policy_with_edit_access( static fn() => $root_service->get_item_media_context_for_edit( 91 ) );

$ctx_keys = array(
	'id',
	'title',
	'slug',
	'visibility',
	'can_share',
	'can_edit',
	'permalink',
	'authors_full',
	'date_display',
	'publisher',
	'identifier_1',
	'identifier_2',
	'versions',
	'assets',
	'translations',
	'language_code',
	'content_revision',
	'thumbnail_image',
	'thumbnail_url',
);

$ctx_expected = is_array( $ctx_full_edit )
	? array_intersect_key( $ctx_full_edit, array_fill_keys( $ctx_keys, true ) )
	: array();

$ctx_child_queries = array_filter(
	$GLOBALS['wpdb']->queries,
	static fn( $query ): bool => false !== strpos( (string) $query, 'WHERE parent_id' )
);
item_read_editable_canonical_media_assert(
	is_array( $ctx_edit )
		&& $ctx_expected === $ctx_edit
		&& array_keys( $ctx_expected ) === array_keys( $ctx_edit )
		&& array() === $ctx_child_queries,
	'edit media context preserves exactly the present root media fields, nested version values and nulls while skipping all hierarchy reads'
);
item_read_editable_canonical_media_assert(
	array( 901, 902 ) === array_column( $ctx_edit['versions'] ?? array(), 'id' )
		&& array( 'translated_document', 'translation' ) === array_column( $ctx_edit['versions'] ?? array(), 'version_role' )
		&& array() === array_intersect( array( 'description', 'parent_id', 'sharing_token', 'structure', 'auxiliary', 'future_private_locator' ), array_keys( $ctx_edit ) ),
	'edit media context retains both exact stored version roles without credentials, hierarchy or unknown root fields'
);
$GLOBALS['wpdb']->versions = $ctx_versions_before;

$root_public_role_response = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_item_with_aliases, array(), $root_public_role_versions, array(), array(), array(), null, 'private-image-token', '' )
);
item_read_editable_canonical_media_assert(
	array( 901 ) === array_column( $root_public_role_response['versions'] ?? array(), 'id' )
		&& array( 901 ) === array_column( $root_public_role_response['translations'] ?? array(), 'id' )
		&& 'translated_document' === ( $root_public_role_response['translations'][0]['version_role'] ?? null ),
	'public root media projection keeps canonical translated documents and excludes the retired role alias from every canonical bucket'
);

$root_withdrawn_versions = array(
	item_read_editable_canonical_media_version(
		905,
		91,
		array(
			'source_type'       => 'local_file',
			'source_value'      => 'private://current-epub',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'current.epub',
			'is_primary'        => 1,
		)
	),
	item_read_editable_canonical_media_version(
		904,
		91,
		array(
			'source_type'       => 'local_file',
			'source_value'      => 'private://withdrawn-epub',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'withdrawn.epub',
			'source_metadata'   => '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}',
		)
	),
	item_read_editable_canonical_media_version(
		906,
		91,
		array(
			'source_type'       => 'local_file',
			'source_value'      => 'private://withdrawn-translation',
			'file_type'         => 'application/pdf',
			'original_filename' => 'withdrawn-translation.pdf',
			'version_role'      => 'translated_document',
			'source_metadata'   => '{"reader_withdrawal_v1":"damaged"}',
		)
	),
);
$root_withdrawn_response = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_item_with_aliases, array(), $root_withdrawn_versions, array(), array(), array(), null, 'private-image-token', '' )
);
item_read_editable_canonical_media_assert(
	array( 905 ) === array_column( $root_withdrawn_response['versions'] ?? array(), 'id' )
		&& array() === array_column( $root_withdrawn_response['translations'] ?? array(), 'id' )
		&& ! in_array( 904, array_column( $root_withdrawn_response['assets'] ?? array(), 'id' ), true ),
	'reader payload leaves out versions withdrawn from readers, including one with a damaged marker, from every bucket'
);
$withdrawn_versions_before = $GLOBALS['wpdb']->versions;
$GLOBALS['wpdb']->versions = $root_withdrawn_versions;
$withdrawn_edit_context    = item_read_policy_with_edit_access( static fn() => $root_service->get_item_media_context_for_edit( 91 ) );
$GLOBALS['wpdb']->versions = $withdrawn_versions_before;
item_read_editable_canonical_media_assert(
	is_array( $withdrawn_edit_context )
		&& array( 905, 904, 906 ) === array_column( $withdrawn_edit_context['versions'] ?? array(), 'id' )
		&& false !== strpos( (string) ( $withdrawn_edit_context['versions'][1]['source_metadata'] ?? '' ), 'reader_withdrawal_v1' ),
	'editor media context still lists withdrawn versions with their marker so they can be offered again'
);

// Linked versions say in the edit context whether their file is there.
$linked_versions = array();
foreach ( array( 907, 908, 909 ) as $linked_id ) {
	$linked_versions[] = item_read_editable_canonical_media_version( $linked_id, 91, array( 'source_type' => 'source_object', 'file_type' => 'pdf' ) );
}
$linked_versions[] = item_read_editable_canonical_media_version( 910, 91 );
$GLOBALS['wpdb']->versions = $linked_versions;
$GLOBALS['wpdb']->links    = array(
	array( 'item_version_id' => '907', 'link_state' => 'current' ),
	array( 'item_version_id' => '908', 'link_state' => 'held' ),
);
$queries_before            = count( $GLOBALS['wpdb']->queries );
$linked_context            = item_read_policy_with_edit_access( static fn() => $root_service->get_item_media_context_for_edit( 91 ) );
item_read_editable_canonical_media_assert(
	is_array( $linked_context )
		&& array( 907 => 'there', 908 => 'changed', 909 => 'gone' ) === array_column( $linked_context['versions'], 'file_state', 'id' )
		&& 1 === count( preg_grep( '/source_links/', array_slice( $GLOBALS['wpdb']->queries, $queries_before ) ) ),
	'editor context says of each linked version whether its file is there, with one query'
);
$GLOBALS['wpdb']->read_faults = array( 'source_links' => 'gone away' );
$unreadable_links            = item_read_policy_with_edit_access( static fn() => $root_service->get_item_media_context_for_edit( 91 ) );
item_read_editable_canonical_media_assert( is_wp_error( $unreadable_links ), 'links that cannot be read do not make every file look gone' );
$GLOBALS['wpdb']->read_faults = array();
$GLOBALS['wpdb']->last_error  = '';
$GLOBALS['wpdb']->versions   = $withdrawn_versions_before;

foreach ( array( 'missing', 'null', 'empty', 'normalized' ) as $role_case ) {
	$role_version = item_read_editable_canonical_media_version( 903, 91 );
	if ( 'missing' === $role_case ) {
		unset( $role_version['version_role'] );
	} else {
		$role_version['version_role'] = 'null' === $role_case ? null : ( 'empty' === $role_case ? '' : ' MAIN ' );
	}
	$role_preimage = $role_version;
	$role_response = item_read_policy_invoke(
		$root_service,
		'format_item_response',
		array( $root_item_with_aliases, array(), array( $role_version ), array(), array(), array(), null, 'private-image-token', '' )
	);
	item_read_editable_canonical_media_assert( ( 'empty' === $role_case ? array() : array( 903 ) ) === array_column( $role_response['versions'], 'id' ), 'Missing/null roles preserve their default while empty roles remain excluded.' );
	if ( 'empty' !== $role_case ) {
		item_read_editable_canonical_media_assert( 'main' === $role_response['versions'][0]['version_role'], 'Accepted role output uses its admitted canonical value.' );
	}
	item_read_editable_canonical_media_assert( $role_preimage === $role_version, 'Role projection never rewrites its input version row.' );
}
item_read_editable_canonical_media_assert(
	$root_item_preimage === (array) $root_item_with_aliases
		&& $root_edit_author_preimage === (array) $root_edit_author
		&& array() === array_filter(
			$GLOBALS['wpdb']->queries,
			static function ( $query ) {
				return 1 !== preg_match( '/^(SELECT|SHOW COLUMNS)\b/i', trim( (string) $query ) );
			}
		),
	'image response projection leaves stored rows unchanged and performs no database writes'
);

$root_blank_item               = clone $root_item_with_aliases;
$root_blank_item->date_display = '';
$root_blank_item->publisher    = '';
$GLOBALS['wpdb']->item         = $root_blank_item;
$root_blank_edit               = item_read_policy_read_for_edit( $root_service, 91 );
$root_blank_response           = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_blank_item, array(), array(), array(), array(), array(), null, '', '' )
);
item_read_editable_canonical_media_assert(
	'' === ( $root_blank_edit['date_display'] ?? null )
		&& '' === ( $root_blank_edit['publisher'] ?? null )
		&& '' === ( $root_blank_response['date_display'] ?? null )
		&& '' === ( $root_blank_response['publisher'] ?? null ),
	'blank root canonical values never revive conflicting legacy fields'
);

$root_missing_canonical_item = clone $root_item_with_aliases;
unset( $root_missing_canonical_item->date_display, $root_missing_canonical_item->publisher );
unset( $root_missing_canonical_item->language_code );
$GLOBALS['wpdb']->item           = $root_missing_canonical_item;
$root_missing_canonical_edit     = item_read_policy_read_for_edit( $root_service, 91 );
$root_missing_canonical_response = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_missing_canonical_item, array(), array(), array(), array(), array(), null, '', '' )
);
item_read_editable_canonical_media_assert(
	'' === ( $root_missing_canonical_edit['date_display'] ?? null )
		&& '' === ( $root_missing_canonical_edit['publisher'] ?? null )
		&& '' === ( $root_missing_canonical_response['date_display'] ?? null )
		&& '' === ( $root_missing_canonical_response['publisher'] ?? null )
		&& 'und' === ( $root_missing_canonical_edit['language_code'] ?? null )
		&& 'und' === ( $root_missing_canonical_response['language_code'] ?? null )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $root_missing_canonical_edit ) )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $root_missing_canonical_response ) ),
	'missing root canonical fields project empty metadata and und without using populated legacy language aliases'
);

foreach (
	array(
		'empty' => '',
		'null'  => null,
	) as $language_case => $canonical_language
) {
	$language_item = clone $root_item_with_aliases;

	$language_item->language_code = $canonical_language;

	$GLOBALS['wpdb']->item = $language_item;

	$language_edit = item_read_policy_read_for_edit( $root_service, 91 );

	$language_response = item_read_policy_invoke( $root_service, 'format_item_response', array( $language_item, array(), array(), array(), array(), array(), null, '', '' ) );
	item_read_editable_canonical_media_assert(
		'und' === ( $language_edit['language_code'] ?? null )
			&& 'und' === ( $language_response['language_code'] ?? null )
			&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $language_edit ) )
			&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $language_response ) ),
		'root edit and detail canonical ' . $language_case . ' language ignores the populated legacy aliases'
	);
}

$root_canonical_only_item = clone $root_item_with_aliases;
foreach ( array_merge( $retired_date_publisher_aliases, array( 'book_language', 'item_book_language' ) ) as $alias ) {
	unset( $root_canonical_only_item->{$alias} );
}
$GLOBALS['wpdb']->item        = $root_canonical_only_item;
$root_canonical_only_edit     = item_read_policy_read_for_edit( $root_service, 91 );
$root_canonical_only_response = item_read_policy_invoke(
	$root_service,
	'format_item_response',
	array( $root_canonical_only_item, array(), array(), array(), array(), array(), null, '', '' )
);
item_read_editable_canonical_media_assert(
	array( $root_edit_with_aliases['date_display'], $root_edit_with_aliases['publisher'] )
		=== array( $root_canonical_only_edit['date_display'], $root_canonical_only_edit['publisher'] )
		&& 'pl' === ( $root_canonical_only_edit['language_code'] ?? null )
		&& 'pl' === ( $root_canonical_only_response['language_code'] ?? null )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $root_canonical_only_edit ) )
		&& array() === array_intersect( array( 'book_language', 'item_book_language' ), array_keys( $root_canonical_only_response ) )
		&& '2027-02-03 16:45:12' === ( $root_canonical_only_edit['date_end'] ?? null )
		&& array( $root_response_with_aliases['date_display'], $root_response_with_aliases['publisher'] )
			=== array( $root_canonical_only_response['date_display'], $root_canonical_only_response['publisher'] ),
	'canonical root response is unchanged when retired date and publisher columns are absent'
);

$root_null_date_end_item           = clone $root_item_with_aliases;
$root_null_date_end_item->date_end = null;
$GLOBALS['wpdb']->item             = $root_null_date_end_item;
$root_null_date_end_edit           = item_read_policy_read_for_edit( $root_service, 91 );
item_read_editable_canonical_media_assert(
	array_key_exists( 'date_end', $root_null_date_end_edit ) && null === $root_null_date_end_edit['date_end'],
	'a NULL root course endpoint remains explicitly NULL in the edit projection'
);

// Edit reads must retain workflow state so a draft save cannot default to publication.
foreach ( array( 'draft', 'pending', 'publish' ) as $stored_status ) {
	$status_item           = clone $root_canonical_only_item;
	$status_item->status   = $stored_status;
	$GLOBALS['wpdb']->item = $status_item;
	$status_projection     = item_read_policy_read_for_edit( $root_service, 91 );
	item_read_editable_canonical_media_assert(
		( $status_projection['status'] ?? null ) === $stored_status,
		'edit projection preserves the exact stored workflow status: ' . $stored_status
	);
	item_read_editable_canonical_media_assert(
		$stored_status === $status_item->status,
		'workflow status projection does not mutate the stored row'
	);
}

echo "Editable canonical child media regression passed.\n";
