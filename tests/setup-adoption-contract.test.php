<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) {
	return ( 'free-library' === $domain && ! empty( $GLOBALS['setup_adoption_translation_marker'] ) ? '[translated] ' : '' ) . $message;
}
function maybe_serialize( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }
function maybe_unserialize( $value ) {
    $result = @unserialize( (string) $value );
    return false === $result && 'b:0;' !== $value ? $value : $result;
}
function wp_json_encode( $value ) { return json_encode( $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function translate_user_role( $value ) { return $value; }
function wp_cache_delete( $key, $group = '' ) { $GLOBALS['setup_adoption_cache'][] = array( $key, $group ); return true; }
function get_current_user_id() { return (int) ( $GLOBALS['setup_adoption_actor'] ?? 77 ); }
function is_multisite() { return (bool) ( $GLOBALS['setup_adoption_multisite'] ?? false ); }
function is_user_logged_in() { return (bool) ( $GLOBALS['setup_adoption_logged_in'] ?? false ); }
function current_user_can( $capability ) {
    if ( array_key_exists( $capability, $GLOBALS['setup_adoption_capabilities'] ?? array() ) ) {
        return (bool) $GLOBALS['setup_adoption_capabilities'][ $capability ];
    }
    return (bool) ( $GLOBALS['setup_adoption_can_manage'] ?? false );
}
function get_post( $post_id ) {
    return $GLOBALS['setup_adoption_pages'][ (int) $post_id ] ?? null;
}
function get_pages( $args = array() ) {
    $GLOBALS['setup_adoption_page_calls'][] = $args;
    $pages = array_values( $GLOBALS['setup_adoption_pages'] ?? array() );
    $offset = (int) ( $args['offset'] ?? 0 );
    $number = (int) ( $args['number'] ?? 0 );
    return $number > 0 ? array_slice( $pages, $offset, $number ) : $pages;
}
function get_posts( $args = array() ) {
    $matches = array();
    foreach ( $GLOBALS['setup_adoption_pages'] ?? array() as $page ) {
        if ( 'page' !== ( $page->post_type ?? null ) || ( $args['meta_value'] ?? null ) !== ( $GLOBALS['setup_adoption_meta'][ (int) $page->ID ][ $args['meta_key'] ?? '' ] ?? null ) ) {
            continue;
        }
        if ( ! in_array( $page->post_status, (array) ( $args['post_status'] ?? array() ), true ) ) {
            continue;
        }
        $matches[] = $page;
    }
    return array_slice( $matches, 0, (int) ( $args['posts_per_page'] ?? 3 ) );
}
function wp_insert_post( $post, $wp_error = false ) {
    $id = (int) ( $GLOBALS['setup_adoption_next_page_id'] ?? 200 );
    $GLOBALS['setup_adoption_next_page_id'] = $id + 1;
    $page = (object) array_merge( array( 'ID' => $id, 'post_name' => 'catalogue' ), $post );
    $GLOBALS['setup_adoption_pages'][ $id ] = $page;
    return $id;
}
function update_post_meta( $post_id, $key, $value ) {
    if ( ! empty( $GLOBALS['setup_adoption_fail_meta'] ) ) {
        return false;
    }
    $GLOBALS['setup_adoption_meta'][ (int) $post_id ][ $key ] = $value;
    return 1;
}
function wp_update_post( $post, $wp_error = false ) {
    if ( ! empty( $GLOBALS['setup_adoption_fail_page_update'] ) ) {
        return new WP_Error( 'page_update_failed', 'failed' );
    }
    $id = (int) ( $post['ID'] ?? 0 );
    if ( ! isset( $GLOBALS['setup_adoption_pages'][ $id ] ) ) {
        return 0;
    }
    foreach ( $post as $key => $value ) {
        $GLOBALS['setup_adoption_pages'][ $id ]->{$key} = $value;
    }
    return $id;
}
final class Setup_Adoption_Test_Role {
    public $capabilities;
    public function __construct( array $capabilities ) { $this->capabilities = $capabilities; }
    public function add_cap( $capability, $grant = true ) {
        if ( ( $GLOBALS['setup_adoption_fail_role_capability'] ?? null ) === $capability ) {
            throw new RuntimeException( 'simulated role write failure' );
        }
        $this->capabilities[ $capability ] = (bool) $grant;
        $GLOBALS['setup_adoption_role_capabilities'][ $GLOBALS['setup_adoption_current_role'] ][ $capability ] = (bool) $grant;
        $GLOBALS['setup_adoption_role_writes'] = (int) ( $GLOBALS['setup_adoption_role_writes'] ?? 0 ) + 1;
    }
    public function remove_cap( $capability ) {
        unset( $this->capabilities[ $capability ], $GLOBALS['setup_adoption_role_capabilities'][ $GLOBALS['setup_adoption_current_role'] ][ $capability ] );
        $GLOBALS['setup_adoption_role_writes'] = (int) ( $GLOBALS['setup_adoption_role_writes'] ?? 0 ) + 1;
    }
}
function wp_roles() { return (object) array( 'roles' => $GLOBALS['setup_adoption_roles'] ?? array() ); }
function get_role( $slug ) {
    if ( ! array_key_exists( $slug, $GLOBALS['setup_adoption_role_capabilities'] ?? array() ) ) {
        return null;
    }
    $GLOBALS['setup_adoption_current_role'] = $slug;
    return new Setup_Adoption_Test_Role( $GLOBALS['setup_adoption_role_capabilities'][ $slug ] );
}

class WP_REST_Controller {}
class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
}
class WP_REST_Response {
    public $data;
    public $status;
    public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
}
class Free_Library_REST_API {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_namespace() { return 'free-library/v1'; }
}
class Setup_Adoption_Test_Request {
    private $payload;
    public $reads = 0;
    public function __construct( $payload ) { $this->payload = $payload; }
    public function get_json_params() { $this->reads++; return $this->payload; }
}

final class Setup_Adoption_Poison {
    public function __wakeup() {
        $GLOBALS['setup_adoption_poison_woken'] = true;
    }
}

function register_rest_route( $namespace, $route, $definitions ) {
    $GLOBALS['setup_adoption_routes'][] = array( $namespace, $route, $definitions );
}

final class Setup_Adoption_Test_WPDB {
    public $options = 'wp_options';
    public $prefix = 'wp_';
    public $last_error = '';
    public $rows = array();
    public $reads = 0;
    public $writes = 0;
    public $mode = 'normal';
    public $last_query = '';
    public $lock_held = false;
    public $lock_acquires = 0;
    public $lock_releases = 0;

    public function prepare( $query, ...$args ) { return array( 'query' => $query, 'args' => $args ); }

    public function get_var( $prepared ) {
        $this->last_error = '';
        if ( ! is_array( $prepared ) ) {
            $this->last_error = 'unexpected scalar query';
            return null;
        }
        if ( false !== strpos( $prepared['query'], 'GET_LOCK' ) ) {
            if ( 'lock_error' === $this->mode ) {
                $this->last_error = 'lock database detail must not escape';
                return null;
            }
            if ( 'lock_busy' === $this->mode || $this->lock_held ) {
                return '0';
            }
            $this->lock_held = true;
            $this->lock_acquires++;
            return '1';
        }
        if ( false !== strpos( $prepared['query'], 'RELEASE_LOCK' ) ) {
            if ( ! $this->lock_held ) {
                return '0';
            }
            $this->lock_held = false;
            $this->lock_releases++;
            return '1';
        }
        $this->last_error = 'unexpected get_var';
        return null;
    }

    public function get_row( $prepared, $output = null ) {
        $this->reads++;
        $this->last_error = '';
        if ( ARRAY_A !== $output || ! is_array( $prepared ) || false === strpos( $prepared['query'], 'SELECT option_value' ) ) {
            $this->last_error = 'unexpected select';
            return null;
        }
        if ( 'read_error' === $this->mode || ( 'visibility_read_error' === $this->mode && in_array( $prepared['args'][0], array( 'free_library_catalogue_visibility', 'free_library_access_visibility' ), true ) ) ) {
            $this->last_error = 'database detail must not escape';
            return null;
        }
        $name = $prepared['args'][0];
        return array_key_exists( $name, $this->rows ) ? array( 'option_value' => $this->rows[ $name ] ) : null;
    }

    public function query( $prepared ) {
        $this->writes++;
        $this->last_error = '';
        $this->last_query = is_array( $prepared ) ? $prepared['query'] : '';
        if ( ! is_array( $prepared ) ) {
            $this->last_error = 'unexpected query';
            return false;
        }
        $name = false !== strpos( $prepared['query'], 'INSERT' ) ? $prepared['args'][0] : $prepared['args'][1];
        $replacement = false !== strpos( $prepared['query'], 'INSERT' ) ? $prepared['args'][1] : $prepared['args'][0];
        if ( false !== strpos( $prepared['query'], 'UPDATE' ) ) {
            $expected = $prepared['args'][2];
            if ( 'visibility_write_error' === $this->mode && in_array( $prepared['args'][1], array( 'free_library_catalogue_visibility', 'free_library_access_visibility' ), true ) ) {
                $this->last_error = 'visibility write failed';
                return false;
            }
            if ( 'fail_access_visibility_write' === $this->mode && 'free_library_access_visibility' === $prepared['args'][1] ) {
                $this->last_error = 'visibility write failed';
                return false;
            }
            if ( 'fail_catalogue_visibility_write' === $this->mode && 'free_library_catalogue_visibility' === $prepared['args'][1] ) {
                $this->last_error = 'visibility write failed';
                return false;
            }
            if ( 'archive_valid_winner' === $this->mode ) {
                return 0;
            }
            if ( 'archive_malformed_winner' === $this->mode ) {
                $this->rows[ $name ] = 'not-a-journal';
                return 0;
            }
            if ( 'archive_absent_winner' === $this->mode ) {
                unset( $this->rows[ $name ] );
                return 0;
            }
            if ( 'race' === $this->mode ) {
                $this->rows[ $name ] = serialize( array( 'unexpected' => 'race' ) );
                return 0;
            }
            if ( 'cas_failed_same_plan' === $this->mode ) {
                $winner = unserialize( $replacement );
                $winner['active']['operation_id'] = 'fl_adopt_' . str_repeat( 'e', 32 );
                $this->rows[ $name ] = serialize( $winner );
                return 0;
            }
            if ( 'cas_failed_distinct_plan' === $this->mode ) {
                $this->rows[ $name ] = (string) ( $GLOBALS['setup_adoption_distinct_winner_raw'] ?? '' );
                return 0;
            }
            if ( ! array_key_exists( $name, $this->rows ) || $this->rows[ $name ] !== $expected ) {
                return 0;
            }
            $this->rows[ $name ] = $replacement;
            if ( 'noncanonical_and_apply' === $this->mode ) {
                $this->rows[ $name ] = preg_replace( '/i:([0-9]+);/', 'i:+$1;', $replacement, 1 );
                return 0;
            }
            if ( 'executor_interleave' === $this->mode && empty( $GLOBALS['setup_adoption_interleave_triggered'] ) && 'free_library_catalogue_visibility' === $name ) {
                $GLOBALS['setup_adoption_interleave_triggered'] = true;
                $journal = Free_Library_Setup_Adoption_Journal::read();
                if ( ! is_wp_error( $journal ) && null !== $journal['active'] ) {
                    $operation = array_merge( $journal['active'], array( 'journal_revision' => $journal['revision'] ) );
                    $GLOBALS['setup_adoption_interleaved_resume'] = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( $operation ) );
                    $GLOBALS['setup_adoption_interleaved_archive'] = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $operation ) );
                }
            }
            if ( 'zero_and_apply' === $this->mode ) {
                return 0;
            }
            if ( 'false_and_apply' === $this->mode ) {
                $this->last_error = 'ambiguous result';
                return false;
            }
            return 1;
        }
        if ( false !== strpos( $prepared['query'], 'INSERT' ) ) {
            if ( array_key_exists( $name, $this->rows ) ) {
                return false;
            }
            if ( 'insert_failed_same_plan' === $this->mode ) {
                $winner = unserialize( $replacement );
                $winner['active']['operation_id'] = 'fl_adopt_' . str_repeat( 'd', 32 );
                $this->rows[ $name ] = serialize( $winner );
                return false;
            }
            if ( 'insert_failed_distinct_plan' === $this->mode ) {
                $this->rows[ $name ] = (string) ( $GLOBALS['setup_adoption_distinct_winner_raw'] ?? '' );
                return false;
            }
            $this->rows[ $name ] = $replacement;
            if ( 'insert_race' === $this->mode ) {
                return false;
            }
            return 1;
        }
        if ( false !== strpos( $prepared['query'], 'DELETE' ) ) {
            $name = $prepared['args'][0];
            $expected = $prepared['args'][1];
            if ( array_key_exists( $name, $this->rows ) && $this->rows[ $name ] === $expected ) {
                unset( $this->rows[ $name ] );
                return 1;
            }
            return 0;
        }
        $this->last_error = 'unexpected mutation';
        return false;
    }
}

global $wpdb;
$wpdb = new Setup_Adoption_Test_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-capability-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-preset-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-role-capability.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-exposure-preview.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-page.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-plan-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-journal.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-visibility.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-setup-controller.php';

function setup_adoption_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}
function setup_adoption_reset() {
    global $wpdb;
    $wpdb->rows = array();
    $wpdb->reads = 0;
    $wpdb->writes = 0;
    $wpdb->mode = 'normal';
    $wpdb->last_error = '';
    $wpdb->last_query = '';
    $wpdb->lock_held = false;
    $wpdb->lock_acquires = 0;
    $wpdb->lock_releases = 0;
    $GLOBALS['setup_adoption_cache'] = array();
    $GLOBALS['setup_adoption_routes'] = array();
    $GLOBALS['setup_adoption_multisite'] = false;
    $GLOBALS['setup_adoption_logged_in'] = true;
    $GLOBALS['setup_adoption_can_manage'] = true;
    $GLOBALS['setup_adoption_actor'] = 77;
    $GLOBALS['setup_adoption_interleave_triggered'] = false;
    $GLOBALS['setup_adoption_interleaved_resume'] = null;
    $GLOBALS['setup_adoption_interleaved_archive'] = null;
    $GLOBALS['setup_adoption_pages'] = array();
    $GLOBALS['setup_adoption_meta'] = array();
    $GLOBALS['setup_adoption_next_page_id'] = 200;
    $GLOBALS['setup_adoption_fail_meta'] = false;
    $GLOBALS['setup_adoption_fail_page_update'] = false;
    $GLOBALS['setup_adoption_capabilities'] = array();
    $GLOBALS['setup_adoption_roles'] = array( 'administrator' => array( 'name' => 'Administrator' ) );
    $GLOBALS['setup_adoption_role_capabilities'] = array( 'administrator' => array( 'free_library_manage_installation' => false ) );
    $GLOBALS['setup_adoption_role_writes'] = 0;
    $GLOBALS['setup_adoption_current_role'] = null;
    $GLOBALS['setup_adoption_fail_role_capability'] = null;
}
function setup_adoption_command( $preset = 'personal_vault', $expected = 0, $choices = array() ) {
    return array(
        'command' => 'installation_adoption.preview',
        'command_version' => 1,
        'expected_setup_revision' => $expected,
        'preset_id' => $preset,
        'exposure_choices' => $choices,
    );
}
function setup_adoption_stage_command( $operation, $command_name, $action_or_token ) {
    $command = array(
        'command' => 'installation_adoption.' . $command_name,
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
    if ( 'confirm' === $command_name ) {
        $command['action'] = $action_or_token;
    } else {
        $command['confirmation_token'] = (string) $action_or_token;
    }
    ksort( $command );
    return $command;
}
function setup_adoption_prepare_page_command( $operation, $choice ) {
    return array(
        'command' => 'installation_adoption.prepare_catalogue_page',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'page_choice' => $choice,
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}
function setup_adoption_page_stage_command( $operation, $command_name, $token = null ) {
    $command = array(
        'command' => 'installation_adoption.' . $command_name,
        'command_version' => 2,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
    if ( null !== $token ) {
        $command['confirmation_token'] = $token;
    }
    ksort( $command );
    return $command;
}
function setup_adoption_archive_command( $operation ) {
    return array(
        'command' => 'installation_adoption.archive_drifted',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}

function setup_adoption_finalize_command( $operation ) {
    return array(
        'command' => 'installation_adoption.finalize',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}

function setup_adoption_abandon_command( $operation ) {
    return array(
        'command' => 'installation_adoption.abandon',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}

function setup_adoption_resume_command( $operation ) {
    return array(
        'command' => 'installation_adoption.resume_visibility',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}
function setup_adoption_resume_page_command( $operation ) {
    return array(
        'command' => 'installation_adoption.resume_catalogue_page',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
}
function setup_adoption_prepare_role_command( $operation, $assignments ) {
    return array(
        'command' => 'installation_adoption.prepare_role_capabilities',
        'command_version' => 1,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
        'role_assignments' => $assignments,
    );
}
function setup_adoption_role_action_command( $operation, $action, $token = null ) {
    $command = array(
        'command' => 'installation_adoption.' . $action,
        'command_version' => 3,
        'expected_journal_revision' => $operation['journal_revision'],
        'expected_operation_revision' => $operation['operation_revision'],
        'operation_id' => $operation['operation_id'],
        'plan_fingerprint' => $operation['plan_fingerprint'],
    );
    if ( null !== $token ) {
        $command['confirmation_token'] = $token;
    }
    ksort( $command );
    return $command;
}
function setup_adoption_resume_role_command( $operation ) {
    return setup_adoption_role_action_command( $operation, 'resume_role_capabilities' );
}

function setup_adoption_prepare_v3_role_operation( $page_choice = null, $expected_setup_revision = 0 ) {
    $preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', $expected_setup_revision ) );
    $visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $preview, 'confirm', 'apply_visibility' ) );
    $operation = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $visibility_confirmation, 'apply_visibility', $visibility_confirmation['confirmation_token'] ) );
    if ( is_array( $page_choice ) ) {
        $operation = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $operation, $page_choice ) );
    }
    return Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $operation, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
}

function setup_adoption_apply_v3_role_operation( $operation ) {
    $confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $operation, 'confirm', 'apply_role_capabilities' ) );
    return Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $confirmation, 'apply_role_capabilities', $confirmation['confirmation_token'] ) );
}

function setup_adoption_claim_pending( $status ) {
    $journal = Free_Library_Setup_Adoption_Journal::read();
    setup_adoption_assert( ! is_wp_error( $journal ) && null !== $journal['active'], 'Pending fixture must have an active operation.' );
    $operation = $journal['active'];
    $operation['apply_ready'] = false;
    $operation['confirmation_action'] = null;
    $operation['confirmation_bindings'] = null;
    $operation['confirmation_expires_at'] = null;
    $operation['confirmation_token_hash'] = null;
    $operation['status'] = $status;
    return Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $operation );
}

