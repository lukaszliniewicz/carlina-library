<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone behavioral fixture keeps its WordPress stubs and finite driver together.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- The standalone service fixture requires finite WordPress stubs and its recording database double.
/**
 * Exercise request-local localization decoration snapshots with the real service.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- These exact WordPress functions are dependencies of the actual service.
/**
 * Normalize the synthetic BCP-47 tags used by this corpus.
 *
 * @param mixed  $value Requested tag.
 * @param string $fallback Missing-tag fallback.
 * @return string Normalized tag.
 * @throws Throwable For an injected callback-normalization failure.
 */
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	if ( $value instanceof Throwable ) {
		throw $value;
	}
	$value = strtolower( trim( (string) $value ) );
	return '' === $value ? $fallback : $value;
}

/**
 * Observe one controlled feature flag and optional callback.
 *
 * @param string $flag Selected feature.
 * @return mixed Synthetic helper result.
 */
function flbd_feature( $flag ) {
	++$GLOBALS['flbd_flags'][ $flag ];
	if ( $GLOBALS['flbd_feature_hook'] ) {
		( $GLOBALS['flbd_feature_hook'] )( $flag );
	}
	return $GLOBALS['flbd_enabled'][ $flag ];
}

/**
 * Supply the localization feature result.
 *
 * @return mixed Synthetic helper result.
 */
function free_library_localization_feature_enabled() {
	return flbd_feature( 'localization' );
}

/**
 * Supply the variant feature result.
 *
 * @return mixed Synthetic helper result.
 */
function free_library_variant_player_feature_enabled() {
	return flbd_feature( 'variants' );
}

/**
 * Encode the unchanged canonical hash input.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags JSON flags.
 * @return string|false Encoded value.
 */
function wp_json_encode( $value, $flags = 0 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This implements the native operation behind the standalone wp_json_encode stub.
	return json_encode( $value, $flags );
}

/**
 * Keep the existing error text unchanged.
 *
 * @param string $message Message text.
 * @param string $domain Translation domain.
 * @return string Message text.
 */
function __( $message, $domain ) {
	unset( $domain );
	return $message;
}

/**
 * Recognize a finite WordPress error.
 *
 * @param mixed $value Candidate result.
 * @return bool Whether it is an error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Normalize the finite media role keys.
 *
 * @param mixed $value Candidate key.
 * @return string Sanitized key.
 */
function sanitize_key( $value ) {
	return strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $value ) );
}
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

/**
 * Minimal native error value for the real service.
 */
final class WP_Error {
	/**
	 * Stored bounded response.
	 *
	 * @var array
	 */
	public $response;

	/**
	 * Store the exact error tuple.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param array  $data Response metadata.
	 */
	public function __construct( $code, $message, $data ) {
		$this->response = array( $code, $message, $data );
	}
}

/**
 * Resolve only the two tables admitted by the reader contract.
 */
final class Free_Library_Database {
	/**
	 * Create the finite resolver.
	 *
	 * @return self Resolver.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Resolve a table using the active synthetic prefix.
	 *
	 * @param string $name Logical table name.
	 * @return string Synthetic table identifier.
	 */
	public function get_table_name( $name ) {
		flbd_assert( in_array( $name, array( 'items', 'item_localizations' ), true ), 'Only the two read tables are used.' );
		return $GLOBALS['wpdb']->prefix . 'free_library_' . $name;
	}
}

/**
 * Finite driver with opaque prepared SQL, deterministic rows and fault injection.
 */
final class Free_Library_Decoration_Batch_Test_Database {
	/**
	 * Synthetic table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Exact native diagnostic.
	 *
	 * @var mixed
	 */
	public $last_error = '';

	/**
	 * Recorded prepared templates and typed arguments.
	 *
	 * @var array
	 */
	public $prepared = array();

	/**
	 * Observed reads.
	 *
	 * @var array
	 */
	public $queries = array();

	/**
	 * Canonical source rows.
	 *
	 * @var array
	 */
	public $items = array();

	/**
	 * Raw localization rows.
	 *
	 * @var array
	 */
	public $localizations = array();

	/**
	 * Whether the optional table exists.
	 *
	 * @var bool
	 */
	public $table_exists = true;

	/**
	 * Optional fault callback before returning native results.
	 *
	 * @var Closure|null
	 */
	public $fault = null;

