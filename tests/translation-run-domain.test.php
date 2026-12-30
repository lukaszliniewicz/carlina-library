<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Proves the production translation-run bridge preserves published snapshots.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal WordPress error double. */
class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param mixed  $data Data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}

	/** @return string */
	public function get_error_message(): string {
		return $this->message;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

/** @param mixed $value Candidate. */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

function get_option( $name, $fallback = false ) { return $fallback; }
/** @return int */
function get_current_user_id(): int {
	return 1;
}

/** @return bool */
function free_library_localization_migration_ready(): bool {
	return true;
}

/** @return array<int,array<string,mixed>> */
function free_library_get_content_language_records(): array {
	return array( array( 'language_code' => 'pl', 'enabled' => true ) );
}

/** @return true */
function free_library_assert_item_library_writable( $item_or_id ) {
	unset( $item_or_id );
	return true;
}

/**
 * @param mixed $item_or_id Item.
 * @param mixed $params Params.
 * @param mixed $user_id User.
 */
function free_library_user_can_edit_item( $item_or_id, $params = array(), $user_id = 0 ): bool {
	unset( $item_or_id, $params, $user_id );
	++$GLOBALS['domain_edit_calls'];
	return ! isset( $GLOBALS['domain_edit_allowed'] ) || (bool) $GLOBALS['domain_edit_allowed'];
}

/**
 * @param int    $user       User ID.
 * @param string $capability Capability.
 */
function user_can( int $user, string $capability ): bool {
	return ! empty( $GLOBALS['domain_capabilities'][ $user ][ $capability ] );
}

/**
 * @param mixed $type Time type.
 */
function current_time( $type ): string {
	unset( $type );
	return '2026-11-13 12:00:00';
}

/** @param mixed $value Value. */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/** @param mixed $value Value */
function absint( $value ): int {
	return abs( (int) $value );
}

/** @param string $value Value. */
function wp_slash( string $value ): string {
	return addslashes( $value );
}

/** @param string $key Key. */
function sanitize_key( string $key ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $key ) );
}

/** @param string $value Value. */
function sanitize_text_field( string $value ): string {
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $value ) ) );
}

/** @param string $value Value. */
function wp_kses_post( string $value ): string {
	return $value;
}

/**
 * @param mixed $value Value.
 * @param int   $flags Flags.
 */
function wp_json_encode( $value, int $flags = 0 ): string {
	return (string) json_encode( $value, $flags );
}

/** Checked cache completion double. */
final class Free_Library_Public_Cache_Completion {
	/** @return bool */
	public static function complete(): bool {
		return true;
	}
}

/** Idle transaction-state double. */
final class Free_Library_Transaction_State {
	/**
	 * @param object $database Database.
	 * @return bool
	 */
	public static function is_active( $database ): bool {
		unset( $database );
		return false;
	}
}

/** Table-name double. */
final class Free_Library_Database {
	/** @return self */
	public static function instance(): self {
		return new self();
	}

	/**
	 * @param string $name Logical table.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		$map = array(
			'items'                   => 'wp_free_library_items',
			'item_localizations'      => 'wp_free_library_item_localizations',
			'item_localization_versions' => 'wp_free_library_item_localization_versions',
			'terms'                   => 'wp_free_library_terms',
			'term_relationships'      => 'wp_free_library_term_relationships',
			'collection_relationships' => 'wp_free_library_collection_relationships',
		);
		return $map[ $name ] ?? 'wp_free_library_items';
	}
}

/**
 * In-memory localization database double.
 */
final class Translation_Domain_Test_DB {
	/** @var string */
	public string $last_error = '';
	/** @var array<string,mixed> */
	public array $item = array();
	/** @var array<string,mixed> */
	public array $localization = array();
	/** @var list<array<string,mixed>> */
	public array $updates = array();
	/** @var bool */
	public bool $missing = false;
	/** @var bool */
	public bool $fail_col = false;
	/** @var bool */
	public bool $fail_var = false;
	/** @var list<array<string,mixed>> */
	public array $items = array();
	/** @var array<int,array<string,mixed>> */
	public array $localizations_by_item = array();
	/** @var list<string> */
	public array $queries = array();
	/** @var list<array<string,mixed>> */
	public array $selector_rows = array();
	/** @var array<string,mixed>|null */
	public ?array $selector_overview_row = null;

	/** @var array<string,mixed>|null */
	public ?array $check_overview_row = null;
	/** @var list<array<string,mixed>> */
	public array $linked_rows = array();
	/** @var list<string> */
	public array $terms = array( 'book' );

	/**
	 * @param string $sql SQL.
	 * @return list<string>
	 */
	public function get_col( string $sql ): array {
		$this->last_error = '';
		if ( $this->fail_col ) {
			$this->last_error = 'injected read failure';
			return array();
		}
		$this->queries[]  = $sql;
		return $this->terms;
	}

	/**
	 * @param string $value LIKE value.
	 * @return string
	 */
	public function esc_like( string $value ): string {
		return addcslashes( $value, '_%\\' );
	}

