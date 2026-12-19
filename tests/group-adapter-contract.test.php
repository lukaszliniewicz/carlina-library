<?php

declare(strict_types=1);

/**
 * Contract tests for the passive BuddyPress group-ID adapter.
 *
 * Each scenario runs in a child process so the optional BuddyPress function
 * can be genuinely absent or present without leaking PHP's function table
 * between cases.
 */

function group_adapter_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function group_adapter_run_child( string $scenario ): array {
    $process = proc_open(
        array( PHP_BINARY, __FILE__, '--child', $scenario ),
        array(
            0 => array( 'pipe', 'r' ),
            1 => array( 'pipe', 'w' ),
            2 => array( 'pipe', 'w' ),
        ),
        $pipes,
        null,
        null,
        array( 'bypass_shell' => true )
    );
    group_adapter_assert( is_resource( $process ), "{$scenario}: child process should start" );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    group_adapter_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
    group_adapter_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
    $result = json_decode( $stdout, true );
    group_adapter_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
    group_adapter_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
    return $result;
}

/**
 * Exercise only passive enrollment-table resolution with synthetic host functions.
 *
 * @param string $scenario Finite optional-function scenario.
 * @return never
 * @throws RuntimeException For synthetic provider failures.
 */
function free_library_test_enrollment_child( string $scenario ): never {
	group_adapter_assert( in_array( $scenario, array( 'enrollment_missing_both', 'enrollment_missing_active', 'enrollment_missing_factory', 'enrollment_provider' ), true ), 'Known enrollment scenario required.' );
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	$GLOBALS['free_library_enrollment'] = array(
		'active'        => true,
		'provider'      => (object) array( 'groups' => (object) array( 'table_name' => 'custom_bp_groups_42' ) ),
		'active_calls'  => 0,
		'factory_calls' => 0,
		'throw'         => null,
	);
	if ( ! in_array( $scenario, array( 'enrollment_missing_both', 'enrollment_missing_active' ), true ) ) {
		/**
		 * Model the optional native component probe.
		 *
		 * @param string $component Component name.
		 * @return mixed
		 * @throws RuntimeException For a synthetic provider failure.
		 */
		function bp_is_active( string $component ): mixed {
			group_adapter_assert( 'groups' === $component, 'Only the groups component is consulted.' );
			++$GLOBALS['free_library_enrollment']['active_calls'];
			if ( 'active' === $GLOBALS['free_library_enrollment']['throw'] ) {
				throw new RuntimeException( 'Synthetic provider failure.' );
			}
			return $GLOBALS['free_library_enrollment']['active'];
		}
	}
	if ( ! in_array( $scenario, array( 'enrollment_missing_both', 'enrollment_missing_factory' ), true ) ) {
		/**
		 * Model the optional native provider factory.
		 *
		 * @return mixed
		 * @throws RuntimeException For a synthetic provider failure.
		 */
		function buddypress(): mixed {
			++$GLOBALS['free_library_enrollment']['factory_calls'];
			if ( 'factory' === $GLOBALS['free_library_enrollment']['throw'] ) {
				throw new RuntimeException( 'Synthetic provider failure.' );
			}
			return $GLOBALS['free_library_enrollment']['provider'];
		}
	}
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';
	group_adapter_assert( 0 === $GLOBALS['free_library_enrollment']['active_calls'] && 0 === $GLOBALS['free_library_enrollment']['factory_calls'], 'Loading the adapter remains passive even with provider functions present.' );
	if ( 'enrollment_provider' !== $scenario ) {
		group_adapter_assert( null === Free_Library_Group_Adapter::collection_enrollment_table() && 0 === $GLOBALS['free_library_enrollment']['active_calls'] && 0 === $GLOBALS['free_library_enrollment']['factory_calls'], 'Both optional functions are required before either host callback is invoked.' );
	} else {
		foreach ( array( false, null, 0, 1, '1' ) as $active ) {
			$GLOBALS['free_library_enrollment']['active'] = $active;
			$before                                       = $GLOBALS['free_library_enrollment']['factory_calls'];
			group_adapter_assert( null === Free_Library_Group_Adapter::collection_enrollment_table() && $before === $GLOBALS['free_library_enrollment']['factory_calls'], 'Only exact component true permits one provider lookup.' );
		}
		$GLOBALS['free_library_enrollment']['active'] = true;
		foreach ( array( null, false, 1, array(), new stdClass(), (object) array( 'groups' => array( 'table_name' => 'custom_bp_groups_42' ) ), (object) array( 'groups' => new stdClass() ) ) as $provider ) {
			$GLOBALS['free_library_enrollment']['provider'] = $provider;
			$before = $GLOBALS['free_library_enrollment']['factory_calls'];
			group_adapter_assert( null === Free_Library_Group_Adapter::collection_enrollment_table() && $before + 1 === $GLOBALS['free_library_enrollment']['factory_calls'], 'Malformed provider/group shapes are rejected after exactly one factory call.' );
		}
		foreach ( array( null, false, 42, array(), new stdClass(), '', 'dash-name', 'dot.name', 'table name', 'table`name', "table\n", 'tábla', str_repeat( 'a', 65 ) ) as $table ) {
			$GLOBALS['free_library_enrollment']['provider'] = (object) array( 'groups' => (object) array( 'table_name' => $table ) );
			group_adapter_assert( null === Free_Library_Group_Adapter::collection_enrollment_table(), 'Invalid provider table names are rejected without coercion or defaults.' );
		}
		foreach ( array( 'custom_bp_groups_42', '_', '42_group', str_repeat( 'a', 64 ) ) as $table ) {
			$GLOBALS['free_library_enrollment']['provider'] = (object) array( 'groups' => (object) array( 'table_name' => $table ) );
			$before = $GLOBALS['free_library_enrollment']['factory_calls'];
			group_adapter_assert( Free_Library_Group_Adapter::collection_enrollment_table() === $table && $before + 1 === $GLOBALS['free_library_enrollment']['factory_calls'], 'Canonical custom table identity is returned exactly after one factory call.' );
		}
		foreach ( array( 'active', 'factory' ) as $boundary ) {
			$GLOBALS['free_library_enrollment']['throw'] = $boundary;
			$thrown                                      = false;
			try {
				Free_Library_Group_Adapter::collection_enrollment_table();
			} catch ( RuntimeException $error ) {
				$thrown = true;
			}
			group_adapter_assert( $thrown, 'Provider exceptions propagate to the checked mutation owner.' );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Existing CLI process runner uses native JSON before WordPress bootstrap.
	echo json_encode(
		array(
			'scenario' => $scenario,
			'result'   => array( 'enrollment' => true ),
		),
		JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

/**
 * Exercise passive management presence and real item permission helpers.
 *
 * @param string $scenario Fixed optional-provider scenario.
 * @return never
 * @throws RuntimeException For an unexpectedly reached synthetic failing read.
 */
function free_library_test_management_guard_child( string $scenario ): never {
	group_adapter_assert( in_array( $scenario, array( 'management_guard_absent', 'management_guard_mod_only', 'management_guard_present' ), true ), 'Known management guard scenario required.' );
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	$GLOBALS['free_library_management_guard'] = array(
		'principal_reads'  => 0,
		'capability_reads' => 0,
		'option_reads'     => 0,
		'events'           => array(),
	);
	/**
	 * Supply a current native principal while recording accidental observations.
	 *
	 * @return int
	 */
	function get_current_user_id(): int {
		++$GLOBALS['free_library_management_guard']['principal_reads'];
		return 17;
	}
	/**
	 * Deny editorial capabilities for the current subscriber.
	 *
	 * @param string $capability Requested capability.
	 * @return bool
	 */
	function current_user_can( string $capability ): bool {
		unset( $capability );
		++$GLOBALS['free_library_management_guard']['capability_reads'];
		return false;
	}
	/**
	 * Deny editorial capabilities for the explicit subscriber.
	 *
	 * @param int    $user_id Explicit principal.
	 * @param string $capability Requested capability.
	 * @return bool
	 */
	function user_can( int $user_id, string $capability ): bool {
		unset( $user_id, $capability );
		++$GLOBALS['free_library_management_guard']['capability_reads'];
		return false;
	}
	/**
	 * Observe any optional configuration read.
	 *
	 * @param string $name Option name.
	 * @param mixed  $fallback Default result.
	 * @return mixed
	 */
	function get_option( string $name, $fallback = false ) {
		unset( $name );
		++$GLOBALS['free_library_management_guard']['option_reads'];
		return $fallback;
	}
	if ( 'management_guard_present' === $scenario ) {
		/**
		 * Allow the actual group manager and record the original provider order.
		 *
		 * @param int $user_id Explicit principal.
		 * @param int $group_id Stored group binding.
		 * @return bool
		 */
		function groups_is_user_admin( int $user_id, int $group_id ): bool {
			group_adapter_assert( 17 === $user_id && 301 === $group_id, 'Management retains its explicit principal and stored group.' );
			$GLOBALS['free_library_management_guard']['events'][] = 'admin';
			return true;
		}
	}
	if ( 'management_guard_absent' !== $scenario ) {
		/**
		 * Retain the optional moderator observation even after admin success.
		 *
		 * @param int $user_id Explicit principal.
		 * @param int $group_id Stored group binding.
		 * @return bool
		 */
		function groups_is_user_mod( int $user_id, int $group_id ): bool {
			group_adapter_assert( 17 === $user_id && 301 === $group_id, 'Moderator retains the original provider arguments.' );
			$GLOBALS['free_library_management_guard']['events'][] = 'mod';
			return false;
		}
	}
	/** Read-only recording driver for one fixed stored item/group binding. */
	$database = new class() {
		/**
		 * Synthetic WordPress prefix consumed by the real passive table resolver.
		 *
		 * @var string
		 */
		public $prefix = 'wp_';
		/**
		 * Prepared statement count.
		 *
		 * @var int
		 */
		public $prepares = 0;
		/**
		 * Group-binding SELECT count.
		 *
		 * @var int
		 */
		public $reads = 0;
		/**
		 * Whether any binding SELECT would fail.
		 *
		 * @var bool
		 */
		public $fail = false;
		/**
		 * Stored association metadata.
		 *
		 * @var list<int>
		 */
		public $groups = array( 301 );
		/**
		 * Bind only the existing group's exact table/item arguments.
		 *
		 * @param string $query Fixed prepared template.
		 * @param mixed  ...$args Bound identifiers and item ID.
		 * @return string
		 */
		public function prepare( string $query, ...$args ): string {
			++$this->prepares;
			group_adapter_assert( array( 'wp_free_library_collections', 'wp_free_library_collection_relationships', 71 ) === $args, 'Group-binding arguments retain their canonical ordering.' );
			$index = 0;
			return (string) preg_replace_callback(
				'/%([id])/',
				static function ( array $placeholder ) use ( $args, &$index ): string {
					$value = $args[ $index++ ];
					return 'i' === $placeholder[1] ? '`' . $value . '`' : (string) (int) $value;
				},
				$query
			);
		}
		/**
		 * Return or fail only the fixed actual group-binding SELECT.
		 *
		 * @param string $query Prepared group-binding SQL.
		 * @return list<int>
		 * @throws RuntimeException When the selected synthetic binding read fails.
		 */
		public function get_col( string $query ): array {
			++$this->reads;
			$normalized = trim( (string) preg_replace( '/[\s`]+/', ' ', $query ) );
			group_adapter_assert( 'SELECT DISTINCT c.bp_group_id FROM wp_free_library_collections c JOIN wp_free_library_collection_relationships cr ON c.id = cr.collection_id WHERE cr.item_id = 71 AND c.bp_group_id > 0' === $normalized, 'The original bounded group-binding SELECT is retained.' );
			if ( $this->fail ) {
				throw new RuntimeException( 'Synthetic group-binding read failure.' );
			}
			return $this->groups;
		}
	};
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-recommendations.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
	$GLOBALS['wpdb']  = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated child installs its exclusively owned synthetic wpdb for real permission-helper reads.
	$provider_present = 'management_guard_present' === $scenario;
	$before           = $GLOBALS['free_library_management_guard'];
	group_adapter_assert( Free_Library_Group_Adapter::has_management_provider() === $provider_present, 'Only the required admin symbol establishes management-provider presence.' );
	group_adapter_assert( $before === $GLOBALS['free_library_management_guard'] && 0 === $database->prepares && 0 === $database->reads, 'Passive provider presence invokes no host, principal, option or database callback.' );
	$item           = (object) array(
		'id'                => 71,
		'author_id'         => 99,
		'status'            => 'publish',
		'visibility'        => 'private',
		'lms_mode'          => 0,
		'extra_data'        => '{}',
		'is_recommendation' => 0,
	);
	$database->fail = ! $provider_present;
	$actual         = array(
		free_library_user_can_edit_item( $item, array(), 17 ),
		free_library_user_can_delete_item( $item, array(), 17 ),
		free_library_user_can_share_item( $item, 17 ),
	);
	group_adapter_assert( array_fill( 0, 3, $provider_present ) === $actual, 'Nonowner management is retained only with the required provider and actual manager.' );
	group_adapter_assert( ( $provider_present ? 3 : 0 ) === $database->reads && $database->reads === $database->prepares, 'Absent providers skip every group-binding statement even when its read would fail.' );
	group_adapter_assert( ( $provider_present ? array( 'admin', 'mod', 'admin', 'mod', 'admin', 'mod' ) : array() ) === $GLOBALS['free_library_management_guard']['events'], 'Provider-present helpers retain admin-then-moderator observations.' );
	$database->fail   = false;
	$item->author_id  = 17;
	$item->visibility = 'public';
	foreach ( array( array( 301 ), array() ) as $groups ) {
		$database->groups = $groups;
		$reads_before     = $database->reads;
		$actual           = array(
			free_library_user_can_edit_item( $item, array(), 17 ),
			free_library_user_can_delete_item( $item, array(), 17 ),
			free_library_user_can_share_item( $item, 17 ),
		);
		group_adapter_assert( array( array() !== $groups, array() !== $groups, true ) === $actual && $reads_before + 2 === $database->reads, 'Public owners retain two stored-binding reads; only a real association grants edit/delete, while share remains direct.' );
	}
	$item->visibility = 'private';
	$reads_before     = $database->reads;
	group_adapter_assert( free_library_user_can_edit_item( $item, array(), 17 ) && free_library_user_can_delete_item( $item, array(), 17 ) && free_library_user_can_share_item( $item, 17 ) && $reads_before === $database->reads, 'Private ownership remains allowed without a group-binding read.' );
	if ( 'management_guard_absent' === $scenario ) {
		/**
		 * Declare the required provider only after observing its absence.
		 *
		 * @param int $user_id Explicit principal.
		 * @param int $group_id Stored group binding.
		 * @return bool
		 */
		function groups_is_user_admin( int $user_id, int $group_id ): bool {
			unset( $user_id, $group_id );
			$GLOBALS['free_library_management_guard']['events'][] = 'late-admin';
			return false;
		}
		$before = $GLOBALS['free_library_management_guard'];
		group_adapter_assert( true === Free_Library_Group_Adapter::has_management_provider() && $before === $GLOBALS['free_library_management_guard'], 'Late required-provider declaration is observed immediately without invoking it.' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated child serializes its native JSON result before WordPress bootstrap.
	echo json_encode(
		array(
			'scenario' => $scenario,
			'result'   => array( 'management_guard' => true ),
		),
		JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
	if ( str_starts_with( $scenario, 'navigation_' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
		$GLOBALS['group_navigation_calls']            = array();
		$GLOBALS['group_navigation_value']            = 'https://example.test/site/community/groups/circle/library/';
		$GLOBALS['group_navigation_member']           = true;
		$GLOBALS['group_navigation_membership_calls'] = array();
		if ( 'navigation_present' === $scenario ) {
			/**
			 * Model the required group-read membership provider.
			 *
			 * @param int $user_id Explicit actor.
			 * @param int $group_id Canonical group.
			 * @return bool Synthetic membership.
			 */
			function groups_is_user_member( int $user_id, int $group_id ): bool {
				$GLOBALS['group_navigation_membership_calls'][] = array( $user_id, $group_id );
				return true === $GLOBALS['group_navigation_member'] && 7 === $user_id;
			}

			/**
			 * Model the optional host result without granting collection authority.
			 *
			 * @param int $group_id Canonical group identity.
			 * @return mixed Synthetic result.
			 * @throws RuntimeException For the selected host fault.
			 */
			function iarf_get_group_library_url( int $group_id ): mixed {
				$GLOBALS['group_navigation_calls'][] = $group_id;
				if ( 'throw' === $GLOBALS['group_navigation_value'] ) {
					throw new RuntimeException( 'Synthetic private provider detail.' );
				}
				return $GLOBALS['group_navigation_value'];
			}
		}
		require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-network-group-navigation-adapter.php';
		group_adapter_assert( array() === $GLOBALS['group_navigation_calls'], 'Navigation adapter loading remains passive.' );
		foreach ( array( 0, -1 ) as $invalid_id ) {
			group_adapter_assert( null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( $invalid_id, 7 ), 'Invalid groups have no destination.' );
		}
		group_adapter_assert( array() === $GLOBALS['group_navigation_calls'], 'Invalid groups invoke no optional host.' );
		if ( 'navigation_present' === $scenario ) {
			group_adapter_assert( Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 7 ) === $GLOBALS['group_navigation_value'], 'The current canonical host URL is retained.' );
			foreach ( array( null, false, 19, array(), new stdClass(), '', ' ', str_repeat( 'a', 2049 ), 'throw' ) as $unavailable ) {
				$GLOBALS['group_navigation_value'] = $unavailable;
				group_adapter_assert( null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 7 ), 'Malformed or failed host navigation is unavailable.' );
			}
			$before                             = count( $GLOBALS['group_navigation_calls'] );
			$GLOBALS['group_navigation_member'] = false;
			group_adapter_assert( null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 7 ) && count( $GLOBALS['group_navigation_calls'] ) === $before, 'A readable collection cannot reveal a private group destination to a nonmember.' );
			$GLOBALS['group_navigation_member'] = true;
			group_adapter_assert( null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 8 ) && null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 0 ), 'Only the exact positive group principal may reach host navigation.' );
			$GLOBALS['group_navigation_value'] = 'https://example.test/other/library/';
			group_adapter_assert( Free_Library_Network_Group_Navigation_Adapter::group_library_url( 23, 7 ) === $GLOBALS['group_navigation_value'] && 23 === end( $GLOBALS['group_navigation_calls'] ), 'Fresh calls observe the current identity and destination.' );
		} else {
			group_adapter_assert( null === Free_Library_Network_Group_Navigation_Adapter::group_library_url( 19, 7 ), 'Absent navigation leaves the neutral local destination usable.' );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed synthetic CLI receipt, never an HTTP response.
		echo json_encode(
			array(
				'scenario' => $scenario,
				'result'   => true,
			),
			JSON_THROW_ON_ERROR
		);
		exit( 0 );
	}
	if ( str_starts_with( $scenario, 'management_guard_' ) ) {
		free_library_test_management_guard_child( $scenario );
	}
	if ( str_starts_with( $scenario, 'enrollment_' ) ) {
		free_library_test_enrollment_child( $scenario );
	}
    $known_scenarios = array(
        'bootstrap',
        'function_absent',
        'nonpositive',
        'valid',
        'missing_groups',
        'empty_groups',
        'malformed',
        'object_result',
        'scalar_groups',
        'management_admin_only',
        'management_moderator_only',
        'management_neither',
        'management_admin_without_moderator',
        'management_admin_and_moderator',
        'management_invalid_ids',
        'management_explicit_principal',
        'wrapper_current_principal',
        'view_function_absent',
        'view_invalid_ids',
        'view_missing_member_admin_defined',
        'view_member_only',
        'view_admin_only',
        'view_both',
        'view_neither',
        'view_missing_admin',
        'view_order',
        'view_moderator_present',
        'item_view_function_absent',
        'item_view_invalid_ids',
        'item_view_missing_member_admin_defined',
        'item_view_member_only',
        'item_view_admin_only',
        'item_view_both',
        'item_view_neither',
        'item_view_missing_admin',
        'item_view_order',
        'item_view_moderator_present',
        'submit_function_absent',
        'submit_invalid_group',
        'submit_zero_user',
        'submit_negative_user',
        'submit_member',
        'submit_deny',
        'submit_exact_calls',
        'relationship_function_absent',
        'relationship_invalid_group',
        'relationship_zero_user',
        'relationship_negative_user',
        'relationship_member',
        'relationship_deny',
        'relationship_exact_calls',
    );
    if ( ! in_array( $scenario, $known_scenarios, true ) ) {
        fwrite( STDERR, "Unknown group adapter scenario.\n" );
        exit( 2 );
    }

    define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
    $GLOBALS['group_adapter'] = array(
        'calls'       => 0,
        'user_ids'    => array(),
        'option_writes' => 0,
        'management_calls' => array(
            'admin' => 0,
            'mod'   => 0,
        ),
        'management_events' => array(),
        'management_user_ids' => array(),
        'management_group_ids' => array(),
        'view_calls' => array(
            'admin' => 0,
            'member' => 0,
            'mod' => 0,
        ),
        'view_events' => array(),
        'view_user_ids' => array(),
        'view_group_ids' => array(),
        'submit_calls' => array(
            'member' => 0,
            'admin' => 0,
            'mod' => 0,
        ),
        'submit_events' => array(),
        'submit_user_ids' => array(),
        'submit_group_ids' => array(),
        'relationship_calls' => array(
            'member' => 0,
            'admin' => 0,
            'mod' => 0,
        ),
        'relationship_events' => array(),
        'relationship_user_ids' => array(),
        'relationship_group_ids' => array(),
        'current_user_id' => 'wrapper_current_principal' === $scenario ? 77 : 99,
        'principal_reads' => 0,
    );

    function get_current_user_id() {
        $GLOBALS['group_adapter']['principal_reads']++;
        return (int) $GLOBALS['group_adapter']['current_user_id'];
    }

    function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
        unset( $hook, $callback, $priority, $accepted_args );
    }

    function update_option( $name, $value, $autoload = null ) {
        unset( $name, $value, $autoload );
        $GLOBALS['group_adapter']['option_writes']++;
        return true;
    }

    function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
        unset( $name, $value, $deprecated, $autoload );
        $GLOBALS['group_adapter']['option_writes']++;
        return true;
    }

    function delete_option( $name ) {
        unset( $name );
        $GLOBALS['group_adapter']['option_writes']++;
        return true;
    }

    $host_scenarios = array( 'nonpositive', 'valid', 'missing_groups', 'empty_groups', 'malformed', 'object_result', 'scalar_groups' );
    if ( in_array( $scenario, $host_scenarios, true ) ) {
        eval( 'function groups_get_user_groups( $user_id ) { $GLOBALS["group_adapter"]["calls"]++; $GLOBALS["group_adapter"]["user_ids"][] = (int) $user_id; switch ( "' . $scenario . '" ) { case "valid": return array( "groups" => array( 201, "201", 0, "not-an-id", 203, -4, 201 ) ); case "missing_groups": return array( "other" => array( 201 ) ); case "empty_groups": return array( "groups" => array() ); case "scalar_groups": return array( "groups" => "19" ); case "malformed": return "malformed"; case "object_result": return (object) array( "groups" => array( 301 ) ); default: return array( "groups" => array( 301 ) ); } }' );
    }

    $management_scenarios = array(
        'management_admin_only',
        'management_moderator_only',
        'management_neither',
        'management_admin_without_moderator',
        'management_admin_and_moderator',
        'management_invalid_ids',
        'management_explicit_principal',
        'wrapper_current_principal',
    );
    if ( in_array( $scenario, $management_scenarios, true ) ) {
        $GLOBALS['group_adapter']['management_admin_result'] = in_array( $scenario, array( 'management_admin_only', 'management_admin_and_moderator', 'management_admin_without_moderator', 'management_explicit_principal', 'wrapper_current_principal' ), true );
        $GLOBALS['group_adapter']['management_mod_result'] = in_array( $scenario, array( 'management_moderator_only', 'management_admin_and_moderator' ), true );
        $GLOBALS['group_adapter']['management_expected_user_id'] = 'management_explicit_principal' === $scenario ? 17 : 77;
        eval( 'function groups_is_user_admin( $user_id, $group_id ) { $GLOBALS["group_adapter"]["management_calls"]["admin"]++; $GLOBALS["group_adapter"]["management_events"][] = "admin"; $GLOBALS["group_adapter"]["management_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["management_group_ids"][] = (int) $group_id; return (int) $user_id === (int) $GLOBALS["group_adapter"]["management_expected_user_id"] && ! empty( $GLOBALS["group_adapter"]["management_admin_result"] ); }' );
        if ( 'management_admin_without_moderator' !== $scenario ) {
            eval( 'function groups_is_user_mod( $user_id, $group_id ) { $GLOBALS["group_adapter"]["management_calls"]["mod"]++; $GLOBALS["group_adapter"]["management_events"][] = "mod"; $GLOBALS["group_adapter"]["management_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["management_group_ids"][] = (int) $group_id; return (int) $user_id === (int) $GLOBALS["group_adapter"]["management_expected_user_id"] && ! empty( $GLOBALS["group_adapter"]["management_mod_result"] ); }' );
        }
    }

    $view_scenarios = array(
        'view_function_absent',
        'view_invalid_ids',
        'view_missing_member_admin_defined',
        'view_member_only',
        'view_admin_only',
        'view_both',
        'view_neither',
        'view_missing_admin',
        'view_order',
        'view_moderator_present',
    );
    $view_scenario = 0 === strpos( $scenario, 'item_view_' )
        ? 'view_' . substr( $scenario, strlen( 'item_view_' ) )
        : $scenario;
    if ( in_array( $view_scenario, $view_scenarios, true ) ) {
        $GLOBALS['group_adapter']['view_admin_result'] = in_array( $view_scenario, array( 'view_admin_only', 'view_both', 'view_order', 'view_moderator_present', 'view_missing_member_admin_defined' ), true );
        $GLOBALS['group_adapter']['view_member_result'] = in_array( $view_scenario, array( 'view_member_only', 'view_both', 'view_missing_admin', 'view_moderator_present' ), true );

        if ( ! in_array( $view_scenario, array( 'view_function_absent', 'view_missing_member_admin_defined' ), true ) ) {
            eval( 'function groups_is_user_member( $user_id, $group_id ) { $GLOBALS["group_adapter"]["view_calls"]["member"]++; $GLOBALS["group_adapter"]["view_events"][] = "member"; $GLOBALS["group_adapter"]["view_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["view_group_ids"][] = (int) $group_id; return ! empty( $GLOBALS["group_adapter"]["view_member_result"] ); }' );
        }
        if ( ! in_array( $view_scenario, array( 'view_function_absent', 'view_missing_admin' ), true ) ) {
            eval( 'function groups_is_user_admin( $user_id, $group_id ) { $GLOBALS["group_adapter"]["view_calls"]["admin"]++; $GLOBALS["group_adapter"]["view_events"][] = "admin"; $GLOBALS["group_adapter"]["view_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["view_group_ids"][] = (int) $group_id; return ! empty( $GLOBALS["group_adapter"]["view_admin_result"] ); }' );
        }
        if ( 'view_moderator_present' === $view_scenario ) {
            eval( 'function groups_is_user_mod( $user_id, $group_id ) { $GLOBALS["group_adapter"]["view_calls"]["mod"]++; $GLOBALS["group_adapter"]["view_events"][] = "mod"; $GLOBALS["group_adapter"]["view_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["view_group_ids"][] = (int) $group_id; return true; }' );
        }
    }

    $submit_scenarios = array(
        'submit_function_absent',
        'submit_invalid_group',
        'submit_zero_user',
        'submit_negative_user',
        'submit_member',
        'submit_deny',
        'submit_exact_calls',
    );
    if ( in_array( $scenario, $submit_scenarios, true ) ) {
        if ( 'submit_function_absent' !== $scenario ) {
            eval( 'function groups_is_user_member( $user_id, $group_id ) { $GLOBALS["group_adapter"]["submit_calls"]["member"]++; $GLOBALS["group_adapter"]["submit_events"][] = "member"; $GLOBALS["group_adapter"]["submit_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["submit_group_ids"][] = (int) $group_id; return in_array( "' . $scenario . '", array( "submit_zero_user", "submit_member", "submit_exact_calls" ), true ); }' );
        }
        if ( 'submit_exact_calls' === $scenario ) {
            eval( 'function groups_is_user_admin( $user_id, $group_id ) { $GLOBALS["group_adapter"]["submit_calls"]["admin"]++; $GLOBALS["group_adapter"]["submit_events"][] = "admin"; unset( $user_id, $group_id ); return true; }' );
            eval( 'function groups_is_user_mod( $user_id, $group_id ) { $GLOBALS["group_adapter"]["submit_calls"]["mod"]++; $GLOBALS["group_adapter"]["submit_events"][] = "mod"; unset( $user_id, $group_id ); return true; }' );
        }
    }

    $relationship_scenarios = array(
        'relationship_function_absent',
        'relationship_invalid_group',
        'relationship_zero_user',
        'relationship_negative_user',
        'relationship_member',
        'relationship_deny',
        'relationship_exact_calls',
    );
    if ( in_array( $scenario, $relationship_scenarios, true ) ) {
        if ( 'relationship_function_absent' !== $scenario ) {
            eval( 'function groups_is_user_member( $user_id, $group_id ) { $GLOBALS["group_adapter"]["relationship_calls"]["member"]++; $GLOBALS["group_adapter"]["relationship_events"][] = "member"; $GLOBALS["group_adapter"]["relationship_user_ids"][] = (int) $user_id; $GLOBALS["group_adapter"]["relationship_group_ids"][] = (int) $group_id; return in_array( "' . $scenario . '", array( "relationship_zero_user", "relationship_member", "relationship_exact_calls" ), true ); }' );
        }
        if ( 'relationship_exact_calls' === $scenario ) {
            eval( 'function groups_is_user_admin( $user_id, $group_id ) { $GLOBALS["group_adapter"]["relationship_calls"]["admin"]++; $GLOBALS["group_adapter"]["relationship_events"][] = "admin"; unset( $user_id, $group_id ); return true; }' );
            eval( 'function groups_is_user_mod( $user_id, $group_id ) { $GLOBALS["group_adapter"]["relationship_calls"]["mod"]++; $GLOBALS["group_adapter"]["relationship_events"][] = "mod"; unset( $user_id, $group_id ); return true; }' );
        }
    }

    require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';

    if ( 'bootstrap' === $scenario ) {
        $result = array( 'loaded' => class_exists( 'Free_Library_Group_Adapter' ) );
    } elseif ( 'function_absent' === $scenario ) {
        $result = array(
            'ids'    => Free_Library_Group_Adapter::user_group_ids( 77 ),
            'manage' => Free_Library_Group_Adapter::user_can_manage_group( 77, 301 ),
        );
    } elseif ( 'nonpositive' === $scenario ) {
        $result = array(
            'zero'     => Free_Library_Group_Adapter::user_group_ids( 0 ),
            'negative' => Free_Library_Group_Adapter::user_group_ids( -7 ),
        );
    } elseif ( 'management_admin_only' === $scenario || 'management_moderator_only' === $scenario || 'management_neither' === $scenario || 'management_admin_without_moderator' === $scenario || 'management_admin_and_moderator' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_manage_group( 77, 301 ) );
    } elseif ( 'management_invalid_ids' === $scenario ) {
        $result = array(
            'zero_user'    => Free_Library_Group_Adapter::user_can_manage_group( 0, 301 ),
            'negative_user' => Free_Library_Group_Adapter::user_can_manage_group( -7, 301 ),
            'zero_group'   => Free_Library_Group_Adapter::user_can_manage_group( 77, 0 ),
            'negative_group' => Free_Library_Group_Adapter::user_can_manage_group( 77, -3 ),
        );
    } elseif ( 'management_explicit_principal' === $scenario ) {
        $result = array( 'adapter' => Free_Library_Group_Adapter::user_can_manage_group( 17, 301 ) );
    } elseif ( 'wrapper_current_principal' === $scenario ) {
        require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
        $result = array( 'wrapper' => free_library_user_can_manage_group( 301 ) );
    } elseif ( in_array( $scenario, array( 'view_function_absent', 'view_missing_member_admin_defined', 'view_member_only', 'view_admin_only', 'view_both', 'view_neither', 'view_missing_admin', 'view_order', 'view_moderator_present' ), true ) ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_view_group_collection_metadata( 17, 301 ) );
    } elseif ( in_array( $scenario, array( 'item_view_function_absent', 'item_view_missing_member_admin_defined', 'item_view_member_only', 'item_view_admin_only', 'item_view_both', 'item_view_neither', 'item_view_missing_admin', 'item_view_order', 'item_view_moderator_present' ), true ) ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_view_group_item_read( 17, 301 ) );
    } elseif ( 'submit_function_absent' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( 17, 301 ) );
    } elseif ( 'submit_invalid_group' === $scenario ) {
        $result = array(
            'zero_group' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( 17, 0 ),
            'negative_group' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( 17, -3 ),
        );
    } elseif ( 'submit_zero_user' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( 0, 301 ) );
    } elseif ( 'submit_negative_user' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( -7, 301 ) );
    } elseif ( 'submit_member' === $scenario || 'submit_deny' === $scenario || 'submit_exact_calls' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_submit_to_group_collection( 17, 301 ) );
    } elseif ( 'relationship_function_absent' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( 17, 301 ) );
    } elseif ( 'relationship_invalid_group' === $scenario ) {
        $result = array(
            'zero_group' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( 17, 0 ),
            'negative_group' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( 17, -3 ),
        );
    } elseif ( 'relationship_zero_user' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( 0, 301 ) );
    } elseif ( 'relationship_negative_user' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( -7, 301 ) );
    } elseif ( 'relationship_member' === $scenario || 'relationship_deny' === $scenario || 'relationship_exact_calls' === $scenario ) {
        $result = array( 'allowed' => Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship( 17, 301 ) );
    } elseif ( 'view_invalid_ids' === $scenario ) {
        $result = array(
            'zero_user' => Free_Library_Group_Adapter::user_can_view_group_collection_metadata( 0, 301 ),
            'negative_user' => Free_Library_Group_Adapter::user_can_view_group_collection_metadata( -7, 301 ),
            'zero_group' => Free_Library_Group_Adapter::user_can_view_group_collection_metadata( 17, 0 ),
            'negative_group' => Free_Library_Group_Adapter::user_can_view_group_collection_metadata( 17, -3 ),
        );
    } elseif ( 'item_view_invalid_ids' === $scenario ) {
        $result = array(
            'zero_user' => Free_Library_Group_Adapter::user_can_view_group_item_read( 0, 301 ),
            'negative_user' => Free_Library_Group_Adapter::user_can_view_group_item_read( -7, 301 ),
            'zero_group' => Free_Library_Group_Adapter::user_can_view_group_item_read( 17, 0 ),
            'negative_group' => Free_Library_Group_Adapter::user_can_view_group_item_read( 17, -3 ),
        );
    } else {
        $result = array( 'ids' => Free_Library_Group_Adapter::user_group_ids( 77 ) );
    }

    echo json_encode(
        array(
            'scenario' => $scenario,
            'result'   => $result,
            'calls'    => $GLOBALS['group_adapter']['calls'],
            'user_ids' => $GLOBALS['group_adapter']['user_ids'],
            'writes'   => $GLOBALS['group_adapter']['option_writes'],
            'management_calls' => $GLOBALS['group_adapter']['management_calls'],
            'management_events' => $GLOBALS['group_adapter']['management_events'],
            'management_user_ids' => $GLOBALS['group_adapter']['management_user_ids'],
            'management_group_ids' => $GLOBALS['group_adapter']['management_group_ids'],
            'view_calls' => $GLOBALS['group_adapter']['view_calls'],
            'view_events' => $GLOBALS['group_adapter']['view_events'],
            'view_user_ids' => $GLOBALS['group_adapter']['view_user_ids'],
            'view_group_ids' => $GLOBALS['group_adapter']['view_group_ids'],
            'submit_calls' => $GLOBALS['group_adapter']['submit_calls'],
            'submit_events' => $GLOBALS['group_adapter']['submit_events'],
            'submit_user_ids' => $GLOBALS['group_adapter']['submit_user_ids'],
            'submit_group_ids' => $GLOBALS['group_adapter']['submit_group_ids'],
            'relationship_calls' => $GLOBALS['group_adapter']['relationship_calls'],
            'relationship_events' => $GLOBALS['group_adapter']['relationship_events'],
            'relationship_user_ids' => $GLOBALS['group_adapter']['relationship_user_ids'],
            'relationship_group_ids' => $GLOBALS['group_adapter']['relationship_group_ids'],
            'principal_reads' => $GLOBALS['group_adapter']['principal_reads'],
        ),
        JSON_THROW_ON_ERROR
    );
    exit( 0 );
}

