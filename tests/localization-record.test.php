<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the Library's record of who wrote a localization and its versions.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal WordPress error double. */
final class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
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

/**
 * @param mixed $value Candidate.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text   Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

/** @return int */
function get_current_user_id(): int {
	return (int) ( $GLOBALS['record_current_user'] ?? 7 );
}

/** @return bool */
function wp_is_serving_rest_request(): bool {
	return true === ( $GLOBALS['record_person'] ?? false );
}

/**
 * @param string $cookie Cookie.
 * @param string $scheme Scheme.
 * @return int|false
 */
function wp_validate_auth_cookie( $cookie = '', $scheme = 'logged_in' ) {
	unset( $cookie, $scheme );
	return true === ( $GLOBALS['record_person'] ?? false ) ? get_current_user_id() : false;
}

/**
 * @param string $nonce  Nonce.
 * @param string $action Action.
 * @return int|false
 */
function wp_verify_nonce( $nonce, $action = 'wp_rest' ) {
	unset( $nonce, $action );
	return true === ( $GLOBALS['record_person'] ?? false ) ? 1 : false;
}

/**
 * @param mixed $type Time type.
 */
function current_time( $type ): string {
	unset( $type );
	return '2026-12-09 10:00:00';
}

/** @param mixed $value Value. */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/** @param string $value Value. */
function wp_slash( string $value ): string {
	return addslashes( $value );
}

/**
 * @param string $key Key.
 */
function sanitize_key( $key ): string {
	return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
}

/**
 * @param string $value Value.
 */
function sanitize_text_field( $value ): string {
	return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) );
}

/**
 * @param string $value Value.
 */
function sanitize_textarea_field( $value ): string {
	return trim( (string) strip_tags( (string) $value ) );
}

/**
 * @param string $value Value.
 */
function wp_kses_post( $value ): string {
	return (string) $value;
}

/**
 * @param mixed $value Value.
 * @param int   $flags Flags.
 */
function wp_json_encode( $value, int $flags = 0 ): string {
	return (string) json_encode( $value, $flags );
}

/** @return bool */
function free_library_localization_migration_ready(): bool {
	return true;
}

/** @return bool */
function free_library_is_editor_or_admin(): bool {
	return ! empty( $GLOBALS['record_editor'] );
}

/**
 * @param mixed $item Item or identifier.
 */
function free_library_assert_item_library_writable( $item ) {
	unset( $item );
	return true;
}

/**
 * @param mixed $tag      Tag.
 * @param mixed $fallback Fallback.
 */
function free_library_normalize_language_code( $tag, $fallback = 'und' ): string {
	$tag = strtolower( trim( (string) $tag ) );
	return 1 === preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{2,8})*$/', $tag ) ? $tag : (string) $fallback;
}

/** Checked cache completion double. */
final class Free_Library_Public_Cache_Completion {
	/** @var int */
	public static int $calls = 0;

	/** @var bool */
	public static bool $result = true;

	/** @return bool */
	public static function complete(): bool {
		++self::$calls;
		return self::$result;
	}
}

/**
 * Direct public-cache invalidation double: moves the generation token.
 *
 * @return string The new generation token.
 */
function free_library_bump_public_cache_version(): string {
	$GLOBALS['record_cache_bumps']                = (int) ( $GLOBALS['record_cache_bumps'] ?? 0 ) + 1;
	$GLOBALS['record_public_cache_version']       = 'token-' . $GLOBALS['record_cache_bumps'];
	return (string) $GLOBALS['record_public_cache_version'];
}

/** Shutdown invalidation double, mirroring the production helper. */
function free_library_invalidate_public_cache(): void {
	free_library_bump_public_cache_version();
}

/**
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @param int    $priority Priority.
 * @return bool
 */
function add_action( $hook, $callback, $priority = 10 ): bool {
	$GLOBALS['record_actions'][ (string) $hook ][] = array( $callback, $priority );
	return true;
}

/** Idle transaction-state double. */
final class Free_Library_Transaction_State {
	/**
	 * @param mixed $database Database.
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
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . $name;
	}
}

/** LMS projection classifier double: every item is an ordinary Library item. */
final class Free_Library_LMS_Projection_Classifier {
	/**
	 * @param mixed $item Item.
	 * @return array{kind:string}
	 */
	public static function classify( $item ): array {
		unset( $item );
		return array( 'kind' => 'none' );
	}
}

/**
 * In-memory localization database double.
 */
final class Localization_Record_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';
	/** @var string */
	public string $last_error = '';
	/** @var list<string> */
	public array $queries = array();
	/** @var list<string> */
	public array $transaction = array();
	/** @var list<array<string,mixed>> */
	public array $inserts = array();
	/** @var list<array<string,mixed>> */
	public array $updates = array();
	/**
	 * Injected guarded-update outcome: empty for normal, error or race.
	 *
	 * @var string
	 */
	public string $update_fault = '';
	/**
	 * Predicate key whose presence arms the injected outcome.
	 *
	 * @var string
	 */
	public string $update_fault_where = 'content_revision';
	/** @var array<string,mixed> */
	public array $item = array();
	/** @var array<string,mixed>|null */
	public ?array $localization = null;
	/** @var list<array<string,mixed>> */
	public array $versions = array();
	/** @var array<string,mixed>|null */
	public ?array $review_version = null;
	/** @var int */
	public int $next_insert_id = 100;
	/** @var int */
	public int $insert_id = 0;
	/** @var list<string> */
	public array $missing_columns = array();
	/** @var list<string> */
	public array $missing_tables = array();
	/** @var list<array<string,mixed>> */
	public array $version_rows = array();

