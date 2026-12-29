<?php
/** Focused runtime tests for provenance validation, preservation, and safe public display. */
declare(strict_types=1);
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['editorial_caps']         = array();
$GLOBALS['editorial_options']      = array();
$GLOBALS['editorial_children']     = array();
$GLOBALS['editorial_text_calls']   = array();
$GLOBALS['editorial_translations'] = array();
class WP_Error {
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
	public function get_error_code() {
		return $this->code; }
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function __( $value, $domain = '' ) {
	$GLOBALS['editorial_translations'][] = array( $value, $domain );
	return $value;
}
function sanitize_textarea_field( $value ) {
	$GLOBALS['editorial_text_calls'][] = $value;
	return trim( strip_tags( $value ) );
}
function get_option( $name, $default = false ) {
	return $GLOBALS['editorial_options'][ $name ] ?? $default; }
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['editorial_caps'], true ); }
function user_can( $id, $cap ) {
	return $id === 9 && $cap === 'free_library_curate_recommendations'; }
function get_current_user_id() {
	return 8; }
function free_library_get_item_for_permissions( $id ) {
	return $GLOBALS['editorial_children'][ $id ] ?? null; }
require_once __DIR__ . '/../free-library/includes/core/class-free-library-recommendations.php';
$checks = 0;
function check( $condition, $message ) {
	global $checks;
	$checks++;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 ); }
}
function error_is( $value, $code ) {
	return is_wp_error( $value ) && $value->get_error_code() === $code; }
