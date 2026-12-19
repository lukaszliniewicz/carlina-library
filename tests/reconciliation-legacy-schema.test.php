<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_VERSION', '1.7.0' );

function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = trim( (string) $value );
    $legacy = [ 'en' => 'en', 'english' => 'en', 'german' => 'de', 'ge' => 'de' ];
    return '' === $value ? $fallback : ( $legacy[strtolower($value)] ?? strtolower($value) );
}
function update_option() { return true; }

class WP_Error {
    private $code; private $message; private $data;
    public function __construct( $code, $message, $data = [] ) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Standalone fixture declares separate provider protocol fakes.
/** SDK-shaped offline identity fixture. */
class FL_Legacy_Drive_File {
	/** Return the fixed SDK identity.
	 *
	 * @return string Identity.
	 */
	public function getId() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- SDK compatibility method.
		return 'drive-1'; }
}
class_alias( 'FL_Legacy_Drive_File', 'Google\Service\Drive\DriveFile' );
// phpcs:disable Generic.Classes.DuplicateClassName.Found -- Standalone fixtures execute in separate PHP processes.
/** Offline provider protocol fixture. */
class Free_Library_Google_Drive_API {
 // phpcs:ignore Generic.Classes.DuplicateClassName.Found -- Standalone fixtures execute in separate processes.
	/** Return the controlled instance result.
	 *
	 * @return self Provider fake.
	 */
	public static function instance() {
		return new self(); }
	/** Return the controlled is_authorized result.
	 *
	 * @return bool Controlled authorization.
	 */
	public function is_authorized() {
		return true; }
	/** Return the controlled get_file_details result.
	 *
	 * @return FL_Legacy_Drive_File SDK identity.
	 */
	public function get_file_details() {
		return new FL_Legacy_Drive_File(); }
}

// phpcs:enable Generic.Classes.DuplicateClassName.Found

class FL_Legacy_Reconciliation_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $last_result = [];
    public $suppress_errors = false;
    public $transaction_active = false;
    private $savepoints = [];
    private $diagnostic = null;
    public function suppress_errors( $value = true ) { $old = $this->suppress_errors; $this->suppress_errors = $value; return $old; }
    public $queries = [];
    public $forced_error_pattern = '';
    private $columns = [
        'wp_free_library_items' => [ 'id','youtube_id','book_language' ],
        'wp_free_library_item_versions' => [ 'id','item_id','file_type','source_type','source_value','original_filename','language_code','version_role','is_primary' ],
    ];

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) $query = preg_replace_callback( '/%[ids]/', static function( $m ) use( $arg ) { return '%i' === $m[0] ? '`' . str_replace( '`', '``', $arg ) . '`' : ( '%d' === $m[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'" ); }, $query, 1 );
        return $query;
    }
    public function get_row( $sql, $output = null ) {
        if ( 'SHOW ERRORS LIMIT 1' === $sql ) return null === $this->diagnostic ? null : [ 'Code' => $this->diagnostic ];
        $this->query( $sql );
        return $this->last_result[0] ?? null;
    }
    public function query( $sql ) {
        $sql = str_replace( '`', '', $sql );
        $this->begin_query( $sql );
        if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) { if ( $this->transaction_active ) $this->savepoints[ substr( $sql, 10 ) ] = true; return 0; }
        if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
            $name = substr( $sql, 18 );
            if ( ! isset( $this->savepoints[ $name ] ) ) { $this->last_error = 'fixture missing savepoint'; $this->diagnostic = 1305; return false; }
            unset( $this->savepoints[ $name ] ); return 0;
        }
        if ( $this->last_error ) return false;
		$this->last_result = array();
		if ( false !== strpos( $sql, 'information_schema.' ) ) {
			preg_match( "/CAST\(TABLE_NAME AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $table );
			if ( false !== strpos( $sql, 'information_schema.COLUMNS' ) ) {
				preg_match( "/CAST\(COLUMN_NAME AS BINARY\) = CAST\('([^']*)' AS BINARY\)/", $sql, $column );
				if ( in_array( $column[1], $this->columns[ $table[1] ] ?? array(), true ) ) {
					$this->last_result[] = (object) array(
						'table_name'  => $table[1],
						'column_name' => $column[1],
					);
				}
			} elseif ( isset( $this->columns[ $table[1] ] ) ) {
				$this->last_result[] = (object) array( 'table_name' => $table[1] );
			}
		} elseif ( false !== strpos( $sql, 'COUNT(*) AS issue_count' ) ) {
			$value = $this->get_var( str_replace( 'COUNT(*) AS issue_count', 'COUNT(*)', $sql ) );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result[] = (object) array( 'issue_count' => $value );
		} else {
			$rows = $this->get_results( $sql );
			if ( '' !== $this->last_error || ! is_array( $rows ) ) {
				return false; }
			$this->last_result = array_map( static fn( $row ) => (object) $row, $rows );
		}
		return count( $this->last_result );
    }

    public function get_var( $sql ) {
        $this->begin_query( $sql );
        if ( preg_match( "/SHOW COLUMNS FROM ([^ ]+) LIKE '([^']+)'/", $sql, $match ) ) return in_array( $match[2], $this->columns[$match[1]] ?? [], true ) ? $match[2] : null;
        if ( preg_match( "/SHOW TABLES LIKE '([^']+)'/", $sql, $match ) ) return isset( $this->columns[$match[1]] ) ? $match[1] : null;
        if ( $this->last_error ) return null;
        if ( false !== strpos($sql,'COUNT(*) FROM wp_free_library_items') && false === strpos($sql,' i ') ) return 2;
        if ( false !== strpos($sql,'COUNT(*) FROM wp_free_library_item_versions') && false === strpos($sql,'LEFT JOIN') ) {
            if ( false !== strpos($sql,"source_type='google_drive'") ) return 1;
            if ( false !== strpos($sql,'version_role NOT IN') ) return 0;
            if ( false !== strpos($sql,"LOWER(TRIM(COALESCE(source_value" ) ) return 0;
            return 3;
        }
        if ( false !== strpos($sql,'NOT EXISTS') ) return 1;
        if ( false !== strpos($sql,'LEFT JOIN') ) return 0;
        return 0;
    }

	/**
	 * Read the legacy fixture row projection.
	 *
	 * @param string $sql Reviewed fixture query.
	 * @param mixed  $output Requested WordPress projection.
	 * @return array Fixture rows.
	 */
	public function get_results( $sql, $output = null ) {
		unset( $output );
		$this->begin_query( $sql );
		if ( $this->last_error ) {
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_items' ) ) {
			return array(
				array(
					'id'            => 1,
					'language_code' => null,
					'book_language' => 'En',
				),
				array(
					'id'            => 2,
					'language_code' => null,
					'book_language' => 'German',
				),
			);
		}
		if ( false !== strpos( $sql, "WHERE version_role='subtitle'" ) ) {
			return array(
				array(
					'id'               => 12,
					'item_id'          => 1,
					'language_code'    => '',
					'timeline_group'   => 'original',
					'readiness_status' => 'legacy',
				),
			);
		}
		if ( false !== strpos( $sql, 'SELECT id, language_code FROM wp_free_library_item_versions' ) ) {
			return array(
				array(
					'id'            => 10,
					'language_code' => 'en',
				),
				array(
					'id'            => 11,
					'language_code' => 'de',
				),
				array(
					'id'            => 12,
					'language_code' => '',
				),
			);
		}
		if ( false !== strpos( $sql, "source_type='google_drive'" ) ) {
			return array(
				array(
					'id'           => 11,
					'item_id'      => 1,
					'source_type'  => 'google_drive',
					'source_value' => 'drive-1',
				),
			);
		}
		return array();
	}

    public function get_col( $sql ) { $this->begin_query($sql); return []; }

	/**
	 * Capture the reviewed query and finite legacy diagnostic.
	 *
	 * @param string $sql Reviewed fixture query.
	 * @return void
	 */
	private function begin_query( $sql ) {
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( $this->forced_error_pattern && false !== strpos( $sql, $this->forced_error_pattern ) ) {
			$this->last_error = 'forced fixture SQL failure';
			return;
		}
		if ( false !== strpos( $sql, 'information_schema.' ) ) {
			return;
		}
		// These fields do not exist in the deployed 1.6 item_versions table.
		// Aliases are intentionally allowed; real predicates/selections are not.
		$check = str_replace( array( "'original' AS timeline_group", "'legacy' AS readiness_status", 'NULL AS language_code' ), '', $sql );
		foreach ( array( 'timeline_group', 'readiness_status', 'playback_compatible', 'source_hash' ) as $missing ) {
			if ( false !== strpos( $check, $missing ) ) {
				$this->last_error = "Unknown column {$missing}";
				return; }
		}
		if ( false !== strpos( $sql, 'wp_free_library_items' ) && preg_match( '/(?:i\.)?language_code/', $check ) ) {
			$this->last_error = 'Unknown column items.language_code';
		}
	}
}

class Free_Library_Database {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_table_name( $name ) { return 'content_languages' === $name ? 'wp_iarf_content_languages' : 'wp_free_library_' . $name; }
}

function legacy_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit(1); }
}

$GLOBALS['wpdb'] = new FL_Legacy_Reconciliation_DB();
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-reconciliation.php';

$report = Free_Library_Reconciliation::preflight(false);
legacy_assert( empty($report['errors']), 'A genuine 1.6 schema preflight must not query additive 1.7 columns.' );
legacy_assert( 2 === $report['counts']['items'] && 3 === $report['counts']['versions'], 'Legacy row counts must remain visible rather than silently becoming zero.' );
legacy_assert( 1 === $report['counts']['unknown_subtitle_languages'] && 'legacy' === $report['unknown_subtitle_languages'][0]['readiness_status'], 'Unknown subtitle languages must be reported with legacy-safe aliases.' );
legacy_assert( false === $report['tables']['youtube_caption_sagas'], 'Preflight must report the fresh saga table as pending on 1.6.' );
legacy_assert( 2 === $report['counts']['non_bcp47_item_languages'], 'Explicit historical language fallback remains auditable without the canonical item column.' );
$legacy_language_probes = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		static function ( $sql ) {
			return false !== strpos( $sql, 'information_schema.COLUMNS' ) && false !== strpos( $sql, "CAST('book_language' AS BINARY)" );
		}
	)
);
legacy_assert( 1 === count( $legacy_language_probes ), 'Historical conversion independently proves physical legacy-column presence before selecting it.' );


$drive_report = Free_Library_Reconciliation::preflight( true );
legacy_assert( empty( $drive_report['errors'] ), 'The Drive audit must omit the missing readiness_status predicate on 1.6.' );
$drive_queries = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		function ( $sql ) {
			return false !== strpos( $sql, "source_type='google_drive'" ) && false !== strpos( $sql, 'SELECT *' );
		}
	)
);
legacy_assert( $drive_queries && false === strpos( end( $drive_queries ), 'readiness_status' ), 'Legacy Drive rows must be selected without a missing 1.7 predicate.' );

$GLOBALS['wpdb']->forced_error_pattern = 'SELECT COUNT(*) AS issue_count FROM wp_free_library_item_versions';
$failed = Free_Library_Reconciliation::verify(false);
legacy_assert( !empty($failed['errors']) && empty($failed['verified']), 'Any SQL error must be surfaced and block verification instead of yielding misleading zero counts.' );

fwrite( STDOUT, "Legacy 1.6 reconciliation fixture passed.\n" );
