<?php
// Stateful, disposable wpdb protocol fixture for the real reconciliation entrypoints.
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Standalone protocol fixture deliberately declares disjoint runtime fakes.
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_VERSION', '1.9.0' );
class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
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
function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}
function __( $v ) {
	return $v;
}
function free_library_normalize_language_code( $v, $fallback = 'und' ) {
	if ( ! empty( $GLOBALS['recon_normalize_throw'] ) ) {
		throw new RuntimeException( 'secret normalization' ); }
	return strtolower( trim( (string) $v ) ) ?: $fallback;
}
function current_time() {
	return '2026-10-02 12:00:00';
}
function wp_json_encode( $v ) {
	return json_encode( $v );
}
function free_library_bump_public_cache_version() {
	++$GLOBALS['recon_cache'];
	return $GLOBALS['wpdb']->fault(
		'cache_invalidation',
		static function () {
			$token = 'fixture-cache-' . $GLOBALS['recon_cache'];
			$GLOBALS['wpdb']->option_rows['free_library_public_cache_version'] = $token;
			$GLOBALS['recon_object_cache']                                     = $token;
			return $token;
		}
	);
}
/** Return the fixed public cache group.
 *
 * @return string Cache group.
 */
function free_library_public_cache_group() {
	return 'free_library_public'; }
/** Read the controlled fixed object-cache token.
 *
 * @param string $key Fixed key.
 * @param string $group Fixed group.
 * @return mixed Controlled cache value.
 */
function wp_cache_get( $key, $group ) {
	return $GLOBALS['wpdb']->fault( 'cache_object', static fn() => 'last_changed' === $key && 'free_library_public' === $group ? ( $GLOBALS['recon_object_cache'] ?? false ) : false ); }
/**
 * Read the controlled option cache independently of native configuration reads.
 *
 * @param string $name Option name.
 * @param mixed  $default_value Absent-row default.
 * @return mixed Fixture option value.
 */
function get_option( $name, $default_value = false ) {
	if ( 'free_library_google_drive_folder_id' === $name && array_key_exists( 'recon_cached_archive', $GLOBALS ) ) {
		return $GLOBALS['recon_cached_archive'];
	}
	if ( 'free_library_public_cache_version' === $name ) {
		return $GLOBALS['wpdb']->fault( 'cache_get_option', static fn() => $GLOBALS['wpdb']->option_rows[ $name ] ?? $default_value );
	}
	return $GLOBALS['wpdb']->option_rows[ $name ] ?? $default_value;
}
/** Protocol fake for the existing item storage coordinator. */
class Free_Library_Media_Storage_Migration {
	/**
	 * Acquire this single fixture item lock.
	 *
	 * @param int $item_id Exact item.
	 * @return mixed Controlled native admission protocol.
	 */
	public static function acquire_item_storage_lock( $item_id ) {
		$db = $GLOBALS['wpdb'];
		return $db->fault(
			'lock_acquire',
			static function () use ( $db, $item_id ) {
				$db->locks[ $item_id ] = ( $db->locks[ $item_id ] ?? 0 ) + 1;
				return true;
			}
		);
	}
	/**
	 * Release only the corresponding fixture acquisition.
	 *
	 * @param int $item_id Exact item.
	 * @return mixed Controlled release fault.
	 */
	public static function release_item_storage_lock( $item_id ) {
		$db = $GLOBALS['wpdb'];
		return $db->fault(
			'lock_release',
			static function () use ( $db, $item_id ) {
				unset( $db->locks[ $item_id ] );
				return null;
			}
		);
	}
}
/**
 * Capture actual SQL and storage ownership at the file/provider boundary.
 *
 * @param string $operation Effect operation.
 * @return void
 */
function recon_effect_observation( $operation ) {
	$db                        = $GLOBALS['wpdb'];
	$db->effect_observations[] = array(
		'operation' => $operation,
		'active'    => $db->transaction_active,
		'locks'     => $db->locks,
	);
}
function update_option( $name, $value ) {
	$db = $GLOBALS['wpdb'];
	return $db->fault(
		'option_write',
		function () use ( $db, $name, $value ) {
			$same                     = isset( $db->option_rows[ $name ] ) && $db->option_rows[ $name ] === $value;
			$db->option_rows[ $name ] = $value;
			return ! $same;
		}
	);
}
class Free_Library_Database {
	public static function instance() {
		return new self();
	}
	public function get_table_name( $name ) {
		++$GLOBALS['recon_tables'];
		return $GLOBALS['wpdb']->fault( 'table_resolution', static fn() => 'translations' === $name ? 'wp_free_library_item_translations' : 'wp_free_library_' . $name );
	}
}
class Free_Library_Migration {
	public static function run_result() {
		++$GLOBALS['recon_migration'];
		return $GLOBALS['recon_migration_result'] ?? true;
	}
}
class Free_Library_Media_Service {
	public function __construct() {
		recon_effect_observation( 'constructor' );
		$GLOBALS['wpdb']->fault(
			'effect_constructor',
			static function () {
				++$GLOBALS['recon_media'];
				return null;
			}
		);
	}
	public function canonicalize_subtitle_version() {
		recon_effect_observation( 'conversion' );
		return $GLOBALS['wpdb']->fault(
			'conversion',
			static function () {
				++$GLOBALS['recon_subtitle_canonicalize'];
				if ( $GLOBALS['recon_canonical_success'] ?? false ) {
					$patch = array(
						'file_type'           => 'text/vtt',
						'source_type'         => 'local_file',
						'source_value'        => 'fixture-canonical.vtt',
						'source_version_id'   => null,
						'is_encrypted'        => 0,
						'original_filename'   => 'de-original.vtt',
						'source_metadata'     => '{}',
						'source_hash'         => hash( 'sha256', 'fixture canonical bytes' ),
						'readiness_status'    => 'ready',
						'playback_compatible' => 1,
						'provider_managed'    => 1,
					);
					return isset( $GLOBALS['recon_canonical_patch'] ) ? $GLOBALS['recon_canonical_patch'] : $patch;
				}
				return new WP_Error( 'fixture_unavailable', 'private-host secret conversion unavailable' );
			}
		);
	}
	/**
	 * Return a controlled canonical completion result without provider I/O.
	 *
	 * @param int    $item_id Exact target.
	 * @param string $language Normalized language.
	 * @param string $timeline Timeline group.
	 * @param int    $keeper Exact keeper.
	 * @return mixed Controlled helper protocol value.
	 */
	public function enforce_canonical_subtitle( $item_id, $language, $timeline, $keeper ) {
		$GLOBALS['recon_canonical_calls'][] = array( $item_id, $language, $timeline, $keeper );
		if ( is_int( $GLOBALS['recon_canonical_result'] ) && $GLOBALS['recon_canonical_result'] >= 0 ) {
			foreach ( $GLOBALS['wpdb']->versions as $id => &$row ) {
				if ( $id !== $keeper && (int) $row['item_id'] === $item_id && 'subtitle' === $row['version_role'] && 'ready' === $row['readiness_status'] && $language === $row['language_code'] && $timeline === $row['timeline_group'] ) {
					$row['readiness_status'] = 'quarantined';
					$row['is_primary']       = 0;
				}
			}
		}
		return $GLOBALS['recon_canonical_result'];
	}
	public function validate_version_playback() {
		recon_effect_observation( 'playback' );
		return $GLOBALS['wpdb']->fault(
			'playback',
			static function () {
				return $GLOBALS['recon_playback_result'];
			}
		);
	}
}
/** Controlled SDK identity envelope. */
class Recon_Drive_File {
	/**
	 * Controlled identity.
	 *
	 * @var mixed
	 */
	private $identity;
	/**
	 * Store the controlled opaque identity.
	 *
	 * @param mixed $identity Controlled SDK field.
	 */
	public function __construct( $identity ) {
		$this->identity = $identity; }
	/**
	 * Return the controlled SDK identity.
	 *
	 * @return mixed Controlled getter protocol.
	 */
	public function getId() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- SDK compatibility method.
		return $GLOBALS['wpdb']->fault( 'drive_getter', fn() => $this->identity ); }
}
class_alias( 'Recon_Drive_File', 'Google\Service\Drive\DriveFile' );
class Free_Library_Google_Drive_API {
	public static function instance() {
		++$GLOBALS['recon_drive'];
		return $GLOBALS['wpdb']->fault( 'drive_factory', static fn() => new self() );
	}
	public function is_authorized() {
		return $GLOBALS['wpdb']->fault( 'drive_auth', static fn() => true );
	}
	/**
	 * Inspect a controlled source without provider I/O.
	 *
	 * @param string     $identity Opaque selected identity.
	 * @param string     $fields Requested SDK fields.
	 * @param mixed|null $not_found Receives whether the fixture signal is proved 404 absence.
	 * @return mixed Controlled provider protocol.
	 */
	public function get_file_details( $identity, $fields = 'id', &$not_found = null ) {
		$GLOBALS['recon_drive_calls'][] = array(
			'active' => $GLOBALS['wpdb']->transaction_active,
			'fields' => $fields,
		);
		$result = $GLOBALS['wpdb']->fault( 'drive_file', static fn() => '' !== $identity ? new WP_Error( 'fixture_missing', 'private-host secret' ) : null );
		if ( $result instanceof WP_Error && ! empty( $GLOBALS['recon_drive_not_found'] ) ) {
			$not_found = true;
		}
		return $result;
	}
}
class Recon_Youtube_DB {
	/**
	 * Whether optional quarantine readback is pending.
	 *
	 * @var bool
	 */
	public $drive_readback_pending = false;
	/**
	 * Whether a freshly inserted YouTube row awaits its existing readback.
	 *
	 * @var bool
	 */
	public $youtube_insert_pending = false;

	/**
	 * Caption bindings included in owned transaction rollback.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $bindings = array();
	/**
	 * Native language registry rows.
	 *
	 * @var array<array<string,mixed>>
	 */
	public $language_rows = array( array( 'language_code' => 'en' ), array( 'language_code' => 'de' ) );
	/**
	 * Explicit optional legacy table presence, or inferred fixture presence.
	 *
	 * @var bool|null
	 */
	public $translation_table_present = null;

	/**
	 * Acquired item lock counts.
	 *
	 * @var array<int,int>
	 */
	public $locks = array();
	/**
	 * Captured file/provider entry state.
	 *
	 * @var array<array<string,mixed>>
	 */
	public $effect_observations = array();
	/**
	 * Fixture SQL command sequence.
	 *
	 * @var array<string>
	 */
	public $sql_events = array();
	/**
	 * Whether the next owned version read is persistence proof.
	 *
	 * @var bool
	 */
	public $required_version_pending = false;
	/**
	 * Simulated session transaction completion setting.
	 *
	 * @var string
	 */
	public $completion_type = '';

