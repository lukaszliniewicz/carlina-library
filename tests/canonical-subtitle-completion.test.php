<?php
/**
 * Database-only canonical subtitle completion protocol fixture.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO, Generic.Classes.DuplicateClassName -- Standalone named regression fixture includes isolated WordPress doubles.
define( 'ABSPATH', __DIR__ . '/' );

/** Minimal finite WordPress error envelope. */
class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Error data.
	 *
	 * @var array
	 */
	private $data;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Construct an error.
	 *
	 * @param mixed $code Fixture code.
	 * @param mixed $message Fixture message.
	 * @param mixed $data Fixture data.
	 */
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	/** Read code. */
	public function get_error_code() {
		return $this->code; }
	/** Read data. */
	public function get_error_data() {
		return $this->data; }
	/** Read message. */
	public function get_error_message() {
		return $this->message; }
}
/**
 * Identify an error.
 *
 * @param mixed $value Fixture value.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Return untranslated fixture text.
 *
 * @param mixed $value Fixture value.
 */
function __( $value ) {
	return $value; }
/**
 * Encode fixture responses with WordPress-compatible JSON semantics.
 *
 * @param mixed $value Fixture value.
 * @param mixed $flags Fixture JSON flags.
 */
function wp_json_encode( $value, $flags = 0 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Minimal wrapper for the WordPress helper in this isolated fixture.
	return json_encode( $value, $flags ); }
/**
 * Normalize a timeline key.
 *
 * @param mixed $value Fixture value.
 */
function sanitize_key( $value ) {
	++$GLOBALS['canonical_timeline_normalizations'];
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}
/**
 * Normalize language once, matching the runtime contract.
 *
 * @param mixed $value Fixture value.
 * @param mixed $fallback Fixture fallback.
 */
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	++$GLOBALS['canonical_language_normalizations'];
	$value = strtolower( trim( (string) $value ) );
	return preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/', $value ) ? $value : $fallback;
}
/** Resolve a logical table without external state. */
class Free_Library_Database {
	/** Return the fixture map. */
	public static function instance() {
		return new self(); }
	/**
	 * Resolve table.
	 *
	 * @param mixed $name Fixture name.
	 */
	public function get_table_name( $name ) {
		return 'fixture_' . $name; }
}