	/**
	 * @param string $sql SQL.
	 * @param mixed  ...$args Arguments.
	 */
	public function prepare( string $sql, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = array_values( $args[0] );
		}
		foreach ( $args as $arg ) {
			$sql = (string) preg_replace_callback(
				'/%[ids]/',
				static function ( array $match ) use ( $arg ): string {
					if ( '%i' === $match[0] ) {
						return (string) $arg;
					}
					return '%d' === $match[0] ? (string) (int) $arg : "'" . (string) $arg . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	/**
	 * @param string $sql SQL.
	 * @return string|null
	 */
	public function get_var( string $sql ) {
		$this->last_error = '';
		if ( $this->fail_var ) {
			$this->last_error = 'injected read failure';
			return null;
		}
		if ( str_contains( $sql, 'SHOW TABLES LIKE' ) ) {
			return 'wp_free_library_item_localizations';
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @param mixed  $mode Mode.
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $mode = null ): ?array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'SUM(CASE WHEN is_missing' ) ) {
			return $this->selector_overview_row;
		}
		if ( str_contains( $sql, 'COUNT(*) AS total FROM (SELECT i.id' ) ) {
			return $this->check_overview_row;
		}
		if ( str_contains( $sql, 'item_id IN (' ) ) {
			return $this->localization_totals( $sql );
		}
		if ( str_contains( $sql, 'wp_free_library_items' ) && str_contains( $sql, 'WHERE id = ' ) ) {
			if ( $this->missing ) {
				return null;
			}
			preg_match( '/WHERE id = (\d+)/', $sql, $id );
			$item_id = (int) ( $id[1] ?? 0 );
			foreach ( $this->items as $row ) {
				if ( (int) ( $row['id'] ?? 0 ) === $item_id ) {
					return $row;
				}
			}
			return $this->item;
		}
		if ( str_contains( $sql, 'wp_free_library_item_localizations' ) && str_contains( $sql, 'item_id = ' ) ) {
			return array() === $this->localization ? null : $this->localization;
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @param mixed  $mode Mode.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_results( string $sql, $mode = null ): array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'SELECT id, lms_mode, extra_data FROM' ) ) {
			$rows = $this->linked_rows;
			if ( preg_match( '/WHERE id > (\d+)/', $sql, $marker_after ) ) {
				$rows = array_values( array_filter( $rows, static fn( array $row ): bool => (int) $row['id'] > (int) $marker_after[1] ) );
			}
			if ( preg_match( '/LIMIT (\d+)/', $sql, $marker_limit ) ) {
				$rows = array_slice( $rows, 0, (int) $marker_limit[1] );
			}
			return $rows;
		}
		if ( str_contains( $sql, 'LEFT JOIN' ) && str_contains( $sql, 'i.id >' ) ) {
			return $this->selector_rows;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_items' ) ) {
			$rows = $this->items;
			if ( preg_match( '/WHERE id > (\d+)/', $sql, $items_after ) ) {
				$rows = array_values( array_filter( $rows, static fn( array $row ): bool => (int) $row['id'] > (int) $items_after[1] ) );
			}
			if ( preg_match( '/LIMIT (\d+)/', $sql, $items_limit ) ) {
				$rows = array_slice( $rows, 0, (int) $items_limit[1] );
			}
			// Return only the selected columns, as the database would, so a
			// column the predicate needs cannot silently go missing.
			if ( ! preg_match( '/^SELECT (.+?) FROM /', $sql, $select ) || '*' === trim( $select[1] ) ) {
				return $rows;
			}
			$columns = array_flip( array_map( 'trim', explode( ',', $select[1] ) ) );
			return array_map(
				static function ( array $row ) use ( $columns ): array {
					return array_intersect_key( $row, $columns );
				},
				$rows
			);
		}
		return array();
	}

