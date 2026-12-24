<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['external_cleanup_assertions']               = 0;
$GLOBALS['external_cleanup_options']                  = array();
$GLOBALS['external_cleanup_update_mode']              = 'normal';
$GLOBALS['external_cleanup_scheduled']                = array();
$GLOBALS['external_cleanup_attachments']              = array();
$GLOBALS['external_cleanup_attachment_delete_result'] = true;
$GLOBALS['external_cleanup_attachment_delete_calls']  = 0;
$GLOBALS['external_cleanup_json_failure']             = false;

final class WP_Error {
	private $code;
	private $message;

	public function __construct( $code, $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code; }
	public function get_error_message() {
		return $this->message; }
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function __( $value, $domain = null ) {
	return $value; }
/**
 * Encode synthetic provider tuples, with a bounded encoding-failure seam.
 *
 * @param mixed $value Synthetic JSON value.
 * @return string|false
 */
function wp_json_encode( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Isolated native encoder shim for the WordPress function under test.
	return $GLOBALS['external_cleanup_json_failure'] ? false : json_encode( $value );
}
function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) ); }
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['external_cleanup_options'] ) ? $GLOBALS['external_cleanup_options'][ $name ] : $default; }
function update_option( $name, $value, $autoload = null ) {
	$mode = $GLOBALS['external_cleanup_update_mode'];
	if ( 'fail' === $mode ) {
		return false;
	}
	$changed                                      = ! array_key_exists( $name, $GLOBALS['external_cleanup_options'] ) || $GLOBALS['external_cleanup_options'][ $name ] !== $value;
	$GLOBALS['external_cleanup_options'][ $name ] = $value;
	return 'commit_false' === $mode ? false : $changed;
}
function wp_next_scheduled( $hook ) {
	return $GLOBALS['external_cleanup_scheduled'][ $hook ] ?? false; }
function wp_schedule_single_event( $timestamp, $hook ) {
	$GLOBALS['external_cleanup_scheduled'][ $hook ] = $timestamp;
	return true;
}
function get_current_user_id() {
	return 71; }
function get_post( $attachment_id ) {
	return isset( $GLOBALS['external_cleanup_attachments'][ (int) $attachment_id ] ) ? (object) array( 'ID' => (int) $attachment_id ) : null; }
function wp_delete_attachment( $attachment_id, $force = false ) {
	++$GLOBALS['external_cleanup_attachment_delete_calls'];
	if ( true !== $GLOBALS['external_cleanup_attachment_delete_result'] ) {
		return $GLOBALS['external_cleanup_attachment_delete_result'];
	}
	unset( $GLOBALS['external_cleanup_attachments'][ (int) $attachment_id ] );
	return (object) array( 'ID' => (int) $attachment_id );
}

final class External_Cleanup_WPDB {
	public $lock_available       = true;
	public $audit_failure        = false;
	public $after_audit_callback = null;
	public $references           = array();
	/**
	 * Current stored item and author image rows used by the audit fake.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	public $stored_image_rows = array(
		'items'   => array(),
		'authors' => array(),
	);
	/**
	 * Physical image-column names returned by the schema probe.
	 *
	 * @var array<string,array<int,string>>
	 */
	public $image_schemas = array(
		'items'   => array( 'id', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ),
		'authors' => array( 'id', 'photo_path', 'og_photo_path', 'photo_id', 'photo_gdrive_id', 'og_photo_id' ),
	);
	/**
	 * Optional malformed schema responses for the fake database.
	 *
	 * @var array<string,mixed>
	 */
	public $schema_results = array();
	/**
	 * Whether schema-query preparation should fail.
	 *
	 * @var bool
	 */
	public $schema_prepare_failure = false;
	/**
	 * Whether schema-query preparation should set a database diagnostic.
	 *
	 * @var bool
	 */
	public $schema_prepare_diagnostic = false;
	/**
	 * Whether the schema read should return false.
	 *
	 * @var bool
	 */
	public $schema_get_col_failure = false;
	/**
	 * Whether the schema read should throw.
	 *
	 * @var bool
	 */
	public $schema_get_col_throw = false;
	/**
	 * Whether the schema read should set a database diagnostic.
	 *
	 * @var bool
	 */
	public $schema_get_col_diagnostic = false;
	/**
	 * Whether the stored-reference count should return a configured result.
	 *
	 * @var bool
	 */
	public $stored_count_override = false;
	/**
	 * Configured result returned by the stored-reference count fake.
	 *
	 * @var mixed
	 */
	public $stored_count_result = null;
	/**
	 * Whether the stored-reference count should throw.
	 *
	 * @var bool
	 */
	public $stored_count_throw = false;
	/**
	 * Whether the stored-reference count should set a database diagnostic.
	 *
	 * @var bool
	 */
	public $stored_count_diagnostic = false;
	/**
	 * Whether stored-reference count preparation should fail.
	 *
	 * @var bool
	 */
	public $stored_prepare_failure = false;
	/**
	 * Whether stored-reference count preparation should set a diagnostic.
	 *
	 * @var bool
	 */
	public $stored_prepare_diagnostic = false;
	/**
	 * Canonical item-version rows used by the fixture.
	 *
	 * @var array<int,object>
	 */
	public $canonical_versions = array();
	/**
	 * Subtitle archive rows returned by the exact archive count query.
	 *
	 * @var int
	 */
	public $subtitle_archive_references = 0;
	/**
	 * Whether retired item-root source columns are unavailable.
	 *
	 * @var bool
	 */
	public $missing_root_schema = false;

	/**
	 * SQL queries received by the fake database.
	 *
	 * @var array<int,string>
	 */
	public $queries = array();
	/**
	 * Prepared SQL templates received by the fake database.
	 *
	 * @var array<int,string>
	 */
	public $prepare_calls = array();
	/**
	 * Prepared query arguments, keyed by the consumed SQL.
	 *
	 * @var array<string,array<int,mixed>>
	 */
	public $prepared_arguments = array();
	/**
	 * Whether the next preparation returns an unverifiable result.
	 *
	 * @var bool
	 */
	public $prepare_failure = false;
	/**
	 * Native database diagnostic simulated by the fixture.
	 *
	 * @var string
	 */
	public $last_error = '';