/** Independent stored-state wpdb protocol double. */
class Canonical_Subtitle_DB {
	/**
	 * Current diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Native result rows.
	 *
	 * @var array
	 */
	public $last_result = array();
	/**
	 * Suppression state.
	 *
	 * @var bool
	 */
	public $suppressed = false;
	/**
	 * Stored rows.
	 *
	 * @var array
	 */
	public $rows = array();
	/**
	 * Stored item rows.
	 *
	 * @var array
	 */
	public $items = array();
	/**
	 * Exact current table-engine rows.
	 *
	 * @var array
	 */
	public $engines = array();
	/**
	 * Observed phases.
	 *
	 * @var array
	 */
	public $events = array();
	/**
	 * SQL statements sent to the original connection.
	 *
	 * @var array
	 */
	public $queries = array();
	/**
	 * Explicit owner controls, excluding transaction-state savepoint probes.
	 *
	 * @var array
	 */
	public $controls = array();
	/**
	 * Phase fault queues.
	 *
	 * @var array
	 */
	public $faults = array();
	/**
	 * Optional native candidate-list result override.
	 *
	 * @var array|null
	 */
	public $candidate_override = null;
	/**
	 * Native transaction state and exact rollback preimage.
	 *
	 * @var bool
	 */
	public $transaction_active = false;
	/**
	 * Native transaction diagnostic code for SHOW ERRORS.
	 *
	 * @var int|null
	 */
	public $transaction_error_code = null;
	/**
	 * Rows restored by the next caller/owner rollback.
	 *
	 * @var array|null
	 */
	public $rollback_preimage = null;
	/**
	 * Active caller savepoints.
	 *
	 * @var array
	 */
	public $savepoints = array();
	/**
	 * Suppression-state transitions for cleanup assertions.
	 *
	 * @var array
	 */
	public $suppression_calls = array();
	/**
	 * Restore and report prior suppression.
	 *
	 * @param mixed $value Fixture value.
	 */
	public function suppress_errors( $value = true ) {
		$prior                     = $this->suppressed;
		$this->suppressed          = $value;
		$this->suppression_calls[] = $value;
		return $prior;
	}
	/**
	 * Prepare identifiers and values for this bounded protocol.
	 *
	 * @param mixed $sql Fixture sql.
	 * @param mixed ...$args Fixture arguments.
	 */
	public function prepare( $sql, ...$args ) {
		return $this->phase(
			'prepare',
			static function () use ( $sql, $args ) {
				foreach ( $args as $arg ) {
					$sql = preg_replace_callback(
						'/%[ids]/',
						static function ( $placeholder ) use ( $arg ) {
							return '%i' === $placeholder[0] ? '`' . $arg . '`' : ( '%d' === $placeholder[0] ? (string) (int) $arg : "'" . addslashes( $arg ) . "'" );
						},
						$sql,
						1
					);
				}
				return $sql;
			}
		);
	}
	/**
	 * Execute or fault one database phase.
	 *
	 * @throws RuntimeException Injected database exception.
	 *
	 * @param mixed $name Fixture name.
	 * @param mixed $normal Fixture normal.
	 */
	private function phase( $name, $normal ) {
		$this->events[] = $name;
		if ( empty( $this->faults[ $name ] ) ) {
			return $normal(); }
		$fault = array_shift( $this->faults[ $name ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal ); }
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private diagnostic' ); }
		if ( 'dirty' === $fault ) {
			$result           = $normal();
			$this->last_error = 'private diagnostic';
			return $result;
		}
		return $fault;
	}
	/**
	 * Find a matching row using the finite SQL predicates used by this fixture.
	 *
	 * @param mixed $row Fixture row.
	 * @param mixed $sql Fixture SQL.
	 */
	private function matches( $row, $sql ) {
		$where = substr( $sql, strpos( $sql, 'WHERE' ) );
		preg_match_all( '/\b(id|item_id|version_role|language_code|timeline_group|readiness_status)\s*(=|<>)\s*(\d+|\'(?:\\\\.|[^\'])*\')/', $where, $predicates, PREG_SET_ORDER );
		foreach ( $predicates as $predicate ) {
			$value = "'" === $predicate[3][0] ? stripslashes( substr( $predicate[3], 1, -1 ) ) : $predicate[3];
			$equal = (string) ( $row[ $predicate[1] ] ?? '' ) === $value;
			if ( ( '=' === $predicate[2] && ! $equal ) || ( '<>' === $predicate[2] && $equal ) ) {
				return false; }
		}
		if ( preg_match( '/\bid IN \(([^)]+)\)/', $sql, $match ) ) {
			$ids = array_map( 'intval', explode( ',', $match[1] ) );
			if ( ! in_array( (int) $row['id'], $ids, true ) ) {
				return false; }
		}
		return true;
	}
	/**
	 * Return a current matching version row list in canonical ID order.
	 *
	 * @param mixed $sql Fixture SQL.
	 */
	private function matching_versions( $sql ) {
		$rows = array();
		foreach ( $this->rows as $row ) {
			if ( $this->matches( $row, $sql ) ) {
				$rows[] = $row; }
		}
		usort(
			$rows,
			static function ( $left, $right ) {
				return (int) $left['id'] <=> (int) $right['id']; }
		);
		return $rows;
	}
	/**
	 * Execute or fault one query or portable transaction-state probe.
	 *
	 * @throws RuntimeException Unexpected SQL or transaction control.
	 *
	 * @param mixed $sql Fixture SQL.
	 */
	public function query( $sql ) {
		$this->queries[]   = $sql;
		$this->last_result = array();
		if ( null === $sql ) {
			throw new RuntimeException( 'Unexpected database or transaction control.' );
		}
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			$name = substr( $sql, strlen( 'SAVEPOINT ' ) );
			return $this->phase(
				'savepoint',
				function () use ( $name ) {
					if ( $this->transaction_active ) {
						$this->savepoints[ $name ] = true; }
					return 0;
				}
			);
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $sql, strlen( 'RELEASE SAVEPOINT ' ) );
			return $this->phase(
				'release_savepoint',
				function () use ( $name ) {
					if ( ! $this->transaction_active || ! isset( $this->savepoints[ $name ] ) ) {
						$this->last_error             = 'Savepoint does not exist.';
						$this->transaction_error_code = 1305;
						return false;
					}
					unset( $this->savepoints[ $name ] );
					return 0;
				}
			);
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->controls[] = 'start';
			return $this->phase(
				'start',
				function () {
					$this->rollback_preimage  = $this->rows;
					$this->transaction_active = true;
					return 0;
				}
			);
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			$this->controls[] = 'commit';
			return $this->phase(
				'commit',
				function () {
					$this->transaction_active = false;
					$this->savepoints         = array();
					$this->rollback_preimage  = null;
					return 0;
				}
			);
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			$this->controls[] = 'rollback';
			return $this->phase(
				'rollback',
				function () {
					if ( is_array( $this->rollback_preimage ) ) {
						$this->rows = $this->rollback_preimage; }
					$this->transaction_active = false;
					$this->savepoints         = array();
					$this->rollback_preimage  = null;
					return 0;
				}
			);
		}
		if ( str_contains( $sql, 'FROM information_schema.TABLES' ) ) {
			preg_match( "/CAST\\('([^']+)' AS BINARY\\)/", $sql, $match );
			$table = $match[1] ?? '';
			return $this->phase(
				'engine',
				function () use ( $table ) {
					if ( ! isset( $this->engines[ $table ] ) ) {
						return 0; }
					$this->last_result[] = (object) array(
						'table_name' => $table,
						'engine'     => $this->engines[ $table ],
					);
					return 1;
				}
			);
		}
		if ( str_starts_with( $sql, 'UPDATE ' ) ) {
			return $this->phase(
				'retire',
				function () use ( $sql ) {
					$count = 0;
					foreach ( $this->rows as &$row ) {
						if ( $this->matches( $row, $sql ) ) {
							$row['readiness_status'] = 'quarantined';
							$row['is_primary']       = 0;
							++$count;
						}
					}
					unset( $row );
					return $count;
				}
			);
		}
		if ( str_contains( $sql, 'FROM `fixture_items`' ) ) {
			return $this->phase(
				'item',
				function () use ( $sql ) {
					preg_match( '/WHERE id = (\d+)/', $sql, $match );
					$item_id = isset( $match[1] ) ? (int) $match[1] : 0;
					if ( ! isset( $this->items[ $item_id ] ) ) {
						return 0; }
					$this->last_result[] = (object) array( 'id' => $item_id );
					return 1;
				}
			);
		}
		if ( str_contains( $sql, 'SELECT id,source_metadata FROM' ) ) {
			return $this->phase(
				'candidates',
				function () use ( $sql ) {
					if ( is_array( $this->candidate_override ) ) {
						$this->last_result = $this->candidate_override[1];
						return $this->candidate_override[0]; }
					$rows = array_slice( $this->matching_versions( $sql ), 0, 1001 );
					foreach ( $rows as $row ) {
						$this->last_result[] = (object) array(
							'id'              => $row['id'],
							'source_metadata' => $row['source_metadata'] ?? null,
						);
					}
					return count( $this->last_result );
				}
			);
		}
		if ( str_starts_with( $sql, 'SELECT id FROM `fixture_item_versions`' ) ) {
			$name = str_contains( $sql, 'id <>' ) ? 'absence' : 'keeper';
			return $this->phase(
				$name,
				function () use ( $sql ) {
					foreach ( $this->matching_versions( $sql ) as $row ) {
						$this->last_result[] = (object) array( 'id' => $row['id'] );
						break;
					}
					return count( $this->last_result );
				}
			);
		}
		throw new RuntimeException( 'Unexpected database or transaction control.' );
	}
	/**
	 * Expose only the current MySQL-compatible transaction diagnostic.
	 *
	 * @param mixed $sql Fixture SQL.
	 * @param mixed $output Fixture output mode.
	 */
	public function get_row( $sql, $output = null ) {
		unset( $output );
		if ( 'SHOW ERRORS LIMIT 1' !== $sql || null === $this->transaction_error_code ) {
			return null; }
		$code                         = $this->transaction_error_code;
		$this->transaction_error_code = null;
		return array( 'Code' => $code );
	}
}

