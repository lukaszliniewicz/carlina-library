<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['free_library_lifecycle_option_writes'] = array();
$GLOBALS['free_library_lifecycle_cache_deletes'] = array();

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['free_library_lifecycle_cache_deletes'][] = array( $key, $group );
	return true;
}

function maybe_unserialize( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/^(?:a|O|s|i|b|d|N):/', $value ) ) {
		return $value;
	}
	$decoded = @unserialize( $value, array( 'allowed_classes' => false ) );
	return false === $decoded && 'b:0;' !== $value ? $value : $decoded;
}

function lifecycle_test_serialize( $value ) {
	return is_array( $value ) ? serialize( $value ) : (string) $value;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	unset( $deprecated );
	$GLOBALS['free_library_lifecycle_option_writes'][] = array( 'add', $name, $autoload );
	global $wpdb;
	if ( ! empty( $wpdb->errors['add'] ) ) {
		return false;
	}
	if ( isset( $wpdb->option_rows[ $name ] ) ) {
		return false;
	}
	$wpdb->option_rows[ $name ] = array( 'option_value' => lifecycle_test_serialize( $value ), 'autoload' => false === $autoload ? 'auto-off' : (string) $autoload );
	return true;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['free_library_lifecycle_option_writes'][] = array( 'update', $name, $autoload );
	global $wpdb;
	if ( ! isset( $wpdb->option_rows[ $name ] ) ) {
		return false;
	}
	$wpdb->option_rows[ $name ] = array( 'option_value' => lifecycle_test_serialize( $value ), 'autoload' => false === $autoload ? 'auto-off' : (string) $autoload );
	return true;
}

final class Free_Library_Lifecycle_Test_WPDB {
	public $options = 'wp_options';
	public $prefix = 'wp_';
	public $base_prefix = 'wp_';
	public $posts = 'wp_posts';
	public $last_error = '';
	public $option_rows = array();
	public $table_rows = array();
	public $page_rows = array();
	public $queries = array();
	public $errors = array();

	public function esc_like( $text ) {
		return addcslashes( (string) $text, "_%\\" );
	}

	public function prepare( $query, ...$args ) {
		foreach ( $args as $argument ) {
			$query = preg_replace( '/%s/', "'" . addslashes( (string) $argument ) . "'", $query, 1 );
		}
		return $query;
	}

	public function get_row( $query, $output = null ) {
		$this->queries[] = $query;
		if ( ! empty( $this->errors['row_throw'] ) ) {
			throw new RuntimeException( 'row failure' );
		}
		if ( ! empty( $this->errors['row'] ) ) {
			$this->last_error = 'row failure';
			return null;
		}
		$this->last_error = '';
		foreach ( $this->option_rows as $name => $row ) {
			if ( false !== strpos( $query, "option_name = '" . $name . "'" ) ) {
				return $row;
			}
		}
		return null;
	}

