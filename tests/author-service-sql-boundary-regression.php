<?php

declare(strict_types=1);

umask( 0077 );

$author_sql_temp_root = sys_get_temp_dir() . '/free-library-author-sql-' . bin2hex( random_bytes( 5 ) );
mkdir( $author_sql_temp_root . '/wordpress', 0700, true );
define( 'ABSPATH', $author_sql_temp_root . '/wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

$GLOBALS['author_sql_assertions'] = 0;
$GLOBALS['author_sql_hooks'] = array();
$GLOBALS['author_sql_storage_setup_calls'] = 0;
$GLOBALS['author_sql_storage_in_transaction'] = array();
$GLOBALS['author_sql_action_in_transaction']  = array();
$GLOBALS['author_sql_valid_user_ids']         = array( 17 );
$GLOBALS['author_sql_attachment_source']      = '';
$GLOBALS['author_sql_copy_fault']             = '';
$GLOBALS['author_sql_photo_context']          = false;
$GLOBALS['author_sql_photo_effect_fault']     = '';
$GLOBALS['author_sql_photo_effect_mode']      = 'global';
$GLOBALS['author_sql_photo_effects']          = array();

/**
 * Inject one photo-context callback fault without changing ordinary callers.
 *
 * @param string $point Existing external-effect boundary.
 */
function author_sql_photo_effect( string $point ): void {
	if ( ! $GLOBALS['author_sql_photo_context'] ) {
		return;
	}
	$GLOBALS['author_sql_photo_effects'][] = $point;
	if ( $point !== $GLOBALS['author_sql_photo_effect_fault'] ) {
		return;
	}
	$GLOBALS['author_sql_photo_effect_fault'] = '';
	if ( 'error' === $GLOBALS['author_sql_photo_effect_mode'] ) {
		$GLOBALS['wpdb']->last_error = 'secret selected-photo callback diagnostic';
	} else {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- A photo callback deliberately replaces the driver to test the original-owner fence.
		$GLOBALS['wpdb'] = new Author_SQL_Boundary_WPDB();
	}
}

function free_library_decode_input( $value ) {
	$GLOBALS['author_sql_decode_calls'] = ( $GLOBALS['author_sql_decode_calls'] ?? 0 ) + 1;
	if ( ! empty( $GLOBALS['author_sql_decode_probe'] ) && is_array( $value ) && isset( $value['aliases'] ) ) {
		foreach ( $value['aliases'] as &$alias ) {
			$alias['name'] = 'Encoded probe' === $alias['name'] ? 'Decoded once' : 'Decoded twice';
		}
		unset( $alias );
	}
	return $value;
}

function sanitize_text_field( $value ): string {
	$GLOBALS['author_sql_sanitize_values'][] = $value;
	if ( 'Alias sanitizer fault' === $value ) {
		throw new RuntimeException( 'secret alias sanitizer detail' );
	}
	return trim( (string) $value );
}

/**
 * Retain the plain synthetic biography used by the metadata-only control.
 *
 * @param mixed $value Synthetic biography.
 * @return string Unchanged plain fixture content.
 */
function wp_kses_post( $value ): string {
	return (string) $value;
}

function wp_unslash( $value ) {
	return $value;
}

function sanitize_title( $value ): string {
	if ( 'Primary structured sanitizer throw' === $value ) {
		throw new RuntimeException( 'private primary sanitizer detail' );
	}
	if ( $GLOBALS['author_sql_storage_setup_calls'] > 0 ) {
		author_sql_photo_effect( 'folder' );
	}
	$slug = strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '-', (string) $value ) );
	return trim( $slug, '-' );
}

function current_time( $type ): string {
	unset( $type );
	return '2026-08-21 00:00:00';
}

