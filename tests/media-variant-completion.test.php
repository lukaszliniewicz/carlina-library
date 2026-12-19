<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Existing dotted test path defines WordPress class doubles.
/**
 * Media variant completion and caller transaction isolation.
 *
 * @package FreeLibraryTests
 */

// phpcs:ignoreFile Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- This standalone fixture groups WordPress functions and class doubles in one file.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Finite fixture SQL is observed, never executed.
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/**
 * Minimal WordPress error double for the standalone REST controller fixture.
 */
class WP_Error {
	/**
	 * Construct a finite fixture error.
	 *
	 * @param string $code Error identifier.
	 * @param string $message Safe error message.
	 * @param array  $data Structured error data.
	 */
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
	/**
	 * Return the error identifier.
	 *
	 * @return string Error identifier.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Return structured error data.
	 *
	 * @return array Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
	/**
	 * Return the safe error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}
}

/**
 * Minimal REST controller base-class double.
 */
class WP_REST_Controller {}

/**
 * Minimal WordPress REST response double.
 */
class WP_REST_Response {
	/**
	 * Construct a REST response double.
	 *
	 * @param array $data   Response data.
	 * @param int   $status HTTP status code.
	 */
	public function __construct( public array $data, public int $status ) {}
}

/**
 * Identify the fixture's WordPress error double.
 *
 * @param mixed $value Value to inspect.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Return the supplied fixture string without translation.
 *
 * @param string $text   Text to translate.
 * @param string $domain Translation domain.
 * @return string Untranslated text.
 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The WordPress-compatible signature retains the unused domain parameter.
 */
function __( $text, $domain ) {
	return $text;
}

/**
 * Normalize a fixture key to lowercase.
 *
 * @param string $value Key to normalize.
 * @return string Normalized key.
 */
function sanitize_key( $value ) {
	return strtolower( $value );
}

/**
 * Return fixture text unchanged.
 *
 * @param mixed $value Text value.
 * @return mixed Unchanged text value.
 */
function sanitize_text_field( $value ) {
	return $value;
}

/**
 * Mirror WordPress 7.1.3 REST boolean-sanitizer coercion.
 *
 * @param mixed $value Raw request value.
 * @return bool Sanitized boolean.
 */
function rest_sanitize_boolean( $value ) {
	if ( is_string( $value ) ) {
		$value = strtolower( $value );
		if ( in_array( $value, array( 'false', '0' ), true ) ) {
			$value = false;
		}
	}

	return (bool) $value;
}

/**
 * Use the fixture's language code or configured fallback.
 *
 * @param string $value    Language code.
 * @param string $fallback Fallback language code.
 * @return string Selected language code.
 */
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	return $value ?: $fallback; // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- The fixture preserves the falsey language fallback expression.
}

/**
 * Return a fixed timestamp for fixture calls.
 *
 * @param string $type Requested time format.
 * @return string Fixed fixture timestamp.
 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.Found The WordPress-compatible signature retains the unused format parameter.
 */
function current_time( $type ) {
	return '2026-10-05 12:00:00';
}

/**
 * Record a public cache invalidation request.
 *
 * @return void
 */
function free_library_bump_public_cache_version() {
	++$GLOBALS['variant_cache'];
}

/**
 * Minimal database service double used by the controller fixture.
 */
