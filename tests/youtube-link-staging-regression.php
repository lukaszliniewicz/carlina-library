<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This fixture must define the WordPress WP_Error symbol beside its focused regression.
/**
 * Regression coverage for canonical YouTube link staging.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );

/**
 * Fail the focused regression with a concise assertion message.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Failure detail.
 */
function youtube_link_staging_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- This CLI regression reports failures directly to STDERR.
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

/** Minimal WP_Error stand-in for loading the real production controller. */
final class WP_Error {
	/**
	 * WordPress-style error identifier.
	 *
	 * @var string
	 */
	private string $code;
	/**
	 * WordPress-style error message.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Error data returned to assertions.
	 *
	 * @var array<string, mixed>
	 */
	private array $data;

	/**
	 * Build a finite test error.
	 *
	 * @param string               $code    Error identifier.
	 * @param string               $message Error message.
	 * @param array<string, mixed> $data    Error data.
	 */
	public function __construct( string $code, string $message, array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** Return the error identifier. */
	public function get_error_code(): string {
		return $this->code;
	}

	/** Return the error message. */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return error data.
	 *
	 * @return array<string, mixed>
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Match WordPress error detection for the isolated controller fixture.
 *
 * @param mixed $value Candidate result.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Match WordPress key sanitization for the isolated controller fixture.
 *
 * @param string $value Candidate key.
 */
function sanitize_key( $value ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) );
}

/**
 * Match WordPress tag stripping for the isolated controller fixture.
 *
 * @param string $value Candidate text.
 */
function sanitize_text_field( $value ): string {
	return trim( wp_strip_all_tags( (string) $value ) );
}

/**
 * Strip markup in the same way as the WordPress sanitization helper.
 *
 * @param string $value Candidate text.
 */
function wp_strip_all_tags( string $value ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This fixture-only shim supplies WordPress behavior without loading core.
	return strip_tags( $value );
}

/**
 * Match WordPress filename sanitization for the isolated controller fixture.
 *
 * @param string $value Candidate filename.
 */
function sanitize_file_name( $value ): string {
	return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $value );
}

/** Return the fixture's current WordPress principal. */
function get_current_user_id(): int {
	if ( ! empty( $GLOBALS['youtube_link_actor_sequence'] ) ) {
		return (int) array_shift( $GLOBALS['youtube_link_actor_sequence'] );
	}
	return $GLOBALS['youtube_link_actor_id'];
}

/**
 * Match the controller's deterministic WordPress clock dependency.
 *
 * @param string $type Requested value type.
 * @param bool   $gmt  Whether the caller requests GMT.
 * @return int|string Deterministic timestamp or date string.
 */
function current_time( string $type, bool $gmt = false ) {
	if ( 'timestamp' === $type ) {
		return 1791320000;
	}
	return $gmt ? '2026-10-07 01:02:03' : '2026-10-07 03:02:03';
}

/**
 * Match the controller's deterministic date formatter.
 *
 * @param string $format Requested date format.
 * @param int    $timestamp Requested timestamp.
 */
function wp_date( string $format, int $timestamp ): string {
	if ( '' === $format || 0 === $timestamp ) {
		return '';
	}
	return '2026-10-06 03:02:03';
}

/**
 * Match WordPress JSON encoding for the isolated fixture.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags JSON encoding flags.
 */
function wp_json_encode( $value, int $flags = 0 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The fixture implements WordPress JSON encoding without bootstrapping core.
	return json_encode( $value, $flags );
}

/** Report the fixture's schema preflight state. */
function free_library_localization_migration_ready(): bool {
	return $GLOBALS['youtube_link_schema_ready'];
}

/** Report the fixture's upload-capability state. */
function free_library_is_editor_or_admin(): bool {
	return $GLOBALS['youtube_link_is_editor'];
}

/**
 * Match the single filter used by the upload controller.
 *
 * @param string $name Filter name.
 * @param mixed  $value Default filter value.
 * @param mixed  ...$args Additional filter arguments.
 */
function apply_filters( string $name, $value, ...$args ) {
	unset( $args );
	return 'free_library_staged_upload_limit' === $name ? $GLOBALS['youtube_link_staging_limit'] : $value;
}

/**
 * Match WordPress translation without loading translation files.
 *
 * @param string $text   Source text.
 * @param string $domain Translation domain.
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return $text;
}

/** Minimal REST response stand-in for the production endpoint. */
final class WP_REST_Response {
	/**
	 * Response payload.
	 *
	 * @var mixed
	 */
	private $data;
	/**
	 * HTTP status code.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Build the isolated REST response.
	 *
	 * @param mixed $data Response payload.
	 * @param int   $status HTTP status.
	 */
	public function __construct( $data, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/** Return the response payload. */
	public function get_data() {
		return $this->data;
	}

	/** Return the HTTP status code. */
	public function get_status(): int {
		return $this->status;
	}
}

/** Minimal stand-in for the production file service dependency. */
final class Free_Library_Item_File_Service {}

/** Minimal REST API namespace provider. */
final class Free_Library_REST_API {
	/** Construct the fixture REST API object. */
	public static function instance(): self {
		return new self();
	}