	/**
	 * Answer one localisation aggregate over the prepared ID list.
	 *
	 * @param string $sql SQL.
	 * @return array<string,int>
	 */
	private function localization_totals( string $sql ): array {
		preg_match( "/language_code = '([^']*)'/", $sql, $language );
		preg_match( '/item_id IN \(([^)]*)\)/', $sql, $ids );
		$totals = array(
			'stored'    => 0,
			'draft'     => 0,
			'in_review' => 0,
			'published' => 0,
			'stale'     => 0,
		);
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) ( $ids[1] ?? '' ) ) ), 'strlen' ) as $id ) {
			$row = $this->localizations_by_item[ (int) $id ] ?? null;
			if ( ! is_array( $row ) || ( $row['language_code'] ?? '' ) !== ( $language[1] ?? '' ) ) {
				continue;
			}
			++$totals['stored'];
			$status = (string) ( $row['workflow_status'] ?? '' );
			if ( isset( $totals[ $status ] ) && 'stored' !== $status ) {
				++$totals[ $status ];
			}
			if ( ! empty( $row['is_stale'] ) ) {
				++$totals['stale'];
			}
		}
		return $totals;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data Values.
	 * @param array<string,mixed> $where Match.
	 * @return int
	 */
	public function update( string $table, array $data, array $where ): int {
		unset( $table );
		$this->last_error     = '';
		$this->updates[]      = array( 'data' => $data, 'where' => $where );
		$this->localization   = array_replace( $this->localization, $data );
		return 1;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data Row.
	 * @return int
	 */
	public function insert( string $table, array $data ): int {
		unset( $table );
		$this->last_error   = '';
		$this->localization = $data;
		return 1;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/free-library-language-normalization.php';
require_once $root . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';
require_once $root . '/free-library/includes/services/class-free-library-translation-run-domain.php';

$GLOBALS['wpdb']                = new Translation_Domain_Test_DB();
$db                             = $GLOBALS['wpdb'];
$GLOBALS['domain_edit_calls']   = 0;
$GLOBALS['domain_capabilities'] = array();
$db->item                       = array(
	'id'               => 1,
	'language_code'    => 'en',
	'title'            => 'Source title',
	'description'      => '<p>Hello <a href="https://example.test/a">world</a></p>',
	'content_revision' => 5,
	'status'           => 'publish',
	'author_id'        => 1,
	'managed_by'       => 'library',
);
$db->localization = array(
	'id'                    => 9,
	'item_id'               => 1,
	'language_code'         => 'pl',
	'title'                 => 'Stary tytuł',
	'description'           => '<p>Stary opis</p>',
	'workflow_status'       => 'published',
	'source_hash'           => 'old-hash',
	'is_stale'              => 0,
	'provenance'            => 'manual',
	'managed_by'            => 'library',
	'external_source_id'    => null,
	'content_revision'      => 3,
	'translator_id'         => 1,
	'reviewer_id'           => 0,
	'published_title'       => 'Opublikowany tytuł',
	'published_description' => '<p>Opublikowany opis</p>',
	'published_source_hash' => 'published-hash',
	'published_revision'    => 3,
	'published_at'          => '2026-01-01 00:00:00',
	'date_created'          => '2026-01-01 00:00:00',
	'date_modified'         => '2026-01-01 00:00:00',
);

/**
 * Scripted localization service for the run domain's publication path.
 *
 * It answers exactly the three calls the domain makes and records them, so the
 * create-then-publish sequence is proved on the real domain rather than on a
 * double of the domain itself.
 */
final class Translation_Domain_Scripted_Localization extends Free_Library_Localization_Service {
	/** @var list<mixed> */
	public array $calls = array();
	/** @var array<string,mixed>|null */
	public ?array $row = null;
	/** @var array<string,mixed> */
	public array $item = array();
	/** @var array<string,mixed>|WP_Error|null */
	public $save_result = null;
	/** @var array<string,mixed>|WP_Error|null */
	public $publish_result = null;
	/** @var array<string,mixed> */
	public array $publication_facts = array();

	/**
	 * @param mixed $item_id Item.
	 * @return array<string,mixed>|WP_Error|null
	 */
	public function get_item_row( $item_id ) {
		unset( $item_id );
		$this->calls[] = 'get_item_row';
		return $this->item;
	}

	/**
	 * @param mixed $item_id Item.
	 * @param mixed $language_code Language.
	 * @return array<string,mixed>|WP_Error|null
	 */
	public function get_localization( $item_id, $language_code ) {
		unset( $item_id, $language_code );
		$this->calls[] = 'get_localization';
		return $this->row;
	}

	/**
	 * @param mixed               $item_id Item.
	 * @param mixed               $language_code Language.
	 * @param array<string,mixed> $data Data.
	 * @param string|null         $channel Channel.
	 * @return array<string,mixed>|WP_Error
	 */
	public function save_localization( $item_id, $language_code, array $data, ?string $channel = null ) {
		$this->calls[] = array( 'save', $data, $channel );
		if ( $this->save_result instanceof WP_Error ) {
			return $this->save_result;
		}
		$this->row = array(
			'id'                 => 4,
			'item_id'            => (int) $item_id,
			'language_code'      => (string) $language_code,
			'title'              => (string) ( $data['title'] ?? '' ),
			'description'        => (string) ( $data['description'] ?? '' ),
			'content_revision'   => (int) ( $data['expected_revision'] ?? 0 ) + 1,
			'published_revision' => 0,
		);
		return $this->row;
	}

	/**
	 * @param mixed               $item_id Item.
	 * @param mixed               $language_code Language.
	 * @param array<string,mixed> $data Data.
	 * @param string|null         $channel Channel.
	 * @param int                 $owner Owner.
	 * @param string              $worker Worker.
	 * @param bool                $replace_person_version Replace.
	 * @return array<string,mixed>|WP_Error
	 */
	public function publish_localization( $item_id, $language_code, array $data, ?string $channel = null, int $owner = 0, string $worker = '', bool $replace_person_version = false, array $publication_facts = array() ) {
		unset( $item_id, $language_code, $data, $channel, $owner, $worker, $replace_person_version );
		$this->publication_facts = $publication_facts;
		$this->calls[] = 'publish';
		// The canonical service publishes only an existing row.
		if ( null === $this->row ) {
			return new WP_Error( 'localization_not_found', '', array( 'status' => 404 ) );
		}
		if ( $this->publish_result instanceof WP_Error ) {
			return $this->publish_result;
		}
		return array(
			'content_revision'     => 1,
			'published_version_id' => 7,
			'workflow_status'      => 'published',
		);
	}
}

$service = new Free_Library_Localization_Service();
$domain  = new Free_Library_Translation_Run_Domain( $service );
$failure = 0;
$checks  = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message Message.
 */
function td_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

$snapshot = $domain->snapshot( 1, 'pl', 1 );
td_assert( is_array( $snapshot ) && 3 === $snapshot['expected_revision'], 'snapshot freezes the existing localization revision.' );
td_assert( is_array( $snapshot ) && $snapshot['source_hash'] === $service->get_source_hash( $db->item ), 'snapshot freezes the canonical source hash.' );

// Report 24, defect 3: a run may not overwrite a person's text.
$db->localization['working_written_as'] = 'person';
$refused = $domain->save( 1, 'pl', 'Nowy tytuł', '<p>Witaj <a href="https://example.test/a">świecie</a></p>', $snapshot['source_hash'], 3 );
td_assert( is_wp_error( $refused ) && 'person_version' === $refused->get_error_code(), 'a run save over a person\'s text ends with person_version.' );
td_assert( 409 === (int) ( $refused->get_error_data()['status'] ?? 0 ), 'the person-version refusal is a conflict.' );
td_assert( array() === $db->updates, 'the refused run save writes nothing.' );
td_assert( 'Stary tytuł' === ( $db->localization['title'] ?? null ) && 'published' === ( $db->localization['workflow_status'] ?? null ), 'the person\'s working text and state are unchanged.' );

// A model's working text is still a run's to save.
$db->localization['working_written_as'] = 'model';
$saved = $domain->save( 1, 'pl', 'Nowy tytuł', '<p>Witaj <a href="https://example.test/a">świecie</a></p>', $snapshot['source_hash'], 3 );
td_assert( is_array( $saved ) && 4 === $saved['content_revision'], 'save lands a new draft revision.' );
$update = $db->updates[0]['data'] ?? array();
td_assert( 'mcp' === ( $update['provenance'] ?? null ), 'the run channel supplies mcp provenance.' );
td_assert( 'model' === ( $update['working_written_as'] ?? null ), 'the run channel records a model\'s text.' );
td_assert( ! array_key_exists( 'published_title', $update ) && ! array_key_exists( 'published_description', $update ) && ! array_key_exists( 'published_revision', $update ), 'the bridge never writes published snapshot columns.' );
td_assert( 'Opublikowany tytuł' === $db->localization['published_title'] && '<p>Opublikowany opis</p>' === $db->localization['published_description'] && 3 === $db->localization['published_revision'], 'an existing published snapshot remains live.' );
td_assert( 'draft' === ( $update['workflow_status'] ?? null ), 'the saved draft does not publish itself.' );

$review = $domain->transition_in_review( 1, 'pl', 4 );
td_assert( is_array( $review ) && 'in_review' === ( $db->localization['workflow_status'] ?? null ), 'submit_for_review moves the saved draft into review.' );
td_assert( 'Opublikowany tytuł' === $db->localization['published_title'], 'review still preserves the published snapshot.' );
$run_handed = json_decode( (string) ( $db->localization['handed_in'] ?? '' ), true );
td_assert(
	is_array( $run_handed )
	&& array_key_exists( 'by', $run_handed ) && null === $run_handed['by']
	&& 'agent' === ( $run_handed['via'] ?? null )
	&& array_key_exists( 'worker', $run_handed ) && null === $run_handed['worker']
	&& '' === ( $run_handed['note'] ?? null )
	&& 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) ( $run_handed['at'] ?? '' ) ),
	'a run\'s review ending hands its text in as a model\'s, at a contract time.'
);
$db->localization['workflow_status']  = 'draft';
$db->localization['content_revision'] = 5;
$domain->transition_in_review( 1, 'pl', 5, 'worker-a' );
$run_handed = json_decode( (string) ( $db->localization['handed_in'] ?? '' ), true );
td_assert( is_array( $run_handed ) && 'worker-a' === ( $run_handed['worker'] ?? null ) && array_key_exists( 'by', $run_handed ) && null === $run_handed['by'], 'the run layer passes its worker label through to the hand-in record.' );