	/**
	 * Record a prepared query without interpolating synthetic data.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$arguments Placeholder values.
	 * @return string Opaque prepared token.
	 */
	public function prepare( $query, ...$arguments ) {
		if ( 1 === count( $arguments ) && is_array( $arguments[0] ) ) {
			$arguments = $arguments[0];
		}
		$this->prepared[] = array( $query, $arguments );
		if ( $this->fault ) {
			( $this->fault )( 'prepare', $this, count( $this->prepared ) );
		}
		return (string) ( count( $this->prepared ) - 1 );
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
	 * Observe one optional-table probe.
	 *
	 * @param string $query Opaque token.
	 * @return mixed Table identity, absence or injected result.
	 */
	public function get_var( $query ) {
		return $this->read( $query, 'probe', $this->table_exists ? $this->prefix . 'free_library_item_localizations' : null );
	}

	/**
	 * Return synthetic rows matching the exact prepared typed IDs.
	 *
	 * @param string $query Opaque token.
	 * @param string $format Native output format.
	 * @return mixed Native result or injected malformed value.
	 */
	public function get_results( $query, $format ) {
		flbd_assert( ARRAY_A === $format, 'Native rows are requested as associative arrays.' );
		list( $template, $arguments ) = $this->prepared[ (int) $query ];
		$is_localization              = false !== strpos( $template, 'WHERE item_id IN' );
		flbd_assert( false !== strpos( $template, 'FROM %i' ), 'Bulk queries prepare their table identifier.' );
		flbd_assert( count( $arguments ) > 1 && count( $arguments ) <= 101, 'Every data query has one to one hundred typed IDs.' );
		flbd_assert( substr_count( $template, '%d' ) === count( $arguments ) - 1, 'Every requested ID has a typed placeholder.' );
		$ids = array_slice( $arguments, 1 );
		foreach ( $ids as $id ) {
			flbd_assert( is_int( $id ), 'ID normalization preserves integer query bindings.' );
		}
		$rows = array();
		foreach ( $is_localization ? $this->localizations : $this->items as $row ) {
			if ( in_array( (int) $row[ $is_localization ? 'item_id' : 'id' ], $ids, true ) && ( ! $is_localization || false === strpos( $template, 'published_revision > 0' ) || (int) ( $row['published_revision'] ?? 0 ) > 0 ) ) {
				$rows[] = $row;
			}
		}
		if ( $is_localization ) {
			usort(
				$rows,
				static function ( $left, $right ) {
					$order = (int) $left['item_id'] <=> (int) $right['item_id'];
					return 0 !== $order ? $order : strcmp( $left['language_code'] ?? '', $right['language_code'] ?? '' );
				}
			);
		}
		return $this->read( $query, $is_localization ? 'localizations' : 'items', $rows );
	}

	/**
	 * Record a read and apply only an explicitly configured fault.
	 *
	 * @param string $query Opaque query token.
	 * @param string $step Read kind.
	 * @param mixed  $result Normal native result.
	 * @return mixed Native or fault result.
	 */
	private function read( $query, $step, $result ) {
		$this->queries[] = array( $step, $this->prepared[ (int) $query ] );
		return $this->fault ? ( $this->fault )( $step, $this, $result ) : $result;
	}
}
// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Assert an observable service invariant.
 *
 * @param bool   $condition Whether the invariant holds.
 * @param string $message Failure context.
 * @return void
 * @throws RuntimeException When the actual service violates the asserted invariant.
 */
function flbd_assert( $condition, $message ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI failure diagnostics contain synthetic fixture labels only.
		throw new RuntimeException( $message );
	}
	++$GLOBALS['flbd_assertions'];
}

/**
 * Require the existing finite error tuple with no native details.
 *
 * @param mixed $result Service result.
 * @return void
 */
function flbd_unavailable( $result ) {
	flbd_assert( $result instanceof WP_Error && array( 'catalogue_unavailable', 'The catalogue is temporarily unavailable.', array( 'status' => 503 ) ) === $result->response, 'Failures are finite and redact native details.' );
}

/**
 * Reset feature counters and bind a fresh finite driver.
 *
 * @return Free_Library_Decoration_Batch_Test_Database Fresh driver.
 */