	public $prefix             = 'wp_';
	public $options            = 'wp_options';
	public $last_error         = '';
	public $last_result        = array();
	public $insert_id          = 0;
	public $suppress_errors    = false;
	public $items              = array();
	public $versions           = array();
	public $translations       = array();
	public $events             = array();
	public $legacy_target_reads = array();
	public $faults             = array();
	public $next_id            = 100;
	public $transaction_active = false;
	public $probe_unknown      = false;
	public $schema_ready       = true;
	public $missing_columns    = array();
	private $snapshot          = null;
	private $savepoints        = array();
	private $diagnostic        = null;
	public function __construct() {
		$this->options     = 'wp_options';
		$this->option_rows = array(
			'free_library_public_cache_version'           => 'previous-cache',
			'free_library_version'                        => '1.6.0',
			'free_library_localization_migration_pending' => 'yes',
		);
	}
	public $option_rows = array();
	public function suppress_errors( $v = true ) {
		$old                   = $this->suppress_errors;
		$this->suppress_errors = $v;
		return $old;
	}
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
	public function fault( $label, $normal ) {
		$this->events[] = $label;
		if ( empty( $this->faults[ $label ] ) ) {
			return $normal();
		}
		$fault = array_shift( $this->faults[ $label ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'password=secret provider locator' );
		}
		if ( 'error' === $fault ) {
			$r                = $normal();
			$this->last_error = 'mysql://user:secret@private-host';
			return $r;
		}
		return $fault;
	}
	private function valid( $v ) {
		return is_string( $v ) && ! in_array( strtolower( trim( $v ) ), array( '', '0', 'null', 'undefined' ), true );
	}
	private function candidate( $item, $identity = null, $eligible = true ) {
		$rows = array_filter(
			$this->versions,
			function ( $r ) use ( $item, $identity, $eligible ) {
				return (int) $r['item_id'] === $item && 'youtube' === strtolower( $r['source_type'] ) && ( $identity === null || $identity === $r['source_value'] ) && ( ! $eligible || ( 'ready' === strtolower( $r['readiness_status'] ) && in_array( strtolower( $r['version_role'] ), array( 'main', 'dub' ), true ) && $this->valid( $r['source_value'] ) ) );
			}
		);
		usort( $rows, fn( $a, $b )=>( $b['is_primary'] <=> $a['is_primary'] ) ?: ( $a['id'] <=> $b['id'] ) );
		return array_slice( $rows, 0, 1 );
	}
	public function get_row( $sql, $output = null ) {
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			return $this->diagnostic === null ? null : array( 'Code' => $this->diagnostic );
		}
		$this->query( $sql );
		$row = $this->last_result[0] ?? null;
		return ARRAY_A === $output && $row ? (array) $row : $row;
	}
	public function get_var( $sql ) {
		$sql              = str_replace( '`', '', $sql );
		$this->last_error = '';
		if ( str_starts_with( $sql, 'SHOW COLUMNS' ) ) {
			preg_match( "/LIKE '([^']+)'/", $sql, $m );
			return $this->schema_ready && ! in_array( $m[1], $this->missing_columns, true ) ? 'column' : null;
		}
		if ( preg_match( "/SHOW TABLES LIKE '([^']+)'/", $sql, $m ) ) {
			return 'wp_free_library_item_translations' === $m[1] && empty( $this->translations ) ? null : $m[1];
		}
		if ( str_contains( $sql, 'COUNT(*)' ) ) {
			return $this->fault( 'other_audit', fn()=>$this->legacy_count( $sql ) );
		}
		if ( str_starts_with( $sql, 'SELECT id FROM' ) && str_contains( $sql, "source_type='youtube'" ) ) {
			preg_match( '/item_id\s*=\s*(\d+)/', $sql, $m );
			preg_match( "/source_value\s*=\s*'([^']+)'/", $sql, $v );
			foreach ( $this->versions as $r ) {
				if ( (int) $r['item_id'] === (int) $m[1] && 'youtube' === $r['source_type'] && strcasecmp( $r['source_value'], $v[1] ) === 0 ) {
					return $r['id'];
				}
			}
			return null;
		}
		if ( str_starts_with( $sql, 'SELECT readiness_status FROM' ) ) {
			preg_match( '/WHERE id\s*=\s*(\d+)/', $sql, $m );
			return $this->versions[ (int) $m[1] ]['readiness_status'] ?? null;
		}
		if ( str_starts_with( $sql, 'SELECT source_value FROM' ) ) {
			preg_match( '/item_id\s*=\s*(\d+)/', $sql, $m );
			return $this->candidate( (int) $m[1] )[0]['source_value'] ?? null;
		}
		return null;
	}
	private function legacy_count( $sql ) {
		if ( str_contains( $sql, 'NOT EXISTS' ) ) {
			return count(
				array_filter(
					$this->items,
					function ( $i ) {
						if ( ! $this->valid( $i['youtube_id'] ) ) {
							return false;
						}
						foreach ( $this->versions as $v ) {
							if ( (int) $v['item_id'] === (int) $i['id'] && 'youtube' === $v['source_type'] && strcasecmp( $v['source_value'], $i['youtube_id'] ) === 0 ) {
											return false;
							}
						}
						return true;
					}
				)
			);
		}
		if ( preg_match( '/COUNT\(\*\) FROM wp_free_library_items$/', $sql ) ) {
			return count( $this->items );
		}
		if ( preg_match( '/COUNT\(\*\) FROM wp_free_library_item_versions$/', $sql ) ) {
			return count( $this->versions );
		}
		if ( str_contains( $sql, "source_type='google_drive'" ) ) {
			return count( array_filter( $this->versions, fn( $v )=>'google_drive' === $v['source_type'] ) );
		}
		return 0;
	}
	/**
	 * Count the fixed generic audit predicates over retained fixture rows.
	 *
	 * @param string $sql Reviewed SQL.
	 * @return int Exact count.
	 */
	private function audit_count( $sql ) {
		if ( str_ends_with( $sql, 'FROM wp_free_library_items' ) ) {
			return count( $this->items ); }
		if ( str_ends_with( $sql, 'FROM wp_free_library_item_versions' ) ) {
			return count( $this->versions ); }
		$rows = array_filter(
			$this->versions,
			function ( $row ) use ( $sql ) {
				if ( str_contains( $sql, 'LEFT JOIN' ) ) {
					return (int) $row['item_id'] > 0 && ! isset( $this->items[ (int) $row['item_id'] ] ) && ( ! str_contains( $sql, "readiness_status!='quarantined'" ) || 'quarantined' !== $row['readiness_status'] ); }
				if ( str_contains( $sql, "WHERE source_type='google_drive'" ) ) {
					return 'google_drive' === strtolower( (string) $row['source_type'] ) && $this->valid( $row['source_value'] ); }
				if ( str_contains( $sql, 'version_role NOT IN' ) ) {
					return ! in_array( strtolower( (string) $row['version_role'] ), array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ); }
				if ( str_contains( $sql, 'playback_compatible=0' ) ) {
					return 0 === (int) $row['playback_compatible'] && in_array( $row['source_type'], array( 'local_file', 'media_library_id', 'google_drive' ), true ) && in_array( $row['version_role'], array( 'main', 'dub' ), true ) && ( in_array( strtolower( $row['file_type'] ), array( 'mp4', 'video/mp4' ), true ) || preg_match( '/\.mp4$/i', (string) $row['original_filename'] ) ); }
				if ( str_contains( $sql, "version_role='subtitle'" ) ) {
					return 'subtitle' === $row['version_role'] && 'ready' === $row['readiness_status'] && ( str_contains( $sql, 'GROUP BY' ) || 'local_file' !== $row['source_type'] || 'text/vtt' !== strtolower( $row['file_type'] ) || ! preg_match( '/\.vtt$/i', (string) $row['original_filename'] ) || ! $row['source_hash'] || ( str_contains( $sql, 'SHA2(' ) && hash( 'sha256', (string) $row['source_type'] . ':' . (string) $row['source_value'] ) === $row['source_hash'] ) ); }
				return ! $this->valid( $row['source_value'] );
			}
		);
		if ( str_contains( $sql, 'GROUP BY' ) ) {
			$groups = array();
			foreach ( $rows as $row ) {
				$key            = $row['item_id'] . '|' . $row['timeline_group'] . '|' . $row['language_code'];
				$groups[ $key ] = ( $groups[ $key ] ?? 0 ) + 1; }
			return count( array_filter( $groups, static fn( $count ) => $count > 1 ) );
		}
		return count( $rows );
	}
	public function get_results( $sql, $output = null ) {
		$sql              = str_replace( '`', '', $sql );
		$this->last_error = '';
		if ( str_contains( $sql, 'FROM wp_free_library_item_translations' ) ) {
			return array_values( $this->translations );
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_versions' ) && str_contains( $sql, 'source_metadata' ) && str_contains( $sql, 'ORDER BY id DESC' ) ) {
			$this->events[] = 'legacy_candidate';
			preg_match( '/item_id\s*=\s*(\d+)/', $sql, $item );
			preg_match( "/version_role\s*=\s*'([^']*)'/", $sql, $role );
			preg_match( "/language_code\s*=\s*'([^']*)'/", $sql, $language );
			$candidates = array_values(
				array_filter(
					$this->versions,
					static function ( $row ) use ( $item, $role, $language ) {
						return (int) $row['item_id'] === (int) ( $item[1] ?? 0 )
							&& (string) $row['version_role'] === (string) ( $role[1] ?? '' )
							&& (string) $row['language_code'] === (string) ( $language[1] ?? '' );
					}
				)
			);
			usort( $candidates, static fn( $a, $b ) => (int) $b['id'] <=> (int) $a['id'] );
			return array_map(
				static fn( $row ) => array_intersect_key( $row, array_flip( array( 'id', 'source_type', 'source_value', 'source_metadata' ) ) ),
				$candidates
			);
		}
		if ( str_contains( $sql, "source_type='google_drive'" ) && str_contains( $sql, 'SELECT id, source_value' ) ) {
			return array_values( array_filter( $this->versions, fn( $v )=>'google_drive' === $v['source_type'] && ( ! str_contains( $sql, 'readiness_status NOT IN' ) || ! in_array( $v['readiness_status'], array( 'quarantined', 'trashed', 'pending_delete' ), true ) ) ) );
		}
		if ( str_contains( $sql, "version_role='subtitle'" ) ) {
			return array();
		}
		if ( str_contains( $sql, 'FROM wp_free_library_items' ) ) {
			return array_values( array_filter( $this->items, fn( $i )=> ! str_contains( $sql, 'youtube_id IS NOT NULL' ) || $this->valid( $i['youtube_id'] ) ) );
		}
		if ( str_contains( $sql, 'SELECT * FROM wp_free_library_item_versions' ) ) {
			return $this->fault( 'other_rows', fn()=>array_values( $this->versions ) );
		}
		return array();
	}
	public function get_col( $sql ) {
		if ( str_contains( $sql, 'SELECT language_code' ) ) {
			return array( 'en', 'de' );
		}
		if ( str_starts_with( $sql, 'SELECT id FROM wp_free_library_items' ) ) {
			return array_keys( $this->items );
		}
		return array();
	}
	public function query( $sql ) {
		$this->last_error = '';
		$sql              = str_replace( '`', '', $sql );
		$this->sql_events[] = $sql;
		if ( str_starts_with( $sql, 'SELECT id FROM wp_free_library_items' ) && preg_match( '/\bWHERE\s+id\s*=\s*[1-9][0-9]*\s+FOR UPDATE\b/i', $sql ) ) {
			$this->legacy_target_reads[] = array(
				'sql'                => $sql,
				'transaction_active' => $this->transaction_active,
			);
		}
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return $this->fault(
				'probe_save',
				function () use ( $sql ) {
					if ( $this->probe_unknown ) {
						$this->last_error = 'probe unavailable';
						return false;
					}
					if ( $this->transaction_active ) {
						$this->savepoints[ substr( $sql, 10 ) ] = true;
					}
					return 0;
				}
			);
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			return $this->fault(
				'probe_release',
				function () use ( $sql ) {
					$name = substr( $sql, 18 );
					if ( ! isset( $this->savepoints[ $name ] ) ) {
						$this->last_error = 'savepoint missing';
						$this->diagnostic = 1305;
						return false;
					}unset( $this->savepoints[ $name ] );
					return 0;
				}
			);
		}
		if ( 'START TRANSACTION' === $sql ) {
			return $this->fault(
				'start',
				function () {
					$this->snapshot           = array( $this->items, $this->versions, $this->next_id, $this->bindings );
					$this->transaction_active = true;
					return 0;
				}
			);
		}
		if ( 'COMMIT' === $sql || 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			return $this->fault(
				'commit',
				function () use ( $sql ) {
					if ( 'COMMIT' === $sql && 'CHAIN' === $this->completion_type ) {
						return 0; }
					if ( 'COMMIT' === $sql && 'RELEASE' === $this->completion_type ) {
						throw new RuntimeException( 'session released' ); }
					$this->snapshot           = null;
					$this->savepoints         = array();
					$this->transaction_active = false;
					return 0;
				}
			);
		}
		if ( 'ROLLBACK' === $sql || 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			return $this->fault(
				'rollback',
				function () {
					if ( $this->snapshot !== null ) {
						[$this->items,$this->versions,$this->next_id,$this->bindings] = $this->snapshot;
					}
					$this->snapshot           = null;
					$this->savepoints         = array();
					$this->transaction_active = false;
					return 0;
				}
			);
		}
		if ( str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, 'SET readiness_status =' ) ) {
			$this->drive_readback_pending = true;
			return $this->fault(
				'drive_write',
				function () use ( $sql ) {
					preg_match( '/WHERE id = (\d+) AND item_id = (\d+)/', $sql, $identity );
					preg_match( "/CAST\(source_type AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $source );
					preg_match( "/CAST\(source_value AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $value );
					preg_match( "/AND readiness_status = '([^']*)'/", $sql, $status );
					$version_id = (int) $identity[1];
					$row        = $this->versions[ $version_id ] ?? null;
					if ( ! $row || (int) $row['item_id'] !== (int) $identity[2] || $row['source_type'] !== $source[1] || $row['source_value'] !== $value[1] || $row['readiness_status'] !== $status[1] ) {
						return 0;
					}
					$this->versions[ $version_id ] = array_merge(
						$row,
						array(
							'readiness_status'    => 'quarantined',
							'is_primary'          => 0,
							'playback_compatible' => 0,
							'provider_managed'    => 0,
						)
					);
					return 1;
				}
			);
		}
		if ( str_starts_with( $sql, 'UPDATE ' ) ) {
			return 0; }
		$required_readback = str_starts_with( $sql, 'SELECT * FROM wp_free_library_item_versions' ) && str_contains( $sql, 'AND item_id =' );
		$label             = $required_readback && $this->required_version_pending ? 'required_readback' : ( str_contains( $sql, 'AS issue_count' ) ? 'audit' : ( str_contains( $sql, 'option_name' ) ? 'option_read' : ( str_contains( $sql, 'SELECT id, youtube_id, language_code' ) ? 'legacy_items' : ( str_contains( $sql, 'SELECT id, youtube_id FROM' ) ? 'projection_readback' : ( str_starts_with( $sql, 'SELECT id FROM wp_free_library_items' ) && preg_match( '/\bWHERE\s+id\s*=\s*[1-9][0-9]*\s+FOR UPDATE\b/i', $sql ) ? 'legacy_target' : ( str_contains( $sql, 'SELECT id FROM wp_free_library_items' ) ? 'all_items' : ( str_contains( $sql, 'WHERE id =' ) || str_contains( $sql, 'WHERE id=' ) ? 'insert_readback' : ( str_contains( $sql, "AND readiness_status = 'ready'" ) ? 'candidate' : 'identity' ) ) ) ) ) ) ) );
		if ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE id =' ) ) {
			$label = str_contains( $sql, 'FOR UPDATE' ) ? 'effect_item_reproof' : 'effect_item';
		} elseif ( $required_readback && ! $this->required_version_pending ) {
			$label = str_contains( $sql, 'FOR UPDATE' ) ? 'effect_version_reproof' : 'effect_version';
		} elseif ( str_contains( $sql, "option_name = 'free_library_google_drive_folder_id'" ) ) {
			$label = 'archive_read';
		} elseif ( str_starts_with( $sql, 'SELECT id,item_id,language_code,timeline_group FROM' ) ) {
			$label = 'duplicates_rows';
		}
		if ( str_starts_with( $sql, 'SELECT language_code FROM' ) ) {
			$label = 'main_languages';
		} elseif ( preg_match( '/^SELECT id,language_code,(?:book_language|NULL AS book_language) FROM wp_free_library_items ORDER BY id ASC FOR UPDATE$/D', $sql ) ) {
			$label = 'main_items';
		} elseif ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_item_versions ORDER BY' ) ) {
			$label = 'main_versions';
		} elseif ( str_starts_with( $sql, 'SELECT id,language_code FROM' ) ) {
			$label = 'item_language_readback';
		} elseif ( str_starts_with( $sql, 'SELECT id,item_id,youtube_video_version_id,subtitle_version_id FROM' ) ) {
			$label = str_contains( $sql, 'WHERE id =' ) ? 'binding_readback' : 'main_bindings';
		} elseif ( str_starts_with( $sql, 'SELECT TABLE_NAME AS table_name' ) ) {
			$label = 'legacy_schema';
		} elseif ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_item_translations' ) ) {
			$label = 'main_translations';
		} elseif ( str_starts_with( $sql, 'SELECT id,item_id,version_role,language_code,source_type,source_value,source_metadata' ) ) {
			$label = 'legacy_candidate';
		}
		if ( str_contains( $sql, 'information_schema.COLUMNS' ) ) {
			$label = str_contains( $sql, "CAST('book_language' AS BINARY)" ) ? ( $this->transaction_active ? 'main_legacy_language_column' : 'audit_legacy_language_column' ) : ( str_contains( $sql, "CAST('youtube_id' AS BINARY)" ) ? 'audit_legacy_youtube_column' : 'audit_columns' );
		} elseif ( str_contains( $sql, 'information_schema.TABLES' ) && ! str_contains( $sql, "CAST('wp_free_library_item_translations' AS BINARY)" ) ) {
			$label = 'audit_tables';
		} elseif ( str_contains( $sql, 'COUNT(*) AS issue_count' ) && ! str_contains( $sql, 'FROM wp_free_library_items i ' ) ) {
			$label = 'generic_count';
		} elseif ( str_starts_with( $sql, 'SELECT id, ' ) && str_contains( $sql, 'book_language FROM' ) ) {
			$label = 'audit_item_languages';
		} elseif ( str_starts_with( $sql, 'SELECT id, language_code FROM' ) ) {
			$label = 'audit_version_languages';
		} elseif ( str_starts_with( $sql, 'SELECT id,item_id,language_code,' ) && str_contains( $sql, "WHERE version_role='subtitle'" ) ) {
			$label = 'audit_subtitles';
		} elseif ( str_starts_with( $sql, "SELECT * FROM wp_free_library_item_versions WHERE source_type='google_drive'" ) ) {
			$label = 'audit_drive';
		} elseif ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_item_versions WHERE id =' ) && ! str_contains( $sql, 'AND item_id' ) ) {
			$label                        = $this->youtube_insert_pending ? 'insert_readback' : ( $this->drive_readback_pending ? 'drive_readback' : 'drive_current' );
			$this->youtube_insert_pending = false;
			$this->drive_readback_pending = false;
		} elseif ( preg_match( "/option_name\s*=\s*'free_library_public_cache_version'/", $sql ) ) {
			$label = 'cache_option';
		}
		if ( 'required_readback' === $label ) {
			$this->required_version_pending = false;
		}

		return $this->fault(
			$label,
			function () use ( $sql, $label ) {
				$rows = array();
				if ( in_array( $label, array( 'audit_tables', 'audit_columns', 'audit_legacy_language_column', 'main_legacy_language_column', 'audit_legacy_youtube_column' ), true ) ) {
					preg_match( "/CAST\(TABLE_NAME AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $table );
					if ( 'audit_tables' === $label ) {
						$rows = array( array( 'table_name' => $table[1] ) );
					} else {
						preg_match( "/CAST\(COLUMN_NAME AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $column );
						$rows = $this->schema_ready && ! in_array( $column[1], $this->missing_columns, true ) ? array(
							array(
								'table_name'  => $table[1],
								'column_name' => $column[1],
							),
						) : array();
					}
				} elseif ( 'generic_count' === $label ) {
					$rows = array( array( 'issue_count' => $this->audit_count( $sql ) ) );
				} elseif ( 'audit_item_languages' === $label || 'main_items' === $label ) {
					if ( in_array( 'book_language', $this->missing_columns, true ) && ! str_contains( $sql, 'NULL AS book_language' ) ) {
						$this->last_error  = 'fixture absent optional language column';
						$this->last_result = array();
						return false;
					}
					$items = $this->items;
					if ( 'main_items' === $label ) {
						ksort( $items );
					}
					$rows = array_map(
						static function ( $row ) use ( $sql ) {
							$fields = array_intersect_key( $row, array_flip( array( 'id', 'language_code', 'book_language' ) ) );
							foreach ( array( 'language_code', 'book_language' ) as $column ) {
								if ( str_contains( $sql, 'NULL AS ' . $column ) ) {
									$fields[ $column ] = null;
								}
							}
							return $fields;
						},
						array_values( $items )
					);
				} elseif ( 'audit_version_languages' === $label ) {
					$rows = array_values( $this->versions );
				} elseif ( 'audit_subtitles' === $label ) {
					$rows = array_values( array_filter( $this->versions, static fn( $row ) => 'subtitle' === $row['version_role'] ) );
				} elseif ( 'audit_drive' === $label ) {
					$rows = array_values( array_filter( $this->versions, static fn( $row ) => 'google_drive' === strtolower( (string) $row['source_type'] ) && ( ! str_contains( $sql, 'readiness_status NOT IN' ) || ! in_array( $row['readiness_status'], array( 'quarantined', 'trashed', 'pending_delete' ), true ) ) ) );
				} elseif ( in_array( $label, array( 'drive_current', 'drive_readback' ), true ) ) {
					preg_match( '/WHERE id = (\d+)/', $sql, $identity );
					$rows = isset( $this->versions[ (int) $identity[1] ] ) ? array( $this->versions[ (int) $identity[1] ] ) : array();
				} elseif ( 'cache_option' === $label ) {
					$rows = isset( $this->option_rows['free_library_public_cache_version'] ) ? array(
						array(
							'option_name'  => 'free_library_public_cache_version',
							'option_value' => $this->option_rows['free_library_public_cache_version'],
						),
					) : array();
				} elseif ( 'main_languages' === $label ) {
					$rows = $this->language_rows;

				} elseif ( 'main_versions' === $label ) {
					$versions = $this->versions;
					ksort( $versions );
					$rows = array_values( $versions );
				} elseif ( 'item_language_readback' === $label ) {
					preg_match( '/WHERE id = (\d+)/', $sql, $identity );
					if ( isset( $this->items[ (int) $identity[1] ] ) ) {
						$rows = array( array_intersect_key( $this->items[ (int) $identity[1] ], array_flip( array( 'id', 'language_code' ) ) ) );
					}
				} elseif ( 'main_bindings' === $label ) {
					$bindings = $this->bindings;
					ksort( $bindings );
					$rows = array_values( array_filter( $bindings, static fn( $row ) => 0 === (int) $row['item_id'] ) );
				} elseif ( 'binding_readback' === $label ) {
					preg_match( '/WHERE id = (\d+)/', $sql, $identity );
					$rows = isset( $this->bindings[ (int) $identity[1] ] ) ? array( $this->bindings[ (int) $identity[1] ] ) : array();
				} elseif ( 'legacy_schema' === $label ) {
					$present = $this->translation_table_present ?? ! empty( $this->translations );
					$rows    = $present ? array( array( 'table_name' => 'wp_free_library_item_translations' ) ) : array();
				} elseif ( 'main_translations' === $label ) {
					$translations = $this->translations;
					ksort( $translations );
					$rows = array_values( array_filter( $translations, static fn( $row ) => in_array( $row['source_type'], array( 'google_drive', 'media_library_id', 'local_file', 'url' ), true ) ) );
				} elseif ( 'legacy_candidate' === $label ) {
					preg_match( '/item_id = (\d+)/', $sql, $owner );
					preg_match( "/CAST\(version_role AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $role );
					preg_match( "/CAST\(language_code AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $language );
					$rows = array_values( array_filter( $this->versions, static fn( $row ) => (int) $row['item_id'] === (int) $owner[1] && $row['version_role'] === $role[1] && $row['language_code'] === $language[1] ) );
					usort( $rows, static fn( $a, $b ) => (int) $b['id'] <=> (int) $a['id'] );
					$rows = array_map( static fn( $row ) => array_intersect_key( $row, array_flip( array( 'id', 'item_id', 'version_role', 'language_code', 'source_type', 'source_value', 'source_metadata' ) ) ), $rows );
				} elseif ( in_array( $label, array( 'effect_item', 'effect_item_reproof' ), true ) ) {
					preg_match( '/WHERE id\s*=\s*(\d+)/', $sql, $m );
					$rows = isset( $this->items[ (int) $m[1] ] ) ? array( $this->items[ (int) $m[1] ] ) : array();
				} elseif ( 'duplicates_rows' === $label ) {
					$rows = array_values( array_filter( $this->versions, static fn( $row ) => (int) $row['item_id'] > 0 && 'subtitle' === $row['version_role'] && 'ready' === $row['readiness_status'] ) );
					usort(
						$rows,
						static function ( $a, $b ) {
							$primary = $b['is_primary'] <=> $a['is_primary'];
							$date    = $b['date_created'] <=> $a['date_created'];
							return 0 !== $primary ? $primary : ( 0 !== $date ? $date : ( $b['id'] <=> $a['id'] ) );
						}
					);
					$rows = array_map( static fn( $row ) => array_intersect_key( $row, array_flip( array( 'id', 'item_id', 'language_code', 'timeline_group' ) ) ), $rows );
				} elseif ( 'audit' === $label ) {
					if ( in_array( 'youtube_id', $this->missing_columns, true ) && str_contains( $sql, 'i.youtube_id' ) ) {
						$this->last_error  = 'fixture absent optional YouTube column';
						$this->last_result = array();
						return false;
					}
					$count = 0;
					foreach ( $this->items as $i ) {
						$alias                = $i['youtube_id'] ?? null;
						$missing              = $this->valid( $alias ) && ! $this->candidate( (int) $i['id'], $alias, false );
								$conflict     = $this->valid( $alias ) && $this->candidate( (int) $i['id'], $alias, false ) && ! $this->candidate( (int) $i['id'], $alias );
								$winner       = $this->candidate( (int) $i['id'] )[0] ?? null;
								$value        = $winner['source_value'] ?? null;
								$noncanonical = $winner !== null && ( 'youtube' !== $winner['source_type'] || ! in_array( $winner['version_role'], array( 'main', 'dub' ), true ) || 'ready' !== $winner['readiness_status'] );
								$drift        = ( str_contains( $sql, 'i.youtube_id' ) && null !== $alias && $alias !== $value ) || ( str_contains( $sql, 'CAST(v.source_type AS BINARY)' ) && $noncanonical );
								$count       += str_contains( $sql, 'CAST(v.source_type AS BINARY)' ) ? $drift : ( str_contains( $sql, ' AND EXISTS (' ) ? $conflict : $missing );
					} $rows = array( array( 'issue_count' => (string) $count ) );
				} elseif ( 'legacy_items' === $label ) {
					$rows = array_values( array_filter( $this->items, fn( $i )=>$this->valid( $i['youtube_id'] ) ) );
				} elseif ( 'all_items' === $label ) {
					$ids = array_keys( $this->items );
							sort( $ids );
							$rows = array_map( fn( $id )=>array( 'id' => $id ), $ids );
				} elseif ( 'legacy_target' === $label ) {
					preg_match( '/WHERE id\s*=\s*(\d+)/', $sql, $target );
					$target_id = (int) ( $target[1] ?? 0 );
					if ( isset( $this->items[ $target_id ] ) ) {
						$rows = array( array( 'id' => $this->items[ $target_id ]['id'] ?? $target_id ) );
					}
				} elseif ( 'projection_readback' === $label ) {
					preg_match( '/WHERE id\s*=\s*(\d+)/', $sql, $m );
					if ( isset( $this->items[ (int) $m[1] ] ) ) {
						$rows = array(
							array(
								'id'         => (int) $m[1],
								'youtube_id' => $this->items[ (int) $m[1] ]['youtube_id'],
							),
						);
					}
				} elseif ( in_array( $label, array( 'insert_readback', 'required_readback', 'effect_version', 'effect_version_reproof' ), true ) ) {
					preg_match( '/WHERE id\s*=\s*(\d+)/', $sql, $m );
					if ( isset( $this->versions[ (int) $m[1] ] ) ) {
						$rows = array( $this->versions[ (int) $m[1] ] );
						if ( preg_match( '/AND item_id = (\d+)/', $sql, $owner ) && (int) $rows[0]['item_id'] !== (int) $owner[1] ) {
							$rows = array(); }
					}
				} elseif ( 'option_read' === $label || 'archive_read' === $label ) {
					preg_match( "/option_name\s*=\s*'([^']+)'/", $sql, $m );
					if ( array_key_exists( $m[1], $this->option_rows ) ) {
						$rows = array(
							array(
								'option_name'  => $m[1],
								'option_value' => $this->option_rows[ $m[1] ],
							),
						);
					}
				} else {
					preg_match( '/item_id\s*=\s*(\d+)/', $sql, $m );
								preg_match( "/CAST\\(source_value AS BINARY\\)\\s*=\\s*CAST\\('([^']*)' AS BINARY\\)/", $sql, $v );
								$rows = $this->candidate( (int) $m[1], $v[1] ?? null, 'candidate' === $label );
				}
				$this->last_result = array_map( fn( $r )=> (object) $r, $rows );
				return count( $rows );
			}
		);
	}
	public function insert( $table, $data ) {
		$this->required_version_pending = array_key_exists( 'source_metadata', $data );
		$this->youtube_insert_pending   = ! $this->required_version_pending;
		return $this->fault(
			'insert',
			function () use ( $data ) {
				$this->insert_id                    = $this->next_id++;
				$this->versions[ $this->insert_id ] = recon_version( array_merge( $data, array( 'id' => $this->insert_id ) ) );
				return 1;
			}
		);
	}
	public function update( $table, $data, $where ) {
		if ( str_ends_with( $table, 'item_versions' ) && array_key_exists( 'language_code', $data ) ) {
			$this->events[] = 'version_language_update';
		}
		$this->required_version_pending = str_ends_with( $table, 'item_versions' );
		$projection = array_keys( $data ) === array( 'youtube_id' );
		$label                          = str_ends_with( $table, 'youtube_caption_bindings' ) ? 'binding_write' : ( array_keys( $data ) === array( 'language_code' ) && str_ends_with( $table, '_items' ) ? 'item_language_write' : ( $projection ? 'projection_write' : 'other_write' ) );
		return $this->fault(
			$label,
			function () use ( $table, $data, $where ) {
				$target = str_ends_with( $table, 'item_versions' ) ? 'versions' : ( str_ends_with( $table, 'youtube_caption_bindings' ) ? 'bindings' : 'items' );
				$id     = (int) $where['id'];
				if ( ! isset( $this->{$target}[ $id ] ) || ( isset( $where['item_id'] ) && (int) $this->{$target}[ $id ]['item_id'] !== (int) $where['item_id'] ) ) {
					return 0;
				}
				$before                 = $this->{$target}[ $id ];
				$this->{$target}[ $id ] = array_merge( $before, $data );
				return $before === $this->{$target}[ $id ] ? 0 : 1;
			}
		);
	}
}
function recon_item( $extra = array() ) {
	return array_merge(
		array(
			'id'            => 1,
			'youtube_id'    => 'LegacyVideo',
			'language_code' => 'en',
			'book_language' => 'en',
		),
		$extra
	);
}
function recon_version( $extra = array() ) {
	return array_merge(
		array(
			'id'                  => 7,
			'item_id'             => 1,
			'author_id'           => 0,
			'is_encrypted'        => 0,
			'file_type'           => 'video',
			'source_type'         => 'youtube',
			'source_value'        => 'LegacyVideo',
			'language_code'       => 'en',
			'version_role'        => 'main',
			'timeline_group'      => 'original',
			'is_primary'          => 1,
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 0,
			'source_hash'         => hash( 'sha256', 'youtube:LegacyVideo' ),
			'source_version_id'   => null,
			'source_metadata'     => null,
			'original_filename'   => null,
			'date_created'        => '2026-10-02 12:00:00',
		),
		$extra
	);
}
function recon_reset( $items = true ) {
	$GLOBALS['wpdb'] = new Recon_Youtube_DB();
	if ( $items ) {
		$GLOBALS['wpdb']->items[1] = recon_item();
	}
	$GLOBALS['recon_cache']            = 0;
	$GLOBALS['recon_tables']           = 0;
	$GLOBALS['recon_migration']        = 0;
	$GLOBALS['recon_media']            = 0;
	$GLOBALS['recon_subtitle_canonicalize'] = 0;
	$GLOBALS['recon_canonical_success']     = false;
	unset( $GLOBALS['recon_canonical_patch'], $GLOBALS['recon_cached_archive'], $GLOBALS['recon_object_cache'], $GLOBALS['recon_normalize_throw'] );
	$GLOBALS['recon_drive_calls']      = array();
	$GLOBALS['recon_drive_not_found']  = true;
	$GLOBALS['recon_playback_result']  = true;
	$GLOBALS['recon_canonical_result'] = 0;
	$GLOBALS['recon_canonical_calls']  = array();
	$GLOBALS['recon_drive']            = 0;
	$GLOBALS['recon_migration_result'] = true;
	return $GLOBALS['wpdb'];
}
function recon_assert( $condition, $message ) {
	$GLOBALS['recon_checks'] = ( $GLOBALS['recon_checks'] ?? 0 ) + 1;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: $message\n" );
		exit( 1 );
	}}
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-reconciliation.php';
if ( in_array( '--red-verify', $argv, true ) ) {
	$db              = recon_reset();
	$db->versions[7] = recon_version( array( 'readiness_status' => 'quarantined' ) );
	$report          = Free_Library_Reconciliation::verify();
	recon_assert( empty( $report['verified'] ), 'conflicting quarantined exact legacy identity must block readiness promotion' );
	exit;
}

/**
 * Assert the shared finite failure envelope and confirmed-count semantics.
 *
 * @param array  $report Public reconciliation result.
 * @param string $code Expected finite error code.
 * @param bool   $rollback Whether owned rollback is required.
 * @param bool   $confirmed Whether earlier counts are confirmed.
 * @return void
 */
function recon_failure( $report, $code = 'reconciliation_failed', $rollback = true, $confirmed = false ) {
	recon_assert( ! empty( $report['errors'] ) && $code === $report['errors'][0]['code'], 'required failure reports finite expected code ' . $code );
	recon_assert( $confirmed ? ! empty( $report['updated'] ) : array() === $report['updated'], 'only confirmed earlier counters survive a required failure' );
	recon_assert( in_array( 'Earlier schema or media effects may remain; inspect the installation before retrying.', $report['warnings'], true ) && ( ( ! $GLOBALS['wpdb']->transaction_active && ! $GLOBALS['wpdb']->probe_unknown ) ? 1 : 0 ) === $GLOBALS['recon_cache'], 'Failed apply reports partial effects and invalidates cache once only on proven idle state' );
	recon_assert( ! str_contains( wp_json_encode( $report ), 'secret' ) && ! str_contains( wp_json_encode( $report ), 'private-host' ), 'reconciliation report exposes no SQL/provider/exception credentials' );
	recon_assert( 0 === $GLOBALS['recon_drive'], 'required main failure never enters optional provider work' );
	if ( $rollback ) {
		recon_assert( ! $GLOBALS['wpdb']->transaction_active, 'successful rollback is proved idle' );
	}
}
/**
 * Verify the public report for a failure following the main commit.
 *
 * @param array<string,mixed> $report Public outcome.
 * @param string              $code Expected finite code.
 * @param bool                $rollback Require an idle connection.
 * @return void
 */
function recon_detached_failure( $report, $code = 'reconciliation_failed', $rollback = true ) {
	recon_failure( $report, $code, $rollback, true );
	recon_assert( array() === $GLOBALS['wpdb']->locks, 'Detached failure releases its one acquired item lock.' );
}
function recon_normal( $db, $normal ) {
	return $normal();
}
function recon_translation( $extra = array() ) {
	return array_merge(
		array(
			'id'                => 31,
			'item_id'           => '1',
			'type'              => 'translation',
			'source_type'       => 'local_file',
			'source_value'      => 'fixture-translation',
			'is_encrypted'      => 0,
			'original_filename' => 'translation.docx',
			'language'          => 'de',
			'notes'             => 'fixture translation',
		),
		$extra
	);
}
class Recon_Private_Row {
	public $id            = 1;
	private $youtube_id   = 'LegacyVideo';
	public $language_code = 'en';
}
class Recon_Target_Subclass extends stdClass {
	public $id = 1;
}
class Recon_Target_Private_Row {
	private $id = 1;
}
// A canonical write must be confirmed before the helper can retire another track.
if ( in_array( '--red-persistence', $argv, true ) ) {
	$db                                 = recon_reset();
	$db->items[1]['youtube_id']         = null;
	$db->translations[31]               = recon_translation(
		array(
			'type'              => 'subtitle',
			'original_filename' => 'fixture.srt',
		)
	);
	$GLOBALS['recon_canonical_success'] = true;
	$db->faults['other_write']          = array( false );
	$report                             = Free_Library_Reconciliation::apply();
	recon_assert( array() === $GLOBALS['recon_canonical_calls'], 'Failed canonical UPDATE must not retire another subtitle.' );
	recon_failure( $report, 'reconciliation_failed' );
	exit;
}

// Existing normalization proves exactly the intended tuple before counting it.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->versions[7]            = recon_version(
	array(
		'language_code'  => 'EN',
		'timeline_group' => '',
		'version_role'   => 'translation',
	)
);
$report                     = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['versions_normalized'], 'Healthy existing normalization counts a proven patch.' );
recon_assert( 'en' === $db->versions[7]['language_code'] && 'original' === $db->versions[7]['timeline_group'] && 'translated_document' === $db->versions[7]['version_role'], 'Normalization stores all three intended tuple fields.' );

