<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Preserve the existing standalone fixture filename convention.
/**
 * Actual Library withdrawal boundary with finite native-result faults.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Squiz.Commenting.FunctionComment, Squiz.Commenting.VariableComment, Squiz.Commenting.ClassComment -- Isolated WordPress/native protocol doubles, not public APIs.
// phpcs:disable Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO -- The isolated WordPress bootstrap deliberately combines doubles and assertions.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Preserve WordPress protocol signatures in doubles.
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Finite CLI error double. */
class WP_Error {
	public function __construct( private string $code, private string $message, private array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code; }
	public function get_error_data(): array {
		return $this->data; }
	public function get_error_message(): string {
		return $this->message; }
}
// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Mirrors WordPress's callable signature.
function current_time( string $type = 'mysql', bool $gmt = false ): string {
	return '2026-10-06 12:00:00'; }
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error; }

/** Encode only synthetic CLI fixture metadata. */
function wp_json_encode( $value ): string|false {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The isolated fixture defines its own WordPress encoder.
	return json_encode( $value );
}

/** Escape finite CLI fixture diagnostics. */
function esc_html( string $value ): string {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }

/** Minimal wpdb native envelope, not a substitute transaction owner. */
// phpcs:ignore PEAR.NamingConventions.ValidClassName.StartWithCapital -- Mirror the required WordPress database class name.
class wpdb {
	public $last_error       = '';
	public $last_result      = array();
	public bool $active      = true;
	public bool $suppression = false;
	public array $queries    = array();
	public array $faults     = array();
	public int $writes       = 0;
	public int $root_reads   = 0;
	public ?array $item;

	public function __construct() {
		$this->item = array(
			'id'               => '11',
			'status'           => 'publish',
			'is_unlisted'      => '0',
			'content_revision' => '4',
			'lms_mode'         => '1',
			'parent_id'        => '0',
			'date_modified'    => '2026-10-01 12:00:00',
			'title'            => 'Retained title',
			'youtube_id'       => 'synthetic',
			'author_id'        => '3',
			'extra_data'       => wp_json_encode(
				array(
					'lms_course_id'   => 5,
					'lms_sync_mode'   => 'owned',
					'lms_entity_type' => 'course',
					'lms_entity_id'   => 5,
					'lms_revision_id' => 77,
					'other'           => 'retained',
				)
			),
		);
	}
	public function suppress_errors( bool $value = true ): bool {
		$previous          = $this->suppression;
		$this->suppression = $value;
		return $previous;
	}
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Mirrors the transaction probe's WordPress signature.
	public function get_row( string $sql, string $format = '' ): array {
		return array( 'Code' => 1305 ); }
	public function prepare( string $sql, ...$values ): string {
		foreach ( $values as $value ) {
			$sql = preg_replace_callback( '/%[ids]/', static fn( array $placeholder ): string => '%d' === $placeholder[0] ? (string) $value : "'" . str_replace( "'", "''", (string) $value ) . "'", $sql, 1 );
		}
		return $sql;
	}
	public function query( string $sql ) {
		$this->queries[]  = $sql;
		$this->last_error = '';
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->active ) {
				return 0;
			}
			$this->last_error = 'savepoint absent';
			return false;
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) ) {
			$label             = 'engine';
			$this->last_result = array(
				(object) array(
					'table_name' => 'wp_free_library_items',
					'engine'     => 'InnoDB',
				),
			);
			$count             = 1;
		} elseif ( str_starts_with( $sql, 'SELECT *' ) ) {
			$label             = 0 === $this->root_reads++ ? 'root' : 'post';
			$this->last_result = null === $this->item ? array() : array( (object) $this->item );
			$count             = count( $this->last_result );
		} elseif ( str_starts_with( $sql, 'UPDATE ' ) ) {
			$label = 'update';
			++$this->writes;
			$this->item['status']           = 'draft';
			$this->item['is_unlisted']      = '1';
			$this->item['content_revision'] = (string) ( (int) $this->item['content_revision'] + 1 );
			$this->item['date_modified']    = current_time();
			$count                          = 1;
		} else {
			throw new RuntimeException( 'unexpected fixture SQL' );
		}
		$fault = $this->faults[ $label ] ?? '';
		switch ( $fault ) {
			case 'false':
				return false;
			case 'boolean':
				return true;
			case 'string':
				return (string) $count;
			case 'negative':
				return -1;
			case 'zero':
				return 0;
			case 'diagnostic':
				$this->last_error = 'private diagnostic';
				break;
			case 'throw':
				throw new RuntimeException( 'private exception' );
			case 'rows_missing':
				$this->last_result = array();
				break;
			case 'rows_null':
				$this->last_result = null;
				break;
			case 'array_row':
				$this->last_result = array( (array) $this->last_result[0] );
				break;
			case 'derived_row':
				$this->last_result = array( new class() extends stdClass {} );
				break;
			case 'engine':
				$this->last_result[0]->engine = 'MyISAM';
				break;
			case 'table':
				$this->last_result[0]->table_name = 'other_table';
				break;
			case 'scope_loss':
				$this->active = false;
				break;
			case 'identity':
				$this->last_result[0]->id = '12';
				break;
			case 'revision':
				$this->last_result[0]->content_revision = '01';
				break;
			case 'marker':
				$this->last_result[0]->extra_data = '{}';
				break;
			case 'title':
				$this->last_result[0]->title = 'changed';
				break;
			case 'visibility':
				$this->last_result[0]->status = 'publish';
				break;
		}
		return $count;
	}
}
class Free_Library_Database {
	public static function instance(): self {
		return new self(); }
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name; }
}
require_once __DIR__ . '/../free-library/includes/core/class-free-library-transaction-state.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-lms-projection-service.php';