	/**
	 * @param string $sql  SQL.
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
					if ( 'i' === $match[0][1] ) {
						return (string) $arg;
					}
					return 'd' === $match[0][1] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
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
	 * @return mixed
	 */
	public function get_var( string $sql ) {
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'SHOW TABLES LIKE' ) ) {
			preg_match( "/SHOW TABLES LIKE '([^']*)'/", $sql, $table );
			// Undo esc_like() and the literal's addslashes(); table names have neither.
			$name = str_replace( '\\', '', (string) ( $table[1] ?? '' ) );
			return in_array( $name, $this->missing_tables, true ) ? null : $name;
		}
		if ( str_contains( $sql, 'SHOW COLUMNS FROM' ) ) {
			preg_match( "/SHOW COLUMNS FROM ([^ ]+) LIKE '([^']*)'/", $sql, $column );
			$name = (string) ( $column[2] ?? '' );
			return in_array( $name, $this->missing_columns, true ) ? null : $name;
		}
		return null;
	}

	/**
	 * @param string $sql  SQL.
	 * @param mixed  $mode Mode.
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $mode = null ): ?array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'FROM wp_free_library_items ' ) && str_contains( $sql, 'id = ' ) ) {
			return $this->item ? $this->item : null;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localization_versions ' ) ) {
			return $this->review_version;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localizations ' ) && str_contains( $sql, 'WHERE id = ' ) ) {
			return $this->localization;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localizations ' ) && str_contains( $sql, 'item_id = ' ) ) {
			return $this->localization;
		}
		return null;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @return int
	 */
	public function insert( string $table, array $data ): int {
		$this->last_error = '';
		++$this->next_insert_id;
		$this->insert_id = $this->next_insert_id;
		$data['id']     = $this->next_insert_id;
		$this->inserts[] = array( 'table' => $table, 'data' => $data );
		if ( 'wp_free_library_item_localization_versions' === $table ) {
			$this->versions[] = $data;
		}
		if ( 'wp_free_library_item_localizations' === $table ) {
			$this->localization = $data;
		}
		return 1;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @param array<string,mixed> $where Predicate.
	 * @return int|false
	 */
	public function update( string $table, array $data, array $where ) {
		$this->last_error = '';
		$this->updates[]  = array( 'table' => $table, 'data' => $data, 'where' => $where );
		if ( '' !== $this->update_fault && array_key_exists( $this->update_fault_where, $where ) ) {
			if ( 'error' === $this->update_fault ) {
				$this->last_error = 'Lock wait timeout exceeded';
				return false;
			}
			return 0;
		}
		if ( 'wp_free_library_item_localizations' === $table ) {
			$this->localization = array_replace( (array) $this->localization, $data );
		} elseif ( 'wp_free_library_item_localization_versions' === $table ) {
			foreach ( $this->versions as $index => $version ) {
				$this->versions[ $index ] = array_replace( $version, $data );
			}
		}
		return 1;
	}

	/**
	 * @param string $sql SQL.
	 * @return int
	 */
	public function query( string $sql ): int {
		$this->last_error = '';
		$this->queries[]  = $sql;
		$this->transaction[] = $sql;
		if ( str_starts_with( $sql, 'DELETE FROM wp_free_library_item_localizations' ) ) {
			$this->localization = null;
		}
		return 1;
	}

	/**
	 * @param string $sql  SQL.
	 * @param mixed  $mode Mode.
	 * @return list<array<string,mixed>>
	 */
	public function get_results( string $sql, $mode = null ): array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( ! str_contains( $sql, 'FROM wp_free_library_item_localization_versions' ) ) {
			return array();
		}
		preg_match( '/item_id = (\d+)/', $sql, $item_match );
		preg_match( "/language_code = '([^']*)'/", $sql, $language_match );
		$rows = array_values(
			array_filter(
				$this->version_rows,
				static function ( array $row ) use ( $item_match, $language_match ): bool {
					return (int) ( $row['item_id'] ?? 0 ) === (int) ( $item_match[1] ?? 0 )
						&& (string) ( $row['language_code'] ?? '' ) === (string) ( $language_match[1] ?? '' );
				}
			)
		);
		usort( $rows, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );
		if ( 1 === preg_match( '/LIMIT (\d+)/', $sql, $limit_match ) ) {
			$rows = array_slice( $rows, 0, (int) $limit_match[1] );
		}
		return $rows;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';

$GLOBALS['wpdb']  = new Localization_Record_Test_DB();
$record_db        = $GLOBALS['wpdb'];
$GLOBALS['record_editor']      = false;
$GLOBALS['record_current_user'] = 7;

$failure = 0;
$checks  = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function record_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

$service = new Free_Library_Localization_Service();

/**
 * Turn the person-request rule on or off for the next save.
 *
 * @param bool $person Whether the request is a person's browser session.
 */
function record_person( bool $person ): void {
	$GLOBALS['record_person']                 = $person;
	$GLOBALS['wp_rest_auth_cookie']           = $person;
	$GLOBALS['wp_rest_application_password_uuid'] = '';
	$_SERVER['HTTP_X_WP_NONCE']               = $person ? 'valid-nonce' : '';
	unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'] );
}

/**
 * Restore the baseline item and localization before one save case.
 *
 * @param array<string,mixed> $localization Localization overrides.
 * @param array<string,mixed> $item         Item overrides.
 * @return string Current source hash.
 */
function record_reset( array $localization = array(), array $item = array() ): string {
	global $record_db, $service;
	$record_db->item                  = array_replace(
		array(
			'id'               => 1,
			'language_code'    => 'en',
			'title'            => 'Source title',
			'description'      => '<p>Source description</p>',
			'content_revision' => 5,
		),
		$item
	);
	$record_db->localization          = array_replace(
		array(
			'id'                       => 5,
			'item_id'                  => 1,
			'language_code'            => 'pl',
			'title'                    => 'Working title',
			'description'              => 'Working description',
			'workflow_status'          => 'draft',
			'is_stale'                 => 0,
			'content_revision'         => 4,
			'translator_id'            => 3,
			'reviewer_id'              => 0,
			'published_title'          => null,
			'published_description'    => null,
			'published_source_hash'    => null,
			'published_revision'       => 0,
			'published_mode'           => null,
			'published_version_id'     => 0,
			'working_written_as'       => null,
			'working_unit_hashes'      => null,
			'external_source_id'       => null,
			'managed_by'               => 'library',
			'provenance'               => 'manual',
			'date_created'             => '2026-12-01 00:00:00',
			'date_modified'            => '2026-12-01 00:00:00',
		),
		$localization
	);
	$record_db->inserts               = array();
	$record_db->updates               = array();
	$record_db->update_fault          = '';
	$record_db->update_fault_where    = 'content_revision';
	$record_db->versions              = array();
	$record_db->version_rows          = array();
	$record_db->review_version        = null;
	$record_db->transaction           = array();
	$GLOBALS['record_editor']         = false;
	Free_Library_Public_Cache_Completion::$calls  = 0;
	Free_Library_Public_Cache_Completion::$result = true;
	$GLOBALS['record_cache_bumps']          = 0;
	$GLOBALS['record_public_cache_version'] = 'token-0';
	$GLOBALS['record_actions']              = array();
	record_person( false );
	if ( empty( $record_db->localization['source_hash'] ) ) {
		$record_db->localization['source_hash'] = $service->get_source_hash( $record_db->item );
	}
	return $service->get_source_hash( $record_db->item );
}

// 3. Fingerprints.
$fingerprint_item = array(
	'id'            => 1,
	'title'         => 'Source title',
	'description'   => '<p>Hello <a href="https://example.test/a">world</a></p>',
);
$fingerprints = $service->unit_hashes( $fingerprint_item );
record_assert( 2 === count( $fingerprints ), 'both non-empty English fields have a fingerprint.' );
record_assert(
	hash( 'sha256', (string) json_encode( array( 'format' => 'plain', 'text' => 'Source title' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) === ( $fingerprints['title'] ?? null ),
	'the title fingerprint is the SHA-256 of its canonical plain JSON.'
);
record_assert(
	hash( 'sha256', (string) json_encode( array( 'format' => 'html', 'text' => '<p>Hello <a href="https://example.test/a">world</a></p>' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) === ( $fingerprints['description'] ?? null ),
	'the description fingerprint is the SHA-256 of its canonical html JSON.'
);
$empty_description = $service->unit_hashes( array( 'title' => 'Only a title', 'description' => '' ) );
record_assert( array( 'title' ) === array_keys( $empty_description ), 'a field whose English is empty has no fingerprint.' );
$changed_english = $service->unit_hashes( array_merge( $fingerprint_item, array( 'title' => 'Source title, revised' ) ) );
record_assert(
	$changed_english['title'] !== $fingerprints['title'] && $changed_english['description'] === $fingerprints['description'],
	'a changed English title changes only its own fingerprint.'
);

// 7. The edit shape carries the record; public reads do not.
$record_db->localization = array(
	'id'                     => 5,
	'item_id'                => 1,
	'language_code'          => 'pl',
	'title'                  => 'Working title',
	'description'            => 'Working description',
	'workflow_status'        => 'in_review',
	'source_hash'            => 'working-hash',
	'is_stale'               => 0,
	'content_revision'       => 4,
	'translator_id'          => 7,
	'reviewer_id'            => 9,
	'published_title'        => 'Published title',
	'published_description'  => 'Published description',
	'published_source_hash'  => 'published-hash',
	'published_revision'     => 4,
	'working_written_as'     => 'person',
	'published_mode'         => 'review',
	'published_version_id'   => 12,
	'handed_in'              => '{"by":7,"via":"person","worker":null,"at":"2026-12-09T10:00:00Z","note":""}',
	'returned'               => '{"by":9,"via":"agent","at":"2026-12-09T10:00:00Z","note":"Fix it"}',
);
$working = $service->get_localization( 1, 'pl' );
record_assert( is_array( $working ) && 'person' === ( $working['written_as'] ?? null ), 'the edit shape reports whose the working text is.' );
record_assert( is_array( $working ) && 'review' === ( $working['published_mode'] ?? null ), 'the edit shape reports the live version mode.' );
record_assert( is_array( $working ) && 12 === ( $working['published_version_id'] ?? null ), 'the edit shape reports the live version id.' );
record_assert(
	is_array( $working )
	&& array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) === ( $working['handed_in'] ?? null ),
	'the edit shape decodes the hand-in record with its user id.'
);
record_assert(
	is_array( $working )
	&& array( 'by' => 9, 'via' => 'agent', 'at' => '2026-12-09T10:00:00Z', 'note' => 'Fix it' ) === ( $working['returned'] ?? null ),
	'the edit shape decodes the send-back record.'
);
$malformed_record_row                          = $working;
$malformed_record_row['handed_in']             = 'not-json';
$malformed_record_row['returned']              = '';
$record_db->localization['handed_in']          = 'not-json';
$record_db->localization['returned']           = '';
$malformed_edit                                = $service->get_localization( 1, 'pl' );
record_assert( is_array( $malformed_edit ) && array_key_exists( 'handed_in', $malformed_edit ) && null === $malformed_edit['handed_in'], 'a malformed hand-in reads as no record.' );
record_assert( is_array( $malformed_edit ) && array_key_exists( 'returned', $malformed_edit ) && null === $malformed_edit['returned'], 'an absent send-back reads as no record.' );
$record_db->localization['handed_in']          = '{"by":7,"via":"person","worker":null,"at":"2026-12-09T10:00:00Z","note":""}';
$public = $service->get_public_localization( 1, 'pl' );
record_assert( is_array( $public ) && ! array_key_exists( 'written_as', $public ) && ! array_key_exists( 'published_mode', $public ) && ! array_key_exists( 'published_version_id', $public ), 'public reads keep their established shape.' );
record_assert( is_array( $public ) && 'Published title' === ( $public['title'] ?? null ), 'public reads still return the published snapshot.' );

// A signed-out read of a full row carries exactly the pre-TR-24a keys, so it
// cannot reveal that a person is drafting a translation.
$pre_tr24a_columns             = array(
	'id',
	'item_id',
	'language_code',
	'title',
	'description',
	'workflow_status',
	'source_hash',
	'is_stale',
	'provenance',
	'managed_by',
	'external_source_id',
	'content_revision',
	'translator_id',
	'reviewer_id',
	'published_title',
	'published_description',
	'published_source_hash',
	'published_revision',
	'published_at',
	'date_created',
	'date_modified',
);
$record_db->localization        = array(
	'id'                     => 6,
	'item_id'                => 1,
	'language_code'          => 'pl',
	'title'                  => 'Draft title in progress',
	'description'            => 'Draft description in progress',
	'workflow_status'        => 'draft',
	'source_hash'            => 'draft-hash',
	'is_stale'               => 0,
	'provenance'             => 'manual',
	'managed_by'             => 'library',
	'external_source_id'     => null,
	'content_revision'       => 5,
	'translator_id'          => 3,
	'reviewer_id'            => 9,
	'published_title'        => 'Published title',
	'published_description'  => 'Published description',
	'published_source_hash'  => 'published-hash',
	'published_revision'     => 4,
	'published_at'           => '2026-12-02 00:00:00',
	'date_created'           => '2026-12-01 00:00:00',
	'date_modified'          => '2026-12-02 00:00:00',
	'working_written_as'     => 'person',
	'working_unit_hashes'    => '{"title":"a"}',
	'published_mode'         => 'review',
	'published_unit_hashes'  => '{"title":"b"}',
	'published_version_id'   => 12,
	'handed_in'              => '{"by":7,"via":"person","worker":null,"at":"2026-12-09T10:00:00Z","note":""}',
	'returned'               => '{"by":9,"via":"agent","at":"2026-12-09T10:00:00Z","note":"Fix it"}',
);
$public_full                    = $service->get_public_localization( 1, 'pl' );
$public_keys                    = is_array( $public_full ) ? array_keys( $public_full ) : array();
$expected_public_keys           = $pre_tr24a_columns;
sort( $public_keys );
sort( $expected_public_keys );
record_assert( $public_keys === $expected_public_keys, 'a signed-out read of a row with a person\'s draft in progress keeps exactly its pre-TR-24a keys.' );


// 4.1 Who wrote it is decided by the server from the channel.
$hash = record_reset();
record_person( true );
$browser_save = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Browser title',
		'description'       => 'Browser description',
	)
);
record_assert( is_array( $browser_save ) && 'person' === ( $browser_save['written_as'] ?? null ), 'a browser save records a person\'s working text.' );
record_assert( is_array( $browser_save ) && 'manual' === ( $record_db->localization['provenance'] ?? null ), 'a browser save records manual provenance.' );
record_assert( is_array( $browser_save ) && 5 === ( $browser_save['content_revision'] ?? null ), 'a browser save advances the revision.' );

$hash = record_reset();
$malformed_revision = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => '4abc',
		'title'             => 'Malformed revision',
		'description'       => 'Malformed revision',
	)
);
record_assert( is_wp_error( $malformed_revision ) && 'localization_revision_conflict' === $malformed_revision->get_error_code(), 'a malformed expected revision cannot satisfy the revision guard.' );

$hash = record_reset();
record_person( false );
$app_save = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Application title',
		'description'       => 'Application description',
		'provenance'        => 'lms',
	)
);
record_assert( is_array( $app_save ) && 'model' === ( $app_save['written_as'] ?? null ), 'an application-password save records a model\'s working text.' );
record_assert( is_array( $app_save ) && 'manual' === ( $record_db->localization['provenance'] ?? null ), 'a client provenance value is accepted and ignored.' );

$hash     = record_reset();
$mcp_save = Free_Library_Localization_Service::with_write_channel(
	'mcp',
	static function () use ( $service, $hash ) {
		return $service->save_localization(
			1,
			'pl',
			array(
				'source_hash'       => $hash,
				'expected_revision' => 4,
				'title'             => 'MCP title',
				'description'       => 'MCP description',
			)
		);
	}
);
record_assert( is_array( $mcp_save ) && 'model' === ( $mcp_save['written_as'] ?? null ), 'the MCP channel records a model\'s working text.' );
record_assert( is_array( $mcp_save ) && 'mcp' === ( $record_db->localization['provenance'] ?? null ), 'the MCP channel records mcp provenance.' );

$hash     = record_reset();
$run_save = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Run title',
		'description'       => 'Run description',
	),
	'run'
);
record_assert( is_array( $run_save ) && 'model' === ( $run_save['written_as'] ?? null ), 'the run channel records a model\'s working text.' );
record_assert( is_array( $run_save ) && 'mcp' === ( $record_db->localization['provenance'] ?? null ), 'the run channel records mcp provenance.' );

// Rule 1: a model's write is refused over a person's working text.
$hash       = record_reset( array( 'working_written_as' => 'person' ) );
$refused    = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Model replacement',
		'description'       => 'Working description',
	)
);
record_assert( is_wp_error( $refused ) && 'review_person_version_present' === $refused->get_error_code(), 'a model\'s save over a person\'s working text is refused.' );
record_assert( is_wp_error( $refused ) && 409 === (int) ( $refused->get_error_data()['status'] ?? 0 ), 'the person-version refusal is a conflict.' );
record_assert(
	is_wp_error( $refused )
	&& array(
		array(
			'key'    => 'title',
			'reason' => 'person_passage',
			'text'   => 'Model replacement',
			'placed' => 'title',
		),
	) === ( $refused->get_error_data()['passages'] ?? null ),
	'the refusal names the field it would change in the review contract shape.'
);
record_assert( array() === $record_db->updates && 'person' === $record_db->localization['working_written_as'], 'the refused save writes nothing and relabels nothing.' );

$hash                     = record_reset( array( 'working_written_as' => 'person' ) );
$GLOBALS['record_editor'] = true;
$overridden               = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'           => $hash,
		'expected_revision'     => 4,
		'title'                 => 'Editor replacement',
		'description'           => 'Working description',
		'replace_person_version' => true,
	)
);
record_assert( is_array( $overridden ) && 'model' === ( $overridden['written_as'] ?? null ), 'an editor may replace a person\'s working text with replace_person_version.' );

