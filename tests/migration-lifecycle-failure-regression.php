<?php

declare(strict_types=1);

/**
 * Focused migration lifecycle harness. The production migration and
 * reconciliation classes are loaded unchanged; the database, WordPress
 * error, and provider-facing boundaries are deliberately small fakes.
 */

$migration_test_wp_root = sys_get_temp_dir() . '/free-library-migration-lifecycle-' . uniqid( '', true );
mkdir( $migration_test_wp_root . '/wp-admin/includes', 0777, true );
file_put_contents( $migration_test_wp_root . '/wp-admin/includes/upgrade.php', "<?php\n" );
define( 'ABSPATH', $migration_test_wp_root . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_VERSION', '1.7.28' );

class Free_Library_Migration_Lifecycle_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = null ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

class WP_Error extends Free_Library_Migration_Lifecycle_Error {}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function dbDelta( $sql ) {
    if ( ! empty( $GLOBALS['migration_lifecycle_dbdelta_throw'] ) ) {
        throw new RuntimeException( 'sensitive legacy DDL fixture failure' );
    }
    $GLOBALS['migration_lifecycle_dbdelta'][] = $sql;
    return null;
}

function current_time( $type ) {
    return '2026-08-20 12:00:00';
}

function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = strtolower( trim( (string) $value ) );
    return '' === $value ? $fallback : $value;
}

$GLOBALS['migration_lifecycle_schema_memo_resets'] = 0;
function free_library_schema_readiness_memo_reset() {
    $GLOBALS['migration_lifecycle_schema_memo_resets']++;
}

final class Free_Library_Migration_Lifecycle_DB {
	/** Fixed uncached options table used by the real completion protocol.
	 *
	 * @var string
	 */
	public $options = 'wp_options';
	/** Fixed cache token persisted by the fixture bump.
	 *
	 * @var string|null
	 */
	public $cache_token = null;

    public $prefix = 'wp_';
    public $last_error = '';
    public $last_result = [];
    public $suppress_errors = false;
    public $transaction_active = false;
    public $transaction_probe_unknown = false;
    private $savepoints = [];
    private $diagnostic = null;
    public function suppress_errors( $value = true ) { $old = $this->suppress_errors; $this->suppress_errors = $value; return $old; }
    public $events = [];
    public $throw_content_language_lookup = false;
    public $relations_table_present = true;
    public $relation_metadata_present = false;
    public $fail_relation_metadata_alter = false;
    public $indexes = [];
    public $version_columns = [];
    public $fail_index_alter = false;
    public $encrypted_nulls_folded = false;

