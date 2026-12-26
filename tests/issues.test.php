<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * New issues of periodicals: what they take over, the same number, and the
 * repeatable command, over synthetic tables and the writer's own claim checks.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, WordPress.NamingConventions.PrefixAllGlobals -- One executable fixture with native-named WordPress doubles.

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public mixed $data = array() ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
function __( $text, $domain = '' ) {
	return $text;
}
function get_current_user_id() {
	return $GLOBALS['issues_user'];
}
function free_library_is_editor_or_admin( $user_id = 0 ) {
	return in_array( $user_id ? $user_id : $GLOBALS['issues_user'], $GLOBALS['issues_editors'], true );
}
function free_library_user_can_edit_item( $item ) {
	// 5 may edit the periodical and is no editor.
	return 5 === $GLOBALS['issues_user'] || free_library_is_editor_or_admin();
}
function absint( $value ) {
	return abs( (int) $value );
}
function free_library_normalize_language_code( $value, $fallback = 'en' ) {
	return '' === (string) $value ? $fallback : strtolower( (string) $value );
}
function free_library_get_item_public_url( $item ) {
	return 'https://library.invalid/item/' . $item->id;
}
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}
function wp_json_encode( $value ) {
	return json_encode( $value );
}
function wp_salt( $scheme ) {
	return 'synthetic-salt-' . $scheme;
}
function get_option( $name, $fallback = false ) {
	return 'free_library_page_id' === $name ? 5 : $fallback;
}
function get_permalink( $id ) {
	return 'https://library.invalid/library/';
}
function trailingslashit( $url ) {
	return rtrim( $url, '/' ) . '/';
}
function user_trailingslashit( $url ) {
	return $url . '/';
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}
	public function get_table_name( $name ) {
		return $name;
	}
}

/** The few tables the service and the claim checks read. */
final class Issues_Test_DB {
	public string $last_error  = '';
	public array $items        = array();
	public array $versions     = array();
	public array $types        = array();
	public array $categories   = array();
	public string $fail        = '';
	public array $locks        = array();
	public string $type_config = '';