class Free_Library_Database {
	/**
	 * Return a new database dependency double.
	 *
	 * @return self Database double.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Build the fixture's database table name.
	 *
	 * @param string $name Table suffix.
	 * @return string Table name.
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

/**
 * Read transaction ownership from the active fixture database.
 */
class Free_Library_Transaction_State {
	/**
	 * Report whether the fixture database owns an active transaction.
	 *
	 * @param Variant_DB $db Database fixture.
	 * @return bool|null Active-state marker.
	 */
	public static function is_active( $db ) {
		return $db->active;
	}
}

/**
 * Minimal protected local-storage double.
 */
class Free_Library_Local_Storage {
	/**
	 * Record deletion without touching the filesystem.
	 *
	 * @param string $reference Protected reference.
	 * @return bool Whether the fixture accepted the deletion request.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.Found The fixture keeps the production method signature while only counting calls.
	 */
	public function delete_file( $reference ) {
		++$GLOBALS['variant_deletions'];
		return true;
	}
}

/**
 * Media-service double for subtitle canonicalization and retirement.
 */
class Free_Library_Media_Service {
	/**
	 * Return the fixture's protected canonical subtitle copy.
	 *
	 * @param array  $version  Source version.
	 * @param int    $item_id  Item identifier.
	 * @param string $language Language code.
	 * @param string $timeline Timeline group.
	 * @return array Canonical subtitle version.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The fixture preserves the production operation signature and counts the call.
	 */
	public function canonicalize_subtitle_version( $version, $item_id, $language, $timeline ) {
		++$GLOBALS['variant_copies'];
		return array(
			'source_type'       => 'local_file',
			'source_value'      => 'protected-local://canonical-copy.vtt',
			'original_filename' => 'canonical.vtt',
			'file_type'         => 'text/vtt',
			'source_hash'       => 'canonical-hash',
		);
	}

	/**
	 * Return the configured canonical-subtitle enforcement outcome.
	 *
	 * @param int    $item_id  Item identifier.
	 * @param string $language Language code.
	 * @param string $timeline Timeline group.
	 * @param array  $keeper   Canonical version.
	 * @return int|WP_Error Fixture enforcement result.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The fixture preserves the production operation signature and counts the call.
	 */
	public function enforce_canonical_subtitle( $item_id, $language, $timeline, $keeper ) {
		++$GLOBALS['variant_retirements'];
		return match ( $GLOBALS['wpdb']->mode ) {
			'helper_error', 'rollback_failure' => new WP_Error( 'media_version_save_failed' ),
			'helper_negative'                  => -1,
			default                            => 0,
		};
	}

	/**
	 * Count playback validation so malformed request flags can prove ordering.
	 *
	 * @param array $version Media version to validate.
	 * @return bool Whether fixture playback validation succeeded.
	 */
	public function validate_version_playback( $version ) {
		++$GLOBALS['variant_playback_validations'];
		return is_array( $version );
	}
}

/**
 * Minimal item-read service double used for REST response shaping.
 */
class Free_Library_Item_Read_Service {
	/**
	 * Return the fixture's editable item and current version.
	*
	 * @param int $item_id Item identifier.
	 * @return array Editable item fixture.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.Found The fixture has one configured item and retains the production signature.
	 */
	public function get_item_media_context_for_edit( $item_id ) {
		return array(
			'content_revision' => $GLOBALS['wpdb']->revision,
			'versions'         => array( $GLOBALS['wpdb']->version ),
		);
	}
}

/**
 * REST request double that exposes a fixed parameter array.
 */
class Variant_Request extends ArrayObject {
	/**
	 * Return the request parameters.
	 *
	 * @return array Request parameters.
	 */
	public function get_params() {
		return $this->getArrayCopy();
	}
}

/**
 * Media-variant service double used by the controller fixture.
 */
class Variant_Service {
	/**
	 * Report schema readiness.
	 *
	 * @return bool Whether the fixture schema is ready.
	 */
	public function schema_ready() {
		return true;
	}

	/**
	 * Return supplied tracks unchanged.
	 *
	 * @param array $versions Media versions.
	 * @param bool  $editing  Whether the caller is editing.
	 * @return array Unchanged media versions.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The stub returns the supplied tracks without making rendering decisions.
	 */
	public function build_media_tracks( $versions, $editing ) {
		return $versions;
	}
}

/**
 * In-memory database double for media-variant completion cases.
 */
class Variant_DB {
	/**
	 * Active transaction marker, including an unknown state.
	 *
	 * @var bool|null
	 */
	public bool|null $active     = false;

	/**
	 * Most recent simulated database diagnostic.
	 *
	 * @var string
	 */
	public string $last_error    = '';

	/**
	 * Whether database diagnostics are suppressed.
	 *
	 * @var bool
	 */
	public bool $suppress_errors = false;

	/**
	 * Transaction control statements observed by the fixture.
	 *
	 * @var array
	 */
	public array $controls       = array();

	/**
	 * Current item version row.
	 *
	 * @var array
	 */
	public array $version;