    public function get_charset_collate() { return ''; }

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query = preg_replace_callback( '/%[isd]/', static function( $m ) use( $arg, $replacement ) { return '%i' === $m[0] ? '`' . str_replace( '`', '``', $arg ) . '`' : $replacement; }, $query, 1 );
        }
        return $query;
    }

    public function esc_like( $text ) {
        return addcslashes( (string) $text, '_%\\' );
    }

    public function get_var( $sql ) {
        $this->events[] = [ 'get_var', $sql ];
        if ( $this->throw_content_language_lookup && false !== strpos( $sql, 'iarf_content_languages' ) ) {
            throw new RuntimeException( 'sensitive SQL fixture failure' );
        }
        if ( false !== strpos( $sql, 'SELECT autoload FROM' ) && preg_match( "/option_name = '([^']+)'/", $sql, $option_match ) ) {
            return $GLOBALS['migration_lifecycle_option_autoload'][ $option_match[1] ] ?? null;
        }
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && false !== strpos( $sql, 'iarf_content_languages' ) ) {
            return 'wp_iarf_content_languages';
        }
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && false !== strpos( $sql, 'free_library_item_relations' ) ) {
            return $this->relations_table_present ? 'wp_free_library_item_relations' : null;
        }
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '((?:[^'\\\\]|\\\\.)+)'/", $sql, $table_match ) ) {
            return str_replace( '\\', '', $table_match[1] );
        }
        if ( false !== strpos( $sql, 'SHOW INDEX' ) && preg_match( "/Key_name = '([^']+)'/", $sql, $index_match ) ) {
            return in_array( $index_match[1], $this->indexes, true ) ? 'wp_free_library' : null;
        }
        return null;
    }

    public function get_row( $sql, $output = null ) {
        $this->events[] = [ 'get_row', $sql ];
        if ( 'SHOW ERRORS LIMIT 1' === $sql ) return null === $this->diagnostic ? null : [ 'Code' => $this->diagnostic ];
        return null;
    }

    public function get_results( $sql, $output = null ) {
        $this->events[] = [ 'get_results', $sql ];
        if ( false !== strpos( $sql, 'SHOW COLUMNS' ) && false !== strpos( $sql, 'relation_metadata' ) ) {
            return $this->relation_metadata_present ? [ [ 'Field' => 'relation_metadata' ] ] : [];
        }
        if ( false !== strpos( $sql, 'SHOW COLUMNS' ) && preg_match( "/LIKE '([a-z0-9_]+)'/", $sql, $column_match ) && isset( $this->version_columns[ $column_match[1] ] ) ) {
            return [ (object) $this->version_columns[ $column_match[1] ] ];
        }
        return [];
    }

    public function get_col( $sql ) {
        $this->events[] = [ 'get_col', $sql ];
        return [];
    }

    public function query( $sql ) {
        $this->events[] = [ 'query', $sql ];
        $this->last_error = '';
        if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
            if ( $this->transaction_probe_unknown ) { $this->last_error = 'fixture unavailable'; return false; }
            if ( $this->transaction_active ) $this->savepoints[ substr( $sql, 10 ) ] = true;
            return 0;
        }
        if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
            $name = substr( $sql, 18 );
            if ( ! isset( $this->savepoints[ $name ] ) ) { $this->last_error = 'fixture missing savepoint'; $this->diagnostic = 1305; return false; }
            unset( $this->savepoints[ $name ] ); return 0;
        }
        if ( 'START TRANSACTION' === $sql ) { $this->transaction_active = true; return 0; }
		if ( in_array( $sql, array( 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->transaction_active = false;
			$this->savepoints         = array();
			return 0;
		}
		if ( "SELECT option_name, option_value FROM `wp_options` WHERE option_name='free_library_public_cache_version' LIMIT 2" === $sql ) {
			$this->last_result = null === $this->cache_token ? array() : array(
				(object) array(
					'option_name'  => 'free_library_public_cache_version',
					'option_value' => $this->cache_token,
				),
			);
			return count( $this->last_result );
		}
        if ( str_starts_with( $sql, 'SELECT ' ) ) { $this->last_result = []; return 0; }

        if ( false !== strpos( $sql, 'ALTER TABLE' ) && false !== strpos( $sql, 'relation_metadata' ) ) {
            if ( $this->fail_relation_metadata_alter ) {
                $this->last_error = 'sensitive ALTER fixture failure';
                return false;
            }
            $this->relation_metadata_present = true;
            return 1;
        }
        if ( preg_match( '/ADD INDEX ([a-z0-9_]+)/i', $sql, $index_match ) ) {
            if ( $this->fail_index_alter ) {
                $this->last_error = 'sensitive ALTER fixture failure';
                return false;
            }
            $this->indexes[] = $index_match[1];
            return 1;
        }
        if ( false !== strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, 'is_encrypted IS NULL' ) ) {
            $this->encrypted_nulls_folded = true;
            return 1;
        }
        if ( false !== strpos( $sql, 'ALTER TABLE' ) && false !== strpos( $sql, 'MODIFY item_id' ) ) {
            $this->version_columns['item_id']['Default'] = '0';
            return 1;
        }
        if ( false !== strpos( $sql, 'ALTER TABLE' ) && false !== strpos( $sql, 'MODIFY is_encrypted' ) ) {
            $this->version_columns['is_encrypted']['Null'] = 'NO';
            return 1;
        }
        return 1;
    }

    public function insert( $table, $data, $formats = null ) {
        $this->events[] = [ 'insert', $table, $data ];
        return 1;
    }

    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $this->events[] = [ 'update', $table, $data, $where ];
        return 1;
    }
}

final class Free_Library_Database {
    public static $create_result = true;
    public static $instance;
    public static $table_name_calls = 0;

    public static function instance() {
        return self::$instance ?: ( self::$instance = new self() );
    }

