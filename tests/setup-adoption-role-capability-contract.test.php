<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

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
function __( $message, $domain = null ) { return $message; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function translate_user_role( $value ) { return $value; }

$GLOBALS['role_contract_roles'] = array(
    'subscriber' => array( 'name' => 'Subscriber' ),
    'administrator' => array( 'name' => '<b>Administrator</b>' ),
    'editor' => array( 'name' => 'Editor' ),
    'contributor' => array( 'name' => 'Contributor' ),
    'custom_reader' => array( 'name' => 'Reader' ),
);
$GLOBALS['role_contract_capabilities'] = array(
    'administrator' => array( 'free_library_manage_installation' => false, 'free_library_manage_catalogue' => true ),
    'editor' => array( 'free_library_create_items' => true ),
    'contributor' => array(),
    'subscriber' => array( 'free_library_annotate' => false ),
    'custom_reader' => array( 'free_library_comment' => true ),
);
$GLOBALS['role_contract_writes'] = 0;

function wp_roles() {
    return (object) array( 'roles' => $GLOBALS['role_contract_roles'] );
}

function get_role( $slug ) {
    if ( ! array_key_exists( $slug, $GLOBALS['role_contract_capabilities'] ) ) {
        return null;
    }
    return (object) array( 'capabilities' => $GLOBALS['role_contract_capabilities'][ $slug ] );
}

function setup_role_contract_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function setup_role_contract_set_state( $role_slug, $capability, $state ) {
    if ( 'absent' === $state ) {
        unset( $GLOBALS['role_contract_capabilities'][ $role_slug ][ $capability ] );
        return;
    }
    $GLOBALS['role_contract_capabilities'][ $role_slug ][ $capability ] = 'true' === $state ? true : ( 'false' === $state ? false : $state );
}

function setup_role_contract_restore_stage( $stage ) {
    foreach ( $stage['assignments'] as $assignment ) {
        foreach ( $assignment['preconditions']['capabilities'] as $capability => $state ) {
            setup_role_contract_set_state( $assignment['role_slug'], $capability, $state );
        }
    }
}

function setup_role_contract_wrong_state( $state ) {
    return 'true' === $state ? 'false' : ( 'false' === $state || 'absent' === $state ? 'true' : 'false' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-capability-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-preset-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-role-capability.php';

$role_template_fixture = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/tests/fixtures/setup-adoption/role-template-capabilities.json' ), true, 512, JSON_THROW_ON_ERROR );
setup_role_contract_assert( is_array( $role_template_fixture ) && Free_Library_Capability_Contract::get_schema()['role_templates'] === $role_template_fixture, 'The shared role-template fixture must match the static capability contract.' );

$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-adoption-role-capability.php' );
setup_role_contract_assert( false !== strpos( $source, 'final class Free_Library_Setup_Adoption_Role_Capability' ), 'Role preparation boundary must be final.' );
foreach ( array( 'add_role(', 'remove_role(', 'update_option(', 'register_rest_route(' ) as $forbidden ) {
    setup_role_contract_assert( false === strpos( $source, $forbidden ), "Role capability stage must not call {$forbidden}." );
}
setup_role_contract_assert( false !== strpos( $source, 'add_capability(' ) && false !== strpos( $source, 'restore_capability(' ), 'Role executor must expose only its bounded capability mutation methods.' );

$candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'organization_library' );
setup_role_contract_assert( ! is_wp_error( $candidates ), 'Organization role candidates must be readable.' );
setup_role_contract_assert( array( 'administrators', 'managers', 'members' ) === array_column( $candidates['assignments'], 'assignment_key' ), 'Preset assignment keys must be server-derived and ordered.' );
setup_role_contract_assert( array( 'administrator', 'contributor', 'custom_reader', 'editor', 'subscriber' ) === array_column( $candidates['assignments'][0]['roles'], 'role_slug' ), 'Role candidates must be bounded and sorted by slug.' );
setup_role_contract_assert( 'administrator' === $candidates['assignments'][0]['suggested_role_slug'], 'Administrator must be suggested only when it exists.' );
setup_role_contract_assert( 'editor' === $candidates['assignments'][1]['suggested_role_slug'], 'Editor must be suggested for managers only when it exists.' );
setup_role_contract_assert( 'subscriber' === $candidates['assignments'][2]['suggested_role_slug'], 'Subscriber must be suggested for members only when it exists.' );
setup_role_contract_assert( 'Administrator' === $candidates['assignments'][0]['roles'][0]['role_name'] && false === strpos( $candidates['assignments'][0]['roles'][0]['role_name'], '<' ) && strlen( $candidates['assignments'][0]['roles'][0]['role_name'] ) <= 255, 'Role display names must be translated, stripped, and byte-bounded.' );
setup_role_contract_assert( false === strpos( serialize( $candidates ), 'free_library_manage_installation' ), 'Candidate response must not contain raw capabilities.' );

$stage = Free_Library_Setup_Adoption_Role_Capability::prepare(
    'organization_library',
    array(
        array( 'assignment_key' => 'administrators', 'role_slug' => 'administrator' ),
        array( 'assignment_key' => 'managers', 'role_slug' => 'editor' ),
        array( 'assignment_key' => 'members', 'role_slug' => 'subscriber' ),
    )
);
setup_role_contract_assert( ! is_wp_error( $stage ) && Free_Library_Setup_Adoption_Role_Capability::valid_stage( $stage ), 'A complete server-bound role stage must validate.' );
setup_role_contract_assert( 'false' === $stage['assignments'][0]['preconditions']['capabilities']['free_library_manage_installation'], 'False capability preimages must remain distinct.' );
setup_role_contract_assert( 'true' === $stage['assignments'][0]['preconditions']['capabilities']['free_library_manage_catalogue'], 'True capability preimages must remain distinct.' );
setup_role_contract_assert( 'absent' === $stage['assignments'][0]['preconditions']['capabilities']['free_library_manage_members'], 'Absent capability preimages must remain distinct.' );

$publisher_stage = Free_Library_Setup_Adoption_Role_Capability::prepare(
    'personal_publisher',
    array(
        array( 'assignment_key' => 'owner', 'role_slug' => 'administrator' ),
        array( 'assignment_key' => 'contributors', 'role_slug' => 'contributor' ),
    )
);
$contributor_capabilities = Free_Library_Capability_Contract::get_schema()['role_templates']['contributor'];
setup_role_contract_assert( ! is_wp_error( $publisher_stage ) && $contributor_capabilities === array_keys( $publisher_stage['assignments'][1]['preconditions']['capabilities'] ) && ! array_key_exists( 'free_library_manage_installation', $publisher_stage['assignments'][1]['preconditions']['capabilities'] ), 'Snapshots must contain only the selected fixed template capabilities.' );

$family_candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'family_library' );
$circle_candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'private_circle' );
setup_role_contract_assert( ! is_wp_error( $family_candidates ) && array( 'owner', 'members' ) === array_column( $family_candidates['assignments'], 'assignment_key' ) && $circle_candidates['assignments'] === $family_candidates['assignments'], 'A family has the role assignments of a private circle.' );

