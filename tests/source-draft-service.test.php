<?php
/**
 * Contract coverage for the drafts made of accepted proposals, and for taking them back.
 *
 * The apply, review and link stores run over the database double. The item and
 * media writers are doubles that write the same tables inside the same
 * transaction.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_data(): array {
		return $this->data;
	}
}
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text, string $domain = '' ): string {
	return $text;
}
function get_current_user_id(): int {
	return $GLOBALS['draft_user'];
}
function wp_set_current_user( int $user ): void {
	$GLOBALS['draft_user'] = $user;
}
function get_userdata( int $user ): object|false {
	return 99 === $user ? false : (object) array( 'ID' => $user );
}
$GLOBALS['draft_options'] = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	if ( 'free_library_source_boundary_schema' === $name ) {
		return array( 'ready' );
	}
	return array_key_exists( $name, $GLOBALS['draft_options'] ) ? $GLOBALS['draft_options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['draft_options'][ $name ] = $value;
	return true;
}
function delete_option( string $name ): bool {
	unset( $GLOBALS['draft_options'][ $name ] );
	return true;
}
function current_time( string $type ): string {
	return '2026-03-04 05:06:07';
}
function wp_slash( string $value ): string {
	return addslashes( $value );
}
function wp_cache_delete( string $key, string $group = '' ): bool {
	return true;
}
function free_library_bump_public_cache_version(): void {
	++$GLOBALS['draft_bumps'];
	if ( $GLOBALS['draft_bump_throws'] ?? false ) {
		throw new RuntimeException( 'cache' );
	}
}
function free_library_normalize_language_code( mixed $code, string $fallback ): string {
	return is_string( $code ) && '' !== $code ? $code : $fallback;
}
function wp_json_encode( mixed $value, int $flags = 0 ): string {
	return json_encode( $value, $flags );
}
/** Names of the tables that the files of a recording are kept in. */
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}
function user_can( int $user, string $capability ): bool {
	return $user > 0 && 'edit_posts' === $capability;
}

require_once __DIR__ . '/fixtures/origins-stand-in.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-review-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-apply-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-link-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-source-draft-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-apply-job-handler.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-local-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-pdf-cover-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-reconciliation-store.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';
require_once __DIR__ . '/fixtures/source-review-world.php';

function proposal_store_assert( mixed $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function proposal_store_same( mixed $expected, mixed $actual, string $message ): void {
	proposal_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

const DRAFT_ACTOR = 7;

/** The item write service, as far as the draft service calls it. */
final class Draft_Writer {
	/** Data of each creation. */
	public array $created = array();
	/** Ids deleted and covers attached. */
	public array $deleted = array();
	public array $covers  = array();
	/** What the next creation or deletion answers instead. */
	public mixed $create_answer = null;
	public mixed $delete_answer = null;
	public mixed $cover_answer  = null;
	/** Whether somebody saves the item right after its cover. */
	public bool $edited_after_cover = false;
	/** Titles whose creation always fails, and how many failing calls were made. */
	public array $bad_titles = array();
	public int $bad_calls    = 0;
	/** Data of each published item, and what a publication answers instead, by item. */
	public array $published       = array();
	public array $publish_answers = array();
	/** What the writer answers although it saved. */
	public ?WP_Error $after_save = null;
	/** Whether the next creation ends the transaction it is in. */
	public bool $ends_transaction = false;
	/** Whose account the writer acts as, and the user seen at each write. */
	public int $expected_user = DRAFT_ACTOR;
	public array $users       = array();

	public function __construct( private Source_Store_Fake_WPDB $db ) {}

	public function create_item_without_provider_folder( array $data ): mixed {
		proposal_store_assert( $this->db->in_transaction, 'the item is written inside the transaction' );
		$this->users['create'][] = get_current_user_id();
		proposal_store_same( $this->expected_user, get_current_user_id(), 'the item is written as the person who decided, or the owner' );
		if ( in_array( $data['title'], $this->bad_titles, true ) ) {
			++$this->bad_calls;
			return new WP_Error( 'item_save_failed', '', array( 'status' => 500 ) );
		}
		if ( $this->create_answer instanceof Throwable ) {
			throw $this->create_answer;
		}
		if ( null !== $this->create_answer ) {
			return $this->create_answer;
		}
		$this->created[] = $data;
		if ( $this->ends_transaction ) {
			$this->db->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		}
		$id              = 1 + (int) $this->db->db->querySingle( 'SELECT COALESCE(MAX(id), 100) FROM wp_free_library_items' );
		$visibility      = (string) ( $data['visibility'] ?? 'public' );
		$unlisted        = ! empty( $data['is_unlisted'] ) ? 1 : 0;
		$access          = (string) ( $data['access_level'] ?? 'default' );
		$activity        = (int) ( $data['post_to_activity'] ?? 0 );
		$author          = get_current_user_id();
		$this->db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, status, language_code, content_revision, date_modified, author_id, visibility, is_unlisted, access_level, post_to_activity) VALUES ({$id}, '" . SQLite3::escapeString( stripslashes( $data['title'] ) ) . "', '{$data['identifier_1']}', '{$data['identifier_2']}', '{$data['status']}', '{$data['language_code']}', 1, '2026-03-04 05:06:07', {$author}, '{$visibility}', {$unlisted}, '{$access}', {$activity})" );
		return $id;
	}

	public function delete_item( int $id ): mixed {
		$this->users['delete'][] = get_current_user_id();
		proposal_store_same( $this->expected_user, get_current_user_id(), 'a draft is deleted as the writer' );
		if ( false === $this->delete_answer || ( $this->delete_answer instanceof WP_Error && empty( $this->delete_answer->data['catalogue_deleted'] ) ) ) {
			++$this->bad_calls;
			return $this->delete_answer;
		}
		$this->deleted[] = $id;
		$this->db->exec( "DELETE FROM wp_free_library_source_link_events WHERE link_id IN (SELECT id FROM wp_free_library_source_links WHERE item_id = {$id})" );
		$this->db->exec( "DELETE FROM wp_free_library_source_links WHERE item_id = {$id}" );
		$this->db->exec( "DELETE FROM wp_free_library_item_versions WHERE item_id = {$id}" );
		$this->db->exec( "DELETE FROM wp_free_library_items WHERE id = {$id}" );
		return $this->delete_answer ?? true;
	}

	public function update_item( int $id, array $data, ?array $context = null ): mixed {
		proposal_store_assert( ! $this->db->in_transaction, 'the cover is attached, and a draft published, outside a transaction' );
		$this->users['update'][] = get_current_user_id();
		proposal_store_same( $this->expected_user, get_current_user_id(), 'a cover and a publication are written as the writer' );
		if ( null === $context ) {
			return $this->publish( $id, $data );
		}
		if ( $this->cover_answer instanceof Throwable ) {
			throw $this->cover_answer;
		}
		if ( null !== $this->cover_answer ) {
			return $this->cover_answer;
		}
		$this->covers[] = array( $id, $data, $context );
		$extra          = SQLite3::escapeString( json_encode( $data['extra_data'] ) );
		$this->db->exec( "UPDATE wp_free_library_items SET thumbnail_path = '{$data['thumbnail_path']}', extra_data = '{$extra}', content_revision = content_revision + 1, date_modified = '2026-03-04 05:06:08' WHERE id = {$id}" );
		if ( $this->edited_after_cover ) {
			$this->db->exec( "UPDATE wp_free_library_items SET content_revision = content_revision + 1 WHERE id = {$id}" );
		}
		return $id;
	}

	/** An ordinary save that changes the status. */
	private function publish( int $id, array $data ): mixed {
		if ( isset( $this->publish_answers[ $id ] ) ) {
			$answer = $this->publish_answers[ $id ];
			if ( $answer instanceof Throwable ) {
				throw $answer;
			}
			return $answer;
		}
		$revision = (int) $this->db->db->querySingle( "SELECT content_revision FROM wp_free_library_items WHERE id = {$id}" );
		proposal_store_same( $revision, $data['expected_revision'], 'a draft is saved at the revision it has' );
		$this->published[ $id ] = $data;
		$this->db->exec( "UPDATE wp_free_library_items SET status = '{$data['status']}', content_revision = content_revision + 1 WHERE id = {$id}" );
		return $this->after_save ?? $id;
	}
}

/** The media service's deletion of versions. */
final class Draft_Media {
	public array $deleted = array();
	public mixed $answer  = true;

	public function __construct( private Source_Store_Fake_WPDB $db ) {}

	public function delete_versions( array $ids, int $item_id ): mixed {
		if ( true !== $this->answer ) {
			return $this->answer;
		}
		$this->deleted[] = array( $item_id, $ids );
		$list            = implode( ', ', $ids );
		$this->db->exec( "DELETE FROM wp_free_library_source_link_events WHERE link_id IN (SELECT id FROM wp_free_library_source_links WHERE item_version_id IN ({$list}))" );
		$this->db->exec( "DELETE FROM wp_free_library_source_links WHERE item_version_id IN ({$list})" );
		$this->db->exec( "DELETE FROM wp_free_library_item_versions WHERE item_id = {$item_id} AND id IN ({$list})" );
		return true;
	}
}

/** A review world with the tables the job writes, and the service over it. */
final class Draft_World {
	public Review_World $review;
	public Source_Store_Fake_WPDB $db;
	public Free_Library_Source_Apply_Store $store;
	public Free_Library_Source_Draft_Service $drafts;
	public Draft_Writer $writer;
	public Draft_Media $media;
	/** Whether the actor still holds the rights, and may edit. */
	public bool $may      = true;
	public bool $may_edit = true;
	/** Owner of the source, and whether they may still own. */
	public int $owner      = 0;
	public bool $may_own   = true;
	public array $may_edit_asked = array();
	/** Items that may not be edited all the same. */
	public array $forbidden = array();
	/** What the cover reader and the preview store answer. */
	public array $cover    = array( 'state' => 'ok', 'bytes' => 'image' );
	public ?string $staged = 'temp/u7-abcdefabcdef-epub-cover.jpg';
	public int $releases   = 0;
	/** Seconds each lock was waited for. */
	public array $waits    = array();
	/** Whether somebody else holds the lock of the item. */
	public bool $busy = false;
	/** A real cover reader, in place of the answers above. */
	public ?object $reader = null;
	/** What the preview store was given. */
	public array $previewed = array();
	/** Cover files thrown away. */
	public array $discarded = array();

	public function __construct() {
		$GLOBALS['draft_user']  = 3;
		$GLOBALS['draft_bumps'] = 0;
		$this->review           = new Review_World();
		$this->db               = $this->review->world->db;
		$GLOBALS['wpdb']        = $this->db;
		foreach ( array( 'description TEXT', 'submission_reason TEXT', 'language_code TEXT', 'content_revision INTEGER DEFAULT 1', 'date_modified TEXT', 'thumbnail_path TEXT', 'og_image_path TEXT', 'extra_data TEXT', 'parent_id INTEGER', 'author_id INTEGER', 'visibility TEXT DEFAULT \'public\'', 'is_unlisted INTEGER DEFAULT 0', 'access_level TEXT DEFAULT \'default\'', 'post_to_activity INTEGER DEFAULT 0' ) as $column ) {
			$this->db->exec( "ALTER TABLE wp_free_library_items ADD COLUMN {$column}" );
		}
		$this->db->exec(
			"DROP TABLE wp_free_library_item_versions; DROP TABLE wp_free_library_source_links;
			CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, author_id INTEGER, file_type TEXT, source_type TEXT, source_value TEXT, source_hash TEXT, is_encrypted INTEGER, original_filename TEXT, language_code TEXT, variant_label TEXT, version_role TEXT, is_primary INTEGER, timeline_group TEXT, readiness_status TEXT, playback_compatible INTEGER, provider_managed INTEGER, date_created TEXT);
			CREATE TABLE wp_free_library_source_links (id INTEGER PRIMARY KEY AUTOINCREMENT, link_uuid TEXT UNIQUE, item_id INTEGER, item_version_id INTEGER UNIQUE, source_id INTEGER, source_object_id INTEGER, link_mode TEXT, link_state TEXT, accepted_observation_revision INTEGER, accepted_size_bytes INTEGER, accepted_etag_fingerprint TEXT, accepted_sample_fingerprint TEXT, accepted_full_hash TEXT, revision INTEGER, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_link_events (id INTEGER PRIMARY KEY AUTOINCREMENT, link_id INTEGER, link_revision INTEGER, event_kind TEXT, from_object_id INTEGER, to_object_id INTEGER, evidence_fingerprint TEXT, reason_code TEXT, scan_id INTEGER, actor_id INTEGER, created_at TEXT)"
		);
		$report       = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
		$verify       = static fn(): array => $report;
		$tick         = 0;
		$this->store  = new Free_Library_Source_Apply_Store(
			$this->db,
			'wp_',
			$verify,
			static function () use ( &$tick ): string {
				return gmdate( 'Y-m-d H:i:s', 1772600000 + ++$tick );
			}
		);
		$this->writer = new Draft_Writer( $this->db );
		$this->media  = new Draft_Media( $this->db );
		$this->drafts = new Free_Library_Source_Draft_Service(
			array(
				'store'     => $this->store,
				'writer'    => $this->writer,
				'media'     => $this->media,
				'links'     => new Free_Library_Source_Link_Store( $this->db, 'wp_', $verify ),
				'matcher'   => $this->review->matcher,
				'covers'    => new class( $this ) {
					public function __construct( private Draft_World $world ) {}
					public function read( array $row ): array {
						return $this->world->reader?->read( $row ) ?? $this->world->cover;
					}
				},
				'may'       => fn( int $actor ): bool => $this->may,
				'owner'     => fn( string $source_uuid ): int => $this->owner,
				'may_own'   => fn( int $owner ): bool => $this->may_own && Free_Library_Source_Owners::may_own( $owner ),
				'may_edit'  => function ( int $actor, int $item ): bool {
					$this->may_edit_asked[] = array( $actor, $item );
					return $this->may_edit && ! in_array( $item, $this->forbidden, true );
				},
				'preview'   => function ( string $bytes ): ?string {
					$this->previewed[] = $bytes;
					return $this->staged;
				},
				'discard'   => function ( array $paths ): void {
					$this->discarded[] = $paths;
				},
				'lock_item' => function ( int $item, int $wait = 5 ): ?callable {
					$this->waits[] = $wait;
					return $this->busy ? null : function (): void {
						++$this->releases;
					};
				},
				'announce'  => true,
			)
		);
		$this->review->publisher = fn( int $actor, int $item ): bool => $this->drafts->publish( $actor, $item );
	}

	/** Put a file and its sample fingerprint, as the analysis leaves them. */
	public function file( int $id, string $locator, ?string $title = null, array $with = array(), array $metadata = array() ): void {
		if ( null !== $title ) {
			$with['metadata'] = $metadata + array(
				'title'   => $title,
				'authors' => array( array( 'name' => "Ann O'Author" ) ),
				'origins' => array( 'title' => 'epub', 'authors' => 'epub' ),
			);
		}
		$this->review->world->file( $id, $locator, $with );
		$sample = md5( "sample {$id}" );
		$this->db->exec( "UPDATE wp_free_library_source_object_analyses SET sample_fingerprint = '{$sample}' WHERE source_object_id = {$id}" );
	}

	/** Accept the row of a title and return its reservation. */
	public function accept( string $title, string $action = 'accept', int $item_id = 0 ): int {
		$row = $this->review->row( $title );
		if ( 'attach' === $action ) {
			$this->review->editable = array( $item_id );
			$result                 = $this->review->review->decide( array( 'schema_version' => 1, 'action' => 'attach', 'actor' => DRAFT_ACTOR, 'item_id' => $item_id, 'rows' => array( Review_World::ref( $row ) ) ) );
		} else {
			$result = $this->review->decide( $action, array( $row ) );
		}
		proposal_store_same( 1, $result['done'] ?? null, "{$title} is accepted" );
		return (int) $this->column( "SELECT r.id FROM wp_free_library_source_apply_reservations r INNER JOIN wp_free_library_source_proposals p ON p.id = r.proposal_id WHERE p.proposal_uuid = '{$row['proposal_id']}'" )[0];
	}

	public function take_back( string $title ): void {
		proposal_store_same( 1, $this->review->decide( 'take_back', array( $this->review->row( $title, 'added' ) ) )['done'], "{$title} is to be taken back" );
	}

	/**
	 * Run the apply job as the runner would: a retry is the same job again, at
	 * most five times; a next slice is a new one.
	 *
	 * @return array{outcome:string,slices:int}
	 */
	public function job(): array {
		$queue   = array( Free_Library_Source_Apply_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1 ) );
		$seconds = 0.0;
		$handler = new Free_Library_Source_Apply_Job_Handler(
			new class() {
				public function read_configuration( array $request ): array {
					return array( 'state' => 'ok', 'source' => array( 'configuration_generation' => 1 ) );
				}
			},
			$this->store,
			fn(): object => $this->drafts,
			static function ( array $command ) use ( &$queue ): array {
				$queue[] = $command;
				return array( 'state' => 'ok', 'reason_code' => 'accepted' );
			},
			// Five seconds pass between two looks at the clock: a few works to a slice.
			static function () use ( &$seconds ): float {
				return $seconds += 5.0;
			}
		);
		$slices  = 0;
		$outcome = 'none';
		while ( $queue ) {
			$command = array_shift( $queue );
			for ( $attempt = 1; $attempt <= 5; ++$attempt ) {
				++$slices;
				$outcome = $handler->handle( array( 'command' => $command ) )['outcome'];
				if ( 'retry' !== $outcome ) {
					break;
				}
			}
		}
		proposal_store_same( 3, get_current_user_id(), 'the job leaves the user as it was' );
		return array(
			'outcome' => $outcome,
			'slices'  => $slices,
		);
	}

	/** Progress of every reservation that has a count or a reason. */
	public function marked(): array {
		return $this->column( "SELECT reservation_state || ' ' || progress FROM wp_free_library_source_apply_reservations WHERE INSTR( progress, '\"attempts\"' ) > 0 OR INSTR( progress, '\"reason\"' ) > 0 ORDER BY id" );
	}

	public function column( string $sql ): array {
		return $this->review->world->column( $sql );
	}

	/** State, item and progress of a reservation, and the state of its proposal. */
	public function reservation( int $id ): array {
		$row = $this->db->db->querySingle( "SELECT r.reservation_state, r.item_id, r.progress, p.proposal_state, p.proposal_kind, p.payload FROM wp_free_library_source_apply_reservations r INNER JOIN wp_free_library_source_proposals p ON p.id = r.proposal_id WHERE r.id = {$id}", true );
		return array(
			'state'    => $row['reservation_state'],
			'item_id'  => (int) $row['item_id'],
			'progress' => json_decode( $row['progress'], true ),
			'proposal' => $row['proposal_state'],
			'kind'     => $row['proposal_kind'],
			'payload'  => json_decode( $row['payload'], true ),
		);
	}

	/** Everything an application writes. */
	public function written(): array {
		return array(
			(int) $this->column( 'SELECT COUNT(*) FROM wp_free_library_items' )[0],
			(int) $this->column( 'SELECT COUNT(*) FROM wp_free_library_item_versions' )[0],
			(int) $this->column( 'SELECT COUNT(*) FROM wp_free_library_source_links' )[0],
			(int) $this->column( 'SELECT COUNT(*) FROM wp_free_library_source_link_events' )[0],
		);
	}

	public function run( int $reservation ): array {
		$outcome = $this->drafts->run( $reservation );
		proposal_store_same( 3, get_current_user_id(), 'the previous user is restored' );
		proposal_store_assert( ! $this->db->in_transaction, 'no transaction is left open' );
		return $outcome;
	}
}