	public function prepare( $sql, ...$args ) {
		return array( $sql, $args );
	}
	public function esc_like( $value ) {
		return $value;
	}
	private function read( array $query ): array {
		$this->last_error = '' !== $this->fail && str_contains( $query[0], $this->fail ) ? 'Synthetic read failure.' : '';
		return $query;
	}
	public function get_row( $query ) {
		list( $sql, $args ) = $this->read( $query );
		if ( '' !== $this->last_error ) {
			return null;
		}
		if ( str_contains( $sql, 't.type_config FROM' ) ) {
			$slug = $this->types[ $args[2] ] ?? null;
			return null === $slug ? null : (object) array(
				'slug'        => $slug,
				'type_config' => $this->type_config,
			);
		}
		$table = 'items' === $args[0] ? $this->items : $this->versions;
		return isset( $table[ $args[1] ] ) ? (object) $table[ $args[1] ] : null;
	}
	public function get_var( $query ) {
		list( $sql, $args ) = $this->read( $query );
		if ( str_contains( $sql, 'GET_LOCK' ) ) {
			$this->locks[] = $args[0];
			return '1';
		}
		if ( '' !== $this->last_error || str_contains( $sql, 'RELEASE_LOCK' ) ) {
			return null;
		}
		if ( str_starts_with( $sql, 'SELECT type_config' ) ) {
			return $this->type_config;
		}
		if ( str_starts_with( $sql, 'SELECT r.term_id' ) ) {
			return isset( $this->types[ $args[2] ] ) ? '9' : null;
		}
		if ( str_starts_with( $sql, 'SELECT item_id FROM' ) ) {
			return $this->versions[ $args[1] ]['item_id'] ?? null;
		}
		throw new RuntimeException( "Unexpected get_var: {$sql}" );
	}
	public function get_col( $query ) {
		list( , $args ) = $this->read( $query );
		return $this->categories[ $args[2] ] ?? array();
	}
	public function get_results( $query ) {
		list( $sql, $args ) = $this->read( $query );
		if ( '' !== $this->last_error ) {
			return array();
		}
		if ( str_starts_with( $sql, 'SELECT * FROM' ) ) {
			$needle = trim( $args[2], '%' );
			return array_values( array_map( static fn( $row ) => (object) $row, array_filter( $this->items, static fn( $row ) => $row['parent_id'] === $args[1] && str_contains( (string) $row['extra_data'], $needle ) ) ) );
		}
		if ( str_starts_with( $sql, 'SELECT i.* FROM' ) ) {
			$marker = trim( $args[2], '%' );
			return array_values( array_map( static fn( $row ) => (object) $row, array_filter( $this->items, fn( $row ) => $row['parent_id'] === $args[1] && 'trash' !== $row['status'] && ( ( $this->types[ $row['id'] ] ?? '' ) === $args[5] || str_contains( (string) $row['extra_data'], $marker ) ) ) ) );
		}
		throw new RuntimeException( "Unexpected get_results: {$sql}" );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-stored-text.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-issue-number.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-issue-order.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-issues.php';

/** Writes to the synthetic tables; the claim checks are the writer's own. */
class Issues_Test_Writer extends Free_Library_Item_Write_Service {
	public array $created    = array();
	public array $validated  = array();
	public array $updates    = array();
	public ?WP_Error $refuse = null;
	public string $stop      = '';
	public array $completed  = array();

	public function __construct() {
		$this->media_service = ( new ReflectionClass( Free_Library_Media_Service::class ) )->newInstanceWithoutConstructor();
	}
	public function validate_item_payload( $data, $item_id = 0 ) {
		$this->validated[] = $data;
		return $this->refuse ?? true;
	}
	public function create_item( $data, $internal_context = null, bool $allow_secret_links = true ) {
		global $wpdb;
		$this->created[] = $data;
		if ( 'before' === $this->stop ) {
			return new WP_Error( 'item_persistence_failed', 'Failed.', array( 'status' => 500 ) );
		}
		$id = 100 + count( $this->created );
		$wpdb->items[ $id ] = issues_item(
			$id,
			array(
				'parent_id'     => $data['parent_id'],
				'title'         => $data['title'],
				'status'        => $data['status'],
				'visibility'    => $data['visibility'],
				'language_code' => $data['language_code'],
				'date_display'  => $data['date_display'],
				'part_detail_1' => $data['part_detail_1'],
				'part_detail_2' => $data['part_detail_2'],
				'extra_data'    => json_encode( $data['extra_data'] ),
			)
		);
		if ( 'row' === $this->stop ) {
			return new WP_Error( 'item_persistence_failed', 'Failed.', array( 'recovery_item_id' => $id ) );
		}
		$this->store( $id, $data );
		return $id;
	}
	public function update_item( $item_id, $data, $internal_context = null, bool $allow_secret_links = true ) {
		$this->updates[] = $data;
		$this->store( $item_id, $data );
		return $item_id;
	}
	public function complete_new_item( int $item_id ): true|WP_Error {
		$this->completed[] = $item_id;
		return $this->refuse ?? true;
	}
	private function store( int $id, array $data ): void {
		global $wpdb;
		if ( isset( $data['type_slug'] ) ) {
			$wpdb->types[ $id ]      = $data['type_slug'];
			$wpdb->categories[ $id ] = $data['taxonomies']['free_library_content_category'] ?? array();
		}
		foreach ( $data['versions'] ?? array() as $version ) {
			$wpdb->versions[ $version['id'] ]['item_id'] = $id;
		}
	}
}

function issues_item( int $id, array $fields = array() ): array {
	return $fields + array(
		'id'              => $id,
		'parent_id'       => 0,
		'author_id'       => $GLOBALS['issues_user'],
		'title'           => 'The Open Door',
		'status'          => 'publish',
		'publisher'       => 'Example Press',
		'identifier_1'    => '1234-5679',
		'container_title' => '',
		'language_code'   => 'en',
		'tags'            => 'peace, letters',
		'visibility'      => 'public',
		'access_level'    => 'default',
		'is_unlisted'     => 0,
		'lms_mode'        => 0,
		'date_display'    => '',
		'part_detail_1'   => '',
		'part_detail_2'   => '',
		'extra_data'      => null,
	);
}

function issues_version( int $id, array $fields = array() ): array {
	return $fields + array(
		'id'               => $id,
		'item_id'          => 0,
		'author_id'        => $GLOBALS['issues_user'],
		'source_type'      => 'local_file',
		'source_value'     => 'protected-local://example.pdf',
		'readiness_status' => 'ready',
		'is_encrypted'     => 0,
		'source_metadata'  => '',
		'original_filename' => 'example.pdf',
		'file_type'        => 'pdf',
	);
}

$GLOBALS['issues_assertions'] = 0;
function issues_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Issues: {$message}\n" );
		exit( 1 );
	}
	++$GLOBALS['issues_assertions'];
}
function issues_code( $result ): string {
	return is_wp_error( $result ) ? $result->get_error_code() : '';
}
function issues_reset(): array {
	global $wpdb;
	$GLOBALS['issues_user']    = 1;
	$GLOBALS['issues_editors'] = array( 1, 2 );
	$wpdb                      = new Issues_Test_DB();
	$wpdb->items[3]            = issues_item( 3, array( 'extra_data' => '{"bibliography_language_codes":["fr"]}' ) );
	$wpdb->types[3]            = 'periodical';
	$wpdb->categories[3]       = array( '4', '8' );
	$writer                    = new Issues_Test_Writer();
	$service                   = new Free_Library_Issues( $writer );
	return array( $service, $writer, $service->periodical( 3 ) );
}

