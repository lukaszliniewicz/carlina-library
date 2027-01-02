<?php
// Disposable in-memory wpdb protocol fixture: failures never contact WordPress or providers.
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data; }
	public function get_error_code() {
		return $this->code; }
	public function get_error_message() {
		return $this->message; }
	public function get_error_data() {
		return $this->data; }
}
function get_option( $name, $fallback = false ) { return $fallback; }
function is_wp_error( $v ) {
	return $v instanceof WP_Error; }
function __( $v ) {
	return $v; }
function get_current_user_id() {
	return $GLOBALS['actor'] ?? 7; }
function free_library_is_editor_or_admin() {
	if ( is_callable( $GLOBALS['flp_authority_hook'] ?? null ) ) {
		return ( $GLOBALS['flp_authority_hook'] )();
	}
	return $GLOBALS['editor'] ?? false; }
function sanitize_key( $v ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) {
	return trim( (string) $v ); }
function esc_url_raw( $v ) {
	return trim( (string) $v ); }
function current_time() {
	return '2026-10-02 12:00:00'; }
function free_library_normalize_language_code( $v, $fallback = 'und' ) {
	$v = strtolower( trim( (string) $v ) );
	return preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/', $v ) ? $v : $fallback; }
class Free_Library_Local_Storage {
	public static function is_protected_reference( $v ) {
		return str_starts_with( $v, 'protected-local://' ); }
}
class Free_Library_Database {
	public static function instance() {
		return new self(); }
	public function get_table_name( $v ) {
		return 'wp_free_library_' . $v; }
}
class Free_Library_LMS_Authoring_Adapter {
	/**
	 * Return a reference-free neutral decision for this isolated save fixture.
	 *
	 * @param int[] $version_ids Exact retirement candidates.
	 * @param int[] $item_ids Exact item candidates.
	 * @return array<string,mixed> Controlled adapter envelope.
	 */
	public static function inspect_library_reference_deletion( array $version_ids, array $item_ids = array() ): array {
		unset( $version_ids, $item_ids );
		return array(
			'decision'                 => 'allow',
			'reason'                   => 'no_references',
			'library_version_ids'      => array(),
			'library_item_ids'         => array(),
			'working_media_source_ids' => array(),
			'working_media_track_ids'  => array(),
			'published_revision_ids'   => array(),
			'published_course_ids'     => array(),
			'contract_version'         => 1,
			'source'                   => 'none',
		);
	}
	public static function authorize_library_operation( $action, $actor ) {
		if ( is_callable( $GLOBALS['flp_lms_hook'] ?? null ) ) {
			return ( $GLOBALS['flp_lms_hook'] )( $action, $actor );
		}
		return $GLOBALS['lms_decision'] ?? array(
			'action'           => $action,
			'contract_version' => 1,
			'decision'         => 'deny',
			'reason'           => 'legacy_global_lms_authoring',
			'source'           => 'gateway',
		);
	}
}
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Disposable unit providers share one fixture file.
/** Controlled unit-only envelope provider; native tests use the real policy. */
class Free_Library_Policy_Service {
	/**
	 * Record exact current policy inputs and optionally inject a finite fault.
	 *
	 * @param object $item Current locked item.
	 * @return mixed Controlled policy envelope.
	 */
	public static function decide_item_content_read( object $item ): mixed {
		$GLOBALS['flp_policy_calls'][] = array( clone $item, get_current_user_id() );
		if ( is_callable( $GLOBALS['flp_policy_hook'] ?? null ) ) {
			return ( $GLOBALS['flp_policy_hook'] )( $item );
		}
		return flp_policy_envelope( $item, 'public' === $item->visibility );
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
class FL_Persistence_DB {
	public $last_error      = '';
	public $last_result     = array();
	public $insert_id       = 0;
	public $suppress_errors = false;
	public $items           = array(
		2 => array(
			'id'                => 2,
			'author_id'         => 7,
			'visibility'        => 'public',
			'access_level'      => 'public',
			'sharing_token'     => null,
			'extra_data'        => null,
			'lms_mode'          => null,
			'language_code'     => 'en',
			'is_recommendation' => 0,
		),
	);
	public $versions        = array();
	public $events          = array();
	public $faults          = array();
	public $next_id         = 100;
	/**
	 * Disposable native SQL state.
	 *
	 * @var bool
	 */
	public bool $active = false;
	/**
	 * Prepared native SQL trace, kept only in this disposable fixture.
	 *
	 * @var string[]
	 */
	public array $sql_queries = array();
	/**
	 * Atomic row preimage; native auto-increment allocation is not rolled back.
	 *
	 * @var array<mixed>
	 */
	private array $transaction_preimage = array();
	public function suppress_errors( $value = true ) {
		$old                   = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $old; }
	public function prepare( $sql, ...$args ) {
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				static function ( $m ) use ( $arg ) {
					return '%i' === $m[0] ? '`' . str_replace( '`', '``', $arg ) . '`' : ( '%d' === $m[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'" );
				},
				$sql,
				1
			);
		}
		return $sql;
	}
	private function fault( $label, $normal ) {
		$this->events[] = $label;
		if ( empty( $this->faults[ $label ] ) ) {
			return $normal();
		}
		$fault = array_shift( $this->faults[ $label ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private SQL/provider locator' );
		}
		if ( 'error' === $fault ) {
			$value            = $normal();
			$this->last_error = 'private SQL/provider locator';
			return $value; }
		return $fault;
	}
	public function get_var( $sql ) {
		if ( str_contains( $sql, 'GET_LOCK' ) ) {
			$this->events[] = 'lock';
			return 1; }
		if ( str_contains( $sql, 'RELEASE_LOCK' ) ) {
			$this->events[] = 'release';
			return 1; }
		$this->query( $sql );
		return $this->last_result[0]->id ?? null;
	}
	/**
	 * Read the native portable diagnostic or an ordinary disposable row.
	 *
	 * @param string      $sql Native query.
	 * @param string|null $output Requested result representation.
	 * @return mixed Native row or injected fault.
	 */
	public function get_row( $sql, $output = null ) {
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			flp_assert( ARRAY_A === $output, 'Portable probe requests its native diagnostic array.' );
			return $this->fault( 'probe_diagnostic', static fn() => array( 'Code' => 1305 ) );
		}
		$this->query( $sql );
		return $this->last_result[0] ?? null; }
	public function query( $sql ) {
		$this->sql_queries[] = $sql;
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return $this->fault( 'probe_save', static fn(): int => 0 );
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			return $this->fault(
				'probe_release',
				function () {
					if ( $this->active ) {
						return 0;
					}
					$this->last_error = 'missing savepoint';
					return false;
				}
			);
		}
		if ( in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$label = str_starts_with( $sql, 'START' ) ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : 'rollback' );
			return $this->fault(
				$label,
				function () use ( $label ): int {
					$this->last_result = array();
					if ( 'start' === $label ) {
						$this->transaction_preimage = array( $this->items, $this->versions );
						$this->active               = true;
					} elseif ( 'rollback' === $label ) {
						list( $this->items, $this->versions ) = $this->transaction_preimage;
						$this->active                         = false;
					} else {
						$this->active = false;
					}
					return 0;
				}
			);
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) ) {
			return $this->fault(
				'engine',
				function () use ( $sql ): int {
					preg_match( "/CAST\\('([^']+)' AS BINARY\\)/", $sql, $table );
					$this->last_result = array(
						(object) array(
							'table_name' => $table[1],
							'engine'     => 'InnoDB',
						),
					);
					return 1;
				}
			);
		}
		if ( str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, 'is_primary = CASE' ) ) {
			return $this->fault(
				'primary_update',
				function () use ( $sql ) {
					preg_match( '/CASE WHEN id = (\d+)/', $sql, $selected );
					preg_match( '/WHERE item_id = (\d+)/', $sql, $item );
					$count = 0;
					foreach ( $this->versions as $id => &$row ) {
						if ( (int) $row['item_id'] === (int) $item[1] && 'url' === $row['source_type'] && 'main' === $row['version_role'] ) {
							$desired = (int) $id === (int) $selected[1] ? 1 : 0;
							if ( (int) ( $row['is_primary'] ?? 0 ) !== $desired ) {
								$row['is_primary'] = $desired;
								++$count;
							}
						}
					}
					unset( $row );
					return $count;
				}
			);
		}
		if ( str_starts_with( $sql, 'SELECT COUNT(CASE WHEN id =' ) ) {
			return $this->fault(
				'primary_read',
				function () use ( $sql ) {
					preg_match( '/WHEN id = (\d+)/', $sql, $selected );
					preg_match( '/WHERE item_id = (\d+)/', $sql, $item );
					$chosen = 0;
					$other  = 0;
					foreach ( $this->versions as $id => $row ) {
						if ( (int) $row['item_id'] === (int) $item[1] && 'url' === $row['source_type'] && 'main' === $row['version_role'] ) {
							$chosen += (int) $id === (int) $selected[1] && 1 === (int) $row['is_primary'] ? 1 : 0;
							$other  += (int) $id !== (int) $selected[1] && 0 !== (int) ( $row['is_primary'] ?? 0 ) ? 1 : 0;
						}
					}
					$this->last_result = array(
						(object) array(
							'selected_primary' => (string) $chosen,
							'other_primary'    => (string) $other,
						),
					);
					return 1;
				}
			);
		}
		if ( str_starts_with( trim( $sql ), 'UPDATE' ) ) {
			return $this->fault(
				'retire',
				function () use ( $sql ) {
					$count = 0;
					foreach ( $this->versions as &$row ) {
						if ( $this->matches( $row, $sql ) ) {
										$row['readiness_status'] = 'quarantined';
										$row['is_primary']       = 0;
										$count++;
						}
					} unset( $row );
					return $count;
				}
			);
		}
		if ( str_starts_with( $sql, 'SELECT id,source_metadata FROM ' ) ) {
			return $this->fault(
				'retirement_candidates',
				function () use ( $sql ): int {
					$rows = array_values( array_filter( $this->versions, fn( $row ) => $this->matches( $row, $sql ) ) );
					usort( $rows, static fn( $left, $right ) => (int) $left['id'] <=> (int) $right['id'] );
					$rows              = array_slice( $rows, 0, 1001 );
					$this->last_result = array_map(
						static fn( $row ) => (object) array(
							'id'              => $row['id'],
							'source_metadata' => $row['source_metadata'],
						),
						$rows
					);
					return count( $rows );
				}
			);
		}
		$keeper = str_starts_with( $sql, 'SELECT id FROM' ) && str_contains( $sql, 'WHERE id =' ) && str_contains( $sql, "version_role = 'subtitle'" );
		$label  = $keeper ? 'keeper' : ( str_contains( $sql, 'wp_free_library_items' ) ? ( str_contains( $sql, 'LOCK IN SHARE MODE' ) ? 'owner' : 'target' ) : ( str_contains( $sql, 'id <>' ) ? 'canonical' : ( str_contains( $sql, 'source_version_id =' ) ? 'reference' : ( str_contains( $sql, 'source_type =' ) ? 'url' : 'version' ) ) ) );
		return $this->fault(
			$label,
			function () use ( $sql, $label ) {
				$rows = in_array( $label, array( 'target', 'owner' ), true ) ? $this->items : $this->versions;
				$rows = array_values( array_filter( $rows, fn( $row )=>$this->matches( $row, $sql ) ) );
				usort( $rows, fn( $a, $b )=> (int) $a['id'] <=> (int) $b['id'] );
				if ( str_contains( $sql, 'LIMIT 1' ) ) {
					$rows = array_slice( $rows, 0, 1 );
				}
				$this->last_result = array_map( fn( $row )=> (object) $row, $rows );
				return count( $rows );
			}
		);
	}
	private function matches( $row, $sql ) {
		$sql = substr( $sql, strpos( $sql, 'WHERE' ) );
		if ( preg_match( '/\bid IN \(([0-9,]+)\)/', $sql, $ids ) && ! in_array( (int) $row['id'], array_map( 'intval', explode( ',', $ids[1] ) ), true ) ) {
			return false;
		}
		preg_match_all( '/\b(id|item_id|source_version_id|source_type|source_value|version_role|language_code|timeline_group|readiness_status)\s*(=|<>)\s*(\d+|\'(?:\\\\.|[^\'])*\')/', $sql, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$value = $match[3][0] === "'" ? stripslashes( substr( $match[3], 1, -1 ) ) : (int) $match[3];
			$same  = isset( $row[ $match[1] ] ) && (string) $row[ $match[1] ] === (string) $value;
			if ( ( '=' === $match[2] && ! $same ) || ( '<>' === $match[2] && $same ) ) {
				return false;
			}
		}
		return true;
	}
	/** Records of files made by machine, as rows. */
	public array $editions = array();
	/** Other files of the recordings that are asked for. */
	public $parts = array();
	public function get_col( $sql ) {
		flp_assert( str_contains( $sql, 'recording_parts' ), 'Only the files of recordings are read as a column.' );
		return $this->parts;
	}
	public function get_results( $sql, $output = null ) {
		flp_assert( str_contains( $sql, 'derived_editions' ) && ARRAY_A === $output, 'Only the records of editions are read as a list.' );
		preg_match( '/version_id IN \(([0-9, ]+)\)/', $sql, $ids );
		$ids = array_map( 'intval', explode( ',', $ids[1] ?? '' ) );
		return $this->fault( 'editions', fn(): array => array_values( array_filter( $this->editions, static fn( $row ) => in_array( (int) $row['version_id'], $ids, true ) ) ) );
	}
	public function update( $table, $data, $where ) {
		return $this->fault(
			'update',
			function () use ( $data, $where ) {
				$id = $where['id'];
				if ( ! isset( $this->versions[ $id ] ) ) {
					return 0;
				} $changed = false;
				foreach ( $data as $key => $value ) {
					if ( ! array_key_exists( $key, $this->versions[ $id ] ) || $this->versions[ $id ][ $key ] !== $value ) {
									$changed = true;
					}
				} $this->versions[ $id ] = array_merge( $this->versions[ $id ], $data );
				return $changed ? 1 : 0;
			}
		); }
	public function insert( $table, $data ) {
		return $this->fault(
			'insert',
			function () use ( $data ) {
				$this->insert_id                    = $this->next_id++;
				$this->versions[ $this->insert_id ] = flp_row( array_merge( array( 'id' => $this->insert_id ), $data ) );
				return 1;
			}
		); }
}
/** The item's statement of rights, as the media service asks for it. */
final class Free_Library_Bibliography_Service {
	public static function rights_cover( $version, $raw ) {
		$records = Free_Library_Derived_Editions::of_files( array( $version ) );
		return null === $records ? null : ( ! $records || isset( json_decode( (string) $raw, true )['rights'] ) );
	}
}
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
$service = ( new ReflectionClass( 'Free_Library_Media_Service' ) )->newInstanceWithoutConstructor();
function flp_row( $extra = array() ) {
	return array_merge(
		array(
			'id'                  => 7,
			'item_id'             => 2,
			'author_id'           => 7,
			'file_type'           => 'application/pdf',
			'source_type'         => 'local_file',
			'source_value'        => 'protected-local://a.pdf',
			'is_encrypted'        => 0,
			'original_filename'   => 'a.pdf',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => null,
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => 'known',
		),
		$extra
	); }