	/** Return the controller's registered namespace. */
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}

/** REST request stub backed by a fixed parameter map. */
final class YouTube_Link_Staging_Request {
	/**
	 * Request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params;

	/**
	 * Build the test request.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 */
	public function __construct( array $params ) {
		$this->params = $params;
	}

	/**
	 * Return ordinary request parameters.
	 *
	 * @return array<string,mixed> Request parameters.
	 */
	public function get_params(): array {
		return $this->params;
	}

	/**
	 * Return one request parameter.
	 *
	 * @param string $key Parameter name.
	 * @return mixed Parameter value.
	 */
	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null;
	}
}

/** This stub supplies an already-admitted contract-v1 decision; native adapter behavior is out of scope here. */
final class Free_Library_LMS_Authoring_Adapter {
	/**
	 * Configured preflight decision.
	 *
	 * @var array<string, mixed>|null
	 */
	public static ?array $result = null;
	/**
	 * Captured preflight arguments.
	 *
	 * @var list<array<int, mixed>>
	 */
	public static array $calls = array();

	/**
	 * Return the fixture's configured preflight decision.
	 *
	 * @param mixed $course_id LMS course identifier.
	 * @param mixed $entity_type LMS entity type.
	 * @param mixed $entity_id LMS entity identifier.
	 * @param mixed $role Requested version role.
	 * @param mixed $language_code Requested language.
	 * @param mixed $timeline_group Requested timeline group.
	 * @param mixed $expected_revision Expected LMS revision.
	 * @param mixed $user_id Explicit WordPress principal.
	 * @return array<string, mixed>|null Configured adapter result.
	 */
	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ): ?array {
		self::$calls[] = array( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id );
		return self::$result;
	}
}

/** Resolve the canonical versions table for the isolated fixture. */
final class Free_Library_Database {
	/** Create the fixture database resolver. */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Return the fixture's fixed canonical table name.
	 *
	 * @param string $name Logical table name.
	 */
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . ( 'item_versions' === $name ? 'item_versions' : $name );
	}
}

/** WordPress supplies the production base class; this stand-in enables its real transaction probe in isolation. */
class wpdb {} // phpcs:ignore PEAR.NamingConventions.ValidClassName.StartWithCapital -- This fixture declares WordPress's native lowercase database symbol.

/** Stateful wpdb fake with the production transaction probe's SAVEPOINT semantics. */
final class YouTube_Link_Staging_DB extends wpdb {
	/**
	 * Current WordPress database diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';
	/**
	 * Most recent generated canonical ID.
	 *
	 * @var int|string
	 */
	public int|string $insert_id = 901;
	/**
	 * Current fake suppression state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Whether restoring suppression should throw.
	 *
	 * @var bool
	 */
	public bool $restore_throws = false;
	/**
	 * Recorded suppression changes.
	 *
	 * @var list<bool>
	 */
	public array $suppression_changes = array();
	/**
	 * SQL statements observed by the fake connection.
	 *
	 * @var list<string>
	 */
	public array $queries = array();
	/**
	 * INSERT calls observed by the fake connection.
	 *
	 * @var list<array{table: string, fields: array<string, mixed>}>
	 */
	public array $insert_calls = array();
	/**
	 * DELETE calls observed by the fake connection.
	 *
	 * @var list<string>
	 */
	public array $delete_calls = array();
	/**
	 * Rows inserted by the fake connection.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $rows = array();
	/**
	 * Values returned by autocommit probes.
	 *
	 * @var list<mixed>
	 */
	public array $autocommit_values = array( 1, 1 );
	/**
	 * Number of autocommit probes performed.
	 *
	 * @var int
	 */
	public int $autocommit_reads = 0;
	/**
	 * Transaction states returned by savepoint probes.
	 *
	 * @var list<string>
	 */
	public array $transaction_modes = array( 'idle', 'idle' );
	/**
	 * Current fake transaction state.
	 *
	 * @var string
	 */
	public string $current_transaction_mode = 'idle';
	/**
	 * Error code returned by SHOW ERRORS.
	 *
	 * @var int
	 */
	public int $show_error_code = 1305;
	/**
	 * Raw existing upload count returned by the fake.
	 *
	 * @var mixed
	 */
	public mixed $capacity_count = 0;
	/**
	 * Whether the capacity read should throw.
	 *
	 * @var bool
	 */
	public bool $capacity_throw = false;
	/**
	 * Diagnostic set by the capacity read.
	 *
	 * @var string
	 */
	public string $capacity_diagnostic = '';
	/**
	 * Number of capacity reads performed.
	 *
	 * @var int
	 */
	public int $capacity_calls = 0;
	/**
	 * Configured INSERT fault.
	 *
	 * @var string
	 */
	public string $insert_fault = '';
	/**
	 * Configured readback fault.
	 *
	 * @var string
	 */
	public string $readback_fault = '';
	/**
	 * Fields to mutate in the selected fake row.
	 *
	 * @var array<string, mixed>
	 */
	public array $readback_mutations = array();
	/**
	 * Optional row returned by the legacy canonical payload reader.
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $canonical_row = null;
	/**
	 * Insert identifier observed at INSERT call time.
	 *
	 * @var int|string|null
	 */
	public int|string|null $insert_id_seen_before_insert = null;
	/**
	 * Next identifier assigned to an inserted fake row.
	 *
	 * @var int
	 */
	private int $next_id = 71;