$GLOBALS['domain_edit_allowed'] = false;
$forbidden = $domain->snapshot( 1, 'pl', 1 );
td_assert( is_wp_error( $forbidden ) && 'unavailable' === ( $forbidden->get_error_data()['reason'] ?? null ), 'a caller without edit authority receives unavailable.' );
$db->missing = true;
$missing     = $domain->snapshot( 1, 'pl', 1 );
td_assert( is_wp_error( $missing ) && 'unavailable' === ( $missing->get_error_data()['reason'] ?? null ), 'a missing item receives the same unavailable reason.' );
$db->missing = false;
$GLOBALS['domain_edit_allowed'] = true;
$db->item['extra_data'] = wp_json_encode( array( 'lms_course_id' => 5, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) );
$db->item['lms_mode']   = 1;
$owned = $domain->snapshot( 1, 'pl', 1 );
td_assert( is_wp_error( $owned ) && 'lms_owned' === ( $owned->get_error_data()['reason'] ?? null ), 'an editable LMS-owned item reports lms_owned.' );
unset( $db->item['extra_data'], $db->item['lms_mode'] );

$db->localization['content_revision'] = 4;
$backslash = 'Back\slash';
$after_slash = $domain->save( 1, 'pl', $backslash, '<p>' . $backslash . '</p>', $snapshot['source_hash'], 4 );
$slash_update = $db->updates[ count( $db->updates ) - 1 ]['data'];
td_assert( is_array( $after_slash ) && $backslash === ( $slash_update['title'] ?? null ) && '<p>' . $backslash . '</p>' === ( $slash_update['description'] ?? null ), 'slashed input preserves backslashes through save_localization.' );