function __( $text, $domain = null ): string {
	$observer = $GLOBALS['author_sql_translation_observer'] ?? null;
	if ( $observer instanceof Closure ) {
		return (string) $observer( $text, $domain );
	}
	return (string) $text;
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function get_userdata( $user_id ) {
	++$GLOBALS['author_sql_userdata_calls'];
	if ( isset( $GLOBALS['author_sql_user_lookup_hook'] ) ) {
		$hook = $GLOBALS['author_sql_user_lookup_hook'];
		unset( $GLOBALS['author_sql_user_lookup_hook'] );
		$hook();
	}
	return in_array( (int) $user_id, $GLOBALS['author_sql_valid_user_ids'], true ) ? (object) array( 'ID' => (int) $user_id ) : false;
}

function get_user_by( $field, $value ) {
	unset( $field );
	return get_userdata( $value );
}

function do_action( $name, ...$args ): void {
	$GLOBALS['author_sql_events'][]                = 'action';
	$GLOBALS['author_sql_hooks'][]                 = array( $name, $args );
	$GLOBALS['author_sql_action_in_transaction'][] = ! empty( $GLOBALS['wpdb']->in_transaction );
	if ( ! empty( $GLOBALS['author_sql_hook_throw'] ) ) {
		throw new RuntimeException( 'secret hook failure' );
	}
}

function wp_upload_dir( $time = null, $create_dir = true ): array {
	unset( $time, $create_dir );
	$GLOBALS['author_sql_events'][] = 'storage';
	if ( ! empty( $GLOBALS['author_sql_storage_replace'] ) ) {
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the driver before alias admission to prove the captured handle remains authoritative.
		$GLOBALS['wpdb'] = new Author_SQL_Boundary_WPDB();
	}
	++$GLOBALS['author_sql_storage_setup_calls'];
	$GLOBALS['author_sql_storage_in_transaction'][] = ! empty( $GLOBALS['wpdb']->in_transaction );
	author_sql_photo_effect( 'constructor' );
	return array( 'basedir' => $GLOBALS['author_sql_temp_root'] . '/uploads' );
}

function trailingslashit( $value ): string {
	return rtrim( (string) $value, '/\\' ) . '/';
}

function wp_normalize_path( $value ): string {
	return str_replace( '\\', '/', (string) $value );
}

function apply_filters( $name, $value, ...$args ) {
	unset( $args );
	if ( 'free_library_private_media_root' === $name && 'storage_throw' === $GLOBALS['author_sql_copy_fault'] ) {
		throw new RuntimeException( 'Synthetic storage initialization failure.' );
	}
	return $value;
}

function wp_mkdir_p( $path ): bool {
	if ( ! str_starts_with( $path, $GLOBALS['author_sql_temp_root'] . '/' ) ) {
		throw new RuntimeException( 'Fixture directory is outside the owned root.' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only private directories inside the owned disposable photo-copy fixture root.
	return is_dir( $path ) || mkdir( $path, 0700, true );
}

/**
 * Allocate a private provider-download fixture destination.
 *
 * @param string $name Unused provider filename hint.
 * @return string Owned temporary path.
 * @throws RuntimeException When the private destination is unavailable.
 */
function wp_tempnam( $name ): string {
	unset( $name );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- The synthetic download stays inside the owned mode-0700 fixture root.
	$path = tempnam( $GLOBALS['author_sql_temp_root'], 'drive-photo-' );
	if ( false === $path ) {
		throw new RuntimeException( 'The fixture download destination is unavailable.' );
	}
	return $path;
}

/**
 * Return one owned synthetic backend attachment for the photo-copy control.
 *
 * @param int $attachment_id Synthetic attachment ID.
 * @return string Owned source path or an empty value.
 */
function get_attached_file( $attachment_id ) {
	++$GLOBALS['author_sql_attachment_calls'];
	author_sql_photo_effect( 'attachment' );
	if ( 'attachment_throw' === $GLOBALS['author_sql_copy_fault'] ) {
		throw new RuntimeException( 'Synthetic attachment resolution failure.' );
	}
	return 61 === (int) $attachment_id ? $GLOBALS['author_sql_attachment_source'] : '';
}

/**
 * Use the native image probe behind the WordPress image helper.
 *
 * @param string $filename Owned fixture file.
 * @return array|false Native dimensions and MIME, or failed image inspection.
 */
function wp_getimagesize( $filename ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_getimagesize -- Exercise the actual native image probe on private synthetic bytes.
	$image = getimagesize( $filename );
	author_sql_photo_effect( 'image' );
	return $image;
}

/**
 * Sanitize a synthetic filename without loading the WordPress filesystem.
 *
 * @param string $filename Synthetic filename.
 * @return string Sanitized filename.
 */
function sanitize_file_name( $filename ) {
	if ( str_starts_with( (string) $filename, 'photo.' ) ) {
		author_sql_photo_effect( 'copy' );
	}
	return preg_replace( '/[^a-zA-Z0-9._-]/', '-', $filename );
}

/**
 * Select one synthetic filename with a finite collision budget.
 *
 * @param string $directory Owned fixture directory.
 * @param string $filename  Original filename.
 * @return string Candidate basename.
 */
function wp_unique_filename( $directory, $filename ) {
	$info      = pathinfo( $filename );
	$candidate = $filename;
	for ( $attempt = 1; $attempt <= 32; ++$attempt ) {
		if ( ! file_exists( trailingslashit( $directory ) . $candidate ) ) {
			return $candidate;
		}
		$candidate = $info['filename'] . '-' . $attempt . ( isset( $info['extension'] ) ? '.' . $info['extension'] : '' );
	}
	return $candidate;
}

function author_sql_remove_tree( string $path ): void {
	if ( ! is_dir( $path ) ) return;
	foreach ( array_diff( scandir( $path ) ?: array(), array( '.', '..' ) ) as $entry ) {
		$child = $path . DIRECTORY_SEPARATOR . $entry;
		if ( is_dir( $child ) ) {
			author_sql_remove_tree( $child );
		} else {
			@unlink( $child );
		}
	}
	@rmdir( $path );
}

$GLOBALS['author_sql_temp_root'] = $author_sql_temp_root;
register_shutdown_function(
	static function () use ( $author_sql_temp_root ): void {
		author_sql_remove_tree( $author_sql_temp_root );
	}
);

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code = (string) $code;
		$this->message = (string) $message;
		$this->data = $data;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	public function get_error_data(): array {
		return is_array( $this->data ) ? $this->data : array();
	}
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}

	public function get_table_name( $name ): string {
		$tables = array(
			'authors'       => 'wp_free_library_authors',
			'author_aliases' => 'wp_free_library_author_aliases',
			'author_addresses' => 'wp_free_library_author_addresses',
		);

		if ( ! isset( $tables[ $name ] ) ) {
			throw new RuntimeException( 'Unexpected logical table requested: ' . (string) $name );
		}

		return $tables[ $name ];
	}
}

final class Author_SQL_Boundary_WPDB {
	public $last_error     = '';
	public $insert_id      = 701;
	public $users          = 'wp_users';
	public $prefix         = 'wp_';
	public $in_transaction = false;
	/**
	 * Separate synthetic primary control faults from the later alias family.
	 *
	 * @var bool
	 */
	public bool $primary_phase = false;
	/**
	 * End borrowed primary bookkeeping only after its postwrite read restores.
	 *
	 * @var bool
	 */
	private bool $primary_postwrite_read_pending = false;
	/**
	 * Await the owned completion's final passive transaction-state probe.
	 *
	 * @var bool
	 */
	private bool $primary_commit_probe_pending = false;
	/**
	 * Inner and outer suppression restorations for the final owned state probe.
	 *
	 * @var int
	 */
	private int $primary_completion_restore_remaining = 0;
	/**
	 * Exact current authors-table engine for primary admission.
	 *
	 * @var mixed
	 */
	public $primary_engine = 'InnoDB';
	/**
	 * Fresh primary engine reads.
	 *
	 * @var int
	 */
	public int $primary_engine_reads = 0;
	public $suppressed               = false;
	public $prepare_calls            = array();
	public $queries                  = array();
	public $writes                   = array();
	public $unexpected_queries       = array();
	public $id_mode                  = 'missing';
	public $slug_mode                = 'missing';
	public $name_mode                = 'missing';
	public $duplicate_mode           = 'absent';
	public $id_row;
	/**
	 * Current author row returned only for a locked identity lookup.
	 *
	 * @var object|null
	 */
	public $locked_id_row;
	public $slug_row;
	public $name_rows = array();
	public $duplicate_id = 0;
	public $slug_values = array();
	public $locked_id_mode;
	public $postwrite_row;
	/**
	 * Primary row image retained by the synthetic owned transaction.
	 *
	 * @var object|null
	 */
	public $primary_transaction_row;
	/**
	 * Prior postwrite-image initialization state for rollback.
	 *
	 * @var bool
	 */
	public $primary_transaction_initialized = false;
	/**
	 * Exact scalar identity SQL to finite kind.
	 *
	 * @var array<string,string>
	 */
	public array $identity_read_prepared = array();
	/**
	 * Selected native scalar outcomes, including NULL.
	 *
	 * @var array<string,mixed>
	 */
	public array $identity_read_values = array();
	/**
	 * Selected scalar identity restoration scope.
	 *
	 * @var string
	 */
	private string $identity_restore_pending = '';
	/**
	 * Override only prewrite locked native row lists.
	 *
	 * @var bool
	 */
	public bool $locked_read_override = false;
	/**
	 * Exact prewrite locked result.
	 *
	 * @var mixed
	 */
	public mixed $locked_read_result = null;

	public $postwrite_mode = 'stored';
	/**
	 * Select an exact postwrite native result independently of initial reads.
	 *
	 * @var bool
	 */
	public bool $postwrite_read_override = false;
	/**
	 * Exact selected native locked-result fault.
	 *
	 * @var mixed
	 */
	public mixed $postwrite_read_result = null;

	/**
	 * Prepared bindings for the fixed canonical photo-path CAS, indexed by emitted SQL.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	public array $photo_prepared = array();

	/**
	 * Native uncached photo-query envelope, deliberately not convenience rows.
	 *
	 * @var mixed
	 */
	public mixed $last_result = array();
	/**
	 * Native row count, independently faultable from the query acknowledgment.
	 *
	 * @var mixed
	 */
	public mixed $num_rows = 0;
	/**
	 * One selected finite protocol fault per point; default behavior stays native.
	 *
	 * @var array<string,string>
	 */
	public array $photo_protocol_faults = array();
	/**
	 * Restore only the current photo operation on this original object.
	 *
	 * @var string
	 */
	private string $photo_restore_pending = '';
	/**
	 * Observe original-handle restoration calls without inferring successful state.
	 *
	 * @var list<array{string,mixed}>
	 */
	public array $photo_restorations = array();
	/**
	 * Native result arrays observed immediately before required photo SELECTs.
	 *
	 * @var list<mixed>
	 */
	public array $photo_fresh_results = array();


	/**
	 * Finite snapshot fault sequence; absent entries read actual current state.
	 *
	 * @var array<int,string>
	 */
	public array $photo_read_modes = array();

	/**
	 * Concurrent current-row edits immediately before a selected snapshot read.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $photo_read_changes = array();

	/**
	 * Concurrent current-row edits immediately before the atomic photo CAS.
	 *
	 * @var array<string,mixed>
	 */
	public array $photo_cas_changes = array();

	/**
	 * Exact attempted tuple, including on a refused or uncertain native result.
	 *
	 * @var array<string,mixed>
	 */
	public array $photo_attempt = array();

	/**
	 * Fixed photo-write fault, leaving old identity faults independent.
	 *
	 * @var string
	 */
	public string $photo_write_mode = 'success';

	/**
	 * Number of current photo snapshot reads after the primary persistence.
	 *
	 * @var int
	 */
	public int $photo_reads = 0;

	/**
	 * Number of atomic photo UPDATE attempts.
	 *
	 * @var int
	 */
	public int $photo_updates = 0;

	/**
	 * Distinguish actual stored rows from retained identity-readback fault overrides.
	 *
	 * @var bool
	 */
	private bool $photo_stored_initialized = false;

	/**
	 * Fixed custom-primary write faults, independent of identity/photo controls.
	 *
	 * @var string
	 */
	public string $primary_write_mode = 'success';
	/**
	 * Exact ID reported by the next actual synthetic author INSERT.
	 *
	 * @var mixed
	 */
	public mixed $primary_insert_id = 701;
	/**
	 * Observe the current write/restoration suppression state.
	 *
	 * @var list<bool>
	 */
	public array $primary_write_suppression = array();
	/**
	 * Fresh diagnostics seen immediately before native primary DML.
	 *
	 * @var list<mixed>
	 */
	public array $primary_write_diagnostics = array();
	/**
	 * Keep primary DML restoration separate from required read scopes.
	 *
	 * @var bool
	 */
	private bool $primary_write_restore_pending = false;

	/**
	 * Observe SQL privacy at the current snapshot and prepared CAS boundaries.
	 *
	 * @var array<int,bool>
	 */
	public array $photo_suppression_states = array();

	/**
	 * Exact synthetic native alias rows.
	 *
	 * @var list<array<string,mixed>>
	 */
	public array $alias_rows = array();
	/**
	 * Finite fault points and occurrences.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $alias_faults = array();
	/**
	 * Actual protocol operation counts.
	 *
	 * @var array<string,int>
	 */
	public array $alias_calls = array();
	/**
	 * Fixed prepared protocol bindings.
	 *
	 * @var array<string,array{template:string,args:array}>
	 */
	public array $alias_prepared = array();
	/**
	 * Invocation-owned savepoint preimages.
	 *
	 * @var array<string,array>
	 */
	public array $alias_savepoints = array();
	/**
	 * Exact transaction-start alias image.
	 *
	 * @var array|null
	 */
	public ?array $alias_transaction_rows = null;
	/**
	 * Synthetic native connection identity.
	 *
	 * @var int
	 */
	public int $alias_connection = 123;
	/**
	 * Current private session variable.
	 *
	 * @var string
	 */
	public string $alias_token = '';
	/**
	 * Next native alias ID.
	 *
	 * @var int
	 */
	public int $alias_next_id = 901;
	/**
	 * Current canonical engine.
	 *
	 * @var string
	 */
	public string $alias_engine = 'InnoDB';
	/**
	 * Native autocommit.
	 *
	 * @var int
	 */
	public int $alias_autocommit = 1;
	/**
	 * Synthetic unrelated pending caller work.
	 *
	 * @var string
	 */
	public string $caller_witness = '';
	/**
	 * Observed suppression for alias operations.
	 *
	 * @var list<bool>
	 */
	public array $alias_suppression = array();

	/**
	 * Shared primary START/COMMIT/ROLLBACK, state and restoration faults.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $primary_control_faults = array();
	/**
	 * Actual primary control/probe/restoration observations.
	 *
	 * @var array<string,int>
	 */
	public array $primary_control_calls = array();
	/**
	 * Suppression observed at each primary control boundary.
	 *
	 * @var list<bool>
	 */
	public array $primary_control_suppression = array();
	/**
	 * Current passive probe's selected observed state, independent of native state.
	 *
	 * @var bool|null
	 */
	private ?bool $primary_control_probe_state = null;
	/**
	 * Count down the existing passive probe's two suppression calls before restore.
	 *
	 * @var int
	 */
	private int $primary_control_restore_remaining = 0;
	/**
	 * Current finite native control awaiting suppression restoration.
	 *
	 * @var string
	 */
	private string $primary_control_restore_point = '';

	/**
	 * Select one shared finite primary-control fault.
	 *
	 * @param string $point Actual native protocol point.
	 * @return string Selected native fault.
	 * @throws RuntimeException When the selected native operation throws.
	 */
	private function primary_control_fault( string $point ): string {
		if ( ! $this->primary_phase ) {
			return '';
		}
		$this->primary_control_calls[ $point ] = ( $this->primary_control_calls[ $point ] ?? 0 ) + 1;
		$this->primary_control_suppression[]   = $this->suppressed;
		$mode                                  = $this->primary_control_faults[ $point ][ $this->primary_control_calls[ $point ] ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'secret primary control exception' );
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'secret primary control diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'secret primary control malformed diagnostic' );
		}
		if ( 'global' === $mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace only the synthetic global to prove cleanup stays on the captured original.
			$GLOBALS['wpdb'] = new self();
		}
		return $mode;
	}

	/**
	 * Expose exact native acknowledgment values after the synthetic control effect.
	 *
	 * @param string $point Fixed whole-transaction control.
	 * @param string $mode Selected finite fault.
	 * @return mixed Exact native acknowledgment.
	 */
	private function primary_control_ack( string $point, string $mode ): mixed {
		$result = match ( $mode ) {
			'ack_true' => true,
			'ack_null' => null,
			'ack_string' => '0',
			'ack_float' => 0.0,
			'ack_array' => array(),
			'ack_negative' => -1,
			'ack_multiple' => 2,
			'ack_one' => 1,
			'lost_ack' => false,
			default => 0,
		};
		if ( 'commit' === $point && $this->primary_phase && in_array( $result, array( 0, 1 ), true ) && '' === $this->last_error && ! $this->in_transaction ) {
			$this->primary_commit_probe_pending = true;
		}
		$this->primary_control_restore_point     = $point . '_restore';
		$this->primary_control_restore_remaining = 'rollback' === $point && in_array( $result, array( 0, 1 ), true ) && '' === $this->last_error ? 3 : 1;
		return $result;
	}

	/**
	 * Apply one selected native outcome without changing the service artifact.
	 *
	 * @param string $point Fixed protocol point.
	 * @return string Selected finite fault.
	 * @throws RuntimeException For the selected native throw.
	 */
	private function alias_fault( string $point ): string {
		if ( $this->primary_phase && in_array( $point, array( 'state', 'start', 'commit', 'rollback', 'prepare', 'engine' ), true ) ) {
			return '';
		}
		$this->alias_calls[ $point ] = ( $this->alias_calls[ $point ] ?? 0 ) + 1;
		$this->alias_suppression[]   = $this->suppressed;
		$mode                        = $this->alias_faults[ $point ][ $this->alias_calls[ $point ] ] ?? '';
		if ( 'error' === $mode ) {
			$this->last_error = 'secret alias native diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'secret invalid diagnostic' );
		}
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'secret alias native detail' );
		}
		if ( 'global' === $mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the driver to prove the service refuses lost object ownership.
			$GLOBALS['wpdb'] = new self();
		}
		if ( 'token_case' === $mode ) {
			$upper             = strtoupper( $this->alias_token );
			$this->alias_token = $upper === $this->alias_token ? $upper . ' ' : $upper;
		}
		if ( 'token_padding' === $mode ) {
			$this->alias_token .= ' ';
		}
		if ( 'native' === $mode || 'replay' === $mode ) {
			++$this->alias_connection;
			$this->alias_token = '';
			if ( null !== $this->alias_transaction_rows ) {
				$this->alias_rows = $this->alias_transaction_rows;
			}
			$this->in_transaction = false;
		}
		return $mode;
	}

	/**
	 * Execute only the named alias SQL emitted by the actual service.
	 *
	 * @param string $query Exact prepared SQL.
	 * @return mixed Native result.
	 */
	private function alias_query( string $query ): mixed {
		$bound    = $this->alias_prepared[ $query ] ?? array(
			'template' => $query,
			'args'     => array(),
		);
		$template = $bound['template'];
		$args     = $bound['args'];
		if ( str_starts_with( $template, 'SET @free_library_author_alias_owner' ) ) {
			$mode = $this->alias_fault( 'token' );
			if ( 'false' === $mode ) {
				return false;
			}
			$this->alias_token = $args[0];
			return 0;
		}
		if ( str_starts_with( $template, 'ROLLBACK TO SAVEPOINT' ) ) {
			$mode = $this->alias_fault( 'rollback' );
			if ( 'false' === $mode || ! isset( $this->alias_savepoints[ $args[0] ] ) ) {
				return false;
			}
			$this->alias_rows = $this->alias_savepoints[ $args[0] ];
			return 0;
		}
		if ( str_starts_with( $template, 'RELEASE SAVEPOINT' ) ) {
			$mode = $this->alias_fault( 'release' );
			if ( 'false' === $mode || ! isset( $this->alias_savepoints[ $args[0] ] ) ) {
				return false;
			}
			unset( $this->alias_savepoints[ $args[0] ] );
			return 0;
		}
		if ( str_starts_with( $template, 'SAVEPOINT' ) ) {
			$mode = $this->alias_fault( 'savepoint' );
			if ( 'false' === $mode ) {
				return false;
			}
			$this->alias_savepoints[ $args[0] ] = $this->alias_rows;
			return 0;
		}
		$delete = str_starts_with( $template, 'DELETE' );
		$mode   = $this->alias_fault( $delete ? 'delete' : 'insert' );
		if ( 'false' === $mode ) {
			return false;
		}
		if ( 'zero' === $mode ) {
			return 0;
		}
		$connection = $args[ $delete ? 2 : 4 ];
		$token      = $args[ $delete ? 3 : 5 ];
		// Model the actual predicate: binary comparison rejects collation-equivalent token drift.
		$token_matches = str_contains( $template, 'CAST(@free_library_author_alias_owner AS BINARY) = CAST(%s AS BINARY)' )
			? $token === $this->alias_token
			: strtolower( rtrim( $token ) ) === strtolower( rtrim( $this->alias_token ) );
		if ( $connection !== $this->alias_connection || ! $token_matches ) {
			return 0;
		}
		if ( $delete ) {
			$GLOBALS['author_sql_events'][] = 'aliases';
			$before                         = count( $this->alias_rows );
			$this->alias_rows               = array_values( array_filter( $this->alias_rows, static fn( array $row ): bool => (int) $row['author_id'] !== $args[1] ) );
			$this->writes[]                 = array( 'delete', $args[0], array( 'author_id' => $args[1] ) );
			$result                         = $before - count( $this->alias_rows );
		} else {
			$row                = array(
				'id'         => $this->alias_next_id++,
				'author_id'  => $args[1],
				'alias_name' => $args[2],
				'type'       => $args[3],
			);
			$this->alias_rows[] = $row;
			$this->writes[]     = array( 'insert', $args[0], $row );
			$result             = 1;
		}
		return 'string' === $mode ? (string) $result : $result;
	}

	/**
	 * Native current session, locked target and complete alias result shapes.
	 *
	 * @param string $query Fixed emitted SQL.
	 * @return mixed Native result.
	 */
	private function alias_results( string $query ): mixed {
		$bound    = $this->alias_prepared[ $query ] ?? array(
			'template' => $query,
			'args'     => array(),
		);
		$template = $bound['template'];
		$args     = $bound['args'];
		if ( str_starts_with( $template, 'SELECT CONNECTION_ID() AS' ) ) {
			$mode = $this->alias_fault( 'session' );
			if ( 'false' === $mode ) {
				return false;
			}
			return 'malformed' === $mode ? array( array() ) : array(
				array(
					'connection_id' => (string) $this->alias_connection,
					'owner_token'   => $this->alias_token,
					'autocommit'    => (string) $this->alias_autocommit,
				),
			);
		}
		if ( str_starts_with( $template, 'SELECT id, slug' ) ) {
			$mode = $this->alias_fault( 'target' );
			if ( 'false' === $mode ) {
				return false;
			}
			$row = $this->postwrite_row ?? $this->id_row;
			if ( 'missing' === $mode || ! is_object( $row ) || (int) $row->id !== $args[1] || $row->slug !== $args[2] ) {
				return array();
			}
			$rows = array(
				array(
					'id'   => (string) $row->id,
					'slug' => 'drift' === $mode ? 'changed' : $row->slug,
				),
			);
			if ( 'duplicate' === $mode && str_contains( $template, 'LIMIT 2' ) ) {
				$rows[] = $rows[0];
			}
			return $rows;
		}
		$mode = $this->alias_fault( 'rows' );
		if ( 'false' === $mode ) {
			return false;
		}
		if ( 'concurrent_append' === $mode ) {
			$this->alias_rows[] = array(
				'id'         => $this->alias_next_id++,
				'author_id'  => $args[1],
				'alias_name' => 'Concurrent alias',
				'type'       => 'concurrent opaque',
			);
		}
		$rows = array_values( array_filter( $this->alias_rows, static fn( array $row ): bool => (int) $row['author_id'] === $args[1] ) );
		if ( 'identity' === $mode && $rows ) {
			$rows[0]['id'] = 1;
		}
		if ( 'malformed' === $mode ) {
			return array( array( 'id' => 'bad' ) );
		}
		if ( 'partial' === $mode ) {
			return array_slice( $rows, 1 );
		}
		if ( 'extra' === $mode ) {
			$rows[] = array(
				'id'         => 9999,
				'author_id'  => $args[1],
				'alias_name' => 'extra',
				'type'       => 'extra',
			);
		}
		if ( 'owner' === $mode && $rows ) {
			$rows[0]['author_id'] = 999;
		}
		if ( 'type' === $mode && $rows ) {
			$rows[0]['type'] = 'changed';
		}
		return $rows;
	}

	/**
	 * Finite required-slug-read faults by operation and occurrence.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $slug_faults = array();
	/**
	 * Observed required-slug-read operation counts.
	 *
	 * @var array<string,int>
	 */
	public array $slug_calls = array();
	/**
	 * Observe privacy at the exact slug prepare/read/restore boundaries.
	 *
	 * @var list<bool>
	 */
	public array $slug_suppression = array();
	/**
	 * Keep the next suppression restoration owned by the slug read.
	 *
	 * @var bool
	 */
	private bool $slug_restore_pending = false;
	/**
	 * Introduce a stale diagnostic immediately before the helper clears it.
	 *
	 * @var bool
	 */
	public bool $slug_stale_on_suppression = false;

	/**
	 * Select one bounded native slug failure without replacing the service.
	 *
	 * @param string $point Fixed prepare, read or restore boundary.
	 * @return string Selected finite mode.
	 * @throws RuntimeException For a selected native throw.
	 */
	private function slug_fault( string $point ): string {
		$this->slug_calls[ $point ] = ( $this->slug_calls[ $point ] ?? 0 ) + 1;
		$this->slug_suppression[]   = $this->suppressed;
		$mode                       = $this->slug_faults[ $point ][ $this->slug_calls[ $point ] ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'secret native slug detail' );
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'secret native slug diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'secret malformed slug diagnostic' );
		}
		if ( 'global' === $mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberate required-read driver replacement proves that availability cannot be acknowledged on a new global handle.
			$GLOBALS['wpdb'] = new self();
		}
		return $mode;
	}

	/**
	 * Finite initial-read protocol faults, shared across all three selectors.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $primary_read_faults = array();
	/**
	 * Actual initial protocol boundary counts.
	 *
	 * @var array<string,int>
	 */
	public array $primary_read_calls = array();
	/**
	 * Prepared fixed initial selector bindings.
	 *
	 * @var array<string,string>
	 */
	public array $primary_read_prepared = array();
	/**
	 * Observe suppression at the initial prepare/read/restore boundaries.
	 *
	 * @var list<bool>
	 */
	public array $primary_read_suppression = array();
	/**
	 * Apply one explicit native result override, including null or false.
	 *
	 * @var bool
	 */
	public bool $primary_read_override = false;
	/**
	 * The exact explicitly selected native result.
	 *
	 * @var mixed
	 */
	public mixed $primary_read_result = null;
	/**
	 * Introduce stale diagnostics immediately before initial admission clears them.
	 *
	 * @var bool
	 */
	public bool $primary_read_stale = false;
	/**
	 * Keep initial-read restoration separate from later slug and alias scopes.
	 *
	 * @var bool
	 */
	private bool $primary_read_restore_pending = false;

	/**
	 * Select one initial-read fault without substituting the real service.
	 *
	 * @param string $point Fixed protocol boundary.
	 * @return string Selected finite mode.
	 * @throws RuntimeException For the selected native throw.
	 */
	private function primary_read_fault( string $point ): string {
		$this->primary_read_calls[ $point ] = ( $this->primary_read_calls[ $point ] ?? 0 ) + 1;
		$this->primary_read_suppression[]   = $this->suppressed;
		$mode                               = $this->primary_read_faults[ $point ][ $this->primary_read_calls[ $point ] ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'secret initial author read detail' );
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'secret initial author diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'secret malformed initial author diagnostic' );
		}
		if ( 'global' === $mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the driver to prove no initial availability can be acknowledged or redirected.
			$GLOBALS['wpdb'] = new self();
		}
		return $mode;
	}

	/**
	 * Return default-object native rows for the exact fixed initial selectors.
	 *
	 * @param string $query Prepared current selector.
	 * @return mixed Native result or finite selected fault.
	 */
	private function primary_read_results( string $query ): mixed {
		$mode = $this->primary_read_fault( 'read' );
		if ( 'false' === $mode ) {
			return false;
		}
		if ( 'null' === $mode ) {
			return null;
		}
		if ( $this->primary_read_override ) {
			return $this->primary_read_result;
		}
		$selector = $this->primary_read_prepared[ $query ];
		if ( str_starts_with( $selector, 'locked_' ) && empty( $this->writes ) ) {
			if ( $this->locked_read_override ) {
				return $this->locked_read_result;
			}
			if ( 'locked_name' === $selector ) {
				if ( in_array( $this->name_mode, array( 'error', 'false' ), true ) ) {
					$this->last_error = 'secret locked name diagnostic';
					return false;
				}
				return 'present' === $this->name_mode ? array_slice( $this->name_rows, 0, 2 ) : array();
			}
			$row = 'locked_id' === $selector
				? $this->lookup_row( $this->locked_id_mode ?? $this->id_mode, $this->locked_id_row ?? $this->id_row, 'secret locked ID diagnostic' )
				: $this->lookup_row( $this->slug_mode, $this->slug_row, 'secret locked slug diagnostic' );
			return null === $row ? array() : array( $row );
		}
		if ( 'locked_id' === $selector ) {
			$this->primary_postwrite_read_pending = true;
			if ( $this->postwrite_read_override ) {
				return $this->postwrite_read_result;
			}
			if ( 'error' === $this->postwrite_mode ) {
				$this->last_error = 'secret postwrite author readback diagnostic';
				return array();
			}
			if ( 'missing' === $this->postwrite_mode || null === $this->postwrite_row ) {
				return array();
			}
			return array( $this->postwrite_row );
		}
		if ( 'name' === $selector ) {
			if ( 'error' === $this->name_mode ) {
				$this->last_error = 'author name lookup failed';
				return array();
			}
			if ( 'false' === $this->name_mode ) {
				$this->last_error = 'secret author name SQL detail';
				return false;
			}
			return 'present' === $this->name_mode ? array_slice( $this->name_rows, 0, 2 ) : array();
		}
		if ( 'id' === $selector && ! empty( $this->writes ) ) {
			$row = $this->read_current_photo_row();
		} else {
			$row = 'id' === $selector
				? $this->lookup_row( $this->id_mode, $this->id_row, 'author ID lookup failed' )
				: $this->lookup_row( $this->slug_mode, $this->slug_row, 'author slug lookup failed' );
		}
		return null === $row ? array() : ( false === $row ? false : array( $row ) );
	}

	/**
	 * Bind fixed native templates while exposing finite slug preparation faults.
	 *
	 * @param string $query Fixed prepared template.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Prepared string or selected synthetic failure.
	 * @throws RuntimeException On selected photo preparation failure.
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$args                  = array_values( $args );
		$query                 = (string) $query;
		if ( str_starts_with( $query, 'SELECT former.author_id FROM' ) ) {
			// Whether a free slug was somebody's address before: tests/author-people.test.php.
			return self::FORMER_ADDRESS;
		}
		$this->prepare_calls[] = array(
			'query' => $query,
			'args'  => $args,
		);

		$primary_templates = array(
			'SELECT * FROM %i WHERE id = %d LIMIT 2'   => 'id',
			'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE' => 'locked_id',
			'SELECT * FROM %i WHERE slug = %s LIMIT 2 FOR UPDATE' => 'locked_slug',
			'SELECT * FROM %i WHERE name = %s LIMIT 2 FOR UPDATE' => 'locked_name',
			'SELECT * FROM %i WHERE slug = %s LIMIT 2' => 'slug',
			'SELECT * FROM %i WHERE name = %s LIMIT 2' => 'name',
		);
		$primary_selector  = $primary_templates[ $query ] ?? null;
		$photo_point       = '';
		if ( $GLOBALS['author_sql_photo_context'] && ! empty( $this->writes ) ) {
			if ( 'SELECT * FROM %i WHERE id = %d LIMIT 2' === $query ) {
				$photo_point      = 'read_prepare';
				$primary_selector = null;
			} elseif ( str_starts_with( $query, 'UPDATE %i SET photo_path = ' ) ) {
				$photo_point = 'write_prepare';
			}
		}
		if ( '' !== $photo_point ) {
			$this->photo_restore_pending = $photo_point;
			$mode                        = $this->photo_protocol_faults[ $photo_point ] ?? '';
			if ( 'throw' === $mode ) {
				throw new RuntimeException( 'secret photo preparation detail' );
			}
			if ( 'false' === $mode || 'empty' === $mode || 'array' === $mode ) {
				return match ( $mode ) {
					'false' => false,
					'empty' => '',
					'array' => array( 'invalid photo preparation' ),
				};
			}
		}

		$identity_kind = array(
			'SELECT ID FROM %i WHERE ID = %d FOR UPDATE' => 'user',
			'SELECT id FROM %i WHERE network_user_id = %d AND id != %d LIMIT 1 FOR UPDATE' => 'duplicate',
		)[ $query ] ?? null;
		if ( null !== $primary_selector || null !== $identity_kind ) {
			if ( null !== $identity_kind ) {
				$this->identity_restore_pending = $identity_kind;
			} else {
				$this->primary_read_restore_pending = true;
			}
			$mode = $this->primary_read_fault( null === $identity_kind ? 'prepare' : $identity_kind . '_prepare' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( 'empty' === $mode ) {
				return '';
			}
			if ( 'whitespace' === $mode ) {
				return '   ';
			}
			if ( 'malformed' === $mode ) {
				return array( 'invalid initial author prepare' );
			}
		}
		if ( in_array( $query, array( 'SELECT id FROM %i WHERE slug = %s', 'SELECT id FROM %i WHERE slug = %s AND id != %d' ), true ) ) {
			$this->slug_restore_pending = true;
			$mode                       = $this->slug_fault( 'prepare' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( 'empty' === $mode ) {
				return '';
			}
			if ( 'whitespace' === $mode ) {
				return '   ';
			}
			if ( 'malformed' === $mode ) {
				return array( 'invalid preparation' );
			}
		}

		foreach ( $args as $argument ) {
			$query = (string) preg_replace_callback(
				'/%[ids]/',
				static function ( array $match ) use ( $argument ): string {
					return 'i' === $match[0][1] ? '`' . str_replace( '`', '``', (string) $argument ) . '`' : ( 'd' === $match[0][1]
						? (string) (int) $argument
						: "'" . addslashes( (string) $argument ) . "'" );
				},
				$query,
				1
			);
		}

		if ( str_starts_with( $query, 'UPDATE `wp_free_library_authors` SET photo_path = ' ) ) {
			$this->photo_prepared[ author_sql_normalize( $query ) ] = array(
				'template' => $this->prepare_calls[ count( $this->prepare_calls ) - 1 ]['query'],
				'args'     => $args,
			);
		}
		if ( null !== $primary_selector ) {
			$this->primary_read_prepared[ author_sql_normalize( $query ) ] = $primary_selector;
		}
		if ( null !== $identity_kind ) {
			$this->identity_read_prepared[ author_sql_normalize( $query ) ] = $identity_kind;
		}
		$template = $this->prepare_calls[ count( $this->prepare_calls ) - 1 ]['query'];
		if ( str_contains( $template, 'free_library_author_alias' ) || str_contains( $template, 'CONNECTION_ID()' ) || str_contains( $template, 'information_schema' ) || str_contains( $template, 'SAVEPOINT %i' ) ) {
			$this->alias_prepared[ author_sql_normalize( $query ) ] = array(
				'template' => $template,
				'args'     => $args,
			);
			$mode = $this->alias_fault( 'prepare' );
			if ( 'empty' === $mode ) {
				return '';
			}
		}
		return $query;
	}

	public function get_row( $query, $output = null ) {
		unset( $output );
		$query = author_sql_normalize( $query );
		$this->queries[] = $query;
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => '1305' );
		}
		if ( ! str_contains( $query, 'FOR UPDATE' ) && ! empty( $this->writes ) && 1 === preg_match( '/^SELECT \* FROM wp_free_library_authors WHERE id = (42|701)$/D', $query ) ) {
			return $this->read_current_photo_row();
		}

		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_authors WHERE id = 42' ) ) {
			if ( false !== strpos( $query, 'FOR UPDATE' ) && ! empty( $this->writes ) ) {
				if ( 'error' === $this->postwrite_mode ) {
					$this->last_error = 'postwrite author readback failed';
					return null;
				}
				if ( 'missing' === $this->postwrite_mode ) return null;
				if ( null !== $this->postwrite_row ) return $this->postwrite_row;
			}
			$mode = false !== strpos( $query, 'FOR UPDATE' ) && null !== $this->locked_id_mode ? $this->locked_id_mode : $this->id_mode;
			$row  = false !== strpos( $query, 'FOR UPDATE' ) && null !== $this->locked_id_row ? $this->locked_id_row : $this->id_row;
			return $this->lookup_row( $mode, $row, 'author ID lookup failed' );
		}
		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_authors WHERE id = 701' ) ) {
			if ( 'error' === $this->postwrite_mode ) {
				$this->last_error = 'postwrite author readback failed';
				return null;
			}
			if ( 'missing' === $this->postwrite_mode ) return null;
			return $this->postwrite_row;
		}
		if ( false !== strpos( $query, "SELECT * FROM wp_free_library_authors WHERE slug = 'ada'" ) || false !== strpos( $query, "SELECT * FROM wp_free_library_authors WHERE slug = 'missing'" ) ) {
			return $this->lookup_row( $this->slug_mode, $this->slug_row, 'author slug lookup failed' );
		}

		$this->unexpected_queries[] = $query;
		$this->last_error = 'unexpected author row query';
		return null;
	}

	public function get_results( $query, $output = null ) {
		unset( $output );
		$query = author_sql_normalize( $query );
		$this->queries[] = $query;
		$this->last_error = '';

		if ( isset( $this->primary_read_prepared[ $query ] ) ) {
			return $this->primary_read_results( $query );
		}
		if ( isset( $this->alias_prepared[ $query ] ) || str_starts_with( $query, 'SELECT CONNECTION_ID() AS' ) ) {
			return $this->alias_results( $query );
		}
		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_authors WHERE network_user_id = ' ) ) {
			return 'present' === $this->duplicate_mode ? array( author_sql_fixture( $this->duplicate_id, 'duplicate', 'Duplicate', 'network', $this->duplicate_id ) ) : array();
		}
		if ( false === strpos( $query, 'SELECT * FROM wp_free_library_authors WHERE name = ' ) ) {
			$this->unexpected_queries[] = $query;
			$this->last_error = 'unexpected author list query';
			return array();
		}
		if ( 'error' === $this->name_mode ) {
			$this->last_error = 'author name lookup failed';
			return array();
		}
		if ( 'false' === $this->name_mode ) {
			$this->last_error = 'secret author name SQL detail';
			return false;
		}
		return 'present' === $this->name_mode ? $this->name_rows : array();
	}

	private const FORMER_ADDRESS = 'the former address';
	public function get_var( $query ) {
		if ( self::FORMER_ADDRESS === $query ) {
			return null;
		}
		$query = author_sql_normalize( $query );
		$this->queries[] = $query;
		$this->last_error = '';

		if ( isset( $this->identity_read_prepared[ $query ] ) ) {
			$kind = $this->identity_read_prepared[ $query ];
			$mode = $this->primary_read_fault( $kind . '_read' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( array_key_exists( $kind, $this->identity_read_values ) ) {
				return $this->identity_read_values[ $kind ];
			}
			if ( 'user' === $kind ) {
				preg_match( '/ID = ([0-9]+)/', $query, $match );
				$user_id = (int) ( $match[1] ?? 0 );
				return in_array( $user_id, $GLOBALS['author_sql_valid_user_ids'], true ) ? $user_id : null;
			}
			if ( 'error' === $this->duplicate_mode ) {
				$this->last_error = 'secret duplicate SQL detail';
				return null;
			}
			return 'present' === $this->duplicate_mode ? $this->duplicate_id : null;
		}
		if ( 'SELECT @@SESSION.autocommit' === $query ) {
			$mode = $this->alias_fault( 'autocommit' );
			return 'malformed' === $mode ? null : (string) $this->alias_autocommit;
		}
		if ( 'SELECT CONNECTION_ID()' === $query ) {
			$mode = $this->alias_fault( 'connection' );
			return 'malformed' === $mode ? '0123' : (string) $this->alias_connection;
		}
		if ( str_starts_with( $query, 'SELECT ENGINE FROM information_schema' ) ) {
			if ( $this->primary_phase ) {
				++$this->primary_engine_reads;
				return $this->primary_engine;
			}
			$mode = $this->alias_fault( 'engine' );
			return 'missing' === $mode ? null : $this->alias_engine;
		}
		if ( false !== strpos( $query, 'SELECT ID FROM wp_users WHERE ID = ' ) ) {
			preg_match( '/ID = ([0-9]+)/', $query, $match );
			$user_id = isset( $match[1] ) ? (int) $match[1] : 0;
			return in_array( $user_id, $GLOBALS['author_sql_valid_user_ids'], true ) ? $user_id : null;
		}

		if ( false !== strpos( $query, 'network_user_id' ) ) {
			if ( 'error' === $this->duplicate_mode ) {
				$this->last_error = 'secret duplicate SQL detail';
				return null;
			}
			return 'present' === $this->duplicate_mode ? $this->duplicate_id : null;
		}

		if ( str_starts_with( $query, 'SELECT id FROM `wp_free_library_authors` WHERE slug = ' ) ) {
			$mode = $this->slug_fault( 'read' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( 'zero' === $mode ) {
				return 0;
			}
			if ( 'negative' === $mode ) {
				return -1;
			}
			if ( 'overflow' === $mode ) {
				return (string) PHP_INT_MAX . '0';
			}
			if ( 'bool' === $mode ) {
				return true;
			}
			if ( 'array' === $mode ) {
				return array( 'id' => 1 );
			}
			if ( 'object' === $mode ) {
				return (object) array( 'id' => 1 );
			}
			if ( 'noncanonical' === $mode ) {
				return '01';
			}
			if ( 'error' === $this->slug_mode ) {
				$this->last_error = 'secret slug SQL detail';
				return null;
			}
			return count( $this->slug_values ) > 0 ? array_shift( $this->slug_values ) : null;
		}

		$this->unexpected_queries[] = $query;
		$this->last_error = 'unexpected author scalar query';
		return null;
	}

	/**
	 * Finish the existing finite native DML fault after preserving its effects.
	 *
	 * @param int $native Actual synthetic native acknowledgement.
	 * @return mixed Selected finite native result.
	 */
	private function primary_write_ack( int $native ): mixed {
		if ( 'malformed_error' === $this->primary_write_mode ) {
			$this->last_error = array( 'secret primary malformed diagnostic' );
		}
		if ( 'global' === $this->primary_write_mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the global after original-driver DML to prove cleanup/readback cannot be redirected.
			$GLOBALS['wpdb'] = new self();
		}
		return match ( $this->primary_write_mode ) {
			'ack_true' => true,
			'ack_null' => null,
			'ack_float' => 1.0,
			'ack_string' => '1',
			'ack_negative' => -1,
			'ack_multiple' => 2,
			'ack_zero' => 0,
			default => $native,
		};
	}

	/**
	 * Preserve actual primary state and expose finite native update outcomes.
	 *
	 * @param string     $table Fixed table identifier.
	 * @param array      $data Bound update values.
	 * @param array      $where Bound identity.
	 * @param array|null $formats Native formats, unused by this fake.
	 * @param array|null $where_formats Native identity formats, unused by this fake.
	 * @return mixed Native count or refused acknowledgement.
	 * @throws RuntimeException On the selected fixed native throw.
	 */
	public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
		unset( $formats, $where_formats );
		$this->primary_write_restore_pending = true;
		$this->primary_write_suppression[]   = $this->suppressed;
		$this->primary_write_diagnostics[]   = $this->last_error;
		if ( 'throw' === $this->primary_write_mode ) {
			throw new RuntimeException( 'secret custom primary update detail' );
		}
		if ( 'false' === $this->primary_write_mode ) {
			return false;
		}
		$GLOBALS['author_sql_events'][] = 'primary';
		$this->writes[]                 = array( 'update', $table, $data, $where );
		if ( null === $this->postwrite_row ) {
			foreach ( array_merge( array( $this->locked_id_row, $this->id_row, $this->slug_row ), $this->name_rows ) as $current ) {
				if ( $current instanceof stdClass && (int) ( $where['id'] ?? 0 ) === (int) $current->id ) {
					$this->postwrite_row            = clone $current;
					$this->photo_stored_initialized = true;
					break;
				}
			}
		}
		if ( $this->photo_stored_initialized && 'noop' !== $this->primary_write_mode ) {
			foreach ( $data as $key => $value ) {
				$this->postwrite_row->{$key} = $value;
			}
		}
		if ( 'error' === $this->primary_write_mode ) {
			$this->last_error = 'secret custom primary update diagnostic';
		}
		if ( 'lost_ack' === $this->primary_write_mode ) {
			return false;
		}
		return $this->primary_write_ack( 'noop' === $this->primary_write_mode ? 0 : 1 );
	}

	/**
	 * Keep author and alias rows distinct while exposing native insert faults.
	 *
	 * @param string     $table Fixed table identifier.
	 * @param array      $data Bound insert values.
	 * @param array|null $formats Native formats, unused by this fake.
	 * @return mixed Native count or refused acknowledgement.
	 * @throws RuntimeException On the selected fixed native throw.
	 */
	public function insert( $table, $data, $formats = null ) {
		unset( $formats );
		if ( 'wp_free_library_authors' === $table ) {
			$this->primary_write_restore_pending = true;
			$this->primary_write_suppression[]   = $this->suppressed;
			$this->primary_write_diagnostics[]   = $this->last_error;
		}
		if ( 'wp_free_library_authors' === $table && 'throw' === $this->primary_write_mode ) {
			throw new RuntimeException( 'secret custom primary insert detail' );
		}
		if ( 'wp_free_library_authors' === $table && 'false' === $this->primary_write_mode ) {
			return false;
		}
		if ( 'wp_free_library_authors' === $table ) {
			$GLOBALS['author_sql_events'][] = 'primary';
		}
		$this->writes[] = array( 'insert', $table, $data );
		if ( 'wp_free_library_authors' === $table ) {
			if ( 'stale_id' !== $this->primary_write_mode ) {
				$this->insert_id = $this->primary_insert_id;
			}
			$this->postwrite_row = (object) array_merge(
				array(
					'id'            => $this->insert_id,
					'og_photo_path' => null,
				),
				$data
			);
			if ( 'error' === $this->primary_write_mode ) {
				$this->last_error = 'secret custom primary insert diagnostic';
			}
			if ( 'lost_ack' === $this->primary_write_mode ) {
				return false;
			}
		}
		return 'wp_free_library_authors' === $table ? $this->primary_write_ack( 1 ) : 1;
	}

	/**
	 * Keep an address that a person had before a rename.
	 *
	 * @param string $table Target table.
	 * @param array  $data  Row.
	 */
	public function replace( $table, $data ): int {
		author_sql_assert( 'wp_free_library_author_addresses' === $table && '' !== $data['slug'], 'Only former addresses are replaced.' );
		return 1;
	}

	public function delete( $table, $where, $where_formats = null ): int {
		unset( $where_formats );
		$this->writes[] = array( 'delete', $table, $where );
		return 1;
	}

	public function query( $query ) {
		$query            = author_sql_normalize( $query );
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( $GLOBALS['author_sql_photo_context'] && 1 === preg_match( '/^SELECT \* FROM `wp_free_library_authors` WHERE id = (42|701) LIMIT 2$/D', $query ) ) {
			$this->photo_restore_pending = 'read_query';
			$this->photo_fresh_results[] = $this->last_result;
			$row                         = $this->read_current_photo_row();
			if ( 'stale' !== ( $this->photo_protocol_faults['read_query'] ?? '' ) ) {
				$this->last_result = null === $row ? array() : array( $row );
			}
			$this->num_rows = count( $this->last_result );
			$mode           = $this->photo_protocol_faults['read_query'] ?? '';
			if ( 'duplicate' === $mode ) {
				$this->last_result[] = clone $row;
				$this->num_rows      = 2;
			} elseif ( 'sparse' === $mode ) {
				$this->last_result = array( 1 => $row );
			} elseif ( 'row_array' === $mode ) {
				$this->last_result = array( get_object_vars( $row ) );
			} elseif ( 'row_subclass' === $mode ) {
				$this->last_result = array( new class() extends stdClass {} );
			} elseif ( 'envelope_null' === $mode ) {
				$this->last_result = null;
			} elseif ( 'envelope_scalar' === $mode ) {
				$this->last_result = 'invalid native result';
			} elseif ( 'stale' === $mode ) {
				return 1;
			} elseif ( 'global' === $mode ) {
				author_sql_photo_effect( 'read_query' );
			}
			if ( str_starts_with( $mode, 'count_' ) ) {
				$this->num_rows = match ( $mode ) {
					'count_zero' => 0,
					'count_two' => 2,
					'count_string' => '1',
					'count_float' => 1.0,
					'count_bool' => true,
					'count_null' => null,
				};
			}
			return match ( $mode ) {
				'ack_zero' => 0,
				'ack_two' => 2,
				'ack_string' => '1',
				'ack_float' => 1.0,
				'ack_bool' => true,
				'ack_false' => false,
				default => is_array( $this->last_result ) ? count( $this->last_result ) : 1,
			};
		}
		if ( str_starts_with( $query, 'UPDATE `wp_free_library_authors` SET photo_path = ' ) ) {
			$this->photo_restore_pending = 'write_query';
			return $this->apply_photo_cas( $query );
		}
		if ( isset( $this->alias_prepared[ $query ] ) ) {
			return $this->alias_query( $query );
		}

		if ( false !== strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->primary_control_probe_state ?? $this->in_transaction ) {
				return 0;
			}
			$this->last_error = 'savepoint does not exist';
			return false;
		}
		if ( false !== strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			$control_mode = $this->primary_control_fault( 'state' );
			if ( $this->primary_commit_probe_pending ) {
				$this->primary_commit_probe_pending = false;
				if ( ! $this->in_transaction && in_array( $control_mode, array( '', 'idle' ), true ) ) {
					$this->primary_completion_restore_remaining = 2;
				}
			}
			$this->primary_control_probe_state = match ( $control_mode ) {
				'active' => true,
				'idle' => false,
				default => null,
			};
			if ( 'unknown' === $control_mode || 'false' === $control_mode ) {
				return false;
			}
			if ( 'unknown' === $this->alias_fault( 'state' ) ) {
				$this->last_error = 'secret state failure';
				return false; }
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) {
			$control_mode = $this->primary_control_fault( 'start' );
			if ( 'false' === $control_mode ) {
				return false;
			}
			if ( '' !== $this->alias_token ) {
				$GLOBALS['author_sql_events'][] = 'alias_scope';
			}
			$mode = $this->alias_fault( 'start' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( 'pending_witness' === $mode ) {
				$this->in_transaction = true;
				$this->caller_witness = 'independently introduced pending work';
				return false;
			}
			$this->primary_transaction_row         = null === $this->postwrite_row ? null : clone $this->postwrite_row;
			$this->primary_transaction_initialized = $this->photo_stored_initialized;
			$this->alias_transaction_rows          = $this->alias_rows;
			$this->in_transaction                  = 'mismatch' !== $control_mode;
			if ( isset( $this->primary_read_faults['begin'] ) ) {
				$this->primary_read_fault( 'begin' );
			}
			return $this->primary_control_ack( 'start', $control_mode );
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query || 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			$rollback = str_starts_with( $query, 'ROLLBACK' );
			if ( $rollback ) {
				$this->primary_commit_probe_pending = false;
			}
			$point        = $rollback ? 'rollback' : 'commit';
			$control_mode = $this->primary_control_fault( $point );
			if ( 'false' === $control_mode ) {
				return false;
			}
			$mode = $this->alias_fault( $rollback ? 'rollback' : 'commit' );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( $rollback && null !== $this->alias_transaction_rows ) {
				$this->alias_rows = $this->alias_transaction_rows;
			}
			if ( $rollback ) {
				$this->postwrite_row            = null === $this->primary_transaction_row ? null : clone $this->primary_transaction_row;
				$this->photo_stored_initialized = $this->primary_transaction_initialized;
			}
			$this->in_transaction = 'mismatch' === $control_mode;
			if ( ! $rollback && $this->primary_phase && ! $this->in_transaction ) {
				$this->primary_transaction_row         = null === $this->postwrite_row ? null : clone $this->postwrite_row;
				$this->primary_transaction_initialized = $this->photo_stored_initialized;
			}
			return $this->primary_control_ack( $point, $control_mode );
		}
		$this->unexpected_queries[] = $query;
		$this->last_error           = 'unexpected transaction query';
		return false;
	}

	public function suppress_errors( $value ) {
		if ( '' !== $this->photo_restore_pending ) {
			$point                       = $this->photo_restore_pending . '_restore';
			$this->photo_restorations[]  = array( $point, $value );
			$this->photo_restore_pending = '';
			$mode                        = $this->photo_protocol_faults[ $point ] ?? '';
			if ( 'throw' === $mode ) {
				throw new RuntimeException( 'secret photo restoration detail' );
			}
			if ( 'malformed' === $mode ) {
				return null;
			}
			if ( 'error' === $mode ) {
				$this->last_error = 'secret photo restoration diagnostic';
			}
			if ( 'global' === $mode ) {
				author_sql_photo_effect( $point );
			}
		}
		if ( $this->primary_control_restore_remaining > 0 && 0 === --$this->primary_control_restore_remaining ) {
			$point                               = $this->primary_control_restore_point;
			$this->primary_control_restore_point = '';
			$mode                                = $this->primary_control_fault( $point );
			if ( 'ack_null' === $mode ) {
				return null;
			}
		}
		if ( '' !== $this->identity_restore_pending ) {
			$point                          = $this->identity_restore_pending . '_restore';
			$this->identity_restore_pending = '';
			$mode                           = $this->primary_read_fault( $point );
			if ( 'malformed' === $mode ) {
				return null;
			}
		}
		if ( $this->primary_write_restore_pending ) {
			$this->primary_write_restore_pending = false;
			$this->primary_write_suppression[]   = $this->suppressed;
			if ( 'restore_throw' === $this->primary_write_mode ) {
				throw new RuntimeException( 'secret primary restoration detail' );
			}
			if ( 'restore_malformed' === $this->primary_write_mode ) {
				return null;
			}
			if ( 'restore_error' === $this->primary_write_mode ) {
				$this->last_error = 'secret primary restoration diagnostic';
			}
			if ( 'restore_global' === $this->primary_write_mode ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the driver during native DML suppression restoration.
				$GLOBALS['wpdb'] = new self();
			}
		} elseif ( $this->primary_read_restore_pending ) {
			$this->primary_read_restore_pending = false;
			$mode                               = $this->primary_read_fault( 'restore' );
			if ( 'malformed' === $mode ) {
				return null;
			}
		} elseif ( $this->primary_read_stale && true === $value ) {
			$this->primary_read_stale = false;
			$this->last_error         = 'stale initial author diagnostic';
		} elseif ( $this->slug_stale_on_suppression && ! $this->slug_restore_pending && true === $value && ! empty( $this->primary_read_calls['prepare'] ) ) {
			$this->slug_stale_on_suppression = false;
			$this->last_error                = 'stale native slug diagnostic';
		}
		if ( $this->slug_restore_pending ) {
			$this->slug_restore_pending = false;
			$mode                       = $this->slug_fault( 'restore' );
			if ( 'malformed' === $mode ) {
				return null;
			}
		}
		if ( $this->primary_phase && ! empty( $this->writes ) ) {
			if ( 0 === $this->primary_engine_reads && ! $this->primary_write_restore_pending ) {
				$this->primary_phase = false;
			} elseif ( $this->primary_postwrite_read_pending && ! $this->primary_read_restore_pending && ! isset( $this->primary_control_calls['start'] ) ) {
				$this->primary_phase = false;
			} elseif ( $this->primary_completion_restore_remaining > 0 && 0 === --$this->primary_completion_restore_remaining ) {
				$this->primary_phase = false;
			}
		}
		$previous         = $this->suppressed;
		$this->suppressed = (bool) $value;
		return $previous;
	}

	/**
	 * Read realistic current post-primary/post-CAS fields with bounded faults.
	 *
	 * @return object|null Current raw row or finite synthetic read failure.
	 * @throws RuntimeException On the selected synthetic native throw.
	 */
	private function read_current_photo_row(): ?object {
		$this->photo_suppression_states[] = $this->suppressed;
		++$this->photo_reads;
		$mode = $this->photo_read_modes[ $this->photo_reads ] ?? 'stored';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'secret photo snapshot detail' );
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'secret photo snapshot diagnostic';
		}
		if ( 'missing' === $mode || null === $this->postwrite_row ) {
			return null;
		}
		foreach ( $this->photo_read_changes[ $this->photo_reads ] ?? array() as $field => $value ) {
			$this->postwrite_row->{$field} = $value;
		}
		$row = clone $this->postwrite_row;
		if ( 'missing_field' === $mode ) {
			unset( $row->og_photo_path );
		} elseif ( 'malformed' === $mode ) {
			$row->photo_path = array( 'invalid native scalar' );
		}
		return $row;
	}

	/**
	 * Apply the prepared canonical path write only against all exact native guards.
	 *
	 * @param string $query Emitted prepared statement.
	 * @return mixed Realistic native result or selected malformed acknowledgment.
	 * @throws RuntimeException On the selected synthetic native throw.
	 */
	private function apply_photo_cas( string $query ): mixed {
		$this->photo_suppression_states[] = $this->suppressed;
		++$this->photo_updates;
		$prepared = $this->photo_prepared[ $query ] ?? null;
		author_sql_assert( is_array( $prepared ), 'Photo CAS uses this fake connection\'s actual prepared bindings.' );
		author_sql_assert( 'wp_free_library_authors' === $prepared['args'][0] && str_starts_with( $prepared['template'], 'UPDATE %i SET photo_path = ' ), 'Photo CAS identifier-prepares the canonical table on this object.' );
		$values              = array_slice( $prepared['args'], 1 );
		$this->photo_attempt = array(
			'photo_path'    => $values[0],
			'og_photo_path' => $values[1],
		);
		$retired_markers     = '/\b(?:photo_id|photo_gdrive_id|og_photo_id)\b/i';
		author_sql_assert( 1 !== preg_match( $retired_markers, $prepared['template'] ) && 1 !== preg_match( $retired_markers, $query ), 'The prepared and emitted photo CAS contain no stored marker columns.' );
		foreach ( $this->photo_cas_changes as $field => $value ) {
			$this->postwrite_row->{$field} = $value;
		}
		if ( 'throw' === $this->photo_write_mode ) {
			throw new RuntimeException( 'secret photo write detail' );
		}
		if ( 'false' === $this->photo_write_mode ) {
			return false;
		}
		if ( 'error' === $this->photo_write_mode ) {
			$this->last_error = 'secret photo write diagnostic';
			return 1;
		}
		if ( 'unexpected' === $this->photo_write_mode ) {
			return 2;
		}
		$raw = (array) $this->postwrite_row;
		if ( (string) ( $raw['id'] ?? '' ) !== (string) $values[2] ) {
			return 0;
		}
		preg_match_all( '/CAST\(([a-z_]+) AS BINARY\) = CAST\(%s AS BINARY\)|([a-z_]+) IS NULL/', $prepared['template'], $guards, PREG_SET_ORDER );
		author_sql_assert( 5 === count( $guards ), 'Photo CAS guards the five canonical path and identity fields.' );
		$offset = 3;
		foreach ( $guards as $guard ) {
			$field    = '' !== $guard[1] ? $guard[1] : $guard[2];
			$expected = '' !== $guard[1] ? $values[ $offset++ ] : null;
			$current  = null === $raw[ $field ] ? null : (string) $raw[ $field ];
			if ( $current !== $expected ) {
				return 0;
			}
		}
		author_sql_assert( count( $values ) === $offset, 'Photo CAS binds every nonnull guard without fabricated NULL defaults.' );
		foreach ( $this->photo_attempt as $field => $value ) {
			$this->postwrite_row->{$field} = (string) $value;
		}
		$this->writes[] = array( 'photo_cas', 'wp_free_library_authors', $this->photo_attempt, array( 'id' => $values[2] ) );
		if ( 'global' === $this->photo_write_mode ) {
			author_sql_photo_effect( 'write_query' );
		}
		return match ( $this->photo_write_mode ) {
			'lost_ack' => false,
			'ack_bool' => true,
			'ack_float' => 1.0,
			'ack_string' => '1',
			default => 1,
		};
	}

	private function lookup_row( $mode, $row, $error ) {
		if ( 'error' === $mode ) {
			$this->last_error = $error;
			return null;
		}
		return 'present' === $mode ? $row : null;
	}
}