$key  = 'example-key-000001';
$data = array(
	'date'   => 'April 1931',
	'volume' => '2',
	'number' => '3',
);

// Who learns of the periodical.
list( $service, $writer, $periodical ) = issues_reset();
issues_assert( is_object( $periodical ) && ! is_wp_error( $periodical ), 'an editor reaches the periodical' );
issues_assert( 'issue_periodical_not_found' === issues_code( $service->periodical( 99 ) ), 'no such item' );
$wpdb->items[3]['status'] = 'trash';
issues_assert( 'issue_periodical_not_found' === issues_code( $service->periodical( 3 ) ), 'nothing in the trash' );
$wpdb->items[3]['status']  = 'publish';
$GLOBALS['issues_user']    = 7;
issues_assert( 'issue_periodical_not_found' === issues_code( $service->periodical( 3 ) ), 'somebody who may not edit it learns nothing' );
$wpdb->types[3] = 'book';
issues_assert( 'issue_periodical_not_found' === issues_code( $service->periodical( 3 ) ), 'not even its type' );
$GLOBALS['issues_user'] = 1;
issues_assert( 'issue_parent_not_periodical' === issues_code( $service->periodical( 3 ) ), 'a book takes no issues' );
$wpdb->type_config = '{"allowed_child_types":["periodical-issue"]}';
issues_assert( ! is_wp_error( $service->periodical( 3 ) ), 'a type that allows issues takes them' );
$wpdb->types[3]             = 'periodical';
$wpdb->items[3]['lms_mode'] = 1;
$wpdb->items[3]['extra_data'] = '{"lms_course_id":5,"lms_sync_mode":"projection","lms_entity_type":"course"}';
issues_assert( 'issue_parent_not_periodical' === issues_code( $service->periodical( 3 ) ), 'a course copy takes none' );
$wpdb->fail = 'FROM %i WHERE id';
issues_assert( 'issue_read_failed' === issues_code( $service->periodical( 3 ) ), 'a failed read is not a missing item' );