	/**
	 * Version update payloads accepted by the fixture.
	 *
	 * @var array
	 */
	public array $updates = array();

	/**
	 * Current simulated content revision.
	 *
	 * @var int
	 */
	public int $revision  = 5;

	/**
	 * Version and revision snapshot captured at transaction start.
	 *
	 * @var array
	 */
	private array $before = array();

	/**
	 * Configure the database double for one test scenario.
	 *
	 * @param string $mode Scenario selector.
	 */
	public function __construct( public string $mode ) {
		$this->reset_for_case( $mode );
	}

	/**
	 * Restore the database double to the requested scenario.
	 *
	 * @param string $mode Scenario selector.
	 * @return void
	 */
	public function reset_for_case( $mode ) {
		$this->mode          = $mode;
		$this->active        = false;
		$this->last_error    = '';
		$this->suppress_errors = false;
		$this->controls      = array();
		$this->updates       = array();
		$this->revision      = 5;
		$this->before        = array();
		$this->version = array(
			'id'                => '7',
			'item_id'           => '42',
			'version_role'      => 'subtitle',
			'language_code'     => 'en',
			'timeline_group'    => 'original',
			'readiness_status'  => 'ready',
			'source_type'       => 'local_file',
			'source_value'      => 'original.vtt',
			'file_type'         => 'text/vtt',
			'original_filename' => 'original.vtt',
			'source_hash'       => 'hash',
			'variant_label'     => 'Old label',
			'is_primary'        => 1,
		);
		if ( in_array( $mode, array( 'conversion_error', 'rollback_failure', 'commit_applied_error' ), true ) ) {
			$this->version['source_type'] = 'google_drive';
		}
		if ( 'borrowed' === $mode ) {
			$this->active = true;
		}
		if ( 'unknown' === $mode ) {
			$this->active = null;
		}
	}

	/**
	 * Set diagnostic suppression and return its prior value.
	 *
	 * @param bool $value New suppression state.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( $value = true ) {
		$old                   = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $old;
	}

	/**
	 * Return a fixture query without interpolation.
	 *
	 * @param string $sql  SQL template.
	 * @param mixed  ...$args Query arguments.
	 * @return string Unchanged fixture query.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The database double only records behavior outside this stub.
	 */
	public function prepare( $sql, ...$args ) {
		return $sql;
	}

	/**
	 * Return the configured storage engine name.
	 *
	 * @param string $sql Engine lookup query.
	 * @return string Engine name.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.Found The database double selects the engine from its scenario.
	 */
	public function get_var( $sql ) {
		if ( 'engine_diagnostic' === $this->mode ) {
			$this->last_error = 'private engine details';
		}
		return 'nontransactional' === $this->mode ? 'MyISAM' : 'InnoDB';
	}

	/**
	 * Return the configured item or version row.
	 *
	 * @param string $sql    Select query.
	 * @param mixed  $format Requested output format.
	 * @return array|null Row or absent-row result.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The fixture does not vary its output format.
	 */
	public function get_row( $sql, $format = null ) {
		if ( str_contains( $sql, 'content_revision' ) ) {
			return array( 'content_revision' => $this->revision );
		}
		if ( 'stale_version' === $this->mode && str_contains( $sql, 'FOR UPDATE' ) ) {
			$this->version['variant_label'] = 'Independent change';
		}
		if ( 'locked_version_diagnostic' === $this->mode && str_contains( $sql, 'FOR UPDATE' ) ) {
			$this->last_error = 'private locked version details';
		}
		if ( 'readback_diagnostic' === $this->mode && 'New label' === $this->version['variant_label'] ) {
			$this->last_error = 'private readback details';
		}
		if ( 'readback_missing' === $this->mode && 'New label' === $this->version['variant_label'] ) {
			return null;
		}
		return $this->version;
	}