/**
 * Build the complete current item policy input.
 *
 * @param int                 $id Item identifier.
 * @param array<string,mixed> $extra Current facts.
 * @return array<string,mixed> Controlled item row.
 */
function flp_item( int $id, array $extra = array() ): array {
	return array_merge( ( new FL_Persistence_DB() )->items[2], array( 'id' => $id ), $extra );
}
/**
 * Build the unit envelope independently of editor or global claim eligibility.
 *
 * @param object $item Current item.
 * @param bool   $allowed Exact controlled content grant.
 * @return array<string,mixed> Controlled canonical-shaped envelope.
 */
function flp_policy_envelope( object $item, bool $allowed = true ): array {
	return array(
		'schema_version' => 1,
		'allowed'        => $allowed,
		'operation'      => 'content.read',
		'subject'        => array(
			'kind' => 'item',
			'id'   => (int) $item->id,
		),
		'principal'      => array( 'kind' => 'wp_user' ),
		'authority'      => 'canonical_policy_service.item_access',
	);
}
function flp_assert( $condition, $message ) {
	$GLOBALS['flp_checks'] = ( $GLOBALS['flp_checks'] ?? 0 ) + 1;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: $message\n" );
		exit( 1 ); } }
function flp_reset( $row = true ) {
	$GLOBALS['editor']           = false;
	$GLOBALS['actor']            = 7;
	$GLOBALS['flp_policy_calls'] = array();
	unset( $GLOBALS['lms_decision'], $GLOBALS['flp_authority_hook'], $GLOBALS['flp_lms_hook'], $GLOBALS['flp_policy_hook'] );
	$GLOBALS['wpdb'] = new FL_Persistence_DB();
	if ( $row ) {
		$GLOBALS['wpdb']->versions[7] = flp_row();
	} return $GLOBALS['wpdb']; }
function flp_error( $result, $code = 'media_version_save_failed' ) {
	flp_assert( is_wp_error( $result ) && $code === $result->get_error_code(), "Expected $code, got " . ( is_wp_error( $result ) ? $result->get_error_code() : var_export( $result, true ) ) );
	if ( 'media_version_save_failed' === $code ) {
		flp_assert(
			array(
				'status'  => 500,
				'item_id' => 2,
			) === $result->get_error_data(),
			'Generic failure has sanitized item receipt.'
		);
	} flp_assert( ! str_contains( $result->get_error_message(), 'locator' ), 'No diagnostic locator escapes.' ); }
/**
 * Assert exact finite version admission error data.
 *
 * @param mixed  $result Result from the service.
 * @param string $code Expected finite error code.
 * @param string $field_path Expected finite field path.
 * @return void
 */
function flp_version_input_error( $result, $code, $field_path ) {
	flp_assert( is_wp_error( $result ) && $code === $result->get_error_code(), 'Version admission returns its finite error code.' );
	flp_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Version admission returns its exact finite path.'
	);
}
// Malformed record containers must fail before even a storage-lock query.
foreach ( array(
	array( 'opaque root', 'versions' ),
	array( 17, 'versions' ),
	array( false, 'versions' ),
	array( (object) array( 'id' => 7 ), 'versions' ),
	array( array( null ), 'versions.0' ),
	array( array( (object) array( 'id' => 7 ) ), 'versions.0' ),
	array(
		array(
			array(
				'id'            => 7,
				'variant_label' => 'Must remain unchanged',
			),
			'opaque member',
		),
		'versions.1',
	),
) as list( $versions, $field_path ) ) {
	$db     = flp_reset();
	$before = $db->versions;
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The fixture fails on admission warnings and always restores its handler.
	set_error_handler(
		static function () {
			throw new RuntimeException( 'Malformed version admission emitted a warning.' );
		}
	);
	try {
		$result = $service->save_versions( 2, $versions );
	} finally {
		restore_error_handler();
	}
	flp_version_input_error( $result, 'rest_invalid_versions', $field_path );
	flp_assert( 'Provide media versions as an array of records.' === $result->get_error_message(), 'Shape refusal never echoes the supplied value.' );
	flp_assert( $before === $db->versions && array() === $db->events && array() === $db->sql_queries, 'Shape refusal precedes every database or lock operation, including an earlier valid member.' );
}
foreach ( array( null, array() ) as $empty_versions ) {
	$db = flp_reset();
	flp_assert( true === $service->save_versions( 2, $empty_versions ), 'Null omission and an explicit empty upsert list remain valid.' );
	flp_assert( ! array_intersect( array( 'update', 'insert' ), $db->events ), 'An empty upsert list does not alter existing media.' );
}

// Required database failures also retain their exact finite errors.

$db                   = flp_reset();
$db->faults['update'] = array( false );
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
$db = flp_reset( false );
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_version_not_found' );

$branches = array(
	'claim'            => array( array( 'id' => 7 ) ),
	'reference_insert' => array( array( 'id' => 7 ) ),
	'reference_update' => array( array( 'id' => 7 ) ),
	'url_insert'       => array(
		array(
			'source_type'  => 'url',
			'source_value' => 'https://example.test/a',
		),
	),
	'url_update'       => array(
		array(
			'source_type'  => 'url',
			'source_value' => 'https://example.test/a',
		),
	),
	'youtube_insert'   => array(
		array(
			'source_type'  => 'youtube',
			'source_value' => 'abcdefghi',
		),
	),
	'youtube_update'   => array(
		array(
			'source_type'  => 'youtube',
			'source_value' => 'abcdefghi',
		),
	),
);
function flp_branch( $branch ) {
	$db = flp_reset();
	if ( str_starts_with( $branch, 'reference' ) ) {
		$GLOBALS['editor']          = true;
		$db->versions[7]['item_id'] = 1;
		$db->items[1]               = flp_item( 1 );
		if ( str_ends_with( $branch, 'update' ) ) {
			$db->versions[8] = flp_row(
				array(
					'id'                => 8,
					'source_version_id' => 7,
				)
			);
		}
	}
	if ( str_starts_with( $branch, 'url' ) || str_starts_with( $branch, 'youtube' ) ) {
		$db->versions = array();
		if ( str_ends_with( $branch, 'update' ) ) {
			$db->versions[7] = flp_row(
				array(
					'source_type'  => str_starts_with( $branch, 'youtube' ) ? 'youtube' : 'url',
					'source_value' => str_starts_with( $branch, 'youtube' ) ? 'abcdefghi' : 'https://example.test/a',
				)
			);
		}
	}
	return $db;
}
function flp_normal( $db, $normal ) {
	return $normal(); }
foreach ( $branches as $branch => $input ) {
	$db       = flp_branch( $branch );
	$original = $db->versions[7] ?? null;
	flp_assert( true === $service->save_versions( 2, $input ), "$branch succeeds with proven persistence." );
	if ( str_starts_with( $branch, 'reference' ) ) {
		flp_assert( $original === $db->versions[7], "$branch preserves the source owner and provider fields." );
	}
	flp_assert( 'release' === end( $db->events ), "$branch releases storage lock." );
	// An editor sends back the record that the edit read showed.
	$db                   = flp_branch( $branch );
	$sent_back            = $input;
	$sent_back[0]['origin'] = array( 'route' => 'upload', 'name' => 'scan.pdf' );
	flp_assert( true === $service->save_versions( 2, $sent_back ) && array() === array_filter( $db->versions, static fn( $row ): bool => array_key_exists( 'origin', (array) $row ) ), "$branch neither fails on a record sent back nor stores it." );
	$write = str_ends_with( $branch, 'insert' ) ? 'insert' : 'update';
	$error = str_starts_with( $branch, 'reference' ) ? 'media_reference_save_failed' : 'media_version_save_failed';
	foreach ( array( false, 'error', 'throw', true, '1', 2, -1, null ) as $fault ) {
		$db                   = flp_branch( $branch );
		$db->faults[ $write ] = array( $fault );
		$db->suppress_errors  = true;
		flp_error( $service->save_versions( 2, $input ), $error );
		flp_assert( true === $db->suppress_errors, "$branch restores preexisting suppression on rejected write." );
		flp_assert( 'release' === end( $db->events ), "$branch releases lock after rejected write." );
	}
	if ( 'update' === $write ) {
		// First success establishes all intended fields; exact no-op count zero is success.
		$db = flp_branch( $branch );
		flp_assert( true === $service->save_versions( 2, $input ), "$branch establishes intended fields." );
		flp_assert( true === $service->save_versions( 2, $input ), "$branch accepts clean unchanged zero update." );
		$db                          = flp_branch( $branch );
		$db->faults['update']        = array( 0 );
		$changed                     = $input;
		$changed[0]['variant_label'] = 'must persist';
		flp_error( $service->save_versions( 2, $changed ), $error );
	} else {
		foreach ( array(
			0,
			static function ( $db, $normal ) {
						return 1;
			},
			static function ( $db, $normal ) {
							$db->insert_id = -1;
							return 1;
			},
			static function ( $db, $normal ) {
							$db->insert_id = '0100';
							return 1;},
		) as $fault ) {
			$db                   = flp_branch( $branch );
			$db->insert_id        = 88;
			$db->faults['insert'] = array( $fault );
			flp_error( $service->save_versions( 2, $input ), $error );
		}
	}
	// A reported successful write that drops a field fails exact readback.
	$db                   = flp_branch( $branch );
	$db->faults[ $write ] = array(
		static function ( $db, $normal ) {
			$result = $normal();
			foreach ( $db->versions as &$row ) {
				if ( 2 === (int) $row['item_id'] ) {
					$row['variant_label'] = 'wrong';
				}
			}unset( $row );
			return $result;
		},
	);
	flp_error( $service->save_versions( 2, $input ), $error );
}

