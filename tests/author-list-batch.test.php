<?php
/**
 * Batched author-list projections keep query cost independent of page size.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );

$GLOBALS['author_batch_assertions'] = 0;
$GLOBALS['author_batch_page_ids']   = array();
$GLOBALS['author_batch_editor']     = false;
$GLOBALS['author_batch_user']       = 0;
$GLOBALS['author_batch_draft']      = false;

final class WP_REST_Server {
	const READABLE  = 'READABLE';
	const CREATABLE = 'CREATABLE';
	const EDITABLE  = 'EDITABLE';
	const DELETABLE = 'DELETABLE';
}

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private array $data = array() ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}

final class WP_REST_Response {
	private array $headers = array();
	public function __construct( private mixed $data = null, private int $status = 200 ) {}
	public function get_data() {
		return $this->data;
	}
	public function get_status() {
		return $this->status;
	}
	public function set_status( $status ) {
		$this->status = (int) $status;
	}
	public function header( $name, $value ) {
		$this->headers[ $name ] = $value;
	}
	public function get_headers() {
		return $this->headers;
	}
	public function add_links( $links ) {
		unset( $links );
	}
	public function get_links() {
		return array();
	}
}

final class WP_REST_Request {
	private array $url_params = array();
	public function __construct( private string $method = 'GET', private string $route = '', private array $params = array() ) {}
	public function get_params() {
		return array_merge( $this->url_params, $this->params );
	}
	public function get_param( $name ) {
		return $this->get_params()[ $name ] ?? null;
	}
	public function set_url_params( array $params ) {
		$this->url_params = $params;
	}
	public function get_url_params() {
		return $this->url_params;
	}
}

final class Free_Library_REST_API {
	public static function instance() {
		return new self();
	}
	public function get_namespace() {
		return 'free-library/v1';
	}
}

final class Free_Library_Directory_Adapter {}
final class Free_Library_Creator_Presentation_Adapter {}
final class Free_Library_LMS_Author_Identity_Adapter {}
final class Free_Library_TOC_Author_Reference_Guard {}

final class Author_Batch_Query_Spec {
	public function author_exists_predicate( string $table ): string {
		unset( $table );
		return '1 = 1';
	}
}

final class Free_Library_Policy_Service {
	public static array $metadata_calls = array();
	public static array $publication_calls = array();

	public static function begin_anonymous_index_query( array $params = array() ) {
		unset( $params );
		return new Author_Batch_Query_Spec();
	}

	public static function authors_sql( string $authors ): array {
		return array( 'sql' => self::begin_anonymous_index_query()->author_exists_predicate( $authors ), 'query_params' => array() );
	}

	public static function decide_item_metadata_view( $item, $token = '' ) {
		self::$metadata_calls[] = array( $item, $token );
		return array( 'allowed' => true );
	}

	public static function allows_publication_state( $item, int $principal_id ): bool {
		self::$publication_calls[] = array( $item, $principal_id );
		return 'publish' === (string) ( $item->status ?? '' );
	}
}

/**
 * Minimal passive database owner for canonical table names and schema readiness.
 */
final class Free_Library_Database {
	public static int $version_toc_authors_schema_calls = 0;
	public static int $version_toc_schema_calls         = 0;

	public static function instance(): self {
		return new self();
	}

	public function get_table_name( $name ) {
		$map = array(
			'authors'            => 'wp_free_library_authors',
			'author_aliases'     => 'wp_free_library_author_aliases',
			'items'              => 'wp_free_library_items',
			'item_versions'      => 'wp_free_library_item_versions',
			'version_tocs'       => 'wp_free_library_version_tocs',
			'version_toc_authors' => 'wp_free_library_version_toc_authors',
		);
		return $map[ $name ] ?? 'wp_free_library_' . $name;
	}

	public function version_toc_schema_status(): array {
		++self::$version_toc_schema_calls;
		return array(
			'table'        => true,
			'columns'      => true,
			'primary_key'  => true,
			'ready'        => true,
			'probe_failed' => false,
		);
	}

	public function version_toc_authors_schema_status(): array {
		++self::$version_toc_authors_schema_calls;
		return array(
			'table'        => true,
			'columns'      => true,
			'ready'        => true,
			'probe_failed' => false,
		);
	}
}