function flbd_reset() {
	$GLOBALS['flbd_flags']        = array(
		'localization' => 0,
		'variants'     => 0,
	);
	$GLOBALS['flbd_enabled']      = array(
		'localization' => true,
		'variants'     => true,
	);
	$GLOBALS['flbd_feature_hook'] = null;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebind only the standalone fixture driver to exercise captured-origin rejection.
	$GLOBALS['wpdb'] = new Free_Library_Decoration_Batch_Test_Database();
	return $GLOBALS['wpdb'];
}

/**
 * Build a canonical source with deliberately distinct caller text.
 *
 * @param int $id Item identity.
 * @return array Source row.
 */
function flbd_item( $id ) {
	return array(
		'id'               => $id,
		'language_code'    => 'en',
		'title'            => 'Canonical source',
		'description'      => 'Canonical body',
		'content_revision' => 7,
	);
}

/**
 * Build a stale working translation with a distinct immutable publication.
 *
 * @param int    $id Localization identity.
 * @param int    $item_id Parent item identity.
 * @param string $language Locale tag.
 * @return array Raw localization row.
 */
function flbd_localization( $id, $item_id, $language ) {
	return array(
		'id'                    => $id,
		'item_id'               => $item_id,
		'language_code'         => $language,
		'title'                 => 'Working ' . $language,
		'description'           => 'Working body',
		'workflow_status'       => 'draft',
		'is_stale'              => 1,
		'content_revision'      => 12,
		'published_title'       => 'Published ' . $language,
		'published_description' => 'Published body',
		'published_source_hash' => 'Old immutable source hash',
		'source_hash'           => 'Working source hash',
		'published_revision'    => 8,
	);
}

$GLOBALS['flbd_assertions'] = 0;
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
$flbd_service = new Free_Library_Localization_Service();

foreach ( array( 1, 10, 100, 101 ) as $flbd_size ) {
	$flbd_database = flbd_reset();
	$flbd_ids      = range( 1, $flbd_size );
	foreach ( $flbd_ids as $flbd_id ) {
		$flbd_database->items[]                      = flbd_item( $flbd_id );
		$flbd_localization                           = flbd_localization( $flbd_id, $flbd_id, 'pl' );
		$flbd_localization['published_title']       .= ' ' . $flbd_id;
		$flbd_localization['published_description'] .= ' ' . $flbd_id;
		$flbd_database->localizations[]              = $flbd_localization;
	}
	$flbd_batch = $flbd_service->prepare_decoration_batch( array_merge( $flbd_ids, array( '1', 1 ) ), 'pl-PL' );
	flbd_assert( is_array( $flbd_batch ) && true === $flbd_batch['variant_enabled'], 'Preparation succeeds and captures variant state.' );
	flbd_assert(
		array(
			'localization' => 1,
			'variants'     => 1,
		) === $GLOBALS['flbd_flags'],
		'Each feature helper runs once per batch.'
	);
	flbd_assert( 1 + 2 * (int) ceil( $flbd_size / 100 ) === count( $flbd_database->queries ), 'Data queries are fixed through one hundred IDs and chunk at one hundred and one.' );
	$flbd_before = count( $flbd_database->prepared );
	foreach ( $flbd_ids as $flbd_id ) {
		$flbd_result = $flbd_batch['decorate'](
			array(
				'id'            => $flbd_id,
				'title'         => 'Caller title',
				'language_code' => 'en',
			)
		);
		flbd_assert( 'Published pl ' . $flbd_id === $flbd_result['title'] && 'Published body ' . $flbd_id === $flbd_result['description'], 'Public decoration binds the distinct immutable publication to its exact item.' );
		flbd_assert( 'en' === $flbd_result['source_language'] && 'pl-pl' === $flbd_result['requested_language'] && 'pl' === $flbd_result['resolved_language'] && true === $flbd_result['fallback_used'], 'Regional requests retain source and base-locale fallback metadata.' );
		flbd_assert( $flbd_service->get_source_hash( flbd_item( $flbd_id ) ) === $flbd_result['source_hash'], 'Canonical source rows supply hashes instead of minimal caller DTOs.' );
		flbd_assert( 1 === $flbd_result['content_revision'] && array() === $flbd_result['localizations'] && 'published' === $flbd_result['edit_status'], 'Public decoration retains default revision and working-row redaction.' );
	}
	flbd_assert( count( $flbd_database->prepared ) === $flbd_before, 'Callbacks perform no SQL, cache or provider work.' );
	flbd_unavailable( $flbd_batch['decorate']( array( 'id' => 99999 ) ) );
}

