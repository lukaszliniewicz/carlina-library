<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['localization_sql_assertions'] = 0;
$GLOBALS['localization_sql_cache_bumps'] = 0;
$GLOBALS['localization_sql_editor']      = true;

function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	$value = strtolower( trim( (string) $value ) );
	return '' === $value ? $fallback : $value;
}

function free_library_bump_public_cache_version() {
	$GLOBALS['localization_sql_cache_bumps']++;
}

require_once __DIR__ . '/fixtures/localization-command/class-free-library-transaction-state.php';
require_once __DIR__ . '/fixtures/localization-command/class-free-library-public-cache-completion.php';

/**
 * Return the fixture-controlled editor state used by unpublish tests.
 *
 * @return bool Whether the test principal has editor authority.
 */
function free_library_is_editor_or_admin() {
	return ! empty( $GLOBALS['localization_sql_editor'] );
}

function free_library_localization_migration_ready() {
	return true;
}

/**
 * Return the fixture-controlled localization feature state.
 *
 * @return bool Whether localization reads are enabled.
 */
function free_library_localization_feature_enabled() {
	return ! empty( $GLOBALS['localization_sql_feature_flags']['localization'] );
}

/**
 * Return the fixture-controlled variant-player feature state.
 *
 * @return bool Whether variant-player reads are enabled.
 */
function free_library_variant_player_feature_enabled() {
	return ! empty( $GLOBALS['localization_sql_feature_flags']['variants'] );
}

function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}

function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

function wp_unslash( $value ) {
	return $value;
}

function wp_kses_post( $value ) {
	return (string) $value;
}

function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\\-]/', '', (string) $value ) );
}

function current_time( $type ) {
	unset( $type );
	return '2026-08-21 00:00:00';
}

function get_current_user_id() {
	return 17;
}

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message, $data = array() ) {
		$this->code = (string) $code;
		$this->message = (string) $message;
		$this->data = $data;
	}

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

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		$tables = array(
			'items'                       => 'wp_free_library_items',
			'item_localizations'          => 'wp_free_library_item_localizations',
			'item_localization_versions'  => 'wp_free_library_item_localization_versions',
		);

		if ( ! isset( $tables[ $name ] ) ) {
			throw new RuntimeException( 'Unexpected logical table requested: ' . (string) $name );
		}

		return $tables[ $name ];
	}
}

final class Localization_SQL_Boundary_WPDB {
	/**
	 * Synthetic connection prefix for captured-origin read guards.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	public $last_error = '';
	public $prepare_calls = array();
	public $queries = array();
	public $unexpected_queries = array();
	public $writes = array();
	public $table_mode = 'present';
	/**
	 * Escape LIKE values as wpdb does.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}
	public $item_mode = 'row';
	public $list_mode = 'rows';
	public $localization_mode = 'row';
	public $localization_error = 'localization lookup failed';
	/**
	 * Result mode for the localization read after an acknowledged write.
	 *
	 * @var string|null
	 */
	public $post_write_localization_mode = null;
	/**
	 * Returned-row overrides applied to one post-write read only.
	 *
	 * @var array<string,mixed>
	 */
	public $post_write_localization_row_overrides = array();
	/**
	 * Whether the next localization read follows a successful write.
	 *
	 * @var bool
	 */
	public $post_write_read_pending = false;
	/**
	 * Native diagnostic to expose immediately after a successful write.
	 *
	 * @var mixed
	 */
	public $post_write_error = null;
	/**
	 * Identifier reported for the next insert.
	 *
	 * @var int
	 */
	public $insert_id = 10;
	/**
	 * Every read and write in call order, for lock-order assertions.
	 *
	 * @var array<int,string>
	 */
	public $timeline = array();
	public $item_row;
	public $localization_row;
	public $localization_rows = array();
	/**
	 * Latest published review version returned to the person rule.
	 *
	 * @var array<string,mixed>|null
	 */
	public $review_version = null;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$query = (string) $query;
		$this->prepare_calls[] = array(
			'query' => $query,
			'args'  => array_values( $args ),
		);

