<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- This isolated test must declare the native WP_Error stub while retaining its registered contract-test filename.
/**
 * Exercise encrypted upload staging against the real Library controller and
 * crypto helpers with a controlled WordPress host.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Universal.Files.SeparateFunctionsFromOO.Mixed,Generic.Files.OneObjectStructurePerFile.MultipleFound -- The standalone regression host must declare WordPress's named stubs and its runner in this contract-specific test file.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.WP.AlternativeFunctions.unlink_unlink -- Native local file and stream operations are the subject of this isolated CLI fixture and remain confined to its mode-0700 temporary root; fwrite targets CLI stdout only.

/**
 * Minimal WordPress error value for this isolated CLI host.
 */
class WP_Error {
	/**
	 * Stored errors by code.
	 *
	 * @var array<string,array<int,string>>
	 */
	private $errors = array();

	/**
	 * Stored error data by code.
	 *
	 * @var array<string,mixed>
	 */
	private $error_data = array();

	/**
	 * Create one fixture error value.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data Optional error data.
	 */
	public function __construct( $code = '', $message = '', $data = '' ) {
		if ( '' === $code ) {
			return;
		}

		$this->errors[ $code ][] = $message;
		if ( '' !== $data ) {
			$this->error_data[ $code ] = $data;
		}
	}

	/**
	 * Return the first error code.
	 *
	 * @return string Error code or empty string.
	 */
	public function get_error_code() {
		foreach ( $this->errors as $code => $messages ) {
			return $code;
		}

		return '';
	}

	/**
	 * Return the first message for a code.
	 *
	 * @param string $code Optional error code.
	 * @return string Error message.
	 */
	public function get_error_message( $code = '' ) {
		$code = '' === $code ? $this->get_error_code() : $code;
		return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
	}

	/**
	 * Return data for a code.
	 *
	 * @param string $code Optional error code.
	 * @return mixed Error data or null.
	 */
	public function get_error_data( $code = '' ) {
		$code = '' === $code ? $this->get_error_code() : $code;
		return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
	}
}

/**
 * Identify fixture error values using the WordPress predicate.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Controlled request object for the upload route.
 */
class WP_REST_Request {
	/**
	 * Request parameters.
	 *
	 * @var array<string,mixed>
	 */
	private $params;

	/**
	 * Native file parameters.
	 *
	 * @var array<string,mixed>
	 */
	private $file_params;

	/**
	 * Store the fixture request data.
	 *
	 * @param array<string,mixed> $params Request parameters.
	 * @param array<string,mixed> $file_params Native file parameters.
	 */
	public function __construct( $params = array(), $file_params = array() ) {
		$this->params      = $params;
		$this->file_params = $file_params;
	}

	/**
	 * Return one request parameter.
	 *
	 * @param string $key Parameter key.
	 * @return mixed Parameter value or null.
	 */
	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}

	/**
	 * Return ordinary parameters separately from native files.
	 *
	 * @return array<string,mixed> Request parameters.
	 */
	public function get_params() {
		return $this->params;
	}

	/**
	 * Return the native upload parameters.
	 *
	 * @return array<string,mixed> Native upload parameters.
	 */
	public function get_file_params() {
		return $this->file_params;
	}

	/**
	 * Return an empty fixture header.
	 *
	 * @param string $name Header name.
	 * @return string Empty header value.
	 */
	public function get_header( $name ) {
		unset( $name );
		return '';
	}
}

/**
 * Response placeholder required by the real controller's declared contracts.
 */
class WP_REST_Response {}

/**
 * Keep the existing membership authority under fixture control.
 */
class Free_Library_Membership_Adapter {
	/**
	 * Admit the synthetic fixture principal.
	 *
	 * @param int $user_id Principal ID.
	 * @return bool Fixture principal is approved.
	 */
	public static function is_approved_principal( $user_id ) {
		unset( $user_id );
		return true;
	}
}

/**
 * Prevent unrelated service loading from the controller bootstrap.
 */
class Free_Library_Item_File_Service {}

/**
 * Prevent unrelated LMS service loading from the controller bootstrap.
 */
class Free_Library_LMS_Document_Upload_Service {}

/**
 * Supply the controller's configured REST namespace.
 */
class Free_Library_REST_API {
	/**
	 * Return a fixture API instance.
	 *
	 * @return Free_Library_REST_API Fixture API instance.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Return the fixture route namespace.
	 *
	 * @return string REST namespace.
	 */
	public function get_namespace() {
		return 'free-library/v1';
	}
}

/**
 * Capture local-storage handoff and intentionally stop before persistence.
 */