$public = Free_Library_Setup_Adoption_Role_Capability::public_stage( $stage );
setup_role_contract_assert( false === strpos( serialize( $public ), 'preconditions' ) && false === strpos( serialize( $public ), 'capabilities' ), 'Public role stage must redact preimages and capability maps.' );
setup_role_contract_assert( array( 'assignment_key', 'role_slug', 'role_name', 'template', 'additions', 'progress', 'summary', 'status', 'verification' ) === array_keys( $public['assignments'][0] ), 'Public assignment DTO must remain bounded.' );
setup_role_contract_assert( 0 === $GLOBALS['role_contract_writes'], 'Role preparation must remain read-only.' );

// One unrepresentable registered role is skipped, not fatal to the registry.
$role_contract_roles_backup        = $GLOBALS['role_contract_roles'];
$role_contract_capabilities_backup = $GLOBALS['role_contract_capabilities'];
$GLOBALS['role_contract_roles']['bad role.'] = array( 'name' => 'Bad Role' );
$representable_candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'organization_library' );
setup_role_contract_assert( ! is_wp_error( $representable_candidates ) && ! in_array( 'bad role.', array_column( $representable_candidates['assignments'][0]['roles'], 'role_slug' ), true ), 'One unrepresentable registered role does not disable every role choice.' );
unset( $GLOBALS['role_contract_roles']['bad role.'] );