setup_adoption_reset();
$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-journal.php' );
$service_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-service.php' );
$bootstrap = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
setup_adoption_assert( 1 === substr_count( $bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-journal.php';" ), 'Journal bootstrap inclusion must be exact.' );
setup_adoption_assert( 1 === substr_count( $bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-plan-contract.php';" ), 'Plan contract bootstrap inclusion must be exact.' );
setup_adoption_assert( 1 === substr_count( $bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-service.php';" ), 'Service bootstrap inclusion must be exact.' );
setup_adoption_assert( 1 === substr_count( $bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-visibility.php';" ), 'Visibility executor bootstrap inclusion must be exact.' );
setup_adoption_assert( 1 === substr_count( $bootstrap, "require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-page.php';" ), 'Catalogue-page executor bootstrap inclusion must be exact.' );
foreach ( array( 'update_option(', 'add_option(', 'delete_option(', 'add_role(', 'register_rest_route(', 'wp_remote_', 'file_put_contents(' ) as $forbidden ) {
    setup_adoption_assert( false === strpos( $service_source, $forbidden ), "Adoption service must not call {$forbidden}." );
}
setup_adoption_assert( 'free_library_setup_adoption_journal' === Free_Library_Setup_Adoption_Journal::OPTION_NAME, 'Journal must own its private option name.' );
setup_adoption_assert( false !== strpos( $source, "autoload = 'no'" ) && false !== strpos( $source, 'BINARY option_value = BINARY %s' ), 'Journal CAS must be byte-exact and non-autoloaded.' );
setup_adoption_assert( false !== strpos( $service_source, 'SELECT GET_LOCK(%s, %d)' ) && false !== strpos( $service_source, 'SELECT RELEASE_LOCK(%s)' ), 'Initial execution, resume, and archive must share a connection-scoped operation mutex.' );
setup_adoption_assert( false === strpos( $source, 'maybe_unserialize' ) && false !== strpos( $source, "'allowed_classes' => false" ), 'Journal deserialization must be local, array-only, and class-disabled.' );

// Malformed persisted reason codes are refused before any string conversion.
$reason_validator = new ReflectionMethod( Free_Library_Setup_Adoption_Journal::class, 'valid_reason_codes' );
$reason_warning   = null;
set_error_handler(
    static function ( $severity, $message ) use ( &$reason_warning ) {
        $reason_warning = $message;
        return true;
    }
);
$malformed_reasons_valid = $reason_validator->invoke( null, array( 'no_changes_required', array( 'not-a-reason' ) ) );
restore_error_handler();
setup_adoption_assert( false === $malformed_reasons_valid && null === $reason_warning, 'Malformed persisted reason codes are refused without an array-to-string conversion warning.' );

$GLOBALS['setup_adoption_translation_marker'] = true;

$translated_command = Free_Library_Setup_Adoption_Service::preview( array() );
setup_adoption_assert( is_wp_error( $translated_command ) && '[translated] The setup adoption command is invalid.' === $translated_command->get_error_message(), 'Invalid-command copy must be translated exactly once.' );
setup_adoption_assert( 'free_library_setup_adoption_invalid_command' === $translated_command->get_error_code() && 400 === $translated_command->get_error_data()['status'], 'Translation must preserve command error identity and status.' );
$translated_journal = Free_Library_Setup_Adoption_Journal::update_active( -1, 0, array() );
setup_adoption_assert( is_wp_error( $translated_journal ) && '[translated] The setup adoption journal changed. Reload and try again.' === $translated_journal->get_error_message(), 'Journal error copy must be translated exactly once.' );
setup_adoption_assert( 'free_library_setup_adoption_journal_revision_conflict' === $translated_journal->get_error_code() && 409 === $translated_journal->get_error_data()['status'], 'Translation must preserve journal error identity and status.' );
unset( $GLOBALS['setup_adoption_translation_marker'] );

$empty = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $empty ) && 0 === $empty['revision'] && null === $empty['active'] && array() === $empty['summaries'], 'Absent journal must read as an empty revision-zero state without writing.' );
setup_adoption_assert( 0 === $wpdb->writes, 'Status/read paths must not write an absent journal.' );

$status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $status ) && null === $status['active_operation'] && array() === $status['terminal_summaries'], 'Empty status must expose only an empty redacted envelope.' );

$controller = new Free_Library_REST_Setup_Controller();
$controller->register_routes();
setup_adoption_assert( 24 === count( $GLOBALS['setup_adoption_routes'] ), 'Setup controller must register state, presentation, preset, exposure, page/role-candidate, status, preview, staged-adoption, catalogue-page, role preparation, drift-recovery, finalization, abandonment, and resume route families.' );
$route_shapes = array();
foreach ( $GLOBALS['setup_adoption_routes'] as $registration ) {
    foreach ( $registration[2] as $definition ) {
        $route_shapes[] = array( $registration[1], $definition['methods'], $definition['callback'][1], $definition['permission_callback'][1] );
    }
}
setup_adoption_assert(
	array(
		array( '/setup/state', 'GET', 'get_state', 'permissions_check' ),
		array( '/setup/state', 'PUT', 'replace_state', 'permissions_check' ),
		array( '/setup/presentation', 'GET', 'get_presentation', 'permissions_check' ),
		array( '/setup/presentation', 'PUT', 'replace_presentation', 'permissions_check' ),
		array( '/setup/presets', 'GET', 'get_presets', 'permissions_check' ),
        array( '/setup/exposure-preview', 'POST', 'preview_exposure', 'permissions_check' ),
        array( '/setup/catalogue-page-candidates', 'GET', 'get_catalogue_page_candidates', 'permissions_check' ),
        array( '/setup/role-capability-candidates', 'GET', 'get_role_capability_candidates', 'permissions_check' ),
        array( '/setup/adoption', 'GET', 'get_adoption_status', 'permissions_check' ),
        array( '/setup/adoption/preview', 'POST', 'preview_adoption', 'permissions_check' ),
        array( '/setup/adoption/confirm', 'POST', 'confirm_adoption', 'permissions_check' ),
        array( '/setup/adoption/apply-visibility', 'POST', 'apply_adoption_visibility', 'permissions_check' ),
        array( '/setup/adoption/rollback-visibility', 'POST', 'rollback_adoption_visibility', 'permissions_check' ),
        array( '/setup/adoption/prepare-catalogue-page', 'POST', 'prepare_adoption_catalogue_page', 'permissions_check' ),
        array( '/setup/adoption/prepare-role-capabilities', 'POST', 'prepare_adoption_role_capabilities', 'permissions_check' ),
        array( '/setup/adoption/apply-role-capabilities', 'POST', 'apply_adoption_role_capabilities', 'permissions_check' ),
        array( '/setup/adoption/rollback-role-capabilities', 'POST', 'rollback_adoption_role_capabilities', 'permissions_check' ),
        array( '/setup/adoption/apply-catalogue-page', 'POST', 'apply_adoption_catalogue_page', 'permissions_check' ),
        array( '/setup/adoption/rollback-catalogue-page', 'POST', 'rollback_adoption_catalogue_page', 'permissions_check' ),
        array( '/setup/adoption/archive-drifted', 'POST', 'archive_drifted_adoption', 'permissions_check' ),
        array( '/setup/adoption/finalize', 'POST', 'finalize_adoption', 'permissions_check' ),
        array( '/setup/adoption/abandon', 'POST', 'abandon_adoption', 'permissions_check' ),
        array( '/setup/adoption/resume-visibility', 'POST', 'resume_adoption_visibility', 'permissions_check' ),
        array( '/setup/adoption/resume-catalogue-page', 'POST', 'resume_adoption_catalogue_page', 'permissions_check' ),
        array( '/setup/adoption/resume-role-capabilities', 'POST', 'resume_adoption_role_capabilities', 'permissions_check' ),
        array( '/setup/run', 'GET', 'get_run', 'permissions_check' ),
        array( '/setup/run', 'POST', 'run_setup', 'permissions_check' ),
    ) === $route_shapes,
    'Setup route order and protected handlers must remain exact, including drift recovery and resume.'
);

setup_adoption_reset();
$GLOBALS['setup_adoption_can_manage'] = false;
$denied_request = new Setup_Adoption_Test_Request( setup_adoption_command() );
$denied = $controller->preview_adoption( $denied_request );
setup_adoption_assert( is_wp_error( $denied ) && 403 === $denied->get_error_data()['status'] && 0 === $denied_request->reads && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Permission must precede preview body, setup state, and journal access.' );
$denied_status = $controller->get_adoption_status();
setup_adoption_assert( is_wp_error( $denied_status ) && 403 === $denied_status->get_error_data()['status'] && 0 === $wpdb->reads, 'Permission must precede status journal access.' );
$denied_archive_request = new Setup_Adoption_Test_Request( array( 'unexpected' => 'secret' ) );
$denied_archive = $controller->archive_drifted_adoption( $denied_archive_request );
setup_adoption_assert( is_wp_error( $denied_archive ) && 403 === $denied_archive->get_error_data()['status'] && 0 === $denied_archive_request->reads && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Permission must precede drift-recovery body, setup state, and journal access.' );
$denied_finalize_request = new Setup_Adoption_Test_Request( array( 'unexpected' => 'secret' ) );
$denied_finalize = $controller->finalize_adoption( $denied_finalize_request );
setup_adoption_assert( is_wp_error( $denied_finalize ) && 403 === $denied_finalize->get_error_data()['status'] && 0 === $denied_finalize_request->reads && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Permission must precede finalization body, setup state, and journal access.' );
$denied_resume_request = new Setup_Adoption_Test_Request( array( 'unexpected' => 'secret' ) );
$denied_resume = $controller->resume_adoption_visibility( $denied_resume_request );
setup_adoption_assert( is_wp_error( $denied_resume ) && 403 === $denied_resume->get_error_data()['status'] && 0 === $denied_resume_request->reads && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Permission must precede resume body, setup state, and journal access.' );

setup_adoption_reset();
$invalids = array(
    array( 'command' => 'installation_adoption.preview', 'command_version' => 1, 'expected_setup_revision' => -1, 'preset_id' => 'personal_vault', 'exposure_choices' => array() ),
    array( 'command' => 'installation_adoption.preview', 'command_version' => 1, 'expected_setup_revision' => PHP_INT_MAX, 'preset_id' => 'personal_vault', 'exposure_choices' => array() ),
    array( 'command' => 'installation_adoption.preview', 'command_version' => 1, 'expected_setup_revision' => 0, 'preset_id' => 'not-allowed', 'exposure_choices' => array() ),
    array( 'command' => 'installation_adoption.preview', 'command_version' => 1, 'expected_setup_revision' => 0, 'preset_id' => 'private_circle', 'exposure_choices' => array( 'secret' => 'do-not-echo' ) ),
);
foreach ( $invalids as $invalid_command ) {
    $invalid = Free_Library_Setup_Adoption_Service::preview( $invalid_command );
    setup_adoption_assert( is_wp_error( $invalid ) && 'free_library_setup_adoption_invalid_command' === $invalid->get_error_code() && 0 === $wpdb->writes, 'Invalid or overflow adoption input must fail before journal persistence.' );
}

$preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization' ) );
setup_adoption_assert( ! is_wp_error( $preview ) && 'previewed' === $preview['status'] && false === $preview['apply_ready'] && array( 'installation_identity' ) === array_column( $preview['steps'], 'step_id' ), 'Organisational preserve-current preview must retain an identity step when the current installation is legacy.' );
setup_adoption_assert( array() === $preview['reason_codes'], 'A non-IARF current installation must not claim a zero-step preserve-current result.' );
setup_adoption_assert( 'not_issued_preview_only' === $preview['confirmation_posture'], 'Preview must not issue a reusable confirmation token.' );
setup_adoption_assert( 1 === $wpdb->writes && 3 === count( $GLOBALS['setup_adoption_cache'] ), 'A successful preview must write only the journal and invalidate all option caches.' );
setup_adoption_assert( false !== strpos( $wpdb->last_query, 'autoload' ) && false !== strpos( $source, "'no'" ), 'Journal insertion must explicitly set autoload=no.' );
$raw_journal = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $raw_journal ) && 77 === $raw_journal['active']['actor_user_id'] && null === $raw_journal['active']['confirmation_token_hash'], 'Journal may retain actor attribution but must retain no confirmation secret for preview.' );
setup_adoption_assert( array( 'setup', 'visibility' ) === array_keys( $raw_journal['active']['preconditions'] ) && array( 'compatibility_profile', 'identity_kind', 'revision', 'setup_status' ) === array_keys( $raw_journal['active']['preconditions']['setup'] ), 'Journal must persist only the allowlisted setup precondition fields.' );
setup_adoption_assert( false === strpos( wp_json_encode( $raw_journal['active']['preconditions'] ), 'identity-name' ) && false === strpos( wp_json_encode( $raw_journal['active']['preconditions'] ), 'configuration_source' ), 'Private preconditions must exclude identity names and configuration source.' );

$writes_before_retry = $wpdb->writes;
$retry = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization' ) );
setup_adoption_assert( ! is_wp_error( $retry ) && $retry['operation_id'] === $preview['operation_id'] && $writes_before_retry === $wpdb->writes, 'Exact preview retry must be idempotent and must not create a duplicate operation.' );

$busy = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( is_wp_error( $busy ) && 'free_library_setup_adoption_operation_busy' === $busy->get_error_code() && 409 === $busy->get_error_data()['status'] && $writes_before_retry === $wpdb->writes, 'A conflicting active plan must fail with a finite conflict and no write.' );

$redacted_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $redacted_status ) && $redacted_status['active_operation']['operation_id'] === $preview['operation_id'], 'Status must return the active operation through the same redacted contract.' );
setup_adoption_assert( false === strpos( wp_json_encode( $redacted_status ), 'actor_user_id' ) && false === strpos( wp_json_encode( $redacted_status ), 'confirmation_token_hash' ) && false === strpos( wp_json_encode( $redacted_status ), 'created_at' ), 'Status must not leak actor IDs, token hashes, or timestamps.' );

$stale = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 1 ) );
setup_adoption_assert( is_wp_error( $stale ) && 'free_library_setup_adoption_setup_revision_conflict' === $stale->get_error_code() && $wpdb->writes === $writes_before_retry, 'A stale setup revision must fail before journal mutation.' );

// A failed mutation can still have a coherent winner.  Same-plan winners are
// returned idempotently; a distinct active winner remains a finite conflict.
setup_adoption_reset();
$wpdb->mode = 'insert_failed_same_plan';
$insert_same = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $insert_same ) && 'fl_adopt_' . str_repeat( 'd', 32 ) === $insert_same['operation_id'], 'A failed absent-row insert must recover an identical winner.' );

setup_adoption_reset();
$insert_distinct_winner = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_publisher' ) );
$GLOBALS['setup_adoption_distinct_winner_raw'] = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
setup_adoption_reset();
$wpdb->mode = 'insert_failed_distinct_plan';
$insert_distinct = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $insert_distinct_winner ) && is_wp_error( $insert_distinct ) && 'free_library_setup_adoption_operation_busy' === $insert_distinct->get_error_code(), 'A failed absent-row insert with a distinct winner must remain a conflict.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( Free_Library_Setup_Adoption_Journal::empty_state() );
$wpdb->mode = 'cas_failed_same_plan';
$cas_same = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $cas_same ) && 'fl_adopt_' . str_repeat( 'e', 32 ) === $cas_same['operation_id'], 'A failed CAS must recover an identical winner.' );

setup_adoption_reset();
$cas_distinct_winner = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_publisher' ) );
$GLOBALS['setup_adoption_distinct_winner_raw'] = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( Free_Library_Setup_Adoption_Journal::empty_state() );
$wpdb->mode = 'cas_failed_distinct_plan';
$cas_distinct = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $cas_distinct_winner ) && is_wp_error( $cas_distinct ) && 'free_library_setup_adoption_operation_busy' === $cas_distinct->get_error_code(), 'A failed CAS with a distinct winner must remain a conflict.' );

// A current configured organisation is the only reachable zero-step
// preserve-current target.  The plan contract must distinguish it from the
// legacy case above without reading identity names or slugs.
setup_adoption_reset();
$wpdb->rows['free_library_installation_context'] = serialize( array( 'schema_version' => 1, 'revision' => 4, 'setup_status' => 'configured', 'compatibility_profile' => 'iarf', 'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ) ) );
$matching_iarf = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
setup_adoption_assert( ! is_wp_error( $matching_iarf ) && array() === $matching_iarf['steps'] && array( 'iarf_preserve_current', 'no_changes_required' ) === $matching_iarf['reason_codes'], 'Configured organisation preserve-current must be the reachable zero-step plan.' );

// Identity names and configuration-source details are not part of the
// allowlisted setup precondition fingerprint.
setup_adoption_reset();
$wpdb->rows['free_library_installation_context'] = serialize( array( 'schema_version' => 1, 'revision' => 4, 'setup_status' => 'configured', 'compatibility_profile' => 'neutral', 'identity' => array( 'kind' => 'personal', 'name' => 'identity-name-a', 'slug' => 'identity-a' ) ) );
$named_a = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 4 ) );
$named_a_raw = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $named_a ) && ! is_wp_error( $named_a_raw ), 'A configured named installation must produce a preview.' );
setup_adoption_reset();
$wpdb->rows['free_library_installation_context'] = serialize( array( 'schema_version' => 1, 'revision' => 4, 'setup_status' => 'configured', 'compatibility_profile' => 'neutral', 'identity' => array( 'kind' => 'personal', 'name' => 'identity-name-b', 'slug' => 'identity-b' ) ) );
$named_b = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 4 ) );
setup_adoption_assert( ! is_wp_error( $named_b ) && $named_a['before_fingerprint'] === $named_b['before_fingerprint'] && $named_a['plan_fingerprint'] === $named_b['plan_fingerprint'], 'Changing only identity name and slug must not change adoption fingerprints.' );

// Choice-required targets are retained privately for later apply, but never
// included in the redacted status DTO.  Changing current visibility preconditions
// makes an otherwise identical retry a conflict rather than a duplicate.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'members_only';
$choice = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'private_circle', 0, array( 'catalogue_visibility' => 'members_only', 'access_visibility' => 'public' ) ) );
$choice_raw = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $choice ) && ! is_wp_error( $choice_raw ) && array( 'kind' => 'explicit_choice', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'public' ) === $choice_raw['active']['target']['exposure_target'], 'Choice target must be persisted privately with exact allowlisted values.' );
$choice_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( false === strpos( wp_json_encode( $choice_status ), 'explicit_choice' ) && false === strpos( wp_json_encode( $choice_status ), 'members_only' ), 'Choice target and visibility values must remain redacted from status.' );
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$drifted_retry = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'private_circle', 0, array( 'catalogue_visibility' => 'members_only', 'access_visibility' => 'public' ) ) );
setup_adoption_assert( is_wp_error( $drifted_retry ) && 'free_library_setup_adoption_operation_busy' === $drifted_retry->get_error_code(), 'Visibility precondition drift must prevent idempotent retry.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'invalid-visibility';
$invalid_visibility = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command() );
setup_adoption_assert( is_wp_error( $invalid_visibility ) && 'free_library_setup_adoption_unavailable' === $invalid_visibility->get_error_code() && 0 === $wpdb->writes, 'Present malformed visibility options must fail closed without journal mutation.' );
setup_adoption_reset();
$wpdb->mode = 'visibility_read_error';
$visibility_db_error = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command() );
setup_adoption_assert( is_wp_error( $visibility_db_error ) && 'free_library_setup_adoption_unavailable' === $visibility_db_error->get_error_code() && 0 === $wpdb->writes, 'Visibility database read uncertainty must fail closed without journal mutation.' );

setup_adoption_reset();
$GLOBALS['setup_adoption_actor'] = 0;
$missing_actor = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command() );
setup_adoption_assert( is_wp_error( $missing_actor ) && 'free_library_setup_adoption_auth_context_unavailable' === $missing_actor->get_error_code() && 0 === $wpdb->writes, 'A nonpositive actor must fail before journal mutation.' );

// Persisted journal bounds and list/order semantics are fail-closed.  Exactly
// twenty valid terminal summaries remain readable and redacted.
setup_adoption_reset();
$summary_fixture = static function ( $revision ) {
    $fingerprint = str_repeat( dechex( $revision % 16 ), 64 );
    return array(
        'before_fingerprint' => $fingerprint,
        'operation_id' => 'fl_adopt_' . str_pad( dechex( $revision ), 32, '0', STR_PAD_LEFT ),
        'operation_revision' => $revision,
        'plan_fingerprint' => $fingerprint,
        'preset_id' => 'personal_vault',
        'reason_codes' => array(),
        'status' => 'verified',
        'target_fingerprint' => $fingerprint,
    );
};
$twenty_summaries = array();
for ( $summary_index = 1; $summary_index <= 20; $summary_index++ ) {
    $twenty_summaries[] = $summary_fixture( $summary_index );
}
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( array( 'schema_version' => 1, 'revision' => 20, 'active' => null, 'summaries' => $twenty_summaries ) );
$twenty_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $twenty_status ) && 20 === count( $twenty_status['terminal_summaries'] ) && false === strpos( wp_json_encode( $twenty_status ), 'actor_user_id' ), 'Exactly twenty ordered terminal summaries must remain readable and redacted.' );
$twenty_summaries[] = $summary_fixture( 21 );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( array( 'schema_version' => 1, 'revision' => 21, 'active' => null, 'summaries' => $twenty_summaries ) );
$overflow_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $overflow_status ) && 'free_library_setup_adoption_unavailable' === $overflow_status->get_error_code(), 'More than twenty terminal summaries must fail closed.' );

// A valid-shaped persisted operation with a secret-looking preset must not be
// echoed; the journal decoder rejects it before the status DTO is built.
setup_adoption_reset();
$tampered_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$tampered_journal = Free_Library_Setup_Adoption_Journal::read();
$tampered_journal['active']['preset_id'] = 'secret_preset';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $tampered_journal );
$tampered_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $tampered_status ) && false === strpos( wp_json_encode( $tampered_status ), 'secret_preset' ), 'Persisted unknown preset identifiers must fail closed without echo.' );

// Duplicate and out-of-order planned steps are malformed persisted state.
setup_adoption_reset();
$steps_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$steps_journal = Free_Library_Setup_Adoption_Journal::read();
$steps_journal['active']['steps'][1]['step_id'] = $steps_journal['active']['steps'][0]['step_id'];
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $steps_journal );
$steps_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $steps_status ) && 'free_library_setup_adoption_unavailable' === $steps_status->get_error_code(), 'Duplicate or out-of-order planned steps must fail closed.' );

// Enum-valid but semantically inconsistent target/steps and each fingerprint
// must be rejected by the shared plan contract rather than echoed by status.
setup_adoption_reset();
$semantic_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$semantic_journal = Free_Library_Setup_Adoption_Journal::read();
$semantic_journal['active']['target']['exposure_target']['catalogue_visibility'] = 'public';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $semantic_journal );
$semantic_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $semantic_preview ) && is_wp_error( $semantic_status ), 'A finite but preset-inconsistent target must fail closed.' );

foreach ( array( 'before_fingerprint', 'target_fingerprint', 'plan_fingerprint' ) as $fingerprint_field ) {
    setup_adoption_reset();
    $fingerprint_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
    $fingerprint_journal = Free_Library_Setup_Adoption_Journal::read();
    $fingerprint_journal['active'][ $fingerprint_field ] = str_repeat( 'f', 64 );
    $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $fingerprint_journal );
    $fingerprint_status = Free_Library_Setup_Adoption_Service::status();
    setup_adoption_assert( ! is_wp_error( $fingerprint_preview ) && is_wp_error( $fingerprint_status ), "Tampered {$fingerprint_field} must fail closed." );
}

setup_adoption_reset();
$expected_revision_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$expected_revision_journal = Free_Library_Setup_Adoption_Journal::read();
$expected_revision_journal['active']['expected_setup_revision'] = 1;
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $expected_revision_journal );
setup_adoption_assert( ! is_wp_error( $expected_revision_preview ) && is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'Expected setup revision must remain bound to the canonical setup precondition.' );

setup_adoption_reset();
$reordered_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$reordered_journal = Free_Library_Setup_Adoption_Journal::read();
$reordered_journal['active']['steps'] = array_reverse( $reordered_journal['active']['steps'] );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $reordered_journal );
$reordered_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $reordered_preview ) && is_wp_error( $reordered_status ), 'Reordered planned steps must fail closed.' );

// Lifecycle fields are strict: active and terminal status vocabularies are
// disjoint, timestamps are canonical UTC seconds, and revisions cannot point
// beyond the journal revision.
setup_adoption_reset();
$lifecycle_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$lifecycle_journal = Free_Library_Setup_Adoption_Journal::read();
$lifecycle_journal['active']['status'] = 'verified';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $lifecycle_journal );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'A terminal status is not valid for an active operation.' );

setup_adoption_reset();
$timestamp_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$timestamp_journal = Free_Library_Setup_Adoption_Journal::read();
$timestamp_journal['active']['created_at'] = '2026-08-22T12:00:00+00:00';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $timestamp_journal );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'Noncanonical timestamps must fail closed.' );

setup_adoption_reset();
$ordering_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$ordering_journal = Free_Library_Setup_Adoption_Journal::read();
$ordering_journal['active']['updated_at'] = '2026-08-21T12:00:00Z';
$ordering_journal['active']['created_at'] = '2026-08-22T12:00:00Z';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $ordering_journal );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'Updated timestamps before creation must fail closed.' );

setup_adoption_reset();
$revision_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$revision_journal = Free_Library_Setup_Adoption_Journal::read();
$revision_journal['revision'] = 0;
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $revision_journal );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'An active operation beyond the journal revision must fail closed.' );

setup_adoption_reset();
$summary_status_fixture = array( 'schema_version' => 1, 'revision' => 1, 'active' => null, 'summaries' => array( array( 'before_fingerprint' => str_repeat( 'a', 64 ), 'operation_id' => 'fl_adopt_' . str_repeat( '1', 32 ), 'operation_revision' => 2, 'plan_fingerprint' => str_repeat( 'b', 64 ), 'preset_id' => 'personal_vault', 'reason_codes' => array(), 'status' => 'previewed', 'target_fingerprint' => str_repeat( 'c', 64 ) ) ) );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $summary_status_fixture );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'Terminal summaries require terminal statuses and revisions within the journal.' );

setup_adoption_reset();
$older_active_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$older_active_journal = Free_Library_Setup_Adoption_Journal::read();
$older_active_journal['revision'] = 2;
$older_active_journal['summaries'] = array( $summary_fixture( 2 ) );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $older_active_journal );
setup_adoption_assert( ! is_wp_error( $older_active_preview ) && is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'An active operation must be newer than every retained terminal summary.' );

setup_adoption_reset();
$poison_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$poison_journal = Free_Library_Setup_Adoption_Journal::read();
$GLOBALS['setup_adoption_poison_woken'] = false;
$poison_journal['active']['verification']['poison'] = new Setup_Adoption_Poison();
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $poison_journal );
$poison_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $poison_preview ) && is_wp_error( $poison_status ) && false === $GLOBALS['setup_adoption_poison_woken'], 'Object-shaped journal poison must be rejected without invoking wakeup.' );

setup_adoption_reset();
$GLOBALS['setup_adoption_multisite'] = true;
$multisite = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command() );
setup_adoption_assert( is_wp_error( $multisite ) && 'free_library_setup_adoption_multisite_unsupported' === $multisite->get_error_code() && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Multisite must fail closed before setup or journal access.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = '';
$malformed = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $malformed ) && 'free_library_setup_adoption_unavailable' === $malformed->get_error_code() && false === strpos( $malformed->get_error_message(), 'database detail' ), 'Empty journal rows must fail closed without raw error leakage.' );

setup_adoption_reset();
$wpdb->mode = 'read_error';
$db_failure = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $db_failure ) && 'free_library_setup_adoption_unavailable' === $db_failure->get_error_code() && false === strpos( $db_failure->get_error_message(), 'database detail' ), 'Database failures must return a generic adoption error.' );

// A library for one person also switches comments off, and takes that back with the rest.
foreach ( array( 'personal_vault' => true, 'private_circle' => false ) as $comments_preset => $comments_set ) {
	setup_adoption_reset();
	$wpdb->rows['free_library_catalogue_visibility'] = 'public';
	$wpdb->rows['free_library_access_visibility'] = 'public';
	$comments_exposure = 'private_circle' === $comments_preset ? array( 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only' ) : array();
	$comments_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( $comments_preset, 0, $comments_exposure ) );
	setup_adoption_assert( ! is_wp_error( $comments_preview ), $comments_preset . ': ' . ( is_wp_error( $comments_preview ) ? $comments_preview->get_error_code() : '' ) );
	$comments_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $comments_preview, 'confirm', 'apply_visibility' ) );
	$comments_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $comments_confirm, 'apply_visibility', $comments_confirm['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $comments_apply ) && ( $comments_set ? 'off' : null ) === ( $wpdb->rows['free_library_comments'] ?? null ), 'Only a library for one person sets comments off.' );
	$comments_undo = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $comments_apply, 'confirm', 'rollback_visibility' ) );
	$comments_undone = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $comments_undo, 'rollback_visibility', $comments_undo['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $comments_undone ) && ! isset( $wpdb->rows['free_library_comments'] ), 'Undoing restores the absent comments setting.' );
}

// "For me and people I let in" switches invitations on where the site can have them,
// takes that back with the rest, and leaves every other preset alone.
if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	/** Invitations that can exist; the real rules have their own test. */
	class Free_Library_Invitations {
		public static function available(): bool {
			return true;
		}
	}
}
foreach ( array( 'private_circle' => '1', 'personal_vault' => null ) as $invitation_preset => $invitations_set ) {
	setup_adoption_reset();
	$wpdb->rows['free_library_catalogue_visibility'] = 'public';
	$wpdb->rows['free_library_access_visibility'] = 'public';
	$invitation_exposure = 'private_circle' === $invitation_preset ? array( 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only' ) : array();
	$invitation_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( $invitation_preset, 0, $invitation_exposure ) );
	setup_adoption_assert( ! is_wp_error( $invitation_preview ), $invitation_preset . ': ' . ( is_wp_error( $invitation_preview ) ? $invitation_preview->get_error_code() : '' ) );
	$invitation_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $invitation_preview, 'confirm', 'apply_visibility' ) );
	$invitation_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $invitation_confirm, 'apply_visibility', $invitation_confirm['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $invitation_apply ) && $invitations_set === ( $wpdb->rows['free_library_invitations_enabled'] ?? null ), 'Only a library for people let in switches invitations on.' );
	$invitation_undo = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $invitation_apply, 'confirm', 'rollback_visibility' ) );
	$invitation_undone = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $invitation_undo, 'rollback_visibility', $invitation_undo['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $invitation_undone ) && ! isset( $wpdb->rows['free_library_invitations_enabled'] ), 'Undoing restores the absent invitations setting.' );
}

// A family switches on invitations and books of one's own, records both, and
// undoing puts books of one's own back as it was, absent or off.
foreach ( array( 'absent' => null, 'off' => 'off' ) as $own_works_case => $own_works_before ) {
	setup_adoption_reset();
	$wpdb->rows['free_library_catalogue_visibility'] = 'public';
	$wpdb->rows['free_library_access_visibility'] = 'public';
	if ( null !== $own_works_before ) {
		$wpdb->rows['free_library_own_works'] = $own_works_before;
	}
	$family_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'family_library' ) );
	setup_adoption_assert( ! is_wp_error( $family_preview ), 'A family preview succeeds with books of one\'s own ' . $own_works_case . '.' );
	$family_journal = Free_Library_Setup_Adoption_Journal::read();
	setup_adoption_assert( ! is_wp_error( $family_journal ) && null !== $family_journal['active'] && ! empty( $family_journal['active']['preconditions'] ), 'The family operation is recorded.' );
	$family_operation = $family_journal['active'];
	setup_adoption_assert( 'explicit_default' === $family_operation['target']['exposure_target']['kind'] && 'members_only' === $family_operation['target']['exposure_target']['catalogue_visibility'] && 'members_only' === $family_operation['target']['exposure_target']['access_visibility'], 'The family operation records fixed members-only exposure.' );
	setup_adoption_assert( '1' === $family_operation['target']['exposure_target']['invitations'] && 'on' === $family_operation['target']['exposure_target']['own_works'], 'The family operation records invitations and books of one\'s own as its targets.' );
	setup_adoption_assert( array( 'exists' => null !== $own_works_before, 'value' => $own_works_before ) === $family_operation['preconditions']['visibility']['own_works'] && array( 'exists' => false, 'value' => null ) === $family_operation['preconditions']['visibility']['invitations'], 'The family operation records whether each option was absent.' );
	$family_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $family_preview, 'confirm', 'apply_visibility' ) );
	$family_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $family_confirm, 'apply_visibility', $family_confirm['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $family_apply ) && 'on' === $wpdb->rows['free_library_own_works'] && '1' === $wpdb->rows['free_library_invitations_enabled'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'A family sets books of one\'s own, invitations and members-only exposure.' );
	setup_adoption_assert( ! isset( $wpdb->rows['free_library_comments'] ), 'A family does not switch comments off.' );
	$family_undo = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $family_apply, 'confirm', 'rollback_visibility' ) );
	$family_undone = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $family_undo, 'rollback_visibility', $family_undo['confirmation_token'] ) );
	setup_adoption_assert( ! is_wp_error( $family_undone ), 'Undoing a family succeeds.' );
	setup_adoption_assert( null === $own_works_before ? ! isset( $wpdb->rows['free_library_own_works'] ) : 'off' === $wpdb->rows['free_library_own_works'], 'Undoing restores books of one\'s own as absent or off.' );
	setup_adoption_assert( ! isset( $wpdb->rows['free_library_invitations_enabled'] ) && 'public' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'Undoing restores the rest of the family settings.' );
}

// An operation recorded before books of one's own existed carries no such key and stays valid.
setup_adoption_reset();
$no_own_works_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'private_circle', 0, array( 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only' ) ) );
$no_own_works_journal = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $no_own_works_preview ) && ! is_wp_error( $no_own_works_journal ) && null !== $no_own_works_journal['active'], 'A preview without the books-of-one\'s-own key is recorded and reads back.' );
setup_adoption_assert( ! array_key_exists( 'own_works', $no_own_works_journal['active']['preconditions']['visibility'] ) && ! array_key_exists( 'own_works', $no_own_works_journal['active']['target']['exposure_target'] ) && ! is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'An operation without the books-of-one\'s-own key stays valid.' );
setup_adoption_reset();
$wpdb->rows['free_library_own_works'] = 'yes';
$malformed_own_works = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'family_library' ) );
setup_adoption_assert( is_wp_error( $malformed_own_works ) && 'free_library_setup_adoption_unavailable' === $malformed_own_works->get_error_code() && 0 === $wpdb->writes, 'An unknown stored books-of-one\'s-own value fails closed.' );

// The visibility stage keeps immutable plan reasons separate from execution
// outcomes.  A no-op apply therefore remains a valid journal transition and
// status exposes the verified/no-change result through verification.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$wpdb->rows['free_library_access_visibility'] = 'members_only';
$wpdb->rows['free_library_comments'] = 'off';
$noop_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$noop_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noop_preview, 'confirm', 'apply_visibility' ) );
$noop_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $noop_confirm, 'apply_visibility', $noop_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $noop_apply ) && 'awaiting_next_step' === $noop_apply['status'] && array() === $noop_apply['reason_codes'] && array( 'no_changes_required' ) === $noop_apply['verification']['reason_codes'] && 'verified' === $noop_apply['verification']['status'] && 'available' === $noop_apply['rollback']['status'], 'A no-op apply must preserve plan reasons and record a readable verified/no-change execution outcome.' );
setup_adoption_assert( 'verified' === $noop_apply['steps'][1]['status'] && array() === $noop_apply['steps'][1]['reason_codes'], 'Execution outcomes must not overwrite immutable visibility step reason codes.' );
$noop_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $noop_status ) && 'awaiting_next_step' === $noop_status['active_operation']['status'] && array( 'no_changes_required' ) === $noop_status['active_operation']['verification']['reason_codes'], 'A no-op apply must remain readable through status.' );
$noop_replay = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $noop_confirm, 'apply_visibility', $noop_confirm['confirmation_token'] ) );
setup_adoption_assert( is_wp_error( $noop_replay ) && 409 === $noop_replay->get_error_data()['status'], 'A consumed apply confirmation must not be replayable.' );
$noop_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noop_apply, 'confirm', 'rollback_visibility' ) );
$noop_rollback = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $noop_rollback_confirm, 'rollback_visibility', $noop_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $noop_rollback ) && 'rolled_back' === $noop_rollback['rollback']['status'] && array( 'no_changes_required' ) === $noop_rollback['verification']['reason_codes'], 'A no-op rollback must retain a valid terminal rollback outcome.' );

// Rollback is not a pre-apply action, even when the outside setting has
// changed.  The lifecycle boundary rejects it before issuing a token.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$pre_apply_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$pre_apply_rollback = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $pre_apply_preview, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( is_wp_error( $pre_apply_rollback ) && 409 === $pre_apply_rollback->get_error_data()['status'], 'Pre-apply rollback must fail closed after an outside settings change.' );

// A changing apply can be safely rolled back only while both options remain
// exactly at the recorded target.  A race after confirmation is a conflict,
// and restoring the target permits the same unconsumed token to finish.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$apply_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$apply_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $apply_preview, 'confirm', 'apply_visibility' ) );
$apply_result = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $apply_confirm, 'apply_visibility', $apply_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $apply_result ) && 'verified' === $apply_result['verification']['status'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'A confirmed visibility apply must write and verify both target options.' );
$rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $apply_result, 'confirm', 'rollback_visibility' ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$rollback_drift = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $rollback_confirm, 'rollback_visibility', $rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( is_wp_error( $rollback_drift ) && 'free_library_setup_adoption_rollback_drifted' === $rollback_drift->get_error_code() && 409 === $rollback_drift->get_error_data()['status'], 'Rollback after an external target drift must fail closed.' );
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$rollback_result = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $rollback_confirm, 'rollback_visibility', $rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $rollback_result ) && 'rolled_back' === $rollback_result['rollback']['status'] && 'public' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'A verified apply must be safely reversible after an exact-target readback.' );

// The initial consume/executor/finalization critical section excludes both a
// fresh-revision resume and terminal archive.  The forced interleave occurs
// after the first option write, when the durable status is already applying.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$interleaved_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$interleaved_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $interleaved_preview, 'confirm', 'apply_visibility' ) );
$wpdb->mode = 'executor_interleave';
$interleaved_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $interleaved_confirm, 'apply_visibility', $interleaved_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $interleaved_apply ) && 'verified' === $interleaved_apply['verification']['status'] && is_wp_error( $GLOBALS['setup_adoption_interleaved_resume'] ) && 'free_library_setup_adoption_operation_busy' === $GLOBALS['setup_adoption_interleaved_resume']->get_error_code() && is_wp_error( $GLOBALS['setup_adoption_interleaved_archive'] ) && 'free_library_setup_adoption_operation_busy' === $GLOBALS['setup_adoption_interleaved_archive']->get_error_code(), 'A live initial executor must exclude a fresh-revision resume and archive throughout option mutation.' );
setup_adoption_assert( 1 === $wpdb->lock_acquires && 1 === $wpdb->lock_releases && false === $wpdb->lock_held, 'The initial executor must acquire and release exactly one operation lock.' );

// A busy lock is decided before journal or visibility reads and does not
// consume the valid one-time confirmation.  The same exact command may run
// after the live executor releases its lock.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$busy_lock_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$busy_lock_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $busy_lock_preview, 'confirm', 'apply_visibility' ) );
$busy_lock_command = setup_adoption_stage_command( $busy_lock_confirm, 'apply_visibility', $busy_lock_confirm['confirmation_token'] );
$busy_lock_reads = $wpdb->reads;
$busy_lock_writes = $wpdb->writes;
$wpdb->mode = 'lock_busy';
$busy_lock = Free_Library_Setup_Adoption_Service::apply_visibility( $busy_lock_command );
setup_adoption_assert( is_wp_error( $busy_lock ) && 'free_library_setup_adoption_operation_busy' === $busy_lock->get_error_code() && $busy_lock_reads === $wpdb->reads && $busy_lock_writes === $wpdb->writes, 'A busy operation lock must fail before authoritative reads or journal consumption.' );
$wpdb->mode = 'normal';
$busy_lock_retry = Free_Library_Setup_Adoption_Service::apply_visibility( $busy_lock_command );
setup_adoption_assert( ! is_wp_error( $busy_lock_retry ) && 'verified' === $busy_lock_retry['verification']['status'], 'An unconsumed confirmation must remain usable after the live operation lock clears.' );

setup_adoption_reset();
$absent_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$absent_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $absent_preview, 'confirm', 'apply_visibility' ) );
$absent_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $absent_confirm, 'apply_visibility', $absent_confirm['confirmation_token'] ) );
$absent_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $absent_apply, 'confirm', 'rollback_visibility' ) );
$absent_rollback = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $absent_rollback_confirm, 'rollback_visibility', $absent_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $absent_rollback ) && ! array_key_exists( 'free_library_catalogue_visibility', $wpdb->rows ) && ! array_key_exists( 'free_library_access_visibility', $wpdb->rows ), 'Absent visibility preimages must remain absent after rollback.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$failed_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$failed_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $failed_preview, 'confirm', 'apply_visibility' ) );
$wpdb->mode = 'visibility_write_error';
$failed_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $failed_confirm, 'apply_visibility', $failed_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $failed_apply ) && 'applying' === $failed_apply['status'] && 'failed' === $failed_apply['verification']['status'] && array() === $failed_apply['reason_codes'] && ! is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'Executor failures must preserve the durable applying checkpoint with separate execution reasons.' );

// Invalid prospective active state is rejected before the byte-exact CAS, so
// a programming error cannot create a journal that the reader would reject.
setup_adoption_reset();
$prospective_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$prospective_before = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$prospective_writes_before = $wpdb->writes;
$prospective_journal = Free_Library_Setup_Adoption_Journal::read();
$prospective_operation = $prospective_journal['active'];
$prospective_operation['reason_codes'] = array( 'verification_failed' );
$prospective_invalid = Free_Library_Setup_Adoption_Journal::update_active( $prospective_journal['revision'], $prospective_operation['operation_revision'], $prospective_operation );
setup_adoption_assert( is_wp_error( $prospective_invalid ) && $prospective_writes_before === $wpdb->writes && $prospective_before === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'Invalid prospective journal state must be rejected before CAS persistence.' );

// V1 preview rows remain readable through in-memory execution-field
// normalization, without a compatibility write on read.
setup_adoption_reset();
$v1_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$v1_journal = Free_Library_Setup_Adoption_Journal::read();
unset( $v1_journal['active']['confirmation_action'], $v1_journal['active']['confirmation_bindings'], $v1_journal['active']['confirmation_expires_at'] );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $v1_journal );
$v1_reads_before = $wpdb->writes;
$v1_read = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $v1_read ) && null === $v1_read['active']['confirmation_action'] && $v1_reads_before === $wpdb->writes, 'Raw V1 preview fixtures must normalize execution fields in memory only.' );

// Expired confirmations remain bound to their operation but cannot execute.
setup_adoption_reset();
$expired_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$expired_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $expired_preview, 'confirm', 'apply_visibility' ) );
$expired_journal = Free_Library_Setup_Adoption_Journal::read();
$expired_journal['active']['confirmation_expires_at'] = '2020-01-01T00:00:00Z';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $expired_journal );
$expired_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $expired_confirm, 'apply_visibility', $expired_confirm['confirmation_token'] ) );
setup_adoption_assert( is_wp_error( $expired_apply ) && 409 === $expired_apply->get_error_data()['status'], 'Expired confirmation tokens must fail closed.' );
$expired_reconfirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $expired_confirm, 'confirm', 'apply_visibility' ) );
setup_adoption_assert( ! is_wp_error( $expired_reconfirm ) && $expired_reconfirm['confirmation_token'] !== $expired_confirm['confirmation_token'] && 'confirmation_issued' === $expired_reconfirm['status'], 'An expired confirmation must be replaceable only by a fresh same-action confirmation.' );
$switched_reconfirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $expired_reconfirm, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( is_wp_error( $switched_reconfirm ) && 409 === $switched_reconfirm->get_error_data()['status'], 'A confirmation rotation must not switch the operation action.' );
$old_after_reconfirm = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $expired_confirm, 'apply_visibility', $expired_confirm['confirmation_token'] ) );
setup_adoption_assert( is_wp_error( $old_after_reconfirm ) && 409 === $old_after_reconfirm->get_error_data()['status'], 'The replaced confirmation token must remain unusable.' );
$fresh_after_reconfirm = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $expired_reconfirm, 'apply_visibility', $expired_reconfirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $fresh_after_reconfirm ) && 'verified' === $fresh_after_reconfirm['verification']['status'], 'Only the fresh confirmation token may execute after reconfirmation.' );

// Drift recovery archives only a positively classified setup drift, and keeps
// the option writer entirely untouched.
setup_adoption_reset();
$setup_drift_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$setup_drift_writes = $wpdb->writes;
$setup_drift_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $setup_drift_preview ) );
setup_adoption_assert( ! is_wp_error( $setup_drift_archive ) && 'drifted' === $setup_drift_archive['status'] && array( 'state_drifted' ) === $setup_drift_archive['reason_codes'] && null === $setup_drift_archive['active_operation'] && $setup_drift_writes + 1 === $wpdb->writes && ! is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'A uniquely proven setup drift must archive the active operation without writing visibility options.' );
setup_adoption_assert( false === strpos( wp_json_encode( $setup_drift_archive ), 'actor_user_id' ) && false === strpos( wp_json_encode( $setup_drift_archive ), 'created_at' ) && false === strpos( wp_json_encode( $setup_drift_archive ), 'Private' ), 'Drift summaries must remain redacted.' );
$fresh_after_setup_archive = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 1 ) );
setup_adoption_assert( ! is_wp_error( $fresh_after_setup_archive ) && 'previewed' === $fresh_after_setup_archive['status'], 'A successful drift archive must permit a fresh preview.' );

// A pre-apply/resumable option value outside both its preimage and target is
// the distinct option-precondition conflict classification.
setup_adoption_reset();
$option_drift_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$option_drift_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $option_drift_preview ) );
setup_adoption_assert( ! is_wp_error( $option_drift_archive ) && 'option_precondition_conflict' === $option_drift_archive['reason_codes'][0] && null === $option_drift_archive['active_operation'] && 'public' === $wpdb->rows['free_library_catalogue_visibility'], 'A uniquely proven resumable option conflict must archive without changing the external option.' );

// A post-apply rollback drift uses the rollback proof, not the resumable
// proof, and therefore never mistakes the recorded preimage for a safe target.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_archive_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_archive_preview, 'confirm', 'apply_visibility' ) );
$rollback_archive_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_archive_confirm, 'apply_visibility', $rollback_archive_confirm['confirmation_token'] ) );
$rollback_archive_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_archive_apply, 'confirm', 'rollback_visibility' ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$rollback_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $rollback_archive_confirm ) );
setup_adoption_assert( ! is_wp_error( $rollback_archive ) && 'rollback_drifted' === $rollback_archive['reason_codes'][0] && null === $rollback_archive['active_operation'] && 'public' === $wpdb->rows['free_library_catalogue_visibility'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'A uniquely proven rollback target drift must archive without rolling back either option.' );

// A v2 operation awaiting visibility rollback uses the rollback proof, so its
// archive label must be the same rollback drift reason.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$v2_rollback_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$v2_rollback_archive_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $v2_rollback_archive_preview, 'confirm', 'apply_visibility' ) );
$v2_rollback_archive_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $v2_rollback_archive_confirm, 'apply_visibility', $v2_rollback_archive_confirm['confirmation_token'] ) );
$v2_rollback_archive_page = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $v2_rollback_archive_apply, array( 'kind' => 'preserve_current' ) ) );
$v2_rollback_archive_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $v2_rollback_archive_page, 'confirm', 'apply_catalogue_page' ) );
$v2_rollback_archive_page_apply = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $v2_rollback_archive_page_confirm, 'apply_catalogue_page', $v2_rollback_archive_page_confirm['confirmation_token'] ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$v2_rollback_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $v2_rollback_archive_page_apply ) );
setup_adoption_assert( ! is_wp_error( $v2_rollback_archive ) && array( 'rollback_drifted' ) === $v2_rollback_archive['reason_codes'], 'A v2 operation awaiting visibility rollback must label drift with the rollback proof reason.' );

// The same rule applies to a v3 operation awaiting visibility rollback after
// its role stage has been reversed.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$v3_rollback_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$v3_rollback_archive_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $v3_rollback_archive_preview, 'confirm', 'apply_visibility' ) );
$v3_rollback_archive_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $v3_rollback_archive_confirm, 'apply_visibility', $v3_rollback_archive_confirm['confirmation_token'] ) );
$v3_rollback_archive_role = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $v3_rollback_archive_apply, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$v3_rollback_archive_role_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $v3_rollback_archive_role, 'confirm', 'rollback_role_capabilities' ) );
$v3_rollback_archive_role_rollback = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $v3_rollback_archive_role_confirm, 'rollback_role_capabilities', $v3_rollback_archive_role_confirm['confirmation_token'] ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$v3_rollback_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $v3_rollback_archive_role_rollback ) );
setup_adoption_assert( ! is_wp_error( $v3_rollback_archive ) && array( 'rollback_drifted' ) === $v3_rollback_archive['reason_codes'], 'A v3 operation awaiting visibility rollback must label drift with the rollback proof reason.' );

// Healthy operations cannot be discarded, while a stale command cannot win a
// concurrent journal revision.
setup_adoption_reset();
$healthy_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$healthy_archive_writes = $wpdb->writes;
$healthy_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $healthy_archive_preview ) );
setup_adoption_assert( is_wp_error( $healthy_archive ) && 'free_library_setup_adoption_drift_not_proven' === $healthy_archive->get_error_code() && $healthy_archive_writes === $wpdb->writes, 'A healthy active operation must refuse archival without a journal write.' );
$stale_archive_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $healthy_archive_preview, 'confirm', 'apply_visibility' ) );
$stale_archive_writes = $wpdb->writes;
$stale_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $healthy_archive_preview ) );
setup_adoption_assert( is_wp_error( $stale_archive ) && 'free_library_setup_adoption_operation_revision_conflict' === $stale_archive->get_error_code() && $stale_archive_writes === $wpdb->writes, 'A stale recovery command must fail with a journal revision conflict and no additional write.' );

setup_adoption_reset();
$ineligible_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$ineligible_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $ineligible_preview, 'confirm', 'apply_visibility' ) );
$ineligible_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $ineligible_confirm, 'apply_visibility', $ineligible_confirm['confirmation_token'] ) );
$ineligible_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $ineligible_apply, 'confirm', 'rollback_visibility' ) );
$ineligible_rollback = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $ineligible_confirm, 'rollback_visibility', $ineligible_confirm['confirmation_token'] ) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$ineligible_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $ineligible_rollback ) );
setup_adoption_assert( is_wp_error( $ineligible_archive ) && 'free_library_setup_adoption_lifecycle_conflict' === $ineligible_archive->get_error_code(), 'An active operation whose visibility stage is already rolled back must not be archived as resumable drift.' );

// Organisational preserve-current plans have no exposure step, but still prove their
// captured visibility precondition before recovering setup drift.  Both a
// configured zero-step plan and a legacy identity-only plan remain recoverable.
setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$configured_iarf_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
setup_adoption_assert( ! is_wp_error( $configured_iarf_preview ) && array() === $configured_iarf_preview['steps'], 'A configured organisational preserve-current preview must remain a zero-visibility-step operation.' );
$configured_iarf_writes = $wpdb->writes;
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 5,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'organization', 'name' => 'Library', 'slug' => 'library' ),
) );
$configured_iarf_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $configured_iarf_preview ) );
setup_adoption_assert( ! is_wp_error( $configured_iarf_archive ) && 'drifted' === $configured_iarf_archive['status'] && array( 'state_drifted' ) === $configured_iarf_archive['reason_codes'] && $configured_iarf_writes + 1 === $wpdb->writes, 'Configured organisation setup drift must recover through the preserve-current visibility proof.' );
$configured_iarf_fresh = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 5 ) );
setup_adoption_assert( ! is_wp_error( $configured_iarf_fresh ) && 'previewed' === $configured_iarf_fresh['status'], 'Configured organisation recovery must permit a fresh preview after setup drift.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$healthy_iarf_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
$healthy_iarf_writes = $wpdb->writes;
$healthy_iarf_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $healthy_iarf_preview ) );
setup_adoption_assert( is_wp_error( $healthy_iarf_archive ) && 'free_library_setup_adoption_drift_not_proven' === $healthy_iarf_archive->get_error_code() && $healthy_iarf_writes === $wpdb->writes, 'A healthy configured organisation zero-step operation must refuse archival without a journal write.' );

setup_adoption_reset();
$legacy_iarf_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 0 ) );
setup_adoption_assert( ! is_wp_error( $legacy_iarf_preview ) && array( 'installation_identity' ) === array_column( $legacy_iarf_preview['steps'], 'step_id' ), 'A legacy organisation preview must retain its identity-only step.' );
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$legacy_iarf_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $legacy_iarf_preview ) );
setup_adoption_assert( ! is_wp_error( $legacy_iarf_archive ) && 'drifted' === $legacy_iarf_archive['status'] && array( 'state_drifted' ) === $legacy_iarf_archive['reason_codes'], 'Legacy organisation identity-only setup drift must recover through the preserve-current visibility proof.' );

// Journal races, malformed rows, and database uncertainty fail closed; they
// are not interpreted as a successful archive.
setup_adoption_reset();
$malformed_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = '';
$malformed_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $malformed_archive_preview ) );
setup_adoption_assert( is_wp_error( $malformed_archive ) && 'free_library_setup_adoption_unavailable' === $malformed_archive->get_error_code(), 'A malformed journal must fail closed during recovery.' );
setup_adoption_reset();
$uncertain_archive_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->mode = 'read_error';
$uncertain_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $uncertain_archive_preview ) );
setup_adoption_assert( is_wp_error( $uncertain_archive ) && 'free_library_setup_adoption_unavailable' === $uncertain_archive->get_error_code(), 'Database uncertainty must fail closed during recovery.' );

// Terminal archive CAS treats only an exact terminal readback as an
// idempotent success.  A valid competing active row is a conflict; malformed
// or missing winners are unavailable.  These cases are exercised directly so
// a future generic journal retry helper cannot weaken the recovery boundary.
foreach ( array( 'zero_and_apply', 'false_and_apply' ) as $archive_exact_mode ) {
    setup_adoption_reset();
    $archive_exact_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
    $wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
        'schema_version' => 1,
        'revision' => 1,
        'setup_status' => 'configured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
    ) );
    $wpdb->mode = $archive_exact_mode;
    $archive_exact = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $archive_exact_preview ) );
    setup_adoption_assert( ! is_wp_error( $archive_exact ) && null === $archive_exact['active_operation'] && 'drifted' === $archive_exact['status'], 'An exact terminal readback must resolve an ambiguous archive CAS as success.' );
}

setup_adoption_reset();
$archive_noncanonical_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$wpdb->mode = 'noncanonical_and_apply';
$archive_noncanonical = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $archive_noncanonical_preview ) );
setup_adoption_assert( is_wp_error( $archive_noncanonical ) && 'free_library_setup_adoption_journal_revision_conflict' === $archive_noncanonical->get_error_code(), 'A semantically equal but byte-distinct terminal readback must never resolve an ambiguous archive CAS as success.' );

foreach ( array(
    'archive_valid_winner' => 'free_library_setup_adoption_journal_revision_conflict',
    'archive_malformed_winner' => 'free_library_setup_adoption_unavailable',
    'archive_absent_winner' => 'free_library_setup_adoption_unavailable',
) as $archive_winner_mode => $archive_winner_code ) {
    setup_adoption_reset();
    $archive_winner_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
    $wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
        'schema_version' => 1,
        'revision' => 1,
        'setup_status' => 'configured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
    ) );
    $wpdb->mode = $archive_winner_mode;
    $archive_winner = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $archive_winner_preview ) );
    setup_adoption_assert( is_wp_error( $archive_winner ) && $archive_winner_code === $archive_winner->get_error_code(), 'Archive CAS must classify valid, malformed, and absent competing winners without claiming success.' );
}

setup_adoption_reset();
$double_drift_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$double_drift_journal = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$double_drift = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $double_drift_preview ) );
setup_adoption_assert( is_wp_error( $double_drift ) && 'free_library_setup_adoption_unavailable' === $double_drift->get_error_code() && $double_drift_journal === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] && 'public' === $wpdb->rows['free_library_catalogue_visibility'], 'Simultaneous setup and visibility drift must remain ambiguous and write nothing.' );

// A recovery append retains only the newest twenty redacted summaries.
setup_adoption_reset();
$bounded_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$bounded_journal = Free_Library_Setup_Adoption_Journal::read();
$bounded_journal['revision'] = 22;
$bounded_journal['active']['operation_revision'] = 22;
$bounded_journal['summaries'] = array();
for ( $bounded_index = 1; $bounded_index <= 20; $bounded_index++ ) {
    $bounded_journal['summaries'][] = $summary_fixture( $bounded_index );
}
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $bounded_journal );
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$bounded_archive_command = setup_adoption_archive_command( array(
    'journal_revision' => 22,
    'operation_revision' => 22,
    'operation_id' => $bounded_preview['operation_id'],
    'plan_fingerprint' => $bounded_preview['plan_fingerprint'],
) );
$bounded_archive = Free_Library_Setup_Adoption_Service::archive_drifted( $bounded_archive_command );
$bounded_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $bounded_archive ) && ! is_wp_error( $bounded_status ) && 20 === count( $bounded_status['terminal_summaries'] ) && 2 === $bounded_status['terminal_summaries'][0]['operation_revision'] && 'drifted' === $bounded_status['terminal_summaries'][19]['status'], 'Drift recovery must append a redacted terminal summary and retain only the newest twenty.' );

// ADR-0016 resume accepts only its exact base command and derives the action
// from the durable applying/rollback_pending status.
setup_adoption_reset();
$resume_payload_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$resume_payload_command = setup_adoption_resume_command( $resume_payload_preview );
$resume_payload_command['action'] = 'apply_visibility';
$resume_payload_writes = $wpdb->writes;
$resume_payload_invalid = Free_Library_Setup_Adoption_Service::resume_visibility( $resume_payload_command );
setup_adoption_assert( is_wp_error( $resume_payload_invalid ) && 'free_library_setup_adoption_invalid_command' === $resume_payload_invalid->get_error_code() && $resume_payload_writes === $wpdb->writes, 'Resume must reject action/token fields and any payload beyond its exact base command.' );

// Applying can resume from the full preimage, a partially written target, or
// a fully written target.  The claim revision is distinct from the final
// verification revision and only a command with the fresh claim revisions is
// accepted after a simulated process death.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$apply_pending_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$apply_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $apply_pending_preview, 'confirm', 'apply_visibility' ) );
$apply_pending = setup_adoption_claim_pending( 'applying' );
setup_adoption_assert( ! is_wp_error( $apply_pending ) && 'applying' === $apply_pending['active']['status'], 'Applying process-death fixture must persist as a valid pending operation.' );
$apply_pending_command = setup_adoption_resume_command( array_merge( $apply_pending['active'], array( 'journal_revision' => $apply_pending['revision'] ) ) );
$apply_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( $apply_pending_command );
setup_adoption_assert( ! is_wp_error( $apply_resumed ) && 'awaiting_next_step' === $apply_resumed['status'] && 'verified' === $apply_resumed['verification']['status'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'Applying resume must complete from the full preimage and finalize the same verified outcome.' );
$stale_apply_resume = Free_Library_Setup_Adoption_Service::resume_visibility( $apply_pending_command );
setup_adoption_assert( is_wp_error( $stale_apply_resume ) && 'free_library_setup_adoption_operation_revision_conflict' === $stale_apply_resume->get_error_code(), 'A consumed resume command must fail with a revision conflict.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$partial_apply_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$partial_apply_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $partial_apply_preview, 'confirm', 'apply_visibility' ) );
$partial_apply_pending = setup_adoption_claim_pending( 'applying' );
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$partial_apply_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $partial_apply_pending['active'], array( 'journal_revision' => $partial_apply_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $partial_apply_resumed ) && 'verified' === $partial_apply_resumed['verification']['status'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'Applying resume must accept a partial target and write only the remaining preimage option.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$full_apply_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$full_apply_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $full_apply_preview, 'confirm', 'apply_visibility' ) );
$full_apply_pending = setup_adoption_claim_pending( 'applying' );
$wpdb->rows['free_library_catalogue_visibility'] = 'members_only';
$wpdb->rows['free_library_access_visibility'] = 'members_only';
$wpdb->rows['free_library_comments'] = 'off';
$full_apply_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $full_apply_pending['active'], array( 'journal_revision' => $full_apply_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $full_apply_resumed ) && 'verified' === $full_apply_resumed['verification']['status'] && array( 'no_changes_required' ) === $full_apply_resumed['verification']['reason_codes'], 'Applying resume must accept a fully written target as an idempotent no-op.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$resume_interleave_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$resume_interleave_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $resume_interleave_preview, 'confirm', 'apply_visibility' ) );
$resume_interleave_pending = setup_adoption_claim_pending( 'applying' );
$wpdb->mode = 'executor_interleave';
$resume_interleave = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $resume_interleave_pending['active'], array( 'journal_revision' => $resume_interleave_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $resume_interleave ) && 'verified' === $resume_interleave['verification']['status'] && is_wp_error( $GLOBALS['setup_adoption_interleaved_resume'] ) && 'free_library_setup_adoption_operation_busy' === $GLOBALS['setup_adoption_interleaved_resume']->get_error_code() && is_wp_error( $GLOBALS['setup_adoption_interleaved_archive'] ) && 'free_library_setup_adoption_operation_busy' === $GLOBALS['setup_adoption_interleaved_archive']->get_error_code(), 'A live resumed executor must exclude another fresh-revision resume and archive until finalization.' );
setup_adoption_assert( 1 === $wpdb->lock_acquires && 1 === $wpdb->lock_releases && false === $wpdb->lock_held, 'A resumed executor must release its operation lock after finalization.' );

// A partial initial apply remains durably applying and can complete after the
// failed writer recovers.  It must not be downgraded to an ordinary awaiting
// state that would require a new confirmation despite already changing data.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$partial_failure_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$partial_failure_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $partial_failure_preview, 'confirm', 'apply_visibility' ) );
$wpdb->mode = 'fail_access_visibility_write';
$partial_failure = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $partial_failure_confirm, 'apply_visibility', $partial_failure_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $partial_failure ) && 'applying' === $partial_failure['status'] && 'failed' === $partial_failure['verification']['status'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'A partial apply failure must retain its applying checkpoint and exact partial target.' );
$wpdb->mode = 'normal';
$partial_failure_status = Free_Library_Setup_Adoption_Service::status();
$partial_failure_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $partial_failure_status['active_operation'], array( 'journal_revision' => $partial_failure_status['journal_revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $partial_failure_resumed ) && 'awaiting_next_step' === $partial_failure_resumed['status'] && 'verified' === $partial_failure_resumed['verification']['status'] && 'members_only' === $wpdb->rows['free_library_access_visibility'], 'A fresh resume must complete a partial initial apply after the writer recovers.' );

// An ambiguous identical claim cannot authorize an external executor because
// two callers could observe the same claimed bytes.  The durable claim remains
// resumable through a fresh status/revision pair.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$ambiguous_claim_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$ambiguous_claim_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $ambiguous_claim_preview, 'confirm', 'apply_visibility' ) );
$ambiguous_claim_pending = setup_adoption_claim_pending( 'applying' );
$ambiguous_claim_command = setup_adoption_resume_command( array_merge( $ambiguous_claim_pending['active'], array( 'journal_revision' => $ambiguous_claim_pending['revision'] ) ) );
$wpdb->mode = 'zero_and_apply';
$ambiguous_claim = Free_Library_Setup_Adoption_Service::resume_visibility( $ambiguous_claim_command );
setup_adoption_assert( is_wp_error( $ambiguous_claim ) && 'free_library_setup_adoption_unavailable' === $ambiguous_claim->get_error_code() && 'public' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'An ambiguous exact claim must fail closed before the visibility executor runs.' );
$wpdb->mode = 'normal';
$ambiguous_claim_status = Free_Library_Setup_Adoption_Service::status();
$ambiguous_claim_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $ambiguous_claim_status['active_operation'], array( 'journal_revision' => $ambiguous_claim_status['journal_revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $ambiguous_claim_resumed ) && 'verified' === $ambiguous_claim_resumed['verification']['status'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'], 'A fresh exact revision must safely resume after an ambiguous claim.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$noncanonical_claim_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$noncanonical_claim_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noncanonical_claim_preview, 'confirm', 'apply_visibility' ) );
$noncanonical_claim_pending = setup_adoption_claim_pending( 'applying' );
$wpdb->mode = 'noncanonical_and_apply';
$noncanonical_claim = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $noncanonical_claim_pending['active'], array( 'journal_revision' => $noncanonical_claim_pending['revision'] ) ) ) );
setup_adoption_assert( is_wp_error( $noncanonical_claim ) && 'free_library_setup_adoption_journal_revision_conflict' === $noncanonical_claim->get_error_code() && 'public' === $wpdb->rows['free_library_catalogue_visibility'], 'A semantically equal but byte-distinct claim readback must fail before its executor runs.' );

// Rollback pending uses the narrower resumable target/preimage proof.  It can
// finish from target, partial preimage, or full preimage, while a third state
// is refused without claiming or writing.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_pending_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_pending_preview, 'confirm', 'apply_visibility' ) );
$rollback_pending_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_pending_confirm, 'apply_visibility', $rollback_pending_confirm['confirmation_token'] ) );
$rollback_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_pending_apply, 'confirm', 'rollback_visibility' ) );
$rollback_pending = setup_adoption_claim_pending( 'rollback_pending' );
$rollback_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $rollback_pending['active'], array( 'journal_revision' => $rollback_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $rollback_resumed ) && 'rolled_back' === $rollback_resumed['rollback']['status'] && 'verified' === $rollback_resumed['verification']['status'] && 'public' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'Rollback resume must restore both target options from a full target.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_partial_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_partial_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_partial_preview, 'confirm', 'apply_visibility' ) );
$rollback_partial_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_partial_confirm, 'apply_visibility', $rollback_partial_confirm['confirmation_token'] ) );
$rollback_partial_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_partial_apply, 'confirm', 'rollback_visibility' ) );
$rollback_partial_pending = setup_adoption_claim_pending( 'rollback_pending' );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$rollback_partial_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $rollback_partial_pending['active'], array( 'journal_revision' => $rollback_partial_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $rollback_partial_resumed ) && 'rolled_back' === $rollback_partial_resumed['rollback']['status'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'Rollback resume must accept a partial preimage and restore only the remaining target option.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_noop_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_noop_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_noop_preview, 'confirm', 'apply_visibility' ) );
$rollback_noop_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_noop_confirm, 'apply_visibility', $rollback_noop_confirm['confirmation_token'] ) );
$rollback_noop_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_noop_apply, 'confirm', 'rollback_visibility' ) );
$rollback_noop_pending = setup_adoption_claim_pending( 'rollback_pending' );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
unset( $wpdb->rows['free_library_comments'] );
$rollback_noop_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $rollback_noop_pending['active'], array( 'journal_revision' => $rollback_noop_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $rollback_noop_resumed ) && 'rolled_back' === $rollback_noop_resumed['rollback']['status'] && array( 'no_changes_required' ) === $rollback_noop_resumed['verification']['reason_codes'], 'Rollback resume must accept a fully completed preimage as an idempotent no-op.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_failure_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_failure_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_failure_preview, 'confirm', 'apply_visibility' ) );
$rollback_failure_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_failure_confirm, 'apply_visibility', $rollback_failure_confirm['confirmation_token'] ) );
$rollback_failure_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_failure_apply, 'confirm', 'rollback_visibility' ) );
$wpdb->mode = 'fail_catalogue_visibility_write';
$rollback_failure = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $rollback_failure_confirm, 'rollback_visibility', $rollback_failure_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $rollback_failure ) && 'rollback_pending' === $rollback_failure['status'] && 'failed' === $rollback_failure['verification']['status'] && 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'public' === $wpdb->rows['free_library_access_visibility'], 'A partial rollback failure must retain its rollback-pending checkpoint and partial preimage.' );
$wpdb->mode = 'normal';
$rollback_failure_status = Free_Library_Setup_Adoption_Service::status();
$rollback_failure_resumed = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $rollback_failure_status['active_operation'], array( 'journal_revision' => $rollback_failure_status['journal_revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $rollback_failure_resumed ) && 'rolled_back' === $rollback_failure_resumed['rollback']['status'] && 'verified' === $rollback_failure_resumed['verification']['status'] && 'public' === $wpdb->rows['free_library_catalogue_visibility'], 'A fresh resume must complete a partial rollback after the writer recovers.' );

// Pending rollback progress is healthy for archive purposes; outside both
// target and preimage is the only finite rollback drift classification.
setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_archive_pending_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_archive_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_archive_pending_preview, 'confirm', 'apply_visibility' ) );
$rollback_archive_pending_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_archive_pending_confirm, 'apply_visibility', $rollback_archive_pending_confirm['confirmation_token'] ) );
$rollback_archive_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_archive_pending_apply, 'confirm', 'rollback_visibility' ) );
$rollback_archive_pending = setup_adoption_claim_pending( 'rollback_pending' );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$rollback_archive_writes = $wpdb->writes;
$rollback_archive_healthy = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( array_merge( $rollback_archive_pending['active'], array( 'journal_revision' => $rollback_archive_pending['revision'] ) ) ) );
setup_adoption_assert( is_wp_error( $rollback_archive_healthy ) && 'free_library_setup_adoption_drift_not_proven' === $rollback_archive_healthy->get_error_code() && $rollback_archive_writes === $wpdb->writes, 'Finite rollback pending target/preimage progress must not be archived.' );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$rollback_drift_pending_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$rollback_drift_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_drift_pending_preview, 'confirm', 'apply_visibility' ) );
$rollback_drift_pending_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $rollback_drift_pending_confirm, 'apply_visibility', $rollback_drift_pending_confirm['confirmation_token'] ) );
$rollback_drift_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $rollback_drift_pending_apply, 'confirm', 'rollback_visibility' ) );
$rollback_drift_pending = setup_adoption_claim_pending( 'rollback_pending' );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
unset( $wpdb->rows['free_library_access_visibility'] );
$rollback_drift_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( array_merge( $rollback_drift_pending['active'], array( 'journal_revision' => $rollback_drift_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $rollback_drift_archive ) && array( 'rollback_drifted' ) === $rollback_drift_archive['reason_codes'], 'Rollback pending outside target/preimage must classify as rollback drift and archive without option mutation.' );

// Setup/option uncertainty and invalid lifecycle states fail closed before a
// resume claim, preserving the pending checkpoint for a later retry.
setup_adoption_reset();
$resume_uncertain_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$resume_uncertain_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $resume_uncertain_preview, 'confirm', 'apply_visibility' ) );
$resume_uncertain_pending = setup_adoption_claim_pending( 'applying' );
$resume_uncertain_command = setup_adoption_resume_command( array_merge( $resume_uncertain_pending['active'], array( 'journal_revision' => $resume_uncertain_pending['revision'] ) ) );
$wpdb->mode = 'read_error';
$resume_uncertain = Free_Library_Setup_Adoption_Service::resume_visibility( $resume_uncertain_command );
setup_adoption_assert( is_wp_error( $resume_uncertain ) && 'free_library_setup_adoption_unavailable' === $resume_uncertain->get_error_code(), 'Setup uncertainty must fail closed before resume claim.' );
$wpdb->mode = 'visibility_read_error';
$resume_option_uncertain = Free_Library_Setup_Adoption_Service::resume_visibility( $resume_uncertain_command );
setup_adoption_assert( is_wp_error( $resume_option_uncertain ) && 'free_library_setup_adoption_unavailable' === $resume_option_uncertain->get_error_code(), 'Visibility uncertainty must remain unavailable rather than being misclassified as finite drift.' );

// P2-06a: page configuration is prepared from an exact existing page, then
// separately confirmed and safely rolled back without exposing its ID.
setup_adoption_reset();
$GLOBALS['setup_adoption_pages'][200] = (object) array(
    'ID' => 200,
    'post_author' => 91,
    'post_content' => '[free_library]',
    'post_name' => 'catalogue',
    'post_status' => 'publish',
    'post_title' => 'Existing catalogue',
    'post_type' => 'page',
);
$saved_candidate_pages = $GLOBALS['setup_adoption_pages'];
$GLOBALS['setup_adoption_pages'] = array();
for ( $candidate_id = 1; $candidate_id <= 250; $candidate_id++ ) {
    $GLOBALS['setup_adoption_pages'][ $candidate_id ] = (object) array(
        'ID' => $candidate_id,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_content' => 0 === $candidate_id % 50 ? '[free_library]' : 'Plain page',
        'post_title' => 'Page ' . $candidate_id,
    );
}
$GLOBALS['setup_adoption_page_calls'] = array();
$paged_candidates = Free_Library_Setup_Adoption_Page::candidates();
setup_adoption_assert( ! is_wp_error( $paged_candidates ) && false === $paged_candidates['truncated'] && 5 === count( $paged_candidates['candidates'] ), 'The candidate listing must find shortcode pages beyond the first batch of a large site.' );
setup_adoption_assert( 3 === count( $GLOBALS['setup_adoption_page_calls'] ) && 100 === (int) $GLOBALS['setup_adoption_page_calls'][0]['number'] && 0 === (int) $GLOBALS['setup_adoption_page_calls'][0]['offset'] && 100 === (int) $GLOBALS['setup_adoption_page_calls'][1]['offset'] && 200 === (int) $GLOBALS['setup_adoption_page_calls'][2]['offset'], 'The candidate listing must request bounded get_pages batches instead of every page at once.' );
$GLOBALS['setup_adoption_pages'] = array(
    300 => (object) array(
        'ID' => 300,
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_content' => '[free_library]',
        'post_title' => 'A' . str_repeat( '😀', 120 ) . "\x01tail",
    ),
);
$bounded_candidates = Free_Library_Setup_Adoption_Page::candidates();
$bounded_title = is_array( $bounded_candidates ) ? (string) ( $bounded_candidates['candidates'][0]['title'] ?? '' ) : '';
setup_adoption_assert( ! is_wp_error( $bounded_candidates ) && strlen( $bounded_title ) <= 255 && 1 !== preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $bounded_title ), 'A candidate title must be cut to the client text bound and strip rejected control characters.' );
$GLOBALS['setup_adoption_pages'] = $saved_candidate_pages;
$page_candidates = $controller->get_catalogue_page_candidates();
setup_adoption_assert( $page_candidates instanceof WP_REST_Response && array( 'schema_version', 'candidates', 'truncated' ) === array_keys( $page_candidates->data ) && array( array( 'page_id' => 200, 'title' => 'Existing catalogue' ) ) === $page_candidates->data['candidates'] && false === $page_candidates->data['truncated'], 'The protected candidate list must expose only bounded eligible page IDs and display titles.' );
$page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$page_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $page_preview, 'confirm', 'apply_visibility' ) );
$page_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $page_visibility_confirm, 'apply_visibility', $page_visibility_confirm['confirmation_token'] ) );
$page_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $page_visibility_apply, array( 'kind' => 'use_existing', 'page_id' => 200 ) ) );
setup_adoption_assert( ! is_wp_error( $page_prepare ) && 2 === $page_prepare['command_version'] && 'use_existing' === $page_prepare['catalogue_page']['choice']['kind'], 'A prepared existing catalogue page must upgrade the operation to command version two.' );
setup_adoption_assert( array( 'kind' => 'use_existing' ) === $page_prepare['catalogue_page']['choice'] && array( 'page_id' => 200, 'title' => 'Existing catalogue' ) === $page_prepare['catalogue_page']['page'] && false === strpos( wp_json_encode( $page_prepare ), 'post_content' ), 'Protected page status must retain only the selected ID/title needed for re-review and redact raw snapshots.' );
$page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $page_prepare, 'confirm', 'apply_catalogue_page' ) );
$page_apply = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $page_confirm, 'apply_catalogue_page', $page_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $page_apply ) && 'verified' === $page_apply['catalogue_page']['verification']['status'] && 'verified' === $page_apply['steps'][3]['status'] && 200 === (int) $wpdb->rows['free_library_page_id'], 'A confirmed existing page must be selected without editing the page and must advance the public page step honestly.' );
$visibility_before_page = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $page_apply, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( is_wp_error( $visibility_before_page ) && 'free_library_setup_adoption_lifecycle_conflict' === $visibility_before_page->get_error_code(), 'Visibility rollback must remain unavailable while the configured page is still applied.' );
$page_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $page_apply, 'confirm', 'rollback_catalogue_page' ) );
$page_rollback = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( setup_adoption_page_stage_command( $page_rollback_confirm, 'rollback_catalogue_page', $page_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $page_rollback ) && 'rolled_back' === $page_rollback['catalogue_page']['rollback']['status'] && ! array_key_exists( 'free_library_page_id', $wpdb->rows ), 'Existing-page rollback must detach only the option and preserve the page.' );
$visibility_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $page_rollback, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $visibility_rollback_confirm ), 'Visibility rollback becomes eligible only after the page stage has been safely rolled back.' );
$visibility_rollback_pending = setup_adoption_claim_pending( 'rollback_pending' );
$visibility_rollback = Free_Library_Setup_Adoption_Service::resume_visibility( setup_adoption_resume_command( array_merge( $visibility_rollback_pending['active'], array( 'journal_revision' => $visibility_rollback_pending['revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $visibility_rollback ) && 2 === $visibility_rollback['command_version'] && 'rolled_back' === $visibility_rollback['rollback']['status'] && ! array_key_exists( 'free_library_catalogue_visibility', $wpdb->rows ) && ! array_key_exists( 'free_library_access_visibility', $wpdb->rows ), 'After page rollback, the v2 visibility resume path must restore its exact absent preimages.' );

// A new page is created with the operation actor, a private deterministic
// marker, and no deletion on rollback.
setup_adoption_reset();
$create_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$create_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $create_preview, 'confirm', 'apply_visibility' ) );
$create_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $create_visibility_confirm, 'apply_visibility', $create_visibility_confirm['confirmation_token'] ) );
$create_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $create_visibility_apply, array( 'kind' => 'create_new' ) ) );
$create_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $create_prepare, 'confirm', 'apply_catalogue_page' ) );
$create_apply = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $create_confirm, 'apply_catalogue_page', $create_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $create_apply ) && 'verified' === $create_apply['catalogue_page']['verification']['status'] && 77 === (int) $GLOBALS['setup_adoption_pages'][200]->post_author && 1 !== (int) $GLOBALS['setup_adoption_pages'][200]->post_author && 'publish' === $GLOBALS['setup_adoption_pages'][200]->post_status && 200 === (int) $wpdb->rows['free_library_page_id'], 'A created catalogue page must be published by the operation actor rather than hard-coded user one.' );
$create_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $create_apply, 'confirm', 'rollback_catalogue_page' ) );
$create_rollback = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( setup_adoption_page_stage_command( $create_rollback_confirm, 'rollback_catalogue_page', $create_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $create_rollback ) && 'rolled_back' === $create_rollback['catalogue_page']['rollback']['status'] && 'draft' === $GLOBALS['setup_adoption_pages'][200]->post_status && isset( $GLOBALS['setup_adoption_pages'][200] ), 'Created-page rollback must draft the unchanged uniquely marked page and never delete it.' );

// If the post exists but its provenance checkpoint cannot be verified, a
// later resume must fail closed rather than creating a second page.
setup_adoption_reset();
$failed_create_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$failed_create_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $failed_create_preview, 'confirm', 'apply_visibility' ) );
$failed_create_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $failed_create_visibility_confirm, 'apply_visibility', $failed_create_visibility_confirm['confirmation_token'] ) );
$failed_create_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $failed_create_visibility_apply, array( 'kind' => 'create_new' ) ) );
$failed_create_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $failed_create_prepare, 'confirm', 'apply_catalogue_page' ) );
$GLOBALS['setup_adoption_fail_meta'] = true;
$failed_create_apply = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $failed_create_confirm, 'apply_catalogue_page', $failed_create_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $failed_create_apply ) && 'applying' === $failed_create_apply['status'] && 'failed' === $failed_create_apply['catalogue_page']['verification']['status'] && isset( $GLOBALS['setup_adoption_pages'][200] ) && ! array_key_exists( 'free_library_page_id', $wpdb->rows ), 'An unverifiable create checkpoint must remain pending without adopting the unmarked page.' );
$GLOBALS['setup_adoption_fail_meta'] = false;
$failed_create_status = Free_Library_Setup_Adoption_Service::status();
$failed_create_resume = Free_Library_Setup_Adoption_Service::resume_catalogue_page( setup_adoption_resume_page_command( array_merge( $failed_create_status['active_operation'], array( 'journal_revision' => $failed_create_status['journal_revision'] ) ) ) );
setup_adoption_assert( is_wp_error( $failed_create_resume ) && 'free_library_setup_adoption_catalogue_page_unresolved' === $failed_create_resume->get_error_code() && ! isset( $GLOBALS['setup_adoption_pages'][201] ), 'An unresolved create must not be retried by creating a replacement page.' );

// Preserve-current and an already-selected existing page are honest no-op
// stages: the page step verifies, no page rollback is offered, and visibility
// rollback can proceed immediately.
setup_adoption_reset();
$noop_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$noop_page_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noop_page_preview, 'confirm', 'apply_visibility' ) );
$noop_page_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $noop_page_visibility_confirm, 'apply_visibility', $noop_page_visibility_confirm['confirmation_token'] ) );
$noop_page_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $noop_page_visibility_apply, array( 'kind' => 'preserve_current' ) ) );
$noop_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noop_page_prepare, 'confirm', 'apply_catalogue_page' ) );
$noop_page_apply = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $noop_page_confirm, 'apply_catalogue_page', $noop_page_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $noop_page_apply ) && 'verified' === $noop_page_apply['catalogue_page']['status'] && 'rolled_back' === $noop_page_apply['catalogue_page']['rollback']['status'] && 'available' === $noop_page_apply['rollback']['status'] && 'verified' === $noop_page_apply['steps'][3]['status'], 'A preserve-current page stage must verify without manufacturing a rollback or invalid lifecycle.' );
$noop_page_visibility_rollback = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $noop_page_apply, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $noop_page_visibility_rollback ), 'A no-op page stage must not block the separately confirmed visibility rollback.' );
$noop_page_visibility_rollback_result = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $noop_page_visibility_rollback, 'rollback_visibility', $noop_page_visibility_rollback['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $noop_page_visibility_rollback_result ) && 'rolled_back' === $noop_page_visibility_rollback_result['rollback']['status'] && 'verified' === $noop_page_visibility_rollback_result['catalogue_page']['status'] && 'rolled_back' === $noop_page_visibility_rollback_result['catalogue_page']['rollback']['status'], 'A no-op page stage must remain an honest verified no-op after visibility rollback completes.' );

// A prepared but unapplied page stage has no external effect, so visibility
// rollback and finalization can proceed without applying the page first.
setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$planned_page_v2_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 4 ) );
$planned_page_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $planned_page_v2_preview, 'confirm', 'apply_visibility' ) );
$planned_page_v2_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $planned_page_v2_confirm, 'apply_visibility', $planned_page_v2_confirm['confirmation_token'] ) );
$planned_page_v2 = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $planned_page_v2_applied, array( 'kind' => 'preserve_current' ) ) );
$planned_page_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $planned_page_v2, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v2_confirm ), 'A planned catalogue page stage must not block visibility rollback confirmation.' );
$planned_page_v2_rolled_back = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $planned_page_v2_confirm, 'rollback_visibility', $planned_page_v2_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v2_rolled_back ) && 'awaiting_next_step' === $planned_page_v2_rolled_back['status'] && 'rolled_back' === $planned_page_v2_rolled_back['rollback']['status'] && 'planned' === $planned_page_v2_rolled_back['catalogue_page']['status'] && 'not_available' === $planned_page_v2_rolled_back['catalogue_page']['rollback']['status'], 'A planned v2 catalogue page stage must remain a planned no-effect after visibility rollback.' );
$planned_page_v2_finalize = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $planned_page_v2_rolled_back ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v2_finalize ) && 'rolled_back' === $planned_page_v2_finalize['status'], 'A v2 operation with a planned page stage must finalize as rolled_back after visibility rollback.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$planned_page_v3 = setup_adoption_apply_v3_role_operation( setup_adoption_prepare_v3_role_operation( null, 4 ) );
$planned_page_v3 = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $planned_page_v3, array( 'kind' => 'preserve_current' ) ) );
$planned_page_v3_finalize = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $planned_page_v3 ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v3_finalize ) && 'verified' === $planned_page_v3_finalize['status'], 'A v3 operation with a prepared but unapplied page stage must finalize as verified.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$planned_page_v3_rollback = setup_adoption_prepare_v3_role_operation( null, 4 );
$planned_page_v3_role_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $planned_page_v3_rollback, 'confirm', 'rollback_role_capabilities' ) );
$planned_page_v3_rollback = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $planned_page_v3_role_confirm, 'rollback_role_capabilities', $planned_page_v3_role_confirm['confirmation_token'] ) );
$planned_page_v3_rollback = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $planned_page_v3_rollback, array( 'kind' => 'preserve_current' ) ) );
$planned_page_v3_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $planned_page_v3_rollback, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v3_rollback_confirm ), 'A planned v3 catalogue page stage must not block visibility rollback confirmation.' );
$planned_page_v3_rolled_back = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $planned_page_v3_rollback_confirm, 'rollback_visibility', $planned_page_v3_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v3_rolled_back ) && 'awaiting_next_step' === $planned_page_v3_rolled_back['status'] && 'rolled_back' === $planned_page_v3_rolled_back['rollback']['status'] && 'planned' === $planned_page_v3_rolled_back['catalogue_page']['status'], 'A planned v3 catalogue page stage must remain a planned no-effect after visibility rollback.' );
$planned_page_v3_rolled_back_finalize = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $planned_page_v3_rolled_back ) );
setup_adoption_assert( ! is_wp_error( $planned_page_v3_rolled_back_finalize ) && 'rolled_back' === $planned_page_v3_rolled_back_finalize['status'], 'A v3 operation with a planned page stage must finalize as rolled_back after visibility rollback.' );

// Preparation re-proves setup and the already-applied visibility target before
// upgrading a v1 operation or capturing page intent.
setup_adoption_reset();
$prepare_drift_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$prepare_drift_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $prepare_drift_preview, 'confirm', 'apply_visibility' ) );
$prepare_drift_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $prepare_drift_confirm, 'apply_visibility', $prepare_drift_confirm['confirmation_token'] ) );
$wpdb->rows['free_library_access_visibility'] = 'public';
$prepare_drift = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $prepare_drift_apply, array( 'kind' => 'preserve_current' ) ) );
$prepare_drift_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $prepare_drift ) && 'free_library_setup_adoption_option_precondition_conflict' === $prepare_drift->get_error_code() && 1 === $prepare_drift_status['active_operation']['command_version'], 'Visibility drift must fail before a v1 operation is upgraded to a page-aware plan.' );

// Page publishing capabilities are checked before confirmation consumption;
// the exact token remains usable once authority is restored.
setup_adoption_reset();
$cap_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$cap_page_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $cap_page_preview, 'confirm', 'apply_visibility' ) );
$cap_page_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $cap_page_visibility_confirm, 'apply_visibility', $cap_page_visibility_confirm['confirmation_token'] ) );
$cap_page_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $cap_page_visibility_apply, array( 'kind' => 'create_new' ) ) );
$cap_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $cap_page_prepare, 'confirm', 'apply_catalogue_page' ) );
$GLOBALS['setup_adoption_capabilities']['publish_pages'] = false;
$cap_page_command = setup_adoption_page_stage_command( $cap_page_confirm, 'apply_catalogue_page', $cap_page_confirm['confirmation_token'] );
$cap_page_forbidden = Free_Library_Setup_Adoption_Service::apply_catalogue_page( $cap_page_command );
$cap_page_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $cap_page_forbidden ) && 'free_library_setup_adoption_page_forbidden' === $cap_page_forbidden->get_error_code() && 'confirmation_issued' === $cap_page_status['active_operation']['status'], 'Missing publish authority must fail before consuming the page confirmation.' );
$GLOBALS['setup_adoption_capabilities']['publish_pages'] = true;
$cap_page_retry = Free_Library_Setup_Adoption_Service::apply_catalogue_page( $cap_page_command );
setup_adoption_assert( ! is_wp_error( $cap_page_retry ) && 'verified' === $cap_page_retry['catalogue_page']['status'], 'The unconsumed exact confirmation must remain usable after page authority is restored.' );

// A post-apply edit invalidates safe drafting; restoring the exact recorded
// snapshot makes a fresh rollback confirmation eligible again.
$GLOBALS['setup_adoption_pages'][200]->post_name = 'operator-edited-slug';
$edited_page_rollback = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $cap_page_retry, 'confirm', 'rollback_catalogue_page' ) );
setup_adoption_assert( is_wp_error( $edited_page_rollback ) && 'free_library_setup_adoption_catalogue_page_rollback_drifted' === $edited_page_rollback->get_error_code(), 'An operator-edited created page must not be drafted by rollback.' );
$GLOBALS['setup_adoption_pages'][200]->post_name = 'catalogue';

// A page rollback may be interrupted after the option has been detached. Its
// pending checkpoint accepts only the target/preimage pair and completes the
// exact draft compensation without creating another page.
$partial_page_rollback_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $cap_page_retry, 'confirm', 'rollback_catalogue_page' ) );
$GLOBALS['setup_adoption_fail_page_update'] = true;
$partial_page_rollback = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( setup_adoption_page_stage_command( $partial_page_rollback_confirm, 'rollback_catalogue_page', $partial_page_rollback_confirm['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $partial_page_rollback ) && 'rollback_pending' === $partial_page_rollback['status'] && 'pending' === $partial_page_rollback['catalogue_page']['rollback']['status'] && ! array_key_exists( 'free_library_page_id', $wpdb->rows ) && 'publish' === $GLOBALS['setup_adoption_pages'][200]->post_status, 'A failed draft after option detach must remain an explicit resumable rollback checkpoint.' );
$GLOBALS['setup_adoption_fail_page_update'] = false;
$partial_page_rollback_resume = Free_Library_Setup_Adoption_Service::resume_catalogue_page( setup_adoption_resume_page_command( $partial_page_rollback ) );
setup_adoption_assert( ! is_wp_error( $partial_page_rollback_resume ) && 'rolled_back' === $partial_page_rollback_resume['catalogue_page']['rollback']['status'] && 'draft' === $GLOBALS['setup_adoption_pages'][200]->post_status && ! isset( $GLOBALS['setup_adoption_pages'][201] ), 'A partial page rollback must resume idempotently without duplicate creation.' );

// Mutable execution fields cannot substitute a different page for the exact
// choice and preconditions bound into the prepared plan fingerprint.
setup_adoption_reset();
$bound_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$bound_page_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $bound_page_preview, 'confirm', 'apply_visibility' ) );
$bound_page_visibility_apply = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $bound_page_visibility_confirm, 'apply_visibility', $bound_page_visibility_confirm['confirmation_token'] ) );
$bound_page_prepare = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $bound_page_visibility_apply, array( 'kind' => 'preserve_current' ) ) );
$bound_page_journal = Free_Library_Setup_Adoption_Journal::read();
$bound_page_journal['active']['catalogue_page']['choice'] = array( 'kind' => 'create_new' );
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $bound_page_journal );
$bound_page_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( is_wp_error( $bound_page_status ) && 'free_library_setup_adoption_unavailable' === $bound_page_status->get_error_code(), 'A mutable page-stage choice that diverges from the fingerprinted prepared choice must fail closed.' );

// Exact shortcode/type/status validation rejects lookalikes and unpublished
// objects before any adoption operation can bind them.
setup_adoption_reset();
$GLOBALS['setup_adoption_pages'][201] = (object) array(
    'ID' => 201,
    'post_author' => 77,
    'post_content' => '[free_library_other]',
    'post_name' => 'not-a-catalogue',
    'post_status' => 'publish',
    'post_title' => 'Not a catalogue',
    'post_type' => 'page',
);
$invalid_shortcode_page = Free_Library_Setup_Adoption_Page::prepare( array( 'kind' => 'use_existing', 'page_id' => 201 ), 'fl_adopt_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 77 );
$GLOBALS['setup_adoption_pages'][201]->post_content = '[free_library]';
$GLOBALS['setup_adoption_pages'][201]->post_status = 'draft';
$invalid_status_page = Free_Library_Setup_Adoption_Page::prepare( array( 'kind' => 'use_existing', 'page_id' => 201 ), 'fl_adopt_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 77 );
setup_adoption_assert( is_wp_error( $invalid_shortcode_page ) && is_wp_error( $invalid_status_page ), 'Existing-page preparation must reject shortcode lookalikes and unpublished pages.' );

// Role preparation is an additive, read-only v3 upgrade. It must work for a
// stable visibility-only v1 operation and for a stable page-aware v2
// operation, while retaining the old page stage exactly.
setup_adoption_reset();
$role_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_apply_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_preview, 'confirm', 'apply_visibility' ) );
$role_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_apply_confirmation, 'apply_visibility', $role_apply_confirmation['confirmation_token'] ) );
$role_writes_before = $wpdb->writes;
$role_v1_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_applied, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
setup_adoption_assert( ! is_wp_error( $role_v1_prepared ) && 3 === $role_v1_prepared['command_version'] && 'planned' === $role_v1_prepared['role_capability']['status'], 'A stable v1 operation must upgrade to a planned v3 role stage.' );
setup_adoption_assert( $role_writes_before < $wpdb->writes && 0 === (int) ( $GLOBALS['setup_adoption_role_writes'] ?? 0 ), 'Role preparation may journal a stage but must not mutate role state.' );
setup_adoption_assert( false === strpos( serialize( $role_v1_prepared ), 'preconditions' ) && false === strpos( serialize( $role_v1_prepared ), 'capabilities' ), 'The v3 public response must redact private role preimages and capability maps.' );
$premature_visibility_rollback = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_v1_prepared, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( is_wp_error( $premature_visibility_rollback ) && 'free_library_setup_adoption_lifecycle_conflict' === $premature_visibility_rollback->get_error_code(), 'Visibility rollback must wait for an explicit no-write reversal of a planned role stage.' );
$role_apply_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_v1_prepared, 'confirm', 'apply_role_capabilities' ) );
setup_adoption_assert( 'apply_role_capabilities' === ( $role_apply_confirmation['issued_action'] ?? null ), 'A v3 confirmation response must expose only its finite issued action so a reloaded client can rotate the same lost token.' );
$role_applied_final = Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $role_apply_confirmation, 'apply_role_capabilities', $role_apply_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_applied_final ) && 'verified' === $role_applied_final['role_capability']['status'] && 16 === count( $GLOBALS['setup_adoption_role_capabilities']['administrator'] ), 'Role apply must deterministically add the selected template capabilities.' );
setup_adoption_assert( array_key_exists( 'issued_action', $role_applied_final ) && null === $role_applied_final['issued_action'], 'A consumed v3 confirmation must retain no action beyond the protected finite null marker.' );
setup_adoption_assert( false === strpos( serialize( $role_applied_final ), 'preconditions' ) && false === strpos( serialize( $role_applied_final ), 'capabilities' ), 'Role apply responses must redact private capability state.' );
$role_rollback_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_applied_final, 'confirm', 'rollback_role_capabilities' ) );
$role_rolled_back = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_rollback_confirmation, 'rollback_role_capabilities', $role_rollback_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_rolled_back ) && 'rolled_back' === $role_rolled_back['role_capability']['status'] && array( 'free_library_manage_installation' => false ) === $GLOBALS['setup_adoption_role_capabilities']['administrator'], 'Role rollback must restore absent and explicit-false preimages without changing unrelated state.' );

// A consumed rollback may have classified transient external drift. Once an
// operator restores the exact target, the durable drifted checkpoint must be
// resumable rather than permanently occupying the single active journal slot.
setup_adoption_reset();
$role_drift_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_drift_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_drift_preview, 'confirm', 'apply_visibility' ) );
$role_drift_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_drift_visibility_confirmation, 'apply_visibility', $role_drift_visibility_confirmation['confirmation_token'] ) );
$role_drift_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_drift_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$role_drift_apply_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_drift_prepared, 'confirm', 'apply_role_capabilities' ) );
$role_drift_applied = Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $role_drift_apply_confirmation, 'apply_role_capabilities', $role_drift_apply_confirmation['confirmation_token'] ) );
$role_drift_rollback_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_drift_applied, 'confirm', 'rollback_role_capabilities' ) );
$role_drift_journal = Free_Library_Setup_Adoption_Journal::read();
$role_drift_operation = $role_drift_journal['active'];
$role_drift_operation['apply_ready'] = false;
$role_drift_operation['confirmation_action'] = null;
$role_drift_operation['confirmation_bindings'] = null;
$role_drift_operation['confirmation_expires_at'] = null;
$role_drift_operation['confirmation_token_hash'] = null;
$role_drift_operation['status'] = 'rollback_pending';
$role_drift_operation['verification'] = array( 'reason_codes' => array( 'state_drifted' ), 'status' => 'drifted' );
$role_drift_operation['role_capability']['status'] = 'drifted';
$role_drift_operation['role_capability']['rollback'] = array( 'reason_codes' => array(), 'status' => 'pending' );
$role_drift_operation['role_capability']['verification'] = $role_drift_operation['verification'];
$role_drift_operation['role_capability']['assignments'][0]['status'] = 'drifted';
$role_drift_operation['role_capability']['assignments'][0]['rollback'] = array( 'reason_codes' => array(), 'status' => 'pending' );
$role_drift_operation['role_capability']['assignments'][0]['verification'] = $role_drift_operation['verification'];
foreach ( $role_drift_operation['steps'] as &$role_drift_step ) {
    if ( 'role_capability_adoption' === $role_drift_step['step_id'] ) {
        $role_drift_step['status'] = 'failed';
    }
}
unset( $role_drift_step );
$role_drift_checkpoint = Free_Library_Setup_Adoption_Journal::update_active( $role_drift_journal['revision'], $role_drift_operation['operation_revision'], $role_drift_operation );
setup_adoption_assert( ! is_wp_error( $role_drift_checkpoint ), 'A consumed rollback drift classification must remain a valid durable checkpoint.' );
$role_drift_checkpoint_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_drift_archive = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( array_merge( $role_drift_checkpoint['active'], array( 'journal_revision' => $role_drift_checkpoint['revision'] ) ) ) );
setup_adoption_assert( is_wp_error( $role_drift_archive ) && 'free_library_setup_adoption_drift_not_proven' === $role_drift_archive->get_error_code() && $role_drift_checkpoint_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A restored finite role checkpoint must refuse archival and preserve the exact resumable journal bytes.' );
$role_drift_status = Free_Library_Setup_Adoption_Service::status();
$role_drift_resumed = Free_Library_Setup_Adoption_Service::resume_role_capabilities( setup_adoption_resume_role_command( array_merge( $role_drift_status['active_operation'], array( 'journal_revision' => $role_drift_status['journal_revision'] ) ) ) );
setup_adoption_assert( ! is_wp_error( $role_drift_resumed ) && 'rolled_back' === $role_drift_resumed['role_capability']['status'] && array( 'free_library_manage_installation' => false ) === $GLOBALS['setup_adoption_role_capabilities']['administrator'], 'A rollback drift checkpoint must resume safely after the exact target state is restored.' );

setup_adoption_reset();
$role_cancel_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_cancel_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_cancel_preview, 'confirm', 'apply_visibility' ) );
$role_cancel_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_cancel_visibility_confirmation, 'apply_visibility', $role_cancel_visibility_confirmation['confirmation_token'] ) );
$role_cancel_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_cancel_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$role_cancel_writes = $GLOBALS['setup_adoption_role_writes'];
$role_cancel_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_cancel_prepared, 'confirm', 'rollback_role_capabilities' ) );
$role_cancelled = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_cancel_confirmation, 'rollback_role_capabilities', $role_cancel_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_cancelled ) && 'rolled_back' === $role_cancelled['role_capability']['status'] && $role_cancel_writes === $GLOBALS['setup_adoption_role_writes'], 'A prepared role stage must have an explicit, confirmed no-write reversal.' );
$role_cancel_visibility_rollback = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_cancelled, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $role_cancel_visibility_rollback ), 'Visibility rollback must become eligible after the planned role stage is explicitly reversed.' );

setup_adoption_reset();
$role_partial_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_partial_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_partial_preview, 'confirm', 'apply_visibility' ) );
$role_partial_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_partial_visibility_confirmation, 'apply_visibility', $role_partial_visibility_confirmation['confirmation_token'] ) );
$role_partial_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_partial_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$role_partial_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_partial_prepared, 'confirm', 'apply_role_capabilities' ) );
$GLOBALS['setup_adoption_fail_role_capability'] = 'free_library_manage_catalogue';
$role_partial = Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $role_partial_confirmation, 'apply_role_capabilities', $role_partial_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_partial ) && 'applying' === $role_partial['status'] && $role_partial['role_capability']['assignments'][0]['progress']['changed'] >= 1, 'A partial role write must remain durably applying with bounded progress.' );
$GLOBALS['setup_adoption_fail_role_capability'] = null;
$role_resumed = Free_Library_Setup_Adoption_Service::resume_role_capabilities( setup_adoption_resume_role_command( $role_partial ) );
setup_adoption_assert( ! is_wp_error( $role_resumed ) && 'verified' === $role_resumed['role_capability']['status'], 'A partial role stage must resume from its durable in-flight checkpoint.' );

setup_adoption_reset();
$role_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_page_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_page_preview, 'confirm', 'apply_visibility' ) );
$role_page_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_page_confirmation, 'apply_visibility', $role_page_confirmation['confirmation_token'] ) );
$role_page_prepared = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $role_page_applied, array( 'kind' => 'preserve_current' ) ) );
$role_page_stage_before = Free_Library_Setup_Adoption_Journal::read()['active']['catalogue_page'];
$role_v2_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_page_prepared, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$role_v2_stage_after = Free_Library_Setup_Adoption_Journal::read()['active']['catalogue_page'];
setup_adoption_assert( ! is_wp_error( $role_v2_prepared ) && 3 === $role_v2_prepared['command_version'] && $role_page_stage_before === $role_v2_stage_after, 'A stable v2 operation must upgrade without changing its page stage.' );
$role_v2_premature_page = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_v2_prepared, 'confirm', 'apply_catalogue_page' ) );
setup_adoption_assert( is_wp_error( $role_v2_premature_page ) && 'free_library_setup_adoption_lifecycle_conflict' === $role_v2_premature_page->get_error_code(), 'A newly prepared v3 flow must settle role adoption before applying its planned page stage.' );
$role_v2_apply_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_v2_prepared, 'confirm', 'apply_role_capabilities' ) );
$role_v2_applied = Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $role_v2_apply_confirmation, 'apply_role_capabilities', $role_v2_apply_confirmation['confirmation_token'] ) );
$role_v2_page_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_v2_applied, 'confirm', 'apply_catalogue_page' ) );
$role_v2_page_applied = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $role_v2_page_confirmation, 'apply_catalogue_page', $role_v2_page_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_v2_page_applied ) && 3 === $role_v2_page_applied['command_version'] && 'verified' === $role_v2_page_applied['catalogue_page']['status'], 'A v2-to-v3 operation must retain page command compatibility after role apply.' );

setup_adoption_reset();
$role_then_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_then_page_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_then_page_preview, 'confirm', 'apply_visibility' ) );
$role_then_page_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_then_page_visibility_confirmation, 'apply_visibility', $role_then_page_visibility_confirmation['confirmation_token'] ) );
$role_then_page_role_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_then_page_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$role_then_page_role_applied = setup_adoption_apply_v3_role_operation( $role_then_page_role_prepared );
setup_adoption_assert( ! is_wp_error( $role_then_page_role_applied ) && 'verified' === $role_then_page_role_applied['role_capability']['status'], 'Role-first v3 preparation must apply its selected role stage.' );
$role_then_page_prepared = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $role_then_page_role_applied, array( 'kind' => 'preserve_current' ) ) );
setup_adoption_assert( ! is_wp_error( $role_then_page_prepared ) && 3 === $role_then_page_prepared['command_version'] && 'planned' === $role_then_page_prepared['catalogue_page']['status'], 'A role-then-page v3 operation must accept catalogue-page preparation after role completion.' );
$role_then_page_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_then_page_prepared, 'confirm', 'apply_catalogue_page' ) );
$role_then_page_applied = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $role_then_page_confirmation, 'apply_catalogue_page', $role_then_page_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_then_page_applied ) && 'verified' === $role_then_page_applied['catalogue_page']['status'], 'A role-then-page v3 operation must apply its catalogue page after role completion.' );

// A v2 operation whose page already changed state must remain finite after its
// v3 upgrade: page rollback/resume, planned-role cancellation, then visibility
// rollback are still available in that strict compensation order.
setup_adoption_reset();
$role_existing_page_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_existing_page_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_existing_page_preview, 'confirm', 'apply_visibility' ) );
$role_existing_page_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_existing_page_visibility_confirmation, 'apply_visibility', $role_existing_page_visibility_confirmation['confirmation_token'] ) );
$role_existing_page_prepared = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $role_existing_page_visibility, array( 'kind' => 'create_new' ) ) );
$role_existing_page_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_existing_page_prepared, 'confirm', 'apply_catalogue_page' ) );
$role_existing_page_applied = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $role_existing_page_confirmation, 'apply_catalogue_page', $role_existing_page_confirmation['confirmation_token'] ) );
$role_after_existing_page = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_existing_page_applied, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
setup_adoption_assert( ! is_wp_error( $role_after_existing_page ) && 3 === $role_after_existing_page['command_version'] && 'verified' === $role_after_existing_page['catalogue_page']['status'] && 'available' === $role_after_existing_page['catalogue_page']['rollback']['status'], 'A verified non-noop v2 page must remain intact when the stable operation upgrades to v3.' );
$role_existing_visibility_early = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_after_existing_page, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( is_wp_error( $role_existing_visibility_early ), 'A v3 operation must not skip page and role compensation before visibility rollback.' );
$role_existing_page_rollback_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_after_existing_page, 'confirm', 'rollback_catalogue_page' ) );
$GLOBALS['setup_adoption_fail_page_update'] = true;
$role_existing_page_partial_rollback = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( setup_adoption_page_stage_command( $role_existing_page_rollback_confirmation, 'rollback_catalogue_page', $role_existing_page_rollback_confirmation['confirmation_token'] ) );
setup_adoption_assert( ! is_wp_error( $role_existing_page_partial_rollback ) && 'rollback_pending' === $role_existing_page_partial_rollback['status'] && 'pending' === $role_existing_page_partial_rollback['catalogue_page']['rollback']['status'], 'A v3 page rollback interruption must remain a valid durable checkpoint.' );
$GLOBALS['setup_adoption_fail_page_update'] = false;
$role_existing_page_resumed = Free_Library_Setup_Adoption_Service::resume_catalogue_page( setup_adoption_resume_page_command( $role_existing_page_partial_rollback ) );
setup_adoption_assert( ! is_wp_error( $role_existing_page_resumed ) && 'rolled_back' === $role_existing_page_resumed['catalogue_page']['rollback']['status'], 'A v3 operation must retain the existing page rollback resume path.' );
$role_existing_cancel_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_existing_page_resumed, 'confirm', 'rollback_role_capabilities' ) );
$role_existing_cancelled = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_existing_cancel_confirmation, 'rollback_role_capabilities', $role_existing_cancel_confirmation['confirmation_token'] ) );
$role_existing_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_existing_cancelled, 'confirm', 'rollback_visibility' ) );
setup_adoption_assert( ! is_wp_error( $role_existing_visibility_confirmation ), 'The v3 compensation chain must reach visibility rollback after page rollback and planned-role cancellation.' );

setup_adoption_reset();
$role_ineligible_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_ineligible = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_ineligible_preview, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
setup_adoption_assert( is_wp_error( $role_ineligible ) && 'free_library_setup_adoption_lifecycle_conflict' === $role_ineligible->get_error_code(), 'A previewed v1 operation must not accept role preparation.' );

// A fully rolled-back v1 or v2 operation is stable, but its visibility
// rollback has closed the window in which role preparation may bind.
setup_adoption_reset();
$role_rolledback_v1_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_rolledback_v1_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_rolledback_v1_preview, 'confirm', 'apply_visibility' ) );
$role_rolledback_v1_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_rolledback_v1_confirm, 'apply_visibility', $role_rolledback_v1_confirm['confirmation_token'] ) );
$role_rolledback_v1_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_rolledback_v1_applied, 'confirm', 'rollback_visibility' ) );
$role_rolledback_v1 = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $role_rolledback_v1_confirm, 'rollback_visibility', $role_rolledback_v1_confirm['confirmation_token'] ) );
$role_rolledback_v1_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_rolledback_v1_writes = $wpdb->writes;
$role_rolledback_v1_prepare = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_rolledback_v1, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
setup_adoption_assert( is_wp_error( $role_rolledback_v1_prepare ) && 'free_library_setup_adoption_lifecycle_conflict' === $role_rolledback_v1_prepare->get_error_code() && $role_rolledback_v1_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] && $role_rolledback_v1_writes === $wpdb->writes && 0 === (int) ( $GLOBALS['setup_adoption_role_writes'] ?? 0 ), 'A fully rolled-back v1 operation must not accept role preparation or change its journal.' );
$role_rolledback_v1_journal = Free_Library_Setup_Adoption_Journal::read();
$role_rolledback_v1_stage = Free_Library_Setup_Adoption_Role_Capability::prepare( 'personal_vault', array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) );
$role_rolledback_v1_plan = Free_Library_Setup_Adoption_Plan_Contract::add_role_capabilities( $role_rolledback_v1_journal['active'], $role_rolledback_v1_stage );
setup_adoption_assert( is_wp_error( $role_rolledback_v1_plan ) && 'free_library_setup_adoption_invalid_plan' === $role_rolledback_v1_plan->get_error_code(), 'The additive role upgrade contract must require a still-available visibility rollback.' );

setup_adoption_reset();
$role_rolledback_v2_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_rolledback_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_rolledback_v2_preview, 'confirm', 'apply_visibility' ) );
$role_rolledback_v2_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_rolledback_v2_confirm, 'apply_visibility', $role_rolledback_v2_confirm['confirmation_token'] ) );
$role_rolledback_v2_page = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $role_rolledback_v2_applied, array( 'kind' => 'preserve_current' ) ) );
$role_rolledback_v2_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_rolledback_v2_page, 'confirm', 'apply_catalogue_page' ) );
$role_rolledback_v2_page_applied = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $role_rolledback_v2_page_confirm, 'apply_catalogue_page', $role_rolledback_v2_page_confirm['confirmation_token'] ) );
$role_rolledback_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_rolledback_v2_page_applied, 'confirm', 'rollback_visibility' ) );
$role_rolledback_v2 = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $role_rolledback_v2_confirm, 'rollback_visibility', $role_rolledback_v2_confirm['confirmation_token'] ) );
$role_rolledback_v2_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_rolledback_v2_writes = $wpdb->writes;
$role_rolledback_v2_prepare = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_rolledback_v2, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
setup_adoption_assert( is_wp_error( $role_rolledback_v2_prepare ) && 'free_library_setup_adoption_lifecycle_conflict' === $role_rolledback_v2_prepare->get_error_code() && $role_rolledback_v2_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] && $role_rolledback_v2_writes === $wpdb->writes && 0 === (int) ( $GLOBALS['setup_adoption_role_writes'] ?? 0 ), 'A fully rolled-back v2 operation must not accept role preparation or change its journal.' );

setup_adoption_reset();
$role_tamper_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$role_tamper_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_tamper_preview, 'confirm', 'apply_visibility' ) );
$role_tamper_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $role_tamper_confirmation, 'apply_visibility', $role_tamper_confirmation['confirmation_token'] ) );
$role_tamper_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_tamper_applied, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$tampered_role_journal = Free_Library_Setup_Adoption_Journal::read();
$tampered_role_journal['active']['preset_id'] = 'organization_library';
$tampered_role_journal['active']['target']['preset_id'] = 'organization_library';
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $tampered_role_journal );
setup_adoption_assert( is_wp_error( Free_Library_Setup_Adoption_Service::status() ), 'A role stage bound to the wrong preset must fail closed on status.' );

// Command-v3 recovery proves uniqueness across setup, visibility, an optional
// page stage, and every selected role capability. Healthy finite checkpoints
// remain resumable; one proven fact archives; uncertainty or two facts do not.
setup_adoption_reset();
$role_archive_planned = setup_adoption_prepare_v3_role_operation();
$role_archive_planned_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_planned_writes = $wpdb->writes;
$role_archive_planned_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_planned ) );
setup_adoption_assert( is_wp_error( $role_archive_planned_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_planned_result->get_error_code() && $role_archive_planned_writes === $wpdb->writes && $role_archive_planned_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A healthy planned v3 role stage must refuse archival without changing the journal.' );

setup_adoption_reset();
$role_archive_confirmed = setup_adoption_prepare_v3_role_operation();
$role_archive_confirmed = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_confirmed, 'confirm', 'apply_role_capabilities' ) );
$role_archive_confirmed_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_confirmed_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_confirmed ) );
setup_adoption_assert( is_wp_error( $role_archive_confirmed_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_confirmed_result->get_error_code() && $role_archive_confirmed_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'An issued role confirmation must retain its healthy reviewed preimage and one-use action.' );

setup_adoption_reset();
$role_archive_verified = setup_adoption_apply_v3_role_operation( setup_adoption_prepare_v3_role_operation() );
$role_archive_verified_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_verified_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_verified ) );
setup_adoption_assert( is_wp_error( $role_archive_verified_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_verified_result->get_error_code() && $role_archive_verified_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A healthy verified v3 role target must refuse archival.' );
$role_archive_rollback_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_verified, 'confirm', 'rollback_role_capabilities' ) );
$role_archive_rolled_back = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_archive_rollback_confirmation, 'rollback_role_capabilities', $role_archive_rollback_confirmation['confirmation_token'] ) );
$role_archive_rolled_back_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_rolled_back ) );
setup_adoption_assert( is_wp_error( $role_archive_rolled_back_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_rolled_back_result->get_error_code(), 'A healthy rolled-back v3 role preimage must refuse archival.' );

setup_adoption_reset();
$role_archive_applying = setup_adoption_prepare_v3_role_operation();
$role_archive_applying_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_applying, 'confirm', 'apply_role_capabilities' ) );
$GLOBALS['setup_adoption_fail_role_capability'] = 'free_library_manage_catalogue';
$role_archive_applying = Free_Library_Setup_Adoption_Service::apply_role_capabilities( setup_adoption_role_action_command( $role_archive_applying_confirmation, 'apply_role_capabilities', $role_archive_applying_confirmation['confirmation_token'] ) );
$GLOBALS['setup_adoption_fail_role_capability'] = null;
$role_archive_applying_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_applying_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_applying ) );
setup_adoption_assert( is_wp_error( $role_archive_applying_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_applying_result->get_error_code() && $role_archive_applying_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'Finite applied/preimage progress in an interrupted role apply must refuse archival.' );
$role_archive_applying_resumed = Free_Library_Setup_Adoption_Service::resume_role_capabilities( setup_adoption_resume_role_command( $role_archive_applying ) );
setup_adoption_assert( ! is_wp_error( $role_archive_applying_resumed ) && 'verified' === $role_archive_applying_resumed['role_capability']['status'], 'A healthy applying checkpoint must remain resumable after an archive check.' );

setup_adoption_reset();
$role_archive_rollback_pending = setup_adoption_apply_v3_role_operation( setup_adoption_prepare_v3_role_operation() );
$role_archive_rollback_pending_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_rollback_pending, 'confirm', 'rollback_role_capabilities' ) );
$GLOBALS['setup_adoption_fail_role_capability'] = 'free_library_manage_installation';
$role_archive_rollback_pending = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_archive_rollback_pending_confirmation, 'rollback_role_capabilities', $role_archive_rollback_pending_confirmation['confirmation_token'] ) );
$GLOBALS['setup_adoption_fail_role_capability'] = null;
$role_archive_rollback_pending_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_rollback_pending_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_rollback_pending ) );
setup_adoption_assert( is_wp_error( $role_archive_rollback_pending_result ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_rollback_pending_result->get_error_code() && $role_archive_rollback_pending_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'Finite target/preimage progress in an interrupted role rollback must refuse archival.' );
$role_archive_rollback_resumed = Free_Library_Setup_Adoption_Service::resume_role_capabilities( setup_adoption_resume_role_command( $role_archive_rollback_pending ) );
setup_adoption_assert( ! is_wp_error( $role_archive_rollback_resumed ) && 'rolled_back' === $role_archive_rollback_resumed['role_capability']['status'], 'A healthy role rollback checkpoint must remain resumable after an archive check.' );

setup_adoption_reset();
$role_archive_unique = setup_adoption_prepare_v3_role_operation();
$GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_catalogue'] = false;
$role_archive_external_writes = $GLOBALS['setup_adoption_role_writes'];
$role_archive_unique_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_unique ) );
setup_adoption_assert( ! is_wp_error( $role_archive_unique_result ) && array( 'role_capability_drifted' ) === $role_archive_unique_result['reason_codes'] && null === $role_archive_unique_result['active_operation'] && false === $GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_catalogue'] && $role_archive_external_writes === $GLOBALS['setup_adoption_role_writes'], 'One uniquely proven role capability drift must archive without mutating the external role.' );
setup_adoption_assert( false === strpos( serialize( $role_archive_unique_result ), 'free_library_manage_catalogue' ) && false === strpos( serialize( $role_archive_unique_result ), 'preconditions' ), 'A role-drift terminal summary must remain redacted.' );

setup_adoption_reset();
$role_archive_two = setup_adoption_prepare_v3_role_operation();
$role_archive_two_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_catalogue'] = false;
$GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_members'] = false;
$role_archive_two_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_two ) );
setup_adoption_assert( is_wp_error( $role_archive_two_result ) && 'free_library_setup_adoption_unavailable' === $role_archive_two_result->get_error_code() && $role_archive_two_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'Two role capability mismatches must remain ambiguous even though they share one reason code.' );

setup_adoption_reset();
$role_archive_cross_domain = setup_adoption_prepare_v3_role_operation();
$role_archive_cross_domain_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_catalogue'] = false;
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$role_archive_cross_domain_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_cross_domain ) );
setup_adoption_assert( is_wp_error( $role_archive_cross_domain_result ) && 'free_library_setup_adoption_unavailable' === $role_archive_cross_domain_result->get_error_code() && $role_archive_cross_domain_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] && 'public' === $wpdb->rows['free_library_catalogue_visibility'], 'Concurrent role and visibility drift must remain ambiguous and preserve every external state.' );

setup_adoption_reset();
$role_archive_missing = setup_adoption_prepare_v3_role_operation();
$role_archive_missing_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
unset( $GLOBALS['setup_adoption_role_capabilities']['administrator'] );
$role_archive_missing_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_missing ) );
setup_adoption_assert( is_wp_error( $role_archive_missing_result ) && 'free_library_setup_adoption_unavailable' === $role_archive_missing_result->get_error_code() && $role_archive_missing_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A missing selected role is uncertainty, not a uniquely proven role drift.' );

setup_adoption_reset();
$role_archive_late_uncertainty = setup_adoption_prepare_v3_role_operation();
$role_archive_late_uncertainty_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$GLOBALS['setup_adoption_role_capabilities']['administrator']['free_library_manage_catalogue'] = false;
$wpdb->mode = 'visibility_read_error';
$role_archive_late_uncertainty_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_late_uncertainty ) );
$wpdb->mode = 'normal';
setup_adoption_assert( is_wp_error( $role_archive_late_uncertainty_result ) && 'free_library_setup_adoption_unavailable' === $role_archive_late_uncertainty_result->get_error_code() && $role_archive_late_uncertainty_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'Provider uncertainty must override an otherwise unique role drift and write nothing.' );

setup_adoption_reset();
$role_archive_setup = setup_adoption_prepare_v3_role_operation();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$role_archive_setup_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_setup ) );
setup_adoption_assert( ! is_wp_error( $role_archive_setup_result ) && array( 'state_drifted' ) === $role_archive_setup_result['reason_codes'], 'One setup-state drift must remain uniquely archivable after a v3 upgrade.' );

setup_adoption_reset();
$role_archive_visibility = setup_adoption_prepare_v3_role_operation();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$role_archive_visibility_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_visibility ) );
setup_adoption_assert( ! is_wp_error( $role_archive_visibility_result ) && array( 'rollback_drifted' ) === $role_archive_visibility_result['reason_codes'], 'One post-visibility v3 option drift must use the rollback drift reason matching its proof.' );

setup_adoption_reset();
$role_archive_page = setup_adoption_prepare_v3_role_operation( array( 'kind' => 'preserve_current' ) );
$wpdb->rows[ Free_Library_Setup_Adoption_Page::OPTION_NAME ] = '99';
$role_archive_page_result = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_page ) );
setup_adoption_assert( ! is_wp_error( $role_archive_page_result ) && array( 'catalogue_page_drifted' ) === $role_archive_page_result['reason_codes'], 'One planned catalogue-page drift must remain uniquely archivable in v3.' );

setup_adoption_reset();
$role_archive_page_pending = setup_adoption_apply_v3_role_operation( setup_adoption_prepare_v3_role_operation( array( 'kind' => 'create_new' ) ) );
$role_archive_page_apply_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_page_pending, 'confirm', 'apply_catalogue_page' ) );
$role_archive_page_pending = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $role_archive_page_apply_confirmation, 'apply_catalogue_page', $role_archive_page_apply_confirmation['confirmation_token'] ) );
$role_archive_page_rollback_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_page_pending, 'confirm', 'rollback_catalogue_page' ) );
$GLOBALS['setup_adoption_fail_page_update'] = true;
$role_archive_page_pending = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( setup_adoption_page_stage_command( $role_archive_page_rollback_confirmation, 'rollback_catalogue_page', $role_archive_page_rollback_confirmation['confirmation_token'] ) );
$GLOBALS['setup_adoption_fail_page_update'] = false;
$role_archive_page_pending_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_page_pending_healthy = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_page_pending ) );
setup_adoption_assert( is_wp_error( $role_archive_page_pending_healthy ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_page_pending_healthy->get_error_code() && $role_archive_page_pending_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A finite v3 page rollback checkpoint must refuse archival.' );
$role_archive_page_pending_journal = Free_Library_Setup_Adoption_Journal::read();
$role_archive_page_id = $role_archive_page_pending_journal['active']['catalogue_page']['creation']['page_id'];
$GLOBALS['setup_adoption_pages'][ $role_archive_page_id ]->post_title = 'Externally edited';
$role_archive_page_pending_drift = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_page_pending ) );
setup_adoption_assert( ! is_wp_error( $role_archive_page_pending_drift ) && array( 'catalogue_page_rollback_drifted' ) === $role_archive_page_pending_drift['reason_codes'], 'One v3 page rollback drift must use the finite rollback reason.' );

setup_adoption_reset();
$role_archive_visibility_pending = setup_adoption_prepare_v3_role_operation();
$role_archive_visibility_role_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_visibility_pending, 'confirm', 'rollback_role_capabilities' ) );
$role_archive_visibility_pending = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $role_archive_visibility_role_confirmation, 'rollback_role_capabilities', $role_archive_visibility_role_confirmation['confirmation_token'] ) );
$role_archive_visibility_confirmation = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $role_archive_visibility_pending, 'confirm', 'rollback_visibility' ) );
$role_archive_visibility_claim = setup_adoption_claim_pending( 'rollback_pending' );
$role_archive_visibility_pending = array_merge( $role_archive_visibility_claim['active'], array( 'journal_revision' => $role_archive_visibility_claim['revision'] ) );
$role_archive_visibility_pending_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$role_archive_visibility_pending_healthy = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_visibility_pending ) );
setup_adoption_assert( is_wp_error( $role_archive_visibility_pending_healthy ) && 'free_library_setup_adoption_drift_not_proven' === $role_archive_visibility_pending_healthy->get_error_code() && $role_archive_visibility_pending_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A finite v3 visibility rollback checkpoint must refuse archival.' );
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$role_archive_visibility_pending_drift = Free_Library_Setup_Adoption_Service::archive_drifted( setup_adoption_archive_command( $role_archive_visibility_pending ) );
setup_adoption_assert( ! is_wp_error( $role_archive_visibility_pending_drift ) && array( 'rollback_drifted' ) === $role_archive_visibility_pending_drift['reason_codes'], 'One v3 visibility rollback third-state must archive with the rollback reason.' );

setup_adoption_reset();
$role_iarf_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization' ) );
$role_iarf = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $role_iarf_preview, array() ) );
setup_adoption_assert( is_wp_error( $role_iarf ), 'Organisational operations must reject role preparation.' );

// ADR-0023 finalization is explicit, operation-locked, and derives its
// terminal status only from protected setup facts and read-only stage proofs.
setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$finalize_iarf = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
$finalize_iarf_writes = $wpdb->writes;
$finalize_iarf_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_iarf ) );
setup_adoption_assert( ! is_wp_error( $finalize_iarf_result ) && 'verified' === $finalize_iarf_result['status'] && null === $finalize_iarf_result['active_operation'] && 1 + $finalize_iarf_writes === $wpdb->writes, 'A configured zero-step organisational preserve-current operation must finalize as verified with one journal-only write.' );
setup_adoption_assert( array( 'before_fingerprint', 'operation_id', 'operation_revision', 'plan_fingerprint', 'preset_id', 'reason_codes', 'status', 'target_fingerprint', 'active_operation', 'command_version', 'journal_revision', 'schema_version' ) === array_keys( $finalize_iarf_result ), 'Finalization must return only the redacted summary fields and its protected terminal envelope.' );
setup_adoption_assert( false === strpos( serialize( $finalize_iarf_result ), 'actor_user_id' ) && false === strpos( serialize( $finalize_iarf_result ), 'preconditions' ), 'Finalization response must remain a redacted terminal summary.' );
$finalize_iarf_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $finalize_iarf_status ) && null === $finalize_iarf_status['active_operation'] && 'verified' === $finalize_iarf_status['terminal_summaries'][0]['status'], 'Finalization must remove the active operation and retain its terminal summary.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_v1 = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 4 ) );
$finalize_v1_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v1, 'confirm', 'apply_visibility' ) );
$finalize_v1_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $finalize_v1_confirm, 'apply_visibility', $finalize_v1_confirm['confirmation_token'] ) );
$finalize_v1_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v1_applied, 'confirm', 'rollback_visibility' ) );
$finalize_v1_rolled_back = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $finalize_v1_confirm, 'rollback_visibility', $finalize_v1_confirm['confirmation_token'] ) );
$finalize_v1_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_v1_rolled_back ) );
setup_adoption_assert( ! is_wp_error( $finalize_v1_result ) && 'rolled_back' === $finalize_v1_result['status'] && null === $finalize_v1_result['active_operation'], 'A fully compensated normal v1 operation must finalize as rolled_back.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_v2 = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault', 4 ) );
$finalize_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v2, 'confirm', 'apply_visibility' ) );
$finalize_v2 = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $finalize_v2_confirm, 'apply_visibility', $finalize_v2_confirm['confirmation_token'] ) );
$finalize_v2 = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $finalize_v2, array( 'kind' => 'preserve_current' ) ) );
$finalize_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v2, 'confirm', 'apply_catalogue_page' ) );
$finalize_v2 = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $finalize_v2_confirm, 'apply_catalogue_page', $finalize_v2_confirm['confirmation_token'] ) );
$finalize_v2_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v2, 'confirm', 'rollback_visibility' ) );
$finalize_v2 = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $finalize_v2_confirm, 'rollback_visibility', $finalize_v2_confirm['confirmation_token'] ) );
$finalize_v2_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_v2 ) );
setup_adoption_assert( ! is_wp_error( $finalize_v2_result ) && 'rolled_back' === $finalize_v2_result['status'], 'A fully compensated v2 page operation must finalize as rolled_back.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_v3 = setup_adoption_prepare_v3_role_operation( array( 'kind' => 'preserve_current' ), 4 );
$finalize_v3 = setup_adoption_apply_v3_role_operation( $finalize_v3 );
$finalize_v3_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_v3, 'confirm', 'apply_catalogue_page' ) );
$finalize_v3 = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $finalize_v3_confirm, 'apply_catalogue_page', $finalize_v3_confirm['confirmation_token'] ) );
$finalize_v3_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_v3 ) );
setup_adoption_assert( ! is_wp_error( $finalize_v3_result ) && 'verified' === $finalize_v3_result['status'], 'A fully applied v3 role/page operation must finalize as verified.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_changed_page = setup_adoption_prepare_v3_role_operation( array( 'kind' => 'create_new' ), 4 );
$finalize_changed_page = setup_adoption_apply_v3_role_operation( $finalize_changed_page );
$finalize_changed_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_changed_page, 'confirm', 'apply_catalogue_page' ) );
$finalize_changed_page = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $finalize_changed_page_confirm, 'apply_catalogue_page', $finalize_changed_page_confirm['confirmation_token'] ) );
$finalize_changed_page_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_changed_page ) );
setup_adoption_assert( ! is_wp_error( $finalize_changed_page_result ) && 'verified' === $finalize_changed_page_result['status'], 'A fully applied v3 operation with a changed catalogue page must finalize as verified while page rollback remains available.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_unprepared_page = setup_adoption_prepare_v3_role_operation( null, 4 );
$finalize_unprepared_role_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_unprepared_page, 'confirm', 'rollback_role_capabilities' ) );
$finalize_unprepared_page = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $finalize_unprepared_role_confirm, 'rollback_role_capabilities', $finalize_unprepared_role_confirm['confirmation_token'] ) );
$finalize_unprepared_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $finalize_unprepared_page, 'confirm', 'rollback_visibility' ) );
$finalize_unprepared_page = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $finalize_unprepared_visibility_confirm, 'rollback_visibility', $finalize_unprepared_visibility_confirm['confirmation_token'] ) );
$finalize_unprepared_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_unprepared_page ) );
setup_adoption_assert( ! is_wp_error( $finalize_unprepared_result ) && 'rolled_back' === $finalize_unprepared_result['status'], 'A v3 operation with an unprepared planned page must finalize as rolled_back after no-write role reversal and visibility rollback.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private', 'slug' => 'private' ),
) );
$finalize_partial = setup_adoption_prepare_v3_role_operation( null, 4 );
$finalize_partial_journal = Free_Library_Setup_Adoption_Journal::read();
$finalize_partial_operation = $finalize_partial_journal['active'];
$finalize_partial_operation['role_capability']['status'] = 'rolled_back';
$finalize_partial_operation['role_capability']['rollback'] = array( 'reason_codes' => array(), 'status' => 'rolled_back' );
$finalize_partial_operation['role_capability']['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
foreach ( $finalize_partial_operation['role_capability']['assignments'] as &$finalize_partial_assignment ) {
    $finalize_partial_changed = array_slice( $finalize_partial_assignment['additions'], 0, 1 );
    $finalize_partial_assignment['status'] = 'rolled_back';
    $finalize_partial_assignment['rollback'] = array( 'reason_codes' => array(), 'status' => 'rolled_back' );
    $finalize_partial_assignment['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
    $finalize_partial_assignment['progress']['completed'] = $finalize_partial_changed;
    $finalize_partial_assignment['progress']['changed'] = $finalize_partial_changed;
    $finalize_partial_assignment['progress']['restored'] = array_reverse( $finalize_partial_changed );
}
unset( $finalize_partial_assignment );
$finalize_partial_operation['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
$finalize_partial_operation['status'] = 'awaiting_next_step';
foreach ( $finalize_partial_operation['steps'] as &$finalize_partial_step ) {
    if ( 'role_capability_adoption' === $finalize_partial_step['step_id'] ) {
        $finalize_partial_step['status'] = 'verified';
    }
}
unset( $finalize_partial_step );
$finalize_partial_checkpoint = Free_Library_Setup_Adoption_Journal::update_active( $finalize_partial_journal['revision'], $finalize_partial_operation['operation_revision'], $finalize_partial_operation );
setup_adoption_assert( ! is_wp_error( $finalize_partial_checkpoint ), 'A fully compensated partial role checkpoint must remain a valid durable operation.' );
$finalize_partial_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( array_merge( $finalize_partial_checkpoint['active'], array( 'journal_revision' => $finalize_partial_checkpoint['revision'] ) ), 'confirm', 'rollback_visibility' ) );
$finalize_partial_page = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $finalize_partial_visibility_confirm, 'rollback_visibility', $finalize_partial_visibility_confirm['confirmation_token'] ) );
$finalize_partial_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_partial_page ) );
setup_adoption_assert( ! is_wp_error( $finalize_partial_result ) && 'rolled_back' === $finalize_partial_result['status'], 'A fully compensated partial role apply must finalize as rolled_back with only its changed subset restored.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$finalize_lock_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
$finalize_lock_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$finalize_lock_reads = $wpdb->reads;
$finalize_lock_writes = $wpdb->writes;
$wpdb->mode = 'lock_busy';
$finalize_lock_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_lock_preview ) );
setup_adoption_assert( is_wp_error( $finalize_lock_result ) && 'free_library_setup_adoption_operation_busy' === $finalize_lock_result->get_error_code() && $finalize_lock_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] && $finalize_lock_reads === $wpdb->reads && $finalize_lock_writes === $wpdb->writes, 'A busy finalization lock must fail before authoritative reads and leave the journal byte-identical.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$finalize_cas_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
$finalize_cas_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$wpdb->mode = 'archive_valid_winner';
$finalize_cas_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_cas_preview ) );
setup_adoption_assert( is_wp_error( $finalize_cas_result ) && 'free_library_setup_adoption_journal_revision_conflict' === $finalize_cas_result->get_error_code() && $finalize_cas_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'An ambiguous finalization CAS with a valid competing journal must remain a conflict and preserve the winning bytes.' );

setup_adoption_reset();
$wpdb->rows[ Free_Library_Setup_State::OPTION_NAME ] = serialize( array(
    'schema_version' => 1,
    'revision' => 4,
    'setup_status' => 'configured',
    'compatibility_profile' => 'iarf',
    'identity' => array( 'kind' => 'organization', 'name' => 'IARF', 'slug' => 'iarf' ),
) );
$finalize_bounded_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization', 4 ) );
$finalize_bounded_journal = Free_Library_Setup_Adoption_Journal::read();
$finalize_bounded_journal['revision'] = 21;
$finalize_bounded_journal['active']['operation_revision'] = 21;
$finalize_bounded_journal['summaries'] = array();
for ( $finalize_summary_index = 1; $finalize_summary_index <= 20; $finalize_summary_index++ ) {
    $finalize_bounded_journal['summaries'][] = $summary_fixture( $finalize_summary_index );
}
$wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ] = serialize( $finalize_bounded_journal );
$finalize_bounded_operation = array_merge( $finalize_bounded_journal['active'], array( 'journal_revision' => $finalize_bounded_journal['revision'] ) );
$finalize_bounded_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_bounded_operation ) );
setup_adoption_assert( ! is_wp_error( $finalize_bounded_result ) && 'verified' === $finalize_bounded_result['status'], 'Finalization must append a verified terminal summary after a bounded history.' );
$finalize_bounded_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $finalize_bounded_status ) && 20 === count( $finalize_bounded_status['terminal_summaries'] ) && 2 === $finalize_bounded_status['terminal_summaries'][0]['operation_revision'] && 22 === $finalize_bounded_status['terminal_summaries'][19]['operation_revision'], 'Finalization must retain only the newest twenty redacted terminal summaries.' );

setup_adoption_reset();
$finalize_ineligible = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command() );
$finalize_ineligible_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$finalize_ineligible_result = Free_Library_Setup_Adoption_Service::finalize( setup_adoption_finalize_command( $finalize_ineligible ) );
setup_adoption_assert( is_wp_error( $finalize_ineligible_result ) && 'free_library_setup_adoption_state_drifted' === $finalize_ineligible_result->get_error_code() && $finalize_ineligible_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'An operation whose setup facts do not equal its target must remain active and byte-identical when finalization is ineligible.' );

setup_adoption_reset();
$fixture_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$fixture_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $fixture_preview, 'confirm', 'apply_visibility' ) );
$fixture_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $fixture_visibility_confirm, 'apply_visibility', $fixture_visibility_confirm['confirmation_token'] ) );
$fixture_role_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $fixture_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$fixture_role_applied = setup_adoption_apply_v3_role_operation( $fixture_role_prepared );
$fixture_page_prepared = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( setup_adoption_prepare_page_command( $fixture_role_applied, array( 'kind' => 'preserve_current' ) ) );
$fixture_page_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $fixture_page_prepared, 'confirm', 'apply_catalogue_page' ) );
$fixture_applied = Free_Library_Setup_Adoption_Service::apply_catalogue_page( setup_adoption_page_stage_command( $fixture_page_confirm, 'apply_catalogue_page', $fixture_page_confirm['confirmation_token'] ) );
setup_adoption_assert( is_array( $fixture_applied ), 'The role-then-page v3 apply fixture must produce a public operation response.' );
$fixture_applied['operation_id'] = 'fl_adopt_' . str_repeat( 'b', 32 );

setup_adoption_reset();
$fixture_rollback_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$fixture_rollback_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $fixture_rollback_preview, 'confirm', 'apply_visibility' ) );
$fixture_rollback_visibility = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $fixture_rollback_visibility_confirm, 'apply_visibility', $fixture_rollback_visibility_confirm['confirmation_token'] ) );
$fixture_rollback_role_prepared = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $fixture_rollback_visibility, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$fixture_rollback_role_applied = setup_adoption_apply_v3_role_operation( $fixture_rollback_role_prepared );
$fixture_rollback_role_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $fixture_rollback_role_applied, 'confirm', 'rollback_role_capabilities' ) );
$fixture_rollback_role = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $fixture_rollback_role_confirm, 'rollback_role_capabilities', $fixture_rollback_role_confirm['confirmation_token'] ) );
$fixture_rollback_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $fixture_rollback_role, 'confirm', 'rollback_visibility' ) );
$fixture_rolled_back = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $fixture_rollback_visibility_confirm, 'rollback_visibility', $fixture_rollback_visibility_confirm['confirmation_token'] ) );
setup_adoption_assert( is_array( $fixture_rolled_back ), 'The role-rollback v3 fixture must produce a public operation response.' );
$fixture_rolled_back['operation_id'] = 'fl_adopt_' . str_repeat( 'b', 32 );

setup_adoption_reset();
$wpdb->rows['free_library_catalogue_visibility'] = 'public';
$wpdb->rows['free_library_access_visibility'] = 'public';
$visibility_pending_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$visibility_pending_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $visibility_pending_preview, 'confirm', 'apply_visibility' ) );
$visibility_pending_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $visibility_pending_confirm, 'apply_visibility', $visibility_pending_confirm['confirmation_token'] ) );
$visibility_pending_role = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( setup_adoption_prepare_role_command( $visibility_pending_applied, array( array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ) ) ) );
$visibility_pending_role_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $visibility_pending_role, 'confirm', 'rollback_role_capabilities' ) );
$visibility_pending_role_rolled_back = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( setup_adoption_role_action_command( $visibility_pending_role_confirm, 'rollback_role_capabilities', $visibility_pending_role_confirm['confirmation_token'] ) );
$visibility_pending_visibility_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $visibility_pending_role_rolled_back, 'confirm', 'rollback_visibility' ) );
$wpdb->mode = 'fail_catalogue_visibility_write';
$visibility_pending = Free_Library_Setup_Adoption_Service::rollback_visibility( setup_adoption_stage_command( $visibility_pending_visibility_confirm, 'rollback_visibility', $visibility_pending_visibility_confirm['confirmation_token'] ) );
$wpdb->mode = 'normal';
setup_adoption_assert( is_array( $visibility_pending ) && 'rollback_pending' === $visibility_pending['status'] && 'available' === $visibility_pending['rollback']['status'] && array( 'option_write_unverified' ) === $visibility_pending['rollback']['reason_codes'] && 'rolled_back' === $visibility_pending['role_capability']['status'] && ! isset( $visibility_pending['catalogue_page'] ), 'A v3 visibility rollback write failure after role reversal must keep a page-less rollback checkpoint.' );
$visibility_pending['operation_id'] = 'fl_adopt_' . str_repeat( 'b', 32 );
$visibility_pending_fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/setup-adoption/v3-visibility-rollback-pending.json' ), true, 512, JSON_THROW_ON_ERROR );
setup_adoption_assert( is_array( $visibility_pending_fixture ) && $visibility_pending === $visibility_pending_fixture, 'The PHP service page-less visibility rollback checkpoint must match the response shape consumed by validateAdoptionOperation().' );

$finalization_fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/setup-adoption/v3-finalization.json' ), true, 512, JSON_THROW_ON_ERROR );
setup_adoption_assert( is_array( $finalization_fixture ) && array( 'role_applied_with_catalogue_page', 'role_rolled_back_with_visibility_rollback' ) === array_keys( $finalization_fixture ), 'The shared v3 finalization fixture must hold the exact applied and rolled-back cases.' );
setup_adoption_assert( $fixture_applied === $finalization_fixture['role_applied_with_catalogue_page'], 'The PHP service applied v3 response must match the response shape consumed by adoptionFinalizationOutcome().' );
setup_adoption_assert( $fixture_rolled_back === $finalization_fixture['role_rolled_back_with_visibility_rollback'], 'The PHP service rolled-back v3 response must match the response shape consumed by adoptionFinalizationOutcome().' );

setup_adoption_reset();
$abandon_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization' ) );
$abandon_writes = $wpdb->writes;
$abandon_result = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_preview ) );
setup_adoption_assert( ! is_wp_error( $abandon_result ) && 'abandoned' === $abandon_result['status'] && null === $abandon_result['active_operation'] && $abandon_writes + 1 === $wpdb->writes, 'A previewed operation must be abandonable with one journal-only write.' );
setup_adoption_assert( array( 'before_fingerprint', 'operation_id', 'operation_revision', 'plan_fingerprint', 'preset_id', 'reason_codes', 'status', 'target_fingerprint', 'active_operation', 'command_version', 'journal_revision', 'schema_version' ) === array_keys( $abandon_result ), 'Abandonment must return only the redacted summary fields and its protected terminal envelope.' );
$abandon_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $abandon_status ) && null === $abandon_status['active_operation'] && 'abandoned' === $abandon_status['terminal_summaries'][0]['status'], 'Abandonment must release the journal slot and keep a terminal summary.' );
$abandon_next_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $abandon_next_preview ) && $abandon_next_preview['operation_id'] !== $abandon_preview['operation_id'], 'The abandoned slot must accept a different plan.' );
$abandon_repeat = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_next_preview ) );
setup_adoption_assert( ! is_wp_error( $abandon_repeat ) && 'abandoned' === $abandon_repeat['status'], 'A second previewed operation must be abandonable again.' );

setup_adoption_reset();
$abandon_applied_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$abandon_applied_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $abandon_applied_preview, 'confirm', 'apply_visibility' ) );
$abandon_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $abandon_applied_confirm, 'apply_visibility', $abandon_applied_confirm['confirmation_token'] ) );
$abandon_applied_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$abandon_applied_result = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_applied ) );
setup_adoption_assert( is_wp_error( $abandon_applied_result ) && 'free_library_setup_adoption_lifecycle_conflict' === $abandon_applied_result->get_error_code() && $abandon_applied_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'An operation with an applied stage must keep its rollback path and refuse abandonment without a journal write.' );

setup_adoption_reset();
$abandon_conflict_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$abandon_conflict_command = setup_adoption_abandon_command( $abandon_conflict_preview );
$abandon_conflict_command['expected_journal_revision']++;
ksort( $abandon_conflict_command );
$abandon_conflict_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$abandon_conflict = Free_Library_Setup_Adoption_Service::abandon( $abandon_conflict_command );
setup_adoption_assert( is_wp_error( $abandon_conflict ) && 'free_library_setup_adoption_operation_revision_conflict' === $abandon_conflict->get_error_code() && $abandon_conflict_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A stale abandon binding must conflict and preserve the journal bytes.' );

setup_adoption_reset();
$abandon_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'iarf_organization' ) );
$abandon_writes = $wpdb->writes;
$abandon_result = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_preview ) );
setup_adoption_assert( ! is_wp_error( $abandon_result ) && 'abandoned' === $abandon_result['status'] && null === $abandon_result['active_operation'] && $abandon_writes + 1 === $wpdb->writes, 'A previewed operation must be abandonable with one journal-only write.' );
setup_adoption_assert( array( 'before_fingerprint', 'operation_id', 'operation_revision', 'plan_fingerprint', 'preset_id', 'reason_codes', 'status', 'target_fingerprint', 'active_operation', 'command_version', 'journal_revision', 'schema_version' ) === array_keys( $abandon_result ), 'Abandonment must return only the redacted summary fields and its protected terminal envelope.' );
$abandon_status = Free_Library_Setup_Adoption_Service::status();
setup_adoption_assert( ! is_wp_error( $abandon_status ) && null === $abandon_status['active_operation'] && 'abandoned' === $abandon_status['terminal_summaries'][0]['status'], 'Abandonment must release the journal slot and keep a terminal summary.' );
$abandon_next_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
setup_adoption_assert( ! is_wp_error( $abandon_next_preview ) && $abandon_next_preview['operation_id'] !== $abandon_preview['operation_id'], 'The abandoned slot must accept a different plan.' );
$abandon_repeat = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_next_preview ) );
setup_adoption_assert( ! is_wp_error( $abandon_repeat ) && 'abandoned' === $abandon_repeat['status'], 'A second previewed operation must be abandonable again.' );

setup_adoption_reset();
$abandon_applied_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$abandon_applied_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $abandon_applied_preview, 'confirm', 'apply_visibility' ) );
$abandon_applied = Free_Library_Setup_Adoption_Service::apply_visibility( setup_adoption_stage_command( $abandon_applied_confirm, 'apply_visibility', $abandon_applied_confirm['confirmation_token'] ) );
$abandon_applied_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$abandon_applied_result = Free_Library_Setup_Adoption_Service::abandon( setup_adoption_abandon_command( $abandon_applied ) );
setup_adoption_assert( is_wp_error( $abandon_applied_result ) && 'free_library_setup_adoption_lifecycle_conflict' === $abandon_applied_result->get_error_code() && $abandon_applied_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'An operation with an applied stage must keep its rollback path and refuse abandonment without a journal write.' );

setup_adoption_reset();
$abandon_conflict_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$abandon_conflict_command = setup_adoption_abandon_command( $abandon_conflict_preview );
$abandon_conflict_command['expected_journal_revision']++;
ksort( $abandon_conflict_command );
$abandon_conflict_raw = $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ];
$abandon_conflict = Free_Library_Setup_Adoption_Service::abandon( $abandon_conflict_command );
setup_adoption_assert( is_wp_error( $abandon_conflict ) && 'free_library_setup_adoption_operation_revision_conflict' === $abandon_conflict->get_error_code() && $abandon_conflict_raw === $wpdb->rows[ Free_Library_Setup_Adoption_Journal::OPTION_NAME ], 'A stale abandon binding must conflict and preserve the journal bytes.' );

// A mutable role-stage checkpoint stays bound to the prepared stage: only
// status, progress, rollback and verification may advance.
setup_adoption_reset();
setup_adoption_prepare_v3_role_operation();
$role_plan_journal = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $role_plan_journal ) && is_array( $role_plan_journal['active'] ), 'A prepared role operation must be readable from the journal.' );
$role_plan_operation = $role_plan_journal['active'];
setup_adoption_assert( true === Free_Library_Setup_Adoption_Plan_Contract::matches_operation( $role_plan_operation ), 'An untouched prepared role operation must match its plan contract.' );
$tampered_role_operation = $role_plan_operation;
$altered_preimage        = false;
foreach ( $tampered_role_operation['role_capability']['assignments'] as $assignment_index => $role_assignment ) {
    foreach ( $role_assignment['preconditions']['capabilities'] as $capability => $capability_state ) {
        if ( 'false' === $capability_state ) {
            $tampered_role_operation['role_capability']['assignments'][ $assignment_index ]['preconditions']['capabilities'][ $capability ] = 'absent';
            $altered_preimage = true;
            break 2;
        }
    }
}
setup_adoption_assert( $altered_preimage, 'The prepared role fixture must contain a false capability preimage.' );
setup_adoption_assert( false === Free_Library_Setup_Adoption_Plan_Contract::matches_operation( $tampered_role_operation ), 'An altered mutable role preimage must no longer match the prepared stage.' );

// A raced third state in the second option is refused before the first write.
setup_adoption_reset();
$race_preview = Free_Library_Setup_Adoption_Service::preview( setup_adoption_command( 'personal_vault' ) );
$race_confirm = Free_Library_Setup_Adoption_Service::confirm( setup_adoption_stage_command( $race_preview, 'confirm', 'apply_visibility' ) );
$race_journal = Free_Library_Setup_Adoption_Journal::read();
setup_adoption_assert( ! is_wp_error( $race_journal ) && is_array( $race_journal['active'] ), 'A confirmed visibility operation must be readable from the journal.' );
$race_operation = $race_journal['active'];
setup_adoption_assert( ! isset( $wpdb->rows['free_library_catalogue_visibility'] ) && ! isset( $wpdb->rows['free_library_access_visibility'] ), 'The race fixture starts with both owned options absent.' );
$wpdb->rows['free_library_access_visibility'] = 'public';
$race_result = Free_Library_Setup_Adoption_Visibility::apply( $race_operation );
setup_adoption_assert( is_array( $race_result ) && 'drifted' === $race_result['status'] && array( 'state_drifted' ) === $race_result['reason_codes'], 'A third state in either owned option is reported as drift.' );
setup_adoption_assert( ! isset( $wpdb->rows['free_library_catalogue_visibility'] ), 'The first owned option is not written before the second is validated.' );
unset( $wpdb->rows['free_library_access_visibility'] );

fwrite( STDOUT, "PASS: setup adoption contract\n" );