		foreach ( $args as $argument ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $match ) use ( $argument ) {
					if ( 'i' === $match[0][1] ) {
						return (string) $argument;
					}
					return 'd' === $match[0][1]
						? (string) (int) $argument
						: "'" . addslashes( (string) $argument ) . "'";
				},
				$query,
				1
			);
		}

		return (string) $query;
	}

	public function get_var( $query ) {
		$this->last_error = '';
		$query = (string) $query;
		$this->queries[] = $query;

		$expected = "SHOW TABLES LIKE '" . addslashes( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ) . "'";
		if ( $expected !== $query ) {
			$this->unexpected_queries[] = $query;
			$this->last_error = 'unexpected localization table probe';
			return null;
		}

		if ( 'error' === $this->table_mode ) {
			$this->last_error = 'localization table probe failed';
			return null;
		}
		if ( 'strict_false' === $this->table_mode ) {
			return false;
		}
		return 'present' === $this->table_mode ? 'wp_free_library_item_localizations' : null;
	}

	public function get_row( $query, $output = null ) {
		unset( $output );
		$this->last_error = '';
		$query = (string) $query;
		$this->queries[] = $query;
		$this->timeline[] = 'read: ' . $query;

		if ( 'SELECT * FROM wp_free_library_items WHERE id = 42' === $query ) {
			return $this->read_mode( $this->item_mode, $this->item_row, 'item lookup failed' );
		}

		if ( 'SELECT * FROM wp_free_library_items WHERE id = 42 FOR UPDATE' === $query ) {
			return $this->read_mode( $this->item_mode, $this->item_row, 'item lookup failed' );
		}

		if ( "SELECT * FROM wp_free_library_item_localizations WHERE item_id = 42 AND language_code = 'pl' FOR UPDATE" === $query ) {
			return $this->read_mode( $this->localization_mode, $this->localization_row, $this->localization_error );
		}

		if ( "SELECT * FROM wp_free_library_item_localization_versions WHERE item_id = 42 AND language_code = 'pl' AND (mode = 'review' OR written_by IS NOT NULL OR accepted_by IS NOT NULL) ORDER BY id DESC LIMIT 1" === $query ) {
			return $this->review_version;
		}

		if ( "SELECT * FROM wp_free_library_item_localizations WHERE item_id = 42 AND language_code = 'pl'" === $query ) {
			$result = $this->read_mode( $this->localization_mode, $this->localization_row, $this->localization_error );
			if ( $this->post_write_read_pending ) {
				$this->post_write_read_pending = false;
				if ( is_array( $result ) && ! empty( $this->post_write_localization_row_overrides ) ) {
					return array_merge( $result, $this->post_write_localization_row_overrides );
				}
			}

			return $result;
		}

		$this->unexpected_queries[] = $query;
		$this->last_error = 'unexpected localization row query';
		return null;
	}

	public function get_results( $query, $output = null ) {
		unset( $output );
		$this->last_error = '';
		$query = (string) $query;
		$this->queries[] = $query;

		if ( 'SELECT id, language_code, title, description FROM wp_free_library_items WHERE id IN (42) ORDER BY id ASC' === $query ) {
			$row = $this->read_mode( $this->item_mode, $this->item_row, 'item lookup failed' );
			return null === $row && 'missing' === $this->item_mode ? array() : ( is_array( $row ) ? array( $row ) : $row );
		}

		$draft_query  = 'SELECT * FROM wp_free_library_item_localizations WHERE item_id IN (42) ORDER BY item_id ASC, language_code ASC';
		$public_query = 'SELECT * FROM wp_free_library_item_localizations WHERE item_id IN (42) AND published_revision > 0 ORDER BY item_id ASC, language_code ASC';
		if ( $draft_query !== $query && $public_query !== $query ) {
			$this->unexpected_queries[] = $query;
			$this->last_error = 'unexpected localization list query';
			return array();
		}

		if ( 'error' === $this->list_mode ) {
			$this->last_error = 'localization list failed';
			return array();
		}
		if ( 'strict_false' === $this->list_mode ) {
			return false;
		}
		return 'rows' === $this->list_mode ? $this->localization_rows : array();
	}

	public function insert( $table, $data ) {
		$this->timeline[] = 'write: insert ' . $table;
		$this->writes[] = array( 'insert', $table, $data );
		$this->insert_id = 10;
		$this->localization_row = array_merge( $data, array( 'id' => 10 ) );
		$this->localization_mode = 'row';
		if ( null !== $this->post_write_localization_mode ) {
			$this->localization_mode = $this->post_write_localization_mode;
		}
		$this->post_write_read_pending = true;
		if ( null !== $this->post_write_error ) {
			$this->last_error = $this->post_write_error;
		}
		return 1;
	}

	public function update( $table, $data, $where ) {
		$this->timeline[] = 'write: update ' . $table;
		$this->writes[] = array( 'update', $table, $data, $where );
		$this->localization_row = array_merge( $this->localization_row, $data );
		if ( null !== $this->post_write_localization_mode ) {
			$this->localization_mode = $this->post_write_localization_mode;
		}
		$this->post_write_read_pending = true;
		if ( null !== $this->post_write_error ) {
			$this->last_error = $this->post_write_error;
		}
		return 1;
	}

	public function query( $query ) {
		$this->timeline[] = 'write: ' . $query;
		$this->writes[] = array( 'query', $query );
		return 1;
	}

	private function read_mode( $mode, $value, $error ) {
		if ( 'error' === $mode ) {
			$this->last_error = $error;
			return null;
		}
		if ( 'error_with_stale_rows' === $mode ) {
			$this->last_error = $error;
			return $value;
		}
		if ( 'strict_false' === $mode ) {
			return false;
		}
		if ( 'scalar' === $mode ) {
			return 'malformed scalar row';
		}
		return 'row' === $mode ? $value : null;
	}
}

function localization_sql_assert( $condition, $message ) {
	if ( $condition ) {
		$GLOBALS['localization_sql_assertions']++;
		return;
	}

	fwrite( STDERR, 'Localization SQL boundary regression failed: ' . $message . "\n" );
	exit( 1 );
}

function localization_sql_reset( Localization_SQL_Boundary_WPDB $wpdb ) {
	$wpdb->last_error                               = '';
	$wpdb->prepare_calls                            = array();
	$wpdb->queries                                  = array();
	$wpdb->unexpected_queries                       = array();
	$wpdb->writes                                   = array();
	$wpdb->timeline                                 = array();
	$wpdb->table_mode                               = 'present';
	$wpdb->item_mode                                = 'row';
	$wpdb->list_mode                                = 'rows';
	$wpdb->localization_mode                        = 'row';
	$wpdb->localization_error                       = 'localization lookup failed';
	$wpdb->post_write_localization_mode             = null;
	$wpdb->post_write_localization_row_overrides    = array();
	$wpdb->post_write_read_pending                  = false;
	$wpdb->post_write_error                         = null;
	$GLOBALS['localization_sql_editor']             = true;
	$GLOBALS['localization_sql_cache_bumps']        = 0;
	Free_Library_Transaction_State::$active         = false;
	Free_Library_Transaction_State::$checks         = 0;
	Free_Library_Transaction_State::$last_database  = null;
	Free_Library_Public_Cache_Completion::$success  = true;
	Free_Library_Public_Cache_Completion::$attempts = 0;
}

function localization_sql_assert_prepare( Localization_SQL_Boundary_WPDB $wpdb, array $expected ) {
	localization_sql_assert( $expected === $wpdb->prepare_calls, 'prepared query text and scalar argument order remain exact' );
	localization_sql_assert( array() === $wpdb->unexpected_queries, 'the query-specific wpdb double rejected no expected SQL' );
}

/**
 * Assert the generic fail-closed catalogue response without SQL detail.
 *
 * @param mixed                          $result Result returned by a catalogue read.
 * @param Localization_SQL_Boundary_WPDB $wpdb   Fixture database connection.
 * @param string                         $label  Case label for the assertion output.
 * @return void
 */
function localization_sql_assert_unavailable( $result, Localization_SQL_Boundary_WPDB $wpdb, $label ) {
	localization_sql_assert(
		is_wp_error( $result )
		&& 'catalogue_unavailable' === $result->get_error_code()
		&& 'The catalogue is temporarily unavailable.' === $result->get_error_message()
		&& array( 'status' => 503 ) === $result->get_error_data(),
		$label . ' returns the generic catalogue-unavailable 503'
	);
	$contains_private_detail = is_wp_error( $result )
		&& '' !== $wpdb->last_error
		&& false !== strpos( $result->get_error_message(), $wpdb->last_error );
	localization_sql_assert( ! $contains_private_detail, $label . ' does not expose private SQL detail' );
}

/**
 * Assert the stable status shape for a localization write failure.
 *
 * @param mixed  $result Result returned by a localization command.
 * @param string $label  Case label for the assertion output.
 * @return void
 */
function localization_sql_assert_save_failed( $result, $label ) {
	localization_sql_assert(
		is_wp_error( $result )
		&& 'localization_save_failed' === $result->get_error_code()
		&& 500 === (int) ( $result->get_error_data()['status'] ?? 0 ),
		$label . ' returns the generic localization-save 500'
	);
}

/**
 * Check selected persisted-row fields without depending on output key order.
 *
 * @param mixed               $row      Result row returned by the service.
 * @param array<string,mixed> $expected Expected field values.
 * @return bool Whether every expected field matches strictly.
 */
