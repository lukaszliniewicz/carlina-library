<?php

declare(strict_types=1);

/**
 * Characterizes current optional-integration behavior before policy changes.
 *
 * Each scenario runs in an isolated child PHP process because PHP cannot
 * unload functions or classes. The test therefore observes the real helper
 * fallbacks with optional host, BuddyPress, and LMS symbols genuinely absent
 * or present, rather than simulating their presence in one shared runtime.
 *
 * This characterizes optional integration boundaries. LMS-owned items must
 * fail closed when the versioned gateway is absent, even when the old
 * publication/policy pair exists; a BuddyPress mod signal is not enough
 * for a private-item read unless the membership/admin path also authorizes it.
 * The harness covers only the helper boundary and its controlled integration
 * edges, including the distinct LMS overview and download-content decisions;
 * real WordPress/BuddyPress/LMS bootstrap and capability wiring remain covered
 * by integration and production verification.
 */

const FL_OPTIONAL_INTEGRATION_TIMEOUT_SECONDS = 5.0;

/**
 * Parent-process assertion. Failure detail deliberately contains only a
 * scenario label and structural counter/shape name, never request credentials.
 */
function fl_optional_integration_assert( bool $condition, string $scenario, string $detail ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "FAIL: {$scenario} [{$detail}]\n" );
	exit( 1 );
}

function fl_optional_integration_expected_calls( array $overrides = array() ): array {
	return array_replace(
		array_fill_keys(
			array(
				'current_user_can',
				'get_option',
				'iarf_approval',
				'shared_access',
				'item_group_lookup',
				'group_member',
				'group_admin',
				'group_mod',
				'lms_snapshot',
				'lms_overview',
				'lms_content',
				'lms_language_table',
				'lms_translator',
			),
			0
		),
		$overrides
	);
}

/**
 * Run one mode without placing the mode in a shell command. Child stdin carries
 * a tiny JSON envelope, while proc_open receives an argv array directly.
 */