function author_sql_normalize( $query ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
}

function author_sql_assert( $condition, $message ): void {
	if ( $condition ) {
		$GLOBALS['author_sql_assertions']++;
		return;
	}

	fwrite( STDERR, 'Author SQL boundary regression failed: ' . $message . "\n" );
	exit( 1 );
}

function author_sql_fixture( int $id = 42, string $slug = 'ada', string $name = 'Ada Lovelace', string $type = 'custom', int $network_user_id = 0 ): object {
	return (object) array(
		'id'               => $id,
		'slug'             => $slug,
		'name'             => $name,
		'author_type'      => $type,
		'network_user_id'  => $network_user_id,
		'entity_type'      => 'person',
		'is_structured'    => 0,
		'honorific_prefix' => '',
		'first_name'       => '',
		'middle_name'      => '',
		'last_name_prefix' => '',
		'last_name'        => '',
		'honorific_suffix' => '',
		'bio'              => '',
		'override_bio'     => 0,
		'override_photo'   => 0,
		'photo_id'         => 0,
		'photo_path'       => '',
		'photo_gdrive_id'  => '',
		'og_photo_id'      => 0,
		'og_photo_path'    => '',
	);
}

/**
 * Bind a synthetic driver through the existing fixture-global boundary.
 *
 * @param Author_SQL_Boundary_WPDB $database Exact synthetic driver.
 * @return void
 */
function author_sql_bind_database( Author_SQL_Boundary_WPDB $database ): void {
	$GLOBALS['wpdb'] = $database;
}

/**
 * Run one real author save with isolated effect counters and fixture phase.
 *
 * @param Author_SQL_Boundary_WPDB $wpdb Exact synthetic driver.
 * @param mixed                    $data Raw profile including malformed-object controls.
 * @return mixed Actual author service result.
 */
function author_sql_save( Author_SQL_Boundary_WPDB $wpdb, $data ) {
	author_sql_bind_database( $wpdb );
	$GLOBALS['author_sql_hooks']                  = array();
	$GLOBALS['author_sql_decode_calls']           = 0;
	$GLOBALS['author_sql_storage_setup_calls']    = 0;
	$GLOBALS['author_sql_storage_in_transaction'] = array();
	$GLOBALS['author_sql_action_in_transaction']  = array();
	$GLOBALS['author_sql_userdata_calls']         = 0;
	$GLOBALS['author_sql_attachment_calls']       = 0;

	$GLOBALS['author_sql_drive_calls']               = 0;
	$GLOBALS['author_sql_drive_authorization_calls'] = 0;
	$GLOBALS['author_sql_drive_instance_calls']      = 0;
	$GLOBALS['author_sql_sanitize_values']           = array();
	$photo_selector                                  = is_array( $data ) ? ( $data['photo_id'] ?? null ) : null;
	$GLOBALS['author_sql_photo_context']             = ( is_int( $photo_selector ) || is_string( $photo_selector ) ) && (int) $photo_selector > 0;
	$GLOBALS['author_sql_photo_effects']             = array();
	$wpdb->primary_phase                             = true;
	try {
		return ( new Free_Library_Author_Service() )->save_author_details( $data );
	} finally {
		$wpdb->primary_phase                 = false;
		$GLOBALS['author_sql_photo_context'] = false;
	}
}

function author_sql_expected( array $queries ): array {
	return array_map(
		static function ( array $call ): array {
			return array(
				'query' => author_sql_normalize( $call['query'] ),
				'args'  => $call['args'],
			);
		},
		$queries
	);
}

function author_sql_assert_prepares( Author_SQL_Boundary_WPDB $wpdb, array $expected, string $label ): void {
	$actual = author_sql_expected( $wpdb->prepare_calls );
	author_sql_assert( $expected === $actual, 'Legacy behavior characterized: ' . $label . ' retains canonical prepare templates and argument order.' );
	author_sql_assert( array() === $wpdb->unexpected_queries, 'Legacy behavior characterized: ' . $label . ' used only the expected query-specific SQL.' );
}

$author_sql_service_options = getopt( '', array( 'service:', 'copy-fault:' ) );
$author_sql_service_path    = $author_sql_service_options['service'] ?? dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-author-service.php';
if ( ! is_string( $author_sql_service_path ) || ! str_starts_with( $author_sql_service_path, '/' ) || ! is_file( $author_sql_service_path ) ) {
	throw new RuntimeException( 'The service option requires an absolute existing PHP file.' );
}
$author_sql_copy_result_fault = $author_sql_service_options['copy-fault'] ?? '';
if ( '' !== $author_sql_copy_result_fault ) {
	if ( ! in_array( $author_sql_copy_result_fault, array( 'wp_error', 'empty', 'false', 'array', 'throw', 'malformed_path' ), true ) ) {
		throw new RuntimeException( 'Unknown fixed copy-result fault.' );
	}
	// The private service bytes remain exact; only its storage dependency is doubled.
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-profile-input.php';
	$service_copy = $author_sql_temp_root . '/class-free-library-author-service.php';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Preserve the exact selected service artifact only inside the owned disposable root.
	file_put_contents( $service_copy, file_get_contents( $author_sql_service_path ) );
	author_sql_assert( hash_file( 'sha256', $service_copy ) === hash_file( 'sha256', $author_sql_service_path ), 'Copy-result fault execution consumes the exact selected service bytes.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A finite dependency double is scoped to this private subprocess fixture.
	file_put_contents(
		$author_sql_temp_root . '/class-free-library-local-storage.php',
		<<<'STORAGE_DOUBLE'
<?php
class Free_Library_Local_Storage {
    public function __construct() { wp_upload_dir(); }
    public function get_author_folder_path($author_id, $slug) { return 'authors/' . $author_id . '_' . $slug; }
    public function upload_file($file, $folder, $name) {
        return match ($GLOBALS['author_sql_copy_result_fault']) {
            'wp_error' => new WP_Error('synthetic_copy_failure'),
            'empty' => '',
            'false' => false,
            'array' => array('invalid copy result'),
            'malformed_path' => 'free-library/../outside.jpg',
            'throw' => throw new RuntimeException('Synthetic copy exception'),
        };
    }
}
STORAGE_DOUBLE
	);
	$author_sql_service_path = $service_copy;
}
require_once $author_sql_service_path;

$authors_table = 'wp_free_library_authors';

foreach (
	array(
		'author_id'        => array( true, false, 42.0, 0.0, '', ' ', '+42', '042', '00', '42bad', -1, array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'photo_id'         => array( true, false, 61.0, 0.0, -2, '', ' ', '+61', '061', '00', '61attachment', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'network_user_id'  => array( true, false, 17.0, 0.0, -1, '', ' ', '+17', '017', '00', '17principal', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'user_email'       => array( true, false, 17, 17.0, array(), new stdClass() ),
		'entity_type'      => array( array(), array( 'unexpected' ), new stdClass() ),
		'name'             => array( array(), array( 'unexpected' ), new stdClass() ),
		'slug'             => array( array(), array( 'unexpected' ), new stdClass() ),
		'type'             => array( array(), array( 'unexpected' ), new stdClass() ),
		'date_of_birth'    => array( array(), array( 'unexpected' ), new stdClass() ),
		'date_of_death'    => array( array(), array( 'unexpected' ), new stdClass() ),
		'bio'              => array( array(), array( 'unexpected' ), new stdClass() ),
		'is_structured'    => array( array(), new stdClass(), 0.0, 1.5 ),
		'override_bio'     => array( array(), new stdClass(), 0.0, 1.5 ),
		'override_photo'   => array( array(), new stdClass(), 0.0, 1.5 ),
		'photo_path'       => array( false, true, 0, 61, 0.0, 1.5, array(), new stdClass() ),
		'honorific_prefix' => array( array(), new stdClass() ),
		'first_name'       => array( array(), new stdClass() ),
		'middle_name'      => array( array(), new stdClass() ),
		'last_name_prefix' => array( array(), new stdClass() ),
		'last_name'        => array( array(), new stdClass() ),
		'honorific_suffix' => array( array(), new stdClass() ),
	) as $selector_field => $invalid_selectors
) {
	foreach ( $invalid_selectors as $invalid_selector ) {
		foreach ( array( false, true ) as $borrowed ) {
			$db                         = new Author_SQL_Boundary_WPDB();
			$db->id_mode                = 'present';
			$db->id_row                 = author_sql_fixture();
			$db->in_transaction         = $borrowed;
			$db->caller_witness         = 'pending profile caller work';
			$before                     = array( get_object_vars( $db->id_row ), $db->alias_rows, $db->postwrite_row );
			$payload                    = array(
				'author_id'       => 42,
				'name'            => 'Must not persist',
				'photo_id'        => 61,
				'network_user_id' => 17,
				'user_email'      => '17',
				'aliases'         => array(
					array(
						'name' => 'Must not append',
						'type' => 'alternative',
					),
				),
			);
			$payload[ $selector_field ] = $invalid_selector;
			$result                     = author_sql_save( $db, $payload );
			$selector_messages          = array(
				'author_id'       => 'A valid author identity is required.',
				'photo_id'        => 'Select a valid photo attachment.',
				'network_user_id' => 'Select a valid linked user.',
				'user_email'      => 'Provide one email address.',
				'entity_type'     => 'Provide one value per author field.',
				'name'            => 'Provide one value per author field.',
				'slug'            => 'Provide one value per author field.',
				'type'            => 'Provide one value per author field.',
				'date_of_birth'   => 'Provide one value per author field.',
				'date_of_death'   => 'Provide one value per author field.',
				'bio'             => 'Provide one value per author field.',
				'is_structured'   => 'Provide one value per author field.',
				'override_bio'    => 'Provide one value per author field.',
				'override_photo'  => 'Provide one value per author field.',
				'photo_path'      => 'Select a Media Library attachment to change the author photo.',
			);
			$expected_message           = $selector_messages[ $selector_field ] ?? 'Provide one value per name component.';
			$expected_code              = match ( $selector_field ) {
				'network_user_id' => 'rest_invalid_network_author',
				'photo_path'      => 'rest_author_photo_path_invalid',
				default => 'rest_invalid_author',
			};
			$expected_data = array( 'status' => 400 );
			if ( 'photo_path' !== $selector_field ) {
				$expected_data['field'] = $selector_field;
			}
			author_sql_assert(
				$result instanceof WP_Error && $expected_code === $result->get_error_code() && $expected_message === $result->get_error_message() && $expected_data === $result->get_error_data(),
				'Malformed incoming author selectors return the fixed addressed failure.'
			);
			author_sql_assert( array() === $db->queries && array() === $db->prepare_calls && array() === $db->writes && array( get_object_vars( $db->id_row ), $db->alias_rows, $db->postwrite_row ) === $before, 'Malformed selectors preserve exact primary and alias row images before author SQL.' );
			author_sql_assert( 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_userdata_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_calls'] && 0 === $GLOBALS['author_sql_drive_authorization_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && array() === $GLOBALS['author_sql_photo_effects'] && array() === $GLOBALS['author_sql_hooks'], 'Malformed selectors fence photo, storage, provider, alias and action effects.' );
			author_sql_assert( 1 === $GLOBALS['author_sql_decode_calls'] && array() === $GLOBALS['author_sql_sanitize_values'] && $borrowed === $db->in_transaction && 'pending profile caller work' === $db->caller_witness, 'Malformed fields decode once and preserve unsanitized input and caller transaction state.' );
		}
	}
}

$db          = new Author_SQL_Boundary_WPDB();
$db->id_mode = 'present';
$db->id_row  = author_sql_fixture();
$result      = author_sql_save(
	$db,
	array(
		'author_id'      => 42,
		'entity_type'    => false,
		'name'           => 0,
		'slug'           => 0.5,
		'type'           => 'custom',
		'date_of_birth'  => 0,
		'date_of_death'  => false,
		'bio'            => 1.5,
		'is_structured'  => 'false',
		'override_bio'   => 'false',
		'override_photo' => '0',
	)
);
$written     = $db->writes[0][2] ?? array();
author_sql_assert( is_array( $result ) && '' === $written['entity_type'] && '0' === $written['name'] && '0' === $written['slug'] && '0' === $written['date_of_birth'] && '' === $written['date_of_death'] && '1.5' === $written['bio'] && 1 === $written['is_structured'] && 1 === $written['override_bio'] && 0 === $written['override_photo'], 'Admitted scalar text and string settings retain downstream sanitization and PHP truthiness.' );

foreach ( array( false, true ) as $existing_by_name ) {
	$db              = new Author_SQL_Boundary_WPDB();
	$db->name_mode   = $existing_by_name ? 'present' : 'missing';
	$db->name_rows   = $existing_by_name ? array( author_sql_fixture() ) : array();
	$db->slug_values = array( null );

	$GLOBALS['author_sql_copy_fault'] = 'storage_throw';
	try {
		$result = author_sql_save(
			$db,
			array(
				'name' => 'Ada Lovelace',
				'type' => 'custom',
			)
		);
	} catch ( Throwable $error ) {
		$result = null;
	} finally {
		$GLOBALS['author_sql_copy_fault'] = '';
	}
	$expected_id     = $existing_by_name ? 42 : 701;
	$expected_slug   = $existing_by_name ? 'ada' : 'ada-lovelace';
	$expected_action = $existing_by_name ? 'free_library_author_updated' : 'free_library_author_created';
	author_sql_assert(
		array(
			'id'   => $expected_id,
			'slug' => $expected_slug,
		) === $result,
		'A metadata-only by-name create or update succeeds despite unavailable image-storage initialization.'
	);
	author_sql_assert( 1 === count( $db->writes ) && ( $existing_by_name ? 'update' : 'insert' ) === $db->writes[0][0] && $authors_table === $db->writes[0][1] && $expected_id === (int) $db->postwrite_row->id && $expected_slug === $db->postwrite_row->slug && array( array( $expected_action, array( $expected_id ) ) ) === $GLOBALS['author_sql_hooks'], 'Storage-independent by-name saves retain the exact canonical primary write and success action.' );
	author_sql_assert( 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && 0 === $GLOBALS['author_sql_drive_authorization_calls'] && 0 === $GLOBALS['author_sql_drive_calls'] && array() === $GLOBALS['author_sql_photo_effects'], 'No selected photo means no storage, attachment or provider work even when initialization would throw.' );
}

foreach ( array( array(), array( 'author_id' => null ), array( 'author_id' => 0 ), array( 'author_id' => '0' ) ) as $optional_selector ) {
	$db            = new Author_SQL_Boundary_WPDB();
	$db->name_mode = 'present';
	$db->name_rows = array( author_sql_fixture() );
	$result        = author_sql_save(
		$db,
		$optional_selector + array(
			'name' => 'Ada Lovelace',
			'type' => 'custom',
		)
	);
	author_sql_assert(
		array(
			'id'   => 42,
			'slug' => 'ada',
		) === $result && array( $authors_table, 'Ada Lovelace' ) === $db->prepare_calls[0]['args'],
		'Absent, null and exact zero selectors retain by-name matching.'
	);
	author_sql_assert( 'update' === $db->writes[0][0] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array( 'free_library_author_updated', array( 42 ) ) === $GLOBALS['author_sql_hooks'][0], 'No-selector by-name matching retains primary persistence and success actions without storage.' );
}

$db          = new Author_SQL_Boundary_WPDB();
$db->id_mode = 'present';
$db->id_row  = author_sql_fixture();
$result      = author_sql_save(
	$db,
	array(
		'author_id' => '42',
		'type'      => 'custom',
	)
);
author_sql_assert(
	array(
		'id'   => 42,
		'slug' => 'ada',
	) === $result && array( $authors_table, 42 ) === $db->prepare_calls[0]['args'] && 'update' === $db->writes[0][0],
	'A canonical numeric-string selector retains the exact integer identity and update path.'
);

$db     = new Author_SQL_Boundary_WPDB();
$result = author_sql_save(
	$db,
	array(
		'author_id'       => true,
		'photo_id'        => true,
		'photo_gdrive_id' => 'legacy-selection',
	)
);
author_sql_assert( $result instanceof WP_Error && 'rest_author_legacy_photo_input' === $result->get_error_code() && array() === $db->queries && array() === $db->writes, 'Legacy photo refusal retains its precedence over malformed selector admission.' );

$db     = new Author_SQL_Boundary_WPDB();
$result = author_sql_save(
	$db,
	array(
		'author_id' => true,
		'photo_id'  => true,
	)
);
author_sql_assert( $result instanceof WP_Error && 'rest_invalid_author' === $result->get_error_code() && 'author_id' === $result->get_error_data()['field'] && array() === $db->queries && array() === $db->writes, 'Author identity admission retains its priority before malformed photo admission.' );

foreach ( array( 'photo_id', 'network_user_id' ) as $priority_field ) {
	$db                         = new Author_SQL_Boundary_WPDB();
	$payload                    = array(
		'network_user_id' => true,
		'user_email'      => array(),
	);
	$payload[ $priority_field ] = true;
	$result                     = author_sql_save( $db, $payload );
	$expected_code              = 'network_user_id' === $priority_field ? 'rest_invalid_network_author' : 'rest_invalid_author';
	author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $priority_field === $result->get_error_data()['field'] && array() === $db->queries && array() === $db->writes && 0 === $GLOBALS['author_sql_userdata_calls'], 'Photo then linked-user admission retain priority over later malformed profile fields.' );
}

foreach ( array( null, false, 'not an author object', new stdClass() ) as $invalid_profile ) {
	$db     = new Author_SQL_Boundary_WPDB();
	$result = author_sql_save( $db, $invalid_profile );
	author_sql_assert(
		$result instanceof WP_Error && 'rest_invalid_author' === $result->get_error_code() && 'Provide an author object.' === $result->get_error_message() && array(
			'status' => 400,
			'field'  => 'author',
		) === $result->get_error_data() && array() === $db->queries && array() === $db->writes && ! $db->primary_phase,
		'A decoded non-object profile refuses before array operations and resets the fixture phase.'
	);
}
foreach ( array( null, array(), 'MyISAM' ) as $engine ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db                 = new Author_SQL_Boundary_WPDB();
		$db->id_mode        = 'present';
		$db->id_row         = author_sql_fixture();
		$db->primary_engine = $engine;
		$db->in_transaction = $borrowed;
		$db->caller_witness = 'pending engine admission work';
		$before             = get_object_vars( $db->id_row );
		$result             = author_sql_save(
			$db,
			array(
				'author_id' => 42,
				'name'      => 'Must not persist',
			)
		);
		author_sql_assert( $result instanceof WP_Error && 'rest_network_author_transaction_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && $borrowed === $db->in_transaction && 'pending engine admission work' === $db->caller_witness && get_object_vars( $db->id_row ) === $before && array() === $db->writes && array() === $db->primary_control_calls && array() === $db->alias_calls && 1 === $db->primary_engine_reads && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Absent, malformed and nontransactional authors engines refuse before START/DML and preserve borrowed work.' );
	}
}

$name_fields                    = array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' );
$structured_seed                = author_sql_fixture();
$structured_seed->is_structured = 1;
$structured_seed->first_name    = 'Ada';
$structured_seed->last_name     = 'Lovelace';
foreach ( array(
	array( array( 'last_name' => 'Byron' ), 'Ada Byron', array( 'last_name' => 'Byron' ) ),
	array(
		array(
			'is_structured'    => true,
			'first_name'       => ' Grace ',
			'last_name'        => 'Hopper',
			'honorific_prefix' => 'Dr',
			'middle_name'      => 'B',
			'last_name_prefix' => 'de',
			'honorific_suffix' => 'Jr',
		),
		'Dr Grace B de Hopper, Jr',
		array(
			'honorific_prefix' => 'Dr',
			'first_name'       => 'Grace',
			'middle_name'      => 'B',
			'last_name_prefix' => 'de',
			'last_name'        => 'Hopper',
			'honorific_suffix' => 'Jr',
		),
	),
	array(
		array(
			'first_name' => null,
			'last_name'  => 'Byron',
		),
		'Ada Byron',
		array( 'last_name' => 'Byron' ),
	),
	array( array( 'first_name' => '' ), 'Lovelace', array( 'first_name' => '' ) ),
	array( array( 'honorific_suffix' => '0' ), 'Ada Lovelace, 0', array( 'honorific_suffix' => '0' ) ),
	array(
		array(
			'honorific_prefix' => '0',
			'first_name'       => '0',
			'last_name'        => '',
		),
		'0 0',
		array(
			'honorific_prefix' => '0',
			'first_name'       => '0',
			'last_name'        => '',
		),
	),
	array( array( 'name' => 'Ada Lovelace' ), 'Ada Lovelace', array() ),
	array(
		array(
			'name'          => 'Ignored raw label',
			'is_structured' => true,
		),
		'Ada Lovelace',
		array(),
	),
	array(
		array(
			'name'          => 'Plain label',
			'is_structured' => false,
		),
		'Plain label',
		array(),
	),
	array(
		array(
			'name'          => '0',
			'is_structured' => false,
		),
		'0',
		array(),
	),
	array(
		array(
			'name'        => 'Arbitrary group',
			'entity_type' => 'opaque-group',
		),
		'Arbitrary group',
		array(),
	),
	array( array( 'bio' => 'Metadata only' ), 'Historical stored label', array() ),
) as [ $input, $expected_name, $expected_components ] ) {
	$db          = new Author_SQL_Boundary_WPDB();
	$db->id_mode = 'present';
	$db->id_row  = clone $structured_seed;
	if ( array_key_exists( 'bio', $input ) ) {
		$db->id_row->name = 'Historical stored label';
	}
	$result  = author_sql_save( $db, array( 'author_id' => 42 ) + $input );
	$written = $db->writes[0][2] ?? array();
	author_sql_assert( is_array( $result ) && $expected_name === $db->postwrite_row->name && $expected_name === $written['name'] && array_intersect_key( $written, array_flip( $name_fields ) ) === $expected_components, 'Sparse/full/classification/null/empty/suffix/zero inputs retain exact names and only supplied component columns.' );
	author_sql_assert( in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ) && array( false ) === $GLOBALS['author_sql_action_in_transaction'] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && ! $db->primary_phase && array() === $db->identity_read_prepared, 'Existing custom updates commit before their action without storage, zero-user locks or duplicate reads.' );
	if ( isset( $input['first_name'] ) && ' Grace ' === $input['first_name'] ) {
		author_sql_assert( 1 === count( array_filter( $GLOBALS['author_sql_sanitize_values'], static fn( $value ): bool => ' Grace ' === $value ) ), 'A supplied component is sanitized exactly once before composition and persistence.' );
	}
}
foreach ( array( 'Requested replacement', '' ) as $replacement_name ) {
	$db          = new Author_SQL_Boundary_WPDB();
	$db->id_mode = 'present';
	$db->id_row  = clone $structured_seed;
	$result      = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'name'      => $replacement_name,
		)
	);
	author_sql_assert(
		$result instanceof WP_Error && 'rest_author_name_components_required' === $result->get_error_code() && 'Edit the name components or switch to a plain name.' === $result->get_error_message() && array(
			'status' => 400,
			'field'  => 'name',
		) === $result->get_error_data() && array() === $db->writes && ! $db->in_transaction,
		'Conflicting structured name-only edits return the exact addressed refusal.'
	);
}
$db     = new Author_SQL_Boundary_WPDB();
$result = author_sql_save(
	$db,
	array(
		'is_structured' => true,
		'first_name'    => '0',
	)
);
author_sql_assert( is_array( $result ) && '0' === $db->postwrite_row->name && '0' === $db->postwrite_row->first_name && '' === $db->postwrite_row->last_name && ! isset( $db->primary_control_calls['start'] ), 'New structured zero names retain the custom insert lifecycle and empty defaults.' );
foreach ( array( false, true ) as $borrowed ) {
	$db                            = new Author_SQL_Boundary_WPDB();
	$db->id_mode                   = 'present';
	$db->id_row                    = author_sql_fixture();
	$db->locked_id_row             = clone $structured_seed;
	$db->locked_id_row->first_name = 'Current';
	$db->locked_id_row->name       = 'Current Lovelace';
	$db->in_transaction            = $borrowed;
	$db->caller_witness            = 'pending structured caller work';
	$result                        = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'last_name' => 'Updated',
		)
	);
	author_sql_assert( is_array( $result ) && 'Current Updated' === $db->postwrite_row->name && 1 === $db->postwrite_row->is_structured && $borrowed === $db->in_transaction && 'pending structured caller work' === $db->caller_witness, 'Locked components and classification win over initial defaults under both owners.' );
}
foreach ( array( 'missing', 'native-int', 'native-object' ) as $fault ) {
	$db          = new Author_SQL_Boundary_WPDB();
	$db->id_mode = 'present';
	$db->id_row  = clone $structured_seed;
	if ( 'missing' === $fault ) {
		unset( $db->id_row->middle_name );
	} else {
		$db->id_row->middle_name = 'native-int' === $fault ? 0 : new stdClass();
	}
	$before = get_object_vars( $db->id_row );
	$result = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'last_name' => 'Byron',
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_author_name_state_unavailable' === $result->get_error_code() && 'The structured author name could not be checked.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data() && get_object_vars( $db->id_row ) === $before && array() === $db->writes && ! $db->in_transaction, 'Malformed consumed components refuse without broadening the native row contract.' );
}
$db                     = new Author_SQL_Boundary_WPDB();
$db->id_mode            = 'present';
$db->id_row             = clone $structured_seed;
$db->id_row->first_name = new stdClass();
$result                 = author_sql_save(
	$db,
	array(
		'author_id'  => 42,
		'first_name' => 'Grace',
	)
);
author_sql_assert( is_array( $result ) && 'Grace Lovelace' === $db->postwrite_row->name, 'Supplied components override unconsumed malformed stored values.' );
foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( 'mismatch', 'missing', 'native-int', 'ack' ) as $fault ) {
		$db                 = new Author_SQL_Boundary_WPDB();
		$db->id_mode        = 'present';
		$db->id_row         = clone $structured_seed;
		$db->in_transaction = $borrowed;
		$db->caller_witness = 'pending structured readback work';
		if ( 'ack' === $fault ) {
			$db->primary_write_mode = 'ack_true';
		} else {
			$readback            = clone $structured_seed;
			$readback->name      = 'Ada Byron';
			$readback->slug      = 'ada-byron';
			$readback->last_name = 'Byron';
			if ( 'missing' === $fault ) {
				unset( $readback->middle_name );
			} else {
				$readback->first_name = 'native-int' === $fault ? 0 : 'Changed';
			}
			$db->postwrite_read_override = true;
			$db->postwrite_read_result   = array( $readback );
		}
		$result        = author_sql_save(
			$db,
			array(
				'author_id' => 42,
				'last_name' => 'Byron',
			)
		);
		$expected_code = 'ack' === $fault ? 'rest_network_author_save_failed' : ( 'mismatch' === $fault ? 'rest_network_author_identity_conflict' : 'rest_author_name_state_unavailable' );
		author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $borrowed === $db->in_transaction && 'pending structured readback work' === $db->caller_witness && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Exact readback and native acknowledgments fail closed before the tail and retain ownership.' );
		author_sql_assert( $borrowed ? 'Ada Byron' === $db->postwrite_row->name && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ) : null === $db->postwrite_row && 'Ada Lovelace' === $db->id_row->name && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Owned failures restore the preimage; borrowed component writes remain pending.' );
	}
	$db                 = new Author_SQL_Boundary_WPDB();
	$db->id_mode        = 'present';
	$db->id_row         = author_sql_fixture();
	$db->in_transaction = $borrowed;
	$db->caller_witness = 'pending sanitizer caller work';
	$result             = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'name'      => 'Primary structured sanitizer throw',
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_save_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'] && $borrowed === $db->in_transaction && 'pending sanitizer caller work' === $db->caller_witness && array() === $db->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && ! $db->primary_phase, 'A sanitizer throw uses finite owned-only cleanup and always resets the fixture phase.' );
	author_sql_assert( $borrowed ? ! isset( $db->primary_control_calls['rollback'] ) : 1 === $db->primary_control_calls['rollback'], 'Sanitizer failure rolls back an owned scope once and never closes borrowed work.' );
}

$db                     = new Author_SQL_Boundary_WPDB();
$db->id_mode            = 'present';
$db->id_row             = clone $structured_seed;
$db->id_row->first_name = null;
$result                 = author_sql_save(
	$db,
	array(
		'author_id' => 42,
		'last_name' => 'Byron',
	)
);
author_sql_assert( is_array( $result ) && 'Byron' === $db->postwrite_row->name && null === $db->postwrite_row->first_name && ! array_key_exists( 'first_name', $db->writes[0][2] ), 'Omitted native NULL components retain their exact readback representation.' );
$db          = new Author_SQL_Boundary_WPDB();
$db->id_mode = 'present';
$db->id_row  = clone $structured_seed;
$result      = author_sql_save( $db, array( 'author_id' => 42 ) + array_fill_keys( $name_fields, '' ) );
author_sql_assert( $result instanceof WP_Error && 'rest_author_name_required' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $db->writes && ! $db->in_transaction, 'Explicit clearing cannot persist an empty derived canonical name.' );
$db                                      = new Author_SQL_Boundary_WPDB();
$db->id_mode                             = 'present';
$db->id_row                              = clone $structured_seed;
$db->primary_control_faults['commit'][1] = 'ack_true';
$commit_translation_threw                = false;
$GLOBALS['author_sql_translation_observer'] = static function ( $text, $domain ) use ( &$commit_translation_threw ): string {
	unset( $domain );
	if ( 'The canonical Library author transaction could not be committed.' === $text && ! $commit_translation_threw ) {
		$commit_translation_threw = true;
		throw new RuntimeException( 'private completion translation failure' );
	}
	return $text;
};
try {
	$result = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'last_name' => 'Byron',
		)
	);
} finally {
	unset( $GLOBALS['author_sql_translation_observer'] );
}
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_commit_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && $commit_translation_threw && 1 === $db->primary_control_calls['rollback'] && 'Ada Byron' === $db->postwrite_row->name && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'The new catch adds no rollback after an owned commit attempt and retains commit-unavailable semantics and its physical postimage.' );