class Free_Library_Local_Storage {
	/**
	 * Capture staged bytes and refuse persistence by design.
	 *
	 * @param array<string,mixed> $file File fields passed by the controller.
	 * @param mixed               $item_id Optional item ID.
	 * @param mixed               $version_id Optional version ID.
	 * @param string              $visibility Requested visibility.
	 * @return WP_Error Controlled stop before any record is created.
	 */
	public function upload_file( $file, $item_id = null, $version_id = null, $visibility = 'public' ) {
		unset( $item_id, $version_id );
		$bytes                              = file_get_contents( $file['tmp_name'] );
		$GLOBALS['fixture_storage_calls'][] = array(
			'name'       => $file['name'],
			'type'       => $file['type'],
			'visibility' => $visibility,
			'bytes'      => $bytes,
			'path'       => $file['tmp_name'],
		);

		return new WP_Error( 'fixture_storage_stop', 'Fixture stops before persistence.' );
	}
}

/**
 * Instrument provider upload attempts while keeping local storage selected.
 */
class Free_Library_Google_Drive_API {
	/**
	 * Return the fixture provider instance.
	 *
	 * @return Free_Library_Google_Drive_API Fixture provider instance.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Keep the optional provider out of the upload route.
	 *
	 * @return bool Provider is not authorized in this fixture.
	 */
	public function is_authorized() {
		return false;
	}

	/**
	 * Record any unexpected provider upload attempt.
	 *
	 * @param mixed ...$arguments Provider arguments.
	 * @return WP_Error Controlled provider stop.
	 */
	public function upload_file( ...$arguments ) {
		unset( $arguments );
		++$GLOBALS['fixture_provider_upload_calls'];
		return new WP_Error( 'fixture_provider_stop', 'Unexpected provider upload.' );
	}
}

/**
 * Provide only the schema-readiness queries needed by this upload path.
 */
class Free_Library_Fixture_DB {
	/**
	 * Synthetic WordPress table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Last database error.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Count attempted data mutations.
	 *
	 * @var int
	 */
	public $dml_attempts = 0;

	/**
	 * Prepare only the fixed readiness statements used by the controller.
	 *
	 * @param string $query Query template.
	 * @param mixed  ...$arguments Fixed query arguments.
	 * @return string Prepared fixture query.
	 */
	public function prepare( $query, ...$arguments ) {
		foreach ( $arguments as $argument ) {
			if ( false !== strpos( $query, '%s' ) ) {
				$query = str_replace( '%s', "'" . (string) $argument . "'", $query );
			} elseif ( false !== strpos( $query, '%i' ) ) {
				$query = str_replace( '%i', '`' . (string) $argument . '`', $query );
			}
		}

		return $query;
	}

	/**
	 * Escape LIKE values as wpdb does.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}

	/**
	 * Answer the synthetic schema proof and count any attempted DML.
	 *
	 * @param string $query Prepared fixture query.
	 * @return string|null Schema result or null.
	 */
	public function get_var( $query ) {
		if ( 1 === preg_match( '/\A\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query ) ) {
			++$this->dml_attempts;
		}

		if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
			// Undo esc_like() before dispatching on table names.
			$query = str_replace( '\\', '', $query );
			if ( false !== strpos( $query, 'free_library_item_localization_versions' ) ) {
				return $this->prefix . 'free_library_item_localization_versions';
			}
			if ( false !== strpos( $query, 'free_library_item_localization_suggestions' ) ) {
				return $this->prefix . 'free_library_item_localization_suggestions';
			}
			if ( false !== strpos( $query, 'free_library_item_localizations' ) ) {
				return $this->prefix . 'free_library_item_localizations';
			}
			if ( false !== strpos( $query, 'free_library_lms_projection_revisions' ) ) {
				return $this->prefix . 'free_library_lms_projection_revisions';
			}
		}

		if ( false !== strpos( $query, 'SHOW COLUMNS FROM' ) ) {
			return 'readiness_status';
		}

		if ( false !== strpos( $query, 'SHOW INDEX FROM' ) ) {
			return 'language_state';
		}

		return null;
	}
}

/**
 * Memory-only encrypted staging stream for native file-write failures.
 */
class Free_Library_Fixture_Encrypted_Fault_Stream {
	/**
	 * Stream wrapper context supplied by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Current wrapper path.
	 *
	 * @var string
	 */
	private $path = '';