function localization_sql_row_matches_fields( $row, array $expected ) {
	if ( ! is_array( $row ) ) {
		return false;
	}

	foreach ( $expected as $field => $value ) {
		if ( ! array_key_exists( $field, $row ) || $value !== $row[ $field ] ) {
			return false;
		}
	}

	return true;
}

$item_row = array(
	'id' => 42,
	'title' => 'Source item',
	'language_code' => 'en',
	'content_revision' => 4,
);
$localization_row = array(
	'id' => 9,
	'item_id' => 42,
	'language_code' => 'pl',
	'title' => 'Working title',
	'description' => 'Working description',
	'workflow_status' => 'draft',
	'source_hash' => 'working-hash',
	'is_stale' => 1,
	'content_revision' => 8,
	'published_title' => 'Published title',
	'published_description' => 'Published description',
	'published_source_hash' => 'published-hash',
	'published_revision' => 7,
	'translator_id' => 11,
	'reviewer_id' => 12,
);
$wpdb = new Localization_SQL_Boundary_WPDB();
$wpdb->item_row = $item_row;
$wpdb->localization_row = $localization_row;
$wpdb->localization_rows = array( $localization_row );
$wpdb->review_version = null;
$GLOBALS['wpdb'] = $wpdb;

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
$service = new Free_Library_Localization_Service();

$actual_item = $service->get_item_row( 42 );
localization_sql_assert( $item_row === $actual_item, 'item read preserves the legacy row result' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args' => array( 42 ),
		),
	)
);

localization_sql_reset( $wpdb );
$drafts = $service->list_localizations( 42, true );
localization_sql_assert( 1 === count( $drafts ) && 'Working title' === $drafts[0]['title'], 'draft localization list remains formatted as working data' );
localization_sql_assert( true === $drafts[0]['is_stale'] && 8 === $drafts[0]['content_revision'], 'draft list retains working revision fields' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE item_id IN (%d) ORDER BY item_id ASC, language_code ASC',
			'args' => array( 'wp_free_library_item_localizations', 42 ),
		),
	)
);

localization_sql_reset( $wpdb );
$public_list = $service->list_localizations( 42, false );
localization_sql_assert( 1 === count( $public_list ) && 'Published title' === $public_list[0]['title'], 'public list uses the published snapshot' );
localization_sql_assert( 'published' === $public_list[0]['workflow_status'] && 7 === $public_list[0]['content_revision'], 'public list exposes published status and revision' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE item_id IN (%d) AND published_revision > 0 ORDER BY item_id ASC, language_code ASC',
			'args' => array( 'wp_free_library_item_localizations', 42 ),
		),
	)
);

localization_sql_reset( $wpdb );
$localization = $service->get_localization( 42, 'PL' );
localization_sql_assert( 'pl' === $localization['language_code'] && 'Working title' === $localization['title'], 'localized lookup normalizes language code and formats the row' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
	)
);

localization_sql_reset( $wpdb );
$public_localization = $service->get_public_localization( 42, 'pl' );
localization_sql_assert( 'Published title' === $public_localization['title'] && 7 === $public_localization['published_revision'], 'public-localization wrapper returns the published snapshot' );
localization_sql_assert( 2 === count( $wpdb->prepare_calls ), 'public-localization wrapper performs one table probe and one prepared row lookup' );

localization_sql_reset( $wpdb );
$wpdb->localization_row = $localization_row;
$wpdb->localization_row['published_revision'] = 0;
$draft_public = $service->get_public_localization( 42, 'pl' );
localization_sql_assert( null === $draft_public, 'public-localization wrapper hides unpublished rows' );

localization_sql_reset( $wpdb );
$wpdb->localization_mode    = 'error_with_stale_rows';
$failed_public_localization = $service->get_public_localization( 42, 'pl' );
localization_sql_assert_unavailable( $failed_public_localization, $wpdb, 'public-localization wrapper database failure with stale row data' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->item_mode = 'missing';
localization_sql_assert( null === $service->get_item_row( 42 ), 'missing item retains the legacy null result' );

localization_sql_reset( $wpdb );
$wpdb->item_mode   = 'strict_false';
$strict_false_item = $service->get_item_row( 42 );
localization_sql_assert_unavailable( $strict_false_item, $wpdb, 'a strict-false item read' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args'  => array( 42 ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->item_mode  = 'error';
$failed_item_read = $service->get_item_row( 42 );
localization_sql_assert_unavailable( $failed_item_read, $wpdb, 'an item read database failure' );
localization_sql_assert( 'item lookup failed' === $wpdb->last_error, 'item read database diagnostic remains on the fixture connection' );

foreach ( array( 'error_with_stale_rows', 'scalar' ) as $item_read_mode ) {
	localization_sql_reset( $wpdb );
	$wpdb->item_mode   = $item_read_mode;
	$failed_item_shape = $service->get_item_row( 42 );
	localization_sql_assert_unavailable( $failed_item_shape, $wpdb, 'an item read with ' . $item_read_mode );
	localization_sql_assert_prepare(
		$wpdb,
		array(
			array(
				'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
				'args'  => array( 42 ),
			),
		)
	);
}

localization_sql_reset( $wpdb );
$wpdb->list_mode = 'missing';
localization_sql_assert( array() === $service->list_localizations( 42, true ), 'empty draft list retains the legacy empty array result' );

localization_sql_reset( $wpdb );
$wpdb->list_mode = 'strict_false';
$strict_false_list       = null;
$strict_false_list_threw = false;
try {
	$strict_false_list = $service->list_localizations( 42, true );
} catch ( Throwable $error ) {
	$strict_false_list_threw = true;
}
localization_sql_assert( ! $strict_false_list_threw, 'a nonarray list result is handled without a formatter exception' );
localization_sql_assert_unavailable( $strict_false_list, $wpdb, 'a nonarray list result without a database diagnostic' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE item_id IN (%d) ORDER BY item_id ASC, language_code ASC',
			'args' => array( 'wp_free_library_item_localizations', 42 ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->list_mode    = 'error';
$failed_public_list = $service->list_localizations( 42, false );
localization_sql_assert_unavailable( $failed_public_list, $wpdb, 'a list database failure' );

localization_sql_reset( $wpdb );
$wpdb->localization_mode = 'missing';
localization_sql_assert( null === $service->get_localization( 42, 'pl' ), 'missing localization retains the legacy null result' );

localization_sql_reset( $wpdb );
$wpdb->localization_mode   = 'strict_false';
$strict_false_localization = $service->get_localization( 42, 'pl' );
localization_sql_assert_unavailable( $strict_false_localization, $wpdb, 'a strict-false localization read' );

localization_sql_reset( $wpdb );
$wpdb->localization_mode = 'error';
$failed_localization_read = $service->get_localization( 42, 'pl' );
localization_sql_assert_unavailable( $failed_localization_read, $wpdb, 'a localization database failure' );
localization_sql_assert( 'localization lookup failed' === $wpdb->last_error, 'localization database diagnostic remains on the fixture connection' );

foreach ( array( 'error_with_stale_rows', 'scalar' ) as $localization_read_mode ) {
	localization_sql_reset( $wpdb );
	$wpdb->localization_mode   = $localization_read_mode;
	$failed_localization_shape = $service->get_localization( 42, 'pl' );
	localization_sql_assert_unavailable( $failed_localization_shape, $wpdb, 'a localization read with ' . $localization_read_mode );
	localization_sql_assert_prepare(
		$wpdb,
		array(
			array(
				'query' => 'SHOW TABLES LIKE %s',
				'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
			),
			array(
				'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
				'args'  => array( 42, 'pl' ),
			),
		)
	);
}

localization_sql_reset( $wpdb );
$wpdb->table_mode = 'missing';
localization_sql_assert( array() === $service->list_localizations( 42, true ), 'missing localization table retains the empty list result' );
localization_sql_assert( 1 === count( $wpdb->queries ) && 1 === count( $wpdb->prepare_calls ), 'missing table stops before the list read query' );

localization_sql_reset( $wpdb );
$wpdb->table_mode = 'strict_false';
localization_sql_assert( null === $service->get_localization( 42, 'pl' ), 'strict-false table probe retains the null localization result' );
localization_sql_assert( 1 === count( $wpdb->queries ) && 1 === count( $wpdb->prepare_calls ), 'strict-false table probe stops before the localization read query' );

localization_sql_reset( $wpdb );
$wpdb->table_mode             = 'error';
$failed_localization_metadata = $service->get_localization( 42, 'pl' );
localization_sql_assert_unavailable( $failed_localization_metadata, $wpdb, 'a localization metadata table-probe failure' );
localization_sql_assert( 1 === count( $wpdb->queries ) && 1 === count( $wpdb->prepare_calls ), 'localization metadata failure stops before the localization row read' );

localization_sql_reset( $wpdb );
$wpdb->table_mode   = 'error';
$failed_table_probe = $service->list_localizations( 42, false );
localization_sql_assert_unavailable( $failed_table_probe, $wpdb, 'a table-probe database failure' );

localization_sql_reset( $wpdb );
$wpdb->item_mode         = 'error_with_stale_rows';
$failed_source_read_save = $service->save_localization( 42, 'PL', array() );
localization_sql_assert_unavailable( $failed_source_read_save, $wpdb, 'a source item read failure before localization save' );
localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], 'source item read failure refuses localization save before writes or cache invalidation' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args'  => array( 42 ),
		),
	)
);