$db                             = new Author_SQL_Boundary_WPDB();
$db->id_mode                    = 'present';
$db->id_row                     = author_sql_fixture();
$db->locked_id_row              = clone $structured_seed;
$db->locked_id_row->name        = 'Current historical label';
$db->locked_id_row->middle_name = new stdClass();
$result                         = author_sql_save(
	$db,
	array(
		'author_id' => 42,
		'bio'       => 'Current metadata',
	)
);
author_sql_assert( is_array( $result ) && 'Current historical label' === $db->postwrite_row->name && 1 === $db->postwrite_row->is_structured && 'Current metadata' === $db->postwrite_row->bio && array() === array_intersect_key( $db->writes[0][2], array_flip( $name_fields ) ) && $db->postwrite_row->middle_name instanceof stdClass, 'Custom bio-only updates use the locked classification/name without composing or inspecting unused stored components.' );

$db                  = new Author_SQL_Boundary_WPDB();
$db->id_mode         = 'present';
$db->id_row          = author_sql_fixture();
$first_engine_result = author_sql_save( $db, array( 'author_id' => 42 ) );
$db->primary_engine  = 'MyISAM';
$result              = author_sql_save( $db, array( 'author_id' => 42 ) );
author_sql_assert( is_array( $first_engine_result ) && $result instanceof WP_Error && 'rest_network_author_transaction_failed' === $result->get_error_code() && 2 === $db->primary_engine_reads && 1 === count( $db->writes ), 'Every existing-author save freshly proves its exact authors-table engine without a cache or second DML.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture();
$result = author_sql_save( $wpdb, array( 'author_id' => 42, 'type' => 'custom' ) );
author_sql_assert( array( 'id' => 42, 'slug' => 'ada' ) === $result, 'Legacy behavior characterized: present ID lookup updates the canonical author.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2',
			'args'  => array( $authors_table, 42 ),
		),
		array(
			'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			'args'  => array( $authors_table ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
	),
	'present ID lookup'
);
author_sql_assert( 'update' === $wpdb->writes[0][0] && $authors_table === $wpdb->writes[0][1], 'Legacy behavior characterized: present ID lookup follows with an authors-table update.' );
author_sql_assert( array( 'free_library_author_updated', array( 42 ) ) === $GLOBALS['author_sql_hooks'][0], 'Legacy behavior characterized: the update hook follows the author write.' );
author_sql_assert( 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Successful author metadata writes skip local storage setup.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'missing';
$missing_id = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $missing_id instanceof WP_Error && 'rest_author_not_found' === $missing_id->get_error_code(), 'Legacy behavior characterized: an absent ID with no name returns the not-found error.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2',
			'args'  => array( $authors_table, 42 ),
		),
	),
	'absent ID lookup'
);
author_sql_assert( array() === $wpdb->writes, 'Legacy behavior characterized: an absent ID with no name performs no write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'missing';
$selected_missing_id = author_sql_save( $wpdb, array( 'author_id' => 42, 'name' => 'Must not create', 'type' => 'network', 'network_user_id' => 17 ) );
author_sql_assert( $selected_missing_id instanceof WP_Error && 'rest_author_not_found' === $selected_missing_id->get_error_code(), 'An explicitly selected missing ID cannot fall through to creation when a name is supplied.' );
author_sql_assert( array() === $wpdb->writes, 'An explicitly selected missing ID performs no primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'error';
$failed_id = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $failed_id instanceof WP_Error && 'rest_network_author_lookup_failed' === $failed_id->get_error_code(), 'An initial ID lookup failure returns a finite lookup error.' );
author_sql_assert( false === strpos( serialize( $failed_id ), 'secret' ), 'Legacy behavior characterized: the ID lookup failure does not expose SQL details.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'error';
$wpdb->slug_values = array( null );
$created_after_id_failure = author_sql_save( $wpdb, array( 'author_id' => 42, 'name' => 'Created after lookup failure', 'type' => 'custom' ) );
author_sql_assert( $created_after_id_failure instanceof WP_Error && 'rest_network_author_lookup_failed' === $created_after_id_failure->get_error_code(), 'An ID lookup failure with a supplied name cannot fall through to creation.' );
author_sql_assert( array() === $wpdb->writes, 'An ID lookup failure with a supplied name performs no primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->slug_mode = 'present';
$wpdb->slug_row = author_sql_fixture();
$result = author_sql_save( $wpdb, array( 'slug' => 'ada', 'type' => 'custom' ) );
author_sql_assert( array( 'id' => 42, 'slug' => 'ada' ) === $result, 'Legacy behavior characterized: present slug lookup updates the canonical author.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE slug = %s LIMIT 2',
			'args'  => array( $authors_table, 'ada' ),
		),
		array(
			'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			'args'  => array( $authors_table ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE slug = %s LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 'ada' ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
	),
	'present slug lookup'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->slug_mode = 'missing';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'slug' => 'missing', 'name' => 'Created by slug', 'type' => 'custom' ) );
author_sql_assert( $result instanceof WP_Error && 'rest_author_not_found' === $result->get_error_code(), 'An explicitly selected missing slug cannot fall through to creation.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE slug = %s LIMIT 2',
			'args'  => array( $authors_table, 'missing' ),
		),
	),
	'absent slug lookup'
);
author_sql_assert( array() === $wpdb->writes, 'An explicitly selected missing slug performs no primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->slug_mode = 'error';
$slug_lookup_failure = author_sql_save( $wpdb, array( 'slug' => 'missing', 'name' => 'Must not create', 'type' => 'custom' ) );
author_sql_assert( $slug_lookup_failure instanceof WP_Error && 'rest_network_author_lookup_failed' === $slug_lookup_failure->get_error_code(), 'An initial slug lookup failure returns a finite lookup error.' );
author_sql_assert( array() === $wpdb->writes, 'An initial slug lookup failure performs no primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'present';
$wpdb->name_rows = array( author_sql_fixture() );
$result = author_sql_save( $wpdb, array( 'name' => 'Ada Lovelace', 'type' => 'custom' ) );
author_sql_assert( array( 'id' => 42, 'slug' => 'ada' ) === $result, 'Legacy behavior characterized: one exact name match updates the canonical author.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2',
			'args'  => array( $authors_table, 'Ada Lovelace' ),
		),
		array(
			'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			'args'  => array( $authors_table ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 'Ada Lovelace' ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
	),
	'present name lookup'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'name' => 'Created by name', 'type' => 'custom' ) );
author_sql_assert( is_array( $result ) && 701 === $result['id'], 'Legacy behavior characterized: an absent name match creates the supplied author.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2',
			'args'  => array( $authors_table, 'Created by name' ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s',
			'args'  => array( $authors_table, 'created-by-name' ),
		),
	),
	'absent name lookup and create slug check'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'name' => 'Implicit custom author' ) );