	/**
	 * Set or restore WordPress error suppression.
	 *
	 * @param bool $suppress Whether errors should be suppressed.
	 * @return bool Prior suppression state.
	 * @throws RuntimeException If the configured restoration fault is selected.
	 */
	public function suppress_errors( bool $suppress = true ): bool {
		if ( ! $suppress && $this->restore_throws ) {
			throw new RuntimeException( 'Synthetic suppression restoration failure.' );
		}
		$previous                    = $this->suppressed;
		$this->suppressed            = $suppress;
		$this->suppression_changes[] = $suppress;
		return $previous;
	}

	/**
	 * Prepare the limited placeholders used by the staging service.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$arguments Placeholder values.
	 */
	public function prepare( string $query, ...$arguments ): string {
		$args = $arguments;
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return (string) preg_replace_callback(
			'/%([ids])/',
			static function ( array $placeholder ) use ( &$args ): string {
				$value = array_shift( $args );
				if ( 'i' === $placeholder[1] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				if ( 'd' === $placeholder[1] ) {
					return (string) (int) $value;
				}
				return "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	/**
	 * Return configured autocommit or capacity values.
	 *
	 * @param string $query SQL query.
	 * @return mixed Configured fake value.
	 * @throws RuntimeException If the configured capacity read throws.
	 */
	public function get_var( string $query ) {
		$this->queries[] = $query;
		if ( str_contains( $query, '@@SESSION.autocommit' ) ) {
			$value = $this->autocommit_values[ $this->autocommit_reads ] ?? null;
			++$this->autocommit_reads;
			return $value;
		}
		if ( str_contains( $query, 'SELECT COUNT(*)' ) ) {
			++$this->capacity_calls;
			if ( $this->capacity_throw ) {
				throw new RuntimeException( 'Synthetic capacity read failure.' );
			}
			if ( '' !== $this->capacity_diagnostic ) {
				$this->last_error = $this->capacity_diagnostic;
			}
			return $this->capacity_count;
		}
		return null;
	}

	/**
	 * Emulate the transaction-state helper's native savepoint probe.
	 *
	 * @param string $query SQL query.
	 * @return int|false Successful query result or failure.
	 */
	public function query( string $query ) {
		$this->queries[] = $query;
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			$this->current_transaction_mode = (string) ( array_shift( $this->transaction_modes ) ?? 'idle' );
			$this->last_error               = '';
			return 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			if ( 'active' === $this->current_transaction_mode ) {
				$this->last_error = '';
				return 0;
			}
			$this->last_error      = 'savepoint not present';
			$this->show_error_code = 'unknown' === $this->current_transaction_mode ? 2006 : 1305;
			return false;
		}
		return false;
	}

	/**
	 * Return configured error diagnostics or the legacy canonical test row.
	 *
	 * @param string      $query SQL query.
	 * @param string|null $output Requested output format.
	 * @return array<string, mixed>|null Fake database row.
	 */
	public function get_row( string $query, $output = null ) {
		$this->queries[] = $query;
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => $this->show_error_code );
		}
		if ( null !== $this->canonical_row ) {
			return $this->canonical_row;
		}
		return null;
	}

	/**
	 * Record one insert and apply the configured fake result.
	 *
	 * @param string               $table  Target table.
	 * @param array<string, mixed> $fields Insert fields.
	 * @return bool|int Insert result.
	 * @throws RuntimeException If the configured post-persist fault is selected.
	 */
	public function insert( string $table, array $fields ) {
		$this->insert_id_seen_before_insert = $this->insert_id;
		$this->insert_calls[]               = array(
			'table'  => $table,
			'fields' => $fields,
		);

		if ( 'false' === $this->insert_fault ) {
			return false;
		}
		if ( 'zero' === $this->insert_fault ) {
			return 0;
		}
		if ( 'bad_count_without_row' === $this->insert_fault ) {
			return 2;
		}

		$row = array( 'id' => (string) $this->next_id );
		foreach ( $fields as $name => $value ) {
			$row[ $name ] = is_int( $value ) ? (string) $value : $value;
		}
		$this->rows[ $this->next_id ] = $row;
		$this->insert_id              = $this->next_id;

		if ( 'bad_count' === $this->insert_fault ) {
			return 2;
		}
		if ( 'diagnostic' === $this->insert_fault ) {
			$this->last_error = 'injected diagnostic';
			return 1;
		}
		if ( 'throw_after_persist' === $this->insert_fault ) {
			throw new RuntimeException( 'private fake database failure' );
		}
		if ( 'missing_id' === $this->insert_fault ) {
			$this->insert_id = 0;
		}
		if ( 'bool_one' === $this->insert_fault ) {
			return true;
		}
		return 1;
	}

	/**
	 * Return the bounded selected row, applying configured readback faults.
	 *
	 * @param string      $query SQL query.
	 * @param string|null $output Requested output format.
	 * @return array<int, array<string, mixed>>|false Selected rows or query failure.
	 * @throws RuntimeException If the configured readback fault is selected.
	 */
	public function get_results( string $query, $output = null ) {
		$this->queries[] = $query;
		if ( 'throw' === $this->readback_fault ) {
			throw new RuntimeException( 'private fake read failure' );
		}
		if ( 'diagnostic' === $this->readback_fault ) {
			$this->last_error = 'injected read diagnostic';
		}
		if ( ! preg_match( '/WHERE id = ([0-9]+) LIMIT 2$/', $query, $match ) ) {
			return false;
		}
		$id = (int) $match[1];
		if ( 'missing' === $this->readback_fault || ! isset( $this->rows[ $id ] ) ) {
			return array();
		}
		$row = $this->rows[ $id ];
		if ( 'double' === $this->readback_fault ) {
			return array( $row, $row );
		}
		if ( 'malformed' === $this->readback_fault ) {
			unset( $row['author_id'] );
		}
		if ( 'stale_id' === $this->readback_fault ) {
			$row['id'] = (string) ( $id + 1 );
		}
		foreach ( $this->readback_mutations as $field => $value ) {
			$row[ $field ] = $value;
		}
		return array( $row );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-youtube-link-staging.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

/**
 * Build the adapter decision accepted by the fixture.
 *
 * @param array<string, mixed> $overrides Optional decision fields.
 * @return array<string, mixed> Contract-v1 allow decision.
 */
function youtube_link_staging_authority_result( array $overrides = array() ): array {
	return array_merge(
		array(
			'decision'          => 'allow',
			'course_id'         => 41,
			'entity_type'       => 'attachment',
			'entity_id'         => 31,
			'role'              => 'main',
			'language_code'     => 'zh-Hant-TW',
			'timeline_group'    => 'original',
			'expected_revision' => 9,
			'source_version_id' => 0,
			'current_revision'  => 9,
			'reason'            => 'policy_allowed',
		),
		$overrides
	);
}

/**
 * Build the controller request parameter set used by the fixture.
 *
 * @param array<string, mixed> $overrides Optional request fields.
 * @return array<string, mixed> Controller request parameters.
 */
function youtube_link_staging_request_params( array $overrides = array() ): array {
	return array_merge(
		array(
			'lms_course_id'     => 41,
			'lms_entity_type'   => 'attachment',
			'lms_entity_id'     => 31,
			'version_role'      => 'main',
			'language_code'     => 'zh_hant_tw',
			'timeline_group'    => 'original',
			'expected_revision' => 9,
			'provider_ref'      => 'AbCdef123_-',
			'title'             => 'Linked video title',
		),
		$overrides
	);
}

/**
 * Reset the controller dependencies and return a fresh stateful database fake.
 *
 * @param array<string, mixed> $overrides Fake connection fields to override.
 */
function youtube_link_staging_reset( array $overrides = array() ): YouTube_Link_Staging_DB {
	$db = new YouTube_Link_Staging_DB();
	foreach ( $overrides as $name => $value ) {
		$db->{$name} = $value;
	}
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The production controller reads WordPress's global connection; this isolated test must install its stateful fake.
	$GLOBALS['wpdb']                            = $db;
	$GLOBALS['youtube_link_actor_id']           = 19;
	$GLOBALS['youtube_link_schema_ready']       = true;
	$GLOBALS['youtube_link_is_editor']          = true;
	$GLOBALS['youtube_link_staging_limit']      = 10;
	$GLOBALS['youtube_link_actor_sequence']     = array();
	Free_Library_LMS_Authoring_Adapter::$result = youtube_link_staging_authority_result();
	Free_Library_LMS_Authoring_Adapter::$calls  = array();
	return $db;
}

/**
 * Invoke the real public upload controller endpoint with fixture dependencies.
 *
 * @param array<string, mixed> $params Request values to override.
 * @return WP_REST_Response|WP_Error Controller response or finite endpoint error.
 */
function youtube_link_staging_call( array $params = array() ) {
	return ( new Free_Library_REST_Uploads_Controller() )->link_youtube_video(
		new YouTube_Link_Staging_Request( youtube_link_staging_request_params( $params ) )
	);
}

/**
 * Assert the established finite error envelope and recovery marker.
 *
 * @param mixed  $result Controller result.
 * @param bool   $recovery_required Whether persistence was attempted.
 * @param string $label Test case label.
 */
function youtube_link_staging_assert_failure( $result, bool $recovery_required, string $label ): void {
	youtube_link_staging_assert( is_wp_error( $result ), "{$label}: finite save error returned" );
	youtube_link_staging_assert( 'library_version_save_failed' === $result->get_error_code(), "{$label}: established error code retained" );
	youtube_link_staging_assert( 500 === $result->get_error_data()['status'], "{$label}: established HTTP status retained" );
	youtube_link_staging_assert( ( $result->get_error_data()['recovery_required'] ?? false ) === $recovery_required, "{$label}: recovery marker matches whether INSERT was attempted" );
	youtube_link_staging_assert( false === strpos( $result->get_error_message(), 'SQL' ) && false === strpos( $result->get_error_message(), 'AbCdef123_-' ), "{$label}: diagnostics and provider locator are not exposed" );
}

/**
 * Assert that the production operation did not delete or take ownership of a transaction.
 *
 * @param YouTube_Link_Staging_DB $db Database fake.
 * @param string                  $label Test case label.
 */
function youtube_link_staging_assert_no_takeover( YouTube_Link_Staging_DB $db, string $label ): void {
	youtube_link_staging_assert( array() === $db->delete_calls, "{$label}: no guessed-ID compensation or deletion" );
	foreach ( $db->queries as $query ) {
		youtube_link_staging_assert( ! preg_match( '/\b(?:START\s+TRANSACTION|COMMIT|ROLLBACK|SET)\b/i', $query ), "{$label}: no transaction takeover or session mutation" );
	}
}

// Public endpoint success proves the exact persisted native row and reuses the prior payload envelope.
$db                 = youtube_link_staging_reset();
$db->capacity_throw = true;
$db->insert_id      = 901;
$response           = youtube_link_staging_call();
$expected_payload   = array(
	'library_version_id' => 71,
	'library_version'    => array(
		'id'                  => 71,
		'item_id'             => 0,
		'file_type'           => 'video',
		'original_filename'   => 'Linkedvideotitle',
		'version_role'        => 'main',
		'language_code'       => 'zh-Hant-TW',
		'timeline_group'      => 'original',
		'source_version_id'   => 0,
		'readiness_status'    => 'ready',
		'provider'            => 'youtube',
		'provider_ref'        => 'AbCdef123_-',
		'playback_compatible' => true,
		'provider_managed'    => false,
		'source_hash'         => hash( 'sha256', 'youtube:AbCdef123_-' ),
	),
);
youtube_link_staging_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'link endpoint returns HTTP 200 only after verified persistence' );
youtube_link_staging_assert( 0 === $db->capacity_calls, 'editor/admin capacity bypass does not query the count, even when the count read would throw' );
youtube_link_staging_assert( $expected_payload === $response->get_data(), 'link endpoint success payload remains byte-for-byte shaped like the prior canonical envelope' );
youtube_link_staging_assert( 1 === count( $db->insert_calls ) && 'wp_free_library_item_versions' === $db->insert_calls[0]['table'], 'one fixed-table INSERT persists the staged version' );
youtube_link_staging_assert( 0 === $db->insert_id_seen_before_insert, 'stale wpdb insert_id is cleared immediately before INSERT' );
youtube_link_staging_assert( null === $db->rows[71]['source_version_id'], 'SQL NULL source_version_id remains NULL in the persisted row' );
$persisted_claim = json_decode( $db->rows[71]['source_metadata'], true )['lms_upload_claim'];
youtube_link_staging_assert( 41 === $persisted_claim['course_id'] && 31 === $persisted_claim['entity_id'] && 19 === $persisted_claim['claimed_by_user_id'], 'persisted source metadata retains the exact LMS claim and actor' );
youtube_link_staging_assert( array( 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash', 'date_created', 'version_role', 'language_code', 'timeline_group', 'source_version_id', 'source_metadata' ) === array_keys( $db->insert_calls[0]['fields'] ), 'INSERT sends only the fixed controller version fields' );
youtube_link_staging_assert( 2 === $db->autocommit_reads && 2 === count( array_filter( $db->queries, static fn( string $query ): bool => str_starts_with( $query, 'SAVEPOINT ' ) ) ), 'idle and autocommit are proved both before and after the write' );
youtube_link_staging_assert( 1 === count( array_filter( $db->queries, static fn( string $query ): bool => str_contains( $query, 'LIMIT 2' ) ) ), 'one bounded get_results readback replaces the unchecked payload query' );
youtube_link_staging_assert( false === $db->suppressed && '' === $db->last_error, 'false error-suppression state and clean diagnostic are restored' );
youtube_link_staging_assert_no_takeover( $db, 'success' );

// Schema, capacity, host preflight, role, and reference checks remain before INSERT.
$db                                   = youtube_link_staging_reset();
$GLOBALS['youtube_link_schema_ready'] = false;
$result                               = youtube_link_staging_call();
youtube_link_staging_assert( is_wp_error( $result ) && 'free_library_migration_required' === $result->get_error_code() && array() === $db->insert_calls, 'schema refusal still precedes persistence' );

$db                                = youtube_link_staging_reset();
$GLOBALS['youtube_link_is_editor'] = false;
$db->capacity_count                = 10;
$result                            = youtube_link_staging_call();
youtube_link_staging_assert(
	is_wp_error( $result )
	&& 'staged_upload_limit' === $result->get_error_code()
	&& array(
		'status' => 429,
		'limit'  => 10,
	) === $result->get_error_data()
	&& array() === $db->insert_calls,
	'Capacity refusal retains its 429 payload and precedes persistence.'
);

foreach ( array( 0, '0', 9, '9' ) as $raw_count ) {
	$db                                = youtube_link_staging_reset( array( 'capacity_count' => $raw_count ) );
	$GLOBALS['youtube_link_is_editor'] = false;
	$result                            = youtube_link_staging_call();
	youtube_link_staging_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'valid nonnegative integer or decimal-string capacity counts remain admissible' );
	youtube_link_staging_assert( 1 === $db->capacity_calls && 1 === count( $db->insert_calls ) && 1 === count( $db->rows ), 'an under-limit capacity count reaches the existing single staged insert' );
	youtube_link_staging_assert( 1 === count( Free_Library_LMS_Authoring_Adapter::$calls ), 'an under-limit capacity count retains the existing LMS preflight' );
}

$invalid_capacity_counts = array(
	'null'              => null,
	'false'             => false,
	'true'              => true,
	'float'             => 0.0,
	'negative integer'  => -1,
	'negative string'   => '-1',
	'empty string'      => '',
	'nondigit string'   => '7x',
	'whitespace string' => ' 7',
	'array'             => array( 7 ),
	'object'            => (object) array(),
);
foreach ( $invalid_capacity_counts as $label => $raw_count ) {
	$db                                = youtube_link_staging_reset( array( 'capacity_count' => $raw_count ) );
	$GLOBALS['youtube_link_is_editor'] = false;
	$result                            = youtube_link_staging_call();
	youtube_link_staging_assert(
		is_wp_error( $result )
		&& 'staged_upload_capacity_unavailable' === $result->get_error_code()
		&& 'Staged-upload capacity is temporarily unavailable. Please try again.' === $result->get_error_message()
		&& array( 'status' => 503 ) === $result->get_error_data(),
		"Malformed {$label} capacity count returns the generic 503 error."
	);
	youtube_link_staging_assert( 1 === $db->capacity_calls && array() === $db->insert_calls && array() === $db->rows, "Malformed {$label} capacity count prevents staging." );
	youtube_link_staging_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls, "Malformed {$label} capacity count precedes LMS/provider work." );
}

$db                                = youtube_link_staging_reset( array( 'capacity_throw' => true ) );
$GLOBALS['youtube_link_is_editor'] = false;
$result                            = youtube_link_staging_call();
youtube_link_staging_assert(
	is_wp_error( $result )
	&& 'staged_upload_capacity_unavailable' === $result->get_error_code()
	&& 'Staged-upload capacity is temporarily unavailable. Please try again.' === $result->get_error_message()
	&& array( 'status' => 503 ) === $result->get_error_data(),
	'A thrown capacity read returns the generic 503 error.'
);
youtube_link_staging_assert( 1 === $db->capacity_calls && array() === $db->insert_calls && array() === $db->rows && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'A thrown capacity read prevents staging and preflight.' );

$db                                = youtube_link_staging_reset(
	array(
		'capacity_count'      => '0',
		'capacity_diagnostic' => 'synthetic capacity diagnostic',
	)
);
$GLOBALS['youtube_link_is_editor'] = false;
$result                            = youtube_link_staging_call();
youtube_link_staging_assert(
	is_wp_error( $result )
	&& 'staged_upload_capacity_unavailable' === $result->get_error_code()
	&& 'Staged-upload capacity is temporarily unavailable. Please try again.' === $result->get_error_message()
	&& array( 'status' => 503 ) === $result->get_error_data(),
	'A capacity diagnostic returns the generic 503 error.'
);
youtube_link_staging_assert( 1 === $db->capacity_calls && array() === $db->insert_calls && array() === $db->rows && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'A capacity diagnostic prevents staging and preflight.' );

$db                                = youtube_link_staging_reset( array( 'capacity_count' => str_repeat( '9', 100 ) ) );
$GLOBALS['youtube_link_is_editor'] = false;
$result                            = youtube_link_staging_call();
youtube_link_staging_assert( is_wp_error( $result ) && 'staged_upload_limit' === $result->get_error_code() && 429 === $result->get_error_data()['status'] && array() === $db->insert_calls, 'An overflowing decimal count saturates above the limit rather than becoming unavailable.' );

$db = youtube_link_staging_reset();
Free_Library_LMS_Authoring_Adapter::$result = array(
	'decision' => 'deny',
	'reason'   => 'policy_denied',
);
$result                                     = youtube_link_staging_call();
youtube_link_staging_assert( is_wp_error( $result ) && 'forbidden_lms_upload' === $result->get_error_code() && array() === $db->insert_calls, 'adapter refusal still precedes persistence' );

$db = youtube_link_staging_reset();
Free_Library_LMS_Authoring_Adapter::$result = youtube_link_staging_authority_result( array( 'role' => 'subtitle' ) );
$result                                     = youtube_link_staging_call();
youtube_link_staging_assert( is_wp_error( $result ) && 'youtube_video_role_required' === $result->get_error_code() && array() === $db->insert_calls, 'role refusal still precedes persistence' );

$db     = youtube_link_staging_reset();
$result = youtube_link_staging_call( array( 'provider_ref' => 'invalid' ) );
youtube_link_staging_assert( is_wp_error( $result ) && 'invalid_youtube_video_id' === $result->get_error_code() && array() === $db->insert_calls, 'provider reference refusal still precedes persistence' );

// Current principal must own the constructed row; malformed claims are refused before INSERT.
$db                               = youtube_link_staging_reset();
$GLOBALS['youtube_link_actor_id'] = 0;
$result                           = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, false, 'non-positive current actor' );
youtube_link_staging_assert( array() === $db->insert_calls, 'non-positive current actor never reaches INSERT' );

$db                                     = youtube_link_staging_reset();
$GLOBALS['youtube_link_actor_sequence'] = array( 19, 19, 19, 20 );
$result                                 = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, false, 'current actor changed after controller admission' );
youtube_link_staging_assert( array() === $db->insert_calls, 'actor and author mismatch refuses before INSERT' );