final class Author_Batch_WPDB {
	public string $prefix = 'wp_';
	public string $last_error = '';
	public array $last_result = array();
	public array $queries = array();

	public function prepare( $template, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$sql = (string) $template;
		foreach ( $args as $arg ) {
			$sql = (string) preg_replace_callback(
				'/%[ids]/',
				static function ( array $match ) use ( $arg ): string {
					if ( '%i' === $match[0] ) {
						return (string) $arg;
					}
					if ( '%d' === $match[0] ) {
						return (string) (int) $arg;
					}
					return "'" . str_replace( "'", "''", (string) $arg ) . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	public function query( $sql ): int {
		$this->queries[] = (string) $sql;
		$rows            = author_batch_answer( (string) $sql );
		$this->last_result = array_map( static fn( array $row ) => (object) $row, $rows );
		return count( $rows );
	}

	public function get_results( $sql, $output = null ) {
		$this->queries[] = (string) $sql;
		$rows            = author_batch_answer( (string) $sql );
		if ( ARRAY_A === $output ) {
			return $rows;
		}
		return array_map( static fn( array $row ) => (object) $row, $rows );
	}

	public function get_row( $sql, $output = null ) {
		$this->queries[] = (string) $sql;
		$rows            = author_batch_answer( (string) $sql );
		$row             = $rows[0] ?? null;
		if ( null === $row ) {
			return null;
		}
		return ARRAY_A === $output ? $row : (object) $row;
	}

	public function get_var( $sql ) {
		$this->queries[] = (string) $sql;
		$rows            = author_batch_answer( (string) $sql );
		return $rows[0]['total'] ?? null;
	}
}

/**
 * Assert one fixture invariant.
 *
 * @param bool   $condition Condition.
 * @param string $message Failure description.
 * @return void
 */
function author_batch_assert( bool $condition, string $message ): void {
	++$GLOBALS['author_batch_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function wp_json_encode( $value, $flags = 0 ): string {
	return (string) json_encode( $value, $flags );
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

function get_current_user_id(): int {
	return (int) $GLOBALS['author_batch_user'];
}

function free_library_is_editor_or_admin(): bool {
	return ! empty( $GLOBALS['author_batch_editor'] );
}

function free_library_get_author_permalink( $slug ): string {
	return 'https://library.example/catalogue/author/' . $slug . '/';
}

function free_library_get_item_permalink_from_slug( $slug ): string {
	return 'https://library.example/catalogue/item/' . $slug . '/';
}

function free_library_get_item_permalink( $item_id_or_slug ): string {
	return free_library_get_item_permalink_from_slug( $item_id_or_slug );
}

function rest_url( $path ): string {
	return 'https://library.example/wp-json/' . $path;
}

function wpautop( $value ): string {
	return (string) $value;
}

function wp_kses_post( $value ): string {
	return (string) $value;
}

/**
 * Return one fixture author row.
 *
 * @param int    $id Author ID.
 * @param string $slug Slug.
 * @param string $name Name.
 * @return object
 */
function author_batch_author( int $id, string $slug, string $name ): object {
	return (object) array(
		'id'              => (string) $id,
		'slug'            => $slug,
		'name'            => $name,
		'author_type'     => 'custom',
		'network_user_id' => '0',
		'entity_type'     => 'person',
		'is_structured'   => '0',
		'honorific_prefix' => '',
		'first_name'      => '',
		'middle_name'     => '',
		'last_name_prefix' => '',
		'last_name'       => '',
		'honorific_suffix' => '',
		'date_of_birth'   => '',
		'date_of_death'   => '',
		'bio'             => 'Biography ' . $id,
		'override_bio'    => '0',
		'override_photo'  => '0',
		'photo_path'      => '',
		'og_photo_path'   => '',
		'photo_id'        => '0',
		'og_photo_id'     => '0',
		'photo_gdrive_id' => '',
		'date_created'    => '2026-01-01 00:00:00',
		'date_modified'   => '2026-01-02 00:00:00',
	);
}

/**
 * Build deterministic authors, aliases, TOC rows, versions and items.
 *
 * @return array<string,mixed>
 */
function author_batch_fixture(): array {
	$names = array(
		11 => array( 'author-one', 'Author One' ),
		12 => array( 'author-two', 'Author Two' ),
		13 => array( 'author-three', 'Author Three' ),
		14 => array( 'author-four', 'Author Four' ),
	);
	$authors = array();
	foreach ( $names as $id => [ $slug, $name ] ) {
		$authors[ $id ] = author_batch_author( $id, $slug, $name );
	}
	$aliases = array(
		array( 'id' => 1, 'author_id' => 11, 'alias_name' => 'A. One', 'type' => 'pseudonym' ),
		array( 'id' => 2, 'author_id' => 11, 'alias_name' => 'Alias One', 'type' => 'alternate' ),
		array( 'id' => 3, 'author_id' => 12, 'alias_name' => 'B. Two', 'type' => 'pseudonym' ),
		array( 'id' => 4, 'author_id' => 14, 'alias_name' => 'D. Four', 'type' => 'alternate' ),
	);
	$items = array();
	$toc_entries = array(
		11 => array(
			801 => array(
				'item'    => 701,
				'title'   => 'Issue One',
				'slug'    => 'issue-one',
				'entries' => array(
					array(
						'id'      => 'toc_aaaaaaaaaaaaaaaaaaaaaaaa',
						'label'   => 'Entry One',
						'page'    => 3,
						'page_label' => 'p. 3',
					),
					array(
						'id'      => 'toc_bbbbbbbbbbbbbbbbbbbbbbbb',
						'label'   => 'Entry Two',
						'page'    => 7,
						'page_label' => 'p. 7',
					),
				),
			),
		),
		12 => array(
			803 => array(
				'item'    => 703,
				'title'   => "Issue 'Three'",
				'slug'    => 'issue-three',
				'entries' => array(
					array(
						'id'      => 'toc_cccccccccccccccccccccccc',
						'label'   => 'Third Entry',
						'page'    => 12,
						'page_label' => 'p. 12',
					),
				),
			),
		),
		13 => array(
			804 => array(
				'item'    => 704,
				'title'   => 'Issue Four',
				'slug'    => 'issue-four',
				'entries' => array(
					array(
						'id'      => 'toc_dddddddddddddddddddddddd',
						'label'   => 'Fourth Entry',
						'page'    => 21,
						'page_label' => 'p. 21',
					),
				),
			),
		),
		14 => array(),
	);
	if ( ! empty( $GLOBALS['author_batch_draft'] ) ) {
		$toc_entries[14][805] = array(
			'item'    => 705,
			'title'   => 'Draft Issue',
			'slug'    => 'draft-issue',
			'entries' => array(
				array(
					'id'      => 'toc_eeeeeeeeeeeeeeeeeeeeeeee',
					'label'   => 'Draft Entry',
					'page'    => 1,
					'page_label' => 'p. 1',
				),
			),
		);
	}
	$versions = array();
	$tocs     = array();
	$relations = array();
	$service  = new Free_Library_Version_TOC_Service();
	$order    = 0;
	foreach ( $toc_entries as $author_id => $author_versions ) {
		foreach ( $author_versions as $version_id => $data ) {
			$item_id = $data['item'];
			$draft   = ! empty( $GLOBALS['author_batch_draft'] ) && 805 === $version_id;
			$items[ $item_id ] = (object) array(
				'id'            => (string) $item_id,
				'title'         => $data['title'],
				'slug'          => $data['slug'],
				'author_id'     => '99',
				'parent_id'     => '0',
				'access_level'  => 'public',
				'status'        => $draft ? 'draft' : 'publish',
				'visibility'    => 'public',
				'sharing_token' => null,
				'lms_mode'      => '0',
				'extra_data'    => '{}',
			);
			$version = (object) array(
				'id'               => (string) $version_id,
				'item_id'          => (string) $item_id,
				'readiness_status' => 'ready',
				'file_type'        => 'pdf',
				'original_filename' => 'issue-' . $version_id . '.pdf',
				'source_type'      => 'upload',
				'source_value'     => 'source-' . $version_id,
				'source_hash'      => str_repeat( (string) ( $version_id % 10 ), 64 ),
				'is_encrypted'     => '0',
			);
			$versions[ $version_id ] = $version;
			$raw_entries = array();
			foreach ( $data['entries'] as $entry ) {
				$raw_entries[] = array(
					'id'           => $entry['id'],
					'label'        => $entry['label'],
					'contributors' => array(
						array(
							'name'      => 'Author ' . $author_id,
							'role'      => 'author',
							'author_id' => $author_id,
						),
					),
					'target'       => array(
						'type'       => 'pdf',
						'page'       => $entry['page'],
						'page_label' => $entry['page_label'],
					),
					'children'     => array(),
				);
			}
			$canonical = $service->canonicalize_entries( $raw_entries );
			$json      = wp_json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$tocs[ $version_id ] = (object) array(
				'version_id'                 => (string) $version_id,
				'content_revision'           => '1',
				'published_json'             => $json,
				'published_source_kind'      => 'manual',
				'published_source_fingerprint' => $service->source_fingerprint( $version ),
				'published_content_hash'     => hash( 'sha256', $json ),
				'published_by'               => '1',
				'published_at'               => '2026-01-03 00:00:00',
				'draft_json'                 => $json,
				'draft_source_kind'          => 'manual',
				'draft_source_fingerprint'   => $service->source_fingerprint( $version ),
				'draft_content_hash'         => hash( 'sha256', $json ),
				'draft_warnings_json'        => '[]',
				'draft_updated_by'           => '1',
				'draft_updated_at'           => '2026-01-03 00:00:00',
				'date_created'               => '2026-01-03 00:00:00',
				'date_modified'              => '2026-01-03 00:00:00',
			);
			foreach ( $data['entries'] as $entry ) {
				$relations[] = array(
					'author_id'    => (string) $author_id,
					'version_id'   => (string) $version_id,
					'toc_entry_id' => $entry['id'],
					'author_role'  => 'author',
					'display_name' => 'Display ' . $author_id,
					'item_id'      => (string) $item_id,
					'item_title'   => addslashes( $data['title'] ),
					'item_slug'    => $data['slug'],
					'order'        => ++$order,
				);
			}
		}
	}
	return array(
		'authors'   => $authors,
		'aliases'   => $aliases,
		'items'     => $items,
		'versions'  => $versions,
		'tocs'      => $tocs,
		'relations' => $relations,
	);
}

$GLOBALS['author_batch_store'] = array();

/**
 * Answer one prepared read from the deterministic fixture store.
 *
 * @param string $sql Prepared SQL.
 * @return list<array<string,mixed>>
 */
function author_batch_answer( string $sql ): array {
	$store = $GLOBALS['author_batch_store'];
	if ( preg_match( '/SELECT COUNT\(\*\) FROM wp_free_library_authors/', $sql ) ) {
		return array( array( 'total' => (string) count( $GLOBALS['author_batch_page_ids'] ) ) );
	}
	if ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_authors WHERE 1 = 1 ORDER BY name ASC, id ASC LIMIT ' ) ) {
		$rows = array();
		foreach ( $GLOBALS['author_batch_page_ids'] as $id ) {
			if ( isset( $store['authors'][ $id ] ) ) {
				$rows[] = (array) $store['authors'][ $id ];
			}
		}
		usort(
			$rows,
			static fn( array $a, array $b ): int => array( $a['name'], (int) $a['id'] ) <=> array( $b['name'], (int) $b['id'] )
		);
		return $rows;
	}
	if ( str_contains( $sql, 'FROM wp_free_library_author_aliases' ) ) {
		if ( preg_match( '/WHERE author_id IN \(([^)]*)\)/', $sql, $match ) ) {
			$ids  = array_map( 'intval', explode( ',', $match[1] ) );
			$rows = array();
			foreach ( $store['aliases'] as $row ) {
				if ( in_array( (int) $row['author_id'], $ids, true ) ) {
					$rows[] = array(
						'author_id' => $row['author_id'],
						'name'      => $row['alias_name'],
						'type'      => $row['type'],
						'id'        => $row['id'],
					);
				}
			}
			usort( $rows, static fn( array $a, array $b ): int => array( (int) $a['author_id'], (int) $a['id'] ) <=> array( (int) $b['author_id'], (int) $b['id'] ) );
			return array_map(
				static function ( array $row ): array {
					unset( $row['id'] );
					return $row;
				},
				$rows
			);
		}
		if ( preg_match( '/WHERE author_id = (\d+)/', $sql, $match ) ) {
			$rows = array();
			foreach ( $store['aliases'] as $row ) {
				if ( (int) $row['author_id'] === (int) $match[1] ) {
					$rows[] = array(
						'name' => $row['alias_name'],
						'type' => $row['type'],
					);
				}
			}
			return $rows;
		}
	}
	if ( str_contains( $sql, 'FROM wp_free_library_version_toc_authors r' ) ) {
		$ids = array();
		if ( preg_match( '/r\.author_id IN \(([^)]*)\)/', $sql, $match ) ) {
			$ids = array_map( 'intval', explode( ',', $match[1] ) );
		} elseif ( preg_match( '/r\.author_id = (\d+)/', $sql, $match ) ) {
			$ids = array( (int) $match[1] );
		}
		$select_author = str_starts_with( $sql, 'SELECT r.author_id' );
		$rows          = array();
		foreach ( $store['relations'] as $row ) {
			if ( ! in_array( (int) $row['author_id'], $ids, true ) ) {
				continue;
			}
			$copy = $row;
			if ( ! $select_author ) {
				unset( $copy['author_id'] );
			}
			unset( $copy['order'] );
			$copy['_order'] = $row['order'];
			$rows[]         = $copy;
		}
		usort(
			$rows,
			static function ( array $a, array $b ) use ( $select_author ): int {
				if ( $select_author ) {
					$order = (int) $a['author_id'] <=> (int) $b['author_id'];
					if ( 0 !== $order ) {
						return $order;
					}
				}
				return array( (int) $a['version_id'], (int) $a['_order'] ) <=> array( (int) $b['version_id'], (int) $b['_order'] );
			}
		);
		foreach ( $rows as &$row ) {
			unset( $row['_order'], $row['order'] );
		}
		unset( $row );
		return $rows;
	}
	if ( str_contains( $sql, 'FROM wp_free_library_item_versions' ) ) {
		if ( preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) {
			return isset( $store['versions'][ (int) $match[1] ] ) ? array( (array) $store['versions'][ (int) $match[1] ] ) : array();
		}
		if ( preg_match( '/WHERE id IN \(([^)]*)\)/', $sql, $match ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $store['versions'][ $id ] ) ) {
					$rows[] = (array) $store['versions'][ $id ];
				}
			}
			return $rows;
		}
	}
	if ( str_contains( $sql, 'FROM wp_free_library_version_tocs' ) ) {
		if ( preg_match( '/WHERE version_id = (\d+)/', $sql, $match ) ) {
			return isset( $store['tocs'][ (int) $match[1] ] ) ? array( (array) $store['tocs'][ (int) $match[1] ] ) : array();
		}
		if ( preg_match( '/WHERE version_id IN \(([^)]*)\)/', $sql, $match ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $store['tocs'][ $id ] ) ) {
					$rows[] = (array) $store['tocs'][ $id ];
				}
			}
			return $rows;
		}
	}
	if ( str_contains( $sql, 'FROM wp_free_library_items' ) ) {
		if ( preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) {
			return isset( $store['items'][ (int) $match[1] ] ) ? array( (array) $store['items'][ (int) $match[1] ] ) : array();
		}
		if ( preg_match( '/WHERE id IN \(([^)]*)\)/', $sql, $match ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $store['items'][ $id ] ) ) {
					$rows[] = (array) $store['items'][ $id ];
				}
			}
			return $rows;
		}
	}
	if ( str_starts_with( $sql, 'SELECT id, name, slug FROM wp_free_library_authors WHERE id IN (' ) ) {
		if ( preg_match( '/WHERE id IN \(([^)]*)\)/', $sql, $match ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $store['authors'][ $id ] ) ) {
					$author = $store['authors'][ $id ];
					$rows[] = array(
						'id'   => (string) $author->id,
						'name' => $author->name,
						'slug' => $author->slug,
					);
				}
			}
			return $rows;
		}
	}
	return array();
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-version-toc-service.php';
require_once __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-authors-controller.php';