/* save_localization() must classify its existing-row read before any write. */
$source_hash = $service->get_source_hash( $item_row );
$save_data = array(
	'source_hash' => $source_hash,
	'expected_revision' => 4,
	'title' => 'Translated title',
	'description' => 'Translated description',
);

/* A read batch never supplies canonical state to a later write precondition. */
localization_sql_reset( $wpdb );
$wpdb->item_row                            = $item_row;
$GLOBALS['localization_sql_feature_flags'] = array(
	'localization' => true,
	'variants'     => true,
);
$localization_sql_prepared_batch           = $service->prepare_decoration_batch( array( 42 ), 'pl' );
localization_sql_assert( is_array( $localization_sql_prepared_batch ), 'a read snapshot is available before a later canonical source edit' );
localization_sql_reset( $wpdb );
$wpdb->item_row['title']       = 'Canonical source changed after preparation';
$localization_sql_changed_save = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert( is_wp_error( $localization_sql_changed_save ) && 'localization_source_changed' === $localization_sql_changed_save->get_error_code(), 'save rechecks the fresh canonical hash rather than consuming a prepared read snapshot' );
localization_sql_assert( $service->get_source_hash( $wpdb->item_row ) === $localization_sql_changed_save->get_error_data()['source_hash'], 'the source-conflict response reports the freshly read canonical hash' );
localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], 'a stale snapshot hash cannot authorize a localization write or cache change' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args'  => array( 42 ),
		),
	)
);
$wpdb->item_row = $item_row;

localization_sql_reset( $wpdb );
$wpdb->localization_mode = 'strict_false';
$failed_existing_strict_false = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert( is_wp_error( $failed_existing_strict_false ) && 'localization_existing_read_failed' === $failed_existing_strict_false->get_error_code(), 'strict-false existing localization read returns the generic save error' );
localization_sql_assert( 500 === (int) $failed_existing_strict_false->get_error_data()['status'], 'strict-false existing localization read returns status 500' );
localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], 'strict-false existing localization read has no write or cache side effect' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args' => array( 42 ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->localization_mode  = 'error';
$wpdb->localization_error = 'secret localization SQL detail';
$failed_existing_error = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert( is_wp_error( $failed_existing_error ) && 'localization_existing_read_failed' === $failed_existing_error->get_error_code(), 'existing localization read error returns the generic save error' );
localization_sql_assert( 500 === (int) $failed_existing_error->get_error_data()['status'], 'existing localization read error returns status 500' );
localization_sql_assert( false === strpos( $failed_existing_error->get_error_message(), 'secret localization SQL detail' ), 'existing localization read error does not expose database detail' );
localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], 'existing localization read error has no write or cache side effect' );

localization_sql_reset( $wpdb );
$wpdb->localization_mode = 'missing';
$created_localization = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert( is_array( $created_localization ) && 10 === (int) $created_localization['id'], 'clean localization absence preserves the insert and readback flow' );
localization_sql_assert(
	localization_sql_row_matches_fields(
		$created_localization,
		array(
			'item_id'          => 42,
			'language_code'    => 'pl',
			'content_revision' => 5,
			'title'            => 'Translated title',
			'workflow_status'  => 'draft',
		)
	),
	'clean localization absence returns the persisted target row with its exact new revision'
);
localization_sql_assert( 1 === count( $wpdb->writes ) && 'insert' === $wpdb->writes[0][0], 'clean localization absence performs one insert' );
localization_sql_assert( 1 === $GLOBALS['localization_sql_cache_bumps'], 'clean localization absence bumps cache after persistence' );
localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, 'clean localization absence checks transaction state and completes cache once for this database' );
localization_sql_assert( 'wp_free_library_item_localizations' === $wpdb->writes[0][1] && 'pl' === $wpdb->writes[0][2]['language_code'], 'localization insert uses the fixed table and normalized language' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args' => array( 42 ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->localization_mode            = 'missing';
$wpdb->post_write_localization_mode = 'error_with_stale_rows';
$post_write_read_failure            = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert_unavailable( $post_write_read_failure, $wpdb, 'a localization post-write read with stale rows and a diagnostic' );
localization_sql_assert( 1 === count( $wpdb->writes ) && 'insert' === $wpdb->writes[0][0], 'post-write diagnostic is returned after the acknowledged insert remains recorded' );
localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === $GLOBALS['localization_sql_cache_bumps'], 'post-write stale-row read failure follows one acknowledged cache completion' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args'  => array( 42 ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
	)
);

