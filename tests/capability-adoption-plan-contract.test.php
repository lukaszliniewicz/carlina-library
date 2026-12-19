<?php
/**
 * Contract checks for the pure capability-adoption preview.
 */
define( 'ABSPATH', __DIR__ );

$GLOBALS['free_library_capability_adoption_plan_calls'] = 0;
$GLOBALS['free_library_capability_adoption_plan_writes'] = 0;

function capability_adoption_plan_call_stub() {
    $GLOBALS['free_library_capability_adoption_plan_calls']++;
    return false;
}

function capability_adoption_plan_write_stub() {
    $GLOBALS['free_library_capability_adoption_plan_writes']++;
    return false;
}

function add_role( ...$args ) { capability_adoption_plan_write_stub(); }
function add_cap( ...$args ) { capability_adoption_plan_write_stub(); }
function remove_role( ...$args ) { capability_adoption_plan_write_stub(); }
function remove_cap( ...$args ) { capability_adoption_plan_write_stub(); }
function get_role( ...$args ) { capability_adoption_plan_call_stub(); return null; }
function get_roles( ...$args ) { capability_adoption_plan_call_stub(); return array(); }
function current_user_can( ...$args ) { capability_adoption_plan_call_stub(); return false; }
function get_option( ...$args ) { capability_adoption_plan_call_stub(); return false; }
function update_option( ...$args ) { capability_adoption_plan_write_stub(); return false; }
function add_action( ...$args ) { capability_adoption_plan_call_stub(); }
function add_filter( ...$args ) { capability_adoption_plan_call_stub(); }
function register_rest_route( ...$args ) { capability_adoption_plan_write_stub(); return false; }
function wp_remote_get( ...$args ) { capability_adoption_plan_call_stub(); return false; }