	public function prepare( $query, ...$args ) {
		$this->prepare_calls[] = (string) $query;
		if ( $this->prepare_failure ) {
			return false;
		}
		if ( false !== strpos( (string) $query, 'SELECT COUNT(*) FROM %i WHERE (' ) && in_array( $args[0] ?? null, array( 'wp_free_library_items', 'wp_free_library_authors' ), true ) ) {
			if ( $this->stored_prepare_failure ) {
				return false;
			}
			if ( $this->stored_prepare_diagnostic ) {
				$this->last_error = 'synthetic stored-reference prepare failure';
			}
		}
		if ( false !== strpos( (string) $query, 'SHOW COLUMNS' ) ) {
			if ( $this->schema_prepare_failure ) {
				return false;
			}
			if ( $this->schema_prepare_diagnostic ) {
				$this->last_error = 'synthetic schema prepare failure';
			}
		}
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$prepared_args = $args;
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[isd]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) {
						return '`' . $arg . '`';
					}
					if ( '%d' === $match[0] ) {
						return (string) (int) $arg;
					}
					return "'" . str_replace( "'", "''", (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		$this->prepared_arguments[ $query ] = $prepared_args;
		return $query;
	}

	/**
	 * Return the checked physical columns for one fixed item or author table.
	 *
	 * @param string $query Prepared SHOW COLUMNS statement.
	 * @param int    $column_offset Column index requested by wpdb.
	 * @return mixed
	 * @throws RuntimeException When the caller sends an unsupported schema query.
	 */
	public function get_col( $query, $column_offset = 0 ) {
		$this->queries[] = (string) $query;
		if ( 0 !== $column_offset || ! preg_match( '/\ASHOW COLUMNS FROM `?wp_free_library_(items|authors)`?\z/i', (string) $query, $match ) ) {
			throw new RuntimeException( 'Unexpected external image schema query.' );
		}
		if ( $this->schema_get_col_throw ) {
			throw new RuntimeException( 'Synthetic schema read failure.' );
		}
		if ( $this->schema_get_col_failure ) {
			return false;
		}
		if ( $this->schema_get_col_diagnostic ) {
			$this->last_error = 'synthetic schema read diagnostic';
		}
		$family = $match[1];
		return array_key_exists( $family, $this->schema_results )
			? $this->schema_results[ $family ]
			: $this->image_schemas[ $family ];
	}

	/**
	 * Simulate exact object-needle containment through extracted JSON arrays.
	 *
	 * @param mixed  $target Extracted cover object or array.
	 * @param object $needle Prepared single-property JSON object.
	 * @return bool
	 */
	private function cover_contains( $target, object $needle ): bool {
		if ( is_array( $target ) ) {
			foreach ( $target as $entry ) {
				if ( $this->cover_contains( $entry, $needle ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! is_object( $target ) ) {
			return false;
		}
		foreach ( get_object_vars( $needle ) as $key => $value ) {
			if ( ! property_exists( $target, $key ) || $target->$key !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Simulate the four consumed recovery-cover extraction paths only.
	 *
	 * @param object           $metadata Version metadata.
	 * @param string           $query Consumed prepared query.
	 * @param array<int,mixed> $args Recorded prepared arguments.
	 * @return bool
	 */
	private function recovery_cover_matches( object $metadata, string $query, array $args ): bool {
		$cover_objects = array();
		if ( false !== strpos( $query, "'$.pdf_replacement.prior_cover'" ) && is_object( $metadata->pdf_replacement ?? null ) ) {
			$cover_objects[] = $metadata->pdf_replacement->prior_cover ?? null;
		}
		if ( is_array( $metadata->pdf_replacement_history ?? null ) ) {
			foreach ( $metadata->pdf_replacement_history as $entry ) {
				if ( ! is_object( $entry ) ) {
					continue;
				}
				foreach ( array( 'prior_cover', 'prior_cover_retained' ) as $key ) {
					if ( false !== strpos( $query, "'$.pdf_replacement_history[*]." . $key . "'" ) ) {
						$cover_objects[] = $entry->$key ?? null;
					}
				}
				if ( false !== strpos( $query, "'$.pdf_replacement_history[*].prior_marker.prior_cover'" ) && is_object( $entry->prior_marker ?? null ) ) {
					$cover_objects[] = $entry->prior_marker->prior_cover ?? null;
				}
			}
		}
		foreach ( array_slice( $args, 7 ) as $encoded ) {
			$needle = json_decode( $encoded );
			if ( is_object( $needle ) && $this->cover_contains( $cover_objects, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	public function get_var( $query ) {
		$this->queries[] = (string) $query;
		if ( $this->missing_root_schema && preg_match( '/FROM\s+`?wp_free_library_items`?\b/i', (string) $query ) && preg_match( '/\b(?:source_type|source_value|subtitle_source_type|subtitle_source_value)\b/i', (string) $query ) ) {
			throw new RuntimeException( 'Retired item-root source columns were queried.' );
		}
		if ( false !== strpos( $query, 'GET_LOCK' ) ) {
			return $this->lock_available ? '1' : '0';
		}
		if ( false !== strpos( $query, 'RELEASE_LOCK' ) ) {
			return '1';
		}
		if ( false !== strpos( (string) $query, 'source_metadata LIKE' ) ) {
			return $this->subtitle_archive_references;
		}
		if ( preg_match( '/\ASELECT COUNT\(\*\) FROM `?wp_free_library_(items|authors)`? WHERE /i', trim( (string) $query ), $match ) ) {
			$family = $match[1];
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id', 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) as $marker ) {
				if ( preg_match( '/`' . preg_quote( $marker, '/' ) . '`/i', (string) $query ) && ! in_array( $marker, $this->image_schemas[ $family ], true ) ) {
					throw new RuntimeException( 'A marker column absent from the physical schema was queried.' );
				}
			}
			if ( $this->stored_count_throw ) {
				throw new RuntimeException( 'Synthetic stored-reference count failure.' );
			}
			if ( $this->stored_count_override ) {
				if ( $this->stored_count_diagnostic ) {
					$this->last_error = 'synthetic stored-reference count diagnostic';
				}
				return $this->stored_count_result;
			}
			$args                    = $this->prepared_arguments[ $query ] ?? array();
			$source                  = $args[2] ?? null;
			$count                   = (int) ( $this->references[ $family . ':' . (string) $source ] ?? 0 );
			$source_rows             = $this->stored_image_rows[ $family ] ?? array();
			$source_row_count        = count( $source_rows );
			$prepared_argument_count = count( $args );
			for ( $row_index = 0; $row_index < $source_row_count; ++$row_index ) {
				$row     = $source_rows[ $row_index ];
				$matched = false;
				for ( $argument_index = 1; $argument_index < $prepared_argument_count; $argument_index += 2 ) {
					$column = $args[ $argument_index ];
					$value  = $args[ $argument_index + 1 ] ?? null;
					$actual = $row[ $column ] ?? null;
					if ( null !== $actual && (string) $actual === (string) $value ) {
						$matched = true;
						break;
					}
				}
				if ( $matched ) {
					++$count;
				}
			}
			if ( $this->stored_count_diagnostic ) {
				$this->last_error = 'synthetic stored-reference count diagnostic';
			}
			if ( 'authors' === $family && is_callable( $this->after_audit_callback ) ) {
				$callback                   = $this->after_audit_callback;
				$this->after_audit_callback = null;
				$callback();
			}
			return $count;
		}
		if ( $this->audit_failure && false !== strpos( $query, 'free_library_item_versions' ) ) {
			return null;
		}
		if ( false !== strpos( $query, 'free_library_item_versions' ) && false !== strpos( $query, 'JSON_EXTRACT' ) ) {
			$args     = $this->prepared_arguments[ $query ];
			$provider = $args[1];
			$source   = $args[2];
			$count    = (int) ( $this->references[ $source ] ?? 0 );
			foreach ( $this->canonical_versions as $version ) {
				$direct   = (string) ( $version->source_type ?? '' ) === $provider && (string) ( $version->source_value ?? '' ) === $source;
				$metadata = (string) ( $version->source_metadata ?? '' );
				$decoded  = '' === $metadata ? null : json_decode( $metadata );
				$unknown  = '' !== $metadata && ! is_object( $decoded );
				$original = is_object( $decoded ) && ( $decoded->original_source_type ?? null ) === $provider && (string) ( $decoded->original_source_value ?? '' ) === $source;
				$marker   = is_object( $decoded ) && is_object( $decoded->legacy_translation ?? null ) && ( $decoded->legacy_translation->source_type ?? null ) === $provider && (string) ( $decoded->legacy_translation->source_value ?? '' ) === $source;
				$cover    = is_object( $decoded ) && $this->recovery_cover_matches( $decoded, $query, $args );
				if ( $direct || $original || $marker || $unknown || $cover ) {
					++$count;
				}
			}
			return $count;
		}
		if ( preg_match_all( "/'([A-Za-z0-9._-]+)'/", (string) $query, $matches ) ) {
			$source = end( $matches[1] );
			if ( false !== strpos( $query, 'free_library_item_versions' ) ) {
				$count = (int) ( $this->references[ $source ] ?? 0 );
				return $count;
			}
		}
		return 0;
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self(); }
	/**
	 * Resolve only current production table families in the fixture.
	 *
	 * @param string $name Table alias.
	 * @return string
	 */
	public function get_table_name( $name ) {
		if ( 'translations' === $name ) {
			throw new RuntimeException( 'Retired translation table was queried.' );
		}
		return 'wp_free_library_' . $name;
	}
}

final class Free_Library_Google_Drive_API {
	public static $instance;
	public $authorized    = true;
	public $delete_result = true;
	public $throw         = false;
	public $deleted       = array();

	public static function instance() {
		return self::$instance; }
	public function is_authorized() {
		return $this->authorized; }
	public function delete_file( $source ) {
		$this->deleted[] = (string) $source;
		if ( $this->throw ) {
			throw new RuntimeException( 'provider detail must not escape' );
		}
		return $this->delete_result;
	}
}

function external_cleanup_assert( $condition, $message ) {
	++$GLOBALS['external_cleanup_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

function external_cleanup_reset(): void {
	$GLOBALS['external_cleanup_options']                  = array();
	$GLOBALS['external_cleanup_update_mode']              = 'normal';
	$GLOBALS['external_cleanup_scheduled']                = array();
	$GLOBALS['external_cleanup_attachments']              = array();
	$GLOBALS['external_cleanup_attachment_delete_result'] = true;
	$GLOBALS['external_cleanup_attachment_delete_calls']  = 0;
	$GLOBALS['external_cleanup_json_failure']             = false;
	$GLOBALS['wpdb']                                      = new External_Cleanup_WPDB();
	Free_Library_Google_Drive_API::$instance              = new Free_Library_Google_Drive_API();
}

function external_cleanup_queue(): array {
	return $GLOBALS['external_cleanup_options'][ Free_Library_External_Media_Cleanup::QUEUE_OPTION ] ?? array();
}

/**
 * Run one durable cleanup job and assert a failed reference audit is retryable.
 *
 * @param string $provider Fixed cleanup provider.
 * @param string $source Exact provider value.
 * @param string $label Failure case description.
 * @return void
 */
function external_cleanup_assert_failed_audit_job( $provider, $source, $label ): void {
	if ( 'google_drive' === $provider ) {
		$key = (string) $source;
		Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( $source, 'schema proof fixture' );
		$result = Free_Library_External_Media_Cleanup::process_google_drive_id( $source, true );
	} else {
		$key = 'media_library_id:' . (string) $source;
		Free_Library_External_Media_Cleanup::enqueue_media_library_staging( (int) $source, 'schema proof fixture', 0 );
		$result = Free_Library_External_Media_Cleanup::process_media_library_id( (int) $source, true );
	}
	$job = external_cleanup_queue()[ $key ] ?? array();
	external_cleanup_assert(
		is_wp_error( $result )
		&& 'external_media_cleanup_audit_failed' === $result->get_error_code()
		&& 'Provider references could not be verified; cleanup was deferred.' === $result->get_error_message(),
		$label . ' must return the existing finite audit error.'
	);
	external_cleanup_assert(
		1 === ( $job['attempts'] ?? 0 )
		&& 'Provider references could not be verified; cleanup was deferred.' === ( $job['last_error'] ?? '' )
		&& isset( $GLOBALS['external_cleanup_scheduled'][ Free_Library_External_Media_Cleanup::RETRY_HOOK ] )
		&& array() === Free_Library_Google_Drive_API::$instance->deleted
		&& 0 === $GLOBALS['external_cleanup_attachment_delete_calls'],
		$label . ' must retain a retryable job without provider or attachment deletion.'
	);
}

external_cleanup_reset();
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-external-media-cleanup.php';

$query_count_before_unknown_schema   = count( $GLOBALS['wpdb']->queries );
$prepare_count_before_unknown_schema = count( $GLOBALS['wpdb']->prepare_calls );
$unknown_schema                      = Free_Library_Image_Marker_Schema::present_columns( 'item_versions' );
external_cleanup_assert(
	is_wp_error( $unknown_schema )
	&& 'library_image_marker_schema_unavailable' === $unknown_schema->get_error_code()
	&& '' === $unknown_schema->get_error_message()
	&& count( $GLOBALS['wpdb']->queries ) === $query_count_before_unknown_schema
	&& count( $GLOBALS['wpdb']->prepare_calls ) === $prepare_count_before_unknown_schema,
	'Unknown table families must fail with the internal empty-message error before SQL.'
);

$GLOBALS['wpdb']->image_schemas['items'] = array( 'id', 'thumbnail_path', 'og_image_path' );
external_cleanup_assert(
	array() === Free_Library_Image_Marker_Schema::present_columns( 'items' ),
	'A valid table with all optional item markers absent must return an empty marker list.'
);
$GLOBALS['wpdb']->schema_results['authors'] = array( 'og_photo_id', 'photo_path', 'photo_id', 'id', 'og_photo_path' );
external_cleanup_assert(
	array( 'photo_id', 'og_photo_id' ) === Free_Library_Image_Marker_Schema::present_columns( 'authors' ),
	'Present author markers must be returned in fixed order, independent of schema order.'
);
$GLOBALS['wpdb']->schema_results['items'] = array( 'id', 'thumbnail_path' );

$required_schema_failure = Free_Library_Image_Marker_Schema::present_columns( 'items' );
external_cleanup_assert(
	is_wp_error( $required_schema_failure )
	&& 'library_image_marker_schema_unavailable' === $required_schema_failure->get_error_code()
	&& '' === $required_schema_failure->get_error_message(),
	'Missing required canonical columns must use the empty-message internal schema error.'
);

external_cleanup_reset();
$GLOBALS['wpdb']->references['all-count-drive']         = 2;
$GLOBALS['wpdb']->references['items:all-count-drive']   = 1;
$GLOBALS['wpdb']->references['authors:all-count-drive'] = 0;
$GLOBALS['wpdb']->subtitle_archive_references           = 3;
$all_references = Free_Library_External_Media_Cleanup::count_all_source_references( 'google_drive', 'all-count-drive' );
external_cleanup_assert(
	6 === $all_references,
	'The public all-source API must sum canonical, stored-image and subtitle-archive references exactly.'
);
$invalid_provider_audit = Free_Library_External_Media_Cleanup::count_all_source_references( 'other_provider', 'valid-source' );
$invalid_source_audit   = Free_Library_External_Media_Cleanup::count_all_source_references( 'google_drive', '../invalid-source' );
external_cleanup_assert(
	is_wp_error( $invalid_provider_audit )
	&& is_wp_error( $invalid_source_audit )
	&& 'external_media_cleanup_audit_failed' === $invalid_provider_audit->get_error_code()
	&& 'external_media_cleanup_audit_failed' === $invalid_source_audit->get_error_code()
	&& 'Provider references could not be verified; cleanup was deferred.' === $invalid_provider_audit->get_error_message()
	&& 'Provider references could not be verified; cleanup was deferred.' === $invalid_source_audit->get_error_message(),
	'The public all-source API must preserve finite errors for invalid provider and source inputs.'
);

external_cleanup_reset();

external_cleanup_assert(
	'free_library_external_media_cleanup_queue' === Free_Library_External_Media_Cleanup::QUEUE_OPTION,
	'The persisted cleanup option key must remain stable across upgrades.'
);

$invalid = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( '../secret', 'test' );
external_cleanup_assert( is_wp_error( $invalid ) && 'external_media_cleanup_source_invalid' === $invalid->get_error_code() && array() === external_cleanup_queue(), 'Invalid provider references must fail before queue writes.' );

external_cleanup_reset();
$drive_boundary_id     = str_repeat( 'A', 255 );
$drive_boundary_result = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $drive_boundary_id, str_repeat( 'a!', 81 ), -9 );
$drive_boundary_job    = external_cleanup_queue()[ $drive_boundary_id ] ?? array();
$expected_queue_fields = array(
	'provider',
	'source_value',
	'mode',
	'reason',
	'owner_id',
	'created_at',
	'not_before',
	'attempts',
	'last_attempt_at',
	'last_error',
);
external_cleanup_assert(
	true === $drive_boundary_result
	&& 255 === strlen( $drive_boundary_job['source_value'] ?? '' )
	&& str_repeat( 'a', 80 ) === ( $drive_boundary_job['reason'] ?? '' )
	&& 0 === ( ( $drive_boundary_job['not_before'] ?? 0 ) - ( $drive_boundary_job['created_at'] ?? 0 ) )
		&& array_keys( $drive_boundary_job ) === $expected_queue_fields,
	'Drive-ID, reason, delay and exact queue-entry normalization must preserve the bounded postimage.'
);
$oversized_drive = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( str_repeat( 'd', 256 ), 'too long' );
external_cleanup_assert( is_wp_error( $oversized_drive ) && 'external_media_cleanup_source_invalid' === $oversized_drive->get_error_code(), 'Drive identifiers above 255 ASCII characters must remain invalid.' );
$numeric_drive = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 123, 'numeric compatibility input' );
external_cleanup_assert( true === $numeric_drive && '123' === ( external_cleanup_queue()['123']['source_value'] ?? '' ), 'Public Drive inputs must retain integer-to-string compatibility normalization.' );

external_cleanup_reset();
$string_attachment = Free_Library_External_Media_Cleanup::enqueue_media_library_staging( '42', 'string attachment', 0 );
$zero_attachment   = Free_Library_External_Media_Cleanup::enqueue_media_library_staging( '0', 'zero attachment', 0 );
external_cleanup_assert(
	true === $string_attachment
	&& '42' === ( external_cleanup_queue()['media_library_id:42']['source_value'] ?? '' )
	&& is_wp_error( $zero_attachment )
	&& 'external_media_cleanup_source_invalid' === $zero_attachment->get_error_code(),
	'Attachment inputs must retain positive-decimal validation while accepting numeric-string compatibility values.'
);

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard( 'default-orphan-delay', 'default orphan delay' );
Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( 'default-staging-delay', 'default staging delay' );
Free_Library_External_Media_Cleanup::enqueue_media_library_staging( '77', 'numeric delay', '17' );
$delay_queue = external_cleanup_queue();
external_cleanup_assert(
	300 === ( ( $delay_queue['default-orphan-delay']['not_before'] ?? 0 ) - ( $delay_queue['default-orphan-delay']['created_at'] ?? 0 ) )
	&& 86400 === ( ( $delay_queue['default-staging-delay']['not_before'] ?? 0 ) - ( $delay_queue['default-staging-delay']['created_at'] ?? 0 ) )
	&& 17 === ( ( $delay_queue['media_library_id:77']['not_before'] ?? 0 ) - ( $delay_queue['media_library_id:77']['created_at'] ?? 0 ) ),
	'Orphan, staging and numeric-string delays must retain their existing default and integer-cast windows.'
);

external_cleanup_reset();
$process_limit_queue = array();
for ( $queue_index = 1; $queue_index <= 101; $queue_index++ ) {
	$process_limit_queue[ 'process-limit-' . $queue_index ] = $queue_index;
}
$GLOBALS['external_cleanup_options'][ Free_Library_External_Media_Cleanup::QUEUE_OPTION ] = $process_limit_queue;
$default_limit_stats = Free_Library_External_Media_Cleanup::process_pending();
$upper_limit_stats   = Free_Library_External_Media_Cleanup::process_pending( '101' );
$lower_limit_stats   = Free_Library_External_Media_Cleanup::process_pending( 0 );
external_cleanup_assert(
	20 === $default_limit_stats['scanned']
	&& 100 === $upper_limit_stats['scanned']
	&& 1 === $lower_limit_stats['scanned']
	&& 101 === $lower_limit_stats['pending']
	&& 0 === $lower_limit_stats['deleted'],
	'Pending processing must preserve its default, integer-cast and bounded batch counts while retaining every zero-reference entry.'
);

external_cleanup_reset();
$queued = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'old-drive-1', 'batch encryption source' );
$queue  = external_cleanup_queue();
external_cleanup_assert( true === $queued && isset( $queue['old-drive-1'] ) && 'retire_when_unreferenced' === $queue['old-drive-1']['mode'], 'Retirement intent must be durably normalized under the provider ID.' );
external_cleanup_assert( ! empty( $GLOBALS['external_cleanup_scheduled'][ Free_Library_External_Media_Cleanup::RETRY_HOOK ] ), 'Enqueue must schedule a focused retry.' );
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'old-drive-1', 'duplicate' );
external_cleanup_assert( 1 === count( external_cleanup_queue() ), 'Duplicate retirement intent must be idempotent.' );

$GLOBALS['wpdb']->references['old-drive-1'] = 1;
$referenced                                 = Free_Library_External_Media_Cleanup::process_google_drive_id( 'old-drive-1', true );
external_cleanup_assert( 'referenced' === $referenced['status'] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['old-drive-1'] ), 'A retirement job must retain any still-referenced provider object.' );

$GLOBALS['wpdb']->references['old-drive-1']             = 0;
Free_Library_Google_Drive_API::$instance->delete_result = new WP_Error( 'provider_failed', 'private provider detail' );
$deferred = Free_Library_External_Media_Cleanup::process_google_drive_id( 'old-drive-1', true );
external_cleanup_assert(
	'deferred' === $deferred['status']
	&& 'reference_write_coordination_required' === $deferred['reason']
	&& array() === Free_Library_Google_Drive_API::$instance->deleted
	&& isset( external_cleanup_queue()['old-drive-1'] )
	&& 0 === external_cleanup_queue()['old-drive-1']['attempts'],
	'A fresh zero-reference audit must retain the retirement job without calling the provider or recording a fake deletion.'
);

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'legacy-main-drive', 'converted main source' );
$GLOBALS['wpdb']->missing_root_schema  = true;
$GLOBALS['wpdb']->canonical_versions[] = (object) array(
	'file_type'       => 'video',
	'version_role'    => 'main',
	'source_type'     => 'local_file',
	'source_value'    => 'free-library/items/main-source.mp4',
	'source_metadata' => '{"original_source_type":"google_drive","original_source_value":"legacy-main-drive"}',
);
external_cleanup_assert(
	'referenced' === Free_Library_External_Media_Cleanup::process_google_drive_id( 'legacy-main-drive', true )['status']
	&& array() === Free_Library_Google_Drive_API::$instance->deleted
	&& isset( external_cleanup_queue()['legacy-main-drive'] ),
	'A converted main original in canonical source_metadata must prevent provider retirement when item-root source columns are unavailable.'
);

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'legacy-subtitle-drive', 'converted subtitle source' );
$GLOBALS['wpdb']->missing_root_schema  = true;
$GLOBALS['wpdb']->canonical_versions[] = (object) array(
	'file_type'       => 'subtitle',
	'version_role'    => 'subtitle',
	'source_type'     => 'local_file',
	'source_value'    => 'free-library/items/subtitle-source.vtt',
	'source_metadata' => '{"original_source_type":"google_drive","original_source_value":"legacy-subtitle-drive"}',
);
external_cleanup_assert(
	'referenced' === Free_Library_External_Media_Cleanup::process_google_drive_id( 'legacy-subtitle-drive', true )['status']
	&& array() === Free_Library_Google_Drive_API::$instance->deleted
	&& isset( external_cleanup_queue()['legacy-subtitle-drive'] ),
	'A converted subtitle original in canonical source_metadata must prevent provider retirement when item-root source columns are unavailable.'
);

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'racy-drive', 'concurrent canonical writer' );
$GLOBALS['wpdb']->after_audit_callback          = static function () {
	$GLOBALS['wpdb']->references['racy-drive'] = 1;
};
Free_Library_Google_Drive_API::$instance->throw = true;
$racy = Free_Library_External_Media_Cleanup::process_google_drive_id( 'racy-drive', true );
external_cleanup_assert( 'deferred' === $racy['status'] && 'reference_write_coordination_required' === $racy['reason'] && 1 === $GLOBALS['wpdb']->references['racy-drive'] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['racy-drive'] ), 'A reference appearing immediately after the fresh audit must not trigger provider deletion.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard( 'new-drive-1', 'uncommitted replacement', 600 );
$scheduled_before_force = $GLOBALS['external_cleanup_scheduled'][ Free_Library_External_Media_Cleanup::RETRY_HOOK ];
$deferred               = Free_Library_External_Media_Cleanup::process_google_drive_id( 'new-drive-1' );
external_cleanup_assert( 'deferred' === $deferred['status'] && $scheduled_before_force === $GLOBALS['external_cleanup_scheduled'][ Free_Library_External_Media_Cleanup::RETRY_HOOK ] && array() === Free_Library_Google_Drive_API::$instance->deleted, 'An orphan guard must respect its grace period without adding an immediate retry.' );
$guard_deleted = Free_Library_External_Media_Cleanup::process_google_drive_id( 'new-drive-1', true );
external_cleanup_assert( 'deferred' === $guard_deleted['status'] && 'reference_write_coordination_required' === $guard_deleted['reason'] && $scheduled_before_force === $GLOBALS['external_cleanup_scheduled'][ Free_Library_External_Media_Cleanup::RETRY_HOOK ] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['new-drive-1'] ), 'Forced timing must not bypass deletion containment or add an immediate retry for an unreferenced replacement guard.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard( 'new-drive-2', 'uncommitted replacement', 0 );
$GLOBALS['wpdb']->references['new-drive-2'] = 1;
$committed                                  = Free_Library_External_Media_Cleanup::process_google_drive_id( 'new-drive-2', true );
external_cleanup_assert( 'committed' === $committed['status'] && array() === Free_Library_Google_Drive_API::$instance->deleted && ! isset( external_cleanup_queue()['new-drive-2'] ), 'A referenced orphan guard proves commit and must be removed without provider deletion.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard( 'new-drive-3', 'uncommitted replacement', 0 );
$ack = Free_Library_External_Media_Cleanup::acknowledge_google_drive_reference( 'new-drive-3' );
external_cleanup_assert( true === $ack && array() === external_cleanup_queue(), 'A successful canonical commit may acknowledge and remove its orphan guard immediately.' );
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'old-drive-3', 'source' );
$wrong_ack = Free_Library_External_Media_Cleanup::acknowledge_google_drive_reference( 'old-drive-3' );
external_cleanup_assert( is_wp_error( $wrong_ack ) && 'external_media_cleanup_mode_mismatch' === $wrong_ack->get_error_code() && isset( external_cleanup_queue()['old-drive-3'] ), 'Acknowledgement must never discard a retirement job.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_options'][ Free_Library_External_Media_Cleanup::QUEUE_OPTION ] = array( 'legacy-drive' => 1234 );
$legacy = Free_Library_External_Media_Cleanup::process_google_drive_id( 'legacy-drive', true );
external_cleanup_assert( 'deferred' === $legacy['status'] && 'reference_write_coordination_required' === $legacy['reason'] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['legacy-drive'] ), 'Legacy timestamp-only queue entries must remain retry-compatible and retained under the deletion containment.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_options'][ Free_Library_External_Media_Cleanup::QUEUE_OPTION ] = 'corrupt';
$malformed = Free_Library_External_Media_Cleanup::process_pending();
external_cleanup_assert( 1 === $malformed['failed'] && array() === Free_Library_Google_Drive_API::$instance->deleted, 'Malformed queue state must fail closed without provider calls or silent reset.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_update_mode'] = 'commit_false';
$ambiguous_write                         = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'commit-false-drive', 'ambiguous write' );
external_cleanup_assert( true === $ambiguous_write && isset( external_cleanup_queue()['commit-false-drive'] ), 'An update_option false result must be accepted only after exact committed read-back.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_update_mode'] = 'fail';
$write_failure                           = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'write-failed-drive', 'write failure' );
external_cleanup_assert( is_wp_error( $write_failure ) && 'external_media_cleanup_queue_write_failed' === $write_failure->get_error_code() && array() === external_cleanup_queue(), 'A genuinely unpersisted queue entry must block the caller before a reference move.' );

external_cleanup_reset();
$GLOBALS['wpdb']->lock_available = false;
$busy                            = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'busy-drive', 'busy' );
external_cleanup_assert( is_wp_error( $busy ) && 'external_media_cleanup_queue_busy' === $busy->get_error_code(), 'Concurrent queue mutation must fail visibly when its serialization lock is unavailable.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'false-delete-drive', 'strict provider result' );
Free_Library_Google_Drive_API::$instance->delete_result = false;
$false_delete = Free_Library_External_Media_Cleanup::process_google_drive_id( 'false-delete-drive', true );
external_cleanup_assert( 'deferred' === $false_delete['status'] && 'reference_write_coordination_required' === $false_delete['reason'] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['false-delete-drive'] ), 'A provider false result must remain uncalled while the deletion containment is active.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'throw-drive', 'throwing provider' );
Free_Library_Google_Drive_API::$instance->throw = true;
$throwing                                       = Free_Library_External_Media_Cleanup::process_google_drive_id( 'throw-drive', true );
external_cleanup_assert( 'deferred' === $throwing['status'] && 'reference_write_coordination_required' === $throwing['reason'] && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['throw-drive'] ), 'A throwing provider must remain uncalled while the deletion containment is active.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'audit-drive', 'audit failure' );
$GLOBALS['wpdb']->audit_failure = true;
$audit                          = Free_Library_External_Media_Cleanup::process_google_drive_id( 'audit-drive', true );
external_cleanup_assert( is_wp_error( $audit ) && 'external_media_cleanup_audit_failed' === $audit->get_error_code() && array() === Free_Library_Google_Drive_API::$instance->deleted && isset( external_cleanup_queue()['audit-drive'] ), 'Any incomplete reference audit must defer provider deletion.' );
$audit_queries = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		static function ( $query ) {
			return false !== strpos( $query, 'SELECT COUNT(*)' );
		}
	)
);
external_cleanup_assert( 1 === count( $audit_queries ) && false !== strpos( $audit_queries[0], 'free_library_item_versions' ), 'Reference auditing must stop immediately after the first unverifiable query.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'remove-failure-drive', 'queue removal failure' );
$GLOBALS['external_cleanup_update_mode'] = 'fail';
$remove_failure                          = Free_Library_External_Media_Cleanup::process_google_drive_id( 'remove-failure-drive', true );
external_cleanup_assert( 'deferred' === $remove_failure['status'] && 'reference_write_coordination_required' === $remove_failure['reason'] && isset( external_cleanup_queue()['remove-failure-drive'] ) && array() === Free_Library_Google_Drive_API::$instance->deleted, 'Queue-write failures cannot bypass deletion containment or trigger provider deletion.' );

external_cleanup_reset();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'pending-one', 'batch' );
Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard( 'pending-two', 'guard', 600 );
$GLOBALS['wpdb']->references['pending-one'] = 1;
$stats                                      = Free_Library_External_Media_Cleanup::process_pending( 2 );
external_cleanup_assert( 2 === $stats['scanned'] && 1 === $stats['referenced'] && 1 === $stats['deferred'] && 2 === $stats['pending'], 'Bounded queue processing must distinguish referenced retirement from deferred guard work.' );