    public function create_tables() {
        $GLOBALS['migration_lifecycle_database_create_calls']++;
        return self::$create_result;
    }

    public function get_table_name( $name ) {
        self::$table_name_calls++;
        return 'content_languages' === $name ? 'wp_iarf_content_languages' : 'wp_free_library_' . $name;
    }
}

final class Free_Library_Media_Service {}

/** Read the controlled get_option protocol.
 *
 * @param string $name Fixed option name.
 * @param mixed  $default_value Absent value.
 * @return mixed Fixed cache option or the fixture option.
 */
function get_option( $name, $default_value = false ) {
	if ( 'free_library_public_cache_version' === $name ) {
		return $GLOBALS['wpdb']->cache_token ?? $default_value;
	}
	$options = $GLOBALS['migration_lifecycle_options'] ?? array();
	return array_key_exists( $name, $options ) ? $options[ $name ] : $default_value;
}

/** Model core's autoload write: it reports whether a row changed, so an
 * option that is already off (or absent) returns false.
 *
 * @param string $option   Option name.
 * @param bool   $autoload Requested autoload state.
 * @return bool Whether a row changed.
 */
function wp_set_option_autoload( $option, $autoload ) {
	$GLOBALS['migration_lifecycle_autoload_calls'][] = array( $option, $autoload );
	if ( ! array_key_exists( $option, $GLOBALS['migration_lifecycle_option_autoload'] ) ) {
		return false;
	}
	if ( 'off' === $GLOBALS['migration_lifecycle_option_autoload'][ $option ] ) {
		return false;
	}
	if ( in_array( $option, $GLOBALS['migration_lifecycle_autoload_stuck'], true ) ) {
		return false;
	}
	$GLOBALS['migration_lifecycle_option_autoload'][ $option ] = 'off';
	return true;
}
/** Read the controlled free_library_public_cache_group protocol.
 *
 * @return string Fixed group.
 */
function free_library_public_cache_group() {
	return 'free_library_public'; }
/** Read the controlled wp_cache_get protocol.
 *
 * @param string $key Fixed cache key.
 * @param string $group Fixed group.
 * @return mixed Fixed cache token.
 */
function wp_cache_get( $key, $group ) {
	return 'last_changed' === $key && 'free_library_public' === $group ? ( $GLOBALS['wpdb']->cache_token ?? false ) : false; }
function free_library_bump_public_cache_version() {
	++$GLOBALS['migration_lifecycle_cache_bumps'];
	$GLOBALS['wpdb']->cache_token = 'fixture-cache-' . $GLOBALS['migration_lifecycle_cache_bumps'];
	return $GLOBALS['wpdb']->cache_token;
}