foreach ( array(
	array( '', 'Editorial selection', true ),
	array( '0', 'Editorial selection', true ),
	array( '  Custom label  ', 'Custom label', false ),
) as $label_case ) {
	$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ] = array( 'label' => $label_case[0] );
	$GLOBALS['editorial_text_calls']   = array();
	$GLOBALS['editorial_translations'] = array();
	$label_settings                    = Free_Library_Recommendations::settings();
	check( $label_case[1] === $label_settings['label'], 'settings preserve configured-label truthiness and sanitization' );
	check( array( $label_case[0], '' ) === $GLOBALS['editorial_text_calls'], 'each public settings field is sanitized exactly once' );
	check(
		( $label_case[2] ? array( array( 'Editorial selection', 'free-library' ) ) : array() ) === $GLOBALS['editorial_translations'],
		'only the selected label fallback is translated'
	);
}
$GLOBALS['editorial_options'] = array();
$community                    = array(
	'is_recommendation' => true,
	'author_id'         => 8,
	'extra_data'        => array( 'custom' => 'preserve' ),
	'submission_reason' => 'A personal recommendation.',
);
check( Free_Library_Recommendations::kind( $community ) === 'community', 'legacy recommendations default to community regardless of author role' );
check( ! Free_Library_Recommendations::settings()['enabled'], 'neutral installations default editorial authoring off' );
$claim = array(
	'is_recommendation'             => true,
	'recommendation_kind'           => 'editorial',
	'recommendation_provider_name'  => 'Example Institute',
	'recommendation_provider_url'   => 'https://provider.example/',
	'recommendation_editorial_note' => 'A useful introduction.',
);
check( error_is( Free_Library_Recommendations::validate_write( $claim ), 'editorial_recommendation_forbidden' ), 'ordinary submitter cannot assert editorial authority' );
$GLOBALS['editorial_caps'] = array( 'edit_others_posts' );
check( error_is( Free_Library_Recommendations::validate_write( $claim ), 'editorial_recommendation_forbidden' ), 'general editor permission is not a curation grant' );
$GLOBALS['editorial_caps'] = array( 'manage_options' );
check( error_is( Free_Library_Recommendations::validate_write( $claim ), 'editorial_recommendations_disabled' ), 'even administrators must enable new editorial authoring' );
$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ] = array(
	'enabled'      => true,
	'label'        => 'Library selection',
	'curator_name' => 'Example Library',
	'show_note'    => true,
);
check( true === Free_Library_Recommendations::validate_write( $claim ), 'enabled administrator may create editorial recommendations' );
$GLOBALS['editorial_caps'] = array( Free_Library_Recommendations::CAPABILITY );
check( true === Free_Library_Recommendations::validate_write( $claim ), 'explicit curator capability authorizes curation' );
check( Free_Library_Recommendations::can_curate( 9 ) && ! Free_Library_Recommendations::can_curate( 10 ), 'explicit principal cannot borrow current operator permission' );
$saved = Free_Library_Recommendations::prepare_storage( $claim, $community );
$item  = array_merge( $community, $saved );
check( Free_Library_Recommendations::kind( $item ) === 'editorial', 'kind survives canonical storage' );
check( $item['extra_data']['custom'] === 'preserve', 'conversion preserves unrelated dynamic fields' );
check( $item['extra_data']['recommendation_v1']['curated_by_user_id'] === 8, 'operator provenance is retained server-side' );
$public = Free_Library_Recommendations::project(
	array_merge(
		$item,
		array(
			'submitter'    => array( 'name' => 'Operator' ),
			'authors_full' => array( array( 'name' => 'Real Lecturer' ) ),
		)
	),
	$item
);
check( $public['submitter'] === null && $public['submission_reason'] === '', 'editorial public display omits personal recommender and reason' );
check( ! isset( $public['extra_data']['recommendation_v1'] ), 'public and editable extra_data never expose protected provenance envelope' );
check( $public['authors_full'][0]['name'] === 'Real Lecturer', 'real creator attribution is untouched' );
check( $public['recommendation']['provider_name'] === 'Example Institute' && $public['recommendation']['curator_name'] === 'Example Library', 'provider and curator are distinct' );
check( Free_Library_Recommendations::display( $public )['kind'] === 'editorial', 'server renderers consume already-redacted DTOs correctly' );
check( Free_Library_Recommendations::kind( $public ) === 'community', 'presentation claims alone are not authoritative storage for permission checks' );
$edited = Free_Library_Recommendations::prepare_storage(
	array(
		'title'      => 'Changed',
		'extra_data' => array( 'another' => 'field' ),
	),
	$item
);
check( $edited['extra_data']['recommendation_v1'] === $item['extra_data']['recommendation_v1'], 'unrelated dynamic-field replacement cannot erase curation provenance' );
$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ]['enabled'] = false;
check( true === Free_Library_Recommendations::validate_write( array( 'title' => 'Changed' ), $item ), 'existing editorial items remain maintainable while authoring is disabled' );
check( Free_Library_Recommendations::presentation( $item )['kind'] === 'editorial', 'disabling never reclassifies published selections' );
$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ]['show_note'] = false;
check( Free_Library_Recommendations::presentation( $item )['editorial_note'] === '', 'public note visibility is configurable' );
$edit = Free_Library_Recommendations::project( $item, $item, true );
check( $edit['recommendation_editorial_note'] === 'A useful introduction.', 'hidden editorial notes are retained for editing' );
$GLOBALS['editorial_caps'] = array();
check( error_is( Free_Library_Recommendations::validate_write( array( 'title' => 'Hijacked' ), $item ), 'editorial_recommendation_forbidden' ), 'existing editorial material cannot be edited by an ordinary owner' );
$forged = array(
	'extra_data' => array(
		'recommendation_v1' => array(
			'schema_version' => 1,
			'kind'           => 'editorial',
		),
	),
);
check( error_is( Free_Library_Recommendations::validate_write( $forged ), 'reserved_recommendation_metadata' ), 'raw JSON cannot forge provenance' );
$forged['extra_data'] = json_encode( $forged['extra_data'] );
check( error_is( Free_Library_Recommendations::validate_write( $forged ), 'reserved_recommendation_metadata' ), 'JSON-encoded envelope cannot bypass reservation' );
$GLOBALS['editorial_children'][42] = $item;
$GLOBALS['editorial_caps']         = array( 'manage_options' );
$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ]['enabled'] = true;
foreach ( array( 'javascript:alert(1)', 'https://user:secret@provider.example/', "https://provider.example/\npath", 'https://provider.example\\@bad.example/' ) as $url ) {
	check( error_is( Free_Library_Recommendations::validate_write( array_merge( $claim, array( 'recommendation_provider_url' => $url ) ) ), 'invalid_recommendation_provider_url' ), 'unsafe provider URL rejected' );
}
check( error_is( Free_Library_Recommendations::validate_write( array_merge( $claim, array( 'recommendation_kind' => 'official' ) ) ), 'invalid_recommendation_kind' ), 'unsupported provenance enum rejected' );
check( error_is( Free_Library_Recommendations::validate_write( array( 'is_recommendation' => false ), $item ), 'editorial_requires_recommendation' ), 'recommendation flag cannot silently remove provenance' );
check(
	true === Free_Library_Recommendations::validate_write(
		array(
			'recommendation_kind' => 'community',
			'is_recommendation'   => false,
		),
		$item
	),
	'authorised explicit downgrade is supported'
);
$downgraded = Free_Library_Recommendations::prepare_storage( array( 'recommendation_kind' => 'community' ), $item );
check( ! isset( $downgraded['extra_data']['recommendation_v1'] ) && $downgraded['extra_data']['custom'] === 'preserve', 'explicit downgrade removes only provenance envelope' );
check( Free_Library_Recommendations::project( array( 'id' => 1 ), array( 'is_recommendation' => false ) ) === array( 'id' => 1 ), 'non-recommendation DTOs remain unchanged' );