external_cleanup_reset();
foreach ( array( 'managed-a', 'managed-b', 'managed-c' ) as $managed_source ) {
	Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $managed_source, 'round robin', 0 );
	$GLOBALS['wpdb']->references[ $managed_source ] = 1;
}
$round_one = Free_Library_External_Media_Cleanup::process_pending( 2 );
external_cleanup_assert( 2 === $round_one['referenced'] && array( 'managed-c', 'managed-a', 'managed-b' ) === array_keys( external_cleanup_queue() ), 'A bounded pass must rotate surviving managed jobs behind untouched work.' );
$round_two = Free_Library_External_Media_Cleanup::process_pending( 1 );
external_cleanup_assert( 1 === $round_two['referenced'] && array( 'managed-a', 'managed-b', 'managed-c' ) === array_keys( external_cleanup_queue() ), 'Long-lived referenced jobs must not starve later cleanup entries.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_attachments'][42] = true;
$attachment_staged                           = Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'auxiliary cover attachment', 600 );
$attachment_queue                            = external_cleanup_queue();
external_cleanup_assert(
	true === $attachment_staged
	&& isset( $attachment_queue['media_library_id:42'] )
	&& 'media_library_id' === $attachment_queue['media_library_id:42']['provider']
	&& 71 === $attachment_queue['media_library_id:42']['owner_id'],
	'A generated WordPress attachment must receive a provider-qualified, owner-attributed managed staging record.'
);
$attachment_deferred = Free_Library_External_Media_Cleanup::process_media_library_id( 42 );
external_cleanup_assert( 'deferred' === $attachment_deferred['status'] && isset( $GLOBALS['external_cleanup_attachments'][42] ), 'Attachment staging must preserve the asset during its claim window.' );
$GLOBALS['wpdb']->references['items:42'] = 1;
$attachment_referenced                   = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
external_cleanup_assert( 'referenced' === $attachment_referenced['status'] && isset( external_cleanup_queue()['media_library_id:42'] ), 'A managed auxiliary attachment must retain its ownership journal while any canonical item field references it.' );
unset( $GLOBALS['wpdb']->references['items:42'] );
$attachment_retained = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
external_cleanup_assert( 'deferred' === $attachment_retained['status'] && 'reference_write_coordination_required' === $attachment_retained['reason'] && 0 === $GLOBALS['external_cleanup_attachment_delete_calls'] && isset( $GLOBALS['external_cleanup_attachments'][42] ) && isset( external_cleanup_queue()['media_library_id:42'] ), 'An unreferenced managed attachment must remain staged until canonical writer coordination exists.' );