	/**
	 * Simulate a database update and configured failure outcomes.
	 *
	 * @param string $table   Table name.
	 * @param array  $updates Update values.
	 * @param array  $where   Update condition.
	 * @return int|null Update result.
	 * @throws RuntimeException When the write exception scenario is selected.
	 * @phpcsSuppress Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed The fixture uses scenario state instead of the where condition.
	 */
	public function update( $table, $updates, $where ) {
		$this->updates[] = array( $table, $updates, $where );
		if ( 'write_throw' === $this->mode ) {
			throw new RuntimeException( 'private write details' );
		}
		if ( 'write_malformed' === $this->mode ) {
			return null;
		}
		if ( 'write_zero_mismatch' === $this->mode ) {
			return 0;
		}
		$this->version = array_merge( $this->version, $updates );
		if ( 'write_diagnostic' === $this->mode ) {
			$this->last_error = 'private write details';
		}
		return 'healthy_zero' === $this->mode ? 0 : 1;
	}

	/**
	 * Simulate transaction-control and revision writes.
	 *
	 * @param string $sql SQL statement.
	 * @return int|bool Simulated database result.
	 */
	public function query( $sql ) {
		if ( str_starts_with( $sql, 'START' ) ) {
			$this->controls[] = $sql;
			$this->before     = array( $this->version, $this->revision );
			$this->active     = true;
			if ( 'start_diagnostic' === $this->mode ) {
				$this->last_error = 'private start details';
			}
			return 0;
		}
		if ( str_starts_with( $sql, 'ROLLBACK' ) ) {
			$this->controls[] = $sql;
			if ( 'rollback_failure' === $this->mode ) {
				return false;
			}
			if ( $this->active && $this->before ) {
				list( $this->version, $this->revision ) = $this->before;
			}
			$this->active = false;
			return 0;
		}
		if ( str_starts_with( $sql, 'COMMIT' ) ) {
			$this->controls[] = $sql;
			$this->active     = false;
			if ( 'commit_applied_error' === $this->mode ) {
				$this->last_error = 'private commit details';
				return false;
			}
			return 0;
		}
		if ( 'revision_conflict' === $this->mode ) {
			return 0;
		}
		++$this->revision;
		if ( 'revision_diagnostic' === $this->mode ) {
			$this->last_error = 'private revision details';
		}
		return 1;
	}
}
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php';

/**
 * Controller double with deterministic permissions and dependencies.
 */
class Variant_Controller extends Free_Library_REST_Localizations_Controller {
	/**
	 * Configure the fixture service.
	 */
	public function __construct() {
		$this->service = new Variant_Service();
	}