foreach (
	array(
		array(
			'payload' => array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.test/valid-before-invalid',
				),
				array(
					'language' => 'de',
				),
			),
			'code'    => 'rest_legacy_version_language_input',
			'path'    => 'versions.1.language',
		),
		array(
			'payload' => array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.test/valid-before-invalid',
				),
				array(
					'version_role' => 'translation',
				),
			),
			'code'    => 'rest_invalid_version_role',
			'path'    => 'versions.1.version_role',
		),
	) as $case
) {
	$db     = flp_reset();
	$before = $db->versions;
	flp_version_input_error( $service->save_versions( 2, $case['payload'] ), $case['code'], $case['path'] );
	flp_assert( array() === $db->events, 'Whole-list version admission refuses before a storage lock or database read.' );
	flp_assert( $before === $db->versions && array() === $GLOBALS['flp_policy_calls'], 'Invalid later entry causes no earlier write or policy/provider work.' );
}

// wpdb never returns WP_Error: malformed adapters cannot forward diagnostic envelopes.
$db                   = flp_reset();
$db->faults['target'] = array(
	new WP_Error(
		'raw_database_diagnostic',
		'private SQL/provider locator',
		array(
			'status'           => 418,
			'provider_locator' => 'private',
		)
	),
);
$result               = $service->save_versions( 2, array( array( 'id' => 7 ) ) );
flp_error( $result );
flp_assert( 'The media version could not be saved.' === $result->get_error_message(), 'Required read replaces raw diagnostic message with finite message.' );
$db                   = flp_branch( 'reference_insert' );
$db->faults['insert'] = array(
	new WP_Error(
		'raw_database_diagnostic',
		'private SQL/provider locator',
		array(
			'status'           => 418,
			'provider_locator' => 'private',
		)
	),
);
$result               = $service->save_versions( 2, $branches['reference_insert'] );
flp_error( $result, 'media_reference_save_failed' );
flp_assert( array( 'status' => 500 ) === $result->get_error_data() && 'The linked media reference could not be saved.' === $result->get_error_message(), 'Required reference write replaces raw diagnostic code, status, message and data.' );

// Every required read rejects false, dirty, throwing and malformed protocol results.
foreach ( array( 'target', 'version', 'reference', 'owner', 'url' ) as $read ) {
	$branch       = in_array( $read, array( 'reference', 'owner' ), true ) ? 'reference_insert' : ( 'url' === $read ? 'url_insert' : 'claim' );
	$read_failure = in_array( $read, array( 'reference', 'owner' ), true ) ? 'media_reference_save_failed' : 'media_version_save_failed';
	foreach ( array(
		false,
		'error',
		'throw',
		true,
		'0',
		-1,
		2,
		null,
		static function ( $db, $normal ) {
			$db->last_result = array();
			return 1;},
		static function ( $db, $normal ) {
			$db->last_result = array( array( 'id' => 7 ) );
			return 1;},
		static function ( $db, $normal ) {
			$db->last_result = array( (object) array( 'id' => 7 ) );
			return 0;},
		static function ( $db, $normal ) {
			$normal();
			if ( $db->last_result ) {
				$db->last_result[0]->id = '07';
			} else {
				$db->last_result = array( (object) flp_row( array( 'id' => '07' ) ) );
			}
			return 1;},
	) as $fault ) {
		$db                  = flp_branch( $branch );
		$db->faults[ $read ] = array( $fault );
		flp_error( $service->save_versions( 2, $branches[ $branch ] ), $read_failure );
		flp_assert( ! in_array( 'update', $db->events, true ) && ! in_array( 'insert', $db->events, true ), "$read failure cannot become absence and write." );
		flp_assert( 'release' === end( $db->events ), "$read failure releases lock." );
	}
}
$db        = flp_reset();
$db->items = array();
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'rest_item_not_found' );
foreach ( array( 'id', 'item_id', 'author_id' ) as $field ) {
	foreach ( array( -1, '01', 'x', false, null ) as $invalid ) {
		$db                    = flp_reset();
		$db->faults['version'] = array(
			static function ( $db, $normal ) use ( $field, $invalid ) {
				$normal();
				$db->last_result[0]->$field = $invalid;
				return 1;
			},
		);
		flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
	}
}
$db                    = flp_reset();
$db->faults['version'] = array(
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->id = 8;
		return 1;
	},
);
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
$db                           = flp_reset();
$db->versions[7]['author_id'] = '0';
$db->versions[7]['id']        = '7';
$db->versions[7]['item_id']   = '2';
foreach ( array( 'original_filename', 'language_code', 'variant_label', 'source_version_id', 'source_metadata', 'source_hash' ) as $field ) {
	$db->versions[7][ $field ] = null;
}
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Legacy zero author and nullable metadata remain schema-valid.' );
flp_assert( null === $db->versions[7]['language_code'], 'An omitted language retains the existing NULL inheritance value.' );

// LIB-R-401: a partial update by id keeps every omitted track field.
$db                               = flp_reset();
$db->versions[7]['version_role']   = 'translation';
$db->versions[7]['timeline_group'] = 'dub';
$db->versions[7]['variant_label']  = 'English dub';
$db->versions[7]['is_primary']     = 1;
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'A partial version update by id remains valid.' );
flp_assert(
	'translation' === $db->versions[7]['version_role']
		&& 'dub' === $db->versions[7]['timeline_group']
		&& 'English dub' === $db->versions[7]['variant_label']
		&& 1 === (int) $db->versions[7]['is_primary'],
	'Omitted version role, timeline group, variant label and primary flag retain the locked row values.'
);

$same_item_language_cases = array(
	array(
		'name'     => 'null omitted',
		'stored'   => null,
		'payload'  => array( 'id' => 7 ),
		'expected' => null,
	),
	array(
		'name'     => 'null canonical null',
		'stored'   => null,
		'payload'  => array(
			'id'            => 7,
			'language_code' => null,
		),
		'expected' => null,
	),
	array(
		'name'     => 'de omitted',
		'stored'   => 'de',
		'payload'  => array( 'id' => 7 ),
		'expected' => 'de',
	),
	array(
		'name'     => 'en canonical null',
		'stored'   => 'en',
		'payload'  => array(
			'id'            => 7,
			'language_code' => null,
		),
		'expected' => null,
	),
	array(
		'name'     => 'explicit DE',
		'stored'   => null,
		'payload'  => array(
			'id'            => 7,
			'language_code' => 'DE',
		),
		'expected' => 'de',
	),
);
foreach ( $same_item_language_cases as $case ) {
	$db                               = flp_reset();
	$db->items[2]['language_code']    = 'fr';
	$db->versions[7]['language_code'] = $case['stored'];
	$before                           = $db->versions[7];
	flp_assert( true === $service->save_versions( 2, array( $case['payload'] ) ), 'Same-item language case saves: ' . $case['name'] . '.' );
	flp_assert( $case['expected'] === $db->versions[7]['language_code'], 'Same-item language case persists exact value: ' . $case['name'] . '.' );
	foreach ( array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'readiness_status', 'version_role' ) as $field ) {
		flp_assert( $before[ $field ] === $db->versions[7][ $field ], 'Same-item language case retains ' . $field . ': ' . $case['name'] . '.' );
	}
}

foreach (
	array(
		array(
			'name'    => 'legacy DE',
			'payload' => array(
				'id'       => 7,
				'language' => 'DE',
			),
		),
		array(
			'name'    => 'canonical NULL with legacy DE',
			'payload' => array(
				'id'            => 7,
				'language_code' => null,
				'language'      => 'DE',
			),
		),
	) as $case
) {
	$db                               = flp_reset();
	$db->versions[7]['language_code'] = 'en';
	$before                           = $db->versions[7];
	flp_version_input_error(
		$service->save_versions( 2, array( $case['payload'] ) ),
		'rest_legacy_version_language_input',
		'versions.0.language'
	);
	flp_assert( $before === $db->versions[7] && array() === $db->events, 'Same-item legacy version language is rejected without a write or lock: ' . $case['name'] . '.' );
}

$db                               = flp_reset();
$db->items[2]['language_code']    = 'fr';
$db->versions[7]['item_id']       = 0;
$db->versions[7]['language_code'] = null;
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Staged NULL-language claim retains the target-language fallback.' );
flp_assert( 2 === $db->versions[7]['item_id'] && 'fr' === $db->versions[7]['language_code'], 'Staged NULL-language claim attaches with the target language.' );

foreach ( array(
	array(
		'payload'  => array( 'id' => 7 ),
		'expected' => 'de',
	),
	array(
		'payload'  => array(
			'id'            => 7,
			'language_code' => null,
		),
		'expected' => 'fr',
	),
) as $case ) {
	$db                               = flp_reference_db();
	$db->items[2]['language_code']    = 'fr';
	$db->versions[7]['language_code'] = 'de';
	$source_before                    = $db->versions[7];
	flp_assert( true === $service->save_versions( 2, array( $case['payload'] ) ), 'Foreign source reference language control saves.' );
	flp_assert( $case['expected'] === $db->versions[100]['language_code'], 'Foreign source reference retains its existing fallback rules.' );
	flp_assert( $source_before === $db->versions[7], 'Foreign source version remains unchanged.' );
}

$db                            = flp_reset( false );
$db->items[2]['language_code'] = 'fr';
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'source_type'   => 'url',
				'source_value'  => 'https://example.test/new-language-null',
				'language_code' => null,
			),
		)
	),
	'New URL NULL-language input retains the target-language fallback.'
);
flp_assert( 'fr' === $db->versions[100]['language_code'], 'New URL NULL-language input stores the target language.' );

foreach ( array( 'draft', 'superseded' ) as $readiness ) {
	$db                                  = flp_reset();
	$db->versions[7]['readiness_status'] = $readiness;
	$before                              = $db->versions[7];
	flp_assert(
		true === $service->save_versions(
			2,
			array(
				array(
					'id'               => 7,
					'readiness_status' => 'ready',
				),
			)
		),
		'An owned ' . $readiness . ' row can be retained during an ordinary save.'
	);
	flp_assert( $readiness === $db->versions[7]['readiness_status'], 'Ordinary save preserves server-managed ' . $readiness . ' state despite a client ready assertion.' );
	foreach ( array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'version_role' ) as $field ) {
		flp_assert( $before[ $field ] === $db->versions[7][ $field ], 'Retained ' . $readiness . ' row preserves ' . $field . '.' );
	}
}
// Current lookup envelopes must be checked before any ID is used to update.
foreach ( array(
	array( 'claim', 'target', 'id', 99, 'media_version_save_failed' ),
	array( 'url_update', 'url', 'item_id', 99, 'media_version_save_failed' ),
	array( 'url_update', 'url', 'source_value', 'different', 'media_version_save_failed' ),
	array( 'url_update', 'url', 'version_role', 'dub', 'media_version_save_failed' ),
	array( 'reference_update', 'reference', 'item_id', 99, 'media_reference_save_failed' ),
	array( 'reference_update', 'reference', 'source_version_id', 99, 'media_reference_save_failed' ),
	array( 'reference_update', 'reference', 'language_code', 'de', 'media_reference_save_failed' ),
	array( 'reference_update', 'reference', 'timeline_group', 'dub', 'media_reference_save_failed' ),
) as [ $branch, $read, $field, $value, $error ] ) {
	$db                  = flp_branch( $branch );
	$db->faults[ $read ] = array(
		static function ( $db, $normal ) use ( $field, $value ) {
					$normal();
					$db->last_result[0]->$field = $value;
					return 1;
		},
	);
	flp_error( $service->save_versions( 2, $branches[ $branch ] ), $error );
	flp_assert( ! in_array( 'update', $db->events, true ) && ! in_array( 'insert', $db->events, true ), 'Wrong current lookup identity fails before writing.' );
}
// Native wpdb strings for intended integer fields are also exact integer proof.
$db                    = flp_reset();
$db->faults['version'] = array(
	'flp_normal',
	static function ( $db, $normal ) {
		$r = $normal();
		foreach ( array( 'id', 'item_id', 'author_id', 'is_primary', 'provider_managed', 'playback_compatible' ) as $field ) {
			$db->last_result[0]->$field = (string) $db->last_result[0]->$field;
		}return $r;
	},
);
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Canonical digit-string readback equals intended integers.' );
foreach ( array(
	false,
	'error',
	'throw',
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->item_id = 99;
		return 1;
	},
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->id = 99;
		return 1;
	},
	static function ( $db, $normal ) {
		$db->last_result = array();
		return 0;},
) as $fault ) {
	$db                    = flp_reset();
	$db->faults['version'] = array( 'flp_normal', $fault );
	flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
}
$db             = flp_reset();
$db->last_error = 'old diagnostic';
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ) && false === $db->suppress_errors, 'Fresh diagnostics and original false suppression restore.' );

foreach ( array( false, 'error', 'throw', true, 2 ) as $fault ) {
	$db                    = flp_reset();
	$db->faults['version'] = array( $fault );
	flp_error( $service->assert_private_version_claims_safe( 2, array( array( 'id' => 7 ) ) ) ); }