$hash      = record_reset( array( 'working_written_as' => 'person' ) );
$forbidden = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'           => $hash,
		'expected_revision'     => 4,
		'title'                 => 'Editor replacement',
		'description'           => 'Working description',
		'replace_person_version' => true,
	)
);
record_assert( is_wp_error( $forbidden ) && 'review_forbidden' === $forbidden->get_error_code(), 'replace_person_version is refused to a non-editor.' );
record_assert( is_wp_error( $forbidden ) && 403 === (int) ( $forbidden->get_error_data()['status'] ?? 0 ), 'the non-editor refusal is forbidden.' );

// Rule 1: a model's write is refused over a person's passage of the live text.
$person_passage = array(
	'working_written_as'    => 'model',
	'published_title'       => 'Live person title',
	'published_description' => 'Live person description',
	'published_source_hash' => 'person-source-hash',
	'published_revision'    => 4,
);
$hash           = record_reset( $person_passage );
$live_hashes    = $service->unit_hashes( $record_db->item );
$record_db->review_version = array(
	'id'           => 20,
	'item_id'      => 1,
	'language_code' => 'pl',
	'title'        => 'Live person title',
	'description'  => 'Live person description',
	'unit_hashes'  => (string) json_encode( $live_hashes ),
	'mode'         => 'review',
);
$passage_refused = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Working title',
		'description'       => 'Model replacement',
	)
);
record_assert( is_wp_error( $passage_refused ) && 'review_person_version_present' === $passage_refused->get_error_code(), 'a model\'s save over a person\'s live passage is refused.' );
record_assert(
	is_wp_error( $passage_refused )
	&& array(
		array(
			'key'    => 'description',
			'reason' => 'person_passage',
			'text'   => 'Model replacement',
			'placed' => 'description',
		),
	) === ( $passage_refused->get_error_data()['passages'] ?? null ),
	'the refusal names the person\'s passage in the review contract shape.'
);
record_assert( array() === $record_db->updates, 'the refused passage save writes nothing.' );

// A missing stored fingerprint counts as unchanged.
$hash                        = record_reset( $person_passage );
$record_db->review_version   = array(
	'id'           => 21,
	'item_id'      => 1,
	'language_code' => 'pl',
	'title'        => 'Live person title',
	'description'  => 'Live person description',
	'unit_hashes'  => null,
	'mode'         => 'review',
);
$no_fingerprint_refusal = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Working title',
		'description'       => 'Model replacement',
	)
);
record_assert( is_wp_error( $no_fingerprint_refusal ) && 'review_person_version_present' === $no_fingerprint_refusal->get_error_code(), 'a version that stored no fingerprint still protects its passage.' );

// A field whose English changed since the version is a model's to write.
$hash                              = record_reset( $person_passage, array( 'title' => 'Source title revised' ) );
$record_db->review_version         = array(
	'id'           => 22,
	'item_id'      => 1,
	'language_code' => 'pl',
	'title'        => 'Live person title',
	'description'  => 'Live person description',
	'unit_hashes'  => (string) json_encode( $live_hashes ),
	'mode'         => 'review',
);
$changed_english_save = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Model title after English change',
		'description'       => 'Working description',
	)
);
record_assert( is_array( $changed_english_save ), 'a field whose English changed is not a person\'s passage.' );
record_assert( is_array( $changed_english_save ) && 'Model title after English change' === ( $record_db->localization['title'] ?? null ), 'the model may write the changed field.' );

// A save that changes no field writes nothing and stays a person's.
$hash       = record_reset( array( 'working_written_as' => 'person' ) );
$no_op      = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Working title',
		'description'       => 'Working description',
	)
);
record_assert( is_array( $no_op ) && 4 === ( $no_op['content_revision'] ?? null ), 'a no-op save answers with the unchanged revision.' );
record_assert( is_array( $no_op ) && 'person' === ( $no_op['written_as'] ?? null ), 'a no-op save cannot relabel a person\'s text.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'a no-op save writes nothing.' );

// 5. Every publication is a version.
$live_hashes              = $service->unit_hashes( $record_db->item );
$hash                     = record_reset(
	array(
		'workflow_status'      => 'approved',
		'working_written_as'   => 'person',
		'translator_id'        => 3,
		'working_unit_hashes'  => (string) json_encode( $live_hashes ),
	)
);
$GLOBALS['record_editor'] = true;
record_person( true );
$published                = $service->transition( 1, 'pl', 'published', 4 );
record_assert( is_array( $published ) && 'published' === ( $published['workflow_status'] ?? null ), 'publication moves the row to published.' );
record_assert( 1 === count( $record_db->inserts ) && 'wp_free_library_item_localization_versions' === $record_db->inserts[0]['table'], 'publication appends one version.' );
$version = $record_db->inserts[0]['data'];
record_assert( 'review' === ( $version['mode'] ?? null ), 'a person\'s working text publishes as review.' );
record_assert( 3 === ( $version['written_by'] ?? null ), 'the translator is recorded as the writer.' );
record_assert( 7 === ( $version['accepted_by'] ?? null ) && 'person' === ( $version['accepted_via'] ?? null ) && '2026-12-09 10:00:00' === ( $version['accepted_at'] ?? null ), 'a browser publication records the person accepting it.' );
record_assert( 7 === ( $version['published_by'] ?? null ) && '2026-12-09 10:00:00' === ( $version['published_at'] ?? null ), 'publication records who published it and when.' );
record_assert( (string) json_encode( $live_hashes ) === ( $version['unit_hashes'] ?? null ), 'the version carries the working fingerprints.' );
record_assert( $hash === ( $version['source_hash'] ?? null ), 'the version carries the English it translates.' );
$publication_update = $record_db->updates[0]['data'];
record_assert( 'review' === ( $publication_update['published_mode'] ?? null ) && 101 === ( $publication_update['published_version_id'] ?? null ), 'the row names its new live version and mode.' );
record_assert( (string) json_encode( $live_hashes ) === ( $publication_update['published_unit_hashes'] ?? null ), 'the row keeps the live version fingerprints.' );
record_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $record_db->transaction, 'publication writes its version and row in one transaction.' );