/** Controlled principal stub for original-scope drift cases. */
function get_current_user_id() {
	return $GLOBALS['canonical_actor'] ?? 41; }

/** Exact passive LMS reference adapter response with a fixture hook. */
class Free_Library_LMS_Authoring_Adapter {
	/** Recorded version/item request tuples.
	 *
	 * @var array
	 */
	public static $calls = array();
	/** Configured v1 response override.
	 *
	 * @var array|null
	 */
	public static $response = null;
	/** Hook for authority and request-context fault cases.
	 *
	 * @var callable|null
	 */
	public static $hook = null;
	/** Reset the adapter between independent cases. */
	public static function reset() {
		self::$calls    = array();
		self::$response = null;
		self::$hook     = null; }
	/**
	 * Return the configured exact v1 envelope and expose the requested IDs.
	 *
	 * @param mixed $version_ids Requested version IDs.
	 * @param mixed $item_ids Requested item IDs.
	 */
	public static function inspect_library_reference_deletion( $version_ids, $item_ids = array() ) {
		self::$calls[] = array( $version_ids, $item_ids );
		$response      = is_array( self::$response ) ? self::$response : canonical_lms_reference_envelope();
		if ( is_callable( self::$hook ) ) {
			return call_user_func( self::$hook, $response, $version_ids, $item_ids ); }
		return $response; }
}

/**
 * Create a real service with a fresh isolated database.
 *
 * @param bool $transaction_active Whether the caller already owns a transaction.
 */
function canonical_reset( $transaction_active = false ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated CLI wpdb double is reset for each case.
	$GLOBALS['wpdb']                              = new Canonical_Subtitle_DB();
	$GLOBALS['canonical_language_normalizations'] = 0;
	$GLOBALS['canonical_timeline_normalizations'] = 0;
	$GLOBALS['canonical_actor']                   = 41;
	$GLOBALS['wpdb']->rows                        = array(
		7 => canonical_row(),
		8 => canonical_row( array( 'id' => 8 ) ),
	);
	$GLOBALS['wpdb']->items                       = array( 2 => array( 'id' => 2 ) );
	$GLOBALS['wpdb']->engines                     = array(
		'fixture_items'         => 'InnoDB',
		'fixture_item_versions' => 'InnoDB',
	);
	$GLOBALS['wpdb']->transaction_active          = $transaction_active;
	if ( $transaction_active ) {
		$GLOBALS['wpdb']->rollback_preimage = $GLOBALS['wpdb']->rows; }
	Free_Library_LMS_Authoring_Adapter::reset();
	return $GLOBALS['wpdb'];
}
/**
 * Build a subtitle row without depending on service internals.
 *
 * @param mixed $changes Fixture changes.
 */