// Strict INSERT admission covers false, zero, wrong count/type, diagnostics, throws, and unusable IDs.
foreach ( array( 'false', 'zero', 'bad_count_without_row', 'bad_count', 'diagnostic', 'throw_after_persist', 'missing_id', 'bool_one' ) as $fault ) {
	$db     = youtube_link_staging_reset( array( 'insert_fault' => $fault ) );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert_failure( $result, true, "INSERT {$fault}" );
	youtube_link_staging_assert( 1 === count( $db->insert_calls ), "INSERT {$fault}: exactly one attempt" );
	youtube_link_staging_assert( array() === $db->delete_calls, "INSERT {$fault}: uncertain rows are retained" );
	youtube_link_staging_assert( false === $db->suppressed && '' === $db->last_error, "INSERT {$fault}: suppression and diagnostic state restored" );
	youtube_link_staging_assert_no_takeover( $db, "INSERT {$fault}" );
}

// Exact bounded readback and repeated ownership-state proof fail closed, retaining any attempted row.
foreach ( array( 'missing', 'double', 'malformed', 'stale_id', 'diagnostic', 'throw' ) as $fault ) {
	$db     = youtube_link_staging_reset( array( 'readback_fault' => $fault ) );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert_failure( $result, true, "readback {$fault}" );
	youtube_link_staging_assert( 1 === count( $db->insert_calls ) && 1 === count( $db->rows ), "readback {$fault}: inserted row remains available for recovery" );
	youtube_link_staging_assert( array() === $db->delete_calls, "readback {$fault}: no compensation deletes" );
	youtube_link_staging_assert( false === $db->suppressed && '' === $db->last_error, "readback {$fault}: suppression and diagnostic state restored" );
	youtube_link_staging_assert_no_takeover( $db, "readback {$fault}" );
}