	/**
	 * Open the fixture-owned virtual file.
	 *
	 * @param string $path Stream path.
	 * @param string $mode Open mode.
	 * @param int    $options Stream flags.
	 * @param string $opened_path Opened path output.
	 * @return bool Whether the virtual file opened.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		unset( $mode, $options );
		$this->path  = $path;
		$opened_path = $path;
		if ( ! isset( $GLOBALS['fixture_stream_files'][ $path ] ) ) {
			$GLOBALS['fixture_stream_files'][ $path ] = array(
				'data'            => '',
				'write_calls'     => 0,
				'write_input'     => 0,
				'write_bytes'     => 0,
				'unlink_attempts' => 0,
				'exists'          => true,
			);
		}

		return true;
	}

	/**
	 * Apply the current case's deterministic write fault.
	 *
	 * @param string $data Bytes supplied by PHP.
	 * @return int Number of accepted bytes.
	 */
	public function stream_write( $data ) {
		$mode   = $GLOBALS['fixture_case']['allocation_mode'];
		$record    = &$GLOBALS['fixture_stream_files'][ $this->path ];
		++$record['write_calls'];
		if ( 1 === $record['write_calls'] ) {
			$record['write_input'] = strlen( $data );
		}

		if ( 'zero-write' === $mode || 'unlink-false' === $mode ) {
			return 0;
		}

		if ( 'partial-write' === $mode ) {
			if ( 1 < $record['write_calls'] ) {
					return 0;
			}
			$accepted               = max( 1, (int) floor( strlen( $data ) / 2 ) );
			$record['data']         = substr( $data, 0, $accepted );
			$record['write_bytes'] += $accepted;
			return $accepted;
		}

		$record['data']         = $data;
		$record['write_bytes'] += strlen( $data );
		return strlen( $data );
	}

	/**
	 * Close the virtual file.
	 *
	 * @return bool Close result.
	 */
	public function stream_close() {
		return true;
	}

	/**
	 * Flush the virtual file.
	 *
	 * @return bool Flush result.
	 */
	public function stream_flush() {
		return true;
	}

	/**
	 * Return virtual file metadata to native filesize().
	 *
	 * @param string $path Stream path.
	 * @param int    $flags Stat flags.
	 * @return array<int|string,int>|false File metadata or false.
	 */
	public function url_stat( $path, $flags ) {
		unset( $flags );
		if ( ! isset( $GLOBALS['fixture_stream_files'][ $path ] ) || ! $GLOBALS['fixture_stream_files'][ $path ]['exists'] ) {
			return false;
		}

		$record = $GLOBALS['fixture_stream_files'][ $path ];
		$size   = strlen( $record['data'] );
		if ( 'full-write-wrong-size' === $GLOBALS['fixture_case']['allocation_mode'] ) {
			--$size;
		}

		return $this->stat_values( $size );
	}

	/**
	 * Return virtual file metadata to stream_stat().
	 *
	 * @return array<int|string,int>|false File metadata or false.
	 */
	public function stream_stat() {
		return $this->url_stat( $this->path, 0 );
	}

	/**
	 * Remove a virtual file unless this case preserves the cleanup failure.
	 *
	 * @param string $path Stream path.
	 * @return bool Whether the virtual file was removed.
	 */
	public function unlink( $path ) {
		if ( ! isset( $GLOBALS['fixture_stream_files'][ $path ] ) ) {
			return false;
		}

		++$GLOBALS['fixture_stream_files'][ $path ]['unlink_attempts'];
		if ( 'unlink-false' === $GLOBALS['fixture_case']['allocation_mode'] ) {
			return false;
		}

		$GLOBALS['fixture_stream_files'][ $path ]['exists'] = false;
		return true;
	}

	/**
	 * Build the stat tuple required by PHP's stream wrappers.
	 *
	 * @param int $size Virtual file size.
	 * @return array<int|string,int> File metadata.
	 */
	private function stat_values( $size ) {
		$values = array( 0, 1, 0100600, 1, 0, 0, -1, $size, time(), time(), time(), -1, -1 );
		$keys   = array( 'dev', 'ino', 'mode', 'nlink', 'uid', 'gid', 'rdev', 'size', 'atime', 'mtime', 'ctime', 'blksize', 'blocks' );
		return array_merge( $values, array_combine( $keys, $values ) );
	}
}

/**
 * Create a harmless WordPress file API include target inside the owned root.
 *
 * @return string Private fixture root.
 * @throws RuntimeException If the private fixture root cannot be created.
 */
function fl_upload_encryption_fixture_initialize() {
	$root = rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'free-library-encryption-' . bin2hex( random_bytes( 8 ) );
	$created_root = false;
	try {
		if ( ! mkdir( $root, 0700 ) ) {
			throw new RuntimeException( 'Could not create fixture root.' );
		}
		$created_root = true;
		if ( ! chmod( $root, 0700 ) ) {
			throw new RuntimeException( 'Could not secure fixture root.' );
		}

		$admin_dir   = $root . DIRECTORY_SEPARATOR . 'wp-admin';
		$include_dir = $admin_dir . DIRECTORY_SEPARATOR . 'includes';
		if ( ! mkdir( $admin_dir, 0700 ) || ! mkdir( $include_dir, 0700 ) ) {
			throw new RuntimeException( 'Could not create fixture bootstrap directories.' );
		}
		if ( ! chmod( $admin_dir, 0700 ) || ! chmod( $include_dir, 0700 ) ) {
			throw new RuntimeException( 'Could not secure fixture bootstrap directories.' );
		}
		$file_api = $include_dir . DIRECTORY_SEPARATOR . 'file.php';
		if ( false === file_put_contents( $file_api, "<?php\n" ) ) {
			throw new RuntimeException( 'Could not create fixture file API.' );
		}
		if ( ! chmod( $file_api, 0600 ) ) {
			throw new RuntimeException( 'Could not secure fixture file API.' );
		}
	} catch ( Throwable $error ) {
		if ( $created_root ) {
			fl_upload_encryption_fixture_remove_tree( $root );
		}
		throw $error;
	}

	$GLOBALS['fixture_root'] = $root;
	define( 'ABSPATH', $root . DIRECTORY_SEPARATOR );
	define( 'MB_IN_BYTES', 1024 * 1024 );

	return $root;
}

