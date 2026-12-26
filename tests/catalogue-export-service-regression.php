<?php
/**
 * Prove the catalogue export service's bounded, read-only projection.
 *
 * The fake database port executes each prepared statement on an in-memory
 * SQLite database seeded with catalogue fixtures, so keyset paging, joins,
 * aggregates and the public predicates are exercised as SQL rather than
 * pattern-matched. Every never-exported fixture value is a marker that must
 * not appear anywhere in the output.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Test-only WordPress error stand-in. */
final class WP_Error {
	/**
	 * Create one error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param array<string,mixed> $data Error data.
	 */
	public function __construct( public string $code, public string $message, public array $data = array() ) {}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the error data.
	 *
	 * @return array<string,mixed>
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Return the supplied translation unchanged.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ): string {
	unset( $domain );
	return (string) $text;
}

/**
 * Check the error stand-in.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Encode JSON with the WordPress signature.
 *
 * @param mixed $value Value.
 * @param int   $flags Flags.
 * @param int   $depth Depth.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}

/** The in-memory database port. */
$GLOBALS['wpdb'] = null;

/**
 * Read one option from the fixture store.
 *
 * @param string $name Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['catalogue_export_options'] ) ? $GLOBALS['catalogue_export_options'][ $name ] : $default;
}

/**
 * Convert one stored local datetime to GMT for the fixture.
 *
 * @param string $date Stored datetime.
 * @param string $format Output format.
 * @return string|false
 */
function get_gmt_from_date( $date, $format = 'Y-m-d H:i:s' ) {
	$timestamp = strtotime( (string) $date . ' UTC' );
	return false === $timestamp ? false : gmdate( $format, $timestamp );
}

/**
 * Return the fixture home URL.
 *
 * @param string $path Optional path.
 * @return string
 */
function home_url( $path = '' ): string {
	return 'https://library.example/' . ltrim( (string) $path, '/' );
}

/**
 * Return the fixture installation salt.
 *
 * @param string $scheme Salt scheme.
 * @return string
 */
function wp_salt( $scheme = 'auth' ): string {
	unset( $scheme );
	return 'catalogue-export-fixture-salt';
}

/**
 * Return the fixture uploads locations without creating anything.
 *
 * @param string|null $time Unused.
 * @param bool        $create_dir Must remain false.
 * @return array{basedir:string,baseurl:string}
 */
function wp_upload_dir( $time = null, $create_dir = true ): array {
	unset( $time );
	catalogue_export_assert( false === $create_dir, 'The export must never create an uploads directory.' );
	return array(
		'basedir' => '/srv/site/wp-content/uploads',
		'baseurl' => 'https://library.example/wp-content/uploads',
	);
}

/**
 * Record one assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure description.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function catalogue_export_assert( bool $condition, string $message ): void {
	++$GLOBALS['catalogue_export_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/**
 * Request-local anonymous index specification stand-in.
 *
 * Its sitemap query keeps the exact shape the service extracts: a fixed
 * WHERE predicate set on alias `i`, then ORDER BY and LIMIT/OFFSET.
 */
final class Catalogue_Export_Test_Index_Spec {
	/**
	 * Return a fixture sitemap query with policy-owned predicates.
	 *
	 * @param int $limit Unused.
	 * @param int $offset Unused.
	 * @return array{sql:string,params:array<int,int>}
	 */
	public function item_sitemap_query( $limit, $offset = 0 ): array {
		unset( $limit, $offset );
		return array(
			'sql'    => "SELECT i.id, i.slug FROM wp_free_library_items i WHERE i.status = 'publish' AND i.visibility = 'public' AND i.is_unlisted = 0 AND i.access_level IN ('public', 'public_view_private_access') ORDER BY i.date_created DESC, i.id DESC LIMIT %d OFFSET %d",
			'params' => array( 1, 0 ),
		);
	}

	/**
	 * Return the anonymous author-reachability predicate.
	 *
	 * @param string $alias Author table alias.
	 * @return string
	 */
	public function author_exists_predicate( $alias = 'a' ): string {
		$alias = (string) preg_replace( '/[^A-Za-z0-9_]/', '', (string) $alias );
		return "EXISTS (SELECT 1 FROM wp_free_library_item_author_relationships ar_public INNER JOIN wp_free_library_items i ON i.id = ar_public.item_id WHERE ar_public.author_id = {$alias}.id AND i.status = 'publish' AND i.visibility = 'public' AND i.is_unlisted = 0 AND i.access_level IN ('public', 'public_view_private_access'))";
	}
}

/** Policy service stand-in returning the fixture anonymous specification. */
final class Free_Library_Policy_Service {
	/**
	 * Begin one anonymous index query.
	 *
	 * @param array<string,mixed> $args Unused constraints.
	 * @return Catalogue_Export_Test_Index_Spec
	 */
	public static function begin_anonymous_index_query( array $args = array() ): Catalogue_Export_Test_Index_Spec {
		unset( $args );
		return new Catalogue_Export_Test_Index_Spec();
	}
}

/**
 * WordPress database port executing statements on in-memory SQLite.
 */
final class Catalogue_Export_WPDB {

	/** Table prefix. */
	public string $prefix = 'wp_';

	/** Last driver error, cleared by the three-state envelope before each call. */
	public string $last_error = '';

	/** Every executed statement, in order. */
	public array $queries = array();

	/** Native statement engine. */
	private PDO $pdo;

	/** Create the in-memory engine with the MySQL helpers the export uses. */
	public function __construct() {
		$this->pdo = class_exists( 'Pdo\Sqlite' ) ? Pdo\Sqlite::connect( 'sqlite::memory:' ) : new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$register = method_exists( $this->pdo, 'createFunction' )
			? static function ( object $pdo, string $name, callable $callback, int $arguments ): void {
				$pdo->createFunction( $name, $callback, $arguments );
			}
			: static function ( object $pdo, string $name, callable $callback, int $arguments ): void {
				$pdo->sqliteCreateFunction( $name, $callback, $arguments );
			};
		$register(
			$this->pdo,
			'concat',
			static function ( ...$parts ): string {
				$text = '';
				foreach ( $parts as $part ) {
					$text .= null === $part ? '' : (string) $part;
				}
				return $text;
			},
			-1
		);
		$register(
			$this->pdo,
			'lpad',
			static function ( $value, $length, $pad ): string {
				return str_pad( (string) $value, (int) $length, (string) $pad, STR_PAD_LEFT );
			},
			3
		);
	}

	/**
	 * Load one fixture table, inferring column affinity from the values.
	 *
	 * @param string $table Table name.
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return void
	 */
	public function load( string $table, array $rows ): void {
		if ( array() === $rows ) {
			return;
		}
		$columns = array();
		foreach ( $rows as $row ) {
			foreach ( $row as $column => $value ) {
				if ( ! array_key_exists( $column, $columns ) && null !== $value ) {
					$columns[ $column ] = is_int( $value ) ? 'INTEGER' : ( is_float( $value ) ? 'REAL' : 'TEXT' );
				}
			}
		}
		foreach ( $rows as $row ) {
			foreach ( $row as $column => $value ) {
				if ( ! array_key_exists( $column, $columns ) ) {
					$columns[ $column ] = 'TEXT';
				}
			}
		}
		$definitions = array();
		foreach ( $columns as $column => $type ) {
			$definitions[] = '"' . $column . '" ' . $type;
		}
		$this->pdo->exec( 'CREATE TABLE "' . $table . '" (' . implode( ', ', $definitions ) . ')' );
		foreach ( $rows as $row ) {
			$names = array();
			$bound = array();
			foreach ( $columns as $column => $type ) {
				$names[] = '"' . $column . '"';
				$bound[] = array_key_exists( $column, $row ) ? $row[ $column ] : null;
			}
			$statement = $this->pdo->prepare( 'INSERT INTO "' . $table . '" (' . implode( ', ', $names ) . ') VALUES (' . implode( ', ', array_fill( 0, count( $names ), '?' ) ) . ')' );
			$statement->execute( $bound );
		}
	}

	/**
	 * Count rows of one fixture table.
	 *
	 * @param string $table Table name.
	 * @return int
	 */
	public function count_rows( string $table ): int {
		$statement = $this->pdo->query( 'SELECT COUNT(*) FROM "' . $table . '"' );
		return (int) $statement->fetchColumn();
	}

	/**
	 * Insert one extra fixture row into an existing table.
	 *
	 * @param string $table Table name.
	 * @param array<string,mixed> $row Row.
	 * @return void
	 */
	public function insert( string $table, array $row ): void {
		$names = array();
		$bound = array();
		foreach ( $row as $column => $value ) {
			$names[] = '"' . $column . '"';
			$bound[] = $value;
		}
		$statement = $this->pdo->prepare( 'INSERT INTO "' . $table . '" (' . implode( ', ', $names ) . ') VALUES (' . implode( ', ', array_fill( 0, count( $names ), '?' ) ) . ')' );
		$statement->execute( $bound );
	}

	/**
	 * Remove one fixture row by identifier.
	 *
	 * @param string $table Table name.
	 * @param int    $id Identifier.
	 * @return void
	 */
	public function remove( string $table, int $id ): void {
		$statement = $this->pdo->prepare( 'DELETE FROM "' . $table . '" WHERE id = ?' );
		$statement->execute( array( $id ) );
	}