$db = flp_reset( false );
flp_error( $service->assert_private_version_claims_safe( 2, array( array( 'id' => 7 ) ) ), 'media_version_not_found' );
foreach ( array(
	'trashed'        => 'media_version_trashed',
	'pending_delete' => 'media_version_deletion_pending',
) as $readiness => $error ) {
	$db                                  = flp_reset();
	$db->versions[7]['readiness_status'] = $readiness;
	flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), $error );
	flp_error( $service->assert_private_version_claims_safe( 2, array( array( 'id' => 7 ) ) ), $error );
}
$db                           = flp_reset();
$db->versions[7]['item_id']   = 0;
$db->versions[7]['author_id'] = 8;
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'rest_forbidden_staged_version' );
$db                         = flp_reset();
$db->versions[7]['item_id'] = 3;
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'rest_forbidden_version_reference' );
$db                           = flp_reset();
$db->versions[7]['item_id']   = 0;
$db->versions[7]['author_id'] = 8;
$GLOBALS['lms_decision']      = array(
	'action'           => 'lms_staged_media_claim',
	'contract_version' => 1,
	'decision'         => 'allow',
	'reason'           => 'legacy_global_lms_authoring',
	'source'           => 'gateway',
);
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Exact finite LMS allow retains staged override.' );
$db                              = flp_reset();
$db->items[2]['visibility']      = 'private';
$db->versions[7]['source_value'] = 'public.pdf';
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'free_library_private_storage_transition_required' );
flp_error( $service->assert_private_version_claims_safe( 2, array( array( 'id' => 7 ) ) ), 'free_library_private_storage_transition_required' );
$db                         = flp_reset();
$db->versions[7]['item_id'] = 0;
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'id'                  => 7,
				'readiness_status'    => 'failed',
				'provider_managed'    => 1,
				'playback_compatible' => 1,
			),
		)
	),
	'Client flags cannot change server facts.'
);
flp_assert( 'ready' === $db->versions[7]['readiness_status'] && 0 === $db->versions[7]['provider_managed'] && 0 === $db->versions[7]['playback_compatible'], 'Server-managed readiness/provider flags retained.' );
$db                            = flp_reset();
$db->items[2]['language_code'] = 'PL';

$before = $db->versions[7];
flp_version_input_error(
	$service->save_versions(
		2,
		array(
			array(
				'id'             => 7,
				'language'       => 'DE',
				'version_role'   => 'translation',
				'timeline_group' => 'DUB',
			),
		)
	),
	'rest_legacy_version_language_input',
	'versions.0.language'
);
flp_assert( $before === $db->versions[7] && array() === $db->events, 'Combined legacy language/role aliases are refused before the existing row or lock changes.' );
$db = flp_reset();
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'source_type'  => 'url',
				'source_value' => '',
			),
			array(
				'source_type'  => 'youtube',
				'source_value' => 'bad!',
			),
		)
	),
	'Invalid empty URL/YouTube payloads remain skipped.'
);
flp_assert( ! in_array( 'url', $db->events, true ) && ! in_array( 'insert', $db->events, true ), 'Skipped input performs no dedup or write.' );
$db = flp_branch( 'url_update' );
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'source_type'    => 'url',
				'source_value'   => 'https://example.test/a',
				'language_code'  => 'DE',
				'timeline_group' => 'dub',
			),
		)
	),
	'URL dedup still ignores language/timeline.'
);
flp_assert( 1 === count( $db->versions ) && 'de' === $db->versions[7]['language_code'], 'Existing exact URL dedup row is updated.' );

function flp_subtitle_db() {
	$db              = flp_reset();
	$db->versions[7] = flp_row(
		array(
			'file_type'         => 'text/vtt',
			'original_filename' => 'a.vtt',
			'version_role'      => 'subtitle',
		)
	);
	$db->versions[8] = flp_row(
		array(
			'id'                => 8,
			'file_type'         => 'text/vtt',
			'original_filename' => 'old.vtt',
			'version_role'      => 'subtitle',
		)
	);
	return $db; }
$db = flp_subtitle_db();
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'id'           => 7,
				'version_role' => 'subtitle',
			),
		)
	),
	'Canonical subtitle success requires proven retirement.'
);
flp_assert( 'ready' === $db->versions[7]['readiness_status'] && 'quarantined' === $db->versions[8]['readiness_status'], 'Other canonical subtitle retires after keep row write.' );
foreach ( array( false, 'error', 'throw', true, '1', -1, 0 ) as $fault ) {
	$db                   = flp_subtitle_db();
	$db->faults['retire'] = array( $fault );
	flp_error(
		$service->save_versions(
			2,
			array(
				array(
					'id'            => 7,
					'version_role'  => 'subtitle',
					'variant_label' => 'kept',
				),
			)
		)
	);
	flp_assert( 'kept' === $db->versions[7]['variant_label'], 'Retirement failure does not falsely promise rollback of proven keep write.' );
	flp_assert( 'release' === end( $db->events ), 'Retirement failure releases lock.' );
}
foreach ( array(
	false,
	'error',
	'throw',
	true,
	static function ( $db, $normal ) {
		$db->last_result = array();
		return 1;},
) as $fault ) {
	$db                      = flp_subtitle_db();
	$db->faults['canonical'] = array( $fault );
	flp_error(
		$service->save_versions(
			2,
			array(
				array(
					'id'           => 7,
					'version_role' => 'subtitle',
				),
			)
		)
	);
}
$db                   = flp_reset();
$db->versions[8]      = flp_row( array( 'id' => 8 ) );
$db->faults['update'] = array( 'flp_normal', false );
flp_error(
	$service->save_versions(
		2,
		array(
			array(
				'id'            => 7,
				'variant_label' => 'completed',
			),
			array(
				'id'            => 8,
				'variant_label' => 'failed',
			),
		)
	)
);
flp_assert( 'completed' === $db->versions[7]['variant_label'] && '' === $db->versions[8]['variant_label'], 'Partial batches retain earlier verified rows and surface later failure.' );
class FL_Persistence_Drive {
	public $moves = array();
	public function move_file( $source, $folder ) {
		$this->moves[] = array( $source, $folder );}
}
$db                             = flp_reset();
$db->versions[7]['source_type'] = 'google_drive';
$drive                          = new FL_Persistence_Drive();
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ) && 1 === count( $drive->moves ), 'Provider move still follows successful persistence.' );
$db                             = flp_reset();
$db->versions[7]['source_type'] = 'google_drive';
$db->faults['update']           = array( false );
$drive                          = new FL_Persistence_Drive();
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ) );
flp_assert( array() === $drive->moves, 'Rejected persistence cannot trigger provider move.' );
$db                                 = flp_reset();
$db->versions[7]['source_type']     = 'google_drive';
$db->versions[7]['source_metadata'] = '{"library_private":true}';
$drive                              = new FL_Persistence_Drive();
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ) && array() === $drive->moves, 'A private file is not moved to the folder of the item, which may be shared.' );
// Native wpdb rows are plain stdClass envelopes, not opaque private objects.
$db                   = flp_reset();
$db->faults['target'] = array(
	static function ( $db, $normal ) {
		$db->last_result = array(
			new class() { private $id = 2;
			},
		);
		return 1;
	},
);
flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
flp_assert( ! in_array( 'update', $db->events, true ), 'Opaque row objects cannot reach mutation.' );

/**
 * Build a foreign attached direct or one-hop alias source.
 *
 * @param bool $alias Include a distinct canonical predecessor.
 * @return FL_Persistence_DB Disposable database.
 */
function flp_reference_db( bool $alias = false ): FL_Persistence_DB {
	$db = flp_branch( 'reference_insert' );
	if ( $alias ) {
		$db->items[3]                         = flp_item( 3 );
		$db->versions[7]['source_version_id'] = 4;
		$db->versions[4]                      = flp_row(
			array(
				'id'                => 4,
				'item_id'           => 3,
				'source_value'      => 'protected-local://predecessor.pdf',
				'source_hash'       => 'different',
				'source_version_id' => 99,
			)
		);
	}
	return $db;
}
/**
 * Prove the exact finite reference failure envelope.
 *
 * @param mixed  $result Public service result.
 * @param string $code Expected finite code.
 * @param int    $status Expected HTTP status.
 * @param bool   $unknown Expected uncertain owned completion.
 */
function flp_reference_error( mixed $result, string $code = 'media_reference_save_failed', int $status = 500, bool $unknown = false ): void {
	flp_error( $result, $code );
	$data = array( 'status' => $status );
	if ( $unknown ) {
		$data['transaction_outcome'] = 'unknown';
	}
	flp_assert( $data === $result->get_error_data(), 'Reference failure data stays finite and exact.' );
	if ( 'media_reference_save_failed' === $code ) {
		flp_assert( 'The linked media reference could not be saved.' === $result->get_error_message(), 'Generic reference message stays fixed.' );
	}
	if ( 'media_reference_source_changed' === $code ) {
		flp_assert( 'The media source changed before it could be linked. Please try again.' === $result->get_error_message(), 'Source drift message stays fixed.' );
	}
}
/**
 * Change disposable current facts after preliminary reads, before owned START.
 *
 * @param FL_Persistence_DB $db Disposable database.
 * @param callable          $change Current-row mutation.
 */
function flp_reference_drift( FL_Persistence_DB $db, callable $change ): void {
	$db->faults['start'] = array(
		static function ( $db, $normal ) use ( $change ) {
				$change( $db );
				return $normal();
		},
	);
}
// Current policy inputs are full held owner rows, sorted and deduplicated.
foreach ( array( false, true ) as $same_owner ) {
	$db                         = flp_reference_db( true );
	$db->versions[7]['item_id'] = 3;
	$db->versions[4]['item_id'] = $same_owner ? 3 : 1;
	flp_reference_drift(
		$db,
		static function ( $db ) {
			$db->items[3] = flp_item(
				3,
				array(
					'author_id'     => 99,
					'visibility'    => 'shared',
					'access_level'  => 'members',
					'sharing_token' => 'unit-private-token',
					'extra_data'    => '{"current":true}',
					'lms_mode'      => 'unit-current',
				)
			);
		}
	);
	$GLOBALS['flp_policy_hook'] = static fn( $item ) => flp_policy_envelope( $item );
	flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Fresh policy rows retain ordinary eligible reference success.' );
	$expected_ids               = $same_owner ? array( 3 ) : array( 1, 3 );
	$owner_sql                  = array_values( array_filter( $db->sql_queries, static fn( $sql ) => str_contains( $sql, 'LOCK IN SHARE MODE' ) ) );
	flp_assert( count( $expected_ids ) === count( $owner_sql ) && count( $expected_ids ) === count( $GLOBALS['flp_policy_calls'] ), 'Supplied/canonical owner reads and policy calls deduplicate.' );
	foreach ( $expected_ids as $index => $owner_id ) {
		flp_assert( str_contains( $owner_sql[ $index ], "id = $owner_id LOCK IN SHARE MODE" ) && get_object_vars( $GLOBALS['flp_policy_calls'][ $index ][0] ) === $db->items[ $owner_id ] && 7 === $GLOBALS['flp_policy_calls'][ $index ][1], 'Sorted current owner rows and explicit current actor reach policy without projection or stale facts.' );
	}
}

// A canonical private denial never inherits the supplied source or claim grant.
foreach ( array( 'editor', 'global_lms' ) as $eligibility ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db                             = flp_reference_db( true );
		$db->items[3]['visibility']     = 'private';
		$db->versions[7]['source_type'] = 'google_drive';
		$before                         = $db->versions;
		$GLOBALS['editor']              = 'editor' === $eligibility;
		$GLOBALS['lms_decision']        = array(
			'action'           => 'lms_staged_media_claim',
			'contract_version' => 1,
			'decision'         => 'allow',
			'reason'           => 'legacy_global_lms_authoring',
			'source'           => 'gateway',
		);
		if ( $borrowed ) {
			$db->query( 'START TRANSACTION' );
			$db->events = array();
		}
		$drive = new FL_Persistence_Drive();
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ), 'rest_forbidden_version_reference', 403 );
		flp_assert( 2 === count( $GLOBALS['flp_policy_calls'] ) && 1 === $GLOBALS['flp_policy_calls'][0][0]->id && 3 === $GLOBALS['flp_policy_calls'][1][0]->id, 'Allowed supplied owner does not skip denied canonical owner.' );
		flp_assert( $before === $db->versions && array() === $drive->moves && ! array_intersect( array( 'insert', 'update', 'retire', 'commit' ), $db->events ), 'Content denial performs no persistent or provider operation.' );
		flp_assert( $borrowed === $db->active && ( ! $borrowed || ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) ), 'Denied borrowed SQL stays active and caller-owned; denied owned SQL rolls back.' );
	}
}