function canonical_row( $changes = array() ) {
	return array_merge(
		array(
			'id'               => 7,
			'item_id'          => 2,
			'version_role'     => 'subtitle',
			'language_code'    => 'en',
			'timeline_group'   => 'original',
			'readiness_status' => 'ready',
			'is_primary'       => 1,
			'source_metadata'  => null,
			'unrelated'        => 'retained',
		),
		$changes
	);
}
/**
 * Assert a behavior.
 *
 * @param mixed $condition Fixture condition.
 * @param mixed $message Fixture message.
 */
function canonical_assert( $condition, $message ) {
	++$GLOBALS['canonical_checks'];
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI failure diagnostic.
		fwrite( STDERR, "FAIL: $message\n" );
		exit( 1 ); }
}
/**
 * Assert the finite failure envelope.
 *
 * @param mixed $result Fixture result.
 * @param mixed $item_id Fixture item id.
 * @param mixed $expected_data Optional exact finite data override.
 */
function canonical_error( $result, $item_id = 2, $expected_data = null ) {
	$expected_data = is_array( $expected_data ) ? $expected_data : array(
		'status'  => 500,
		'item_id' => (int) $item_id,
	);
	canonical_assert( is_wp_error( $result ) && 'media_version_save_failed' === $result->get_error_code(), 'Failure uses the finite existing code.' );
	canonical_assert(
		$expected_data === $result->get_error_data() && 'The media version could not be saved.' === $result->get_error_message(),
		'Failure never includes raw diagnostics.'
	);
}

/**
 * Build the exact reference envelope consumed by the real private checker.
 *
 * @param mixed $decision Exact contract-v1 decision.
 * @param mixed $reason Exact contract-v1 reason.
 * @param mixed $fields Response field overrides.
 * @param mixed $source Exact contract-v1 source.
 */
function canonical_lms_reference_envelope( $decision = 'allow', $reason = 'no_references', $fields = array(), $source = 'none' ) {
	return array_merge(
		array(
			'decision'                 => $decision,
			'reason'                   => $reason,
			'library_version_ids'      => array(),
			'library_item_ids'         => array(),
			'working_media_source_ids' => array(),
			'working_media_track_ids'  => array(),
			'published_revision_ids'   => array(),
			'published_course_ids'     => array(),
			'contract_version'         => 1,
			'source'                   => $source,
		),
		$fields
	);
}

/**
 * Create a native candidate row without normalizing its database cells.
 *
 * @param mixed $id Raw native candidate ID.
 * @param mixed $source_metadata Raw native metadata cell.
 */
function canonical_candidate( $id, $source_metadata = null ) {
	return (object) array(
		'id'              => $id,
		'source_metadata' => $source_metadata,
	);
}

/**
 * Assert finite adapter-check failure without exposing diagnostics.
 *
 * @param mixed $result Adapter check result.
 */
function canonical_reference_check_error( $result ) {
	canonical_assert( is_wp_error( $result ) && 'library_lms_reference_check_failed' === $result->get_error_code(), 'Malformed or unavailable LMS reference authority uses the existing finite error.' );
	canonical_assert(
		array( 'status' => 503 ) === $result->get_error_data() && 'The LMS reference check failed, so subtitle replacement was stopped.' === $result->get_error_message(),
		'LMS reference failures expose no adapter or database detail.'
	);
}

/**
 * Assert finite subtitle reference refusal without exposing reference IDs.
 *
 * @param mixed $result Subtitle retirement result.
 */
function canonical_subtitle_reference_error( $result ) {
	canonical_assert( is_wp_error( $result ) && 'subtitle_retirement_referenced' === $result->get_error_code(), 'Managed or referenced candidates use the finite subtitle-retirement refusal.' );
	canonical_assert(
		array( 'status' => 409 ) === $result->get_error_data() && 'This subtitle track contains LMS-managed or referenced versions and cannot be replaced here.' === $result->get_error_message(),
		'Subtitle reference refusal exposes only its fixed status and message.'
	);
}