/**
 * Register a WordPress action without installing a global hook framework.
 *
 * @param string   $hook Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Hook priority.
 * @param int      $accepted_args Accepted arguments.
 * @return true Fixture acknowledgement.
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
	return true;
}

/**
 * Localize a string without WordPress.
 *
 * @param string $text Text.
 * @param string $domain Text domain.
 * @return string Original text.
 */
function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

/**
 * Apply only the caller-provided default in the controlled host.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Default value.
 * @param mixed  ...$arguments Additional arguments.
 * @return mixed Filter value.
 */
function apply_filters( $hook, $value, ...$arguments ) {
	unset( $hook, $arguments );
	return $value;
}

/**
 * Return controlled options and apply mutations at the encryption gate.
 *
 * @param string $option Option name.
 * @param mixed  $default Default option value.
 * @return mixed Option value.
 */
function get_option( $option, $default = false ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Match WordPress's public get_option parameter name for positional and named callers.
	$case = &$GLOBALS['fixture_case'];
	if ( 'free_library_encryption_enable' === $option ) {
		++$case['encryption_enable_reads'];
		if ( '' !== $case['mutation'] && ! $case['mutation_done'] ) {
			$case['mutation_done']                = true;
			$case['mutation_server_limit_checks'] = $GLOBALS['fixture_server_limit_checks'];
			$case['mutation_initial_size']         = filesize( $case['source_path'] );
			if ( 'disappear' === $case['mutation'] ) {
				unlink( $case['source_path'] );
				$case['mutation_observed'] = ! file_exists( $case['source_path'] );
			} elseif ( 'shorten' === $case['mutation'] ) {
				file_put_contents( $case['source_path'], 'x' );
				clearstatcache( true, $case['source_path'] );
				$case['mutation_observed'] = 1 === filesize( $case['source_path'] );
			}
		}
	}

	if ( 'free_library_encryption_key' === $option ) {
		++$case['key_reads'];
		if ( 0 < $case['invalid_key_after'] && $case['key_reads'] > $case['invalid_key_after'] ) {
			return '';
		}
	}

	$options = array(
		'free_library_gdrive_only_uploads'            => '0',
		'free_library_localization_migration_pending' => 'no',
		'free_library_version'                        => '1.7.0',
		'free_library_encryption_enable'              => true,
		'free_library_encryption_key'                 => 'fixture-encryption-key-32-bytes!',
		'free_library_encryption_mimetypes'           => "text/plain\n",
	);

	return array_key_exists( $option, $options ) ? $options[ $option ] : $default;
}

/**
 * Return the synthetic current principal.
 *
 * @return int Fixture principal ID.
 */
function get_current_user_id() {
	return 42;
}

/**
 * Admit only the current fixture's administrative capabilities.
 *
 * @param string $capability Capability name.
 * @return bool Whether the capability is granted.
 */
function current_user_can( $capability ) {
	return in_array( $capability, array( 'edit_others_posts', 'manage_options' ), true );
}

/**
 * Return a server upload ceiling and record the initial validation point.
 *
 * @return int Upload ceiling.
 */
function wp_max_upload_size() {
	++$GLOBALS['fixture_server_limit_checks'];
	return 1024 * 1024;
}

/**
 * Convert the controlled memory target used by the controller.
 *
 * @param mixed $value Memory target.
 * @return int Memory bytes.
 */
function wp_convert_hr_to_bytes( $value ) {
	unset( $value );
	return 512 * MB_IN_BYTES;
}

/**
 * Sanitize an option-like key.
 *
 * @param string $value Raw key.
 * @return string Sanitized key.
 */
function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $value ) );
}

/**
 * Sanitize a fixture filename.
 *
 * @param string $value Raw filename.
 * @return string Sanitized filename.
 */
function sanitize_file_name( $value ) {
	return basename( str_replace( array( '/', '\\' ), '-', (string) $value ) );
}

/**
 * Sanitize a fixture text value.
 *
 * @param string $value Raw text.
 * @return string Sanitized text.
 */
function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

/**
 * Return already-unslashed fixture input.
 *
 * @param mixed $value Input.
 * @return mixed Input value.
 */
function wp_unslash( $value ) {
	return $value;
}

/**
 * Convert a REST boolean using WordPress-compatible truthy values.
 *
 * @param mixed $value Input value.
 * @return bool Boolean value.
 */