function capability_adoption_plan_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function capability_adoption_plan_source( $relative_path ) {
    $path = dirname( __DIR__ ) . '/' . $relative_path;
    capability_adoption_plan_assert( is_file( $path ), "Expected source file: {$relative_path}" );
    $source = file_get_contents( $path );
    capability_adoption_plan_assert( false !== $source, "Expected readable source file: {$relative_path}" );
    return $source;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-capability-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-capability-adoption-plan.php';

$source = capability_adoption_plan_source( 'free-library/includes/core/class-free-library-capability-adoption-plan.php' );
capability_adoption_plan_assert( false !== strpos( $source, 'final class Free_Library_Capability_Adoption_Plan' ), 'The planner must be final.' );
capability_adoption_plan_assert( 1 === substr_count( $source, 'const SCHEMA_VERSION = 1;' ), 'The planner schema version must be declared once.' );
capability_adoption_plan_assert( 1 === substr_count( $source, 'public static function preview(' ), 'The planner must expose one public preview method.' );
foreach ( array( 'add_role', 'add_cap', 'remove_role', 'remove_cap', 'get_role', 'get_roles', 'wp_roles', 'current_user_can', 'get_option', 'update_option', 'user-meta', 'hooks', 'routes', 'remote', 'files', 'logs' ) as $forbidden ) {
    capability_adoption_plan_assert( false === stripos( $source, $forbidden ), "The planner must not contain {$forbidden}." );
}

$ambient_globals = array(
    'free_library_installation_profile' => 'iarf',
    'free_library_identity_kind' => 'organization',
    'free_library_detected_integrations' => array( 'buddypress' => true, 'lms' => true ),
    'free_library_current_role' => 'administrator',
);
foreach ( $ambient_globals as $key => $value ) {
    $GLOBALS[ $key ] = $value;
}

$passive_valid_snapshot     = array(
	'role_slug'    => 'editor',
	'capabilities' => array(),
);
$passive_invalid_containers = array(
	null,
	false,
	17,
	'synthetic-untrusted-container',
	(object) array( 'role_slug' => 'editor' ),
	array( 'named' => $passive_valid_snapshot ),
	array( 1 => $passive_valid_snapshot ),
);
foreach ( $passive_invalid_containers as $invalid_container ) {
	foreach ( array(
		Free_Library_Capability_Adoption_Plan::preview( $invalid_container, array() ),
		Free_Library_Capability_Adoption_Plan::preview( array( $passive_valid_snapshot ), $invalid_container ),
	) as $invalid_plan ) {
		capability_adoption_plan_assert(
			in_array( 'malformed_input', $invalid_plan['reason_codes'], true )
			&& array() === $invalid_plan['roles']
			&& false === $invalid_plan['preview_ready']
			&& false === $invalid_plan['apply_ready'],
			'Non-list containers must retain a finite, non-applying malformed preview.'
		);
	}
}
$passive_invalid_rows = array(
	null,
	false,
	17,
	'editor',
	(object) array(
		'role_slug'    => 'editor',
		'capabilities' => array(),
		'template'     => 'member',
	),
);
foreach ( $passive_invalid_rows as $invalid_row ) {
	foreach ( array(
		Free_Library_Capability_Adoption_Plan::preview( array( $invalid_row ), array() ),
		Free_Library_Capability_Adoption_Plan::preview( array( $passive_valid_snapshot ), array( $invalid_row ) ),
	) as $invalid_plan ) {
		capability_adoption_plan_assert(
			in_array( 'invalid_role_slug', $invalid_plan['reason_codes'], true )
			&& array() === $invalid_plan['roles']
			&& false === $invalid_plan['preview_ready']
			&& false === $invalid_plan['apply_ready'],
			'Non-array records must be rejected before later record fields are read.'
		);
	}
}

$empty = Free_Library_Capability_Adoption_Plan::preview();
capability_adoption_plan_assert(
    array(
        'schema_version',
        'capability_contract_schema_version',
        'mode',
        'preview_ready',
        'apply_ready',
        'assignment_requested',
        'roles',
        'conflicts',
        'summary',
        'posture',
        'reason_codes',
    ) === array_keys( $empty ),
    'The planner top-level key order must be stable.'
);
capability_adoption_plan_assert( 1 === $empty['schema_version'], 'Planner schema version must be 1.' );
capability_adoption_plan_assert( 1 === $empty['capability_contract_schema_version'], 'Planner must expose the capability schema version.' );
capability_adoption_plan_assert( 'preview_only' === $empty['mode'], 'Planner mode must be preview_only.' );
capability_adoption_plan_assert( true === $empty['preview_ready'], 'An empty preview is valid.' );
capability_adoption_plan_assert( false === $empty['apply_ready'], 'Planner apply_ready must remain false.' );
capability_adoption_plan_assert( false === $empty['assignment_requested'], 'Empty input must not request assignment.' );
capability_adoption_plan_assert( array() === $empty['roles'], 'Empty input must not infer roles.' );
capability_adoption_plan_assert( array() === $empty['conflicts'], 'Empty input must not produce conflicts.' );
capability_adoption_plan_assert( array( 'no_assignments_requested' ) === $empty['reason_codes'], 'Empty input must explain that no assignment was requested.' );
capability_adoption_plan_assert( array( 'roles_requested' => 0, 'roles_planned' => 0, 'additions' => 0, 'removals' => 0 ) === $empty['summary'], 'Empty summary must be exact.' );
capability_adoption_plan_assert( array( 'applied', 'persisted', 'legacy_checks_authoritative', 'authority' ) === array_keys( $empty['posture'] ), 'Posture key order must be stable.' );
capability_adoption_plan_assert( false === $empty['posture']['applied'] && false === $empty['posture']['persisted'], 'The preview must report no application or persistence.' );
capability_adoption_plan_assert( true === $empty['posture']['legacy_checks_authoritative'], 'Legacy checks must remain authoritative.' );
capability_adoption_plan_assert( 'future_explicit_adoption' === $empty['posture']['authority'], 'The planner authority marker must be bounded.' );

$role_snapshots = array(
    array(
        'role_slug' => 'member',
        'capabilities' => array( 'free_library_annotate', 'read' ),
    ),
    array(
        'role_slug' => 'editor',
        'capabilities' => array(
            'edit_posts' => true,
            'free_library_create_items' => true,
            'free_library_comment' => false,
            'unrelated_core_capability' => true,
        ),
    ),
);
$assignments = array(
    array( 'role_slug' => 'member', 'template' => 'member' ),
    array( 'role_slug' => 'editor', 'template' => 'contributor' ),
);
$plan = Free_Library_Capability_Adoption_Plan::preview( $role_snapshots, $assignments );
capability_adoption_plan_assert( true === $plan['preview_ready'], 'A valid explicit preview must be ready.' );
capability_adoption_plan_assert( false === $plan['apply_ready'], 'A preview can never be apply-ready.' );
capability_adoption_plan_assert( true === $plan['assignment_requested'], 'Nonempty assignments must be reported.' );
capability_adoption_plan_assert( array( 'assignment_transport_unavailable' ) === $plan['reason_codes'], 'Valid explicit previews must identify the unavailable future transport.' );
capability_adoption_plan_assert( array( 'editor', 'member' ) === array_column( $plan['roles'], 'role_slug' ), 'Roles must be sorted by role slug.' );
capability_adoption_plan_assert( 2 === $plan['summary']['roles_requested'] && 2 === $plan['summary']['roles_planned'], 'Role summary must count requested and planned assignments.' );
capability_adoption_plan_assert( 0 === $plan['summary']['removals'], 'The planner must never propose removals.' );
foreach ( $plan['roles'] as $role ) {
    capability_adoption_plan_assert( array( 'role_slug', 'template', 'additions', 'removals' ) === array_keys( $role ), 'Role plan key order must be stable.' );
    capability_adoption_plan_assert( array() === $role['removals'], 'Every role plan must retain an empty removal set.' );
}
$editor_plan = $plan['roles'][0];
capability_adoption_plan_assert( 'contributor' === $editor_plan['template'], 'The editor assignment must use the explicit template.' );
capability_adoption_plan_assert(
    array( 'free_library_edit_own_items', 'free_library_delete_own_items', 'free_library_share_items', 'free_library_annotate', 'free_library_comment' ) === $editor_plan['additions'],
    'Known false or missing capabilities must be added in template order.'
);
capability_adoption_plan_assert( array( 'free_library_comment' ) === $plan['roles'][1]['additions'], 'Member must retain known capabilities and add no unrelated capability.' );
capability_adoption_plan_assert( 6 === $plan['summary']['additions'], 'Addition summary must be deterministic.' );

$reordered_plan = Free_Library_Capability_Adoption_Plan::preview(
    array_reverse( $role_snapshots ),
    array_reverse( $assignments )
);
capability_adoption_plan_assert( $plan === $reordered_plan, 'Equivalent input order must produce identical output.' );

$conflicting_assignment_snapshots = array(
    array( 'role_slug' => 'editor', 'capabilities' => array() ),
);
$conflicting_assignments = array(
    array( 'role_slug' => 'editor', 'template' => 'member' ),
    array( 'role_slug' => 'editor', 'template' => 'contributor' ),
);
$conflicting_assignments_reversed = Free_Library_Capability_Adoption_Plan::preview(
    $conflicting_assignment_snapshots,
    array_reverse( $conflicting_assignments )
);
$conflicting_assignments_forward = Free_Library_Capability_Adoption_Plan::preview(
    $conflicting_assignment_snapshots,
    $conflicting_assignments
);
capability_adoption_plan_assert(
    $conflicting_assignments_forward === $conflicting_assignments_reversed,
    'Conflicting assignment order must not change the complete preview.'
);
capability_adoption_plan_assert(
    array( array( 'code' => 'duplicate_assignment', 'role_slug' => 'editor', 'template' => '' ) ) === $conflicting_assignments_forward['conflicts'],
    'Duplicate assignment conflicts must redact the competing template.'
);

$duplicate_unknown_template_forward = Free_Library_Capability_Adoption_Plan::preview(
    $conflicting_assignment_snapshots,
    array(
        array( 'role_slug' => 'editor', 'template' => 'member' ),
        array( 'role_slug' => 'editor', 'template' => 'not-a-template' ),
    )
);
$duplicate_unknown_template_reversed = Free_Library_Capability_Adoption_Plan::preview(
    $conflicting_assignment_snapshots,
    array(
        array( 'role_slug' => 'editor', 'template' => 'not-a-template' ),
        array( 'role_slug' => 'editor', 'template' => 'member' ),
    )
);
capability_adoption_plan_assert(
    $duplicate_unknown_template_forward === $duplicate_unknown_template_reversed,
    'Duplicate assignment issue unions must be independent of candidate order.'
);
capability_adoption_plan_assert(
    array(
        array( 'code' => 'duplicate_assignment', 'role_slug' => 'editor', 'template' => '' ),
        array( 'code' => 'unknown_template', 'role_slug' => 'editor', 'template' => '' ),
    ) === $duplicate_unknown_template_forward['conflicts'],
    'Duplicate assignments must retain every bounded candidate issue without echoing template input.'
);

$duplicate_snapshot_variants = array(
    array( 'free_library_comment' => false ),
    array( 'free_library_unknown_capability' => true ),
);
$duplicate_snapshot_forward = Free_Library_Capability_Adoption_Plan::preview(
    array(
        array( 'role_slug' => 'editor', 'capabilities' => $duplicate_snapshot_variants[0] ),
        array( 'role_slug' => 'editor', 'capabilities' => $duplicate_snapshot_variants[1] ),
    ),
    array( array( 'role_slug' => 'editor', 'template' => 'member' ) )
);
$duplicate_snapshot_reversed = Free_Library_Capability_Adoption_Plan::preview(
    array(
        array( 'role_slug' => 'editor', 'capabilities' => $duplicate_snapshot_variants[1] ),
        array( 'role_slug' => 'editor', 'capabilities' => $duplicate_snapshot_variants[0] ),
    ),
    array( array( 'role_slug' => 'editor', 'template' => 'member' ) )
);
capability_adoption_plan_assert( $duplicate_snapshot_forward === $duplicate_snapshot_reversed, 'Duplicate snapshot order must not change the complete preview.' );
capability_adoption_plan_assert(
    array(
        array( 'code' => 'duplicate_role_snapshot', 'role_slug' => 'editor', 'template' => '' ),
        array( 'code' => 'unknown_capability', 'role_slug' => 'editor', 'template' => '' ),
    ) === $duplicate_snapshot_forward['conflicts'],
    'Duplicate snapshots must retain all bounded candidate conflict codes.'
);

$duplicate_snapshot_malformed_forward = Free_Library_Capability_Adoption_Plan::preview(
    array(
        array( 'role_slug' => 'editor', 'capabilities' => array() ),
        array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_comment' => 'yes' ) ),
    ),
    array( array( 'role_slug' => 'editor', 'template' => 'member' ) )
);
$duplicate_snapshot_malformed_reversed = Free_Library_Capability_Adoption_Plan::preview(
    array(
        array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_comment' => 'yes' ) ),
        array( 'role_slug' => 'editor', 'capabilities' => array() ),
    ),
    array( array( 'role_slug' => 'editor', 'template' => 'member' ) )
);
capability_adoption_plan_assert( $duplicate_snapshot_malformed_forward === $duplicate_snapshot_malformed_reversed, 'Valid/malformed duplicate snapshot order must not change the complete preview.' );
capability_adoption_plan_assert(
    array(
        array( 'code' => 'duplicate_role_snapshot', 'role_slug' => 'editor', 'template' => '' ),
        array( 'code' => 'malformed_capabilities', 'role_slug' => 'editor', 'template' => '' ),
    ) === $duplicate_snapshot_malformed_forward['conflicts'],
    'Duplicate snapshots must retain malformed candidate conflicts.'
);

$idempotent = Free_Library_Capability_Adoption_Plan::preview(
    array(
        array(
            'role_slug' => 'editor',
            'capabilities' => array_fill_keys( Free_Library_Capability_Contract::get_schema()['role_templates']['contributor'], true ),
        ),
    ),
    array( array( 'role_slug' => 'editor', 'template' => 'contributor' ) )
);
capability_adoption_plan_assert( array() === $idempotent['roles'][0]['additions'], 'Already enabled target capabilities must be a no-op.' );
capability_adoption_plan_assert( 0 === $idempotent['summary']['additions'], 'Idempotent previews must report no additions.' );

$false_target = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_comment' => false ) ) ),
    array( array( 'role_slug' => 'editor', 'template' => 'member' ) )
);
capability_adoption_plan_assert( array( 'free_library_annotate', 'free_library_comment' ) === $false_target['roles'][0]['additions'], 'False target capabilities must be planned as additions.' );

