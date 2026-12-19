<?php
/**
 * Native SQL envelope faults for the real alias-retirement owner.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile -- Isolated contract fixture with faithful WordPress boundaries and one database double.
define( 'ABSPATH', __DIR__ . '/' );

/** Finite WordPress error envelope. */
class WP_Error {
	/**
	 * Retain the finite WordPress error contract.
	 *
	 * @param string $code Identity.
	 * @param string $message Copy.
	 * @param array  $data Finite data.
	 */
	public function __construct( public string $code, public string $message, public array $data = array() ) {}
}
/**
 * Recognize errors.
 *
 * @param mixed $value Value.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Preserve fixed translatable copy.
 *
 * @param string $value Copy.
 * @param string $domain Domain.
 * @return string
 */
function __( $value, $domain ) {
	alias_assert( 'free-library' === $domain, 'translation domain' );
	return $value; }
/** Canonical table mapping only. */
class Free_Library_Database {
	/**
	 * Create the fixture table mapper.
	 *
	 * @return self
	 */
	public static function instance() {
		return new self(); }
	/**
	 * Resolve the fixed table.
	 *
	 * @param string $name Table suffix.
	 * @return string
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name; }
}
/** Faithful wpdb query result envelope with fixed queued faults. */
class Alias_Retirement_DB {
	/**
	 * Native diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Native row envelope.
	 *
	 * @var mixed
	 */
	public $last_result = array();
	/**
	 * Current error-display suppression.
	 *
	 * @var bool
	 */
	public $suppressed = false;
	/**
	 * Queued exact native replies.
	 *
	 * @var array
	 */
	public $replies = array();
	/**
	 * Observed bounded reads.
	 *
	 * @var array
	 */
	public $queries = array();
	/**
	 * Suppression controls.
	 *
	 * @var array
	 */
	public $suppression_calls = array();
	/**
	 * Fixed suppression fault.
	 *
	 * @var string
	 */
	public $suppression_fault = '';
	/**
	 * Preserve native suppression acknowledgements.
	 *
	 * @param bool $value Requested state.
	 * @return mixed Faultable acknowledgement.
	 * @throws RuntimeException For the deliberate suppression fault.
	 */
	public function suppress_errors( $value = true ) {
		$this->suppression_calls[] = $value;
		$old                       = $this->suppressed;
		$this->suppressed          = $value;
		if ( 2 === count( $this->suppression_calls ) && 'diagnostic' === $this->suppression_fault ) {
			$this->last_error  = 'restoration-only diagnostic';
			$this->last_result = array();
		}
		if ( 'throw' === $this->suppression_fault ) {
			throw new RuntimeException( 'private suppression error' ); }
		if ( 'restore_throw' === $this->suppression_fault && 2 === count( $this->suppression_calls ) ) {
			throw new RuntimeException( 'private restore error' );
		}
		if ( 'malformed' === $this->suppression_fault || ( 'restore_malformed' === $this->suppression_fault && 2 === count( $this->suppression_calls ) ) ) {
			return 1; }
		return $old;
	}
	/**
	 * Quote fixed typed fixture placeholders.
	 *
	 * @param string $query Template.
	 * @param mixed  ...$args Prepared values.
	 * @return string
	 * @throws RuntimeException For the deliberately uncertain prepare operation.
	 */
	public function prepare( $query, ...$args ) {
		if ( 'prepare_throw' === $this->suppression_fault ) {
			throw new RuntimeException( 'private prepare error' );
		}
		foreach ( $args as $arg ) {
			$query = preg_replace_callback( '/%[ids]/', static fn( $placeholder ) => '%i' === $placeholder[0] ? '`' . $arg . '`' : ( '%d' === $placeholder[0] ? (string) $arg : "'" . addslashes( $arg ) . "'" ), $query, 1 );
		}
		return $query;
	}
	/**
	 * Return the queued native result without other effects.
	 *
	 * @param string $query Prepared SQL.
	 * @return mixed Native acknowledgement.
	 */
	public function query( $query ) {
		$this->queries[] = $query;
		if ( str_starts_with( $query, 'SHOW COLUMNS ' ) ) {
			alias_assert( "SHOW COLUMNS FROM `wp_free_library_items` WHERE Field = 'youtube_id'" === $query, 'schema probe is the exact prepared SHOW query' );
		} else {
			alias_assert( str_starts_with( $query, 'SELECT ' ) && str_contains( $query, 'LIMIT ' ), 'only bounded SQL reads' );
		}
		$reply = array_shift( $this->replies );
		if ( $reply instanceof Closure ) {
			return $reply( $this ); }
		$this->last_result = $reply['rows'];
		$this->last_error  = $reply['error'] ?? '';
		return $reply['count'];
	}
}
/** Nonordinary reflection row must never count as absence. */
class Alias_Private_Row {
	/**
	 * Synthetic item identifier.
	 *
	 * @var int
	 */
	public $id = 501;
	/**
	 * Private nonnative identity field.
	 *
	 * @var null
	 */
	private $youtube_id = null;
}
/** Native stdClass subclasses are not native result rows. */
class Alias_Subclass_Row extends stdClass {}
/**
 * Assert contract evidence.
 *
 * @param bool   $condition Expected fact.
 * @param string $message Description.
 * @return void
 * @throws RuntimeException When a contract assertion fails.
 */
function alias_assert( $condition, $message ) {
	$GLOBALS['alias_assertions'] = ( $GLOBALS['alias_assertions'] ?? 0 ) + 1;
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal test assertion text is emitted only to the local CLI.
		throw new RuntimeException( $message ); }
}
/**
 * Build the literal item envelope.
 *
 * @param mixed $alias Stored identity.
 * @param mixed $flag SQL-owned eligibility.
 * @return array
 */