// A new work becomes one draft whose versions read the files where they are.
$world = new Draft_World();
$world->file(
	1,
	'books/a.pdf',
	'A "Tale"',
	array(),
	array()
);
$world->file(
	2,
	'books/a.epub',
	'A "Tale"',
	array(),
	array(
		'isbn'        => array( '9780306406157' ),
		'publisher'   => 'Press',
		'published'   => '2001',
		'language'    => 'pl',
		'description' => 'About it',
		'series'      => 'Saga',
		'series_index' => '2',
		'has_cover'    => true,
		'origins'     => array_fill_keys( array( 'title', 'authors', 'isbn', 'publisher', 'published', 'language', 'description', 'series', 'series_index' ), 'epub' ),
	)
);
$world->file( 3, 'books/a.cbz', 'A "Tale"' );
$world->review->scan();
$id = $world->accept( 'A "Tale"' );
proposal_store_same( 'done', $world->run( $id )['state'], 'the draft is made' );
$data = $world->writer->created[0];
proposal_store_same(
	array( 'A \"Tale\"', 'About it', 'draft', 'public', 'default', 1, '2001', 'pl', 'Press', 'Saga, 2', '9780306406157', '', 'book', array( array( 'name' => "Ann O'Author" ) ) ),
	array( $data['title'], $data['description'], $data['status'], $data['visibility'], $data['access_level'], $data['post_to_activity'], $data['date_display'], $data['language_code'], $data['publisher'], $data['container_title'], $data['identifier_1'], $data['identifier_2'], $data['type_slug'], $data['authors'] ),
	'the draft has the fields of the work, slashed as the writer expects, and no cover'
);
proposal_store_assert( ! isset( $data['thumbnail_path'] ), 'no cover is written with the item' );
$versions = $world->db->db->query( 'SELECT v.*, l.link_uuid, l.source_object_id, l.accepted_sample_fingerprint, l.accepted_size_bytes, l.created_by FROM wp_free_library_item_versions v INNER JOIN wp_free_library_source_links l ON l.item_version_id = v.id ORDER BY v.id' );
$rows     = array();
while ( $row = $versions->fetchArray( SQLITE3_ASSOC ) ) {
	$rows[] = $row;
}
proposal_store_same( array( array( 'a.epub', 'epub', 1, 2 ), array( 'a.pdf', 'pdf', 0, 1 ) ), array_map( static fn( array $row ): array => array( $row['original_filename'], $row['file_type'], $row['is_primary'], $row['source_object_id'] ), $rows ), 'EPUB comes before PDF and is the main file; a format the editor does not take is left out' );
$first = $rows[0];
proposal_store_same(
	array( 101, DRAFT_ACTOR, 'source_object', $first['link_uuid'], hash( 'sha256', 'source_object:' . $first['link_uuid'] ), 'pl', 'main', 'original', 'ready', 0, 0, 0, md5( 'sample 2' ), 100, DRAFT_ACTOR ),
	array( $first['item_id'], $first['author_id'], $first['source_type'], $first['source_value'], $first['source_hash'], $first['language_code'], $first['version_role'], $first['timeline_group'], $first['readiness_status'], $first['is_encrypted'], $first['playback_compatible'], $first['provider_managed'], $first['accepted_sample_fingerprint'], $first['accepted_size_bytes'], $first['created_by'] ),
	'a version is stored as the editor stores it, linked with the evidence of the analysis'
);
$held = $world->reservation( $id );
proposal_store_same( array( 'applied', 101, 'applied', 'done', 2, array( 1, 2 ) ), array( $held['state'], $held['item_id'], $held['proposal'], $held['progress']['cover'], $held['progress']['content_revision'], $held['progress']['version_ids'] ), 'the reservation and the proposal are applied, the cover attached and the revision it left kept' );
proposal_store_assert( 1 === $GLOBALS['draft_bumps'], 'caches are told after the commit' );
list( $item_id, $written, $context ) = $world->writer->covers[0];
$main = (array) $world->db->db->querySingle( 'SELECT * FROM wp_free_library_item_versions WHERE id = 1', true );
proposal_store_same( array( 101, 'item_pdf_cover', 1, Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( 101, 1, $main ), $world->staged, 1 ), array( $item_id, $context['operation'], $context['version_id'], $context['source_fingerprint'], $written['thumbnail_path'], $written['expected_revision'] ), 'the cover is attached by the narrow update' );
proposal_store_same( 'skipped', $world->run( $id )['state'], 'nothing more waits' );

// A failure after any write leaves no item, version or link.
for ( $after = 0; ; $after++ ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.epub', 'Tale' );
	$world->file( 2, 'books/a.pdf', 'Tale' );
	$world->review->scan();
	$id                    = $world->accept( 'Tale' );
	$world->db->fail_after = $after;
	$outcome               = $world->run( $id );
	$world->db->fail_after = -1;
	if ( 'done' === $outcome['state'] ) {
		break;
	}
	proposal_store_same( 'retry', $outcome['state'], "a database failure after write {$after} is tried again" );
	proposal_store_same( array( array( 0, 0, 0, 0 ), 'reserved', 'accepted' ), array( $world->written(), $world->reservation( $id )['state'], $world->reservation( $id )['proposal'] ), "nothing is left after write {$after} fails" );
	proposal_store_same( 'done', $world->run( $id )['state'], 'the next slice makes the draft' );
}
// Two versions of four writes each, the reservation and the proposal.
proposal_store_assert( 10 === $after, "every write of the transaction was failed in turn ({$after})" );

$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Tale' );
$world->review->scan();
$id                     = $world->accept( 'Tale' );
$world->db->fail_commit = true;
proposal_store_same( 'retry', $world->run( $id )['state'], 'a failed commit is tried again' );
proposal_store_same( array( 0, 0, 0, 0 ), $world->written(), 'and leaves nothing' );
foreach ( array( 'an exception' => new RuntimeException( 'x' ), 'a database failure' => new WP_Error( 'item_save_failed', '', array( 'status' => 500 ) ) ) as $label => $answer ) {
	$world->writer->create_answer = $answer;
	proposal_store_same( 'retry', $world->run( $id )['state'], "{$label} of the item write is tried again" );
	proposal_store_same( 'reserved', $world->reservation( $id )['state'], 'the work is not returned' );
}
$world->writer->create_answer = new WP_Error( 'rest_invalid', '', array( 'status' => 400 ) );
proposal_store_same( 'done', $world->run( $id )['state'], 'a refusal settles the work' );
proposal_store_same( array( 'returned', 'open', array( 'reason' => 'refused' ), array( 0, 0, 0, 0 ) ), array( $world->reservation( $id )['state'], $world->reservation( $id )['proposal'], $world->reservation( $id )['progress'], $world->written() ), 'a refused work goes back to the list' );
$world->writer->create_answer = null;
proposal_store_same( $id, $world->accept( 'Tale' ), 'accepted again, it reuses its row' );
$world->run( $id );
proposal_store_same( 'applied', $world->reservation( $id )['state'], 'and is made' );

// An item write that ends the transaction is noticed before anything else is written.
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Tale' );
$world->review->scan();
$id                              = $world->accept( 'Tale' );
$world->writer->ends_transaction = true;
proposal_store_same( 'retry', $world->run( $id )['state'], 'a transaction that was ended is not committed' );
proposal_store_same( array( 0, 0, 'reserved', 'accepted' ), array( $world->written()[1], $world->written()[2], $world->reservation( $id )['state'], $world->reservation( $id )['proposal'] ), 'no version, link or state is written after it' );

// Files that changed, or are linked meanwhile, send the work back to be grouped again.
foreach ( array(
	'a new revision' => 'UPDATE wp_free_library_source_objects SET observation_revision = 2',
	'a missing file' => "UPDATE wp_free_library_source_objects SET observation_state = 'missing'",
	'a linked file'  => "INSERT INTO wp_free_library_source_links (item_version_id, source_object_id) VALUES (900, 1)",
	'a file of another size, analysed already' => 'UPDATE wp_free_library_source_object_analyses SET size_bytes = size_bytes + 1',
) as $label => $change ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.epub', 'Tale' );
	$world->review->scan();
	$id = $world->accept( 'Tale' );
	$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
	$world->db->exec( $change );
	$world->run( $id );
	proposal_store_same( array( 'returned', 'open', 'files_changed', 0, array( 1 ) ), array( $world->reservation( $id )['state'], $world->reservation( $id )['proposal'], $world->reservation( $id )['progress']['reason'], count( $world->writer->created ), $world->column( 'SELECT needs_grouping FROM wp_free_library_source_object_analyses' ) ), "{$label} returns the work and flags its folder" );
}

// Who may no longer create items gets every work back.
foreach ( array( 'no right' => false, 'no account' => true ) as $label => $deleted ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.epub', 'Tale' );
	$world->review->scan();
	$id         = $world->accept( 'Tale' );
	$world->may = $deleted;
	if ( $deleted ) {
		$world->db->exec( 'UPDATE wp_free_library_source_apply_reservations SET actor_id = 99' );
	}
	$world->run( $id );
	proposal_store_same( array( 'returned', 'actor', 0 ), array( $world->reservation( $id )['state'], $world->reservation( $id )['progress']['reason'], count( $world->writer->created ) ), "{$label}: the work is returned" );
}

// Only a format the editor takes makes a draft.
$world = new Draft_World();
$world->file( 1, 'books/a.cbz', 'Tale' );
$world->review->scan();
proposal_store_same( array( 0, 1 ), array( $world->review->list( 'to_review' )['total'], $world->review->list( 'other_format' )['total'] ), 'a work with only a comic waits in another format' );
proposal_store_same( 'Tale', $world->review->row( 'Tale', 'other_format' )['payload']['fields']['title'], 'and is listed there' );
$id = $world->accept( 'Tale' );
$world->run( $id );
proposal_store_same( 'no_usable_file', $world->reservation( $id )['progress']['reason'], 'a work without a usable file is returned' );
proposal_store_same( 'no_usable_file', $world->review->row( 'Tale' )['reservation']['progress']['reason'] ?? null, 'the list says why' );
$world->review->edit( $world->review->row( 'Tale' ), array( 'title' => 'Another Tale' ) );
proposal_store_same( array(), $world->review->row( 'Another Tale' )['reservation']['progress'], 'until the work is changed' );

// One book in two folders makes one draft.
$world    = new Draft_World();
$numbered = array( 'isbn' => array( '9780306406157' ), 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'isbn' => 'epub' ) );
$world->file( 1, 'books/a.epub', 'One Copy', array(), $numbered );
$world->file( 2, 'other/b.pdf', 'Other Copy', array(), $numbered );
$world->review->scan();
$one = $world->accept( 'One Copy' );
$two = $world->accept( 'Other Copy' );
$world->run( $one );
$world->run( $two );
$held = $world->reservation( $two );
proposal_store_same( array( 1, 'returned', 'known_now', 'open', 'known_work', array( array( 'item_id' => 101, 'reason' => 'isbn' ) ) ), array( count( $world->writer->created ), $held['state'], $held['progress']['reason'], $held['proposal'], $held['kind'], $held['payload']['matches'] ), 'the second is returned as a work the catalogue has' );
// Accepted by name as a known work, it is made.
$two = $world->accept( 'Other Copy' );
$world->run( $two );
proposal_store_same( 2, count( $world->writer->created ), 'a known work is made when it is named' );
// Known by a draft that is taken back, a work is new again; one that is known by another item too stays known.
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'One Copy', array(), $numbered );
$world->file( 2, 'other/b.pdf', 'Other Copy', array(), $numbered );
$world->file( 3, 'third/c.pdf', 'Third Copy', array(), $numbered );
$world->review->scan();
$one   = $world->accept( 'One Copy' );
$two   = $world->accept( 'Other Copy' );
$three = $world->accept( 'Third Copy' );
array_map( array( $world, 'run' ), array( $one, $two, $three ) );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = REPLACE(payload, '\"matches\":[{', '\"matches\":[{\"item_id\":50,\"reason\":\"isbn\"},{') WHERE id = (SELECT proposal_id FROM wp_free_library_source_apply_reservations WHERE id = {$three})" );
$world->take_back( 'One Copy' );
proposal_store_same( 'done', $world->run( $one )['state'], 'the draft both were known by is taken back' );
$freed = $world->reservation( $two );
$kept  = $world->reservation( $three );
proposal_store_same( array( 'open', 'new_work', array(), array() ), array( $freed['proposal'], $freed['kind'], $freed['payload']['matches'], $world->review->row( 'Other Copy' )['reservation']['progress'] ), 'what was known by it alone is new again, without the reason' );
proposal_store_same( array( 'known_work', array( array( 'item_id' => 50, 'reason' => 'isbn' ) ) ), array( $kept['kind'], $kept['payload']['matches'] ), 'what another item is known by stays known' );