// Explicit false on the supplied owner stops even an otherwise eligible editor.
$db                         = flp_reference_db();
$GLOBALS['flp_policy_hook'] = static fn( $item ) => flp_policy_envelope( $item, false );
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'rest_forbidden_version_reference', 403 );
flp_assert( ! in_array( 'insert', $db->events, true ), 'Explicit content false cannot become an editor grant.' );

// Malformed decisions never forward diagnostic data or permit a durable write.
foreach ( array( 'missing', 'schema', 'operation', 'subject_kind', 'subject_id', 'principal', 'authority', 'allowed', 'non_array', 'throw', 'diagnostic', 'wp_error' ) as $fault ) {
	$db                         = flp_reference_db();
	$GLOBALS['flp_policy_hook'] = static function ( $item ) use ( $db, $fault ) {
		$decision = flp_policy_envelope( $item );
		switch ( $fault ) {
			case 'missing':
				unset( $decision['allowed'] );
				break;
			case 'schema':
				$decision['schema_version'] = '1';
				break;
			case 'operation':
				$decision['operation'] = 'content.download';
				break;
			case 'subject_kind':
				$decision['subject']['kind'] = 'version';
				break;
			case 'subject_id':
				$decision['subject']['id'] = 99;
				break;
			case 'principal':
				$decision['principal']['kind'] = 'anonymous';
				break;
			case 'authority':
				$decision['authority'] = 'unit-wrong-authority';
				break;
			case 'allowed':
				$decision['allowed'] = 1;
				break;
			case 'non_array':
				return true;
			case 'throw':
				throw new RuntimeException( 'private SQL/provider locator' );
			case 'diagnostic':
				$db->last_error = 'private SQL/provider locator';
				break;
			case 'wp_error':
				return new WP_Error( 'private_policy_diagnostic', 'private SQL/provider locator', array( 'private' => 'unit-token' ) );
		}
		return $decision;
	};
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
	flp_assert( ! array_intersect( array( 'insert', 'update', 'commit' ), $db->events ), 'Malformed policy fails before persistence with fixed private-safe envelope.' );
}

// Owning items must exist and expose every full policy input in native shape.
foreach ( array( 1, 3 ) as $owner_id ) {
	$db = flp_reference_db( true );
	unset( $db->items[ $owner_id ] );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_source_changed', 409 );
	flp_assert( ! in_array( 'insert', $db->events, true ), 'Missing supplied/canonical owning item fails before write.' );
}
foreach ( array( 'id', 'author_id', 'visibility', 'access_level', 'sharing_token', 'extra_data', 'lms_mode' ) as $field ) {
	foreach ( array( 'missing', 'malformed' ) as $shape ) {
		$db                  = flp_reference_db();
		$db->faults['owner'] = array(
			static function ( $db, $normal ) use ( $field, $shape ) {
				$normal();
				if ( 'missing' === $shape ) {
					unset( $db->last_result[0]->$field );
				} else {
					$db->last_result[0]->$field = array();
				}
				return 1;
			},
		);
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
		flp_assert( array() === $GLOBALS['flp_policy_calls'] && ! in_array( 'insert', $db->events, true ), 'Malformed owner shape never reaches policy or write.' );
	}
}

// Actor or transaction loss during either owner read or policy cannot write.
foreach ( array( 'owner', 'policy' ) as $boundary ) {
	foreach ( array( 'actor', 'sql_idle', 'sql_unknown' ) as $drift ) {
		foreach ( array( false, true ) as $borrowed ) {
			$db         = flp_reference_db();
			$db->active = $borrowed;
			$change     = static function () use ( $db, $drift ) {
				if ( 'actor' === $drift ) {
					$GLOBALS['actor'] = 8;
				} elseif ( 'sql_idle' === $drift ) {
					$db->active = false;
				} else {
					$db->faults['probe_save'] = array( false, false );
				}
			};
			if ( 'owner' === $boundary ) {
				$db->faults['owner'] = array(
					static function ( $db, $normal ) use ( $change ) {
						$result = $normal();
						$change();
						return $result;
					},
				);
			} else {
				$GLOBALS['flp_policy_hook'] = static function ( $item ) use ( $change ) {
					$change();
					return flp_policy_envelope( $item );
				};
			}
			flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, ! $borrowed && 'actor' !== $drift );
			flp_assert( ! array_intersect( array( 'insert', 'update', 'commit' ), $db->events ) && ( ! $borrowed || ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) ), 'Owner/policy actor and SQL-state drift stops persistence and respects caller ownership.' );
		}
	}
}

// Staged ownership and the finite staged LMS override retain their old path.
foreach ( array( false, true ) as $foreign_staged ) {
	$db                         = flp_reset();
	$db->versions[7]['item_id'] = 0;
	if ( $foreign_staged ) {
		$db->versions[7]['author_id'] = 99;
		$GLOBALS['lms_decision']      = array(
			'action'           => 'lms_staged_media_claim',
			'contract_version' => 1,
			'decision'         => 'allow',
			'reason'           => 'legacy_global_lms_authoring',
			'source'           => 'gateway',
		);
	}
	$GLOBALS['flp_policy_hook'] = static function () {
		throw new RuntimeException( 'Staged claim must bypass cross-reference policy.' );
	};
	flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ) && array() === $GLOBALS['flp_policy_calls'] && ! in_array( 'owner', $db->events, true ), 'Staged owner/global override succeeds without the attached-reference content gate.' );
}