function rest_sanitize_boolean( $value ) {
	return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
}

/**
 * Allocate a real or virtual upload path according to the active case.
 *
 * @param string $name Filename hint.
 * @return string Candidate path returned by WordPress core.
 */
function wp_tempnam( $name = '' ) {
	unset( $name );
	++$GLOBALS['fixture_temp_calls'];
	$case_name = $GLOBALS['fixture_case']['name'];
	$mode      = $GLOBALS['fixture_case']['allocation_mode'];
	if ( 'uncreatable-candidate' === $mode ) {
		$path = $GLOBALS['fixture_root'] . DIRECTORY_SEPARATOR . 'missing-parent-' . $GLOBALS['fixture_temp_calls'] . DIRECTORY_SEPARATOR . 'encrypted.tmp';
	} elseif ( 'real-file' === $mode ) {
		$path = tempnam( $GLOBALS['fixture_root'], 'encrypted-' );
		if ( false === $path || ! chmod( $path, 0600 ) ) {
			throw new RuntimeException( 'Could not create secure encrypted temporary.' );
		}
	} else {
		$path                                     = 'flencfault://' . $case_name . '/' . $GLOBALS['fixture_temp_calls'];
		$GLOBALS['fixture_stream_files'][ $path ] = array(
			'data'            => '',
			'write_calls'     => 0,
			'write_input'     => 0,
			'write_bytes'     => 0,
			'unlink_attempts' => 0,
			'exists'          => true,
		);
	}

	$GLOBALS['fixture_case']['allocated_path'] = $path;
	return $path;
}

/**
 * Remove fixture files without following links.
 *
 * @param string $path Candidate path under the owned root.
 * @return void
 */
function fl_upload_encryption_fixture_remove_tree( $path ) {
	if ( is_link( $path ) ) {
		return;
	}
	if ( is_file( $path ) ) {
		unlink( $path );
		return;
	}
	if ( ! is_dir( $path ) ) {
		return;
	}

	$entries = scandir( $path );
	if ( false === $entries ) {
		return;
	}
	foreach ( $entries as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		fl_upload_encryption_fixture_remove_tree( $path . DIRECTORY_SEPARATOR . $entry );
	}
	rmdir( $path );
}

/**
 * Add a named assertion failure without echoing private paths or raw errors.
 *
 * @param string $case_name Case label.
 * @param bool   $condition Expected condition.
 * @param string $expectation Assertion label.
 * @return void
 */
function fl_upload_encryption_fixture_check( $case_name, $condition, $expectation ) {
	if ( ! $condition ) {
		$GLOBALS['fixture_failures'][] = $case_name . ': ' . $expectation;
	}
}

/**
 * Run one request through the actual controller and assert its boundary.
 *
 * @param string $case_name Stable case label.
 * @param string $allocation_mode Allocator/stream fault mode.
 * @param string $mutation Source mutation at the encryption option read.
 * @param int    $invalid_key_after Number of valid key reads before invalid.
 * @return void
 */