$flbd_database                = flbd_reset();
$flbd_database->items         = array( flbd_item( 1 ) );
$flbd_database->localizations = array( flbd_localization( 2, 1, 'pl' ), flbd_localization( 3, 1, 'pl-pl' ) );
$flbd_batch                   = $flbd_service->prepare_decoration_batch( array( 1 ), 'pl-PL' );
$flbd_result                  = $flbd_batch['decorate']( flbd_item( 1 ) );
flbd_assert( 'Published pl-pl' === $flbd_result['title'] && false === $flbd_result['fallback_used'], 'Exact locales win before base fallback despite lexical row ordering.' );
$flbd_database->items[0]['title']                   = 'Changed canonical';
$flbd_database->localizations[1]['published_title'] = 'Changed publication';
flbd_assert( $flbd_result === $flbd_batch['decorate']( flbd_item( 1 ) ), 'Prepared rows and hashes do not change after driver row buffers change.' );
$GLOBALS['flbd_enabled'] = array(
	'localization' => false,
	'variants'     => false,
);
flbd_assert( true === $flbd_batch['variant_enabled'] && $flbd_result === $flbd_batch['decorate']( flbd_item( 1 ) ), 'Callbacks retain both prepared feature decisions when global configuration changes.' );
$GLOBALS['flbd_enabled'] = array(
	'localization' => true,
	'variants'     => true,
);
$flbd_second             = $flbd_service->prepare_decoration_batch( array( 1 ), 'pl-PL' );
$flbd_fresh              = $flbd_second['decorate']( flbd_item( 1 ) );
flbd_assert( 'Changed publication' === $flbd_fresh['title'] && $flbd_fresh['source_hash'] !== $flbd_result['source_hash'], 'A second factory obtains fresh publication and canonical hash state.' );
flbd_assert( $flbd_fresh === $flbd_service->decorate_item( flbd_item( 1 ), 'pl-PL' ), 'The direct single-item wrapper stays fresh and shares decoration behavior.' );

$flbd_database                = flbd_reset();
$flbd_database->localizations = array( flbd_localization( 2, 1, 'pl' ) );
$flbd_batch                   = $flbd_service->prepare_decoration_batch( array( 1 ), 'pl' );
$flbd_result                  = $flbd_batch['decorate']( flbd_item( 1 ) );
flbd_assert( $flbd_service->get_source_hash( $flbd_result ) === $flbd_result['source_hash'], 'Absent canonical rows preserve the post-localization fallback hash.' );
$flbd_draft                       = flbd_localization( 3, 1, 'de' );
$flbd_draft['published_revision'] = 0;
$flbd_database->localizations[]   = $flbd_draft;
$flbd_before                      = $GLOBALS['flbd_flags'];
$flbd_batch                       = $flbd_service->prepare_decoration_batch( array( 1 ), 'de', true, false );
$flbd_result                      = $flbd_batch['decorate']( flbd_item( 1 ) );
flbd_assert( $flbd_before === $GLOBALS['flbd_flags'], 'Draft context short-circuits both feature helpers.' );
flbd_assert( true === $flbd_batch['variant_enabled'], 'Draft context forces variants even when the observed operation state is false.' );
flbd_assert( 'Working de' === $flbd_result['title'] && 'Working body' === $flbd_result['description'] && 'draft' === $flbd_result['edit_status'], 'Draft decoration uses working text and state.' );
flbd_assert( array( 'de', 'pl' ) === array_column( $flbd_result['localizations'], 'language_code' ) && true === $flbd_result['localizations'][0]['is_stale'], 'Working lists retain deterministic language order and stale state.' );
flbd_assert( array( 'en', 'pl' ) === array_column( $flbd_result['available_languages'], 'language' ), 'Draft-only translations do not advertise public text coverage.' );