localization_sql_reset( $wpdb );
$wpdb->localization_row = $localization_row;
$wpdb->localization_mode = 'row';
$updated_localization = $service->save_localization( 42, 'PL', array_merge( $save_data, array( 'expected_revision' => 8 ) ) );
localization_sql_assert( is_array( $updated_localization ) && 9 === (int) $updated_localization['content_revision'], 'existing localization preserves the update and readback flow' );
localization_sql_assert(
	localization_sql_row_matches_fields(
		$updated_localization,
		array(
			'id'               => 9,
			'item_id'          => 42,
			'language_code'    => 'pl',
			'content_revision' => 9,
			'title'            => 'Translated title',
			'description'      => 'Translated description',
			'workflow_status'  => 'draft',
		)
	),
	'existing localization update returns its actual persisted target row with its exact new revision'
);
localization_sql_assert( 1 === count( $wpdb->writes ) && 'update' === $wpdb->writes[0][0], 'existing localization performs one update' );
localization_sql_assert( array( 'id' => 9, 'content_revision' => 8 ) === $wpdb->writes[0][3], 'existing localization update retains its revision compare-and-swap predicate' );
localization_sql_assert( 1 === $GLOBALS['localization_sql_cache_bumps'], 'existing localization bumps cache after persistence' );
localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, 'existing localization update checks transaction state and completes cache once for this database' );
localization_sql_assert_prepare(
	$wpdb,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args' => array( 42 ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localization_versions WHERE item_id = %d AND language_code = %s AND (mode = %s OR written_by IS NOT NULL OR accepted_by IS NOT NULL) ORDER BY id DESC LIMIT 1',
			'args'  => array( 42, 'pl', 'review' ),
		),
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args' => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args' => array( 42, 'pl' ),
		),
	)
);

$localization_row_read_prepares        = array(
	array(
		'query' => 'SHOW TABLES LIKE %s',
		'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
	),
	array(
		'query' => 'SHOW TABLES LIKE %s',
		'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
	),
	array(
		'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
		'args'  => array( 42, 'pl' ),
	),
);
$localization_and_source_read_prepares = array_merge(
	$localization_row_read_prepares,
	array(
		array(
			'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
			'args'  => array( 42 ),
		),
	)
);
$save_prewrite_read_prepares           = array(
	array(
		'query' => 'SHOW TABLES LIKE %s',
		'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
	),
	array(
		'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d',
		'args'  => array( 42 ),
	),
	array(
		'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
		'args'  => array( 42, 'pl' ),
	),
);
$save_response_read_prepares           = array_merge(
	$save_prewrite_read_prepares,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
	)
);
$command_response_read_prepares        = array_merge(
	$localization_and_source_read_prepares,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
	)
);
$localization_lock_prepares = array(
	array(
		'query' => 'SELECT * FROM wp_free_library_items WHERE id = %d FOR UPDATE',
		'args'  => array( 42 ),
	),
	array(
		'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s FOR UPDATE',
		'args'  => array( 42, 'pl' ),
	),
);
$unpublish_read_prepares = array_merge(
	$localization_and_source_read_prepares,
	array(
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localization_versions WHERE item_id = %d AND language_code = %s AND (mode = %s OR written_by IS NOT NULL OR accepted_by IS NOT NULL) ORDER BY id DESC LIMIT 1',
			'args'  => array( 42, 'pl', 'review' ),
		),
	)
);
$unpublish_response_read_prepares = array_merge(
	$unpublish_read_prepares,
	$localization_lock_prepares,
	array(
		array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( 'wp_free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'query' => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id = %d AND language_code = %s',
			'args'  => array( 42, 'pl' ),
		),
	)
);
foreach ( array( 'transition', 'unpublish' ) as $operation ) {
	foreach ( array( 'error', 'error_with_stale_rows', 'strict_false', 'scalar' ) as $localization_read_mode ) {
		localization_sql_reset( $wpdb );
		$wpdb->localization_mode = $localization_read_mode;
		$result                  = 'transition' === $operation
			? $service->transition( 42, 'PL', 'in_review', 8 )
			: $service->unpublish( 42, 'PL', 8 );
		localization_sql_assert_unavailable( $result, $wpdb, $operation . ' current-localization read with ' . $localization_read_mode );
		localization_sql_assert_prepare( $wpdb, $localization_row_read_prepares );
		localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], $operation . ' current-localization failure has no write or cache side effect' );
	}
	foreach ( array( 'error_with_stale_rows', 'scalar' ) as $source_read_mode ) {
		localization_sql_reset( $wpdb );
		$wpdb->item_mode = $source_read_mode;
		$result          = 'transition' === $operation
			? $service->transition( 42, 'PL', 'in_review', 8 )
			: $service->unpublish( 42, 'PL', 8 );
		localization_sql_assert_unavailable( $result, $wpdb, $operation . ' source-item read with ' . $source_read_mode );
		localization_sql_assert_prepare( $wpdb, $localization_and_source_read_prepares );
		localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], $operation . ' source-item failure has no write or cache side effect' );
	}
}

foreach ( array(
	'active'  => true,
	'unknown' => null,
) as $state_name => $active_state ) {
	foreach ( array( 'save', 'transition', 'unpublish' ) as $operation ) {
		localization_sql_reset( $wpdb );
		$wpdb->item_row                         = $item_row;
		$wpdb->localization_row                 = $localization_row;
		Free_Library_Transaction_State::$active = $active_state;

		if ( 'save' === $operation ) {
			$wpdb->localization_mode = 'missing';
			$result                  = $service->save_localization( 42, 'PL', $save_data );
			$expected_prepares       = $save_prewrite_read_prepares;
		} else {
			if ( 'unpublish' === $operation ) {
				$wpdb->localization_row['workflow_status'] = 'published';
			}
			$result            = 'transition' === $operation
				? $service->transition( 42, 'PL', 'in_review', 8 )
				: $service->unpublish( 42, 'PL', 8 );
			$expected_prepares = 'transition' === $operation ? $localization_and_source_read_prepares : $unpublish_read_prepares;
		}

		localization_sql_assert_save_failed( $result, $operation . ' with ' . $state_name . ' transaction state' );
		localization_sql_assert( array() === $wpdb->writes, $operation . ' with ' . $state_name . ' transaction state performs no writes' );
		localization_sql_assert( 0 === Free_Library_Public_Cache_Completion::$attempts && 0 === $GLOBALS['localization_sql_cache_bumps'], $operation . ' with ' . $state_name . ' transaction state skips cache completion' );
		localization_sql_assert( 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, $operation . ' with ' . $state_name . ' transaction state checks this database once immediately before writing' );
		localization_sql_assert_prepare( $wpdb, $expected_prepares );
	}
}