// The person's correction is what is matched and written; a title alone is no match.
$world = new Draft_World();
$world->db->exec( "INSERT INTO wp_free_library_items (id, title) VALUES (50, 'Shared Title')" );
$world->file( 1, 'books/a.epub', 'Before' );
$world->review->scan();
$world->review->edit( $world->review->row( 'Before' ), array( 'title' => 'Shared Title', 'item_type' => 'article', 'doi' => '10.1000/x', 'isbn' => '9780306406157' ) );
$id = $world->accept( 'Shared Title' );
$world->run( $id );
proposal_store_same( array( 'applied', 'Shared Title', 'article', '10.1000/x', '9780306406157' ), array( $world->reservation( $id )['state'], $world->writer->created[0]['title'], $world->writer->created[0]['type_slug'], $world->writer->created[0]['identifier_2'], $world->writer->created[0]['identifier_1'] ), 'the corrected fields make the draft' );
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Paper', array(), array( 'doi' => '10.1000/y', 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'doi' => 'epub' ) ) );
$world->review->scan();
$world->run( $world->accept( 'Paper' ) );
proposal_store_same( 'article', $world->writer->created[0]['type_slug'], 'a work with a DOI is an article' );
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Entry', array(), array( 'doi' => '10.1000/' . str_repeat( 'x', 43 ), 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'doi' => 'epub' ) ) );
$world->review->scan();
$world->run( $world->accept( 'Entry' ) );
proposal_store_same( array( 'article', '' ), array( $world->writer->created[0]['type_slug'], $world->writer->created[0]['identifier_2'] ), 'a DOI that does not fit is left out, and still makes an article' );

// Contributors follow the authors with their role, tags go along, and an edited volume needs no look.
$world = new Draft_World();
$world->file(
	1,
	'books/a.epub',
	'Essays',
	array(),
	array(
		'authors'      => array(),
		'contributors' => array( array( 'name' => 'Eda Editor', 'role' => 'editor' ) ),
		'tags'         => array( 'Peace', 'War' ),
		'origins'      => array( 'title' => 'opf', 'authors' => 'opf', 'contributors' => 'opf', 'tags' => 'opf' ),
	)
);
$world->file(
	2,
	'books/b.epub',
	'Tale',
	array(),
	array(
		'contributors' => array( array( 'name' => 'Tom Turner', 'role' => 'translator' ) ),
		'origins'      => array( 'title' => 'opf', 'authors' => 'opf', 'contributors' => 'opf' ),
	)
);
$world->file( 3, 'books/c.epub', 'Rendered', array(), array( 'authors' => array(), 'contributors' => array( array( 'name' => 'Tom Turner', 'role' => 'translator' ) ), 'origins' => array( 'title' => 'opf', 'authors' => 'opf', 'contributors' => 'opf' ) ) );
$world->review->scan();
proposal_store_same( array( false, false, true ), array_map( static fn( string $title ): bool => $world->review->row( $title )['payload']['needs_check'], array( 'Essays', 'Tale', 'Rendered' ) ), 'an editor stands for the missing author, a translator does not' );
$world->run( $world->accept( 'Essays' ) );
$world->run( $world->accept( 'Tale' ) );
proposal_store_same( array( array( array( 'name' => 'Eda Editor', 'role' => 'editor' ) ), array( 'Peace', 'War' ) ), array( $world->writer->created[0]['authors'], $world->writer->created[0]['tags'] ), 'an editor is credited as one, and the tags are written' );
proposal_store_same( array( array( array( 'name' => "Ann O'Author" ), array( 'name' => 'Tom Turner', 'role' => 'translator' ) ), false ), array( $world->writer->created[1]['authors'], isset( $world->writer->created[1]['tags'] ) ), 'contributors come after the authors' );

// A folder of audio files becomes one item that shows one version; the others are its parts.
$track    = static function ( Draft_World $world, int $id, string $name, int $number, array $more = array(), string $folder = 'books/Walk' ): void {
	$format = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	$world->file( $id, "{$folder}/{$name}", 'unused', array( 'format' => $format ), $more + array( 'album' => 'The Long Walk', 'name' => "Chapter {$number}", 'track' => $number, 'duration' => 60.5, 'authors' => array( array( 'name' => 'Ann Author' ) ), 'origins' => array( 'authors' => 'audio' ) ) );
	$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET full_hash = sample_fingerprint WHERE source_object_id = {$id}" );
};
$versions = static fn( Draft_World $world ): array => $world->column( 'SELECT id || " " || original_filename || " " || readiness_status || " " || is_primary FROM wp_free_library_item_versions ORDER BY id' );
$parts    = static fn( Draft_World $world ): array => $world->column( 'SELECT recording_id || ">" || version_id || " " || title || " " || duration || " " || COALESCE(chapters, "-") FROM wp_free_library_recording_parts ORDER BY recording_id, position' );
$world    = new Draft_World();
$track( $world, 1, 'b.opus', 1 );
$track( $world, 2, 'a.opus', 2, array( 'chapters' => array( array( 'start' => 0.0, 'title' => 'Żółw' ), array( 'start' => 30.0, 'title' => 'Two' ) ) ) );
$track( $world, 3, 'c.opus', 4 );
$world->review->scan();
$id = $world->accept( 'The Long Walk' );
for ( $after = 0; ; $after++ ) {
	$world->db->fail_after = $after;
	$outcome               = $world->run( $id );
	$world->db->fail_after = -1;
	if ( 'done' === $outcome['state'] ) {
		break;
	}
	proposal_store_same( array( array( 0, 0, 0, 0 ), array() ), array( $world->written(), $parts( $world ) ), "a failure after write {$after} leaves nothing of a recording" );
	$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = json_remove(progress, '$.attempts')" );
}
proposal_store_same( array( 'audiobook', 'The Long Walk' ), array( $world->writer->created[0]['type_slug'], $world->writer->created[0]['title'] ), 'it is an audiobook' );
proposal_store_same( array( '1 b.opus ready 1', '2 a.opus part 0', '3 c.opus part 0' ), $versions( $world ), 'the item shows the first file, in the order of the tracks' );
proposal_store_same( array( '1>1 Chapter 1 60.5 -', '1>2 Chapter 2 60.5 [{"start":0,"title":"Żółw"},{"start":30,"title":"Two"}]', '1>3 Chapter 4 60.5 -' ), $parts( $world ), 'each part has its place, name, length and chapters' );
proposal_store_same( array( 1, 2, 3 ), $world->reservation( $id )['progress']['version_ids'], 'the record names them all, for taking them back' );
proposal_store_assert( ! isset( array_column( Free_Library_Origins::$files, 1 )[ count( Free_Library_Origins::$files ) - 1 ]['content_hash'] ), 'no hash is recorded that nobody made' );

// A file that comes later finds its place, and one without a length has none.
$track( $world, 4, 'd.opus', 3 );
$track( $world, 5, 'e.opus', 5, array( 'duration' => null ) );
$world->review->scan();
$next = $world->accept( 'The Long Walk' );
$world->run( $next );
proposal_store_same( array( 'applied', array( 4 ) ), array( $world->reservation( $next )['state'], $world->reservation( $next )['progress']['version_ids'] ), 'the later file is added to the item' );
proposal_store_same( array( '1>1', '1>2', '1>4', '1>3' ), array_map( static fn( string $row ): string => strtok( $row, ' ' ), $parts( $world ) ), 'between the others' );
proposal_store_same( array( '1 b.opus ready 1', '4 d.opus part 0' ), array_values( array_intersect( array( '1 b.opus ready 1', '4 d.opus part 0' ), $versions( $world ) ) ), 'the item shows the version it had' );

// A file that could not be read lately, and one that an editor renamed, keep what is known of them when another comes.
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET state = 'failed', format = NULL, metadata = NULL WHERE source_object_id = 2" );
$world->db->exec( "UPDATE wp_free_library_item_versions SET original_filename = 'Walk, all of it.opus' WHERE id = 1" );
$track( $world, 6, 'f.opus', 6 );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
proposal_store_same( array( '1>1 Chapter 1 60.5 -', '1>2 Chapter 2 60.5 [{"start":0,"title":"Żółw"},{"start":30,"title":"Two"}]', '1>4 Chapter 3 60.5 -', '1>3 Chapter 4 60.5 -', '1>5 Chapter 6 60.5 -' ), $parts( $world ), 'none of the files is lost, and what was there keeps its order, which the names alone would not give' );
proposal_store_same( array( '1 Walk, all of it.opus ready 1' ), array_values( preg_grep( '/ ready /', $versions( $world ) ) ), 'the item shows one version still' );

// The file without a length was left out. Once it can be read it is offered for the same item, and takes its place.
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = json_set(metadata, '$.duration', 61.5), needs_grouping = 1 WHERE source_object_id = 5" );
// Meanwhile one file moved to another folder, and one lies in the Library and became another recording at its source.
$world->db->exec( "UPDATE wp_free_library_source_objects SET locator_ref = 'books/Elsewhere/c.opus' WHERE id = 3" );
$world->db->exec( "UPDATE wp_free_library_source_links SET link_mode = 'copied' WHERE item_version_id = 4" );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = json_set(metadata, '$.duration', 600, '$.name', 'Another') WHERE source_object_id = 4" );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
proposal_store_same( array( '1>1 Chapter 1 60.5', '1>2 Chapter 2 60.5', '1>4 Chapter 3 60.5', '1>3 Chapter 4 60.5', '1>5 Chapter 6 60.5', '1>6 Chapter 5 61.5' ), array_map( static fn( string $row ): string => implode( ' ', array_slice( explode( ' ', $row ), 0, 4 ) ), $parts( $world ) ), 'a file that moved stays in its recording, and a copy keeps the length it has' );
proposal_store_same( array( 1, 5 ), array( count( preg_grep( '/ ready /', $versions( $world ) ) ), count( preg_grep( '/ part /', $versions( $world ) ) ) ), 'and all are heard as one' );

// The same when the files that the item has all lie in another folder by then.
$world = new Draft_World();
$track( $world, 1, 'a.opus', 1 );
$track( $world, 2, 'b.opus', 2, array( 'duration' => null ) );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 1" );
$track( $world, 3, 'a.opus', 1, array(), 'books/Elsewhere' );
$world->db->exec( 'UPDATE wp_free_library_source_links SET source_object_id = 3 WHERE source_object_id = 1' );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = json_set(metadata, '$.duration', 61.5), needs_grouping = 1 WHERE source_object_id = 2" );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
proposal_store_same( array( 1, array( '1 101', '2 101' ) ), array( count( $world->writer->created ), $world->column( 'SELECT id || " " || item_id FROM wp_free_library_item_versions ORDER BY id' ) ), 'it comes to the item that it was left out of, and makes none of its own' );

// Two works that gave one item its files: the first is not taken back while the second would go with it.
$world = new Draft_World();
$track( $world, 1, 'a.opus', 1 );
$world->review->scan();
$first = $world->accept( 'The Long Walk' );
$world->run( $first );
$track( $world, 2, 'b.opus', 2 );
$world->review->scan();
$second = $world->accept( 'The Long Walk' );
$world->run( $second );
$item = (int) $world->reservation( $first )['item_id'];
// As though the first had been added to an item that was there.
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = json_set(progress, '$.target_item_id', {$item}) WHERE id = {$first}" );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET reservation_state = 'withdrawing' WHERE id = {$first}" );
$world->run( $first );
proposal_store_same( array( 'applied', 'touched', array(), 2 ), array( $world->reservation( $first )['state'], $world->reservation( $first )['progress']['reason'] ?? null, $world->media->deleted, count( $parts( $world ) ) ), 'a recording that another work added to is left alone' );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET reservation_state = 'withdrawing' WHERE id = {$second}" );
$world->run( $second );
proposal_store_same( 1, count( $world->media->deleted ), 'what the other work added can be taken back' );

// A Library that has done away with the type keeps it as a book.
$world = new Draft_World();
$world->db->exec( 'DELETE FROM wp_free_library_terms' );
$track( $world, 1, 'b.opus', 1 );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
proposal_store_same( 'book', $world->writer->created[0]['type_slug'], 'a type that is gone is not asked for' );

// An e-book beside a recording of one file: both are shown, and the length is kept.
$world = new Draft_World();
$world->file( 1, 'books/Walk/book.epub', 'The Long Walk' );
$track( $world, 2, 'walk.m4b', 1, array( 'name' => 'The Long Walk' ) );
$world->review->scan();
$world->run( $world->accept( 'The Long Walk' ) );
proposal_store_same( array( array( '1 book.epub ready 1', '2 walk.m4b ready 0' ), array( '2>2 The Long Walk 60.5 -' ), 'book' ), array( $versions( $world ), $parts( $world ), $world->writer->created[0]['type_slug'] ), 'a book that one can read and hear' );

// A recording whose source was removed takes its files again, each by its name.
$world = new Draft_World();
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
foreach ( array( 5 => array( 'b.opus', 'ready' ), 6 => array( 'a.opus', 'part' ), 7 => array( 'gone.opus', 'part' ) ) as $version => list( $name, $state ) ) {
	$world->db->exec( "INSERT INTO wp_free_library_item_versions (id, item_id, file_type, source_type, source_value, source_hash, original_filename, version_role, is_primary, readiness_status) VALUES ({$version}, 50, 'opus', 'source_object', 'old {$version}', 'hash {$version}', '{$name}', 'main', 0, '{$state}')" );
	$world->db->exec( "INSERT INTO wp_free_library_recording_parts (recording_id, version_id, position, duration, title) VALUES (5, {$version}, {$version}, 1, 'old')" );
}
$track( $world, 1, 'b.opus', 1 );
$track( $world, 2, 'a.opus', 2 );
$track( $world, 3, 'new.opus', 3 );
$world->review->scan();
$id = $world->accept( 'The Long Walk', 'attach', 50 );
$world->run( $id );
proposal_store_same( array( array( 5, 6 ), array( 8 ) ), array( array_column( $world->reservation( $id )['progress']['taken'], 'id' ), $world->reservation( $id )['progress']['version_ids'] ), 'the files take their old places; another is added and not put in the place of a part' );
proposal_store_same( array( '5>5 Chapter 1 60.5 -', '5>6 Chapter 2 60.5 -', '5>8 Chapter 3 60.5 -' ), $parts( $world ), 'the recording is the same and has the files that are there' );

// Attaching adds versions and changes nothing else.
$world = new Draft_World();
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
$world->db->exec( "INSERT INTO wp_free_library_item_versions (id, item_id, version_role, is_primary) VALUES (5, 50, 'main', 1)" );
$world->file( 1, 'books/a.epub', 'Tale' );
$world->review->scan();
$id = $world->accept( 'Tale', 'attach', 50 );
$world->may_edit = false;
$world->run( $id );
proposal_store_same( array( 'refused', 1 ), array( $world->reservation( $id )['progress']['reason'], $world->written()[1] ), 'the right to edit is judged again' );
$world->may_edit = true;
$id              = $world->accept( 'Tale', 'attach', 50 );
$world->run( $id );
$held = $world->reservation( $id );
proposal_store_same( array( 'applied', 50, 50, 'none', 0, 1 ), array( $held['state'], $held['item_id'], $held['progress']['target_item_id'], $held['progress']['cover'], count( $world->writer->created ), $world->releases - 1 ), 'the files are added to the item under its lock' );
proposal_store_same( array( 0, 'de' ), array( (int) $world->column( 'SELECT is_primary FROM wp_free_library_item_versions WHERE id = 6' )[0], $world->column( 'SELECT language_code FROM wp_free_library_item_versions WHERE id = 6' )[0] ), 'an item that has a main file keeps it' );
$world->take_back( 'Tale' );
$world->media->answer = new WP_Error( 'library_version_in_use', '', array( 'status' => 423 ) );
proposal_store_same( 'retry', $world->run( $id )['state'], 'a busy file is tried again' );
$world->media->answer = true;
$world->run( $id );
proposal_store_same( array( array( array( 50, array( 6 ) ) ), array(), array( 1, 1, 0, 0 ), 'returned', 'open' ), array( $world->media->deleted, $world->writer->deleted, $world->written(), $world->reservation( $id )['state'], $world->reservation( $id )['proposal'] ), 'taking back removes only the versions that were added' );