	/**
	 * Prepare one SQL template the way WordPress does for %i, %d and %s.
	 *
	 * @param string $query Template.
	 * @param mixed  ...$args Bound values, variadic or one array.
	 * @return string
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index  = 0;
		$output = '';
		$length = strlen( (string) $query );
		for ( $position = 0; $position < $length; $position++ ) {
			$character = (string) $query[ $position ];
			if ( '%' !== $character || $position + 1 >= $length ) {
				$output .= $character;
				continue;
			}
			$specifier = (string) $query[ $position + 1 ];
			if ( ! in_array( $specifier, array( 'i', 'd', 's' ), true ) ) {
				$output .= $character;
				continue;
			}
			if ( ! array_key_exists( $index, $args ) ) {
				throw new RuntimeException( 'The fixture query did not bind every placeholder.' );
			}
			$value = $args[ $index ];
			++$index;
			if ( 'i' === $specifier ) {
				$output .= '"' . str_replace( '"', '', (string) $value ) . '"';
			} elseif ( 'd' === $specifier ) {
				$output .= (string) (int) $value;
			} else {
				$output .= "'" . str_replace( "'", "''", (string) $value ) . "'";
			}
			++$position;
		}
		if ( $index !== count( $args ) ) {
			throw new RuntimeException( 'The fixture query bound more values than placeholders.' );
		}
		return $output;
	}

	/**
	 * Execute a statement and return every row.
	 *
	 * @param string $query Prepared statement.
	 * @param string $output Unused output mode.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_results( $query, $output = ARRAY_A ): array {
		unset( $output );
		$this->queries[] = (string) $query;
		try {
			$statement = $this->pdo->query( (string) $query );
		} catch ( Throwable $error ) {
			fwrite( STDERR, 'Fixture SQL error: ' . $error->getMessage() . "\nQuery: " . (string) $query . "\n" );
			throw $error;
		}
		return is_object( $statement ) ? $statement->fetchAll( PDO::FETCH_ASSOC ) : array();
	}

	/**
	 * Execute a statement and return its first row.
	 *
	 * @param string $query Prepared statement.
	 * @param string $output Unused output mode.
	 * @return array<string,mixed>|null
	 */
	public function get_row( $query, $output = ARRAY_A ): ?array {
		$rows = $this->get_results( $query, $output );
		return $rows[0] ?? null;
	}

	/**
	 * Execute a statement and return its first cell.
	 *
	 * @param string $query Prepared statement.
	 * @return mixed
	 */
	public function get_var( $query ) {
		$rows = $this->get_results( $query );
		if ( array() === $rows ) {
			return null;
		}
		$row = $rows[0];
		return reset( $row );
	}
}

$GLOBALS['catalogue_export_assertions'] = 0;
$GLOBALS['catalogue_export_options']    = array(
	'free_library_catalogue_visibility'       => 'public',
	'free_library_access_visibility'          => 'public',
	'free_library_localization_enabled'       => true,
	'free_library_variant_player_enabled'     => false,
	'free_library_public_presentation'        => array(
		'schema_version' => 1,
		'presentation'   => array(
			'catalogue_name'    => 'The Free Library',
			'catalogue_summary' => 'Shared books.',
		),
		'user_id'        => 900000016,
		'sorted_by'      => 900000019,
		'sharing_token'  => 'OPTION-SECRET-MARKER',
	),
	'free_library_quick_filters'              => array( 'type', 'language' ),
	'free_library_quick_filters_enabled'      => true,
	'free_library_recommendation_settings'    => array(
		'enabled'      => true,
		'label'        => 'Editorial selection',
		'curator_name' => 'The editors',
		'show_note'    => true,
	),
	'free_library_highlights'                => array(
		'enabled' => true,
		'mode'    => 'carousel',
		'limit'   => 8,
		'ids'     => array( 1, 2, 3, 424242 ),
	),
	'free_library_page_id'                   => 7,
	'free_library_google_api_key'            => 'CONFIGURATION-SECRET-API-KEY',
	'free_library_google_drive_folder_id'    => 'DRIVE-FOLDER-ID-MARKER',
	'free_library_encryption_key'            => 'CONFIGURATION-SECRET-ENCRYPTION-KEY',
);

$wpdb                                = new Catalogue_Export_WPDB();
$GLOBALS['wpdb']                     = $wpdb;

$wpdb->load(
	'wp_free_library_items',
	array(
		array(
			'id'                    => 1,
			'parent_id'             => 0,
			'translation_group_id'  => 'group-uuid-1',
			'language_code'         => 'en',
			'content_revision'      => 2,
			'title'                 => 'Example Book',
			'slug'                  => 'example-book',
			'description'           => 'A synthetic book.',
			'date_display'          => '2024',
			'date_start'            => '2024-01-01 00:00:00',
			'date_end'              => null,
			'youtube_privacy'       => 'unlisted',
			'author_id'             => 900000001,
			'status'                => 'publish',
			'date_created'          => '2026-01-02 03:04:05',
			'date_modified'         => '2026-02-03 04:05:06',
			'item_author'           => 'Legacy Author',
			'is_recommendation'     => 0,
			'is_unlisted'           => 0,
			'post_to_activity'      => 1,
			'tags'                  => 'poetry, essays',
			'thumbnail_path'        => 'free-library/covers/one.jpg',
			'og_image_path'         => '/srv/private/protected/og-one.jpg',
			'access_level'          => 'public',
			'submission_reason'     => null,
			'menu_order'            => 0,
			'publisher'             => 'Example Press',
			'container_title'       => null,
			'identifier_1'          => '978-0-00-000000-0',
			'identifier_2'          => null,
			'part_detail_1'         => null,
			'part_detail_2'         => null,
			'extent'                => '184 pages',
			'lms_mode'              => 0,
			'extra_data'            => '{"lms_course_id":77,"user_id":900000001,"visible_note":"keep","rights":{"basis":"permission","from":"Example Press","date":"","note":"","recorded":{"at":"2026-01-02T03:04:05Z","by":900000001,"through":"person"}}}',
			'visibility'            => 'public',
			'sharing_token'         => 'ITEM-SHARING-TOKEN-MARKER',
			'localization_source_hash' => 'source-hash-marker',
		),
		array(
			'id'                    => 2,
			'parent_id'             => 1,
			'translation_group_id'  => null,
			'language_code'         => 'pl',
			'content_revision'      => 1,
			'title'                 => 'Example Chapter',
			'slug'                  => 'example-chapter',
			'description'           => null,
			'date_display'          => null,
			'date_start'            => null,
			'date_end'              => null,
			'youtube_privacy'       => 'private',
			'author_id'             => 900000002,
			'status'                => 'draft',
			'date_created'          => '2026-01-05 00:00:00',
			'date_modified'         => '0000-00-00 00:00:00',
			'item_author'           => null,
			'is_recommendation'     => 1,
			'is_unlisted'           => 1,
			'post_to_activity'      => 0,
			'tags'                  => null,
			'thumbnail_path'        => '',
			'og_image_path'         => '',
			'access_level'          => 'members_only',
			'submission_reason'     => 'Submitted by a reader.',
			'menu_order'            => 4,
			'publisher'             => null,
			'container_title'       => 'Wiadomości',
			'identifier_1'          => null,
			'identifier_2'          => null,
			'part_detail_1'         => '1',
			'part_detail_2'         => '4',
			'extent'                => null,
			'lms_mode'              => 1,
			'extra_data'            => '{"lms_revision_id":5}',
			'visibility'            => 'private',
			'sharing_token'         => 'ITEM-SHARING-TOKEN-SECOND',
			'localization_source_hash' => null,
		),
		array(
			'id'                    => 3,
			'parent_id'             => 0,
			'translation_group_id'  => null,
			'language_code'         => 'en',
			'content_revision'      => 1,
			'title'                 => 'Public Only',
			'slug'                  => 'public-only',
			'description'           => null,
			'date_display'          => null,
			'date_start'            => null,
			'date_end'              => null,
			'youtube_privacy'       => 'unlisted',
			'author_id'             => 900000017,
			'status'                => 'publish',
			'date_created'          => '2026-01-06 00:00:00',
			'date_modified'         => '2026-01-06 00:00:00',
			'item_author'           => null,
			'is_recommendation'     => 0,
			'is_unlisted'           => 0,
			'post_to_activity'      => 0,
			'tags'                  => null,
			'thumbnail_path'        => '',
			'og_image_path'         => '',
			'access_level'          => 'public',
			'submission_reason'     => null,
			'menu_order'            => 0,
			'publisher'             => null,
			'container_title'       => null,
			'identifier_1'          => null,
			'identifier_2'          => null,
			'part_detail_1'         => null,
			'part_detail_2'         => null,
			'extent'                => null,
			'lms_mode'              => 0,
			'extra_data'            => null,
			'visibility'            => 'public',
			'sharing_token'         => null,
			'localization_source_hash' => null,
		),
	)
);