foreach (
	array(
		'wrong owner'          => array( 'author_id' => '20' ),
		'wrong LMS claim'      => array( 'source_metadata' => '{"provider":"youtube"}' ),
		'wrong provider ref'   => array( 'source_value' => 'ZyXwvu98765' ),
		'wrong role'           => array( 'version_role' => 'subtitle' ),
		'not ready'            => array( 'readiness_status' => 'pending' ),
		'NULL linkage changed' => array( 'source_version_id' => '0' ),
		'noncanonical integer' => array( 'provider_managed' => '00' ),
	) as $label => $mutations
) {
	$db     = youtube_link_staging_reset( array( 'readback_mutations' => $mutations ) );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert_failure( $result, true, "readback {$label}" );
	youtube_link_staging_assert( 1 === count( $db->rows ) && array() === $db->delete_calls, "readback {$label}: mismatched row is retained without deletion" );
}

// Pre-insert ownership and session-state uncertainty never attempt DML.
$db     = youtube_link_staging_reset( array( 'autocommit_values' => array( '01', 1 ) ) );
$result = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, false, 'noncanonical autocommit' );
youtube_link_staging_assert( array() === $db->insert_calls, 'noncanonical autocommit refuses before INSERT' );

$db     = youtube_link_staging_reset( array( 'autocommit_values' => array( true, 1 ) ) );
$result = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, false, 'boolean autocommit' );
youtube_link_staging_assert( array() === $db->insert_calls, 'boolean autocommit refuses before INSERT' );