$GLOBALS['canonical_checks'] = 0;
$source_root                 = getenv( 'FREE_LIBRARY_TEST_SOURCE_ROOT' );
$source_root                 = $source_root ? $source_root : dirname( __DIR__ );
require_once $source_root . '/free-library/includes/services/class-free-library-media-service.php';
$service = ( new ReflectionClass( 'Free_Library_Media_Service' ) )->newInstanceWithoutConstructor();
$db      = canonical_reset( true );
$keeper  = $db->rows[7];
foreach ( array(
	'language_code'    => 'de',
	'timeline_group'   => 'other',
	'item_id'          => 3,
	'readiness_status' => 'processing',
	'version_role'     => 'main',
) as $field => $value ) {
	$fixture_id              = count( $db->rows ) + 7;
	$db->rows[ $fixture_id ] = canonical_row(
		array(
			'id'   => $fixture_id,
			$field => $value,
		)
	);
}
$unrelated = array_slice( $db->rows, 2, null, true );
canonical_assert( 1 === $service->enforce_canonical_subtitle( '2', ' EN ', 'Original!', '7' ), 'Healthy retirement returns its native affected count.' );
canonical_assert( $db->rows[7] === $keeper && 'quarantined' === $db->rows[8]['readiness_status'] && 0 === $db->rows[8]['is_primary'] && 'retained' === $db->rows[8]['unrelated'], 'Only the competing ready subtitle is retired; keeper and other fields survive.' );
canonical_assert( array_slice( $db->rows, 2, null, true ) === $unrelated, 'Other item, language, timeline, role and non-ready rows are retained.' );
canonical_assert( 1 === $GLOBALS['canonical_language_normalizations'] && 1 === $GLOBALS['canonical_timeline_normalizations'], 'Tuple normalization happens once.' );
canonical_assert(
	2 === count(
		array_filter(
			$db->events,
			static function ( $event ) {
				return 'engine' === $event;
			}
		)
	),
	'Both current item and version tables prove InnoDB before row admission.'
);
canonical_assert( array_search( 'item', $db->events, true ) < array_search( 'keeper', $db->events, true ), 'The item row lock precedes the exact keeper query.' );
canonical_assert( array( array( array( 8 ), array() ) ) === Free_Library_LMS_Authoring_Adapter::$calls, 'Only the inspected candidate IDs reach the exact v1 adapter envelope.' );
canonical_assert( true === $db->transaction_active && array() === $db->controls, 'A borrowed caller transaction receives no owner start, commit, or rollback.' );
canonical_assert( 0 === $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ), 'Replaying an already complete tuple returns clean native zero.' );
canonical_assert( false === $db->suppressed, 'Healthy proof restores error suppression.' );
canonical_assert( 1 === count( Free_Library_LMS_Authoring_Adapter::$calls ) && ! in_array( 'retire', array_slice( $db->events, array_search( 'absence', $db->events, true ) + 1 ), true ), 'An already complete replay does not consult LMS or retire a row.' );

foreach ( array(
	'id'               => 999,
	'item_id'          => 3,
	'version_role'     => 'main',
	'language_code'    => 'de',
	'timeline_group'   => 'other',
	'readiness_status' => 'processing',
) as $field => $value ) {
	$db                    = canonical_reset( true );
	$db->rows[7][ $field ] = $value;
	$before                = $db->rows;
	canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
	canonical_assert( $before === $db->rows && ! in_array( 'retire', $db->events, true ), 'A missing or mismatched keeper refuses before any retirement.' );
}
foreach ( array( 0, -1, '02', '9223372036854775808', false, 2.0, array(), new stdClass() ) as $invalid ) {
	$db = canonical_reset( true );
	canonical_error( $service->enforce_canonical_subtitle( $invalid, 'en', 'original', 7 ), 0 );
	canonical_assert( array() === $db->events, 'Invalid parent identity cannot query or retire.' );
	canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', $invalid ) );
}
foreach ( array( array( 2, array(), 'original', 7 ), array( 2, 'en', 1, 7 ) ) as $invalid_track ) {
	$db = canonical_reset( true );
	canonical_error( $service->enforce_canonical_subtitle( $invalid_track[0], $invalid_track[1], $invalid_track[2], $invalid_track[3] ) );
	canonical_assert( array() === $db->events && 0 === $GLOBALS['canonical_language_normalizations'] && 0 === $GLOBALS['canonical_timeline_normalizations'], 'Invalid language/timeline types are refused before query or normalization.' );
}
foreach ( array( 'prepare', 'engine', 'item', 'keeper', 'candidates', 'retire', 'absence' ) as $phase ) {
	foreach ( array( false, 'throw', 'dirty', true, '0', -1, null ) as $fault ) {
		$db                   = canonical_reset( true );
		$db->suppressed       = true;
		$db->faults[ $phase ] = array( $fault );
		canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
		canonical_assert( true === $db->suppressed, 'Every failure restores previous suppression.' );
		canonical_assert( true === $db->transaction_active && array() === $db->controls, 'Borrowed query and write faults leave transaction completion with the caller.' );
		if ( 'retire' === $phase && 'dirty' === $fault ) {
			canonical_assert( 'quarantined' === $db->rows[8]['readiness_status'], 'Applied write plus diagnostic is failure and may leave its database effect.' );
		}
		if ( in_array( $phase, array( 'prepare', 'engine', 'item', 'keeper', 'candidates' ), true ) ) {
			canonical_assert( ! in_array( 'retire', $db->events, true ), 'Failed keeper proof prevents retirement.' ); }
	}
}
foreach ( array( 'keeper', 'absence' ) as $phase ) {
	foreach ( array( array(), array( array( 'id' => 7 ) ), array( (object) array( 'id' => '07' ) ), array( (object) array( 'id' => 999 ) ) ) as $rows ) {
		$db                   = canonical_reset( true );
		$db->faults[ $phase ] = array(
			static function ( $database ) use ( $rows ) {
							$database->last_result = $rows;
							return 1;
			},
		);
		canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
	}
}
$db                   = canonical_reset( true );
$db->faults['retire'] = array( 0 );
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( 'ready' === $db->rows[8]['readiness_status'], 'Native zero cannot conceal a retained competitor.' );
$db                    = canonical_reset( true );
$db->faults['absence'] = array(
	static function ( $database ) {
		$database->last_result = array( (object) array( 'id' => 8 ) );
		return 0;
	},
);
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( 'quarantined' === $db->rows[8]['readiness_status'], 'A failed final proof reports failure without claiming earlier writes were rolled back.' );