$world = new Draft_World();
$world->db->exec( "INSERT INTO wp_free_library_items (id, title) VALUES (50, 'Held')" );
$world->file( 1, 'books/a.epub', 'Tale' );
$world->review->scan();
$id = $world->accept( 'Tale', 'attach', 50 );
$world->db->exec( 'DELETE FROM wp_free_library_items' );
$world->run( $id );
proposal_store_same( 'refused', $world->reservation( $id )['progress']['reason'], 'an item that is gone takes no files' );

// A file of an item whose source was removed takes its old place again.
const OLD_LINK = '00000000-0000-4000-8000-0000000000';
$removed       = static function ( array $versions ): Draft_World {
	$world = new Draft_World();
	$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
	foreach ( $versions as $id => list( $type, $name, $role, $state ) ) {
		$old = OLD_LINK . sprintf( '%02d', $id );
		$world->db->exec( "INSERT INTO wp_free_library_item_versions (id, item_id, file_type, source_type, source_value, source_hash, original_filename, version_role, is_primary, readiness_status) VALUES ({$id}, 50, '{$type}', 'source_object', '{$old}', 'hash {$id}', '{$name}', '{$role}', 0, '{$state}')" );
	}
	return $world;
};
$cells         = static function ( Draft_World $world, int $id ): array {
	return array_values( $world->db->db->querySingle( "SELECT source_value, source_hash, original_filename, is_primary, variant_label FROM wp_free_library_item_versions WHERE id = {$id}", true ) );
};
$attach        = static function ( Draft_World $world, array $files ): int {
	foreach ( $files as $index => $file ) {
		$world->file( $index + 1, "books/{$file}", 'Tale' );
	}
	$world->review->scan();
	return $world->accept( 'Tale', 'attach', 50 );
};

$world = $removed(
	array(
		5 => array( 'EPUB', 'other.epub', 'main', 'ready' ),
		6 => array( 'epub', 'a.epub', 'main', 'ready' ),
		7 => array( 'pdf', 'a.pdf', 'translated_document', 'ready' ),
		8 => array( 'pdf', 'a.pdf', 'main', 'trashed' ),
	)
);
$id    = $attach( $world, array( 'a.epub', 'a.pdf' ) );
for ( $after = 0; ; $after++ ) {
	$world->db->fail_after = $after;
	$outcome               = $world->run( $id );
	$world->db->fail_after = -1;
	if ( 'done' === $outcome['state'] ) {
		break;
	}
	proposal_store_same( array( 4, 0, 'hash 6' ), array( $world->written()[1], $world->written()[2], $cells( $world, 6 )[1] ), "a failure after write {$after} leaves the item as it was" );
	$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = json_remove(progress, '$.attempts')" );
}
$held = $world->reservation( $id );
$link = $world->column( 'SELECT link_uuid FROM wp_free_library_source_links WHERE item_version_id = 6' )[0];
proposal_store_same( array( $link, hash( 'sha256', 'source_object:' . $link ), 'a.epub', 0, null ), $cells( $world, 6 ), 'the version of the same name and format gets the new link, and keeps its place' );
proposal_store_same( array( 6 ), array_column( $held['progress']['taken'], 'id' ), 'the record says which was taken over' );
proposal_store_same( array( 1, 5, 2 ), array( count( $held['progress']['version_ids'] ), $world->written()[1], $world->written()[2] ), 'a format whose old versions are trashed or not main is added' );

$lost = new Free_Library_Source_Reconciliation_Store(
	$world->db,
	'wp_',
	static fn(): array => array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() )
);
$page = $lost->unlinked_page( 1, 10 );
proposal_store_same( array( 2, array( 5, 7 ), OLD_LINK . '05', 'other.epub' ), array( $page['total'], array_column( $page['rows'], 'version_id' ), $page['rows'][0]['link_uuid'], $page['rows'][0]['file'] ), 'versions without a link are listed, but none in the trash' );
proposal_store_same( array( 1, array( 7 ) ), array( $lost->unlinked_items()['items'], array_column( $lost->unlinked_page( 2, 1 )['rows'], 'version_id' ) ), 'items are counted once, and the list has pages' );

$world->take_back( 'Tale' );
$world->db->fail_write = 'SET source_value';
proposal_store_same( 'retry', $world->run( $id )['state'], 'a link that cannot be given back is tried again' );
proposal_store_same( $link, $world->column( 'SELECT link_uuid FROM wp_free_library_source_links WHERE item_version_id = 6' )[0], 'and nothing of the step is left' );
proposal_store_same( 'done', $world->run( $id )['state'], 'the next run finishes' );
proposal_store_same( array( OLD_LINK . '06', 'hash 6', 'a.epub', 0, null ), $cells( $world, 6 ), 'the version is as it was' );
proposal_store_same( array( 4, 0, 'returned', 'open' ), array( $world->written()[1], $world->written()[2], $world->reservation( $id )['state'], $world->reservation( $id )['proposal'] ), 'it stays; the added version and both links are gone' );

// A file of another name takes what is left of its format.
$world = $removed( array( 5 => array( 'epub', 'z.epub', 'main', 'ready' ) ) );
$id    = $attach( $world, array( 'a.epub' ) );
$world->run( $id );
proposal_store_same( array( 'a.epub', array( 5 ), array() ), array( $cells( $world, 5 )[2], array_column( $world->reservation( $id )['progress']['taken'], 'id' ), $world->reservation( $id )['progress']['version_ids'] ), 'nothing is added' );

// A version that has been given something else since is not taken back.
$world->db->exec( "UPDATE wp_free_library_item_versions SET source_value = 'elsewhere' WHERE id = 5" );
$world->take_back( 'Tale' );
$world->run( $id );
proposal_store_same( array( 'elsewhere', 1, 'returned' ), array( $cells( $world, 5 )[0], $world->written()[1], $world->reservation( $id )['state'] ), 'only what is as the job left it is undone' );

// An untouched draft is deleted; anything else is left alone.
$made = static function ( array $cover = array( 'state' => 'none' ) ): array {
	$world        = new Draft_World();
	$world->cover = $cover;
	$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
	$world->review->scan();
	$id = $world->accept( 'Tale' );
	$world->run( $id );
	$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
	$world->take_back( 'Tale' );
	return array( $world, $id );
};
list( $world, $id ) = $made();
proposal_store_same( 'done', $world->run( $id )['state'], 'the draft is taken back' );
proposal_store_same( array( array( 101 ), array( 0, 0, 0, 0 ), 'returned', 'open', array(), array( 1 ) ), array( $world->writer->deleted, $world->written(), $world->reservation( $id )['state'], $world->reservation( $id )['proposal'], $world->reservation( $id )['progress'], $world->column( 'SELECT needs_grouping FROM wp_free_library_source_object_analyses' ) ), 'the draft is deleted, the work open and its folder flagged' );
proposal_store_same( array( 'skipped', array( 101 ) ), array( $world->run( $id )['state'], $world->writer->deleted ), 'running it twice does nothing' );

foreach ( array(
	'an edited draft'     => 'UPDATE wp_free_library_items SET content_revision = 2',
	'one edited after its cover sizes were made' => "UPDATE wp_free_library_items SET content_revision = 3, extra_data = '{\"cover_derivatives\":{\"status\":\"ready\",\"item_revision\":2}}'",
	'one edited before they were made' => "UPDATE wp_free_library_items SET content_revision = 3, extra_data = '{\"cover_derivatives\":{\"status\":\"ready\",\"item_revision\":3}}'",
	'one edited with a cover it had' => "UPDATE wp_free_library_items SET content_revision = 2, extra_data = '{\"cover_derivatives\":{\"status\":\"ready\",\"item_revision\":1}}'",
	'a published item'    => "UPDATE wp_free_library_items SET status = 'publish'",
	'a file added by hand' => 'INSERT INTO wp_free_library_item_versions (id, item_id) VALUES (77, 101)',
	'a part under it'     => 'INSERT INTO wp_free_library_items (id, parent_id) VALUES (200, 101)',
	'a file copied into the Library' => "UPDATE wp_free_library_source_links SET link_mode = 'copied'",
) as $label => $change ) {
	list( $world, $id ) = $made();
	$world->db->exec( $change );
	$world->run( $id );
	proposal_store_same( array( array(), 'applied', 'applied', 'touched' ), array( $world->writer->deleted, $world->reservation( $id )['state'], $world->reservation( $id )['proposal'], $world->reservation( $id )['progress']['reason'] ), "{$label} is left alone" );
}
list( $world, $id ) = $made();
$world->may_edit = false;
$world->run( $id );
proposal_store_same( array( array(), 'touched' ), array( $world->writer->deleted, $world->reservation( $id )['progress']['reason'] ), 'a draft that may not be edited is not deleted' );
list( $world, $id ) = $made();
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = 2, extra_data = '{\"cover_derivatives\":{\"status\":\"ready\",\"item_revision\":2}}'" );
$world->run( $id );
proposal_store_same( array( 101 ), $world->writer->deleted, 'sizes of the cover made in the background are no edit' );
list( $world, $id ) = $made();
$world->db->exec( 'DELETE FROM wp_free_library_items' );
$world->run( $id );
proposal_store_same( array( array(), 'returned', 'open' ), array( $world->writer->deleted, $world->reservation( $id )['state'], $world->reservation( $id )['proposal'] ), 'a draft that is gone opens the work again' );
list( $world, $id ) = $made();
$world->writer->delete_answer = new WP_Error( 'item_delete_failed', '', array( 'status' => 500 ) );
proposal_store_same( array( 'retry', 'withdrawing' ), array( $world->run( $id )['state'], $world->reservation( $id )['state'] ), 'a failed deletion is tried again' );
$world->writer->delete_answer = false;
proposal_store_same( array( 'retry', 'withdrawing' ), array( $world->run( $id )['state'], $world->reservation( $id )['state'] ), 'so is one that was refused without a reason' );
$world->writer->delete_answer = new WP_Error( 'item_cache_invalidation_failed', '', array( 'status' => 500, 'catalogue_deleted' => true ) );
$world->run( $id );
proposal_store_same( 'returned', $world->reservation( $id )['state'], 'an item that is gone despite an error counts as deleted' );
list( $world, $id ) = $made();
$world->busy        = true;
proposal_store_same( array( 'retry', array() ), array( $world->run( $id )['state'], $world->writer->deleted ), 'an item that is being saved is not deleted' );
$world->busy = false;
$released    = $world->releases;
$world->run( $id );
proposal_store_same( array( array( 101 ), $released + 1 ), array( $world->writer->deleted, $world->releases ), 'it is deleted under its lock' );
$world                             = new Draft_World();
$world->writer->edited_after_cover = true;
$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
$world->review->scan();
$id = $world->accept( 'Tale' );
$world->run( $id );
$world->take_back( 'Tale' );
$world->run( $id );
proposal_store_same( array( array(), 'touched' ), array( $world->writer->deleted, $world->reservation( $id )['progress']['reason'] ), 'an edit made right after the cover is seen as one' );
list( $world, $id ) = $made();
$world->may = false;
$world->run( $id );
proposal_store_same( array( array(), 'applied', 'actor' ), array( $world->writer->deleted, $world->reservation( $id )['state'], $world->reservation( $id )['progress']['reason'] ), 'whoever lost the right takes nothing back' );
list( $world, $id ) = $made( array( 'state' => 'ok', 'bytes' => 'image' ) );
$world->run( $id );
proposal_store_same( array( 101 ), $world->writer->deleted, 'a draft with its cover is still untouched' );
$folder = 'free-library/items/book101_tale_author';
list( $world, $id ) = $made( array( 'state' => 'ok', 'bytes' => 'image' ) );
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = content_revision + 1, thumbnail_path = '{$folder}/cover-thumb.webp', og_image_path = '{$folder}/cover-og.webp', extra_data = '{\"cover_derivatives\":{\"status\":\"ready\",\"item_revision\":3,\"source_path\":\"{$folder}/cover.jpg\"}}'" );
$world->run( $id );
proposal_store_same( array( array( "{$folder}/cover-thumb.webp", "{$folder}/cover-og.webp", "{$folder}/cover.jpg" ) ), $world->discarded, 'the cover and its sizes go with the draft' );
list( $world, $id ) = $made( array( 'state' => 'ok', 'bytes' => 'image' ) );
$world->db->exec( "UPDATE wp_free_library_items SET thumbnail_path = 'free-library/items/book1101_other/cover.jpg', og_image_path = 'free-library/items/book101_tale/../x.jpg'" );
$world->run( $id );
proposal_store_same( array( array() ), $world->discarded, 'a file outside its own folder stays' );
list( $world, $id ) = $made();
$world->run( $id );
proposal_store_same( array(), $world->discarded, 'a draft without a cover of ours leaves nothing to throw away' );

// A cover that fails is left out, and one attached by a run that died is found.
foreach ( array(
	'no cover in the file' => static function ( Draft_World $world ): void {
		$world->cover = array( 'state' => 'none' );
	},
	'a refused image'      => static function ( Draft_World $world ): void {
		$world->staged = null;
	},
	'a refused write'      => static function ( Draft_World $world ): void {
		$world->writer->cover_answer = new WP_Error( 'item_save_failed' );
	},
	'an exception'         => static function ( Draft_World $world ): void {
		$world->writer->cover_answer = new RuntimeException( 'x' );
	},
) as $label => $break ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
	$world->review->scan();
	$id = $world->accept( 'Tale' );
	$break( $world );
	proposal_store_same( 'done', $world->run( $id )['state'], "{$label}: the work is done" );
	proposal_store_same( array( 'none', 'applied' ), array( $world->reservation( $id )['progress']['cover'], $world->reservation( $id )['state'] ), "{$label}: the draft stands without a cover" );
}
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
$world->review->scan();
$id = $world->accept( 'Tale' );
// The six writes of the draft succeed; the record of its cover does not.
$world->db->fail_after = 6;
proposal_store_same( 'unfinished', $world->run( $id )['state'], 'the draft is made, the record of its cover fails' );
$world->db->fail_after = -1;
proposal_store_same( 'pending', $world->reservation( $id )['progress']['cover'], 'the cover is still pending' );
$world->run( $id );
proposal_store_same( array( 1, 'done', 2 ), array( count( $world->writer->covers ), $world->reservation( $id )['progress']['cover'], $world->reservation( $id )['progress']['content_revision'] ), 'the next run records it without attaching again' );
// Before that next run the sizes of the cover are made, or somebody edits the draft.
foreach ( array(
	3 => array( 101 ),
	2 => array(),
) as $revision_of_sizes => $deleted ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
	$world->review->scan();
	$id                    = $world->accept( 'Tale' );
	$world->db->fail_after = 6;
	$world->run( $id );
	$world->db->fail_after = -1;
	$world->db->exec( "UPDATE wp_free_library_items SET content_revision = 3, extra_data = json_set( extra_data, '$.cover_derivatives', json( '{\"status\":\"ready\",\"item_revision\":{$revision_of_sizes}}' ) )" );
	$world->run( $id );
	$world->take_back( 'Tale' );
	$world->run( $id );
	proposal_store_same( $deleted, $world->writer->deleted, 'only the sizes leave the draft an untouched one' );
}
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
$world->review->scan();
$id              = $world->accept( 'Tale' );
$world->may_edit = false;
$world->run( $id );
proposal_store_same( array( 0, 'none', 'applied' ), array( count( $world->writer->covers ), $world->reservation( $id )['progress']['cover'], $world->reservation( $id )['state'] ), 'nobody gives a cover to an item they may not edit' );