// What is taken over, and the title.
list( $service, $writer, $periodical ) = issues_reset();
$defaults                              = $service->defaults( $periodical );
issues_assert( 'Example Press' === $defaults['publisher'] && 'The Open Door' === $defaults['container_title'] && '1234-5679' === $defaults['identifier_1'], 'publisher, ISSN and title' );
issues_assert( array( 'fr' ) === $defaults['language_codes'] && array( 'peace', 'letters' ) === $defaults['tags'] && array( 4, 8 ) === $defaults['categories'] && false === $defaults['is_unlisted'], 'languages, tags and categories' );
issues_assert( 'The Open Door, Vol. 2, No. 3' === $service->suggested_title( $periodical, '2', '3' ), 'a suggested title' );
issues_assert( 'The Open Door, Vol. III, Heft 3' === $service->suggested_title( $periodical, 'III', 'Heft 3' ), 'a value with its own word keeps it' );
issues_assert( 'The Open Door, No. 2a' === $service->suggested_title( $periodical, '', '2a' ) && '' === $service->suggested_title( $periodical, '', '' ), 'one or neither' );
$wpdb->type_config = '{"fields":{"part_detail_1":{"parent_label":"Year"},"part_detail_2":{"parent_label":""}}}';
issues_assert( 'The Open Door, Year 2, No. 3' === $service->suggested_title( $periodical, '2', '3' ), 'the words of the type' );

// The same number.
foreach ( array(
	array( 11, '2', 'No. 3', 'Spring 1931', 'publish' ),
	array( 12, 'II', '03', '', 'draft' ),
	array( 13, '2', '3', '1932', 'publish' ),
	array( 14, '2', '3', '1931', 'trash' ),
) as list( $id, $volume, $number, $date, $status ) ) {
	$wpdb->items[ $id ] = issues_item(
		$id,
		array(
			'parent_id'     => 3,
			'part_detail_1' => $volume,
			'part_detail_2' => $number,
			'date_display'  => $date,
			'status'        => $status,
		)
	);
	$wpdb->types[ $id ] = 'periodical-issue';
}
$same = $service->same_number( $periodical, '2', '3', '1931' );
issues_assert( 2 === $same['total'] && array( 11, 12 ) === array_column( $same['issues'], 'id' ), 'same year or no year, drafts counted, trash not, in the order of issues' );
issues_assert( 'https://library.invalid/library/edit-item/12/?step=details' === $same['issues'][1]['edit_url'], 'a way to edit it' );
issues_assert( 3 === $service->same_number( $periodical, '2', '3', '' )['total'], 'without a year asked, volume and number decide' );
issues_assert( 1 === $service->same_number( $periodical, '2', '3', '1931', 11 )['total'] && 0 === $service->same_number( $periodical, '', '', '1931' )['total'], 'one left out; nothing to compare' );
$wpdb->items[12] = array( 'visibility' => 'private', 'author_id' => 999 ) + $wpdb->items[12];
$same            = $service->same_number( $periodical, '2', '3', '1931' );
issues_assert( 2 === $same['total'] && array( 11 ) === array_column( $same['issues'], 'id' ), 'a private issue of somebody else is counted and not named' );
$wpdb->items[12]['author_id'] = $GLOBALS['issues_user'];
issues_assert( array( 11, 12 ) === array_column( $service->same_number( $periodical, '2', '3', '1931' )['issues'], 'id' ), 'the own one is named' );

// Refusals before anything is written.
list( $service, $writer, $periodical ) = issues_reset();
foreach ( array(
	'issue_field_unknown'  => $data + array( 'slug' => 'x' ),
	'issue_date_missing'   => array( 'number' => '3' ),
	'issue_number_missing' => array( 'date' => '1931' ),
	'issue_field_invalid'  => array( 'number' => str_repeat( '1', 51 ) ) + $data,
) as $code => $bad ) {
	issues_assert( issues_code( $service->create( $periodical, $bad, $key ) ) === $code, $code );
}
issues_assert( 'issue_key_invalid' === issues_code( $service->create( $periodical, $data, 'short' ) ), 'a short key' );
$GLOBALS['issues_user'] = 5;
issues_assert( 'issue_forbidden' === issues_code( $service->create( $periodical, $data, $key ) ) && ! $writer->created, 'who may only edit the periodical adds no issue' );
$GLOBALS['issues_user'] = 1;
$writer->refuse = new WP_Error( 'rest_parent_forbidden', 'No.', array( 'status' => 403 ) );
issues_assert( 'rest_parent_forbidden' === issues_code( $service->create( $periodical, $data, $key ) ) && ! $writer->created, 'the writer\'s refusal is passed on' );
$writer->refuse = null;
$wpdb->fail     = 'extra_data LIKE';
issues_assert( 'issue_read_failed' === issues_code( $service->create( $periodical, $data, $key ) ) && ! $writer->created, 'a failed read writes nothing' );
$wpdb->fail = '';