// Owned idle retirement commits exactly once; an empty replay remains a read-only zero.
$db                = canonical_reset( false );
$owned_before      = $db->rows;
$owned_first       = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
$owned_after_first = count(
	array_filter(
		$db->queries,
		static function ( $query ) {
			return str_starts_with( $query, 'UPDATE ' );
		}
	)
);
canonical_assert( 1 === $owned_first && array( 'start', 'commit' ) === $db->controls && false === $db->transaction_active, 'Owned idle retirement requires exact native start/commit acknowledgements.' );
canonical_assert( $owned_before[7] === $db->rows[7] && 'quarantined' === $db->rows[8]['readiness_status'] && 0 === $db->rows[8]['is_primary'], 'Owned commit retains only the exact retired candidate postimage.' );
canonical_assert( 0 === $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ), 'Owned replay returns zero after candidate absence is proved.' );
canonical_assert(
	array( 'start', 'commit', 'start', 'commit' ) === $db->controls && 0 === (
		count(
			array_filter(
				$db->queries,
				static function ( $query ) {
					return str_starts_with( $query, 'UPDATE ' );
				}
			)
		) - $owned_after_first
	),
	'Owned replay commits its bounded read scope without a second retirement.'
);
canonical_assert( 1 === count( Free_Library_LMS_Authoring_Adapter::$calls ), 'The empty owned replay does not consult the LMS adapter.' );

// An applied write plus a native diagnostic is rolled back only when this method owns the idle transaction.
$db                   = canonical_reset( false );
$owned_preimage       = $db->rows;
$db->faults['retire'] = array( 'dirty' );
$owned_failed         = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
canonical_error( $owned_failed );
canonical_assert( $owned_preimage === $db->rows && array( 'start', 'rollback' ) === $db->controls && false === $db->transaction_active, 'Owned failure after an applied retirement restores the complete original row preimage.' );
canonical_assert( ! in_array( 'commit', $db->controls, true ), 'An owned failed retirement never commits.' );

// A borrowed caller transaction keeps a partial write for its caller-owned rollback.
$db                   = canonical_reset( true );
$borrowed_preimage    = $db->rows;
$db->faults['retire'] = array( 'dirty' );
$borrowed_failed      = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
canonical_error( $borrowed_failed );
canonical_assert( 'quarantined' === $db->rows[8]['readiness_status'] && true === $db->transaction_active && array() === $db->controls, 'A borrowed applied-write fault stays visible while the caller retains transaction ownership.' );
$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
canonical_assert( $borrowed_preimage === $db->rows && array( 'rollback' ) === $db->controls, 'The caller can restore its borrowed transaction preimage.' );

// LMS-managed metadata is a hard marker even when the marker value is false or null.
foreach ( array( 'lms_upload_claim', 'lms_projection', 'lms_source_subtitle_revision', 'lms_resource_copy_claim' ) as $marker ) {
	foreach ( array( false, null ) as $marker_value ) {
		$db                             = canonical_reset( true );
		$db->rows[8]['source_metadata'] = wp_json_encode( array( $marker => $marker_value ) );
		$marker_preimage                = $db->rows;
		$marker_result                  = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
		canonical_subtitle_reference_error( $marker_result );
		canonical_assert( $marker_preimage === $db->rows && array() === Free_Library_LMS_Authoring_Adapter::$calls && ! in_array( 'retire', $db->events, true ), 'Every top-level marker presence retains the candidate before adapter or retirement: ' . $marker );
		canonical_assert( true === $db->transaction_active && array() === $db->controls, 'Borrowed marker refusal leaves transaction control with its caller.' );
	}
}

// Empty and object metadata remain admissible; malformed or nonempty scalar JSON fails closed.
foreach ( array( '', '{}' ) as $empty_metadata ) {
	$db                             = canonical_reset( true );
	$db->rows[8]['source_metadata'] = $empty_metadata;
	canonical_assert( 1 === $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ), 'Empty metadata remains a valid unreferenced candidate.' );
}
foreach ( array( '{malformed', '"private scalar"', 'false', '0' ) as $invalid_metadata ) {
	$db                             = canonical_reset( true );
	$db->rows[8]['source_metadata'] = $invalid_metadata;
	$metadata_preimage              = $db->rows;
	canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
	canonical_assert( $metadata_preimage === $db->rows && array() === Free_Library_LMS_Authoring_Adapter::$calls && ! in_array( 'retire', $db->events, true ), 'Malformed or nonempty scalar metadata is retained before adapter inspection.' );
}

// A complete blocked adapter envelope is mapped to a finite status-only refusal.
$db               = canonical_reset( false );
$blocked_preimage = $db->rows;
Free_Library_LMS_Authoring_Adapter::$response = canonical_lms_reference_envelope(
	'blocked',
	'lms_reference_exists',
	array(
		'working_media_source_ids' => array( 81 ),
		'working_media_track_ids'  => array( 91 ),
		'published_revision_ids'   => array( 101 ),
		'published_course_ids'     => array( 201 ),
	),
	'gateway'
);
$blocked_result                               = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
canonical_subtitle_reference_error( $blocked_result );
canonical_assert( $blocked_preimage === $db->rows && array( 'start', 'rollback' ) === $db->controls && ! in_array( 'retire', $db->events, true ), 'Working/published LMS references deny before retirement and roll back only the owned transaction.' );
canonical_assert( array( array( array( 8 ), array() ) ) === Free_Library_LMS_Authoring_Adapter::$calls, 'The adapter receives only the exact candidate version list.' );
canonical_assert( false === strpos( $blocked_result->get_error_message(), '81' ) && array( 'status' => 409 ) === $blocked_result->get_error_data(), 'The public refusal never exposes working, published, course, or revision IDs.' );