function alias_item( $alias = 'ExactVideo1', $flag = '1' ) {
	return array(
		'count' => 1,
		'rows'  => array(
			(object) array(
				'id'                => '501',
				'youtube_id'        => $alias,
				'__fl_legacy_valid' => $flag,
			),
		),
	);
}
/**
 * Build a matching canonical version envelope.
 *
 * @param array $extra Overrides.
 * @return array
 */
function alias_version( $extra = array() ) {
	return array(
		'count' => 1,
		'rows'  => array(
			(object) array_merge(
				array(
					'id'               => '7',
					'item_id'          => '501',
					'source_type'      => 'youtube',
					'source_value'     => 'ExactVideo1',
					'version_role'     => 'dub',
					'readiness_status' => 'ready',
				),
				$extra
			),
		),
	);
}
/**
 * Build an exact present-column native SHOW envelope.
 *
 * @param mixed $field Reported physical column name.
 * @return array Native SHOW result.
 */
function alias_column( $field = 'youtube_id' ) {
	return array(
		'count' => 1,
		'rows'  => array( (object) array( 'Field' => $field ) ),
	);
}
/**
 * Build a clean native SHOW envelope with the optional column absent.
 *
 * @return array Native SHOW result.
 */
function alias_absent_column() {
	return array(
		'count' => 0,
		'rows'  => array(),
	);
}
/**
 * Build the exact native identity-only item envelope.
 *
 * @param mixed $id Exact item identity.
 * @param array $extra Unexpected native fields to exercise refusal.
 * @return array Native row result.
 */
function alias_identity( $id = '501', $extra = array() ) {
	return array(
		'count' => 1,
		'rows'  => array( (object) array_merge( array( 'id' => $id ), $extra ) ),
	);
}
/**
 * Execute one independent operation through the real owner.
 *
 * @param array  $replies Native replies.
 * @param string $operation Public helper method.
 * @param bool   $for_update Whether identity reads retain a row lock.
 * @param bool   $suppressed Initial suppression.
 * @return mixed Real result.
 */
function alias_execute( $replies, $operation = 'inspect', $for_update = false, $suppressed = false ) {
	$GLOBALS['wpdb'] = new Alias_Retirement_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind one disposable wpdb envelope around the real helper.
	$db              = $GLOBALS['wpdb'];
	$db->replies     = $replies;
	$db->suppressed  = $suppressed;
	$owner           = new Free_Library_YouTube_Alias_Retirement();
	$result          = 'verify_retired' === $operation
		? $owner->verify_retired( 501 )
		: ( 'verify_column_absent' === $operation ? $owner->verify_column_absent( 501, $for_update ) : $owner->inspect( 501, $for_update ) );
	alias_assert( $suppressed === $db->suppressed, 'original suppression restored' );
	if ( $for_update || 'verify_retired' === $operation ) {
		foreach ( $db->queries as $query ) {
			if ( str_starts_with( $query, 'SELECT ' ) ) {
				alias_assert( str_ends_with( $query, 'FOR UPDATE' ), 'requested current locks preserved' );
			}
		}
	}
	return $result;
}
/**
 * Execute the existing present-column contract with requested row locking.
 *
 * @param array $replies Native item/version replies after the schema row.
 * @param bool  $verify Whether to run retired readback.
 * @param bool  $suppressed Initial suppression.
 * @return mixed Real result.
 */