// The draft of a PDF gets the first page that analysis kept, through the cover service.
require_once __DIR__ . '/fixtures/source-cover-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-source-cover-service.php';
$private = sys_get_temp_dir() . '/fl-draft-covers-' . bin2hex( random_bytes( 6 ) );
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$private}" );
$hash = str_repeat( 'a', 32 );
ob_start();
imagejpeg( imagecreatetruecolor( 20, 30 ) );
$page  = (string) ob_get_clean();
foreach ( array( 'webdav', 's3' ) as $remote ) {
	$world = new Draft_World();
	$world->file( 1, 'books/a.pdf', 'Scan', array(), array( 'has_cover' => true ) );
	$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET format = 'pdf', full_hash = '{$hash}'" );
	$pages = new Free_Library_Source_Cover_Store( 'wp_' );
	proposal_store_assert( $pages->keep( $hash, $page ), 'the page is kept' );
	$world->reader = new Free_Library_Source_Cover_Service(
		$world->db,
		'wp_',
		new class( $remote ) {
			public function __construct( private string $type ) {}
			public function read_configuration( array $command ): array {
				return array(
					'state'         => 'ok',
					'source'        => array( 'source_type' => $this->type ),
					'configuration' => array(),
				);
			}
		},
		new Free_Library_Source_Opener(
			static fn() => throw new RuntimeException( 'the source stays shut' ),
			static fn() => throw new RuntimeException( 'the source stays shut' )
		),
		$pages
	);
	$world->review->scan();
	$id = $world->accept( 'Scan' );
	proposal_store_same( 'done', $world->run( $id )['state'], 'the draft of a PDF is made' );
	proposal_store_same( array( array( $page ), 'done' ), array( $world->previewed, $world->reservation( $id )['progress']['cover'] ), 'with its first page as cover' );
}
unlink( "{$private}/source-covers/wp_/{$hash}" );
rmdir( "{$private}/source-covers/wp_" );
rmdir( "{$private}/source-covers" );
rmdir( $private );

// A work that always fails is given up, and strands none of the others.
$many = static function ( int $count ): Draft_World {
	$world = new Draft_World();
	for ( $i = 1; $i <= $count; $i++ ) {
		$world->file( $i, "books/{$i}.epub", "Book {$i}" );
	}
	$world->review->scan();
	proposal_store_same( $count, $world->review->decide_all( 'accept', 'all_open', $world->review->list()['up_to_id'] )['done'], 'all are accepted' );
	return $world;
};
$world                    = $many( 31 );
$world->writer->bad_titles = array( 'Book 1' );
$ran                       = $world->job();
proposal_store_same( array( 'complete', 30, 5, array( 'returned {"reason":"failed"}' ) ), array( $ran['outcome'], count( $world->writer->created ), $world->writer->bad_calls, $world->marked() ), 'the good works are made, the bad one is returned after five attempts, the job completes' );
proposal_store_assert( $ran['slices'] > 5, 'the works took more slices than a job has attempts' );
proposal_store_same( array( 'open' ), $world->column( "SELECT proposal_state FROM wp_free_library_source_proposals WHERE proposal_state <> 'applied'" ), 'and is open again' );

// Bad works in many slices do not use up the job's attempts.
$world                     = $many( 36 );
$world->writer->bad_titles = array_map( static fn( int $i ): string => 'Book ' . ( 3 * $i + 1 ), range( 0, 5 ) );
$ran                       = $world->job();
proposal_store_same( array( 'complete', 30, 30, 6 ), array( $ran['outcome'], count( $world->writer->created ), $world->writer->bad_calls, count( $world->marked() ) ), 'every good work is made and every bad one given up' );

// The attempt that gives a work up has moved something.
$world                     = $many( 1 );
$world->writer->bad_titles = array( 'Book 1' );
$id                        = (int) $world->column( 'SELECT id FROM wp_free_library_source_apply_reservations' )[0];
proposal_store_same( array( 'retry', 'retry', 'retry', 'retry', 'done' ), array_map( static fn(): string => $world->run( $id )['state'], range( 1, 5 ) ), 'the fifth attempt settles the work' );

// Something that throws after the draft is made leaves its cover to the next slice.
$world = new Draft_World();
$world->file( 1, 'books/a.epub', 'Tale', array(), array( 'has_cover' => true ) );
$world->review->scan();
$id                           = $world->accept( 'Tale' );
$GLOBALS['draft_bump_throws'] = true;
$outcome                      = $world->run( $id );
$GLOBALS['draft_bump_throws'] = false;
proposal_store_same( array( 'unfinished', 'applied', 'pending' ), array( $outcome['state'], $world->reservation( $id )['state'], $world->reservation( $id )['progress']['cover'] ), 'the draft is there and still waits for its cover' );

// With the database down nothing is counted and the job is not completed.
$world               = $many( 3 );
$world->db->fail_all = true;
$ran                 = $world->job();
proposal_store_same( array( 'retry', 5, array(), array( 'accepted', 'accepted', 'accepted' ) ), array( $ran['outcome'], $ran['slices'], $world->marked(), $world->review->world->states() ), 'the job backs off with its works as they were' );
$world->db->fail_all = false;
proposal_store_same( 'complete', $world->job()['outcome'], 'and makes them once the database is back' );

// A failed work is counted, goes behind those that wait, and starts anew when it succeeds.
$world                    = $many( 3 );
$world->writer->bad_titles = array( 'Book 1' );
$ids                      = array_map( 'intval', $world->column( 'SELECT id FROM wp_free_library_source_apply_reservations ORDER BY id' ) );
$order                    = static fn(): array => array_column( $world->store->pending( '11111111-1111-4111-8111-111111111111', array(), 10 ), 'id' );
proposal_store_same( $ids, $order(), 'the oldest first' );
proposal_store_same( 'retry', $world->run( $ids[0] )['state'], 'the first fails' );
proposal_store_same( array( array( 'reserved {"attempts":1}' ), array( $ids[1], $ids[2], $ids[0] ) ), array( $world->marked(), $order() ), 'it is counted and now last' );
$world->writer->bad_titles = array();
$world->run( $ids[0] );
proposal_store_same( array(), $world->marked(), 'the count goes with success' );

// A take-back that always fails stays applied, also ahead of works that wait.
list( $world, $id ) = $made();
$world->file( 2, 'books/b.epub', 'Other' );
$world->review->scan();
$other                        = $world->accept( 'Other' );
$world->writer->delete_answer = new WP_Error( 'item_delete_failed', '', array( 'status' => 500 ) );
$world->run( $id );
proposal_store_same( array( $other, $id ), array_column( $world->store->pending( '11111111-1111-4111-8111-111111111111', array(), 10 ), 'id' ), 'a failed take-back goes behind the work that waits' );
$ran  = $world->job();
$held = $world->reservation( $id );
proposal_store_same( array( 'complete', 5, 'applied', 'applied', 'failed', false, 'applied' ), array( $ran['outcome'], $world->writer->bad_calls, $held['state'], $held['proposal'], $held['progress']['reason'], isset( $held['progress']['attempts'] ), $world->reservation( $other )['state'] ), 'it stays applied with the reason, and the other work is made' );
$world->take_back( 'Tale' );
proposal_store_same( array( false, false ), array( isset( $world->reservation( $id )['progress']['reason'] ), isset( $world->reservation( $id )['progress']['attempts'] ) ), 'asked again, it starts anew' );

// A reservation that moved on is left quietly.
proposal_store_same( 'skipped', $world->run( 4040 )['state'], 'an unknown reservation is skipped' );

// A work of a catalogue file becomes a draft without a file.
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-import-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-import-job-handler.php';

$world         = new Draft_World();
$csv           = "Type,Title,Author,Editor,Series,Volume,Issue,Pages,Publication,Edition,Place\n"
	. "article,An Article,Ann Example,,Old Series,12,3,\"" . str_repeat( '1', 60 ) . "\",The Journal,,\n"
	. "book,A Series Book,Ann Example,,Saga,,,,,Second,London\n"
	. "book,An Edited Volume,,Eda Editor,,4,,,,,\n";
$configuration = array(
	'file'       => str_repeat( 'a', 32 ),
	'name'       => 'books.csv',
	'size_bytes' => strlen( $csv ),
	'sha256'     => hash( 'sha256', $csv ),
	'format'     => 'csv',
	'encoding'   => 'utf-8',
	'layout'     => array(
		'delimiter'   => ',',
		'has_heading' => true,
		'fields'      => array( 'type', 'title', 'authors', 'editors', 'series', 'volume', 'issue', 'pages', 'container', 'edition', 'place' ),
	),
	'records'    => 3,
	'left_out'   => 0,
);
$report        = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
$import        = new Free_Library_Catalogue_Import_Job_Handler(
	new class( $configuration ) {
		public function __construct( private array $configuration ) {}
		public function read_configuration( array $request ): array {
			return array( 'state' => 'ok', 'reason_code' => 'accepted', 'source' => array( 'configuration_generation' => 1, 'enabled' => true ), 'configuration' => $this->configuration );
		}
	},
	new Free_Library_Catalogue_Import_Store( $world->db, 'wp_', static fn(): array => $report ),
	new class( $csv ) {
		public function __construct( private string $csv ) {}
		public function bytes( string $upload ): ?string {
			return $this->csv;
		}
		public function delete( string $upload ): void {}
	},
	$world->review->matcher,
	static fn(): array => array()
);
proposal_store_same( 'complete', $import->handle( array( 'command' => Free_Library_Catalogue_Import_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1 ) ) )['outcome'], 'the file is imported' );
foreach ( array( 'ignore', 'attach' ) as $action ) {
	$world->review->editable = array( 50 );
	$refused                 = $world->review->review->decide( array( 'schema_version' => 1, 'action' => $action, 'actor' => DRAFT_ACTOR, 'rows' => array( Review_World::ref( $world->review->row( 'An Article' ) ) ) ) + ( 'attach' === $action ? array( 'item_id' => 50 ) : array() ) );
	proposal_store_same( 0, $refused['done'] ?? null, "a work without files is not taken to {$action}" );
}
proposal_store_same( 0, $world->review->decide_all( 'ignore', 'all_open', $world->review->list()['up_to_id'] )['done'] ?? null, 'nor under all' );
proposal_store_same( 'not_possible', $world->review->arrange( 'merge', array( $world->review->row( 'An Article' ), $world->review->row( 'A Series Book' ) ) )['reason_code'], 'and not merged' );
foreach ( array( 'An Article', 'A Series Book', 'An Edited Volume' ) as $title ) {
	proposal_store_same( 'done', $world->run( $world->accept( $title ) )['state'], "{$title}: the draft is made" );
}
list( $article, $book, $volume ) = $world->writer->created;
proposal_store_same( array( 'article', 'The Journal', '12', '3', str_repeat( '1', 50 ) ), array( $article['type_slug'], $article['container_title'], $article['part_detail_1'], $article['part_detail_2'], $article['extent'] ), 'an article names its periodical, volume, issue and pages, each in room for it' );
proposal_store_same( array( 'book', 'Saga', array( 'edition' => 'Second', 'place_of_publication' => 'London' ), false ), array( $book['type_slug'], $book['container_title'], $book['extra_data'], isset( $book['part_detail_1'] ) ), 'a book names its series, edition and place' );
proposal_store_same( array( array( array( 'name' => 'Eda Editor', 'role' => 'editor' ) ), '4', false ), array( $volume['authors'], $volume['part_detail_1'], isset( $volume['extra_data'] ) ), 'an edited volume is credited to its editor' );
proposal_store_same( array( 3, 0 ), array( $world->written()[0], $world->written()[1] ), 'three items and no version' );
$world->take_back( 'An Article' );
$taken = (int) $world->column( "SELECT r.id FROM wp_free_library_source_apply_reservations r INNER JOIN wp_free_library_source_proposals p ON p.id = r.proposal_id WHERE r.reservation_state <> 'applied' LIMIT 1" )[0];
proposal_store_same( array( 'done', 1 ), array( $world->run( $taken )['state'], count( $world->writer->deleted ) ), 'an untouched draft is deleted when it is taken back' );

// Publishing added works: each draft is saved on its own, and nobody is told.
$added = static function ( array $titles ): array {
	$world = new Draft_World();
	$items = array();
	foreach ( $titles as $number => $title ) {
		$world->file( $number + 1, "books/{$number}.epub", $title );
	}
	$world->review->scan();
	foreach ( $titles as $title ) {
		$id = $world->accept( $title );
		$world->run( $id );
		$items[ $title ] = $world->reservation( $id )['item_id'];
	}
	return array( $world, $items );
};
$statuses = static fn( Draft_World $world ): array => $world->column( 'SELECT status FROM wp_free_library_items ORDER BY id' );
$answer   = static fn( array $result ): array => array( $result['state'], $result['done'], $result['changed_count'], $result['more'] );
$publish  = static fn( Draft_World $world ): array => $world->review->decide_all( 'publish', 'added', $world->review->list()['up_to_id'] );

list( $world, $items ) = $added( array( 'One', 'Two', 'Three' ) );
$world->db->exec( "UPDATE wp_free_library_items SET title = 'One \\ \"first\"', description = 'About it', content_revision = 9 WHERE id = {$items['One']}" );
$one      = $world->review->row( 'One', 'added' );
$two      = $world->review->row( 'Two', 'added' );
$released = $world->releases;
$result   = $world->review->decide( 'publish', array( $one, $two ) );
proposal_store_same( array( 'ok', 2, 0, false ), $answer( $result ), 'the named drafts are published' );
proposal_store_same( array( array(), array() ), array( $result['changed'], $result['sources'] ), 'and no job is asked for' );
proposal_store_same( array( 'publish', 'publish', 'draft' ), $statuses( $world ), 'the unnamed one stays a draft' );
proposal_store_same(
	array( 'status' => 'publish', 'post_to_activity' => 0, 'expected_revision' => 9, 'title' => addslashes( 'One \\ "first"' ), 'description' => 'About it' ),
	$world->writer->published[ $items['One'] ],
	'only the status changes, the stored texts keep their backslashes, and nothing is posted to activity'
);
proposal_store_same( 2, $world->releases - $released, 'each lock is given back' );
proposal_store_same( $one['revision'], $world->review->row( 'One', 'added' )['revision'], 'the proposal is not written' );

// Taking back afterwards leaves a published work, also one saved at the revision the job left.
$reservation = static fn( string $title ): int => (int) $world->column( "SELECT id FROM wp_free_library_source_apply_reservations WHERE item_id = {$items[ $title ]}" )[0];
$id          = $reservation( 'Two' );
proposal_store_same( false, Free_Library_Source_Draft_Service::untouched( array( 'status' => 'publish', 'content_revision' => 1 ), array( 'content_revision' => 1 ), array(), 0 ), 'a published item is not untouched' );
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = 1 WHERE id = {$items['Two']}" );
$world->take_back( 'Two' );
$world->run( $id );
proposal_store_same( array( array(), 'applied', 'touched' ), array( $world->writer->deleted, $world->reservation( $id )['state'], $world->reservation( $id )['progress']['reason'] ), 'a published work is not deleted by taking it back' );