function fl_upload_encryption_fixture_run_case( $case_name, $allocation_mode, $mutation = '', $invalid_key_after = 0 ) {
	$root           = $GLOBALS['fixture_root'];
	$source_path    = $root . DIRECTORY_SEPARATOR . 'input-' . $case_name . '.txt';
	$original_bytes = 'Private plaintext payload for the encryption staging check.';
	if ( false === file_put_contents( $source_path, $original_bytes ) || ! chmod( $source_path, 0600 ) ) {
		$GLOBALS['fixture_failures'][] = $case_name . ': source fixture setup failed';
		return;
	}

	$GLOBALS['fixture_case']                  = array(
		'name'                         => $case_name,
		'allocation_mode'              => $allocation_mode,
		'mutation'                     => $mutation,
		'mutation_done'                => false,
		'mutation_observed'            => false,
		'mutation_server_limit_checks' => 0,
		'mutation_initial_size'        => 0,
		'source_path'                  => $source_path,
		'original_size'                => strlen( $original_bytes ),
		'key_reads'                    => 0,
		'encryption_enable_reads'      => 0,
		'invalid_key_after'            => $invalid_key_after,
		'allocated_path'               => '',
	);
	$GLOBALS['fixture_storage_calls']         = array();
	$GLOBALS['fixture_provider_upload_calls'] = 0;
	$GLOBALS['fixture_temp_calls']            = 0;
	$GLOBALS['fixture_server_limit_checks']   = 0;
	$GLOBALS['wpdb']->dml_attempts            = 0;

	$request = new WP_REST_Request(
		array(
			'auto_select_cover' => false,
			'storage_provider'  => 'local',
			'visibility'        => 'private',
		),
		array(
			'file' => array(
				'name'     => 'fixture.txt',
				'tmp_name' => $source_path,
				'type'     => 'text/plain',
			),
		)
	);

	$warning_count_before = $GLOBALS['fixture_unsuppressed_warnings'];
	try {
		$result = ( new Free_Library_REST_Uploads_Controller() )->smart_upload_file( $request );
	} catch ( Throwable $error ) {
		unset( $error );
		$GLOBALS['fixture_failures'][] = $case_name . ': controller threw';
		return;
	}

	fl_upload_encryption_fixture_check( $case_name, 1 === $GLOBALS['fixture_case']['encryption_enable_reads'], 'encryption gate reached once' );
	fl_upload_encryption_fixture_check( $case_name, 1 === $GLOBALS['fixture_server_limit_checks'], 'initial upload-size validation ran once' );
	fl_upload_encryption_fixture_check( $case_name, 0 === $GLOBALS['fixture_provider_upload_calls'], 'no provider upload' );
	$storage_call_count       = count( $GLOBALS['fixture_storage_calls'] );
	$expects_storage_handoff  = 'real-file' === $allocation_mode;
	$expected_storage_calls   = $expects_storage_handoff ? 1 : 0;
	fl_upload_encryption_fixture_check( $case_name, $expected_storage_calls === $storage_call_count, 'storage call only on the positive handoff' );
	fl_upload_encryption_fixture_check( $case_name, 0 === $GLOBALS['wpdb']->dml_attempts, 'no database mutation' );
	fl_upload_encryption_fixture_check( $case_name, $warning_count_before === $GLOBALS['fixture_unsuppressed_warnings'], 'no unsuppressed PHP warnings' );

	if ( 'disappear' === $mutation || 'shorten' === $mutation ) {
		fl_upload_encryption_fixture_check( $case_name, true === $GLOBALS['fixture_case']['mutation_done'], 'source mutation triggered at encryption gate' );
		fl_upload_encryption_fixture_check( $case_name, true === $GLOBALS['fixture_case']['mutation_observed'], 'source mutation took effect' );
		fl_upload_encryption_fixture_check( $case_name, 1 === $GLOBALS['fixture_case']['mutation_server_limit_checks'], 'source mutation followed initial size validation' );
		fl_upload_encryption_fixture_check( $case_name, $GLOBALS['fixture_case']['original_size'] === $GLOBALS['fixture_case']['mutation_initial_size'], 'original source size existed at the encryption gate' );
	}

	if ( '' === $mutation ) {
		$source_after = file_get_contents( $source_path );
		fl_upload_encryption_fixture_check( $case_name, $original_bytes === $source_after, 'original input remains unchanged' );
	}

	if ( 'real-file' === $allocation_mode ) {
		fl_upload_encryption_fixture_check( $case_name, is_wp_error( $result ), 'storage stop returned a WordPress error' );
		fl_upload_encryption_fixture_check( $case_name, 'upload_failed' === $result->get_error_code(), 'positive handoff reached intentional storage stop' );
		$storage_call_count = count( $GLOBALS['fixture_storage_calls'] );
		fl_upload_encryption_fixture_check( $case_name, 1 === $storage_call_count, 'one local storage handoff captured' );
		if ( 1 === $storage_call_count ) {
			$storage_call = $GLOBALS['fixture_storage_calls'][0];
			fl_upload_encryption_fixture_check( $case_name, 'fixture.txt.enc' === $storage_call['name'], 'encrypted filename suffix preserved' );
			fl_upload_encryption_fixture_check( $case_name, 'application/octet-stream' === $storage_call['type'], 'encrypted MIME handoff preserved' );
			fl_upload_encryption_fixture_check( $case_name, 'private' === $storage_call['visibility'], 'private storage argument preserved' );
			fl_upload_encryption_fixture_check( $case_name, is_string( $storage_call['bytes'] ), 'encrypted handoff bytes captured' );
			$retained_bytes = file_get_contents( $storage_call['path'] );
			fl_upload_encryption_fixture_check( $case_name, $storage_call['bytes'] === $retained_bytes, 'complete temporary retained after uncertain storage failure' );
			if ( is_string( $storage_call['bytes'] ) ) {
				$decrypted = free_library_decrypt( $storage_call['bytes'] );
				fl_upload_encryption_fixture_check( $case_name, is_string( $decrypted ) && $original_bytes === $decrypted, 'bundled decrypt recovers exact plaintext' );
			}
		}
		fl_upload_encryption_fixture_check( $case_name, 3 === $GLOBALS['fixture_case']['key_reads'], 'predicate, encryption and decryption used the configured key' );
		return;
	}

	fl_upload_encryption_fixture_check( $case_name, is_wp_error( $result ), 'upload refused with WordPress error' );
	if ( ! is_wp_error( $result ) ) {
		return;
	}
	fl_upload_encryption_fixture_check( $case_name, 'encryption_error' === $result->get_error_code(), 'encryption refusal code' );
	$error_contains_private_path = false !== strpos( $result->get_error_message(), $root );
	fl_upload_encryption_fixture_check( $case_name, false === $error_contains_private_path, 'error message contains no fixture path' );

	if ( 1 === $invalid_key_after ) {
		fl_upload_encryption_fixture_check( $case_name, 'Invalid encryption key.' === $result->get_error_message(), 'bundled crypto error returned verbatim' );
		fl_upload_encryption_fixture_check( $case_name, null === $result->get_error_data(), 'bundled crypto error data preserved' );
		fl_upload_encryption_fixture_check( $case_name, 2 === $GLOBALS['fixture_case']['key_reads'], 'predicate key accepted before bundled crypto rejected key' );
	} else {
		$error_data = $result->get_error_data();
		fl_upload_encryption_fixture_check( $case_name, is_array( $error_data ) && 500 === $error_data['status'], 'finite encryption refusal status' );
		fl_upload_encryption_fixture_check( $case_name, 'The uploaded file could not be encrypted safely.' === $result->get_error_message(), 'neutral encryption refusal message' );
	}

	if ( 'disappear' === $mutation ) {
		fl_upload_encryption_fixture_check( $case_name, ! file_exists( $source_path ), 'disappeared input remains absent' );
	}
	if ( 'shorten' === $mutation ) {
		$shortened_size = filesize( $source_path );
		fl_upload_encryption_fixture_check( $case_name, 1 === $shortened_size, 'shortened input remains shortened' );
	}

	$expected_temp_calls = in_array( $allocation_mode, array( 'uncreatable-candidate', 'zero-write', 'partial-write', 'full-write-wrong-size', 'unlink-false' ), true ) ? 1 : 0;
	fl_upload_encryption_fixture_check( $case_name, $expected_temp_calls === $GLOBALS['fixture_temp_calls'], 'temporary allocator call count' );
	if ( 'uncreatable-candidate' === $allocation_mode ) {
		fl_upload_encryption_fixture_check( $case_name, is_string( $GLOBALS['fixture_case']['allocated_path'] ), 'core-style allocator returned a candidate string' );
		fl_upload_encryption_fixture_check( $case_name, ! file_exists( $GLOBALS['fixture_case']['allocated_path'] ), 'uncreatable candidate did not create a file' );
	}
	if ( in_array( $allocation_mode, array( 'zero-write', 'partial-write', 'full-write-wrong-size', 'unlink-false' ), true ) ) {
		$path   = $GLOBALS['fixture_case']['allocated_path'];
		$record = isset( $GLOBALS['fixture_stream_files'][ $path ] ) ? $GLOBALS['fixture_stream_files'][ $path ] : null;
		fl_upload_encryption_fixture_check( $case_name, is_array( $record ), 'virtual temporary allocation recorded' );
		if ( is_array( $record ) ) {
			fl_upload_encryption_fixture_check( $case_name, 1 <= $record['write_calls'], 'native write reached the controlled stream' );
			if ( 'zero-write' === $allocation_mode || 'unlink-false' === $allocation_mode ) {
				fl_upload_encryption_fixture_check( $case_name, 0 === $record['write_bytes'], 'zero-byte write refusal observed' );
			}
			if ( 'partial-write' === $allocation_mode ) {
				fl_upload_encryption_fixture_check( $case_name, 0 < $record['write_bytes'] && $record['write_bytes'] < $record['write_input'], 'partial native write observed' );
			}
			if ( 'full-write-wrong-size' === $allocation_mode ) {
				fl_upload_encryption_fixture_check( $case_name, 0 < $record['write_input'] && $record['write_input'] === $record['write_bytes'] && $record['write_bytes'] === strlen( $record['data'] ), 'complete native write observed before size mismatch' );
			}
			if ( 'unlink-false' === $allocation_mode ) {
				fl_upload_encryption_fixture_check( $case_name, 1 === $record['unlink_attempts'], 'incomplete temporary cleanup attempted once' );
				fl_upload_encryption_fixture_check( $case_name, true === $record['exists'], 'failed cleanup retained its owned temporary' );
			} else {
				fl_upload_encryption_fixture_check( $case_name, false === $record['exists'], 'incomplete temporary cleanup succeeded' );
			}
		}
	}
}