	public function get_results( $query, $output = null ) {
		$this->queries[] = $query;
		if ( ! empty( $this->errors['results_throw'] ) ) {
			throw new RuntimeException( 'results failure' );
		}
		$this->last_error = '';
		if ( ! empty( $this->errors['results'] ) ) {
			$this->last_error = 'results failure';
			return null;
		}
		if ( false !== strpos( $query, 'FROM wp_options' ) ) {
			$rows = array();
			foreach ( array_keys( $this->option_rows ) as $name ) {
				if ( false !== strpos( $query, "option_name <> 'free_library_installation_lifecycle'" ) && 'free_library_installation_lifecycle' === $name ) {
					continue;
				}
				if ( false !== strpos( $query, "LIKE 'free\\_library\\_%'" ) && 0 === strpos( $name, 'free_library_' ) ) {
					$rows[] = array( 'option_name' => $name );
				}
			}
			return $rows;
		}
		if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
			foreach ( $this->table_rows as $table ) {
				if ( false !== strpos( $query, "'" . $table . "'" ) || false !== strpos( $query, "'wp\\_free\\_library\\_%'" ) ) {
					return array( array( 'table' => $table ) );
				}
			}
			return array();
		}
		if ( false !== strpos( $query, 'FROM wp_posts' ) ) {
			return empty( $this->page_rows ) ? array() : $this->page_rows;
		}
		return array();
	}

	public function query( $query ) {
		$this->queries[] = $query;
		$this->last_error = '';
		if ( ! empty( $this->errors['query'] ) ) {
			$this->last_error = 'query failure';
			return false;
		}
		if ( false === strpos( $query, 'UPDATE wp_options SET option_value' ) ) {
			return 0;
		}
		$name = 'free_library_installation_lifecycle';
		$initializing = serialize( array( 'schema_version' => 1, 'origin' => 'fresh_post_p2_06b', 'bootstrap_status' => 'initializing' ) );
		$ready = serialize( array( 'schema_version' => 1, 'origin' => 'fresh_post_p2_06b', 'bootstrap_status' => 'ready' ) );
		if ( ! isset( $this->option_rows[ $name ] ) || ! in_array( $this->option_rows[ $name ]['autoload'], array( 'no', 'off', 'auto-off' ), true ) ) {
			return 0;
		}
		if ( $initializing === $this->option_rows[ $name ]['option_value'] ) {
			$this->option_rows[ $name ]['option_value'] = $ready;
		} elseif ( $ready === $this->option_rows[ $name ]['option_value'] ) {
			$this->option_rows[ $name ]['option_value'] = $initializing;
		} else {
			return 0;
		}
		return 1;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-installation-lifecycle.php';

function lifecycle_test_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function lifecycle_test_reset() {
	$GLOBALS['wpdb'] = new Free_Library_Lifecycle_Test_WPDB();
	$GLOBALS['free_library_lifecycle_option_writes'] = array();
	$GLOBALS['free_library_lifecycle_cache_deletes'] = array();
}

function lifecycle_test_marker( $status = 'initializing', $autoload = 'auto-off' ) {
	global $wpdb;
	$wpdb->option_rows['free_library_installation_lifecycle'] = array(
		'option_value' => serialize( array( 'schema_version' => 1, 'origin' => 'fresh_post_p2_06b', 'bootstrap_status' => $status ) ),
		'autoload' => $autoload,
	);
}

function lifecycle_test_bootstrap_postconditions( $version = '1.7.28', $pending = 'no' ) {
	global $wpdb;
	$wpdb->option_rows['free_library_version'] = array( 'option_value' => $version, 'autoload' => 'auto-off' );
	$wpdb->option_rows['free_library_localization_migration_pending'] = array( 'option_value' => $pending, 'autoload' => 'auto-off' );
}

lifecycle_test_reset();
lifecycle_test_assert( 'initializing' === Free_Library_Installation_Lifecycle::classify_activation(), 'A clean database must establish an initializing marker.' );
lifecycle_test_assert( array( 'add', 'free_library_installation_lifecycle', false ) === $GLOBALS['free_library_lifecycle_option_writes'][0], 'The marker must be added with autoload disabled.' );
lifecycle_test_assert( 'auto-off' === $GLOBALS['wpdb']->option_rows['free_library_installation_lifecycle']['autoload'], 'The marker winner must be non-autoloaded.' );
lifecycle_test_bootstrap_postconditions();
lifecycle_test_assert( Free_Library_Installation_Lifecycle::mark_ready( '1.7.28' ), 'An initializing marker must advance to ready after exact bootstrap postconditions.' );
lifecycle_test_assert( array( array( 'free_library_installation_lifecycle', 'options' ), array( 'alloptions', 'options' ), array( 'notoptions', 'options' ) ) === $GLOBALS['free_library_lifecycle_cache_deletes'], 'The raw ready CAS must invalidate all WordPress caches that can retain the marker.' );
lifecycle_test_assert( 'ready' === Free_Library_Installation_Lifecycle::classify_activation(), 'A ready marker must resume the fresh lifecycle.' );
lifecycle_test_assert( Free_Library_Installation_Lifecycle::mark_ready( '1.7.28' ), 'Ready marker advancement must be idempotent.' );

lifecycle_test_reset();
lifecycle_test_marker( 'ready' );
lifecycle_test_assert( Free_Library_Installation_Lifecycle::prepare_storage_recovery(), 'A ready marker must return to initializing before missing-table recovery.' );
lifecycle_test_assert( 'initializing' === Free_Library_Installation_Lifecycle::classify_activation(), 'A failed or interrupted recovery must remain resumable even after its DDL recreates the items table.' );
lifecycle_test_assert( 3 === count( $GLOBALS['free_library_lifecycle_cache_deletes'] ), 'The ready-to-initializing recovery CAS must invalidate marker caches.' );

lifecycle_test_reset();
lifecycle_test_marker( 'ready' );
$GLOBALS['wpdb']->errors['query'] = true;
lifecycle_test_assert( ! Free_Library_Installation_Lifecycle::prepare_storage_recovery(), 'An unverifiable recovery transition must suppress recovery DDL.' );
lifecycle_test_assert( 'ready' === Free_Library_Installation_Lifecycle::classify_activation(), 'A failed recovery CAS must retain the ready marker for a later activation retry.' );

$postcondition_scenarios = array( 'missing_version', 'stale_version', 'missing_pending', 'stale_pending' );
foreach ( $postcondition_scenarios as $scenario ) {
	lifecycle_test_reset();
	lifecycle_test_marker();
	lifecycle_test_bootstrap_postconditions();
	if ( 'missing_version' === $scenario ) {
		unset( $GLOBALS['wpdb']->option_rows['free_library_version'] );
	} elseif ( 'stale_version' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_version']['option_value'] = '1.7.19';
	} elseif ( 'missing_pending' === $scenario ) {
		unset( $GLOBALS['wpdb']->option_rows['free_library_localization_migration_pending'] );
	} else {
		$GLOBALS['wpdb']->option_rows['free_library_localization_migration_pending']['option_value'] = 'yes';
	}
	lifecycle_test_assert( ! Free_Library_Installation_Lifecycle::mark_ready( '1.7.28' ), "{$scenario} must retain initializing rather than claim ready." );
	lifecycle_test_assert( 'initializing' === Free_Library_Installation_Lifecycle::classify_activation(), "{$scenario} must remain resumable." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_cache_deletes'], "{$scenario} must not attempt or invalidate a marker CAS." );
}

lifecycle_test_reset();
lifecycle_test_marker();
lifecycle_test_bootstrap_postconditions();
$GLOBALS['wpdb']->errors['query'] = true;
lifecycle_test_assert( ! Free_Library_Installation_Lifecycle::mark_ready( '1.7.28' ), 'An unverifiable ready transition must fail closed.' );
lifecycle_test_assert( 3 === count( $GLOBALS['free_library_lifecycle_cache_deletes'] ), 'An ambiguous raw mutation must invalidate marker caches before readback.' );
lifecycle_test_assert( 'initializing' === Free_Library_Installation_Lifecycle::classify_activation(), 'A failed ready transition must retain the resumable initializing marker.' );

lifecycle_test_reset();
lifecycle_test_marker();
lifecycle_test_assert( 'initializing' === Free_Library_Installation_Lifecycle::classify_activation(), 'A valid concurrent winner must resume fresh.' );

foreach ( array( 'initializing', 'ready' ) as $status ) {
	lifecycle_test_reset();
	lifecycle_test_marker( $status );
	lifecycle_test_assert( Free_Library_Installation_Lifecycle::has_valid_marker(), "A {$status} marker must be proven valid by the read-only boundary." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_option_writes'], "A {$status} marker proof must not write options." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_cache_deletes'], "A {$status} marker proof must not invalidate option caches." );
}

$marker_proof_failures = array( 'absent', 'malformed', 'autoloaded', 'read_error', 'throw' );
foreach ( $marker_proof_failures as $scenario ) {
	lifecycle_test_reset();
	if ( 'malformed' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_installation_lifecycle'] = array( 'option_value' => serialize( array( 'schema_version' => 1 ) ), 'autoload' => 'auto-off' );
	} elseif ( 'autoloaded' === $scenario ) {
		lifecycle_test_marker( 'ready', 'auto-on' );
	} elseif ( 'read_error' === $scenario ) {
		$GLOBALS['wpdb']->errors['row'] = true;
	} elseif ( 'throw' === $scenario ) {
		$GLOBALS['wpdb']->errors['row_throw'] = true;
	}
	lifecycle_test_assert( ! Free_Library_Installation_Lifecycle::has_valid_marker(), "A {$scenario} marker proof must fail closed." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_option_writes'], "A {$scenario} marker proof must not write options." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_cache_deletes'], "A {$scenario} marker proof must not invalidate option caches." );
}

$footprint_scenarios = array( 'option', 'table', 'page', 'malformed', 'class_payload', 'autoloaded', 'array_payload', 'read_error', 'results_throw' );
foreach ( $footprint_scenarios as $scenario ) {
	lifecycle_test_reset();
	if ( 'option' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_version'] = array( 'option_value' => '1.7.19', 'autoload' => 'auto-off' );
	} elseif ( 'table' === $scenario ) {
		$GLOBALS['wpdb']->table_rows[] = 'wp_free_library_items';
	} elseif ( 'page' === $scenario ) {
		$GLOBALS['wpdb']->page_rows[] = array( 'ID' => 10 );
	} elseif ( 'malformed' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_installation_lifecycle'] = array( 'option_value' => serialize( array( 'schema_version' => 1 ) ), 'autoload' => 'auto-off' );
	} elseif ( 'class_payload' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_installation_lifecycle'] = array( 'option_value' => 'O:8:"stdClass":0:{}', 'autoload' => 'auto-off' );
	} elseif ( 'autoloaded' === $scenario ) {
		lifecycle_test_marker( 'initializing', 'auto-on' );
	} elseif ( 'array_payload' === $scenario ) {
		$GLOBALS['wpdb']->option_rows['free_library_installation_lifecycle'] = array( 'option_value' => array( 'schema_version' => 1, 'origin' => 'fresh_post_p2_06b', 'bootstrap_status' => 'initializing' ), 'autoload' => 'auto-off' );
	} elseif ( 'read_error' === $scenario ) {
		$GLOBALS['wpdb']->errors['results'] = true;
	} else {
		$GLOBALS['wpdb']->errors['results_throw'] = true;
	}
	lifecycle_test_assert( 'legacy' === Free_Library_Installation_Lifecycle::classify_activation(), "{$scenario} must preserve the legacy activation path." );
	lifecycle_test_assert( array() === $GLOBALS['free_library_lifecycle_option_writes'], "{$scenario} must not write the lifecycle option." );
}

lifecycle_test_reset();
$GLOBALS['wpdb']->errors['add'] = true;
lifecycle_test_assert( 'legacy' === Free_Library_Installation_Lifecycle::classify_activation(), 'A failed marker insert must preserve legacy activation.' );
lifecycle_test_assert( array( 'add', 'free_library_installation_lifecycle', false ) === $GLOBALS['free_library_lifecycle_option_writes'][0], 'A failed marker insert must still use the non-autoloaded contract.' );

lifecycle_test_reset();
$GLOBALS['wpdb']->errors['row'] = true;
lifecycle_test_assert( 'legacy' === Free_Library_Installation_Lifecycle::classify_activation(), 'An unverifiable marker read must preserve legacy activation.' );

$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
lifecycle_test_assert( false !== $plugin_source, 'Plugin source must be readable.' );
$lifecycle_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-installation-lifecycle.php' );
lifecycle_test_assert( false !== $lifecycle_source, 'Lifecycle source must be readable.' );
lifecycle_test_assert( false !== strpos( $lifecycle_source, 'compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY )' ), 'Ready advancement must retain the initializing-to-ready CAS direction.' );
lifecycle_test_assert( false !== strpos( $lifecycle_source, 'compare_and_swap_marker( self::STATUS_READY, self::STATUS_INITIALIZING )' ), 'Missing-table recovery must retain the ready-to-initializing CAS direction.' );
lifecycle_test_assert( false !== strpos( $lifecycle_source, 'BINARY option_value = BINARY %s' ), 'Lifecycle transitions must retain byte-exact marker preconditions.' );
lifecycle_test_assert( false !== strpos( $lifecycle_source, 'public static function has_valid_marker()' ), 'The lifecycle must expose a read-only boolean marker proof for runtime projection.' );
lifecycle_test_assert( false !== strpos( $lifecycle_source, 'catch ( Throwable $exception )' ), 'Raw marker reads must fail closed when the database throws.' );
$activation_start = strpos( $plugin_source, 'public function activate()' );
$deactivation_start = strpos( $plugin_source, 'public function deactivate()' );
$upgrade_start = strpos( $plugin_source, 'public function upgrade_check()' );
lifecycle_test_assert( false !== $activation_start && false !== $deactivation_start && false !== $upgrade_start, 'Activation, deactivation, and upgrade methods must remain source-visible.' );
$activation       = substr( $plugin_source, $activation_start, $deactivation_start - $activation_start );
$legacy_lookup    = preg_match( '/\$items_table\s*=\s*\$db_manager->get_table_name/', $activation, $fresh_branch_match, PREG_OFFSET_CAPTURE, strpos( $activation, 'if ( in_array' ) );
$fresh_branch_end = 1 === $legacy_lookup ? $fresh_branch_match[0][1] : false;
lifecycle_test_assert( false !== $fresh_branch_end, 'Fresh and legacy activation branches must remain inspectable.' );
$fresh_branch = substr( $activation, 0, $fresh_branch_end );
$legacy_branch = substr( $activation, $fresh_branch_end );
lifecycle_test_assert( strpos( $activation, 'classify_activation()' ) < strpos( $activation, 'create_tables()' ), 'Lifecycle classification must precede DDL.' );
lifecycle_test_assert( false !== strpos( $fresh_branch, 'STATUS_INITIALIZING === $lifecycle_status' ), 'An initializing marker must require resumable storage bootstrap.' );
lifecycle_test_assert( false !== strpos( $fresh_branch, 'false === $items_table_exists' ) && false !== strpos( $fresh_branch, 'prepare_storage_recovery()' ), 'A ready marker may bootstrap only after the items table is verified absent and exact recovery CAS succeeds.' );
lifecycle_test_assert( strpos( $fresh_branch, 'prepare_storage_recovery()' ) < strpos( $fresh_branch, '$db_manager->create_tables()' ), 'Ready recovery must durably return to initializing before DDL.' );
lifecycle_test_assert( 1 === substr_count( $fresh_branch, 'Free_Library_Migration::run( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING )' ), 'Marked fresh and recovery activation must explicitly initialize only missing or exact bootstrap type rows.' );
lifecycle_test_assert( false === strpos( $fresh_branch, 'SEED_MODE_LEGACY_OVERWRITE' ), 'Marked activation must never select legacy type overwrite behavior.' );
lifecycle_test_assert( strpos( $fresh_branch, "update_option( 'free_library_localization_migration_pending', 'no' )" ) < strpos( $fresh_branch, 'mark_ready( FREE_LIBRARY_VERSION )' ), 'The lifecycle marker may advance only after both storage state writes are attempted.' );
lifecycle_test_assert( false === strpos( $fresh_branch, "free_library_localization_enabled" ) && false === strpos( $fresh_branch, "free_library_variant_player_enabled" ), 'Marked activation must leave feature-default ownership to explicit setup/configuration.' );
lifecycle_test_assert( false !== strpos( $fresh_branch, '$this->ensure_cron_schedules();' ) && false !== strpos( $fresh_branch, 'return;' ), 'Fresh activation must retain cron scheduling and return before legacy mutations.' );
foreach ( array( 'wp_insert_post', 'free_library_page_id', 'init_rewrite()', 'flush_rewrite_rules()' ) as $forbidden ) {
	lifecycle_test_assert( false === strpos( $fresh_branch, $forbidden ), "Fresh activation must not {$forbidden}." );
}
lifecycle_test_assert( 1 === substr_count( $legacy_branch, 'Free_Library_Migration::run( Free_Library_Migration::SEED_MODE_LEGACY_OVERWRITE )' ), 'The retained legacy missing-table path must explicitly select its historical type overwrite behavior.' );
lifecycle_test_assert( false === strpos( $legacy_branch, 'SEED_MODE_INITIALIZE_MISSING' ), 'The legacy path must not be reclassified as marker-backed initialization.' );
lifecycle_test_assert( 1 === substr_count( $legacy_branch, "add_option( 'free_library_localization_enabled', false )" ), 'Legacy activation must retain its localization default write.' );
lifecycle_test_assert( 1 === substr_count( $legacy_branch, "add_option( 'free_library_variant_player_enabled', false )" ), 'Legacy activation must retain its variant-player default write.' );
lifecycle_test_assert( false !== strpos( $activation, "get_current_user_id()" ) && false !== strpos( $activation, "'role'   => 'administrator'" ) && false === strpos( $activation, "'post_author'  => 1," ), 'The legacy page path must author as the activating user with an administrator fallback.' );
lifecycle_test_assert( 1 === preg_match( '/\$new_page_id\s*=\s*wp_insert_post\(\s*\$page,\s*true\s*\)/', $activation ) && false !== strpos( $activation, 'if ( ! is_wp_error( $new_page_id ) ) {' ), 'A failed page insert must never persist an error object as the page id.' );
lifecycle_test_assert( false !== strpos( $activation, '$this->init_rewrite()' ) && false !== strpos( $activation, 'flush_rewrite_rules()' ), 'The legacy activation path must retain rewrite setup and flush.' );
$deactivation = substr( $plugin_source, $deactivation_start, $upgrade_start - $deactivation_start );
lifecycle_test_assert( false !== strpos( $deactivation, 'Free_Library_Cover_Derivatives::clear_scheduled_jobs();' ) && false !== strpos( $deactivation, 'flush_rewrite_rules();' ), 'Deactivation scheduling and rewrite behavior must remain.' );
$upgrade = substr( $plugin_source, $upgrade_start );
$lock_start = strpos( $plugin_source, 'private function acquire_upgrade_lock' );
$upgrade_lock_source = false !== $lock_start && $lock_start < $upgrade_start ? substr( $plugin_source, $lock_start, $upgrade_start - $lock_start ) : '';
lifecycle_test_assert( false === strpos( $upgrade, 'Installation_Lifecycle' ) && false === strpos( $upgrade, 'free_library_installation_lifecycle' ), 'Upgrade checks must never read or write lifecycle provenance.' );
lifecycle_test_assert( 1 === substr_count( $upgrade, '$this->acquire_upgrade_lock( $upgrade_lock, $lock_value )' ) && 1 === substr_count( $upgrade, 'delete_option( $upgrade_lock )' ), 'The upgrade check must own the lock through one acquisition call and release it once.' );
lifecycle_test_assert( 1 === substr_count( $upgrade_lock_source, 'INSERT IGNORE INTO {$wpdb->options}' ) && false !== strpos( $upgrade_lock_source, "VALUES (%s, %s, 'off')" ), 'The upgrade lock must be created exclusively with one non-autoloaded INSERT IGNORE.' );
lifecycle_test_assert( false !== strpos( $upgrade_lock_source, 'UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s' ), 'A stale upgrade lock must be taken over atomically instead of being deleted and re-added.' );
lifecycle_test_assert( false !== strpos( $upgrade, "add_option( 'free_library_localization_enabled', false )" ) && false !== strpos( $upgrade, "add_option( 'free_library_variant_player_enabled', false )" ), 'Pre-1.7 upgrade checks must retain their historical feature-default writes.' );
lifecycle_test_assert( 1 === substr_count( $fresh_branch, "add_option( 'free_library_host_adapter', 'none' )" ), 'Marked fresh activation must establish the neutral host adapter default once.' );
lifecycle_test_assert( 1 === substr_count( $legacy_branch, "add_option( 'free_library_host_adapter', 'none' )" ) && strpos( $legacy_branch, "add_option( 'free_library_host_adapter', 'none' )" ) > strpos( $legacy_branch, 'if ( $fresh_install )' ), 'The legacy missing-table branch must establish the host adapter default only inside its fresh-install path.' );
lifecycle_test_assert( false === strpos( $upgrade, 'free_library_host_adapter' ), 'An upgrade must never write the host adapter default.' );
lifecycle_test_assert( false !== strpos( $upgrade, 'free_library_upgrade_retry_after' ) && false !== strpos( $upgrade, 'error_log(' ), 'A failed upgrade must back off briefly and log its failure.' );
$activation_last_migration = strrpos( $activation, 'Free_Library_Migration::run' );
$upgrade_migration         = strpos( $upgrade, 'Free_Library_Migration::run()' );
lifecycle_test_assert( 2 === substr_count( $activation, 'free_library_schema_readiness_memo_reset();' ) && false !== $activation_last_migration && false !== strpos( $activation, 'free_library_schema_readiness_memo_reset();', $activation_last_migration ), 'Both activation branches must drop the request-local schema memo after their migration DDL.' );
lifecycle_test_assert( 1 === substr_count( $upgrade, 'free_library_schema_readiness_memo_reset();' ) && false !== $upgrade_migration && false !== strpos( $upgrade, 'free_library_schema_readiness_memo_reset();', $upgrade_migration ), 'The upgrade check must drop the request-local schema memo after its migration DDL.' );

$helpers_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );
lifecycle_test_assert( false !== $helpers_source, 'Feature helper source must be readable.' );
lifecycle_test_assert( 1 === preg_match( "/function free_library_localization_feature_enabled\(\).*?get_option\s*\(\s*'free_library_localization_enabled'\s*,\s*false\s*\)/s", $helpers_source ), 'Localization feature helper must preserve false when its option is absent.' );
lifecycle_test_assert( 1 === preg_match( "/function free_library_variant_player_feature_enabled\(\).*?get_option\s*\(\s*'free_library_variant_player_enabled'\s*,\s*false\s*\)/s", $helpers_source ), 'Variant-player feature helper must preserve false when its option is absent.' );

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspect fixed local source, never a remote URL.
$asset_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-frontend-assets.php' );
lifecycle_test_assert( is_string( $asset_source ), 'Frontend asset source must be readable.' );
$enqueue_start = strpos( $asset_source, 'public function enqueue_app_assets()' );
$enqueue_end = strrpos( $asset_source, "\n}" );
lifecycle_test_assert( false !== $enqueue_start && false !== $enqueue_end, 'Asset enqueue source must remain inspectable.' );
$enqueue = substr( $asset_source, $enqueue_start, $enqueue_end - $enqueue_start );
lifecycle_test_assert( false !== strpos( $enqueue, 'is_string( $page_permalink ) && \'\' !== trim( $page_permalink )' ), 'Asset projection must require a non-empty page permalink.' );
lifecycle_test_assert( false !== strpos( $enqueue, '$library_page_url = trailingslashit( $page_permalink );' ) && 1 === preg_match( '/\'catalogue\'\s*=>\s*\$library_page_url/', $enqueue ), 'A configured non-empty permalink must retain the existing localized URL projection.' );
lifecycle_test_assert( false !== strpos( $enqueue, 'Free_Library_Installation_Lifecycle::has_valid_marker()' ), 'No-page asset projection must consult only the read-only lifecycle proof.' );
lifecycle_test_assert( false !== strpos( $enqueue, "\$library_page_url = ''" ), 'Marked no-page projection must clear the library page URL.' );
foreach ( array( 'catalogue', 'browse', 'collections', 'authors', 'recommendations', 'my-library' ) as $empty_url ) {
	lifecycle_test_assert( 1 === preg_match( "/'" . preg_quote( $empty_url, '/' ) . "'\s*=>\s*''/", $enqueue ), 'Marked no-page projection must clear every localized URL.' );
}
lifecycle_test_assert( 1 === preg_match( '~trailingslashit\(\s*home_url\(\s*\'/\'\s*\)\s*\)~', $enqueue ), 'Unproven no-page projection must retain the legacy site-root fallback.' );
lifecycle_test_assert( 1 === preg_match( '/\'urls\'\s*=>\s*\$library_urls/', $enqueue ), 'Localized URLs must use the page/marker projection boundary.' );
$localized_start = strpos( $enqueue, '$localized_data' );
$localized_end = strpos( $enqueue, 'wp_add_inline_script', $localized_start );
lifecycle_test_assert( false !== $localized_start && false !== $localized_end, 'Localized payload source must remain inspectable.' );
$localized_payload = substr( $enqueue, $localized_start, $localized_end - $localized_start );
lifecycle_test_assert( false === strpos( $localized_payload, 'free_library_installation_lifecycle' ) && false === strpos( $localized_payload, 'bootstrap_status' ), 'Localized payload must not expose lifecycle marker data.' );
lifecycle_test_assert( 1 === preg_match( '~\'can_manage_settings\'\s*=>\s*current_user_can\(\s*\'manage_options\'\s*\)~', $localized_payload ) && 1 === preg_match( '~\'settings_url\'\s*=>\s*current_user_can\(\s*\'manage_options\'\s*\)~', $localized_payload ), 'Admin settings localization boundary must remain capability-gated.' );

fwrite( STDOUT, "Installation lifecycle contract tests passed.\n" );
