<?php
/**
 * Prove the video-storage CLI reports bounded canonical-source counts safely.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/** Test-only exception raised by the WP-CLI error stand-in. */
final class Video_Storage_Audit_CLI_Error extends RuntimeException {}

/** Test-only WP-CLI output and registration stand-in. */
final class WP_CLI {
	/**
	 * Captured report lines.
	 *
	 * @var list<string>
	 */
	public static array $lines = array();
	/**
	 * Captured success messages.
	 *
	 * @var list<string>
	 */
	public static array $successes = array();
	/**
	 * Captured closed errors.
	 *
	 * @var list<string>
	 */
	public static array $errors = array();

	/**
	 * Capture one structured output line.
	 *
	 * @param string $message Fixed fixture message.
	 */
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}

	/**
	 * Capture a successful command completion.
	 *
	 * @param string $message Fixed fixture message.
	 */
	public static function success( string $message ): void {
		self::$successes[] = $message;
	}

	/**
	 * Capture an error as an exception.
	 *
	 * @param string $message Fixed fixture message.
	 * @throws Video_Storage_Audit_CLI_Error When the command reports failure.
	 */
	public static function error( string $message ): void {
		self::$errors[] = $message;
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test stub records errors and does not emit terminal output.
		throw new Video_Storage_Audit_CLI_Error( $message );
	}

	/**
	 * Ignore command registration outside the command method under test.
	 *
	 * @param string $name Fixed fixture identifier.
	 * @param string $class_name Command class name.
	 */
	public static function add_command( string $name, string $class_name ): void {
		unset( $name, $class_name );
	}

	/**
	 * Reset output between isolated command calls.
	 */
	public static function reset(): void {
		self::$lines     = array();
		self::$successes = array();
		self::$errors    = array();
	}
}

/** Test-only database table-name provider. */
final class Free_Library_Database {
	/**
	 * Return the singleton table-name provider.
	 */
	public static function instance(): self {
		static $instance = null;
		if ( ! $instance instanceof self ) {
			$instance = new self();
		}
		return $instance;
	}

	/**
	 * Return one fixed test table identifier.
	 *
	 * @param string $name Fixed fixture identifier.
	 * @throws RuntimeException When the fixed fixture protocol is violated.
	 */
	public function get_table_name( string $name ): string {
		$tables = array(
			'items'         => 'wp_fl_items',
			'item_versions' => 'wp_fl_item_versions',
		);
		if ( ! isset( $tables[ $name ] ) ) {
			throw new RuntimeException( 'Unexpected table requested.' );
		}
		return $tables[ $name ];
	}
}

/**
 * Fixed-read WordPress database stand-in for command protocol tests.
 */
final class Video_Storage_Audit_Database {
	/**
	 * Injected database diagnostic.
	 *
	 * @var mixed
	 */
	public $last_error = '';
	/**
	 * Injected native result count.
	 *
	 * @var mixed
	 */
	public $num_rows = 0;
	/**
	 * Queued fixed database responses.
	 *
	 * @var list<array{rows:mixed,error?:mixed,num_rows?:mixed}>
	 */
	public array $responses;
	/**
	 * Observed prepared reads.
	 *
	 * @var list<string>
	 */
	public array $queries = array();
	/**
	 * Unexpected database operation count.
	 *
	 * @var int
	 */
	public int $unexpected_calls = 0;
	/**
	 * Current error suppression state.
	 *
	 * @var bool
	 */
	public bool $suppress_errors_enabled = false;
	/**
	 * Observed error suppression transitions.
	 *
	 * @var list<bool>
	 */
	public array $suppression_changes = array();

	/**
	 * Prepare only the identifier placeholders used by this fixed command.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$arguments Table identifiers.
	 */
	public function prepare( string $query, mixed ...$arguments ): string|false {
		$argument_index = 0;
		$prepared       = preg_replace_callback(
			'/%i/',
			static function () use ( &$argument_index, $arguments ): string {
				$identifier = $arguments[ $argument_index ] ?? null;
				++$argument_index;
				if ( ! is_string( $identifier ) || '' === $identifier ) {
					throw new RuntimeException( 'Invalid fixture identifier.' );
				}
				return '`' . str_replace( '`', '``', $identifier ) . '`';
			},
			$query
		);
		return is_string( $prepared ) && count( $arguments ) === $argument_index ? $prepared : false;
	}

	/**
	 * Return the next fixed result and retain its private diagnostic only in memory.
	 *
	 * @param string $query Prepared SQL query.
	 * @param string $output WordPress result mode.
	 * @throws RuntimeException When the fixed fixture protocol is violated.
	 */
	public function get_results( string $query, string $output ): mixed {
		$this->queries[] = $query;
		if ( ARRAY_A !== $output || ! $this->suppress_errors_enabled || array() === $this->responses ) {
			throw new RuntimeException( 'Unexpected database read protocol.' );
		}
		$response         = array_shift( $this->responses );
		$this->last_error = array_key_exists( 'error', $response ) ? $response['error'] : '';
		$this->num_rows   = array_key_exists( 'num_rows', $response ) ? $response['num_rows'] : ( is_array( $response['rows'] ) ? count( $response['rows'] ) : 0 );
		return $response['rows'];
	}

	/**
	 * Save and set WordPress's SQL error suppression state.
	 *
	 * @param bool $suppress Requested error-suppression state.
	 */
	public function suppress_errors( bool $suppress = true ): bool {
		$previous                      = $this->suppress_errors_enabled;
		$this->suppression_changes[]   = $suppress;
		$this->suppress_errors_enabled = $suppress;
		return $previous;
	}

	/**
	 * Count any unexpected scalar read or write as a test failure.
	 *
	 * @throws RuntimeException When the fixed fixture protocol is violated.
	 */
	public function unexpected_operation(): never {
		++$this->unexpected_calls;
		throw new RuntimeException( 'Unexpected database operation.' );
	}

	/**
	 * Reject uncontracted scalar reads.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function get_var( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject uncontracted row reads.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function get_row( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject uncontracted column reads.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function get_col( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject SQL commands other than the three aggregate/sample reads.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function query( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject inserts.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function insert( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject updates.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function update( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}

	/**
	 * Reject deletions.
	 *
	 * @param mixed ...$arguments Unexpected operation arguments.
	 */
	public function delete( mixed ...$arguments ): never {
		unset( $arguments );
		$this->unexpected_operation();
	}
}

/**
 * Return the supplied translation unchanged.
 *
 * @param string $text Translation source.
 * @param string $domain Translation domain.
 */
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}

/**
 * Encode a command response using WordPress's JSON function signature.
 *
 * @param mixed $value Structured report value.
 * @param int   $flags JSON encoding flags.
 * @param int   $depth Maximum JSON depth.
 */
function wp_json_encode( mixed $value, int $flags = 0, int $depth = 512 ): string|false {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This fixture defines the WordPress wrapper itself.
	return json_encode( $value, $flags, $depth );
}

/**
 * Count attempted external HTTP access; a read-only audit must never call it.
 *
 * @param mixed ...$arguments Unexpected operation arguments.
 * @throws RuntimeException When the fixed fixture protocol is violated.
 */
function wp_remote_get( mixed ...$arguments ): never {
	unset( $arguments );
	++$GLOBALS['video_storage_audit_provider_calls'];
	throw new RuntimeException( 'Unexpected provider access.' );
}

/**
 * Count attempted external HTTP access; a read-only audit must never call it.
 *
 * @param mixed ...$arguments Unexpected operation arguments.
 * @throws RuntimeException When the fixed fixture protocol is violated.
 */
function wp_remote_post( mixed ...$arguments ): never {
	unset( $arguments );
	++$GLOBALS['video_storage_audit_provider_calls'];
	throw new RuntimeException( 'Unexpected provider access.' );
}

/**
 * Count attempted external HTTP access; a read-only audit must never call it.
 *
 * @param mixed ...$arguments Unexpected operation arguments.
 * @throws RuntimeException When the fixed fixture protocol is violated.
 */
function wp_remote_request( mixed ...$arguments ): never {
	unset( $arguments );
	++$GLOBALS['video_storage_audit_provider_calls'];
	throw new RuntimeException( 'Unexpected provider access.' );
}

/**
 * Fail with a stable, privacy-safe test message.
 *
 * @param bool   $condition Expected contract result.
 * @param string $message Fixed fixture message.
 * @throws RuntimeException When the command contract is broken.
 */
function video_storage_audit_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Failure labels are local fixture literals, not production output.
		throw new RuntimeException( $message );
	}
}

/**
 * Return the three expected WordPress result sets for one successful audit.
 *
 * @param int    $review_count Total review candidates.
 * @param ?array $sample Bounded sample rows.
 */
function video_storage_audit_success_responses( int $review_count = 3, ?array $sample = null ): array {
	if ( null === $sample ) {
		$sample = array(
			array( 'id' => '111' ),
			array( 'id' => '109' ),
			array( 'id' => '107' ),
		);
	}
	return array(
		array(
			'rows' => array(
				array(
					'video_items'                     => (string) ( 5 + $review_count ),
					'items_with_ready_youtube_source' => '2',
					'items_with_youtube_source_needing_review' => (string) $review_count,
					'items_without_youtube_source'    => '3',
				),
			),
		),
		array(
			'rows' => array(
				array(
					'drive_archive_versions'             => '2',
					'encrypted_drive_archive_versions'   => '1',
					'unencrypted_drive_archive_versions' => '1',
					'local_archive_versions'             => '1',
				),
			),
		),
		array( 'rows' => $sample ),
	);
}

/**
 * Invoke the actual command against the fixed response protocol.
 *
 * @param array $responses Fixed database responses.
 * @param bool  $initial_suppression Initial database suppression state.
 */
function video_storage_audit_invoke( array $responses, bool $initial_suppression = false ): bool {
	global $wpdb;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The standalone harness must supply the command's wpdb collaborator.
	$wpdb                          = new Video_Storage_Audit_Database();
	$wpdb->responses               = $responses;
	$wpdb->suppress_errors_enabled = $initial_suppression;
	$GLOBALS['video_storage_audit_provider_calls'] = 0;
	WP_CLI::reset();
	try {
		( new Free_Library_CLI() )->audit_video_storage( array(), array() );
	} catch ( Video_Storage_Audit_CLI_Error $error ) {
		return false;
	}
	return true;
}

/**
 * Validate database-side command constraints common to every case.
 *
 * @param bool $expected_suppression Expected restored suppression state.
 */
function video_storage_audit_assert_read_only( bool $expected_suppression = false ): void {
	global $wpdb;
	video_storage_audit_assert( 0 === $wpdb->unexpected_calls, 'The command performed an uncontracted database operation.' );
	video_storage_audit_assert( 0 === $GLOBALS['video_storage_audit_provider_calls'], 'The command attempted provider access.' );
	video_storage_audit_assert( $expected_suppression === $wpdb->suppress_errors_enabled && array( true, $expected_suppression ) === $wpdb->suppression_changes, 'The command did not restore wpdb error suppression.' );
	video_storage_audit_assert( count( $wpdb->queries ) <= 3, 'The command exceeded its three bounded reads.' );
	foreach ( $wpdb->queries as $query ) {
		video_storage_audit_assert( str_starts_with( ltrim( $query ), 'SELECT ' ), 'A command query was not a SELECT.' );
		video_storage_audit_assert( false === stripos( $query, 'youtube_id' ) && false === stripos( $query, 'i.title' ) && false === stripos( $query, 'i.slug' ), 'A query referenced stored aliases or identifying item text.' );
		video_storage_audit_assert( false !== strpos( $query, '`wp_fl_' ), 'A table identifier was not passed through an identifier placeholder.' );
	}
}

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'WP_CLI', true );
define( 'ARRAY_A', 'ARRAY_A' );
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php';

$success = video_storage_audit_invoke( video_storage_audit_success_responses() );
video_storage_audit_assert( $success, 'A valid canonical audit should complete.' );
video_storage_audit_assert( 1 === count( WP_CLI::$lines ) && 1 === count( WP_CLI::$successes ) && array() === WP_CLI::$errors, 'A valid audit should emit one report and one success.' );
$report = json_decode( WP_CLI::$lines[0], true, 32, JSON_THROW_ON_ERROR );
video_storage_audit_assert(
	array(
		'video_items',
		'items_with_ready_youtube_source',
		'items_with_youtube_source_needing_review',
		'items_without_youtube_source',
		'drive_archive_versions',
		'encrypted_drive_archive_versions',
		'unencrypted_drive_archive_versions',
		'local_archive_versions',
		'youtube_sources_needing_review',
		'youtube_remote_state_verified',
	) === array_keys( $report ),
	'The report should contain only the canonical audit fields.'
);
video_storage_audit_assert( 8 === $report['video_items'] && 2 === $report['items_with_ready_youtube_source'] && 3 === $report['items_with_youtube_source_needing_review'] && 3 === $report['items_without_youtube_source'], 'The video partition should report ready, review, and no-source items once each.' );
video_storage_audit_assert( $report['video_items'] === $report['items_with_ready_youtube_source'] + $report['items_with_youtube_source_needing_review'] + $report['items_without_youtube_source'], 'The video partition should be exhaustive.' );
video_storage_audit_assert( array( array( 'id' => 111 ), array( 'id' => 109 ), array( 'id' => 107 ) ) === $report['youtube_sources_needing_review'], 'Review samples should contain only the three expected IDs.' );
video_storage_audit_assert( 2 === $report['drive_archive_versions'] && 1 === $report['encrypted_drive_archive_versions'] && 1 === $report['unencrypted_drive_archive_versions'] && 1 === $report['local_archive_versions'], 'Archive counts should preserve exact known storage partitions.' );
video_storage_audit_assert( false === $report['youtube_remote_state_verified'], 'The report must not claim remote verification.' );
video_storage_audit_assert( ! array_key_exists( 'items_with_youtube_id', $report ) && ! array_key_exists( 'items_missing_youtube_id', $report ) && ! array_key_exists( 'missing_youtube', $report ), 'Misleading alias-based report keys must be retired.' );
video_storage_audit_assert( false === strpos( WP_CLI::$lines[0], 'title' ) && false === strpos( WP_CLI::$lines[0], 'slug' ) && false === strpos( WP_CLI::$lines[0], 'youtube_id' ) && false === strpos( WP_CLI::$lines[0], 'source_value' ), 'The output must not reveal titles, slugs, aliases, or source values.' );
video_storage_audit_assert_read_only();
global $wpdb;
video_storage_audit_assert( 3 === count( $wpdb->queries ) && false !== strpos( $wpdb->queries[2], 'LIMIT 50' ), 'The audit should make three bounded reads with a 50-row sample limit.' );

video_storage_audit_assert( video_storage_audit_invoke( video_storage_audit_success_responses(), true ), 'An audit should preserve an initially enabled wpdb suppression state.' );
video_storage_audit_assert_read_only( true );

$zero_responses = array(
	array(
		'rows' => array(
			array(
				'video_items'                              => '0',
				'items_with_ready_youtube_source'          => '0',
				'items_with_youtube_source_needing_review' => '0',
				'items_without_youtube_source'             => '0',
			),
		),
	),
	array(
		'rows' => array(
			array(
				'drive_archive_versions'             => '0',
				'encrypted_drive_archive_versions'   => '0',
				'unencrypted_drive_archive_versions' => '0',
				'local_archive_versions'             => '0',
			),
		),
	),
	array( 'rows' => array() ),
);
video_storage_audit_assert( video_storage_audit_invoke( $zero_responses ), 'An empty database census should be a valid audit.' );
$zero_report = json_decode( WP_CLI::$lines[0], true, 32, JSON_THROW_ON_ERROR );
video_storage_audit_assert( 0 === $zero_report['video_items'] && 0 === $zero_report['items_with_ready_youtube_source'] && 0 === $zero_report['items_with_youtube_source_needing_review'] && 0 === $zero_report['items_without_youtube_source'] && array() === $zero_report['youtube_sources_needing_review'], 'An empty database census should report valid zero counts.' );
video_storage_audit_assert_read_only();

$many_ids = array();
for ( $sample_id = 50; $sample_id >= 1; --$sample_id ) {
	$many_ids[] = array( 'id' => (string) $sample_id );
}
video_storage_audit_assert( video_storage_audit_invoke( video_storage_audit_success_responses( 75, $many_ids ) ), 'A bounded 50-row review sample should complete.' );
$capped_report = json_decode( WP_CLI::$lines[0], true, 32, JSON_THROW_ON_ERROR );
video_storage_audit_assert( 50 === count( $capped_report['youtube_sources_needing_review'] ) && 75 === $capped_report['items_with_youtube_source_needing_review'], 'Review totals should remain complete while samples stop at 50 IDs.' );
video_storage_audit_assert_read_only();

$summary_ok    = video_storage_audit_success_responses();
$archive_ok    = video_storage_audit_success_responses();
$failure_cases = array(
	'summary false without diagnostics'      => array(
		array( 'rows' => false ),
	),
	'summary false with diagnostics'         => array(
		array(
			'rows'  => false,
			'error' => 'PRIVATE-SQL-DIAGNOSTIC',
		),
	),
	'summary malformed count'                => array(
		array(
			'rows' => array(
				array(
					'video_items'                     => 'not-a-count',
					'items_with_ready_youtube_source' => '2',
					'items_with_youtube_source_needing_review' => '3',
					'items_without_youtube_source'    => '3',
				),
			),
		),
	),
	'summary overflowing count'              => array(
		array(
			'rows' => array(
				array(
					'video_items'                     => '999999999999999999999999999999999999999',
					'items_with_ready_youtube_source' => '2',
					'items_with_youtube_source_needing_review' => '3',
					'items_without_youtube_source'    => '3',
				),
			),
		),
	),
	'summary boolean count'                  => array(
		array(
			'rows' => array(
				array(
					'video_items'                     => true,
					'items_with_ready_youtube_source' => '2',
					'items_with_youtube_source_needing_review' => '3',
					'items_without_youtube_source'    => '3',
				),
			),
		),
	),
	'summary malformed database error state' => array(
		array_merge( $summary_ok[0], array( 'error' => null ) ),
	),
	'summary database diagnostic'            => array(
		array_merge( $summary_ok[0], array( 'error' => 'PRIVATE-SUMMARY-SQL-DIAGNOSTIC' ) ),
	),
	'summary malformed row shape'            => array(
		array( 'rows' => array( array( 'video_items' => '8' ) ) ),
	),
	'archive false with diagnostics'         => array(
		$summary_ok[0],
		array(
			'rows'  => false,
			'error' => 'PRIVATE-ARCHIVE-SQL-DIAGNOSTIC',
		),
	),
	'archive database diagnostic'            => array(
		$summary_ok[0],
		array_merge( $archive_ok[1], array( 'error' => 'PRIVATE-ARCHIVE-SQL-DIAGNOSTIC' ) ),
	),
	'archive malformed count'                => array(
		$summary_ok[0],
		array(
			'rows' => array(
				array(
					'drive_archive_versions'             => '-1',
					'encrypted_drive_archive_versions'   => '1',
					'unencrypted_drive_archive_versions' => '1',
					'local_archive_versions'             => '1',
				),
			),
		),
	),
	'archive boolean count'                  => array(
		$summary_ok[0],
		array(
			'rows' => array(
				array(
					'drive_archive_versions'             => '2',
					'encrypted_drive_archive_versions'   => '1',
					'unencrypted_drive_archive_versions' => true,
					'local_archive_versions'             => '1',
				),
			),
		),
	),
	'archive malformed row shape'            => array(
		$summary_ok[0],
		array( 'rows' => array() ),
	),
	'archive native row count mismatch'      => array(
		$summary_ok[0],
		array_merge( $archive_ok[1], array( 'num_rows' => 0 ) ),
	),
	'sample false without diagnostics'       => array(
		$summary_ok[0],
		$summary_ok[1],
		array( 'rows' => false ),
	),
	'sample database diagnostic'             => array(
		$summary_ok[0],
		$summary_ok[1],
		array_merge( $summary_ok[2], array( 'error' => 'PRIVATE-SAMPLE-SQL-DIAGNOSTIC' ) ),
	),
	'sample malformed rows'                  => array(
		$summary_ok[0],
		$summary_ok[1],
		array( 'rows' => array( array( 'id' => '0' ) ) ),
	),
	'sample malformed ID'                    => array(
		$summary_ok[0],
		$summary_ok[1],
		array( 'rows' => array( array( 'id' => ' 107' ), array( 'id' => '106' ), array( 'id' => '105' ) ) ),
	),
	'sample count does not match aggregate'  => array(
		$summary_ok[0],
		$archive_ok[1],
		array( 'rows' => array( array( 'id' => '107' ) ) ),
	),
	'sample unexpected private column'       => array(
		$summary_ok[0],
		$summary_ok[1],
		array(
			'rows' => array(
				array(
					'id'           => '107',
					'source_value' => 'PRIVATE-LOCATOR',
				),
			),
		),
	),
);
foreach ( $failure_cases as $label => $responses ) {
	video_storage_audit_assert( ! video_storage_audit_invoke( $responses ), "{$label} should fail closed." );
	video_storage_audit_assert( array() === WP_CLI::$lines && array() === WP_CLI::$successes && 1 === count( WP_CLI::$errors ), "{$label} should not emit a report or success." );
	video_storage_audit_assert( 'Video storage audit could not read canonical storage metadata safely.' === WP_CLI::$errors[0], "{$label} should return the closed audit error." );
	video_storage_audit_assert( false === strpos( WP_CLI::$errors[0], 'PRIVATE-' ), "{$label} should suppress SQL diagnostics." );
	video_storage_audit_assert_read_only();
}

echo "Video storage audit regression checks passed.\n";