// A dry run, one issue, and the same again.
$dry = $service->create( $periodical, $data + array( 'dry_run' => true ), $key );
issues_assert( true === $dry['dry_run'] && null === $dry['issue']['id'] && 'The Open Door, Vol. 2, No. 3' === $dry['issue']['title'] && ! $writer->created, 'a dry run writes nothing' );
$first = $service->create( $periodical, $data, $key );
issues_assert( true === $first['created'] && 101 === $first['issue']['id'] && 'draft' === $first['issue']['status'] && null === $first['version_id'], 'a draft is made' );
$sent = $writer->created[0];
issues_assert( 3 === $sent['parent_id'] && 'periodical-issue' === $sent['type_slug'] && 'Example Press' === $sent['publisher'] && array( 4, 8 ) === $sent['taxonomies']['free_library_content_category'] && array( 'fr' ) === $sent['extra_data']['bibliography_language_codes'], 'with what is taken over' );
issues_assert( ! str_contains( (string) json_encode( array( $wpdb->items, $wpdb->locks ) ), $key ), 'the key is stored nowhere in plain' );
$again = $service->create( $periodical, $data, $key );
issues_assert( false === $again['created'] && 101 === $again['issue']['id'] && 1 === count( $writer->created ) && ! $writer->updates && 0 === $again['same_number']['total'], 'the same key, the same issue' );
issues_assert( null === $again['taken_over'] && 'Example Press' === $first['taken_over']['publisher'], 'what was taken over is said once: the periodical may have changed since' );
issues_assert( 'issue_key_reused' === issues_code( $service->create( $periodical, array( 'number' => '4' ) + $data, $key ) ), 'another issue needs another key' );
issues_assert( 'issue_number_exists' === issues_code( $service->create( $periodical, $data, 'example-key-000002' ) ), 'the same number is refused' );

$GLOBALS['issues_user'] = 2;
$other                  = $service->create( $periodical, $data + array( 'allow_same_number' => true, 'publisher' => 'Another Press' ), $key );
issues_assert( 1 === count( array_unique( $wpdb->locks ) ), 'two people adding to one periodical wait for each other' );
issues_assert( true === $other['created'] && 102 === $other['issue']['id'] && ! isset( $other['taken_over']['publisher'] ), 'another person\'s key does not meet this one' );
issues_assert( 1 === $other['same_number']['total'], 'and is told of the first' );