foreach ( array( false, true ) as $alias ) {
	$db     = flp_reference_db( $alias );
	$source = $db->versions;
	flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Owned direct/alias attachment succeeds.' );
	flp_assert( ! $db->active && 1 === count( array_keys( $db->events, 'start', true ) ) && 1 === count( array_keys( $db->events, 'commit', true ) ) && ! in_array( 'rollback', $db->events, true ), 'Owned successful completion proves idle with one start/commit.' );
	foreach ( $source as $source_id => $row ) {
		flp_assert( $row === $db->versions[ $source_id ], 'Supplied and canonical source rows are immutable.' );
	}
	flp_assert( ( $alias ? 4 : 7 ) === $db->versions[100]['source_version_id'] && 0 === $db->versions[100]['provider_managed'], 'Reference uses one-hop canonical identity and unmanaged ownership.' );
	$locked_sql = array_values( array_filter( $db->sql_queries, static fn( $sql ) => str_starts_with( $sql, 'SELECT * FROM `wp_free_library_item_versions` WHERE id =' ) ) );
	flp_assert( $alias ? str_contains( $locked_sql[1], 'id = 4 FOR UPDATE' ) && str_contains( $locked_sql[2], 'id = 7 FOR UPDATE' ) : str_contains( $locked_sql[1], 'id = 7 FOR UPDATE' ), 'Current supplied/canonical locks are sorted and deduplicated inside operation.' );
	$date = $db->versions[100]['date_created'];
	flp_assert(
		true === $service->save_versions(
			2,
			array(
				array(
					'id'            => 7,
					'variant_label' => 'retry',
				),
			)
		),
		'Reference dedup retry/update succeeds.'
	);
	flp_assert( count( $source ) + 1 === count( $db->versions ) && 'retry' === $db->versions[100]['variant_label'] && $date === $db->versions[100]['date_created'], 'Dedup updates one row and retains creation time.' );
}
foreach ( array( 'draft', 'superseded' ) as $readiness ) {
	$db                                  = flp_reference_db();
	$db->versions[7]['readiness_status'] = $readiness;
	$source_before                       = $db->versions[7];
	$drive                               = new FL_Persistence_Drive();
	flp_assert(
		true === $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ),
		'Foreign ' . $readiness . ' source inserts a current reference.'
	);
	$reference_id = $db->versions[100]['id'];
	$reference    = $db->versions[100];
	flp_assert(
		$readiness === $reference['readiness_status']
		&& 2 === $reference['item_id']
		&& 7 === $reference['author_id']
		&& 7 === $reference['source_version_id']
		&& $source_before['source_type'] === $reference['source_type']
		&& $source_before['source_value'] === $reference['source_value']
		&& 0 === $reference['provider_managed']
		&& $source_before === $db->versions[7]
		&& 1 === count( $GLOBALS['flp_policy_calls'] )
		&& 1 === $GLOBALS['flp_policy_calls'][0][0]->id
		&& 7 === $GLOBALS['flp_policy_calls'][0][1]
		&& array() === $drive->moves,
		'Foreign ' . $readiness . ' reference preserves source state, policy facts, ownership, and provider isolation.'
	);
	flp_assert(
		true === $service->save_versions(
			2,
			array(
				array(
					'id'            => 7,
					'variant_label' => 'Updated ' . $readiness,
				),
			),
			$drive,
			'folder'
		),
		'Existing ' . $readiness . ' reference updates successfully.'
	);
	flp_assert(
		2 === count( $db->versions )
		&& $reference_id === $db->versions[100]['id']
		&& 'Updated ' . $readiness === $db->versions[100]['variant_label']
		&& $readiness === $db->versions[100]['readiness_status']
		&& $source_before === $db->versions[7]
		&& 2 === count( $GLOBALS['flp_policy_calls'] )
		&& array() === $drive->moves,
		'Existing ' . $readiness . ' reference update retains one row and repeats current policy without provider moves.'
	);
}
foreach ( array( false, true ) as $failure ) {
	$db     = flp_reference_db( true );
	$before = $db->versions;
	$db->query( 'START TRANSACTION' );
	$db->events = array();
	if ( $failure ) {
		$db->faults['insert'] = array( 'error' );
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
	} else {
		flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Borrowed reference succeeds.' );
	}
	flp_assert( $db->active && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ), 'Borrowed SQL never starts or ends caller transaction, including write failure.' );
	$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
	flp_assert( $before === $db->versions && ! $db->active, 'Caller rollback restores borrowed references.' );
}
foreach ( array( false, 'throw' ) as $fault ) {
	$db                       = flp_reference_db();
	$db->faults['probe_save'] = array( $fault );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
	flp_assert( ! array_intersect( array( 'engine', 'start', 'commit', 'rollback', 'insert', 'update' ), $db->events ), 'Unknown entry SQL state refuses all ownership controls and writes.' );
}
$engine_faults = array(
	false,
	'error',
	'throw',
	0,
	'1',
	true,
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->engine = 'MyISAM';
		return 1; },
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->table_name = strtoupper( $db->last_result[0]->table_name );
		return 1; },
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->extra = 'unexpected';
		return 1; },
	static function ( $db, $normal ) {
		$normal();
		$db->last_result = array( $db->last_result[0], $db->last_result[0] );
		return 2; },
);
foreach ( $engine_faults as $fault ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db                   = flp_reference_db();
		$db->active           = $borrowed;
		$db->faults['engine'] = array( $fault );
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
		flp_assert( ! array_intersect( array( 'start', 'commit', 'rollback', 'insert', 'update' ), $db->events ) && $borrowed === $db->active, 'Engine admission strictly rejects malformed/native failure without controls or writes.' );
	}
}
foreach ( array( false, 'throw', 'error', '0', true, 1 ) as $fault ) {
	$db                  = flp_reference_db();
	$before              = $db->versions;
	$db->faults['start'] = array( $fault );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
	flp_assert( $before === $db->versions && ! $db->active && ! in_array( 'insert', $db->events, true ), 'Failed/ambiguous START is contained before write.' );
	flp_assert( ( 'error' === $fault ) === in_array( 'rollback', $db->events, true ), 'Only proven active owned START failure receives rollback.' );
}
$db                  = flp_reference_db();
$db->faults['start'] = array(
	static function ( $db, $normal ) {
		$normal();
		return false;
	},
);
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
flp_assert( ! $db->active && in_array( 'rollback', $db->events, true ), 'Lost START acknowledgement with confirmed active scope receives checked rollback.' );
$db                  = flp_reference_db();
$db->faults['start'] = array(
	static function ( $db, $normal ) {
		$normal();
		$db->faults['probe_save'] = array( false, false );
		return 0;
	},
);
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, true );
flp_assert( $db->active && ! in_array( 'rollback', $db->events, true ) && ! in_array( 'insert', $db->events, true ), 'Unknown SQL after acknowledged START cannot receive an ending control.' );
foreach ( array( false, 'throw', 'error', '0', true, 1 ) as $fault ) {
	$db                   = flp_reference_db();
	$before               = $db->versions;
	$db->faults['commit'] = array( $fault );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, true );
	flp_assert( ! $db->active && ( 'error' === $fault ? count( $db->versions ) === 2 : $before === $db->versions ), 'Unverified COMMIT never claims completion; confirmed remaining active scope rolls back.' );
}
foreach ( array( 'false', 'throw', 'diagnostic', 'idle_proof', 'new_active' ) as $completion ) {
	$db                   = flp_reference_db();
	$db->faults['commit'] = array(
		static function ( $db, $normal ) use ( $completion ) {
			$normal();
			if ( 'throw' === $completion ) {
				throw new RuntimeException( 'private SQL/provider locator' ); }
			if ( 'diagnostic' === $completion ) {
				$db->last_error = 'private SQL/provider locator'; }
			if ( 'idle_proof' === $completion ) {
				$db->faults['probe_save'] = array( false ); }
			if ( 'new_active' === $completion ) {
				$db->query( 'START TRANSACTION' ); }
			return 'false' === $completion ? false : 0;
		},
	);
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, true );
	flp_assert( isset( $db->versions[100] ) && ! $db->active, 'Persisted COMMIT remains unknown even after failed idle proof or later checked rollback.' );
	flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ) && 2 === count( $db->versions ), 'Unknown committed reference retry reuses dedup row without duplication.' );
}
foreach ( array( false, 'throw', 'error', '0', true, 1 ) as $fault ) {
	$db                     = flp_reference_db();
	$db->faults['insert']   = array( 'error' );
	$db->faults['rollback'] = array( $fault );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, true );
	flp_assert( 1 === count( array_keys( $db->events, 'rollback', true ) ) && ! in_array( 'commit', $db->events, true ), 'Rollback acknowledgement failure receives exactly one owned rollback attempt.' );
}
$drifts = array(
	array(
		static function ( $db ) {
				unset( $db->items[2] ); },
		'rest_item_not_found',
		404,
	),
	array(
		static function ( $db ) {
				$db->items[2]['visibility'] = array(); },
		'media_reference_save_failed',
		500,
	),
	array(
		static function ( $db ) {
				$db->items[2]['language_code'] = array(); },
		'media_reference_save_failed',
		500,
	),
	array(
		static function ( $db ) {
				unset( $db->versions[7] ); },
		'media_version_not_found',
		404,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['item_id'] = 0; },
		'media_reference_source_changed',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['item_id'] = 2; },
		'media_reference_source_changed',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['source_version_id'] = 5; },
		'media_reference_source_changed',
		409,
	),
	array(
		static function ( $db ) {
				unset( $db->versions[7]['version_role'] ); },
		'media_reference_save_failed',
		500,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['readiness_status'] = 'trashed'; },
		'media_version_trashed',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['readiness_status'] = 'pending_delete'; },
		'media_version_deletion_pending',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[7]['source_metadata'] = '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}'; },
		'media_version_withdrawn',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[4]['source_metadata'] = '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}'; },
		'media_version_withdrawn',
		409,
	),
	array(
		static function ( $db ) {
				unset( $db->versions[4] ); },
		'media_version_not_found',
		404,
	),
	array(
		static function ( $db ) {
				$db->versions[4]['source_type'] = 'source_object'; },
		'media_version_linked_file',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[4]['readiness_status'] = 'part'; },
		'media_version_of_several_files',
		409,
	),
	array(
		static function ( $db ) {
				$db->parts = array( 4, 99 ); },
		'media_version_of_several_files',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[4]['item_id'] = 0; },
		'media_reference_source_changed',
		409,
	),
	array(
		static function ( $db ) {
				$db->versions[4]['readiness_status'] = 'pending_delete'; },
		'media_version_deletion_pending',
		409,
	),
);
foreach ( $drifts as list( $change, $code, $drift_status ) ) {
	$db = flp_reference_db( true );
	flp_reference_drift( $db, $change );
	flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), $code, $drift_status );
	flp_assert( ! $db->active && in_array( 'rollback', $db->events, true ) && ! array_intersect( array( 'insert', 'update', 'commit' ), $db->events ), 'Late current-row rejection rolls back its owned scope before write.' );
}
$db                                  = flp_reference_db( true );
$db->versions[4]['readiness_status'] = 'trashed';
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'Valid supplied alias may reference a retained trashed canonical predecessor.' );
foreach ( array( false, true ) as $blank_language ) {
	$db = flp_reference_db();
	flp_reference_drift(
		$db,
		static function ( $db ) {
			$db->items[2]['language_code']       = 'fr';
			$db->versions[7]['language_code']    = 'de';
			$db->versions[7]['source_metadata']  = '{"current":true}';
			$db->versions[7]['source_value']     = 'protected-local://current.pdf';
			$db->versions[7]['source_hash']      = 'current';
			$db->versions[7]['provider_managed'] = 1;
			$db->versions[7]['version_role']     = 'translated_document';
			$db->versions[7]['timeline_group']   = 'current';
		}
	);
	$payload = array( 'id' => 7 );
	if ( $blank_language ) {
		$payload['language_code'] = ''; }
	flp_assert( true === $service->save_versions( 2, array( $payload ) ), 'Current source/target facts are accepted without stale grants.' );
	flp_assert( ( $blank_language ? 'fr' : 'de' ) === $db->versions[100]['language_code'] && 'translated_document' === $db->versions[100]['version_role'] && 'current' === $db->versions[100]['timeline_group'] && '{"current":true}' === $db->versions[100]['source_metadata'] && 'current' === $db->versions[100]['source_hash'] && 'protected-local://current.pdf' === $db->versions[100]['source_value'] && 0 === $db->versions[100]['provider_managed'] && 1 === $db->versions[7]['provider_managed'], 'Every copied source field and target fallback comes from fresh rows; source stays immutable.' );
}
foreach ( array( 'translation', null, 7 ) as $invalid_role ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db         = flp_reference_db();
		$db->active = $borrowed;
		if ( $borrowed ) {
			$db->versions[7]['version_role'] = $invalid_role;
		} else {
			flp_reference_drift(
				$db,
				static function ( $db ) use ( $invalid_role ) {
					$db->versions[7]['version_role'] = $invalid_role;
				}
			);
		}
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_source_changed', 409 );
		flp_assert( ! in_array( 'insert', $db->events, true ) && ! in_array( 'update', $db->events, true ), 'Malformed current source role cannot create or alter a foreign reference.' );
		if ( $borrowed ) {
			flp_assert( true === $db->active && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ), 'Malformed role refusal preserves borrowed transaction ownership.' );
		} else {
			flp_assert( ! $db->active && in_array( 'rollback', $db->events, true ), 'Malformed role refusal rolls back its owned transaction.' );
		}
	}
}
$db                              = flp_reference_db();
$db->versions[7]['source_value'] = '/legacy/public.pdf';
flp_reference_drift(
	$db,
	static function ( $db ) {
		$db->items[2]['visibility'] = 'private';
	}
);
$result = $service->save_versions( 2, array( array( 'id' => 7 ) ) );
flp_reference_error( $result, 'free_library_private_storage_transition_required', 409 );
flp_assert( is_wp_error( $result ) && ! in_array( 'insert', $db->events, true ) && in_array( 'rollback', $db->events, true ), 'Current private target reproof preserves storage-guard denial.' );
foreach ( array( 'actor', 'deny', 'sql_idle', 'sql_unknown' ) as $drift ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db                            = flp_reference_db();
		$db->active                    = $borrowed;
		$GLOBALS['flp_authority_hook'] = static function () use ( $db, $drift ) {
			if ( 'actor' === $drift ) {
				$GLOBALS['actor'] = 8; }
			if ( 'sql_idle' === $drift ) {
				$db->active = false; }
			if ( 'sql_unknown' === $drift ) {
				$db->faults['probe_save'] = array( false, false ); }
			return 'deny' !== $drift;
		};
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'deny' === $drift ? 'rest_forbidden_version_reference' : 'media_reference_save_failed', 'deny' === $drift ? 403 : 500, ! $borrowed && in_array( $drift, array( 'sql_idle', 'sql_unknown' ), true ) );
		flp_assert( ! in_array( 'insert', $db->events, true ) && ( ! $borrowed || ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) ), 'Actor/authority/SQL drift refuses writes and borrowed controls.' );
	}
}
foreach ( array( 'target', 'version', 'owner', 'reference', 'readback', 'insert' ) as $label ) {
	foreach ( array( false, 'error', 'throw', '1', true ) as $fault ) {
		$db     = flp_reference_db();
		$before = $db->versions;
		if ( 'readback' === $label ) {
			$db->faults['version'] = array( 'flp_normal', 'flp_normal', $fault ); } elseif ( in_array( $label, array( 'target', 'version' ), true ) ) {
			$db->faults[ $label ] = array( 'flp_normal', $fault ); } else {
				$db->faults[ $label ] = array( $fault ); }
			flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ) );
			flp_assert( $before === $db->versions && ! $db->active && in_array( 'rollback', $db->events, true ), 'Current native read/dedup/write/readback fault restores exact source and target rows.' );
	}
}
$db                              = flp_reference_db();
$db->versions[7]['source_type']  = 'google_drive';
$db->versions[7]['file_type']    = 'text/plain';
$db->versions[7]['version_role'] = 'subtitle';
$db->versions[7]['source_value'] = 'opaque-drive-source';
$source                          = $db->versions[7];
$drive                           = new FL_Persistence_Drive();
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ) && array() === $drive->moves && $source === $db->versions[7] && 'text/plain' === $db->versions[100]['file_type'], 'Reference writes never move providers or canonicalize supplied subtitles.' );
$db                      = flp_reference_db();
$db->versions[6]         = flp_row(
	array(
		'id'        => 6,
		'item_id'   => 0,
		'author_id' => 99,
	)
);
$GLOBALS['editor']       = false;
$decisions               = 0;
$GLOBALS['flp_lms_hook'] = static function ( $action, $actor ) use ( &$decisions ) {
	++$decisions;
	flp_assert( 7 === $actor, 'Claim authority receives the current explicit actor.' );
	return array(
		'action'           => $action,
		'contract_version' => 1,
		'decision'         => 1 === $decisions ? 'allow' : 'deny',
		'reason'           => 'legacy_global_lms_authoring',
		'source'           => 'gateway',
	);
};
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 6 ), array( 'id' => 7 ) ) ), 'rest_forbidden_version_reference', 403 );
flp_assert( 2 === $decisions && 2 === $db->versions[6]['item_id'] && 1 === $db->versions[7]['item_id'] && ! isset( $db->versions[100] ), 'Fresh claim cache refuses later reference while retaining earlier ordinary partial-batch write.' );

foreach ( array( 'actor', 'sql_idle', 'sql_unknown', 'row_drift' ) as $drift ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db     = flp_reference_db();
		$before = $db->versions;
		if ( $borrowed ) {
			$db->query( 'START TRANSACTION' );
			$db->events = array(); }
		$db->faults['insert'] = array(
			static function ( $db, $normal ) use ( $drift ) {
				$value = $normal();
				if ( 'actor' === $drift ) {
					$GLOBALS['actor'] = 8; }
				if ( 'sql_idle' === $drift ) {
					$db->active = false; }
				if ( 'sql_unknown' === $drift ) {
					$db->faults['probe_save'] = array( false, false ); }
				if ( 'row_drift' === $drift ) {
					$db->versions[100]['source_hash'] = 'unexpected'; }
				return $value;
			},
		);
		flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, ! $borrowed && in_array( $drift, array( 'sql_idle', 'sql_unknown' ), true ) );
		flp_assert( ! in_array( 'commit', $db->events, true ) && ( ! $borrowed || ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) ), 'Late write/readback drift cannot commit or end borrowed SQL.' );
		if ( ! $borrowed && in_array( $drift, array( 'actor', 'row_drift' ), true ) ) {
			flp_assert( $before === $db->versions && ! $db->active, 'Confirmed owned late write failure restores all rows.' ); }
	}
}
$db                     = flp_reference_db();
$before                 = $db->versions;
$db->faults['insert']   = array( 'error' );
$db->faults['rollback'] = array(
	static function ( $db, $normal ) {
		$normal();
		$db->faults['probe_save'] = array( false );
		return 0;
	},
);
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7 ) ) ), 'media_reference_save_failed', 500, true );
flp_assert( $before === $db->versions && ! $db->active, 'Acknowledged rollback without idle proof remains unknown despite restored rows.' );