// Opaque encrypted versions are quarantined without detached conversion or playback work.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$encrypted_main             = recon_version(
	array(
		'author_id'           => 91,
		'is_encrypted'        => 1,
		'file_type'           => 'video/mp4',
		'source_type'         => 'local_file',
		'source_value'        => 'opaque-encrypted-main',
		'original_filename'   => 'opaque-main.mp4',
		'is_primary'          => 1,
		'readiness_status'    => 'ready',
		'playback_compatible' => 0,
		'provider_managed'    => 1,
		'source_hash'         => 'opaque-main-hash',
		'source_version_id'   => 204,
		'source_metadata'     => '{"opaque":"main"}',
	)
);
$encrypted_subtitle         = recon_version(
	array(
		'id'                  => 8,
		'author_id'           => 92,
		'is_encrypted'        => 1,
		'file_type'           => 'text/srt',
		'source_type'         => 'local_file',
		'source_value'        => 'opaque-encrypted-subtitle',
		'language_code'       => 'de',
		'version_role'        => 'subtitle',
		'original_filename'   => 'opaque-subtitle.srt',
		'is_primary'          => 1,
		'readiness_status'    => 'ready',
		'playback_compatible' => 0,
		'provider_managed'    => 1,
		'source_hash'         => 'opaque-subtitle-hash',
		'source_version_id'   => 205,
		'source_metadata'     => '{"opaque":"subtitle"}',
	)
);
$db->versions[7]            = $encrypted_main;
$db->versions[8]            = $encrypted_subtitle;
$db->versions[9]            = array_merge(
	$encrypted_subtitle,
	array(
		'id'                => 9,
		'language_code'     => 'zz',
		'source_value'      => 'opaque-encrypted-unknown-subtitle',
		'original_filename' => 'opaque-unknown-subtitle.srt',
		'source_hash'       => 'opaque-unknown-subtitle-hash',
		'source_version_id' => 206,
		'source_metadata'   => '{"opaque":"unknown"}',
	)
);
$report                     = Free_Library_Reconciliation::apply();
$expected_warnings          = array(
	array(
		'version_id' => 7,
		'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
	),
	array(
		'version_id' => 8,
		'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
	),
	array(
		'version_id' => 9,
		'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
	),
	array(
		'version_id'        => 9,
		'subtitle_language' => 'zz',
		'message'           => 'Subtitle language is unknown; assign a registered language before caption publication.',
	),
);
recon_assert(
	array() === $report['errors']
		&& 3 === $report['updated']['versions_normalized']
		&& 1 === $report['updated']['unknown_subtitles_quarantined'],
	'Encrypted existing versions complete quarantine and retain the unknown-language count.'
);
recon_assert(
	true === hash_equals(
		(string) wp_json_encode(
			array_merge(
				$encrypted_main,
				array(
					'readiness_status' => 'quarantined',
					'is_primary'       => 0,
				)
			)
		),
		(string) wp_json_encode( $db->versions[7] )
	)
		&& true === hash_equals(
			(string) wp_json_encode(
				array_merge(
					$encrypted_subtitle,
					array(
						'readiness_status' => 'quarantined',
						'is_primary'       => 0,
					)
				)
			),
			(string) wp_json_encode( $db->versions[8] )
		),
	'Encrypted existing main and subtitle rows preserve every other field while losing ready/primary state.'
);
recon_assert(
	true === hash_equals(
		(string) wp_json_encode(
			array_merge(
				$encrypted_subtitle,
				array(
					'id'                => 9,
					'language_code'     => 'zz',
					'source_value'      => 'opaque-encrypted-unknown-subtitle',
					'original_filename' => 'opaque-unknown-subtitle.srt',
					'source_hash'       => 'opaque-unknown-subtitle-hash',
					'source_version_id' => 206,
					'source_metadata'   => '{"opaque":"unknown"}',
					'readiness_status'  => 'quarantined',
					'is_primary'        => 0,
				)
			)
		),
		(string) wp_json_encode( $db->versions[9] )
	),
	'Encrypted unknown-language subtitle retains its warning and owned quarantine fields.'
);
recon_assert( $expected_warnings === $report['warnings'], 'Each retained encrypted existing version emits only the finite warning shape.' );
recon_assert(
	array() === $db->effect_observations
		&& array() === $GLOBALS['recon_canonical_calls']
		&& 0 === $GLOBALS['recon_subtitle_canonicalize']
		&& 0 === $GLOBALS['recon_media'],
	'Encrypted existing subtitle conversion and encrypted main playback never reach detached effects.'
);

foreach ( array( 0, 'error', true, '1', 2, 'throw' ) as $fault ) {
	$db                        = recon_reset();
	$db->versions[7]           = recon_version( array( 'language_code' => 'EN' ) );
	$before                    = $db->versions;
	$db->faults['other_write'] = array( $fault );
	$db->suppress_errors       = true;
	$report                    = Free_Library_Reconciliation::apply( true );
	recon_failure( $report, 'reconciliation_failed' );
	recon_assert( 1 === $report['errors'][0]['item_id'] && in_array( $report['errors'][0]['stage'], array( 'version_write', 'version_readback' ), true ), 'Failed version persistence has its finite item-specific stage.' );
	recon_assert( $before === $db->versions && true === $db->suppress_errors, 'Failed existing patch rolls back and restores prior suppression.' );
}
$db                              = recon_reset();
$db->versions[7]                 = recon_version();
$db->faults['other_write']       = array( 0 );
$db->faults['required_readback'] = array(
	static function ( $db, $normal ) {
		$result = $normal();
		foreach ( array( 'id', 'item_id', 'playback_compatible' ) as $field ) {
			$db->last_result[0]->$field = (string) $db->last_result[0]->$field;
		}
		return $result;
	},
);
$report                          = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['versions_normalized'], 'Native zero with exact current canonical integer fields confirms an unchanged patch.' );
foreach ( array(
	'error',
	static function ( $db, $normal ) {
		$result = $normal();
		$db->last_error = null;
		return $result;
	},
	static function ( $db, $normal ) {
		$result = $normal();
		$db->last_result[0]->language_code = 'EN';
		return $result;
	},
	static function ( $db, $normal ) {
		$result = $normal();
		$db->last_result[0]->item_id = 2;
		return $result;
	},
) as $fault ) {
	$db                              = recon_reset();
	$db->versions[7]                 = recon_version( array( 'language_code' => 'EN' ) );
	$before                          = $db->versions;
	$db->faults['required_readback'] = array( $fault );
	$report                          = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_failed' );
	recon_assert( 'version_readback' === $report['errors'][0]['stage'] && $before === $db->versions, 'Diagnostics, exact string drift and wrong ownership cannot confirm an existing patch.' );
}

// Backfill is required even for documents; stale insert IDs cannot fabricate success.
foreach ( array(
	false,
	0,
	'1',
	true,
	2,
	'error',
	static function ( $db, $normal ) {
		unset( $db, $normal );
		return 1;
	},
	static function ( $db, $normal ) {
		unset( $normal );
		$db->insert_id = '0100';
		return 1;
	},
) as $fault ) {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	$db->translations[31]       = recon_translation();
	$legacy                     = $db->translations;
	$db->insert_id              = 99;
	$db->faults['insert']       = array( $fault );
	$report                     = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_failed' );
	recon_assert( 'legacy_translation_insert' === $report['errors'][0]['stage'] && 1 === $report['errors'][0]['item_id'], 'Legacy INSERT failure is finite and identifies its exact target.' );
	recon_assert( array() === $db->versions && $legacy === $db->translations, 'Unproved INSERT stops and retains the legacy source.' );
}
foreach ( array(
	'error',
	static function ( $db, $normal ) {
		$result = $normal();
		$db->last_result[0]->source_metadata = '{}';
		return $result;
	},
	static function ( $db, $normal ) {
		$result = $normal();
		$db->last_result[0]->source_version_id = 42;
		return $result;
	},
) as $fault ) {
	$db                              = recon_reset();
	$db->items[1]['youtube_id']      = null;
	$db->translations[31]            = recon_translation();
	$db->faults['required_readback'] = array( $fault );
	$report                          = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_failed' );
	recon_assert( 'legacy_translation_insert_readback' === $report['errors'][0]['stage'] && array() === $db->versions, 'Legacy INSERT exact field and diagnostic proof precedes conversion or counting.' );
}