// Publishing again closes the live version first.
$hash                     = record_reset(
	array(
		'workflow_status'      => 'approved',
		'working_written_as'   => 'person',
		'translator_id'        => 3,
		'working_unit_hashes'  => (string) json_encode( $live_hashes ),
		'published_title'      => 'Live person title',
		'published_description' => 'Live person description',
		'published_source_hash' => 'person-source-hash',
		'published_revision'   => 4,
		'published_mode'       => 'review',
		'published_version_id' => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( true );
$republished              = $service->transition( 1, 'pl', 'published', 4 );
record_assert( is_array( $republished ), 'a second publication succeeds.' );
$close_updates = array_values(
	array_filter(
		$record_db->updates,
		static function ( array $update ): bool {
			return 'wp_free_library_item_localization_versions' === $update['table'];
		}
	)
);
record_assert( 1 === count( $close_updates ) && '2026-12-09 10:00:00' === ( $close_updates[0]['data']['replaced_at'] ?? null ), 'publication closes the previous live version.' );
record_assert( 1 === count( $record_db->inserts ), 'publication appends the successor version.' );

// A model's publication records a model version.
$hash                     = record_reset(
	array(
		'workflow_status'      => 'approved',
		'working_written_as'   => 'model',
		'working_unit_hashes'  => (string) json_encode( $live_hashes ),
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$model_published          = $service->transition( 1, 'pl', 'published', 4 );
$model_version            = $record_db->inserts[0]['data'];
record_assert( is_array( $model_published ) && 'model' === ( $model_version['mode'] ?? null ), 'a model\'s working text publishes as a model version.' );
record_assert(
	array_key_exists( 'written_by', $model_version ) && null === $model_version['written_by']
	&& array_key_exists( 'accepted_by', $model_version ) && null === $model_version['accepted_by']
	&& array_key_exists( 'accepted_via', $model_version ) && null === $model_version['accepted_via'],
	'a model publication records no person.'
);
record_assert( 7 === ( $model_version['published_by'] ?? null ), 'a model publication names the account whose credential published it.' );

// A run's publication writes the composed text and its version in one
// transaction, naming the run's owner and the workers who handed it in.
$hash                     = record_reset(
	array(
		'workflow_status'      => 'published',
		'working_written_as'   => 'model',
		'working_unit_hashes'  => (string) json_encode( $live_hashes ),
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$run_published            = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Run title',
		'description' => '<p>Run description</p>',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A + Model B'
);
record_assert( is_array( $run_published ) && 'published' === ( $run_published['workflow_status'] ?? null ), 'a run publication moves the row to published.' );
$run_version = $record_db->inserts[0]['data'];
record_assert( 'model' === ( $run_version['mode'] ?? null ) && 9 === ( $run_version['published_by'] ?? null ), 'a run publication is a model version the run owner published.' );
record_assert( 'Model A + Model B' === ( $run_version['worker'] ?? null ), 'the version records the workers who handed the item in.' );
record_assert( array_key_exists( 'accepted_by', $run_version ) && null === $run_version['accepted_by'] && array_key_exists( 'written_by', $run_version ) && null === $run_version['written_by'], 'a run publication records no person.' );
record_assert( 'Run title' === ( $record_db->updates[0]['data']['published_title'] ?? null ) && 'model' === ( $record_db->updates[0]['data']['published_mode'] ?? null ), 'the row publishes the composed text as a model\'s.' );
record_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $record_db->transaction, 'a run publication writes its version and row in one transaction.' );

// Under publish a person's working text stays where it is.
$hash                     = record_reset(
	array(
		'workflow_status'      => 'draft',
		'title'                => 'Person working title',
		'description'          => 'Person working description',
		'working_written_as'   => 'person',
		'working_unit_hashes'  => (string) json_encode( $live_hashes ),
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$person_published         = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Run title',
		'description' => '<p>Run description</p>',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( is_array( $person_published ) && 'draft' === ( $person_published['workflow_status'] ?? null ), 'a run publishes over a person\'s working text, which stays a draft.' );
$person_update = array_values( array_filter( $record_db->updates, static fn( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) )[0]['data'];
record_assert( 'Person working title' === ( $person_update['title'] ?? null ) && 'Person working description' === ( $person_update['description'] ?? null ) && 'person' === ( $person_update['working_written_as'] ?? null ) && 'draft' === ( $person_update['workflow_status'] ?? null ), 'the person\'s working text stays a person\'s draft.' );
record_assert( 'Run title' === ( $person_update['published_title'] ?? null ) && 5 === ( $person_update['content_revision'] ?? null ), 'the live text is the run\'s and the revision moves.' );

// A person's working field that still equals the old live text follows the new
// live text; one they changed stays theirs.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'published',
		'title'                  => 'Old live title',
		'description'            => 'Person changed description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$followed                 = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'Old live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( is_array( $followed ) && 'published' === ( $followed['workflow_status'] ?? null ), 'a run publishes a model title over a person\'s working text.' );
$follow_update = array_values( array_filter( $record_db->updates, static fn( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) )[0]['data'];
record_assert( 'New live title' === ( $follow_update['title'] ?? null ) && 'Person changed description' === ( $follow_update['description'] ?? null ), 'the unchanged working field follows the live text and the changed one stays.' );
record_assert( 'person' === ( $follow_update['working_written_as'] ?? null ) && 5 === ( $follow_update['content_revision'] ?? null ), 'the working text stays a person\'s and its revision moves.' );

// replace_person_version translates the person's working text afresh.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'published',
		'title'                  => 'Old live title',
		'description'            => 'Person changed description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$replaced                 = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'New live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A',
	true
);
record_assert( is_array( $replaced ) && 'published' === ( $replaced['workflow_status'] ?? null ), 'a replacement publication succeeds.' );
$replacement_update = array_values( array_filter( $record_db->updates, static fn( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) )[0]['data'];
record_assert( 'New live title' === ( $replacement_update['title'] ?? null ) && 'New live description' === ( $replacement_update['description'] ?? null ) && 'model' === ( $replacement_update['working_written_as'] ?? null ), 'replace_person_version leaves a model\'s working text.' );

// A person's working text that stays is still their draft. When one field
// differs from the new live text, the row keeps its working status, the English
// its draft was made against and its provenance.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'in_review',
		'title'                  => 'Old live title',
		'description'            => 'Person changed description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'source_hash'            => 'old-source',
		'is_stale'               => 1,
		'provenance'             => 'manual',
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$kept_draft               = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'Old live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
$kept_update = array_values( array_filter( $record_db->updates, static fn( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) )[0]['data'];
record_assert( is_array( $kept_draft ) && 'in_review' === ( $kept_update['workflow_status'] ?? null ), 'a person\'s in-review draft keeps its status when one field differs from the new live text.' );
record_assert( 'old-source' === ( $kept_update['source_hash'] ?? null ) && 1 === ( $kept_update['is_stale'] ?? null ) && 'manual' === ( $kept_update['provenance'] ?? null ), 'the kept draft keeps the English and provenance it was made against.' );
record_assert( 'New live title' === ( $kept_update['title'] ?? null ) && 'Person changed description' === ( $kept_update['description'] ?? null ) && 'person' === ( $kept_update['working_written_as'] ?? null ), 'the unchanged working field follows the live text and the changed one stays.' );
record_assert( 'New live title' === ( $kept_update['published_title'] ?? null ) && 5 === ( $kept_update['content_revision'] ?? null ), 'the live text is the run\'s and the revision moves.' );

// When every field followed the new live text, the row becomes published.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'draft',
		'title'                  => 'Old live title',
		'description'            => 'Old live description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'source_hash'            => 'old-source',
		'is_stale'               => 1,
		'provenance'             => 'manual',
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$all_followed             = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'New live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
$followed_update = array_values( array_filter( $record_db->updates, static fn( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) )[0]['data'];
record_assert( is_array( $all_followed ) && 'published' === ( $followed_update['workflow_status'] ?? null ), 'a draft whose every field follows the live text becomes published.' );
record_assert( $hash === ( $followed_update['source_hash'] ?? null ) && 0 === ( $followed_update['is_stale'] ?? null ) && 'mcp' === ( $followed_update['provenance'] ?? null ), 'the published row takes the current English, clears staleness and records the run channel.' );
record_assert( 'New live title' === ( $followed_update['title'] ?? null ) && 'New live description' === ( $followed_update['description'] ?? null ) && 'person' === ( $followed_update['working_written_as'] ?? null ), 'every kept field follows the new live text.' );

// A run's changed fields are decided against the live text, not the working
// text. Here the live title is a person's, the working title is a model's
// legacy text, and the run hands in that same working title.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'published',
		'title'                  => 'Model working title',
		'description'            => 'Model live description',
		'working_written_as'     => 'model',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'published_title'        => 'Person live title',
		'published_description'  => 'Model live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'review',
		'published_version_id'   => 88,
	)
);
$record_db->review_version = array(
	'id'            => 88,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Person live title',
	'description'   => 'Person old description',
	'unit_hashes'   => (string) json_encode( $live_hashes ),
	'mode'          => 'review',
);
$GLOBALS['record_editor'] = true;
record_person( false );
$live_title_refusal       = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Model working title',
		'description' => 'Person live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( is_wp_error( $live_title_refusal ) && 'review_person_version_present' === $live_title_refusal->get_error_code(), 'a model working title equal to the run text still counts as a change against the person\'s live title.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts && array() === $record_db->transaction, 'the refused live-title publication writes nothing.' );

// The same row, with only the description translated: the composed title
// equals the live title, so it is not a change and the publication proceeds.
record_reset(
	array(
		'workflow_status'        => 'published',
		'title'                  => 'Model working title',
		'description'            => 'Model live description',
		'working_written_as'     => 'model',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'published_title'        => 'Person live title',
		'published_description'  => 'Model live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'review',
		'published_version_id'   => 88,
	)
);
$record_db->review_version = array(
	'id'            => 88,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Person live title',
	'description'   => 'Person old description',
	'unit_hashes'   => (string) json_encode( $live_hashes ),
	'mode'          => 'review',
);
$GLOBALS['record_editor'] = true;
record_person( false );
$description_only         = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Person live title',
		'description' => 'Translated description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model B'
);
record_assert( is_array( $description_only ) && 'published' === ( $description_only['workflow_status'] ?? null ), 'a run that keeps the live title publishes the description.' );
$description_version = $record_db->inserts[0]['data'];
record_assert( 'model' === ( $description_version['mode'] ?? null ) && 'Person live title' === ( $description_version['title'] ?? null ) && 'Translated description' === ( $description_version['description'] ?? null ), 'the kept title goes live unchanged and the description is the run\'s.' );

// Nothing to publish: composed text equals the live text and the live source
// hash is current, so the call returns without writing anything.
$hash                     = record_reset(
	array(
		'workflow_status'        => 'published',
		'title'                  => 'Model working title',
		'description'            => 'Model working description',
		'working_written_as'     => 'model',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'published_title'        => 'Person live title',
		'published_description'  => 'Person live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'review',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$no_op_publish            = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Person live title',
		'description' => 'Person live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( is_array( $no_op_publish ) && 4 === ( $no_op_publish['content_revision'] ?? null ), 'an unchanged publication answers without a new revision.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts && array() === $record_db->transaction, 'an unchanged publication writes nothing.' );

// An equal-live publication only completes a pending hand-in when it is the
// authorised acceptance; every other caller keeps the no-op.
/**
 * Restore one equal-live row with a pending hand-in.
 *
 * @return string Current source hash.
 */
function record_equal_live_handin(): string {
	global $record_db, $service;
	$hash                     = record_reset(
		array(
			'workflow_status'       => 'in_review',
			'handed_in'             => (string) json_encode( array( 'by' => 8, 'via' => 'person', 'worker' => null, 'at' => '2026-12-08T10:00:00Z', 'note' => 'Ready.' ) ),
			'published_title'       => 'Person live title',
			'published_description' => 'Person live description',
			'published_revision'    => 4,
			'published_mode'        => 'model',
			'published_version_id'  => 88,
		)
	);
	$record_db->localization['published_source_hash'] = $hash;
	$record_db->review_version = array( 'id' => 88, 'item_id' => 1, 'language_code' => 'pl', 'mode' => 'model', 'replaced_at' => null );
	return $hash;
}

/**
 * The equal-live publication payload.
 *
 * @param string $hash Current source hash.
 * @return array<string,string>
 */
function record_equal_live_data( string $hash ): array {
	return array(
		'title'       => 'Person live title',
		'description' => 'Person live description',
		'source_hash' => $hash,
	);
}

$hash     = record_equal_live_handin();
$run_noop = $service->publish_localization( 1, 'pl', record_equal_live_data( $hash ), 'run', 9, 'Model A' );
record_assert( is_array( $run_noop ) && 'in_review' === ( $record_db->localization['workflow_status'] ?? null ) && null !== ( $record_db->localization['handed_in'] ?? null ), 'a run publication equal to live leaves the hand-in pending.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'a run publication equal to live writes nothing.' );

$hash       = record_equal_live_handin();
$model_noop = $service->publish_localization(
	1,
	'pl',
	record_equal_live_data( $hash ),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
	)
);
record_assert( is_array( $model_noop ) && 'in_review' === ( $record_db->localization['workflow_status'] ?? null ) && null !== ( $record_db->localization['handed_in'] ?? null ), 'a model publication equal to live leaves the hand-in pending.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'a model publication equal to live writes nothing.' );

$hash        = record_equal_live_handin();
$review_noop = $service->publish_localization(
	1,
	'pl',
	record_equal_live_data( $hash ),
	'mcp',
	9,
	'',
	false,
	array(
		'mode'                 => 'review',
		'accepted_by'          => 9,
		'accepted_via'         => 'agent',
		'authorised_publisher' => true,
	)
);
record_assert( is_array( $review_noop ) && 'in_review' === ( $record_db->localization['workflow_status'] ?? null ) && null !== ( $record_db->localization['handed_in'] ?? null ), 'review facts without the acceptance intent leave the hand-in pending.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'review facts without the acceptance intent write nothing.' );

$hash          = record_equal_live_handin();
$denied_accept = $service->publish_localization(
	1,
	'pl',
	record_equal_live_data( $hash ),
	'mcp',
	9,
	'',
	false,
	array(
		'mode'          => 'review',
		'accepted_by'   => 9,
		'accepted_via'  => 'agent',
		'written_by'    => 8,
		'accept_intent' => true,
	)
);
record_assert( is_wp_error( $denied_accept ) && 'rest_forbidden' === $denied_accept->get_error_code(), 'an unauthorised equal-live acceptance is refused.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'an unauthorised equal-live acceptance writes nothing.' );

$hash          = record_equal_live_handin();
$accepted_live = $service->publish_localization(
	1,
	'pl',
	record_equal_live_data( $hash ),
	'mcp',
	9,
	'',
	false,
	array(
		'mode'                 => 'review',
		'accepted_by'          => 9,
		'accepted_via'         => 'agent',
		'written_by'           => 8,
		'authorised_publisher' => true,
		'accept_intent'        => true,
	)
);
$accepted_localization_updates = array_values( array_filter( $record_db->updates, static fn ( array $update ): bool => 'wp_free_library_item_localizations' === $update['table'] ) );
$accepted_version_updates      = array_values( array_filter( $record_db->updates, static fn ( array $update ): bool => 'wp_free_library_item_localization_versions' === $update['table'] ) );
record_assert( is_array( $accepted_live ), 'the authorised equal-live acceptance succeeds.' );
record_assert( 1 === count( $accepted_localization_updates ) && 'published' === ( $accepted_localization_updates[0]['data']['workflow_status'] ?? null ) && array_key_exists( 'handed_in', $accepted_localization_updates[0]['data'] ) && null === $accepted_localization_updates[0]['data']['handed_in'], 'the authorised acceptance ends the hand-in.' );
record_assert( 1 === count( $accepted_version_updates ) && 'review' === ( $accepted_version_updates[0]['data']['mode'] ?? null ) && 9 === ( $accepted_version_updates[0]['data']['accepted_by'] ?? null ), 'the authorised acceptance stamps the live version as reviewed.' );
record_assert( array() === $record_db->inserts, 'the equal-live acceptance makes no new version.' );

// Rule 1 holds when the publication is not a person's. The legacy row a run
// overwrote before TR-24a keeps the person's published text as a review
// version; publishing the model's working text over it needs an editor.
$english_live_hashes = $service->unit_hashes(
	array(
		'id'            => 1,
		'language_code' => 'en',
		'title'         => 'Source title',
		'description'   => '<p>Source description</p>',
	)
);

/**
 * Restore the legacy row a run overwrote before TR-24a.
 *
 * @param array<string,string> $live_hashes Fingerprints the review version stored.
 * @param array<string,mixed>  $item        Item overrides.
 * @return string Current source hash.
 */
function record_legacy_overwrite( array $live_hashes, array $item = array() ): string {
	global $record_db, $service;
	$hash                      = record_reset(
		array(
			'workflow_status'       => 'approved',
			'working_written_as'    => 'model',
			'title'                 => 'Model working title',
			'description'           => 'Model working description',
			'published_title'       => 'Live person title',
			'published_description' => 'Live person description',
			'published_source_hash' => 'person-source-hash',
			'published_revision'    => 4,
			'published_mode'        => 'review',
			'published_version_id'  => 88,
		),
		$item
	);
	$record_db->review_version = array(
		'id'            => 88,
		'item_id'       => 1,
		'language_code' => 'pl',
		'title'         => 'Live person title',
		'description'   => 'Live person description',
		'unit_hashes'   => (string) json_encode( $live_hashes ),
		'mode'          => 'review',
	);
	$record_db->versions       = array(
		array(
			'id'            => 88,
			'item_id'       => 1,
			'language_code' => 'pl',
			'title'         => 'Live person title',
			'description'   => 'Live person description',
			'mode'          => 'review',
			'replaced_at'   => null,
		),
	);
	return $hash;
}

$legacy_hash         = record_legacy_overwrite( $english_live_hashes );
$refused_publication = Free_Library_Localization_Service::with_write_channel(
	'mcp',
	static function () use ( $service ) {
		return $service->transition( 1, 'pl', 'published', 4 );
	}
);
record_assert( is_wp_error( $refused_publication ) && 'review_person_version_present' === $refused_publication->get_error_code(), 'an agent\'s publication over a person\'s live passages is refused.' );
record_assert(
	is_wp_error( $refused_publication )
	&& array(
		array(
			'key'    => 'title',
			'reason' => 'person_passage',
			'text'   => 'Model working title',
			'placed' => 'title',
		),
		array(
			'key'    => 'description',
			'reason' => 'person_passage',
			'text'   => 'Model working description',
			'placed' => 'description',
		),
	) === ( $refused_publication->get_error_data()['passages'] ?? null ),
	'the publication refusal names the working text it would put live.'
);
record_assert( array() === $record_db->updates && array() === $record_db->inserts && array() === $record_db->transaction, 'the refused publication writes nothing.' );
record_assert( 0 === Free_Library_Public_Cache_Completion::$calls, 'the refused publication completes no cache token.' );
record_assert( 'approved' === ( $record_db->localization['workflow_status'] ?? null ), 'the refused publication leaves the row approved.' );

$legacy_hash              = record_legacy_overwrite( $english_live_hashes );
$GLOBALS['record_editor'] = true;
$replaced                 = Free_Library_Localization_Service::with_write_channel(
	'mcp',
	static function () use ( $service ) {
		return $service->transition( 1, 'pl', 'published', 4, true );
	}
);
record_assert( is_array( $replaced ) && 'published' === ( $replaced['workflow_status'] ?? null ), 'an editor may publish the model\'s text with replace_person_version.' );
record_assert( is_array( $replaced ) && 'model' === ( $record_db->inserts[0]['data']['mode'] ?? null ), 'the replacement publication is a model version.' );
record_assert( 2 === count( $record_db->versions ) && 88 === ( $record_db->versions[0]['id'] ?? null ) && '2026-12-09 10:00:00' === ( $record_db->versions[0]['replaced_at'] ?? null ), 'the person\'s version stays in the history, closed.' );

$legacy_hash              = record_legacy_overwrite( $english_live_hashes );
$GLOBALS['record_editor'] = false;
$forbidden_flag           = Free_Library_Localization_Service::with_write_channel(
	'mcp',
	static function () use ( $service ) {
		return $service->transition( 1, 'pl', 'published', 4, true );
	}
);
record_assert( is_wp_error( $forbidden_flag ) && 'review_forbidden' === $forbidden_flag->get_error_code(), 'replace_person_version on a transition is refused to a non-editor.' );
record_assert( is_wp_error( $forbidden_flag ) && 403 === (int) ( $forbidden_flag->get_error_data()['status'] ?? 0 ), 'the transition replacement refusal is forbidden.' );
record_assert( array() === $record_db->updates && array() === $record_db->inserts, 'the forbidden transition writes nothing.' );

$legacy_hash       = record_legacy_overwrite( $english_live_hashes, array( 'title' => 'Source title revised' ) );
$record_db->localization['description'] = 'Live person description';
$GLOBALS['record_editor'] = true;
$changed_english_publication = Free_Library_Localization_Service::with_write_channel(
	'mcp',
	static function () use ( $service ) {
		return $service->transition( 1, 'pl', 'published', 4 );
	}
);
record_assert( is_array( $changed_english_publication ), 'a field whose English changed since the person\'s version is not protected on publication.' );
record_assert( is_array( $changed_english_publication ) && 'model' === ( $record_db->inserts[0]['data']['mode'] ?? null ), 'the changed English publishes as a model version.' );

$legacy_hash              = record_legacy_overwrite( $english_live_hashes );
$GLOBALS['record_editor'] = true;
record_person( true );
$browser_publication      = $service->transition( 1, 'pl', 'published', 4 );
record_assert( is_array( $browser_publication ), 'a person\'s browser publication of the same row is allowed.' );
record_assert( is_array( $browser_publication ) && 'review' === ( $record_db->inserts[0]['data']['mode'] ?? null ) && 'person' === ( $record_db->inserts[0]['data']['accepted_via'] ?? null ), 'the person\'s publication records their acceptance.' );

// 5. Unpublish closes the live version and clears the snapshot.
$hash                     = record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Live person title',
		'published_description' => 'Live person description',
		'published_source_hash' => 'person-source-hash',
		'published_revision'    => 4,
		'published_mode'        => 'review',
		'published_version_id'  => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$record_db->review_version = array(
	'id'           => 88,
	'item_id'      => 1,
	'language_code' => 'pl',
	'title'        => 'Live person title',
	'description'  => 'Live person description',
	'unit_hashes'  => (string) json_encode( $live_hashes ),
	'mode'         => 'review',
);
$unpublish_refused = $service->unpublish( 1, 'pl', 4 );
record_assert( is_wp_error( $unpublish_refused ) && 'review_person_version_present' === $unpublish_refused->get_error_code(), 'a model\'s unpublish over a person\'s live passage is refused.' );
record_assert(
	is_wp_error( $unpublish_refused )
	&& array(
		array(
			'key'    => 'title',
			'reason' => 'person_passage',
			'text'   => null,
			'placed' => 'title',
		),
		array(
			'key'    => 'description',
			'reason' => 'person_passage',
			'text'   => null,
			'placed' => 'description',
		),
	) === ( $unpublish_refused->get_error_data()['passages'] ?? null ),
	'the unpublish refusal names the person\'s passages in the review contract shape.'
);
record_assert( array() === $record_db->updates && array() === $record_db->inserts && array() === $record_db->transaction, 'the refused unpublish writes nothing.' );

$unpublish_allowed = $service->unpublish( 1, 'pl', 4, true );
$row_updates       = array_values(
	array_filter(
		$record_db->updates,
		static function ( array $update ): bool {
			return 'wp_free_library_item_localizations' === $update['table'];
		}
	)
);
$unpublication     = $row_updates[0]['data'];
record_assert( is_array( $unpublish_allowed ), 'an editor may replace a person\'s live passage with replace_person_version.' );
record_assert(
	array_key_exists( 'published_mode', $unpublication ) && null === $unpublication['published_mode']
	&& array_key_exists( 'published_unit_hashes', $unpublication ) && null === $unpublication['published_unit_hashes']
	&& array_key_exists( 'published_version_id', $unpublication ) && null === $unpublication['published_version_id'],
	'unpublish clears the live version columns.'
);

$hash                      = record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Live person title',
		'published_description' => 'Live person description',
		'published_source_hash' => 'person-source-hash',
		'published_revision'    => 4,
		'published_mode'        => 'review',
		'published_version_id'  => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( true );
$person_unpublish          = $service->unpublish( 1, 'pl', 4 );
record_assert( is_array( $person_unpublish ), 'a person may unpublish a live text that holds their passage.' );
$version_close = array_values(
	array_filter(
		$record_db->updates,
		static function ( array $update ): bool {
			return 'wp_free_library_item_localization_versions' === $update['table'];
		}
	)
);
record_assert( 1 === count( $version_close ) && '2026-12-09 10:00:00' === ( $version_close[0]['data']['replaced_at'] ?? null ), 'unpublish closes the live version.' );
record_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $record_db->transaction, 'unpublish writes its close and row update in one transaction.' );

// 22. A machine check belongs to the live version it read.
$check_hashes = $service->unit_hashes(
	array(
		'title'       => 'Source title',
		'description' => '<p>Source description</p>',
	)
);
record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Live title',
		'published_description' => '<p>Live description</p>',
		'published_source_hash' => 'live-source-hash',
		'published_revision'    => 4,
		'published_mode'        => 'model',
		'published_version_id'  => 11,
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Live title',
	'description'   => '<p>Live description</p>',
	'unit_hashes'   => (string) json_encode( $check_hashes ),
	'mode'          => 'model',
	'replaced_at'   => null,
);
$machine_check = array(
	'at'     => 1765000000,
	'by'     => 7,
	'doubts' => array( 'title' ),
	'note'   => 'Title: unsure of the register',
	'worker' => 'Model A',
);
$recorded      = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_array( $recorded ) && 11 === ( $recorded['version_id'] ?? 0 ), 'a machine check is recorded on the live version.' );
$version_writes = array_values(
	array_filter(
		$record_db->updates,
		static function ( array $update ): bool {
			return 'wp_free_library_item_localization_versions' === $update['table'];
		}
	)
);
record_assert(
	1 === count( $version_writes ) && $machine_check === json_decode( (string) ( $version_writes[0]['data']['machine_check'] ?? '' ), true ),
	'the live version carries the check in the review contract\'s shape.'
);
record_assert(
	array( 'id' => 11, 'replaced_at' => null, 'mode' => 'model', 'machine_check' => null ) === ( $version_writes[0]['where'] ?? null ),
	'the check write is fenced on the live model version and an empty machine check.'
);
record_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $record_db->transaction, 'recording a check runs in one transaction.' );

// A version that is not the item's live version is refused and nothing is written.
record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'            => 12,
	'item_id'       => 1,
	'language_code' => 'pl',
	'replaced_at'   => null,
);
$record_db->updates        = array();
$stale_check               = $service->record_check( 1, 'pl', 12, $machine_check );
record_assert( is_wp_error( $stale_check ) && array() === $record_db->updates, 'a version that is not the live version is refused and nothing is written.' );

// A replaced live version is refused too.
record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'replaced_at'   => '2026-12-09 10:00:00',
);
$record_db->updates        = array();
$replaced_check            = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_wp_error( $replaced_check ) && array() === $record_db->updates, 'a replaced version takes no check.' );

// A live person's version, or one already checked, takes no check.
record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'review',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'mode'          => 'review',
	'machine_check' => null,
	'replaced_at'   => null,
);
$record_db->updates        = array();
$person_check              = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_wp_error( $person_check ) && array() === $record_db->updates, 'a live person\'s version takes no machine check.' );
record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'mode'          => 'model',
	'machine_check' => '{"at":1,"by":1,"doubts":[],"note":"","worker":""}',
	'replaced_at'   => null,
);
$record_db->updates        = array();
$twice_check               = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_wp_error( $twice_check ) && array() === $record_db->updates, 'a version already checked takes no second machine check.' );