external_cleanup_reset();
$GLOBALS['external_cleanup_attachments'][43] = true;
Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 43, 'strict attachment deletion', 0 );
$GLOBALS['external_cleanup_attachment_delete_result'] = false;
$attachment_delete_failed                             = Free_Library_External_Media_Cleanup::process_media_library_id( 43, true );
external_cleanup_assert( 'deferred' === $attachment_delete_failed['status'] && 'reference_write_coordination_required' === $attachment_delete_failed['reason'] && 0 === $GLOBALS['external_cleanup_attachment_delete_calls'] && isset( external_cleanup_queue()['media_library_id:43'] ) && isset( $GLOBALS['external_cleanup_attachments'][43] ), 'WordPress attachment deletion must remain uncalled and the staged attachment retained.' );
$GLOBALS['external_cleanup_attachment_delete_result'] = new WP_Error( 'attachment_filter_failed', 'private attachment detail' );
$attachment_delete_error                              = Free_Library_External_Media_Cleanup::process_media_library_id( 43, true );
external_cleanup_assert( 'deferred' === $attachment_delete_error['status'] && 'reference_write_coordination_required' === $attachment_delete_error['reason'] && 0 === $GLOBALS['external_cleanup_attachment_delete_calls'] && isset( external_cleanup_queue()['media_library_id:43'] ) && isset( $GLOBALS['external_cleanup_attachments'][43] ), 'WordPress attachment filters and forced timing must not bypass deletion containment.' );

