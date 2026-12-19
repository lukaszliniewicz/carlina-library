<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The dotted standalone fixture contains required WordPress dependency doubles.
/**
 * Exercise the actual sorting-date helper without WordPress, provider or database I/O.
 *
 * PARENT_DATE_SOURCE_ROOT or the first CLI argument may select a preimage repository.
 */
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The isolated fixture groups its minimal WordPress dependency doubles.
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/** Minimal finite WordPress error double. */
final class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	public $code;
	/**
	 * Safe message.
	 *
	 * @var string
	 */
	public $message;
	/**
	 * Error details.
	 *
	 * @var array
	 */
	public $data;

	/**
	 * Capture the production error's exact fields.
	 *
	 * @param string $code Error code.
	 * @param string $message Safe message.
	 * @param array  $data Error details.
	 */
	public function __construct( $code, $message, $data ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}

/**
 * Return unchanged translation text for the isolated fixture.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string Unchanged text.
 */
function __( $text, $domain = '' ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- WordPress function and class doubles share this isolated fixture.
	unset( $domain );
	return $text;
}

/**
 * Recognize the fixture's finite error double.
 *
 * @param mixed $result Result.
 * @return bool Whether it is an error.
 */
function is_wp_error( $result ) {
	return $result instanceof WP_Error;
}

/**
 * Supply a fixed WordPress clock and record capture count.
 *
 * @param string $type Requested format.
 * @return string Fixed timestamp.
 */
function current_time( $type ) {
	parent_date_assert( 'mysql' === $type, 'sorting dates request the WordPress mysql clock' );
	++$GLOBALS['parent_date_clock_calls'];
	return '2026-10-05 12:34:56';
}

/** Record cache calls so helper-local side effects cannot hide. */
function free_library_bump_public_cache_version() {
	++$GLOBALS['parent_date_cache_calls'];
}

/** Minimal table-name dependency double. */
final class Free_Library_Database {
	/**
	 * Return a stateless dependency double.
	 *
	 * @return self Dependency.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Supply isolated table identifiers.
	 *
	 * @param string $name Logical table name.
	 * @return string Identifier.
	 */
	public function get_table_name( $name ) {
		return 'fixture_' . $name;
	}
}

/** Scripted wpdb double with independently faultable operation phases. */
final class Parent_Date_Wpdb {
	/**
	 * Raw diagnostic, deliberately allowed to be malformed.
	 *
	 * @var mixed
	 */
	public $last_error = 'Old diagnostic.';
	/**
	 * Phase selected for a fault.
	 *
	 * @var string
	 */
	public $fault_phase = '';
	/**
	 * Fault mode.
	 *
	 * @var string
	 */
	public $fault_mode = '';
	/**
	 * Fault diagnostic.
	 *
	 * @var mixed
	 */
	public $diagnostic = 'Private database diagnostic.';
	/**
	 * Parent type result.
	 *
	 * @var mixed
	 */
	public $type_result = 'container';
	/**
	 * Update result.
	 *
	 * @var mixed
	 */
	public $update_result = 1;
	/**
	 * Whether readback mirrors the submitted fields.
	 *
	 * @var bool
	 */
	public $mirror_write = true;
	/**
	 * Explicit readback result.
	 *
	 * @var mixed
	 */
	public $readback = null;
	/**
	 * Submitted writes.
	 *
	 * @var array
	 */
	public $writes = array();
	/**
	 * Observed database phases.
	 *
	 * @var array
	 */
	public $phases = array();
	/**
	 * Prepared SQL templates and arguments.
	 *
	 * @var array
	 */
	public $prepared = array();
	/**
	 * Unexpected transaction controls.
	 *
	 * @var array
	 */
	public $controls = array();

	/**
	 * Return or fault one database phase.
	 *
	 * @param string $phase Phase identifier.
	 * @param mixed  $result Healthy result.
	 * @return mixed Scripted result.
	 * @throws RuntimeException When the selected operation throws.
	 */
	private function run_phase( $phase, $result ) {
		$this->phases[] = $phase;
		if ( $this->fault_phase === $phase ) {
			if ( 'throw' === $this->fault_mode ) {
				throw new RuntimeException( 'Private database exception.' );
			}
			if ( 'false' === $this->fault_mode ) {
				return false;
			}
			if ( 'diagnostic' === $this->fault_mode ) {
				$this->last_error = $this->diagnostic;
			}
		}
		return $result;
	}

	/**
	 * Record production prepared statements without performing SQL interpolation.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Parameters.
	 * @return mixed Template or a fault result.
	 */
	public function prepare( $query, ...$args ) {
		$this->prepared[] = array( $query, $args );
		$phase            = false !== strpos( $query, 'logical_archetype' ) ? 'prepare_type' : 'prepare_readback';
		return $this->run_phase( $phase, $query );
	}