// What moved on is counted, and does not stop the others.
list( $world, $items ) = $added( array( 'Ready', 'Published', 'Edited', 'Taking', 'Moved', 'Refused', 'Forbidden', 'Busy', 'Broken', 'Gone', 'Cover' ) );
$rows                  = array();
foreach ( array_keys( $items ) as $title ) {
	$rows[ $title ] = $world->review->row( $title, 'added' );
}
$world->db->exec( "UPDATE wp_free_library_items SET status = 'publish' WHERE id = {$items['Published']}" );
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = 5 WHERE id = {$items['Edited']}" );
$world->take_back( 'Taking' );
$rows['Moved']['revision']                        -= 1;
$world->writer->publish_answers[ $items['Refused'] ] = new WP_Error( 'item_revision_conflict', '', array( 'status' => 409 ) );
$world->writer->publish_answers[ $items['Broken'] ]  = new RuntimeException( 'x' );
$world->forbidden                                    = array( $items['Forbidden'] );
$world->db->exec( "DELETE FROM wp_free_library_items WHERE id = {$items['Gone']}" );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = '{\"cover\":\"pending\"}' WHERE item_id = {$items['Cover']}" );
$world->busy = true;
proposal_store_same( array( 'ok', 0, 1, false ), $answer( $world->review->decide( 'publish', array( $rows['Busy'] ) ) ), 'an item somebody else is saving is left' );
$world->busy = false;
unset( $rows['Busy'] );
$result = $world->review->decide( 'publish', array_values( $rows ) );
proposal_store_same( array( array( 'ok', 2, 7, false ), 1 ), array( $answer( $result ), $result['waiting'] ), 'ready and edited drafts are published, the one without its cover waits, the rest counted' );
proposal_store_same( array( $items['Ready'], $items['Edited'] ), array_keys( $world->writer->published ), 'which they are' );
$left = array_column( $result['changed'], 'proposal_id' );
foreach ( $rows as $title => $row ) {
	proposal_store_same( ! in_array( $title, array( 'Ready', 'Edited', 'Cover' ), true ), in_array( $row['proposal_id'], $left, true ), "{$title} is named or not" );
}
// All of them finds only what can be published, and tells what then could not be.
$result = $publish( $world );
proposal_store_same( array( array( 'ok', 2, 3, false ), 1 ), array( $answer( $result ), $result['waiting'] ), 'the busy one and the one named at an old revision now; those refused, broken or forbidden are counted' );
proposal_store_same( 'forbidden', $world->review->decide( 'publish', array( $rows['Refused'] ), 5 )['reason_code'], 'a reader publishes nothing' );

// All of them, in slices of the time there is: what cannot be published never holds up the rest.
list( $world, $items )  = $added( array( 'A', 'B', 'C', 'D', 'E' ) );
$world->forbidden       = array( $items['A'], $items['B'] );
$up_to                  = $world->review->list()['up_to_id'];
$world->review->tick    = 20.0;
foreach ( array( array( 'ok', 1, 0, true ), array( 'ok', 1, 0, true ), array( 'ok', 1, 2, false ), array( 'ok', 0, 2, false ) ) as $call => $expected ) {
	proposal_store_same( $expected, $answer( $world->review->decide_all( 'publish', 'added', $up_to ) ), "call {$call}" );
}
proposal_store_same( array( 'draft', 'draft', 'publish', 'publish', 'publish' ), $statuses( $world ), 'all the others are published' );
$world->review->tick = 0.0;
$world->forbidden    = array();
proposal_store_same( array( 'ok', 1, 0, false ), $answer( $world->review->decide_all( 'publish', 'added', $up_to, '1.epub' ) ), 'a search narrows what is meant' );

// A draft that was there before and only got files is not published with the others, a cover that is still being made counts.
list( $world, $items ) = $added( array( 'Made', 'Attached', 'Cover' ) );
$row                   = $world->review->row( 'Attached', 'added' );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = '{\"target_item_id\":{$items['Attached']}}' WHERE item_id = {$items['Attached']}" );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = '{\"cover\":\"pending\"}' WHERE item_id = {$items['Cover']}" );
$world->waits          = array();
proposal_store_same( array( 'ok', 0, 1, false ), $answer( $world->review->decide( 'publish', array( $row ) ) ), 'not by name' );
$result = $publish( $world );
proposal_store_same( array( array( 'ok', 1, 0, false ), 1, 1 ), array( $answer( $result ), $result['waiting'], count( $result['sources'] ) ), 'nor with all; the one without its cover is told, and the job asked for' );
proposal_store_same( array( 'publish', 'draft', 'draft' ), $statuses( $world ), 'only the draft made here is published' );
proposal_store_same( array( 0 ), array_unique( $world->waits ), 'nobody waits for an item that is busy' );
$world->job();
proposal_store_same( array( 'publish', 'draft', 'publish' ), $statuses( $world ), 'the job publishes it once its cover is settled' );

// Publishing all while drafts are still being made: whatever is made later is published too.
$found = static function ( array $titles, array $payload = array() ): Draft_World {
	$world = new Draft_World();
	foreach ( $titles as $number => $title ) {
		$world->file( $number + 1, "books/{$number}.epub", $title, $payload );
	}
	$world->review->scan();
	return $world;
};
$progress = static fn( Draft_World $world ): array => $world->column( 'SELECT progress FROM wp_free_library_source_apply_reservations ORDER BY id' );
$world    = $found( array( 'One', 'Two', 'Three', 'Four' ) );
$world->run( $world->accept( 'One' ) );
foreach ( array( 'Two', 'Three', 'Four' ) as $title ) {
	$world->accept( $title );
}
$listed = static function ( Draft_World $world, string $search = '' ): array {
	$list = $world->review->list( 'drafts', $search );
	return array( $list['counts']['drafts'], count( $list['rows'] ), $list['adding'] );
};
proposal_store_same( array( array( 4, 4, 3 ), array( 1, 1, 0 ) ), array( $listed( $world ), $listed( $world, '0.epub' ) ), 'the drafts are listed, also those to come, and what is still being added is counted' );
$result = $publish( $world );
proposal_store_same( array( array( 'ok', 1, 0, false ), 3, 1 ), array( $answer( $result ), $result['waiting'], count( $result['sources'] ) ), 'one draft is published, three wait' );
proposal_store_same( array( 'publish' ), $statuses( $world ), 'none of which is there yet' );
proposal_store_same( array( 'ok', 0, 3 ), array( ( $result = $publish( $world ) )['state'], $result['done'], $result['waiting'] ), 'asking again changes nothing' );
$world->take_back( 'One' );
proposal_store_same( 'complete', $world->job()['outcome'], 'the job is through' );
proposal_store_same( array( 'publish', 'publish', 'publish', 'publish' ), $statuses( $world ), 'all are published' );
proposal_store_same( array( 0, 0, 0 ), $listed( $world ), 'no draft is left' );
proposal_store_same( array(), array_filter( $progress( $world ), static fn( string $text ): bool => str_contains( $text, 'publish"' ) ), 'and none waits any more' );
proposal_store_same( array( 0 ), array_values( array_unique( array_column( $world->writer->published, 'post_to_activity' ) ) ), 'nobody is told' );

// Named rows that are still being made, and works that are added to be published at once.
$world = $found( array( 'Named', 'Straight', 'Left' ) );
$world->accept( 'Named' );
$row    = $world->review->row( 'Named', 'added' );
$result = $world->review->decide( 'publish', array( $row ) );
proposal_store_same( array( array( 'ok', 0, 0, false ), 1 ), array( $answer( $result ), $result['waiting'] ), 'a named row waits as well' );
$result = $world->review->decide( 'accept', array( $world->review->row( 'Straight' ) ), 7, array( 'publish' => true ) );
proposal_store_same( array( 'ok', 1, 0, false ), $answer( $result ), 'accepted, to be published' );
$world->accept( 'Left' );
$world->job();
proposal_store_same( array( 'publish', 'publish', 'draft' ), $statuses( $world ), 'only the one nobody asked for stays a draft' );
foreach ( array( array( 'accept', 'yes' ), array( 'skip', true ), array( 'publish', true ) ) as list( $action, $wish ) ) {
	proposal_store_same( 'invalid_request', $world->review->decide( $action, array( $row ), 7, array( 'publish' => $wish ) )['reason_code'], "{$action} does not take it" );
}
$world = $found( array( 'All', 'Of them' ) );
$world->review->decide_all( 'accept', 'to_review', $world->review->list()['up_to_id'], '', array( 'publish' => true ) );
$world->job();
proposal_store_same( array( 'publish', 'publish' ), $statuses( $world ), 'all can be added like this' );

// Taken back before its draft was made, the wish goes with it.
$world = $found( array( 'Changed mind' ) );
$world->run( $world->accept( 'Changed mind' ) );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = '{\"cover\":\"none\",\"content_revision\":1,\"version_ids\":[1],\"publish\":7}'" );
$world->take_back( 'Changed mind' );
$world->job();
proposal_store_same( array( array(), array( '{}' ) ), array( $statuses( $world ), $progress( $world ) ), 'the draft is gone, and nothing is published' );

// A draft that cannot be published stays one and says so. The others are not held up.
$world = $found( array( 'Refused', 'Fine' ) );
$world->accept( 'Refused' );
$world->accept( 'Fine' );
$publish( $world );
$world->writer->publish_answers[101] = new WP_Error( 'item_revision_conflict', '', array( 'status' => 409 ) );
$world->job();
proposal_store_same( array( 'draft', 'publish' ), $statuses( $world ), 'the refused one is left' );
proposal_store_same( array( 'applied', 'not_published', false, false ), array( $world->reservation( 1 )['state'], $world->reservation( 1 )['progress']['reason'], isset( $world->reservation( 1 )['progress']['publish'] ), isset( $world->reservation( 1 )['progress']['attempts'] ) ), 'after a few attempts, with the reason' );
unset( $world->writer->publish_answers[101] );
proposal_store_same( array( 'ok', 1, 0, false ), $answer( $publish( $world ) ), 'and can be published later' );

// Whoever lost the right to manage sources meanwhile publishes nothing.
$world = $found( array( 'Orphan' ) );
$world->accept( 'Orphan' );
$publish( $world );
$world->run( 1 );
proposal_store_same( array( 'publish' ), $statuses( $world ), 'with the right it is published' );
$world = $found( array( 'Orphan' ) );
$world->run( $world->accept( 'Orphan' ) );
$world->db->exec( "UPDATE wp_free_library_source_apply_reservations SET progress = '{\"cover\":\"none\",\"content_revision\":1,\"version_ids\":[1],\"publish\":7}'" );
$world->may = false;
$world->job();
proposal_store_same( array( array( 'draft' ), 'not_published' ), array( $statuses( $world ), $world->reservation( 1 )['progress']['reason'] ), 'without it the draft stays' );

// Somebody takes a work back while others are being published.
list( $world, $items )    = $added( array( 'First', 'Second', 'Third' ) );
$save                     = $world->review->publisher;
$world->review->publisher = static function ( int $actor, int $item ) use ( $world, $items, $save ): bool {
	$saved = $save( $actor, $item );
	if ( $item === $items['First'] ) {
		$world->take_back( 'Second' );
	}
	return $saved;
};
proposal_store_same( array( 'ok', 2, 1, false ), $answer( $publish( $world ) ), 'it is not published' );
proposal_store_same( array( 'publish', 'draft', 'publish' ), $statuses( $world ), 'and stays a draft for the job to remove' );

// The writer reports a step after the save that failed: the work is published all the same.
list( $world, $items ) = $added( array( 'Saved' ) );
$world->review->publisher = static function ( int $actor, int $item ) use ( $world ): bool {
	$world->writer->after_save = new WP_Error( 'item_cache_invalidation_failed', '', array( 'status' => 500 ) );
	return $world->drafts->publish( $actor, $item );
};
proposal_store_same( array( 'ok', 1, 0, false ), $answer( $publish( $world ) ), 'and counted as published' );

// Nothing of a source that is being removed is published.
list( $world, $items ) = $added( array( 'Stays' ) );
$row                   = $world->review->row( 'Stays', 'added' );
$world->db->exec( "UPDATE wp_free_library_catalogue_sources SET readiness_state = 'quarantined'" );
proposal_store_same( array( 'ok', 0, 1, false ), $answer( $world->review->decide( 'publish', array( $row ) ) ), 'not by name' );
proposal_store_same( array( 'ok', 0, 0, false ), $answer( $publish( $world ) ), 'nor with all' );
proposal_store_same( array( 'draft' ), $statuses( $world ), 'it stays a draft' );

// More works than one read of the list takes.
$world = new Draft_World();
for ( $i = 1; $i <= 205; $i++ ) {
	$world->file( $i, sprintf( 'many/w%03d.epub', $i ), "Volume {$i}" );
}
$world->review->scan();
$up_to = $world->review->list()['up_to_id'];
proposal_store_same( 205, $world->review->decide_all( 'accept', 'all_open', $up_to )['done'], 'all are accepted' );
$world->db->exec(
	"INSERT INTO wp_free_library_items (id, title, status, content_revision) SELECT 1000 + proposal_id, 'Draft', 'draft', 1 FROM wp_free_library_source_apply_reservations;
	UPDATE wp_free_library_source_apply_reservations SET reservation_state = 'applied', item_id = 1000 + proposal_id;
	UPDATE wp_free_library_source_proposals SET proposal_state = 'applied'"
);
proposal_store_same( array( 'ok', 205, 0, false ), $answer( $world->review->decide_all( 'publish', 'added', $up_to ) ), 'and published' );

// Removing a source: unedited drafts go, every other item stays, and the source goes last.
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-removal-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-removal-job-handler.php';

const REMOVED_SOURCE = '11111111-1111-4111-8111-111111111111';
const OTHER_SOURCE   = '22222222-2222-4222-8222-222222222222';

/** The draft world with what else a source has, another source beside it, and the removal. */
final class Removal_World {
	public Draft_World $world;
	public Free_Library_Source_Removal_Store $store;
	/** Covers forgotten and sources reported gone. */
	public array $forgotten = array();
	public array $removed   = array();
	/** Reservation and item of each accepted title. */
	public array $work = array();
	public array $item = array();
	/** Uploaded folders that were deleted. */
	public array $deleted = array();