// Existing converted subtitles retain normalized tuple and the replay marker.
$db                                 = recon_reset();
$db->items[1]['youtube_id']         = null;
$marker                             = array(
	'id'           => 31,
	'source_type'  => 'local_file',
	'source_value' => 'fixture.srt',
);
$db->versions[7]                    = recon_version(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'fixture.srt',
		'file_type'         => 'srt',
		'original_filename' => 'fixture.srt',
		'source_hash'       => '',
		'language_code'     => 'DE',
		'timeline_group'    => '',
		'version_role'      => 'subtitle',
		'source_metadata'   => wp_json_encode( array( 'legacy_translation' => $marker ) ),
	)
);
$GLOBALS['recon_canonical_success'] = true;
$report                             = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['subtitles_canonicalized'], 'Healthy existing canonicalization counts after persistence.' );
recon_assert( 'de' === $db->versions[7]['language_code'] && 'original' === $db->versions[7]['timeline_group'] && json_decode( $db->versions[7]['source_metadata'], true )['legacy_translation'] === $marker, 'Existing canonicalization preserves its normalized track and legacy replay marker.' );

// A hash left by a failed pass (provider identity, not content) must never be
// accepted as a canonical subtitle digest.
$db              = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->versions[7] = recon_version(
	array(
		'version_role'      => 'subtitle',
		'readiness_status'  => 'ready',
		'source_type'       => 'local_file',
		'source_value'      => 'fixture.vtt',
		'file_type'         => 'text/vtt',
		'original_filename' => 'fixture.vtt',
		'source_hash'       => hash( 'sha256', 'local_file:fixture.vtt' ),
	)
);
$report = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && 1 === $report['counts']['noncanonical_ready_subtitles'], 'A provenance hash never passes as a canonical subtitle digest.' );
$GLOBALS['recon_canonical_success'] = true;
$report                             = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['subtitles_canonicalized'], 'A provenance hash is reconverted instead of accepted as canonical.' );

// Legacy canonical/quarantine writes must complete before canonical retirement.
foreach ( array( true, false ) as $canonical_success ) {
	foreach ( array( 0, false, 'error', '1' ) as $fault ) {
		$db                                 = recon_reset();
		$db->items[1]['youtube_id']         = null;
		$db->translations[31]               = recon_translation(
			array(
				'type'              => 'subtitle',
				'original_filename' => 'fixture.srt',
			)
		);
		$legacy                             = $db->translations;
		$GLOBALS['recon_canonical_success'] = $canonical_success;
		$db->faults['other_write']          = array( $fault );
		$report                             = Free_Library_Reconciliation::apply();
		recon_detached_failure( $report, 'reconciliation_failed' );
		recon_assert( array() === $GLOBALS['recon_canonical_calls'] && 1 === count( $db->versions ) && 'processing' === reset( $db->versions )['readiness_status'] && $legacy === $db->translations, 'Failed canonical or quarantine write never retires subtitles and owned rollback retains legacy source.' );
	}
}
$db                                 = recon_reset();
$db->items[1]['youtube_id']         = null;
$db->translations[31]               = recon_translation(
	array(
		'type'              => 'subtitle',
		'original_filename' => 'fixture.srt',
	)
);
$GLOBALS['recon_canonical_success'] = true;
$db->faults['required_readback']    = array( 'recon_normal', 'error' );
$report                             = Free_Library_Reconciliation::apply();
recon_detached_failure( $report, 'reconciliation_failed' );
recon_assert( 'effect_version_readback' === $report['errors'][0]['stage'] && array() === $GLOBALS['recon_canonical_calls'], 'Canonical UPDATE diagnostic readback never reaches retirement.' );
foreach ( array( array( 'file_type' => 'text/vtt' ), 'malformed' ) as $patch ) {
	$db                                 = recon_reset();
	$db->items[1]['youtube_id']         = null;
	$db->translations[31]               = recon_translation(
		array(
			'type'              => 'subtitle',
			'original_filename' => 'fixture.srt',
		)
	);
	$GLOBALS['recon_canonical_success'] = true;
	$GLOBALS['recon_canonical_patch']   = $patch;
	$report                             = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report, 'reconciliation_failed' );
	recon_assert( 'subtitle_canonical_result' === $report['errors'][0]['stage'] && array() === $GLOBALS['recon_canonical_calls'] && 1 === count( $db->versions ) && 'processing' === reset( $db->versions )['readiness_status'], 'Malformed canonical result fails before field UPDATE and subtitle retirement.' );
}

$db                      = recon_reset();
$db->translations[31]     = recon_translation();
$legacy_before           = $db->translations;
$report                  = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['legacy_translation_versions_backfilled'], 'a current legacy translation target imports its mapped document' );
$target_index = array_search( 'legacy_target', $db->events, true );
$candidate_index = array_search( 'legacy_candidate', $db->events, true );
$insert_indexes = array_keys( $db->events, 'insert', true );
$legacy_insert_index = empty( $insert_indexes ) ? false : end( $insert_indexes );
recon_assert( 1 === count( $db->legacy_target_reads ) && true === $db->legacy_target_reads[0]['transaction_active'] && str_contains( $db->legacy_target_reads[0]['sql'], 'SELECT id FROM wp_free_library_items WHERE id = 1 FOR UPDATE' ), 'legacy item proof is an exact locking read inside the active transaction' );
recon_assert( false !== $target_index && false !== $candidate_index && false !== $legacy_insert_index && $target_index < $candidate_index && $candidate_index < $legacy_insert_index, 'target lock precedes derivative replay lookup and legacy version insertion' );
recon_assert(
	$legacy_before === $db->translations
		&& 'translated_document' === $db->versions[100]['version_role']
		&& 1 === (int) $db->versions[100]['item_id']
		&& 0 === (int) $db->versions[100]['is_encrypted']
		&& 0 === (int) $db->versions[100]['is_primary']
		&& 'ready' === $db->versions[100]['readiness_status']
		&& array() === $report['warnings'],
	'Unencrypted legacy document import retains the established ready/non-primary defaults and its legacy source row.'
);
$versions_before = $db->versions;
$report          = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $report['updated']['legacy_translation_versions_backfilled'] && $versions_before === $db->versions && $legacy_before === $db->translations, 'exact repeat replays no duplicate and leaves the legacy row unchanged' );

// Encrypted document and subtitle imports require exact ready-state quarantine before reporting their IDs.
$db                   = recon_reset();
$db->translations[31] = recon_translation(
	array(
		'is_encrypted'      => 1,
		'source_value'      => 'opaque-encrypted-document',
		'original_filename' => 'opaque-document.docx',
	)
);
$db->translations[32] = recon_translation(
	array(
		'id'                => 32,
		'type'              => 'subtitle',
		'is_encrypted'      => 1,
		'source_value'      => 'opaque-encrypted-caption',
		'original_filename' => 'opaque-caption.srt',
	)
);
$encrypted_legacy     = $db->translations;
$report               = Free_Library_Reconciliation::apply();
$document_metadata    = wp_json_encode(
	array(
		'legacy_translation' => array(
			'id'           => 31,
			'source_type'  => 'local_file',
			'source_value' => 'opaque-encrypted-document',
		),
	)
);
$subtitle_metadata    = wp_json_encode(
	array(
		'legacy_translation' => array(
			'id'           => 32,
			'source_type'  => 'local_file',
			'source_value' => 'opaque-encrypted-caption',
		),
	)
);
$document_expected    = array(
	'id'                => 100,
	'item_id'           => 1,
	'author_id'         => 0,
	'file_type'         => 'docx',
	'source_type'       => 'local_file',
	'source_value'      => 'opaque-encrypted-document',
	'is_encrypted'      => 1,
	'original_filename' => 'opaque-document.docx',
	'language_code'     => 'de',
	'variant_label'     => 'fixture translation',
	'version_role'      => 'translated_document',
	'is_primary'        => 0,
	'timeline_group'    => 'original',
	'readiness_status'  => 'quarantined',
	'provider_managed'  => 0,
	'source_hash'       => hash( 'sha256', 'local_file:opaque-encrypted-document' ),
	'source_metadata'   => $document_metadata,
	'source_version_id' => null,
	'date_created'      => '2026-10-02 12:00:00',
);
$subtitle_expected    = array(
	'id'                => 101,
	'item_id'           => 1,
	'author_id'         => 0,
	'file_type'         => 'srt',
	'source_type'       => 'local_file',
	'source_value'      => 'opaque-encrypted-caption',
	'is_encrypted'      => 1,
	'original_filename' => 'opaque-caption.srt',
	'language_code'     => 'de',
	'variant_label'     => 'fixture translation',
	'version_role'      => 'subtitle',
	'is_primary'        => 0,
	'timeline_group'    => 'original',
	'readiness_status'  => 'quarantined',
	'provider_managed'  => 0,
	'source_hash'       => hash( 'sha256', 'local_file:opaque-encrypted-caption' ),
	'source_metadata'   => $subtitle_metadata,
	'source_version_id' => null,
	'date_created'      => '2026-10-02 12:00:00',
);
$document_actual      = array_intersect_key( $db->versions[100], $document_expected );
$subtitle_actual      = array_intersect_key( $db->versions[101], $subtitle_expected );
ksort( $document_expected );
ksort( $document_actual );
ksort( $subtitle_expected );
ksort( $subtitle_actual );
$encrypted_warnings = array(
	array(
		'version_id' => 100,
		'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
	),
	array(
		'version_id' => 101,
		'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
	),
);
recon_assert(
	array() === $report['errors']
		&& 2 === $report['updated']['legacy_translation_versions_backfilled']
		&& $document_expected === $document_actual
		&& $subtitle_expected === $subtitle_actual
		&& $encrypted_legacy === $db->translations,
	'Encrypted legacy document/subtitle imports confirm exact source fields, marker, quarantine, non-primary state and retained originals.'
);
recon_assert( $encrypted_warnings === $report['warnings'], 'Encrypted imports warn only after their exact native inserted IDs and fields are proved.' );
recon_assert(
	array() === $db->effect_observations
		&& array() === $GLOBALS['recon_canonical_calls']
		&& 0 === $GLOBALS['recon_subtitle_canonicalize']
		&& 0 === $GLOBALS['recon_media'],
	'Known-language encrypted legacy subtitles and documents enqueue no detached effects.'
);
$versions_before      = $db->versions;
$insert_events_before = array_keys( $db->events, 'insert', true );
$report               = Free_Library_Reconciliation::apply();
$insert_events_after  = array_keys( $db->events, 'insert', true );
recon_assert(
	array() === $report['errors']
		&& 0 === $report['updated']['legacy_translation_versions_backfilled']
		&& $versions_before === $db->versions
		&& $encrypted_legacy === $db->translations
		&& $insert_events_before === $insert_events_after,
	'Encrypted exact replay neither rewrites the legacy rows nor duplicates or changes the quarantined versions.'
);
recon_assert(
	array(
		array(
			'version_id' => 100,
			'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
		),
		array(
			'version_id' => 101,
			'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
		),
	) === $report['warnings'],
	'Replayed encrypted imports report their retained current versions without changing replay markers.'
);
recon_assert( array() === $db->effect_observations, 'Encrypted exact replay remains free of converter and playback calls.' );

$db                   = recon_reset();
$db->translations[31]  = recon_translation();
$db->versions[44]      = recon_version(
	array(
		'id'               => 44,
		'source_type'      => 'local_file',
		'source_value'     => 'prior-translation',
		'language_code'    => 'de',
		'version_role'     => 'translated_document',
		'source_metadata'  => wp_json_encode( array( 'legacy_translation' => array( 'id' => 99 ) ) ),
	)
);
$derivative_before    = $db->versions[44];
$legacy_before        = $db->translations;
$report               = Free_Library_Reconciliation::apply();
$target_index         = array_search( 'legacy_target', $db->events, true );
$candidate_index      = array_search( 'legacy_candidate', $db->events, true );
$insert_indexes       = array_keys( $db->events, 'insert', true );
$legacy_insert_index  = empty( $insert_indexes ) ? false : end( $insert_indexes );
recon_assert( array() === $report['errors'] && 1 === $report['updated']['legacy_translation_versions_backfilled'], 'a mismatched preexisting derivative does not suppress the current legacy import' );
recon_assert( false !== $target_index && false !== $candidate_index && false !== $legacy_insert_index && $target_index < $candidate_index && $candidate_index < $legacy_insert_index && 1 === count( $db->legacy_target_reads ), 'a mismatched derivative still follows a fresh locked target proof before candidate lookup' );
recon_assert( $derivative_before === $db->versions[44] && $legacy_before === $db->translations, 'mismatched derivative and retained legacy row survive the import unchanged' );

$db                  = recon_reset();
$db->translations[31] = recon_translation( array( 'item_id' => 2 ) );
$items_before         = $db->items;
$versions_before      = $db->versions;
$legacy_before        = $db->translations;
$report               = Free_Library_Reconciliation::apply();
recon_failure( $report, 'reconciliation_legacy_target_missing' );
recon_assert( 'legacy_translation_target' === $report['errors'][0]['stage'] && 2 === $report['errors'][0]['item_id'], 'a clean missing target is distinguished and reports its canonical positive item ID' );
recon_assert( $items_before === $db->items && $versions_before === $db->versions && $legacy_before === $db->translations && ! $db->transaction_active, 'missing target rolls back owned normalization and retains the legacy row' );

$db              = recon_reset();
$db->translations[31] = recon_translation( array( 'item_id' => 2 ) );
$db->versions[44] = recon_version(
	array(
		'id'             => 44,
		'item_id'        => 2,
		'source_type'    => 'local_file',
		'source_value'   => 'fixture-translation',
		'language_code'  => 'de',
		'version_role'   => 'translated_document',
		'source_metadata' => json_encode( array( 'legacy_translation' => array( 'id' => 31 ) ) ),
	)
);
$versions_before = $db->versions;
$legacy_before  = $db->translations;
$report         = Free_Library_Reconciliation::apply();
recon_failure( $report, 'reconciliation_legacy_target_missing' );
recon_assert( ! in_array( 'legacy_candidate', $db->events, true ) && $versions_before === $db->versions && $legacy_before === $db->translations, 'a preexisting matching derivative cannot bypass the current target proof' );
recon_assert( 0 === $GLOBALS['recon_subtitle_canonicalize'], 'a missing target cannot reach subtitle or derivative materialization' );

foreach ( array( false, true, 1.0, 0, -1, null, '0', '-1', ' 1 ', '01', '9223372036854775808' ) as $invalid_item_id ) {
	$db                      = recon_reset();
	$db->translations[31]     = recon_translation( array( 'item_id' => $invalid_item_id ) );
	$legacy_before            = $db->translations;
	$report                   = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_legacy_target_failed' );
	recon_assert( 'legacy_translation_identity' === $report['errors'][0]['stage'] && ! array_key_exists( 'item_id', $report['errors'][0] ), 'invalid legacy item identity fails without reporting a lossy cast' );
	recon_assert( empty( $db->legacy_target_reads ) && ! in_array( 'legacy_candidate', $db->events, true ) && $legacy_before === $db->translations, 'invalid legacy identity stops before target query, replay lookup, and legacy mutation' );
}

$legacy_target_faults = array(
	'false' => static fn( $db, $normal ) => false,
	'null' => static fn( $db, $normal ) => null,
	'true' => static function ( $db, $normal ) { $normal(); return true; },
	'wp_error' => static fn( $db, $normal ) => new WP_Error( 'fixture_error', 'private diagnostic' ),
	'throw' => 'throw',
	'last_error' => 'error',
	'negative_count' => static fn( $db, $normal ) => -1,
	'multiple_count' => static fn( $db, $normal ) => 2,
	'string_count' => static function ( $db, $normal ) { $normal(); return '1'; },
	'count_payload_mismatch' => static function ( $db, $normal ) { $normal(); $db->last_result = array(); return 1; },
	'array_row' => static function ( $db, $normal ) { $normal(); $db->last_result = array( array( 'id' => 1 ) ); return 1; },
	'subclass_row' => static function ( $db, $normal ) { $normal(); $db->last_result = array( new Recon_Target_Subclass() ); return 1; },
	'private_id_row' => static function ( $db, $normal ) { $normal(); $db->last_result = array( new Recon_Target_Private_Row() ); return 1; },
	'wrong_id_row' => static function ( $db, $normal ) { $normal(); $db->last_result = array( (object) array( 'id' => 2 ) ); return 1; },
	'noncanonical_id_row' => static function ( $db, $normal ) { $normal(); $db->last_result = array( (object) array( 'id' => '01' ) ); return 1; },
);
foreach ( $legacy_target_faults as $fault ) {
	$db                       = recon_reset();
	$db->translations[31]      = recon_translation();
	$db->faults['legacy_target'] = array( $fault );
	$items_before              = $db->items;
	$versions_before           = $db->versions;
	$legacy_before             = $db->translations;
	$report                    = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_legacy_target_failed' );
	recon_assert( 'legacy_translation_target' === $report['errors'][0]['stage'], 'malformed target query envelope fails at the target stage' );
	recon_assert( $items_before === $db->items && $versions_before === $db->versions && $legacy_before === $db->translations, 'malformed target query envelope rolls back all owned row changes and retains the legacy row' );
}

foreach ( array( false, true ) as $prior_suppression ) {
	$db                        = recon_reset();
	$db->translations[31]       = recon_translation();
	$db->suppress_errors        = $prior_suppression;
	$db->faults['legacy_target'] = array( 'throw' );
	$report                     = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_legacy_target_failed' );
	recon_assert( $prior_suppression === $db->suppress_errors, 'target read restores the exact prior wpdb diagnostic suppression state' );
}


foreach (
	array(
		'bare'       => false,
		'mismatched' => true,
	) as $case => $has_version
) {
	$db = recon_reset();
	if ( $has_version ) {
		$db->versions[7] = recon_version(
			array(
				'source_value' => 'DifferentVideo',
				'source_hash'  => hash( 'sha256', 'youtube:DifferentVideo' ),
			)
		);
	}
	$before = array( $db->items, $db->versions );
	$report = Free_Library_Reconciliation::apply();
	recon_assert(
		array() === $report['errors']
		&& array( $db->items, $db->versions ) === $before
		&& ! array_key_exists( 'youtube_versions_backfilled', $report['updated'] )
		&& ! array_key_exists( 'youtube_compatibility_projections', $report['updated'] ),
		"Global apply leaves the {$case} YouTube item/version preimage exact and reports no retired counters."
	);
	recon_assert(
		! in_array( 'insert', $db->events, true ) && ! in_array( 'projection_write', $db->events, true ),
		"Global apply performs no YouTube insert or compatibility projection DML for {$case} state."
	);
	$preflight = Free_Library_Reconciliation::preflight();
	recon_assert(
		1 === $preflight['counts']['legacy_youtube_without_version'] && 1 === $preflight['counts']['youtube_projection_mismatches'],
		"Preflight retains the unresolved YouTube census for {$case} state."
	);
	$report = Free_Library_Reconciliation::verify();
	recon_assert(
		! $report['verified']
		&& ! in_array( 'option_write', $db->events, true )
		&& '1.6.0' === $db->option_rows['free_library_version']
		&& 'yes' === $db->option_rows['free_library_localization_migration_pending'],
		"Verify leaves readiness pending and does not promote the old version for {$case} state."
	);
}


// Collection exceptions remain relevant to the retained normalization workflow.
$db                         = recon_reset();
$db->faults['main_versions'] = array( 'throw' );
recon_failure( Free_Library_Reconciliation::apply(), 'reconciliation_failed' );