$flbd_database                           = flbd_reset();
$GLOBALS['flbd_enabled']['localization'] = false;
$flbd_batch                              = $flbd_service->prepare_decoration_batch( array( 1 ) );
$flbd_version                            = array(
	'id'            => 9,
	'version_role'  => 'subtitle',
	'language_code' => 'de',
	'source_type'   => 'local_file',
	'source_value'  => 'synthetic.vtt',
);
$flbd_result                             = $flbd_batch['decorate'](
	array(
		'id'       => 1,
		'versions' => array( $flbd_version ),
	)
);
flbd_assert( 1 === count( $flbd_database->queries ) && 'items' === $flbd_database->queries[0][0], 'Variant-only preparation skips the optional table and localization rows.' );
flbd_assert( 9 === $flbd_result['media_tracks'][0]['sources'][0]['version_id'] && 'de' === $flbd_result['media_tracks'][0]['language'], 'Media tracks use only caller-shaped versions.' );

foreach ( array( true, false ) as $flbd_observed_variant ) {
	$flbd_database                       = flbd_reset();
	$flbd_database->items                = array( flbd_item( 1 ) );
	$flbd_database->localizations        = array( flbd_localization( 2, 1, 'pl' ) );
	$GLOBALS['flbd_enabled']['variants'] = ! $flbd_observed_variant;
	$flbd_batch                          = $flbd_service->prepare_decoration_batch( array( 1 ), 'pl', false, $flbd_observed_variant );
	$flbd_input                          = flbd_item( 1 );
	$flbd_input['versions']              = array( $flbd_version );
	$flbd_result                         = $flbd_batch['decorate']( $flbd_input );
	flbd_assert( $flbd_observed_variant === $flbd_batch['variant_enabled'] && 1 === $GLOBALS['flbd_flags']['localization'] && 0 === $GLOBALS['flbd_flags']['variants'], 'Explicit true and false bypass only the variant helper despite opposite current configuration.' );
	flbd_assert( 'Published pl' === $flbd_result['title'] && 3 === count( $flbd_database->queries ), 'Observed variant state preserves localization helper and published-data reads.' );
	flbd_assert( $flbd_observed_variant ? array() !== $flbd_result['media_tracks'] : array() === $flbd_result['media_tracks'], 'Observed variant state governs caller-shaped media decoration.' );
	$flbd_fresh = $flbd_service->prepare_decoration_batch( array( 1 ), 'pl' );
	flbd_assert( ! $flbd_observed_variant === $flbd_fresh['variant_enabled'] && 2 === $GLOBALS['flbd_flags']['localization'] && 1 === $GLOBALS['flbd_flags']['variants'], 'A later default-null batch observes the current option on the same service.' );
}

$flbd_database           = flbd_reset();
$GLOBALS['flbd_enabled'] = array(
	'localization' => false,
	'variants'     => false,
);
unset( $GLOBALS['wpdb'] );
$flbd_batch = $flbd_service->prepare_decoration_batch( array() );
flbd_assert( array( 'arbitrary' => true ) === $flbd_batch['decorate']( array( 'arbitrary' => true ) ) && false === $flbd_batch['variant_enabled'], 'Disabled features preserve the identity callback without an ID or driver.' );
flbd_assert( array() === $flbd_database->prepared, 'Disabled features do not access the schema or data.' );
$flbd_database = flbd_reset();
$flbd_batch    = $flbd_service->prepare_decoration_batch( array() );
flbd_assert( is_array( $flbd_batch ) && array() === $flbd_database->prepared, 'An empty enabled batch performs no schema or data SQL.' );
flbd_unavailable( $flbd_batch['decorate']( array( 'id' => 0 ) ) );

$flbd_database        = flbd_reset();
$flbd_database->items = array( flbd_item( 0 ), flbd_item( -2 ) );
$flbd_batch           = $flbd_service->prepare_decoration_batch( array( 'nonnumeric', '-2', 0 ) );
flbd_assert( is_array( $flbd_batch['decorate']( array( 'id' => 0 ) ) ) && is_array( $flbd_batch['decorate']( array( 'id' => -2 ) ) ), 'Explicit zero and negative IDs retain existing intval semantics.' );
$flbd_database                = flbd_reset();
$flbd_database->items         = array( array_merge( flbd_item( 1 ), array( 'id' => '1' ) ) );
$flbd_database->localizations = array(
	array(
		'id'                 => '2',
		'item_id'            => '1',
		'published_revision' => 1,
	),
);
$flbd_batch                   = $flbd_service->prepare_decoration_batch( array( 1 ) );
flbd_assert( is_array( $flbd_batch ), 'Native integer strings and optional locale-field defaults remain admitted.' );