function migration_lifecycle_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function migration_lifecycle_reset( $create_result = true ) {
    global $wpdb;
    Free_Library_Database::$create_result = $create_result;
    Free_Library_Database::$table_name_calls = 0;
    $GLOBALS['migration_lifecycle_database_create_calls'] = 0;
    $GLOBALS['migration_lifecycle_cache_bumps'] = 0;
    $GLOBALS['migration_lifecycle_dbdelta'] = [];
    $GLOBALS['migration_lifecycle_dbdelta_throw'] = false;
    $GLOBALS['migration_lifecycle_schema_memo_resets'] = 0;
    $GLOBALS['migration_lifecycle_autoload_calls'] = [];
    $GLOBALS['migration_lifecycle_autoload_stuck'] = [];
    $GLOBALS['migration_lifecycle_options'] = array_fill_keys( Free_Library_Migration::GOOGLE_SECRET_OPTIONS, 'fixture-secret' );
    $GLOBALS['migration_lifecycle_option_autoload'] = array_fill_keys( Free_Library_Migration::GOOGLE_SECRET_OPTIONS, 'yes' );
    $wpdb = new Free_Library_Migration_Lifecycle_DB();
    $wpdb->relations_table_present = true;
    $wpdb->relation_metadata_present = false;
    $wpdb->fail_relation_metadata_alter = false;
    $wpdb->indexes = [];
    $wpdb->version_columns = [
        'item_id' => [ 'Field' => 'item_id', 'Type' => 'bigint(20) unsigned', 'Null' => 'NO', 'Default' => null ],
        'is_encrypted' => [ 'Field' => 'is_encrypted', 'Type' => 'tinyint(1)', 'Null' => 'YES', 'Default' => '0' ],
    ];
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-reconciliation.php';

// The canonical stage accepts only literal true and reports one bounded,
// stage-labelled error for every other result shape.
foreach ( [ false, 0, null, new WP_Error( 'sensitive_db_error', 'secret SQL detail' ), 'unexpected' ] as $result ) {
    migration_lifecycle_reset( $result );
    $diagnostic = Free_Library_Migration::run_result();
    migration_lifecycle_assert( is_wp_error( $diagnostic ), 'Non-true canonical results must become WP_Error diagnostics.' );
    migration_lifecycle_assert( 'free_library_migration_canonical_schema_failed' === $diagnostic->get_error_code(), 'Canonical failures must retain a stable stage-labelled error code.' );
    migration_lifecycle_assert( false === strpos( $diagnostic->get_error_message(), 'secret' ), 'Canonical failure diagnostics must not leak dependency details.' );
    migration_lifecycle_assert( 'canonical_schema' === $diagnostic->get_error_data()['stage'], 'Canonical failures must expose only the bounded stage label.' );
    migration_lifecycle_assert( false === Free_Library_Migration::run(), 'The legacy boolean adapter must return false for every diagnostic failure.' );
    migration_lifecycle_assert( $GLOBALS['migration_lifecycle_schema_memo_resets'] >= 1, 'A failed migration must drop the request-local schema memo.' );
}

migration_lifecycle_reset( true );
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'A literal true canonical result must complete the migration.' );
migration_lifecycle_assert( 1 === $GLOBALS['migration_lifecycle_schema_memo_resets'], 'A completed migration must drop the request-local schema memo once.' );
migration_lifecycle_assert( true === Free_Library_Migration::run(), 'The legacy boolean adapter must remain true on success.' );
migration_lifecycle_assert( 2 === $GLOBALS['migration_lifecycle_schema_memo_resets'], 'Each migration invocation must drop the request-local schema memo.' );

// The canonical index and column definitions that dbDelta cannot prove are
// reconciled once, and the Google secrets stop autoloading.
migration_lifecycle_assert( array( 'network_user_id', 'translation_group_id', 'item_language' ) === array_values( array_intersect( $wpdb->indexes, array( 'network_user_id', 'translation_group_id', 'item_language' ) ) ), 'Schema alignment must add each canonical index exactly once.' );
migration_lifecycle_assert( '0' === (string) $wpdb->version_columns['item_id']['Default'] && 'NO' === $wpdb->version_columns['is_encrypted']['Null'], 'Schema alignment must adopt the canonical item_versions definitions.' );
migration_lifecycle_assert( true === $wpdb->encrypted_nulls_folded, 'Nullable encryption flags must be folded to the existing false meaning before the column tightens.' );
$autoload_calls = $GLOBALS['migration_lifecycle_autoload_calls'];
migration_lifecycle_assert( Free_Library_Migration::GOOGLE_SECRET_OPTIONS === array_column( array_slice( $autoload_calls, 0, count( Free_Library_Migration::GOOGLE_SECRET_OPTIONS ) ), 0 ) && array( false ) === array_values( array_unique( array_column( $autoload_calls, 1 ) ) ), 'Every Google client secret and refresh token must turn autoload off.' );
$schema_alter_events = array_values( array_filter( array_column( $wpdb->events, 1 ), static function ( $sql ) {
	return false !== strpos( $sql, 'ADD INDEX network_user_id' ) || false !== strpos( $sql, 'ADD INDEX translation_group_id' ) || false !== strpos( $sql, 'ADD INDEX item_language' ) || false !== strpos( $sql, 'MODIFY item_id' ) || false !== strpos( $sql, 'MODIFY is_encrypted' );
} ) );
migration_lifecycle_assert( 5 === count( $schema_alter_events ), 'A repeated run must not repeat an applied schema alignment step.' );
migration_lifecycle_assert( array_fill_keys( Free_Library_Migration::GOOGLE_SECRET_OPTIONS, 'off' ) === $GLOBALS['migration_lifecycle_option_autoload'], 'Every configured Google secret must end with autoload off.' );

// Already-off secrets and a repeated run are success: core reports false
// when its update changes no row.
migration_lifecycle_reset( true );
$GLOBALS['migration_lifecycle_option_autoload'] = array_fill_keys( Free_Library_Migration::GOOGLE_SECRET_OPTIONS, 'off' );
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'An install whose secrets already do not autoload must pass.' );

// Existence comes from the stored row, never the option cache: a cached value
// without a row is skipped, and only a stored row is written.
migration_lifecycle_reset( true );
unset( $GLOBALS['migration_lifecycle_option_autoload']['free_library_youtube_refresh_token'] );
$GLOBALS['migration_lifecycle_autoload_calls'] = array();
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'A secret with no stored row must be skipped.' );
migration_lifecycle_assert( ! in_array( 'free_library_youtube_refresh_token', array_column( $GLOBALS['migration_lifecycle_autoload_calls'], 0 ), true ), 'A secret with no stored row must not be written.' );

migration_lifecycle_reset( true );
$GLOBALS['migration_lifecycle_option_autoload'] = array( 'free_library_google_oauth_client_secret' => 'yes' );
$GLOBALS['migration_lifecycle_autoload_calls']   = array();
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'A stored autoloaded secret must be turned off.' );
migration_lifecycle_assert( array( array( 'free_library_google_oauth_client_secret', false ) ) === $GLOBALS['migration_lifecycle_autoload_calls'], 'Only the stored secret row is written.' );
migration_lifecycle_assert( 'off' === $GLOBALS['migration_lifecycle_option_autoload']['free_library_google_oauth_client_secret'], 'The stored secret ends with autoload off.' );

migration_lifecycle_reset( true );
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'The first autoload pass must succeed.' );
migration_lifecycle_assert( true === Free_Library_Migration::run_result(), 'A second run after a successful one must pass.' );

// A failed index ALTER and a secret that stays autoloaded each fail the run
// with their own stage label.
migration_lifecycle_reset( true );
$GLOBALS['wpdb']->fail_index_alter = true;
$diagnostic = Free_Library_Migration::run_result();
migration_lifecycle_assert( is_wp_error( $diagnostic ) && 'schema_alignment' === $diagnostic->get_error_data()['stage'], 'A failed index ALTER must fail the run with its stage label.' );

migration_lifecycle_reset( true );
$GLOBALS['migration_lifecycle_autoload_stuck'] = array( 'free_library_youtube_refresh_token' );
$diagnostic = Free_Library_Migration::run_result();
migration_lifecycle_assert( is_wp_error( $diagnostic ) && 'secret_option_autoload' === $diagnostic->get_error_data()['stage'], 'A secret whose autoload stays on must fail the run with its stage label.' );

// The additive bibliography metadata column must migrate through a
// result-bearing stage: a failed ALTER fails the run with its stage label
// instead of marking success.
migration_lifecycle_reset( true );
$GLOBALS['wpdb']->fail_relation_metadata_alter = true;
$diagnostic = Free_Library_Migration::run_result();
migration_lifecycle_assert( is_wp_error( $diagnostic ) && 'item_relations_metadata_schema' === $diagnostic->get_error_data()['stage'], 'A failed bibliography metadata ALTER must fail the run with its stage label.' );
migration_lifecycle_assert( false === strpos( $diagnostic->get_error_message(), 'sensitive' ), 'Bibliography metadata diagnostics must not expose fixture details.' );

// A legacy-builder Throwable and a later-helper Throwable must both be
// converted to bounded diagnostics; dbDelta remains otherwise void.
migration_lifecycle_reset( true );
$GLOBALS['migration_lifecycle_dbdelta_throw'] = true;
$diagnostic = Free_Library_Migration::run_result();
migration_lifecycle_assert( is_wp_error( $diagnostic ) && 'legacy_schema' === $diagnostic->get_error_data()['stage'], 'A legacy-builder Throwable must be returned with its stage label.' );
migration_lifecycle_assert( false === strpos( $diagnostic->get_error_message(), 'sensitive' ), 'Legacy-builder diagnostics must not expose Throwable details.' );

migration_lifecycle_reset( true );
$GLOBALS['wpdb']->throw_content_language_lookup = true;
$diagnostic = Free_Library_Migration::run_result();
migration_lifecycle_assert( is_wp_error( $diagnostic ) && 'content_languages' === $diagnostic->get_error_data()['stage'], 'A later helper Throwable must be returned with its stage label.' );
migration_lifecycle_assert( false === strpos( $diagnostic->get_error_message(), 'sensitive' ), 'Later-helper diagnostics must not expose Throwable details.' );

// Reconciliation must stop before table resolution, content reads, the
// transaction, provider/media work, cache bump, or any version advancement.
migration_lifecycle_reset( false );
$report = Free_Library_Reconciliation::apply();
migration_lifecycle_assert( [ 'mode', 'updated', 'errors', 'warnings' ] === array_keys( $report ), 'Migration failure must preserve the established apply report shape.' );
migration_lifecycle_assert( 'apply' === $report['mode'] && [] === $report['updated'], 'Migration failure must return an empty apply update report.' );
migration_lifecycle_assert( 1 === count( $report['errors'] ) && 'migration_failed' === $report['errors'][0]['code'], 'Migration failure must be represented as one bounded report error.' );
migration_lifecycle_assert( 'canonical_schema' === $report['errors'][0]['stage'], 'Apply must preserve only the safe migration stage label.' );
migration_lifecycle_assert( 0 === Free_Library_Database::$table_name_calls, 'Apply must not resolve content tables after migration failure.' );
$non_probe_events = array_filter( $wpdb->events, static function( $event ) { return ! ( 'query' === $event[0] && ( str_starts_with( $event[1], 'SAVEPOINT ' ) || str_starts_with( $event[1], 'RELEASE SAVEPOINT ' ) ) ) && ! ( 'get_row' === $event[0] && 'SHOW ERRORS LIMIT 1' === $event[1] ); } );
migration_lifecycle_assert( [] === array_values( $non_probe_events ) && 0 === $GLOBALS['migration_lifecycle_cache_bumps'], 'Apply permits only ownership probe reads before migration failure, with no content/schema/transaction/cache effect.' );
migration_lifecycle_assert( false === strpos( json_encode( $report ), 'secret' ), 'Apply migration errors must not expose dependency details.' );

// Caller ownership is proved before the real migration can resolve a table or perform DDL.
foreach ( [ 'active', 'unknown' ] as $caller_mode ) {
    migration_lifecycle_reset( true );
    $wpdb->transaction_active = 'active' === $caller_mode;
    $wpdb->transaction_probe_unknown = 'unknown' === $caller_mode;
    $guarded = Free_Library_Reconciliation::apply();
    migration_lifecycle_assert( 'reconciliation_transaction_failed' === $guarded['errors'][0]['code'] && [] === $guarded['updated'], 'Active/unknown apply preserves the finite early transaction report.' );
    migration_lifecycle_assert( 0 === $GLOBALS['migration_lifecycle_database_create_calls'] && 0 === Free_Library_Database::$table_name_calls && [] === $GLOBALS['migration_lifecycle_dbdelta'] && 0 === $GLOBALS['migration_lifecycle_cache_bumps'], 'Caller transaction refusal precedes all real schema/table/cache work.' );
    $transaction_queries = array_column( array_filter( $wpdb->events, static function( $event ) { return 'query' === $event[0]; } ), 1 );
	migration_lifecycle_assert( ! array_intersect( array( 'START TRANSACTION', 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $transaction_queries ) && ( 'active' === $caller_mode ) === $wpdb->transaction_active, 'Caller refusal never ends or replaces caller work.' );
}

// A successful run retains the established apply sequence: migration, table
// resolution, START TRANSACTION, explicit COMMIT, and cache bump.
migration_lifecycle_reset( true );
$report = Free_Library_Reconciliation::apply();
migration_lifecycle_assert( 'apply' === $report['mode'] && [] === $report['errors'], 'A successful migration must preserve the successful apply report shape.' );
$query_events = array_values( array_filter( $wpdb->events, static function( $event ) { return 'query' === $event[0]; } ) );
migration_lifecycle_assert( count( $query_events ) >= 2, 'Successful apply must issue transaction queries.' );
$start_transaction = array_search( 'START TRANSACTION', array_column( $query_events, 1 ), true );
$commit_transaction = array_search( 'COMMIT AND NO CHAIN NO RELEASE', array_column( $query_events, 1 ), true );
migration_lifecycle_assert( false !== $start_transaction && false !== $commit_transaction && $start_transaction < $commit_transaction, 'Successful apply must retain its transaction sequence.' );
migration_lifecycle_assert( 1 === $GLOBALS['migration_lifecycle_cache_bumps'], 'Successful apply must retain its public-cache bump.' );

// The pre-1.7 lifecycle gate remains before the single current migration call.
$bootstrap_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$upgrade_offset = strpos( $bootstrap_source, 'public function upgrade_check()' );
migration_lifecycle_assert( false !== $upgrade_offset, 'The upgrade lifecycle method must remain present.' );
$upgrade_source      = substr( $bootstrap_source, $upgrade_offset );
$cron_setup          = strpos( $upgrade_source, '$this->ensure_cron_schedules();' );
$stored_version_read = strpos( $upgrade_source, "get_option( 'free_library_version', '0.0.0' )" );
$early_gate          = strpos( $upgrade_source, "version_compare( \$stored_version, '1.7.0', '<' )" );
$early_return        = false === $early_gate ? false : strpos( $upgrade_source, 'return;', $early_gate );
$migration_condition = strpos( $upgrade_source, "version_compare( \$stored_version, FREE_LIBRARY_VERSION, '<' )" );
$migration_call      = strpos( $upgrade_source, 'Free_Library_Migration::run()' );
$flush_gate          = strpos( $upgrade_source, "version_compare( \$stored_version, '1.7.13', '<' )" );
$flush_option        = false === $flush_gate ? false : strpos( $upgrade_source, "update_option( 'free_library_needs_flush', 'true' )", $flush_gate );
$version_write       = strpos( $upgrade_source, "update_option( 'free_library_version', FREE_LIBRARY_VERSION )" );
migration_lifecycle_assert( false !== $cron_setup && false !== $stored_version_read && $cron_setup < $stored_version_read, 'Cron schedules must be ensured before reading the stored version.' );
migration_lifecycle_assert( false !== $early_gate && false !== $early_return && false !== $migration_condition && false !== $migration_call && $early_return < $migration_condition && $migration_condition < $migration_call, 'The pre-1.7 early return must remain before the single current Migration::run call.' );
migration_lifecycle_assert( 1 === substr_count( $upgrade_source, 'Free_Library_Migration::run()' ), 'The continuing upgrade path must invoke the canonical migration exactly once.' );
migration_lifecycle_assert( false !== strpos( $upgrade_source, 'if ( ! Free_Library_Migration::run() )' ) && false !== strpos( $upgrade_source, 'return;', strpos( $upgrade_source, 'if ( ! Free_Library_Migration::run() )' ) ), 'A failed canonical migration must return before the version advances.' );
migration_lifecycle_assert( false !== $flush_gate && false !== $flush_option && false !== $version_write && $flush_gate < $flush_option && $flush_option < $version_write, 'The supported 1.7.13 flush check must remain before the version write.' );
foreach ( array( 'upgrade_to_1_1_0', 'upgrade_to_1_0_1', 'upgrade_to_1_0_3', 'upgrade_to_1_0_4', 'upgrade_to_1_2_1', 'upgrade_to_1_3_0' ) as $historical_method ) {
	migration_lifecycle_assert( 0 === preg_match( '/\bfunction\s+' . preg_quote( $historical_method, '/' ) . '\s*\(/', $bootstrap_source ), "Retired historical method {$historical_method} must have no definition." );
	migration_lifecycle_assert( 0 === preg_match( '/(?:->|::)' . preg_quote( $historical_method, '/' ) . '\s*\(/', $bootstrap_source ), "Retired historical method {$historical_method} must have no invocation." );
}

fwrite( STDOUT, "Migration lifecycle failure regression: ok\n" );

unlink( $migration_test_wp_root . '/wp-admin/includes/upgrade.php' );
rmdir( $migration_test_wp_root . '/wp-admin/includes' );
rmdir( $migration_test_wp_root . '/wp-admin' );
rmdir( $migration_test_wp_root );