$write_diagnostic_cases = array(
	'save'       => 'post-write diagnostic',
	'transition' => false,
	'unpublish'  => array( 'malformed' => 'post-write diagnostic' ),
);
foreach ( $write_diagnostic_cases as $operation => $diagnostic ) {
	localization_sql_reset( $wpdb );
	$wpdb->item_row         = $item_row;
	$wpdb->localization_row = $localization_row;
	$wpdb->post_write_error = $diagnostic;

	if ( 'save' === $operation ) {
		$wpdb->localization_mode = 'missing';
		$result                  = $service->save_localization( 42, 'PL', $save_data );
		$expected_prepares       = $save_prewrite_read_prepares;
		$expected_write          = 'insert';
		$expected_revision       = 5;
	} else {
		if ( 'unpublish' === $operation ) {
			$wpdb->localization_row['workflow_status'] = 'published';
		}
		$result            = 'transition' === $operation
			? $service->transition( 42, 'PL', 'in_review', 8 )
			: $service->unpublish( 42, 'PL', 8 );
		$expected_prepares = 'transition' === $operation ? $localization_and_source_read_prepares : array_merge( $unpublish_read_prepares, $localization_lock_prepares );
		$expected_write    = 'update';
		$expected_revision = 9;
	}

	localization_sql_assert_save_failed( $result, $operation . ' with a post-write database diagnostic' );
	if ( 'unpublish' === $operation ) {
		localization_sql_assert(
			array( 'query', 'update', 'query' ) === array_column( $wpdb->writes, 0 )
			&& 'START TRANSACTION' === $wpdb->writes[0][1]
			&& 'ROLLBACK AND NO CHAIN NO RELEASE' === $wpdb->writes[2][1],
			'unpublish rolls back its version change after a post-write diagnostic'
		);
	} else {
		localization_sql_assert( 1 === count( $wpdb->writes ) && $expected_write === $wpdb->writes[0][0], $operation . ' keeps its acknowledged write after a post-write diagnostic' );
	}
	localization_sql_assert( $diagnostic === $wpdb->last_error && $expected_revision === (int) $wpdb->localization_row['content_revision'], $operation . ' retains the diagnostic and modeled persisted revision' );
	localization_sql_assert( 0 === Free_Library_Public_Cache_Completion::$attempts && 0 === $GLOBALS['localization_sql_cache_bumps'], $operation . ' with a post-write diagnostic skips cache completion' );
	localization_sql_assert( 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, $operation . ' with a post-write diagnostic checked transaction state before writing' );
	localization_sql_assert_prepare( $wpdb, $expected_prepares );
}

localization_sql_reset( $wpdb );
$wpdb->item_row                                = $item_row;
$wpdb->localization_mode                       = 'missing';
Free_Library_Public_Cache_Completion::$success = false;
$cache_completion_failure                      = $service->save_localization( 42, 'PL', $save_data );
localization_sql_assert(
	is_array( $cache_completion_failure )
	&& localization_sql_row_matches_fields(
		$cache_completion_failure,
		array(
			'item_id'          => 42,
			'language_code'    => 'pl',
			'content_revision' => 5,
			'title'            => 'Translated title',
		)
	),
	'a failed public-cache completion answers with the acknowledged localization after its insert'
);
localization_sql_assert( 1 === count( $wpdb->writes ) && 'insert' === $wpdb->writes[0][0] && 5 === (int) $wpdb->localization_row['content_revision'], 'failed cache completion retains the acknowledged localization insert' );
localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === $GLOBALS['localization_sql_cache_bumps'], 'failed cache completion is attempted once and retries the invalidation directly' );
localization_sql_assert( ! $wpdb->post_write_read_pending && 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, 'failed cache completion still proves the saved row by response readback after checking this database' );
localization_sql_assert_prepare( $wpdb, $save_response_read_prepares );

$healthy_command_cases = array( 'transition', 'unpublish' );
foreach ( $healthy_command_cases as $operation ) {
	localization_sql_reset( $wpdb );
	$wpdb->item_row         = $item_row;
	$wpdb->localization_row = $localization_row;
	if ( 'unpublish' === $operation ) {
		$wpdb->localization_row['workflow_status'] = 'published';
	}
	$result = 'transition' === $operation
		? $service->transition( 42, 'PL', 'in_review', 8 )
		: $service->unpublish( 42, 'PL', 8 );

	$expected_response = array(
		'item_id'          => 42,
		'language_code'    => 'pl',
		'content_revision' => 9,
		'workflow_status'  => 'transition' === $operation ? 'in_review' : 'draft',
	);
	if ( 'unpublish' === $operation ) {
		$expected_response['published_revision'] = 0;
	}
	localization_sql_assert( localization_sql_row_matches_fields( $result, $expected_response ), $operation . ' returns the requested row with its exact new revision' );
	if ( 'unpublish' === $operation ) {
		localization_sql_assert(
			array( 'query', 'update', 'query' ) === array_column( $wpdb->writes, 0 )
			&& 'START TRANSACTION' === $wpdb->writes[0][1]
			&& 'COMMIT AND NO CHAIN NO RELEASE' === $wpdb->writes[2][1],
			'unpublish writes its close and row update in one transaction'
		);
		$item_lock_at = array_search( 'SELECT * FROM wp_free_library_items WHERE id = 42 FOR UPDATE', $wpdb->queries, true );
		$row_lock_at  = array_search( "SELECT * FROM wp_free_library_item_localizations WHERE item_id = 42 AND language_code = 'pl' FOR UPDATE", $wpdb->queries, true );
		localization_sql_assert(
			false !== $item_lock_at && false !== $row_lock_at && $item_lock_at < $row_lock_at,
			'unpublish locks the item before the localization row'
		);
	} else {
		localization_sql_assert( 1 === count( $wpdb->writes ) && 'update' === $wpdb->writes[0][0], $operation . ' preserves its single update' );
	}
	localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === $GLOBALS['localization_sql_cache_bumps'], $operation . ' completes and bumps public cache once' );
	localization_sql_assert( 1 === Free_Library_Transaction_State::$checks && Free_Library_Transaction_State::$last_database === $wpdb, $operation . ' checks transaction state against this database before writing' );
	localization_sql_assert( ! $wpdb->post_write_read_pending, $operation . ' consumes the post-write result read' );
	localization_sql_assert_prepare( $wpdb, 'transition' === $operation ? $command_response_read_prepares : $unpublish_response_read_prepares );
}