function alias_run( $replies, $verify = false, $suppressed = false ) {
	$operation = $verify ? 'verify_retired' : 'inspect';
	return alias_execute( array_merge( array( alias_column() ), $replies ), $operation, true, $suppressed );
}
/**
 * Assert finite refusal without leaking native identity or diagnostics.
 *
 * @param mixed $result Result.
 * @param bool  $conversion Known conversion debt.
 * @return void
 */
function alias_error( $result, $conversion = false ) {
	alias_assert( is_wp_error( $result ), 'expected finite failure' );
	alias_assert( ( $conversion ? 'library_youtube_conversion_required' : 'library_youtube_retirement_unavailable' ) === $result->code, 'finite error code' );
	alias_assert( array( 'status' => $conversion ? 409 : 500 ) === $result->data, 'finite error data' );
	alias_assert( ( $conversion ? 'This item needs an explicit legacy YouTube conversion before its media can be changed.' : "The item's legacy YouTube identity could not be verified." ) === $result->message, 'finite translated copy' );
}
require __DIR__ . '/../free-library/includes/core/class-free-library-youtube-alias-retirement.php';

foreach ( array( null, '', '0', ' NULL ', 'Undefined', 'sql-classified-sentinel' ) as $alias ) {
	alias_assert( alias_run( array( alias_item( $alias, null === $alias ? null : 0 ) ) ) === $alias, 'SQL eligibility controls admission without PHP reclassification' );
	alias_assert( 2 === count( $GLOBALS['wpdb']->queries ), 'ineligible alias has no counterpart read after its fresh schema probe' );
}
foreach ( array( 1, '1' ) as $flag ) {
	alias_assert( 'ExactVideo1' === alias_run( array( alias_item( 'ExactVideo1', $flag ), alias_version() ) ), 'exact opaque identity accounted for' );
	$query = $GLOBALS['wpdb']->queries[2];
	alias_assert( str_contains( $query, 'CAST(source_value AS BINARY) = CAST(' ) && str_contains( $query, 'LOWER(TRIM(source_value))' ) && str_contains( $query, 'ORDER BY is_primary DESC, id ASC LIMIT 1' ), 'binary identity and SQL eligibility/order remain bounded' );
}
alias_error(
	alias_run(
		array(
			alias_item(),
			array(
				'count' => 0,
				'rows'  => array(),
			),
		)
	),
	true
);
foreach ( array(
	'source_type'      => 'YouTube',
	'version_role'     => 'MAIN',
	'readiness_status' => 'READY',
) as $field => $value ) {
	alias_error( alias_run( array( alias_item(), alias_version( array( $field => $value ) ) ) ), true );
}
foreach ( array( 'exactvideo1', 'ExactVideo1 ', 'Different1' ) as $value ) {
	alias_error( alias_run( array( alias_item(), alias_version( array( 'source_value' => $value ) ) ) ) );
}
// Every count, envelope, diagnostic and throw uncertainty is shared across both item reads and counterpart reads.
$faults = array();
foreach ( array( false, true, null, '0', '1', -1, 3, new WP_Error( 'raw', 'private diagnostic' ) ) as $count ) {
	$faults[] = array(
		'count' => $count,
		'rows'  => array(),
	);
}
foreach ( array( null, false, (object) array(), array( array( 'id' => 501 ) ), array( new Alias_Private_Row() ), array( new Alias_Subclass_Row() ), array(), array( new stdClass(), new stdClass() ) ) as $rows ) {
	$faults[] = array(
		'count' => 1,
		'rows'  => $rows,
	);
}
$faults[] = array(
	'count' => 2,
	'rows'  => array( new stdClass(), new stdClass() ),
);
$faults[] = array(
	'count' => 1,
	'rows'  => alias_item()['rows'],
	'error' => 'private SQL diagnostic',
);
$faults[] = static function () {
	throw new RuntimeException( 'private provider identity' );
};
foreach ( $faults as $fault ) {
	foreach ( array( false, true ) as $suppressed ) {
		alias_error( alias_run( array( $fault ), false, $suppressed ) );
		alias_error( alias_run( array( alias_item(), $fault ), false, $suppressed ) );
		alias_error( alias_run( array( $fault ), true, $suppressed ) );
	}
}
foreach ( array(
	'id'                => '0501',
	'youtube_id'        => 0,
	'__fl_legacy_valid' => true,
) as $field => $value ) {
	$reply                    = alias_item();
	$reply['rows'][0]->$field = $value;
	alias_error( alias_run( array( $reply ) ) );
}
foreach ( array( 'id', 'youtube_id', '__fl_legacy_valid' ) as $field ) {
	$reply = alias_item();
	unset( $reply['rows'][0]->$field );
	alias_error( alias_run( array( $reply ) ) );
}
foreach ( array( 'id', 'item_id', 'source_type', 'source_value', 'version_role', 'readiness_status' ) as $field ) {
	$reply = alias_version();
	unset( $reply['rows'][0]->$field );
	alias_error( alias_run( array( alias_item(), $reply ) ) );
}
foreach ( array(
	'id'           => '07',
	'item_id'      => 999,
	'source_value' => null,
) as $field => $value ) {
	alias_error( alias_run( array( alias_item(), alias_version( array( $field => $value ) ) ) ) );
}
alias_error( alias_run( array( alias_item( null, '0' ) ) ) );
foreach ( array( '', '0', 'null', 'ExactVideo1', false ) as $alias ) {
	alias_error( alias_run( array( alias_item( $alias ) ), true ) );
}
alias_assert( true === alias_run( array( alias_item( null, null ) ), true ), 'readback accepts exact NULL only' );
foreach ( array( false, true ) as $verify ) {
	$GLOBALS['wpdb']                    = new Alias_Retirement_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind one disposable native envelope to the real helper.
	$GLOBALS['wpdb']->replies           = $verify ? array( alias_column(), alias_item( null, null ) ) : array( alias_column(), alias_item(), alias_version() );
	$GLOBALS['wpdb']->suppression_fault = 'diagnostic';
	$result                             = $verify ? ( new Free_Library_YouTube_Alias_Retirement() )->verify_retired( 501 ) : ( new Free_Library_YouTube_Alias_Retirement() )->inspect( 501 );
	alias_assert( $verify ? true === $result : 'ExactVideo1' === $result, 'native result and diagnostic captured before suppression restoration changes them' );
}
foreach ( array( 'throw', 'malformed', 'prepare_throw' ) as $fault ) {
	$GLOBALS['wpdb']                    = new Alias_Retirement_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind one disposable native envelope to the real helper.
	$GLOBALS['wpdb']->suppression_fault = $fault;
	alias_error( ( new Free_Library_YouTube_Alias_Retirement() )->inspect( 501 ) );
	alias_assert( array() === $GLOBALS['wpdb']->queries, 'uncertain suppression or preparation stops before SQL' );
}
foreach ( array( 'restore_throw', 'restore_malformed' ) as $fault ) {
	$GLOBALS['wpdb']                    = new Alias_Retirement_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the disposable restoration fault.
	$GLOBALS['wpdb']->replies           = array( alias_column(), alias_item( null, null ) );
	$GLOBALS['wpdb']->suppression_fault = $fault;
	alias_error( ( new Free_Library_YouTube_Alias_Retirement() )->verify_retired( 501 ) );
}
foreach ( array( false, true ) as $verify ) {
	alias_error(
		alias_run(
			array(
				array(
					'count' => 0,
					'rows'  => array(),
				),
			),
			$verify
		)
	);
	foreach ( array( 0, -1, '0501', '9223372036854775808', true, 501.0, 999 ) as $fixture_id ) {
		$reply                = alias_item( null, null );
		$reply['rows'][0]->id = $fixture_id;
		alias_error( alias_run( array( $reply ), $verify ) );
	}
}
foreach ( array( 'source_type', 'version_role', 'readiness_status' ) as $field ) {
	alias_error( alias_run( array( alias_item(), alias_version( array( $field => array() ) ) ) ) );
}