foreach ( array( 'start', 'commit' ) as $command ) {
	foreach ( array( false, 'error', 'throw', true, '0', 1, null, new WP_Error( 'raw_tx', 'password=secret' ) ) as $fault ) {
		$db                            = recon_reset();
		$db->items[1]['language_code'] = 'EN';
		$db->faults[ $command ]        = array( $fault );
		$report                        = Free_Library_Reconciliation::apply( true );
		recon_failure( $report, 'reconciliation_transaction_failed' );
		recon_assert( ( 'commit' === $command && 'error' !== $fault ) || ( 'start' === $command && 'error' === $fault ) ? in_array( 'rollback', $db->events, true ) : ! in_array( 'rollback', $db->events, true ), 'Only an owned active/unknown attempt may issue rollback; passive idle proof skips it.' );
		recon_assert( array() === $db->versions && in_array( $db->items[1]['language_code'], array( 'EN', 'en' ), true ), 'Transaction faults retain only the preimage or confirmed item-language normalization and create no YouTube attachment.' );
	}
}
$db                  = recon_reset();
$db->faults['start'] = array( 0 );
$report              = Free_Library_Reconciliation::apply();
recon_failure( $report, 'reconciliation_transaction_failed' );
recon_assert( 0 === $GLOBALS['recon_media'], 'native zero START without an active transaction proof cannot begin row work' );
$db                   = recon_reset();
$db->faults['commit'] = array( 0 );
$report               = Free_Library_Reconciliation::apply();
recon_failure( $report, 'reconciliation_transaction_failed' );
recon_assert( array() === $db->versions, 'native zero COMMIT without idle proof does not create a YouTube attachment' );
foreach ( array( false, 'throw', 'error', 1, '0', null ) as $fault ) {
	$db                            = recon_reset();
	$db->items[1]['language_code'] = 'EN';
	$db->translations[31]          = recon_translation( array( 'item_id' => 2 ) );
	$db->faults['rollback']        = array( $fault );
	$report                        = Free_Library_Reconciliation::apply();
	recon_failure( $report, 'reconciliation_legacy_target_missing', false );
	recon_assert( 'reconciliation_rollback_failed' === $report['errors'][1]['code'], 'unproved rollback is explicit and carries no invented retention claim' );
}
foreach ( array( 'active', 'unknown' ) as $mode ) {
	$db                     = recon_reset();
	$db->transaction_active = 'active' === $mode;
	$db->probe_unknown      = 'unknown' === $mode;
	$before                 = array( $db->items, $db->versions );
	$report                 = Free_Library_Reconciliation::apply( true );
	recon_assert( array( 'mode', 'updated', 'errors', 'warnings' ) === array_keys( $report ) && 'reconciliation_transaction_failed' === $report['errors'][0]['code'], 'caller active/unknown entry returns established finite four-key report' );
	recon_assert( 0 === $GLOBALS['recon_migration'] && 0 === $GLOBALS['recon_tables'] && 0 === $GLOBALS['recon_cache'] && 0 === $GLOBALS['recon_media'] && 0 === $GLOBALS['recon_drive'], 'refused entry performs no DDL/table/provider/cache/media work' );
	recon_assert( ! array_intersect( array( 'start', 'commit', 'rollback' ), $db->events ) && array( $db->items, $db->versions ) === $before && ( 'active' === $mode ) === $db->transaction_active, 'refused entry preserves caller transaction and state' );
}

// A complete checked audit is mandatory; all three issue families block promotion.
$db              = recon_reset();
$db->versions[7] = recon_version();
$report          = Free_Library_Reconciliation::preflight();
recon_assert( 0 === $report['counts']['legacy_youtube_without_version'] && 0 === $report['counts']['youtube_legacy_conflicts'] && 0 === $report['counts']['youtube_projection_mismatches'], 'complete coherent YouTube census is numeric' );
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->versions[7]            = recon_version();
$before                     = array( $db->items, $db->versions );
$report                     = Free_Library_Reconciliation::verify();
recon_assert( true === $report['verified'] && 0 === $report['counts']['youtube_projection_mismatches'] && 0 === $report['counts']['legacy_youtube_without_version'] && 0 === $report['counts']['youtube_legacy_conflicts'], 'retired null alias with a canonical ready source permits clean readiness' );
recon_assert( array( $db->items, $db->versions ) === $before, 'clean readiness never recreates a retired alias or changes canonical versions' );

// Proved physical absence removes only legacy counts; canonical flag validation remains.
$db                  = recon_reset();
$db->missing_columns = array( 'youtube_id' );
unset( $db->items[1]['youtube_id'] );
$db->versions[7] = recon_version();
$before          = array( $db->items, $db->versions );
$report          = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 0 === $report['counts']['legacy_youtube_without_version'] && 0 === $report['counts']['youtube_legacy_conflicts'] && 0 === $report['counts']['youtube_projection_mismatches'], 'Proved absent storage has no current legacy identities while canonical audit remains numeric.' );
recon_assert( array( $db->items, $db->versions ) === $before && ! in_array( 'option_write', $db->events, true ), 'Absent-column preflight neither backfills rows nor promotes readiness.' );
$report = Free_Library_Reconciliation::verify();
recon_assert( true === $report['verified'] && array( $db->items, $db->versions ) === $before && ! array_key_exists( 'youtube_id', $db->items[1] ), 'Explicit verify accepts proved retired storage without recreating it or altering media.' );
foreach ( array( array( 'source_type' => 'YouTube' ), array( 'version_role' => 'Main' ), array( 'readiness_status' => 'Ready' ) ) as $flags ) {
	$db                  = recon_reset();
	$db->missing_columns = array( 'youtube_id' );
	unset( $db->items[1]['youtube_id'] );
	$db->versions[7] = recon_version( $flags );
	$before          = array( $db->items, $db->versions );
	$report          = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && 0 === $report['counts']['legacy_youtube_without_version'] && 0 === $report['counts']['youtube_legacy_conflicts'] && 1 === $report['counts']['youtube_projection_mismatches'], 'Absent legacy storage does not hide a noncanonical selected YouTube flag.' );
	recon_assert( array( $db->items, $db->versions ) === $before && ! in_array( 'option_write', $db->events, true ), 'Canonical flag failure preserves rows and readiness options.' );
}
foreach (
	array(
		false,
		'error',
		'throw',
		true,
		'1',
		null,
		1,
		static function ( $db, $normal ) {
			$normal();
			$db->last_result[0]->column_name = 'wrong_column';
			return 1;
		},
	) as $fault
) {
	$db                                        = recon_reset();
	$db->versions[7]                           = recon_version();
	$db->faults['audit_legacy_youtube_column'] = array( $fault );
	$before                                    = array( $db->items, $db->versions );
	$report                                    = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && null === $report['counts']['legacy_youtube_without_version'] && null === $report['counts']['youtube_legacy_conflicts'] && null === $report['counts']['youtube_projection_mismatches'] && ! empty( $report['errors'] ), 'Failed or malformed legacy-column discovery is unknown rather than proved zero.' );
	recon_assert( array( $db->items, $db->versions ) === $before && ! in_array( 'option_write', $db->events, true ), 'Uncertain legacy-column discovery contains row and readiness effects.' );
}
$db              = recon_reset();
$db->versions[7] = recon_version( array( 'readiness_status' => 'quarantined' ) );
$report          = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && 1 === $report['counts']['youtube_legacy_conflicts'] && ! in_array( 'option_write', $db->events, true ), 'ineligible exact identity blocks verify and option promotion' );
$db              = recon_reset();
$db->versions[7] = recon_version( array( 'source_value' => 'legacyvideo' ) );
$report          = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && 1 === $report['counts']['legacy_youtube_without_version'] && 1 === $report['counts']['youtube_projection_mismatches'], 'binary-exact audit detects both missing opaque identity and projection drift' );
$db              = recon_reset();
$db->versions[7] = recon_version();
$db->versions[8] = recon_version(
	array(
		'id'           => 8,
		'source_value' => 'Preferred',
		'is_primary'   => 2,
	)
);
$report          = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && 1 === $report['counts']['youtube_projection_mismatches'] && ! in_array( 'option_write', $db->events, true ), 'deterministic projection mismatch independently blocks verify' );
foreach ( array(
	array( 'source_type' => 'YouTube' ),
	array( 'version_role' => 'MAIN' ),
	array( 'readiness_status' => 'READY' ),
	array(
		'source_type'      => 'YouTube',
		'version_role'     => 'MAIN',
		'readiness_status' => 'READY',
		'legacy'           => null,
	),
) as $alias ) {
	$db = recon_reset();
	if ( array_key_exists( 'legacy', $alias ) ) {
		$db->items[1]['youtube_id'] = $alias['legacy'];
		unset( $alias['legacy'] );
	}
	$db->versions[7] = recon_version( $alias );
	$before          = array( $db->items, $db->versions, $db->option_rows );
	$report          = Free_Library_Reconciliation::preflight();
	recon_assert( 0 === $report['counts']['legacy_youtube_without_version'] && 0 === $report['counts']['youtube_legacy_conflicts'] && 1 === $report['counts']['youtube_projection_mismatches'], 'SQL-eligible alias winner counts once without changing missing/conflict census' );
	$report = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && 1 === $report['counts']['youtube_projection_mismatches'] && ! in_array( 'option_write', $db->events, true ), 'noncanonical selected flags block verify and option promotion even with matching or NULL legacy identity' );
	$report = Free_Library_Reconciliation::apply();
	recon_assert( array() === $report['errors'] && $before[0] === $db->items && $before[1] === $db->versions, 'global apply preserves the exact noncanonical YouTube identity while continuing other normalization' );
	recon_assert( ! in_array( 'insert', $db->events, true ) && ! in_array( 'projection_write', $db->events, true ) && '1.6.0' === $db->option_rows['free_library_version'] && 'yes' === $db->option_rows['free_library_localization_migration_pending'], 'global apply does not write YouTube compatibility state or promote unresolved readiness' );
	recon_assert( array_diff_key( $before[2], array( 'free_library_public_cache_version' => true ) ) === array_diff_key( $db->option_rows, array( 'free_library_public_cache_version' => true ) ), 'global apply leaves version and migration-pending readiness options unchanged' );
}
foreach ( array( 'playback_compatible', 'timeline_group', 'source_hash', 'readiness_status' ) as $missing ) {
	$db                  = recon_reset();
	$db->versions[7]     = recon_version();
	$db->missing_columns = array( $missing );
	$report              = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && 0 === $report['counts']['legacy_youtube_without_version'] && null === $report['counts']['youtube_legacy_conflicts'] && null === $report['counts']['youtube_projection_mismatches'] && ! in_array( 'option_write', $db->events, true ), 'incomplete additive schema retains exact missing census but eligibility/projection audits are NULL and cannot promote' );
}
foreach ( array(
	false,
	'error',
	'throw',
	true,
	'1',
	0,
	null,
	new WP_Error( 'raw_db', 'password=secret' ),
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->issue_count = '0garbage';
		return 1;
	},
	static function ( $db, $normal ) {
		$db->last_result = array( new Recon_Private_Row() );
		return 1;
	},
	static function ( $db, $normal ) {
		$db->last_result = array();
		return 1;
	},
) as $fault ) {
	$db                  = recon_reset();
	$db->versions[7]     = recon_version();
	$db->faults['audit'] = array( $fault );
	$report              = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && null === $report['counts']['legacy_youtube_without_version'] && ! in_array( 'option_write', $db->events, true ), 'failed or malformed required audit cannot become numeric zero or promote' );
	recon_assert( ! str_contains( wp_json_encode( $report ), 'secret' ) && ! str_contains( wp_json_encode( $report ), 'private-host' ), 'audit failure diagnostics are bounded' );
}
$db                        = recon_reset();
$db->versions[7]           = recon_version();
$db->faults['generic_count'] = array( 'error' );
$report                    = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && ! str_contains( wp_json_encode( $report ), 'secret' ) && ! str_contains( wp_json_encode( $report ), 'private-host' ) && 'The reconciliation audit could not complete a database read.' === $report['errors'][0]['message'] && isset( $report['errors'][0]['query_hash'] ), 'existing non-YouTube audit errors preserve bounded context/hash while redacting credential-shaped last_error' );
foreach ( array( 'active', 'unknown' ) as $mode ) {
	$db                     = recon_reset();
	$db->versions[7]        = recon_version();
	$db->transaction_active = 'active' === $mode;
	$db->probe_unknown      = 'unknown' === $mode;
	$report                 = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && ! in_array( 'option_write', $db->events, true ) && ( 'active' === $mode ) === $db->transaction_active, 'verify audits but never promotes from active/unknown caller state' );
}
$db              = recon_reset();
$db->versions[7] = recon_version();
$report          = Free_Library_Reconciliation::verify();
recon_assert(
	$report['verified'] && array(
		'free_library_version'                        => FREE_LIBRARY_VERSION,
		'free_library_localization_migration_pending' => 'no',
	) === array_diff_key( $db->option_rows, array( 'free_library_public_cache_version' => true ) ),
	'verified coherent census promotes only exact current option values'
);
$report = Free_Library_Reconciliation::verify();
recon_assert( $report['verified'], 'native false unchanged option updates succeed through current exact readback' );
foreach ( array( false, 'error', 'throw', 1, 'true', null, new WP_Error( 'raw_option', 'password=secret' ) ) as $fault ) {
	$db                         = recon_reset();
	$db->versions[7]            = recon_version();
	$db->faults['option_write'] = array( $fault );
	$report                     = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && 'reconciliation_promotion_failed' === end( $report['errors'] )['code'] && ! str_contains( wp_json_encode( $report ), 'secret' ), 'failed/nonbool option update cannot be counted as verified readiness' );
}
foreach ( array(
	false,
	'error',
	'throw',
	0,
	true,
	'1',
	null,
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->option_name = 'wrong';
		return 1;
	},
	static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->option_value = 'wrong';
		return 1;
	},
	static function ( $db, $normal ) {
		$db->last_result = array( new Recon_Private_Row() );
		return 1;
	},
) as $fault ) {
	$db                        = recon_reset();
	$db->versions[7]           = recon_version();
	$db->faults['option_read'] = array( $fault );
	$report                    = Free_Library_Reconciliation::verify();
	recon_assert( ! $report['verified'] && 'reconciliation_promotion_failed' === end( $report['errors'] )['code'], 'failed/missing/malformed exact option readback blocks verification' );
	recon_assert( FREE_LIBRARY_VERSION === $db->option_rows['free_library_version'] && 'yes' === $db->option_rows['free_library_localization_migration_pending'], 'failed first option proof reports partial promotion without pretending rollback' );
}
$db                         = recon_reset();
$db->versions[7]            = recon_version();
$db->faults['option_write'] = array( 'recon_normal', false );
$report                     = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'] && FREE_LIBRARY_VERSION === $db->option_rows['free_library_version'] && 'yes' === $db->option_rows['free_library_localization_migration_pending'], 'failed second promotion preserves explicit partial readiness state' );
// The optional Drive transaction keeps confirmed main counters and rolls back only its own unconfirmed changes.
foreach ( array( 'start', 'commit' ) as $command ) {
	$db                     = recon_reset();
	$db->items[1]['language_code'] = 'EN';
	$db->versions[9]        = recon_version(
		array(
			'id'               => 9,
			'source_type'      => 'google_drive',
			'source_value'     => 'fixture-drive',
			'provider_managed' => 1,
		)
	);
	$db->faults[ $command ] = array( 'recon_normal', 'recon_normal', false );
	$report                 = Free_Library_Reconciliation::apply( true );
	recon_assert( 'reconciliation_transaction_failed' === $report['errors'][0]['code'] && 1 === $report['updated']['item_languages'] && 0 === $report['updated']['drive_versions_quarantined'], 'optional Drive transaction failure preserves proved item-language normalization and clears only unconfirmed Drive count' );
	recon_assert( ! isset( $db->versions[100] ) && 'ready' === $db->versions[9]['readiness_status'] && 1 === $db->versions[9]['provider_managed'] && ! $db->transaction_active && 1 === $GLOBALS['recon_cache'], 'Drive rollback retains main completion and restores only its own row effects without a YouTube attachment' );
}
$db              = recon_reset();
$db->versions[9] = recon_version(
	array(
		'id'               => 9,
		'source_type'      => 'google_drive',
		'source_value'     => 'fixture-drive',
		'provider_managed' => 1,
	)
);
$report          = Free_Library_Reconciliation::apply( true );
recon_assert( array() === $report['errors'] && 1 === $report['updated']['drive_versions_quarantined'] && 'quarantined' === $db->versions[9]['readiness_status'] && 0 === $db->versions[9]['provider_managed'], 'successful optional Drive keeps established quarantine and cache ordering' );
$db                        = recon_reset();
$db->versions[7]           = recon_version();
$db->faults['option_read'] = array(
	static function ( $db, $normal ) {
		$db->last_result = array();
		return 0;
	},
);
$report                    = Free_Library_Reconciliation::verify();
recon_assert( ! $report['verified'], 'native clean missing option row still cannot prove promotion' );
// These provider-free placeholder conversions exercise the actual required caller boundary.
foreach ( array( 0, 1 ) as $completion ) {
	$db                                 = recon_reset();
	$db->translations[31]               = recon_translation(
		array(
			'type'              => 'subtitle',
			'original_filename' => 'fixture.srt',
		)
	);
	$legacy                             = $db->translations[31];
	$GLOBALS['recon_canonical_success'] = true;
	$GLOBALS['recon_canonical_result']  = $completion;
	$report                             = Free_Library_Reconciliation::apply();
	recon_assert(
		array() === $report['errors']
			&& 1 === $report['updated']['subtitles_canonicalized']
			&& array() === $report['warnings'],
		'Unencrypted known-language subtitle retains its established canonical conversion without a cipher warning.'
	);
	recon_assert( array( array( 1, 'de', 'original', 100 ) ) === $GLOBALS['recon_canonical_calls'], 'Legacy caller supplies the exact keeper and normalized tuple.' );
	recon_assert( $legacy === $db->translations[31] && 1 === $GLOBALS['recon_subtitle_canonicalize'] && 0 === $GLOBALS['recon_drive'], 'Legacy provider placeholder remains and no real provider proof is inferred.' );
	recon_assert( in_array( 'commit', $db->events, true ) && 'ready' === $db->versions[100]['readiness_status'], 'Confirmed canonical completion may reach the main commit.' );
}
foreach ( array( new WP_Error( 'private', 'private-host secret' ), false, '0', -1 ) as $completion ) {
	$db                                 = recon_reset();
	$db->translations[31]               = recon_translation(
		array(
			'type'              => 'subtitle',
			'original_filename' => 'fixture.srt',
		)
	);
	$legacy                             = $db->translations[31];
	$GLOBALS['recon_canonical_success'] = true;
	$GLOBALS['recon_canonical_result']  = $completion;
	$report                             = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report, 'reconciliation_failed' );
	recon_assert( 'subtitle_canonical_completion' === $report['errors'][0]['stage'], 'Canonical completion failure keeps its finite stage.' );
	recon_assert( array( array( 1, 'de', 'original', 100 ) ) === $GLOBALS['recon_canonical_calls'], 'Failure reached the actual legacy canonical caller.' );
	recon_assert( 1 === count( array_keys( $db->events, 'commit', true ) ) && ! in_array( 'duplicates_rows', $db->events, true ), 'Failed canonical proof retains the main commit and stops final dedup and promotion.' );
	recon_assert( 1 === count( $db->versions ) && 'processing' === $db->versions[100]['readiness_status'] && $legacy === $db->translations[31], 'Owned effect rollback retains the main processing import and earlier legacy source.' );
}
/**
 * Build one existing noncanonical subtitle.
 *
 * @param array<string,mixed> $extra Controlled row fields.
 * @return array<string,mixed> Complete fixture version.
 */