// The overview counts the run's own population, not an SQL approximation of it.
$GLOBALS['domain_edit_allowed'] = true;
$db->items                      = array(
	array(
		'id'               => 1,
		'language_code'    => 'en',
		'title'            => 'Legacy structural marker',
		'description'      => '<p>Ordinary</p>',
		'content_revision' => 5,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 1,
		'extra_data'       => null,
	),
	array(
		'id'               => 2,
		'language_code'    => 'en',
		'title'            => 'Explicitly linked',
		'description'      => '<p>Linked</p>',
		'content_revision' => 2,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 1,
		'extra_data'       => wp_json_encode( array( 'lms_course_id' => 5, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'course' ) ),
	),
	array(
		'id'               => 3,
		'language_code'    => 'en',
		'title'            => 'LMS managed',
		'description'      => '<p>Owned</p>',
		'content_revision' => 4,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 1,
		'extra_data'       => wp_json_encode( array( 'lms_course_id' => 5, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
	),
	array(
		'id'               => 4,
		'language_code'    => 'en',
		'title'            => 'Ambiguous',
		'description'      => '<p>Ambiguous</p>',
		'content_revision' => 1,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 1,
		'extra_data'       => wp_json_encode( array( 'lms_course_id' => 5, 'lms_entity_type' => 'course' ) ),
	),
	array(
		'id'               => 5,
		'language_code'    => 'pl',
		'title'            => 'Already Polish',
		'description'      => '<p>Polski</p>',
		'content_revision' => 1,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 0,
		'extra_data'       => null,
	),
	array(
		'id'               => 6,
		'language_code'    => 'und',
		'title'            => 'Undefined',
		'description'      => '<p>Undefined</p>',
		'content_revision' => 1,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 0,
		'extra_data'       => null,
	),
	array(
		'id'               => 7,
		'language_code'    => 'en',
		'title'            => 'Missing localization',
		'description'      => '<p>No draft yet</p>',
		'content_revision' => 1,
		'author_id'        => 1,
		'status'           => 'publish',
		'visibility'       => 'public',
		'is_recommendation' => 0,
		'lms_mode'         => 0,
		'extra_data'       => null,
	),
);
$db->localizations_by_item      = array(
	1 => array( 'language_code' => 'pl', 'workflow_status' => 'draft', 'is_stale' => 0 ),
	2 => array( 'language_code' => 'pl', 'workflow_status' => 'published', 'is_stale' => 1 ),
	3 => array( 'language_code' => 'pl', 'workflow_status' => 'published', 'is_stale' => 0 ),
	4 => array( 'language_code' => 'pl', 'workflow_status' => 'in_review', 'is_stale' => 0 ),
	5 => array( 'language_code' => 'pl', 'workflow_status' => 'published', 'is_stale' => 0 ),
);
$queries_before                 = count( $db->queries );
$GLOBALS['domain_edit_calls']   = 0;
$overview                       = $domain->overview( 'pl', 1 );
td_assert(
	array(
		'eligible'  => 3,
		'missing'   => 1,
		'draft'     => 1,
		'in_review' => 0,
		'published' => 1,
		'stale'     => 1,
	) === $overview,
	'overview counts only the shared predicate\'s eligible population.'
);
td_assert( 2 === count( $db->queries ) - $queries_before, 'overview reads one item query and one aggregate, never one query per item.' );
td_assert( count( $db->items ) === $GLOBALS['domain_edit_calls'], 'overview evaluates ordinary authority exactly once per candidate row.' );
$per_item_queries = 0;
foreach ( array_slice( $db->queries, $queries_before ) as $overview_query ) {
	if ( str_contains( $overview_query, 'WHERE id = ' ) ) {
		++$per_item_queries;
	}
}
td_assert( 0 === $per_item_queries, 'overview performs no per-item item read.' );
foreach ( array( 1 => true, 2 => true, 3 => false, 4 => false, 5 => false, 6 => false, 7 => true ) as $item_id => $expected ) {
	$probe = $domain->snapshot( (int) $item_id, 'pl', 1 );
	td_assert( $expected === is_array( $probe ), 'snapshot and overview agree on eligibility for item ' . $item_id . '.' );
}

// The aggregate keeps its exact count expressions, so a typo in one fails here.
$aggregate_sql = '';
foreach ( array_slice( $db->queries, $queries_before ) as $overview_query ) {
	if ( str_contains( $overview_query, 'item_id IN (' ) ) {
		$aggregate_sql = $overview_query;
	}
}
preg_match_all( "/(COUNT\\(\\*\\)|SUM\\( CASE WHEN [a-z_]+ = (?:'[a-z_]+'|\\d+) THEN 1 ELSE 0 END \\)) AS ([a-z_]+)/", $aggregate_sql, $aggregate_matches, PREG_SET_ORDER );
$aggregate_expressions = array();
foreach ( $aggregate_matches as $aggregate_match ) {
	$aggregate_expressions[ $aggregate_match[2] ] = $aggregate_match[1];
}
td_assert(
	array(
		'stored'    => 'COUNT(*)',
		'draft'     => "SUM( CASE WHEN workflow_status = 'draft' THEN 1 ELSE 0 END )",
		'in_review' => "SUM( CASE WHEN workflow_status = 'in_review' THEN 1 ELSE 0 END )",
		'published' => "SUM( CASE WHEN workflow_status = 'published' THEN 1 ELSE 0 END )",
		'stale'     => 'SUM( CASE WHEN is_stale = 1 THEN 1 ELSE 0 END )',
	) === $aggregate_expressions,
	'the overview aggregate keeps its five exact count expressions.'
);

// An editorial selection stays bound to the curation authority the ordinary
// check cannot express, so the single evaluation keeps its verdict.
$db->items[] = array(
	'id'                => 8,
	'language_code'     => 'en',
	'title'             => 'Editorial selection',
	'description'       => '<p>Curated</p>',
	'content_revision'  => 1,
	'author_id'         => 1,
	'status'            => 'publish',
	'visibility'        => 'public',
	'is_recommendation' => 1,
	'lms_mode'          => 0,
	'extra_data'        => wp_json_encode( array( 'recommendation_v1' => array( 'schema_version' => 1, 'kind' => 'editorial' ) ) ),
);
$GLOBALS['domain_capabilities'] = array( 1 => array() );
$editorial_denied               = $domain->snapshot( 8, 'pl', 1 );
td_assert( is_wp_error( $editorial_denied ) && 'unavailable' === ( $editorial_denied->get_error_data()['reason'] ?? null ), 'an editorial selection without curation authority stays ineligible.' );
$GLOBALS['domain_capabilities'] = array( 1 => array( 'manage_options' => true ) );
td_assert( is_array( $domain->snapshot( 8, 'pl', 1 ) ), 'an editorial selection is eligible with curation authority.' );

// Overview must reach the same verdict from its own column list, so the
// selection counts only for a curator.
$editorial_row = array_pop( $db->items );
foreach ( array( 'without' => array(), 'with' => array( 'manage_options' => true ) ) as $authority => $capabilities ) {
	$GLOBALS['domain_capabilities'] = array( 1 => $capabilities );
	$without_row                    = $domain->overview( 'pl', 1 );
	$db->items[]                    = $editorial_row;
	$with_row                       = $domain->overview( 'pl', 1 );
	array_pop( $db->items );
	$expected_gain = 'with' === $authority ? 1 : 0;
	td_assert(
		is_array( $without_row ) && is_array( $with_row ) && $expected_gain === $with_row['eligible'] - $without_row['eligible'],
		'overview counts an editorial selection ' . $authority . ' curation authority exactly as snapshot does.'
	);
}
$db->items[]                    = $editorial_row;
$GLOBALS['domain_capabilities'] = array();

// The selector population is filtered in SQL and its state computed from the
// row's current English and stored fingerprints.
$db->selector_rows = array(
	array(
		'id'               => 1,
		'title'            => 'Missing item',
		'description'      => '',
		'language_code'    => 'en',
		'content_revision' => 1,
		'loc_id'           => null,
		'review_id'        => null,
	),
	array(
		'id'                       => 2,
		'title'                    => 'Changed item',
		'description'              => '',
		'language_code'            => 'en',
		'content_revision'         => 1,
		'loc_id'                   => 5,
		'loc_language'             => 'pl',
		'loc_title'                => 'Stary tytuł',
		'loc_description'          => '',
		'loc_workflow'             => 'published',
		'loc_revision'             => 3,
		'loc_source_hash'          => 'old',
		'published_revision'       => 1,
		'published_title'          => 'Stary tytuł',
		'published_description'    => '',
		'published_source_hash'    => 'old',
		'published_unit_hashes'    => wp_json_encode( array( 'title' => str_repeat( 'a', 64 ) ) ),
		'working_unit_hashes'      => wp_json_encode( array( 'title' => str_repeat( 'a', 64 ) ) ),
		'working_written_as'       => 'model',
		'is_stale'                 => 0,
		'review_id'                => null,
	),
);
$selector_owner = $domain->selector_owner();
td_assert( 'library' === $selector_owner['name'] && array( 'book' ) === $selector_owner['kinds'] && 200 === $selector_owner['max_limit'], 'the selector owner declares the Library type slugs and its ceiling.' );
$candidates = $domain->selector_items( array( 'language' => 'pl', 'states' => array( 'missing', 'source_changed' ), 'pass' => 'translate', 'limit' => 25 ), 0, 1000, 'en', 1 );
td_assert( 2 === count( $candidates ) && true === $candidates[0]['state']['missing'] && false === $candidates[0]['state']['source_changed'], 'a row without a translation is missing.' );
td_assert( false === $candidates[1]['state']['missing'] && true === $candidates[1]['state']['source_changed'], 'a live row whose stored fingerprint is not the current English is source changed.' );
$selector_sql = '';
foreach ( $db->queries as $query ) {
	if ( str_contains( $query, 'i.id >' ) && str_contains( $query, 'LEFT JOIN' ) ) {
		$selector_sql = $query;
	}
}
td_assert( str_contains( $selector_sql, "i.language_code = 'en'" ) && str_contains( $selector_sql, 'lms_mode' ) && str_contains( $selector_sql, "managed_by = 'lms'" ) && str_contains( $selector_sql, 'recommendation_v1' ) && str_contains( $selector_sql, 'item_localization_versions' ), 'the selector population filters its source language and excludes LMS and uncurated editorial items in SQL.' );
td_assert( str_contains( $selector_sql, "mode = 'review' OR written_by IS NOT NULL OR accepted_by IS NOT NULL" ), 'the selector person-version join admits written and accepted versions, not only review mode.' );
td_assert( str_contains( $selector_sql, 'written_by IS NOT NULL' ) && str_contains( $selector_sql, 'accepted_by IS NOT NULL' ), 'the selector person-version join admits written and accepted versions, not only review mode.' );
td_assert(
	str_contains( $selector_sql, "JSON_TYPE(i.extra_data) = 'OBJECT'" )
	&& str_contains( $selector_sql, "JSON_EXTRACT(i.extra_data, '$.lms_course_id') IS NULL" )
	&& str_contains( $selector_sql, "JSON_EXTRACT(i.extra_data, '$.lms_sync_mode') IS NULL" )
	&& str_contains( $selector_sql, "JSON_EXTRACT(i.extra_data, '$.lms_entity_type') IS NULL" )
	&& ! str_contains( $selector_sql, "NOT LIKE '%lms_course_id%'" ),
	'the ownership predicate reads top-level LMS marker keys instead of rejecting any mention of their names.'
);
td_assert( str_contains( $selector_sql, "LOCATE('lms_course_id', BINARY COALESCE(i.extra_data, '')) = 0" ), 'unreadable extra data keeps the classifier s case-sensitive marker hint.' );
$db->selector_overview_row = array( 'total' => 2, 'missing' => 1, 'source_changed' => 1 );
$selector_counts          = $domain->selector_overview( array( 'language' => 'pl', 'states' => array( 'missing', 'source_changed' ), 'pass' => 'translate' ), false, 'en', 1 );
td_assert( array( 'missing' => 1, 'source_changed' => 1 ) === $selector_counts['counts'] && 2 === $selector_counts['total'], 'the overview aggregate answers each selected state and each item once.' );


// The check population joins the live version and compares the working text
// with the live text byte for byte.
$db->check_overview_row = array( 'total' => 3 );
$check_counts           = $domain->check_selector_overview( array( 'language' => 'pl', 'states' => array( 'unchecked' ), 'pass' => 'check' ), 'en', 1 );
td_assert( array( 'unchecked' => 3 ) === $check_counts['counts'] && 3 === $check_counts['total'], 'the check overview answers one aggregate count.' );
$check_sql = '';
foreach ( $db->queries as $query ) {
	if ( str_contains( $query, 'COUNT(*) AS total FROM (SELECT i.id' ) ) {
		$check_sql = $query;
	}
}
td_assert( str_contains( $check_sql, 'BINARY l.title' ) && str_contains( $check_sql, 'BINARY l.description' ), 'the check population compares the working and live texts byte for byte.' );
td_assert( str_contains( $check_sql, 'lv.machine_check' ) && str_contains( $check_sql, "lv.mode = 'model'" ) && str_contains( $check_sql, 'lv.replaced_at IS NULL' ) && str_contains( $check_sql, "COALESCE(l.working_written_as, '') = 'model'" ), 'the check population reads the live version s model text and machine check.' );

// A check candidate maps the live version into the text under check.
$db->selector_rows = array(
	array(
		'id'                    => 3,
		'title'                 => 'Checkable',
		'description'           => '',
		'language_code'         => 'en',
		'content_revision'      => 1,
		'loc_id'                => 9,
		'loc_language'          => 'pl',
		'loc_title'             => 'Tytuł',
		'loc_description'       => '<p>Opis</p>',
		'loc_workflow'          => 'published',
		'loc_revision'          => 4,
		'published_revision'    => 4,
		'published_title'       => 'Tytuł',
		'published_description' => '<p>Opis</p>',
		'published_version_id'  => 7,
		'published_mode'        => 'model',
		'published_unit_hashes' => wp_json_encode( array( 'title' => str_repeat( 'a', 64 ), 'description' => str_repeat( 'b', 64 ) ) ),
		'working_unit_hashes'   => wp_json_encode( array( 'title' => str_repeat( 'a', 64 ), 'description' => str_repeat( 'b', 64 ) ) ),
		'working_written_as'    => 'model',
		'is_stale'              => 0,
		'live_id'               => 7,
		'live_mode'             => 'model',
		'live_check'            => null,
		'live_hashes'           => wp_json_encode( array( 'title' => str_repeat( 'a', 64 ), 'description' => str_repeat( 'b', 64 ) ) ),
		'live_replaced'         => null,
		'review_id'             => null,
	),
);
$check_candidates = $domain->check_selector_items( array( 'language' => 'pl', 'states' => array( 'unchecked' ), 'pass' => 'check', 'limit' => 25 ), 0, 1000, 'en', 1 );
td_assert( 1 === count( $check_candidates ) && 'live' === $check_candidates[0]['check']['text'] && 7 === $check_candidates[0]['check']['version_id'], 'a check candidate binds the live version and its text.' );
td_assert( 'Tytuł' === $check_candidates[0]['check']['current']['title'] && '<p>Opis</p>' === $check_candidates[0]['check']['current']['description'], 'a check candidate carries the live text as the text under check.' );


// A publication creates the missing target row first, then publishes it, on the
// real domain over a scripted service.
$scripted_item  = array(
	'id'               => 1,
	'language_code'    => 'en',
	'title'            => 'Source title',
	'description'      => '<p>Source description</p>',
	'content_revision' => 5,
);
$scripted       = new Translation_Domain_Scripted_Localization();
$scripted->item = $scripted_item;
$scripted_domain = new Free_Library_Translation_Run_Domain( $scripted );
$missing_publish = $scripted_domain->publish( 1, 'pl', 'Nowy tytuł', '<p>Nowy opis</p>', 'hash', 8, 'Model A', false, 5 );
td_assert( is_array( $missing_publish ) && 'published' === ( $missing_publish['workflow_status'] ?? null ), 'a publication of an item with no row answers the publication.' );
td_assert( 5 === ( $scripted->publication_facts['expected_revision'] ?? null ), 'a publication carries the snapshot revision as its fence.' );
$scripted_sequence = array_map(
	static function ( $call ): string {
		return is_array( $call ) ? (string) ( $call[0] ?? '' ) : (string) $call;
	},
	$scripted->calls
);
td_assert( array( 'get_localization', 'get_item_row', 'save', 'publish' ) === $scripted_sequence, 'a publication creates the missing row before it publishes.' );
$scripted_save = array();
foreach ( $scripted->calls as $scripted_call ) {
	if ( is_array( $scripted_call ) && 'save' === ( $scripted_call[0] ?? null ) ) {
		$scripted_save = $scripted_call;
	}
}
td_assert( 5 === ( $scripted_save[1]['expected_revision'] ?? null ) && 'run' === ( $scripted_save[2] ?? null ), 'the created row takes the item revision and the run channel.' );

$existing        = new Translation_Domain_Scripted_Localization();
$existing->item  = $scripted_item;
$existing->row   = array(
	'id'                 => 9,
	'item_id'            => 1,
	'language_code'      => 'pl',
	'title'              => 'Stary tytuł',
	'description'        => '<p>Stary opis</p>',
	'content_revision'   => 3,
	'published_revision' => 0,
);
$existing_domain = new Free_Library_Translation_Run_Domain( $existing );
$existing_domain->publish( 1, 'pl', 'Nowy tytuł', '<p>Nowy opis</p>', 'hash', 8, 'Model A' );
td_assert( array( 'get_localization', 'publish' ) === $existing->calls, 'an existing row publishes without a creation save.' );

$failing               = new Translation_Domain_Scripted_Localization();
$failing->item         = $scripted_item;
$failing->save_result  = new WP_Error( 'localization_revision_conflict', '', array( 'status' => 409 ) );
$failing_domain        = new Free_Library_Translation_Run_Domain( $failing );
$failed_creation       = $failing_domain->publish( 1, 'pl', 'Nowy tytuł', '<p>Nowy opis</p>', 'hash', 8, 'Model A' );
td_assert( is_wp_error( $failed_creation ) && 'localization_revision_conflict' === $failed_creation->get_error_code(), 'a failed creation is returned as the write failure it is.' );
td_assert( ! in_array( 'publish', $failing->calls, true ), 'a failed creation never reaches the publication.' );

$refuser                 = new Translation_Domain_Scripted_Localization();
$refuser->item           = $scripted_item;
$refuser->row            = array(
	'id'                 => 9,
	'item_id'            => 1,
	'language_code'      => 'pl',
	'title'              => 'Stary tytuł',
	'description'        => '<p>Stary opis</p>',
	'content_revision'   => 3,
	'published_revision' => 0,
);
$refuser->publish_result = new WP_Error( 'review_forbidden', '', array( 'status' => 403 ) );
$refuser_domain        = new Free_Library_Translation_Run_Domain( $refuser );
$refused_publish       = $refuser_domain->publish( 1, 'pl', 'Nowy tytuł', '<p>Nowy opis</p>', 'hash', 8, 'Model A' );
td_assert( is_wp_error( $refused_publish ) && 'person_version' === $refused_publish->get_error_code(), 'a refused publication keeps its person mapping.' );

// A failed read is not an empty range or a zero maximum (LIB-R-580).
$db->fail_col = true;
$threw        = false;
try {
	$domain->item_ids_between( 1, 10 );
} catch ( RuntimeException $error ) {
	$threw = true;
}
td_assert( $threw, 'a failed item id range read is not an empty range.' );
$db->fail_col = false;
$db->fail_var = true;
$threw        = false;
try {
	$domain->largest_item_id();
} catch ( RuntimeException $error ) {
	$threw = true;
}
td_assert( $threw, 'a failed largest item id read is not zero.' );
$db->fail_var = false;

// A human-accepted model text is not the text under check (LIB-R-574).
$check_loc = array(
	'item_id'                 => 1,
	'language_code'           => 'pl',
	'published_revision'      => 4,
	'published_mode'          => 'review',
	'working_written_as'      => 'model',
	'title'                   => 'Live title',
	'description'             => 'Live description',
	'published_title'         => 'Live title',
	'published_description'   => 'Live description',
	'working_unit_hashes'     => null,
);
$check_live = array(
	'id'            => 9,
	'mode'          => 'model',
	'machine_check' => null,
	'unit_hashes'   => null,
	'replaced_at'   => null,
);
$check_english = array( 'title' => 'Title', 'description' => 'Description' );
$accepted_input = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $check_english, array() );
td_assert( '' === $accepted_input['text'] && 0 === $accepted_input['version_id'], 'an accepted model text is not offered as the text under check.' );
$check_loc['published_mode'] = 'model';
$model_input = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $check_english, array() );
td_assert( 'live' === $model_input['text'] && 9 === $model_input['version_id'], 'a model-published live text is the text under check.' );
$check_live['replaced_at'] = '2026-12-01 00:00:00';
$replaced_input = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $check_english, array() );
td_assert( '' === $replaced_input['text'], 'a replaced live version is not the text under check.' );