// A checked empty native SHOW result is the only absence signal.
$absent_item = alias_identity();
alias_assert( null === alias_execute( array( alias_absent_column(), $absent_item ), 'inspect', true ), 'inspect accepts a proved absent column after exact item identity read' );
alias_assert( array( 'count' => 2 ) === array( 'count' => count( $GLOBALS['wpdb']->queries ) ), 'absent inspect uses exactly the schema and identity reads' );
alias_assert( str_starts_with( $GLOBALS['wpdb']->queries[1], 'SELECT id FROM ' ) && ! str_contains( $GLOBALS['wpdb']->queries[1], 'youtube_id' ) && str_ends_with( $GLOBALS['wpdb']->queries[1], 'LIMIT 2 FOR UPDATE' ), 'absent inspect selects only id and preserves requested locking' );
alias_assert( true === alias_execute( array( alias_absent_column(), alias_identity() ), 'verify_retired' ), 'retired verification accepts an absent column only after exact item identity read' );
alias_assert( str_starts_with( $GLOBALS['wpdb']->queries[1], 'SELECT id FROM ' ) && ! str_contains( $GLOBALS['wpdb']->queries[1], 'youtube_id' ) && str_ends_with( $GLOBALS['wpdb']->queries[1], 'LIMIT 2 FOR UPDATE' ), 'absent verification proves the item under its existing lock' );
alias_assert( true === alias_execute( array( alias_absent_column(), alias_identity() ), 'verify_column_absent' ), 'explicit absence admission proves both schema and exact item identity' );
alias_assert( ! str_ends_with( $GLOBALS['wpdb']->queries[1], 'FOR UPDATE' ), 'optional absence admission defaults to an unlocked identity read' );
alias_error( alias_execute( array( alias_column(), alias_item( null, null ) ), 'verify_column_absent' ) );
alias_assert( 1 === count( $GLOBALS['wpdb']->queries ), 'present SQL NULL never authorizes column-absence admission' );