function recon_subtitle( $extra = array() ) {
	return recon_version(
		array_merge(
			array(
				'source_type'       => 'local_file',
				'source_value'      => 'fixture.srt',
				'file_type'         => 'srt',
				'original_filename' => 'fixture.srt',
				'source_hash'       => '',
				'language_code'     => 'de',
				'version_role'      => 'subtitle',
				'readiness_status'  => 'processing',
			),
			$extra
		)
	);
}
/**
 * Prepare an existing subtitle or a new legacy import.
 *
 * @param bool $legacy Use the legacy import path.
 * @return Recon_Youtube_DB Controlled database.
 */
function recon_effect_setup( $legacy = false ) {
	$db                                 = recon_reset();
	$db->items[1]['youtube_id']         = null;
	$db->items[1]['editorial_revision'] = 1;
	$db->items[1]['visibility']         = 'private';
	if ( $legacy ) {
		$db->translations[31] = recon_translation(
			array(
				'type'              => 'subtitle',
				'original_filename' => 'fixture.srt',
			)
		);
	} else {
		$db->versions[7] = recon_subtitle();
	}
	$GLOBALS['recon_canonical_success'] = true;
	return $db;
}
/**
 * Check the recorded actual effect entry state.
 *
 * @param Recon_Youtube_DB $db Controlled database.
 * @return void
 */
function recon_effect_idle_assertions( $db ) {
	foreach ( $db->effect_observations as $observation ) {
		recon_assert( false === $observation['active'] && 1 === count( $observation['locks'] ) && 1 === reset( $observation['locks'] ), 'Constructor/conversion/playback runs idle while holding exactly one acquired item lock.' );
	}
	recon_assert( array() === $db->locks, 'Each detached acquisition has its contained release.' );
}
foreach ( array( false, true ) as $legacy ) {
	$db     = recon_effect_setup( $legacy );
	$report = Free_Library_Reconciliation::apply();
	recon_assert( array() === $report['errors'] && 1 === $report['updated']['subtitles_canonicalized'], 'Existing and newly imported subtitles finish detached conversion.' );
	recon_effect_idle_assertions( $db );
	recon_assert( 3 === count( array_keys( $db->events, 'commit', true ) ) && 3 === count( array_keys( $db->events, 'start', true ) ), 'Main, effect and final duplicate families own separate accepted transactions.' );
	$before = $db->versions;
	$calls  = $GLOBALS['recon_subtitle_canonicalize'];
	$report = Free_Library_Reconciliation::apply();
	recon_assert( array() === $report['errors'] && 0 === $report['updated']['subtitles_canonicalized'] && $calls === $GLOBALS['recon_subtitle_canonicalize'] && $before === $db->versions, 'Canonical replay creates no further copy.' );
}
$db                                 = recon_effect_setup();
$claims                             = array(
	'legacy_translation' => array( 'id' => 31 ),
	'lms_upload_claim'   => array(
		'owner'    => 1,
		'revision' => 2,
	),
);
$db->versions[7]['source_metadata'] = wp_json_encode( $claims );
$report                             = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && json_decode( $db->versions[7]['source_metadata'], true ) === $claims, 'Detached conversion preserves exact legacy and LMS claims even when its service result omits them.' );

// Fixed admission gates never call constructor/provider code for rejected locators/languages.
foreach ( array( 'und', 'xx' ) as $language ) {
	foreach ( array( false, true ) as $legacy ) {
		$db = recon_effect_setup( $legacy );
		if ( $legacy ) {
			$db->translations[31]['language'] = $language;
		} else {
			$db->versions[7]['language_code'] = $language;
			$db->versions[7]['file_type']     = 'video/mp4'; }
		$report = Free_Library_Reconciliation::apply();
		recon_assert( array() === $report['errors'] && 1 === $report['updated']['unknown_subtitles_quarantined'] && 0 === $GLOBALS['recon_media'] && array() === $db->effect_observations, 'Unknown existing/imported subtitle languages require proven quarantine without file/provider work.' );
		recon_assert( 'quarantined' === reset( $db->versions )['readiness_status'] && 0 === reset( $db->versions )['is_primary'], 'Unknown subtitle quarantine is committed and nonprimary.' );
	}
}
$db                              = recon_effect_setup();
$db->versions[7]['source_value'] = 'NULL';
$db->versions[7]['file_type']    = 'video/mp4';
$report                          = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $GLOBALS['recon_media'] && 'NULL' === $db->versions[7]['source_value'] && 'quarantined' === $db->versions[7]['readiness_status'], 'Invalid provider locators are retained and quarantined without conversion or playback calls.' );

foreach ( array( 'local_file', 'media_library_id', 'google_drive' ) as $source ) {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	$db->versions[7]            = recon_version(
		array(
			'source_type'       => $source,
			'source_value'      => 'fixture-mp4',
			'file_type'         => 'video/mp4',
			'original_filename' => 'fixture.mp4',
		)
	);
	$report                     = Free_Library_Reconciliation::apply( 'google_drive' === $source );
	recon_assert( array() === $report['errors'] && 1 === $report['updated']['playback_versions_validated'], 'Local, attachment and explicitly requested Drive MP4 playback validates in the detached family.' );
	recon_effect_idle_assertions( $db );
}
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->versions[7]            = recon_version(
	array(
		'source_type' => 'google_drive',
		'file_type'   => 'video/mp4',
	)
);
$report                     = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $GLOBALS['recon_media'], 'Drive playback is excluded without explicit check_drive.' );
foreach ( array( false, new WP_Error( 'private', 'private-host secret' ), 'true' ) as $playback ) {
	$db                               = recon_reset();
	$db->items[1]['youtube_id']       = null;
	$db->versions[7]                  = recon_version(
		array(
			'source_type' => 'local_file',
			'file_type'   => 'video/mp4',
		)
	);
	$GLOBALS['recon_playback_result'] = $playback;
	$report                           = Free_Library_Reconciliation::apply();
	if ( is_string( $playback ) ) {
		recon_detached_failure( $report );
		recon_assert( 'effect_playback_result' === $report['errors'][0]['stage'], 'Malformed playback protocol is a finite required failure.' );
	} else {
		recon_assert( array() === $report['errors'] && 0 === $report['updated']['playback_versions_validated'] && 0 === $db->versions[7]['playback_compatible'], 'False and WP_Error playback results commit incompatible status without reporting validated playback.' );
	}
}

foreach ( array( false, null, 1, 'true', new WP_Error( 'private', 'secret' ), 'throw' ) as $fault ) {
	$db                         = recon_effect_setup( true );
	$db->faults['lock_acquire'] = array( $fault );
	$report                     = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( 'effect_storage_lock' === $report['errors'][0]['stage'] && 0 === $GLOBALS['recon_media'] && 1 === $report['updated']['legacy_translation_versions_backfilled'], 'Only exact true storage admission may construct media; main processing imports remain confirmed.' );
	recon_assert( ! in_array( 'lock_release', $db->events, true ), 'Failed acquisition is never treated as an owned lock.' );
}
foreach ( array( 'effect_item', 'effect_version', 'archive_read' ) as $read ) {
	foreach ( array(
		'error',
		'1',
		static function ( $db, $normal ) {
					$normal();
					$db->last_result = array( array( 'id' => 1 ) );
					return 1; },
	) as $fault ) {
		$db                  = recon_effect_setup();
		$db->faults[ $read ] = array( $fault );
		$db->suppress_errors = true;
		$report              = Free_Library_Reconciliation::apply();
		recon_detached_failure( $report );
		recon_assert( true === $db->suppress_errors && 0 === $GLOBALS['recon_media'], 'Failed/malformed current item/version/archive envelopes restore suppression and stop before constructor/I/O.' );
	}
}
foreach ( array(
	'source_value'     => 'replacement.srt',
	'source_metadata'  => '{}',
	'readiness_status' => 'trashed',
	'item_id'          => 2,
) as $field => $value ) {
	$db                         = recon_effect_setup();
	$db->faults['lock_acquire'] = array(
		static function ( $db, $normal ) use ( $field, $value ) {
					$db->versions[7][ $field ] = $value;
					return $normal();
		},
	);
	$report                     = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( 0 === $GLOBALS['recon_media'] && $value === $db->versions[7][ $field ], 'Pre-I/O source/metadata/lifecycle/ownership drift is retained and cannot reach conversion.' );
}
$db                              = recon_effect_setup();
$GLOBALS['recon_cached_archive'] = 'stale-fixture-folder';
$report                          = Free_Library_Reconciliation::apply();
recon_detached_failure( $report );
recon_assert( 'effect_archive_cache' === $report['errors'][0]['stage'] && 0 === $GLOBALS['recon_media'], 'Native archive absence and a stale option cache cannot authorize I/O.' );

// Changes during provider work belong to the concurrent state, never to our patch.
$mutations = array(
	static function ( $db ) {
		$db->versions[7]['source_value'] = 'replacement.srt'; },
	static function ( $db ) {
		$db->versions[7]['source_metadata'] = '{}'; },
	static function ( $db ) {
		$db->versions[7]['readiness_status'] = 'pending_delete'; },
	static function ( $db ) {
		$db->versions[7]['item_id'] = 2; },
	static function ( $db ) {
		++$db->items[1]['editorial_revision']; },
	static function ( $db ) {
		$db->items[1]['visibility'] = 'public'; },
	static function ( $db ) {
		unset( $db->versions[7] ); },
	static function ( $db ) {
		unset( $db->items[1] ); },
	static function ( $db ) {
		$db->option_rows['free_library_google_drive_folder_id'] = 'changed-fixture-folder'; },
);
foreach ( $mutations as $mutation ) {
	$db                       = recon_effect_setup();
	$db->faults['conversion'] = array(
		static function ( $db, $normal ) use ( $mutation ) {
					$result = $normal();
					$mutation( $db );
					return $result;
		},
	);
	$report                   = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( 1 === $GLOBALS['recon_subtitle_canonicalize'] && 0 === $report['updated']['subtitles_canonicalized'] && array() === $GLOBALS['recon_canonical_calls'], 'Post-I/O source/claim/lifecycle/owner/item revision/visibility/config drift or disappearance cannot persist or retire a subtitle.' );
	recon_assert( 1 === count( array_keys( $db->events, 'commit', true ) ) && ! in_array( 'duplicates_rows', $db->events, true ), 'Stale effects retain main completion and stop before final duplicate work.' );
}
foreach ( array( 'effect_item_reproof', 'effect_version_reproof', 'archive_read' ) as $read ) {
	$db                  = recon_effect_setup();
	$db->faults[ $read ] = 'archive_read' === $read ? array( 'recon_normal', 'error' ) : array( 'error' );
	$report              = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( 'fixture.srt' === $db->versions[7]['source_value'] && 0 === $report['updated']['subtitles_canonicalized'], 'Required locked row/config reproof failure preserves the admitted source.' );
}
foreach ( array( 'effect_constructor', 'conversion', 'playback' ) as $operation ) {
	foreach ( array( 'active', 'unknown' ) as $state ) {
		$db = recon_effect_setup();
		if ( 'playback' === $operation ) {
			$db->versions[7]['version_role'] = 'main';
			$db->versions[7]['file_type']    = 'video/mp4'; }
		$db->faults[ $operation ] = array(
			static function ( $db, $normal ) use ( $state ) {
							$result = $normal();
							$db->transaction_active = 'active' === $state;
							$db->probe_unknown = 'unknown' === $state;
							return $result;
			},
		);
		$report                   = Free_Library_Reconciliation::apply();
		recon_detached_failure( $report, 'reconciliation_transaction_failed', false );
		recon_assert( ! in_array( 'rollback', $db->events, true ) && 0 === $GLOBALS['recon_cache'] && 'fixture.srt' === $db->versions[7]['source_value'], 'A provider-created active/unknown transaction never becomes Library ownership or a persisted effect patch.' );
	}
}
foreach ( array( 'effect_constructor', 'conversion', 'playback' ) as $operation ) {
	$db = recon_effect_setup();
	if ( 'playback' === $operation ) {
		$db->versions[7]['version_role'] = 'main';
		$db->versions[7]['file_type']    = 'video/mp4'; }
	$db->faults[ $operation ] = array( 'throw' );
	$report                   = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( ! str_contains( wp_json_encode( $report ), 'secret' ) && ! in_array( 'rollback', $db->events, true ), 'Provider/constructor exceptions are finite, contained and do not roll back committed main work.' );
}

$db                                 = recon_effect_setup( true );
$GLOBALS['recon_canonical_success'] = false;
$report                             = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['legacy_translation_versions_backfilled'] && 0 === $report['updated']['subtitles_canonicalized'] && 'quarantined' === $db->versions[100]['readiness_status'] && ! str_contains( wp_json_encode( $report ), 'secret' ), 'Conversion WP_Error commits checked quarantine and fixed diagnostics while retaining the legacy import.' );
$db                       = recon_effect_setup( true );
$db->faults['conversion'] = array( 'throw' );
$report                   = Free_Library_Reconciliation::apply();
recon_detached_failure( $report );
recon_assert( 'processing' === $db->versions[100]['readiness_status'], 'Failed first detached attempt leaves its confirmed processing import recoverable.' );
$report = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $report['updated']['legacy_translation_versions_backfilled'] && 1 === $report['updated']['subtitles_canonicalized'] && array() === $GLOBALS['recon_canonical_calls'] && 1 === count( $db->versions ), 'Retry resumes the retained derivative as an existing version, preserving its marker without another import or legacy enforcer.' );
$db                       = recon_effect_setup();
$db->versions[8]          = recon_subtitle(
	array(
		'id'           => 8,
		'source_value' => 'second.srt',
	)
);
$db->faults['conversion'] = array( 'recon_normal', 'throw' );
$report                   = Free_Library_Reconciliation::apply();
recon_detached_failure( $report );
recon_assert( 1 === $report['updated']['subtitles_canonicalized'] && 1 === $report['updated']['versions_normalized'] && '' === $db->versions[8]['source_hash'] && 'local_file' === $db->versions[7]['source_type'] && 'second.srt' === $db->versions[8]['source_value'], 'A later failed effect retains earlier committed conversion, counts only genuine normalizations, and never prefills a subtitle provenance hash.' );
$db                   = recon_effect_setup( true );
$db->translations[32] = recon_translation(
	array(
		'id'                => 32,
		'type'              => 'subtitle',
		'source_value'      => 'second.srt',
		'original_filename' => 'second.srt',
	)
);
$report               = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 2 === $report['updated']['subtitles_canonicalized'] && 'quarantined' === $db->versions[100]['readiness_status'] && 'ready' === $db->versions[101]['readiness_status'], 'New legacy queue order preserves the last successfully canonicalized legacy keeper.' );

foreach ( array( 'start', 'commit' ) as $command ) {
	$db                     = recon_effect_setup( true );
	$db->faults[ $command ] = array( 'recon_normal', 0 );
	$report                 = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report, 'reconciliation_transaction_failed' );
	recon_assert( 1 === $report['updated']['legacy_translation_versions_backfilled'] && 0 === $report['updated']['subtitles_canonicalized'] && 'processing' === $db->versions[100]['readiness_status'], 'Unproven short transaction start/commit retains confirmed processing source and no effect count.' );
}
$db                        = recon_effect_setup( true );
$db->faults['other_write'] = array( false );
$db->faults['rollback']    = array( false );
$report                    = Free_Library_Reconciliation::apply();
recon_detached_failure( $report, 'reconciliation_failed', false );
recon_assert( in_array( 'reconciliation_rollback_failed', array_column( $report['errors'], 'code' ), true ) && 1 === $report['updated']['legacy_translation_versions_backfilled'] && 0 === $GLOBALS['recon_cache'], 'Unproved owned effect rollback is explicit without erasing main counts.' );
$db                         = recon_effect_setup();
$db->faults['lock_release'] = array(
	static function ( $db, $normal ) {
		unset( $db );
		$normal();
		throw new RuntimeException( 'secret private-host' );
	},
);
$report                     = Free_Library_Reconciliation::apply();
recon_detached_failure( $report );
recon_assert( 'effect_storage_unlock' === $report['errors'][0]['stage'] && 1 === $report['updated']['subtitles_canonicalized'] && ! in_array( 'rollback', $db->events, true ) && ! in_array( 'duplicates_rows', $db->events, true ), 'A postcommit unlock exception retains known committed counts and cannot reach rollback or later phases.' );
$db                               = recon_effect_setup( true );
$db->faults['conversion']         = array( 'throw' );
$db->faults['cache_invalidation'] = array( 'throw' );
$report                           = Free_Library_Reconciliation::apply();
recon_detached_failure( $report );
recon_assert( 'effect_conversion' === $report['errors'][0]['stage'] && 'failure_cache_invalidation' === $report['errors'][1]['stage'] && 1 === $report['updated']['legacy_translation_versions_backfilled'], 'Cache exceptions preserve the preceding primary effect failure and confirmed counts.' );
foreach ( array( 'CHAIN', 'RELEASE' ) as $completion_type ) {
	$db                  = recon_effect_setup();
	$db->completion_type = $completion_type;
	$report              = Free_Library_Reconciliation::apply();
	recon_assert( array() === $report['errors'] && false === $db->transaction_active && 3 === count( array_keys( $db->sql_events, 'COMMIT AND NO CHAIN NO RELEASE', true ) ) && ! in_array( 'COMMIT', $db->sql_events, true ), 'Explicit commit commands resist session CHAIN/RELEASE completion defaults.' );
}

// Final duplicate proof is database-only and preserves historical ordering.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
foreach ( array( 7, 8, 9 ) as $fixture_version_id ) {
	$db->versions[ $fixture_version_id ] = recon_subtitle(
		array(
			'id'                => $fixture_version_id,
			'file_type'         => 'text/vtt',
			'original_filename' => 'fixture.vtt',
			'source_hash'       => hash( 'sha256', 'fixture' ),
			'readiness_status'  => 'ready',
			'is_primary'        => 9 === $fixture_version_id ? 0 : 1,
			'date_created'      => 7 === $fixture_version_id ? '2026-10-01 00:00:00' : '2026-10-02 00:00:00',
		)
	);
}
$report = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 2 === $report['updated']['duplicate_subtitles_quarantined'] && 'ready' === $db->versions[8]['readiness_status'] && 'quarantined' === $db->versions[7]['readiness_status'] && 'quarantined' === $db->versions[9]['readiness_status'] && 0 === $GLOBALS['recon_media'], 'Final dedup uses primary DESC, date DESC, ID DESC and performs no media work.' );
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
foreach ( array( 7, 8 ) as $fixture_version_id ) {
	$db->versions[ $fixture_version_id ] = recon_subtitle(
		array(
			'id'                => $fixture_version_id,
			'item_id'           => 0,
			'file_type'         => 'text/vtt',
			'original_filename' => 'fixture.vtt',
			'source_hash'       => hash( 'sha256', 'fixture' ),
			'readiness_status'  => 'ready',
		)
	);
}
$staging = $db->versions;
$report  = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $report['updated']['duplicate_subtitles_quarantined'] && $staging === $db->versions, 'Ready zero-owner staging subtitles retain their independent uploads without aborting or participating in final retirement.' );
foreach ( array( 'duplicates_rows', 'other_write' ) as $operation ) {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	foreach ( array( 7, 8 ) as $fixture_version_id ) {
		$db->versions[ $fixture_version_id ] = recon_subtitle(
			array(
				'id'                => $fixture_version_id,
				'file_type'         => 'text/vtt',
				'original_filename' => 'fixture.vtt',
				'source_hash'       => hash( 'sha256', 'fixture' ),
				'readiness_status'  => 'ready',
			)
		); }
	$db->faults[ $operation ] = array( 'duplicates_rows' === $operation ? false : 0 );
	$report                   = Free_Library_Reconciliation::apply();
	recon_detached_failure( $report );
	recon_assert( 'ready' === $db->versions[7]['readiness_status'] && 'ready' === $db->versions[8]['readiness_status'] && ! isset( $report['updated']['duplicate_subtitles_quarantined'] ), 'Failed duplicate collection/write proof retains all source versions and confirmed main counters.' );
}