$wpdb->load(
	'wp_free_library_terms',
	array(
		array(
			'term_id'            => 1,
			'taxonomy'           => 'type',
			'name'               => 'Book',
			'slug'               => 'book',
			'logical_archetype'  => 'singular',
			'type_config'        => '{"fields":[]}',
			'description'        => 'Books and pamphlets.',
			'parent'             => 0,
			'media_type'         => 'document',
			'allowed_formats'    => '["application/pdf","application/epub+zip"]',
			'allowed_roles'      => '["main","supplement"]',
			'is_subsidiary'      => 0,
			'show_in_catalogue'  => 1,
		),
		array(
			'term_id'            => 2,
			'taxonomy'           => 'content_category',
			'name'               => 'Poetry',
			'slug'               => 'poetry',
			'logical_archetype'  => 'singular',
			'type_config'        => null,
			'description'        => null,
			'parent'             => 1,
			'media_type'         => 'document',
			'allowed_formats'    => null,
			'allowed_roles'      => null,
			'is_subsidiary'      => 0,
			'show_in_catalogue'  => 1,
		),
		array(
			'term_id'            => 3,
			'taxonomy'           => 'collection_type',
			'name'               => 'Series',
			'slug'               => 'series',
			'logical_archetype'  => 'container',
			'type_config'        => null,
			'description'        => null,
			'parent'             => 0,
			'media_type'         => 'document',
			'allowed_formats'    => null,
			'allowed_roles'      => null,
			'is_subsidiary'      => 0,
			'show_in_catalogue'  => 1,
		),
	)
);

$wpdb->load(
	'wp_free_library_term_relationships',
	array(
		array( 'item_id' => 1, 'term_id' => 1 ),
		array( 'item_id' => 1, 'term_id' => 2 ),
		array( 'item_id' => 2, 'term_id' => 1 ),
		array( 'item_id' => 3, 'term_id' => 1 ),
	)
);

$wpdb->load(
	'wp_free_library_authors',
	array(
		array(
			'id'               => 1,
			'name'             => 'Jane Doe',
			'slug'             => 'jane-doe',
			'author_type'      => 'network',
			'entity_type'      => 'person',
			'is_structured'    => 0,
			'honorific_prefix' => null,
			'first_name'       => null,
			'middle_name'      => null,
			'last_name_prefix' => null,
			'last_name'        => null,
			'honorific_suffix' => null,
			'date_of_birth'    => null,
			'date_of_death'    => null,
			'network_user_id'  => 900000003,
			'bio'              => 'Writes essays.',
			'certainty'        => 'probable',
			'certainty_note'   => 'Two of this name.',
			'override_bio'     => 0,
			'photo_path'       => 'free-library/authors/jane.jpg',
			'og_photo_path'    => '',
			'override_photo'   => 0,
			'date_created'     => '2025-01-01 00:00:00',
			'date_modified'    => '2025-06-01 00:00:00',
		),
		array(
			'id'               => 3,
			'name'             => 'Private Only',
			'slug'             => 'private-only-author',
			'author_type'      => 'local',
			'entity_type'      => 'person',
			'is_structured'    => 0,
			'honorific_prefix' => null,
			'first_name'       => null,
			'middle_name'      => null,
			'last_name_prefix' => null,
			'last_name'        => null,
			'honorific_suffix' => null,
			'date_of_birth'    => null,
			'date_of_death'    => null,
			'network_user_id'  => 900000018,
			'bio'              => null,
			'certainty'        => 'printed',
			'certainty_note'   => null,
			'override_bio'     => 0,
			'photo_path'       => 'free-library/authors/private-author.jpg',
			'og_photo_path'    => null,
			'override_photo'   => 0,
			'date_created'     => '2025-03-01 00:00:00',
			'date_modified'    => '2025-03-01 00:00:00',
		),
		array(
			'id'               => 2,
			'name'             => 'John Roe',
			'slug'             => 'john-roe',
			'author_type'      => 'local',
			'entity_type'      => 'person',
			'is_structured'    => 1,
			'honorific_prefix' => 'Dr',
			'first_name'       => 'John',
			'middle_name'      => null,
			'last_name_prefix' => null,
			'last_name'        => 'Roe',
			'honorific_suffix' => null,
			'date_of_birth'    => '1900',
			'date_of_death'    => null,
			'network_user_id'  => 900000004,
			'bio'              => null,
			'certainty'        => 'confirmed',
			'certainty_note'   => null,
			'override_bio'     => 1,
			'photo_path'       => null,
			'og_photo_path'    => null,
			'override_photo'   => 0,
			'date_created'     => '2025-02-01 00:00:00',
			'date_modified'    => '2025-02-02 00:00:00',
		),
	)
);

$wpdb->load(
	'wp_free_library_author_identifiers',
	array(
		array(
			'author_id' => 1,
			'scheme'    => 'viaf',
			'value'     => '123456789',
		),
		array(
			'author_id' => 2,
			'scheme'    => 'wikidata',
			'value'     => 'Q1234567',
		),
	)
);

$wpdb->load(
	'wp_free_library_author_addresses',
	array(
		array(
			'author_id' => 1,
			'slug'      => 'j-doe',
		),
	)
);

$wpdb->load(
	'wp_free_library_author_aliases',
	array(
		array(
			'id'         => 1,
			'author_id'  => 1,
			'alias_name' => 'J. Doe',
			'type'       => 'pseudonym',
		),
	)
);

$wpdb->load(
	'wp_free_library_item_author_relationships',
	array(
		array(
			'id'           => 1,
			'item_id'      => 1,
			'author_id'    => 1,
			'author_role'  => 'author',
			'display_name' => null,
			'sort_order'   => 0,
		),
		array(
			'id'           => 2,
			'item_id'      => 1,
			'author_id'    => 2,
			'author_role'  => 'editor',
			'display_name' => 'Display Editor',
			'sort_order'   => 1,
		),
		array(
			'id'           => 4,
			'item_id'      => 2,
			'author_id'    => 3,
			'author_role'  => 'author',
			'display_name' => null,
			'sort_order'   => 0,
		),
		array(
			'id'           => 3,
			'item_id'      => 3,
			'author_id'    => 99,
			'author_role'  => 'translator',
			'display_name' => null,
			'sort_order'   => 0,
		),
	)
);

$wpdb->load(
	'wp_free_library_collections',
	array(
		array(
			'id'             => 1,
			'bp_group_id'    => 12,
			'parent_id'      => 0,
			'term_id'        => 3,
			'title'          => 'Series One',
			'slug'           => 'series-one',
			'description'    => 'The first series.',
			'display_mode'   => 'items',
			'author_id'      => 900000005,
			'visibility'     => 'public',
			'sharing_token'  => 'COLLECTION-SHARING-TOKEN-MARKER',
			'date_created'   => '2025-03-01 00:00:00',
			'date_modified'  => '2025-03-02 00:00:00',
		),
		array(
			'id'             => 2,
			'bp_group_id'    => 0,
			'parent_id'      => 1,
			'term_id'        => 0,
			'title'          => 'Private Shelf',
			'slug'           => 'private-shelf',
			'description'    => null,
			'display_mode'   => 'items',
			'author_id'      => 900000006,
			'visibility'     => 'private',
			'sharing_token'  => null,
			'date_created'   => '2025-04-01 00:00:00',
			'date_modified'  => '2025-04-02 00:00:00',
		),
	)
);

$wpdb->load(
	'wp_free_library_collection_relationships',
	array(
		array(
			'collection_id' => 1,
			'item_id'       => 1,
		),
		array(
			'collection_id' => 1,
			'item_id'       => 2,
		),
		array(
			'collection_id' => 2,
			'item_id'       => 3,
		),
	)
);

$wpdb->load(
	'wp_free_library_derived_editions',
	array(
		array(
			'id'                => 1,
			'item_id'           => 1,
			'version_id'        => 15,
			'request_hash'      => 'request-hash-marker',
			'content_hash'      => str_repeat( 'b', 64 ),
			'size_bytes'        => 2048,
			'kind'              => 'text',
			'source_version_id' => 10,
			'source_format'     => 'pdf',
			'source_hash'       => str_repeat( 'a', 64 ),
			'tool'              => 'example-tool',
			'tool_version'      => '1.0',
			'model'             => 'example-model',
			'voice'             => '',
			'settings'          => '{"pages":"all","api_key":"SECRET-MARKER","input":"/srv/SECRET-MARKER/scan.pdf","from":"https://SECRET-MARKER.example/a","windows":"C:\\\\SECRET-MARKER","near":"../SECRET-MARKER","engine":"a/b","dpi":300}',
			'made_at'           => '2026-01-07 10:00:00',
			'brought_at'        => '2026-01-07 11:00:00',
			'brought_by'        => 900000007,
			'brought_through'   => 'upload',
			'published_at'      => null,
			'published_by'      => null,
			'published_through' => '',
		),
	)
);