// Recommendation primary completion keeps source identities and all other row cells.
foreach ( array( 1, '1' ) as $recommendation ) {
	$db                                = flp_reset();
	$db->items[2]['is_recommendation'] = $recommendation;
	$db->versions[7]                   = flp_row(
		array(
			'source_type'  => 'url',
			'source_value' => 'https://203.0.113.10/old',
			'is_primary'   => 1,
		)
	);
	$db->versions[8]                   = flp_row(
		array(
			'id'           => 8,
			'source_type'  => 'url',
			'source_value' => 'https://203.0.113.10/other',
			'version_role' => 'dub',
			'is_primary'   => 1,
		)
	);
	$db->versions[9]                   = flp_row(
		array(
			'id'           => 9,
			'source_type'  => 'url',
			'source_value' => 'https://203.0.113.10/null',
			'is_primary'   => null,
		)
	);
	$before                            = $db->versions;
	$input                             = array(
		array(
			'source_type'  => 'url',
			'source_value' => 'https://203.0.113.10/new',
			'version_role' => 'main',
			'is_primary'   => 1,
		),
		array(
			'source_type'  => 'url',
			'source_value' => 'https://203.0.113.10/later',
			'version_role' => 'main',
			'is_primary'   => 1,
		),
	);
	flp_assert( true === $service->save_versions( 2, $input ), 'Recommendation URL primary completion follows all ordinary upserts.' );
	$before[7]['is_primary'] = 0;
	flp_assert( $before[7] === $db->versions[7] && $before[8] === $db->versions[8] && $before[9] === $db->versions[9] && 1 === $db->versions[100]['is_primary'] && 0 === $db->versions[101]['is_primary'], 'First explicit primary wins; only intentional URL/main pointer cells change.' );
	flp_assert( true === $service->save_versions( 2, array( $input[0] ) ) && 5 === count( $db->versions ), 'Exact URL retry reuses identity and accepts the native zero-row normalization.' );
	flp_assert(
		true === $service->save_versions(
			2,
			array(
				array(
					'id'           => 7,
					'source_type'  => 'youtube',
					'source_value' => 'different',
					'is_primary'   => 1,
				),
			)
		) && 'https://203.0.113.10/old' === $db->versions[7]['source_value'] && 1 === $db->versions[7]['is_primary'] && 0 === $db->versions[100]['is_primary'],
		'Existing-ID capture uses checked stored URL kind while preserving immutable source identity.'
	);
}

// A version withdrawn from readers keeps its marker through full-form saves and cannot become primary there.
$withdrawn_marker = '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}';
$db               = flp_reset( false );
$db->versions[7]  = flp_row( array( 'source_metadata' => $withdrawn_marker ) );
$before           = $db->versions;
flp_reference_error( $service->save_versions( 2, array( array( 'id' => 7, 'is_primary' => 1 ) ) ), 'media_version_withdrawn_primary', 409 );
flp_assert( $before === $db->versions, 'A refused withdrawn primary leaves every row unchanged.' );
flp_assert(
	true === $service->save_versions( 2, array( array( 'id' => 7, 'is_primary' => 0 ) ) )
		&& $withdrawn_marker === $db->versions[7]['source_metadata']
		&& 0 === (int) $db->versions[7]['is_primary'],
	'A full-form save of a withdrawn non-primary version keeps its marker.'
);
$db                                = flp_reference_db();
$db->items[2]['is_recommendation'] = 1;
$db->versions[7]['source_type']    = 'url';
$db->versions[7]['source_value']   = 'https://203.0.113.10/foreign';
$source                            = $db->versions[7];
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'id'         => 7,
				'is_primary' => 1,
			),
		)
	),
	'Recommendation reference selects the checked returned local URL identity.'
);
flp_assert( $source === $db->versions[7] && 2 === $db->versions[100]['item_id'] && 1 === $db->versions[100]['is_primary'] && 7 === $db->versions[100]['source_version_id'], 'Foreign source authority and identity remain unchanged while its local reference becomes primary.' );
foreach ( array( 0, '0' ) as $ordinary ) {
	$db                                = flp_reset();
	$db->items[2]['is_recommendation'] = $ordinary;
	flp_assert(
		true === $service->save_versions(
			2,
			array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://203.0.113.10/control',
					'is_primary'   => 1,
				),
			)
		) && ! in_array(
			'primary_update',
			$db->events,
			true
		),
		'Ordinary items perform no recommendation normalization.'
	);
}
$db                                = flp_reset();
$db->items[2]['is_recommendation'] = 1;
flp_assert(
	true === $service->save_versions(
		2,
		array(
			array(
				'source_type'  => 'url',
				'source_value' => 'https://203.0.113.10/no-primary',
			),
		)
	) && ! in_array(
		'primary_update',
		$db->events,
		true
	),
	'No explicit primary performs no added completion.'
);
foreach ( array( null, false, true, 2, '01', 'true', array() ) as $invalid ) {
	$db                                = flp_reset();
	$db->items[2]['is_recommendation'] = $invalid;
	flp_error( $service->save_versions( 2, array() ) );
}
$db = flp_reset();
unset( $db->items[2]['is_recommendation'] );
flp_error( $service->save_versions( 2, array() ) );
foreach ( array( 'primary_update', 'primary_read' ) as $point ) {
	foreach ( array( false, -1, '0', 'throw', 'error' ) as $fault ) {
		$db                                = flp_reset();
		$db->items[2]['is_recommendation'] = 1;
		$db->faults[ $point ]              = array( $fault );
		flp_error(
			$service->save_versions(
				2,
				array(
					array(
						'source_type'  => 'url',
						'source_value' => 'https://203.0.113.10/fault',
						'is_primary'   => 1,
					),
				)
			)
		);
		flp_assert( isset( $db->versions[100] ) && ! in_array( 'rollback', $db->events, true ), 'Unconfirmed normalization retains created source without invented rollback.' );
	}
}
foreach ( array(
	null,
	false,
	(object) array(),
	array(),
	array( false ),
	array(
		(object) array(
			'selected_primary' => '0',
			'other_primary'    => '0',
		),
	),
	array(
		(object) array(
			'selected_primary' => '1',
			'other_primary'    => '1',
		),
	),
	array(
		(object) array(
			'selected_primary' => true,
			'other_primary'    => '0',
		),
	),
	array( (object) array( 'selected_primary' => '1' ) ),
) as $rows ) {
	$db                                = flp_reset();
	$db->items[2]['is_recommendation'] = 1;
	$db->faults['primary_read']        = array(
		static function ( $db ) use ( $rows ) {
					$db->last_result = $rows;
					return 1;
		},
	);
	flp_error(
		$service->save_versions(
			2,
			array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://203.0.113.10/readback',
					'is_primary'   => 1,
				),
			)
		)
	);
}
$db                                = flp_reset();
$db->items[2]['is_recommendation'] = 1;
$db->faults['insert']              = array( static fn( $db, $normal ) => $normal(), false );
flp_error(
	$service->save_versions(
		2,
		array(
			array(
				'source_type'  => 'url',
				'source_value' => 'https://203.0.113.10/first',
				'is_primary'   => 1,
			),
			array(
				'source_type'  => 'url',
				'source_value' => 'https://203.0.113.10/fails',
				'is_primary'   => 1,
			),
		)
	)
);
flp_assert( isset( $db->versions[100] ) && ! in_array( 'primary_update', $db->events, true ), 'A later ordinary upsert failure prevents final pointer normalization.' );

/**
 * Build a ready foreign canonical subtitle and rows outside its target track.
 *
 * @param bool $alias Retain a distinct canonical predecessor.
 * @return FL_Persistence_DB Existing SQL-protocol fixture with canonical rows.
 */
function flp_subtitle_reference_db( bool $alias = false ): FL_Persistence_DB {
	$db              = flp_reference_db( $alias );
	$canonical       = array(
		'file_type'           => 'text/vtt',
		'original_filename'   => 'canonical.vtt',
		'source_type'         => 'local_file',
		'source_value'        => 'protected-local://canonical.vtt',
		'source_hash'         => hash( 'sha256', "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nCanonical\n" ),
		'source_metadata'     => '{"original_source_type":"google_drive","original_source_value":"retained-original","cue_count":1}',
		'version_role'        => 'subtitle',
		'language_code'       => 'DE',
		'timeline_group'      => ' Dub ',
		'readiness_status'    => 'ready',
		'playback_compatible' => 1,
	);
	$db->versions[7] = array_merge( $db->versions[7], $canonical );
	if ( $alias ) {
		$db->versions[4] = array_merge( $db->versions[4], $canonical, array( 'source_value' => 'protected-local://predecessor.vtt' ) );
	}
	foreach ( array(
		8  => array( 'language_code' => 'fr' ),
		9  => array( 'timeline_group' => 'original' ),
		10 => array( 'version_role' => 'transcript' ),
		11 => array( 'readiness_status' => 'pending' ),
		12 => array( 'readiness_status' => 'quarantined' ),
		13 => array( 'item_id' => 1 ),
	) as $row_id => $extra ) {
		$db->versions[ $row_id ] = flp_row(
			array_merge(
				$canonical,
				array(
					'id'             => $row_id,
					'item_id'        => 2,
					'language_code'  => 'de',
					'timeline_group' => 'dub',
				),
				$extra
			)
		);
	}
	return $db;
}

/**
 * Observe native track absence and the checked reference before owned commit.
 *
 * @param FL_Persistence_DB $db Existing native SQL fixture.
 * @param callable          $normal Actual native commit operation.
 * @param int               $reference_id Newly saved or reused reference identity.
 * @return int Native commit acknowledgment.
 */
function flp_subtitle_reference_commit( FL_Persistence_DB $db, callable $normal, int $reference_id ): int {
	$absence       = array_keys( $db->events, 'canonical', true );
	$write         = array_search( 100 === $reference_id ? 'insert' : 'update', $db->events, true );
	$version_reads = array_keys( $db->events, 'version', true );
	$postimage     = end( $version_reads );
	$commit        = array_search( 'commit', $db->events, true );
	flp_assert( 2 === count( $absence ) && false !== $write && $absence[0] < $write && $write < $postimage && $postimage < $absence[1] && $absence[1] < $commit, 'Ready foreign subtitle reference proves prewrite absence, its full postimage and postwrite absence before owned commit.' );
	flp_assert( ! array_intersect( array( 'keeper', 'retire' ), $db->events ) && 'ready' === $db->versions[ $reference_id ]['readiness_status'] && 'subtitle' === $db->versions[ $reference_id ]['version_role'] && 'de' === $db->versions[ $reference_id ]['language_code'] && 'dub' === $db->versions[ $reference_id ]['timeline_group'], 'Reference admission preserves the actual inherited track and never invokes canonical retirement.' );
	return $normal();
}

// A new and a reused reference inherit their own fields, without retiring rows.
foreach ( array( false, true ) as $reuse ) {
	$db           = flp_subtitle_reference_db( $reuse );
	$reference_id = $reuse ? 20 : 100;
	if ( $reuse ) {
		$db->versions[20] = array_merge(
			$db->versions[7],
			array(
				'id'                => 20,
				'item_id'           => 2,
				'source_version_id' => 4,
				'language_code'     => 'de',
				'timeline_group'    => 'dub',
				'variant_label'     => 'prior target reference',
			)
		);
	}
	$before               = $db->versions;
	$drive                = new FL_Persistence_Drive();
	$db->faults['commit'] = array(
		static function ( $db, $normal ) use ( $reference_id ) {
			return flp_subtitle_reference_commit( $db, $normal, $reference_id );
		},
	);
	flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' ), 'An omitted-field ready foreign subtitle reference admits only its free inherited track.' );
	flp_assert( 2 === $db->versions[ $reference_id ]['item_id'] && ( $reuse ? 4 : 7 ) === $db->versions[ $reference_id ]['source_version_id'] && 'subtitle' === $db->versions[ $reference_id ]['version_role'] && 'de' === $db->versions[ $reference_id ]['language_code'] && 'dub' === $db->versions[ $reference_id ]['timeline_group'], 'Reference fields use the actual normalized source subtitle/de/dub tuple rather than outer main/en/original defaults.' );
	foreach ( $before as $row_id => $row ) {
		if ( $reuse && 20 === $row_id ) {
			continue;
		}
		flp_assert( $row === $db->versions[ $row_id ], 'Source/predecessor rows, other tracks, non-subtitles and unready target rows remain byte-exact.' );
	}
	flp_assert( ! $db->active && 1 === count( array_keys( $db->events, 'commit', true ) ) && array() === $drive->moves && 'text/vtt' === $db->versions[ $reference_id ]['file_type'] && $before[7]['source_value'] === $db->versions[ $reference_id ]['source_value'] && $before[7]['source_metadata'] === $db->versions[ $reference_id ]['source_metadata'] && $before[7]['source_hash'] === $db->versions[ $reference_id ]['source_hash'], 'Owned reference completion preserves exact canonical storage/metadata/hash without provider moves or byte conversion.' );
	flp_assert( $reuse ? count( $before ) === count( $db->versions ) && ! isset( $db->versions[100] ) && ! in_array( 'insert', $db->events, true ) : count( $before ) + 1 === count( $db->versions ), 'Reuse retains its existing target identity; a fresh reference adds exactly one row.' );
}