external_cleanup_reset();
$drive_staged = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( 'aux-drive-1', 'auxiliary cover', 600 );
$drive_job    = external_cleanup_queue()['aux-drive-1'] ?? array();
external_cleanup_assert( true === $drive_staged && 'retire_when_unreferenced' === ( $drive_job['mode'] ?? '' ) && 71 === ( $drive_job['owner_id'] ?? 0 ), 'Auxiliary Drive staging must remain a managed retirement record rather than a one-shot orphan guard.' );

$cover_envelopes = array(
	'live prior cover'          => static function ( $cover ) {
		return array( 'pdf_replacement' => array( 'prior_cover' => $cover ) );
	},
	'historical prior cover'    => static function ( $cover ) {
		return array( 'pdf_replacement_history' => array( array( 'prior_cover' => $cover ) ) );
	},
	'historical retained cover' => static function ( $cover ) {
		return array( 'pdf_replacement_history' => array( array( 'prior_cover_retained' => $cover ) ) );
	},
	'superseded marker cover'   => static function ( $cover ) {
		return array( 'pdf_replacement_history' => array( array( 'prior_marker' => array( 'prior_cover' => $cover ) ) ) );
	},
);
foreach ( $cover_envelopes as $label => $envelope ) {
	external_cleanup_reset();
	$GLOBALS['wpdb']->canonical_versions[] = (object) array(
		'source_metadata' => wp_json_encode( $envelope( array( 'thumbnail_gdrive_id' => 'recovery-cover-drive' ) ) ),
	);
	external_cleanup_assert( 1 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', 'recovery-cover-drive' ), 'Exact Drive references must be retained in ' . $label . '.' );
	Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( 'recovery-cover-drive', 'recovery reference', 0 );
	$result = Free_Library_External_Media_Cleanup::process_google_drive_id( 'recovery-cover-drive', true );
	external_cleanup_assert( 'referenced' === $result['status'] && isset( external_cleanup_queue()['recovery-cover-drive'] ) && array() === Free_Library_Google_Drive_API::$instance->deleted, 'A staged Drive cover must remain queued without provider deletion in ' . $label . '.' );
	foreach ( array( 'thumbnail_id', 'og_thumbnail_id' ) as $field ) {
		foreach ( array( 42, '42' ) as $typed_id ) {
			external_cleanup_reset();
			$GLOBALS['wpdb']->canonical_versions[] = (object) array(
				'source_metadata' => wp_json_encode( $envelope( array( $field => $typed_id ) ) ),
			);
			external_cleanup_assert( 1 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'media_library_id', '42' ), 'Integer and exact string attachment references must be retained for ' . $field . ' in ' . $label . '.' );
		}
	}
}