/**
 * Call the author-list endpoint with one isolated fixture database.
 *
 * @param list<int> $page_ids Authors on the page.
 * @param bool      $editor   Editor or anonymous read.
 * @return array{result:mixed,queries:list<string>,schema_authors:int,schema_tocs:int}
 */
function author_batch_run( array $page_ids, bool $editor = false ): array {
	unset( $GLOBALS['author_batch_store'] );
	$GLOBALS['author_batch_store']                   = author_batch_fixture();
	$GLOBALS['author_batch_page_ids']                = $page_ids;
	$GLOBALS['author_batch_editor']                  = $editor;
	$GLOBALS['author_batch_user']                    = $editor ? 9 : 0;
	Free_Library_Database::$version_toc_authors_schema_calls = 0;
	Free_Library_Database::$version_toc_schema_calls         = 0;
	Free_Library_Policy_Service::$metadata_calls             = array();
	Free_Library_Policy_Service::$publication_calls          = array();
	$GLOBALS['wpdb']                                 = new Author_Batch_WPDB();
	$controller                                      = new Free_Library_REST_Authors_Controller();
	$result                                          = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'per_page' => 100 ) ) );
	return array(
		'result'        => $result,
		'queries'       => $GLOBALS['wpdb']->queries,
		'schema_authors' => Free_Library_Database::$version_toc_authors_schema_calls,
		'schema_tocs'   => Free_Library_Database::$version_toc_schema_calls,
	);
}