foreach ( array( 'probe', 'localizations', 'items' ) as $flbd_step ) {
	foreach ( array( 'false', 'null', 'diagnostic', 'throw' ) as $flbd_fault ) {
		$flbd_database        = flbd_reset();
		$flbd_database->fault = static function ( $step, $database, $result ) use ( $flbd_step, $flbd_fault ) {
			if ( $step !== $flbd_step ) {
				return $result;
			}
			if ( 'throw' === $flbd_fault ) {
				throw new RuntimeException( 'Private injected native detail' );
			}
			if ( 'diagnostic' === $flbd_fault ) {
				$database->last_error = 'Private injected native detail';
				return $result;
			}
			return 'false' === $flbd_fault ? false : null;
		};
		$flbd_result          = $flbd_service->prepare_decoration_batch( array( 1 ) );
		if ( 'probe' === $flbd_step && in_array( $flbd_fault, array( 'false', 'null' ), true ) ) {
			flbd_assert( is_array( $flbd_result ), 'Healthy absent-table observations retain empty-localization semantics.' );
		} else {
			flbd_unavailable( $flbd_result );
		}
		$flbd_expected = 'probe' === $flbd_step ? 1 : ( 'localizations' === $flbd_step ? 2 : 3 );
		if ( 'probe' === $flbd_step && in_array( $flbd_fault, array( 'false', 'null' ), true ) ) {
			$flbd_expected = 2;
		}
		flbd_assert( count( $flbd_database->queries ) === $flbd_expected, 'Preparation stops at its exact failing read.' );
	}
}

foreach ( array( 'localizations', 'items' ) as $flbd_step ) {
	foreach ( array(
		array( false ),
		array( (object) array( 'id' => 1 ) ),
		array(
			array(
				'id'      => 9,
				'item_id' => 9,
			),
		),
		array(
			array(
				'id'      => true,
				'item_id' => 1,
			),
		),
		array(
			array(
				'id'      => '1.5',
				'item_id' => 1,
			),
		),
		array(
			array(
				'id'      => 1,
				'item_id' => 'bad',
			),
		),
		array(
			array(
				'id'      => 1,
				'item_id' => 1,
			),
			array(
				'id'      => '1',
				'item_id' => '1',
			),
		),
	) as $flbd_rows ) {
		if ( 'items' === $flbd_step && is_array( $flbd_rows[0] ) && isset( $flbd_rows[0]['id'] ) && 1 === $flbd_rows[0]['id'] && 'bad' === ( $flbd_rows[0]['item_id'] ?? null ) ) {
			continue;
		}
		$flbd_database        = flbd_reset();
		$flbd_database->fault = static function ( $step, $database, $result ) use ( $flbd_step, $flbd_rows ) {
			unset( $database );
			return $step === $flbd_step ? $flbd_rows : $result;
		};
		flbd_unavailable( $flbd_service->prepare_decoration_batch( array( 1 ) ) );
	}
}

foreach ( array( 'prepare_probe', 'prepare_localizations', 'prepare_items', 'probe', 'localizations', 'items' ) as $flbd_step ) {
	foreach ( array( 'replace', 'prefix' ) as $flbd_drift ) {
		$flbd_database        = flbd_reset();
		$flbd_replacement     = new Free_Library_Decoration_Batch_Test_Database();
		$flbd_database->fault = static function ( $step, $database, $result ) use ( $flbd_step, $flbd_drift, $flbd_replacement ) {
			if ( $step === $flbd_step || ( 'prepare' === $step && ( array(
				1 => 'prepare_probe',
				2 => 'prepare_localizations',
				3 => 'prepare_items',
			)[ $result ] ?? '' ) === $flbd_step ) ) {
				if ( 'replace' === $flbd_drift ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebind only the standalone fixture driver to exercise captured-origin rejection.
					$GLOBALS['wpdb'] = $flbd_replacement;
				} else {
					$database->prefix = 'drift_';
				}
			}
			return $result;
		};
		flbd_unavailable( $flbd_service->prepare_decoration_batch( array( 1 ), '', false, 'probe' === $flbd_step && 'replace' === $flbd_drift ? true : null ) );
		flbd_assert( array() === $flbd_replacement->prepared && array() === $flbd_replacement->queries, 'Origin drift never routes SQL to a replacement connection.' );
		$flbd_expected = array(
			'prepare_probe'         => 0,
			'prepare_localizations' => 1,
			'prepare_items'         => 2,
			'probe'                 => 1,
			'localizations'         => 2,
			'items'                 => 3,
		);
		flbd_assert( count( $flbd_database->queries ) === $flbd_expected[ $flbd_step ], 'Origin drift stops further reads immediately.' );
	}
}