// Stopped before and after the item row.
list( $service, $writer, $periodical ) = issues_reset();
$writer->stop                          = 'before';
issues_assert( 'item_persistence_failed' === issues_code( $service->create( $periodical, $data, $key ) ), 'nothing written, the refusal stands' );
$wpdb->versions[50] = issues_version( 50 );
$writer->stop       = 'row';
$failed             = $service->create( $periodical, $data + array( 'version_id' => 50 ), $key );
issues_assert( 'issue_incomplete' === issues_code( $failed ) && 503 === $failed->get_error_data()['status'] && 102 === $failed->get_error_data()['id'], 'half an issue is reported' );
$writer->stop = '';
issues_assert( 'issue_number_exists' === issues_code( $service->create( $periodical, $data, 'example-key-000003' ) ), 'its number is taken, although it has no type yet' );
$with_file = $data + array( 'version_id' => 50 );
$tried     = $service->create( $periodical, $with_file + array( 'dry_run' => true ), $key );
issues_assert( true === $tried['dry_run'] && ! $writer->updates && ! $writer->completed && 0 === $wpdb->versions[50]['item_id'], 'a dry run does not finish it' );
$wpdb->versions[50]['item_id'] = 3;
foreach ( array( true, false ) as $dry_run ) {
	issues_assert( 'rest_forbidden_version_reference' === issues_code( $service->create( $periodical, $with_file + array( 'dry_run' => $dry_run ), $key ) ) && ! $writer->updates, 'a file that another item has taken since is refused, in a dry run too' );
}
$wpdb->versions[50]['item_id'] = 0;
$writer->refuse                = new WP_Error( 'item_parent_dates_failed', 'Failed.', array( 'status' => 500 ) );
issues_assert( 'issue_incomplete' === issues_code( $service->create( $periodical, $with_file, $key ) ) && ! $writer->updates, 'still half while the periodical cannot be brought up to date' );
$writer->refuse = null;
$done           = $service->create( $periodical, $data + array( 'version_id' => 50 ), $key );
issues_assert( false === $done['created'] && 102 === $done['issue']['id'] && 50 === $done['version_id'], 'the second call finds it' );
issues_assert( 'periodical-issue' === $wpdb->types[102] && array( 4, 8 ) === $wpdb->categories[102] && 102 === $wpdb->versions[50]['item_id'] && 2 === count( $writer->created ), 'and finishes it' );
$count = count( $writer->updates );
$service->create( $periodical, $data + array( 'version_id' => 50 ), $key );
issues_assert( count( $writer->updates ) === $count, 'a finished issue is left alone' );

// A language of its own.
list( $service, $writer, $periodical ) = issues_reset();
$polish                                = $service->create( $periodical, $data + array( 'language_code' => 'pl' ), $key );
issues_assert( 'pl' === $writer->created[0]['language_code'] && array( 'pl' ) === $writer->created[0]['extra_data']['bibliography_language_codes'] && ! isset( $polish['taken_over']['language_code'] ) && ! isset( $polish['taken_over']['language_codes'] ), 'the list of languages does not contradict it' );

// Files that may not be taken, by the writer's own checks.
list( $service, $writer, $periodical ) = issues_reset();
$GLOBALS['issues_user']                = 2;
$wpdb->versions[60]                    = issues_version( 60, array( 'item_id' => 3 ) );
$wpdb->versions[62]                    = issues_version( 62, array( 'item_id' => 3, 'source_type' => 'google_drive' ) );
$wpdb->versions[64]                    = issues_version( 64, array( 'readiness_status' => 'trashed' ) );
foreach ( array(
	60 => 'rest_forbidden_version_reference',
	62 => 'rest_forbidden_version_reference',
	64 => 'media_version_trashed',
	65 => 'media_version_not_found',
) as $version => $code ) {
	foreach ( array( true, false ) as $dry_run ) {
		$refused = $service->create( $periodical, $data + array( 'version_id' => $version, 'dry_run' => $dry_run ), $key );
		issues_assert( issues_code( $refused ) === $code && ! $writer->created, "file {$version}: {$code}" );
	}
}

// A full save of the item keeps the record of the command.
$stored = '{"issue_request":{"key":"a","request":"b"},"note":1}';
issues_assert( str_contains( (string) Free_Library_Issues::preserve_request_marker( $stored, '{"note":2}' ), '"key":"a"' ), 'kept when the editor leaves it out' );
issues_assert( '{"note":2}' === Free_Library_Issues::preserve_request_marker( '{}', '{"note":2,"issue_request":{"key":"z"}}' ), 'and not set from outside' );
issues_assert( '{"note":2}' === Free_Library_Issues::preserve_request_marker( null, '{"note":2}' ) && null === Free_Library_Issues::preserve_request_marker( null, null ), 'other data is left as it is' );

echo "Issues passed ({$GLOBALS['issues_assertions']} assertions).\n";