	/**
	 * Supply parent archetype admission.
	 *
	 * @param string $query Prepared query.
	 * @return mixed Parent type.
	 */
	public function get_var( $query ) {
		unset( $query );
		return $this->run_phase( 'type', $this->type_result );
	}

	/**
	 * Record the parent sorting-date write.
	 *
	 * @param string $table Table identifier.
	 * @param array  $data Fields.
	 * @param array  $where Exact target.
	 * @return mixed Scripted write result.
	 */
	public function update( $table, $data, $where ) {
		$this->writes[] = array( $table, $data, $where );
		return $this->run_phase( 'update', $this->update_result );
	}

	/**
	 * Supply exact current persisted fields or an explicit anomalous shape.
	 *
	 * @param string $query Prepared query.
	 * @return mixed Stored fields.
	 */
	public function get_row( $query ) {
		unset( $query );
		$result = $this->mirror_write ? (object) $this->writes[0][1] : $this->readback;
		return $this->run_phase( 'readback', $result );
	}

	/**
	 * Detect forbidden helper-local transaction controls.
	 *
	 * @param string $query SQL control.
	 * @return int Success-shaped result, still recorded as a forbidden effect.
	 */
	public function query( $query ) {
		$this->controls[] = $query;
		return 1;
	}
}

/**
 * Record a behavioral assertion and its concrete failing label.
 *
 * @param bool   $condition Expected fact.
 * @param string $label Behavioral claim.
 */