$flbd_database             = flbd_reset();
$GLOBALS['flbd_enabled']   = array(
	'localization' => false,
	'variants'     => false,
);
$flbd_database->last_error = 'Private preexisting diagnostic';
flbd_unavailable( $flbd_service->prepare_decoration_batch( array( 1 ) ) );
flbd_assert(
	array(
		'localization' => 1,
		'variants'     => 0,
	) === $GLOBALS['flbd_flags'] && array() === $flbd_database->prepared,
	'An unhealthy existing driver refuses even disabled decoration before a second helper or SQL.'
);
$flbd_database                = flbd_reset();
$GLOBALS['flbd_enabled']      = array(
	'localization' => false,
	'variants'     => true,
);
$GLOBALS['flbd_feature_hook'] = static function ( $flag ) use ( $flbd_database ) {
	if ( 'localization' === $flag ) {
		$flbd_database->last_error = 'Private helper diagnostic';
	}
};
flbd_unavailable( $flbd_service->prepare_decoration_batch( array( 1 ) ) );
flbd_assert(
	array(
		'localization' => 1,
		'variants'     => 0,
	) === $GLOBALS['flbd_flags'] && array() === $flbd_database->prepared,
	'A disabled localization helper with a dirty diagnostic prevents the variant helper from running.'
);

foreach ( array( 'localization', 'variants' ) as $flbd_flag ) {
	foreach ( array( 'replace', 'prefix', 'diagnostic', 'throw', 'malformed' ) as $flbd_fault ) {
		$flbd_database                = flbd_reset();
		$GLOBALS['flbd_feature_hook'] = static function ( $flag ) use ( $flbd_flag, $flbd_fault, $flbd_database ) {
			if ( $flag !== $flbd_flag ) {
				return;
			}
			if ( 'replace' === $flbd_fault ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebind only the standalone fixture driver to exercise captured-origin rejection.
				$GLOBALS['wpdb'] = new Free_Library_Decoration_Batch_Test_Database();
			} elseif ( 'prefix' === $flbd_fault ) {
				$flbd_database->prefix = 'drift_';
			} elseif ( 'diagnostic' === $flbd_fault ) {
				$flbd_database->last_error = null;
			} elseif ( 'malformed' === $flbd_fault ) {
				$GLOBALS['flbd_enabled'][ $flag ] = 'yes';
			} else {
				throw new RuntimeException( 'Private helper failure' );
			}
		};
		flbd_unavailable( $flbd_service->prepare_decoration_batch( array( 1 ) ) );
		flbd_assert( array() === $flbd_database->prepared, 'Feature faults stop before metadata preparation.' );
	}
}

foreach ( array( 'replace', 'prefix', 'diagnostic', 'throw' ) as $flbd_fault ) {
	$flbd_database = flbd_reset();
	$flbd_batch    = $flbd_service->prepare_decoration_batch( array( 1 ) );
	$flbd_input    = flbd_item( 1 );
	if ( 'replace' === $flbd_fault ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebind only the standalone fixture driver to exercise captured-origin rejection.
		$GLOBALS['wpdb'] = new Free_Library_Decoration_Batch_Test_Database();
	} elseif ( 'prefix' === $flbd_fault ) {
		$flbd_database->prefix = 'drift_';
	} elseif ( 'diagnostic' === $flbd_fault ) {
		$flbd_database->last_error = false;
	} else {
		$flbd_input['language_code'] = new RuntimeException( 'Private callback failure' );
	}
	$flbd_before = count( $flbd_database->queries );
	flbd_unavailable( $flbd_batch['decorate']( $flbd_input ) );
	flbd_assert( count( $flbd_database->queries ) === $flbd_before, 'Callback failures perform no new reads.' );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI success output uses stdout without a WordPress filesystem.
fwrite( STDOUT, 'Localization decoration batch passed: ' . $GLOBALS['flbd_assertions'] . " assertions\n" );