author_sql_assert( is_array( $result ) && 701 === $result['id'], 'A new by-name author without an explicit type remains creatable.' );
author_sql_assert( 'insert' === $wpdb->writes[0][0] && 'custom' === $wpdb->writes[0][2]['author_type'] && 0 === (int) $wpdb->writes[0][2]['network_user_id'], 'A new by-name author defaults to a custom profile and never an implicit Network identity.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$result = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( is_array( $result ) && 42 === $result['id'], 'An existing author update remains writable without an explicit type.' );
author_sql_assert( 'update' === $wpdb->writes[0][0] && 'network' === $wpdb->writes[0][2]['author_type'], 'An existing profile update preserves its canonical Network type.' );
author_sql_assert( in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && false === $wpdb->in_transaction, 'An owned identity transaction commits the primary row before returning.' );
author_sql_assert( array( false ) === $GLOBALS['author_sql_action_in_transaction'] && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'An owned identity transaction is released before the success action without storage.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->in_transaction = true;
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$joined = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( is_array( $joined ) && 42 === $joined['id'], 'An identity write joins an already active caller transaction.' );
author_sql_assert( ! in_array( 'START TRANSACTION', $wpdb->queries, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && true === $wpdb->in_transaction, 'A joined identity write never owns or closes the caller transaction.' );
author_sql_assert( array( true ) === $GLOBALS['author_sql_action_in_transaction'] && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'A joined identity write retains the caller transaction through the success action without storage.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->locked_id_mode = 'missing';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$locked_missing = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $locked_missing instanceof WP_Error && 'rest_author_not_found' === $locked_missing->get_error_code(), 'An explicitly selected author that disappears under the lock fails without a write.' );
author_sql_assert( array() === $wpdb->writes && false === $wpdb->in_transaction, 'An owned locked-absence failure releases its transaction before side effects.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->in_transaction = true;
$wpdb->id_mode = 'present';
$wpdb->locked_id_mode = 'missing';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$joined_locked_missing = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $joined_locked_missing instanceof WP_Error && 'rest_author_not_found' === $joined_locked_missing->get_error_code(), 'A joined selected-author lock absence fails without closing the caller transaction.' );
author_sql_assert( array() === $wpdb->writes && true === $wpdb->in_transaction, 'A joined locked-absence failure leaves the caller transaction open.' );

foreach ( array( false, true ) as $caller_active ) {
	$initial                = author_sql_fixture( 42, 'ada', 'Initial Author Name', 'network', 17 );
	$initial->photo_path    = 'free-library/authors/42_ada/initial-photo.jpg';
	$initial->og_photo_path = 'free-library/authors/42_ada/initial-og-photo.jpg';
	$initial->bio           = 'Initial biography';
	$locked                 = clone $initial;
	$locked->name           = 'Current Organization Name';
	$locked->entity_type    = 'organization';
	$locked->is_structured  = 1;
	$locked->photo_path     = 'free-library/authors/42_ada/current-photo.jpg';
	$locked->og_photo_path  = 'free-library/authors/42_ada/current-og-photo.jpg';
	$locked->bio            = 'Current biography';
	$db                     = new Author_SQL_Boundary_WPDB();
	$db->id_mode            = 'present';
	$db->id_row             = $initial;
	$db->locked_id_row      = $locked;
	$db->in_transaction     = $caller_active;
	$result                 = author_sql_save( $db, array( 'author_id' => 42 ) );
	$primary_data           = $db->writes[0][2] ?? array();
	author_sql_assert( is_array( $result ) && 42 === $result['id'], 'An identity save persists the currently locked author row.' );
	author_sql_assert( 'Current Organization Name' === ( $primary_data['name'] ?? null ) && 'organization' === ( $primary_data['entity_type'] ?? null ) && 1 === ( $primary_data['is_structured'] ?? null ), 'Omitted identity metadata defaults come from the current locked author.' );
	foreach ( array( 'bio', 'override_bio', 'override_photo', 'photo_id', 'photo_path', 'photo_gdrive_id', 'og_photo_id', 'og_photo_path' ) as $omitted_field ) {
		author_sql_assert( ! array_key_exists( $omitted_field, $primary_data ), 'An omitted biography/photo/OG field stays out of the primary update payload.' );
	}
	author_sql_assert( 'Current biography' === $db->postwrite_row->bio && 'free-library/authors/42_ada/current-photo.jpg' === $db->postwrite_row->photo_path && 'free-library/authors/42_ada/current-og-photo.jpg' === $db->postwrite_row->og_photo_path, 'The fake persists omitted values from the current locked row.' );
	author_sql_assert( 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'], 'An omitted photo payload performs no photo reads or copy/provider work.' );
	if ( $caller_active ) {
		author_sql_assert( true === $db->in_transaction && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ), 'A borrowed fresh-row save leaves its caller transaction open.' );
	} else {
		author_sql_assert( false === $db->in_transaction && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ), 'An owned fresh-row save commits before the existing side-effect tail.' );
	}
}

$initial                    = author_sql_fixture( 42, 'ada', 'Initial Author Name', 'network', 17 );
$locked                     = clone $initial;
$locked->name               = 'Current Organization Name';
$locked->entity_type        = 'organization';
$locked->is_structured      = 1;
$explicit_db                = new Author_SQL_Boundary_WPDB();
$explicit_db->id_mode       = 'present';
$explicit_db->id_row        = $initial;
$explicit_db->locked_id_row = $locked;
$result                     = author_sql_save(
	$explicit_db,
	array(
		'author_id'     => 42,
		'name'          => 'Explicit Author Name',
		'entity_type'   => 'group',
		'is_structured' => 0,
	)
);
$explicit_data              = $explicit_db->writes[0][2] ?? array();
author_sql_assert( is_array( $result ) && 'Explicit Author Name' === ( $explicit_data['name'] ?? null ) && 'group' === ( $explicit_data['entity_type'] ?? null ) && 0 === ( $explicit_data['is_structured'] ?? null ), 'Explicit name, entity type and structured state survive a fresh locked row.' );

foreach ( array( false, true ) as $caller_active ) {
	$initial             = author_sql_fixture( 42, 'ada', 'Initial Author Name', 'network', 17 );
	$initial->photo_path = 'free-library/authors/42_ada/initial-photo.jpg';
	$locked              = clone $initial;
	$locked->photo_path  = 'free-library/authors/42_ada/current-photo.jpg';
	$db                  = new Author_SQL_Boundary_WPDB();
	$db->id_mode         = 'present';
	$db->id_row          = $initial;
	$db->locked_id_row   = $locked;
	$db->in_transaction  = $caller_active;
	$result              = author_sql_save(
		$db,
		array(
			'author_id'  => 42,
			'photo_path' => 'free-library/authors/42_ada/initial-photo.jpg',
			'photo_id'   => 61,
			'aliases'    => array( array( 'name' => 'Must not persist' ) ),
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_author_photo_path_invalid' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data() && 'Select a Media Library attachment to change the author photo.' === $result->get_error_message(), 'A path matching only the unlocked author row is refused with the existing photo admission error.' );
	author_sql_assert( array() === $db->writes && array() === $GLOBALS['author_sql_hooks'], 'Stale photo admission stops before primary, alias and action writes.' );
	author_sql_assert( 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Stale photo admission stops before any photo copy, provider or storage work.' );
	if ( $caller_active ) {
		author_sql_assert( true === $db->in_transaction && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'A stale-photo refusal preserves the borrowed caller transaction.' );
	} else {
		author_sql_assert( false === $db->in_transaction && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'A stale-photo refusal rolls back the owned identity transaction.' );
	}
}

$initial                            = author_sql_fixture( 42, 'ada', 'Initial Author Name', 'network', 17 );
$locked                             = clone $initial;
$locked->network_user_id            = 18;
$changed_identity_db                = new Author_SQL_Boundary_WPDB();
$changed_identity_db->id_mode       = 'present';
$changed_identity_db->id_row        = $initial;
$changed_identity_db->locked_id_row = $locked;
$result                             = author_sql_save( $changed_identity_db, array( 'author_id' => 42 ) );
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_identity_conflict' === $result->get_error_code() && array( 'status' => 409 ) === $result->get_error_data(), 'A changed locked identity retains the existing 409 refusal.' );
author_sql_assert( array() === $changed_identity_db->writes && false === $changed_identity_db->in_transaction && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $changed_identity_db->queries, true ), 'Changed locked identity rolls back before any write.' );

$initial                      = author_sql_fixture( 42, 'ada', 'Initial Author Name', 'network', 17 );
$locked                       = clone $initial;
$locked->name                 = '';
$empty_name_db                = new Author_SQL_Boundary_WPDB();
$empty_name_db->id_mode       = 'present';
$empty_name_db->id_row        = $initial;
$empty_name_db->locked_id_row = $locked;
$result                       = author_sql_save( $empty_name_db, array( 'author_id' => 42 ) );
author_sql_assert( $result instanceof WP_Error && 'rest_author_name_required' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data(), 'An empty current locked name returns the existing required-name error.' );
author_sql_assert( array() === $empty_name_db->writes && false === $empty_name_db->in_transaction && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $empty_name_db->queries, true ), 'An empty current locked name rolls back before any write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$retype = author_sql_save( $wpdb, array( 'author_id' => 42, 'type' => 'custom' ) );
author_sql_assert( $retype instanceof WP_Error && 'rest_network_author_identity_conflict' === $retype->get_error_code(), 'An existing Network mapping cannot be retyped or unlinked as a custom author.' );
author_sql_assert( array() === $wpdb->writes && false === $wpdb->in_transaction, 'A Network-to-custom identity conflict rolls back before any primary write or side effect.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'custom', 0 );
$namesake = author_sql_save( $wpdb, array( 'author_id' => 42, 'type' => 'network', 'network_user_id' => 17 ) );
author_sql_assert( $namesake instanceof WP_Error && 'rest_network_author_identity_conflict' === $namesake->get_error_code(), 'A same-name custom author remains separate from a requested Network identity.' );
author_sql_assert( array() === $wpdb->writes && false === $wpdb->in_transaction, 'A custom namesake conflict rolls back before any retype or side effect.' );

$GLOBALS['author_sql_valid_user_ids'] = array( 17, 18 );
$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$different_user = author_sql_save( $wpdb, array( 'author_id' => 42, 'type' => 'network', 'network_user_id' => 18 ) );
author_sql_assert( $different_user instanceof WP_Error && 'rest_network_author_identity_conflict' === $different_user->get_error_code(), 'An existing Network author cannot be reassigned to a different WordPress user.' );
author_sql_assert( array() === $wpdb->writes && false === $wpdb->in_transaction, 'A different-user identity conflict rolls back before the primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->in_transaction = true;
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$joined_different_user = author_sql_save( $wpdb, array( 'author_id' => 42, 'type' => 'network', 'network_user_id' => 18 ) );
author_sql_assert( $joined_different_user instanceof WP_Error && 'rest_network_author_identity_conflict' === $joined_different_user->get_error_code(), 'A joined existing Network author cannot be reassigned to a different WordPress user.' );
author_sql_assert( array() === $wpdb->writes && true === $wpdb->in_transaction, 'A joined different-user conflict leaves the caller transaction open.' );
$GLOBALS['author_sql_valid_user_ids'] = array( 17 );
$GLOBALS['author_sql_attachment_source'] = '';
$GLOBALS['author_sql_copy_fault']        = '';

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$wpdb->postwrite_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 18 );
$readback_mismatch = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $readback_mismatch instanceof WP_Error && 'rest_network_author_identity_conflict' === $readback_mismatch->get_error_code(), 'An owned identity write rejects a mismatched locked postwrite readback.' );
author_sql_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && false === $wpdb->in_transaction && array() === $GLOBALS['author_sql_hooks'], 'An owned readback mismatch rolls back before the side-effect tail.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->in_transaction = true;
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$wpdb->postwrite_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 18 );
$joined_readback_mismatch = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $joined_readback_mismatch instanceof WP_Error && 'rest_network_author_identity_conflict' === $joined_readback_mismatch->get_error_code(), 'A joined identity write rejects a mismatched locked postwrite readback.' );
author_sql_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && true === $wpdb->in_transaction && array() === $GLOBALS['author_sql_hooks'], 'A joined readback mismatch leaves the caller transaction open before side effects.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$wpdb->postwrite_mode = 'missing';
$readback_missing = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $readback_missing instanceof WP_Error && 'rest_network_author_lookup_failed' === $readback_missing->get_error_code(), 'An owned identity write rejects a missing locked postwrite readback.' );
author_sql_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && false === $wpdb->in_transaction && array() === $GLOBALS['author_sql_hooks'], 'An owned missing readback rolls back before the side-effect tail.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->in_transaction = true;
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$wpdb->postwrite_mode = 'error';
$joined_readback_error = author_sql_save( $wpdb, array( 'author_id' => 42 ) );
author_sql_assert( $joined_readback_error instanceof WP_Error && 'rest_network_author_lookup_failed' === $joined_readback_error->get_error_code(), 'A joined identity write rejects a failed locked postwrite readback.' );
author_sql_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $wpdb->queries, true ) && true === $wpdb->in_transaction && array() === $GLOBALS['author_sql_hooks'], 'A joined readback error leaves the caller transaction open before side effects.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$network_without_principal = author_sql_save( $wpdb, array( 'name' => 'Missing Network Principal', 'type' => 'network' ) );
author_sql_assert( $network_without_principal instanceof WP_Error && 'rest_invalid_network_author' === $network_without_principal->get_error_code(), 'An explicit Network author without a valid principal retains its failure.' );
author_sql_assert( array() === $wpdb->writes, 'An explicit Network author without a valid principal performs no write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'name' => 'Email Network Author', 'type' => 'network', 'user_email' => '17' ) );
author_sql_assert( is_array( $result ) && 'network' === $wpdb->writes[0][2]['author_type'] && 17 === (int) $wpdb->writes[0][2]['network_user_id'], 'An explicit Network author may resolve its positive WordPress principal by email.' );

foreach ( array(
	array(),
	array( 'network_user_id' => 17 ),
	array( 'network_user_id' => '17' ),
	array( 'user_email' => '17' ),
	array(
		'network_user_id' => null,
		'user_email'      => '17',
	),
	array(
		'network_user_id' => 0,
		'user_email'      => '17',
	),
	array(
		'network_user_id' => '0',
		'user_email'      => '17',
	),
) as $identity_input ) {
	$db          = new Author_SQL_Boundary_WPDB();
	$db->id_mode = 'present';
	$db->id_row  = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
	$payload     = $identity_input + array( 'author_id' => 42 );
	$before      = $payload;
	$result      = author_sql_save( $db, $payload );
	author_sql_assert(
		array(
			'id'   => 42,
			'slug' => 'ada',
		) === $result && ( ! array_key_exists( 'network_user_id', $db->writes[0][2] ) || 17 === $db->writes[0][2]['network_user_id'] ) && 17 === $db->postwrite_row->network_user_id && $before === $payload && $GLOBALS['author_sql_userdata_calls'] > 0,
		'Canonical native/string users, omitted identity keys and nullable-zero email fallback retain the exact existing linked identity without changing raw key presence.'
	);
}
foreach ( array( array( 'network_user_id' => null ), array( 'network_user_id' => 0 ), array( 'network_user_id' => '0' ), array( 'user_email' => '' ), array( 'user_email' => null ) ) as $identity_input ) {
	foreach ( array( false, true ) as $existing_network ) {
		$db = new Author_SQL_Boundary_WPDB();
		if ( $existing_network ) {
			$db->id_mode = 'present';
			$db->id_row  = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
		}
		$payload         = $identity_input + ( $existing_network ? array( 'author_id' => 42 ) : array(
			'name' => 'Unresolved requested user',
			'type' => 'network',
		) );
		$before          = $db->id_row ? get_object_vars( $db->id_row ) : null;
		$result          = author_sql_save( $db, $payload );
		$expected_code   = $existing_network ? 'rest_network_author_identity_conflict' : 'rest_invalid_network_author';
		$expected_status = $existing_network ? 409 : 400;
		author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $expected_status === $result->get_error_data()['status'] && array() === $db->writes && ( $db->id_row ? get_object_vars( $db->id_row ) : null ) === $before && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Explicit null/zero identity and null/empty email keys suppress stored reuse and retain finite conflict or required-user refusal.' );
	}
}
foreach ( array(
	array(
		'network_user_id' => 17,
		'user_email'      => null,
	),
	array( 'network_user_id' => '17' ),
	array( 'user_email' => '17' ),
) as $identity_input ) {
	$db     = new Author_SQL_Boundary_WPDB();
	$result = author_sql_save(
		$db,
		$identity_input + array(
			'name' => 'Custom mapped-zero author',
			'type' => 'custom',
		)
	);
	author_sql_assert( is_array( $result ) && 'custom' === $db->writes[0][2]['author_type'] && 0 === $db->writes[0][2]['network_user_id'] && $GLOBALS['author_sql_userdata_calls'] > 0, 'Custom profiles retain mapping zero after the existing accepted user/email lookups.' );
}

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->duplicate_mode = 'present';
$wpdb->duplicate_id = 88;
$duplicate = author_sql_save( $wpdb, array( 'name' => 'Network author', 'type' => 'network', 'network_user_id' => 17 ) );
author_sql_assert( $duplicate instanceof WP_Error && 'rest_duplicate_network_author' === $duplicate->get_error_code(), 'Legacy behavior characterized: a present network duplicate blocks creation.' );
author_sql_assert_prepares( $wpdb, array(
	array(
		'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2',
		'args'  => array( $authors_table, 'Network author' ),
	),
	array(
		'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
		'args'  => array( $authors_table ),
	),
	array(
		'query' => 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE',
		'args'  => array( 'wp_users', 17 ),
	),
	array(
		'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2 FOR UPDATE',
		'args'  => array( $authors_table, 'Network author' ),
	),
	array(
		'query' => 'SELECT id FROM %i WHERE network_user_id = %d AND id != %d LIMIT 1 FOR UPDATE',
		'args'  => array( $authors_table, 17, 0 ),
	),
), 'present network duplicate lookup' );
author_sql_assert( array() === $wpdb->writes && false === strpos( serialize( $duplicate ), 'secret' ), 'Legacy behavior characterized: a duplicate response contains no SQL detail and performs no write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->duplicate_mode = 'absent';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'name' => 'Network author', 'type' => 'network', 'network_user_id' => 17 ) );
author_sql_assert( is_array( $result ) && 701 === $result['id'], 'Legacy behavior characterized: absent network duplicate permits creation.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2',
			'args'  => array( $authors_table, 'Network author' ),
		),
		array(
			'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			'args'  => array( $authors_table ),
		),
		array(
			'query' => 'SELECT ID FROM %i WHERE ID = %d FOR UPDATE',
			'args'  => array( 'wp_users', 17 ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 'Network author' ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE network_user_id = %d AND id != %d LIMIT 1 FOR UPDATE',
			'args'  => array( $authors_table, 17, 0 ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s',
			'args'  => array( $authors_table, 'network-author' ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 701 ),
		),
	),
	'absent network duplicate lookup'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_values = array( 55, null );
$result = author_sql_save( $wpdb, array( 'name' => 'Slug collision', 'type' => 'custom' ) );
author_sql_assert( is_array( $result ) && 'slug-collision-2' === $result['slug'], 'Legacy behavior characterized: create slug exclusion advances after a present collision and then accepts absence.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE name = %s LIMIT 2',
			'args'  => array( $authors_table, 'Slug collision' ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s',
			'args'  => array( $authors_table, 'slug-collision' ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s',
			'args'  => array( $authors_table, 'slug-collision-2' ),
		),
	),
	'create slug exclusion present and absent branches'
);

foreach ( array(
	array( '!!!', array( null ), 'author' ),
	array( '---', array( 55, null ), 'author-2' ),
	array( '...', array( 55, 56, null ), 'author-3' ),
) as [ $punctuated_name, $slug_values, $expected_slug ] ) {
	$wpdb              = new Author_SQL_Boundary_WPDB();
	$wpdb->name_mode   = 'missing';
	$wpdb->slug_values = $slug_values;
	$result            = author_sql_save( $wpdb, array( 'name' => $punctuated_name, 'type' => 'custom' ) );
	author_sql_assert(
		is_array( $result ) && $expected_slug === $result['slug'] && $expected_slug === ( $wpdb->writes[0][2]['slug'] ?? null ),
		'Punctuation-only author names persist a non-empty fallback slug and advance collisions: ' . $punctuated_name
	);
}
$wpdb              = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode     = 'present';
$wpdb->id_row      = author_sql_fixture();
$wpdb->slug_values = array( 56, null );
$result            = author_sql_save( $wpdb, array( 'author_id' => 42, 'name' => '!!!', 'type' => 'custom' ) );
author_sql_assert(
	is_array( $result ) && 'author-2' === $result['slug'] && 'author-2' === ( $wpdb->writes[0][2]['slug'] ?? null ),
	'Renaming an existing author to a punctuation-only name persists a non-empty collision-safe slug.'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->id_mode = 'present';
$wpdb->id_row = author_sql_fixture();
$wpdb->slug_values = array( 56, null );
$result = author_sql_save( $wpdb, array( 'author_id' => 42, 'name' => 'Renamed author', 'type' => 'custom' ) );
author_sql_assert( is_array( $result ) && 'renamed-author-2' === $result['slug'], 'Legacy behavior characterized: update slug exclusion advances after a present collision and then accepts absence.' );
author_sql_assert_prepares(
	$wpdb,
	array(
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2',
			'args'  => array( $authors_table, 42 ),
		),
		array(
			'query' => 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
			'args'  => array( $authors_table ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s AND id != %d',
			'args'  => array( $authors_table, 'renamed-author', 42 ),
		),
		array(
			'query' => 'SELECT id FROM %i WHERE slug = %s AND id != %d',
			'args'  => array( $authors_table, 'renamed-author-2', 42 ),
		),
		array(
			'query' => 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE',
			'args'  => array( $authors_table, 42 ),
		),
	),
	'update slug exclusion present and absent branches'
);

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'false';
$name_failure = author_sql_save( $wpdb, array( 'name' => 'Name failure', 'type' => 'custom' ) );
author_sql_assert( $name_failure instanceof WP_Error && 'rest_network_author_lookup_failed' === $name_failure->get_error_code(), 'A false initial name lookup returns a finite lookup error.' );
author_sql_assert( array() === $wpdb->writes && array() === $GLOBALS['author_sql_hooks'], 'A false initial name lookup precedes writes and hooks.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'error';
$wpdb->slug_values = array( null );
$canonical_name_failure = author_sql_save( $wpdb, array( 'name' => 'Canonical name failure', 'type' => 'custom' ) );
author_sql_assert( $canonical_name_failure instanceof WP_Error && 'rest_network_author_lookup_failed' === $canonical_name_failure->get_error_code(), 'A canonical name-query failure returns a finite lookup error.' );
author_sql_assert( array() === $wpdb->writes, 'A canonical name-query failure performs no primary write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->duplicate_mode = 'error';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array( 'name' => 'Duplicate failure', 'type' => 'network', 'network_user_id' => 17 ) );
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code(), 'A Network duplicate lookup failure stops before the primary write.' );
author_sql_assert( array() === $wpdb->writes && false === strpos( serialize( $result ), 'secret' ), 'A Network duplicate lookup failure exposes no SQL detail and performs no write.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_mode = 'error';
$result          = author_sql_save(
	$wpdb,
	array(
		'name' => 'Slug failure',
		'type' => 'custom',
	)
);
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code() && array( 'status' => 503 ) === $result->get_error_data() && 'The author slug could not be checked.' === $result->get_error_message(), 'A required custom slug read failure returns its fixed redacted 503.' );
author_sql_assert( array() === $wpdb->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'A custom slug read failure refuses before primary, storage, aliases or actions.' );

$wpdb = new Author_SQL_Boundary_WPDB();
$wpdb->name_mode = 'missing';
$wpdb->slug_values = array( null );
$result = author_sql_save( $wpdb, array(
	'name'    => 'Alias author',
	'type'    => 'custom',
	'aliases' => array( array( 'name' => 'Alias', 'type' => 'pseudonym' ) ),
) );
author_sql_assert( is_array( $result ) && 701 === $result['id'], 'Legacy behavior characterized: successful creation retains its result shape with aliases.' );
author_sql_assert( 'delete' === $wpdb->writes[1][0] && 'wp_free_library_author_aliases' === $wpdb->writes[1][1], 'Legacy behavior characterized: alias replacement deletes existing aliases after the author write.' );
author_sql_assert( 'insert' === $wpdb->writes[2][0] && 'wp_free_library_author_aliases' === $wpdb->writes[2][1], 'Legacy behavior characterized: alias replacement inserts the normalized alias.' );
author_sql_assert( array( 'free_library_author_created', array( 701 ) ) === $GLOBALS['author_sql_hooks'][0], 'Legacy behavior characterized: the create hook follows alias handling.' );

// Retained controls run first against an optionally selected exact preimage.
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write one fixed standalone fixture control receipt to STDOUT.
fwrite( STDOUT, "PASS: retained author SQL/identity controls.\n" );

// Existing photo paths remain editable even when the legacy file is unavailable.
foreach ( array( 'free-library/authors/42_ada/current-photo.jpg', 'protected-local://authors/42_ada/current-photo.jpg' ) as $retained_photo_path ) {
	foreach ( array( 'custom', 'network' ) as $profile_type ) {
		foreach ( array( false, true ) as $caller_active ) {
			foreach ( array( 'omitted', 'null', 'unchanged', 'sanitized-unchanged', 'clear' ) as $photo_field_mode ) {
				$photo_db                     = new Author_SQL_Boundary_WPDB();
				$photo_db->id_mode            = 'present';
				$photo_db->id_row             = author_sql_fixture( 42, 'ada', 'Ada Lovelace', $profile_type, 'network' === $profile_type ? 17 : 0 );
				$photo_db->id_row->photo_path = $retained_photo_path;
				$photo_db->in_transaction     = $caller_active;
				$payload                      = array(
					'author_id' => 42,
					'type'      => $profile_type,
				);
				if ( 'omitted' !== $photo_field_mode ) {
					$payload['photo_path'] = 'null' === $photo_field_mode ? null : ( 'clear' === $photo_field_mode ? '' : ( 'sanitized-unchanged' === $photo_field_mode ? ' ' . $retained_photo_path . ' ' : $retained_photo_path ) );
				}
				$result         = author_sql_save( $photo_db, $payload );
				$expected_photo = in_array( $photo_field_mode, array( 'null', 'clear' ), true ) ? '' : $retained_photo_path;
				author_sql_assert( is_array( $result ) && 42 === $result['id'] && $expected_photo === $photo_db->postwrite_row->photo_path, 'Unchanged public/protected photo paths preserve omission, null, sanitization and clear semantics.' );
				author_sql_assert( $caller_active === $photo_db->in_transaction && 0 === $GLOBALS['author_sql_attachment_calls'], 'An unchanged photo path needs no filesystem existence check and preserves caller ownership.' );
			}
		}
	}
}

// This 16x16 solid-color JPEG fixture was generated locally with GD.
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the generated solid-color JPEG fixture below.
$photo_source_jpeg = base64_decode( '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gODUK/9sAQwAFAwQEBAMFBAQEBQUFBgcMCAcHBwcPCwsJDBEPEhIRDxERExYcFxMUGhURERghGBodHR8fHxMXIiQiHiQcHh8e/9sAQwEFBQUHBgcOCAgOHhQRFB4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4e/8AAEQgAEAAQAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A8pooor6I8E//2Q==', true );
if ( '' !== $author_sql_copy_result_fault ) {
	$source = $author_sql_temp_root . '/copy-result-source.jpg';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Copy-result faults use generated image bytes inside the private fixture root.
	file_put_contents( $source, $photo_source_jpeg );
	$GLOBALS['author_sql_attachment_source'] = $source;
	$db                                      = author_sql_photo_tail_db();
	$before                                  = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'photo_path', 'og_photo_id', 'og_photo_path' ) ) );
	$result                                  = author_sql_save(
		$db,
		array(
			'author_id'  => 42,
			'name'       => 'Earlier photo-tail metadata',
			'photo_id'   => 61,
			'photo_path' => '',
			'aliases'    => array( array( 'name' => 'Must not persist' ) ),
		)
	);
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_save_failed' );
	author_sql_assert( array_intersect_key( get_object_vars( $db->postwrite_row ), $before ) === $before && ! array_intersect_key( $db->writes[0][2], $before ) && 0 === $db->photo_updates && 1 === $GLOBALS['author_sql_attachment_calls'] && hash_file( 'sha256', $source ) === hash( 'sha256', $photo_source_jpeg ), 'Uncertain copy results retain all prior image fields and original bytes without a persisted selection marker.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Report only the fixed subprocess fault and assertion count.
	fwrite( STDOUT, 'Copy-result fault ' . $author_sql_copy_result_fault . ' passed (' . $GLOBALS['author_sql_assertions'] . " assertions).\n" );
	exit( 0 );
}

// Active retired inputs are refused before even looking up the author.
foreach ( array(
	'photo_gdrive_id' => 'fixture-drive-photo',
	'og_photo_id'     => 61,
) as $legacy_field => $legacy_value ) {
	foreach ( array( 'custom', 'network' ) as $profile_type ) {
		foreach ( array( 'create', 'update' ) as $operation ) {
			$db      = new Author_SQL_Boundary_WPDB();
			$payload = array(
				'name'            => 'Retired input author',
				'type'            => $profile_type,
				'network_user_id' => 17,
				$legacy_field     => $legacy_value,
				'photo_id'        => 61,
				'aliases'         => array( array( 'name' => 'Must not persist' ) ),
			);
			if ( 'update' === $operation ) {
				$db->id_mode          = 'present';
				$db->id_row           = author_sql_fixture( 42, 'ada', 'Ada', $profile_type, 'network' === $profile_type ? 17 : 0 );
				$payload['author_id'] = 42;
			}
			$result = author_sql_save( $db, $payload );
			author_sql_assert( $result instanceof WP_Error && 'rest_author_legacy_photo_input' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data() && 'Select a Media Library attachment to change the author photo.' === $result->get_error_message(), 'Active legacy author-photo input returns the exact finite refusal.' );
			author_sql_assert( array() === $db->queries && array() === $db->writes && 0 === $GLOBALS['author_sql_userdata_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && 0 === $GLOBALS['author_sql_drive_authorization_calls'] && 0 === $GLOBALS['author_sql_drive_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Legacy refusal precedes lookup, identity, transactions, storage, providers, aliases and actions.' );
		}
	}
}

$author_sql_attachment_source            = $author_sql_temp_root . '/attachment-source.jpg';
$GLOBALS['author_sql_attachment_source'] = $author_sql_attachment_source;
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write fixed backend bytes only inside the owned private disposable fixture root.
file_put_contents( $author_sql_attachment_source, $photo_source_jpeg );
$author_sql_attachment_hash = hash_file( 'sha256', $author_sql_attachment_source );
foreach ( array( false, true ) as $caller_active ) {
	$photo_db                     = new Author_SQL_Boundary_WPDB();
	$photo_db->id_mode            = 'present';
	$photo_db->id_row             = author_sql_fixture();
	$photo_db->id_row->photo_path = 'free-library/authors/42_ada/old-photo.jpg';
	$photo_db->id_row->photo_id        = 73;
	$photo_db->id_row->photo_gdrive_id = null;
	$photo_db->id_row->og_photo_id     = 91;
	$marker_preimage                   = array_intersect_key( get_object_vars( $photo_db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) );
	$photo_db->in_transaction     = $caller_active;
	$result                       = author_sql_save(
		$photo_db,
		array(
			'author_id' => 42,
			'photo_id'  => 61,
		)
	);
	$copied_photo_path            = $photo_db->writes[1][2]['photo_path'] ?? '';
	$copied_photo_file            = $author_sql_temp_root . '/uploads/' . $copied_photo_path;
	author_sql_assert( is_array( $result ) && 1 === $GLOBALS['author_sql_attachment_calls'] && is_file( $copied_photo_file ) && hash_file( 'sha256', $copied_photo_file ) === $author_sql_attachment_hash && hash_file( 'sha256', $author_sql_attachment_source ) === $author_sql_attachment_hash, 'Normal photo_id copying retains the attachment source and exact backend bytes.' );
	author_sql_assert( array_intersect_key( get_object_vars( $photo_db->postwrite_row ), $marker_preimage ) === $marker_preimage && ! array_intersect_key( $photo_db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ), 'A successful existing-author copy preserves positive or NULL markers and sends none in the primary update.' );
	author_sql_assert( $caller_active === $photo_db->in_transaction && array( $caller_active ) === $GLOBALS['author_sql_storage_in_transaction'] && array( 'free_library_author_updated', array( 42 ) ) === $GLOBALS['author_sql_hooks'][0], 'Normal attachment copying retains existing caller and hook ordering.' );
}

foreach ( array( 'custom', 'network' ) as $profile_type ) {
	foreach ( array( 'create', 'update' ) as $write_operation ) {
		foreach ( array( false, true ) as $caller_active ) {
			foreach ( array( 'free-library/authors/77_foreign/photo.jpg', 'protected-local://authors/77_foreign/photo.jpg', 'temp/forged-photo.jpg' ) as $foreign_photo_path ) {
				$photo_db                 = new Author_SQL_Boundary_WPDB();
				$photo_db->in_transaction = $caller_active;
				$payload                  = array(
					'name'            => 'Path admission author',
					'type'            => $profile_type,
					'network_user_id' => 'network' === $profile_type ? 17 : 0,
					'photo_path'      => $foreign_photo_path,
					'photo_id'        => 61,
					'aliases'         => array( array( 'name' => 'Must not persist' ) ),
				);
				if ( 'update' === $write_operation ) {
					$photo_db->id_mode            = 'present';
					$photo_db->id_row             = author_sql_fixture( 42, 'ada', 'Ada Lovelace', $profile_type, 'network' === $profile_type ? 17 : 0 );
					$photo_db->id_row->photo_path = 'free-library/authors/42_ada/current-photo.jpg';
					$payload['author_id']         = 42;
				}
				$before = (array) $photo_db->id_row;
				$result = author_sql_save( $photo_db, $payload );
				author_sql_assert( $result instanceof WP_Error && 'rest_author_photo_path_invalid' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data() && 'Select a Media Library attachment to change the author photo.' === $result->get_error_message(), $profile_type . ' ' . $write_operation . ' refuses a newly supplied managed/staged photo path with the finite error.' );
				author_sql_assert( (array) $photo_db->id_row === $before && array() === $photo_db->writes && $caller_active === $photo_db->in_transaction && 0 === $GLOBALS['author_sql_userdata_calls'], 'Photo-path admission precedes Network user lookup, primary/alias DML and transaction acquisition.' );
				author_sql_assert( array() === $GLOBALS['author_sql_hooks'] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && array() === $GLOBALS['author_sql_storage_in_transaction'], 'Photo-path refusal performs no storage, attachment/provider or hook work.' );
				author_sql_assert(
					! array_filter(
						$photo_db->queries,
						static function ( $query ) {
							return 1 === preg_match( '/^(?:START TRANSACTION|COMMIT|ROLLBACK|SAVEPOINT|RELEASE SAVEPOINT)/', $query );
						}
					),
					'Photo-path refusal never takes or closes transaction ownership.'
				);
			}
		}
	}
}
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The standalone backend fixture keeps one bounded provider double beside its existing database doubles.
/** Fixed synthetic provider; never makes HTTP or OAuth calls. */
final class Free_Library_Google_Drive_API {
	/**
	 * Return the fixed synthetic provider.
	 *
	 * @return self Provider fixture.
	 */
	public static function instance(): self {
		++$GLOBALS['author_sql_drive_instance_calls'];
		return new self();
	}

	/**
	 * Admit only the controlled fixture authorization state.
	 *
	 * @return bool Always authorized.
	 */
	public function is_authorized(): bool {
		++$GLOBALS['author_sql_drive_authorization_calls'];
		return true;
	}

	/**
	 * Copy generated fixture bytes without external I/O.
	 *
	 * @param string $source_id Fixed synthetic identifier.
	 * @param string $destination Owned temporary destination.
	 * @return bool|WP_Error Copy result or a finite fixture failure.
	 */
	public function download_file_to_path( $source_id, $destination ) {
		++$GLOBALS['author_sql_drive_calls'];
		if ( 'fixture-drive-photo' !== $source_id || $GLOBALS['author_sql_drive_failure'] ) {
			return new WP_Error( 'fixture_drive_unavailable', 'The synthetic photo is unavailable.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Copy only generated image bytes between private fixture paths.
		return copy( $GLOBALS['author_sql_drive_source'], $destination ) ? true : new WP_Error( 'fixture_copy_failed' );
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Prepare the one representative copied-photo author and its existing markers.
 *
 * @return Author_SQL_Boundary_WPDB Current-row native scalar fixture.
 */
function author_sql_photo_tail_db(): Author_SQL_Boundary_WPDB {
	$db                        = new Author_SQL_Boundary_WPDB();
	$db->id_mode               = 'present';
	$db->id_row                = author_sql_fixture();
	$db->id_row->photo_path    = 'free-library/authors/42_ada/Old.jpg';
	$db->id_row->og_photo_path = 'free-library/authors/42_ada/independent-og.jpg';
	$db->id_row->og_photo_id   = 91;
	return $db;
}

/**
 * Require the finite failure and prove aliases/actions never ran afterward.
 *
 * @param Author_SQL_Boundary_WPDB $db Current disposable database.
 * @param mixed                    $result Actual service result.
 * @param string                   $code Expected fixed code.
 */
function author_sql_photo_tail_error( Author_SQL_Boundary_WPDB $db, $result, string $code ): void {
	$errors = array(
		'rest_author_photo_state_unavailable' => array( 503, 'The author photo state could not be checked.' ),
		'rest_author_photo_conflict'          => array( 409, 'The author photo changed while it was being saved.' ),
		'rest_author_photo_save_failed'       => array( 500, 'The author photo could not be saved.' ),
	);
	author_sql_assert( $result instanceof WP_Error && $code === $result->get_error_code() && array( 'status' => $errors[ $code ][0] ) === $result->get_error_data() && $errors[ $code ][1] === $result->get_error_message(), 'Photo-tail refusals expose only the exact finite code, status and message.' );
	author_sql_assert( array() === $GLOBALS['author_sql_hooks'] && ! array_filter( $db->writes, static fn( array $write ): bool => 'wp_free_library_author_aliases' === $write[1] ), 'Uncertain photo persistence stops before aliases and author actions.' );
	author_sql_assert( 'Earlier photo-tail metadata' === $db->postwrite_row->name, 'Earlier metadata remains persisted; the form is not claimed atomic.' );
}

/**
 * Prove the attempted managed copy and original source bytes remain on refusal.
 *
 * @param Author_SQL_Boundary_WPDB $db Current disposable database.
 * @param string                   $source_hash Original generated JPEG digest.
 */
function author_sql_photo_tail_retained( Author_SQL_Boundary_WPDB $db, string $source_hash ): void {
	$copy = $GLOBALS['author_sql_temp_root'] . '/uploads/' . $db->photo_attempt['photo_path'];
	author_sql_assert( is_file( $copy ) && hash_file( 'sha256', $copy ) === $source_hash && hash_file( 'sha256', $GLOBALS['author_sql_attachment_source'] ) === $source_hash, 'Refusal retains the new managed copy and unchanged original bytes.' );
}

/**
 * Inspect only actual transaction-control statements in the behavioral fake.
 *
 * @param Author_SQL_Boundary_WPDB $db Current disposable connection.
 * @return array<int,string> Observed controls.
 */
function author_sql_photo_tail_controls( Author_SQL_Boundary_WPDB $db ): array {
	$controls = array_values( array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START TRANSACTION|COMMIT|ROLLBACK|SAVEPOINT|RELEASE SAVEPOINT)/', $sql ) ) );
	return array_map( static fn( string $sql ): string => preg_replace( '/free_library_command_guard_[a-f0-9]{32}/', 'free_library_command_guard_fixture', $sql ), $controls );
}

$tail_source = $author_sql_temp_root . '/photo-tail-source.jpg';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Reuse the generated JPEG bytes only inside the owned disposable fixture root.
file_put_contents( $tail_source, $photo_source_jpeg );
$tail_hash                               = hash_file( 'sha256', $tail_source );
$GLOBALS['author_sql_attachment_source'] = $tail_source;
$GLOBALS['author_sql_drive_source']      = $tail_source;
$GLOBALS['author_sql_drive_failure']     = false;
$tail_payload                            = array(
	'author_id' => 42,
	'name'      => 'Earlier photo-tail metadata',
	'photo_id'  => 61,
	'aliases'   => array(
		array(
			'name' => 'Must wait for photo persistence',
			'type' => 'pseudonym',
		),
	),
);

$borrowed_primary_controls = array( 'SAVEPOINT free_library_command_guard_fixture', 'RELEASE SAVEPOINT free_library_command_guard_fixture' );

// UI-shaped selection retains every old image field on all copy refusals.
foreach ( array( 'missing', 'text', 'unsupported_extension', 'attachment_throw', 'storage_throw' ) as $fault ) {
	$db                                      = author_sql_photo_tail_db();
	$db->id_row->photo_id                    = 73;
	$db->id_row->photo_gdrive_id             = 'missing' === $fault ? null : 'retained-old-source';
	$db->id_row->og_photo_id                 = 91;
	$before                                  = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'photo_path', 'og_photo_id', 'og_photo_path' ) ) );
	$payload                                 = $tail_payload;
	$payload['photo_path']                   = '';
	$GLOBALS['author_sql_copy_fault']        = $fault;
	$GLOBALS['author_sql_attachment_source'] = $author_sql_temp_root . '/refused-' . $fault . ( 'unsupported_extension' === $fault ? '.txt' : '.jpg' );
	if ( ! in_array( $fault, array( 'missing', 'attachment_throw', 'storage_throw' ), true ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only bounded synthetic refusal bytes under the owned private root.
		file_put_contents( $GLOBALS['author_sql_attachment_source'], 'text' === $fault ? 'This is not an image.' : $photo_source_jpeg );
	}
	$result = author_sql_save( $db, $payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_save_failed' );
	author_sql_assert( array_intersect_key( get_object_vars( $db->postwrite_row ), $before ) === $before && 0 === $db->photo_updates, 'Copy refusal retains the exact complete old image tuple after metadata persistence.' );
	author_sql_assert( ! array_intersect_key( $db->writes[0][2], $before ) && 0 === $GLOBALS['author_sql_drive_instance_calls'], 'Selected input writes no primary image field or source marker even when copying fails.' );
}
$GLOBALS['author_sql_copy_fault']        = '';
$GLOBALS['author_sql_attachment_source'] = $tail_source;

// Missing or malformed initial rows refuse before any primary write.
foreach ( array( 'custom', 'network' ) as $profile_type ) {
	foreach ( array( 'missing_field', 'malformed_photo', 'malformed_id' ) as $fault ) {
		$db                          = author_sql_photo_tail_db();
		$db->id_row->author_type     = $profile_type;
		$db->id_row->network_user_id = 'network' === $profile_type ? 17 : 0;
		if ( 'missing_field' === $fault ) {
			unset( $db->id_row->og_photo_path );
		} elseif ( 'malformed_photo' === $fault ) {
			$db->id_row->photo_path = array( 'invalid scalar' );
		} else {
			$db->id_row->id = '042';
		}
		$result        = author_sql_save( $db, $tail_payload );
		$expected_code = 'malformed_id' === $fault ? 'rest_network_author_lookup_failed' : 'rest_author_photo_state_unavailable';
		author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && array( 'status' => 503 ) === $result->get_error_data(), 'Malformed consumed identity refuses at initial admission; photo-path uncertainty retains its existing photo authority.' );
		author_sql_assert( array() === $db->writes && 0 === $db->photo_reads && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && array() === $GLOBALS['author_sql_hooks'] && false === $db->in_transaction, 'Initial malformed state prevents primary persistence and copy effects and closes only owned identity work.' );
	}
}

foreach ( array( array(), array( 'photo_id' => null ), array( 'photo_id' => 0 ), array( 'photo_id' => '0' ) ) as $optional_photo ) {
	$db                          = author_sql_photo_tail_db();
	$db->id_row->photo_id        = 73;
	$db->id_row->photo_gdrive_id = null;
	$db->id_row->og_photo_id     = 91;
	$photo_preimage              = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'photo_path', 'og_photo_id', 'og_photo_path' ) ) );
	$result                      = author_sql_save( $db, $optional_photo + array( 'author_id' => 42 ) );
	author_sql_assert( is_array( $result ) && array_intersect_key( get_object_vars( $db->postwrite_row ), $photo_preimage ) === $photo_preimage && 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_calls'], 'Missing, null and exact zero photo selectors preserve the complete old image tuple without photo work.' );
}

// Empty legacy acknowledgements preserve existing native NULL or stored markers.
foreach ( array( '', null, 0, '0' ) as $empty_legacy ) {
	$db                          = author_sql_photo_tail_db();
	$db->id_row->photo_id        = 73;
	$db->id_row->photo_gdrive_id = null;
	$db->id_row->og_photo_id     = 91;
	$marker_preimage             = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) );
	$result                      = author_sql_save(
		$db,
		array(
			'author_id'       => 42,
			'photo_id'        => 0,
			'photo_gdrive_id' => $empty_legacy,
			'og_photo_id'     => $empty_legacy,
		)
	);
	author_sql_assert( is_array( $result ) && array_intersect_key( get_object_vars( $db->postwrite_row ), $marker_preimage ) === $marker_preimage && ! array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ), 'Nonselected empty legacy acknowledgements preserve positive or NULL markers and canonical zero photo input writes none.' );
}

// Default OG choices follow the new copy; independent choices remain exact.
foreach ( array( '', null, 'free-library/authors/42_ada/Old.jpg' ) as $old_og ) {
	$db                        = author_sql_photo_tail_db();
	$db->id_row->og_photo_path = $old_og;
	$result                    = author_sql_save( $db, $tail_payload );
	author_sql_assert( is_array( $result ) && $db->postwrite_row->photo_path === $db->postwrite_row->og_photo_path, 'Empty, NULL and exact old-primary OG defaults follow the new managed copy.' );
}

// Missing or uncertain snapshots refuse before storage, attachment, or provider I/O.
foreach ( array( 'missing', 'error', 'throw', 'missing_field', 'malformed' ) as $fault ) {
	$db                      = author_sql_photo_tail_db();
	$db->photo_read_modes[1] = $fault;
	$result                  = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_state_unavailable' );
	author_sql_assert( 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'], 'Unavailable snapshots perform no copy/provider/storage setup.' );
}
foreach ( array( array( 'slug' => 'Ada' ), array( 'photo_path' => 'free-library/authors/42_ada/old.jpg' ), array( 'og_photo_path' => 'free-library/authors/42_ada/new-og.jpg' ), array( 'author_type' => 'network' ), array( 'network_user_id' => 17 ) ) as $drift ) {
	$db                        = author_sql_photo_tail_db();
	$db->photo_read_changes[1] = $drift;
	$result                    = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_conflict' );
	author_sql_assert( 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'], 'Source and byte-sensitive slug drift stop before a managed copy.' );
}
// CAS refusals preserve canonical identity and path drift, including case-only paths.
foreach ( array( array( 'slug' => 'ada' ), array( 'author_type' => 'network' ), array( 'network_user_id' => 17 ), array( 'photo_path' => 'free-library/authors/42_ada/concurrent.jpg' ), array( 'photo_path' => 'free-library/authors/42_ada/old.jpg' ), array( 'og_photo_path' => 'free-library/authors/42_ada/concurrent-og.jpg' ) ) as $drift ) {
	$db                    = author_sql_photo_tail_db();
	$db->photo_cas_changes = $drift;
	$db->in_transaction    = true;
	$result                = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_conflict' );
	foreach ( $drift as $field => $value ) {
		author_sql_assert( $value === $db->postwrite_row->{$field}, 'The atomic byte-sensitive guard preserves the independently changed field.' );
	}
	author_sql_assert( true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls && 1 === $db->photo_updates, 'Photo CAS adds no transaction or advisory control to caller-owned work.' );
	author_sql_photo_tail_retained( $db, $tail_hash );
}

// Retired marker changes do not conflict with or get clobbered by a canonical path copy.
$db                    = author_sql_photo_tail_db();
$db->photo_cas_changes = array(
	'photo_id'        => 72,
	'photo_gdrive_id' => null,
	'og_photo_id'     => 92,
);
$result                = author_sql_save( $db, $tail_payload );
author_sql_assert( is_array( $result ) && 72 === $db->postwrite_row->photo_id && null === $db->postwrite_row->photo_gdrive_id && 92 === $db->postwrite_row->og_photo_id, 'Concurrent positive and NULL marker changes survive a successful canonical path CAS.' );
author_sql_assert( array( 'photo_path', 'og_photo_path' ) === array_keys( $db->photo_attempt ), 'The copied-photo persistence tuple contains only its two canonical paths.' );

// Failed acknowledgements never become success through a matching later row.
foreach ( array( 'false', 'throw', 'error', 'unexpected', 'lost_ack' ) as $fault ) {
	$db                   = author_sql_photo_tail_db();
	$db->photo_write_mode = $fault;
	$db->in_transaction   = true;
	$result               = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_save_failed' );
	author_sql_assert( 1 === $db->photo_reads && 1 === $db->photo_updates && true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls, 'A failed native write acknowledgement stops immediately without read-based rescue or extra controls.' );
	if ( 'lost_ack' === $fault ) {
		author_sql_assert( $db->photo_attempt['photo_path'] === $db->postwrite_row->photo_path && 0 === $db->postwrite_row->photo_id && 91 === $db->postwrite_row->og_photo_id, 'A durable matching row after lost acknowledgement still reports uncertainty and retains markers.' );
	}
	author_sql_photo_tail_retained( $db, $tail_hash );
}

// Native success still requires a complete available and matching post-read.
foreach ( array( 'missing', 'error', 'throw', 'different' ) as $fault ) {
	$db = author_sql_photo_tail_db();
	if ( 'different' === $fault ) {
		$db->photo_read_changes[2] = array( 'og_photo_path' => 'free-library/authors/42_ada/latest-og.jpg' );
	} else {
		$db->photo_read_modes[2] = $fault;
	}
	$result = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'different' === $fault ? 'rest_author_photo_conflict' : 'rest_author_photo_state_unavailable' );
	author_sql_assert( 2 === $db->photo_reads && 1 === $db->photo_updates, 'Exactly one native write is followed by the required fresh fixed-field readback.' );
	author_sql_photo_tail_retained( $db, $tail_hash );
}

// Nullable native fields are preserved as NULL guards, never empty defaults.
$db                          = author_sql_photo_tail_db();
$db->id_row->network_user_id = null;
$db->id_row->photo_gdrive_id = null;
$db->id_row->photo_id        = null;
$db->id_row->og_photo_id     = 91;
$marker_preimage             = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) );
$db->id_row->photo_path      = null;
$db->id_row->og_photo_path   = null;
$result                      = author_sql_save( $db, $tail_payload );
author_sql_assert( is_array( $result ) && null === $db->postwrite_row->network_user_id && is_string( $db->postwrite_row->photo_path ) && $db->postwrite_row->photo_path === $db->postwrite_row->og_photo_path && array_intersect_key( get_object_vars( $db->postwrite_row ), $marker_preimage ) === $marker_preimage, 'A native NULL preimage succeeds with exact NULL guards and retains all stored markers.' );

// Successful copies preserve an independently selected canonical OG path.
$db                          = author_sql_photo_tail_db();
$db->id_row->photo_id        = 73;
$db->id_row->photo_gdrive_id = null;
$db->id_row->og_photo_id     = 91;
$marker_preimage             = array_intersect_key( get_object_vars( $db->id_row ), array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) );
$result                      = author_sql_save( $db, $tail_payload );
author_sql_assert( is_array( $result ) && 'free-library/authors/42_ada/independent-og.jpg' === $db->postwrite_row->og_photo_path && array_intersect_key( get_object_vars( $db->postwrite_row ), $marker_preimage ) === $marker_preimage, 'A selected attachment retains positive or NULL markers and the exact independent OG path.' );
author_sql_assert( array( 'id', 'slug' ) === array_keys( $result ) && ! array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ), 'The selected attachment remains transient and marker-free in the primary update.' );

// Existing rows without any retired marker columns still accept the canonical photo copy.
$db = author_sql_photo_tail_db();
unset( $db->id_row->photo_id, $db->id_row->photo_gdrive_id, $db->id_row->og_photo_id );
$result = author_sql_save( $db, $tail_payload );
author_sql_assert( is_array( $result ) && ! property_exists( $db->postwrite_row, 'photo_id' ) && ! property_exists( $db->postwrite_row, 'photo_gdrive_id' ) && ! property_exists( $db->postwrite_row, 'og_photo_id' ), 'Existing-author copy succeeds when all retired marker properties are absent.' );
author_sql_assert( ! array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ), 'Existing-author primary update omits absent marker columns.' );

// Repeat copies reserve distinct filenames and leave the earlier managed bytes intact.
$first_path  = $db->postwrite_row->photo_path;
$first_file  = $author_sql_temp_root . '/uploads/' . $first_path;
$first_hash  = hash_file( 'sha256', $first_file );
$result      = author_sql_save( $db, $tail_payload );
$second_path = $db->postwrite_row->photo_path;
author_sql_assert( is_array( $result ) && $first_path !== $second_path && is_file( $first_file ) && hash_file( 'sha256', $first_file ) === $first_hash && hash_file( 'sha256', $author_sql_temp_root . '/uploads/' . $second_path ) === $tail_hash, 'Repeated same-filename author copies retain the first bytes and bind a new exclusive managed path.' );