function parent_date_assert( $condition, $label ) {
	++$GLOBALS['parent_date_checks'];
	if ( ! $condition ) {
		++$GLOBALS['parent_date_failures'];
		fwrite( STDERR, "FAIL: {$label}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI assertion output.
	}
}

/** Reset database, clock and cache witnesses. */
function parent_date_reset() {
	$GLOBALS['wpdb']                    = new Parent_Date_Wpdb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The isolated fixture replaces wpdb with a no-I/O scripted double.
	$GLOBALS['parent_date_clock_calls'] = 0;
	$GLOBALS['parent_date_cache_calls'] = 0;
}

/**
 * Recognize the exact finite redacted failure.
 *
 * @param mixed $result Helper result.
 * @return bool Exact error contract.
 */
function parent_date_error_is( $result ) {
	return $result instanceof WP_Error
		&& 'item_parent_dates_failed' === $result->code
		&& 'The parent item dates could not be saved.' === $result->message
		&& array( 'status' => 500 ) === $result->data;
}

/**
 * Invoke the production private helper and check forbidden side effects.
 *
 * @param object           $service Constructor-free production service.
 * @param ReflectionMethod $method Actual private production method.
 * @return mixed Actual result.
 */
function parent_date_call( $service, $method ) {
	$result = $method->invoke( $service, 41 );
	parent_date_assert( array() === $GLOBALS['wpdb']->controls, 'private helpers never control transactions' );
	parent_date_assert( 0 === $GLOBALS['parent_date_cache_calls'], 'private helpers never invalidate the cache' );
	return $result;
}

$GLOBALS['parent_date_checks']   = 0;
$GLOBALS['parent_date_failures'] = 0;
date_default_timezone_set( 'UTC' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Pin this standalone process's epoch-zero regression independently of host timezone.
$source_root = $argv[1] ?? getenv( 'PARENT_DATE_SOURCE_ROOT' );
$source_root = $source_root ? rtrim( $source_root, '/' ) : dirname( __DIR__ );
require_once $source_root . '/free-library/includes/services/class-free-library-item-write-service.php';
require_once $source_root . '/free-library/includes/services/class-free-library-structure-service.php';

$helpers = array(
	array(
		'Free_Library_Item_Write_Service',
		'refresh_parent_sort_dates',
		array( 'prepare_type', 'type', 'update', 'prepare_readback', 'readback' ),
	),
);
foreach ( $helpers as $helper ) {
	$class = new ReflectionClass( $helper[0] );
	parent_date_assert( $class->hasMethod( $helper[1] ), $helper[1] . ' exists as an independently testable required effect' );
	if ( ! $class->hasMethod( $helper[1] ) ) {
		continue;
	}
	$service = $class->newInstanceWithoutConstructor();
	$method  = $class->getMethod( $helper[1] );
	foreach ( array( 1, 0 ) as $write_result ) {
		parent_date_reset();
		$GLOBALS['wpdb']->update_result = $write_result;
		parent_date_assert( true === parent_date_call( $service, $method ), $helper[1] . ' completes changed or unchanged writes only with exact readback' );
		parent_date_assert(
			$helper[2] === $GLOBALS['wpdb']->phases,
			$helper[1] . ' performs ordered current admission, write and proof'
		);
		$expected_fields = array(
			'date_created'  => '2026-10-05 12:34:56',
			'date_modified' => '2026-10-05 12:34:56',
		);
		parent_date_assert( array( array( 'fixture_items', $expected_fields, array( 'id' => 41 ) ) ) === $GLOBALS['wpdb']->writes, $helper[1] . ' preserves exact fields and exact parent target' );
			parent_date_assert(
				1 === $GLOBALS['parent_date_clock_calls'],
				$helper[1] . ' captures sorting time exactly once'
			);
		parent_date_assert( '' === $GLOBALS['wpdb']->last_error, $helper[1] . ' clears the old diagnostic before current operations' );
	}
	foreach ( $helper[2] as $phase ) {
		foreach ( array( 'false', 'throw', 'diagnostic' ) as $fault_mode ) {
			parent_date_reset();
			$GLOBALS['wpdb']->fault_phase = $phase;
			$GLOBALS['wpdb']->fault_mode  = $fault_mode;
			parent_date_assert( parent_date_error_is( parent_date_call( $service, $method ) ), $helper[1] . ' rejects ' . $phase . ' ' . $fault_mode . ' with a redacted required failure' );
			parent_date_assert( end( $GLOBALS['wpdb']->phases ) === $phase, $helper[1] . ' stops immediately at failed ' . $phase );
		}
		foreach ( array( null, false, 0, '0', array() ) as $diagnostic ) {
			parent_date_reset();
			$GLOBALS['wpdb']->fault_phase = $phase;
			$GLOBALS['wpdb']->fault_mode  = 'diagnostic';
			$GLOBALS['wpdb']->diagnostic  = $diagnostic;
			parent_date_assert( parent_date_error_is( parent_date_call( $service, $method ) ), $helper[1] . ' rejects malformed raw diagnostics at ' . $phase );
		}
	}
	foreach ( array( false, true, '1', '0', -1, 2, null, array(), new stdClass(), 1.0 ) as $bad_update ) {
		parent_date_reset();
		$GLOBALS['wpdb']->update_result = $bad_update;
		parent_date_assert( parent_date_error_is( parent_date_call( $service, $method ) ), $helper[1] . ' rejects malformed update ' . get_debug_type( $bad_update ) );
		parent_date_assert( 'update' === end( $GLOBALS['wpdb']->phases ), $helper[1] . ' does not read after an invalid write outcome' );
	}
	foreach ( array( 0, 1 ) as $write_result ) {
		foreach ( array(
			null,
			false,
			array(),
			'row',
			new stdClass(),
			(object) array(
				'date_created'  => 'wrong',
				'date_modified' => 'wrong',
			),
			(object) array(
				'date_created' => 123,
			),
		) as $bad_row ) {
			parent_date_reset();
			$GLOBALS['wpdb']->update_result = $write_result;
			$GLOBALS['wpdb']->mirror_write  = false;
			$GLOBALS['wpdb']->readback      = $bad_row;
			parent_date_assert( parent_date_error_is( parent_date_call( $service, $method ) ), $helper[1] . ' rejects missing, wrong or malformed readback after result ' . $write_result );
		}
	}
	foreach ( array( null, 'unit', '', 'Container' ) as $other_type ) {
		parent_date_reset();
		$GLOBALS['wpdb']->type_result = $other_type;
		parent_date_assert(
			true === parent_date_call( $service, $method ),
			'clean absent or non-container type is a no-op'
		);
		parent_date_assert(
			array() === $GLOBALS['wpdb']->writes && 0 === $GLOBALS['parent_date_clock_calls'],
			'non-container performs no date write or clock capture'
		);
	}
	foreach ( array( false, true, 0, array(), new stdClass() ) as $bad_type ) {
		parent_date_reset();
		$GLOBALS['wpdb']->type_result = $bad_type;
		parent_date_assert(
			parent_date_error_is( parent_date_call( $service, $method ) ),
			'non-string non-null type facts fail closed'
		);
	}
	parent_date_reset();
	parent_date_call( $service, $method );
	parent_date_assert(
		array( 'fixture_terms', 'fixture_term_relationships', 41 ) === $GLOBALS['wpdb']->prepared[0][1]
		&& false !== strpos( $GLOBALS['wpdb']->prepared[0][0], "t.taxonomy = 'type' LIMIT 1" )
		&& false !== strpos( $GLOBALS['wpdb']->prepared[0][0], 'JOIN %i r ON t.term_id = r.term_id' ),
		'sorting-date admission retains the exact type join with bound identifiers'
	);
}
$checks   = $GLOBALS['parent_date_checks'];
$failures = $GLOBALS['parent_date_failures'];
fwrite( STDOUT, "Parent date completion: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI fixture summary.
exit( $failures ? 1 : 0 );