$conflict_cases = array(
    array(
        'name' => 'malformed role snapshot',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_comment' => 'yes' ) ) ),
        'assignments' => array( array( 'role_slug' => 'editor', 'template' => 'member' ) ),
        'code' => 'malformed_capabilities',
    ),
    array(
        'name' => 'unknown capability',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_not_a_capability' => true ) ) ),
        'assignments' => array( array( 'role_slug' => 'editor', 'template' => 'member' ) ),
        'code' => 'unknown_capability',
    ),
    array(
        'name' => 'duplicate unrelated capability',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array( 'read', 'read' ) ) ),
        'assignments' => array( array( 'role_slug' => 'editor', 'template' => 'member' ) ),
        'code' => 'malformed_capabilities',
    ),
    array(
        'name' => 'unknown template',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array() ) ),
        'assignments' => array( array( 'role_slug' => 'editor', 'template' => 'not-a-template' ) ),
        'code' => 'unknown_template',
    ),
    array(
        'name' => 'unknown role',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array() ) ),
        'assignments' => array( array( 'role_slug' => 'not-a-snapshot', 'template' => 'member' ) ),
        'code' => 'unknown_role',
    ),
    array(
        'name' => 'duplicate role snapshot',
        'snapshots' => array(
            array( 'role_slug' => 'editor', 'capabilities' => array() ),
            array( 'role_slug' => 'editor', 'capabilities' => array() ),
        ),
        'assignments' => array( array( 'role_slug' => 'editor', 'template' => 'member' ) ),
        'code' => 'duplicate_role_snapshot',
    ),
    array(
        'name' => 'duplicate assignment',
        'snapshots' => array( array( 'role_slug' => 'editor', 'capabilities' => array() ) ),
        'assignments' => array(
            array( 'role_slug' => 'editor', 'template' => 'member' ),
            array( 'role_slug' => 'editor', 'template' => 'member' ),
        ),
        'code' => 'duplicate_assignment',
    ),
);
foreach ( $conflict_cases as $case ) {
    $conflict_plan = Free_Library_Capability_Adoption_Plan::preview( $case['snapshots'], $case['assignments'] );
    capability_adoption_plan_assert( false === $conflict_plan['preview_ready'], $case['name'] . ' must fail preview closed.' );
    capability_adoption_plan_assert( false === $conflict_plan['apply_ready'], $case['name'] . ' must never be apply-ready.' );
    capability_adoption_plan_assert( in_array( $case['code'], array_column( $conflict_plan['conflicts'], 'code' ), true ), $case['name'] . ' must expose its bounded conflict code.' );
}