	public function __construct( array $titles ) {
		$this->world = new Draft_World();
		$db          = $this->world->db;
		$db->exec(
			'CREATE TABLE wp_free_library_source_secrets (id INTEGER PRIMARY KEY, source_uuid TEXT);
			CREATE TABLE wp_free_library_durable_jobs (id INTEGER PRIMARY KEY, source_id INTEGER);
			CREATE TABLE wp_free_library_source_folders (id INTEGER PRIMARY KEY, source_id INTEGER);
			CREATE TABLE wp_free_library_source_scan_entries (id INTEGER PRIMARY KEY, scan_id INTEGER)'
		);
		$number = 0;
		foreach ( $titles as $title ) {
			$this->world->file( ++$number, "books/{$number}.epub", $title );
		}
		$this->world->review->scan();
		$db->exec( "UPDATE wp_free_library_catalogue_sources SET configuration_ref = 'config_one'" );
		$db->exec(
			"INSERT INTO wp_free_library_source_configurations (source_uuid, configuration_ref, configuration_generation) VALUES ('" . REMOVED_SOURCE . "', 'config_one', 1), ('" . OTHER_SOURCE . "', 'config_two', 1);
			INSERT INTO wp_free_library_source_secrets (source_uuid) VALUES ('" . REMOVED_SOURCE . "'), ('" . OTHER_SOURCE . "');
			INSERT INTO wp_free_library_durable_jobs (source_id) VALUES (1), (1), (2);
			INSERT INTO wp_free_library_source_folders (source_id) VALUES (1), (2);
			INSERT INTO wp_free_library_source_ignores (source_id, locator_fingerprint) VALUES (1, 'a'), (2, 'a');
			INSERT INTO wp_free_library_source_scan_entries (scan_id) SELECT id FROM wp_free_library_source_scan_sessions"
		);
		$this->store = new Free_Library_Source_Removal_Store(
			$db,
			'wp_',
			static fn(): array => array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ),
			static fn(): string => '2026-03-04 06:00:00'
		);
	}

	/** Accept a title and, unless it is left waiting, make its draft. */
	public function add( string $title, bool $make = true ): void {
		$this->work[ $title ] = $this->world->accept( $title );
		if ( $make ) {
			proposal_store_same( 'done', $this->world->run( $this->work[ $title ] )['state'], "{$title} is added" );
			$this->item[ $title ] = $this->world->reservation( $this->work[ $title ] )['item_id'];
		}
	}

	public function rows( string $table, string $where = '1' ): int {
		return (int) $this->world->column( "SELECT COUNT(*) FROM wp_free_library_{$table} WHERE {$where}" )[0];
	}

	/** One claimed job, five seconds between two looks at the clock. */
	public function slice( array $command, array &$next ): array {
		$seconds = 0.0;
		$handler = new Free_Library_Source_Removal_Job_Handler(
			new class() {
				public function read_configuration( array $request ): array {
					return array( 'state' => 'failed' );
				}
			},
			$this->store,
			fn(): object => $this->world->drafts,
			new class( $this ) {
				public function __construct( private Removal_World $removal ) {}
				public function forget( string $hash ): void {
					$this->removal->forgotten[] = $hash;
				}
			},
			function ( string $uuid ): void {
				$this->removed[] = $uuid;
			},
			static function ( array $command ) use ( &$next ): array {
				$next[] = $command;
				return array( 'state' => 'ok', 'reason_code' => 'accepted' );
			},
			static function () use ( &$seconds ): float {
				return $seconds += 5.0;
			},
			null,
			null,
			new class( $this ) {
				public function __construct( private Removal_World $removal ) {}
				public function remove( string $folder ): void {
					$this->removal->deleted[] = $folder;
				}
				public function may_be_one( string $name ): bool {
					return str_repeat( 'a', 32 ) === $name;
				}
			}
		);
		return $handler->handle( array( 'command' => $command ) );
	}

	/** Run the job as the runner would, and return how many claims it took. */
	public function job(): int {
		$queue  = array( Free_Library_Source_Removal_Job_Handler::build_command() );
		$claims = 0;
		while ( $queue ) {
			$command = array_shift( $queue );
			for ( $attempt = 1; $attempt <= 5; ++$attempt ) {
				$result = $this->slice( $command, $queue );
				proposal_store_assert( ++$claims < 200, 'the job ends' );
				if ( 'retry' !== $result['outcome'] ) {
					break;
				}
			}
			proposal_store_same( 'complete', $result['outcome'], 'each job ends within its attempts: ' . ( $result['reason_code'] ?? '' ) );
		}
		return $claims;
	}
}

$removal = new Removal_World( array( 'Untouched', 'Published', 'Edited', 'Hidden', 'Accepted', 'Waiting' ) );
$world   = $removal->world;
foreach ( array( 'Untouched', 'Published', 'Edited', 'Hidden' ) as $title ) {
	$removal->add( $title );
}
$removal->add( 'Accepted', false );
$world->db->exec( "UPDATE wp_free_library_items SET status = 'publish' WHERE id IN ({$removal->item['Published']}, {$removal->item['Hidden']})" );
$world->db->exec( "UPDATE wp_free_library_items SET visibility = 'private' WHERE id = {$removal->item['Hidden']}" );
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = content_revision + 1 WHERE id = {$removal->item['Edited']}" );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET full_hash = 'shared' WHERE source_object_id = 1" );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET full_hash = 'own' WHERE source_object_id = 2" );
$world->db->exec( "INSERT INTO wp_free_library_source_object_analyses (source_object_id, source_id, full_hash, folder_fingerprint) VALUES (900, 2, 'shared', '')" );
$numbers = array( 'waiting' => 2, 'drafts' => 1, 'published' => 1, 'others' => 2 );
proposal_store_same( $numbers, $removal->store->counts( REMOVED_SOURCE, false ), 'what goes and what stays' );
proposal_store_same( array( 'waiting' => 2, 'drafts' => 0, 'published' => 1, 'others' => 3 ), $removal->store->counts( REMOVED_SOURCE, true ), 'an import keeps its drafts' );
proposal_store_same( null, $removal->store->counts( '33333333-3333-4333-8333-333333333333', false ), 'an unknown source has no numbers' );

$world->db->fail_after = 1;
proposal_store_same( array( 'failed', 1, 2 ), array( $removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR ), $removal->rows( 'catalogue_sources', "id = 1 AND enabled = 1 AND configuration_generation = 1" ), $removal->rows( 'source_secrets' ) ), 'a mark is made whole or not at all' );
$world->db->fail_after = -1;
proposal_store_same( array(), $removal->store->next_source(), 'nothing is marked' );
proposal_store_same( 'ok', $removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR ), 'the source is marked' );
$world->db->exec( 'INSERT INTO wp_free_library_check_works (run_id, proposal_uuid, state) SELECT 1, proposal_uuid, \'changed\' FROM wp_free_library_source_proposals WHERE source_id = 1' );
proposal_store_same( array( 1, 1, 1 ), array( $removal->rows( 'catalogue_sources', "id = 1 AND enabled = 0 AND readiness_state = 'quarantined' AND configuration_generation = 2 AND updated_by = " . DRAFT_ACTOR ), $removal->rows( 'source_configurations', "configuration_ref = 'config_one' AND configuration_generation = 2" ), $removal->rows( 'source_secrets' ) ), 'a new generation, its configuration with it, and no password' );
proposal_store_same( array(), $world->store->pending( REMOVED_SOURCE, array(), 10 ), 'the apply job finds nothing to do for it' );
proposal_store_same( array( 'skipped', 4 ), array( $world->run( $removal->work['Accepted'] )['state'], count( $world->writer->created ) ), 'and no draft is made of its works' );
proposal_store_same( 0, $world->review->decide( 'skip', array( $world->review->row( 'Waiting' ) ) )['done'], 'nor is anything decided about them' );
proposal_store_same( $numbers, $removal->store->counts( REMOVED_SOURCE, false ), 'the numbers can still be read' );

// A run that dies between two deletes is repeated.
$next               = array();
$command            = Free_Library_Source_Removal_Job_Handler::build_command();
$world->db->fail_write = 'DELETE FROM wp_free_library_source_proposals WHERE';
proposal_store_same( 'retry', $removal->slice( $command, $next )['outcome'], 'a failed write ends the slice' );
proposal_store_assert( 1 < $removal->job(), 'the work takes more than one slice' );
proposal_store_same( array( $removal->item['Published'], $removal->item['Edited'], $removal->item['Hidden'] ), array_map( 'intval', $world->column( 'SELECT id FROM wp_free_library_items ORDER BY id' ) ), 'only the unedited draft goes' );
proposal_store_same( array( $removal->item['Untouched'] ), $world->writer->deleted, 'by taking it back' );
proposal_store_same( 3, $removal->rows( 'item_versions' ), 'the items that stay keep their versions' );
foreach ( array( 'check_works', 'source_links', 'source_link_events', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_objects', 'source_scan_sessions', 'source_scan_entries' ) as $table ) {
	proposal_store_same( 0, $removal->rows( $table ), "nothing is left in {$table}" );
}
foreach ( array( 'catalogue_sources', 'source_configurations', 'source_secrets', 'durable_jobs', 'source_folders', 'source_ignores', 'source_object_analyses' ) as $table ) {
	proposal_store_same( 1, $removal->rows( $table ), "the other source keeps its row in {$table}" );
}
proposal_store_same( array( true, false, array( REMOVED_SOURCE ) ), array( in_array( 'own', $removal->forgotten, true ), in_array( 'shared', $removal->forgotten, true ), $removal->removed ), 'the cover another source uses is kept, and the source is reported gone once' );
proposal_store_same( 1, $removal->job(), 'a job with nothing marked ends' );

// Files that were being taken back from an item when the source was removed still go; other added files stay.
$removal = new Removal_World( array( 'Leaving', 'Staying' ) );
$world   = $removal->world;
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
foreach ( array( 'Leaving', 'Staying' ) as $title ) {
	proposal_store_same( 'done', $world->run( $world->accept( $title, 'attach', 50 ) )['state'], "{$title} is added to the item" );
}
$world->take_back( 'Leaving' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( 1, 1, 0, 1 ), array( count( $world->media->deleted ), $removal->rows( 'items' ), $removal->rows( 'source_apply_reservations' ), $removal->rows( 'item_versions' ) ), 'what was being taken back is gone, and the rest is left to the item' );

// An unedited draft that another file is being taken back from goes too, though it was made first.
$removal = new Removal_World( array( 'Draft', 'Extra' ) );
$world   = $removal->world;
$removal->add( 'Draft' );
$world->run( $world->accept( 'Extra', 'attach', $removal->item['Draft'] ) );
$world->take_back( 'Extra' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( 0, 0, array( REMOVED_SOURCE ) ), array( $removal->rows( 'items' ), $removal->rows( 'item_versions' ), $removal->removed ), 'the extra file goes first, and then the draft is unedited' );

// An imported list leaves its drafts, but one that was being taken back still goes.
$removal = new Removal_World( array( 'Leaving', 'Staying' ) );
$world   = $removal->world;
$removal->add( 'Leaving' );
$removal->add( 'Staying' );
$world->db->exec( "UPDATE wp_free_library_catalogue_sources SET source_type = 'catalogue_file' WHERE id = 1" );
$world->take_back( 'Leaving' );
proposal_store_same( 1, $removal->store->counts( REMOVED_SOURCE, true )['others'], 'only the other one is counted as staying' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( $removal->item['Staying'] ), array_map( 'intval', $world->column( 'SELECT id FROM wp_free_library_items' ) ), 'what was asked for before is done' );

// A draft that stays busy is given up, and stays; a database that is down stops nothing for good.
$removal = new Removal_World( array( 'Busy' ) );
$removal->add( 'Busy' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->world->db->fail_all = true;
$next                         = array();
proposal_store_same( 'retry', $removal->slice( Free_Library_Source_Removal_Job_Handler::build_command(), $next )['outcome'], 'without the database the job waits' );
$removal->world->db->fail_all = false;
$removal->world->busy         = true;
proposal_store_same( 'retry', $removal->slice( Free_Library_Source_Removal_Job_Handler::build_command(), $next )['outcome'], 'a busy draft is tried again' );
proposal_store_same( 1, $removal->rows( 'source_objects' ), 'and nothing else goes before it' );
$removal->job();
proposal_store_same( array( 1, 0, array( REMOVED_SOURCE ) ), array( $removal->rows( 'items' ), $removal->rows( 'source_apply_reservations' ), $removal->removed ), 'after five tries it stays, and the source goes' );

// An uploaded folder goes last of all, and only when no item reads a file in it (ADR-0233).
$uploaded = array( 'mount_alias' => 'carlina-uploaded-folders', 'folder' => str_repeat( 'a', 32 ) );
$removal  = new Removal_World( array( 'Untouched', 'Begun' ) );
$world    = $removal->world;
$removal->add( 'Untouched' );
$removal->add( 'Begun' );
$world->db->exec( "UPDATE wp_free_library_catalogue_sources SET source_type = 'local_mount' WHERE id = 1" );
$world->db->exec( "UPDATE wp_free_library_source_configurations SET payload = '" . json_encode( $uploaded ) . "' WHERE configuration_ref = 'config_one'" );
$world->db->exec( "INSERT INTO wp_free_library_source_configurations (source_uuid, configuration_ref, configuration_generation) VALUES ('" . REMOVED_SOURCE . "', 'config_before', 1)" );
proposal_store_same( array( 0, 2 ), array( $removal->store->counts( REMOVED_SOURCE, false )['others'], $removal->store->reading_items( 1 ) ), 'nobody has worked on the drafts, which read their files there' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$world->db->exec( "UPDATE wp_free_library_items SET content_revision = content_revision + 1 WHERE id = {$removal->item['Begun']}" );
$removal->job();
proposal_store_same( array( array( $removal->item['Begun'] ), 1 ), array( array_map( 'intval', $world->column( 'SELECT id FROM wp_free_library_items' ) ), $removal->store->reading_items( 1 ) ), 'a draft that somebody has begun to work on meanwhile keeps its file' );
proposal_store_same( array( array(), array(), 1 ), array( $removal->deleted, $removal->removed, $removal->rows( 'catalogue_sources', "id = 1 AND enabled = 1 AND readiness_state = 'unavailable' AND configuration_generation = 3" ) ), 'so the folder stays, and the source with it' );
proposal_store_same( 1, $removal->rows( 'source_configurations', "source_uuid = '" . REMOVED_SOURCE . "' AND configuration_generation = 3" ), 'its settings can be read as before' );
$world->db->exec( "UPDATE wp_free_library_source_links SET link_mode = 'copied'" );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( array( $uploaded['folder'] ), array( REMOVED_SOURCE ), 1, 0 ), array( $removal->deleted, $removal->removed, $removal->rows( 'items' ), $removal->rows( 'source_objects', 'source_id = 1' ) ), 'once its file is copied, both go and the draft stays' );

// With damaged settings the files that items read say whose folder it is.
foreach ( array( 'a' => true, 'b' => false ) as $letter => $stays ) {
	$removal = new Removal_World( array( 'Begun' ) );
	$removal->add( 'Begun' );
	$db = $removal->world->db;
	proposal_store_same( 'books', $removal->store->folder_that_is_read( REMOVED_SOURCE ), 'the folder that is read' );
	$db->exec( "UPDATE wp_free_library_catalogue_sources SET source_type = 'local_mount' WHERE id = 1" );
	$db->exec( "UPDATE wp_free_library_source_configurations SET payload = '{' WHERE configuration_ref = 'config_one'" );
	$db->exec( "UPDATE wp_free_library_source_objects SET locator_ref = '" . str_repeat( $letter, 32 ) . "/1.epub' WHERE source_id = 1" );
	$db->exec( 'UPDATE wp_free_library_items SET content_revision = content_revision + 1' );
	$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
	$removal->job();
	proposal_store_same( array( array(), $stays ? array() : array( REMOVED_SOURCE ), 1 ), array( $removal->deleted, $removal->removed, $removal->rows( 'items' ) ), $stays ? 'an uploaded folder stays, and the source with it' : 'a folder of the server does not hold it up' );
	$db->exec( "UPDATE wp_free_library_source_links SET link_mode = 'copied'" );
	proposal_store_same( '', $removal->store->folder_that_is_read( REMOVED_SOURCE ), 'nothing is read there any more' );
	if ( $stays ) {
		$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
		$removal->job();
		proposal_store_same( array( REMOVED_SOURCE ), $removal->removed, 'once the file is copied, the source goes' );
	}
}
$removal->world->db->fail_read = 'o.locator_ref';
proposal_store_same( null, $removal->store->folder_that_is_read( REMOVED_SOURCE ), 'without an answer nobody knows' );

// Any other folder is not the Library's to delete, and items lose their files there as they are told.
$removal = new Removal_World( array( 'Elsewhere' ) );
$removal->add( 'Elsewhere' );
$removal->world->db->exec( "UPDATE wp_free_library_catalogue_sources SET source_type = 'local_mount' WHERE id = 1" );
$removal->world->db->exec( 'UPDATE wp_free_library_items SET content_revision = content_revision + 1' );
$removal->world->db->exec( "UPDATE wp_free_library_source_configurations SET payload = '{\"mount_alias\":\"books\",\"folder\":\"" . str_repeat( 'a', 32 ) . "\"}' WHERE configuration_ref = 'config_one'" );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( array(), array( REMOVED_SOURCE ), 1 ), array( $removal->deleted, $removal->removed, $removal->rows( 'items' ) ), 'a folder of the server is left alone' );

// A file that was added to an item and then copied into the Library is not taken back.
$removal = new Removal_World( array( 'Extra' ) );
$world   = $removal->world;
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
$added = $world->accept( 'Extra', 'attach', 50 );
proposal_store_same( 'done', $world->run( $added )['state'], 'a file is added to the item' );
$world->db->exec( "UPDATE wp_free_library_source_links SET link_mode = 'copied'" );
$world->take_back( 'Extra' );
$world->run( $added );
proposal_store_same( array( 'applied', 'touched', 1, 1 ), array( $world->reservation( $added )['state'], $world->reservation( $added )['progress']['reason'], $removal->rows( 'item_versions' ), $removal->rows( 'source_links' ) ), 'it stays with its item' );

// The draft's files and details say where they came from.
Free_Library_Origins::$files   = array();
Free_Library_Origins::$details = array();
$world = new Draft_World();
$world->file(
	1,
	'books/poems/Old  Poems (2).epub',
	'Old Poems',
	array(),
	array(
		'isbn'    => array( '9780306406157' ),
		'origins' => array(
			'title'   => 'epub',
			'authors' => 'epub',
			'isbn'    => 'epub',
		),
	)
);
$world->review->scan();
$world->db->exec( "UPDATE wp_free_library_catalogue_sources SET label = 'Shelf'" );
$world->db->exec( "UPDATE wp_free_library_source_objects SET modified_at = '2025-01-02 03:04:05'" );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET full_hash = '" . str_repeat( 'a', 32 ) . "'" );
// As after a lookup gave the publisher, and somebody corrected the title.
$stored                        = json_decode( $world->column( 'SELECT payload FROM wp_free_library_source_proposals' )[0], true );
$stored['fields']['publisher'] = 'Press';
$stored['origins']['publisher'] = 'lookup';
$stored['edits']               = array( 'title' => 'Old Poems, revised' );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = '" . SQLite3::escapeString( json_encode( $stored ) ) . "'" );
$world->db->exec( "INSERT INTO wp_free_library_source_lookups (identifier_kind, identifier, state, record, provider, looked_up_at) VALUES ('isbn', '9780306406157', 'found', '{\"title\":\"Old Poems\",\"publisher\":\"Press\"}', 'openlibrary', '2026-02-03 04:05:06')" );
// Another book by the same publisher, whose number stands in the file too, was asked about first.
$stored['fields']['isbn'] = array_values( array_unique( array_merge( array( '9780140449136' ), (array) $stored['fields']['isbn'] ) ) );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = '" . SQLite3::escapeString( json_encode( $stored ) ) . "'" );
$world->db->exec( "INSERT INTO wp_free_library_source_lookups (identifier_kind, identifier, state, record, provider, looked_up_at) VALUES ('isbn', '9780140449136', 'found', '{\"title\":\"A Garden Book\",\"publisher\":\"Press\"}', 'crossref', '2026-01-01 00:00:00')" );
$id = $world->accept( 'Old Poems, revised' );

Free_Library_Origins::$fails = true;
proposal_store_same( array( 'retry', 'origin_write_failed' ), array_values( $world->run( $id ) ), 'a draft whose record cannot be written is tried again' );
proposal_store_same( 0, $world->written()[1], 'and no version is left of it' );
Free_Library_Origins::$fails = false;
Free_Library_Origins::$files = array();
Free_Library_Origins::$details = array();
proposal_store_same( 'done', $world->run( $id )['state'], 'the next try makes the draft' );
proposal_store_same( array( 1, 1 ), array( count( Free_Library_Origins::$files ), count( Free_Library_Origins::$details ) ), 'with one record of its file and one of its details' );
list( $version, $origin, $again ) = Free_Library_Origins::$files[0];
proposal_store_same(
	array(
		'route'        => 'source',
		'place'        => 'Shelf',
		'name'         => 'Old  Poems (2).epub',
		'user_id'      => DRAFT_ACTOR,
		'size_bytes'   => 100,
		'facts'        => array(
			'folder'   => 'books/poems',
			'modified' => '2025-01-02T03:04:05Z',
		),
		'content_hash' => 'xxh128:' . str_repeat( 'a', 32 ),
	),
	$origin,
	'the file is recorded as it is in its source'
);
proposal_store_same( array( (int) $world->column( 'SELECT id FROM wp_free_library_item_versions' )[0], false ), array( $version, $again ), 'for its new version' );
$details = Free_Library_Origins::$details[0][1];
proposal_store_same( array( 'source', 'Shelf', '' ), array( $details['route'], $details['place'], $details['name'] ), 'the details are from the source' );
proposal_store_same( array( 'entered', 'epub', 'epub', 'lookup' ), array( $details['facts']['fields']['title'], $details['facts']['fields']['authors'], $details['facts']['fields']['isbn'], $details['facts']['fields']['publisher'] ), 'each detail says where it came from' );
proposal_store_assert( ! isset( $details['facts']['fields']['description'] ), 'a detail without a value says nothing' );
proposal_store_same( array( array( 'provider' => 'openlibrary', 'at' => '2026-02-03T04:05:06Z' ) ), $details['facts']['lookups'], 'and which catalogue was asked when' );

// A file that takes its old place adds a record; the item's details keep theirs.
Free_Library_Origins::$files   = array();
Free_Library_Origins::$details = array();
$world                         = $removed( array( 5 => array( 'epub', 'a.epub', 'main', 'ready' ) ) );
$world->run( $attach( $world, array( 'a.epub' ) ) );
proposal_store_same( array( array( 5, true ) ), array_map( static fn( array $call ): array => array( $call[0], $call[2] ), Free_Library_Origins::$files ), 'a version that takes a file again keeps its first record too' );
proposal_store_same( array(), Free_Library_Origins::$details, 'an item that was there gets no record of its details' );

// From an imported list, the details name the list's file.
Free_Library_Origins::$details = array();
$world                         = new Draft_World();
$world->db->exec( "UPDATE wp_free_library_catalogue_sources SET label = 'My list', configuration_ref = 'list_one'" );
$world->db->exec( "INSERT INTO wp_free_library_source_configurations (configuration_ref, payload) VALUES ('list_one', '{\"name\":\"books.csv\"}')" );
$report  = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
$imports = new Free_Library_Catalogue_Import_Job_Handler(
	new class( array( 'records' => 1 ) + $configuration ) {
		public function __construct( private array $configuration ) {}
		public function read_configuration( array $request ): array {
			return array( 'state' => 'ok', 'reason_code' => 'accepted', 'source' => array( 'configuration_generation' => 1, 'enabled' => true ), 'configuration' => $this->configuration );
		}
	},
	new Free_Library_Catalogue_Import_Store( $world->db, 'wp_', static fn(): array => $report ),
	new class( "Type,Title,Author\nbook,Listed Book,Ann Example\n" ) {
		public function __construct( private string $csv ) {}
		public function bytes( string $upload ): ?string {
			return $this->csv;
		}
		public function delete( string $upload ): void {}
	},
	$world->review->matcher,
	static fn(): array => array()
);
$imports->handle( array( 'command' => Free_Library_Catalogue_Import_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1 ) ) );
$world->run( $world->accept( 'Listed Book' ) );
$details = Free_Library_Origins::$details[0][1] ?? array();
proposal_store_same( array( 'list', '', 'books.csv', 'catalogue' ), array( $details['route'] ?? null, $details['place'] ?? null, $details['name'] ?? null, $details['facts']['fields']['title'] ?? null ), 'the details of a listed work are from the list' );