$wpdb->load(
	'wp_free_library_item_versions',
	array(
		array(
			'id'                 => 10,
			'item_id'            => 1,
			'author_id'          => 900000007,
			'file_type'          => 'pdf',
			'source_type'        => 'google_drive',
			'source_value'       => 'DRIVE-FILE-ID-MARKER',
			'is_encrypted'       => 0,
			'original_filename'  => 'book.pdf',
			'language_code'      => 'en',
			'variant_label'      => null,
			'version_role'       => 'main',
			'is_primary'         => 1,
			'timeline_group'     => 'original',
			'source_version_id'  => null,
			'source_metadata'    => '{"drive_file_id":"DRIVE-FILE-ID-MARKER"}',
			'readiness_status'   => 'ready',
			'playback_compatible' => 0,
			'provider_managed'   => 0,
			'source_hash'        => 'version-source-hash',
			'date_created'       => '2026-01-03 00:00:00',
		),
		array(
			'id'                 => 11,
			'item_id'            => 1,
			'author_id'          => 900000008,
			'file_type'          => 'pdf',
			'source_type'        => 'local_file',
			'source_value'       => 'free-library/books/second.pdf',
			'is_encrypted'       => 0,
			'original_filename'  => 'second.pdf',
			'language_code'      => 'pl',
			'variant_label'      => 'Reader copy',
			'version_role'       => 'supplement',
			'is_primary'         => 0,
			'timeline_group'     => 'original',
			'source_version_id'  => 10,
			'source_metadata'    => null,
			'readiness_status'   => 'ready',
			'playback_compatible' => 1,
			'provider_managed'   => 0,
			'source_hash'        => null,
			'date_created'       => '2026-01-04 00:00:00',
		),
		array(
			'id'                 => 14,
			'item_id'            => 1,
			'author_id'          => 900000007,
			'file_type'          => 'pdf',
			'source_type'        => null,
			'source_value'       => 'old-file.pdf',
			'is_encrypted'       => 0,
			'original_filename'  => 'old-file.pdf',
			'language_code'      => 'en',
			'variant_label'      => null,
			'version_role'       => 'supplement',
			'is_primary'         => 0,
			'timeline_group'     => 'original',
			'source_version_id'  => null,
			'source_metadata'    => null,
			'readiness_status'   => 'ready',
			'playback_compatible' => 0,
			'provider_managed'   => 0,
			'source_hash'        => null,
			'date_created'       => '2026-01-06 00:00:00',
		),
		array(
			'id'                 => 13,
			'item_id'            => 1,
			'author_id'          => 900000007,
			'file_type'          => 'pdf',
			'source_type'        => 'source_object',
			'source_value'       => 'LINK-UUID-MARKER',
			'is_encrypted'       => 0,
			'original_filename'  => 'linked.pdf',
			'language_code'      => 'en',
			'variant_label'      => null,
			'version_role'       => 'dub',
			'is_primary'         => 0,
			'timeline_group'     => 'original',
			'source_version_id'  => null,
			'source_metadata'    => null,
			'readiness_status'   => 'ready',
			'playback_compatible' => 0,
			'provider_managed'   => 0,
			'source_hash'        => null,
			'date_created'       => '2026-01-05 00:00:00',
		),
		array(
			'id'                 => 15,
			'item_id'            => 1,
			'author_id'          => 900000007,
			'file_type'          => 'epub',
			'source_type'        => 'local_file',
			'source_value'       => 'free-library/books/waiting.epub',
			'is_encrypted'       => 0,
			'original_filename'  => 'waiting.epub',
			'language_code'      => 'en',
			'variant_label'      => null,
			'version_role'       => 'main',
			'is_primary'         => 0,
			'timeline_group'     => 'original',
			'source_version_id'  => null,
			'source_metadata'    => null,
			'readiness_status'   => 'waiting',
			'playback_compatible' => 0,
			'provider_managed'   => 0,
			'source_hash'        => null,
			'date_created'       => '2026-01-07 00:00:00',
		),
		array(
			'id'                 => 12,
			'item_id'            => 0,
			'author_id'          => 900000009,
			'file_type'          => 'pdf',
			'source_type'        => 'local_file',
			'source_value'       => 'staging-only.pdf',
			'is_encrypted'       => 0,
			'original_filename'  => 'staging.pdf',
			'language_code'      => null,
			'variant_label'      => null,
			'version_role'       => 'main',
			'is_primary'         => 0,
			'timeline_group'     => 'original',
			'source_version_id'  => null,
			'source_metadata'    => null,
			'readiness_status'   => 'pending',
			'playback_compatible' => 0,
			'provider_managed'   => 0,
			'source_hash'        => null,
			'date_created'       => '2026-01-05 00:00:00',
		),
	)
);

$wpdb->load(
	'wp_free_library_item_relations',
	array(
		array(
			'id'                => 1,
			'parent_item_id'    => 1,
			'child_item_id'     => 2,
			'relation_type'     => 'reference',
			'relation_metadata' => '{"user_id":900000013}',
			'menu_order'        => 0,
		),
		array(
			'id'                => 2,
			'parent_item_id'    => 1,
			'child_item_id'     => 3,
			'relation_type'     => 'translation',
			'relation_metadata' => null,
			'menu_order'        => 2,
		),
	)
);

$wpdb->load(
	'wp_free_library_version_tocs',
	array(
		array(
			'version_id'               => 10,
			'content_revision'          => 2,
			'draft_json'                => '[{"id":"c1","label":"Chapter","contributors":[{"name":"Jane","role":"author","author_id":1}],"target":{"type":"pdf","page":3},"children":[]}]',
			'draft_source_kind'         => 'manual',
			'draft_source_fingerprint'  => 'draft-fingerprint',
			'draft_content_hash'        => 'draft-hash',
			'draft_warnings_json'       => null,
			'draft_updated_by'          => 900000009,
			'draft_updated_at'          => '2026-01-04 00:00:00',
			'published_json'            => '[{"id":"p1","label":"Published","contributors":[],"target":null,"children":[]}]',
			'published_source_kind'     => 'pdf_agent',
			'published_source_fingerprint' => 'published-fingerprint',
			'published_content_hash'    => 'published-hash',
			'published_by'              => 900000011,
			'published_at'              => '2026-01-05 00:00:00',
			'date_created'              => '2026-01-02 00:00:00',
			'date_modified'             => '2026-01-05 00:00:00',
		),
	)
);

// p1 and c1 are printings of one work; "gone" is in no list and is not exported.
$wpdb->load(
	'wp_free_library_version_toc_contributions',
	array(
		array(
			'id'           => 1,
			'version_id'   => 10,
			'toc_entry_id' => 'p1',
			'genre'        => 'address',
			'work_id'      => 1,
		),
		array(
			'id'           => 2,
			'version_id'   => 10,
			'toc_entry_id' => 'c1',
			'genre'        => '',
			'work_id'      => 1,
		),
		array(
			'id'           => 3,
			'version_id'   => 10,
			'toc_entry_id' => 'gone',
			'genre'        => 'paper',
			'work_id'      => null,
		),
	)
);

$wpdb->load(
	'wp_free_library_item_localizations',
	array(
		array(
			'id'                      => 20,
			'item_id'                 => 1,
			'language_code'           => 'pl',
			'title'                   => 'Przykład',
			'description'             => null,
			'workflow_status'         => 'published',
			'source_hash'             => 'localization-source-hash',
			'is_stale'                => 0,
			'provenance'              => 'manual',
			'managed_by'              => 'library',
			'external_source_id'      => 'DRIVE-EXTERNAL-SOURCE-MARKER',
			'content_revision'        => 3,
			'translator_id'           => 900000010,
			'reviewer_id'             => 900000014,
			'published_title'         => 'Przykład',
			'published_description'   => null,
			'published_source_hash'   => 'published-localization-hash',
			'published_revision'      => 3,
			'published_at'            => '2026-02-02 00:00:00',
			'working_written_as'      => 'ltr',
			'working_unit_hashes'     => '{"unit-1":"hash-one"}',
			'published_mode'          => 'ltr',
			'published_unit_hashes'   => '["hash-one"]',
			'published_version_id'    => 44,
			'handed_in'               => '{"user_id":900000010}',
			'returned'                => '{"user_id":900000014}',
			'date_created'            => '2026-01-10 00:00:00',
			'date_modified'           => '2026-02-02 00:00:00',
		),
		array(
			'id'                      => 21,
			'item_id'                 => 1,
			'language_code'           => 'de',
			'title'                   => 'Arbeitsstand',
			'description'             => 'Working only.',
			'workflow_status'         => 'draft',
			'source_hash'             => 'working-only-source-hash',
			'is_stale'                => 1,
			'provenance'              => 'machine',
			'managed_by'              => 'library',
			'external_source_id'      => null,
			'content_revision'        => 1,
			'translator_id'           => 900000020,
			'reviewer_id'             => 0,
			'published_title'         => null,
			'published_description'   => null,
			'published_source_hash'   => null,
			'published_revision'      => 0,
			'published_at'            => null,
			'working_written_as'      => 'ltr',
			'working_unit_hashes'     => '{"unit-2":"hash-two"}',
			'published_mode'          => null,
			'published_unit_hashes'   => null,
			'published_version_id'    => null,
			'handed_in'               => null,
			'returned'                => null,
			'date_created'            => '2026-01-11 00:00:00',
			'date_modified'           => '2026-01-12 00:00:00',
		),
		array(
			'id'                      => 22,
			'item_id'                 => 1,
			'language_code'           => 'fr',
			'title'                   => 'Brouillon',
			'description'             => null,
			'workflow_status'         => 'draft',
			'source_hash'             => 'unpublished-source-hash',
			'is_stale'                => 0,
			'provenance'              => 'manual',
			'managed_by'              => 'library',
			'external_source_id'      => null,
			'content_revision'        => 2,
			'translator_id'           => 900000021,
			'reviewer_id'             => 0,
			'published_title'         => null,
			'published_description'   => null,
			'published_source_hash'   => null,
			'published_revision'      => 0,
			'published_at'            => null,
			'working_written_as'      => null,
			'working_unit_hashes'     => null,
			'published_mode'          => null,
			'published_unit_hashes'   => null,
			'published_version_id'    => null,
			'handed_in'               => null,
			'returned'                => null,
			'date_created'            => '2026-01-13 00:00:00',
			'date_modified'           => '2026-01-14 00:00:00',
		),
	)
);