// Where recommendations are switched off, nothing shows one, nobody makes one, and what is stored stays.
$GLOBALS['editorial_options'][ Free_Library_Recommendations::OPTION_NAME ]['used'] = false;
check( error_is( Free_Library_Recommendations::validate_write( array( 'is_recommendation' => 1 ) ), 'recommendations_off' ), 'a new recommendation is refused' );
check( error_is( Free_Library_Recommendations::validate_write( $claim ), 'recommendations_off' ), 'so is an editorial one' );
check( error_is( Free_Library_Recommendations::validate_write( $forged ), 'reserved_recommendation_metadata' ), 'provenance still cannot be forged' );
$form = array(
	'title'               => 'Changed',
	'is_recommendation'   => '0',
	'recommendation_kind' => 'community',
);
check( true === Free_Library_Recommendations::validate_write( $form, $item ), 'the form, which does not know of the recommendation, can be saved' );
$kept = Free_Library_Recommendations::prepare_storage( $form, $item );
check( ! array_key_exists( 'is_recommendation', $kept ) && $kept['extra_data']['recommendation_v1'] === $item['extra_data']['recommendation_v1'], 'and leaves it as it is' );
$plain = Free_Library_Recommendations::project( $item + array( 'submitter' => 'Somebody' ), $item, true );
check( false === $plain['is_recommendation'] && 'Somebody' === $plain['submitter'] && ! isset( $plain['recommendation'], $plain['recommendation_kind'] ) && ! isset( $plain['extra_data']['recommendation_v1'] ), 'the work is shown as any other' );
check( 0 === Free_Library_Recommendations::project( array( 'is_recommendation' => 1 ), $item, true )['is_recommendation'], 'in the kind of number that was there' );
$GLOBALS['editorial_caps'] = array();
check( error_is( Free_Library_Recommendations::validate_write( array( 'title' => 'Hijacked' ), $item ), 'editorial_recommendation_forbidden' ), 'whoever may not curate still may not change it' );
check( false === Free_Library_Recommendations::settings()['used'] && true === Free_Library_Recommendations::sanitize_settings( array() )['used'] && false === Free_Library_Recommendations::sanitize_settings( array( 'used' => false ) )['used'], 'the switch is read and kept' );

$source = file_get_contents( __DIR__ . '/../free-library/includes/services/class-free-library-item-write-service.php' );
check( substr_count( $source, 'Free_Library_Recommendations::validate_write' ) >= 4 && strpos( $source, 'Free_Library_Recommendations::prepare_storage' ) !== false, 'canonical create/update and storage boundary are wired' );
echo "Editorial recommendation runtime tests passed ({$checks} assertions).\n";