foreach ( array( 'navigation_absent', 'navigation_present' ) as $scenario ) {
	$actual = group_adapter_run_child( $scenario );
	group_adapter_assert( true === $actual['result'], 'Optional group navigation remains passive and finite.' );
}

foreach ( array( 'enrollment_missing_both', 'enrollment_missing_active', 'enrollment_missing_factory', 'enrollment_provider' ) as $scenario ) {
	$actual = group_adapter_run_child( $scenario );
	group_adapter_assert( array( 'enrollment' => true ) === $actual['result'], 'Passive enrollment adapter contract must pass independently of legacy membership authority.' );
}

foreach ( array( 'management_guard_absent', 'management_guard_mod_only', 'management_guard_present' ) as $scenario ) {
	$actual = group_adapter_run_child( $scenario );
	group_adapter_assert( array( 'management_guard' => true ) === $actual['result'], 'Management-provider guard preserves passive presence and real item authority.' );
}

$expected = array(
    'bootstrap' => array(
        'result'   => array( 'loaded' => true ),
        'calls'    => 0,
        'user_ids' => array(),
        'writes'   => 0,
    ),
    'function_absent' => array(
        'result'   => array( 'ids' => array(), 'manage' => false ),
        'calls'    => 0,
        'user_ids' => array(),
        'writes'   => 0,
        'management_calls' => array( 'admin' => 0, 'mod' => 0 ),
        'management_events' => array(),
        'management_user_ids' => array(),
        'management_group_ids' => array(),
        'principal_reads' => 0,
    ),
    'nonpositive' => array(
        'result'   => array( 'zero' => array(), 'negative' => array() ),
        'calls'    => 0,
        'user_ids' => array(),
        'writes'   => 0,
    ),
    'valid' => array(
        'result'   => array( 'ids' => array( 201, 203 ) ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'missing_groups' => array(
        'result'   => array( 'ids' => array() ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'empty_groups' => array(
        'result'   => array( 'ids' => array() ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'malformed' => array(
        'result'   => array( 'ids' => array() ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'object_result' => array(
        'result'   => array( 'ids' => array() ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'scalar_groups' => array(
        'result'   => array( 'ids' => array( 19 ) ),
        'calls'    => 1,
        'user_ids' => array( 77 ),
        'writes'   => 0,
    ),
    'management_admin_only' => array(
        'result' => array( 'allowed' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 77, 77 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 0,
    ),
    'management_moderator_only' => array(
        'result' => array( 'allowed' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 77, 77 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 0,
    ),
    'management_neither' => array(
        'result' => array( 'allowed' => false ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 77, 77 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 0,
    ),
    'management_admin_without_moderator' => array(
        'result' => array( 'allowed' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 0 ),
        'management_events' => array( 'admin' ),
        'management_user_ids' => array( 77 ),
        'management_group_ids' => array( 301 ),
        'principal_reads' => 0,
    ),
    'management_admin_and_moderator' => array(
        'result' => array( 'allowed' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 77, 77 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 0,
    ),
    'management_invalid_ids' => array(
        'result' => array( 'zero_user' => false, 'negative_user' => false, 'zero_group' => false, 'negative_group' => false ),
        'management_calls' => array( 'admin' => 0, 'mod' => 0 ),
        'management_events' => array(),
        'management_user_ids' => array(),
        'management_group_ids' => array(),
        'principal_reads' => 0,
    ),
    'management_explicit_principal' => array(
        'result' => array( 'adapter' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 17, 17 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 0,
    ),
    'wrapper_current_principal' => array(
        'result' => array( 'wrapper' => true ),
        'management_calls' => array( 'admin' => 1, 'mod' => 1 ),
        'management_events' => array( 'admin', 'mod' ),
        'management_user_ids' => array( 77, 77 ),
        'management_group_ids' => array( 301, 301 ),
        'principal_reads' => 1,
    ),
    'view_function_absent' => array(
        'result' => array( 'allowed' => false ),
        'view_calls' => array( 'admin' => 0, 'member' => 0, 'mod' => 0 ),
        'view_events' => array(),
        'view_user_ids' => array(),
        'view_group_ids' => array(),
    ),
    'view_invalid_ids' => array(
        'result' => array( 'zero_user' => false, 'negative_user' => false, 'zero_group' => false, 'negative_group' => false ),
        'view_calls' => array( 'admin' => 0, 'member' => 0, 'mod' => 0 ),
        'view_events' => array(),
        'view_user_ids' => array(),
        'view_group_ids' => array(),
    ),
    'view_missing_member_admin_defined' => array(
        'result' => array( 'allowed' => false ),
        'view_calls' => array( 'admin' => 0, 'member' => 0, 'mod' => 0 ),
        'view_events' => array(),
        'view_user_ids' => array(),
        'view_group_ids' => array(),
    ),
    'view_member_only' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'view_admin_only' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'view_both' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'view_neither' => array(
        'result' => array( 'allowed' => false ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'view_missing_admin' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 0, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'member' ),
        'view_user_ids' => array( 17 ),
        'view_group_ids' => array( 301 ),
    ),
    'view_order' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'view_moderator_present' => array(
        'result' => array( 'allowed' => true ),
        'view_calls' => array( 'admin' => 1, 'member' => 1, 'mod' => 0 ),
        'view_events' => array( 'admin', 'member' ),
        'view_user_ids' => array( 17, 17 ),
        'view_group_ids' => array( 301, 301 ),
    ),
    'submit_function_absent' => array(
        'result' => array( 'allowed' => false ),
        'submit_calls' => array( 'member' => 0, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array(),
        'submit_user_ids' => array(),
        'submit_group_ids' => array(),
    ),
    'submit_invalid_group' => array(
        'result' => array( 'zero_group' => false, 'negative_group' => false ),
        'submit_calls' => array( 'member' => 0, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array(),
        'submit_user_ids' => array(),
        'submit_group_ids' => array(),
    ),
    'submit_zero_user' => array(
        'result' => array( 'allowed' => true ),
        'submit_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array( 'member' ),
        'submit_user_ids' => array( 0 ),
        'submit_group_ids' => array( 301 ),
    ),
    'submit_negative_user' => array(
        'result' => array( 'allowed' => false ),
        'submit_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array( 'member' ),
        'submit_user_ids' => array( -7 ),
        'submit_group_ids' => array( 301 ),
    ),
    'submit_member' => array(
        'result' => array( 'allowed' => true ),
        'submit_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array( 'member' ),
        'submit_user_ids' => array( 17 ),
        'submit_group_ids' => array( 301 ),
    ),
    'submit_deny' => array(
        'result' => array( 'allowed' => false ),
        'submit_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array( 'member' ),
        'submit_user_ids' => array( 17 ),
        'submit_group_ids' => array( 301 ),
    ),
    'submit_exact_calls' => array(
        'result' => array( 'allowed' => true ),
        'submit_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'submit_events' => array( 'member' ),
        'submit_user_ids' => array( 17 ),
        'submit_group_ids' => array( 301 ),
    ),
    'relationship_function_absent' => array(
        'result' => array( 'allowed' => false ),
        'relationship_calls' => array( 'member' => 0, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array(),
        'relationship_user_ids' => array(),
        'relationship_group_ids' => array(),
    ),
    'relationship_invalid_group' => array(
        'result' => array( 'zero_group' => false, 'negative_group' => false ),
        'relationship_calls' => array( 'member' => 0, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array(),
        'relationship_user_ids' => array(),
        'relationship_group_ids' => array(),
    ),
    'relationship_zero_user' => array(
        'result' => array( 'allowed' => true ),
        'relationship_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array( 'member' ),
        'relationship_user_ids' => array( 0 ),
        'relationship_group_ids' => array( 301 ),
    ),
    'relationship_negative_user' => array(
        'result' => array( 'allowed' => false ),
        'relationship_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array( 'member' ),
        'relationship_user_ids' => array( -7 ),
        'relationship_group_ids' => array( 301 ),
    ),
    'relationship_member' => array(
        'result' => array( 'allowed' => true ),
        'relationship_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array( 'member' ),
        'relationship_user_ids' => array( 17 ),
        'relationship_group_ids' => array( 301 ),
    ),
    'relationship_deny' => array(
        'result' => array( 'allowed' => false ),
        'relationship_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array( 'member' ),
        'relationship_user_ids' => array( 17 ),
        'relationship_group_ids' => array( 301 ),
    ),
    'relationship_exact_calls' => array(
        'result' => array( 'allowed' => true ),
        'relationship_calls' => array( 'member' => 1, 'admin' => 0, 'mod' => 0 ),
        'relationship_events' => array( 'member' ),
        'relationship_user_ids' => array( 17 ),
        'relationship_group_ids' => array( 301 ),
    ),
);

foreach ( $expected as $scenario => $expectation ) {
    if ( 0 === strpos( $scenario, 'view_' ) ) {
        $expected[ 'item_' . $scenario ] = $expectation;
    }
}

foreach ( $expected as $scenario => $expectation ) {
    $actual = group_adapter_run_child( $scenario );
    group_adapter_assert( $expectation['result'] === ( $actual['result'] ?? null ), "{$scenario}: normalized result changed" );
    group_adapter_assert( ( $expectation['calls'] ?? 0 ) === ( $actual['calls'] ?? null ), "{$scenario}: host call count changed" );
    group_adapter_assert( ( $expectation['user_ids'] ?? array() ) === ( $actual['user_ids'] ?? null ), "{$scenario}: host user-ID arguments changed" );
    group_adapter_assert( ( $expectation['writes'] ?? 0 ) === ( $actual['writes'] ?? null ), "{$scenario}: adapter performed a write" );
    if ( isset( $expectation['management_calls'] ) ) {
        group_adapter_assert( $expectation['management_calls'] === ( $actual['management_calls'] ?? null ), "{$scenario}: management host call counts changed" );
        group_adapter_assert( $expectation['management_events'] === ( $actual['management_events'] ?? null ), "{$scenario}: management host call order changed" );
        group_adapter_assert( $expectation['management_user_ids'] === ( $actual['management_user_ids'] ?? null ), "{$scenario}: management user-ID arguments changed" );
        group_adapter_assert( $expectation['management_group_ids'] === ( $actual['management_group_ids'] ?? null ), "{$scenario}: management group-ID arguments changed" );
        group_adapter_assert( $expectation['principal_reads'] === ( $actual['principal_reads'] ?? null ), "{$scenario}: principal reads changed" );
    }
    if ( isset( $expectation['view_calls'] ) ) {
        group_adapter_assert( $expectation['view_calls'] === ( $actual['view_calls'] ?? null ), "{$scenario}: view host call counts changed" );
        group_adapter_assert( $expectation['view_events'] === ( $actual['view_events'] ?? null ), "{$scenario}: view host call order changed" );
        group_adapter_assert( $expectation['view_user_ids'] === ( $actual['view_user_ids'] ?? null ), "{$scenario}: view user-ID arguments changed" );
        group_adapter_assert( $expectation['view_group_ids'] === ( $actual['view_group_ids'] ?? null ), "{$scenario}: view group-ID arguments changed" );
    }
    if ( isset( $expectation['submit_calls'] ) ) {
        group_adapter_assert( $expectation['submit_calls'] === ( $actual['submit_calls'] ?? null ), "{$scenario}: submit host call counts changed" );
        group_adapter_assert( $expectation['submit_events'] === ( $actual['submit_events'] ?? null ), "{$scenario}: submit host call order changed" );
        group_adapter_assert( $expectation['submit_user_ids'] === ( $actual['submit_user_ids'] ?? null ), "{$scenario}: submit user-ID arguments changed" );
        group_adapter_assert( $expectation['submit_group_ids'] === ( $actual['submit_group_ids'] ?? null ), "{$scenario}: submit group-ID arguments changed" );
    }
    if ( isset( $expectation['relationship_calls'] ) ) {
        group_adapter_assert( $expectation['relationship_calls'] === ( $actual['relationship_calls'] ?? null ), "{$scenario}: relationship host call counts changed" );
        group_adapter_assert( $expectation['relationship_events'] === ( $actual['relationship_events'] ?? null ), "{$scenario}: relationship host call order changed" );
        group_adapter_assert( $expectation['relationship_user_ids'] === ( $actual['relationship_user_ids'] ?? null ), "{$scenario}: relationship user-ID arguments changed" );
        group_adapter_assert( $expectation['relationship_group_ids'] === ( $actual['relationship_group_ids'] ?? null ), "{$scenario}: relationship group-ID arguments changed" );
    }
}

$adapter_source  = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php' );
$plugin_source   = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$helper_source   = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php' );

$permission_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php' );
group_adapter_assert( false !== $adapter_source && false !== $plugin_source && false !== $helper_source && false !== $permission_source, 'Group adapter sources must be readable.' );
group_adapter_assert( false !== strpos( $adapter_source, 'final class Free_Library_Group_Adapter' ), 'Group adapter must remain final.' );
group_adapter_assert( 1 === substr_count( $adapter_source, 'public static function user_can_manage_group(' ), 'Group adapter must expose one management method.' );
group_adapter_assert( 1 === substr_count( $adapter_source, 'public static function user_can_view_group_collection_metadata(' ), 'Group adapter must expose one collection metadata-view method.' );
group_adapter_assert( 1 === substr_count( $adapter_source, 'public static function user_can_view_group_item_read(' ), 'Group adapter must expose one item-read method.' );
group_adapter_assert( 1 === substr_count( $adapter_source, 'public static function user_can_submit_to_group_collection(' ), 'Group adapter must expose one group-submission method.' );
group_adapter_assert( 1 === substr_count( $adapter_source, 'public static function user_can_mutate_item_collection_relationship(' ), 'Group adapter must expose one item-collection relationship mutation method.' );
group_adapter_assert( false !== strpos( $adapter_source, 'groups_is_user_admin( $user_id, $group_id )' ), 'Collection metadata-view must evaluate optional admin authority.' );
group_adapter_assert( false !== strpos( $adapter_source, 'groups_is_user_member( $user_id, $group_id )' ), 'Collection metadata-view must evaluate member authority.' );
group_adapter_assert( strpos( $plugin_source, 'class-free-library-group-adapter.php' ) < strpos( $plugin_source, 'includes/free-library-helpers.php' ), 'Production bootstrap must load the group adapter before helpers.' );
group_adapter_assert( false !== strpos( $helper_source, 'class-free-library-group-adapter.php' ), 'Direct helper loads must require the group adapter.' );
group_adapter_assert( false !== strpos( $permission_source, 'Free_Library_Group_Adapter::user_can_manage_group( $user_id, $group_id )' ), 'Group helper must delegate to the adapter.' );
foreach ( array( 'function __construct(', 'get_option(', 'update_option(', 'add_option(', 'delete_option(', 'add_action(', 'add_filter(', 'get_current_user_id(', 'current_user_can(', 'Free_Library_Database', 'wpdb', 'IARF', 'LMS', 'register_' ) as $forbidden ) {
    group_adapter_assert( false === stripos( $adapter_source, $forbidden ), "Adapter must not contain {$forbidden}." );
}

$view_method_start = strpos( $adapter_source, 'public static function user_can_view_group_collection_metadata(' );
$view_method_end = strpos( $adapter_source, 'public static function user_can_manage_group(', $view_method_start );
$view_method_source = false !== $view_method_start && false !== $view_method_end
    ? substr( $adapter_source, $view_method_start, $view_method_end - $view_method_start )
    : '';
group_adapter_assert( false === strpos( $view_method_source, 'groups_is_user_mod' ), 'Collection metadata-view must never consult moderator authority.' );

$item_view_method_start = strpos( $adapter_source, 'public static function user_can_view_group_item_read(' );
$item_view_method_end = strpos( $adapter_source, 'public static function user_can_manage_group(', $item_view_method_start );
$item_view_method_source = false !== $item_view_method_start && false !== $item_view_method_end
    ? substr( $adapter_source, $item_view_method_start, $item_view_method_end - $item_view_method_start )
    : '';
group_adapter_assert( false === strpos( $item_view_method_source, 'groups_is_user_mod' ), 'Item read must never consult moderator authority.' );

$submit_method_start = strpos( $adapter_source, 'public static function user_can_submit_to_group_collection(' );
$submit_method_end = strpos( $adapter_source, 'public static function user_can_manage_group(', $submit_method_start );
$submit_method_source = false !== $submit_method_start && false !== $submit_method_end
    ? substr( $adapter_source, $submit_method_start, $submit_method_end - $submit_method_start )
    : '';
group_adapter_assert( false === strpos( $submit_method_source, 'groups_is_user_admin' ), 'Group submission must never consult admin authority.' );
group_adapter_assert( false === strpos( $submit_method_source, 'groups_is_user_mod' ), 'Group submission must never consult moderator authority.' );

$relationship_method_start = strpos( $adapter_source, 'public static function user_can_mutate_item_collection_relationship(' );
$relationship_method_end = strpos( $adapter_source, 'public static function user_can_manage_group(', $relationship_method_start );
$relationship_method_source = false !== $relationship_method_start && false !== $relationship_method_end
    ? substr( $adapter_source, $relationship_method_start, $relationship_method_end - $relationship_method_start )
    : '';
group_adapter_assert( false === strpos( $relationship_method_source, 'groups_is_user_admin' ), 'Relationship mutation must never consult admin authority.' );
group_adapter_assert( false === strpos( $relationship_method_source, 'groups_is_user_mod' ), 'Relationship mutation must never consult moderator authority.' );

echo "Group adapter contract passed.\n";