foreach ( array( 'active', 'unknown' ) as $transaction_state ) {
	$db     = youtube_link_staging_reset( array( 'transaction_modes' => array( $transaction_state ) ) );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert_failure( $result, false, "pre-insert {$transaction_state} transaction" );
	youtube_link_staging_assert( array() === $db->insert_calls, "pre-insert {$transaction_state} transaction refuses before INSERT" );
}

$db     = youtube_link_staging_reset( array( 'autocommit_values' => array( 0, 1 ) ) );
$result = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, false, 'pre-insert autocommit disabled' );
youtube_link_staging_assert( array() === $db->insert_calls, 'autocommit-disabled session refuses before INSERT' );

// Post-insert active, unknown, or disabled ownership proof reports recovery and retains the row.
foreach (
	array(
		'post active transaction'  => array(
			'autocommit_values' => array( 1, 1 ),
			'transaction_modes' => array( 'idle', 'active' ),
		),
		'post unknown transaction' => array(
			'autocommit_values' => array( 1, 1 ),
			'transaction_modes' => array( 'idle', 'unknown' ),
		),
		'post autocommit disabled' => array(
			'autocommit_values' => array( 1, 0 ),
			'transaction_modes' => array( 'idle', 'idle' ),
		),
	) as $label => $state
) {
	$db     = youtube_link_staging_reset( $state );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert_failure( $result, true, $label );
	youtube_link_staging_assert( 1 === count( $db->rows ) && array() === $db->delete_calls, "{$label}: persisted row is retained without compensation" );
	youtube_link_staging_assert_no_takeover( $db, $label );
}