external_cleanup_reset();
$GLOBALS['external_cleanup_attachments'][42] = true;
$GLOBALS['wpdb']->canonical_versions[]       = (object) array( 'source_metadata' => '{"pdf_replacement_history":[{"prior_marker":{"prior_cover":{"og_thumbnail_id":42}}}]}' );
Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'recovery reference', 0 );
$result = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
external_cleanup_assert( 'referenced' === $result['status'] && isset( external_cleanup_queue()['media_library_id:42'] ) && isset( $GLOBALS['external_cleanup_attachments'][42] ) && 0 === $GLOBALS['external_cleanup_attachment_delete_calls'], 'A staged attachment cover must remain queued without attachment deletion.' );

foreach ( array( '42', '0', '-42', '9007199254740991', '-9007199254740991' ) as $numeric_drive ) {
	external_cleanup_reset();
	$GLOBALS['wpdb']->canonical_versions[] = (object) array( 'source_metadata' => wp_json_encode( $cover_envelopes['superseded marker cover']( array( 'thumbnail_gdrive_id' => (int) $numeric_drive ) ) ) );
	external_cleanup_assert( 1 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $numeric_drive ), 'Exactly representable numeric Drive IDs must retain their integer JSON equivalent.' );
}

foreach ( array( 'google_drive', 'media_library_id' ) as $provider ) {
	external_cleanup_reset();
	$uncertain = Free_Library_External_Media_Cleanup::count_canonical_source_references( $provider, '9007199254740992' );
	external_cleanup_assert( is_wp_error( $uncertain ) && array() === $GLOBALS['wpdb']->queries, 'Both provider families must retain IDs outside portable exact numeric comparison.' );
}

external_cleanup_reset();
$large_numeric_drive                   = '9223372036854775808';
$GLOBALS['wpdb']->canonical_versions[] = (object) array( 'source_metadata' => '{"pdf_replacement_history":[{"prior_cover":{"thumbnail_gdrive_id":9223372036854775808}}]}' );

$large_result = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $large_numeric_drive );
external_cleanup_assert( is_wp_error( $large_result ) && 'external_media_cleanup_audit_failed' === $large_result->get_error_code(), 'Integer-shaped Drive IDs outside the portable exact range must retain the asset with failed proof.' );
external_cleanup_assert( array() === $GLOBALS['wpdb']->queries, 'Uncertain numeric identity must refuse before executing a rounded comparison.' );