$one   = author_batch_run( array( 11 ) );
$four  = author_batch_run( array( 11, 12, 13, 14 ) );
author_batch_assert( $one['result'] instanceof WP_REST_Response && $four['result'] instanceof WP_REST_Response, 'Both author-list requests return a REST response.' );
author_batch_assert(
	count( $one['queries'] ) === count( $four['queries'] ),
	'Author-list SQL query count is the same for one author and four authors (' . count( $one['queries'] ) . ' vs ' . count( $four['queries'] ) . ').'
);
author_batch_assert(
	1 === $four['schema_authors'] && 1 === $four['schema_tocs'],
	'TOC-author and TOC schema readiness are each probed once per author-list request.'
);
$four_data = $four['result']->get_data();
author_batch_assert( is_array( $four_data ) && 4 === count( $four_data ), 'The four-author page returns four records.' );
author_batch_assert(
	array( 'Author Four', 'Author One', 'Author Three', 'Author Two' ) === array_column( $four_data, 'name' ),
	'Author page order remains the canonical name and ID ordering.'
);
$by_slug = array();
foreach ( $four_data as $row ) {
	$by_slug[ $row['slug'] ] = $row;
}
author_batch_assert(
	array(
		array( 'A. One', 'pseudonym' ),
		array( 'Alias One', 'alternate' ),
	) === array_map( static fn( $alias ) => array( $alias->name, $alias->type ), $by_slug['author-one']['aliases'] ),
	'Batched aliases preserve author grouping and alias order.'
);
author_batch_assert(
	array() === $by_slug['author-three']['aliases']
		&& 1 === count( $by_slug['author-three']['toc_contributions'] )
		&& array() === $by_slug['author-four']['toc_contributions'],
	'Authors without aliases or contributions retain empty lists.'
);
author_batch_assert( 2 === count( $by_slug['author-one']['toc_contributions'] ), 'Both published contributions for one author are retained in order.' );
author_batch_assert(
	'Entry One' === $by_slug['author-one']['toc_contributions'][0]['entry_label']
		&& 'Entry Two' === $by_slug['author-one']['toc_contributions'][1]['entry_label']
		&& 'https://library.example/catalogue/item/issue-one/' === $by_slug['author-one']['toc_contributions'][0]['item_url'],
	'Batched contribution rows preserve labels, order and item URLs.'
);