// The overview item read is keyset-paged, not one unbounded read (LIB-R-585).
$db->items = array();
for ( $paged_id = 1; $paged_id <= 501; $paged_id++ ) {
	$db->items[] = array(
		'id'                => $paged_id,
		'language_code'     => 'en',
		'title'             => 'Paged item ' . $paged_id,
		'description'       => '',
		'content_revision'  => 1,
		'author_id'         => 1,
		'status'            => 'publish',
		'visibility'        => 'public',
		'is_recommendation' => 0,
		'lms_mode'          => 0,
		'extra_data'        => null,
	);
}
$db->localizations_by_item      = array();
$GLOBALS['domain_capabilities']  = array( 1 => array() );
$GLOBALS['domain_edit_allowed']  = true;
$db->queries                    = array();
$paged_overview                 = $domain->overview( 'pl', 1 );
$overview_item_reads            = 0;
foreach ( $db->queries as $overview_read ) {
	if ( str_contains( $overview_read, 'FROM wp_free_library_items WHERE id >' ) ) {
		++$overview_item_reads;
	}
}
td_assert( is_array( $paged_overview ) && 501 === $paged_overview['eligible'] && 501 === $paged_overview['missing'], 'a paged overview counts every eligible item across pages.' );
td_assert( 2 === $overview_item_reads, 'the overview reads 501 items in two keyset pages rather than one unbounded read.' );