	/**
	 * Allow the fixture's media-variant request.
	 *
	 * @param Variant_Request $request REST request.
	 * @return bool Permission result.
	 */
	public function write_media_variant_permissions_check( $request ) {
		return true;
	}
}
$checks = 0;
$GLOBALS['variant_playback_validations'] = 0;

/**
 * Count one assertion and stop on a failed fixture expectation.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Safe failure detail.
 * @return void
 * @throws RuntimeException When the assertion fails.
 * @phpcsSuppress WordPress.Security.EscapeOutput.ExceptionNotEscaped The exception text is consumed by the CLI fixture runner.
 */
function variant_assert( $condition, $message ) {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

foreach ( array( 'healthy', 'healthy_zero', 'borrowed', 'unknown', 'nontransactional', 'engine_diagnostic', 'start_diagnostic', 'stale_version', 'locked_version_diagnostic', 'write_throw', 'write_malformed', 'write_zero_mismatch', 'write_diagnostic', 'readback_missing', 'readback_diagnostic', 'revision_conflict', 'revision_diagnostic', 'helper_error', 'helper_negative', 'conversion_error', 'rollback_failure', 'commit_applied_error' ) as $test_mode ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace the fixture-owned database double for each isolated case.
	$GLOBALS['wpdb']          = new Variant_DB( $test_mode );
	$GLOBALS['variant_cache'] = 0;
	$GLOBALS['variant_deletions'] = 0;
	$GLOBALS['variant_copies'] = 0;
	$GLOBALS['variant_retirements'] = 0;
	$GLOBALS['variant_playback_validations'] = 0;
	$db                       = $GLOBALS['wpdb'];
	$before                   = $db->version;
	if ( 'conversion_error' === $test_mode ) {
		$db->mode = 'helper_error';
	}
	$response = ( new Variant_Controller() )->update_media_variant(
		new Variant_Request(
			array(
				'id'                => 42,
				'version_id'        => 7,
				'expected_revision' => 5,
				'variant_label'     => 'New label',
			)
		)
	);
	$healthy  = in_array( $test_mode, array( 'healthy', 'healthy_zero' ), true );
	variant_assert( $healthy ? $response instanceof WP_REST_Response : is_wp_error( $response ), $test_mode . ': completion envelope wrong' );
	variant_assert( false === $db->suppress_errors, $test_mode . ': suppression was not restored' );
	variant_assert( 0 === $GLOBALS['variant_deletions'], $test_mode . ': uncertain copy was deleted' );
	variant_assert( $healthy ? 1 === $GLOBALS['variant_cache'] : 0 === $GLOBALS['variant_cache'], $test_mode . ': wrong successful cache boundary' );
	if ( in_array( $test_mode, array( 'borrowed', 'unknown', 'nontransactional', 'engine_diagnostic' ), true ) ) {
		variant_assert( array() === $db->controls && $db->version === $before && 0 === $GLOBALS['variant_copies'], $test_mode . ': refused caller acquired controls or mutated resources' );
	} elseif ( 'commit_applied_error' === $test_mode ) {
		variant_assert( 'New label' === $db->version['variant_label'] && 6 === $db->revision && 1 === $GLOBALS['variant_copies'], 'Applied commit ambiguity must retain persisted copy/reference.' );
	} elseif ( ! $healthy && 'rollback_failure' !== $test_mode ) {
		variant_assert( $db->version === $before && 5 === $db->revision, $test_mode . ': owned failed write was not rolled back' );
	}
	variant_assert( ! in_array( 'COMMIT', $db->controls, true ) && ! in_array( 'ROLLBACK', $db->controls, true ), $test_mode . ': transaction chaining defaults were not suppressed' );
}

$primary_boolean_cases = array(
	array( 'false', 0, 'false string' ),
	array( 'no', 1, 'no string' ),
	array( 0.0, 0, 'zero float' ),
	array( 0.5, 1, 'nonzero float' ),
);
foreach ( $primary_boolean_cases as $primary_boolean_case ) {
	$GLOBALS['wpdb']->reset_for_case( 'healthy' );
	$GLOBALS['variant_cache'] = 0;
	$GLOBALS['variant_deletions'] = 0;
	$GLOBALS['variant_copies'] = 0;
	$GLOBALS['variant_retirements'] = 0;
	$GLOBALS['variant_playback_validations'] = 0;
	$db = $GLOBALS['wpdb'];
	$response = ( new Variant_Controller() )->update_media_variant(
		new Variant_Request(
			array(
				'id'                => 42,
				'version_id'        => 7,
				'expected_revision' => 5,
				'is_primary'        => $primary_boolean_case[0],
			)
		)
	);
	$observed_tracks = $response instanceof WP_REST_Response ? ( $response->data['media_tracks'] ?? array() ) : array();
	$observed_version = $observed_tracks[0] ?? null;
	$update_payload = $db->updates[0][1] ?? array();
	variant_assert(
		$response instanceof WP_REST_Response
		&& 200 === $response->status
		&& 6 === (int) ( $response->data['content_revision'] ?? 0 )
		&& $primary_boolean_case[1] === (int) ( $db->version['is_primary'] ?? -1 )
		&& $primary_boolean_case[1] === (int) ( $update_payload['is_primary'] ?? -1 )
		&& is_array( $observed_version )
		&& $primary_boolean_case[1] === (int) ( $observed_version['is_primary'] ?? -1 ),
		'primary native boolean coercion: ' . $primary_boolean_case[2]
	);
	variant_assert(
		1 === $GLOBALS['variant_cache'],
		'primary native boolean coercion completes cache once: ' . $primary_boolean_case[2]
	);
}

$GLOBALS['wpdb']->reset_for_case( 'healthy' );
$GLOBALS['variant_cache'] = 0;
$GLOBALS['variant_deletions'] = 0;
$GLOBALS['variant_copies'] = 0;
$GLOBALS['variant_retirements'] = 0;
$GLOBALS['variant_playback_validations'] = 0;
$db = $GLOBALS['wpdb'];
$response = ( new Variant_Controller() )->update_media_variant(
	new Variant_Request(
		array(
			'id'                => 42,
			'version_id'        => 7,
			'expected_revision' => 5,
			'variant_label'     => 'Updated label',
			'is_primary'        => null,
		)
	)
);
$null_primary_update = $db->updates[0][1] ?? array();
variant_assert(
	$response instanceof WP_REST_Response
	&& 200 === $response->status
	&& 1 === (int) ( $db->version['is_primary'] ?? 0 )
	&& ! array_key_exists( 'is_primary', $null_primary_update ),
	'explicit null primary is ignored alongside another valid patch field'
);

$GLOBALS['wpdb']->reset_for_case( 'healthy' );
$GLOBALS['variant_cache'] = 0;
$GLOBALS['variant_deletions'] = 0;
$GLOBALS['variant_copies'] = 0;
$GLOBALS['variant_retirements'] = 0;
$GLOBALS['variant_playback_validations'] = 0;
$db = $GLOBALS['wpdb'];
$before_null_only = array( $db->version, $db->revision );
$response = ( new Variant_Controller() )->update_media_variant(
	new Variant_Request(
		array(
			'id'                => 42,
			'version_id'        => 7,
			'expected_revision' => 5,
			'is_primary'        => null,
		)
	)
);
variant_assert(
	is_wp_error( $response )
	&& 'empty_media_patch' === $response->get_error_code()
	&& 400 === (int) ( $response->get_error_data()['status'] ?? 0 ),
	'null-only primary patch retains the existing empty-patch response'
);
variant_assert(
	array() === $db->controls
	&& array() === $db->updates
	&& array( $db->version, $db->revision ) === $before_null_only
	&& 0 === $GLOBALS['variant_cache']
	&& 0 === $GLOBALS['variant_copies']
	&& 0 === $GLOBALS['variant_retirements']
	&& 0 === $GLOBALS['variant_deletions'],
	'null-only primary patch has no transaction or completion effects'
);

$invalid_primary_inputs = array(
	array( array( 'private input marker' ), 'array' ),
	array( (object) array( 'value' => 'private input marker' ), 'object' ),
);
foreach ( $invalid_primary_inputs as $invalid_primary_input ) {
	$GLOBALS['wpdb']->reset_for_case( 'healthy' );
	$GLOBALS['variant_cache'] = 0;
	$GLOBALS['variant_deletions'] = 0;
	$GLOBALS['variant_copies'] = 0;
	$GLOBALS['variant_retirements'] = 0;
	$GLOBALS['variant_playback_validations'] = 0;
	$db = $GLOBALS['wpdb'];
	$before_invalid_primary = array( $db->version, $db->revision );
	$response = ( new Variant_Controller() )->update_media_variant(
		new Variant_Request(
			array(
				'id'                => 42,
				'version_id'        => 7,
				'expected_revision' => 5,
				'is_primary'        => $invalid_primary_input[0],
				'validate_playback' => true,
			)
		)
	);
	variant_assert(
		is_wp_error( $response )
		&& 'invalid_boolean_value' === $response->get_error_code()
		&& 400 === (int) ( $response->get_error_data()['status'] ?? 0 )
		&& 'is_primary' === ( $response->get_error_data()['parameter'] ?? null )
		&& false === strpos( $response->get_error_message(), 'private input marker' ),
		'malformed primary ' . $invalid_primary_input[1] . ' returns a redacted field-specific 400'
	);
	variant_assert(
		array() === $db->controls
		&& array() === $db->updates
		&& array( $db->version, $db->revision ) === $before_invalid_primary
		&& false === $db->suppress_errors
		&& 0 === $GLOBALS['variant_playback_validations']
		&& 0 === $GLOBALS['variant_cache']
		&& 0 === $GLOBALS['variant_copies']
		&& 0 === $GLOBALS['variant_retirements']
		&& 0 === $GLOBALS['variant_deletions'],
		'malformed primary ' . $invalid_primary_input[1] . ' stops before playback, transaction, writes, and effects'
	);
}

echo "Media variant completion: {$checks} checks passed.\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Standalone fixture writes a plain CLI summary, not HTML.