$malformed_slug = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'Editor', 'capabilities' => array() ) ),
    array( array( 'role_slug' => 'Editor', 'template' => 'member' ) )
);
capability_adoption_plan_assert( false === $malformed_slug['preview_ready'], 'Role slugs must already be normalized lowercase.' );

$empty_assignment_with_conflict = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'editor', 'capabilities' => array( 'free_library_not_a_capability' => true ) ) ),
    array()
);
capability_adoption_plan_assert(
    array( 'no_assignments_requested', 'unknown_capability' ) === $empty_assignment_with_conflict['reason_codes'],
    'No-assignment posture must remain first without discarding a later-sorting conflict code.'
);

$secret_input = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'Bearer-token-SECRET', 'capabilities' => array( 'free_library_secret_token' => true ) ) ),
    array( array( 'role_slug' => 'Bearer-token-SECRET', 'template' => 'member', 'secret' => 'do-not-serialize' ) )
);
$secret_serialized = serialize( $secret_input );
capability_adoption_plan_assert( false === strpos( $secret_serialized, 'Bearer-token-SECRET' ), 'Arbitrary role input must not be serialized.' );
capability_adoption_plan_assert( false === strpos( $secret_serialized, 'do-not-serialize' ), 'Arbitrary assignment input must not be serialized.' );
capability_adoption_plan_assert( false === strpos( $secret_serialized, 'free_library_secret_token' ), 'Unknown capability input must not be serialized.' );