/**
 * Run the fixed encryption fault matrix and report only case labels.
 *
 * @return int Process exit status.
 */
function fl_upload_encryption_fixture_main() {
	$GLOBALS['fixture_failures']              = array();
	$GLOBALS['fixture_unsuppressed_warnings'] = 0;
	$GLOBALS['fixture_server_limit_checks']   = 0;
	$GLOBALS['fixture_temp_calls']            = 0;
	$GLOBALS['fixture_storage_calls']         = array();
	$GLOBALS['fixture_provider_upload_calls'] = 0;
	$GLOBALS['fixture_stream_files']          = array();
	$GLOBALS['fixture_case']                  = array(
		'name'                         => '',
		'allocation_mode'              => '',
		'mutation'                     => '',
		'mutation_done'                => false,
		'mutation_observed'            => false,
		'mutation_server_limit_checks' => 0,
		'mutation_initial_size'        => 0,
		'source_path'                  => '',
		'original_size'                => 0,
		'key_reads'                    => 0,
		'encryption_enable_reads'      => 0,
		'invalid_key_after'            => 0,
		'allocated_path'               => '',
	);
	$GLOBALS['wpdb']                          = new Free_Library_Fixture_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This standalone host supplies a deterministic readiness-only wpdb and records any attempted DML.
	$GLOBALS['fixture_root']                  = '';

	set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The required fixture contract counts unsuppressed native failures without retaining or printing paths.
		static function ( $severity, $message, $file, $line ) {
			unset( $message, $file, $line );
			if ( 0 !== ( error_reporting() & $severity ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Respect @-suppression so expected native failure probes do not count as unsuppressed warnings.
				++$GLOBALS['fixture_unsuppressed_warnings'];
			}
			return true;
		}
	);

	$cases = array(
		array( 'source-disappears-at-encryption-gate', 'none', 'disappear', 0 ),
		array( 'source-shortens-at-encryption-gate', 'none', 'shorten', 0 ),
		array( 'bundled-crypto-key-error', 'none', '', 1 ),
		array( 'allocator-uncreatable-candidate', 'uncreatable-candidate', '', 0 ),
		array( 'native-zero-write', 'zero-write', '', 0 ),
		array( 'native-partial-write', 'partial-write', '', 0 ),
		array( 'complete-write-wrong-size', 'full-write-wrong-size', '', 0 ),
		array( 'write-refusal-cleanup-fails', 'unlink-false', '', 0 ),
		array( 'valid-encrypted-handoff', 'real-file', '', 0 ),
	);
	$wrapper_registered = false;
	try {
		$GLOBALS['fixture_root'] = fl_upload_encryption_fixture_initialize();
		$wrapper_registered = stream_wrapper_register( 'flencfault', 'Free_Library_Fixture_Encrypted_Fault_Stream' );
		if ( ! $wrapper_registered ) {
			$GLOBALS['fixture_failures'][] = 'fixture stream wrapper unavailable';
		} else {
			require_once __DIR__ . '/fixtures/upload-processing-memory-host.php';
			require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
			require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

			foreach ( $cases as $case ) {
				fl_upload_encryption_fixture_run_case( $case[0], $case[1], $case[2], $case[3] );
			}

			// Whole-file FLG1 encryption must refuse a source that cannot fit
			// the bounded share of worker memory before reading any bytes.
			$prepare_encrypted = new ReflectionMethod( Free_Library_REST_Uploads_Controller::class, 'prepare_encrypted_upload' );
			$too_large         = $prepare_encrypted->invoke(
				new Free_Library_REST_Uploads_Controller(),
				$GLOBALS['fixture_root'] . '/absent-encrypted-source.txt',
				'too-large.txt',
				intdiv( wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ), 4 ) + 1
			);
			if ( ! is_wp_error( $too_large ) || 'upload_encryption_too_large' !== $too_large->get_error_code()
				|| 413 !== (int) ( $too_large->get_error_data()['status'] ?? 0 )
				|| ! is_int( $too_large->get_error_data()['maximum_bytes'] ?? null ) ) {
				$GLOBALS['fixture_failures'][] = 'encrypted upload must refuse a source beyond bounded worker memory';
			}
		}
	} catch ( Throwable $error ) {
		unset( $error );
		$GLOBALS['fixture_failures'][] = 'fixture bootstrap or execution failed';
	} finally {
		if ( $wrapper_registered ) {
			stream_wrapper_unregister( 'flencfault' );
		}
		if ( '' !== $GLOBALS['fixture_root'] ) {
			fl_upload_encryption_fixture_remove_tree( $GLOBALS['fixture_root'] );
		}
		restore_error_handler();
	}

	$warning_total = $GLOBALS['fixture_unsuppressed_warnings'];
	if ( 0 !== $warning_total ) {
		$GLOBALS['fixture_failures'][] = 'unsuppressed bootstrap, request or teardown warning';
	}
	$failure_total = count( $GLOBALS['fixture_failures'] );
	foreach ( $GLOBALS['fixture_failures'] as $failure ) {
		fwrite( STDOUT, 'FAIL ' . $failure . "\n" );
	}

	if ( 0 !== $failure_total ) {
		fwrite( STDOUT, 'FAIL upload encryption staging: ' . $failure_total . ' assertion(s); warnings=' . $warning_total . "\n" );
		return 1;
	}

	fwrite( STDOUT, 'PASS upload encryption staging: ' . count( $cases ) . ' cases; unsuppressed warnings=' . $warning_total . '; DML attempts=0' . "\n" );
	return 0;
}

$fixture_status = fl_upload_encryption_fixture_main();
if ( 0 !== $fixture_status ) {
	exit( 1 );
}