// Discarding a draft restores the live writer, not the draft's author (LIB-R-528).
record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'review',
		'published_title'      => 'Live title',
		'published_description' => 'Live description',
		'published_version_id' => 11,
		'translator_id'        => 9,
	)
);
$record_db->review_version = array(
	'id'          => 11,
	'item_id'     => 1,
	'written_by'  => 3,
	'accepted_by' => null,
);
$discarded = $service->discard_working( 1, 'pl', 4 );
record_assert( is_array( $discarded ) && 3 === (int) ( $record_db->localization['translator_id'] ?? 0 ), 'discarding a draft restores the live writer, not the draft author.' );

// An LMS row is refused as every write is.
record_reset(
	array(
		'managed_by'           => 'lms',
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'mode'          => 'model',
	'machine_check' => null,
	'replaced_at'   => null,
);
$record_db->updates = array();
$lms_check          = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_wp_error( $lms_check ) && 'localization_managed_by_lms' === $lms_check->get_error_code() && array() === $record_db->updates, 'an LMS row takes no check.' );

record_reset(
	array(
		'managed_by'           => 'lms',
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->updates = array();
$lms_mark           = $service->mark_live_reviewed( 1, 'pl', 4, 9, 'agent' );
record_assert( is_wp_error( $lms_mark ) && 'localization_managed_by_lms' === $lms_mark->get_error_code() && array() === $record_db->updates, 'an LMS row takes no live-review confirmation.' );

record_reset(
	array(
		'managed_by' => 'lms',
	)
);
$record_db->updates = array();
$record_db->queries = array();
$lms_discard        = $service->discard_working( 1, 'pl', 4 );
$lms_deletes        = array_filter( $record_db->queries, static fn( $sql ): bool => str_starts_with( (string) $sql, 'DELETE FROM' ) );
record_assert( is_wp_error( $lms_discard ) && 'localization_managed_by_lms' === $lms_discard->get_error_code() && array() === $record_db->updates && array() === $lms_deletes, 'an LMS row takes no discard.' );


// 4b. A hand-in and a send-back are recorded.
$contract_time = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/';

$hash                           = record_reset();
$GLOBALS['record_current_user'] = 7;
record_person( true );
$person_hand_in                 = $service->transition( 1, 'pl', 'in_review', 4 );
$person_record                  = json_decode( (string) ( $record_db->localization['handed_in'] ?? '' ), true );
record_assert( is_array( $person_hand_in ) && 'in_review' === ( $record_db->localization['workflow_status'] ?? null ), 'a person hands a draft in through the same transition.' );
record_assert(
	is_array( $person_record )
	&& 7 === ( $person_record['by'] ?? null )
	&& 'person' === ( $person_record['via'] ?? null )
	&& array_key_exists( 'worker', $person_record ) && null === $person_record['worker']
	&& '' === ( $person_record['note'] ?? null )
	&& 1 === preg_match( $contract_time, (string) ( $person_record['at'] ?? '' ) ),
	'a person\'s hand-in records who, how, when and no worker.'
);
record_assert( 5 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'a hand-in still advances the revision by exactly one.' );

$hash                           = record_reset();
$GLOBALS['record_current_user'] = 8;
record_person( false );
$service->transition( 1, 'pl', 'in_review', 4 );
$app_record = json_decode( (string) ( $record_db->localization['handed_in'] ?? '' ), true );
record_assert(
	is_array( $app_record ) && 8 === ( $app_record['by'] ?? null ) && 'agent' === ( $app_record['via'] ?? null ) && array_key_exists( 'worker', $app_record ) && null === $app_record['worker'],
	'an application password hands in as the same user through an agent.'
);

$hash = record_reset();
$service->transition(
	1,
	'pl',
	'in_review',
	4,
	false,
	array(
		'by'     => null,
		'via'    => 'agent',
		'worker' => 'worker-a',
	)
);
$run_record = json_decode( (string) ( $record_db->localization['handed_in'] ?? '' ), true );
record_assert(
	is_array( $run_record ) && array_key_exists( 'by', $run_record ) && null === $run_record['by'] && 'agent' === ( $run_record['via'] ?? null ) && 'worker-a' === ( $run_record['worker'] ?? null ),
	'a run hands in with no person and its worker label.'
);

$hash = record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => (string) json_encode( array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) ),
	)
);
$service->transition( 1, 'pl', 'draft', 4 );
record_assert( array_key_exists( 'handed_in', $record_db->localization ) && null === $record_db->localization['handed_in'], 'leaving review clears the hand-in.' );