// The helper restores either caller suppression state on success and failure.
foreach ( array( false, true ) as $initial_suppression ) {
	$db     = youtube_link_staging_reset( array( 'suppressed' => $initial_suppression ) );
	$result = youtube_link_staging_call();
	youtube_link_staging_assert( $result instanceof WP_REST_Response && $initial_suppression === $db->suppressed, 'success restores the prior suppression state' );

	$db     = youtube_link_staging_reset(
		array(
			'suppressed'     => $initial_suppression,
			'readback_fault' => 'diagnostic',
		)
	);
	$result = youtube_link_staging_call();
	youtube_link_staging_assert( is_wp_error( $result ) && $initial_suppression === $db->suppressed, 'failure restores the prior suppression state' );
}

// A failed suppression restoration must not turn an uncertain completion into success.
$db     = youtube_link_staging_reset( array( 'restore_throws' => true ) );
$result = youtube_link_staging_call();
youtube_link_staging_assert_failure( $result, true, 'suppression restoration unavailable' );
youtube_link_staging_assert( 1 === count( $db->rows ), 'restoration uncertainty retains the staged row' );

// The pure descriptor mapper preserves established NULL mapping without database reads.
$db                = youtube_link_staging_reset();
$db->canonical_row = array(
	'id'                  => '82',
	'item_id'             => '12',
	'file_type'           => 'video',
	'source_type'         => 'local_file',
	'source_value'        => '/private/library/example.mp4',
	'original_filename'   => 'example.mp4',
	'language_code'       => 'en',
	'version_role'        => 'main',
	'timeline_group'      => 'original',
	'source_version_id'   => null,
	'readiness_status'    => 'ready',
	'playback_compatible' => '1',
	'provider_managed'    => '0',
	'source_hash'         => null,
);
$controller        = new Free_Library_REST_Uploads_Controller();
$payload_method    = new ReflectionMethod( $controller, 'canonical_version_payload_from_row' );
$legacy_payload    = $payload_method->invoke( $controller, $db->canonical_row );
youtube_link_staging_assert( 82 === $legacy_payload['library_version_id'] && 'library' === $legacy_payload['library_version']['provider'] && 0 === $legacy_payload['library_version']['source_version_id'], 'generic read behavior keeps its established canonical mapping' );
youtube_link_staging_assert( array() === $db->queries, 'pure canonical mapping performs no database read' );

echo "YouTube link staging regression passed.\n";