localization_sql_reset( $wpdb );
$wpdb->item_row                            = $item_row;
$wpdb->localization_row                    = $localization_row;
$wpdb->localization_row['workflow_status'] = 'approved';
$wpdb->localization_row['is_stale']        = 0;
$wpdb->localization_row['source_hash']     = hash(
	'sha256',
	json_encode(
		array(
			'id'            => 42,
			'language_code' => 'en',
			'title'         => 'Source item',
			'description'   => '',
		),
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	)
);
$published_transition = $service->transition( 42, 'PL', 'published', 8, true );
localization_sql_assert(
	is_array( $published_transition )
	&& 'published' === ( $published_transition['workflow_status'] ?? null )
	&& 9 === (int) ( $published_transition['content_revision'] ?? 0 ),
	'transition to published returns the published row at its next revision'
);
$published_timeline = implode( "\n", $wpdb->timeline );
$item_lock_at       = strpos( $published_timeline, 'read: SELECT * FROM wp_free_library_items WHERE id = 42 FOR UPDATE' );
$row_lock_at        = strpos( $published_timeline, "read: SELECT * FROM wp_free_library_item_localizations WHERE item_id = 42 AND language_code = 'pl' FOR UPDATE" );
$version_write_at   = strpos( $published_timeline, 'write: insert wp_free_library_item_localization_versions' );
localization_sql_assert(
	false !== $item_lock_at && false !== $row_lock_at && false !== $version_write_at && $item_lock_at < $row_lock_at && $row_lock_at < $version_write_at,
	'transition to published locks the item, then the localization row, then writes the version'
);

$post_write_response_failures = array(
	'missing row'    => array(
		'mode'      => 'missing',
		'overrides' => array(),
	),
	'wrong item'     => array(
		'mode'      => 'row',
		'overrides' => array( 'item_id' => 99 ),
	),
	'wrong language' => array(
		'mode'      => 'row',
		'overrides' => array( 'language_code' => 'en' ),
	),
	'zero row ID'    => array(
		'mode'      => 'row',
		'overrides' => array( 'id' => 0 ),
	),
	'stale revision' => array(
		'mode'      => 'row',
		'overrides' => array( 'content_revision' => 4 ),
	),
);
foreach ( $post_write_response_failures as $failure_name => $failure ) {
	localization_sql_reset( $wpdb );
	$wpdb->item_row                              = $item_row;
	$wpdb->localization_mode                     = 'missing';
	$wpdb->post_write_localization_mode          = $failure['mode'];
	$wpdb->post_write_localization_row_overrides = $failure['overrides'];
	$result                                      = $service->save_localization( 42, 'PL', $save_data );

	localization_sql_assert_save_failed( $result, 'post-write response with ' . $failure_name );
	localization_sql_assert( 1 === count( $wpdb->writes ) && 'insert' === $wpdb->writes[0][0], 'post-write response with ' . $failure_name . ' retains the insert without rollback' );
	localization_sql_assert( 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === $GLOBALS['localization_sql_cache_bumps'], 'post-write response with ' . $failure_name . ' follows successful cache completion' );
	localization_sql_assert( 10 === (int) $wpdb->localization_row['id'] && 42 === (int) $wpdb->localization_row['item_id'] && 'pl' === $wpdb->localization_row['language_code'] && 5 === (int) $wpdb->localization_row['content_revision'], 'post-write response injection with ' . $failure_name . ' leaves the persisted model row intact' );
	localization_sql_assert( ! $wpdb->post_write_read_pending && 1 === Free_Library_Transaction_State::$checks, 'post-write response with ' . $failure_name . ' is checked only after one result read' );
	localization_sql_assert_prepare( $wpdb, $save_response_read_prepares );
}

$lms_guard_cases = array(
	'owned' => array( 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 71, 'lms_sync_mode' => 'owned' ) ),
	'missing_mode' => array( 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 72 ) ),
	'ambiguous' => array( 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 0, 'lms_sync_mode' => 'owned' ) ),
);
foreach ( $lms_guard_cases as $expected_kind => $markers ) {
	localization_sql_reset( $wpdb );
	$wpdb->item_row = array_merge( $item_row, $markers );
	$class_kind     = 'missing_mode' === $expected_kind ? 'ambiguous' : $expected_kind;
	localization_sql_assert( $class_kind === Free_Library_LMS_Projection_Classifier::classify( $wpdb->item_row )['kind'], 'real LMS classifier produces the expected guarded projection kind: ' . $expected_kind );
	$lms_guarded_save = $service->save_localization( 42, 'PL', $save_data );
	localization_sql_assert( is_wp_error( $lms_guarded_save ) && 'localization_managed_by_lms' === $lms_guarded_save->get_error_code(), 'LMS projection guard rejects localization save before the existing-row query: ' . $expected_kind );
	localization_sql_assert( 2 === count( $wpdb->queries ) && array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], 'guarded LMS localization save has no lookup-after-guard, write, or cache side effect: ' . $expected_kind );
}
$wpdb->item_row = $item_row;