// Borrowed host identity controls are identical to a metadata-only save.
$identity_controls = array();
foreach ( array( false, true ) as $copy ) {
	$db                          = author_sql_photo_tail_db();
	$db->id_row->author_type     = 'network';
	$db->id_row->network_user_id = 17;
	$db->in_transaction          = true;
	$payload                     = array(
		'author_id'       => 42,
		'name'            => 'Earlier photo-tail metadata',
		'type'            => 'network',
		'network_user_id' => 17,
	);
	if ( $copy ) {
		$payload['photo_id'] = 61;
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert( is_array( $result ) && true === $db->in_transaction, 'The primary Network identity transaction still belongs to its caller after the photo tail.' );
	$identity_controls[] = author_sql_photo_tail_controls( $db );
}
author_sql_assert( $identity_controls[0] === $identity_controls[1], 'The photo tail introduces no control statements into a borrowed identity save.' );

$db                          = author_sql_photo_tail_db();
$db->id_row->photo_id        = 61;
$db->id_row->photo_gdrive_id = 'fixture-drive-photo';
$result                      = author_sql_save( $db, array( 'author_id' => 42 ) );
author_sql_assert( is_array( $result ) && 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'], 'A save without a requested source retains the existing reads and does not migrate a latent stored source.' );
author_sql_assert( array() === glob( $author_sql_temp_root . '/drive-photo-*' ), 'Provider temporary-file cleanup retains its established behavior.' );

// Primary custom failures must not be erased by the new post-primary snapshot.
foreach ( array( 'update', 'insert' ) as $operation ) {
	foreach ( array( 'false', 'throw', 'error', 'lost_ack' ) as $fault ) {
		$db                     = 'update' === $operation ? author_sql_photo_tail_db() : new Author_SQL_Boundary_WPDB();
		$db->primary_write_mode = $fault;
		$db->in_transaction     = true;
		$payload                = $tail_payload;
		if ( 'insert' === $operation ) {
			unset( $payload['author_id'] );
		}
		$result            = author_sql_save( $db, $payload );
		$expected_code     = 'update' === $operation ? 'rest_network_author_save_failed' : 'rest_author_save_failed';
		$expected_message  = 'update' === $operation ? 'The canonical Library author could not be saved.' : 'The Library author save could not be confirmed.';
		$expected_controls = 'update' === $operation ? $borrowed_primary_controls : array();
		author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data() && $expected_message === $result->get_error_message(), 'Custom primary updates use the checked primary scope while new custom inserts retain their finite save failure.' );
		author_sql_assert( true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $expected_controls && 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Failed primary confirmation preserves borrowed ownership and stops before photo/provider/action effects.' );
		author_sql_assert( ! array_filter( $db->writes, static fn( array $write ): bool => 'wp_free_library_author_aliases' === $write[1] ), 'Failed primary confirmation cannot continue into alias persistence.' );
		if ( in_array( $fault, array( 'lost_ack', 'error' ), true ) ) {
			author_sql_assert( 'Earlier photo-tail metadata' === $db->postwrite_row->name, 'Uncertain persisted primary metadata is retained rather than rolled back or declared successful.' );
		}
	}
}
foreach ( array( 0, (string) PHP_INT_MAX . '0' ) as $invalid_insert_id ) {
	$db                    = new Author_SQL_Boundary_WPDB();
	$db->primary_insert_id = $invalid_insert_id;
	$result                = author_sql_save(
		$db,
		array(
			'name'     => 'Unconfirmed insert identity',
			'photo_id' => 61,
			'aliases'  => array( array( 'name' => 'Must not persist' ) ),
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_author_save_failed' === $result->get_error_code() && 0 === $db->photo_reads && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'] && 1 === count( $db->writes ), 'An invalid new insert ID retains the uncertain insert and stops before side effects.' );
}

$db                        = author_sql_photo_tail_db();
$db->primary_write_mode    = 'noop';
$db->id_row->photo_id      = 61;
$db->id_row->date_modified = current_time( 'mysql' );
$db->in_transaction        = true;
$result                    = author_sql_save(
	$db,
	array(
		'author_id' => 42,
		'name'      => 'Ada Lovelace',
		'photo_id'  => 61,
	)
);
author_sql_assert( is_array( $result ) && 42 === $result['id'] && true === $db->in_transaction && 1 === $db->photo_updates && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls, 'An acknowledged custom primary no-op remains valid and joins its caller before photo CAS.' );

$db     = new Author_SQL_Boundary_WPDB();
$result = author_sql_save(
	$db,
	array(
		'name'     => 'New copied-photo author',
		'photo_id' => 61,
	)
);
author_sql_assert( is_array( $result ) && 701 === $result['id'] && 1 === $db->photo_updates && ! property_exists( $db->postwrite_row, 'photo_id' ) && ! property_exists( $db->postwrite_row, 'photo_gdrive_id' ) && ! property_exists( $db->postwrite_row, 'og_photo_id' ), 'A confirmed new author receives the canonical managed copy without stored marker properties.' );

author_sql_assert(
	array(
		'photo_path'    => '',
		'og_photo_path' => '',
	) === array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_path', 'og_photo_path' ) ) ) && ! array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ),
	'The selected new-author primary payload explicitly initializes only the two canonical paths.'
);

$db                        = new Author_SQL_Boundary_WPDB();
$db->photo_read_changes[1] = array( 'og_photo_path' => null );
$result                    = author_sql_save(
	$db,
	array(
		'name'     => 'Unexpected new-author default',
		'photo_id' => 61,
	)
);
author_sql_assert( $result instanceof WP_Error && 'rest_author_photo_conflict' === $result->get_error_code() && 1 === count( $db->writes ) && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $db->photo_updates && array() === $GLOBALS['author_sql_hooks'], 'Unexpected new-author OG state returns conflict before source resolution or copying.' );

foreach ( array( 'custom', 'network' ) as $profile_type ) {
	$db     = new Author_SQL_Boundary_WPDB();
	$result = author_sql_save(
		$db,
		array(
			'name'            => 'Empty canonical photo',
			'type'            => $profile_type,
			'network_user_id' => 'network' === $profile_type ? 17 : 0,
			'photo_id'        => 0,
			'photo_path'      => null,
			'photo_gdrive_id' => null,
			'og_photo_id'     => 0,
		)
	);
	author_sql_assert( is_array( $result ) && ! property_exists( $db->postwrite_row, 'photo_id' ) && ! property_exists( $db->postwrite_row, 'photo_gdrive_id' ) && ! property_exists( $db->postwrite_row, 'og_photo_id' ) && '' === $db->postwrite_row->photo_path && '' === $db->postwrite_row->og_photo_path && 0 === $db->photo_reads && 0 === $GLOBALS['author_sql_attachment_calls'], 'New nonselected authors initialize only canonical empty paths while acknowledging empty transient inputs.' );
	author_sql_assert( ! array_intersect_key( $db->writes[0][2], array_flip( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) ), 'New nonselected author insert does not send stored marker columns.' );
}

$db     = author_sql_photo_tail_db();
$result = author_sql_save(
	$db,
	array(
		'author_id'  => 42,
		'photo_id'   => '61',
		'photo_path' => '',
	)
);
author_sql_assert( is_array( $result ) && 1 === $db->photo_updates && ! array_key_exists( 'photo_id', $db->writes[0][2] ) && ! array_key_exists( 'photo_path', $db->writes[0][2] ), 'A canonical decimal-string attachment selection retains the copy and its supplied path stays transient.' );

// Sensitive photo SQL is suppressed, and each native error/throw restores prior state.
foreach ( array( false, true ) as $prior ) {
	foreach ( array( 'read_error', 'read_throw', 'write_error', 'write_throw' ) as $fault ) {
		$db             = author_sql_photo_tail_db();
		$db->suppressed = $prior;
		if ( str_starts_with( $fault, 'read_' ) ) {
			$db->photo_read_modes[1] = substr( $fault, 5 );
		} else {
			$db->photo_write_mode = substr( $fault, 6 );
		}
		$result = author_sql_save( $db, $tail_payload );
		author_sql_assert( $result instanceof WP_Error && $prior === $db->suppressed && array() !== $db->photo_suppression_states && ! in_array( false, $db->photo_suppression_states, true ), 'Snapshot/CAS SQL remains private and restores exact prior suppression on native error and throw.' );
	}
}

// The required photo SELECT consumes native acknowledgment, count and dense rows.
foreach ( array( 'ack_zero', 'ack_two', 'ack_string', 'ack_float', 'ack_bool', 'ack_false', 'count_zero', 'count_two', 'count_string', 'count_float', 'count_bool', 'count_null', 'duplicate', 'sparse', 'row_array', 'row_subclass', 'envelope_scalar', 'envelope_null', 'stale' ) as $fault ) {
	$db                                      = author_sql_photo_tail_db();
	$db->last_result                         = array( clone $db->id_row );
	$db->num_rows                            = 1;
	$db->photo_protocol_faults['read_query'] = $fault;
	$result                                  = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_state_unavailable' );
	author_sql_assert( array( array() ) === $db->photo_fresh_results && 1 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Malformed native snapshot evidence cannot reuse stale rows or reach storage.' );
	$read = array_values( array_filter( $db->prepare_calls, static fn( array $call ): bool => 'SELECT * FROM %i WHERE id = %d LIMIT 2' === $call['query'] ) );
	author_sql_assert( array( 'wp_free_library_authors', 42 ) === $read[ count( $read ) - 1 ]['args'], 'The required photo snapshot uses the fixed bounded identifier-prepared original-owner selector.' );
}

$photo_protocol_root = $GLOBALS['author_sql_temp_root'];
$photo_protocol_case = 0;

// Reuse alias_db protocol controls; these representative photo cases prove mapping and stop order.
foreach ( array( 'read_prepare', 'write_prepare', 'read_prepare_restore', 'read_query_restore', 'write_prepare_restore', 'write_query_restore' ) as $point ) {
	$photo_modes = str_ends_with( $point, '_restore' ) ? array( 'throw', 'malformed', 'error', 'global' ) : array( 'false', 'empty', 'array', 'throw' );
	foreach ( $photo_modes as $photo_mode ) {
		$GLOBALS['author_sql_temp_root']          = $photo_protocol_root . '/photo-protocol-' . ( ++$photo_protocol_case );
		$db                                       = author_sql_photo_tail_db();
		$db->suppressed                           = true;
		$db->in_transaction                       = true;
		$db->photo_protocol_faults[ $point ]      = $photo_mode;
		$GLOBALS['author_sql_photo_effect_fault'] = 'global' === $photo_mode ? $point : '';
		$result                                   = author_sql_save( $db, $tail_payload );
		author_sql_photo_tail_error( $db, $result, str_starts_with( $point, 'read_' ) ? 'rest_author_photo_state_unavailable' : 'rest_author_photo_save_failed' );
		author_sql_assert( true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls && true === $db->suppressed, 'Photo protocol refusal retains borrowed work after only its primary-scope probe and addresses original suppression state.' );
		if ( str_ends_with( $point, '_restore' ) ) {
			author_sql_assert( in_array( array( $point, true ), $db->photo_restorations, true ), 'Photo restoration is attempted on the original object with its exact admitted prior state: ' . $point . '/' . $photo_mode );
		}
		if ( 'global' === $photo_mode ) {
			$foreign = $GLOBALS['wpdb'];
			author_sql_assert( $foreign !== $db && array() === $foreign->prepare_calls && array() === $foreign->queries && array() === $foreign->writes && false === $foreign->suppressed, 'A replacement driver receives no SQL, writes or suppression restoration.' );
		}
		if ( str_starts_with( $point, 'write_' ) ) {
			if ( 'write_query_restore' !== $point ) {
				author_sql_assert( 0 === $db->photo_updates, 'Unconfirmed preparation stops before photo DML.' );
			} else {
				author_sql_photo_tail_retained( $db, $tail_hash );
				author_sql_assert( 1 === $db->photo_updates && 1 === $db->photo_reads, 'Unconfirmed write restoration stops before readback and preserves the copied destination.' );
			}
		} else {
			author_sql_assert( 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Unconfirmed initial snapshot preparation/query stops before storage.' );
		}
	}
}

foreach ( array( 'read_query', 'write_query' ) as $point ) {
	foreach ( array( false, true ) as $prior ) {
		$GLOBALS['author_sql_temp_root'] = $photo_protocol_root . '/photo-protocol-' . ( ++$photo_protocol_case );
		$db                              = author_sql_photo_tail_db();
		$db->suppressed                  = $prior;
		$db->in_transaction              = true;
		if ( 'read_query' === $point ) {
			$db->photo_protocol_faults['read_query'] = 'global';
		} else {
			$db->photo_write_mode = 'global';
		}
		$GLOBALS['author_sql_photo_effect_fault'] = $point;
		$result                                   = author_sql_save( $db, $tail_payload );
		author_sql_photo_tail_error( $db, $result, 'read_query' === $point ? 'rest_author_photo_state_unavailable' : 'rest_author_photo_save_failed' );
		$foreign = $GLOBALS['wpdb'];
		author_sql_assert( $foreign !== $db && array() === $foreign->prepare_calls && array() === $foreign->queries && array() === $foreign->writes && false === $foreign->suppressed && $prior === $db->suppressed, 'Native photo-query owner drift restores the original handle only and never touches the foreign handle.' );
		author_sql_assert( in_array( array( $point . '_restore', $prior ), $db->photo_restorations, true ) && true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls, 'Native drift preserves exact suppression restoration and borrowed transaction ownership.' );
		if ( 'write_query' === $point ) {
			author_sql_photo_tail_retained( $db, $tail_hash );
			author_sql_assert( 1 === $db->photo_reads, 'Unconfirmed native CAS owner stops before readback.' );
		}
	}
}

foreach ( array( 'ack_bool', 'ack_float', 'ack_string' ) as $photo_mode ) {
	$GLOBALS['author_sql_temp_root'] = $photo_protocol_root . '/photo-protocol-' . ( ++$photo_protocol_case );
	$db                              = author_sql_photo_tail_db();
	$db->photo_write_mode            = $photo_mode;
	$result                          = author_sql_save( $db, $tail_payload );
	author_sql_photo_tail_error( $db, $result, 'rest_author_photo_save_failed' );
	author_sql_photo_tail_retained( $db, $tail_hash );
	author_sql_assert( 1 === $db->photo_updates && 1 === $db->photo_reads, 'Malformed native write acknowledgments cannot authorize photo readback or alias/action completion.' );
}

// Existing realistic callbacks can drift inside each opaque external effect.
foreach ( array( 'constructor', 'folder', 'attachment', 'image', 'copy' ) as $point ) {
	foreach ( array( 'global', 'error' ) as $photo_mode ) {
		$GLOBALS['author_sql_temp_root']          = $photo_protocol_root . '/photo-protocol-' . ( ++$photo_protocol_case );
		$db                                       = author_sql_photo_tail_db();
		$db->in_transaction                       = true;
		$folder                                   = $GLOBALS['author_sql_temp_root'] . '/uploads/free-library/authors/42_earlier-photo-tail-metadata/';
		$before_copies                            = glob( $folder . 'photo*' );
		$before_copies                            = false === $before_copies ? array() : $before_copies;
		$GLOBALS['author_sql_photo_effect_fault'] = $point;
		$GLOBALS['author_sql_photo_effect_mode']  = $photo_mode;
		$result                                   = author_sql_save( $db, $tail_payload );
		author_sql_photo_tail_error( $db, $result, 'rest_author_photo_save_failed' );
		author_sql_assert( 1 === $db->photo_reads && 0 === $db->photo_updates && true === $db->in_transaction && author_sql_photo_tail_controls( $db ) === $borrowed_primary_controls, 'External-effect uncertainty stops all later photo SQL and preserves pending caller work.' );
		author_sql_assert( $point === $GLOBALS['author_sql_photo_effects'][ count( $GLOBALS['author_sql_photo_effects'] ) - 1 ] && in_array( $point, $GLOBALS['author_sql_photo_effects'], true ), 'Each selected-photo callback is observed and its return fence stops the next effect.' );
		if ( 'global' === $photo_mode ) {
			$foreign = $GLOBALS['wpdb'];
			author_sql_assert( $foreign !== $db && array() === $foreign->prepare_calls && array() === $foreign->queries && array() === $foreign->writes, 'External callback owner replacement receives no canonical SQL or writes.' );
		}
		$copies = glob( $folder . 'photo*' );
		$copies = array_values( array_diff( false === $copies ? array() : $copies, $before_copies ) );
		if ( 'copy' === $point ) {
			author_sql_assert( 1 === count( $copies ) && hash_file( 'sha256', $copies[0] ) === $tail_hash && hash_file( 'sha256', $tail_source ) === $tail_hash, 'Drift inside the real copy effect is refused on return while retaining actual new destination and original bytes.' );
		} else {
			author_sql_assert( array() === $copies, 'An earlier photo-effect refusal cannot begin the next managed copy.' );
		}
	}
}
$GLOBALS['author_sql_temp_root']          = $photo_protocol_root;
$GLOBALS['author_sql_photo_effect_mode']  = 'global';
$GLOBALS['author_sql_photo_effect_fault'] = '';

/**
 * Seed exact existing alias IDs without substituting the author service.
 *
 * @return Author_SQL_Boundary_WPDB
 */
function author_sql_alias_db(): Author_SQL_Boundary_WPDB {
	$db             = new Author_SQL_Boundary_WPDB();
	$db->id_mode    = 'present';
	$db->id_row     = author_sql_fixture();
	$db->alias_rows = array(
		array(
			'id'         => 11,
			'author_id'  => 42,
			'alias_name' => 'Old alias',
			'type'       => 'legacy',
		),
		array(
			'id'         => 12,
			'author_id'  => 42,
			'alias_name' => 'Other alias',
			'type'       => 'opaque',
		),
		array(
			'id'         => 13,
			'author_id'  => 99,
			'alias_name' => 'Unrelated',
			'type'       => 'retained',
		),
	);
	return $db;
}

$alias_payload = array(
	'author_id' => 42,
	'name'      => 'Ada Lovelace',
	'aliases'   => array(
		array( 'name' => 'New alias' ),
		array(
			'name' => 'Second alias',
			'type' => 'opaque-type',
		),
	),
);
foreach ( array(
	null,
	false,
	'alias',
	array( 1 => array( 'name' => 'sparse' ) ),
	array( null ),
	array( 'entry' ),
	array( array() ),
	array( array( 'name' => 0 ) ),
	array( array( 'name' => array() ) ),
	array(
		array(
			'name' => 'valid',
			'type' => null,
		),
	),
	array(
		array(
			'name' => 'valid',
			'type' => 1,
		),
	),
) as $invalid_aliases ) {
	$db     = author_sql_alias_db();
	$result = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'name'      => 'Changed',
			'aliases'   => $invalid_aliases,
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_author_aliases_invalid' === $result->get_error_code() && 400 === $result->get_error_data()['status'], 'Malformed explicit aliases return the fixed structural 400.' );
	author_sql_assert( array() === $db->queries && array() === $db->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Structural alias refusal precedes primary reads/writes, storage and action.' );
}

$db     = author_sql_alias_db();
$before = $db->alias_rows;
$result = author_sql_save(
	$db,
	array(
		'author_id' => 42,
		'name'      => 'Ada Lovelace',
	)
);
author_sql_assert( is_array( $result ) && $before === $db->alias_rows && array() === $db->alias_calls && ! $db->in_transaction, 'Alias omission performs no alias reads/writes, admission or transaction.' );

foreach ( array( false, true ) as $borrowed ) {
	$db                         = author_sql_alias_db();
	$db->in_transaction         = $borrowed;
	$db->alias_transaction_rows = $db->alias_rows;
	$db->caller_witness         = 'pending unrelated caller work';
	$before                     = $db->alias_rows;
	$normalized_payload         = array(
		'author_id' => 42,
		'name'      => 'Ada Lovelace',
		'aliases'   => array(
			array( 'name' => '' ),
			array(
				'name' => '0',
				'type' => '',
			),
			array(
				'name' => '  Trimmed  ',
				'type' => 'opaque arbitrary string',
			),
			array(
				'name' => 'Duplicate',
				'type' => '0',
			),
			array(
				'name' => 'Duplicate',
				'type' => '0',
			),
		),
	);
	$result                     = author_sql_save( $db, $normalized_payload );
	author_sql_assert(
		array(
			'id'   => 42,
			'slug' => 'ada',
		) === $result,
		'Owned and borrowed alias success preserves exact public result.'
	);
	$actual = array_values( array_filter( $db->alias_rows, static fn( array $row ): bool => 42 === $row['author_id'] ) );
	author_sql_assert( array( '', '0', 'Trimmed', 'Duplicate', 'Duplicate' ) === array_column( $actual, 'alias_name' ) && array( 'pseudonym', '', 'opaque arbitrary string', '0', '0' ) === array_column( $actual, 'type' ), 'Literal empty, zero, duplicate, opaque and sanitized entries are persisted in supplied order.' );
	author_sql_assert( $borrowed === $db->in_transaction && 'pending unrelated caller work' === $db->caller_witness && $before[2] === $db->alias_rows[0] && 1 === count( $GLOBALS['author_sql_hooks'] ), 'Alias completion preserves unrelated rows, caller work and exact transaction ownership before the action.' );
	author_sql_assert( ! in_array( false, $db->alias_suppression, true ) && false === $db->suppressed && array() === $db->unexpected_queries, 'Every alias protocol operation is private and restores original suppression.' );
	$controls = array_values( array_filter( $db->queries, static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
	author_sql_assert( $borrowed ? array() === $controls : array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $controls, 'Borrowed success never closes caller work; owned success commits primary and then alias scopes separately.' );
	$result = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'aliases'   => array(),
		)
	);
	author_sql_assert( is_array( $result ) && array( $before[2] ) === $db->alias_rows && $borrowed === $db->in_transaction, 'An explicit empty list clears exactly the target aliases under either transaction ownership.' );
}

$db                           = author_sql_alias_db();
$GLOBALS['author_sql_events'] = array();
$result                       = author_sql_save( $db, $alias_payload );
author_sql_assert( is_array( $result ) && array( 'primary', 'alias_scope', 'aliases', 'action' ) === $GLOBALS['author_sql_events'], 'Metadata-only orchestration remains primary, checked alias scope, then action without storage.' );

// Fixed alias-specific faults; retained identity/photo controls above stay intact.
$alias_fault_cases = array(
	array( 'state', 1, 'unknown', 503 ),
	array( 'autocommit', 1, 'malformed', 503 ),
	array( 'engine', 1, 'missing', 503 ),
	array( 'engine', 2, 'error', 503 ),
	array( 'connection', 1, 'malformed', 503 ),
	array( 'prepare', 1, 'empty', 503 ),
	array( 'prepare', 1, 'throw', 503 ),
	array( 'prepare', 1, 'error', 503 ),
	array( 'token', 1, 'false', 503 ),
	array( 'session', 1, 'malformed', 503 ),
	array( 'start', 1, 'false', 500 ),
	array( 'start', 1, 'error', 500 ),
	array( 'start', 1, 'throw', 500 ),
	array( 'target', 1, 'missing', 500 ),
	array( 'target', 1, 'duplicate', 500 ),
	array( 'target', 1, 'drift', 500 ),
	array( 'target', 1, 'error', 500 ),
	array( 'target', 1, 'throw', 500 ),
	array( 'rows', 1, 'false', 500 ),
	array( 'rows', 1, 'malformed', 500 ),
	array( 'rows', 1, 'owner', 500 ),
	array( 'rows', 1, 'partial', 500 ),
	array( 'rows', 1, 'error', 500 ),
	array( 'rows', 1, 'throw', 500 ),
	array( 'delete', 1, 'false', 500 ),
	array( 'delete', 1, 'zero', 500 ),
	array( 'delete', 1, 'string', 500 ),
	array( 'delete', 1, 'error', 500 ),
	array( 'delete', 1, 'throw', 500 ),
	array( 'insert', 1, 'zero', 500 ),
	array( 'insert', 1, 'false', 500 ),
	array( 'insert', 2, 'false', 500 ),
	array( 'insert', 1, 'string', 500 ),
	array( 'insert', 1, 'error', 500 ),
	array( 'insert', 1, 'throw', 500 ),
	array( 'insert', 1, 'malformed_error', 500 ),
	array( 'rows', 2, 'partial', 500 ),
	array( 'rows', 2, 'extra', 500 ),
	array( 'rows', 2, 'type', 500 ),
	array( 'rows', 2, 'malformed', 500 ),
	array( 'rows', 2, 'error', 500 ),
	array( 'rows', 2, 'throw', 500 ),
	array( 'target', 2, 'drift', 500 ),
	array( 'commit', 1, 'false', 500 ),
	array( 'commit', 1, 'error', 500 ),
	array( 'commit', 1, 'throw', 500 ),
	array( 'rows', 3, 'partial', 500 ),
);
foreach ( $alias_fault_cases as [ $point, $occurrence, $fault, $alias_http_status ] ) {
	$db                                        = author_sql_alias_db();
	$before                                    = $db->alias_rows;
	$db->alias_faults[ $point ][ $occurrence ] = $fault;
	$db->last_error                            = 'stale alias diagnostic must be cleared';
	$result                                    = author_sql_save( $db, $alias_payload );
	author_sql_assert( $result instanceof WP_Error && $alias_http_status === $result->get_error_data()['status'] && array() === $GLOBALS['author_sql_hooks'], 'Alias native/state fault refuses success and the post-save action: ' . $point . '/' . $fault );
	author_sql_assert( false === $db->suppressed && ( 503 === $alias_http_status ? 'rest_author_aliases_state_unavailable' : 'rest_author_aliases_save_unconfirmed' ) === $result->get_error_code() && ( 503 === $alias_http_status ? 'The author alias state could not be checked.' : 'The author alias save could not be confirmed.' ) === $result->get_error_message() && array( 'status' => $alias_http_status ) === $result->get_error_data(), 'Alias failures remain redacted and restore exact original suppression: ' . $point . '/' . $fault );
	$committed = ( 'commit' === $point && 'error' === $fault ) || ( 'rows' === $point && 3 === $occurrence );
	author_sql_assert( $committed ? $before !== $db->alias_rows : $before === $db->alias_rows, 'Proved rollback preserves exact prior alias rows and IDs; lost commit acknowledgement retains already committed effects: ' . $point . '/' . $fault );
	author_sql_assert( ( ( 'start' === $point && 'error' === $fault ) ? $db->in_transaction : ! $db->in_transaction ) && 'Ada Lovelace' === $db->postwrite_row->name && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Earlier primary effects survive a late alias failure without storage: ' . $point . '/' . $fault );
}

foreach ( array( false, true ) as $prior ) {
	$db               = author_sql_alias_db();
	$db->suppressed   = $prior;
	$db->alias_engine = 'MyISAM';
	$result           = author_sql_save( $db, $alias_payload );
	author_sql_assert( $result instanceof WP_Error && 503 === $result->get_error_data()['status'] && $prior === $db->suppressed && ! isset( $db->alias_calls['delete'] ), 'Actual nontransactional engine refuses before alias DML and restores suppression.' );
	$db                   = author_sql_alias_db();
	$db->alias_autocommit = 0;
	$result               = author_sql_save( $db, $alias_payload );
	author_sql_assert( $result instanceof WP_Error && ! isset( $db->alias_calls['delete'] ), 'Autocommit zero never admits an alias transaction.' );
}

foreach ( array( 'savepoint', 'delete', 'insert', 'release' ) as $point ) {
	foreach ( array( 'false', 'error', 'throw' ) as $borrow_fault ) {
		$db                            = author_sql_alias_db();
		$db->in_transaction            = true;
		$db->caller_witness            = 'pending';
		$before                        = $db->alias_rows;
		$db->alias_faults[ $point ][1] = $borrow_fault;
		$result                        = author_sql_save( $db, $alias_payload );
		author_sql_assert( $result instanceof WP_Error && $db->in_transaction && 'pending' === $db->caller_witness && array() === $GLOBALS['author_sql_hooks'], 'Borrowed alias failure leaves unrelated caller work active: ' . $point );
		author_sql_assert( ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Borrowed failure never commits or rolls back the whole transaction: ' . $point );
		author_sql_assert( 'release' === $point ? $before !== $db->alias_rows : $before === $db->alias_rows, 'Unconfirmed release does not blindly compensate; proven savepoint rollback restores original alias IDs: ' . $point );
	}
}

foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( 'false', 'error', 'throw' ) as $fault ) {
		$db                              = author_sql_alias_db();
		$db->in_transaction              = $borrowed;
		$db->alias_faults['insert'][2]   = 'false';
		$db->alias_faults['rollback'][1] = $fault;
		$result                          = author_sql_save( $db, $alias_payload );
		author_sql_assert( $result instanceof WP_Error && array() === $GLOBALS['author_sql_hooks'], 'Uncertain rollback remains finite and never becomes success under either owner.' );
		author_sql_assert( 1 === $db->alias_calls['rollback'], 'Uncertain rollback does not retry or attempt another compensation.' );
	}
}

foreach ( array( 'global', 'native', 'replay' ) as $fault ) {
	foreach ( array( 'delete', 'insert' ) as $point ) {
		$db                            = author_sql_alias_db();
		$before                        = $db->alias_rows;
		$db->alias_faults[ $point ][1] = $fault;
		$result                        = author_sql_save( $db, $alias_payload );
		author_sql_assert( $result instanceof WP_Error && array() === $GLOBALS['author_sql_hooks'] && ! isset( $db->alias_calls['rollback'] ), 'Replaced global/native ownership refuses success without blind rollback: ' . $point . '/' . $fault );
		if ( 'global' !== $fault ) {
			author_sql_assert( $before === $db->alias_rows, 'Replayed guarded DML cannot mutate a replacement native session.' );
		}
	}
}

$db                               = author_sql_alias_db();
$GLOBALS['author_sql_hook_throw'] = true;
$result                           = author_sql_save( $db, $alias_payload );
$GLOBALS['author_sql_hook_throw'] = false;
author_sql_assert( $result instanceof WP_Error && 'rest_author_save_unconfirmed' === $result->get_error_code() && false === $db->in_transaction && array( 'New alias', 'Second alias' ) === array_column( array_slice( $db->alias_rows, 1 ), 'alias_name' ), 'A throwing post-save hook returns finite uncertainty and retains the completed alias effects.' );


$db                                 = author_sql_alias_db();
$GLOBALS['author_sql_decode_probe'] = true;
$result                             = author_sql_save(
	$db,
	array(
		'author_id' => 42,
		'aliases'   => array( array( 'name' => 'Encoded probe' ) ),
	)
);
$GLOBALS['author_sql_decode_probe'] = false;
author_sql_assert( is_array( $result ) && 1 === $GLOBALS['author_sql_decode_calls'] && 'Decoded once' === $db->alias_rows[1]['alias_name'], 'Aliases sanitize the primary decoded context without decoding any admitted value a second time.' );

$db                                    = author_sql_alias_db();
$GLOBALS['author_sql_storage_replace'] = true;
$result                                = author_sql_save( $db, $alias_payload );
$GLOBALS['author_sql_storage_replace'] = false;
author_sql_assert( is_array( $result ) && $GLOBALS['wpdb'] === $db && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 1 === ( $db->alias_calls['delete'] ?? 0 ) && 1 === count( $GLOBALS['author_sql_hooks'] ), 'Metadata plus aliases never invokes the configured storage replacement callback and retains the captured handle.' );

$db                            = author_sql_photo_tail_db();
$db->alias_rows                = author_sql_alias_db()->alias_rows;
$db->alias_faults['insert'][1] = 'false';
$result                        = author_sql_save( $db, $tail_payload );
author_sql_assert( $result instanceof WP_Error && 1 === $db->photo_updates && 'Earlier photo-tail metadata' === $db->postwrite_row->name && $db->postwrite_row->photo_path !== $db->id_row->photo_path && array() === $GLOBALS['author_sql_hooks'], 'Proven late alias rollback retains earlier primary metadata and photo CAS effects without invoking the action.' );


foreach ( array( 'token_case', 'token_padding' ) as $fault ) {
	$db                            = author_sql_alias_db();
	$before                        = $db->alias_rows;
	$connection                    = $db->alias_connection;
	$db->alias_faults['delete'][1] = $fault;
	$result                        = author_sql_save( $db, $alias_payload );
	author_sql_assert( $result instanceof WP_Error && $before === $db->alias_rows && $connection === $db->alias_connection && $db->in_transaction && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Byte-exact guarded DELETE rejects same-session case/padding token drift without mutation or blind rollback.' );
}

$db                           = author_sql_alias_db();
$before                       = $db->alias_rows;
$db->alias_faults['start'][1] = 'pending_witness';
$result                       = author_sql_save( $db, $alias_payload );
author_sql_assert( $result instanceof WP_Error && $db->in_transaction && 'independently introduced pending work' === $db->caller_witness && $before === $db->alias_rows && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Unacknowledged START never establishes ownership or authorizes rollback of independently introduced pending work.' );

foreach ( array( 'name', 'type' ) as $alias_field ) {
	$db                                    = author_sql_photo_tail_db();
	$db->alias_rows                        = author_sql_alias_db()->alias_rows;
	$before                                = $db->alias_rows;
	$payload                               = $tail_payload;
	$payload['aliases']                    = array(
		array(
			'name' => 'Valid alias',
			'type' => 'pseudonym',
		),
	);
	$payload['aliases'][0][ $alias_field ] = 'Alias sanitizer fault';
	$result                                = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_author_aliases_save_unconfirmed' === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data() && 'The author alias save could not be confirmed.' === $result->get_error_message(), 'Alias-only sanitizer throw returns the finite redacted alias uncertainty.' );
	author_sql_assert( $before === $db->alias_rows && 1 === $db->photo_updates && 'Earlier photo-tail metadata' === $db->postwrite_row->name && ! isset( $db->alias_calls['delete'] ) && ! isset( $db->alias_calls['start'] ) && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Alias-only sanitizer failure retains earlier primary/photo effects and runs no alias scope, DML, action or compensation.' );
}

// One finite required-slug fault matrix spans create/update and first/later candidates.
$slug_fault_cases = array(
	array( 'prepare', 'false', false, false ),
	array( 'prepare', 'empty', true, false ),
	array( 'prepare', 'whitespace', false, false ),
	array( 'prepare', 'throw', false, true ),
	array( 'prepare', 'error', true, true ),
	array( 'prepare', 'malformed', false, false ),
	array( 'prepare', 'malformed_error', true, false ),
	array( 'prepare', 'global', false, false ),
	array( 'read', 'false', false, false ),
	array( 'read', 'false', true, true ),
	array( 'read', 'throw', false, true ),
	array( 'read', 'error', true, false ),
	array( 'read', 'malformed_error', false, false ),
	array( 'read', 'zero', true, false ),
	array( 'read', 'negative', false, false ),
	array( 'read', 'overflow', true, true ),
	array( 'read', 'bool', false, false ),
	array( 'read', 'array', true, false ),
	array( 'read', 'object', false, true ),
	array( 'read', 'noncanonical', true, false ),
	array( 'read', 'global', true, false ),
	array( 'restore', 'malformed', false, false ),
	array( 'restore', 'throw', true, true ),
	array( 'restore', 'error', false, true ),
	array( 'restore', 'malformed_error', true, false ),
	array( 'restore', 'global', false, false ),
);
foreach ( $slug_fault_cases as $index => [ $point, $fault, $exclude, $later ] ) {
	$db = new Author_SQL_Boundary_WPDB();
	if ( $exclude ) {
		$db->id_mode = 'present';
		$db->id_row  = author_sql_fixture();
	}
	$db->slug_values                             = $later ? array( 55, null ) : array( null );
	$db->slug_faults[ $point ][ $later ? 2 : 1 ] = $fault;
	$prior                                       = 0 !== $index % 2;
	$db->suppressed                              = $prior;
	$db->in_transaction                          = $prior;
	$db->caller_witness                          = 'unrelated pending custom-save work';
	$payload                                     = array(
		'name'     => 'Slug guard',
		'type'     => 'custom',
		'photo_id' => 61,
		'aliases'  => array( array( 'name' => 'Must not persist' ) ),
	);
	if ( $exclude ) {
		$payload['author_id'] = 42;
	}
	$result             = author_sql_save( $db, $payload );
	$lost_primary_owner = $exclude && 'global' === $fault;
	$expected_code      = $lost_primary_owner ? 'rest_network_author_transaction_failed' : 'rest_network_author_lookup_failed';
	$expected_message   = $lost_primary_owner ? 'The author identity transaction could not be checked.' : 'The author slug could not be checked.';
	author_sql_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $expected_message === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Required custom slug failure preserves its checked primary-scope lookup/owner 503: ' . $point . '/' . $fault );
	author_sql_assert( array() === $db->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $db->photo_reads && 0 === $db->photo_updates && array() === $GLOBALS['author_sql_hooks'], 'Required custom slug refusal precedes primary/photo/storage/alias/action effects: ' . $point . '/' . $fault );
	$expected_controls = ! $exclude ? array() : ( $prior ? $borrowed_primary_controls : array_merge( $borrowed_primary_controls, array( 'START TRANSACTION' ), $borrowed_primary_controls, array( 'ROLLBACK AND NO CHAIN NO RELEASE' ), $borrowed_primary_controls ) );
	author_sql_assert( $prior === $db->in_transaction && 'unrelated pending custom-save work' === $db->caller_witness && author_sql_photo_tail_controls( $db ) === $expected_controls, 'Custom slug refusal preserves caller work and closes only its new owned existing-row scope.' );
	if ( 'restore' !== $point || ! in_array( $fault, array( 'malformed', 'throw' ), true ) ) {
		author_sql_assert( $prior === $db->suppressed, 'Slug preparation/read failure restores the exact prior native suppression state.' );
	}
	author_sql_assert( ! in_array( false, $db->slug_suppression, true ), 'Slug preparation/read/restoration stay suppressed.' );
	if ( 'global' === $fault ) {
		author_sql_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes, 'Replacement global driver receives no slug operation or primary effect.' );
	}
}

foreach ( array( false, true ) as $exclude ) {
	$db = new Author_SQL_Boundary_WPDB();
	if ( $exclude ) {
		$db->id_mode = 'present';
		$db->id_row  = author_sql_fixture();
	}
	$db->slug_values               = array( PHP_INT_MAX, (string) PHP_INT_MAX, null );
	$db->slug_stale_on_suppression = true;
	$payload                       = array(
		'name' => 'Native slug proof',
		'type' => 'custom',
	);
	if ( $exclude ) {
		$payload['author_id'] = 42;
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert( is_array( $result ) && 'native-slug-proof-3' === $result['slug'] && 3 === $db->slug_calls['read'] && false === $db->suppressed, 'Canonical bounded native integer/decimal collisions preserve base/-2/-3 ordering and clean absence, with stale diagnostics cleared.' );
}

foreach ( array( false, true ) as $borrowed ) {
	$db                         = new Author_SQL_Boundary_WPDB();
	$db->in_transaction         = $borrowed;
	$db->caller_witness         = 'unrelated positive-identity caller work';
	$db->slug_faults['read'][1] = 'false';
	$result                     = author_sql_save(
		$db,
		array(
			'name'            => 'Network slug failure',
			'type'            => 'network',
			'network_user_id' => 17,
		)
	);
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code() && array() === $db->writes && $borrowed === $db->in_transaction && 'unrelated positive-identity caller work' === $db->caller_witness, 'Checked slug failure preserves existing positive-identity owned/borrowed rollback rules.' );
	author_sql_assert( $borrowed ? ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ) : in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Only the existing owned positive-identity transaction is rolled back on a required slug failure.' );
}

/**
 * Exercise one public required-read refusal and its effect/pending-work fence.
 *
 * @param Author_SQL_Boundary_WPDB $db Fixed native driver fault.
 * @param string                   $selector Initial selector kind.
 * @param string                   $label Bounded assertion label.
 * @return WP_Error Actual finite failure.
 */
function author_sql_initial_refusal( Author_SQL_Boundary_WPDB $db, string $selector, string $label ): WP_Error {
	$payload = array(
		'name'     => 'Initial read guard',
		'type'     => 'custom',
		'photo_id' => 61,
		'aliases'  => array( array( 'name' => 'Must not persist' ) ),
	);
	if ( 'id' === $selector ) {
		$payload['author_id'] = 42;
	} elseif ( 'slug' === $selector ) {
		$payload['slug'] = 'ada';
	}
	$active  = $db->in_transaction;
	$witness = $db->caller_witness;
	$result  = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code() && 'The author identity could not be checked.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Initial native read exposes only its fixed identity lookup503: ' . $label );
	author_sql_assert( array() === $db->writes && 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_userdata_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Initial refusal precedes primary/photo/storage/Network/alias/action effects: ' . $label );
	author_sql_assert( $active === $db->in_transaction && $witness === $db->caller_witness && array() === array_filter( $db->queries, static fn( string $query ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $query ) ), 'Initial refusal neither acquires/completes a transaction nor touches caller work: ' . $label );
	return $result;
}

$initial_faults = array(
	array( 'prepare', 'false', 'id' ),
	array( 'prepare', 'empty', 'slug' ),
	array( 'prepare', 'whitespace', 'name' ),
	array( 'prepare', 'malformed', 'id' ),
	array( 'prepare', 'error', 'slug' ),
	array( 'prepare', 'malformed_error', 'name' ),
	array( 'prepare', 'throw', 'id' ),
	array( 'prepare', 'global', 'slug' ),
	array( 'read', 'false', 'name' ),
	array( 'read', 'null', 'id' ),
	array( 'read', 'error', 'slug' ),
	array( 'read', 'malformed_error', 'name' ),
	array( 'read', 'throw', 'id' ),
	array( 'read', 'global', 'name' ),
	array( 'restore', 'malformed', 'name' ),
	array( 'restore', 'throw', 'id' ),
	array( 'restore', 'error', 'slug' ),
	array( 'restore', 'malformed_error', 'name' ),
	array( 'restore', 'global', 'id' ),
);
foreach ( $initial_faults as $index => [ $point, $fault, $selector ] ) {
	$db                                   = new Author_SQL_Boundary_WPDB();
	$db->primary_read_override            = true;
	$db->primary_read_result              = array( author_sql_fixture() );
	$db->primary_read_faults[ $point ][1] = $fault;
	$prior                                = 0 !== $index % 2;
	$db->suppressed                       = $prior;
	$db->in_transaction                   = $prior;
	$db->caller_witness                   = 'pending initial-selector caller work';
	author_sql_initial_refusal( $db, $selector, $point . '/' . $fault );
	author_sql_assert( ! in_array( false, $db->primary_read_suppression, true ), 'Initial prepare/read/restore remain private.' );
	if ( 'restore' !== $point || ! in_array( $fault, array( 'throw', 'malformed' ), true ) ) {
		author_sql_assert( $prior === $db->suppressed, 'Initial required-read failure restores exact prior suppression where restoration is knowable.' );
	}
	if ( 'global' === $fault ) {
		author_sql_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes, 'Replacement global receives no redirected selector read or mutation.' );
	}
}

$invalid_native_results = array(
	'non-list'              => array( 1 => author_sql_fixture() ),
	'array row'             => array( get_object_vars( author_sql_fixture() ) ),
	'scalar row'            => array( 'not a native row' ),
	'empty row'             => array( new stdClass() ),
	'too many rows'         => array( author_sql_fixture(), author_sql_fixture( 43 ), author_sql_fixture( 44 ) ),
	'ID mismatch'           => array( author_sql_fixture( 43 ) ),
	'duplicate name IDs'    => array( author_sql_fixture(), author_sql_fixture() ),
	'two slug rows'         => array( author_sql_fixture(), author_sql_fixture( 43 ) ),
	'two ID rows'           => array( author_sql_fixture(), author_sql_fixture( 43 ) ),
	'malformed second name' => array( author_sql_fixture(), (object) array( 'id' => 43 ) ),
);
$selectors              = array( 'id', 'slug', 'name' );
foreach ( $invalid_native_results as $label => $rows ) {
	$db                        = new Author_SQL_Boundary_WPDB();
	$db->primary_read_override = true;
	$db->primary_read_result   = $rows;
	$selector                  = match ( $label ) {
		'duplicate name IDs', 'too many rows', 'malformed second name' => 'name',
		'two slug rows' => 'slug',
		default => 'id',
	};
	author_sql_initial_refusal( $db, $selector, $label );
}

foreach ( array( 'id', 'slug', 'name', 'author_type', 'entity_type', 'is_structured', 'network_user_id' ) as $index => $field ) {
	$row = author_sql_fixture();
	unset( $row->{$field} );
	$db                        = new Author_SQL_Boundary_WPDB();
	$db->primary_read_override = true;
	$db->primary_read_result   = array( $row );
	author_sql_initial_refusal( $db, $selectors[ $index % 3 ], 'missing consumed field ' . $field );
}

$bad_fields = array(
	array( 'id', 0 ),
	array( 'id', -1 ),
	array( 'id', true ),
	array( 'id', '042' ),
	array( 'id', (string) PHP_INT_MAX . '0' ),
	array( 'slug', null ),
	array( 'name', false ),
	array( 'author_type', 0 ),
	array( 'entity_type', array() ),
	array( 'network_user_id', true ),
	array( 'network_user_id', -1 ),
	array( 'network_user_id', '00' ),
	array( 'network_user_id', (string) PHP_INT_MAX . '0' ),
	array( 'network_user_id', array() ),
	array( 'is_structured', null ),
	array( 'is_structured', true ),
	array( 'is_structured', '01' ),
	array( 'is_structured', '-0' ),
	array( 'is_structured', '+1' ),
	array( 'is_structured', (string) PHP_INT_MAX . '0' ),
	array( 'is_structured', (string) PHP_INT_MIN . '0' ),
	array( 'is_structured', 0.5 ),
);
foreach ( $bad_fields as $index => [ $field, $value ] ) {
	$row                       = author_sql_fixture();
	$row->{$field}             = $value;
	$db                        = new Author_SQL_Boundary_WPDB();
	$db->primary_read_override = true;
	$db->primary_read_result   = array( $row );
	author_sql_initial_refusal( $db, $selectors[ $index % 3 ], 'invalid consumed field ' . $field );
}


$subclass_row = new class() extends stdClass {};
foreach ( get_object_vars( author_sql_fixture() ) as $field => $value ) {
	$subclass_row->{$field} = $value;
}
$db                        = new Author_SQL_Boundary_WPDB();
$db->primary_read_override = true;
$db->primary_read_result   = array( $subclass_row );
author_sql_initial_refusal( $db, 'id', 'non-native stdClass subclass' );

$GLOBALS['author_sql_magic_calls'] = 0;
$magic_row                         = new class() {
	/**
	 * Observe an impermissible fallback without supplying native properties.
	 *
	 * @param string $name Requested field.
	 * @return mixed Synthetic fallback value.
	 */
	public function __get( string $name ): mixed {
		++$GLOBALS['author_sql_magic_calls'];
		return author_sql_fixture()->{$name};
	}
};
$db                                = new Author_SQL_Boundary_WPDB();
$db->primary_read_override         = true;
$db->primary_read_result           = array( $magic_row );
author_sql_initial_refusal( $db, 'id', 'magic object' );
author_sql_assert( 0 === $GLOBALS['author_sql_magic_calls'], 'Initial admission never reads magic fallback properties.' );

// Admission returns the original row and preserves every non-consumed/opaque byte.
$initial_read = new ReflectionMethod( Free_Library_Author_Service::class, 'read_primary_author' );
foreach ( array( null, 0, '0', 17, '17', PHP_INT_MAX, (string) PHP_INT_MAX ) as $index => $native_link ) {
	$db                   = new Author_SQL_Boundary_WPDB();
	$row                  = author_sql_fixture();
	$row->id              = 0 === $index % 2 ? 42 : '42';
	$row->name            = '';
	$row->slug            = 'StOrEd canonical slug';
	$row->author_type     = 'opaque-stored-type';
	$row->entity_type     = '';
	$row->network_user_id = $native_link;
	$row->is_structured   = 0 === $index % 2 ? PHP_INT_MIN : (string) PHP_INT_MIN;
	$row->bio             = null;
	$row->photo_path      = null;
	$row->og_photo_path   = null;
	$row->opaque_extra    = array(
		'bytes' => "opaque\0bytes",
		'empty' => '',
		'zero'  => '0',
	);
	unset( $row->photo_id, $row->photo_gdrive_id, $row->og_photo_id );
	$before                    = get_object_vars( $row );
	$db->primary_read_override = true;
	$db->primary_read_result   = array( $row );
	$db->primary_read_stale    = true;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the private real-service admission read to this exact finite native fixture.
	$GLOBALS['wpdb'] = $db;
	$result          = $initial_read->invoke( new Free_Library_Author_Service(), $db, $authors_table, 'id', 42 );
	author_sql_assert( $result === $row && get_object_vars( $result ) === $before && false === $db->suppressed, 'Initial admission preserves canonical/native IDs, nullable links/paths, signed flags and extra opaque fields without projection or normalization.' );
}

foreach ( array( 'id', 'slug', 'name' ) as $selector ) {
	$db                        = new Author_SQL_Boundary_WPDB();
	$db->primary_read_override = true;
	$row                       = author_sql_fixture();
	$row->slug                 = 'AdA stored slug';
	$row->name                 = 'ADA stored name';
	$db->primary_read_result   = array( $row );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise each exact native selector independently of later persistence.
	$GLOBALS['wpdb'] = $db;
	$value           = 'id' === $selector ? 42 : 'collation-equivalent selector';
	$result          = $initial_read->invoke( new Free_Library_Author_Service(), $db, $authors_table, $selector, $value );
	author_sql_assert( $result === $row && 'AdA stored slug' === $result->slug && 'ADA stored name' === $result->name, 'Slug/name admission retains database collation matches and exact stored canonical values.' );
}

foreach ( array( 2, 4 ) as $matches ) {
	$db            = new Author_SQL_Boundary_WPDB();
	$db->name_mode = 'present';
	for ( $index = 0; $index < $matches; ++$index ) {
		$db->name_rows[] = author_sql_fixture( 42 + $index );
	}
	$result = author_sql_save(
		$db,
		array(
			'name' => 'Ambiguous imported name',
			'type' => 'custom',
		)
	);
	author_sql_assert( is_array( $result ) && 701 === $result['id'] && 1 === $db->primary_read_calls['read'], 'Two or more database name matches remain bounded to two and retain intentional by-name creation.' );
}

foreach ( array( -2, '-2', PHP_INT_MIN, (string) PHP_INT_MIN, 2, '2', 0, '0' ) as $flag ) {
	$db                          = new Author_SQL_Boundary_WPDB();
	$db->id_mode                 = 'present';
	$db->id_row                  = author_sql_fixture();
	$db->id_row->is_structured   = $flag;
	$db->id_row->network_user_id = null;
	$db->id_row->bio             = null;
	$db->id_row->photo_path      = null;
	$db->id_row->og_photo_path   = null;
	$result                      = author_sql_save(
		$db,
		array(
			'author_id' => 42,
			'type'      => 'custom',
		)
	);
	author_sql_assert( is_array( $result ) && ( empty( $flag ) ? 0 : 1 ) === $db->writes[0][2]['is_structured'], 'Admitted bounded signed native flags preserve historical truth semantics with NULL link/photo metadata.' );
}

$db                       = new Author_SQL_Boundary_WPDB();
$db->id_mode              = 'present';
$db->id_row               = author_sql_fixture();
$db->id_row->name         = '';
$db->id_row->slug         = '';
$db->id_row->author_type  = 'opaque old type';
$db->id_row->entity_type  = 'opaque old entity';
$db->id_row->opaque_extra = "unchanged\0field";
$result                   = author_sql_save(
	$db,
	array(
		'author_id'   => 42,
		'name'        => 'Explicit correction',
		'type'        => 'custom',
		'entity_type' => 'person',
	)
);
author_sql_assert( is_array( $result ) && 'explicit-correction' === $result['slug'] && 'custom' === $db->postwrite_row->author_type && 'person' === $db->postwrite_row->entity_type && "unchanged\0field" === $db->postwrite_row->opaque_extra, 'Initial admission accepts empty/opaque stored strings and permits existing explicit business corrections.' );

/**
 * Build one ordinary/owned/borrowed call for the shared native DML mechanism.
 *
 * @param string $context Existing caller ownership kind.
 * @param bool   $create Whether this is the existing create branch.
 * @return array Exact driver and public payload.
 */
function author_sql_primary_context( string $context, bool $create ): array {
	$db                 = $create ? new Author_SQL_Boundary_WPDB() : author_sql_photo_tail_db();
	$network            = 'custom' !== $context;
	$db->in_transaction = 'owned' !== $context;
	$db->caller_witness = 'unrelated pending primary caller work';
	if ( ! $create ) {
		$db->id_row->author_type     = $network ? 'network' : 'custom';
		$db->id_row->network_user_id = $network ? 17 : 0;
	}
	$payload = array(
		'name'     => 'Earlier photo-tail metadata',
		'type'     => $network ? 'network' : 'custom',
		'photo_id' => 61,
		'aliases'  => array( array( 'name' => 'Must not persist' ) ),
	);
	if ( ! $create ) {
		$payload['author_id'] = 42;
	}
	if ( $network ) {
		$payload['network_user_id'] = 17;
	}
	return array( $db, $payload );
}

/**
 * Require finite DML refusal and preserve each caller's existing cleanup rule.
 *
 * @param Author_SQL_Boundary_WPDB $db Exact captured native driver.
 * @param array                    $payload Public author input.
 * @param string                   $context Existing transaction ownership kind.
 * @param string                   $label Finite native outcome label.
 * @return void
 */
function author_sql_primary_refusal( Author_SQL_Boundary_WPDB $db, array $payload, string $context, string $label ): void {
	$result     = author_sql_save( $db, $payload );
	$network    = 'custom' !== $context;
	$primary    = $network || isset( $payload['author_id'] );
	$lost_owner = 'owned' === $context && str_contains( $label, 'global' );
	if ( $lost_owner ) {
		author_sql_assert( $result instanceof WP_Error && 'rest_network_author_transaction_failed' === $result->get_error_code() && 'The author identity transaction could not be checked.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Lost global ownership cannot confirm an ordinary primary abort: ' . $label );
	} else {
		author_sql_assert( $result instanceof WP_Error && ( $primary ? 'rest_network_author_save_failed' : 'rest_author_save_failed' ) === $result->get_error_code() && ( $primary ? 'The canonical Library author could not be saved.' : 'The Library author save could not be confirmed.' ) === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data(), 'One native primary mechanism produces the exact finite caller failure: ' . $label );
	}
	author_sql_assert( 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && array() === $GLOBALS['author_sql_hooks'] && ! array_filter( $db->writes, static fn( array $row ): bool => 'wp_free_library_author_aliases' === $row[1] ), 'Uncertain primary acknowledgement cannot reach the storage/photo/alias/action tail: ' . $label );
	author_sql_assert( ( 'owned' !== $context ) === $db->in_transaction && 'unrelated pending primary caller work' === $db->caller_witness, 'Primary failure preserves existing caller ownership and pending work.' );
	author_sql_assert( 'owned' === $context ? in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ) : ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Only the existing owned identity cleanup rolls back primary uncertainty.' );
	author_sql_assert( ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ), 'Primary failure does not commit caller or owned work.' );
	if ( str_contains( $label, 'global' ) ) {
		author_sql_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes, 'Replacement global receives no cleanup, readback or completion.' );
	}
}

// One finite DML outcome matrix is distributed across both operations and callers.
$primary_outcomes = array(
	array( false, 'custom', 'ack_true' ),
	array( true, 'owned', 'ack_true' ),
	array( false, 'owned', 'ack_null' ),
	array( true, 'custom', 'ack_null' ),
	array( false, 'borrowed', 'ack_float' ),
	array( true, 'owned', 'ack_float' ),
	array( false, 'custom', 'ack_string' ),
	array( true, 'borrowed', 'ack_string' ),
	array( false, 'owned', 'ack_negative' ),
	array( true, 'custom', 'ack_negative' ),
	array( false, 'borrowed', 'ack_multiple' ),
	array( true, 'owned', 'ack_multiple' ),
	array( true, 'borrowed', 'ack_zero' ),
	array( false, 'owned', 'false' ),
	array( true, 'borrowed', 'throw' ),
	array( false, 'borrowed', 'error' ),
	array( true, 'owned', 'lost_ack' ),
	array( false, 'custom', 'malformed_error' ),
	array( true, 'borrowed', 'malformed_error' ),
	array( false, 'owned', 'global' ),
	array( true, 'custom', 'global' ),
	array( false, 'borrowed', 'restore_throw' ),
	array( true, 'owned', 'restore_malformed' ),
	array( false, 'custom', 'restore_error' ),
	array( true, 'owned', 'restore_global' ),
	array( true, 'borrowed', 'stale_id' ),
);
foreach ( $primary_outcomes as [ $create, $context, $primary_outcome ] ) {
	[ $db, $payload ]       = author_sql_primary_context( $context, $create );
	$db->primary_write_mode = $primary_outcome;
	author_sql_primary_refusal( $db, $payload, $context, $primary_outcome );
	author_sql_assert( ! in_array( false, $db->primary_write_suppression, true ) && array( '' ) === $db->primary_write_diagnostics, 'Primary native DML uses private fresh diagnostics and suppression.' );
}

$invalid_primary_ids = array( 0, -1, true, null, 1.5, '', '0', '00', '042', (string) PHP_INT_MAX . '0', array(), (object) array( 'id' => 701 ) );
foreach ( $invalid_primary_ids as $index => $invalid_id ) {
	$context               = array( 'custom', 'owned', 'borrowed' )[ $index % 3 ];
	[ $db, $payload ]      = author_sql_primary_context( $context, true );
	$db->primary_insert_id = $invalid_id;
	author_sql_primary_refusal( $db, $payload, $context, 'invalid insert identity' );
}

$primary_persist = new ReflectionMethod( Free_Library_Author_Service::class, 'persist_primary_author_row' );
foreach ( array( 701, '701', PHP_INT_MAX, (string) PHP_INT_MAX ) as $native_id ) {
	$db                    = new Author_SQL_Boundary_WPDB();
	$db->primary_insert_id = $native_id;
	$db->insert_id         = 999;
	$db->last_error        = 'stale diagnostic preceding primary DML';
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the exact real-service primary helper to its owned finite native driver.
	$GLOBALS['wpdb'] = $db;
	$result          = $primary_persist->invoke( new Free_Library_Author_Service(), $db, $authors_table, array( 'name' => 'Native insert identity' ), null );
	author_sql_assert( is_int( $result ) && (int) $native_id === $result && array( '' ) === $db->primary_write_diagnostics && array() === $db->queries && false === $db->suppressed, 'A fresh canonical bounded insert identity is acknowledged after stale ID/diagnostic clearing, without SELECT or control SQL.' );
}
foreach ( array( 0, -1 ) as $invalid_target ) {
	$db = new Author_SQL_Boundary_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Admit an exact invalid internal target without crossing another authority boundary.
	$GLOBALS['wpdb'] = $db;
	$result          = $primary_persist->invoke( new Free_Library_Author_Service(), $db, $authors_table, array( 'name' => 'Must not create' ), $invalid_target );
	author_sql_assert( $result instanceof WP_Error && array() === $db->writes && array() === $db->queries, 'A nonpositive existing target is refused rather than reinterpreted as creation.' );
}

foreach ( array( 'custom', 'owned', 'borrowed' ) as $context ) {
	$db                     = new Author_SQL_Boundary_WPDB();
	$db->id_mode            = 'present';
	$db->id_row             = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'custom' === $context ? 'custom' : 'network', 'custom' === $context ? 0 : 17 );
	$db->primary_write_mode = 'noop';
	$db->in_transaction     = 'owned' !== $context;
	$result                 = author_sql_save( $db, array( 'author_id' => 42 ) );
	author_sql_assert(
		array(
			'id'   => 42,
			'slug' => 'ada',
		) === $result && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array( 'owned' !== $context ) === $GLOBALS['author_sql_action_in_transaction'] && 1 === count( $GLOBALS['author_sql_hooks'] ) && ( 'owned' !== $context ) === $db->in_transaction,
		'Exact native zero-row UPDATE remains successful under ordinary/owned/borrowed callers.'
	);
}

$postwrite_faults = array(
	array( 'prepare', 'false', 'owned' ),
	array( 'read', 'throw', 'borrowed' ),
	array( 'read', 'global', 'owned' ),
	array( 'restore', 'malformed_error', 'borrowed' ),
);
foreach ( $postwrite_faults as [ $point, $fault, $context ] ) {
	[ $db, $payload ]                     = author_sql_primary_context( $context, false );
	$db->primary_read_faults[ $point ][3] = $fault;
	$result                               = author_sql_save( $db, $payload );
	$lost_owner                           = 'owned' === $context && ( $GLOBALS['wpdb'] ?? null ) !== $db;
	author_sql_assert( $result instanceof WP_Error && ( $lost_owner ? 'rest_network_author_transaction_failed' : 'rest_network_author_lookup_failed' ) === $result->get_error_code() && ( $lost_owner ? 'The author identity transaction could not be checked.' : 'The canonical Library author could not be read back.' ) === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Postwrite locked reader failures retain readback503 only when owned cleanup is confirmed.' );
	author_sql_assert( ( 'borrowed' === $context ) === $db->in_transaction && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Captured-driver readback failure retains existing cleanup ownership and tail fence.' );
	if ( 'global' === $fault ) {
		author_sql_assert( array() === $GLOBALS['wpdb']->queries, 'Postwrite readback replacement receives no original cleanup.' );
	}
}
foreach ( array( array(), array( author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 ), author_sql_fixture( 43, 'ada', 'Ada Lovelace', 'network', 17 ) ), array( (object) array( 'id' => 42 ) ) ) as $native_rows ) {
	[ $db, $payload ]            = author_sql_primary_context( 'owned', false );
	$db->postwrite_read_override = true;
	$db->postwrite_read_result   = $native_rows;
	$result                      = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code() && 'The canonical Library author could not be read back.' === $result->get_error_message() && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Missing/multiple/malformed locked rows never acknowledge a canonical readback.' );
}
[ $db, $payload ]            = author_sql_primary_context( 'owned', false );
$db->postwrite_read_override = true;
$db->postwrite_read_result   = array( author_sql_fixture( 43, 'earlier-photo-tail-metadata', 'Earlier photo-tail metadata', 'network', 17 ) );
$result                      = author_sql_save( $db, $payload );
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_identity_conflict' === $result->get_error_code() && 409 === $result->get_error_data()['status'], 'A valid locked row with a different identity reaches the retained business conflict409.' );

[ $db, $payload ]                        = author_sql_primary_context( 'owned', false );
$db->primary_control_faults['commit'][1] = 'global';
$result                                  = author_sql_save( $db, $payload );
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_commit_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && ! $db->in_transaction && 1 === ( $db->primary_control_calls['rollback'] ?? 0 ) && array() === $GLOBALS['wpdb']->queries && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Global replacement after commit fences the tail and attempts cleanup once only on the captured original without a recovery claim.' );


$db                    = new Author_SQL_Boundary_WPDB();
$db->id_mode           = 'present';
$db->id_row            = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$db->locked_id_row     = clone $db->id_row;
$db->locked_id_row->id = '042';
$result                = author_sql_save(
	$db,
	array(
		'author_id'       => 42,
		'type'            => 'network',
		'network_user_id' => 17,
	)
);
author_sql_assert( $result instanceof WP_Error && 'rest_network_author_lookup_failed' === $result->get_error_code() && 'The author identity could not be checked.' === $result->get_error_message() && array() === $db->writes && ! $db->in_transaction && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'A noncanonical existing locked target is refused by required locked-row admission without becoming an insert.' );

/**
 * Require one finite identity refusal without reaching primary or later effects.
 *
 * @param Author_SQL_Boundary_WPDB $db Captured driver.
 * @param array                    $payload Existing public save fields.
 * @param string                   $context Existing owned or borrowed context.
 * @param string                   $message Fixed operation-specific error.
 * @param string                   $label Selected finite fault.
 * @return void
 */
function author_sql_identity_refusal( Author_SQL_Boundary_WPDB $db, array $payload, string $context, string $message, string $label ): void {
	$result     = author_sql_save( $db, $payload );
	$lost_owner = 'owned' === $context && ( $GLOBALS['wpdb'] ?? null ) !== $db;
	author_sql_assert( $result instanceof WP_Error && ( $lost_owner ? 'rest_network_author_transaction_failed' : 'rest_network_author_lookup_failed' ) === $result->get_error_code() && ( $lost_owner ? 'The author identity transaction could not be checked.' : $message ) === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Required identity read retains its finite error only when owned cleanup is confirmed: ' . $label );
	author_sql_assert( array() === $db->writes && 0 === $db->photo_reads && 0 === $db->photo_updates && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && array() === $GLOBALS['author_sql_hooks'], 'Required identity refusal precedes all primary/storage/photo/alias/action effects: ' . $label );
	author_sql_assert( ( 'borrowed' === $context ) === $db->in_transaction && 'unrelated pending primary caller work' === $db->caller_witness && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ) && ( 'owned' === $context ) === in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Required read failure retains existing cleanup ownership and caller witness: ' . $label );
	if ( str_contains( $label, 'global' ) ) {
		author_sql_assert( $GLOBALS['wpdb'] !== $db && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes, 'Replacement driver receives no original cleanup or further work.' );
	}
}

// Reuse the native fault mechanism across both finite scalar identity selectors.
$identity_faults = array(
	array( 'user', 'prepare', 'false', 'owned' ),
	array( 'duplicate', 'prepare', 'whitespace', 'borrowed' ),
	array( 'user', 'prepare', 'malformed', 'borrowed' ),
	array( 'duplicate', 'prepare', 'throw', 'owned' ),
	array( 'user', 'read', 'false', 'owned' ),
	array( 'duplicate', 'read', 'throw', 'borrowed' ),
	array( 'user', 'read', 'error', 'borrowed' ),
	array( 'duplicate', 'read', 'malformed_error', 'owned' ),
	array( 'user', 'prepare', 'global', 'owned' ),
	array( 'duplicate', 'read', 'global', 'borrowed' ),
	array( 'user', 'restore', 'malformed', 'borrowed' ),
	array( 'duplicate', 'restore', 'throw', 'owned' ),
	array( 'user', 'restore', 'error', 'owned' ),
	array( 'duplicate', 'restore', 'malformed_error', 'borrowed' ),
	array( 'user', 'restore', 'global', 'owned' ),
);
foreach ( $identity_faults as [ $kind, $operation, $fault, $context ] ) {
	[ $db, $payload ]                                       = author_sql_primary_context( $context, false );
	$db->primary_read_faults[ $kind . '_' . $operation ][1] = $fault;
	$message = 'user' === $kind ? 'The Network user could not be locked.' : 'The Network author identity could not be checked.';
	author_sql_identity_refusal( $db, $payload, $context, $message, $kind . ':' . $operation . ':' . $fault );
	author_sql_assert( ! in_array( false, $db->primary_read_suppression, true ) && ( 'restore' === $operation || false === $db->suppressed ), 'Scalar operations use private diagnostics; successful restoration returns the original boolean state while failed restoration is refused.' );
}

$invalid_identity_values = array( true, false, 0, -1, 17.0, '', '0', '00', '017', '-1', (string) PHP_INT_MAX . '0', array(), (object) array( 'ID' => 17 ) );
foreach ( $invalid_identity_values as $index => $native_id ) {
	$kind                              = 0 === $index % 2 ? 'user' : 'duplicate';
	$context                           = 0 === $index % 3 ? 'borrowed' : 'owned';
	[ $db, $payload ]                  = author_sql_primary_context( $context, false );
	$db->identity_read_values[ $kind ] = $native_id;
	$message                           = 'user' === $kind ? 'The Network user could not be locked.' : 'The Network author identity could not be checked.';
	author_sql_identity_refusal( $db, $payload, $context, $message, 'invalid native scalar ' . $index );
}

$locked_identity_read = new ReflectionMethod( Free_Library_Author_Service::class, 'read_locked_identity_id' );
foreach ( array( array( 'user', 17 ), array( 'user', '17' ), array( 'duplicate', PHP_INT_MAX ), array( 'duplicate', (string) PHP_INT_MAX ), array( 'duplicate', null ) ) as [ $kind, $native_id ] ) {
	$db                                = new Author_SQL_Boundary_WPDB();
	$db->identity_read_values[ $kind ] = $native_id;
	// Bind through the existing fixture entry point before invoking its real private reader.
	author_sql_save( $db, array( 'slug' => 'missing' ) );
	$db->queries = array();
	$result      = $locked_identity_read->invoke( new Free_Library_Author_Service(), $db, 'user' === $kind ? 'wp_users' : $authors_table, $kind, 17, 42 );
	author_sql_assert( ( null === $native_id ? null : (int) $native_id ) === $result && 1 === count( $db->queries ) && false === $db->suppressed, 'Canonical positive native scalar or clean NULL is admitted once without retry or transaction effects.' );
}
foreach ( array( null, 18 ) as $native_id ) {
	[ $db, $payload ]                 = author_sql_primary_context( 'owned', false );
	$db->identity_read_values['user'] = $native_id;
	$result                           = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_invalid_network_author' === $result->get_error_code() && 'A valid Network user is required for a Network author.' === $result->get_error_message() && array( 'status' => 400 ) === $result->get_error_data() && array() === $db->writes && ! $db->in_transaction, 'Clean user absence or a different valid user retains invalid-user400 and owned cleanup.' );
}
[ $db, $payload ]                      = author_sql_primary_context( 'borrowed', false );
$db->identity_read_values['duplicate'] = '73';
$result                                = author_sql_save( $db, $payload );
author_sql_assert(
	$result instanceof WP_Error && 'rest_duplicate_network_author' === $result->get_error_code() && array(
		'status'    => 409,
		'author_id' => 73,
	) === $result->get_error_data() && array() === $db->writes && $db->in_transaction,
	'A canonical duplicate scalar retains its exact conflicting identity metadata and borrowed scope.'
);

// Feed consumed-row and native-shape failures through the same locked row-list reader.
$locked_bad_id                    = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$locked_bad_id->id                = '042';
$locked_bad_link                  = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$locked_bad_link->network_user_id = false;
$locked_missing_name              = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
unset( $locked_missing_name->name );
$locked_bad_flag                = author_sql_fixture( 42, 'ada', 'Ada Lovelace', 'network', 17 );
$locked_bad_flag->is_structured = '01';
$locked_native_failures         = array( false, null, (object) array(), array( 1 => author_sql_fixture() ), array( author_sql_fixture(), author_sql_fixture(), author_sql_fixture() ), array( $locked_bad_id ), array( $locked_bad_link ), array( $locked_missing_name ), array( $locked_bad_flag ) );
foreach ( $locked_native_failures as $index => $native_rows ) {
	$context                  = 0 === $index % 2 ? 'owned' : 'borrowed';
	[ $db, $payload ]         = author_sql_primary_context( $context, false );
	$db->locked_read_override = true;
	$db->locked_read_result   = $native_rows;
	if ( 1 === $index % 3 ) {
		unset( $payload['author_id'] );
		$payload['slug'] = $db->id_row->slug;
		$db->slug_mode   = 'present';
		$db->slug_row    = $db->id_row;
	} elseif ( 2 === $index % 3 ) {
		unset( $payload['author_id'] );
		$payload['name'] = $db->id_row->name;
		$db->name_mode   = 'present';
		$db->name_rows   = array( $db->id_row );
	}
	author_sql_identity_refusal( $db, $payload, $context, 'The author identity could not be checked.', 'invalid locked rows ' . $index );
}
foreach ( array(
	'prepare' => 'global',
	'read'    => 'throw',
	'restore' => 'malformed_error',
) as $operation => $fault ) {
	[ $db, $payload ]                         = author_sql_primary_context( 'owned', false );
	$db->primary_read_faults[ $operation ][2] = $fault;
	author_sql_identity_refusal( $db, $payload, 'owned', 'The author identity could not be checked.', 'locked:' . $fault );
}
foreach ( array( 'id', 'slug', 'name' ) as $selector ) {
	[ $db, $payload ]         = author_sql_primary_context( 'owned', false );
	$db->locked_read_override = true;
	$db->locked_read_result   = array( $db->id_row, author_sql_fixture( 43, 'ada-second', 'Second identity', 'network', 17 ) );
	if ( 'id' !== $selector ) {
		unset( $payload['author_id'] );
		if ( 'slug' === $selector ) {
			$payload['slug'] = $db->id_row->slug;
			$db->slug_mode   = 'present';
			$db->slug_row    = $db->id_row;
		} else {
			$payload['name'] = $db->id_row->name;
			$db->name_mode   = 'present';
			$db->name_rows   = array( $db->id_row );
		}
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_identity_conflict' === $result->get_error_code() && 'Multiple authors match this identity and require explicit repair.' === $result->get_error_message() && array( 'status' => 409 ) === $result->get_error_data() && array() === $db->writes && ! $db->in_transaction && 0 === $GLOBALS['author_sql_storage_setup_calls'], 'Two valid locked rows reach the existing multiple-identity409 for each selector, never initial-name creation.' );
}

// Replace the global through the actual one-shot user lookup after initial read.
$native_fault = new ReflectionMethod( Author_SQL_Boundary_WPDB::class, 'primary_read_fault' );
foreach ( array( array( 'network_user_id' => 17 ), array( 'user_email' => '17' ) ) as $identity_input ) {
	[ $db, $payload ] = author_sql_primary_context( 'owned', false );
	unset( $payload['network_user_id'] );
	$payload                                   = array_merge( $payload, $identity_input );
	$db->primary_read_faults['lookup_hook'][1] = 'global';
	$GLOBALS['author_sql_user_lookup_hook']    = static function () use ( $native_fault, $db ): void {
		$native_fault->invoke( $db, 'lookup_hook' );
	};
	$result                                    = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_transaction_failed' === $result->get_error_code() && 'The author identity transaction could not be checked.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'One-shot actual user lookup replacement reaches the exact pre-begin failure.' );
	author_sql_assert( 1 === count( $db->queries ) && array() === $db->writes && ! $db->in_transaction && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'], 'After pre-begin replacement neither driver receives a probe, START, cleanup or further effect.' );
}
foreach ( array( 'owned', 'borrowed' ) as $context ) {
	[ $db, $payload ] = author_sql_primary_context( $context, false );
	if ( 'owned' === $context ) {
		$db->primary_read_faults['begin'][1] = 'global';
	} else {
		$db->primary_control_faults['state'][1] = 'global';
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert( $result instanceof WP_Error && 'rest_network_author_transaction_failed' === $result->get_error_code() && 'The author identity transaction could not be checked.' === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Replacement at the existing begin/join boundary reaches its exact post-begin failure.' );
	author_sql_assert( ( 'borrowed' === $context ) === $db->in_transaction && array() === $db->writes && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes && 0 === $GLOBALS['author_sql_storage_setup_calls'] && array() === $GLOBALS['author_sql_hooks'] && ! isset( $db->primary_read_calls['user_prepare'] ), 'Post-begin replacement uses only captured-original existing cleanup before any user lock.' );
}


/**
 * Check the common public-save fence after a failed primary native control.
 *
 * @param Author_SQL_Boundary_WPDB $db Captured original database.
 * @param string                   $label Finite fault label.
 * @return void
 */
function author_sql_control_fence( Author_SQL_Boundary_WPDB $db, string $label ): void {
	author_sql_assert( 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_drive_instance_calls'] && 0 === $db->photo_reads && 0 === $db->photo_updates && array() === $GLOBALS['author_sql_hooks'] && ! array_filter( $db->writes, static fn( array $row ): bool => 'wp_free_library_author_aliases' === $row[1] ), 'Failed primary control fences every storage/photo/alias/action tail: ' . $label );
	foreach ( array( 'start', 'commit', 'rollback' ) as $point ) {
		author_sql_assert( ( $db->primary_control_calls[ $point ] ?? 0 ) <= 1, 'Primary whole-transaction controls are attempted once at most: ' . $label . '/' . $point );
	}
	author_sql_assert( ! in_array( false, $db->primary_control_suppression, true ), 'Primary control diagnostics and passive probes stay suppressed: ' . $label );
	if ( ( $GLOBALS['wpdb'] ?? null ) !== $db ) {
		author_sql_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->writes, 'Replacement database receives no controls, cleanup or later work: ' . $label );
	}
}

// One shared native-value matrix serves START, COMMIT and owned conflict cleanup.
$control_faults = array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_null', 'ack_string', 'ack_float', 'ack_array', 'ack_negative', 'ack_multiple', 'lost_ack', 'mismatch', 'global' );
$control_cases  = array();
foreach ( array( 'start', 'commit', 'rollback' ) as $point ) {
	foreach ( $control_faults as $fault ) {
		$control_cases[] = array( $point, $point, 1, $fault );
	}
	foreach ( array( 'throw', 'error', 'malformed_error', 'ack_null', 'global' ) as $fault ) {
		$control_cases[] = array( $point, $point . '_restore', 1, $fault );
	}
}
foreach ( array(
	array( 'start', 1, 'unknown' ),
	array( 'start', 1, 'throw' ),
	array( 'start', 1, 'error' ),
	array( 'start', 1, 'malformed_error' ),
	array( 'start', 1, 'global' ),
	array( 'start', 2, 'idle' ),
	array( 'start', 2, 'unknown' ),
	array( 'start', 2, 'global' ),
	array( 'commit', 3, 'idle' ),
	array( 'commit', 3, 'unknown' ),
	array( 'commit', 3, 'global' ),
	array( 'commit', 4, 'active' ),
	array( 'commit', 4, 'unknown' ),
	array( 'commit', 4, 'global' ),
	array( 'rollback', 3, 'active' ),
	array( 'rollback', 3, 'unknown' ),
	array( 'rollback', 3, 'global' ),
) as [ $scope, $occurrence, $fault ] ) {
	$control_cases[] = array( $scope, 'state', $occurrence, $fault );
}
foreach ( $control_cases as $index => [ $scope, $point, $occurrence, $fault ] ) {
	[ $db, $payload ] = author_sql_primary_context( 'owned', 0 === $index % 2 );
	$prior            = 0 === $index % 2;
	$db->suppressed   = $prior;
	$db->last_error   = 'stale primary-control diagnostic';
	$db->primary_control_faults[ $point ][ $occurrence ] = $fault;
	if ( 'rollback' === $scope ) {
		$db->duplicate_mode = 'present';
		$db->duplicate_id   = 55;
	}
	$result  = author_sql_save( $db, $payload );
	$label   = $scope . '/' . $point . '/' . $occurrence . '/' . $fault;
	$code    = 'commit' === $scope ? 'rest_network_author_commit_failed' : 'rest_network_author_transaction_failed';
	$message = 'commit' === $scope
		? 'The canonical Library author transaction could not be committed.'
		: ( 'start' === $scope && ! ( 'state' === $point && 1 === $occurrence ) && ( $GLOBALS['wpdb'] ?? null ) === $db ? 'The author identity transaction could not be started.' : 'The author identity transaction could not be checked.' );
	author_sql_assert( $result instanceof WP_Error && $code === $result->get_error_code() && $message === $result->get_error_message() && array( 'status' => 503 ) === $result->get_error_data(), 'Primary control uncertainty returns only the exact fixed503 without prior conflict metadata: ' . $label );
	author_sql_control_fence( $db, $label );
	$before_start = 'start' === $scope && 'state' === $point && 1 === $occurrence;
	author_sql_assert( ( $before_start ? 0 : 1 ) === ( $db->primary_control_calls['rollback'] ?? 0 ), 'Only initial unknown state refuses without cleanup; every attempted owned scope receives one bounded original rollback: ' . $label );
	author_sql_assert( 'commit' === $scope ? 1 === count( $db->writes ) : array() === $db->writes, 'Failed admission/conflict has no primary writes; uncertain completion may follow an actual primary write: ' . $label );
	if ( 'commit' === $scope && 'state' === $point && 3 === $occurrence ) {
		author_sql_assert( ! isset( $db->primary_control_calls['commit'] ), 'Inactive/unknown/lost-owner precommit state refuses before COMMIT.' );
	}
	if ( 'rollback' === $scope && 'rollback' === $point && in_array( $fault, array( 'false', 'throw', 'mismatch' ), true ) ) {
		author_sql_assert( $db->in_transaction && 'unrelated pending primary caller work' === $db->caller_witness, 'Refused owned cleanup returns503 while the original transaction remains observable; no recovery is claimed.' );
	}
	if ( ! str_ends_with( $point, '_restore' ) || ! in_array( $fault, array( 'throw', 'ack_null' ), true ) ) {
		author_sql_assert( $prior === $db->suppressed, 'Admitted suppression mode is restored exactly after primary control uncertainty: ' . $label );
	}
}

foreach ( array( 0, 1 ) as $native_ack ) {
	[ $db, $payload ] = author_sql_primary_context( 'owned', true );
	unset( $payload['photo_id'], $payload['aliases'] );
	if ( 1 === $native_ack ) {
		$db->primary_control_faults['start'][1]  = 'ack_one';
		$db->primary_control_faults['commit'][1] = 'ack_one';
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert( is_array( $result ) && 701 === $result['id'] && ! $db->in_transaction && 1 === ( $db->primary_control_calls['start'] ?? 0 ) && 1 === ( $db->primary_control_calls['commit'] ?? 0 ) && ! isset( $db->primary_control_calls['rollback'] ) && 1 === count( $GLOBALS['author_sql_hooks'] ), 'Exact native integer0/1 plus correct observed poststate admits one owned primary transaction.' );
	[ $db, $payload ]   = author_sql_primary_context( 'owned', false );
	$db->duplicate_mode = 'present';
	$db->duplicate_id   = 55;
	if ( 1 === $native_ack ) {
		$db->primary_control_faults['rollback'][1] = 'ack_one';
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert(
		$result instanceof WP_Error && 'rest_duplicate_network_author' === $result->get_error_code() && array(
			'status'    => 409,
			'author_id' => 55,
		) === $result->get_error_data() && ! $db->in_transaction && 1 === $db->primary_control_calls['rollback'],
		'Confirmed owned integer0/1 rollback preserves the original finite conflict and metadata.'
	);
}

foreach ( $control_faults as $fault ) {
	[ $db, $payload ]   = author_sql_primary_context( 'borrowed', false );
	$db->duplicate_mode = 'present';
	$db->duplicate_id   = 55;
	foreach ( array( 'start', 'commit', 'rollback' ) as $point ) {
		$db->primary_control_faults[ $point ][1] = $fault;
	}
	$result = author_sql_save( $db, $payload );
	author_sql_assert(
		$result instanceof WP_Error && 'rest_duplicate_network_author' === $result->get_error_code() && array(
			'status'    => 409,
			'author_id' => 55,
		) === $result->get_error_data() && $db->in_transaction && 'unrelated pending primary caller work' === $db->caller_witness,
		'Borrowed conflict retains its original error and unrelated caller work under every unused control fault.'
	);
	author_sql_assert( ! isset( $db->primary_control_calls['start'], $db->primary_control_calls['commit'], $db->primary_control_calls['rollback'] ) && array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK)/', $sql ) ), 'Borrowed scope never starts, commits or rolls back whole caller work.' );
	author_sql_control_fence( $db, 'borrowed/' . $fault );
}

$translation_abort = new ReflectionMethod( Free_Library_Author_Service::class, 'identity_abort' );
foreach ( array( false, true ) as $refuse_cleanup ) {
	$db                 = new Author_SQL_Boundary_WPDB();
	$db->in_transaction = true;
	author_sql_bind_database( $db );
	if ( $refuse_cleanup ) {
		$db->primary_control_faults['rollback'][1] = 'false';
	}
	$translation_events                         = array();
	$GLOBALS['author_sql_translation_observer'] = static function ( $text, $domain ) use ( &$translation_events, $db ): string {
		$translation_events[] = array( $text, $domain, $db->in_transaction, $db->primary_control_calls['rollback'] ?? 0 );
		return 'translated:' . $text;
	};
	$original_message_evaluated                 = false;
	$deferred_message                           = static function () use ( &$original_message_evaluated ): string {
		$original_message_evaluated = true;
		return __( 'Synthetic selected author failure.', 'free-library' );
	};
	$db->primary_phase                          = true;
	try {
		$result = $translation_abort->invoke( new Free_Library_Author_Service(), $db, true, 'synthetic_original', $deferred_message, 409 );
	} finally {
		$db->primary_phase = false;
	}
	author_sql_assert(
		$result instanceof WP_Error && ( ! $refuse_cleanup === $original_message_evaluated )
		&& ( $refuse_cleanup ? 'rest_network_author_transaction_failed' : 'synthetic_original' ) === $result->get_error_code()
		&& ( $refuse_cleanup ? 503 : 409 ) === $result->get_error_data()['status'],
		'Cleanup selects the final failure before evaluating its deferred translation.'
	);
	author_sql_assert(
		array(
			array(
				$refuse_cleanup ? 'The author identity transaction could not be checked.' : 'Synthetic selected author failure.',
				'free-library',
				$refuse_cleanup,
				1,
			),
		) === $translation_events
		&& 'translated:' . $translation_events[0][0] === $result->get_error_message()
		&& array() === $db->unexpected_queries,
		'Only the selected message is translated once, after the one owned rollback attempt.'
	);
	unset( $GLOBALS['author_sql_translation_observer'] );
}
$db                 = new Author_SQL_Boundary_WPDB();
$db->in_transaction = true;
author_sql_bind_database( $db );

$translation_events                         = array();
$GLOBALS['author_sql_translation_observer'] = static function ( $text, $domain ) use ( &$translation_events ): string {
	$translation_events[] = array( $text, $domain );
	return 'translated:' . $text;
};
$forwarded_message                          = __( 'Synthetic forwarded author failure.', 'free-library' );
$result                                     = $translation_abort->invoke( new Free_Library_Author_Service(), $db, false, 'synthetic_forwarded', $forwarded_message, 400, array( 'retained' => true ) );
author_sql_assert(
	$result instanceof WP_Error && $forwarded_message === $result->get_error_message()
	&& array( array( 'Synthetic forwarded author failure.', 'free-library' ) ) === $translation_events
	&& array(
		'status'   => 400,
		'retained' => true,
	) === $result->get_error_data()
	&& $db->in_transaction && array() === $db->queries,
	'An already localized failure retains its message and caller work without a second translation.'
);
unset( $GLOBALS['author_sql_translation_observer'] );

/**
 * Invoke the finite command without any primary-author or storage operation.
 *
 * @param Author_SQL_Boundary_WPDB $database Original synthetic native owner.
 * @param mixed                    $id Exact expected identity.
 * @param mixed                    $slug Exact current slug.
 * @param mixed                    $alias Single raw alias record.
 * @return mixed Actual public service result.
 */
function author_sql_append( Author_SQL_Boundary_WPDB $database, $id = 42, $slug = 'ada', $alias = array( 'name' => 'Added alias' ) ) {
	author_sql_bind_database( $database );
	$GLOBALS['author_sql_hooks']               = array();
	$GLOBALS['author_sql_storage_setup_calls'] = 0;
	$GLOBALS['author_sql_attachment_calls']    = 0;
	$GLOBALS['author_sql_userdata_calls']      = 0;
	return ( new Free_Library_Author_Service() )->append_author_alias( $id, $slug, $alias );
}

$db               = author_sql_alias_db();
$db->alias_rows[] = array(
	'id'         => 14,
	'author_id'  => 42,
	'alias_name' => '',
	'type'       => '',
);
$db->alias_rows[] = array(
	'id'         => 15,
	'author_id'  => 42,
	'alias_name' => 'Old alias',
	'type'       => 'second opaque',
);
$before           = $db->alias_rows;
$author_before    = clone $db->id_row;
$result           = author_sql_append( $db, '42', 'ada', array( 'name' => ' Added alias ' ) );
author_sql_assert(
	array(
		'id'      => 42,
		'slug'    => 'ada',
		'alias'   => array(
			'name' => 'Added alias',
			'type' => 'pseudonym',
		),
		'created' => true,
	) === $result,
	'Finite append returns its normalized exact identity and defaulted type.'
);
author_sql_assert( array_slice( $db->alias_rows, 0, count( $before ) ) === $before && count( $db->alias_rows ) === count( $before ) + 1 && 901 === $db->alias_rows[ count( $before ) ]['id'], 'Append preserves every old alias ID, blank/duplicate/opaque value, ownership and order.' );
author_sql_assert( get_object_vars( $author_before ) === get_object_vars( $db->id_row ) && null === $db->postwrite_row && 1 === count( $db->writes ) && 'insert' === $db->writes[0][0] && ! isset( $db->alias_calls['delete'] ) && ! $db->in_transaction, 'Finite append changes no primary author, date or unrelated relationship and commits exactly one insert.' );
author_sql_assert( array( array( 'free_library_author_updated', array( 42 ) ) ) === $GLOBALS['author_sql_hooks'] && 0 === $GLOBALS['author_sql_storage_setup_calls'] && 0 === $GLOBALS['author_sql_attachment_calls'] && 0 === $GLOBALS['author_sql_userdata_calls'], 'Only a real append invokes its existing updated action, without storage, photo or identity effects.' );

foreach ( array( 'opaque stored type', '' ) as $stored_type ) {
	$db                        = author_sql_alias_db();
	$db->alias_rows[0]['type'] = $stored_type;
	$before                    = $db->alias_rows;
	$result                    = author_sql_append(
		$db,
		42,
		'ada',
		array(
			'name' => ' Old alias ',
			'type' => 'client replacement',
		)
	);
	author_sql_assert(
		array(
			'id'      => 42,
			'slug'    => 'ada',
			'alias'   => array(
				'name' => 'Old alias',
				'type' => $stored_type,
			),
			'created' => false,
		) === $result && $before === $db->alias_rows,
		'Exact-name idempotence retains the actual opaque or empty stored type.'
	);
	author_sql_assert( array() === $db->writes && ! isset( $db->alias_calls['insert'] ) && ! isset( $db->alias_calls['delete'] ) && array() === $GLOBALS['author_sql_hooks'] && ! $db->in_transaction, 'Idempotent append uses no alias DML or author action.' );
}
$db     = author_sql_alias_db();
$result = author_sql_append(
	$db,
	42,
	'ada',
	array(
		'name' => 'old alias',
		'type' => '',
	)
);
author_sql_assert( is_array( $result ) && $result['created'] && 'old alias' === $result['alias']['name'] && '' === $result['alias']['type'], 'Append name matching is case-sensitive and accepts an explicit empty type.' );

foreach ( array( null, false, 0, -1, 42.0, '042', '+42', '42.0', ' 42', '42 ', '9999999999999999999999999999999999' ) as $invalid_id ) {
	$db     = author_sql_alias_db();
	$result = author_sql_append( $db, $invalid_id );
	author_sql_assert( $result instanceof WP_Error && 'rest_author_alias_identity_required' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $db->queries && array() === $db->writes, 'Noncanonical expected identity is refused before all database effects.' );
}
foreach ( array( null, false, array(), '', '   ' ) as $invalid_slug ) {
	$db     = author_sql_alias_db();
	$result = author_sql_append( $db, 42, $invalid_slug );
	author_sql_assert( $result instanceof WP_Error && 'rest_author_alias_identity_required' === $result->get_error_code() && array() === $db->queries && array() === $db->writes, 'A malformed or blank slug is refused without retargeting or effects.' );
}
foreach ( array(
	null,
	false,
	'alias',
	array(),
	array( 'name' => 1 ),
	array( 'name' => array() ),
	array( 'name' => '' ),
	array( 'name' => '   ' ),
	array(
		'name' => 'Valid',
		'type' => null,
	),
	array(
		'name' => 'Valid',
		'type' => false,
	),
) as $invalid_alias ) {
	$db     = author_sql_alias_db();
	$result = author_sql_append( $db, 42, 'ada', $invalid_alias );
	author_sql_assert( $result instanceof WP_Error && 'rest_author_alias_invalid' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $db->queries && array() === $db->writes && array() === $GLOBALS['author_sql_hooks'], 'Invalid single alias is refused before database, storage or action effects.' );
}
$db     = author_sql_alias_db();
$result = author_sql_append( $db, 42, 'ada', array( 'name' => 'Alias sanitizer fault' ) );
author_sql_assert( $result instanceof WP_Error && 'rest_author_aliases_save_unconfirmed' === $result->get_error_code() && array() === $db->queries && array() === $db->writes, 'A throwing alias sanitizer remains finite and precedes SQL.' );

$db                 = author_sql_alias_db();
$db->in_transaction = true;
$db->caller_witness = 'pending foreign work';
$before             = $db->alias_rows;
$result             = author_sql_append( $db );
author_sql_assert( $result instanceof WP_Error && 'rest_author_aliases_state_unavailable' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && $before === $db->alias_rows && array() === $db->writes && $db->in_transaction && 'pending foreign work' === $db->caller_witness, 'Public append refuses a borrowed transaction and preserves pending caller work.' );
author_sql_assert( array() === array_intersect_key( $db->alias_calls, array_flip( array( 'token', 'start', 'savepoint', 'rollback' ) ) ) && array() === $GLOBALS['author_sql_hooks'], 'Borrowed refusal establishes no alias ownership or compensation.' );

foreach ( array(
	array( 'state', 1, 'unknown' ),
	array( 'state', 1, 'global' ),
	array( 'engine', 1, 'missing' ),
	array( 'connection', 1, 'malformed' ),
	array( 'token', 1, 'false' ),
	array( 'target', 1, 'missing' ),
	array( 'rows', 1, 'false' ),
	array( 'rows', 1, 'malformed' ),
	array( 'insert', 1, 'false' ),
	array( 'insert', 1, 'zero' ),
	array( 'insert', 1, 'string' ),
	array( 'insert', 1, 'throw' ),
	array( 'rows', 2, 'error' ),
	array( 'rows', 2, 'partial' ),
	array( 'rows', 2, 'owner' ),
	array( 'rows', 2, 'extra' ),
	array( 'commit', 1, 'false' ),
	array( 'commit', 1, 'throw' ),
) as $fault_case ) {
	list( $point, $occurrence, $fault )        = $fault_case;
	$db                                        = author_sql_alias_db();
	$before                                    = $db->alias_rows;
	$db->alias_faults[ $point ][ $occurrence ] = $fault;
	$result                                    = author_sql_append( $db );
	author_sql_assert( $result instanceof WP_Error && $before === $db->alias_rows && array() === $GLOBALS['author_sql_hooks'] && ! isset( $db->alias_calls['delete'] ), 'Append fault preserves the original alias image without delete or success: ' . $point . '/' . $fault );
	if ( isset( $db->alias_calls['insert'] ) ) {
		author_sql_assert( 1 === ( $db->alias_calls['rollback'] ?? 0 ) && ! $db->in_transaction, 'Owned append failure proves one retained rollback after DML: ' . $point . '/' . $fault );
	}
}
foreach ( array( 'error', 'global' ) as $fault ) {
	$db                            = author_sql_alias_db();
	$before                        = $db->alias_rows;
	$db->alias_faults['commit'][1] = $fault;
	$result                        = author_sql_append( $db );
	author_sql_assert( $result instanceof WP_Error && count( $db->alias_rows ) === count( $before ) + 1 && ! $db->in_transaction && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Unconfirmed acknowledged commit retains the completed append without retry or blind rollback: ' . $fault );
}
foreach ( array( 'global', 'native', 'replay', 'token_case', 'token_padding' ) as $fault ) {
	$db                            = author_sql_alias_db();
	$before                        = $db->alias_rows;
	$db->alias_faults['insert'][1] = $fault;
	$result                        = author_sql_append( $db );
	author_sql_assert( $result instanceof WP_Error && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Append owner/connection/token drift cannot authorize success or blind compensation: ' . $fault );
	if ( 'global' === $fault ) {
		author_sql_assert( count( $db->alias_rows ) === count( $before ) + 1 && $db->in_transaction && array() === $GLOBALS['wpdb']->queries, 'Driver drift inside an acknowledged native write retains original pending effects and never redirects cleanup.' );
	} else {
		author_sql_assert( $before === $db->alias_rows, 'Guarded append rejects changed physical connection or byte-exact token before mutation.' );
	}
}
$db                          = author_sql_alias_db();
$db->alias_faults['rows'][3] = 'concurrent_append';
$result                      = author_sql_append( $db );
author_sql_assert( is_array( $result ) && $result['created'] && in_array( 'Concurrent alias', array_column( $db->alias_rows, 'alias_name' ), true ), 'Postcommit append confirmation permits another appended row while preserving its complete proved postimage.' );
foreach ( array( 'partial', 'type', 'identity', 'owner' ) as $fault ) {
	$db                          = author_sql_alias_db();
	$before                      = $db->alias_rows;
	$db->alias_faults['rows'][3] = $fault;
	$result                      = author_sql_append( $db );
	author_sql_assert( $result instanceof WP_Error && count( $db->alias_rows ) === count( $before ) + 1 && ! isset( $db->alias_calls['rollback'] ) && array() === $GLOBALS['author_sql_hooks'], 'Postcommit uncertainty retains the committed append and requires every proved native ID unchanged: ' . $fault );
}
$db                               = author_sql_alias_db();
$GLOBALS['author_sql_hook_throw'] = true;
$result                           = author_sql_append( $db );
$GLOBALS['author_sql_hook_throw'] = false;
author_sql_assert( $result instanceof WP_Error && 'rest_author_save_unconfirmed' === $result->get_error_code() && ! $db->in_transaction && 1 === count( $db->writes ) && ! isset( $db->alias_calls['rollback'] ), 'Throwing postcommit append action returns existing completion uncertainty and retains committed effects.' );

fwrite( STDOUT, 'Author SQL boundary regression passed (' . $GLOBALS['author_sql_assertions'] . " assertions; legacy behavior characterized, not endorsed).\n" );