// Malformed, unavailable, or throwing adapter outcomes retain the established 503.
$malformed_reference = canonical_lms_reference_envelope();
unset( $malformed_reference['published_course_ids'] );
$bad_reference_list = canonical_lms_reference_envelope(
	'blocked',
	'lms_reference_exists',
	array( 'working_media_source_ids' => array( 9, 8 ) ),
	'gateway'
);
$reference_failures = array(
	'unavailable'    => canonical_lms_reference_envelope( 'unavailable', 'reference_lookup_failed' ),
	'malformed keys' => $malformed_reference,
	'malformed IDs'  => $bad_reference_list,
	'throwing'       => null,
);
foreach ( $reference_failures as $failure_name => $failure_response ) {
	$db                 = canonical_reset( true );
	$reference_preimage = $db->rows;
	Free_Library_LMS_Authoring_Adapter::$response = $failure_response;
	if ( 'throwing' === $failure_name ) {
		Free_Library_LMS_Authoring_Adapter::$hook = static function () {
			throw new RuntimeException( 'private adapter diagnostic' );
		};
	}
	$reference_result = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
	canonical_reference_check_error( $reference_result );
	canonical_assert( $reference_preimage === $db->rows && ! in_array( 'retire', $db->events, true ), 'Untrusted adapter result blocks retirement: ' . $failure_name );
	canonical_assert( true === $db->transaction_active && array() === $db->controls, 'Borrowed adapter failure does not control the caller transaction.' );
}

// An empty competitor census returns zero without an adapter call or an update.
$db = canonical_reset( false );
unset( $db->rows[8] );
canonical_assert( 0 === $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ), 'An empty current competitor set returns native zero.' );
canonical_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls && ! in_array( 'retire', $db->events, true ) && array( 'start', 'commit' ) === $db->controls, 'Empty competitors commit only their owned read scope and skip LMS inspection/retirement.' );

// The locked candidate result is a strict, bounded native list of ordered canonical rows.
$too_many_candidates = array();
for ( $candidate_id = 8; $candidate_id <= 1008; ++$candidate_id ) {
	$too_many_candidates[] = canonical_candidate( $candidate_id );
}
$candidate_failures = array(
	'non-list result'     => array( 1, array( 1 => canonical_candidate( 8 ) ) ),
	'non-array result'    => array( 1, 'private result' ),
	'malformed row'       => array(
		1,
		array(
			array(
				'id'              => 8,
				'source_metadata' => null,
			),
		),
	),
	'extra row field'     => array(
		1,
		array(
			(object) array(
				'id'              => 8,
				'source_metadata' => null,
				'extra'           => true,
			),
		),
	),
	'non-string metadata' => array( 1, array( canonical_candidate( 8, 1 ) ) ),
	'duplicate IDs'       => array( 2, array( canonical_candidate( 8 ), canonical_candidate( 8 ) ) ),
	'unsorted IDs'        => array( 2, array( canonical_candidate( 9 ), canonical_candidate( 8 ) ) ),
	'count mismatch'      => array( 2, array( canonical_candidate( 8 ) ) ),
	'over 1000'           => array( 1001, $too_many_candidates ),
);
foreach ( $candidate_failures as $failure_name => $candidate_result ) {
	$db                     = canonical_reset( true );
	$candidate_preimage     = $db->rows;
	$db->candidate_override = $candidate_result;
	$candidate_error        = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
	canonical_error( $candidate_error );
	canonical_assert( $candidate_preimage === $db->rows && array() === Free_Library_LMS_Authoring_Adapter::$calls && ! in_array( 'retire', $db->events, true ), 'Invalid candidate native envelope fails before adapter or retirement: ' . $failure_name );
	canonical_assert( true === $db->transaction_active && array() === $db->controls, 'Borrowed candidate refusal leaves transaction completion to the caller.' );
}

// Current engine proof is required for both tables before any row lock or write.
foreach ( array( 'fixture_items', 'fixture_item_versions' ) as $wrong_engine_table ) {
	$db                                 = canonical_reset( true );
	$db->engines[ $wrong_engine_table ] = 'MyISAM';
	$engine_preimage                    = $db->rows;
	canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
	canonical_assert( $engine_preimage === $db->rows && ! in_array( 'item', $db->events, true ) && ! in_array( 'keeper', $db->events, true ) && ! in_array( 'retire', $db->events, true ), 'A non-InnoDB current table prevents row admission and retirement.' );
}

// A caller whose transaction state is unknown is refused without owned controls.
$db                      = canonical_reset( false );
$db->faults['savepoint'] = array( 'throw' );
$unknown_tx_preimage     = $db->rows;
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( $unknown_tx_preimage === $db->rows && array() === $db->controls && ! in_array( 'item', $db->events, true ), 'Unknown transaction state refuses before item locking or owned controls.' );