function fl_optional_integration_run_child( array $scenario ): array {
	$descriptors = array(
		0 => array( 'pipe', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child' ),
		$descriptors,
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	$name = (string) $scenario['name'];
	fl_optional_integration_assert( is_resource( $process ), $name, 'child-process-start' );

	$payload = json_encode( array( 'scenario' => $name ), JSON_THROW_ON_ERROR );
	$written = fwrite( $pipes[0], $payload );
	fl_optional_integration_assert( strlen( $payload ) === $written, $name, 'child-payload-write' );
	fclose( $pipes[0] );

	stream_set_blocking( $pipes[1], false );
	stream_set_blocking( $pipes[2], false );
	$stdout = '';
	$stderr = '';
	$deadline = microtime( true ) + FL_OPTIONAL_INTEGRATION_TIMEOUT_SECONDS;
	$status = proc_get_status( $process );
	$timed_out = false;
	$signaled = is_array( $status ) && ! empty( $status['signaled'] );

	while ( is_array( $status ) && ! empty( $status['running'] ) ) {
		$read = array( $pipes[1], $pipes[2] );
		$write = null;
		$except = null;
		$selected = stream_select( $read, $write, $except, 0, 100000 );
		fl_optional_integration_assert( false !== $selected, $name, 'child-stream-select' );

		foreach ( $read as $stream ) {
			$chunk = stream_get_contents( $stream );
			if ( $stream === $pipes[1] ) {
				$stdout .= $chunk;
			} else {
				$stderr .= $chunk;
			}
		}

		if ( microtime( true ) > $deadline ) {
			$timed_out = true;
			proc_terminate( $process );
			$grace_deadline = microtime( true ) + 1.0;
			do {
				usleep( 10000 );
				$status = proc_get_status( $process );
			} while ( is_array( $status ) && ! empty( $status['running'] ) && microtime( true ) < $grace_deadline );

			if ( is_array( $status ) && ! empty( $status['running'] ) ) {
				proc_terminate( $process, 9 );
			}
			break;
		}

		$status = proc_get_status( $process );
		$signaled = $signaled || ! empty( $status['signaled'] );
	}

	$stdout .= stream_get_contents( $pipes[1] );
	$stderr .= stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	$reported_exit_code = is_array( $status ) ? (int) ( $status['exitcode'] ?? -1 ) : -1;
	if ( -1 === $exit_code && $reported_exit_code >= 0 ) {
		$exit_code = $reported_exit_code;
	}

	fl_optional_integration_assert( ! $timed_out, $name, 'child-timeout' );
	fl_optional_integration_assert( ! $signaled, $name, 'child-signal' );
	fl_optional_integration_assert( 0 === $exit_code, $name, 'child-exit' );
	fl_optional_integration_assert( '' === $stderr, $name, 'child-stderr' );
	fl_optional_integration_assert( '' !== $stdout && trim( $stdout ) === $stdout, $name, 'child-stdout-shape' );

	$decoded = json_decode( $stdout, true );
	fl_optional_integration_assert( is_array( $decoded ), $name, 'child-json-shape' );
	fl_optional_integration_assert(
		array( 'scenario', 'result', 'calls', 'events' ) === array_keys( $decoded ),
		$name,
		'child-json-keys'
	);
	fl_optional_integration_assert( $name === $decoded['scenario'], $name, 'child-scenario-result' );
	fl_optional_integration_assert( array_key_exists( 'result', $decoded ), $name, 'child-missing-result' );
	fl_optional_integration_assert( is_array( $decoded['calls'] ), $name, 'child-calls-shape' );
	fl_optional_integration_assert( is_array( $decoded['events'] ), $name, 'child-events-shape' );

	return $decoded;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	$payload = json_decode( (string) stream_get_contents( STDIN ), true );
	if ( ! is_array( $payload ) || ! isset( $payload['scenario'] ) || ! is_string( $payload['scenario'] ) ) {
		fwrite( STDERR, "Invalid optional integration scenario.\n" );
		exit( 2 );
	}

	$scenario_name = $payload['scenario'];
	$known_scenarios = array(
		'iarf.absent.authenticated_membership_fallback',
		'iarf.present.pending_approval_controls_member_boundary',
		'iarf.present.approved_membership_allows_member_boundary',
		'bp.absent.private_item_has_no_group_fallback',
		'bp.member_only.private_item_read_without_manage_function',
		'bp.admin.private_item_read_and_manage',
		'bp.mod_only.private_read_and_manage_are_asymmetric',
		'lms.classes_absent.lms_marked_item_fails_closed',
		'lms.publication_only.lms_marked_item_fails_closed',
		'lms.access_policy_only.lms_marked_item_fails_closed',
		'lms.both.snapshot_missing_fails_closed',
		'lms.both.policy_denies_fails_closed',
		'lms.both.legacy_policy_pair_present_but_unavailable',
		'lms.both.download_overview_allows_content_denies_fails_closed',
		'lms.both.legacy_content_allow_without_gateway_fails_closed',
		'writable.lms_owned.classes_absent',
		'writable.lms_owned.classes_both_present',
	);
	if ( ! in_array( $scenario_name, $known_scenarios, true ) ) {
		fwrite( STDERR, "Unknown optional integration scenario.\n" );
		exit( 2 );
	}

	define( 'ABSPATH', __DIR__ . '/' );

	final class WP_Error {
		private $code;
		private $data;

		public function __construct( $code, $message = '', $data = null ) {
			unset( $message );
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
		unset( $domain );
		return $text;
	}

	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		unset( $hook, $callback, $priority, $accepted_args );
	}

	function sanitize_key( $value ) {
		return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
	}

	function fl_optional_integration_child_event( $event ): void {
		$GLOBALS['fl_optional_integration']['events'][] = (string) $event;
	}

	function get_current_user_id() {
		return (int) $GLOBALS['fl_optional_integration']['user_id'];
	}

	function is_user_logged_in() {
		return (bool) $GLOBALS['fl_optional_integration']['logged_in'];
	}

	function current_user_can( $capability ) {
		$GLOBALS['fl_optional_integration']['calls']['current_user_can']++;
		fl_optional_integration_child_event( 'capability:' . (string) $capability );
		return ! empty( $GLOBALS['fl_optional_integration']['capabilities'][ (string) $capability ] );
	}

	function get_option( $name, $default = false ) {
		$GLOBALS['fl_optional_integration']['calls']['get_option']++;
		fl_optional_integration_child_event( 'option:' . (string) $name );
		return $GLOBALS['fl_optional_integration']['options'][ (string) $name ] ?? $default;
	}

	final class Free_Library_Database {
		public static function instance() {
			return new self();
		}

		public function get_table_name( $name ) {
			return 'wp_free_library_' . $name;
		}
	}

	final class FL_Optional_Integration_DB {
		/**
		 * Native diagnostic privacy for required policy reads.
		 *
		 * @var bool
		 */
		private bool $policy_suppressed = false;

		/**
		 * Native synthetic diagnostic.
		 *
		 * @var string
		 */
		public string $last_error = '';

		/**
		 * Last rows from an acknowledged synthetic native SELECT.
		 *
		 * @var list<stdClass>
		 */
		public array $last_result = array();

		public $prefix = 'wp_';

		/**
		 * Preserve existing native fixture dispatch for the checked policy boundary.
		 *
		 * @param string $query Exact native SQL.
		 * @param mixed  ...$args Native bindings.
		 * @return mixed Native fixture result.
		 */
		public function prepare( $query, ...$args ) {
			$index = 0;
			return preg_replace_callback(
				'/%[ids]/',
				static function ( $parts ) use ( $args, &$index ) {
					$value = $args[ $index++ ] ?? null;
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
			if ( false !== strpos( $query, 'wp_free_library_shared_access' ) ) {
				++$GLOBALS['fl_optional_integration']['calls']['shared_access'];
				fl_optional_integration_child_event( 'shared-access' );
				return null;
			}

			if ( false !== strpos( $query, 'wp_iarf_lms_course_languages' ) ) {
				if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
					++$GLOBALS['fl_optional_integration']['calls']['lms_language_table'];
					fl_optional_integration_child_event( 'lms-language-table' );
					return ! empty( $GLOBALS['fl_optional_integration']['lms_language_table'] )
						? 'wp_iarf_lms_course_languages'
						: null;
				}

				++$GLOBALS['fl_optional_integration']['calls']['lms_translator'];
				fl_optional_integration_child_event( 'lms-translator' );
				return 0;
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
			++$GLOBALS['fl_optional_integration']['calls']['item_group_lookup'];
			fl_optional_integration_child_event( 'group-lookup' );
			preg_match( '/cr\.item_id = (\d+)/', $query, $parts );
			return array_keys( $GLOBALS['fl_optional_integration']['item_groups'][ (int) ( $parts[1] ?? 0 ) ] ?? array() );
		}

		public function get_row( $query ) {
			unset( $query );
			return null;
		}

		/**
		 * Preserve the native error-suppression protocol for policy SELECTs.
		 *
		 * @param bool $value New suppression mode.
		 * @return bool Previous mode.
		 */
		public function suppress_errors( bool $value ): bool {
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
			if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
				$hit = $this->get_var( $query );
				if ( '' !== $this->last_error ) {
					return false;
				}
				$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
				return count( $this->last_result );
			}
			if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
				$ids = $this->get_col( $query );
				if ( '' !== $this->last_error ) {
					return false;
				}
				$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
				return count( $this->last_result );
			}
			if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
				$this->get_var( $query );
				if ( '' !== $this->last_error ) {
					return false;
				}
				$this->last_result = array();
				return 0;
			}
			$this->last_error = 'Unexpected synthetic policy SELECT.';
			return false;
		}
	}

	$bp_modes_with_member_function = array(
		'bp.member_only.private_item_read_without_manage_function',
		'bp.admin.private_item_read_and_manage',
		'bp.mod_only.private_read_and_manage_are_asymmetric',
	);
	if ( in_array( $scenario_name, $bp_modes_with_member_function, true ) ) {
		function groups_is_user_member( $user_id, $group_id ) {
			$GLOBALS['fl_optional_integration']['calls']['group_member']++;
			fl_optional_integration_child_event( 'group-member' );
			return ! empty( $GLOBALS['fl_optional_integration']['group_members'][ (int) $group_id ][ (int) $user_id ] );
		}
	}

	$bp_modes_with_admin_function = array(
		'bp.admin.private_item_read_and_manage',
		'bp.mod_only.private_read_and_manage_are_asymmetric',
	);
	if ( in_array( $scenario_name, $bp_modes_with_admin_function, true ) ) {
		function groups_is_user_admin( $user_id, $group_id ) {
			$GLOBALS['fl_optional_integration']['calls']['group_admin']++;
			fl_optional_integration_child_event( 'group-admin' );
			return ! empty( $GLOBALS['fl_optional_integration']['group_admins'][ (int) $group_id ][ (int) $user_id ] );
		}
	}

	if ( 'bp.mod_only.private_read_and_manage_are_asymmetric' === $scenario_name ) {
		function groups_is_user_mod( $user_id, $group_id ) {
			$GLOBALS['fl_optional_integration']['calls']['group_mod']++;
			fl_optional_integration_child_event( 'group-mod' );
			return ! empty( $GLOBALS['fl_optional_integration']['group_mods'][ (int) $group_id ][ (int) $user_id ] );
		}
	}

	$iarf_modes = array(
		'iarf.present.pending_approval_controls_member_boundary',
		'iarf.present.approved_membership_allows_member_boundary',
	);
	if ( in_array( $scenario_name, $iarf_modes, true ) ) {
		function iarf_user_is_approved( $user_id ) {
			$GLOBALS['fl_optional_integration']['calls']['iarf_approval']++;
			fl_optional_integration_child_event( 'iarf-approval' );
			return ! empty( $GLOBALS['fl_optional_integration']['approved_users'][ (int) $user_id ] );
		}
	}

	$lms_publication_modes = array(
		'lms.publication_only.lms_marked_item_fails_closed',
		'lms.both.snapshot_missing_fails_closed',
		'lms.both.policy_denies_fails_closed',
		'lms.both.legacy_policy_pair_present_but_unavailable',
		'lms.both.download_overview_allows_content_denies_fails_closed',
		'lms.both.legacy_content_allow_without_gateway_fails_closed',
		'writable.lms_owned.classes_both_present',
	);
	if ( in_array( $scenario_name, $lms_publication_modes, true ) ) {
		class IARF_LMS_Publication_Service {
			public function get_published_snapshot( $course_id ) {
				unset( $course_id );
				$GLOBALS['fl_optional_integration']['calls']['lms_snapshot']++;
				fl_optional_integration_child_event( 'lms-snapshot' );
				return $GLOBALS['fl_optional_integration']['lms_snapshot'];
			}
		}
	}

	$lms_policy_modes = array(
		'lms.access_policy_only.lms_marked_item_fails_closed',
		'lms.both.snapshot_missing_fails_closed',
		'lms.both.policy_denies_fails_closed',
		'lms.both.legacy_policy_pair_present_but_unavailable',
		'lms.both.download_overview_allows_content_denies_fails_closed',
		'lms.both.legacy_content_allow_without_gateway_fails_closed',
		'writable.lms_owned.classes_both_present',
	);
	if ( in_array( $scenario_name, $lms_policy_modes, true ) ) {
		class IARF_LMS_Access_Policy {
			public static function can_view_overview( $course, $user_id ) {
				unset( $course, $user_id );
				$GLOBALS['fl_optional_integration']['calls']['lms_overview']++;
				fl_optional_integration_child_event( 'lms-overview' );
				return ! empty( $GLOBALS['fl_optional_integration']['lms_overview_allowed'] );
			}

			public static function can_view_content( $course, $user_id ) {
				unset( $course, $user_id );
				$GLOBALS['fl_optional_integration']['calls']['lms_content']++;
				fl_optional_integration_child_event( 'lms-content' );
				return ! empty( $GLOBALS['fl_optional_integration']['lms_content_allowed'] );
			}
		}
	}

	$GLOBALS['fl_optional_integration'] = array(
		'user_id'             => 0,
		'logged_in'           => false,
		'approved_users'      => array(),
		'capabilities'        => array(),
		'options'             => array(
			'free_library_catalogue_visibility' => 'public',
			'free_library_access_visibility'     => 'public',
		),
		'item_groups'         => array(),
		'group_members'       => array(),
		'group_admins'        => array(),
		'group_mods'          => array(),
		'lms_snapshot'        => array(),
		'lms_overview_allowed' => false,
		'lms_content_allowed'  => false,
		'lms_language_table'  => false,
		'calls'               => fl_optional_integration_expected_calls(),
		'events'              => array(),
	);
	$GLOBALS['wpdb'] = new FL_Optional_Integration_DB();

	require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

	function fl_optional_integration_child_item( array $overrides = array() ) {
		return (object) array_merge(
			array(
				'id'            => 501,
				'author_id'     => 901,
				'status'        => 'publish',
				'visibility'    => 'public',
				'access_level'  => 'default',
				// Kept opaque and never emitted; no scenario accepts a bearer credential.
				'sharing_token' => 'opaque-credential-fixture',
				'lms_mode'      => 0,
				'extra_data'    => '',
			),
			$overrides
		);
	}

	function fl_optional_integration_child_writable_result( $result ) {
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

	$member_item = fl_optional_integration_child_item(
		array(
			'access_level' => 'members_only',
		)
	);
	$private_group_item = fl_optional_integration_child_item(
		array(
			'visibility' => 'private',
		)
	);
	$lms_marked_item = fl_optional_integration_child_item(
		array(
			'lms_mode'   => 1,
			'extra_data' => array( 'lms_course_id' => 44, 'lms_sync_mode' => 'owned' ),
		)
	);
	$lms_owned_item = fl_optional_integration_child_item(
		array(
			'lms_mode'   => 1,
			'extra_data' => array( 'lms_course_id' => 44, 'lms_sync_mode' => 'owned' ),
		)
	);

	switch ( $scenario_name ) {
		case 'iarf.absent.authenticated_membership_fallback':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$result = array(
				'member' => free_library_current_user_has_member_access(),
				'view'   => free_library_can_user_access_item( $member_item, 'view' ),
			);
			$GLOBALS['fl_optional_integration']['capabilities']['edit_others_posts'] = true;
			$result['editor'] = free_library_is_editor_or_admin();
			break;

		case 'iarf.present.pending_approval_controls_member_boundary':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$result = array(
				'member' => free_library_current_user_has_member_access(),
				'view'   => free_library_can_user_access_item( $member_item, 'view' ),
			);
			$GLOBALS['fl_optional_integration']['capabilities']['edit_others_posts'] = true;
			$result['editor'] = free_library_is_editor_or_admin();
			break;

		case 'iarf.present.approved_membership_allows_member_boundary':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$GLOBALS['fl_optional_integration']['approved_users'][77] = true;
			$result = array(
				'member' => free_library_current_user_has_member_access(),
				'view'   => free_library_can_user_access_item( $member_item, 'view' ),
			);
			$GLOBALS['fl_optional_integration']['capabilities']['edit_others_posts'] = true;
			$result['editor'] = free_library_is_editor_or_admin();
			break;

		case 'bp.absent.private_item_has_no_group_fallback':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$GLOBALS['fl_optional_integration']['item_groups'][501] = array( 301 => true );
			$result = array(
				'view'         => free_library_can_user_access_item( $private_group_item, 'view' ),
				'manage_group' => free_library_user_can_manage_group( 301 ),
			);
			break;

		case 'bp.member_only.private_item_read_without_manage_function':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$GLOBALS['fl_optional_integration']['item_groups'][501] = array( 301 => true );
			$GLOBALS['fl_optional_integration']['group_members'][301][77] = true;
			$result = array(
				'view'         => free_library_can_user_access_item( $private_group_item, 'view' ),
				'manage_group' => free_library_user_can_manage_group( 301 ),
			);
			break;

		case 'bp.admin.private_item_read_and_manage':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$GLOBALS['fl_optional_integration']['item_groups'][501] = array( 301 => true );
			$GLOBALS['fl_optional_integration']['group_members'][301][77] = true;
			$GLOBALS['fl_optional_integration']['group_admins'][301][77] = true;
			$result = array(
				'view'         => free_library_can_user_access_item( $private_group_item, 'view' ),
				'manage_group' => free_library_user_can_manage_group( 301 ),
			);
			break;

		case 'bp.mod_only.private_read_and_manage_are_asymmetric':
			$GLOBALS['fl_optional_integration']['user_id'] = 77;
			$GLOBALS['fl_optional_integration']['logged_in'] = true;
			$GLOBALS['fl_optional_integration']['item_groups'][501] = array( 301 => true );
			$GLOBALS['fl_optional_integration']['group_mods'][301][77] = true;
			$result = array(
				'view' => free_library_can_user_access_item( $private_group_item, 'view' ),
				'edit' => free_library_user_can_edit_item( $private_group_item ),
			);
			break;

		case 'lms.classes_absent.lms_marked_item_fails_closed':
		case 'lms.publication_only.lms_marked_item_fails_closed':
		case 'lms.access_policy_only.lms_marked_item_fails_closed':
			$result = free_library_can_user_access_item( $lms_marked_item, 'view' );
			break;

		case 'lms.both.snapshot_missing_fails_closed':
			$result = free_library_can_user_access_item( $lms_marked_item, 'view' );
			break;

		case 'lms.both.policy_denies_fails_closed':
			$GLOBALS['fl_optional_integration']['lms_snapshot'] = array(
				'course' => array( 'access_mode' => 'members' ),
			);
			$result = free_library_can_user_access_item( $lms_marked_item, 'view' );
			break;

		case 'lms.both.legacy_policy_pair_present_but_unavailable':
			$GLOBALS['fl_optional_integration']['lms_snapshot'] = array(
				'course' => array( 'access_mode' => 'members' ),
			);
			$GLOBALS['fl_optional_integration']['lms_overview_allowed'] = true;
			$result = free_library_can_user_access_item( $lms_marked_item, 'view' );
			break;

		case 'lms.both.download_overview_allows_content_denies_fails_closed':
			$GLOBALS['fl_optional_integration']['lms_snapshot'] = array(
				'course' => array( 'access_mode' => 'members' ),
			);
			$GLOBALS['fl_optional_integration']['lms_overview_allowed'] = true;
			$result = free_library_can_user_access_item( $lms_marked_item, 'download' );
			break;

		case 'lms.both.legacy_content_allow_without_gateway_fails_closed':
			$GLOBALS['fl_optional_integration']['lms_snapshot'] = array(
				'course' => array( 'access_mode' => 'members' ),
			);
			$GLOBALS['fl_optional_integration']['lms_content_allowed'] = true;
			$result = free_library_can_user_access_item( $lms_marked_item, 'download' );
			break;

		case 'writable.lms_owned.classes_absent':
		case 'writable.lms_owned.classes_both_present':
			$result = fl_optional_integration_child_writable_result(
				free_library_assert_item_library_writable( $lms_owned_item )
			);
			break;

		default:
			fwrite( STDERR, "Unhandled optional integration scenario.\n" );
			exit( 2 );
	}

	echo json_encode(
		array(
			'scenario' => $scenario_name,
			'result'   => $result,
			'calls'    => $GLOBALS['fl_optional_integration']['calls'],
			'events'   => $GLOBALS['fl_optional_integration']['events'],
		),
		JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

$matrix = array(
	array(
		'name'     => 'iarf.absent.authenticated_membership_fallback',
		'expected' => array( 'member' => true, 'view' => true, 'editor' => true ),
		'calls'    => array( 'current_user_can' => 3, 'get_option' => 2 ),
		'events'   => array(
			'capability:edit_others_posts',
			'capability:manage_options',
			'option:free_library_catalogue_visibility',
			'option:free_library_access_visibility',
			'capability:edit_others_posts',
		),
	),
	array(
		'name'     => 'iarf.present.pending_approval_controls_member_boundary',
		'expected' => array( 'member' => false, 'view' => false, 'editor' => false ),
		'calls'    => array( 'get_option' => 2, 'iarf_approval' => 4 ),
		'events'   => array(
			'iarf-approval',
			'iarf-approval',
			'iarf-approval',
			'option:free_library_catalogue_visibility',
			'option:free_library_access_visibility',
			'iarf-approval',
		),
	),
	array(
		'name'     => 'iarf.present.approved_membership_allows_member_boundary',
		'expected' => array( 'member' => true, 'view' => true, 'editor' => true ),
		'calls'    => array( 'current_user_can' => 3, 'get_option' => 2, 'iarf_approval' => 4 ),
		'events'   => array(
			'iarf-approval',
			'iarf-approval',
			'capability:edit_others_posts',
			'capability:manage_options',
			'iarf-approval',
			'option:free_library_catalogue_visibility',
			'option:free_library_access_visibility',
			'iarf-approval',
			'capability:edit_others_posts',
		),
	),
	array(
		'name'     => 'bp.absent.private_item_has_no_group_fallback',
		'expected' => array( 'view' => false, 'manage_group' => false ),
		'calls'    => array( 'current_user_can' => 2, 'get_option' => 1, 'shared_access' => 2 ),
		'events'   => array(
			'capability:edit_others_posts',
			'capability:manage_options',
			'shared-access',
			'shared-access', // The direct collection grant is independently denied.
			'option:free_library_own_works',
		),
	),
	array(
		'name'     => 'bp.member_only.private_item_read_without_manage_function',
		'expected' => array( 'view' => true, 'manage_group' => false ),
		'calls'    => array( 'current_user_can' => 2, 'shared_access' => 1, 'item_group_lookup' => 1, 'group_member' => 1 ),
		'events'   => array(
			'capability:edit_others_posts',
			'capability:manage_options',
			'shared-access',
			'group-lookup',
			'group-member',
		),
	),
	array(
		'name'     => 'bp.admin.private_item_read_and_manage',
		'expected' => array( 'view' => true, 'manage_group' => true ),
		'calls'    => array( 'current_user_can' => 2, 'shared_access' => 1, 'item_group_lookup' => 1, 'group_member' => 1, 'group_admin' => 2 ),
		'events'   => array(
			'capability:edit_others_posts',
			'capability:manage_options',
			'shared-access',
			'group-lookup',
			'group-admin',
			'group-member',
			'group-admin',
		),
	),
	array(
		'name'     => 'bp.mod_only.private_read_and_manage_are_asymmetric',
		'expected' => array( 'view' => false, 'edit' => true ),
		'calls'    => array( 'current_user_can' => 4, 'get_option' => 1, 'shared_access' => 2, 'item_group_lookup' => 2, 'group_member' => 1, 'group_admin' => 2, 'group_mod' => 1 ),
		'events'   => array(
			'capability:edit_others_posts',
			'capability:manage_options',
			'shared-access',
			'group-lookup',
			'group-admin',
			'group-member',
			'shared-access', // A denied group read still checks explicit collection grants.
			'option:free_library_own_works',
			'capability:edit_others_posts',
			'capability:manage_options',
			'group-lookup',
			'group-admin',
			'group-mod',
		),
	),
	array(
		'name'     => 'lms.classes_absent.lms_marked_item_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.publication_only.lms_marked_item_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.access_policy_only.lms_marked_item_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.both.snapshot_missing_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.both.policy_denies_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.both.legacy_policy_pair_present_but_unavailable',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.both.download_overview_allows_content_denies_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'lms.both.legacy_content_allow_without_gateway_fails_closed',
		'expected' => false,
		'calls'    => array(),
		'events'   => array(),
	),
	array(
		'name'     => 'writable.lms_owned.classes_absent',
		'expected' => array(
			'wp_error'      => true,
			'error_code'    => 'library_item_managed_by_lms',
			'status'        => 409,
			'managed_by'    => 'lms',
			'lms_course_id' => 44,
		),
		'events'   => array(),
	),
	array(
		'name'     => 'writable.lms_owned.classes_both_present',
		'expected' => array(
			'wp_error'      => true,
			'error_code'    => 'library_item_managed_by_lms',
			'status'        => 409,
			'managed_by'    => 'lms',
			'lms_course_id' => 44,
		),
		'events'   => array(),
	),
);

foreach ( $matrix as $scenario ) {
	$child = fl_optional_integration_run_child( $scenario );
	$name = (string) $scenario['name'];
	fl_optional_integration_assert( $scenario['expected'] === $child['result'], $name, 'result' );
	fl_optional_integration_assert(
		fl_optional_integration_expected_calls( $scenario['calls'] ?? array() ) === $child['calls'],
		$name,
		'call-counts'
	);
	fl_optional_integration_assert( $scenario['events'] === $child['events'], $name, 'call-order' );
}

fwrite( STDOUT, 'PASS: optional integration characterization (' . count( $matrix ) . " scenarios)\n" );