// New references and reused references reject occupied tracks regardless of bytes or lineage.
foreach ( array( false, true ) as $borrowed ) {
	foreach ( array(
		array( false, false, false ),
		array( false, true, false ),
		array( true, false, false ),
		array( true, false, true ),
		array( true, true, false ),
		array( true, true, true ),
	) as list( $reuse, $same_hash, $same_lineage ) ) {
		$db = flp_subtitle_reference_db();
		if ( $reuse ) {
			$db->versions[20] = array_merge(
				$db->versions[7],
				array(
					'id'                => 20,
					'item_id'           => 2,
					'source_version_id' => 7,
					'language_code'     => 'de',
					'timeline_group'    => 'dub',
				)
			);
		}
		$db->versions[30] = array_merge(
			$db->versions[7],
			array(
				'id'                => 30,
				'item_id'           => 2,
				'source_version_id' => $same_lineage ? 7 : 71,
				'language_code'     => 'de',
				'timeline_group'    => 'dub',
				'source_hash'       => $same_hash ? $db->versions[7]['source_hash'] : hash( 'sha256', 'different canonical subtitle' ),
				'is_primary'        => 1,
			)
		);
		$before           = $db->versions;
		$drive            = new FL_Persistence_Drive();
		if ( $borrowed ) {
			$db->query( 'START TRANSACTION' );
			$db->events = array();
		}
		$result = $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' );
		flp_assert( is_wp_error( $result ) && 'media_reference_subtitle_track_conflict' === $result->get_error_code() && array( 'status' => 409 ) === $result->get_error_data(), 'Any ready competing target subtitle returns the finite track conflict independently of hash and lineage equality.' );
		flp_assert( $before === $db->versions && ! array_intersect( array( 'insert', 'update', 'retire', 'primary_update', 'commit' ), $db->events ) && 1 === count( array_keys( $db->events, 'canonical', true ) ) && array() === $drive->moves, 'Occupied-track refusal proves prewrite conflict with no version writes, quarantine or provider conversion.' );
		if ( $borrowed ) {
			flp_assert( $db->active && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ), 'Occupied-track failure leaves all borrowed transaction controls with the caller.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} else {
			flp_assert( ! $db->active && 1 === count( array_keys( $db->events, 'rollback', true ) ), 'Owned occupied-track refusal closes only its original transaction.' );
		}
		flp_assert( $before === $db->versions && ! $db->active, 'Conflict and any caller rollback preserve every exact source/reference/competitor row.' );
	}
}

// Inject only the second absence query, after the actual canonical reference write.
foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( 'false', 'dirty' ) as $fault_kind ) {
		$db     = flp_subtitle_reference_db();
		$before = $db->versions;
		$drive  = new FL_Persistence_Drive();
		if ( $borrowed ) {
			$db->query( 'START TRANSACTION' );
			$db->events = array();
		}
		$fault_calls             = 0;
		$db->faults['canonical'] = array(
			'flp_normal',
			static function ( $db, $normal ) use ( $fault_kind, &$fault_calls ) {
				$result = $normal();
				++$fault_calls;
				flp_assert( isset( $db->versions[100] ) && 'ready' === $db->versions[100]['readiness_status'], 'The postwrite fault follows the actual ready reference write.' );
				if ( 'false' === $fault_kind ) {
					return false;
				}
				$db->last_error = 'Synthetic reference track postread unavailable.';
				return $result;
			},
		);
		$result                  = $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' );
		flp_assert( 1 === $fault_calls && 2 === count( array_keys( $db->events, 'canonical', true ) ) && is_wp_error( $result ) && 500 === $result->get_error_data()['status'] && ! str_contains( $result->get_error_message(), 'Synthetic' ) && ! in_array( 'retire', $db->events, true ) && array() === $drive->moves, 'False or dirty postwrite absence returns finite failure without quarantine or provider conversion.' );
		if ( $borrowed ) {
			flp_assert( $db->active && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) && isset( $db->versions[100] ), 'Borrowed postread failure preserves caller transaction control and the pending reference write.' );
			foreach ( $before as $row_id => $row ) {
				flp_assert( $row === $db->versions[ $row_id ], 'Borrowed postread failure never modifies an existing source or target row.' );
			}
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} else {
			flp_assert( ! $db->active && ! in_array( 'commit', $db->events, true ) && 1 === count( array_keys( $db->events, 'rollback', true ) ), 'Owned postwrite absence failure rolls back the original transaction once.' );
		}
		flp_assert( $before === $db->versions && ! $db->active, 'Owned or caller rollback restores the exact reference and competing-track preimage after postread failure.' );
	}
}

// Existing query callbacks inject identity drift only after postwrite absence.
foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( 'driver', 'principal' ) as $drift_kind ) {
		$db     = flp_subtitle_reference_db();
		$before = $db->versions;
		$drive  = new FL_Persistence_Drive();
		if ( $borrowed ) {
			$db->query( 'START TRANSACTION' );
			$db->events = array();
		}
		$successor                  = new FL_Persistence_DB();
		$successor->last_error      = 'Successor diagnostic must remain untouched.';
		$successor->suppress_errors = true;
		$successor_before           = null;
		$drift_calls                = 0;
		$db->faults['canonical']    = array(
			'flp_normal',
			static function ( $original, $normal ) use ( $successor, $drift_kind, &$successor_before, &$drift_calls ) {
				$result = $normal();
				++$drift_calls;
				$successor->items = $original->items;
				$successor->versions = $original->versions;
				$successor_before = get_object_vars( $successor );
				flp_assert( isset( $original->versions[100] ) && 2 === count( array_keys( $original->events, 'canonical', true ) ), 'Identity drift occurs only after the actual reference write and its second track absence query.' );
				if ( 'driver' === $drift_kind ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select a foreign canary solely inside this bounded synthetic callback.
					$GLOBALS['wpdb'] = $successor;
				} else {
					$GLOBALS['actor'] = 8;
				}
				return $result;
			},
		);
		$result                     = $service->save_versions( 2, array( array( 'id' => 7 ) ), $drive, 'folder' );
		flp_assert( 1 === $drift_calls && is_wp_error( $result ) && 500 === $result->get_error_data()['status'] && ! in_array( 'retire', $db->events, true ) && array() === $drive->moves, 'Postwrite context drift returns finite failure without false success, retirement or conversion.' );
		flp_assert( get_object_vars( $successor ) === $successor_before && false === $db->suppress_errors, 'Only original suppression is restored; successor native I/O, diagnostics, suppression and transaction controls remain untouched.' );
		if ( $borrowed ) {
			flp_assert( $db->active && ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) && isset( $db->versions[100] ), 'Borrowed context drift leaves caller transaction ownership and pending reference writes intact.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} else {
			flp_assert( ! $db->active && ! in_array( 'commit', $db->events, true ) && 1 === count( array_keys( $db->events, 'rollback', true ) ), 'Owned context drift rolls back only the original connection once.' );
		}
		flp_assert( $before === $db->versions && ! $db->active, 'Original owned or caller rollback restores exact source/reference/track rows after postwrite drift.' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore fixture globals after inspecting the untouched successor canary.
		$GLOBALS['wpdb']  = $db;
		$GLOBALS['actor'] = 7;
	}
}

// Partial and complete version updates preserve omitted stored metadata.
foreach ( array(
	array(
		'name'     => 'partial update keeps omitted version metadata',
		'stored'   => array(
			'version_role'   => 'dub',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Director cut',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
		'payload'  => array(
			'id'            => 7,
			'variant_label' => 'Revised label',
		),
		'expected' => array(
			'version_role'   => 'dub',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Revised label',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
	),
	array(
		'name'     => 'omitted version fields keep all stored values',
		'stored'   => array(
			'version_role'   => 'transcript',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Original transcript',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
		'payload'  => array( 'id' => 7 ),
		'expected' => array(
			'version_role'   => 'transcript',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Original transcript',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
	),
	array(
		'name'     => 'complete update replaces every supplied field',
		'stored'   => array(
			'version_role'   => 'dub',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Director cut',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
		'payload'  => array(
			'id'             => 7,
			'version_role'   => 'transcript',
			'timeline_group' => 'second',
			'variant_label'  => 'Transcript label',
			'is_primary'     => 0,
			'language_code'  => 'fr',
		),
		'expected' => array(
			'version_role'   => 'transcript',
			'timeline_group' => 'second',
			'variant_label'  => 'Transcript label',
			'is_primary'     => 0,
			'language_code'  => 'fr',
		),
	),
	array(
		'name'     => 'complete update can clear explicit fields',
		'stored'   => array(
			'version_role'   => 'dub',
			'timeline_group' => 'alt-cut',
			'variant_label'  => 'Director cut',
			'is_primary'     => 1,
			'language_code'  => 'de',
		),
		'payload'  => array(
			'id'             => 7,
			'version_role'   => 'main',
			'timeline_group' => 'original',
			'variant_label'  => '',
			'is_primary'     => false,
			'language_code'  => null,
		),
		'expected' => array(
			'version_role'   => 'main',
			'timeline_group' => 'original',
			'variant_label'  => '',
			'is_primary'     => 0,
			'language_code'  => null,
		),
	),
) as $case ) {
	$db     = flp_reset();
	$before = array_merge( $db->versions[7], $case['stored'] );
	$db->versions[7] = $before;
	flp_assert( true === $service->save_versions( 2, array( $case['payload'] ) ), 'Version metadata case saves: ' . $case['name'] . '.' );
	foreach ( $case['expected'] as $field => $value ) {
		flp_assert( $value === $db->versions[7][ $field ], 'Version metadata case persists ' . $field . ': ' . $case['name'] . '.' );
	}
	foreach ( array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'readiness_status', 'source_hash' ) as $field ) {
		flp_assert( $before[ $field ] === $db->versions[7][ $field ], 'Version metadata case retains ' . $field . ': ' . $case['name'] . '.' );
	}
}

// An edition that waits to be published (ADR-0209): no save of the form publishes it.
foreach ( array(
	'media_version_waiting_primary' => array( 'is_primary' => true ),
	'media_version_waiting_role'    => array( 'version_role' => 'subtitle' ),
) as $code => $asked ) {
	$db              = flp_reset();
	$db->versions[7] = flp_row( array( 'readiness_status' => 'waiting' ) );
	$before          = $db->versions;
	flp_error( $service->save_versions( 2, array( array( 'id' => 7 ) + $asked ) ), $code );
	flp_assert( $before === $db->versions, "A refused waiting edition is left as it was: $code." );
}
$db              = flp_reset();
$db->versions[7] = flp_row( array( 'readiness_status' => 'waiting' ) );
flp_assert( true === $service->save_versions( 2, array( array( 'id' => 7, 'variant_label' => 'Checked' ) ) ), 'The form saves with a waiting edition on the item.' );
flp_assert( 'waiting' === $db->versions[7]['readiness_status'] && 'Checked' === $db->versions[7]['variant_label'], 'Saving leaves it waiting.' );

// Nor is it linked to another item, where nothing would hide it with its original.
$db                                  = flp_branch( 'reference_insert' );
$db->versions[7]['readiness_status'] = 'waiting';
$before                              = $db->versions;
flp_error( $service->save_versions( 2, $branches['reference_insert'] ), 'media_version_waiting' );
flp_assert( $before === $db->versions, 'No reference to a waiting edition is written.' );

// A published one is linked only to an item that says by what right.
$made_by_machine = array(
	'id'            => 1,
	'version_id'    => 7,
	'kind'          => 'text',
	'source_format' => 'pdf',
);
$db              = flp_branch( 'reference_insert' );
$db->editions    = array( $made_by_machine );
$before          = $db->versions;
flp_error( $service->save_versions( 2, $branches['reference_insert'] ), 'media_version_rights_missing' );
flp_assert( $before === $db->versions, 'No reference is written without the rights.' );
$db->items[2]['extra_data'] = '{"rights":{"basis":"own"}}';
flp_assert( true === $service->save_versions( 2, $branches['reference_insert'] ), 'With them it is linked.' );
$db              = flp_branch( 'reference_insert' );
$db->faults      = array( 'editions' => array( 'error' ) );
$before          = $db->versions;
flp_error( $service->save_versions( 2, $branches['reference_insert'] ), 'media_reference_save_failed' );
flp_assert( $before === $db->versions, 'Records that cannot be read never count as none.' );

echo "Media version persistence regression passed ({$GLOBALS['flp_checks']} assertions: claim/reference/URL/YouTube, reads/writes/readback, ownership, private preflight, canonical retirement, partial batches).\n";