// The candidate cap bounds the response, never exact selection.
for ( $role_index = 0; $role_index < 70; ++$role_index ) {
    $bulk_slug = sprintf( 'bulk_%02d', $role_index );
    $GLOBALS['role_contract_roles'][ $bulk_slug ]       = array( 'name' => 'Bulk ' . $role_index );
    $GLOBALS['role_contract_capabilities'][ $bulk_slug ] = array();
}
$bounded_candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'personal_vault' );
setup_role_contract_assert( true === $bounded_candidates['truncated'] && ! in_array( 'bulk_69', array_column( $bounded_candidates['assignments'][0]['roles'], 'role_slug' ), true ), 'The candidates response stays bounded.' );
$late_stage = Free_Library_Setup_Adoption_Role_Capability::prepare( 'personal_vault', array( array( 'assignment_key' => 'owner', 'role_slug' => 'bulk_69' ) ) );
setup_role_contract_assert( ! is_wp_error( $late_stage ) && 'bulk_69' === $late_stage['assignments'][0]['role_slug'], 'A role sorted beyond the candidate cap remains selectable by exact slug.' );
$GLOBALS['role_contract_roles']        = $role_contract_roles_backup;
$GLOBALS['role_contract_capabilities'] = $role_contract_capabilities_backup;

// Malformed persisted additions are refused before any string conversion.
$malformed_stage = $stage;
$malformed_stage['assignments'][0]['additions'] = array( array( 'not-a-capability' ) );
$conversion_warning = null;
set_error_handler(
    static function ( $severity, $message ) use ( &$conversion_warning ) {
        $conversion_warning = $message;
        return true;
    }
);
$malformed_stage_valid = Free_Library_Setup_Adoption_Role_Capability::valid_stage( $malformed_stage );
restore_error_handler();
setup_role_contract_assert( false === $malformed_stage_valid && null === $conversion_warning, 'Malformed persisted additions are refused without an array-to-string conversion warning.' );

$proof_capabilities = array_keys( $stage['assignments'][0]['preconditions']['capabilities'] );
$role_contract_proof_original_capabilities = $GLOBALS['role_contract_capabilities'];
foreach ( array( 'planned', 'rolled_back' ) as $proof_mode ) {
    setup_role_contract_restore_stage( $stage );
    $proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, $proof_mode );
    setup_role_contract_assert( ! is_wp_error( $proof ) && array( 'drift_count' ) === array_keys( $proof ) && 0 === $proof['drift_count'], "Healthy {$proof_mode} role state must be archival-safe." );
}