// The linked-ownership marker read is bounded too (LIB-R-585, LIB-R-697).
$db->linked_rows = array(
	array( 'id' => 2, 'lms_mode' => 1, 'extra_data' => wp_json_encode( array( 'lms_course_id' => 5, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'course' ) ) ),
);
$db->queries    = array();
$marker_domain  = new Free_Library_Translation_Run_Domain();
$marker_domain->selector_items( array( 'language' => 'pl', 'pass' => 'translate', 'limit' => 25 ), 0, 1000, 'en', 1 );
$marker_sql = '';
foreach ( $db->queries as $marker_query ) {
	if ( str_contains( $marker_query, 'SELECT id, lms_mode, extra_data FROM' ) ) {
		$marker_sql = $marker_query;
	}
}
td_assert( str_contains( $marker_sql, 'WHERE id > 0' ) && str_contains( $marker_sql, 'LIMIT' ) && ! str_contains( $marker_sql, 'REGEXP' ), 'linked ownership reads one bounded marker page instead of a full regular-expression scan.' );

// An accepted model text is not the text under check (LIB-R-574).
$check_loc  = array(
	'item_id'              => 1,
	'published_revision'   => 4,
	'published_title'      => 'Live title',
	'published_description' => 'Live body',
	'published_mode'       => 'review',
	'title'                => 'Working title',
	'description'          => 'Working body',
);
$check_live = array(
	'id'            => 7,
	'mode'          => 'model',
	'machine_check' => null,
	'unit_hashes'   => null,
	'replaced_at'   => null,
);
$english      = array( 'title' => 'English title', 'description' => 'English body' );
$accepted     = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $english, array() );
td_assert( '' === $accepted['text'], 'a text accepted by a person is not offered for a check.' );
$check_loc['published_mode'] = 'model';
$model_text = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $english, array() );
td_assert( 'live' === $model_text['text'] && 7 === $model_text['version_id'], 'a model text with no check stays the text under check.' );
$check_live['replaced_at'] = '2026-12-01 00:00:00';
$replaced = Free_Library_Translation_Run_Domain::check_input( $check_loc, $check_live, $english, array() );
td_assert( '' === $replaced['text'], 'a replaced live version is not offered for a check.' );

fwrite( STDOUT, "Translation run domain: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );
