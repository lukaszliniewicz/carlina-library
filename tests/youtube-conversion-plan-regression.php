<?php
/**
 * Stateful, disposable read-only YouTube plan protocol fixture.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/' );

/** Minimal error envelope used without bootstrapping WordPress. */
class WP_Error {
	/**
	 * Disposable fixture state.
	 *
	 * @var string
	 */
	private string $code;
	/**
	 * Disposable fixture state.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Disposable fixture state.
	 *
	 * @var array<string,mixed>
	 */
	private array $data;

	/**
	 * Construct a finite fixture error.
	 *
	 * @param string              $code Error code.
	 * @param string              $message Finite message.
	 * @param array<string,mixed> $data Finite envelope.
	 */
	public function __construct( string $code, string $message, array $data ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	/**
	 * Return the finite fixture envelope.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}
	/**
	 * Return the finite fixture envelope.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}
	/**
	 * Return the finite fixture envelope.
	 *
	 * @return array<string,mixed>
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/** Minimal native user type. */
class WP_User {
	/**
	 * Disposable fixture state.
	 *
	 * @var int
	 */
	public int $ID = 7;
}

/**
 * Return a controlled explicit principal.
 *
 * @param int $actor Explicit principal.
 * @return WP_User|false
 */
function get_userdata( int $actor ) {
	return 7 === $actor && $GLOBALS['plan_user'] ? new WP_User() : false;
}

/**
 * Require an explicit administrator capability.
 *
 * @param int    $actor Explicit principal.
 * @param string $capability Capability name.
 */
function user_can( int $actor, string $capability ): bool {
	return 7 === $actor && 'manage_options' === $capability && $GLOBALS['plan_admin'];
}

/**
 * Controlled operation helper, preserving the explicit principal and LMS denial.
 *
 * @param stdClass     $row Current item projection.
 * @param array<mixed> $params Operation parameters.
 * @param int          $actor Explicit principal.
 * @return mixed
 */
function free_library_user_can_edit_item( stdClass $row, array $params, int $actor ) {
	plan_assert( 7 === $actor && array() === $params, 'operation helper receives explicit principal' );
	++$GLOBALS['plan_authority_calls'];
	if ( is_callable( $GLOBALS['plan_authority'] ) ) {
		return ( $GLOBALS['plan_authority'] )( $row );
	}
	return ! in_array( $row->lms_mode, array( 'owned', 'ambiguous' ), true ) && $GLOBALS['plan_authority'];
}

/**
 * Reject the potentially mutating WordPress salt helper.
 *
 * @param string $scheme Salt scheme.
 * @throws RuntimeException Always, because salt repair is forbidden.
 */
function wp_salt( string $scheme ): string {
	plan_assert( 'auth' === $scheme, 'unexpected salt helper domain recorded' );
	++$GLOBALS['plan_salt_calls'];
	throw new RuntimeException( 'Unexpected salt repair helper.' );
}

/**
 * Read only the two already-persisted secret options.
 *
 * @param string $name Existing network option.
 * @param mixed  $fallback Missing-option default.
 * @return mixed
 * @throws RuntimeException For an injected read failure.
 */
function get_site_option( string $name, $fallback = false ) {
	plan_assert( in_array( $name, array( 'auth_key', 'auth_salt' ), true ) && null === $fallback, 'existing auth material read with null default' );
	$GLOBALS['plan_secret_reads'][] = $name;
	if ( $GLOBALS['plan_secret_throw'] ) {
		throw new RuntimeException( 'private secret option failure' );
	}
	return $GLOBALS['plan_secret_values'][ $name ] ?? $fallback;
}

/**
 * Fixed installation locator.
 *
 * @param string $path Home suffix.
 */
function home_url( string $path ): string {
	plan_assert( '/' === $path, 'installation root selected' );
	return 'https://private-fixture.invalid/private/';
}

/** Return a native WordPress blog identifier. */
function get_current_blog_id(): int {
	return 3;
}

/**
 * Identity translator.
 *
 * @param string $message Finite message.
 * @param string $domain Text domain.
 */
function __( string $message, string $domain ): string {
	plan_assert( in_array( $domain, array( 'free-library', 'default' ), true ), 'finite message uses admitted translation domain' );
	if ( 'put your unique phrase here' === $message && 'default' === $domain ) {
		return 'translated placeholder';
	}
	return $message;
}

/** Canonical table resolver; no migrations or readiness writes. */
class Free_Library_Database {
	/** Return the canonical database wrapper. */
	public static function instance(): self {
		return new self();
	}
	/**
	 * Resolve an admitted table.
	 *
	 * @param string $name Table key.
	 */
	public function get_table_name( string $name ): string {
		plan_assert( in_array( $name, array( 'items', 'item_versions', 'reading_progress', 'reading_annotations', 'version_tocs', 'version_toc_authors', 'youtube_caption_bindings', 'youtube_caption_sagas', 'lms_subtitle_revisions', 'lms_projection_revisions' ), true ), 'only canonical plan/inverse tables resolved' );
		return 'wp_free_library_' . $name;
	}
}

/** A native-query shaped stateful fake; it deliberately has no write methods. */
class Plan_YouTube_DB {
	/**
	 * Disposable fixture state.
	 *
	 * @var string
	 */
	public string $last_error = '';
	/**
	 * Disposable fixture state.
	 *
	 * @var mixed
	 */
	public $last_result = array();
	/**
	 * Disposable fixture state.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Whether the synthetic item schema has retired root media columns.
	 *
	 * @var bool
	 */
	public bool $root_source_columns_absent = false;
	/**
	 * Disposable fixture state.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $items = array();
	/**
	 * Disposable fixture state.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $versions = array();
	/**
	 * Disposable fixture state.
	 *
	 * @var list<string>
	 */
	public array $events = array();
	/**
	 * Disposable fixture state.
	 *
	 * @var array<string,list<mixed>>
	 */
	public array $faults = array();

	/**
	 * Swap diagnostic suppression with exact restoration.
	 *
	 * @param bool $value New suppression state.
	 */
	public function suppress_errors( bool $value ): bool {
		$old              = $this->suppressed;
		$this->suppressed = $value;
		return $old;
	}

	/**
	 * Substitute the three admitted placeholder families.
	 *
	 * @param string $sql SQL template.
	 * @param mixed  ...$args Placeholder values.
	 */
	public function prepare( string $sql, ...$args ): string {
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				static function ( array $placeholder ) use ( $arg ): string {
					return '%i' === $placeholder[0] ? '`' . str_replace( '`', '``', $arg ) . '`' : ( '%d' === $placeholder[0] ? (string) $arg : "'" . addslashes( $arg ?? '' ) . "'" );
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	/**
	 * Execute an admitted read, with faults before or after its native envelope.
	 *
	 * @param string $sql Prepared read.
	 * @return mixed
	 * @throws RuntimeException For injected failures.
	 */
	public function query( string $sql ) {
		plan_assert( str_starts_with( $sql, 'SELECT ' ), 'all SQL is read-only' );
		plan_assert( $this->suppressed && '' === $this->last_error, 'diagnostics suppressed and cleared' );
		$sql = str_replace( '`', '', $sql );
		plan_assert( ! $this->root_source_columns_absent || ! str_contains( $sql, 'FROM wp_free_library_items ' ) || ! preg_match( '/\b(?:source_type|source_value)\b/', $sql ), 'item reads do not require retired root columns' );
		preg_match( '/(?:WHERE id|WHERE item_id)=(\d+)/', $sql, $placeholder );
		$id             = (int) $placeholder[1];
		$label          = str_contains( $sql, 'SELECT v.*' ) ? 'versions' : ( str_contains( $sql, 'COUNT(*)' ) ? 'quota' : ( str_contains( $sql, 'AS text_bytes' ) ? 'lengths' : 'item' ) );
		$this->events[] = $label;
		$normal         = function () use ( $id, $label, $sql ): int {
			$rows = array();
			if ( 'lengths' === $label && isset( $this->items[ $id ] ) ) {
				$item   = $this->items[ $id ];
				$rows[] = array(
					'id'         => $item['id'],
					'text_bytes' => (string) strlen( $item['extra_data'] ?? '' ),
				);
			} elseif ( 'item' === $label && isset( $this->items[ $id ] ) ) {
				$item                      = $this->project_item( $sql, $this->items[ $id ] );
				$item['__fl_legacy_valid'] = null === $item['youtube_id'] ? null : (int) ! in_array( strtolower( trim( $item['youtube_id'], ' ' ) ), array( '', '0', 'null', 'undefined' ), true );
				$rows[]                    = $item;
			} elseif ( in_array( $label, array( 'versions', 'quota' ), true ) ) {
				$rows = array_values( array_filter( $this->versions, static fn( array $row ): bool => (string) $row['item_id'] === (string) $id ) );
				if ( 'quota' === $label ) {
					$bytes = 0;
					foreach ( $rows as $row ) {
						$bytes += strlen( $row['source_value'] ?? '' ) + strlen( $row['source_metadata'] ?? '' ) + strlen( $row['original_filename'] ?? '' );
					}
					$rows = array(
						array(
							'version_count' => (string) count( $rows ),
							'text_bytes'    => (string) $bytes,
						),
					);
				} else {
					preg_match( "/CAST\('((?:[^'\\\\]|\\\\.)*)' AS BINARY\)/", $sql, $identity );
					$legacy = stripslashes( $identity[1] );
					foreach ( $rows as &$row ) {
						$youtube              = null === $row['source_type'] ? null : (int) ( 'youtube' === strtolower( $row['source_type'] ) );
						$eligible             = $youtube && in_array( strtolower( $row['version_role'] ?? '' ), array( 'main', 'dub' ), true ) && 'ready' === strtolower( $row['readiness_status'] ) && null !== $row['source_value'] && ! in_array( strtolower( trim( $row['source_value'], ' ' ) ), array( '', '0', 'null', 'undefined' ), true );
						$row['__fl_youtube']  = $youtube;
						$row['__fl_eligible'] = (int) $eligible;
						$row['__fl_legacy']   = (int) ( $youtube && $row['source_value'] === $legacy );
						$row['__fl_chars']    = null === $row['source_value'] ? null : preg_match_all( '/./us', $row['source_value'] );
					}
					unset( $row );
					usort(
						$rows,
						static function ( array $a, array $b ): int {
							$order = null === $a['is_primary'] ? ( null === $b['is_primary'] ? 0 : 1 ) : ( null === $b['is_primary'] ? -1 : (int) $b['is_primary'] <=> (int) $a['is_primary'] );
							return 0 !== $order ? $order : (int) $a['id'] <=> (int) $b['id'];
						}
					);
					$rows = array_slice( $rows, 0, 101 );
				}
			}
			$this->last_result = array_map( static fn( array $row ): stdClass => (object) $row, $rows );
			return count( $rows );
		};
		if ( empty( $this->faults[ $label ] ) ) {
			return $normal();
		}
		$fault = array_shift( $this->faults[ $label ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'password=secret mysql://private' );
		}
		if ( 'error' === $fault ) {
			$result           = $normal();
			$this->last_error = 'private mysql://password=secret';
			return $result;
		}
		$normal();
		return $fault;
	}

	/**
	 * Model the actual selected item fields rather than returning the full row.
	 *
	 * @param string $sql Item SELECT query.
	 * @param array  $item Full synthetic row.
	 * @return array Selected stored fields, excluding the computed validity flag.
	 */
	protected function project_item( string $sql, array $item ): array {
		$selection = explode( ' FROM ', substr( $sql, 7 ), 2 )[0];
		$stored    = explode( ', (LOWER', $selection, 2 )[0];
		return array_intersect_key( $item, array_fill_keys( array_map( 'trim', explode( ',', $stored ) ), true ) );
	}
}

/**
 * Escape CLI fixture diagnostics consistently with WordPress.
 *
 * @param string $value Assertion label.
 */
function esc_html( string $value ): string {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * Fail a fixture with a useful finite label.
 *
 * @param bool   $condition Assertion result.
 * @param string $label Assertion label.
 * @throws RuntimeException When a fixture fails.
 */
function plan_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( 'FAILED: ' . $label ) );
	}
	++$GLOBALS['plan_assertions'];
}

/**
 * Construct a complete item selected-facts row.
 *
 * @param string|null $legacy Opaque legacy identity.
 * @return array<string,mixed>
 */
function plan_item( ?string $legacy = 'Opaque-ID' ): array {
	return array(
		'id'               => '1114',
		'content_revision' => '9',
		'youtube_id'       => $legacy,
		'language_code'    => 'en',
		'author_id'        => '7',
		'status'           => 'publish',
		'visibility'       => 'public',
		'lms_mode'         => null,
		'extra_data'       => '{}',
		'date_modified'    => '2026-10-02 12:00:00',
		'source_type'      => null,
		'source_value'     => null,
	);
}

/**
 * Construct a complete raw version, including untouched provider ownership.
 *
 * @param int         $id Version identifier.
 * @param string|null $value Opaque source value.
 * @param int|null    $primary Nullable primary ordering.
 * @return array<string,mixed>
 */
function plan_version( int $id = 14, ?string $value = 'Opaque-ID', ?int $primary = 1 ): array {
	return array(
		'id'                => (string) $id,
		'item_id'           => '1114',
		'author_id'         => '87',
		'source_type'       => 'youtube',
		'source_value'      => $value,
		'version_role'      => 'main',
		'readiness_status'  => 'ready',
		'is_primary'        => $primary,
		'source_version_id' => '0',
		'source_metadata'   => '{"provider":"keep-private"}',
		'original_filename' => null,
		'provider_managed'  => '1',
		'source_hash'       => 'private-provider-hash',
	);
}

/**
 * Reset all state into one bounded disposable fixture.
 *
 * @param string|null $legacy Opaque legacy value.
 */
function plan_reset( ?string $legacy = 'Opaque-ID' ): Plan_YouTube_DB {
	$GLOBALS['plan_user']            = true;
	$GLOBALS['plan_admin']           = true;
	$GLOBALS['plan_authority']       = true;
	$GLOBALS['plan_authority_calls'] = 0;
	$GLOBALS['plan_salt_calls']      = 0;
	$GLOBALS['plan_secret_reads']    = array();
	$GLOBALS['plan_secret_throw']    = false;
	$GLOBALS['plan_secret_values']   = array(
		'auth_key'  => 'private-test-key',
		'auth_salt' => 'private-test-salt',
	);
	$db                              = new Plan_YouTube_DB();
	$db->items[1114]                 = plan_item( $legacy );
	$GLOBALS['wpdb']                 = $db;
	return $db;
}

/**
 * Verify the fixed failure envelope and private diagnostics.
 *
 * @param mixed  $result Result under test.
 * @param string $label Failure context.
 */
function plan_failure( $result, string $label ): void {
	plan_assert( $result instanceof WP_Error && 'youtube_conversion_plan_failed' === $result->get_error_code(), $label );
	plan_assert( array( 'stage' ) === array_keys( $result->get_error_data() ), 'finite failure data' );
	plan_assert( ! str_contains( $result->get_error_message(), 'private' ) && ! str_contains( $result->get_error_message(), 'password' ), 'private diagnostics omitted' );
	plan_assert( false === $GLOBALS['wpdb']->suppressed, 'suppression restored' );
}

/**
 * Return a single planned record.
 *
 * @return array<string,mixed>
 */
function plan_record(): array {
	$result = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 );
	plan_assert( is_array( $result ), 'manifest created' );
	plan_assert( array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'created_at', 'items' ) === array_keys( $result ), 'exact manifest keys' );
	plan_assert( 2 === $result['schema_version'] && 'legacy_youtube' === $result['family'] && 7 === $result['actor_id'], 'manifest identity' );
	plan_assert( 1 === preg_match( '/^[a-f0-9]{64}$/D', $result['installation_binding'] ), 'binding is opaque HMAC' );
	plan_assert( 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $result['created_at'] ), 'UTC MySQL time shape' );
	$json = json_encode( $result, JSON_THROW_ON_ERROR );
	foreach ( array( 'private-test-key', 'private-test-salt', 'private-fixture', 'keep-private', 'private-provider-hash' ) as $private ) {
		plan_assert( ! str_contains( $json, $private ), 'manifest omits private facts' );
	}
	$record = $result['items'][0];
	plan_assert( 0 === $GLOBALS['plan_salt_calls'], 'salt repair helper never called' );
	plan_assert( array( 'item_id', 'state', 'action', 'reason', 'preimage', 'proposal' ) === array_keys( $record ), 'exact record keys' );
	if ( 'ready' === $record['state'] ) {
		plan_assert( array( 'youtube_id', 'content_revision', 'date_modified', 'item_proof', 'versions' ) === array_keys( $record['preimage'] ), 'exact preimage keys' );
		plan_assert( array( 'youtube_id', 'legacy_attachment_id', 'projection_attachment_id', 'create_attachment', 'content_revision' ) === array_keys( $record['proposal'] ), 'exact proposal keys' );
	} else {
		plan_assert( null === $record['preimage'] && null === $record['proposal'] && null === $record['action'], 'blocked snapshots withheld' );
	}
	return $record;
}

$GLOBALS['plan_assertions'] = 0;
$original_fixture           = hash_file( 'sha256', __DIR__ . '/reconciliation-youtube-regression.php' );
require_once __DIR__ . '/../free-library/includes/services/class-free-library-youtube-conversion-plan.php';

foreach ( array( array(), array( '1114' ), array( 1114, 1114 ), array( 0 ), array( -1 ), array( 1.0 ), array( (string) PHP_INT_MAX . '0' ), range( 1, 26 ) ) as $input ) {
	$db = plan_reset();
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( $input, 7 ), 'invalid input rejected' );
	plan_assert( array() === $db->events, 'invalid input precedes database reads' );
}
foreach ( array( 0, -1, 8 ) as $actor ) {
	$db = plan_reset();
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), $actor ), 'invalid actor refused' );
	plan_assert( array() === $db->events, 'invalid actor precedes database reads' );
}
foreach ( array( 'plan_user', 'plan_admin' ) as $authority ) {
	$db                    = plan_reset();
	$GLOBALS[ $authority ] = false;
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'missing user or admin refused' );
	plan_assert( array() === $db->events, 'actor denial precedes reads' );
}
foreach ( array( 0, 3, -1 ) as $schema ) {
	$db = plan_reset();
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7, $schema ), 'unknown schema rejected' );
	plan_assert( array() === $db->events, 'schema rejected before database reads' );
}
$db     = plan_reset();
$result = plan_record();
plan_assert( 'backfill_and_retire' === $result['action'] && true === $result['proposal']['create_attachment'] && null === $result['proposal']['youtube_id'] && null === $result['proposal']['projection_attachment_id'] && 10 === $result['proposal']['content_revision'], 'absent identity proposes default primary-one backfill' );
plan_assert( array() === $db->versions, 'planning inserts no attachment' );

foreach ( array( 99, 100 ) as $version_count ) {
	$db = plan_reset();
	for ( $n = 1; $n <= $version_count; ++$n ) {
		$db->versions[ $n ]                = plan_version( $n, 'Other-ID' );
		$db->versions[ $n ]['source_type'] = 'url';
	}
	$record = plan_record();
	if ( 99 === $version_count ) {
		plan_assert( 'ready' === $record['state'] && 'backfill_and_retire' === $record['action'], '99 versions permit one absent legacy attachment' );
		plan_assert(
			array(
				'youtube_id'               => null,
				'legacy_attachment_id'     => null,
				'projection_attachment_id' => null,
				'create_attachment'        => true,
				'content_revision'         => 10,
			) === $record['proposal'],
			'99-version backfill preserves existing proposal defaults'
		);
		plan_assert( 99 === count( $record['preimage']['versions'] ), '99-version backfill proves every existing version' );
	} else {
		plan_assert( 'review' === $record['state'] && 'conversion_version_limit' === $record['reason'], '100 versions refuse an absent legacy attachment' );
		plan_assert( null === $record['action'] && null === $record['preimage'] && null === $record['proposal'], '100-version insertion review withholds actionable proof and proposal' );
	}
	plan_assert( count( $db->versions ) === $version_count, 'capacity planning leaves existing versions untouched' );
}
foreach ( array( 'retire', 'retain' ) as $proposed_action ) {
	$db = plan_reset( 'retire' === $proposed_action ? 'Opaque-ID' : null );
	for ( $n = 1; $n <= 100; ++$n ) {
		$db->versions[ $n ]                = plan_version( $n, 'Other-ID' );
		$db->versions[ $n ]['source_type'] = 'url';
	}
	$db->versions[1] = plan_version( 1 );
	$record          = plan_record();
	plan_assert( 'ready' === $record['state'] && $proposed_action === $record['action'] && false === $record['proposal']['create_attachment'], '100 versions permit retain and project without insertion' );
	plan_assert( null === $record['proposal']['youtube_id'] && 1 === $record['proposal']['projection_attachment_id'] && ( 'retire' === $proposed_action ? 1 : null ) === $record['proposal']['legacy_attachment_id'] && ( 'retain' === $proposed_action ? 9 : 10 ) === $record['proposal']['content_revision'], '100-version existing winner preserves identity and revision behavior' );
	plan_assert( 100 === count( $record['preimage']['versions'] ) && 100 === count( $db->versions ), '100-version no-insertion plan proves every unchanged version' );
}

foreach ( array( 0, 1 ) as $extra_byte ) {
	$legacy                                = 'Ω🙂-Opaque';
	$db                                    = plan_reset( $legacy );
	$db->versions[14]                      = plan_version( 14, 'Other-ID' );
	$db->versions[14]['source_type']       = 'url';
	$db->versions[14]['original_filename'] = 'fixture.txt';
	$other_bytes                           = strlen( $db->versions[14]['source_value'] ) + strlen( $db->versions[14]['original_filename'] );
	$db->versions[14]['source_metadata']   = str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - strlen( $legacy ) - $other_bytes + $extra_byte );
	$before                                = $db->versions;
	$record                                = plan_record();
	if ( 0 === $extra_byte ) {
		plan_assert( 'ready' === $record['state'] && 'backfill_and_retire' === $record['action'] && true === $record['proposal']['create_attachment'] && null === $record['proposal']['youtube_id'] && $legacy === $record['preimage']['youtube_id'], 'exact byte-budget headroom permits absent Unicode legacy attachment' );
	} else {
		plan_assert( 'review' === $record['state'] && 'conversion_text_limit' === $record['reason'], 'one byte beyond insertion headroom requires review' );
		plan_assert( null === $record['action'] && null === $record['preimage'] && null === $record['proposal'], 'text-limit review withholds actionable proof and proposal' );
	}
	plan_assert( $before === $db->versions, 'byte-budget planning leaves source value metadata and filename untouched' );
}
foreach ( array( 'retire', 'retain' ) as $proposed_action ) {
	$db                                    = plan_reset( 'retire' === $proposed_action ? 'Opaque-ID' : null );
	$db->versions[14]                      = plan_version();
	$db->versions[14]['original_filename'] = 'fixture.txt';
	$other_bytes                           = strlen( $db->versions[14]['source_value'] ) + strlen( $db->versions[14]['original_filename'] );
	$db->versions[14]['source_metadata']   = str_repeat( 'x', Free_Library_YouTube_Conversion_Plan::MAX_VERSION_TEXT_BYTES - $other_bytes );
	$record                                = plan_record();
	plan_assert( 'ready' === $record['state'] && $proposed_action === $record['action'] && false === $record['proposal']['create_attachment'], 'exact text budget permits retain and project without insertion' );
}

foreach ( array( 'owned', 'ambiguous' ) as $lms ) {
	$db                          = plan_reset();
	$db->items[1114]['lms_mode'] = $lms;
	$result                      = plan_record();
	plan_assert( 'denied' === $result['state'] && 'item_authority_denied' === $result['reason'], 'LMS helper denial preserved' );
	plan_assert( ! in_array( 'versions', $db->events, true ) && ! in_array( 'quota', $db->events, true ), 'denial reads no versions' );
}
$db        = plan_reset();
$db->items = array();
plan_assert( 'missing' === plan_record()['state'], 'clean absent item represented' );

foreach ( array( 'item', 'count', 'bytes' ) as $quota ) {
	$db = plan_reset();
	if ( 'item' === $quota ) {
		$db->items[1114]['extra_data'] = str_repeat( 'x', 65537 );
	} elseif ( 'count' === $quota ) {
		for ( $n = 1; $n <= 101; ++$n ) {
			$db->versions[ $n ] = plan_version( $n );
		}
	} else {
		$db->versions[14]                    = plan_version();
		$db->versions[14]['source_metadata'] = str_repeat( 'x', 1048577 );
	}
	$record = plan_record();
	plan_assert( 'review' === $record['state'] && 'bounded_snapshot_required' === $record['reason'], 'snapshot quota reviewed' );
	plan_assert( ! in_array( 'versions', $db->events, true ), 'overflow never fetches versions' );
}
foreach ( array( 'auth_key', 'auth_salt' ) as $name ) {
	foreach ( array( null, '', 'put your unique phrase here', 'translated placeholder', false, 7, array() ) as $invalid ) {
		$db                                     = plan_reset();
		$GLOBALS['plan_secret_values'][ $name ] = $invalid;
		$result                                 = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 );
		plan_failure( $result, 'missing or invalid stored material refused' );
		plan_assert( 'binding' === $result->get_error_data()['stage'] && array() === $db->events && 0 === $GLOBALS['plan_salt_calls'], 'invalid existing secrets fail before catalogue reads without salt repair' );
	}
}
$db                           = plan_reset();
$GLOBALS['plan_secret_throw'] = true;
$result                       = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 );
plan_failure( $result, 'secret option failure refused' );
plan_assert( 'binding' === $result->get_error_data()['stage'] && array() === $db->events && 0 === $GLOBALS['plan_salt_calls'], 'secret read exception remains finite and read-only' );
$db               = plan_reset();
$db->versions[14] = plan_version();
$before_rotation  = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 );
foreach ( array( 'auth_key', 'auth_salt' ) as $name ) {
	$original_secret                        = $GLOBALS['plan_secret_values'][ $name ];
	$GLOBALS['plan_secret_values'][ $name ] = 'rotated-private-secret';
	$after_rotation                         = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 );
	plan_assert( $after_rotation['installation_binding'] !== $before_rotation['installation_binding'] && $after_rotation['items'][0]['preimage']['item_proof'] !== $before_rotation['items'][0]['preimage']['item_proof'] && $after_rotation['items'][0]['preimage']['versions'][0]['proof'] !== $before_rotation['items'][0]['preimage']['versions'][0]['proof'], 'either existing secret rotates every proof domain' );
	plan_assert( ! str_contains( json_encode( $after_rotation, JSON_THROW_ON_ERROR ), 'rotated-private-secret' ) && 0 === $GLOBALS['plan_salt_calls'], 'rotated material is private without salt repair' );
	$GLOBALS['plan_secret_values'][ $name ] = $original_secret;
}
$db               = plan_reset();
$db->versions[14] = plan_version();
$before           = json_encode( array( $db->items, $db->versions ), JSON_THROW_ON_ERROR );
$record           = plan_record();
plan_assert( 'retire' === $record['action'] && 10 === $record['proposal']['content_revision'] && 14 === $record['proposal']['legacy_attachment_id'] && 14 === $record['proposal']['projection_attachment_id'], 'existing eligible opaque identity retained' );
plan_assert( json_encode( array( $db->items, $db->versions ), JSON_THROW_ON_ERROR ) === $before, 'provider ownership and rows untouched' );
$proof = $record['preimage']['versions'][0]['proof'];
foreach ( array(
	'source_metadata'   => '{"lineage":"changed"}',
	'source_version_id' => '3',
	'provider_managed'  => '0',
	'author_id'         => '88',
) as $field => $value ) {
	$db->versions[14][ $field ] = $value;
	plan_assert( plan_record()['preimage']['versions'][0]['proof'] !== $proof, 'all raw version facts affect proof' );
	$db->versions[14] = plan_version();
}
foreach ( array(
	'version_role'     => 'subtitle',
	'readiness_status' => 'quarantined',
) as $field => $value ) {
	$db                         = plan_reset();
	$db->versions[14]           = plan_version();
	$db->versions[14][ $field ] = $value;
	plan_assert( 'ineligible_exact_identity' === plan_record()['reason'], 'exact ineligible identity never duplicated or resurrected' );
}
foreach ( array( null, 0, -1, 1, 2 ) as $primary ) {
	$db               = plan_reset();
	$db->versions[14] = plan_version( 14, 'Other-ID', $primary );
	$record           = plan_record();
	$new_wins         = null === $primary || $primary < 1;
	plan_assert( null === $record['proposal']['youtube_id'] && ( $new_wins ? null : 14 ) === $record['proposal']['projection_attachment_id'], 'new primary one competes using SQL ordering' );
}
$db               = plan_reset( null );
$db->versions[14] = plan_version( 14, 'Second', null );
$db->versions[12] = plan_version( 12, 'First', 0 );
$db->versions[10] = plan_version( 10, 'ZeroTie', 0 );
$record           = plan_record();
plan_assert( null === $record['proposal']['youtube_id'] && 10 === $record['proposal']['projection_attachment_id'] && array( 10, 12, 14 ) === array_column( $record['preimage']['versions'], 'id' ), 'SQL null ordering and id ties plus id-sorted proofs' );
$db               = plan_reset( 'Opaque-ID' );
$db->versions[14] = plan_version( 14, 'opaque-id', 2 );
$record           = plan_record();
plan_assert( true === $record['proposal']['create_attachment'] && null === $record['proposal']['youtube_id'] && 14 === $record['proposal']['projection_attachment_id'], 'case-distinct opaque identities remain distinct' );
foreach ( array(
	'source_type'      => 'YouTube',
	'version_role'     => 'MAIN',
	'readiness_status' => 'Ready',
) as $field => $value ) {
	$db                         = plan_reset();
	$db->versions[14]           = plan_version();
	$db->versions[14][ $field ] = $value;
	plan_assert( 'noncanonical_exact_identity' === plan_record()['reason'], 'SQL collation exact winner requires review' );
	$db->items[1114]['youtube_id'] = null;
	plan_assert( 'noncanonical_candidate' === plan_record()['reason'], 'SQL global winner requires review' );
}
foreach ( array( null, '', '0', ' NuLl ', 'undefined' ) as $invalid ) {
	$db     = plan_reset( $invalid );
	$record = plan_record();
	plan_assert( false === $record['proposal']['create_attachment'] && null === $record['proposal']['youtube_id'], 'invalid legacy value projects clean null' );
}
$db               = plan_reset( null );
$db->versions[14] = plan_version( 14, '0' );
plan_assert( 'retain' === plan_record()['action'], 'zero candidate cannot become projection' );
$db     = plan_reset( "\tundefined\t" );
$record = plan_record();
plan_assert( true === $record['proposal']['create_attachment'] && null === $record['proposal']['youtube_id'] && "\tundefined\t" === $record['preimage']['youtube_id'], 'SQL space-only trim preserves tab-surrounded opaque identity' );
$db     = plan_reset( '  Ω🙂-Opaque  ' );
$record = plan_record();
plan_assert( null === $record['proposal']['youtube_id'] && '  Ω🙂-Opaque  ' === $record['preimage']['youtube_id'], 'Unicode opaque identity is preserved byte-for-byte' );
foreach ( array( 'new', 'existing' ) as $long ) {
	$db = plan_reset( 'new' === $long ? str_repeat( '🙂', 256 ) : null );
	if ( 'existing' === $long ) {
		$db->versions[14] = plan_version( 14, str_repeat( '🙂', 256 ) );
	}
	plan_assert( 'ready' === plan_record()['state'], 'retirement has no projection character cap' );
	$historical = Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7, 1 );
	plan_assert( 'projection_too_long' === $historical['items'][0]['reason'], 'historical projection cap remains exact' );
}
$db = plan_reset( str_repeat( '🙂', 255 ) );
plan_assert( 'ready' === plan_record()['state'], '255 multibyte characters are accepted' );
$db                                  = plan_reset();
$db->items[1114]['content_revision'] = (string) PHP_INT_MAX;
plan_assert( 'revision_limit' === plan_record()['reason'], 'changed action cannot overflow revision' );
$db->items[1114]['youtube_id'] = null;
$db->versions[14]              = plan_version();
plan_assert( PHP_INT_MAX === plan_record()['proposal']['content_revision'], 'retain does not increment maximal revision' );

foreach ( array( false, -1, '1', 1.0, 'throw', 'error' ) as $fault ) {
	$db                 = plan_reset();
	$db->faults['item'] = array( $fault );
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'native query failure refused' );
}
foreach ( array( 'array-row', 'subclass', 'count', 'id', 'revision', 'missing-column', 'utf8' ) as $fault ) {
	$db                 = plan_reset();
	$db->faults['item'] = array(
		static function ( $db, $normal ) use ( $fault ) {
			$count = $normal();
			if ( 'array-row' === $fault ) {
				$db->last_result[0] = (array) $db->last_result[0];
			} elseif ( 'subclass' === $fault ) {
				$db->last_result[0] = new class() extends stdClass {};
			} elseif ( 'count' === $fault ) {
				return $count + 1;
			} elseif ( 'id' === $fault ) {
				$db->last_result[0]->id = '01114';
			} elseif ( 'revision' === $fault ) {
				$db->last_result[0]->content_revision = (string) PHP_INT_MAX . '0';
			} elseif ( 'missing-column' === $fault ) {
				unset( $db->last_result[0]->lms_mode );
			} else {
				$db->last_result[0]->extra_data = "\xff";
			}
			return $count;
		},
	);
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'malformed item envelope refused' );
}
foreach ( array( true, false, '01', 2, 1.0 ) as $invalid_flag ) {
	$db                 = plan_reset();
	$db->faults['item'] = array(
		static function ( $db, $normal ) use ( $invalid_flag ) {
				$count = $normal();
				$db->last_result[0]->__fl_legacy_valid = $invalid_flag;
				return $count;
		},
	);
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'malformed SQL legacy validity flag refused' );
}
foreach ( array( 'version_count', 'text_bytes' ) as $field ) {
	foreach ( array( null, -1, '01', 1.0, (string) PHP_INT_MAX . '0' ) as $malformed ) {
		$db                  = plan_reset();
		$db->faults['quota'] = array(
			static function ( $db, $normal ) use ( $field, $malformed ) {
						$count = $normal();
						$db->last_result[0]->{$field} = $malformed;
						return $count;
			},
		);
		plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'malformed aggregate refused' );
	}
}
foreach ( array( 'duplicate', 'foreign', 'flag', 'primary', 'lineage', 'characters' ) as $fault ) {
	$db                     = plan_reset();
	$db->versions[14]       = plan_version();
	$db->faults['versions'] = array(
		static function ( $db, $normal ) use ( $fault ) {
			$count = $normal();
			if ( 'duplicate' === $fault ) {
				$db->last_result[] = clone $db->last_result[0];
				return $count + 1;
			}
			$field = array(
				'foreign'    => 'item_id',
				'flag'       => '__fl_eligible',
				'primary'    => 'is_primary',
				'lineage'    => 'source_version_id',
				'characters' => '__fl_chars',
			)[ $fault ];
			$db->last_result[0]->{$field} = array(
				'foreign'    => '3',
				'flag'       => true,
				'primary'    => '01',
				'lineage'    => '-1',
				'characters' => '-1',
			)[ $fault ];
			return $count;
		},
	);
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'malformed version envelope refused' );
}
foreach ( array( 'item', 'metadata', 'rowset', 'source' ) as $drift ) {
	$db                    = plan_reset();
	$db->versions[14]      = plan_version();
	$db->faults['lengths'] = array(
		static fn( $db, $normal ) => $normal(),
		static function ( $db, $normal ) use ( $drift ) {
			if ( 'item' === $drift ) {
				$db->items[1114]['date_modified'] = '2026-10-03 01:00:00';
			} elseif ( 'rowset' === $drift ) {
				$db->versions[20] = plan_version( 20 );
			} else {
				$db->versions[14][ 'metadata' === $drift ? 'source_metadata' : 'source_value' ] = 'changed';
			}
			return $normal();
		},
	);
	plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'snapshot drift refused' );
}
foreach ( array( 'throw', 'revoke', 'not-exact-true' ) as $decision ) {
	$db                        = plan_reset();
	$GLOBALS['plan_authority'] = static function () use ( $decision ) {
		if ( 'throw' === $decision ) {
			throw new RuntimeException( 'private grant failure' );
		}
		return 'not-exact-true' === $decision ? 1 : $GLOBALS['plan_authority_calls'] < 2;
	};
	if ( 'not-exact-true' === $decision ) {
		plan_assert( 'denied' === plan_record()['state'], 'truthy helper decision never grants authority' );
	} else {
		plan_failure( Free_Library_YouTube_Conversion_Plan::create( array( 1114 ), 7 ), 'authority throw or revocation refused' );
	}
}
$db           = plan_reset();
$db->items[5] = array_merge( plan_item(), array( 'id' => '5' ) );
$result       = Free_Library_YouTube_Conversion_Plan::create( array( 1114, 5 ), 7 );
plan_assert( array( 5, 1114 ) === array_column( $result['items'], 'item_id' ), 'input identifiers sorted deterministically' );
plan_assert( 0 === $GLOBALS['plan_salt_calls'], 'no salt repair helper calls throughout final plan' );
plan_assert( hash_file( 'sha256', __DIR__ . '/reconciliation-youtube-regression.php' ) === $original_fixture, 'original reconciliation fixture untouched' );
$db                              = plan_reset();
$canonical_record                = plan_record();
$db->items[1114]['source_type']  = 'google_drive';
$db->items[1114]['source_value'] = str_repeat( 'obsolete-root-', 50000 );
plan_assert( plan_record() === $canonical_record, 'retired roots do not influence canonical item proofs or text quotas' );
unset( $db->items[1114]['source_type'], $db->items[1114]['source_value'] );
$db->root_source_columns_absent = true;
plan_assert( plan_record() === $canonical_record, 'planning succeeds with the physical root columns absent' );

fwrite( STDOUT, 'YouTube conversion plan regression passed: ' . $GLOBALS['plan_assertions'] . " assertions.\n" );