$hash                           = record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => (string) json_encode( array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) ),
	)
);
$GLOBALS['record_current_user'] = 9;
record_person( true );
$send_back                      = $service->return_to_draft( 1, 'pl', 4, '  Please fix the title  ' );
$returned_record                = json_decode( (string) ( $record_db->localization['returned'] ?? '' ), true );
record_assert( is_array( $send_back ) && 'draft' === ( $record_db->localization['workflow_status'] ?? null ), 'a send-back returns the text to draft.' );
record_assert( null === $record_db->localization['handed_in'], 'a send-back ends the hand-in.' );
record_assert(
	is_array( $returned_record )
	&& 9 === ( $returned_record['by'] ?? null )
	&& 'person' === ( $returned_record['via'] ?? null )
	&& 'Please fix the title' === ( $returned_record['note'] ?? null )
	&& 1 === preg_match( $contract_time, (string) ( $returned_record['at'] ?? '' ) ),
	'a send-back records who, how, when and the note as stored.'
);
record_assert( 5 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'a send-back still advances the revision by exactly one.' );

$hash                           = record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => (string) json_encode( array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) ),
	)
);
$GLOBALS['record_current_user'] = 9;
$empty_note                     = $service->return_to_draft( 1, 'pl', 4, '   ' );
record_assert( is_wp_error( $empty_note ) && 'review_invalid_request' === $empty_note->get_error_code(), 'a send-back refuses an empty note.' );
record_assert( is_wp_error( $empty_note ) && array( 'note' ) === ( $empty_note->get_error_data()['fields'] ?? null ), 'the refusal names the note field.' );
record_assert( array() === $record_db->updates, 'a refused send-back writes nothing.' );
$long_note = $service->return_to_draft( 1, 'pl', 4, str_repeat( 'a', 2001 ) );
record_assert( is_wp_error( $long_note ) && 'review_invalid_request' === $long_note->get_error_code(), 'a send-back refuses a note over 2,000 characters.' );
record_assert( array() === $record_db->updates, 'a too-long send-back writes nothing.' );
$two_thousand = $service->return_to_draft( 1, 'pl', 4, str_repeat( 'a', 2000 ) );
record_assert( is_array( $two_thousand ), 'a send-back accepts exactly 2,000 characters.' );

$hash                           = record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => (string) json_encode( array( 'by' => 9, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) ),
	)
);
$GLOBALS['record_current_user'] = 9;
$own_send_back                  = $service->return_to_draft( 1, 'pl', 4, 'I changed my mind.' );
record_assert( is_wp_error( $own_send_back ) && 'review_forbidden' === $own_send_back->get_error_code(), 'the person who handed a text in cannot send it back.' );
record_assert( array() === $record_db->updates, 'a refused self send-back writes nothing.' );

$hash                           = record_reset(
	array(
		'workflow_status' => 'draft',
		'returned'        => (string) json_encode( array( 'by' => 9, 'via' => 'person', 'at' => '2026-12-09T10:00:00Z', 'note' => 'Again.' ) ),
	)
);
$service->transition( 1, 'pl', 'in_review', 4 );
record_assert( array_key_exists( 'returned', $record_db->localization ) && null === $record_db->localization['returned'], 'the next hand-in clears an earlier send-back.' );

$hash                     = record_reset(
	array(
		'workflow_status' => 'approved',
		'returned'        => (string) json_encode( array( 'by' => 9, 'via' => 'person', 'at' => '2026-12-09T10:00:00Z', 'note' => 'Again.' ) ),
	)
);
$GLOBALS['record_editor']  = true;
$record_db->localization['published_revision'] = 0;
$service->transition( 1, 'pl', 'published', 4 );
record_assert( array_key_exists( 'returned', $record_db->localization ) && null === $record_db->localization['returned'], 'a publication clears an earlier send-back.' );

// 4c. A hand-in ends whenever the text leaves review, whichever write moves it.
$handed_record   = (string) json_encode( array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) );
$returned_record = (string) json_encode( array( 'by' => 9, 'via' => 'person', 'at' => '2026-12-09T10:00:00Z', 'note' => 'Fix it.' ) );

$hash = record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => $handed_record,
		'returned'        => $returned_record,
	)
);
record_person( false );
$service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Changed working title',
		'description'       => 'Working description',
	)
);
record_assert( 'draft' === ( $record_db->localization['workflow_status'] ?? null ) && null === $record_db->localization['handed_in'], 'a save over a handed-in row clears the hand-in.' );