$schema_faults = array(
	array(
		'count' => 0,
		'rows'  => array( (object) array( 'Field' => 'youtube_id' ) ),
	),
	array(
		'count' => 1,
		'rows'  => array(),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array() ),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'Field' => 'Youtube_id' ) ),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'Field' => array( 'youtube_id' ) ) ),
	),
	array(
		'count' => 1,
		'rows'  => array( new Alias_Private_Row() ),
	),
	array(
		'count' => 2,
		'rows'  => array(
			(object) array( 'Field' => 'youtube_id' ),
			(object) array( 'Field' => 'youtube_id' ),
		),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'Field' => 'youtube_id' ) ),
		'error' => 'private table or schema diagnostic',
	),
	static function () {
		throw new RuntimeException( 'private table absence diagnostic' );
	},
);
foreach ( $schema_faults as $fault ) {
	alias_error( alias_execute( array( $fault ), 'inspect' ) );
	alias_assert( 1 === count( $GLOBALS['wpdb']->queries ), 'failed or malformed schema result stops before an item read' );
}

$identity_faults = array(
	array(
		'count' => 0,
		'rows'  => array(),
	),
	array(
		'count' => 1,
		'rows'  => array( array( 'id' => 501 ) ),
	),
	array(
		'count' => 1,
		'rows'  => array( new Alias_Subclass_Row() ),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'id' => '0501' ) ),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'id' => '502' ) ),
	),
	array(
		'count' => 1,
		'rows'  => array(
			(object) array(
				'id'         => '501',
				'youtube_id' => null,
			),
		),
	),
	array(
		'count' => 1,
		'rows'  => array(
			(object) array(
				'id'    => '501',
				'extra' => true,
			),
		),
	),
	array(
		'count' => 1,
		'rows'  => array( (object) array( 'id' => '501' ) ),
		'error' => 'private item read diagnostic',
	),
	static function () {
		throw new RuntimeException( 'private item read diagnostic' );
	},
);
foreach ( $identity_faults as $fault ) {
	foreach ( array( 'inspect', 'verify_retired', 'verify_column_absent' ) as $operation ) {
		alias_error( alias_execute( array( alias_absent_column(), $fault ), $operation, 'verify_column_absent' === $operation ) );
		alias_assert( 2 === count( $GLOBALS['wpdb']->queries ), $operation . ' refuses uncertain identity after the proved-absent schema read' );
	}
}

// The same helper instance performs a fresh schema query for each operation.
$GLOBALS['wpdb']          = new Alias_Retirement_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Verify absence is never cached between calls.
$GLOBALS['wpdb']->replies = array( alias_column(), alias_item( null, null ), alias_absent_column(), alias_identity() );
$owner                    = new Free_Library_YouTube_Alias_Retirement();
alias_assert( null === $owner->inspect( 501 ) && null === $owner->inspect( 501 ), 'current result remains null across a present-to-absent schema transition' );
alias_assert( 4 === count( $GLOBALS['wpdb']->queries ) && str_starts_with( $GLOBALS['wpdb']->queries[0], 'SHOW COLUMNS ' ) && str_starts_with( $GLOBALS['wpdb']->queries[2], 'SHOW COLUMNS ' ), 'column state is freshly probed without caching' );

echo 'YouTube alias retirement contract passed (' . (int) $GLOBALS['alias_assertions'] . " assertions).\n";