/**
 * Build a main pass with meaningful item/version/binding writes before legacy import.
 *
 * @return Recon_Youtube_DB Controlled main-family fixture.
 */
function recon_main_setup() {
	$db                            = recon_reset();
	$db->items[1]['language_code'] = 'EN';
	$db->versions[7]               = recon_version( array( 'language_code' => 'EN' ) );
	$db->bindings[21]              = array(
		'id'                       => 21,
		'item_id'                  => 0,
		'youtube_video_version_id' => 7,
		'subtitle_version_id'      => 0,
	);
	$db->translations[31]          = recon_translation();
	return $db;
}
/**
 * Assert main failure retains every preimage and admits no detached work.
 *
 * @param array  $report Public report.
 * @param array  $before Owned row preimages.
 * @param string $stage Expected finite required stage.
 * @return void
 */
function recon_main_failure( $report, $before, $stage ) {
	$db = $GLOBALS['wpdb'];
	recon_failure( $report, 'reconciliation_failed', 'languages_read' !== $stage );
	recon_assert( $stage === $report['errors'][0]['stage'], 'Main proof failure retains its stable family stage.' );
	recon_assert( array( $db->items, $db->versions, $db->bindings, $db->translations ) === $before, 'Owned main failure restores items, versions and bindings and retains every legacy source.' );
	recon_assert( array() === $db->effect_observations && true === $db->suppress_errors, 'Required main failure restores suppression and performs no detached filesystem/provider preparation.' );
}

$db     = recon_main_setup();
$report = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $report['updated']['item_languages'] && 1 === $report['updated']['caption_binding_item_ids'] && 1 === $report['updated']['legacy_translation_versions_backfilled'], 'Healthy required main families confirm item, binding and legacy outcomes.' );
$items_index    = array_search( 'main_items', $db->events, true );
$versions_index = array_search( 'main_versions', $db->events, true );
$write_index    = array_search( 'item_language_write', $db->events, true );
recon_assert( $items_index < $versions_index && $versions_index < $write_index, 'Every item locks before all versions, and both collections admit before item writes.' );

$db                            = recon_reset( false );
$db->language_rows             = array();
$db->translation_table_present = true;
$db->last_result               = array( (object) array( 'id' => 987 ) );
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === array_sum( $report['updated'] ), 'Native empty required families succeed and cannot reuse stale last_result.' );
$db                            = recon_reset();
$db->items[1]['youtube_id']    = null;
$db->items[1]['language_code'] = null;
$db->items[1]['book_language'] = 'DE';
$db->versions[7]               = recon_version(
	array(
		'language_code' => null,
		'version_role'  => null,
		'source_type'   => null,
		'source_value'  => null,
		'source_hash'   => null,
	)
);
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 'de' === $db->items[1]['language_code'] && 'main' === $db->versions[7]['version_role'] && null === $db->versions[7]['language_code'] && 'quarantined' === $db->versions[7]['readiness_status'], 'Legitimate SQL NULL fields preserve item fallback and invalid-source quarantine without rewriting the NULL version language.' );

// Valid ready rows retain SQL NULL language across all reconciliation phases.
$db              = recon_reset();
$db->versions[7] = recon_version(
	array(
		'language_code'   => null,
		'source_metadata' => '{"fixture":"youtube"}',
	)
);
$db->versions[8] = recon_version(
	array(
		'id'                => 8,
		'file_type'         => 'epub',
		'source_type'       => 'local_file',
		'source_value'      => 'main.epub',
		'language_code'     => null,
		'original_filename' => 'main.epub',
		'version_role'      => 'main',
		'source_hash'       => hash( 'sha256', 'main EPUB fixture' ),
		'source_metadata'   => '{"fixture":"epub-main"}',
	)
);
$db->versions[9] = recon_version(
	array(
		'id'                => 9,
		'file_type'         => 'epub',
		'source_type'       => 'local_file',
		'source_value'      => 'translated.epub',
		'language_code'     => null,
		'original_filename' => 'translated.epub',
		'version_role'      => 'translated_document',
		'source_hash'       => hash( 'sha256', 'translated EPUB fixture' ),
		'source_metadata'   => '{"fixture":"translated-epub"}',
	)
);
$before_versions = $db->versions;
$report          = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 0 === $report['counts']['non_bcp47_version_languages'] && 0 === $report['counts']['unknown_subtitle_languages'] && $before_versions === $db->versions, 'Preflight skips NULL version-language normalization without changing YouTube or EPUB metadata.' );
$report = Free_Library_Reconciliation::verify();
recon_assert( true === $report['verified'] && array() === $report['errors'] && 0 === $report['counts']['non_bcp47_version_languages'] && $before_versions === $db->versions, 'Verification accepts retained NULL languages without rewriting canonical versions.' );
$report = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'], 'Apply completes for canonical YouTube and EPUB rows whose stored language is SQL NULL.' );
recon_assert( $before_versions === $db->versions, 'Apply retains canonical YouTube and EPUB version rows whose stored language is SQL NULL.' );
recon_assert( ! in_array( 'version_language_update', $db->events, true ), 'Apply omits language_code from every version update when the stored version language is SQL NULL.' );
recon_assert( null === $db->versions[7]['language_code'] && '{"fixture":"youtube"}' === $db->versions[7]['source_metadata'] && null === $db->versions[8]['language_code'] && '{"fixture":"epub-main"}' === $db->versions[8]['source_metadata'] && null === $db->versions[9]['language_code'] && '{"fixture":"translated-epub"}' === $db->versions[9]['source_metadata'], 'Apply preserves exact NULL language and raw metadata for YouTube main, local EPUB main and translated_document rows.' );

// The subtitle path still treats NULL as undetermined for review and quarantine.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->versions[7]            = recon_version(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'fixture-subtitle.srt',
		'file_type'         => 'text/vtt',
		'language_code'     => null,
		'version_role'      => 'subtitle',
		'original_filename' => 'fixture-subtitle.srt',
		'source_hash'       => hash( 'sha256', 'subtitle fixture' ),
		'readiness_status'  => 'ready',
	)
);
$before_subtitle            = $db->versions[7];
$report                     = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 0 === $report['counts']['non_bcp47_version_languages'] && 1 === $report['counts']['unknown_subtitle_languages'] && 'und' === $report['unknown_subtitle_languages'][0]['language_code'] && 'language_undetermined' === $report['unknown_subtitle_languages'][0]['reason'], 'Preflight retains the NULL subtitle unknown-language audit while excluding it from version normalization debt.' );
$report = Free_Library_Reconciliation::verify();
recon_assert( false === $report['verified'] && 1 === $report['counts']['unknown_subtitle_languages'] && $before_subtitle === $db->versions[7], 'Verification continues to refuse an unknown-language subtitle without mutating its NULL source row.' );
$report            = Free_Library_Reconciliation::apply();
$expected_subtitle = array_merge(
	$before_subtitle,
	array(
		'readiness_status' => 'quarantined',
		'is_primary'       => 0,
	)
);
recon_assert( array() === $report['errors'] && 1 === $report['updated']['unknown_subtitles_quarantined'] && $expected_subtitle === $db->versions[7] && null === $db->versions[7]['language_code'], 'Apply quarantines the NULL-language subtitle as undetermined without inventing a stored language.' );
recon_assert( array() === $GLOBALS['recon_canonical_calls'] && 0 === $GLOBALS['recon_subtitle_canonicalize'] && 'und' === $report['warnings'][0]['subtitle_language'], 'Unknown NULL subtitle remains in the existing refusal path and never reaches canonicalization.' );

// A physically contracted item table keeps a virtual legacy field without reading the retired column.
$db                            = recon_reset();
$db->items[1]['youtube_id']    = null;
$db->items[1]['language_code'] = 'en';
unset( $db->items[1]['book_language'] );
$db->missing_columns = array( 'book_language' );
$before              = array( $db->items, $db->versions );
$report              = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 0 === $report['counts']['non_bcp47_item_languages'] && array( $db->items, $db->versions ) === $before, 'Canonical-only absent-column audit is complete and performs no row backfill.' );
$report = Free_Library_Reconciliation::verify();
recon_assert( true === $report['verified'] && array() === $report['errors'] && array( $db->items, $db->versions ) === $before, 'Retired optional column does not affect canonical schema completeness or verification.' );
$db->items[1]['language_code'] = 'EN';
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 'en' === $db->items[1]['language_code'] && 1 === $report['updated']['item_languages'] && ! array_key_exists( 'book_language', $db->items[1] ), 'Canonical-only apply normalizes through the locked NULL alias without recreating the retired field.' );
recon_assert( in_array( 'audit_legacy_language_column', $db->events, true ) && in_array( 'main_legacy_language_column', $db->events, true ), 'Audit and owning main pass independently probe the optional column in their actual phases.' );
$db                            = recon_reset();
$db->items[1]['youtube_id']    = null;
$db->items[1]['language_code'] = 'EN';
$db->items[1]['book_language'] = 'DE';
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 'en' === $db->items[1]['language_code'] && 'DE' === $db->items[1]['book_language'], 'Present historical language never overrides a conflicting canonical code during explicit apply.' );

$db->missing_columns = array( 'book_language' );
unset( $db->items[1]['book_language'] );
$db->items[1]['language_code'] = null;
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 'und' === $db->items[1]['language_code'], 'Absent physical legacy language retains the established und normalization fallback.' );
// One shared native envelope matrix covers all newly required collection families.
$main_families = array(
	'main_languages'              => 'languages_read',
	'main_items'                  => 'main_items_read',
	'main_legacy_language_column' => 'main_items_read',
	'main_versions'               => 'main_versions_read',
	'main_bindings'               => 'caption_bindings_read',
	'legacy_schema'               => 'legacy_translation_schema',
	'main_translations'           => 'legacy_translation_read',
	'legacy_candidate'            => 'legacy_translation_replay',
);
foreach ( $main_families as $label => $stage ) {
	foreach ( array( false, 'error', 'string_count', 'malformed_row', 'duplicate' ) as $main_fault_mode ) {
		$db                  = recon_main_setup();
		$db->suppress_errors = true;
		// Ensure replay has a selected exact-track row for envelope/claim admission.
		$db->versions[44]     = recon_version(
			array(
				'id'              => 44,
				'language_code'   => 'de',
				'version_role'    => 'translated_document',
				'source_type'     => 'url',
				'source_value'    => 'unrelated',
				'source_metadata' => null,
			)
		);
		$before               = array( $db->items, $db->versions, $db->bindings, $db->translations );
		$db->faults[ $label ] = array(
			static function ( $fixture, $normal ) use ( $main_fault_mode ) {
				if ( false === $main_fault_mode ) {
					return false;
				}
				$count = $normal();
				if ( 'error' === $main_fault_mode ) {
					$fixture->last_error = 'secret private-host';
				} elseif ( 'string_count' === $main_fault_mode ) {
					return (string) $count;
				} elseif ( 'malformed_row' === $main_fault_mode ) {
					$fixture->last_result = array( array( 'id' => 1 ) );
					return 1;
				} else {
					$fixture->last_result[] = $fixture->last_result[0];
					return $count + 1;
				}
				return $count;
			},
		);
		recon_main_failure( Free_Library_Reconciliation::apply(), $before, $stage );
		if ( 'main_legacy_language_column' === $label ) {
			recon_assert( ! in_array( 'main_items', $db->events, true ), 'Failed or malformed owning optional-column proof never issues the locked all-item read.' );
		}
	}
}
// Malformed consumed fields fail before the family's first write, including its later rows.
$bad_main_fields = array(
	'main_languages'    => array( 'language_code' => '' ),
	'main_items'        => array( 'book_language' => 1 ),
	'main_versions'     => array(
		'item_id'          => '01',
		'file_type'        => null,
		'source_value'     => false,
		'provider_managed' => '1e0',
		'source_metadata'  => array(),
	),
	'main_bindings'     => array(
		'item_id'                  => 1,
		'subtitle_version_id'      => null,
		'youtube_video_version_id' => '01',
	),
	'legacy_schema'     => array( 'table_name' => 'wrong_table' ),
	'main_translations' => array(
		'type'         => null,
		'language'     => 1,
		'source_type'  => 'URL',
		'source_value' => false,
		'notes'        => array(),
		'is_encrypted' => '01',
	),
	'legacy_candidate'  => array(
		'item_id'       => 2,
		'version_role'  => 'Translated_document',
		'language_code' => 'DE',
		'source_type'   => false,
	),
);
foreach ( $bad_main_fields as $label => $fields ) {
	foreach ( $fields as $field => $bad_value ) {
		$db                   = recon_main_setup();
		$db->suppress_errors  = true;
		$db->versions[44]     = recon_version(
			array(
				'id'            => 44,
				'language_code' => 'de',
				'version_role'  => 'translated_document',
				'source_type'   => 'url',
				'source_value'  => 'unrelated',
			)
		);
		$before               = array( $db->items, $db->versions, $db->bindings, $db->translations );
		$db->faults[ $label ] = array(
			static function ( $fixture, $normal ) use ( $field, $bad_value ) {
				$count = $normal();
				$fixture->last_result[ count( $fixture->last_result ) - 1 ]->$field = $bad_value;
				return $count;
			},
		);
		recon_main_failure( Free_Library_Reconciliation::apply(), $before, $main_families[ $label ] );
	}
}

// Required writes cannot confirm zero without exact stored fields or fresh diagnostics.
foreach ( array(
	'item_language_write' => 'item_language_write',
	'binding_write'       => 'caption_binding_write',
) as $label => $stage ) {
	foreach ( array( 0, 'error', '1' ) as $fault ) {
		$db                   = recon_main_setup();
		$db->suppress_errors  = true;
		$before               = array( $db->items, $db->versions, $db->bindings, $db->translations );
		$db->faults[ $label ] = array( $fault );
		$expected_stage       = 0 === $fault ? ( 'binding_write' === $label ? 'caption_binding_readback' : 'item_language_readback' ) : $stage;
		recon_main_failure( Free_Library_Reconciliation::apply(), $before, $expected_stage );
	}
	$db                   = recon_main_setup();
	$db->faults[ $label ] = array(
		static function ( $fixture, $normal ) {
				$normal();
				return 0;
		},
	);
	$report               = Free_Library_Reconciliation::apply();
	recon_assert( array() === $report['errors'], 'Native zero after an exact applied outcome succeeds only through required readback.' );
}
foreach ( array(
	'item_language_readback' => 'item_language_readback',
	'binding_readback'       => 'caption_binding_readback',
) as $label => $stage ) {
	foreach ( array( 'error', 'mismatch' ) as $main_fault_mode ) {
		$db                   = recon_main_setup();
		$db->suppress_errors  = true;
		$before               = array( $db->items, $db->versions, $db->bindings, $db->translations );
		$db->faults[ $label ] = array(
			static function ( $fixture, $normal ) use ( $main_fault_mode, $label ) {
				$count = $normal();
				if ( 'error' === $main_fault_mode ) {
					$fixture->last_error = 'secret private-host';
				} elseif ( 'binding_readback' === $label ) {
					++$fixture->last_result[0]->subtitle_version_id;
				} else {
					$fixture->last_result[0]->language_code = 'DE';
				}
				return $count;
			},
		);
		recon_main_failure( Free_Library_Reconciliation::apply(), $before, $stage );
	}
}

// Orphan disposition includes already quarantined managed records; staging/deletion stay retained.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
foreach ( array( 'ready', 'quarantined', 'trashed', 'pending_delete' ) as $offset => $readiness ) {
	$fixture_version_id                  = 7 + $offset;
	$db->versions[ $fixture_version_id ] = recon_subtitle(
		array(
			'id'               => $fixture_version_id,
			'item_id'          => 404,
			'provider_managed' => 1,
			'readiness_status' => $readiness,
			'source_hash'      => 'known',
		)
	);
}
$db->versions[11] = recon_subtitle(
	array(
		'id'                => 11,
		'item_id'           => 0,
		'provider_managed'  => 1,
		'source_hash'       => 'known',
		'file_type'         => 'mp4',
		'original_filename' => 'fixture.mp4',
	)
);
$protected_before = array( $db->versions[9], $db->versions[10], $db->versions[11] );
$report           = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 2 === $report['updated']['orphan_versions_quarantined'] && 0 === $db->versions[7]['provider_managed'] && 0 === $db->versions[8]['provider_managed'], 'Positive orphan quarantine clears management even when already quarantined.' );
recon_assert( array( $db->versions[9], $db->versions[10], $db->versions[11] ) === $protected_before && array() === $db->effect_observations, 'Deleted, pending and staging sources retain fields and receive no conversion/playback preparation.' );
foreach ( array(
	'other_write'       => 'orphan_version_write',
	'required_readback' => 'orphan_version_readback',
) as $label => $stage ) {
	$db                         = recon_reset();
	$db->suppress_errors        = true;
	$db->items[1]['youtube_id'] = null;
	$db->versions[7]            = recon_version(
		array(
			'item_id'          => 404,
			'readiness_status' => 'quarantined',
			'provider_managed' => 1,
			'source_type'      => 'url',
		)
	);
	$before                     = array( $db->items, $db->versions, $db->bindings, $db->translations );
	$db->faults[ $label ]       = array( 'error' );
	recon_main_failure( Free_Library_Reconciliation::apply(), $before, $stage );
}