$wpdb->load(
	'wp_free_library_shared_access',
	array(
		array(
			'id'          => 1,
			'entity_type' => 'item',
			'entity_id'   => 1,
			'user_id'     => 900000012,
			'date_shared' => '2026-01-01 00:00:00',
		),
		array(
			'id'          => 2,
			'entity_type' => 'item',
			'entity_id'   => 1,
			'user_id'     => 900000013,
			'date_shared' => '2026-01-02 00:00:00',
		),
		array(
			'id'          => 3,
			'entity_type' => 'collection',
			'entity_id'   => 1,
			'user_id'     => 900000015,
			'date_shared' => '2026-01-03 00:00:00',
		),
	)
);

$wpdb->load(
	'wp_iarf_content_languages',
	array(
		array(
			'id'            => 1,
			'language_code' => 'en',
			'english_name'  => 'English',
			'native_name'   => 'English',
			'text_direction' => 'ltr',
			'enabled'       => 1,
			'sort_order'    => 0,
			'is_default'    => 1,
			'youtube_code'  => 'en',
			'date_created'  => '2025-01-01 00:00:00',
			'date_modified' => '2025-01-01 00:00:00',
		),
		array(
			'id'            => 2,
			'language_code' => 'pl',
			'english_name'  => 'Polish',
			'native_name'   => 'Polski',
			'text_direction' => 'ltr',
			'enabled'       => 1,
			'sort_order'    => 1,
			'is_default'    => 0,
			'youtube_code'  => 'pl',
			'date_created'  => '2025-01-02 00:00:00',
			'date_modified' => '2025-01-02 00:00:00',
		),
		array(
			'id'            => 3,
			'language_code' => 'xx',
			'english_name'  => 'Hidden',
			'native_name'   => 'Hidden',
			'text_direction' => 'ltr',
			'enabled'       => 0,
			'sort_order'    => 2,
			'is_default'    => 0,
			'youtube_code'  => '',
			'date_created'  => '2025-01-03 00:00:00',
			'date_modified' => '2025-01-03 00:00:00',
		),
	)
);

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-catalogue-export-service.php';

/**
 * Collect every object key of a decoded value.
 *
 * @param mixed $value Decoded value.
 * @param array<string,bool> $keys Collected keys by reference.
 * @return void
 */
function catalogue_export_collect_keys( $value, array &$keys ): void {
	if ( ! is_array( $value ) ) {
		return;
	}
	foreach ( $value as $key => $child ) {
		if ( is_string( $key ) ) {
			$keys[ $key ] = true;
		}
		catalogue_export_collect_keys( $child, $keys );
	}
}

/**
 * Canonically encode a decoded value for digest comparisons.
 *
 * @param mixed $value Decoded value.
 * @return string
 */