$unknown_role_secret = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'editor', 'capabilities' => array() ) ),
    array( array( 'role_slug' => 'bearer-token-secret', 'template' => 'member' ) )
);
capability_adoption_plan_assert( false === strpos( serialize( $unknown_role_secret ), 'bearer-token-secret' ), 'Unknown-role conflict payloads must not echo role input.' );

$malformed_assignment_secret = Free_Library_Capability_Adoption_Plan::preview(
    array( array( 'role_slug' => 'editor', 'capabilities' => array() ) ),
    array( array( 'role_slug' => 'bearer-token-secret', 'template' => 'member', 'extra' => 'do-not-serialize' ) )
);
$malformed_assignment_serialized = serialize( $malformed_assignment_secret );
capability_adoption_plan_assert( false === strpos( $malformed_assignment_serialized, 'bearer-token-secret' ), 'Malformed assignment conflict payloads must not echo role input.' );
capability_adoption_plan_assert( false === strpos( $malformed_assignment_serialized, 'do-not-serialize' ), 'Malformed assignment conflict payloads must not echo arbitrary values.' );

capability_adoption_plan_assert( 0 === $GLOBALS['free_library_capability_adoption_plan_calls'], 'The planner must not call host read APIs.' );
capability_adoption_plan_assert( 0 === $GLOBALS['free_library_capability_adoption_plan_writes'], 'The planner must not call host write APIs.' );

fwrite( STDOUT, "PASS: capability adoption plan\n" );