$assertions = 0;
$cases      = 0;
$expect     = static function ( bool $condition, string $label ) use ( &$assertions ): void {
	++$assertions;
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $label ) );
	}
};
$run        = static function ( wpdb $database, ?string $error = null, int $writes = 0 ) use ( $expect, &$cases ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the isolated native-envelope double to the actual service's required global.
	$GLOBALS['wpdb'] = $database;
	$result          = ( new Free_Library_LMS_Projection_Service() )->withdraw_projection( 5, 77, 11 );
	if ( null === $error ) {
		$expect( is_array( $result ) && 11 === $result['root_item_id'] && (int) $database->item['content_revision'] === $result['content_revision'], 'result_tuple' );
	} else {
		$expect( $result instanceof WP_Error && $error === $result->get_error_code(), 'finite_error:' . $error );
		$expect( ! str_contains( $result->get_error_message(), 'private' ), 'diagnostic_redaction' );
	}
	$expect( $writes === $database->writes, 'write_count' );
	$expect( false === $database->suppression, 'suppression_restored' );
	$expect( array() === array_filter( $database->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(START|COMMIT|ROLLBACK)/', $sql ) ), 'caller_ownership_preserved' );
	++$cases;
	return $result;
};

$database = new wpdb();
$before   = $database->item;
$run( $database, null, 1 );
foreach ( $before as $key => $value ) {
	if ( ! in_array( $key, array( 'status', 'is_unlisted', 'content_revision', 'date_modified' ), true ) ) {
		$expect( $value === $database->item[ $key ], 'retained:' . $key );
	}
}
$expect( $database->active && 'draft' === $database->item['status'] && '1' === $database->item['is_unlisted'] && '5' === $database->item['content_revision'], 'caller_pending_postimage' );
$database->root_reads = 0;
$run( $database, null, 1 );
$database = new wpdb();
$marker   = json_decode( $database->item['extra_data'], true );
unset( $marker['lms_entity_id'], $marker['lms_revision_id'], $marker['lms_entity_type'] );
$database->item['extra_data']   = wp_json_encode( $marker );
$owned_without_optional_markers = $database->item['extra_data'];
$run( $database, null, 1 );
$expect( $owned_without_optional_markers === $database->item['extra_data'], 'explicit_owned_optional_markers_retained' );

foreach ( array( 'absent', 'null', 'empty' ) as $sync_mode_shape ) {
	$database = new wpdb();
	$marker   = json_decode( $database->item['extra_data'], true );
	if ( 'absent' === $sync_mode_shape ) {
		unset( $marker['lms_sync_mode'] );
	} else {
		$marker['lms_sync_mode'] = 'null' === $sync_mode_shape ? null : '';
	}
	$database->item['extra_data'] = wp_json_encode( $marker );
		$before                   = $database->item;
	$run( $database, 'library_projection_item_ownership_conflict' );
	$expect( $before === $database->item, 'missing_sync_mode_no_write:' . $sync_mode_shape );
}

foreach ( array( 'linked', 'standalone', 'foreign', 'ambiguous', 'child', 'entity', 'revision', 'detached' ) as $kind ) {
	$database = new wpdb();
	$marker   = json_decode( $database->item['extra_data'], true );
	$code     = 'library_projection_item_ownership_conflict';
	if ( 'linked' === $kind ) {
		$marker['lms_sync_mode'] = 'linked';
	}
	if ( 'standalone' === $kind ) {
		$marker = array();
	}
	if ( 'foreign' === $kind ) {
		$marker['lms_course_id'] = 6;
	}
	if ( 'ambiguous' === $kind ) {
		$marker['lms_course_id'] = 'invalid';
	}
	if ( 'child' === $kind ) {
		$marker['lms_entity_type'] = 'syllabus';
	}
	if ( 'entity' === $kind ) {
		$marker['lms_entity_id'] = 6;
		$code                    = 'library_projection_stale_revision'; }
	if ( 'revision' === $kind ) {
		$marker['lms_revision_id'] = 78;
		$code                      = 'library_projection_stale_revision'; }
	if ( 'detached' === $kind ) {
		$marker['lms_projection_detached_revision'] = 77;
		$code                                       = 'library_projection_stale_revision'; }
	$database->item['extra_data'] = wp_json_encode( $marker );
	$run( $database, $code );
}
$database         = new wpdb();
$database->active = false;
$run( $database, 'library_projection_transaction_required' );
$database       = new wpdb();
$database->item = null;
$run( $database, 'library_projection_item_missing' );
foreach ( array( 'engine', 'root', 'post', 'update' ) as $operation ) {
	$faults = array( 'false', 'boolean', 'string', 'negative', 'zero', 'diagnostic', 'throw' );
	if ( 'update' !== $operation ) {
		$faults = array_merge( $faults, array( 'rows_missing', 'rows_null', 'array_row', 'derived_row' ) );
	}
	if ( 'engine' === $operation ) {
		$faults = array_merge( $faults, array( 'engine', 'table' ) );
	}
	if ( 'root' === $operation ) {
		$faults = array_merge( $faults, array( 'identity', 'revision' ) );
	}
	if ( 'post' === $operation ) {
		$faults = array_merge( $faults, array( 'identity', 'revision', 'marker', 'title', 'visibility' ) );
	}
	if ( 'update' === $operation ) {
		$faults[] = 'scope_loss';
	}
	foreach ( $faults as $fault ) {
		$database                       = new wpdb();
		$database->faults[ $operation ] = $fault;
		$run( $database, 'engine' === $operation && 'throw' !== $fault ? 'library_projection_withdrawal_unavailable' : 'library_projection_withdrawal_failed', in_array( $operation, array( 'post', 'update' ), true ) ? 1 : 0 );
	}
}
$database = new wpdb();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace only the isolated CLI database double.
$GLOBALS['wpdb'] = $database;
$result          = ( new Free_Library_LMS_Projection_Service() )->withdraw_projection( 0, 77, 11 );
$expect( $result instanceof WP_Error && 'library_projection_withdrawal_invalid' === $result->get_error_code() && array() === $database->queries, 'invalid_before_probe' );
++$cases;
echo esc_html( "Library withdrawal: {$cases} cases, {$assertions} assertions passed.\n" );