$hash = record_reset(
	array(
		'workflow_status'    => 'in_review',
		'handed_in'          => $handed_record,
		'returned'           => $returned_record,
		'working_written_as' => 'model',
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Run title',
		'description' => '<p>Run description</p>',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( 'published' === ( $record_db->localization['workflow_status'] ?? null ) && null === $record_db->localization['handed_in'], 'a run publication over a handed-in row clears the hand-in.' );
record_assert( null === $record_db->localization['returned'], 'a run publication over a handed-in row clears the send-back.' );

$hash = record_reset(
	array(
		'workflow_status'        => 'in_review',
		'handed_in'              => $handed_record,
		'returned'               => $returned_record,
		'title'                  => 'Old live title',
		'description'            => 'Person changed description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'source_hash'            => 'old-source',
		'is_stale'               => 1,
		'provenance'             => 'manual',
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'Old live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( 'in_review' === ( $record_db->localization['workflow_status'] ?? null ) && $handed_record === ( $record_db->localization['handed_in'] ?? null ), 'a publication that keeps a person\'s handed-in draft leaves the hand-in.' );
record_assert( $returned_record === ( $record_db->localization['returned'] ?? null ), 'a publication that keeps a person\'s handed-in draft leaves the send-back.' );

$hash = record_reset(
	array(
		'workflow_status'        => 'draft',
		'returned'               => $returned_record,
		'title'                  => 'Old live title',
		'description'            => 'Person changed description',
		'working_written_as'     => 'person',
		'working_unit_hashes'    => (string) json_encode( $live_hashes ),
		'source_hash'            => 'old-source',
		'is_stale'               => 1,
		'provenance'             => 'manual',
		'published_title'        => 'Old live title',
		'published_description'  => 'Old live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( false );
$service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'Old live description',
		'source_hash' => $hash,
	),
	'run',
	9,
	'Model A'
);
record_assert( 'draft' === ( $record_db->localization['workflow_status'] ?? null ) && $returned_record === ( $record_db->localization['returned'] ?? null ), 'a publication that keeps a person\'s sent-back draft leaves the send-back.' );

$hash = record_reset(
	array(
		'workflow_status'        => 'in_review',
		'handed_in'              => $handed_record,
		'working_written_as'     => 'model',
		'published_title'        => 'Live title',
		'published_description'  => 'Live description',
		'published_source_hash'  => $hash,
		'published_revision'     => 4,
		'published_mode'         => 'model',
		'published_version_id'   => 88,
	)
);
$GLOBALS['record_editor'] = true;
record_person( true );
$record_db->review_version = array(
	'id'            => 88,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Live title',
	'description'   => 'Live description',
	'mode'          => 'model',
);
$service->unpublish( 1, 'pl', 4 );
record_assert( 'draft' === ( $record_db->localization['workflow_status'] ?? null ) && null === $record_db->localization['handed_in'], 'an unpublish over a handed-in row clears the hand-in.' );

$hash = record_reset(
	array(
		'workflow_status' => 'published',
		'handed_in'       => $handed_record,
	)
);
$edit_shape = $service->get_localization( 1, 'pl' );
record_assert( is_array( $edit_shape ) && null === ( $edit_shape['handed_in'] ?? null ), 'the edit shape reports a hand-in only while the text is in review.' );

// 4d. A send-back needs a text that was handed in.
foreach ( array( 'draft', 'approved', 'published' ) as $not_handed_status ) {
	record_reset( array( 'workflow_status' => $not_handed_status ) );
	$GLOBALS['record_current_user'] = 9;
	$not_handed                      = $service->return_to_draft( 1, 'pl', 4, 'Please fix it.' );
	record_assert( is_wp_error( $not_handed ) && 'invalid_localization_transition' === $not_handed->get_error_code() && 409 === (int) ( $not_handed->get_error_data()['status'] ?? 0 ), 'a send-back from ' . $not_handed_status . ' is refused as an invalid transition.' );
	record_assert( array() === $record_db->updates && $not_handed_status === ( $record_db->localization['workflow_status'] ?? null ) && null === ( $record_db->localization['returned'] ?? null ), 'a refused send-back from ' . $not_handed_status . ' writes nothing.' );
}


// 23. The review provider's service paths: confirm, discard, restore, facts.
$hash = record_reset(
	array(
		'workflow_status'      => 'published',
		'working_written_as'   => 'model',
		'published_title'      => 'Live title',
		'published_description' => 'Live description',
		'published_source_hash' => $hash,
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version = array(
	'id'          => 11,
	'item_id'     => 1,
	'language_code' => 'pl',
	'mode'        => 'model',
	'replaced_at' => null,
);
$GLOBALS['record_current_user'] = 9;
$marked = $service->mark_live_reviewed( 1, 'pl', 4, 9, 'agent' );
record_assert( is_array( $marked ) && 'review' === ( $record_db->localization['published_mode'] ?? null ), 'marking reviewed sets the row\'s published mode.' );
record_assert( 4 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'marking reviewed does not rise the revision.' );
$mark_version_write = array_values(
	array_filter(
		$record_db->updates,
		static function ( array $update ): bool {
			return 'wp_free_library_item_localization_versions' === $update['table'];
		}
	)
);
record_assert(
	1 === count( $mark_version_write )
	&& 9 === ( $mark_version_write[0]['data']['accepted_by'] ?? null )
	&& 'agent' === ( $mark_version_write[0]['data']['accepted_via'] ?? null )
	&& '2026-12-09 10:00:00' === ( $mark_version_write[0]['data']['accepted_at'] ?? null )
	&& 11 === (int) ( $mark_version_write[0]['where']['id'] ?? 0 )
	&& array_key_exists( 'replaced_at', $mark_version_write[0]['where'] ),
	'marking reviewed records the acceptance on the live version only.'
);
record_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $record_db->transaction, 'marking reviewed writes in one transaction.' );

record_reset(
	array(
		'workflow_status'      => 'published',
		'working_written_as'   => 'model',
		'published_title'      => 'Live title',
		'published_description' => 'Live description',
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->updates = array();
$stale_mark         = $service->mark_live_reviewed( 1, 'pl', 99, 9, 'person' );
record_assert( is_wp_error( $stale_mark ) && 'localization_revision_conflict' === $stale_mark->get_error_code() && array() === $record_db->updates, 'marking reviewed refuses a stale revision and writes nothing.' );

// A publication with stated facts: mode, acceptance, writer and machine check.
$hash = record_reset(
	array(
		'workflow_status'    => 'draft',
		'title'              => 'Working title',
		'description'        => 'Working description',
		'working_written_as' => 'model',
		'translator_id'      => 7,
	)
);
$GLOBALS['record_current_user'] = 9;
$fact_check = array( 'at' => '2026-12-09T10:00:00Z', 'by' => 9, 'worker' => 'Model A', 'note' => 'Checked.', 'doubts' => array( 'title' ) );
$fact_published = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Working title',
		'description' => 'Working description',
		'source_hash' => $hash,
	),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'review',
		'accepted_by'          => 9,
		'accepted_via'         => 'agent',
		'authorised_publisher' => true,
	)
);
$fact_version = $record_db->inserts[0]['data'] ?? array();
record_assert( is_array( $fact_published ), 'a publication with stated facts succeeds for an authorised publisher who is not an editor here.' );
record_assert( 'review' === ( $fact_version['mode'] ?? null ) && 9 === ( $fact_version['accepted_by'] ?? null ) && 'agent' === ( $fact_version['accepted_via'] ?? null ), 'the stated acceptance is recorded on the version.' );
record_assert( array_key_exists( 'written_by', $fact_version ) && null === $fact_version['written_by'], 'a model\'s text accepted as a person\'s names no writer.' );

$hash = record_reset(
	array(
		'workflow_status'    => 'draft',
		'title'              => 'Person title',
		'description'        => 'Person description',
		'working_written_as' => 'person',
		'translator_id'      => 7,
	)
);
$GLOBALS['record_current_user'] = 9;
$person_fact = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Person title',
		'description' => 'Person description',
		'source_hash' => $hash,
	),
	'mcp',
	9,
	'',
	false,
	array(
		'mode'                 => 'review',
		'accepted_by'          => 9,
		'accepted_via'         => 'agent',
		'authorised_publisher' => true,
	)
);
$person_fact_version = $record_db->inserts[0]['data'] ?? array();
record_assert( is_array( $person_fact ) && 7 === ( $person_fact_version['written_by'] ?? null ), 'a person\'s text accepted as a person\'s names its writer.' );

$hash = record_reset(
	array(
		'workflow_status'    => 'draft',
		'working_written_as' => 'model',
	)
);
$checked_fact = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Run title',
		'description' => '<p>Run description</p>',
		'source_hash' => $hash,
	),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
		'machine_check'        => $fact_check,
	)
);
$checked_version = $record_db->inserts[0]['data'] ?? array();
record_assert( is_array( $checked_fact ) && 'model' === ( $checked_version['mode'] ?? null ), 'a model publication with stated facts succeeds.' );
record_assert( $fact_check === json_decode( (string) ( $checked_version['machine_check'] ?? '' ), true ), 'the stated machine check is recorded on the new version.' );

// Discard: with something live the working text becomes the live text again.
$hash = record_reset(
	array(
		'workflow_status'         => 'draft',
		'title'                   => 'Draft title',
		'description'             => 'Draft description',
		'working_written_as'      => 'model',
		'published_title'         => 'Live title',
		'published_description'   => 'Live description',
		'published_source_hash'   => 'live-hash',
		'published_unit_hashes'   => '{"title":"lt"}',
		'published_revision'      => 4,
		'published_mode'          => 'review',
		'published_version_id'    => 11,
	)
);
$discarded = $service->discard_working( 1, 'pl', 4 );
record_assert( is_array( $discarded ), 'discarding over a live text succeeds.' );
record_assert( 'Live title' === ( $record_db->localization['title'] ?? null ) && 'published' === ( $record_db->localization['workflow_status'] ?? null ), 'the discarded working text becomes the live text again.' );
record_assert( 'person' === ( $record_db->localization['working_written_as'] ?? null ) && '{"title":"lt"}' === ( $record_db->localization['working_unit_hashes'] ?? null ) && 'live-hash' === ( $record_db->localization['source_hash'] ?? null ), 'the discarded text takes the live text\'s authorship, fingerprints and source hash.' );
record_assert( 5 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'discarding advances the revision by one.' );

// Discard with nothing live deletes the row; versions stay.
record_reset(
	array(
		'workflow_status'    => 'draft',
		'working_written_as' => 'model',
	)
);
$record_db->updates = array();
$deleted_discard    = $service->discard_working( 1, 'pl', 4 );
record_assert( is_array( $deleted_discard ) && 0 === (int) ( $deleted_discard['content_revision'] ?? -1 ), 'discarding with nothing live deletes the working row.' );
record_assert( null === $record_db->localization, 'the deleted row is gone in the double.' );

// Restore loads a version into the working text as the restorer's draft.
$hash = record_reset(
	array(
		'workflow_status'    => 'draft',
		'working_written_as' => 'model',
	)
);
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Version title',
	'description'   => 'Version description',
	'mode'          => 'review',
	'replaced_at'   => null,
);
$GLOBALS['record_current_user'] = 9;
$restored = $service->restore_localization_version( 1, 'pl', 11, 4, 9, 'person' );
record_assert( is_array( $restored ), 'restoring a version succeeds.' );
record_assert( 'Version title' === ( $record_db->localization['title'] ?? null ) && 'Version description' === ( $record_db->localization['description'] ?? null ) && 'draft' === ( $record_db->localization['workflow_status'] ?? null ), 'the restored version becomes the working draft.' );
record_assert( 'person' === ( $record_db->localization['working_written_as'] ?? null ) && 9 === (int) ( $record_db->localization['translator_id'] ?? 0 ) && 5 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'the restored draft is the restorer\'s and advances the revision.' );

// Restore with no row is guarded on the item's revision (provider revision 0).
record_reset();
$record_db->localization = null;
$record_db->review_version = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Version title',
	'description'   => 'Version description',
	'mode'          => 'model',
	'replaced_at'   => null,
);
$created_restore = $service->restore_localization_version( 1, 'pl', 11, 0, 9, 'agent' );
record_assert( is_array( $created_restore ), 'restoring with no row creates one.' );
record_assert( 6 === (int) ( $record_db->localization['content_revision'] ?? 0 ), 'a created row starts past the item\'s revision.' );
record_assert( 'person' === ( $record_db->localization['working_written_as'] ?? null ) && 'mcp' === ( $record_db->localization['provenance'] ?? null ), 'a restore through an agent is the restorer\'s person text with agent provenance.' );

// Version reads for history.
$record_db->version_rows = array(
	array( 'id' => 11, 'item_id' => 1, 'language_code' => 'pl', 'title' => 'Old', 'mode' => 'model', 'replaced_at' => '2026-12-01 00:00:00' ),
	array( 'id' => 12, 'item_id' => 1, 'language_code' => 'pl', 'title' => 'New', 'mode' => 'review', 'replaced_at' => null ),
	array( 'id' => 13, 'item_id' => 1, 'language_code' => 'de', 'title' => 'Other', 'mode' => 'model', 'replaced_at' => null ),
);
$listed = $service->list_versions( 1, 'pl', 1 );
record_assert( is_array( $listed ) && 1 === count( $listed ) && 12 === (int) ( $listed[0]['id'] ?? 0 ), 'the version list is newest first and bounded.' );
$record_db->review_version = $record_db->version_rows[1];
$one_version               = $service->get_version( 1, 'pl', 12 );
record_assert( is_array( $one_version ) && 'New' === ( $one_version['title'] ?? null ), 'one version reads by its identifiers.' );

// A hand-in through the run layer may carry the submitter's note.
$hash = record_reset();
$service->transition(
	1,
	'pl',
	'in_review',
	4,
	false,
	array(
		'by'     => 7,
		'via'    => 'person',
		'worker' => null,
		'note'   => 'Please check the title.',
	)
);
$noted_hand_in = json_decode( (string) ( $record_db->localization['handed_in'] ?? '' ), true );
record_assert( is_array( $noted_hand_in ) && 'Please check the title.' === ( $noted_hand_in['note'] ?? null ), 'a hand-in records the note it was given.' );

// A backslash is literal text: REST and JSON input reach the service unslashed.
$hash = record_reset();
$backslash_save = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Path C:\temp\alpha',
		'description'       => '<p>Path C:\temp\alpha</p>',
	)
);
record_assert( is_array( $backslash_save ) && 'Path C:\temp\alpha' === ( $backslash_save['title'] ?? null ), 'a saved title keeps literal backslashes.' );
record_assert( is_array( $backslash_save ) && '<p>Path C:\temp\alpha</p>' === ( $backslash_save['description'] ?? null ), 'a saved description keeps literal backslashes.' );

$hash = record_reset();
$service->transition(
	1,
	'pl',
	'in_review',
	4,
	false,
	array(
		'by'     => 7,
		'via'    => 'person',
		'worker' => null,
		'note'   => 'Keep C:\temp and \alpha.',
	)
);
$slashed_hand_in = json_decode( (string) ( $record_db->localization['handed_in'] ?? '' ), true );
record_assert( is_array( $slashed_hand_in ) && 'Keep C:\temp and \alpha.' === ( $slashed_hand_in['note'] ?? null ), 'a hand-in note keeps literal backslashes.' );


// 24. A committed write whose public-cache completion fails still answers success (LIB-173a).
$record_shutdown_scheduled = static function (): bool {
	foreach ( (array) ( $GLOBALS['record_actions']['shutdown'] ?? array() ) as $scheduled ) {
		if ( 'free_library_invalidate_public_cache' === ( $scheduled[0] ?? null ) ) {
			return true;
		}
	}
	return false;
};
Free_Library_Public_Cache_Completion::$result = false;