foreach ( $stage['assignments'] as $assignment ) {
    foreach ( $assignment['target']['capabilities'] as $capability => $state ) {
        setup_role_contract_set_state( $assignment['role_slug'], $capability, $state );
    }
}
$verified = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'verified' );
setup_role_contract_assert( ! is_wp_error( $verified ) && 0 === $verified['drift_count'], 'Healthy verified role state must be archival-safe.' );
$verified_stage = $stage;
$verified_stage['status'] = 'verified';
$verified_stage['rollback'] = array( 'reason_codes' => array(), 'status' => 'available' );
$verified_stage['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
foreach ( $verified_stage['assignments'] as &$verified_assignment ) {
    $verified_assignment['status'] = 'verified';
    $verified_assignment['progress']['completed'] = $verified_assignment['additions'];
    $verified_assignment['progress']['changed'] = $verified_assignment['additions'];
    foreach ( $verified_assignment['target']['capabilities'] as $capability => $state ) {
        setup_role_contract_set_state( $verified_assignment['role_slug'], $capability, $state );
    }
}
unset( $verified_assignment );
$verified_terminal_proof = Free_Library_Setup_Adoption_Role_Capability::prove_verified( $verified_stage );
setup_role_contract_assert( ! is_wp_error( $verified_terminal_proof ), 'A fully applied role stage must expose a semantic verified proof.' );
setup_role_contract_restore_stage( $stage );

$compensated_stage = $stage;
$compensated_stage['status'] = 'rolled_back';
$compensated_stage['rollback'] = array( 'reason_codes' => array(), 'status' => 'rolled_back' );
$compensated_stage['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
foreach ( $compensated_stage['assignments'] as &$compensated_assignment ) {
    $compensated_assignment['status'] = 'rolled_back';
    foreach ( $compensated_assignment['preconditions']['capabilities'] as $capability => $state ) {
        setup_role_contract_set_state( $compensated_assignment['role_slug'], $capability, $state );
    }
}
unset( $compensated_assignment );
$compensated_terminal_proof = Free_Library_Setup_Adoption_Role_Capability::prove_compensated( $compensated_stage );
setup_role_contract_assert( ! is_wp_error( $compensated_terminal_proof ), 'A prepared-but-unapplied role stage must expose a semantic compensated proof.' );
setup_role_contract_restore_stage( $stage );

$partial_compensated_stage = $stage;
$partial_compensated_stage['status'] = 'rolled_back';
$partial_compensated_stage['rollback'] = array( 'reason_codes' => array(), 'status' => 'rolled_back' );
$partial_compensated_stage['verification'] = array( 'reason_codes' => array(), 'status' => 'verified' );
foreach ( $partial_compensated_stage['assignments'] as &$partial_assignment ) {
    $partial_assignment['status'] = 'rolled_back';
    $changed = array_slice( $partial_assignment['additions'], 0, 1 );
    $partial_assignment['progress']['completed'] = $changed;
    $partial_assignment['progress']['changed'] = $changed;
    $partial_assignment['progress']['restored'] = array_reverse( $changed );
    foreach ( $partial_assignment['preconditions']['capabilities'] as $capability => $state ) {
        setup_role_contract_set_state( $partial_assignment['role_slug'], $capability, $state );
    }
}
unset( $partial_assignment );
$partial_compensated_proof = Free_Library_Setup_Adoption_Role_Capability::prove_compensated( $partial_compensated_stage );
setup_role_contract_assert( ! is_wp_error( $partial_compensated_proof ), 'A fully compensated partial role apply must prove with only its changed subset restored.' );
$partial_compensated_stage['assignments'][0]['progress']['restored'] = array();
$partial_unrestored_proof = Free_Library_Setup_Adoption_Role_Capability::prove_compensated( $partial_compensated_stage );
setup_role_contract_assert( is_wp_error( $partial_unrestored_proof ), 'A partially restored role stage must remain ineligible for compensation proof.' );
setup_role_contract_restore_stage( $stage );

$applying = $stage;
$applying['status'] = 'applying';
$applying_capability = $applying['assignments'][0]['additions'][0];
$applying['assignments'][0]['status'] = 'applying';
$applying['assignments'][0]['progress']['in_flight'] = $applying_capability;
setup_role_contract_set_state( $applying['assignments'][0]['role_slug'], $applying_capability, 'true' );
$applying_proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $applying, 'applying' );
setup_role_contract_assert( ! is_wp_error( $applying_proof ) && 0 === $applying_proof['drift_count'], 'Applying in-flight capability may be at its target.' );
setup_role_contract_restore_stage( $stage );

$rollback_pending = $stage;
$rollback_pending['status'] = 'rollback_pending';
$rollback_capability = $rollback_pending['assignments'][0]['additions'][0];
$rollback_pending['assignments'][0]['status'] = 'rollback_pending';
$rollback_pending['assignments'][0]['progress']['completed'] = array( $rollback_capability );
$rollback_pending['assignments'][0]['progress']['changed'] = array( $rollback_capability );
$rollback_pending['assignments'][0]['progress']['in_flight'] = $rollback_capability;
setup_role_contract_set_state( $rollback_pending['assignments'][0]['role_slug'], $rollback_capability, $stage['assignments'][0]['preconditions']['capabilities'][ $rollback_capability ] );
$rollback_proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $rollback_pending, 'rollback_pending' );
setup_role_contract_assert( ! is_wp_error( $rollback_proof ) && 0 === $rollback_proof['drift_count'], 'Rollback in-flight capability may be at its precondition.' );

setup_role_contract_restore_stage( $stage );
$one_mismatch_capability = $proof_capabilities[0];
setup_role_contract_set_state( 'administrator', $one_mismatch_capability, setup_role_contract_wrong_state( $stage['assignments'][0]['preconditions']['capabilities'][ $one_mismatch_capability ] ) );
$one_mismatch = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'planned' );
setup_role_contract_assert( ! is_wp_error( $one_mismatch ) && 1 === $one_mismatch['drift_count'], 'One role capability mismatch must be counted once.' );

setup_role_contract_restore_stage( $stage );
$second_mismatch_capability = $proof_capabilities[1];
setup_role_contract_set_state( 'administrator', $one_mismatch_capability, setup_role_contract_wrong_state( $stage['assignments'][0]['preconditions']['capabilities'][ $one_mismatch_capability ] ) );
setup_role_contract_set_state( 'administrator', $second_mismatch_capability, setup_role_contract_wrong_state( $stage['assignments'][0]['preconditions']['capabilities'][ $second_mismatch_capability ] ) );
$two_mismatches = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'planned' );
setup_role_contract_assert( ! is_wp_error( $two_mismatches ) && 2 === $two_mismatches['drift_count'], 'Two distinct role capability mismatches must remain distinguishable.' );

setup_role_contract_restore_stage( $stage );
$uncertain_capability = $proof_capabilities[2];
setup_role_contract_set_state( 'administrator', $one_mismatch_capability, setup_role_contract_wrong_state( $stage['assignments'][0]['preconditions']['capabilities'][ $one_mismatch_capability ] ) );
setup_role_contract_set_state( 'administrator', $uncertain_capability, 'unexpected' );
$uncertain = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'planned' );
setup_role_contract_assert( is_wp_error( $uncertain ) && 'free_library_setup_adoption_unavailable' === $uncertain->get_error_code(), 'Later capability uncertainty must override an earlier mismatch.' );