function catalogue_export_canonical( $value ): string {
	return (string) json_encode( catalogue_export_sorted( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * Recursively sort associative keys while preserving list order.
 *
 * @param mixed $value Decoded value.
 * @return mixed
 */
function catalogue_export_sorted( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	if ( array_is_list( $value ) ) {
		return array_map( 'catalogue_export_sorted', $value );
	}
	$keys = array_keys( $value );
	sort( $keys, SORT_STRING );
	$sorted = array();
	foreach ( $keys as $key ) {
		$sorted[ $key ] = catalogue_export_sorted( $value[ $key ] );
	}
	return $sorted;
}

/**
 * Run one stream into a line list.
 *
 * @param Free_Library_Catalogue_Export_Service $service Service.
 * @param string|null                           $section Optional section.
 * @param callable|null                         $on_line Optional line hook.
 * @return array{result:mixed,lines:array<int,string>}
 */
function catalogue_export_run_stream( Free_Library_Catalogue_Export_Service $service, ?string $section, ?callable $on_line = null ): array {
	$lines  = array();
	$result = $service->stream(
		static function ( string $line ) use ( &$lines, $on_line ): bool {
			$lines[] = $line;
			return null === $on_line ? true : (bool) $on_line( $line );
		},
		$section
	);
	return array(
		'result' => $result,
		'lines'  => $lines,
	);
}

$failed = false;

try {
	catalogue_export_assert(
		array( 'languages', 'terms', 'authors', 'collections', 'collection_items', 'items', 'item_versions', 'item_relations', 'tocs', 'localizations', 'media' ) === Free_Library_Catalogue_Export_Service::sections(),
		'The section order must match the contract.'
	);

	$all = new Free_Library_Catalogue_Export_Service( 'all' );
	$manifest = $all->manifest();
	catalogue_export_assert( ! is_wp_error( $manifest ), 'The all-scope manifest must be produced: ' . ( is_wp_error( $manifest ) ? $manifest->get_error_code() : '' ) );
	catalogue_export_assert( 'carlina-library-catalogue' === $manifest['format'] && 1 === $manifest['schema_version'] && 'all' === $manifest['scope'], 'The manifest must declare the contracted identity and scope.' );
	catalogue_export_assert( 11 === count( $manifest['sections'] ), 'The manifest must list all eleven sections.' );
	$counts = array_column( $manifest['sections'], 'record_count', 'name' );
	catalogue_export_assert(
		array(
			'languages'        => 3,
			'terms'            => 3,
			'authors'          => 3,
			'collections'      => 2,
			'collection_items' => 3,
			'items'            => 3,
			'item_versions'    => 5,
			'item_relations'   => 2,
			'tocs'             => 1,
			'localizations'    => 3,
			'media'            => 8,
		) === $counts,
		'Exact all-scope section counts must exclude staging rows: ' . json_encode( $counts )
	);
	foreach ( $manifest['sections'] as $entry ) {
		catalogue_export_assert( 1 === preg_match( '/\A[0-9a-f]{64}\z/', $entry['watermark'] ), 'Every section watermark must be a lowercase SHA-256.' );
	}
	catalogue_export_assert( 'public' === $manifest['settings']['catalogue_visibility'] && true === $manifest['settings']['localization_enabled'], 'Settings must carry the public presentation flags.' );
	catalogue_export_assert( array( 'en', 'pl' ) === $manifest['settings']['public_languages'], 'Settings must list only enabled content languages.' );
	catalogue_export_assert( array( 'item:example-book', 'item:example-chapter', 'item:public-only' ) === $manifest['settings']['highlights']['items'] && 1 === $manifest['settings']['highlights']['unresolved_count'], 'Highlights must resolve registry items and count the unresolvable selection.' );
	catalogue_export_assert( ! array_key_exists( 'user_id', $manifest['settings']['public_presentation'] ) && ! array_key_exists( 'sharing_token', $manifest['settings']['public_presentation'] ) && ! array_key_exists( 'sorted_by', $manifest['settings']['public_presentation'] ), 'Settings JSON must drop forbidden keys, including _by suffixes.' );

	// Keyset paging returns every record exactly once across short pages.
	$seen     = array();
	$cursor   = null;
	$pages    = 0;
	$item_ids = array();
	do {
		$page = $all->read_page( 'items', $cursor, 2 );
		catalogue_export_assert( ! is_wp_error( $page ), 'An items page must be readable.' );
		++$pages;
		catalogue_export_assert( $pages <= 5, 'Paging must terminate.' );
		catalogue_export_assert( false === strpos( (string) json_encode( $page ), 'details_origin' ), 'The export does not say where the details of an item came from.' );
		foreach ( $page['records'] as $record ) {
			$item_ids[] = $record['id'];
		}
		$cursor = $page['next_cursor'];
	} while ( null !== $cursor );
	catalogue_export_assert( array( 'item:example-book', 'item:example-chapter', 'item:public-only' ) === $item_ids, 'Keyset pages must deliver every item once in native order: ' . json_encode( $item_ids ) );
	catalogue_export_assert( 2 === $pages, 'Three records in pages of two must take two pages.' );

	// A page cursor is bound to the watermark of the catalogue state it began in.
	$first_page = $all->read_page( 'items', null, 1 );
	catalogue_export_assert( ! is_wp_error( $first_page ) && null !== $first_page['next_cursor'], 'A one-record page must offer a cursor.' );
	$wpdb->insert(
		'wp_free_library_items',
		array(
			'id'        => 50,
			'title'     => 'Late Arrival',
			'slug'      => 'late-arrival',
			'status'    => 'publish',
			'visibility' => 'public',
			'parent_id' => 0,
		)
	);
	$stale = $all->read_page( 'items', $first_page['next_cursor'], 1 );
	catalogue_export_assert( is_wp_error( $stale ) && 'catalogue_export_changed' === $stale->get_error_code(), 'A cursor from an older catalogue state must be refused.' );

	// Bounds and finite refusals.
	catalogue_export_assert( 'catalogue_export_invalid_section' === $all->read_page( 'secrets', null, 10 )->get_error_code(), 'An unknown section must be refused.' );
	catalogue_export_assert( 'catalogue_export_invalid_per_page' === $all->read_page( 'items', null, 0 )->get_error_code() && 'catalogue_export_invalid_per_page' === $all->read_page( 'items', null, 501 )->get_error_code(), 'Out-of-range page sizes must be refused.' );
	catalogue_export_assert( 'catalogue_export_invalid_cursor' === $all->read_page( 'items', 'not-a-cursor', 10 )->get_error_code(), 'A malformed cursor must be refused.' );
	$other_section_cursor = $all->read_page( 'authors', null, 1 );
	catalogue_export_assert( ! is_wp_error( $other_section_cursor ) && null !== $other_section_cursor['next_cursor'], 'An authors cursor must exist.' );
	catalogue_export_assert( 'catalogue_export_invalid_cursor' === $all->read_page( 'items', $other_section_cursor['next_cursor'], 10 )->get_error_code(), 'A cursor must not cross sections.' );
	$oversized_cursor = str_repeat( 'A', Free_Library_Catalogue_Export_Service::MAX_CURSOR_BYTES + 1 );
	catalogue_export_assert( 'catalogue_export_invalid_cursor' === $all->read_page( 'items', $oversized_cursor, 10 )->get_error_code(), 'An oversized cursor must be refused.' );
	try {
		new Free_Library_Catalogue_Export_Service( 'private' );
		catalogue_export_assert( false, 'An unknown scope must be refused.' );
	} catch ( InvalidArgumentException $expected ) {
		catalogue_export_assert( true, 'An unknown scope must be refused.' );
	}

	// The whole document is streamed, then its privacy and integrity are checked.
	$stream = catalogue_export_run_stream( $all, null );
	catalogue_export_assert( true === $stream['result'], 'The all-scope stream must complete: ' . ( is_wp_error( $stream['result'] ) ? $stream['result']->get_error_code() : '' ) );
	$decoded_lines = array();
	foreach ( $stream['lines'] as $index => $line ) {
		catalogue_export_assert( "\n" === substr( $line, -1 ), 'Every stream line must be newline terminated.' );
		$decoded = json_decode( $line, true );
		catalogue_export_assert( is_array( $decoded ) && isset( $decoded['type'] ), 'Every stream line must be a typed JSON object at line ' . $index . '.' );
		$decoded_lines[] = $decoded;
	}
	catalogue_export_assert( 'manifest' === $decoded_lines[0]['type'], 'The stream must open with the manifest.' );
	$last_line = $decoded_lines[ count( $decoded_lines ) - 1 ];
	catalogue_export_assert( 'end' === $last_line['type'], 'The stream must close with the end line.' );

	$record_digests_by_section = array();
	$record_count_by_section   = array_fill_keys( Free_Library_Catalogue_Export_Service::sections(), 0 );
	$all_records               = array();
	foreach ( $decoded_lines as $line ) {
		if ( 'record' !== $line['type'] ) {
			continue;
		}
		$record_digests_by_section[ $line['section'] ][] = $line['record_sha256'];
		++$record_count_by_section[ $line['section'] ];
		$all_records[] = $line['record'];
	}
	foreach ( array( 'languages', 'terms', 'authors', 'collections', 'collection_items', 'items', 'item_versions', 'item_relations', 'tocs', 'localizations', 'media' ) as $section ) {
		$digests = $record_digests_by_section[ $section ] ?? array();
		$expected = hash( 'sha256', implode( '', array_map( static function ( string $digest ): string { return $digest . "\n"; }, $digests ) ) );
		$section_end = null;
		foreach ( $decoded_lines as $line ) {
			if ( 'section_end' === $line['type'] && $section === $line['section'] ) {
				$section_end = $line;
			}
		}
		catalogue_export_assert( is_array( $section_end ) && $expected === $section_end['section_sha256'], 'The section digest must be reproducible from its record digests for ' . $section . '.' );
		catalogue_export_assert( ( $record_count_by_section[ $section ] ?? 0 ) === $section_end['record_count'], 'The section end count must match its records for ' . $section . '.' );
	}
	$document_expected = '';
	foreach ( $decoded_lines as $line ) {
		if ( 'section_end' === $line['type'] ) {
			$document_expected .= $line['section'] . ':' . $line['section_sha256'] . "\n";
		}
	}
	catalogue_export_assert( hash( 'sha256', $document_expected ) === $last_line['document_sha256'], 'The document digest must be reproducible from the section digests.' );

	// The page form carries the same record digests as the streamed form.
	$pages_digests = array();
	$cursor        = null;
	do {
		$page = $all->read_page( 'languages', $cursor, 1 );
		catalogue_export_assert( ! is_wp_error( $page ), 'A languages page must be readable.' );
		foreach ( $page['records'] as $record ) {
			$pages_digests[] = hash( 'sha256', catalogue_export_canonical( $record ) );
		}
		$cursor = $page['next_cursor'];
	} while ( null !== $cursor );
	catalogue_export_assert( $record_digests_by_section['languages'] === $pages_digests, 'REST pages and the stream must hash identical records for the same section.' );

	// Every record exposes exactly the contracted fields of its kind.
	$contracted_keys = array(
		'language:'        => array( 'id', 'code', 'english_name', 'native_name', 'text_direction', 'enabled', 'is_default', 'sort_order', 'youtube_code', 'origin' ),
		'term:'            => array( 'id', 'taxonomy', 'name', 'slug', 'description', 'parent', 'media_type', 'allowed_formats', 'allowed_roles', 'is_subsidiary', 'show_in_catalogue', 'logical_archetype', 'origin' ),
		'author:'          => array( 'id', 'name', 'slug', 'author_type', 'entity_type', 'is_structured', 'name_parts', 'date_of_birth', 'date_of_death', 'bio', 'overrides', 'photo', 'og_photo', 'aliases', 'origin' ),
		'collection:'      => array( 'id', 'title', 'slug', 'description', 'display_mode', 'visibility', 'parent', 'term', 'group', 'shared_access_count', 'origin' ),
		'collection_item:' => array( 'id', 'collection', 'item', 'origin' ),
		'item:'            => array( 'id', 'title', 'slug', 'description', 'language_code', 'content_revision', 'parent', 'translation_group_id', 'date_display', 'date_start', 'date_end', 'status', 'visibility', 'access_level', 'is_unlisted', 'is_recommendation', 'post_to_activity', 'menu_order', 'youtube_privacy', 'tags', 'author_text', 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'thumbnail', 'og_image', 'contributors', 'terms', 'shared_access_count', 'origin', 'rights' ),
		'version:'         => array( 'id', 'item', 'file_type', 'source_type', 'source_media', 'is_encrypted', 'original_filename', 'language_code', 'variant_label', 'version_role', 'is_primary', 'timeline_group', 'source_version', 'readiness_status', 'playback_compatible', 'provider_managed', 'origin' ),
		'item_relation:'   => array( 'id', 'parent', 'child', 'relation_type', 'menu_order', 'origin' ),
		'toc:'             => array( 'id', 'version', 'content_revision', 'draft', 'published', 'origin' ),
		'localization:'    => array( 'id', 'item', 'language_code', 'title', 'description', 'workflow_status', 'source_hash', 'is_stale', 'provenance', 'managed_by', 'content_revision', 'published_title', 'published_description', 'published_source_hash', 'published_revision', 'published_at', 'working', 'published_mode', 'published_unit_hashes', 'origin' ),
		'media:'           => array( 'id', 'kind', 'provider', 'identity_sha256', 'public', 'public_path', 'public_url', 'content_sha256', 'source', 'origin' ),
	);
	foreach ( $all_records as $record ) {
		$record_kind = null;
		foreach ( array_keys( $contracted_keys ) as $candidate ) {
			if ( str_starts_with( $record['id'], $candidate ) ) {
				$record_kind = $candidate;
				break;
			}
		}
		catalogue_export_assert( null !== $record_kind, 'Every record identifier must use a contracted prefix: ' . $record['id'] );
		$actual_keys = array_keys( $record );
		if ( 'version:' === $record_kind && array_key_exists( 'edition', $record ) ) {
			// Only on a file that a program made, and without the accounts.
			$actual_keys = array_values( array_diff( $actual_keys, array( 'edition' ) ) );
			$said_keys   = array_keys( $record['edition'] );
			sort( $said_keys );
			catalogue_export_assert(
				array( 'brought_at', 'brought_through', 'content_hash', 'kind', 'made_at', 'model', 'published_at', 'published_through', 'settings', 'size', 'source_format', 'source_hash', 'source_version', 'tool', 'tool_version', 'voice' ) === $said_keys
					&& 'waiting' === $record['readiness_status'] && null === $record['edition']['published_at'] && '2026-01-07T10:00:00Z' === $record['edition']['made_at']
					&& array( 'dpi' => 300, 'engine' => 'a/b', 'pages' => 'all' ) === (array) $record['edition']['settings'],
				'A full export says what a waiting edition was made of, in a fixed order, and no account, secret, path or address.'
			);
		}
		if ( 'toc:' === $record_kind ) {
			$actual_keys = array_values( array_diff( $actual_keys, array( 'contributions' ) ) );
			$said        = array_column( $record['contributions'] ?? array(), null, 'entry_id' );
			catalogue_export_assert( array( 'c1', 'p1' ) === array_keys( $said ) && 'address' === $said['p1']['genre'] && ! isset( $said['c1']['genre'] ), 'A full export carries what is said about draft and published entries.' );
			catalogue_export_assert( 1 === preg_match( '/^work:[a-f0-9]{16}$/', $said['p1']['work'] ) && $said['p1']['work'] === $said['c1']['work'], 'Two exported entries of one work name it alike.' );
		}
		if ( 'author:' === $record_kind ) {
			// Optional: present only where there is something to say.
			$actual_keys = array_values( array_diff( $actual_keys, array( 'certainty', 'certainty_note', 'identifiers', 'former_slugs' ) ) );
			catalogue_export_assert( ( array( 'author:jane-doe' => 'probable', 'author:john-roe' => 'confirmed' )[ $record['id'] ] ?? 'printed' ) === ( $record['certainty'] ?? null ), 'A full export says how sure the catalogue is of every person.' );
			if ( 'author:jane-doe' === $record['id'] ) {
				catalogue_export_assert( array( 'viaf' => '123456789' ) === $record['identifiers'] && array( 'j-doe' ) === $record['former_slugs'], 'A full export carries identifiers and former slugs.' );
			}
		}
		sort( $actual_keys, SORT_STRING );
		$expected_keys = $contracted_keys[ $record_kind ];
		sort( $expected_keys, SORT_STRING );
		catalogue_export_assert( $expected_keys === $actual_keys, 'Record fields must match the contract exactly for ' . $record['id'] . ': ' . json_encode( $actual_keys ) );
		catalogue_export_assert( is_array( $record['origin'] ) && array( 'created_at', 'id', 'modified_at' ) === array_keys( catalogue_export_sorted( $record['origin'] ) ), 'Every record origin must expose exactly id and timestamps.' );
	}

	// Privacy: no never-exported fixture value may appear anywhere.
	$document_text = implode( '', $stream['lines'] );
	$forbidden_values = array(
		'ITEM-SHARING-TOKEN-MARKER',
		'ITEM-SHARING-TOKEN-SECOND',
		'COLLECTION-SHARING-TOKEN-MARKER',
		'OPTION-SECRET-MARKER',
		'DRIVE-FILE-ID-MARKER',
		'LINK-UUID-MARKER',
		'DRIVE-EXTERNAL-SOURCE-MARKER',
		'DRIVE-FOLDER-ID-MARKER',
		'CONFIGURATION-SECRET-API-KEY',
		'CONFIGURATION-SECRET-ENCRYPTION-KEY',
		'/srv/private/protected/og-one.jpg',
		'source-hash-marker',
		'900000001',
		'900000002',
		'900000003',
		'900000004',
		'900000005',
		'900000006',
		'900000007',
		'900000008',
		'900000009',
		'900000010',
		'900000011',
		'900000012',
		'900000013',
		'900000014',
		'900000015',
		'900000016',
		'900000017',
	);
	foreach ( $forbidden_values as $forbidden ) {
		catalogue_export_assert( false === strpos( $document_text, $forbidden ), 'Never-exported value leaked into the export: ' . $forbidden );
	}
	catalogue_export_assert( false !== strpos( $document_text, 'free-library/covers/one.jpg' ), 'An already-public relative path must be exported.' );
	catalogue_export_assert( false !== strpos( $document_text, 'free-library/books/second.pdf' ), 'An already-public version path must be exported.' );
	$forbidden_keys = array(
		'access_token',
		'author_id',
		'sharing_token',
		'network_user_id',
		'user_id',
		'source_value',
		'source_metadata',
		'translator_id',
		'reviewer_id',
		'published_by',
		'draft_updated_by',
		'external_source_id',
		'handed_in',
		'returned',
		'path',
		'file_path',
		'extra_data',
		'type_config',
		'relation_metadata',
		'published_version_id',
	);
	$collected_keys = array();
	foreach ( $all_records as $record ) {
		catalogue_export_collect_keys( $record, $collected_keys );
	}
	foreach ( $forbidden_keys as $forbidden_key ) {
		catalogue_export_assert( ! isset( $collected_keys[ $forbidden_key ] ), 'Never-exported key leaked into a record: ' . $forbidden_key );
	}
	catalogue_export_assert( isset( $collected_keys['author'] ) && isset( $collected_keys['contributors'] ), 'Portable author references must be present.' );

	// TOC author ids are remapped, never copied.
	$toc_record = null;
	foreach ( $all_records as $record ) {
		if ( str_starts_with( $record['id'], 'toc:' ) ) {
			$toc_record = $record;
		}
	}
	catalogue_export_assert( is_array( $toc_record ) && 'author:jane-doe' === $toc_record['draft']['entries'][0]['contributors'][0]['author'], 'TOC contributor author ids must be remapped to portable identifiers.' );
	catalogue_export_assert( ! array_key_exists( 'author_id', $toc_record['draft']['entries'][0]['contributors'][0] ), 'TOC contributor native author ids must not be copied.' );

	// Draft TOC snapshots are administrator-only content.
	$toc_all = null;
	foreach ( $all_records as $record ) {
		if ( str_starts_with( $record['id'], 'toc:' ) ) {
			$toc_all = $record;
		}
	}
	catalogue_export_assert( is_array( $toc_all ) && is_array( $toc_all['draft'] ) && is_array( $toc_all['published'] ), 'All scope must carry draft and published TOC snapshots.' );

	// Media projection: public references keep their path, private keep only a hash.
	$media_records = array_values( array_filter( $all_records, static function ( array $record ): bool { return str_starts_with( $record['id'], 'media:' ); } ) );
	$media_by_source = array();
	foreach ( $media_records as $media ) {
		$media_by_source[ $media['source'] . '|' . $media['kind'] ] = $media;
	}
	$cover_media = $media_by_source['item:example-book|item_thumbnail'] ?? null;
	catalogue_export_assert( is_array( $cover_media ) && true === $cover_media['public'] && 'free-library/covers/one.jpg' === $cover_media['public_path'] && null === $cover_media['public_url'] && null === $cover_media['content_sha256'], 'A public local media reference must expose only its relative path.' );
	$og_media = $media_by_source['item:example-book|item_og_image'] ?? null;
	catalogue_export_assert( is_array( $og_media ) && false === $og_media['public'] && null === $og_media['public_path'] && 1 === preg_match( '/\A[0-9a-f]{64}\z/', $og_media['identity_sha256'] ), 'A protected path must keep only its identity hash.' );
	$drive_media = null;
	foreach ( $media_records as $media ) {
		if ( 'google_drive' === $media['provider'] ) {
			$drive_media = $media;
		}
	}
	catalogue_export_assert( is_array( $drive_media ) && false === $drive_media['public'], 'A Drive original must be exported as a private hash reference.' );
	$plain_identity = hash( 'sha256', "free-library/media-identity/v1\nlocal\n/srv/private/protected/og-one.jpg" );
	catalogue_export_assert( is_array( $og_media ) && $plain_identity !== $og_media['identity_sha256'], 'Media identity must be a keyed HMAC, not a plain SHA-256 of a guessable value.' );
	$plain_media = hash( 'sha256', "free-library/media/v1\nitem_og_image\nitem:example-book\n/srv/private/protected/og-one.jpg" );
	catalogue_export_assert( is_array( $og_media ) && $plain_media !== substr( $og_media['id'], strlen( 'media:item_og_image:' ) ), 'Media identifiers must be keyed too.' );
	$repeat_stream = catalogue_export_run_stream( $all, 'media' );
	catalogue_export_assert( true === $repeat_stream['result'], 'A repeated media export must complete.' );
	$repeat_records = array();
	foreach ( $repeat_stream['lines'] as $line ) {
		$decoded = json_decode( $line, true );
		if ( is_array( $decoded ) && 'record' === $decoded['type'] ) {
			$repeat_records[] = $decoded['record'];
		}
	}
	$first_identity = array();
	foreach ( $media_records as $media ) {
		$first_identity[ $media['source'] . '|' . $media['kind'] ] = $media['identity_sha256'];
	}
	$repeat_identity = array();
	foreach ( $repeat_records as $media ) {
		$repeat_identity[ $media['source'] . '|' . $media['kind'] ] = $media['identity_sha256'];
	}
	catalogue_export_assert( $first_identity === $repeat_identity, 'Media references must stay stable between two exports of the same catalogue.' );

	// Every recorded statement is a bounded read.
	foreach ( $wpdb->queries as $query ) {
		$normalized = strtoupper( ltrim( (string) $query ) );
		catalogue_export_assert( str_starts_with( $normalized, 'SELECT' ), 'The export must issue only SELECT statements: ' . substr( (string) $query, 0, 60 ) );
		catalogue_export_assert( false !== stripos( (string) $query, 'LIMIT' ) || false !== stripos( (string) $query, 'COUNT(*)' ) || false !== stripos( (string) $query, ' IN (' ), 'Every export statement must be bounded by LIMIT, be an aggregate, or bind a capped IN list: ' . substr( (string) $query, 0, 120 ) );
		foreach ( array( 'FOR UPDATE', 'GET_LOCK', 'INSERT ', 'UPDATE ', 'DELETE ' ) as $mutation ) {
			catalogue_export_assert( false === stripos( (string) $query, $mutation ), 'The export must not issue ' . $mutation );
		}
	}
	$item_rows_after = $wpdb->count_rows( 'wp_free_library_items' );
	catalogue_export_assert( 4 === $item_rows_after, 'The export must not change catalogue rows.' );

	// Size caps are finite refusals, not truncated or unbounded output.
	$wpdb->insert(
		'wp_free_library_items',
		array(
			'id'          => 51,
			'title'       => 'Huge Record',
			'slug'        => 'huge-record',
			'status'      => 'publish',
			'visibility'  => 'public',
			'parent_id'   => 0,
			'description' => str_repeat( 'x', Free_Library_Catalogue_Export_Service::MAX_RECORD_BYTES ),
		)
	);
	$huge_cursor = null;	do {
		$huge_page = $all->read_page( 'items', $huge_cursor, 1 );
		if ( is_wp_error( $huge_page ) ) {
			break;
		}
		$huge_cursor = $huge_page['next_cursor'];
	} while ( null !== $huge_cursor );
	catalogue_export_assert( is_wp_error( $huge_page ) && 'catalogue_export_record_too_large' === $huge_page->get_error_code(), 'An oversized record must be refused with 413 semantics.' );
	catalogue_export_assert( 413 === ( $huge_page->get_error_data()['status'] ?? 0 ), 'An oversized record refusal must carry status 413.' );
	$wpdb->remove( 'wp_free_library_items', 51 );
	foreach ( array( 60, 61, 62 ) as $large_id ) {
		$wpdb->insert(
			'wp_free_library_items',
			array(
				'id'          => $large_id,
				'title'       => 'Large ' . $large_id,
				'slug'        => 'large-' . $large_id,
				'status'      => 'publish',
				'visibility'  => 'public',
				'parent_id'   => 0,
				'description' => str_repeat( 'y', 1500000 ),
			)
		);
	}
	$window = $all->read_page( 'items', null, 4 );
	catalogue_export_assert( ! is_wp_error( $window ) && null !== $window['next_cursor'], 'The page before the large records must be readable.' );
	$oversized_page = $all->read_page( 'items', $window['next_cursor'], 3 );
	catalogue_export_assert( is_wp_error( $oversized_page ) && 'catalogue_export_page_too_large' === $oversized_page->get_error_code(), 'A page beyond 4 MiB must be refused with 413 semantics.' );

	catalogue_export_assert( 1 === count( array_filter( $all_records, static fn( array $record ): bool => isset( $record['edition'] ) ) ), 'A full export carries the one edition.' );

	// Public scope: anonymous policy only.
	$public         = new Free_Library_Catalogue_Export_Service( 'public' );
	$public_manifest = $public->manifest();
	catalogue_export_assert( ! is_wp_error( $public_manifest ), 'The public manifest must be produced.' );
	$public_counts = array_column( $public_manifest['sections'], 'record_count', 'name' );
	catalogue_export_assert(
		array(
			'languages'        => 2,
			'terms'            => 3,
			'authors'          => 2,
			'collections'      => 1,
			'collection_items' => 1,
			'items'            => 2,
			'item_versions'    => 4,
			'item_relations'   => 1,
			'tocs'             => 1,
			'localizations'    => 1,
			'media'            => 6,
		) === $public_counts,
		'Public scope must follow the anonymous item policy and cascade: ' . json_encode( $public_counts )
	);
	catalogue_export_assert( array( 'item:example-book', 'item:public-only' ) === $public_manifest['settings']['highlights']['items'] && 0 === $public_manifest['settings']['highlights']['unresolved_count'], 'Public highlights must omit items the anonymous visitor cannot see: ' . json_encode( $public_manifest['settings']['highlights'] ) );
	$public_stream = catalogue_export_run_stream( $public, null );
	catalogue_export_assert( true === $public_stream['result'], 'The public stream must complete.' );
	$public_text    = implode( '', $public_stream['lines'] );
	catalogue_export_assert( str_contains( (string) json_encode( $all->read_page( 'items', null, 1 ) ), '"recorded":{"at":"2026-01-02T03:04:05Z","through":"person"}' ), 'The full scope says when and by which way, never who.' );
	catalogue_export_assert( str_contains( $public_text, '"from":"Example Press"' ) && ! str_contains( $public_text, '"recorded"' ), 'The public scope states the rights of an item and not who recorded them.' );
	$public_records = array();
	foreach ( $public_stream['lines'] as $line ) {
		$decoded = json_decode( $line, true );
		if ( is_array( $decoded ) && 'record' === $decoded['type'] ) {
			$public_records[] = $decoded['record'];
		}
	}
	foreach ( $public_records as $record ) {
		if ( str_starts_with( $record['id'], 'author:' ) ) {
			catalogue_export_assert( array() === array_intersect( array_keys( $record ), array( 'certainty', 'certainty_note', 'former_slugs' ) ), 'A public export does not say how sure the catalogue is.' );
			catalogue_export_assert( ( 'author:john-roe' === $record['id'] ? array( 'wikidata' => 'Q1234567' ) : null ) === ( $record['identifiers'] ?? null ), 'A public export carries the identifiers of a confirmed person and of nobody else.' );
		}
	}
	$public_by_prefix = static function ( array $records, string $prefix ): array {
		return array_values( array_filter( $records, static function ( array $record ) use ( $prefix ): bool { return str_starts_with( $record['id'], $prefix ); } ) );
	};
	$public_tocs         = $public_by_prefix( $public_records, 'toc:' );
	$public_localizations = $public_by_prefix( $public_records, 'localization:' );
	$public_authors      = $public_by_prefix( $public_records, 'author:' );
	$all_localizations   = $public_by_prefix( $all_records, 'localization:' );
	$all_authors         = $public_by_prefix( $all_records, 'author:' );
	catalogue_export_assert( 1 === count( $public_tocs ) && null === $public_tocs[0]['draft'] && is_array( $public_tocs[0]['published'] ), 'Public scope must export only the published TOC snapshot.' );
	catalogue_export_assert( array( array( 'entry_id' => 'p1', 'genre' => 'address' ) ) === ( $public_tocs[0]['contributions'] ?? null ), 'A public export names published entries only, and a work only where two are exported.' );
	catalogue_export_assert( 1 === count( $public_localizations ) && null === $public_localizations[0]['title'] && null === $public_localizations[0]['working'] && null === $public_localizations[0]['workflow_status'] && 'Przykład' === $public_localizations[0]['published_title'], 'Public scope must export only the published localisation projection.' );
	catalogue_export_assert( 3 === count( $all_localizations ), 'All scope must keep every localisation row.' );
	catalogue_export_assert( in_array( 'Arbeitsstand', array_column( $all_localizations, 'title' ), true ) && in_array( 'Brouillon', array_column( $all_localizations, 'title' ), true ), 'Working-only and unpublished localisations must be present in all scope.' );
	catalogue_export_assert( array( 'author:jane-doe', 'author:john-roe' ) === array_values( array_intersect( array( 'author:jane-doe', 'author:john-roe' ), array_column( $public_authors, 'id' ) ) ), 'Both the probable and the confirmed person must be in the public export.' );
	catalogue_export_assert( in_array( 'author:private-only-author', array_column( $all_authors, 'id' ), true ), 'An author reachable only through a private item must be present in all scope.' );
	catalogue_export_assert( ! in_array( 'author:private-only-author', array_column( $public_authors, 'id' ), true ), 'An author reachable only through a private item must be absent from public scope.' );
	catalogue_export_assert( ! in_array( 'author:private-only-author', array_column( $public_by_prefix( $public_records, 'media:' ), 'source' ), true ), 'Media of an unreachable author must be absent from public scope.' );
	catalogue_export_assert( in_array( 'author:private-only-author', array_column( $public_by_prefix( $all_records, 'media:' ), 'source' ), true ), 'Media of that author must be present in all scope.' );
	catalogue_export_assert( false !== strpos( $public_text, '"item:example-book"' ) || false !== strpos( $public_text, 'item:example-book' ), 'Public items must be present.' );
	catalogue_export_assert( false === strpos( $public_text, 'item:example-chapter' ), 'Items the anonymous policy hides must be absent, including their slugs.' );
	catalogue_export_assert( false === strpos( $public_text, 'item:private-shelf' ) && false === strpos( $public_text, 'collection:private-shelf' ), 'A private collection must be absent with its slug.' );

	// A stream that observes a catalogue change refuses at the section boundary.
	$changed = catalogue_export_run_stream(
		$all,
		'languages',
		static function ( string $line ) use ( $wpdb ): bool {
			$decoded = json_decode( $line, true );
			if ( is_array( $decoded ) && 'record' === $decoded['type'] ) {
				$wpdb->insert(
					'wp_iarf_content_languages',
					array(
						'id'            => 40,
						'language_code' => 'sv',
						'english_name'  => 'Swedish',
						'native_name'   => 'Svenska',
						'text_direction' => 'ltr',
						'enabled'       => 1,
						'sort_order'    => 3,
						'is_default'    => 0,
						'youtube_code'  => 'sv',
						'date_created'  => '2025-01-04 00:00:00',
						'date_modified' => '2025-01-04 00:00:00',
					)
				);
			}
			return true;
		}
	);
	catalogue_export_assert( is_wp_error( $changed['result'] ) && 'catalogue_export_changed' === $changed['result']->get_error_code(), 'A stream that observes a changed section must refuse without an end line.' );
	catalogue_export_assert( array() === array_filter( $changed['lines'], static function ( string $line ): bool { return str_contains( $line, '"type":"end"' ); } ), 'A refused stream must not claim completion.' );

	fwrite( STDOUT, 'PASS: Catalogue export service regression (' . $GLOBALS['catalogue_export_assertions'] . " assertions).\n" );
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . "\n" );
	$failed = true;
}

exit( $failed ? 1 : 0 );