$hash = record_reset();
Free_Library_Public_Cache_Completion::$result = false;
record_person( true );
$cache_fail_save = $service->save_localization(
	1,
	'pl',
	array(
		'title'             => 'Cache-fail saved title',
		'description'       => 'Cache-fail saved description',
		'source_hash'       => $hash,
		'expected_revision' => 4,
	)
);
record_assert( is_array( $cache_fail_save ), 'a save whose cache completion fails answers with the saved row, not an error.' );
record_assert( 'Cache-fail saved title' === ( $record_db->localization['title'] ?? null ), 'the save is stored although its cache step failed.' );
record_assert( 'Cache-fail saved title' === ( $service->get_localization( 1, 'pl' )['title'] ?? null ), 'the next read after a cache-failed save returns the new text.' );
record_assert( (int) ( $GLOBALS['record_cache_bumps'] ?? 0 ) >= 1, 'a cache-failed save retries the public invalidation directly.' );
record_assert( $record_shutdown_scheduled(), 'a cache-failed save schedules a shutdown invalidation as a second recovery.' );

record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'title'                 => 'Old live title',
		'published_title'       => 'Old live title',
		'published_description' => 'Old live description',
		'published_revision'    => 4,
		'published_mode'        => 'model',
		'published_version_id'  => 11,
	)
);
$record_public_cache = array();
$record_public_read  = static function () use ( $service, &$record_public_cache ) {
	$token = (string) ( $GLOBALS['record_public_cache_version'] ?? 'token-0' );
	if ( ! array_key_exists( $token, $record_public_cache ) ) {
		$row                          = $service->get_public_localization( 1, 'pl' );
		$record_public_cache[ $token ] = is_array( $row ) ? ( $row['title'] ?? null ) : null;
	}
	return $record_public_cache[ $token ];
};
$record_token_before = (string) $GLOBALS['record_public_cache_version'];
record_assert( 'Old live title' === $record_public_read(), 'the public read primes a stale entry under the current generation.' );
Free_Library_Public_Cache_Completion::$result = false;
$GLOBALS['record_current_user']               = 9;
$cache_fail_publish                           = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'New live description',
		'source_hash' => $service->get_source_hash( $record_db->item ),
	),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
		'expected_revision'    => 4,
	)
);
record_assert( is_array( $cache_fail_publish ), 'a publication whose cache completion fails answers with the published row, not an error.' );
record_assert( 'New live title' === ( $record_db->localization['published_title'] ?? null ), 'the publication is stored although its cache step failed.' );
record_assert( $record_token_before !== (string) $GLOBALS['record_public_cache_version'] && (int) ( $GLOBALS['record_cache_bumps'] ?? 0 ) >= 1, 'the fallback invalidation moves the public generation after a cache failure.' );
record_assert( 'New live title' === $record_public_read(), 'the next public read misses the stale generation and returns the new text.' );
record_assert( 'Old live title' === ( $record_public_cache[ $record_token_before ] ?? null ), 'the stale entry remains only under the orphaned generation.' );

record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Live title',
		'published_description' => 'Live description',
		'published_revision'    => 4,
		'published_mode'        => 'model',
		'published_version_id'  => 11,
	)
);
$record_db->review_version                      = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'mode'          => 'model',
	'replaced_at'   => null,
);
Free_Library_Public_Cache_Completion::$result = false;
$cache_fail_marked                            = $service->mark_live_reviewed( 1, 'pl', 4, 9, 'agent' );
record_assert( is_array( $cache_fail_marked ) && 'review' === ( $record_db->localization['published_mode'] ?? null ), 'confirming whose cache step fails answers success and stores the confirmation.' );

record_reset();
Free_Library_Public_Cache_Completion::$result = false;
$cache_fail_submit                            = $service->transition( 1, 'pl', 'in_review', 4 );
record_assert( is_array( $cache_fail_submit ) && 'in_review' === ( $record_db->localization['workflow_status'] ?? null ), 'a hand-in whose cache step fails answers success and stores the hand-in.' );

record_reset(
	array(
		'workflow_status' => 'in_review',
		'handed_in'       => (string) json_encode( array( 'by' => 7, 'via' => 'person', 'worker' => null, 'at' => '2026-12-09T10:00:00Z', 'note' => '' ) ),
	)
);
Free_Library_Public_Cache_Completion::$result = false;
$GLOBALS['record_current_user']               = 9;
record_person( true );
$cache_fail_return = $service->return_to_draft( 1, 'pl', 4, 'Please fix the title.' );
record_assert( is_array( $cache_fail_return ) && 'draft' === ( $record_db->localization['workflow_status'] ?? null ), 'a send-back whose cache step fails answers success and stores the send-back.' );

record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Live person title',
		'published_description' => 'Live person description',
		'published_source_hash' => 'person-source-hash',
		'published_revision'    => 4,
		'published_mode'        => 'review',
		'published_version_id'  => 88,
	)
);
Free_Library_Public_Cache_Completion::$result = false;
$GLOBALS['record_editor']                     = true;
record_person( true );
$cache_fail_unpublish = $service->unpublish( 1, 'pl', 4 );
record_assert( is_array( $cache_fail_unpublish ) && 0 === (int) ( $record_db->localization['published_revision'] ?? -1 ), 'a withdrawal whose cache step fails answers success and stores the withdrawal.' );

record_reset(
	array(
		'title'                   => 'Draft title',
		'description'             => 'Draft description',
		'working_written_as'      => 'model',
		'published_title'         => 'Live title',
		'published_description'   => 'Live description',
		'published_source_hash'   => 'live-hash',
		'published_unit_hashes'   => '{"title":"lt"}',
		'published_revision'      => 4,
		'published_mode'          => 'review',
		'published_version_id'    => 11,
	)
);
Free_Library_Public_Cache_Completion::$result = false;
$cache_fail_discard                           = $service->discard_working( 1, 'pl', 4 );
record_assert( is_array( $cache_fail_discard ) && 'Live title' === ( $record_db->localization['title'] ?? null ), 'a discard over a live text whose cache step fails answers success and stores the discard.' );

record_reset( array( 'working_written_as' => 'model' ) );
Free_Library_Public_Cache_Completion::$result = false;
$cache_fail_delete_discard                    = $service->discard_working( 1, 'pl', 4 );
record_assert( is_array( $cache_fail_delete_discard ) && null === $record_db->localization, 'a discard deleting the row whose cache step fails answers success and stores the deletion.' );
record_assert( (int) ( $GLOBALS['record_cache_bumps'] ?? 0 ) >= 1, 'the deleting discard retries the public invalidation directly.' );

record_reset( array( 'working_written_as' => 'model' ) );
$record_db->review_version                      = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Version title',
	'description'   => 'Version description',
	'mode'          => 'review',
	'replaced_at'   => null,
);
Free_Library_Public_Cache_Completion::$result = false;
$GLOBALS['record_current_user']               = 9;
$cache_fail_restore                           = $service->restore_localization_version( 1, 'pl', 11, 4, 9, 'person' );
record_assert( is_array( $cache_fail_restore ) && 'Version title' === ( $record_db->localization['title'] ?? null ), 'a restore whose cache step fails answers success and stores the restored draft.' );

record_reset(
	array(
		'workflow_status'       => 'published',
		'working_written_as'    => 'model',
		'published_title'       => 'Old live title',
		'published_description' => 'Old live description',
		'published_revision'    => 4,
		'published_mode'        => 'model',
		'published_version_id'  => 11,
	)
);
Free_Library_Public_Cache_Completion::$result = false;
$GLOBALS['record_current_user']               = 9;
$cache_fail_write                             = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'New live description',
		'source_hash' => $service->get_source_hash( $record_db->item ),
	),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
		'expected_revision'    => 99,
	)
);
record_assert( is_wp_error( $cache_fail_write ) && 'localization_revision_conflict' === $cache_fail_write->get_error_code(), 'a failing write still answers an error while the cache step is failing.' );
record_assert( 'Old live title' === ( $record_db->localization['published_title'] ?? null ) && 0 === (int) ( $GLOBALS['record_cache_bumps'] ?? 0 ), 'the failed write stores nothing and attempts no fallback invalidation.' );
Free_Library_Public_Cache_Completion::$result = true;

// A guarded write's database error is a save failure; only a clean zero-row result is a revision race.
$hash                    = record_reset();
$record_db->update_fault = 'error';
$save_db_error           = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Database error',
		'description'       => 'Database error',
	)
);
record_assert( is_wp_error( $save_db_error ) && 'localization_save_failed' === $save_db_error->get_error_code(), 'a database error on a guarded save is a save failure, not a revision conflict.' );

$hash                    = record_reset();
$record_db->update_fault = 'race';
$save_race               = $service->save_localization(
	1,
	'pl',
	array(
		'source_hash'       => $hash,
		'expected_revision' => 4,
		'title'             => 'Lost race',
		'description'       => 'Lost race',
	)
);
record_assert( is_wp_error( $save_race ) && 'localization_revision_conflict' === $save_race->get_error_code(), 'a clean zero-row save is a revision conflict.' );

$hash                    = record_reset();
$record_db->update_fault = 'error';
$publish_db_error        = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'New live title',
		'description' => 'New live description',
		'source_hash' => $hash,
	),
	'mcp',
	9,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
		'expected_revision'    => 4,
	)
);
record_assert( is_wp_error( $publish_db_error ) && 'localization_save_failed' === $publish_db_error->get_error_code(), 'a database error on a guarded publication is a save failure, not a revision conflict.' );

$hash                    = record_reset();
$record_db->update_fault = 'error';
$transition_db_error     = $service->transition( 1, 'pl', 'in_review', 4 );
record_assert( is_wp_error( $transition_db_error ) && 'localization_save_failed' === $transition_db_error->get_error_code(), 'a database error on a guarded hand-in is a save failure, not a revision conflict.' );

$hash                    = record_reset(
	array(
		'workflow_status'      => 'published',
		'working_written_as'   => 'model',
		'published_title'      => 'Live title',
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->update_fault = 'error';
$GLOBALS['record_editor'] = true;
$unpublish_db_error      = $service->unpublish( 1, 'pl', 4 );
record_assert( is_wp_error( $unpublish_db_error ) && 'localization_save_failed' === $unpublish_db_error->get_error_code(), 'a database error on a guarded withdrawal is a save failure, not a revision conflict.' );

record_reset(
	array(
		'published_revision'   => 4,
		'published_mode'       => 'model',
		'published_version_id' => 11,
	)
);
$record_db->review_version    = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'mode'          => 'model',
	'machine_check' => null,
	'replaced_at'   => null,
);
$record_db->update_fault_where = 'machine_check';
$record_db->update_fault       = 'race';
$lost_check                   = $service->record_check( 1, 'pl', 11, $machine_check );
record_assert( is_wp_error( $lost_check ) && 'translation_version_not_current' === $lost_check->get_error_code(), 'a check whose version update loses the row reports the version as not current.' );

// A publication locks the item before its localization row (round 3).
$hash                     = record_reset();
$record_db->queries       = array();
$GLOBALS['record_editor'] = true;
$locked_publish           = $service->publish_localization(
	1,
	'pl',
	array(
		'title'       => 'Locked title',
		'description' => 'Locked body',
		'source_hash' => $hash,
	),
	'mcp',
	7,
	'Model A',
	false,
	array(
		'mode'                 => 'model',
		'authorised_publisher' => true,
		'expected_revision'    => 4,
	)
);
$item_lock_at = array_search( 'SELECT * FROM wp_free_library_items WHERE id = 1 FOR UPDATE', $record_db->queries, true );
$loc_lock_at  = array_search( 'SELECT id, content_revision FROM wp_free_library_item_localizations WHERE id = 5 FOR UPDATE', $record_db->queries, true );
record_assert( is_array( $locked_publish ) && is_int( $item_lock_at ) && is_int( $loc_lock_at ) && $item_lock_at < $loc_lock_at, 'a publication locks the item before its localization row.' );

fwrite( STDOUT, "Localization record: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );
