<?php

declare(strict_types=1);

/**
 * Characterizes the legacy helper boundary before policy refactoring.
 *
 * The matrix invokes the real helper implementations. These stubs provide only
 * WordPress, database, BuddyPress, host, and LMS edges needed to make their
 * existing branches deterministic; they do not reproduce authorization rules.
 *
 * Function/class presence is immutable in one PHP process, so absent optional
 * integration fallbacks are intentionally not represented here. The existing
 * media-capability, reader, and LMS-download tests remain authoritative for
 * their capability, response-byte, and termination paths.
 */

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	private $code;
	private $data;

	public function __construct( $code, $message = '', $data = null ) {
		$this->code = (string) $code;
		$this->data = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	unset( $hook, $callback, $priority, $accepted_args );
}

function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

function get_current_user_id() {
	$GLOBALS['legacy_policy_matrix']['calls']['get_current_user_id']++;
	return (int) $GLOBALS['legacy_policy_matrix']['user_id'];
}

function is_user_logged_in() {
	return (bool) $GLOBALS['legacy_policy_matrix']['logged_in'];
}

function current_user_can( $capability ) {
	$GLOBALS['legacy_policy_matrix']['calls']['current_user_can']++;
	return ! empty( $GLOBALS['legacy_policy_matrix']['capabilities'][ (string) $capability ] );
}

function get_option( $name, $default = false ) {
	$GLOBALS['legacy_policy_matrix']['calls']['get_option']++;
	return $GLOBALS['legacy_policy_matrix']['options'][ (string) $name ] ?? $default;
}

function iarf_user_is_approved( $user_id ) {
	$GLOBALS['legacy_policy_matrix']['calls']['iarf_approval']++;
	return ! empty( $GLOBALS['legacy_policy_matrix']['approved_users'][ (int) $user_id ] );
}

/**
 * Simulate an unavailable explicit-principal lookup.
 *
 * @param int $user_id Explicit principal.
 * @return false Never return a principal in this fixture.
 * @throws RuntimeException When the fixture requests an exception.
 */
function get_userdata( $user_id ) {
	unset( $user_id );
	if ( ! empty( $GLOBALS['legacy_policy_matrix']['throw_get_userdata'] ) ) {
		throw new RuntimeException( 'Synthetic principal lookup failure.' );
	}
	return false;
}

function groups_is_user_member( $user_id, $group_id ) {
	$GLOBALS['legacy_policy_matrix']['calls']['group_member']++;
	$GLOBALS['legacy_policy_matrix']['group_events'][] = 'member:' . (int) $group_id;
	return ! empty( $GLOBALS['legacy_policy_matrix']['group_members'][ (int) $group_id ][ (int) $user_id ] );
}

function groups_is_user_admin( $user_id, $group_id ) {
	$GLOBALS['legacy_policy_matrix']['calls']['group_admin']++;
	$GLOBALS['legacy_policy_matrix']['group_events'][] = 'admin:' . (int) $group_id;
	return ! empty( $GLOBALS['legacy_policy_matrix']['group_admins'][ (int) $group_id ][ (int) $user_id ] );
}

function groups_is_user_mod( $user_id, $group_id ) {
	$GLOBALS['legacy_policy_matrix']['calls']['group_mod']++;
	$GLOBALS['legacy_policy_matrix']['group_events'][] = 'mod:' . (int) $group_id;
	return ! empty( $GLOBALS['legacy_policy_matrix']['group_mods'][ (int) $group_id ][ (int) $user_id ] );
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

final class Legacy_Policy_Matrix_DB {
	/**
	 * Native diagnostic privacy for required policy reads.
	 *
	 * @var bool
	 */
	private bool $policy_suppressed = false;

	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	public $prefix = 'wp_';
	public $last_error = '';
	/**
	 * Diagnostic at the group SELECT, before a later independent read clears it.
	 *
	 * @var string
	 */
	public string $group_lookup_diagnostic = '';

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( $query, ...$args ) {
		$arg_index = 0;
		return preg_replace_callback(
			'/%[ids]/',
			static function ( $parts ) use ( $args, &$arg_index ) {
				$value = $args[ $arg_index++ ] ?? null;
				if ( '%i' === $parts[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`'; }
				return '%d' === $parts[0]
					? (string) (int) $value
					: "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_var( $query ) {
		$query = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_shared_access)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$query = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		if ( false !== strpos( $query, "sa.entity_type = 'collection'" ) ) {
			++$GLOBALS['legacy_policy_matrix']['calls']['shared_access'];
			preg_match( '/sa.user_id = (\\d+) AND cr.item_id = (\\d+).*c.author_id = (\\d+)/', $query, $parts );
			$user_id   = (int) ( $parts[1] ?? 0 );
			$item_id   = (int) ( $parts[2] ?? 0 );
			$author_id = (int) ( $parts[3] ?? 0 );
			return ! empty( $GLOBALS['legacy_policy_matrix']['collection_share_grants'][ $item_id ][ $author_id ][ $user_id ] ) ? 1 : null;
		}
		if ( false !== strpos( $query, 'wp_free_library_shared_access' ) ) {
			++$GLOBALS['legacy_policy_matrix']['calls']['shared_access'];
			preg_match( "/entity_type = '([^']+)' AND entity_id = (\d+) AND user_id = (\d+)/", $query, $parts );
			$entity_type = (string) ( $parts[1] ?? '' );
			$entity_id   = (int) ( $parts[2] ?? 0 );
			$user_id     = (int) ( $parts[3] ?? 0 );
			return ! empty( $GLOBALS['legacy_policy_matrix']['shared_access_grants'][ $entity_type ][ $entity_id ][ $user_id ] ) ? 1 : null;
		}

		if ( false !== strpos( $query, 'wp_iarf_lms_course_languages' ) ) {
			if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
				++$GLOBALS['legacy_policy_matrix']['calls']['lms_language_table'];
				return ! empty( $GLOBALS['legacy_policy_matrix']['lms_language_table'] )
					? 'wp_iarf_lms_course_languages'
					: null;
			}

			++$GLOBALS['legacy_policy_matrix']['calls']['lms_translator'];
			preg_match( '/course_id = (\d+) AND translator_user_id = (\d+)/', $query, $parts );
			$course_id = (int) ( $parts[1] ?? 0 );
			$user_id   = (int) ( $parts[2] ?? 0 );
			return ! empty( $GLOBALS['legacy_policy_matrix']['lms_translators'][ $course_id ][ $user_id ] ) ? 1 : 0;
		}

		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( $query ) {
		$query = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_shared_access)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		++$GLOBALS['legacy_policy_matrix']['calls']['item_group_lookup'];
		$this->group_lookup_diagnostic = '';
		$result_mode                   = $GLOBALS['legacy_policy_matrix']['item_group_result'] ?? 'mapped';
		if ( 'error' === $result_mode ) {
			$this->last_error              = 'synthetic group lookup failure';
			$this->group_lookup_diagnostic = $this->last_error;
			return array();
		}
		if ( 'empty' === $result_mode ) {
			return array();
		}
		if ( 'malformed' === $result_mode ) {
			return array( 'not-a-positive-group-id' );
		}
		preg_match( '/cr\.item_id = (\d+)/', $query, $parts );
		return array_keys( $GLOBALS['legacy_policy_matrix']['item_groups'][ (int) ( $parts[1] ?? 0 ) ] ?? array() );
	}

	public function get_row( $query ) {
		preg_match( '/WHERE id = (\d+)/', $query, $match );
		return $GLOBALS['legacy_policy_matrix']['stored_items'][ (int) ( $match[1] ?? 0 ) ] ?? null;
	}

	/**
	 * Preserve the native error-suppression protocol for policy SELECTs.
	 *
	 * @param bool $value New suppression mode.
	 * @return bool Previous mode.
	 * @throws RuntimeException When the fixture requests an exception.
	 */
	public function suppress_errors( bool $value ): bool {
		if ( $value && ! empty( $GLOBALS['legacy_policy_matrix']['throw_policy_suppression'] ) ) {
			throw new RuntimeException( 'Synthetic suppression uncertainty.' );
		}
		$previous                = $this->policy_suppressed;
		$this->policy_suppressed = $value;
		return $previous;
	}

	/**
	 * Acknowledge only exact native SELECT projections used by item policy.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|false Native row count or query refusal.
	 */
	public function query( string $query ): int|false {
		$kind = null;
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$kind = 'groups';
		} elseif ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$kind = 'collection_token';
		} elseif ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) && false !== strpos( $query, "sa.entity_type = 'collection'" ) ) {
			$kind = 'collection_grant';
		} elseif ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) && false !== strpos( $query, "entity_type = 'item'" ) ) {
			$kind = 'item_grant';
		}
		if ( null !== $kind ) {
			++$GLOBALS['legacy_policy_matrix']['policy_reads'][ $kind ];
			$fault = $GLOBALS['legacy_policy_matrix']['policy_read_faults'][ $kind ] ?? '';
			if ( 'driver' === $fault ) {
				$this->last_error = 'Synthetic native policy read failure.';
				return false;
			}
			if ( 'malformed' === $fault ) {
				$this->last_result = array( (object) array( 'unexpected' => '1' ) );
				return 1;
			}
		}
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array();
			return 0;
		}
		$this->last_error = 'Unexpected synthetic policy SELECT.';
		return false;
	}
}

final class IARF_LMS_Publication_Service {
	public function get_published_snapshot( $course_id ) {
		$GLOBALS['legacy_policy_matrix']['calls']['lms_snapshot']++;
		return $GLOBALS['legacy_policy_matrix']['lms_snapshots'][ (int) $course_id ] ?? null;
	}
}

final class IARF_LMS_Access_Policy {
	public static function can_view_overview( $course, $user_id ) {
		$GLOBALS['legacy_policy_matrix']['calls']['lms_overview']++;
		return ! empty( $GLOBALS['legacy_policy_matrix']['lms_overview_users'][ (int) $course->id ][ (int) $user_id ] );
	}

	public static function can_view_content( $course, $user_id ) {
		$GLOBALS['legacy_policy_matrix']['calls']['lms_content']++;
		return ! empty( $GLOBALS['legacy_policy_matrix']['lms_content_users'][ (int) $course->id ][ (int) $user_id ] );
	}
}

function legacy_policy_matrix_reset( array $overrides = array() ) {
	$state = array_replace(
		array(
			'user_id'                  => 0,
			'logged_in'                => false,
			'approved_users'           => array(),
			'capabilities'             => array(),
			'options'                  => array(
				'free_library_catalogue_visibility' => 'public',
				'free_library_access_visibility'     => 'public',
			),
			'shared_access_grants'     => array(),
			'collection_share_grants'  => array(),
			'item_groups'              => array(),
			'item_group_result'        => 'mapped',
			'policy_read_faults'       => array(),
			'throw_policy_suppression' => false,
			'throw_get_userdata'       => false,
			'group_members'            => array(),
			'group_admins'             => array(),
			'group_mods'               => array(),
			'group_events'             => array(),
			'stored_items'             => array(),
			'lms_language_table'       => false,
			'lms_translators'          => array(),
			'lms_snapshots'            => array(),
			'lms_overview_users'       => array(),
			'lms_content_users'        => array(),
		),
		$overrides
	);
	$state['policy_reads']           = array_fill_keys( array( 'item_grant', 'groups', 'collection_token', 'collection_grant' ), 0 );
	$state['calls']                  = array_fill_keys(
		array(
			'get_option',
			'get_current_user_id',
			'current_user_can',
			'iarf_approval',
			'shared_access',
			'item_group_lookup',
			'group_member',
			'group_admin',
			'group_mod',
			'lms_snapshot',
			'lms_language_table',
			'lms_translator',
			'lms_overview',
			'lms_content',
		),
		0
	);
	$GLOBALS['legacy_policy_matrix'] = $state;
	$GLOBALS['wpdb'] = new Legacy_Policy_Matrix_DB();
}

function legacy_policy_matrix_item( array $overrides = array() ) {
	return (object) array_merge(
		array(
			'id'            => 501,
			'author_id'     => 101,
			'status'        => 'publish',
			'visibility'    => 'public',
			'access_level'  => 'default',
			'sharing_token' => '',
			'lms_mode'      => 0,
			'extra_data'    => '',
		),
		$overrides
	);
}

function legacy_policy_matrix_collection( array $overrides = array() ) {
	return (object) array_merge(
		array(
			'id'          => 801,
			'author_id'   => 201,
			'bp_group_id' => 0,
		),
		$overrides
	);
}

function legacy_policy_matrix_assert( $condition, $scenario, $detail ) {
	if ( $condition ) {
		return;
	}

	// Scenario labels and counters only: never include bearer credential values.
	fwrite( STDERR, "FAIL: {$scenario} [{$detail}]\n" );
	exit( 1 );
}

function legacy_policy_matrix_normalize_result( $result ) {
	if ( ! is_wp_error( $result ) ) {
		return $result;
	}

	$data = (array) $result->get_error_data();
	return array(
		'wp_error'      => true,
		'error_code'    => $result->get_error_code(),
		'status'        => $data['status'] ?? null,
		'managed_by'    => $data['managed_by'] ?? null,
		'lms_course_id' => $data['lms_course_id'] ?? null,
	);
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';

$policy_service_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php' );
legacy_policy_matrix_assert( is_string( $policy_service_source ), 'policy.service.source', 'readable' );
legacy_policy_matrix_assert(
	0 === preg_match_all( '/free_library_can_user_access_item\s*\(/', (string) $policy_service_source ),
	'policy.service.source',
	'no-helper-recursion'
);
legacy_policy_matrix_assert(
	1 === preg_match_all( '/public static function allows_legacy_item_access\s*\(/', (string) $policy_service_source )
		&& 1 === preg_match_all( '/private static function evaluate_legacy_item_access\s*\(/', (string) $policy_service_source ),
	'policy.service.source',
	'one-compatibility-bridge-and-evaluator'
);
legacy_policy_matrix_assert(
	false !== strpos( (string) $policy_service_source, "'canonical_policy_service.item_access'" ),
	'policy.service.source',
	'canonical-authority-name'
);
$item_evaluator          = new ReflectionMethod( Free_Library_Policy_Service::class, 'evaluate_legacy_item_access' );
$item_group_block_source = implode(
	"\n",
	array_slice( explode( "\n", (string) $policy_service_source ), $item_evaluator->getStartLine() - 1, $item_evaluator->getEndLine() - $item_evaluator->getStartLine() + 1 )
);
legacy_policy_matrix_assert( false !== strpos( $item_group_block_source, 'Free_Library_Group_Adapter::user_can_view_group_item_read' ), 'policy.service.source', 'item-group-adapter-boundary' );
legacy_policy_matrix_assert( false === strpos( $item_group_block_source, 'groups_is_user_admin(' ), 'policy.service.source', 'item-group-no-direct-admin-call' );
legacy_policy_matrix_assert( false === strpos( $item_group_block_source, 'groups_is_user_member(' ), 'policy.service.source', 'item-group-no-direct-member-call' );
$helpers_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );
legacy_policy_matrix_assert( is_string( $helpers_source ), 'policy.helpers.source', 'readable' );
$permissions_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php' );
legacy_policy_matrix_assert( is_string( $permissions_source ), 'policy.permissions.source', 'readable' );
legacy_policy_matrix_assert(
	1 === preg_match_all( '/function free_library_can_user_access_item\s*\(/', (string) $permissions_source )
		&& 1 === preg_match_all( '/Free_Library_Policy_Service::allows_legacy_item_access\s*\(/', (string) $permissions_source ),
	'policy.permissions.source',
	'one-thin-compatibility-wrapper'
);
legacy_policy_matrix_assert(
	false !== strpos( (string) $helpers_source, "class-free-library-policy-service.php" )
		&& false !== strpos( (string) $helpers_source, "class-free-library-lms-adapter.php" )
		&& strpos( (string) $helpers_source, "class-free-library-lms-adapter.php" ) < strpos( (string) $helpers_source, "class-free-library-policy-service.php" ),
	'policy.helpers.source',
	'helper-fallback-loads-policy-after-lms-dependencies'
);
$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
legacy_policy_matrix_assert( is_string( $plugin_source ), 'policy.bootstrap.source', 'readable' );
legacy_policy_matrix_assert(
	false !== strpos( (string) $plugin_source, "class-free-library-policy-service.php" )
		&& strpos( (string) $plugin_source, "class-free-library-policy-service.php" ) < strpos( (string) $plugin_source, "includes/free-library-helpers.php" ),
	'policy.bootstrap.source',
	'bootstrap-loads-policy-before-helpers'
);
legacy_policy_matrix_assert(
	0 === preg_match(
		'/\b(?:add_action|add_filter|register_rest_route|add_option|update_option|delete_option|wp_cache_add|wp_cache_set|wp_cache_delete|error_log|fwrite)\s*\(/',
		(string) $policy_service_source
	),
	'policy.service.source',
	'no-hook-route-option-cache-log-writer'
);

$opaque_share_fixture = 'matrix-share-credential';
$matrix = array(
	array(
		'name'     => 'item.read.public_default.anonymous',
		'operation' => 'item.access',
		'item'      => legacy_policy_matrix_item(),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.default_global_members.anonymous_view',
		'operation' => 'item.access',
		'state'     => array( 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => false,
	),
	array(
		'name'     => 'item.read.default_global_members.approved_member_view',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 102, 'logged_in' => true, 'approved_users' => array( 102 => true ), 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => true,
	),
	array(
		'name'     => 'item.download.default_global_members.anonymous',
		'operation' => 'item.access',
		'type'      => 'download',
		'state'     => array( 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => false,
	),
	array(
		'name'     => 'item.download.default_global_members.approved_member',
		'operation' => 'item.access',
		'type'      => 'download',
		'state'     => array( 'user_id' => 102, 'logged_in' => true, 'approved_users' => array( 102 => true ), 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.public_view_private_access.anonymous',
		'operation' => 'item.access',
		'item'      => legacy_policy_matrix_item( array( 'access_level' => 'public_view_private_access' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.download.public_view_private_access.anonymous',
		'operation' => 'item.access',
		'type'      => 'download',
		'item'      => legacy_policy_matrix_item( array( 'access_level' => 'public_view_private_access' ) ),
		'expected'  => false,
	),
	array(
		'name'     => 'item.download.public_view_private_access.approved_member',
		'operation' => 'item.access',
		'type'      => 'download',
		'state'     => array( 'user_id' => 102, 'logged_in' => true, 'approved_users' => array( 102 => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'access_level' => 'public_view_private_access' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.private.anonymous_without_credential',
		'operation' => 'item.access',
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private', 'sharing_token' => $opaque_share_fixture ) ),
		'expected'  => false,
		'calls'     => array( 'shared_access' => 0, 'item_group_lookup' => 0 ),
	),
	array(
		'name'       => 'item.download.private.exact_credential_bypasses_member_global',
		'operation'   => 'item.access',
		'type'        => 'download',
		'credential'  => 'exact',
		'state'       => array( 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'        => legacy_policy_matrix_item( array( 'visibility' => 'private', 'sharing_token' => $opaque_share_fixture ) ),
		'expected'    => true,
		'calls'       => array( 'get_option' => 0, 'shared_access' => 0, 'item_group_lookup' => 0 ),
	),
	array(
		'name'       => 'item.read.private.inexact_credential_denied',
		'operation'   => 'item.access',
		'credential'  => 'inexact',
		'item'        => legacy_policy_matrix_item( array( 'visibility' => 'private', 'sharing_token' => $opaque_share_fixture ) ),
		'expected'    => false,
		'calls'       => array( 'shared_access' => 0, 'item_group_lookup' => 0 ),
	),
	array(
		'name'     => 'item.read.private.approved_owner',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 101, 'logged_in' => true, 'approved_users' => array( 101 => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.download.private.approved_direct_grant_still_reads_global_policy',
		'operation' => 'item.access',
		'type'      => 'download',
		'state'     => array( 'user_id' => 103, 'logged_in' => true, 'approved_users' => array( 103 => true ), 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ), 'shared_access_grants' => array( 'item' => array( 501 => array( 103 => true ) ) ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
		'calls'     => array( 'get_option' => 2, 'shared_access' => 1, 'item_group_lookup' => 0 ),
	),
	array(
		'name'     => 'item.read.private.approved_group_member',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 104, 'logged_in' => true, 'approved_users' => array( 104 => true ), 'item_groups' => array( 501 => array( 301 => true ) ), 'group_members' => array( 301 => array( 104 => true ) ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.private.approved_group_manager',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 105, 'logged_in' => true, 'approved_users' => array( 105 => true ), 'item_groups' => array( 501 => array( 301 => true ) ), 'group_admins' => array( 301 => array( 105 => true ) ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.private.pending_owner_denied',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 101, 'logged_in' => true, 'approved_users' => array( 101 => false ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => false,
	),
	array(
		'name'     => 'item.read.private.approved_editor',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 107, 'logged_in' => true, 'approved_users' => array( 107 => true ), 'capabilities' => array( 'edit_others_posts' => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
	),
	array(
		'name'     => 'item.read.private.approved_administrator',
		'operation' => 'item.access',
		'state'     => array( 'user_id' => 108, 'logged_in' => true, 'approved_users' => array( 108 => true ), 'capabilities' => array( 'manage_options' => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => true,
	),
	array(
		'name'            => 'item.read.lms_owned.absent_gateway_fails_closed',
		'operation'       => 'item.access',
		'item'            => legacy_policy_matrix_item(
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"owned"}',
			)
		),
		'expected'        => false,
		'metadata_reason' => 'legacy_item_metadata_unavailable',
		'calls'           => array(
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
	array(
		'name'            => 'item.read.lms_owned.legacy_authority_unavailable',
		'operation'       => 'item.access',
		'state'           => array(
			'lms_snapshots'      => array( 901 => array( 'course' => array( 'access_mode' => 'members' ) ) ),
			'lms_overview_users' => array( 901 => array( 0 => true ) ),
		),
		'item'            => legacy_policy_matrix_item(
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"owned"}',
			)
		),
		'expected'        => false,
		'metadata_reason' => 'legacy_item_metadata_unavailable',
		'calls'           => array(
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
	array(
		'name'            => 'item.read.lms_sync_mode_absent.admin_and_matching_token_denied',
		'operation'       => 'item.access',
		'state'           => array(
			'user_id'        => 108,
			'logged_in'      => true,
			'approved_users' => array( 108 => true ),
			'capabilities'   => array(
				'edit_others_posts' => true,
				'manage_options'    => true,
			),
		),
		'item'            => legacy_policy_matrix_item(
			array(
				'visibility'    => 'private',
				'sharing_token' => $opaque_share_fixture,
				'lms_mode'      => 1,
				'extra_data'    => '{"lms_course_id":902}',
			)
		),
		'expected'        => false,
		'credential'      => 'exact',
		'projection_kind' => 'ambiguous',
		'calls'           => array(
			'current_user_can'   => 0,
			'iarf_approval'      => 0,
			'get_option'         => 0,
			'shared_access'      => 0,
			'item_group_lookup'  => 0,
			'group_member'       => 0,
			'group_admin'        => 0,
			'group_mod'          => 0,
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
	array(
		'name'            => 'item.read.lms_sync_mode_null.matching_token_denied',
		'operation'       => 'item.access',
		'item'            => legacy_policy_matrix_item(
			array(
				'visibility'    => 'private',
				'sharing_token' => $opaque_share_fixture,
				'lms_mode'      => 1,
				'extra_data'    => '{"lms_course_id":902,"lms_sync_mode":null}',
			)
		),
		'expected'        => false,
		'credential'      => 'exact',
		'projection_kind' => 'ambiguous',
		'calls'           => array(
			'current_user_can'   => 0,
			'iarf_approval'      => 0,
			'get_option'         => 0,
			'shared_access'      => 0,
			'item_group_lookup'  => 0,
			'group_member'       => 0,
			'group_admin'        => 0,
			'group_mod'          => 0,
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
	array(
		'name'            => 'item.read.lms_sync_mode_empty.administrator_denied',
		'operation'       => 'item.access',
		'state'           => array(
			'user_id'        => 108,
			'logged_in'      => true,
			'approved_users' => array( 108 => true ),
			'capabilities'   => array(
				'edit_others_posts' => true,
				'manage_options'    => true,
			),
		),
		'item'            => legacy_policy_matrix_item(
			array(
				'visibility' => 'private',
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":902,"lms_sync_mode":""}',
			)
		),
		'expected'        => false,
		'credential'      => 'exact',
		'projection_kind' => 'ambiguous',
		'calls'           => array(
			'current_user_can'   => 0,
			'iarf_approval'      => 0,
			'get_option'         => 0,
			'shared_access'      => 0,
			'item_group_lookup'  => 0,
			'group_member'       => 0,
			'group_admin'        => 0,
			'group_mod'          => 0,
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
	array(
		'name'     => 'item.read.lms_linked.remains_library_owned',
		'operation' => 'item.access',
		'item'     => legacy_policy_matrix_item(
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":903,"lms_sync_mode":"linked"}',
			)
		),
		'expected' => true,
	),
	array(
		'name'     => 'item.read.lms_ambiguous.marker_fails_closed',
		'operation' => 'item.access',
		'item'     => legacy_policy_matrix_item(
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":"not-an-id","lms_sync_mode":"owned"}',
			)
		),
		'expected' => false,
	),
	array(
		'name'     => 'item.mutation.approved_owner_draft',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 101, 'logged_in' => true, 'approved_users' => array( 101 => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'status' => 'draft' ) ),
		'expected'  => array( 'edit' => true, 'delete' => true, 'share' => true ),
	),
	array(
		'name'     => 'item.mutation.approved_owner_published_public',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 101, 'logged_in' => true, 'approved_users' => array( 101 => true ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => array( 'edit' => false, 'delete' => false, 'share' => true ),
		'calls'     => array( 'item_group_lookup' => 2 ),
	),
	array(
		'name'     => 'item.mutation.direct_grant_does_not_confer_write_or_share',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 103, 'logged_in' => true, 'approved_users' => array( 103 => true ), 'shared_access_grants' => array( 'item' => array( 501 => array( 103 => true ) ) ) ),
		'item'      => legacy_policy_matrix_item( array( 'visibility' => 'private' ) ),
		'expected'  => array( 'edit' => false, 'delete' => false, 'share' => false ),
		'calls'     => array( 'shared_access' => 0, 'item_group_lookup' => 3 ),
	),
	array(
		'name'     => 'item.mutation.group_manager_published_public',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 105, 'logged_in' => true, 'approved_users' => array( 105 => true ), 'item_groups' => array( 501 => array( 301 => true ) ), 'group_admins' => array( 301 => array( 105 => true ) ) ),
		'item'      => legacy_policy_matrix_item(),
		'expected'  => array( 'edit' => true, 'delete' => true, 'share' => true ),
	),
	array(
		'name'     => 'item.mutation.lms_owned_denies_admin_before_capability_check',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 108, 'logged_in' => true, 'approved_users' => array( 108 => true ), 'capabilities' => array( 'manage_options' => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"owned"}' ) ),
		'expected'  => array( 'edit' => false, 'delete' => false, 'share' => false ),
		'calls'     => array( 'current_user_can' => 0 ),
	),
	array(
		'name'     => 'item.mutation.lms_linked_standalone_remains_library_writable_for_admin',
		'operation' => 'item.mutations',
		'state'     => array( 'user_id' => 108, 'logged_in' => true, 'approved_users' => array( 108 => true ), 'capabilities' => array( 'manage_options' => true ) ),
		'item'      => legacy_policy_matrix_item( array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"linked"}' ) ),
		'expected'  => array( 'edit' => true, 'delete' => true, 'share' => true ),
	),
	array(
		'name'     => 'item.writability.lms_owned_returns_managed_error',
		'operation' => 'item.writable',
		'item'      => legacy_policy_matrix_item( array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"owned"}' ) ),
		'expected'  => array( 'wp_error' => true, 'error_code' => 'library_item_managed_by_lms', 'status' => 409, 'managed_by' => 'lms', 'lms_course_id' => 901 ),
	),
	array(
		'name'     => 'item.writability.lms_linked_standalone_returns_true',
		'operation' => 'item.writable',
		'item'      => legacy_policy_matrix_item( array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"linked"}' ) ),
		'expected'  => true,
	),
	array(
		'name'       => 'collection.manage_share.approved_owner',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ) ),
		'collection'  => legacy_policy_matrix_collection(),
		'expected'    => array( 'manage' => true, 'share' => true ),
	),
	array(
		'name'       => 'collection.manage_share.approved_group_manager',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 105, 'logged_in' => true, 'approved_users' => array( 105 => true ), 'group_admins' => array( 301 => array( 105 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => true, 'share' => true ),
	),
	array(
		'name'       => 'collection.manage_share.direct_grant_denied_without_fallback',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 103, 'logged_in' => true, 'approved_users' => array( 103 => true ), 'shared_access_grants' => array( 'collection' => array( 801 => array( 103 => true ) ) ) ),
		'collection'  => legacy_policy_matrix_collection(),
		'expected'    => array( 'manage' => false, 'share' => false ),
		'calls'       => array( 'shared_access' => 0 ),
	),
	array(
		'name'       => 'collection.manage_share.token_only_denied',
		'operation'   => 'collection.mutations',
		// The real collection helpers accept no bearer-credential parameter.
		'state'       => array( 'user_id' => 103, 'logged_in' => true, 'approved_users' => array( 103 => true ) ),
		'collection'  => legacy_policy_matrix_collection(),
		'expected'    => array( 'manage' => false, 'share' => false ),
	),
	array(
		'name'       => 'collection.manage_share.ordinary_group_member_denied',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 104, 'logged_in' => true, 'approved_users' => array( 104 => true ), 'group_members' => array( 301 => array( 104 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => false, 'share' => false ),
	),
	array(
		'name'       => 'collection.manage_share.group_author_demoted_denied',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ), 'group_members' => array( 301 => array( 201 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => false, 'share' => false ),
	),
	array(
		'name'       => 'collection.manage_share.group_author_removed_denied',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => false, 'share' => false ),
	),
	array(
		'name'       => 'collection.manage_share.group_moderator_not_author_allowed',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 106, 'logged_in' => true, 'approved_users' => array( 106 => true ), 'group_mods' => array( 301 => array( 106 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => true, 'share' => true ),
	),
	array(
		'name'       => 'collection.manage_share.group_editor_allowed',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 108, 'logged_in' => true, 'approved_users' => array( 108 => true ), 'capabilities' => array( 'edit_others_posts' => true ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'manage' => true, 'share' => true ),
	),
	array(
		'name'       => 'collection.read.group_author_demoted_retained',
		'operation'   => 'collection.read',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ), 'group_members' => array( 301 => array( 201 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'read' => true ),
	),
	array(
		'name'       => 'collection.read.group_author_removed_retained',
		'operation'   => 'collection.read',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'read' => true ),
	),
	array(
		'name'       => 'collection.read.group_ordinary_member_denied',
		'operation'   => 'collection.read',
		'state'       => array( 'user_id' => 104, 'logged_in' => true, 'approved_users' => array( 104 => true ), 'group_members' => array( 301 => array( 104 => true ) ) ),
		'collection'  => legacy_policy_matrix_collection( array( 'bp_group_id' => 301 ) ),
		'expected'    => array( 'read' => false ),
	),
	array(
		'name'       => 'collection.read.personal_author_retained',
		'operation'   => 'collection.read',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => true ) ),
		'collection'  => legacy_policy_matrix_collection(),
		'expected'    => array( 'read' => true ),
	),
	array(
		'name'       => 'collection.manage_share.pending_owner_still_allowed_after_approval_check',
		'operation'   => 'collection.mutations',
		'state'       => array( 'user_id' => 201, 'logged_in' => true, 'approved_users' => array( 201 => false ) ),
		'collection'  => legacy_policy_matrix_collection(),
		'expected'    => array( 'manage' => true, 'share' => true ),
		'calls'       => array( 'iarf_approval' => 2, 'current_user_can' => 0 ),
	),
);

foreach ( $matrix as $scenario ) {
	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$operation = $scenario['operation'];

	if ( 'item.access' === $operation ) {
		$credential = '';
		if ( 'exact' === ( $scenario['credential'] ?? '' ) ) {
			$credential = $opaque_share_fixture;
		} elseif ( 'inexact' === ( $scenario['credential'] ?? '' ) ) {
			$credential = 'different-matrix-credential';
		}
		$result = free_library_can_user_access_item( $scenario['item'], $scenario['type'] ?? 'view', $credential );
	} elseif ( 'item.mutations' === $operation ) {
		$result = array(
			'edit'   => free_library_user_can_edit_item( $scenario['item'] ),
			'delete' => free_library_user_can_delete_item( $scenario['item'] ),
			'share'  => free_library_user_can_share_item( $scenario['item'] ),
		);
	} elseif ( 'item.writable' === $operation ) {
		$result = legacy_policy_matrix_normalize_result( free_library_assert_item_library_writable( $scenario['item'] ) );
	} elseif ( 'collection.mutations' === $operation ) {
		$result = array(
			'manage' => free_library_user_can_manage_collection( $scenario['collection'] ),
			'share'  => free_library_user_can_share_collection( $scenario['collection'] ),
		);
	} elseif ( 'collection.read' === $operation ) {
		$result = array(
			'read' => function_exists( 'free_library_user_can_read_collection' ) && free_library_user_can_read_collection( $scenario['collection'] ),
		);
	} else {
		legacy_policy_matrix_assert( false, $scenario['name'], 'unknown operation' );
		continue;
	}

	legacy_policy_matrix_assert( $scenario['expected'] === $result, $scenario['name'], $operation );
	foreach ( $scenario['calls'] ?? array() as $call => $expected_count ) {
		legacy_policy_matrix_assert(
			(int) $expected_count === (int) ( $GLOBALS['legacy_policy_matrix']['calls'][ $call ] ?? -1 ),
			$scenario['name'],
			'call-count:' . $call
		);
	}

	if ( 'item.access' === $operation && 'view' === ( $scenario['type'] ?? 'view' ) ) {
		$legacy_calls = $GLOBALS['legacy_policy_matrix']['calls'];
		legacy_policy_matrix_reset( $scenario['state'] ?? array() );
		$decision = Free_Library_Policy_Service::decide_item_metadata_view( $scenario['item'], $credential );
		legacy_policy_matrix_assert( is_array( $decision ), $scenario['name'], 'decision-shape' );
		legacy_policy_matrix_assert( $scenario['expected'] === $decision['allowed'], $scenario['name'], 'decision-parity' );
		legacy_policy_matrix_assert(
			array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $decision ),
			$scenario['name'],
			'decision-keys'
		);
		$expected_principal_kind = (int) ( $scenario['state']['user_id'] ?? 0 ) > 0 ? 'wp_user' : 'anonymous';
		$expected_credential_present = '' !== $credential;
		legacy_policy_matrix_assert( 1 === $decision['schema_version'], $scenario['name'], 'schema-version' );
		legacy_policy_matrix_assert( 'metadata.view' === $decision['operation'], $scenario['name'], 'operation-name' );
		legacy_policy_matrix_assert(
			array( 'kind' => 'item', 'id' => 501 ) === $decision['subject'],
			$scenario['name'],
			'subject-reference'
		);
		legacy_policy_matrix_assert(
			array( 'kind' => $expected_principal_kind ) === $decision['principal'],
			$scenario['name'],
			'principal-reference'
		);
		legacy_policy_matrix_assert(
			'view' === $decision['factors']['legacy_access_type']
				&& $expected_credential_present === $decision['factors']['credential_present'],
			$scenario['name'],
			'fixed-factors'
		);
		if ( isset( $scenario['projection_kind'] ) ) {
			legacy_policy_matrix_assert( $scenario['projection_kind'] === $decision['factors']['projection_kind'], $scenario['name'], 'projection-kind' );
		}
		legacy_policy_matrix_assert(
			array(
				'code' => $scenario['metadata_reason'] ?? ( $scenario['expected'] ? 'legacy_item_metadata_allowed' : 'legacy_item_metadata_denied' ),
			) === $decision['reason'],
			$scenario['name'],
			'reason-code'
		);
		legacy_policy_matrix_assert(
			array(
				'kind'    => $expected_credential_present ? 'share_token' : 'none',
				'present' => $expected_credential_present,
			) === $decision['credential'],
			$scenario['name'],
			'credential-record'
		);
		legacy_policy_matrix_assert( array( 'scope' => 'none' ) === $decision['cache'], $scenario['name'], 'cache-scope' );
		legacy_policy_matrix_assert(
			'canonical_policy_service.item_access' === $decision['authority'],
			$scenario['name'],
			'authority-name'
		);
		$legacy_profile = $legacy_calls;
		$diagnostic_profile = $GLOBALS['legacy_policy_matrix']['calls'];
		unset( $legacy_profile['get_current_user_id'], $diagnostic_profile['get_current_user_id'] );
		legacy_policy_matrix_assert( $legacy_profile === $diagnostic_profile, $scenario['name'], 'read-profile-parity' );
		legacy_policy_matrix_assert(
			( (int) ( $legacy_calls['get_current_user_id'] ?? 0 ) + 1 ) === (int) ( $GLOBALS['legacy_policy_matrix']['calls']['get_current_user_id'] ?? 0 ),
			$scenario['name'],
			'principal-read-after-authority'
		);
	}
}

foreach (
	array(
		'absent' => '{"lms_course_id":902}',
		'null'   => '{"lms_course_id":902,"lms_sync_mode":null}',
		'empty'  => '{"lms_course_id":902,"lms_sync_mode":""}',
	) as $sync_mode_shape => $extra_data
) {
	legacy_policy_matrix_reset();
	$decision = Free_Library_Policy_Service::decide_item_index(
		legacy_policy_matrix_item(
			array(
				'visibility'   => 'public',
				'access_level' => 'public',
				'lms_mode'     => 1,
				'extra_data'   => $extra_data,
			)
		)
	);
	legacy_policy_matrix_assert( false === $decision['allowed'], 'item.index.lms_sync_mode_' . $sync_mode_shape, 'ambiguous-denies' );
	legacy_policy_matrix_assert( 'ambiguous' === $decision['factors']['projection_kind'], 'item.index.lms_sync_mode_' . $sync_mode_shape, 'ambiguous-factor' );
	legacy_policy_matrix_assert( array( 'code' => 'item_index_lms_ambiguous' ) === $decision['reason'], 'item.index.lms_sync_mode_' . $sync_mode_shape, 'ambiguous-reason' );
}

$discover_matrix = array(
	array(
		'name'     => 'item.discover.public_allowed',
		'item'     => legacy_policy_matrix_item(),
		'expected' => true,
	),
	array(
		'name'     => 'item.discover.members_only_anonymous_denied',
		'state'    => array( 'options' => array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' ) ),
		'item'     => legacy_policy_matrix_item(),
		'expected' => false,
	),
);

foreach ( $discover_matrix as $scenario ) {
	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$legacy_result = free_library_can_user_access_item( $scenario['item'], 'view', '' );
	$legacy_calls = $GLOBALS['legacy_policy_matrix']['calls'];
	legacy_policy_matrix_assert( $scenario['expected'] === $legacy_result, $scenario['name'], 'legacy-parity-fixture' );

	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$decision = Free_Library_Policy_Service::decide_item_discover( $scenario['item'] );
	legacy_policy_matrix_assert( is_array( $decision ), $scenario['name'], 'decision-shape' );
	legacy_policy_matrix_assert( $scenario['expected'] === $decision['allowed'], $scenario['name'], 'decision-parity' );
	legacy_policy_matrix_assert(
		array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $decision ),
		$scenario['name'],
		'decision-keys'
	);
	$expected_principal_kind = (int) ( $scenario['state']['user_id'] ?? 0 ) > 0 ? 'wp_user' : 'anonymous';
	legacy_policy_matrix_assert( 1 === $decision['schema_version'], $scenario['name'], 'schema-version' );
	legacy_policy_matrix_assert( 'discover' === $decision['operation'], $scenario['name'], 'operation-name' );
	legacy_policy_matrix_assert( array( 'kind' => 'item', 'id' => 501 ) === $decision['subject'], $scenario['name'], 'subject-reference' );
	legacy_policy_matrix_assert( array( 'kind' => $expected_principal_kind ) === $decision['principal'], $scenario['name'], 'principal-reference' );
	legacy_policy_matrix_assert(
		array(
			'legacy_access_type' => 'view',
			'projection_kind'    => 'standalone',
			'visibility'         => 'public',
			'access_level'       => 'default',
			'credential_present' => false,
		) === $decision['factors'],
		$scenario['name'],
		'fixed-factors'
	);
	legacy_policy_matrix_assert(
		array( 'code' => $scenario['expected'] ? 'legacy_item_discover_allowed' : 'legacy_item_discover_denied' ) === $decision['reason'],
		$scenario['name'],
		'reason-code'
	);
	legacy_policy_matrix_assert( array( 'kind' => 'none', 'present' => false ) === $decision['credential'], $scenario['name'], 'credential-record' );
	legacy_policy_matrix_assert( array( 'scope' => 'none' ) === $decision['cache'], $scenario['name'], 'cache-scope' );
	legacy_policy_matrix_assert(
		'canonical_policy_service.item_access' === $decision['authority'],
		$scenario['name'],
		'authority-name'
	);
	$legacy_profile = $legacy_calls;
	$diagnostic_profile = $GLOBALS['legacy_policy_matrix']['calls'];
	unset( $legacy_profile['get_current_user_id'], $diagnostic_profile['get_current_user_id'] );
	legacy_policy_matrix_assert( $legacy_profile === $diagnostic_profile, $scenario['name'], 'read-profile-parity' );
	legacy_policy_matrix_assert(
		( (int) ( $legacy_calls['get_current_user_id'] ?? 0 ) + 1 ) === (int) ( $GLOBALS['legacy_policy_matrix']['calls']['get_current_user_id'] ?? 0 ),
		$scenario['name'],
		'principal-read-after-authority'
	);
}

$content_read_matrix = array(
	array(
		'name'     => 'item.content_read.public_allowed',
		'item'     => legacy_policy_matrix_item(),
		'expected' => true,
		'token'    => '',
	),
	array(
		'name'     => 'item.content_read.private_wrong_token_denied',
		'item'     => legacy_policy_matrix_item(
			array(
				'visibility'    => 'private',
				'sharing_token' => $opaque_share_fixture,
			)
		),
		'expected' => false,
		'token'    => 'different-matrix-credential',
	),
	array(
		'name'                  => 'item.content_read.lms_owned.legacy_authority_unavailable',
		'state'                 => array(
			'lms_snapshots'      => array( 901 => array( 'course' => array( 'access_mode' => 'members' ) ) ),
			'lms_content_users'  => array( 901 => array( 0 => true ) ),
			'lms_overview_users' => array( 901 => array( 0 => false ) ),
		),
		'item'                  => legacy_policy_matrix_item(
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":901,"lms_sync_mode":"owned"}',
			)
		),
		'expected'              => false,
		'token'                 => '',
		'projection_kind'       => 'owned',
		'expected_legacy_calls' => array(
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
		'expected_calls'        => array(
			'lms_snapshot'       => 0,
			'lms_language_table' => 0,
			'lms_translator'     => 0,
			'lms_overview'       => 0,
			'lms_content'        => 0,
		),
	),
);

foreach ( $content_read_matrix as $scenario ) {
	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$legacy_result = free_library_can_user_access_item( $scenario['item'], 'download', $scenario['token'] );
	$legacy_calls = $GLOBALS['legacy_policy_matrix']['calls'];
	legacy_policy_matrix_assert( $scenario['expected'] === $legacy_result, $scenario['name'], 'legacy-parity-fixture' );
	foreach ( $scenario['expected_legacy_calls'] ?? array() as $call => $expected_count ) {
		$actual_legacy_call_count   = (int) ( $legacy_calls[ $call ] ?? -1 );
		$expected_legacy_call_count = (int) $expected_count;
		legacy_policy_matrix_assert(
			$expected_legacy_call_count === $actual_legacy_call_count,
			$scenario['name'],
			'legacy-action-profile:' . $call
		);
	}

	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$decision = Free_Library_Policy_Service::decide_item_content_read( $scenario['item'], $scenario['token'] );
	legacy_policy_matrix_assert( is_array( $decision ), $scenario['name'], 'decision-shape' );
	legacy_policy_matrix_assert( $scenario['expected'] === $decision['allowed'], $scenario['name'], 'decision-parity' );
	legacy_policy_matrix_assert(
		array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $decision ),
		$scenario['name'],
		'decision-keys'
	);
	$expected_principal_kind = (int) ( $scenario['state']['user_id'] ?? 0 ) > 0 ? 'wp_user' : 'anonymous';
	$expected_credential_present = '' !== $scenario['token'];
	legacy_policy_matrix_assert( 1 === $decision['schema_version'], $scenario['name'], 'schema-version' );
	legacy_policy_matrix_assert( 'content.read' === $decision['operation'], $scenario['name'], 'operation-name' );
	legacy_policy_matrix_assert( array( 'kind' => 'item', 'id' => 501 ) === $decision['subject'], $scenario['name'], 'subject-reference' );
	legacy_policy_matrix_assert( array( 'kind' => $expected_principal_kind ) === $decision['principal'], $scenario['name'], 'principal-reference' );
	legacy_policy_matrix_assert(
		array(
			'legacy_access_type' => 'download',
			'projection_kind'    => $scenario['projection_kind'] ?? 'standalone',
			'visibility'         => $scenario['item']->visibility,
			'access_level'       => 'default',
			'credential_present' => $expected_credential_present,
		) === $decision['factors'],
		$scenario['name'],
		'fixed-factors'
	);
	legacy_policy_matrix_assert(
		array( 'code' => $scenario['expected'] ? 'legacy_item_content_read_allowed' : 'legacy_item_content_read_denied' ) === $decision['reason'],
		$scenario['name'],
		'reason-code'
	);
	legacy_policy_matrix_assert(
		array(
			'kind'    => $expected_credential_present ? 'share_token' : 'none',
			'present' => $expected_credential_present,
		) === $decision['credential'],
		$scenario['name'],
		'credential-record'
	);
	legacy_policy_matrix_assert( array( 'scope' => 'none' ) === $decision['cache'], $scenario['name'], 'cache-scope' );
	legacy_policy_matrix_assert(
		'canonical_policy_service.item_access' === $decision['authority'],
		$scenario['name'],
		'authority-name'
	);
	$legacy_profile = $legacy_calls;
	$diagnostic_profile = $GLOBALS['legacy_policy_matrix']['calls'];
	unset( $legacy_profile['get_current_user_id'], $diagnostic_profile['get_current_user_id'] );
	legacy_policy_matrix_assert( $legacy_profile === $diagnostic_profile, $scenario['name'], 'read-profile-parity' );
	legacy_policy_matrix_assert(
		( (int) ( $legacy_calls['get_current_user_id'] ?? 0 ) + 1 ) === (int) ( $GLOBALS['legacy_policy_matrix']['calls']['get_current_user_id'] ?? 0 ),
		$scenario['name'],
		'principal-read-after-authority'
	);
	foreach ( $scenario['expected_calls'] ?? array() as $call => $expected_count ) {
		legacy_policy_matrix_assert(
			(int) $expected_count === (int) ( $GLOBALS['legacy_policy_matrix']['calls'][ $call ] ?? -1 ),
			$scenario['name'],
			'action-profile:' . $call
		);
	}
}

$content_download_matrix = $content_read_matrix;
foreach ( $content_download_matrix as $scenario ) {
	$scenario['name'] = str_replace( '.content_read.', '.content_download.', $scenario['name'] );
	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$legacy_result = free_library_can_user_access_item( $scenario['item'], 'download', $scenario['token'] );
	$legacy_calls = $GLOBALS['legacy_policy_matrix']['calls'];
	legacy_policy_matrix_assert( $scenario['expected'] === $legacy_result, $scenario['name'], 'legacy-parity-fixture' );

	legacy_policy_matrix_reset( $scenario['state'] ?? array() );
	$decision = Free_Library_Policy_Service::decide_item_content_download( $scenario['item'], $scenario['token'] );
	legacy_policy_matrix_assert( is_array( $decision ), $scenario['name'], 'decision-shape' );
	legacy_policy_matrix_assert( $scenario['expected'] === $decision['allowed'], $scenario['name'], 'decision-parity' );
	legacy_policy_matrix_assert(
		array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $decision ),
		$scenario['name'],
		'decision-keys'
	);
	$expected_principal_kind = (int) ( $scenario['state']['user_id'] ?? 0 ) > 0 ? 'wp_user' : 'anonymous';
	$expected_credential_present = '' !== $scenario['token'];
	legacy_policy_matrix_assert( 1 === $decision['schema_version'], $scenario['name'], 'schema-version' );
	legacy_policy_matrix_assert( 'content.download' === $decision['operation'], $scenario['name'], 'operation-name' );
	legacy_policy_matrix_assert( array( 'kind' => 'item', 'id' => 501 ) === $decision['subject'], $scenario['name'], 'subject-reference' );
	legacy_policy_matrix_assert( array( 'kind' => $expected_principal_kind ) === $decision['principal'], $scenario['name'], 'principal-reference' );
	legacy_policy_matrix_assert(
		array(
			'legacy_access_type' => 'download',
			'projection_kind'    => $scenario['projection_kind'] ?? 'standalone',
			'visibility'         => $scenario['item']->visibility,
			'access_level'       => 'default',
			'credential_present' => $expected_credential_present,
		) === $decision['factors'],
		$scenario['name'],
		'fixed-factors'
	);
	legacy_policy_matrix_assert(
		array( 'code' => $scenario['expected'] ? 'legacy_item_content_download_allowed' : 'legacy_item_content_download_denied' ) === $decision['reason'],
		$scenario['name'],
		'reason-code'
	);
	legacy_policy_matrix_assert(
		array(
			'kind'    => $expected_credential_present ? 'share_token' : 'none',
			'present' => $expected_credential_present,
		) === $decision['credential'],
		$scenario['name'],
		'credential-record'
	);
	legacy_policy_matrix_assert( array( 'scope' => 'none' ) === $decision['cache'], $scenario['name'], 'cache-scope' );
	legacy_policy_matrix_assert(
		'canonical_policy_service.item_access' === $decision['authority'],
		$scenario['name'],
		'authority-name'
	);
	$legacy_profile = $legacy_calls;
	$diagnostic_profile = $GLOBALS['legacy_policy_matrix']['calls'];
	unset( $legacy_profile['get_current_user_id'], $diagnostic_profile['get_current_user_id'] );
	legacy_policy_matrix_assert( $legacy_profile === $diagnostic_profile, $scenario['name'], 'read-profile-parity' );
	legacy_policy_matrix_assert(
		( (int) ( $legacy_calls['get_current_user_id'] ?? 0 ) + 1 ) === (int) ( $GLOBALS['legacy_policy_matrix']['calls']['get_current_user_id'] ?? 0 ),
		$scenario['name'],
		'principal-read-after-authority'
	);
	foreach ( $scenario['expected_calls'] ?? array() as $call => $expected_count ) {
		legacy_policy_matrix_assert(
			(int) $expected_count === (int) ( $GLOBALS['legacy_policy_matrix']['calls'][ $call ] ?? -1 ),
			$scenario['name'],
			'action-profile:' . $call
		);
	}
}

$group_item = legacy_policy_matrix_item( array( 'visibility' => 'private' ) );
legacy_policy_matrix_reset(
	array(
		'user_id'      => 410,
		'logged_in'    => true,
		'approved_users' => array( 410 => true ),
		'item_groups' => array( 501 => array( 301 => true, 302 => true, 303 => true ) ),
		'group_members' => array( 302 => array( 410 => true ) ),
		'group_admins'  => array( 301 => array( 410 => true ), 302 => array( 410 => false ), 303 => array( 410 => true ) ),
	)
);
$first_success_result = free_library_can_user_access_item( $group_item, 'view' );
legacy_policy_matrix_assert( true === $first_success_result, 'item.group-adapter.first-success', 'allowed' );
legacy_policy_matrix_assert(
	array( 'admin:301', 'member:301' ) === $GLOBALS['legacy_policy_matrix']['group_events'],
	'item.group-adapter.first-success',
	'admin-member-order-and-short-circuit'
);

legacy_policy_matrix_reset(
	array(
		'user_id'       => 411,
		'logged_in'     => true,
		'approved_users' => array( 411 => true ),
		'item_groups'   => array( 501 => array( 301 => true, 302 => true, 303 => true ) ),
		'group_members' => array( 302 => array( 411 => true ) ),
		'group_admins'  => array(),
	)
);
$later_success_result = free_library_can_user_access_item( $group_item, 'view' );
legacy_policy_matrix_assert( true === $later_success_result, 'item.group-adapter.multiple-groups', 'allowed' );
legacy_policy_matrix_assert(
	array( 'admin:301', 'member:301', 'admin:302', 'member:302' ) === $GLOBALS['legacy_policy_matrix']['group_events'],
	'item.group-adapter.multiple-groups',
	'admin-member-order-and-db-order'
);

foreach ( array( 'error', 'empty', 'malformed' ) as $group_lookup_mode ) {
	$group_failure_has_later_grant = 'empty' !== $group_lookup_mode;
	legacy_policy_matrix_reset(
		array(
			'user_id'                 => 412,
			'logged_in'               => true,
			'approved_users'          => array( 412 => true ),
			'item_groups'             => array( 501 => array( 301 => true ) ),
			'group_members'           => array( 301 => array( 412 => true ) ),
			'collection_share_grants' => $group_failure_has_later_grant ? array( 501 => array( 101 => array( 412 => true ) ) ) : array(),
			'item_group_result'       => $group_lookup_mode,
		)
	);
	$legacy_group_lookup_result = free_library_can_user_access_item( $group_item, 'view' );
	legacy_policy_matrix_assert( false === $legacy_group_lookup_result, 'item.group-adapter.lookup-' . $group_lookup_mode, 'legacy-denies' );
	legacy_policy_matrix_assert( 1 === $GLOBALS['legacy_policy_matrix']['calls']['item_group_lookup'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'one-lookup' );
	legacy_policy_matrix_assert( array() === $GLOBALS['legacy_policy_matrix']['group_events'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'no-host-call' );
	legacy_policy_matrix_assert(
		( 'error' === $group_lookup_mode ? 'synthetic group lookup failure' : '' ) === $GLOBALS['wpdb']->group_lookup_diagnostic,
		'item.group-adapter.lookup-' . $group_lookup_mode,
		'query-error-shape'
	);

	legacy_policy_matrix_reset(
		array(
			'user_id'                 => 412,
			'logged_in'               => true,
			'approved_users'          => array( 412 => true ),
			'item_groups'             => array( 501 => array( 301 => true ) ),
			'group_members'           => array( 301 => array( 412 => true ) ),
			'collection_share_grants' => $group_failure_has_later_grant ? array( 501 => array( 101 => array( 412 => true ) ) ) : array(),
			'item_group_result'       => $group_lookup_mode,
		)
	);
	$lookup_decision = Free_Library_Policy_Service::decide_item_metadata_view( $group_item );
	legacy_policy_matrix_assert( false === $lookup_decision['allowed'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'decision-denies' );

	$expected_group_reason = 'empty' === $group_lookup_mode ? 'legacy_item_metadata_denied' : 'legacy_item_metadata_unavailable';
	legacy_policy_matrix_assert( array( 'code' => $expected_group_reason ) === $lookup_decision['reason'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'metadata-reason' );
	legacy_policy_matrix_assert( array() === $GLOBALS['legacy_policy_matrix']['group_events'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'decision-no-host-call' );

	$expected_collection_grant_reads = 'empty' === $group_lookup_mode ? 1 : 0;
	legacy_policy_matrix_assert( $expected_collection_grant_reads === $GLOBALS['legacy_policy_matrix']['policy_reads']['collection_grant'], 'item.group-adapter.lookup-' . $group_lookup_mode, 'failure-stops-later-grant' );
}

$native_unavailable_cases = array(
	'item_grant'       => array(
		'user_id'      => 414,
		'share_token'  => '',
		'faults'       => array( 'item_grant' => 'driver' ),
		'overrides'    => array(
			'item_groups'   => array( 501 => array( 301 => true ) ),
			'group_members' => array( 301 => array( 414 => true ) ),
		),
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 0,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
	'collection_token' => array(
		'user_id'      => 415,
		'share_token'  => 'unavailable-collection-token',
		'faults'       => array( 'collection_token' => 'driver' ),
		'overrides'    => array(
			'item_group_result'       => 'empty',
			'collection_share_grants' => array( 501 => array( 101 => array( 415 => true ) ) ),
		),
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 1,
			'collection_grant' => 0,
		),
	),
	'collection_grant' => array(
		'user_id'      => 416,
		'share_token'  => '',
		'faults'       => array( 'collection_grant' => 'driver' ),
		'overrides'    => array( 'item_group_result' => 'empty' ),
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 0,
			'collection_grant' => 1,
		),
	),
);
foreach ( $native_unavailable_cases as $kind => $case ) {
	$state = array_merge(
		array(
			'user_id'            => $case['user_id'],
			'logged_in'          => true,
			'approved_users'     => array( $case['user_id'] => true ),
			'policy_read_faults' => $case['faults'],
		),
		$case['overrides']
	);
	legacy_policy_matrix_reset( $state );
	$legacy_result = free_library_can_user_access_item( $group_item, 'view', $case['share_token'] );
	legacy_policy_matrix_assert( false === $legacy_result, 'item.metadata-unavailable.' . $kind, 'legacy-bool-denies' );
	legacy_policy_matrix_assert( $case['policy_reads'] === $GLOBALS['legacy_policy_matrix']['policy_reads'], 'item.metadata-unavailable.' . $kind, 'legacy-stops-at-failed-native-evidence' );

	legacy_policy_matrix_reset( $state );
	$decision = Free_Library_Policy_Service::decide_item_metadata_view( $group_item, $case['share_token'] );
	legacy_policy_matrix_assert( false === $decision['allowed'], 'item.metadata-unavailable.' . $kind, 'decision-denies' );
	legacy_policy_matrix_assert( array( 'code' => 'legacy_item_metadata_unavailable' ) === $decision['reason'], 'item.metadata-unavailable.' . $kind, 'metadata-unavailable-reason' );
	legacy_policy_matrix_assert( $case['policy_reads'] === $GLOBALS['legacy_policy_matrix']['policy_reads'], 'item.metadata-unavailable.' . $kind, 'decision-stops-at-failed-native-evidence' );
	$decision_strings = array();
	array_walk_recursive(
		$decision,
		static function ( $value ) use ( &$decision_strings ): void {
			if ( is_string( $value ) ) {
				$decision_strings[] = $value;
			}
		}
	);
	$decision_text          = implode( ' ', $decision_strings );
	$credential_is_redacted = '' === $case['share_token'] || false === strpos( $decision_text, $case['share_token'] );
	legacy_policy_matrix_assert( false === strpos( $decision_text, 'Synthetic native policy read failure' ) && $credential_is_redacted, 'item.metadata-unavailable.' . $kind, 'diagnostic-and-credential-redacted' );
}

$clean_empty_read_cases = array(
	'item_grant'       => array(
		'share_token'  => '',
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 0,
			'collection_grant' => 1,
		),
	),
	'collection_token' => array(
		'share_token'  => 'clean-empty-collection-token',
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 1,
			'collection_grant' => 1,
		),
	),
	'collection_grant' => array(
		'share_token'  => '',
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 0,
			'collection_grant' => 1,
		),
	),
);
foreach ( $clean_empty_read_cases as $kind => $case ) {
	legacy_policy_matrix_reset(
		array(
			'user_id'           => 419,
			'logged_in'         => true,
			'approved_users'    => array( 419 => true ),
			'item_group_result' => 'empty',
		)
	);
	$clean_empty_decision = Free_Library_Policy_Service::decide_item_metadata_view( $group_item, $case['share_token'] );
	legacy_policy_matrix_assert(
		false === $clean_empty_decision['allowed'] && array( 'code' => 'legacy_item_metadata_denied' ) === $clean_empty_decision['reason'],
		'item.metadata-clean-empty.' . $kind,
		'empty-is-denied-not-unavailable'
	);
	legacy_policy_matrix_assert( $case['policy_reads'] === $GLOBALS['legacy_policy_matrix']['policy_reads'], 'item.metadata-clean-empty.' . $kind, 'only-expected-native-families-read' );
}

$valid_policy_controls = array(
	'owner'        => array(
		'item'         => $group_item,
		'share_token'  => '',
		'state'        => array(
			'user_id'        => 101,
			'logged_in'      => true,
			'approved_users' => array( 101 => true ),
		),
		'policy_reads' => array(
			'item_grant'       => 0,
			'groups'           => 0,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
	'direct_token' => array(
		'item'         => legacy_policy_matrix_item(
			array(
				'visibility'    => 'private',
				'sharing_token' => $opaque_share_fixture,
			)
		),
		'share_token'  => $opaque_share_fixture,
		'state'        => array(),
		'policy_reads' => array(
			'item_grant'       => 0,
			'groups'           => 0,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
	'editor'       => array(
		'item'         => $group_item,
		'share_token'  => '',
		'state'        => array(
			'user_id'        => 424,
			'logged_in'      => true,
			'approved_users' => array( 424 => true ),
			'capabilities'   => array( 'edit_others_posts' => true ),
		),
		'policy_reads' => array(
			'item_grant'       => 0,
			'groups'           => 0,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
	'direct_grant' => array(
		'item'         => $group_item,
		'share_token'  => '',
		'state'        => array(
			'user_id'              => 425,
			'logged_in'            => true,
			'approved_users'       => array( 425 => true ),
			'shared_access_grants' => array( 'item' => array( 501 => array( 425 => true ) ) ),
		),
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 0,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
	'group'        => array(
		'item'         => $group_item,
		'share_token'  => '',
		'state'        => array(
			'user_id'        => 426,
			'logged_in'      => true,
			'approved_users' => array( 426 => true ),
			'item_groups'    => array( 501 => array( 301 => true ) ),
			'group_members'  => array( 301 => array( 426 => true ) ),
		),
		'policy_reads' => array(
			'item_grant'       => 1,
			'groups'           => 1,
			'collection_token' => 0,
			'collection_grant' => 0,
		),
	),
);
foreach ( $valid_policy_controls as $name => $control ) {
	legacy_policy_matrix_reset( $control['state'] );
	$decision = Free_Library_Policy_Service::decide_item_metadata_view( $control['item'], $control['share_token'] );
	legacy_policy_matrix_assert( true === $decision['allowed'] && array( 'code' => 'legacy_item_metadata_allowed' ) === $decision['reason'], 'item.metadata-control.' . $name, 'independent-allow-remains-valid' );
	legacy_policy_matrix_assert( $control['policy_reads'] === $GLOBALS['legacy_policy_matrix']['policy_reads'], 'item.metadata-control.' . $name, 'no-speculative-fallback-reads' );
}

legacy_policy_matrix_reset(
	array(
		'user_id'                 => 420,
		'logged_in'               => true,
		'approved_users'          => array( 420 => true ),
		'item_group_result'       => 'empty',
		'collection_share_grants' => array( 501 => array( 101 => array( 420 => true ) ) ),
	)
);
$collection_grant_allowed = Free_Library_Policy_Service::decide_item_metadata_view( $group_item );
legacy_policy_matrix_assert( true === $collection_grant_allowed['allowed'] && array( 'code' => 'legacy_item_metadata_allowed' ) === $collection_grant_allowed['reason'], 'item.metadata-collection-grant.allow', 'valid-grant-still-allows' );
legacy_policy_matrix_assert(
	array(
		'item_grant'       => 1,
		'groups'           => 1,
		'collection_token' => 0,
		'collection_grant' => 1,
	) === $GLOBALS['legacy_policy_matrix']['policy_reads'],
	'item.metadata-collection-grant.allow',
	'only-required-read-families-observed'
);

$legacy_operation_failure_cases = array(
	'discover'         => array(
		'method' => 'decide_item_discover',
		'reason' => 'legacy_item_discover_denied',
	),
	'content.read'     => array(
		'method' => 'decide_item_content_read',
		'reason' => 'legacy_item_content_read_denied',
	),
	'content.download' => array(
		'method' => 'decide_item_content_download',
		'reason' => 'legacy_item_content_download_denied',
	),
);
foreach ( $legacy_operation_failure_cases as $operation => $case ) {
	legacy_policy_matrix_reset(
		array(
			'user_id'            => 421,
			'logged_in'          => true,
			'approved_users'     => array( 421 => true ),
			'policy_read_faults' => array( 'item_grant' => 'driver' ),
		)
	);
	$failed_operation = 'decide_item_discover' === $case['method']
		? Free_Library_Policy_Service::decide_item_discover( $group_item )
		: Free_Library_Policy_Service::{$case['method']}( $group_item );
	legacy_policy_matrix_assert(
		false === $failed_operation['allowed'] && array( 'code' => $case['reason'] ) === $failed_operation['reason'],
		'item.legacy-operation-unavailable.' . $operation,
		'operation-envelope-remains-denied'
	);
}

legacy_policy_matrix_reset(
	array(
		'user_id'                  => 417,
		'logged_in'                => true,
		'approved_users'           => array( 417 => true ),
		'throw_policy_suppression' => true,
	)
);
$suppression_legacy = free_library_can_user_access_item( $group_item, 'view' );
legacy_policy_matrix_assert( false === $suppression_legacy, 'item.metadata-unavailable.suppression', 'legacy-bool-denies' );
legacy_policy_matrix_reset(
	array(
		'user_id'                  => 417,
		'logged_in'                => true,
		'approved_users'           => array( 417 => true ),
		'throw_policy_suppression' => true,
	)
);
$suppression_decision = Free_Library_Policy_Service::decide_item_metadata_view( $group_item );
legacy_policy_matrix_assert( false === $suppression_decision['allowed'] && array( 'code' => 'legacy_item_metadata_unavailable' ) === $suppression_decision['reason'], 'item.metadata-unavailable.suppression', 'uncertain-suppression-is-unavailable' );

legacy_policy_matrix_reset( array( 'throw_get_userdata' => true ) );
$explicit_exception = Free_Library_Policy_Service::decide_item_metadata_view( $group_item, '', 418 );
legacy_policy_matrix_assert(
	false === $explicit_exception['allowed'] && array( 'code' => 'legacy_item_metadata_unavailable' ) === $explicit_exception['reason'],
	'item.metadata-unavailable.explicit-principal-exception',
	'exception-is-unavailable'
);

$group_operation_cases = array(
	'metadata.view' => array( 'legacy_type' => 'view', 'decision' => 'metadata.view' ),
	'discover' => array( 'legacy_type' => 'view', 'decision' => 'discover' ),
	'content.read' => array( 'legacy_type' => 'download', 'decision' => 'content.read' ),
	'content.download' => array( 'legacy_type' => 'download', 'decision' => 'content.download' ),
);
foreach ( $group_operation_cases as $operation => $case ) {
	$group_state = array(
		'user_id'       => 413,
		'logged_in'     => true,
		'approved_users' => array( 413 => true ),
		'item_groups'   => array( 501 => array( 301 => true ) ),
		'group_members' => array( 301 => array( 413 => true ) ),
	);
	legacy_policy_matrix_reset( $group_state );
	$legacy_operation_result = free_library_can_user_access_item( $group_item, $case['legacy_type'], '' );
	$legacy_operation_calls = $GLOBALS['legacy_policy_matrix']['calls'];
	legacy_policy_matrix_reset( $group_state );
	switch ( $operation ) {
		case 'metadata.view':
			$operation_decision = Free_Library_Policy_Service::decide_item_metadata_view( $group_item );
			break;
		case 'discover':
			$operation_decision = Free_Library_Policy_Service::decide_item_discover( $group_item );
			break;
		case 'content.read':
			$operation_decision = Free_Library_Policy_Service::decide_item_content_read( $group_item );
			break;
		default:
			$operation_decision = Free_Library_Policy_Service::decide_item_content_download( $group_item );
			break;
	}
	legacy_policy_matrix_assert( true === $legacy_operation_result && true === $operation_decision['allowed'], 'item.group-adapter.' . $operation, 'allowed-parity' );
	legacy_policy_matrix_assert(
		array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ) === array_keys( $operation_decision ),
		'item.group-adapter.' . $operation,
		'decision-shape'
	);
	legacy_policy_matrix_assert( $case['decision'] === $operation_decision['operation'], 'item.group-adapter.' . $operation, 'operation-name' );
	legacy_policy_matrix_assert( array( 'kind' => 'wp_user' ) === $operation_decision['principal'], 'item.group-adapter.' . $operation, 'principal-shape' );
	legacy_policy_matrix_assert( array( 'admin:301', 'member:301' ) === $GLOBALS['legacy_policy_matrix']['group_events'], 'item.group-adapter.' . $operation, 'admin-member-order' );
	$legacy_profile = $legacy_operation_calls;
	$diagnostic_profile = $GLOBALS['legacy_policy_matrix']['calls'];
	$legacy_principal_reads = (int) ( $legacy_profile['get_current_user_id'] ?? 0 );
	$diagnostic_principal_reads = (int) ( $diagnostic_profile['get_current_user_id'] ?? 0 );
	unset( $legacy_profile['get_current_user_id'], $diagnostic_profile['get_current_user_id'] );
	legacy_policy_matrix_assert( $legacy_profile === $diagnostic_profile, 'item.group-adapter.' . $operation, 'complete-call-profile-parity' );
	legacy_policy_matrix_assert(
		$legacy_principal_reads + 1 === $diagnostic_principal_reads,
		'item.group-adapter.' . $operation,
		'principal-read-after-authority'
	);
}

legacy_policy_matrix_reset( array( 'user_id' => 777, 'logged_in' => true ) );
$hostile_token = 'opaque-hostile-share-token';
$hostile_item = legacy_policy_matrix_item(
	array(
		'visibility'    => 'private',
		'sharing_token' => $hostile_token,
		'extra_data'    => '{"lms_course_id":"not-an-id","provider_path":"/srv/private","course_id":904,"raw":"hostile"}',
	)
);
$hostile_decision = Free_Library_Policy_Service::decide_item_metadata_view( $hostile_item, $hostile_token );
$hostile_serialized = json_encode( $hostile_decision, JSON_THROW_ON_ERROR );
legacy_policy_matrix_assert(
	array( 'kind', 'id' ) === array_keys( $hostile_decision['subject'] )
		&& array( 'kind' ) === array_keys( $hostile_decision['principal'] )
		&& array( 'legacy_access_type', 'projection_kind', 'visibility', 'access_level', 'credential_present' ) === array_keys( $hostile_decision['factors'] )
		&& array( 'code' ) === array_keys( $hostile_decision['reason'] )
		&& array( 'kind', 'present' ) === array_keys( $hostile_decision['credential'] )
		&& array( 'scope' ) === array_keys( $hostile_decision['cache'] ),
	'hostile.redaction',
	'envelope-whitelist'
);
foreach ( array( $hostile_token, 'provider_path', '/srv/private', 'course_id', '904', 'hostile' ) as $forbidden ) {
	legacy_policy_matrix_assert( false === strpos( $hostile_serialized, $forbidden ), 'hostile.redaction', 'forbidden:' . $forbidden );
}
legacy_policy_matrix_assert( 'ambiguous' === $hostile_decision['factors']['projection_kind'], 'hostile.redaction', 'projection-redaction' );
legacy_policy_matrix_assert( true === $hostile_decision['credential']['present'], 'hostile.redaction', 'credential-presence' );

legacy_policy_matrix_reset( array( 'user_id' => 777, 'logged_in' => true ) );
$hostile_discover_decision = Free_Library_Policy_Service::decide_item_discover( $hostile_item );
$hostile_discover_serialized = json_encode( $hostile_discover_decision, JSON_THROW_ON_ERROR );
foreach ( array( $hostile_token, 'provider_path', '/srv/private', 'course_id', '904', 'hostile' ) as $forbidden ) {
	legacy_policy_matrix_assert( false === strpos( $hostile_discover_serialized, $forbidden ), 'hostile.discover.redaction', 'forbidden:' . $forbidden );
}
legacy_policy_matrix_assert( 'discover' === $hostile_discover_decision['operation'], 'hostile.discover.redaction', 'operation-name' );
legacy_policy_matrix_assert( array( 'kind' => 'none', 'present' => false ) === $hostile_discover_decision['credential'], 'hostile.discover.redaction', 'empty-credential' );

legacy_policy_matrix_reset( array( 'user_id' => 777, 'logged_in' => true ) );
$hostile_content_decision = Free_Library_Policy_Service::decide_item_content_read( $hostile_item, $hostile_token );
$hostile_content_serialized = json_encode( $hostile_content_decision, JSON_THROW_ON_ERROR );
foreach ( array( $hostile_token, 'provider_path', '/srv/private', 'course_id', '904', 'hostile' ) as $forbidden ) {
	legacy_policy_matrix_assert( false === strpos( $hostile_content_serialized, $forbidden ), 'hostile.content-read.redaction', 'forbidden:' . $forbidden );
}
legacy_policy_matrix_assert( 'content.read' === $hostile_content_decision['operation'], 'hostile.content-read.redaction', 'operation-name' );
legacy_policy_matrix_assert( 'download' === $hostile_content_decision['factors']['legacy_access_type'], 'hostile.content-read.redaction', 'legacy-access-type' );
legacy_policy_matrix_assert( array( 'kind' => 'share_token', 'present' => true ) === $hostile_content_decision['credential'], 'hostile.content-read.redaction', 'credential-presence' );

legacy_policy_matrix_reset( array( 'user_id' => 777, 'logged_in' => true ) );
$hostile_content_download_decision = Free_Library_Policy_Service::decide_item_content_download( $hostile_item, $hostile_token );
$hostile_content_download_serialized = json_encode( $hostile_content_download_decision, JSON_THROW_ON_ERROR );
foreach ( array( $hostile_token, 'provider_path', '/srv/private', 'course_id', '904', 'hostile' ) as $forbidden ) {
	legacy_policy_matrix_assert( false === strpos( $hostile_content_download_serialized, $forbidden ), 'hostile.content-download.redaction', 'forbidden:' . $forbidden );
}
legacy_policy_matrix_assert( 'content.download' === $hostile_content_download_decision['operation'], 'hostile.content-download.redaction', 'operation-name' );
legacy_policy_matrix_assert( 'download' === $hostile_content_download_decision['factors']['legacy_access_type'], 'hostile.content-download.redaction', 'legacy-access-type' );
legacy_policy_matrix_assert( array( 'kind' => 'share_token', 'present' => true ) === $hostile_content_download_decision['credential'], 'hostile.content-download.redaction', 'credential-presence' );

fwrite( STDOUT, 'PASS: legacy policy matrix (' . ( count( $matrix ) + count( $discover_matrix ) + count( $content_read_matrix ) + count( $content_download_matrix ) ) . " scenarios)\n" );