external_cleanup_reset();
$GLOBALS['wpdb']->canonical_versions = array(
	(object) array( 'source_metadata' => '{"unrelated":{"thumbnail_gdrive_id":"exact-drive"}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"unrelated":"exact-drive"}}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":"other-drive"}}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":"exact-drive-suffix"}}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"nested":{"thumbnail_gdrive_id":"exact-drive"}}}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement_history":[{"prior_marker":{"unrelated":{"thumbnail_gdrive_id":"exact-drive"}}}]}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":"exact-drive"},"pdf_replacement_history":{}}' ),
);
external_cleanup_assert( 0 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', 'exact-drive' ), 'Unrelated keys, other IDs, substrings and scalar cover values must not match a recovery tuple.' );
$GLOBALS['wpdb']->canonical_versions = array(
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"thumbnail_id":"042","og_thumbnail_id":420}}}' ),
	(object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":"42"}}}' ),
	(object) array( 'source_metadata' => '{"unrelated":{"thumbnail_id":42}}' ),
);
external_cleanup_assert( 0 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'media_library_id', '42' ), 'Attachment needles must preserve exact types/values and exclude Drive and unrelated fields.' );
$GLOBALS['wpdb']->canonical_versions = array( (object) array( 'source_metadata' => '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":42}}}' ) );
external_cleanup_assert( 0 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', '042' ), 'Leading-zero Drive strings must not alias a different integer identifier.' );
external_cleanup_assert( 0 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', '42.0' ), 'Decimal-shaped Drive strings must not alias an integer identifier.' );

external_cleanup_reset();
$GLOBALS['wpdb']->canonical_versions = array(
	(object) array(
		'source_type'     => 'google_drive',
		'source_value'    => 'multi-reference',
		'source_metadata' => '{"original_source_type":"google_drive","original_source_value":"multi-reference","legacy_translation":{"source_type":"google_drive","source_value":"multi-reference"},"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":"multi-reference"}},"pdf_replacement_history":[{"prior_cover":{"thumbnail_gdrive_id":"multi-reference"}},{"prior_cover_retained":{"thumbnail_gdrive_id":"multi-reference"}},{"prior_marker":{"prior_cover":{"thumbnail_gdrive_id":"multi-reference"}}}]}',
	),
);
external_cleanup_assert( 1 === Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', 'multi-reference' ), 'Several direct/original/legacy/recovery references on one version must count that version once.' );
$prepared_args = $GLOBALS['wpdb']->prepared_arguments[ $GLOBALS['wpdb']->queries[0] ];
external_cleanup_assert( 8 === count( $prepared_args ) && 'wp_free_library_item_versions' === $prepared_args[0] && '{"thumbnail_gdrive_id":"multi-reference"}' === $prepared_args[7], 'The query must prepare the canonical table identifier and exact JSON object needle.' );

foreach ( array(
	'google_drive'     => 'compat-source',
	'media_library_id' => '42',
) as $provider => $source ) {
	external_cleanup_reset();
	$original_metadata                   = array(
		'original_source_type'  => $provider,
		'original_source_value' => $source,
	);
	$legacy_metadata                     = array(
		'legacy_translation' => array(
			'source_type'  => $provider,
			'source_value' => $source,
		),
	);
	$GLOBALS['wpdb']->canonical_versions = array(
		(object) array(
			'source_type'  => $provider,
			'source_value' => $source,
		),
		(object) array( 'source_metadata' => wp_json_encode( $original_metadata ) ),
		(object) array( 'source_metadata' => wp_json_encode( $legacy_metadata ) ),
		(object) array( 'source_metadata' => '{invalid' ),
		(object) array( 'source_metadata' => '[]' ),
		(object) array( 'source_metadata' => 'null' ),
		(object) array( 'source_metadata' => '"scalar"' ),
		(object) array( 'source_metadata' => '' ),
		(object) array( 'source_metadata' => '{}' ),
	);
	external_cleanup_assert( 7 === Free_Library_External_Media_Cleanup::count_canonical_source_references( $provider, $source ), 'Direct/original/legacy and invalid/non-object root metadata retention must remain intact for both providers.' );
}

foreach ( array( 'encoding', 'prepare', 'query', 'diagnostic' ) as $failure_mode ) {
	external_cleanup_reset();
	$GLOBALS['external_cleanup_json_failure'] = 'encoding' === $failure_mode;
	$GLOBALS['wpdb']->prepare_failure         = 'prepare' === $failure_mode;
	$GLOBALS['wpdb']->audit_failure           = 'query' === $failure_mode;
	$GLOBALS['wpdb']->last_error              = 'diagnostic' === $failure_mode ? 'synthetic database failure' : '';
	$result                                   = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', 'failure-cover' );
	external_cleanup_assert( is_wp_error( $result ) && 'external_media_cleanup_audit_failed' === $result->get_error_code() && 'Provider references could not be verified; cleanup was deferred.' === $result->get_error_message(), 'Encoding/preparation/query failures must preserve the finite audit error.' );
	if ( 'encoding' === $failure_mode || 'prepare' === $failure_mode ) {
		external_cleanup_assert( array() === $GLOBALS['wpdb']->queries, 'Encoding/preparation failures must not consume an unverifiable SQL query.' );
	}
}

$marker_absence_cases = array(
	'thumbnail_gdrive_id' => array(
		'provider'        => 'google_drive',
		'family'          => 'items',
		'survivor_family' => 'authors',
		'survivor'        => 'photo_gdrive_id',
		'source'          => 'missing-item-drive',
	),
	'photo_gdrive_id'     => array(
		'provider'        => 'google_drive',
		'family'          => 'authors',
		'survivor_family' => 'items',
		'survivor'        => 'thumbnail_gdrive_id',
		'source'          => 'missing-author-drive',
	),
	'thumbnail_id'        => array(
		'provider'        => 'media_library_id',
		'family'          => 'items',
		'survivor_family' => 'items',
		'survivor'        => 'og_thumbnail_id',
		'source'          => '42',
	),
	'og_thumbnail_id'     => array(
		'provider'        => 'media_library_id',
		'family'          => 'items',
		'survivor_family' => 'items',
		'survivor'        => 'thumbnail_id',
		'source'          => '42',
	),
	'photo_id'            => array(
		'provider'        => 'media_library_id',
		'family'          => 'authors',
		'survivor_family' => 'authors',
		'survivor'        => 'og_photo_id',
		'source'          => '42',
	),
	'og_photo_id'         => array(
		'provider'        => 'media_library_id',
		'family'          => 'authors',
		'survivor_family' => 'authors',
		'survivor'        => 'photo_id',
		'source'          => '42',
	),
);
foreach ( $marker_absence_cases as $missing_marker => $case ) {
	external_cleanup_reset();
	$GLOBALS['wpdb']->image_schemas[ $case['family'] ] = array_values( array_diff( $GLOBALS['wpdb']->image_schemas[ $case['family'] ], array( $missing_marker ) ) );
	$needle = 'google_drive' === $case['provider'] ? $case['source'] : (int) $case['source'];
	$GLOBALS['wpdb']->stored_image_rows[ $case['survivor_family'] ][] = array( $case['survivor'] => $needle );
	if ( 'google_drive' === $case['provider'] ) {
		Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( $case['source'], 'missing marker fixture' );
		$result = Free_Library_External_Media_Cleanup::process_google_drive_id( $case['source'], true );
		$key    = $case['source'];
	} else {
		Free_Library_External_Media_Cleanup::enqueue_media_library_staging( (int) $case['source'], 'missing marker fixture', 0 );
		$result = Free_Library_External_Media_Cleanup::process_media_library_id( (int) $case['source'], true );
		$key    = 'media_library_id:' . $case['source'];
	}
	$count_queries        = array_values(
		array_filter(
			$GLOBALS['wpdb']->queries,
			static function ( $query ) {
				return preg_match( '/\ASELECT COUNT\(\*\) FROM `?wp_free_library_(?:items|authors)`? WHERE /i', (string) $query );
			}
		)
	);
	$survivor_count_query = false;
	foreach ( $count_queries as $query ) {
		if ( false !== strpos( $query, 'wp_free_library_' . $case['survivor_family'] ) && false !== strpos( $query, '`' . $case['survivor'] . '`' ) ) {
			$survivor_count_query = true;
		}
	}
	external_cleanup_assert(
		'referenced' === ( $result['status'] ?? '' )
		&& 1 === ( $result['references'] ?? 0 )
		&& isset( external_cleanup_queue()[ $key ] )
		&& $survivor_count_query,
		'A surviving image marker must still count after ' . $missing_marker . ' is physically absent.'
	);
	external_cleanup_assert(
		false === strpos( implode( "\n", $count_queries ), '`' . $missing_marker . '`' )
		&& array() === Free_Library_Google_Drive_API::$instance->deleted
		&& 0 === $GLOBALS['external_cleanup_attachment_delete_calls'],
		'An absent ' . $missing_marker . ' column must not appear in count SQL or trigger deletion.'
	);
}

foreach ( array(
	'google_drive'     => 'positive-drive',
	'media_library_id' => '42',
) as $provider => $source ) {
	external_cleanup_reset();
	if ( 'google_drive' === $provider ) {
		$GLOBALS['wpdb']->stored_image_rows['items'][]   = array( 'thumbnail_gdrive_id' => $source );
		$GLOBALS['wpdb']->stored_image_rows['authors'][] = array( 'photo_gdrive_id' => $source );
		Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( $source, 'present marker fixture' );
		$result = Free_Library_External_Media_Cleanup::process_google_drive_id( $source, true );
	} else {
		$GLOBALS['wpdb']->stored_image_rows['items'][]   = array(
			'thumbnail_id'    => 42,
			'og_thumbnail_id' => 42,
		);
		$GLOBALS['wpdb']->stored_image_rows['authors'][] = array(
			'photo_id'    => 42,
			'og_photo_id' => 42,
		);
		Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'present marker fixture', 0 );
		$result = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
	}
	external_cleanup_assert(
		'referenced' === ( $result['status'] ?? '' )
		&& 2 === ( $result['references'] ?? 0 ),
		'Present positive markers in both fixed table families must remain counted for ' . $provider . '.'
	);
}

foreach ( array(
	'google_drive'     => 'null-drive',
	'media_library_id' => '42',
) as $provider => $source ) {
	external_cleanup_reset();
	if ( 'google_drive' === $provider ) {
		$GLOBALS['wpdb']->stored_image_rows['items'][]   = array( 'thumbnail_gdrive_id' => null );
		$GLOBALS['wpdb']->stored_image_rows['authors'][] = array( 'photo_gdrive_id' => null );
		Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( $source, 'null marker fixture' );
		$result = Free_Library_External_Media_Cleanup::process_google_drive_id( $source, true );
	} else {
		$GLOBALS['wpdb']->stored_image_rows['items'][]   = array(
			'thumbnail_id'    => null,
			'og_thumbnail_id' => null,
		);
		$GLOBALS['wpdb']->stored_image_rows['authors'][] = array(
			'photo_id'    => null,
			'og_photo_id' => null,
		);
		Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'null marker fixture', 0 );
		$result = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
	}
	external_cleanup_assert(
		'deferred' === ( $result['status'] ?? '' )
		&& 'reference_write_coordination_required' === ( $result['reason'] ?? '' ),
		'NULL marker values must not compare equal to the provider source for ' . $provider . '.'
	);
}

$remove_all_markers = static function (): void {
	$GLOBALS['wpdb']->image_schemas['items']   = array( 'id', 'thumbnail_path', 'og_image_path' );
	$GLOBALS['wpdb']->image_schemas['authors'] = array( 'id', 'photo_path', 'og_photo_path' );
};

external_cleanup_reset();
$remove_all_markers();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'all-markers-absent', 'all markers absent' );
$no_drive_markers = Free_Library_External_Media_Cleanup::process_google_drive_id( 'all-markers-absent', true );
external_cleanup_assert(
	'deferred' === ( $no_drive_markers['status'] ?? '' )
	&& 'reference_write_coordination_required' === ( $no_drive_markers['reason'] ?? '' )
	&& isset( external_cleanup_queue()['all-markers-absent'] )
	&& array() === Free_Library_Google_Drive_API::$instance->deleted,
	'All absent image markers must still defer Drive cleanup and retain its durable job.'
);