$GLOBALS['role_contract_capabilities'] = $role_contract_proof_original_capabilities;
unset( $GLOBALS['role_contract_capabilities']['administrator'] );
$missing_role = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'planned' );
setup_role_contract_assert( is_wp_error( $missing_role ) && 'free_library_setup_adoption_unavailable' === $missing_role->get_error_code(), 'Missing roles must fail closed during archival proof.' );
$GLOBALS['role_contract_capabilities'] = $role_contract_proof_original_capabilities;

$non_boolean = $stage;
setup_role_contract_set_state( 'administrator', $one_mismatch_capability, 'unexpected' );
$non_boolean_proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $non_boolean, 'planned' );
setup_role_contract_assert( is_wp_error( $non_boolean_proof ) && 'free_library_setup_adoption_unavailable' === $non_boolean_proof->get_error_code(), 'Non-boolean capability state must fail closed.' );
setup_role_contract_restore_stage( $stage );

$malformed_stage = $stage;
unset( $malformed_stage['assignments'] );
$malformed_proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $malformed_stage, 'planned' );
setup_role_contract_assert( is_wp_error( $malformed_proof ) && 'free_library_setup_adoption_unavailable' === $malformed_proof->get_error_code(), 'Malformed role stages must fail closed.' );
$invalid_mode = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $stage, 'not-a-mode' );
setup_role_contract_assert( is_wp_error( $invalid_mode ) && 'free_library_setup_adoption_unavailable' === $invalid_mode->get_error_code(), 'Invalid archival proof modes must fail closed.' );
setup_role_contract_assert( false === strpos( serialize( $one_mismatch ), 'free_library_' ), 'Archival proof DTO must not expose capability names or raw maps.' );
setup_role_contract_assert( 0 === $GLOBALS['role_contract_writes'], 'Archival proof must remain read-only.' );

$duplicate_assignment = Free_Library_Setup_Adoption_Role_Capability::prepare(
    'organization_library',
    array(
        array( 'assignment_key' => 'administrators', 'role_slug' => 'administrator' ),
        array( 'assignment_key' => 'administrators', 'role_slug' => 'editor' ),
        array( 'assignment_key' => 'members', 'role_slug' => 'subscriber' ),
    )
);
setup_role_contract_assert( is_wp_error( $duplicate_assignment ), 'Duplicate assignment keys must fail closed.' );

$duplicate_role = Free_Library_Setup_Adoption_Role_Capability::prepare(
    'organization_library',
    array(
        array( 'assignment_key' => 'administrators', 'role_slug' => 'administrator' ),
        array( 'assignment_key' => 'managers', 'role_slug' => 'administrator' ),
        array( 'assignment_key' => 'members', 'role_slug' => 'subscriber' ),
    )
);
setup_role_contract_assert( is_wp_error( $duplicate_role ), 'Duplicate target roles must fail closed.' );

$unknown_role = Free_Library_Setup_Adoption_Role_Capability::prepare(
    'personal_vault',
    array( array( 'assignment_key' => 'owner', 'role_slug' => 'missing_role' ) )
);
setup_role_contract_assert( is_wp_error( $unknown_role ), 'Unknown target roles must fail closed.' );

$iarf = Free_Library_Setup_Adoption_Role_Capability::candidates( 'iarf_organization' );
setup_role_contract_assert( is_wp_error( $iarf ) && 'free_library_setup_adoption_role_capability_unavailable' === $iarf->get_error_code(), 'Organisation role candidates must be unavailable.' );

$role_contract_roles = array();
$role_contract_capabilities = array();
for ( $index = 0; $index < 65; $index++ ) {
    $slug = 'role_' . str_pad( (string) $index, 2, '0', STR_PAD_LEFT );
    $role_contract_roles[ $slug ] = array( 'name' => 'Role ' . $index );
    $role_contract_capabilities[ $slug ] = array();
}
$truncated_candidates = Free_Library_Setup_Adoption_Role_Capability::candidates( 'personal_vault' );
setup_role_contract_assert( ! is_wp_error( $truncated_candidates ) && true === $truncated_candidates['truncated'] && 64 === $truncated_candidates['summary']['roles'] && 64 === count( $truncated_candidates['assignments'][0]['roles'] ), 'Candidate responses must explicitly report role-list truncation.' );

fwrite( STDOUT, "PASS: setup adoption role capability contract\n" );