// COALESCE compatibility preserves existing zero video ownership and video-first precedence.
$db                         = recon_reset();
$db->items[1]['youtube_id'] = null;
$db->items[2]               = recon_item(
	array(
		'id'         => 2,
		'youtube_id' => null,
	)
);
$db->versions[7]            = recon_version( array( 'item_id' => 0 ) );
$db->versions[8]            = recon_version(
	array(
		'id'      => 8,
		'item_id' => 2,
	)
);
$db->versions[9]            = recon_version(
	array(
		'id'      => 9,
		'item_id' => 1,
	)
);
foreach ( array( array( 7, 8 ), array( 999, 8 ), array( 999, 998 ), array( 9, 8 ) ) as $offset => $refs ) {
	$fixture_binding_id                  = 21 + $offset;
	$db->bindings[ $fixture_binding_id ] = array(
		'id'                       => $fixture_binding_id,
		'item_id'                  => 0,
		'youtube_video_version_id' => $refs[0],
		'subtitle_version_id'      => $refs[1],
	);
}
$db->bindings[25] = array(
	'id'                       => 25,
	'item_id'                  => 123,
	'youtube_video_version_id' => 9,
	'subtitle_version_id'      => 8,
);
$report           = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 2 === $report['updated']['caption_binding_item_ids'] && 0 === $db->bindings[21]['item_id'] && 2 === $db->bindings[22]['item_id'] && 0 === $db->bindings[23]['item_id'] && 1 === $db->bindings[24]['item_id'] && 123 === $db->bindings[25]['item_id'], 'Binding owner proof preserves video-first including zero, missing-video fallback, missing refs and existing nonzero owner.' );

// Replay recognizes all historical forms with opaque identity and validates every claim first.
foreach ( array( 'direct', 'marker', 'original', 'case_mismatch', 'mismatched_marker' ) as $form ) {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	$db->translations[31]       = recon_translation();
	$legacy                     = $db->translations[31];
	$metadata                   = 'marker' === $form ? wp_json_encode( array( 'legacy_translation' => array( 'id' => '31' ) ) ) : ( 'original' === $form ? wp_json_encode(
		array(
			'original_source_type'  => $legacy['source_type'],
			'original_source_value' => $legacy['source_value'],
		)
	) : ( 'mismatched_marker' === $form ? wp_json_encode( array( 'legacy_translation' => array( 'id' => 99 ) ) ) : null ) );
	$db->versions[44]           = recon_version(
		array(
			'id'              => 44,
			'language_code'   => 'de',
			'version_role'    => 'translated_document',
			'source_type'     => 'direct' === $form || 'case_mismatch' === $form ? $legacy['source_type'] : 'local_file',
			'source_value'    => 'direct' === $form ? $legacy['source_value'] : ( 'case_mismatch' === $form ? strtoupper( $legacy['source_value'] ) : 'fixture.pdf' ),
			'source_metadata' => $metadata,
		)
	);
	$report                     = Free_Library_Reconciliation::apply();
	$expected_imports           = in_array( $form, array( 'case_mismatch', 'mismatched_marker' ), true ) ? 1 : 0;
	recon_assert( array() === $report['errors'] && $expected_imports === $report['updated']['legacy_translation_versions_backfilled'] && $legacy === $db->translations[31], 'All historical replay forms match exactly; opaque case aliases and unrelated marker IDs remain nonmatches.' );
}
foreach ( array( 'malformed JSON', 'null', '17', '{"legacy_translation":null}', '{"legacy_translation":{"id":"031"}}', '{"legacy_translation":{"id":"31suffix"}}', '{"legacy_translation":{"id":0}}', '{"original_source_type":"url"}', '{"original_source_type":null,"original_source_value":"x"}' ) as $bad_metadata ) {
	$db                  = recon_main_setup();
	$db->suppress_errors = true;
	$legacy              = $db->translations[31];
	// A newer matching direct tuple must not hide a later uncertain claim.
	$db->versions[45] = recon_version(
		array(
			'id'            => 45,
			'language_code' => 'de',
			'version_role'  => 'translated_document',
			'source_type'   => $legacy['source_type'],
			'source_value'  => $legacy['source_value'],
		)
	);
	$db->versions[44] = recon_version(
		array(
			'id'              => 44,
			'language_code'   => 'de',
			'version_role'    => 'translated_document',
			'source_metadata' => $bad_metadata,
		)
	);
	$before           = array( $db->items, $db->versions, $db->bindings, $db->translations );
	recon_main_failure( Free_Library_Reconciliation::apply(), $before, 'legacy_translation_replay' );
	recon_assert( ! in_array( 'insert', $db->events, true ), 'Malformed later replay claims prevent duplicate insertion despite an earlier match.' );
}
$db                            = recon_reset();
$db->items[1]['youtube_id']    = null;
$db->translations[31]          = recon_translation(
	array(
		'source_value'      => null,
		'notes'             => null,
		'original_filename' => null,
	)
);
$db->translation_table_present = false;
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $report['updated']['legacy_translation_versions_backfilled'] && ! in_array( 'main_translations', $db->events, true ), 'Exact clean schema absence skips only the optional legacy collection.' );
$db->translation_table_present = true;
$report                        = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 0 === $report['updated']['legacy_translation_versions_backfilled'], 'Present legacy table admits nullable source fields and preserves invalid-source skip.' );
// Required audit payloads remain unknown on uncertainty; reuse one count protocol matrix.
foreach ( array(
	'generic_count'                => 'items',
	'audit_legacy_language_column' => 'non_bcp47_item_languages',
) as $family => $count_name ) {
	foreach ( array( false, true, 1.0, -1, '0', 'error', 'throw', 'payload' ) as $fault ) {
		$db                    = recon_reset( false );
		$db->suppress_errors   = true;
		$db->faults[ $family ] = array(
			'payload' === $fault ? static function ( $db ) {
					$db->last_result = array( (object) array( 'issue_count' => '00' ) );
					return 1;
			} : $fault,
		);
		$report                = Free_Library_Reconciliation::verify( true );
		recon_assert( null === $report['counts'][ $count_name ] && ! $report['verified'] && ! empty( $report['errors'] ) && 0 === $GLOBALS['recon_drive'] && true === $db->suppress_errors, 'Uncertain required audit family remains NULL, preserves suppression, denies provider work and promotion.' );
		recon_assert( ! str_contains( wp_json_encode( $report ), 'secret' ), 'Count diagnostics retain no database bytes.' );
	}
}
foreach ( array( 'audit_tables', 'audit_columns', 'audit_legacy_language_column', 'audit_item_languages', 'audit_version_languages', 'audit_subtitles' ) as $family ) {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	$db->versions[7]            = recon_version( array( 'version_role' => 'subtitle' ) );
	$db->faults[ $family ]      = array(
		static function ( $db, $normal ) {
				$normal();
				$db->last_result = array( (object) array( 'id' => 7 ) );
				return 1;
		},
	);
	$report                     = Free_Library_Reconciliation::verify( true );
	recon_assert( ! $report['verified'] && ! empty( $report['errors'] ) && 0 === $GLOBALS['recon_drive'] && ! in_array( 'option_write', $db->events, true ), 'Malformed schema/language family blocks provider admission and readiness promotion.' );
}
$db                             = recon_reset();
$db->faults['table_resolution'] = array( 'throw' );
$report                         = Free_Library_Reconciliation::preflight( true );
recon_assert( 16 === count( $report['counts'] ) && array( null ) === array_values( array_unique( $report['counts'], SORT_REGULAR ) ) && 'audit_setup' === $report['errors'][0]['context'] && 0 === $GLOBALS['recon_drive'], 'Setup exceptions preserve complete report shape and unknown counts.' );
$db     = recon_reset( false );
$report = Free_Library_Reconciliation::preflight( true );
recon_assert( array() === $report['errors'] && true === $report['drive']['checked'] && 0 === $report['drive']['valid'] && 0 === $GLOBALS['recon_drive'], 'Proved empty collections admit an empty Drive audit without constructing a provider.' );
$db                            = recon_reset();
$db->items[1]['youtube_id']    = null;
$db->items[1]['language_code'] = null;
$db->versions[7]               = recon_version( array( 'language_code' => null ) );
$report                        = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && is_int( $report['counts']['non_bcp47_item_languages'] ) && 0 === $report['counts']['non_bcp47_version_languages'], 'Item-language audit remains unchanged while SQL NULL version language is excluded from normalization debt.' );
$db->versions[7]['language_code'] = 'EN';
$report                           = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 1 === $report['counts']['non_bcp47_version_languages'], 'Non-NULL uppercase version language remains normalization debt.' );
$db                               = recon_reset( false );
$db->versions[7]                  = recon_version( array( 'language_code' => null ) );
$GLOBALS['recon_normalize_throw'] = true;
$report                           = Free_Library_Reconciliation::preflight();
recon_assert( array() === $report['errors'] && 0 === $report['counts']['non_bcp47_version_languages'], 'A NULL-only version-language family does not invoke normalization.' );
$db                               = recon_reset();
$db->versions[7]                  = recon_version( array( 'language_code' => 'EN' ) );
$GLOBALS['recon_normalize_throw'] = true;
$report                           = Free_Library_Reconciliation::preflight();
$error_contexts                   = array_column( $report['errors'], 'context' );
recon_assert( null === $report['counts']['non_bcp47_item_languages'] && null === $report['counts']['non_bcp47_version_languages'] && array( 'read_item_languages', 'read_version_languages' ) === $error_contexts, 'Item and non-NULL version-language normalization exceptions leave both family counts unknown.' );

/**
 * Prepare one ordinary Drive document without playback/conversion effects.
 *
 * @return Recon_Youtube_DB Controlled fixture database.
 */
function recon_drive_setup() {
	$db                         = recon_reset();
	$db->items[1]['youtube_id'] = null;
	$db->versions[7]            = recon_version(
		array(
			'source_type'     => 'google_drive',
			'source_value'    => 'OpaqueDriveID',
			'source_metadata' => '{"opaque":"retained"}',
		)
	);
	return $db;
}
$db                       = recon_drive_setup();
$db->faults['drive_file'] = array( new Recon_Drive_File( 'OpaqueDriveID' ) );
$report                   = Free_Library_Reconciliation::preflight( true );
recon_assert(
	array() === $report['errors'] && true === $report['drive']['checked'] && 1 === $report['drive']['valid'] && array(
		array(
			'active' => false,
			'fields' => 'id',
		),
	) === $GLOBALS['recon_drive_calls'],
	'Only an exact SDK identity inspected on idle SQL is valid.'
);
foreach ( array(
	'drive_factory' => null,
	'drive_auth'    => 'true',
	'drive_file'    => new stdClass(),
	'drive_getter'  => 'throw',
	'wrong_id'      => new Recon_Drive_File( 'opaquedriveid' ),
) as $family => $fault ) {
	$db = recon_drive_setup();
	$db->faults[ 'wrong_id' === $family ? 'drive_file' : $family ] = array( $fault );
	if ( 'drive_getter' === $family ) {
		$db->faults['drive_file'] = array( new Recon_Drive_File( 'OpaqueDriveID' ) ); }
	$report = Free_Library_Reconciliation::preflight( true );
	recon_assert( false === $report['drive']['checked'] && ! empty( $report['errors'] ) && 0 === $report['drive']['missing'] && ! str_contains( wp_json_encode( $report ), 'secret' ), 'Malformed provider protocols and opaque ID aliases are uncertainty, never unavailable claims.' );
}
$db     = recon_drive_setup();
$report = Free_Library_Reconciliation::preflight( true );
recon_assert( true === $report['drive']['checked'] && 1 === $report['drive']['missing'] && 7 === $report['drive']['errors'][0]['version_id'] && ! str_contains( wp_json_encode( $report ), 'secret' ), 'Expected unavailable provider results produce only fixed public diagnostics and exact version identity.' );

// A provider failure that does not prove 404 absence is a finite audit error;
// it must not become an unavailable claim or quarantine a working version.
$db                               = recon_drive_setup();
$GLOBALS['recon_drive_not_found'] = false;
$report                           = Free_Library_Reconciliation::preflight( true );
recon_assert(
	true === $report['drive']['checked'] && 0 === $report['drive']['missing'] && 0 === $report['drive']['valid']
	&& array() !== $report['drive']['errors'] && 'drive_inspection_failed' === $report['drive']['errors'][0]['code']
	&& 7 === $report['drive']['errors'][0]['version_id'] && ! str_contains( wp_json_encode( $report ), 'secret' ),
	'A non-404 provider error is reported as a finite inspection error, not proved absence.'
);
$db                               = recon_drive_setup();
$GLOBALS['recon_drive_not_found'] = false;
$report                           = Free_Library_Reconciliation::apply( true );
recon_assert(
	! empty( $report['errors'] ) && 0 === $report['updated']['drive_versions_quarantined']
	&& 'ready' === $db->versions[7]['readiness_status'] && '{"opaque":"retained"}' === $db->versions[7]['source_metadata']
	&& ! in_array( 'drive_write', $db->events, true ),
	'A transient provider failure leaves the working Drive version untouched and does not report a clean apply.'
);
foreach ( array( 'active', 'unknown' ) as $state ) {
	$db                     = recon_drive_setup();
	$db->transaction_active = 'active' === $state;
	$db->probe_unknown      = 'unknown' === $state;
	$report                 = Free_Library_Reconciliation::verify( true );
	recon_assert( ! $report['verified'] && 0 === $GLOBALS['recon_drive'] && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->events, true ) && ! in_array( 'option_write', $db->events, true ), 'Borrowed or unknown SQL permits audit reads but denies providers and promotion without transaction takeover.' );
}
$db                       = recon_drive_setup();
$db->faults['drive_file'] = array(
	static function ( $db, $normal ) {
		$result = $normal();
		$db->transaction_active = true;
		return $result;
	},
);
$report                   = Free_Library_Reconciliation::preflight( true );
recon_assert( ! $report['drive']['checked'] && $db->transaction_active && 1 === count( $GLOBALS['recon_drive_calls'] ) && ! in_array( 'drive_getter', $db->events, true ), 'Provider-created SQL is retained and stops further inspection.' );

// Optional writes use exact private snapshots and retain all confirmed main outcomes.
$db     = recon_drive_setup();
$report = Free_Library_Reconciliation::apply( true );
recon_assert( array() === $report['errors'] && 1 === $report['updated']['drive_versions_quarantined'] && 'quarantined' === $db->versions[7]['readiness_status'] && '{"opaque":"retained"}' === $db->versions[7]['source_metadata'], 'Unavailable exact Drive snapshot is quarantined after a separate proved commit without source loss.' );
foreach ( array( 'source_value', 'item_id', 'source_metadata' ) as $field ) {
	$db                       = recon_drive_setup();
	$db->faults['drive_file'] = array(
		static function ( $db, $normal ) use ( $field ) {
				$result = $normal();
				$db->versions[7][ $field ] = 'item_id' === $field ? 0 : 'independent drift';
				return $result;
		},
	);
	$report                   = Free_Library_Reconciliation::apply( true );
	recon_assert( ! empty( $report['errors'] ) && 0 === $report['updated']['drive_versions_quarantined'] && 'ready' === $db->versions[7]['readiness_status'] && ! in_array( 'drive_write', $db->events, true ), 'Source, owner or metadata drift cannot quarantine a substituted current row.' );
}
foreach ( array( 'quarantined', 'trashed', 'pending_delete', 'absent' ) as $state ) {
	$db                       = recon_drive_setup();
	$db->faults['drive_file'] = array(
		static function ( $db, $normal ) use ( $state ) {
			$result = $normal();
			if ( 'absent' === $state ) {
				unset( $db->versions[7] );
			} else {
				$db->versions[7]['readiness_status'] = $state;
			} return $result;
		},
	);
	$report                   = Free_Library_Reconciliation::apply( true );
	recon_assert( array() === $report['errors'] && 0 === $report['updated']['drive_versions_quarantined'] && ! in_array( 'drive_write', $db->events, true ), 'Clean disappearance and protected lifecycle transitions are retained without an optional write.' );
}
foreach ( array(
	'drive_write'      => 0,
	'diagnostic_write' => 'error',
	'drive_readback'   => static function ( $db, $normal ) {
		$result = $normal();
		$db->last_result[0]->source_metadata = 'wrong snapshot';
		return $result; },
) as $family => $fault ) {
	$db     = recon_drive_setup();
	$source = $db->versions[7];
	$db->faults[ 'diagnostic_write' === $family ? 'drive_write' : $family ] = array( $fault );
	$report = Free_Library_Reconciliation::apply( true );
	recon_assert( ! empty( $report['errors'] ) && 0 === $report['updated']['drive_versions_quarantined'] && $source === $db->versions[7] && ! $db->transaction_active, 'Unproved optional write/readback rolls back only its owned family and retains source.' );
}
$db                            = recon_drive_setup();
$db->items[1]['language_code'] = 'EN';
$db->faults['drive_auth']      = array( false );
$report                        = Free_Library_Reconciliation::apply( true );
recon_assert( ! empty( $report['errors'] ) && 1 === $report['updated']['item_languages'] && 'en' === $db->items[1]['language_code'] && 0 === $report['updated']['drive_versions_quarantined'], 'Later optional uncertainty preserves a confirmed main item-language repair.' );

// Fixed cache completion proves token, native option and object cache.
$db = recon_reset();
unset( $db->option_rows['free_library_public_cache_version'] );
$report = Free_Library_Reconciliation::apply();
recon_assert( array() === $report['errors'] && 1 === $GLOBALS['recon_cache'] && 'fixture-cache-1' === $db->option_rows['free_library_public_cache_version'], 'A genuinely absent prior cache option completes once with a proved new token.' );
foreach ( array(
	'cache_invalidation' => 'previous-cache',
	'malformed_token'    => false,
	'cache_get_option'   => 'wrong token',
	'cache_object'       => 'wrong token',
	'cache_option'       => static function ( $db, $normal ) {
		$normal();
		$db->last_result[0]->option_value = 'previous-cache';
		return 1; },
) as $family => $fault ) {
	$db = recon_reset();
	$db->items[1]['language_code'] = 'EN';
	$db->faults[ 'malformed_token' === $family ? 'cache_invalidation' : $family ] = 'cache_option' === $family ? array( static fn( $db, $normal ) => $normal(), $fault ) : array( $fault );
	$report = Free_Library_Reconciliation::apply();
	recon_assert( 'success_cache_invalidation' === $report['errors'][0]['stage'] && 1 === $report['updated']['item_languages'] && 1 === $GLOBALS['recon_cache'], 'Uncertain cache completion retains committed item-language work and never repeats the bump.' );
}
foreach ( array( 'diagnostic', 'malformed_diagnostic', 'active', 'unknown' ) as $fault ) {
	$db                               = recon_reset();
	$db->items[1]['language_code']    = 'EN';
	$db->faults['cache_invalidation'] = array(
		static function ( $db, $normal ) use ( $fault ) {
			$result = $normal();
			if ( 'active' === $fault ) {
				$db->transaction_active = true;
			} elseif ( 'unknown' === $fault ) {
				$db->probe_unknown = true;
			} else {
				$db->last_error = 'diagnostic' === $fault ? 'secret cache diagnostic' : array();
			} return $result;
		},
	);
	$report                           = Free_Library_Reconciliation::apply();
	$events                           = array_slice( $db->events, array_search( 'cache_invalidation', $db->events, true ) + 1 );
	recon_assert( 'success_cache_invalidation' === $report['errors'][0]['stage'] && 1 === $report['updated']['item_languages'] && 1 === $GLOBALS['recon_cache'] && ! in_array( 'cache_option', $events, true ) && ! in_array( 'cache_object', $events, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $events, true ), 'Callback diagnostics or borrowed SQL stop all later cache proof without rollback or loss of confirmed normalization counts.' );
	recon_assert( ! str_contains( wp_json_encode( $report ), 'secret' ), 'Cache diagnostics contain no callback bytes.' );
}
echo "YouTube reconciliation regression passed ({$GLOBALS['recon_checks']} assertions).\n";