external_cleanup_reset();
$remove_all_markers();
$GLOBALS['external_cleanup_attachments'][42] = true;
Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'all markers absent', 0 );
$no_attachment_markers = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
external_cleanup_assert(
	'deferred' === ( $no_attachment_markers['status'] ?? '' )
	&& 'reference_write_coordination_required' === ( $no_attachment_markers['reason'] ?? '' )
	&& isset( external_cleanup_queue()['media_library_id:42'] )
	&& isset( $GLOBALS['external_cleanup_attachments'][42] )
	&& 0 === $GLOBALS['external_cleanup_attachment_delete_calls'],
	'All absent image markers must defer attachment cleanup, retain its job and preserve the attachment.'
);

external_cleanup_reset();
$remove_all_markers();
Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'absent-schema-original', 'canonical original reference' );
$GLOBALS['wpdb']->canonical_versions[] = (object) array(
	'source_metadata' => '{"original_source_type":"google_drive","original_source_value":"absent-schema-original"}',
);
$absent_schema_original                = Free_Library_External_Media_Cleanup::process_google_drive_id( 'absent-schema-original', true );
external_cleanup_assert(
	'referenced' === ( $absent_schema_original['status'] ?? '' )
	&& isset( external_cleanup_queue()['absent-schema-original'] )
	&& array() === Free_Library_Google_Drive_API::$instance->deleted,
	'Canonical original metadata must keep protecting Drive sources after all physical markers are absent.'
);

external_cleanup_reset();
$remove_all_markers();
$GLOBALS['external_cleanup_attachments'][42] = true;
$GLOBALS['wpdb']->canonical_versions[]       = (object) array(
	'source_metadata' => '{"pdf_replacement":{"prior_cover":{"og_thumbnail_id":42}}}',
);
Free_Library_External_Media_Cleanup::enqueue_media_library_staging( 42, 'canonical prior cover reference', 0 );
$absent_schema_cover = Free_Library_External_Media_Cleanup::process_media_library_id( 42, true );
external_cleanup_assert(
	'referenced' === ( $absent_schema_cover['status'] ?? '' )
	&& isset( external_cleanup_queue()['media_library_id:42'] )
	&& isset( $GLOBALS['external_cleanup_attachments'][42] )
	&& 0 === $GLOBALS['external_cleanup_attachment_delete_calls'],
	'Canonical PDF prior-cover metadata must keep protecting attachments after all physical markers are absent.'
);

$schema_failures = array(
	'prepare failure'         => static function ( $wpdb ) {
		$wpdb->schema_prepare_failure = true;
	},
	'prepare diagnostic'      => static function ( $wpdb ) {
		$wpdb->schema_prepare_diagnostic = true;
	},
	'empty schema'            => static function ( $wpdb ) {
		$wpdb->schema_results['items'] = array();
	},
	'duplicate columns'       => static function ( $wpdb ) {
		$wpdb->schema_results['items'] = array( 'id', 'id', 'thumbnail_path', 'og_image_path' );
	},
	'missing required column' => static function ( $wpdb ) {
		$wpdb->schema_results['items'] = array( 'id', 'thumbnail_path' );
	},
	'malformed columns'       => static function ( $wpdb ) {
		$wpdb->schema_results['items'] = array( 'id', 'thumbnail_path', 42 );
	},
	'false schema result'     => static function ( $wpdb ) {
		$wpdb->schema_results['items'] = false;
	},
	'failed schema read'      => static function ( $wpdb ) {
		$wpdb->schema_get_col_failure = true;
	},
	'throwing schema read'    => static function ( $wpdb ) {
		$wpdb->schema_get_col_throw = true;
	},
	'schema read diagnostic'  => static function ( $wpdb ) {
		$wpdb->schema_get_col_diagnostic = true;
	},
);
foreach ( $schema_failures as $label => $configure_failure ) {
	external_cleanup_reset();
	$configure_failure( $GLOBALS['wpdb'] );
	external_cleanup_assert_failed_audit_job( 'google_drive', 'schema-failure-drive', $label );
	$canonical_prepare_index = false;
	$schema_prepare_index    = false;
	foreach ( $GLOBALS['wpdb']->prepare_calls as $prepare_index => $prepare_sql ) {
		if ( false === $canonical_prepare_index && false !== strpos( $prepare_sql, 'SELECT COUNT(*) FROM %i' ) ) {
			$canonical_prepare_index = $prepare_index;
		}
		if ( false === $schema_prepare_index && 'SHOW COLUMNS FROM %i' === $prepare_sql ) {
			$schema_prepare_index = $prepare_index;
		}
	}
	external_cleanup_assert(
		false !== $canonical_prepare_index
		&& false !== $schema_prepare_index
		&& $canonical_prepare_index < $schema_prepare_index,
		'The canonical reference count must precede the prepared schema proof for ' . $label . '.'
	);
}

$count_failures = array(
	'false count'              => array(
		'override' => true,
		'value'    => false,
	),
	'null count'               => array(
		'override' => true,
		'value'    => null,
	),
	'negative count'           => array(
		'override' => true,
		'value'    => -1,
	),
	'empty count'              => array(
		'override' => true,
		'value'    => '',
	),
	'noncanonical count'       => array(
		'override' => true,
		'value'    => '01',
	),
	'out of range count'       => array(
		'override' => true,
		'value'    => (string) PHP_INT_MAX . '0',
	),
	'floating count'           => array(
		'override' => true,
		'value'    => 1.5,
	),
	'throwing count'           => array(
		'throw' => true,
	),
	'count diagnostic'         => array(
		'override'   => true,
		'value'      => '0',
		'diagnostic' => true,
	),
	'count prepare failure'    => array(
		'prepare_failure' => true,
	),
	'count prepare diagnostic' => array(
		'prepare_diagnostic' => true,
	),
);
foreach ( $count_failures as $label => $failure ) {
	external_cleanup_reset();
	$GLOBALS['wpdb']->stored_count_override     = $failure['override'] ?? false;
	$GLOBALS['wpdb']->stored_count_result       = $failure['value'] ?? null;
	$GLOBALS['wpdb']->stored_count_throw        = $failure['throw'] ?? false;
	$GLOBALS['wpdb']->stored_count_diagnostic   = $failure['diagnostic'] ?? false;
	$GLOBALS['wpdb']->stored_prepare_failure    = $failure['prepare_failure'] ?? false;
	$GLOBALS['wpdb']->stored_prepare_diagnostic = $failure['prepare_diagnostic'] ?? false;
	external_cleanup_assert_failed_audit_job( 'media_library_id', '42', $label );
	external_cleanup_assert( in_array( 'SHOW COLUMNS FROM %i', $GLOBALS['wpdb']->prepare_calls, true ), 'Stored-count failure must occur after the canonical audit and checked schema proof: ' . $label . '.' );
}

// A full list takes nothing more and stays as it is.
external_cleanup_reset();
$one = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'boundary-file-000000', 'boundary' );
external_cleanup_assert( true === $one, 'The first entry of the boundary fixture is accepted.' );
$entry = current( get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION ) );
$queue = array();
for ( $number = 1; $number < Free_Library_External_Media_Cleanup::MAX_QUEUE_ITEMS; $number++ ) {
	$entry['source_value']           = sprintf( 'boundary-file-%06d', $number );
	$queue[ $entry['source_value'] ] = $entry;
}
$GLOBALS['external_cleanup_options'][ Free_Library_External_Media_Cleanup::QUEUE_OPTION ] = $queue;
external_cleanup_assert( true === Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'boundary-file-last00', 'boundary' ), 'The last place of the list can be taken.' );
$full    = get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION );
$refused = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( 'boundary-file-toomany', 'boundary' );
external_cleanup_assert( is_wp_error( $refused ) && 'external_media_cleanup_queue_full' === $refused->get_error_code() && 10000 === count( $full ) && get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION ) === $full, 'A full list refuses another entry and stays as it is.' );

fwrite( STDOUT, 'External media cleanup regression passed (' . $GLOBALS['external_cleanup_assertions'] . " assertions).\n" );