// Works of a source that belongs to somebody are written by its owner and start private.
$GLOBALS['draft_options']['free_library_own_works'] = 'on';
$world        = new Draft_World();
$world->cover = array( 'state' => 'ok', 'bytes' => 'image' );
$world->owner = 8;
$world->writer->expected_user = 8;
$world->file( 1, 'books/owned.epub', 'Owned', array(), array( 'has_cover' => true ) );
$world->review->scan();
$id = $world->accept( 'Owned' );
proposal_store_same( 'done', $world->run( $id )['state'], 'a work of an owned source is made' );
$own = $world->writer->created[0];
proposal_store_same(
	array( 'private', 1, 'default', 0, 'draft' ),
	array( $own['visibility'], $own['is_unlisted'], $own['access_level'], $own['post_to_activity'], $own['status'] ),
	'a new item of an owned source is private, unlisted, default access, and not posted'
);
$item_id = $world->reservation( $id )['item_id'];
$stored  = $world->db->db->querySingle( "SELECT author_id, visibility, is_unlisted, access_level, post_to_activity FROM wp_free_library_items WHERE id = {$item_id}", true );
proposal_store_same(
	array( 8, 'private', 1, 'default', 0 ),
	array( (int) $stored['author_id'], $stored['visibility'], (int) $stored['is_unlisted'], $stored['access_level'], (int) $stored['post_to_activity'] ),
	'the stored item belongs to the owner and stays private'
);
proposal_store_same( 8, (int) $world->column( "SELECT author_id FROM wp_free_library_item_versions WHERE item_id = {$item_id}" )[0], 'the version belongs to the writer' );
proposal_store_same( array( DRAFT_ACTOR, DRAFT_ACTOR ), array( (int) $world->column( "SELECT created_by FROM wp_free_library_source_links WHERE item_id = {$item_id}" )[0], Free_Library_Origins::$files[0][1]['user_id'] ), 'the link and the origin record stay the actor\'s' );
proposal_store_same( 8, $world->writer->users['create'][0], 'the item was made as the owner' );
proposal_store_same( 8, $world->writer->users['update'][0], 'the cover was attached as the owner' );
proposal_store_same( array( 8, $item_id ), $world->may_edit_asked[0], 'may_edit was asked about the owner' );
$published = $world->review->decide( 'publish', array( $world->review->row( 'Owned', 'added' ) ) );
proposal_store_same( array( 'ok', 1 ), array( $published['state'], $published['done'] ), 'the owner\'s draft is published by the reviewer' );
proposal_store_same( array( 'publish' ), $world->column( "SELECT status FROM wp_free_library_items WHERE id = {$item_id}" ), 'the work is published' );
proposal_store_same( 8, $world->writer->users['update'][1], 'the publication acts as the owner' );
proposal_store_same( array( 8, $item_id ), $world->may_edit_asked[1], 'the publication asks may_edit about the owner' );

// Taking back a draft of an owned source acts as the owner.
$world        = new Draft_World();
$world->owner = 8;
$world->writer->expected_user = 8;
$world->file( 1, 'books/owned.epub', 'Owned' );
$world->review->scan();
$id      = $world->accept( 'Owned' );
$world->run( $id );
$item_id = $world->reservation( $id )['item_id'];
$world->take_back( 'Owned' );
proposal_store_same( 'done', $world->run( $id )['state'], 'an untouched draft of an owned source is taken back' );
proposal_store_same( array( 8 ), $world->writer->users['delete'] ?? array(), 'the deletion acts as the owner' );
proposal_store_same( array( 8, $item_id ), end( $world->may_edit_asked ), 'taking back asks may_edit about the owner' );

// When the owner may not own, the work is given back and nothing is written.
foreach ( array( 'owner gone' => 99, 'owner may not own' => 8, 'own books off' => 8 ) as $label => $owner ) {
	$GLOBALS['draft_options'] = 'own books off' === $label ? array() : array( 'free_library_own_works' => 'on' );
	$world        = new Draft_World();
	$world->owner = $owner;
	$world->may_own = 'owner may not own' !== $label;
	$world->file( 1, 'books/owned.epub', 'Owned' );
	$world->review->scan();
	$id = $world->accept( 'Owned' );
	$world->run( $id );
	proposal_store_same(
		array( 'returned', 'owner', 0, array( 0, 0, 0, 0 ) ),
		array( $world->reservation( $id )['state'], $world->reservation( $id )['progress']['reason'], count( $world->writer->created ), $world->written() ),
		"{$label}: the work is given back with reason owner and nothing is written"
	);
}
$GLOBALS['draft_options']['free_library_own_works'] = 'on';

// Matching counts one's own private work and everybody's, never somebody else's private work.
$world        = new Draft_World();
$world->owner = 8;
$world->writer->expected_user = 8;
foreach ( array( 1 => array( 'Other', '10.1000/other' ), 2 => array( 'Own', '10.1000/own' ), 3 => array( 'Open', '10.1000/open' ) ) as $number => list( $title, $doi ) ) {
	$world->file( $number, "books/{$number}.epub", $title, array(), array( 'doi' => $doi, 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'doi' => 'epub' ) ) );
}
$world->review->scan( 8 );
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, status, author_id, visibility) VALUES (201, 'Other Private', '', '10.1000/other', 'publish', 99, 'private'), (202, 'Own Private', '', '10.1000/own', 'publish', 8, 'private'), (203, 'Public Book', '', '10.1000/open', 'publish', 99, 'public')" );
$other = $world->accept( 'Other' );
$own   = $world->accept( 'Own' );
$open  = $world->accept( 'Open' );
$world->run( $other );
$world->run( $own );
$world->run( $open );
$created = count( $world->writer->created );
proposal_store_same( array( 'applied', 1 ), array( $world->reservation( $other )['state'], $created ), 'somebody else\'s private book does not count as a match' );
proposal_store_same( array( 'returned', 'known_now', 202 ), array( $world->reservation( $own )['state'], $world->reservation( $own )['progress']['reason'], $world->reservation( $own )['payload']['matches'][0]['item_id'] ?? null ), 'one\'s own private book counts' );
proposal_store_same( array( 'returned', 'known_now', 203 ), array( $world->reservation( $open )['state'], $world->reservation( $open )['progress']['reason'], $world->reservation( $open )['payload']['matches'][0]['item_id'] ?? null ), 'everybody\'s book counts' );
// Joining files to an existing item asks may_edit about the owner, as the writer.
$world        = new Draft_World();
$world->owner = 8;
$world->writer->expected_user = 8;
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
$world->file( 1, 'books/attach.epub', 'Tale' );
$world->review->scan();
$id = $world->accept( 'Tale', 'attach', 50 );
$world->run( $id );
proposal_store_same( array( 'applied', 50, array( array( 8, 50 ) ) ), array( $world->reservation( $id )['state'], $world->reservation( $id )['item_id'], $world->may_edit_asked ), 'an owned source joins an item only as the owner may edit it' );
$world          = new Draft_World();
$world->owner   = 8;
$world->writer->expected_user = 8;
$world->forbidden = array( 50 );
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, language_code, content_revision) VALUES (50, 'Held', 'publish', 'de', 4)" );
$world->file( 1, 'books/attach.epub', 'Tale' );
$world->review->scan();
$id = $world->accept( 'Tale', 'attach', 50 );
$world->run( $id );
proposal_store_same( array( 'returned', 'refused', array( array( 8, 50 ) ) ), array( $world->reservation( $id )['state'], $world->reservation( $id )['progress']['reason'], $world->may_edit_asked ), 'an item its owner may not edit is refused, and the actor is not asked in their place' );

// Removing a source takes the drafts of its owner back as the owner, and takes away its entry.
$GLOBALS['draft_options'] = array(
	'free_library_own_works'        => 'on',
	'free_library_source_owners'    => array( REMOVED_SOURCE => 8 ),
);
$removal = new Removal_World( array( 'Owned' ) );
$world   = $removal->world;
$world->owner = 8;
$world->writer->expected_user = 8;
$removal->add( 'Owned' );
proposal_store_same( array( 8, 'private' ), array( $world->writer->users['create'][0], $world->writer->created[0]['visibility'] ), 'the source owner made the draft' );
$removal->store->mark( REMOVED_SOURCE, DRAFT_ACTOR );
$removal->job();
proposal_store_same( array( 0, array( 8 ), array( REMOVED_SOURCE ), false ), array( $removal->rows( 'items' ), $world->writer->users['delete'] ?? array(), $removal->removed, array_key_exists( REMOVED_SOURCE, $GLOBALS['draft_options']['free_library_source_owners'] ?? array() ) ), 'taking the source away takes its owner\'s draft back as the owner and clears the owner entry' );

// A reservation on its way counts as work for changing the owner of a source.
$removal = new Removal_World( array( 'Waiting' ) );
proposal_store_same( false, $removal->store->has_work( REMOVED_SOURCE ), 'a source with nothing on its way has no work' );
$removal->add( 'Waiting', false );
proposal_store_same( true, $removal->store->has_work( REMOVED_SOURCE ), 'a reservation on its way counts as work' );

$GLOBALS['draft_options'] = array();

echo "PASS: source draft service\n";