// Nonzero control results and failed rollback remain finite; an applied commit is never reported as success.
$db                  = canonical_reset( false );
$db->faults['start'] = array( 1 );
$start_preimage      = $db->rows;
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( $start_preimage === $db->rows && array( 'start' ) === $db->controls && false === $db->transaction_active, 'A nonzero native start acknowledgement is rejected without proceeding.' );

$db                   = canonical_reset( false );
$db->faults['start']  = array( 'dirty' );
$dirty_start_preimage = $db->rows;
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( $dirty_start_preimage === $db->rows && array( 'start', 'rollback' ) === $db->controls && false === $db->transaction_active, 'A start diagnostic after application triggers exact owned rollback.' );

$db                     = canonical_reset( false );
$db->faults['retire']   = array( false );
$db->faults['rollback'] = array( false );
$rollback_error         = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
canonical_error(
	$rollback_error,
	2,
	array(
		'status'              => 500,
		'item_id'             => 2,
		'transaction_outcome' => 'unknown',
	)
);
canonical_assert( true === $db->transaction_active && array( 'start', 'rollback' ) === $db->controls, 'Failed owned rollback reports an unknown finite outcome and leaves the connection active.' );

$db                   = canonical_reset( false );
$db->faults['commit'] = array(
	static function ( $database, $normal ) {
		$normal();
		return false;
	},
);
$applied_commit       = $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 );
canonical_error(
	$applied_commit,
	2,
	array(
		'status'              => 500,
		'item_id'             => 2,
		'transaction_outcome' => 'unknown',
	)
);
canonical_assert( false === $db->transaction_active && array( 'start', 'commit' ) === $db->controls && 'quarantined' === $db->rows[8]['readiness_status'], 'An applied commit with a false acknowledgement is never reported as successful or blindly rolled back.' );

// Principal or driver drift after adapter inspection blocks later business SQL and cleans up only the original owner.
foreach ( array( 'driver', 'principal' ) as $drift ) {
	foreach ( array( false, true ) as $borrowed ) {
		$db                                       = canonical_reset( $borrowed );
		$db->suppressed                           = true;
		$original_database                        = $db;
		$replacement_database                     = new Canonical_Subtitle_DB();
		$drift_preimage                           = $db->rows;
		$reference_query_count                    = null;
		Free_Library_LMS_Authoring_Adapter::$hook = static function ( $response ) use ( $drift, $replacement_database, &$reference_query_count ) {
			$reference_query_count = count( $GLOBALS['wpdb']->queries );
			if ( 'driver' === $drift ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate driver drift after adapter inspection.
				$GLOBALS['wpdb'] = $replacement_database;
			} else {
				++$GLOBALS['canonical_actor']; }
			return $response;
		};
		canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
		$suffix                       = array_slice( $original_database->queries, $reference_query_count );
		$business_queries_after_drift = array_values(
			array_filter(
				$suffix,
				static function ( $query ) {
					return str_starts_with( $query, 'SELECT ' ) || str_starts_with( $query, 'UPDATE ' );
				}
			)
		);
		canonical_assert( array() === $business_queries_after_drift, 'Principal/driver drift prevents later keeper, candidate, retirement, or absence SQL.' );
		canonical_assert( $drift_preimage === $original_database->rows && true === $original_database->suppressed, 'Original connection cleanup restores its data preimage and suppression state.' );
		canonical_assert( array() === $replacement_database->queries && array() === $replacement_database->controls && false === $replacement_database->suppressed, 'The replacement connection is never used for cleanup or control.' );
		if ( $borrowed ) {
			canonical_assert( true === $original_database->transaction_active && array() === $original_database->controls && array() === $suffix, 'Borrowed drift performs no owner controls and leaves the caller transaction active.' );
		} else {
			canonical_assert( false === $original_database->transaction_active && array( 'start', 'rollback' ) === $original_database->controls, 'Owned drift rolls back only on the original connection.' );
			canonical_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $suffix, true ), 'Owned drift cleanup uses the original native transaction.' );
		}
	}
}

// A competitor admitted after census is not part of the ID-bounded UPDATE and remains ready.
$db                   = canonical_reset( true );
$late_preimage        = $db->rows;
$db->faults['retire'] = array(
	static function ( $database, $normal ) {
		$database->rows[9] = canonical_row( array( 'id' => 9 ) );
		return $normal();
	},
);
canonical_error( $service->enforce_canonical_subtitle( 2, 'en', 'original', 7 ) );
canonical_assert( 'quarantined' === $db->rows[8]['readiness_status'] && 'ready' === $db->rows[9]['readiness_status'], 'The update retires only the inspected ID even if a later matching competitor appears.' );
canonical_assert( true === $db->transaction_active && array() === $db->controls, 'The late-competitor fault preserves the borrowed transaction contract.' );
$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
canonical_assert( $late_preimage === $db->rows, 'The caller can roll back both retirement and its late competing insert.' );

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CLI test summary, no HTML rendering.
echo "Canonical subtitle completion passed ({$GLOBALS['canonical_checks']} assertions).\n";