$decoration_table      = 'wp_free_library_item_localizations';
$decoration_queries    = array(
	'probe' => array(
		'sql'      => "SHOW TABLES LIKE '" . addslashes( addcslashes( $decoration_table, '_%\\' ) ) . "'",
		'prepared' => array(
			'query' => 'SHOW TABLES LIKE %s',
			'args'  => array( addcslashes( $decoration_table, '_%\\' ) ),
		),
	),
	'list'  => array(
		'sql'      => 'SELECT * FROM wp_free_library_item_localizations WHERE item_id IN (42) AND published_revision > 0 ORDER BY item_id ASC, language_code ASC',
		'prepared' => array(
			'query' => 'SELECT * FROM %i WHERE item_id IN (%d) AND published_revision > 0 ORDER BY item_id ASC, language_code ASC',
			'args'  => array( 'wp_free_library_item_localizations', 42 ),
		),
	),
	'item'  => array(
		'sql'      => 'SELECT id, language_code, title, description FROM wp_free_library_items WHERE id IN (42) ORDER BY id ASC',
		'prepared' => array(
			'query' => 'SELECT id, language_code, title, description FROM %i WHERE id IN (%d) ORDER BY id ASC',
			'args'  => array( 'wp_free_library_items', 42 ),
		),
	),
);
$decoration_cases      = array(
	'both_features_disabled'             => array(
		'localization' => false,
		'variants'     => false,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array(),
		'outcome'      => 'unchanged',
	),
	'healthy_source_fallback'            => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'list', 'item' ),
		'outcome'      => 'source_fallback',
	),
	'localized_overlay_with_media_track' => array(
		'localization' => true,
		'variants'     => true,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'row',
		'row_set'      => 'published',
		'requested'    => 'pl-PL',
		'steps'        => array( 'probe', 'list', 'item' ),
		'outcome'      => 'localized_overlay',
	),
	'missing_optional_table'             => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'missing',
		'list'         => 'rows',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'item' ),
		'outcome'      => 'source_fallback',
	),
	'failed_table_probe'                 => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'error',
		'list'         => 'rows',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe' ),
		'outcome'      => 'unavailable',
	),
	'failed_list_read'                   => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'present',
		'list'         => 'error',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'list' ),
		'outcome'      => 'unavailable',
	),
	'failed_item_read_localization_only' => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'error',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'list', 'item' ),
		'outcome'      => 'unavailable',
	),
	'failed_item_read_variant_only'      => array(
		'localization' => false,
		'variants'     => true,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'error',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'item' ),
		'outcome'      => 'unavailable',
	),
	'nonarray_list_without_error'        => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'present',
		'list'         => 'strict_false',
		'item'         => 'row',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'list' ),
		'outcome'      => 'unavailable',
	),
	'nonarray_item_without_error'        => array(
		'localization' => false,
		'variants'     => true,
		'table'        => 'present',
		'list'         => 'rows',
		'item'         => 'strict_false',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'item' ),
		'outcome'      => 'unavailable',
	),
	'healthy_null_item_fallback'         => array(
		'localization' => true,
		'variants'     => false,
		'table'        => 'missing',
		'list'         => 'rows',
		'item'         => 'missing',
		'row_set'      => 'empty',
		'requested'    => 'pl',
		'steps'        => array( 'probe', 'item' ),
		'outcome'      => 'dto_fallback',
	),
);
$decoration_input      = array(
	'id'               => 42,
	'title'            => 'Supplied source title',
	'description'      => 'Supplied source description',
	'language_code'    => 'en',
	'content_revision' => 4,
	'versions'         => array(
		array(
			'id'                  => 55,
			'version_role'        => 'main',
			'language_code'       => 'en',
			'timeline_group'      => 'original',
			'readiness_status'    => 'ready',
			'is_primary'          => true,
			'source_type'         => 'local_file',
			'source_value'        => 'https://example.test/source.mp4',
			'url'                 => null,
			'provider_managed'    => false,
			'playback_compatible' => true,
			'original_filename'   => 'source.mp4',
			'file_type'           => 'mp4',
		),
	),
);
$decoration_source_row = array_merge( $item_row, array( 'description' => 'Stored source description' ) );
$expected_media_tracks = array(
	array(
		'role'           => 'main',
		'language'       => 'en',
		'timeline_group' => 'original',
		'status'         => 'ready',
		'is_primary'     => true,
		'sources'        => array(
			array(
				'version_id'          => 55,
				'source_type'         => 'local_file',
				'source_value'        => 'https://example.test/source.mp4',
				'url'                 => null,
				'provider_managed'    => false,
				'playback_compatible' => true,
			),
		),
	),
);

foreach ( $decoration_cases as $case_name => $case ) {
	localization_sql_reset( $wpdb );
	$GLOBALS['localization_sql_feature_flags'] = array(
		'localization' => $case['localization'],
		'variants'     => $case['variants'],
	);
	$wpdb->table_mode                          = $case['table'];
	$wpdb->list_mode                           = $case['list'];
	$wpdb->item_mode                           = $case['item'];
	$wpdb->item_row                            = $decoration_source_row;
	$wpdb->localization_rows                   = 'published' === $case['row_set'] ? array( $localization_row ) : array();
	$decorated                                 = $service->decorate_item( $decoration_input, $case['requested'] );

	$expected_queries  = array();
	$expected_prepares = array();
	foreach ( $case['steps'] as $step ) {
		$expected_queries[]  = $decoration_queries[ $step ]['sql'];
		$expected_prepares[] = $decoration_queries[ $step ]['prepared'];
	}
	localization_sql_assert( $expected_queries === $wpdb->queries, $case_name . ' stops at the exact expected SQL read boundary' );
	localization_sql_assert_prepare( $wpdb, $expected_prepares );
	localization_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['localization_sql_cache_bumps'], $case_name . ' performs no writes or cache changes' );

	if ( 'unavailable' === $case['outcome'] ) {
		localization_sql_assert_unavailable( $decorated, $wpdb, $case_name );
		continue;
	}
	if ( 'unchanged' === $case['outcome'] ) {
		localization_sql_assert( $decoration_input === $decorated, $case_name . ' preserves the exact query-free fast path result' );
		continue;
	}

	localization_sql_assert( is_array( $decorated ), $case_name . ' returns a complete decorated item' );
	if ( 'localized_overlay' === $case['outcome'] ) {
		localization_sql_assert(
			'Published title' === $decorated['title']
			&& 'Published description' === $decorated['description']
			&& 'pl-pl' === $decorated['requested_language']
			&& 'pl' === $decorated['resolved_language']
			&& true === $decorated['fallback_used'],
			$case_name . ' preserves regional-locale fallback and published text overlay'
		);
		localization_sql_assert( $expected_media_tracks === $decorated['media_tracks'], $case_name . ' preserves playable media-track formatting' );
		localization_sql_assert( array() === $decorated['localizations'], $case_name . ' does not expose draft localization rows' );
		localization_sql_assert( $service->get_source_hash( $decoration_source_row ) === $decorated['source_hash'], $case_name . ' hashes the source row rather than translated text' );
		continue;
	}

	$expected_source_hash = 'dto_fallback' === $case['outcome']
		? $service->get_source_hash( $decoration_input )
		: $service->get_source_hash( $decoration_source_row );
	localization_sql_assert(
		'Supplied source title' === $decorated['title']
		&& 'Supplied source description' === $decorated['description']
		&& 'en' === $decorated['resolved_language']
		&& true === $decorated['fallback_used']
		&& array() === $decorated['localizations']
		&& $expected_source_hash === $decorated['source_hash'],
		$case_name . ' preserves source fallback and the expected source-hash input'
	);
}

localization_sql_assert( array() === $wpdb->writes, 'read calls perform no database writes' );
localization_sql_assert( 0 === $GLOBALS['localization_sql_cache_bumps'], 'read calls do not bump the public cache' );

fwrite( STDOUT, 'Localization SQL boundary regression passed: ' . $GLOBALS['localization_sql_assertions'] . " assertions\n" );