$expected_json = <<<'JSON'
[{"id":"14","slug":"author-four","name":"Author Four","entity_type":"person","bio":"Biography 14","aliases":[{"name":"D. Four","type":"alternate"}],"identifiers":[],"network_user_name":"","network_user_avatar":"","network_user_link":"","photo_url":"","photo_credit":null,"bio_credit":null,"permalink":"https://library.example/catalogue/author/author-four/","toc_contributions":[]},{"id":"11","slug":"author-one","name":"Author One","entity_type":"person","bio":"Biography 11","aliases":[{"name":"A. One","type":"pseudonym"},{"name":"Alias One","type":"alternate"}],"identifiers":[],"network_user_name":"","network_user_avatar":"","network_user_link":"","photo_url":"","photo_credit":null,"bio_credit":null,"permalink":"https://library.example/catalogue/author/author-one/","toc_contributions":[{"item_id":701,"item_title":"Issue One","item_slug":"issue-one","item_url":"https://library.example/catalogue/item/issue-one/","version_id":801,"toc_entry_id":"toc_aaaaaaaaaaaaaaaaaaaaaaaa","entry_label":"Entry One","entry_role":"author","display_name":"Display 11","page":3,"page_label":"p. 3","href":""},{"item_id":701,"item_title":"Issue One","item_slug":"issue-one","item_url":"https://library.example/catalogue/item/issue-one/","version_id":801,"toc_entry_id":"toc_bbbbbbbbbbbbbbbbbbbbbbbb","entry_label":"Entry Two","entry_role":"author","display_name":"Display 11","page":7,"page_label":"p. 7","href":""}]},{"id":"13","slug":"author-three","name":"Author Three","entity_type":"person","bio":"Biography 13","aliases":[],"identifiers":[],"network_user_name":"","network_user_avatar":"","network_user_link":"","photo_url":"","photo_credit":null,"bio_credit":null,"permalink":"https://library.example/catalogue/author/author-three/","toc_contributions":[{"item_id":704,"item_title":"Issue Four","item_slug":"issue-four","item_url":"https://library.example/catalogue/item/issue-four/","version_id":804,"toc_entry_id":"toc_dddddddddddddddddddddddd","entry_label":"Fourth Entry","entry_role":"author","display_name":"Display 13","page":21,"page_label":"p. 21","href":""}]},{"id":"12","slug":"author-two","name":"Author Two","entity_type":"person","bio":"Biography 12","aliases":[{"name":"B. Two","type":"pseudonym"}],"identifiers":[],"network_user_name":"","network_user_avatar":"","network_user_link":"","photo_url":"","photo_credit":null,"bio_credit":null,"permalink":"https://library.example/catalogue/author/author-two/","toc_contributions":[{"item_id":703,"item_title":"Issue 'Three'","item_slug":"issue-three","item_url":"https://library.example/catalogue/item/issue-three/","version_id":803,"toc_entry_id":"toc_cccccccccccccccccccccccc","entry_label":"Third Entry","entry_role":"author","display_name":"Display 12","page":12,"page_label":"p. 12","href":""}]}]
JSON;
author_batch_assert(
	$expected_json === wp_json_encode( $four_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
	'The batched four-author page JSON is byte-identical to the former per-author projection.'
);

$GLOBALS['author_batch_draft'] = true;
$draft                        = author_batch_run( array( 11, 12, 13, 14 ), false );
$GLOBALS['author_batch_draft'] = false;
$draft_data                    = $draft['result'] instanceof WP_REST_Response ? $draft['result']->get_data() : array();
$draft_by_slug                 = array_column( $draft_data, null, 'slug' );
$draft_publication_calls       = array_values(
	array_filter(
		Free_Library_Policy_Service::$publication_calls,
		static fn( array $call ): bool => '705' === (string) ( $call[0]->id ?? '' )
	)
);
author_batch_assert(
	array() === $draft_by_slug['author-four']['toc_contributions']
		&& 1 === count( $draft_publication_calls )
		&& 0 === $draft_publication_calls[0][1],
	'A public draft item contribution is omitted from the batched author list after the publication-state decision.'
);

echo 'Author list batch regression passed (' . $GLOBALS['author_batch_assertions'] . " assertions).\n";
