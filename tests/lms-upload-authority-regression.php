<?php

declare(strict_types=1);

error_reporting( E_ALL );

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

function lms_upload_authority_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

final class WP_Error {
	private string $code;
	private string $message;
	/** @var array<string,mixed> */
	private array $data;

	/** @param array<string,mixed> $data */
	public function __construct( string $code, string $message, array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	/** @return array<string,mixed> */
	public function get_error_data(): array {
		return $this->data;
	}
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function sanitize_key( $value ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) );
}

function sanitize_text_field( $value ): string {
	return trim( strip_tags( (string) $value ) );
}

/**
 * Return the fixture translation unchanged.
 *
 * @param string $message Translation message.
 * @param string $domain Translation domain.
 * @return string Message.
 */
function __( string $message, string $domain ): string {
	unset( $domain );
	return $message;
}

function get_current_user_id(): int {
	$GLOBALS['lms_upload_authority_user_reads']++;
	return $GLOBALS['lms_upload_authority_user_id'] ?? 19;
}

final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}

	public function get_namespace(): string {
		return 'free-library/v1';
	}
}

final class LMS_Upload_Authority_Request {
	/** @var array<string,mixed> */
	private array $params;

	/** @param array<string,mixed> $params */
	public function __construct( array $params ) {
		$this->params = $params;
	}

	/**
	 * Return ordinary request parameters.
	 *
	 * @return array<string,mixed> Request parameters.
	 */
	public function get_params(): array {
		return $this->params;
	}

	public function get_param( string $key ) {
		$GLOBALS['lms_upload_authority_field_reads'][] = $key;
		return $this->params[ $key ] ?? null;
	}
}

final class Free_Library_LMS_Authoring_Adapter {
	/** @var array<string,mixed>|null */
	public static ?array $result = null;
	/** @var array<int,array<int,mixed>> */
	public static array $calls = array();
	/**
	 * Captured continuation tuples.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	public static array $revalidation_calls = array();

	/**
	 * Capture the existing continuation authority tuple.
	 *
	 * @param mixed ...$arguments Existing authority fields.
	 * @return array<string,mixed>|null Configured decision.
	 */
	public static function revalidate_media_upload( ...$arguments ) {
		self::$revalidation_calls[] = $arguments;
		return self::$result;
	}


	/** @return array<string,mixed>|null */
	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
		self::$calls[] = array( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id );
		return self::$result;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

/** @return array<string,mixed> */
function lms_upload_authority_request( array $overrides = array() ): array {
	return array_merge(
		array(
			'lms_course_id'    => 41,
			'lms_entity_type'  => 'attachment',
			'lms_entity_id'    => 31,
			'version_role'     => 'main',
			'language_code'    => 'zh_hant_tw',
			'timeline_group'   => 'original',
			'expected_revision'=> 9,
		),
		$overrides
	);
}

/** @return array<string,mixed> */
function lms_upload_authority_result( string $decision = 'allow', string $reason = 'policy_allowed', int $current_revision = 9, int $source_version_id = 0 ): array {
	return array(
		'decision'          => $decision,
		'reason'            => $reason,
		'source_version_id' => $source_version_id,
		'current_revision'  => $current_revision,
		'contract_version'  => 1,
		'course_id'         => 41,
		'entity_type'       => 'attachment',
		'entity_id'         => 31,
		'role'              => 0 < $source_version_id ? 'translated_document' : 'main',
		'language_code'     => 'zh-Hant-TW',
		'timeline_group'    => 'original',
		'expected_revision' => 9,
		'source'            => 'gateway',
	);
}

$controller = new Free_Library_REST_Uploads_Controller();
$method     = new ReflectionMethod( Free_Library_Upload_LMS_Context::class, 'get_lms_upload_context' );

$invoke = static function ( array $params, bool $required = false, $principal_id = null, bool $continuing_upload = false ) use ( $controller, $method ) {
	unset( $controller );
	$GLOBALS['lms_upload_authority_user_reads']             = 0;
	$GLOBALS['lms_upload_authority_field_reads']            = array();
	Free_Library_LMS_Authoring_Adapter::$calls              = array();
	Free_Library_LMS_Authoring_Adapter::$revalidation_calls = array();
	return $method->invoke( null, new LMS_Upload_Authority_Request( $params ), $required, $principal_id, $continuing_upload );
};

$optional = $invoke( array() );
lms_upload_authority_assert( null === $optional, 'ordinary Library upload remains outside optional LMS authority' );
lms_upload_authority_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'ordinary upload performs no LMS or principal call' );

$required = $invoke( array(), true );
lms_upload_authority_assert( is_wp_error( $required ) && 'lms_upload_context_required' === $required->get_error_code() && 400 === $required->get_error_data()['status'], 'required LMS upload reports the established missing-context error' );
lms_upload_authority_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'missing required context performs no LMS or principal call' );

// Expected principals are strict caller preconditions, including ordinary uploads.
foreach ( array( 19, '19' ) as $expected_user_id ) {
	$bound_optional = $invoke( array( 'expected_user_id' => $expected_user_id ) );
	lms_upload_authority_assert( null === $bound_optional && 1 === $GLOBALS['lms_upload_authority_user_reads'], 'a matching ordinary principal is captured once without LMS authority' );
	lms_upload_authority_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls, 'matching ordinary principal grants no LMS authority' );
	Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result();
	$bound                                      = $invoke( lms_upload_authority_request( array( 'expected_user_id' => $expected_user_id ) ) );
	lms_upload_authority_assert( is_array( $bound ) && 19 === Free_Library_LMS_Authoring_Adapter::$calls[0][7] && 1 === $GLOBALS['lms_upload_authority_user_reads'], 'native and canonical multipart principals use one captured actor in the unchanged tuple' );
}

$invalid_expected_users = array( null, true, false, 0, -1, 19.0, '0', '-1', ' 19', '19 ', '019', '+19', '1.9e1', '19.0', "19\n", '', array(), (object) array(), (string) PHP_INT_MAX . '0' );
foreach ( $invalid_expected_users as $invalid_expected_user ) {
	foreach ( array( null, 73 ) as $explicit_actor ) {
		$refused = $invoke( lms_upload_authority_request( array( 'expected_user_id' => $invalid_expected_user ) ), false, $explicit_actor );
		lms_upload_authority_assert( is_wp_error( $refused ) && 'rest_upload_principal_changed' === $refused->get_error_code() && 403 === $refused->get_error_data()['status'] && 'The session changed. Reload before uploading.' === $refused->get_error_message(), 'malformed expected principal has the finite session-changed refusal' );
		lms_upload_authority_assert( array() === $GLOBALS['lms_upload_authority_field_reads'] && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'malformed expected principal reaches no course field, adapter or ambient principal' );
	}
}

foreach ( array( null, 73 ) as $explicit_actor ) {
	$refused = $invoke( lms_upload_authority_request( array( 'expected_user_id' => 20 ) ), true, $explicit_actor );
	lms_upload_authority_assert( is_wp_error( $refused ) && 'rest_upload_principal_changed' === $refused->get_error_code() && 403 === $refused->get_error_data()['status'], 'mismatched ambient or explicit actor is refused' );
	lms_upload_authority_assert( array() === $GLOBALS['lms_upload_authority_field_reads'] && array() === Free_Library_LMS_Authoring_Adapter::$calls && ( null === $explicit_actor ? 1 : 0 ) === $GLOBALS['lms_upload_authority_user_reads'], 'actor mismatch precedes all LMS fields and adapter work without ambient reads for an explicit actor' );
}
foreach ( array( 0, -1, 73.0, '73', false ) as $invalid_actor ) {
	$refused = $invoke( lms_upload_authority_request( array( 'expected_user_id' => 73 ) ), false, $invalid_actor );
	lms_upload_authority_assert( is_wp_error( $refused ) && 'rest_upload_principal_changed' === $refused->get_error_code() && array() === $GLOBALS['lms_upload_authority_field_reads'] && array() === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'bound explicit actor must itself be a native positive integer' );
}
foreach ( array( 0, -1 ) as $invalid_actor ) {
	$GLOBALS['lms_upload_authority_user_id'] = $invalid_actor;
	$refused                                 = $invoke( array( 'expected_user_id' => 19 ) );
	lms_upload_authority_assert( is_wp_error( $refused ) && 'rest_upload_principal_changed' === $refused->get_error_code() && 403 === $refused->get_error_data()['status'] && array() === $GLOBALS['lms_upload_authority_field_reads'] && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'bound native current principal must be positive before LMS work' );
}
unset( $GLOBALS['lms_upload_authority_user_id'] );

Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result();
foreach ( array( 73, '73' ) as $expected_user_id ) {
	$explicit = $invoke( lms_upload_authority_request( array( 'expected_user_id' => $expected_user_id ) ), true, 73 );
	lms_upload_authority_assert( is_array( $explicit ) && 73 === Free_Library_LMS_Authoring_Adapter::$calls[0][7] && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'bound explicit verified actor overrides ambient actor without an ambient read' );
	$continued = $invoke( lms_upload_authority_request( array( 'expected_user_id' => $expected_user_id ) ), true, 73, true );
	lms_upload_authority_assert( is_array( $continued ) && array() === Free_Library_LMS_Authoring_Adapter::$calls && array( 41, 'attachment', 31, 'main', 'zh_hant_tw', 'original', 9, 73 ) === Free_Library_LMS_Authoring_Adapter::$revalidation_calls[0] && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'continuation preserves the eight-field fresh-revalidation tuple and explicit principal' );
}
$explicit_omitted = $invoke( lms_upload_authority_request(), true, 73 );
lms_upload_authority_assert( is_array( $explicit_omitted ) && 73 === Free_Library_LMS_Authoring_Adapter::$calls[0][7] && 0 === $GLOBALS['lms_upload_authority_user_reads'], 'omission preserves existing verified-principal dispatch' );

Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result();
$allowed = $invoke( lms_upload_authority_request() );
lms_upload_authority_assert( is_array( $allowed ) && 'zh-Hant-TW' === $allowed['language_code'] && null === $allowed['source_version_id'], 'allowed gateway context is reduced to the established canonical payload' );
lms_upload_authority_assert( array( 41, 'attachment', 31, 'main', 'zh_hant_tw', 'original', 9, 19 ) === Free_Library_LMS_Authoring_Adapter::$calls[0], 'controller forwards one sanitized typed identity and explicit principal' );
lms_upload_authority_assert( 1 === $GLOBALS['lms_upload_authority_user_reads'], 'LMS upload captures the WordPress principal once' );

Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result();
$leading_zero_revision = $invoke( lms_upload_authority_request( array( 'expected_revision' => '09' ) ) );
lms_upload_authority_assert( is_array( $leading_zero_revision ) && 9 === Free_Library_LMS_Authoring_Adapter::$calls[0][6], 'form-encoded decimal revisions retain legacy integer coercion before the strict adapter boundary' );

Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result( 'allow', 'policy_allowed', 9, 77 );
$translated = $invoke( lms_upload_authority_request( array( 'version_role' => 'translated_document' ) ) );
lms_upload_authority_assert( is_array( $translated ) && 77 === $translated['source_version_id'] && 'translated_document' === $translated['role'], 'translated upload retains the Network-resolved canonical source version' );

$error_cases = array(
	'media_upload_context_required'   => array( 'media_upload_context_required', 400, 0 ),
	'invalid_request'                 => array( 'media_upload_context_required', 400, 0 ),
	'course_not_found'                => array( 'course_not_found', 404, 0 ),
	'policy_denied'                   => array( 'forbidden_lms_upload', 403, 0 ),
	'invalid_localization_entity'     => array( 'invalid_localization_entity', 400, 0 ),
	'localization_entity_not_found'   => array( 'localization_entity_not_found', 404, 0 ),
	'invalid_media_role'              => array( 'invalid_media_role', 400, 0 ),
	'course_media_language_required'  => array( 'course_media_language_required', 409, 0 ),
	'course_revision_conflict'        => array( 'course_revision_conflict', 409, 12 ),
	'source_version_required'         => array( 'translated_document_source_required', 409, 0 ),
	'context_invalid'                 => array( 'lms_upload_context_invalid', 409, 0 ),
);
foreach ( $error_cases as $reason => $expected ) {
	Free_Library_LMS_Authoring_Adapter::$result = lms_upload_authority_result( 'deny', $reason, $expected[2] );
	$error = $invoke( lms_upload_authority_request() );
	lms_upload_authority_assert( is_wp_error( $error ) && $expected[0] === $error->get_error_code() && $expected[1] === $error->get_error_data()['status'], "{$reason}: finite REST error mapping" );
	lms_upload_authority_assert( 1 === $GLOBALS['lms_upload_authority_user_reads'], "{$reason}: principal captured once" );
	if ( 'course_revision_conflict' === $reason ) {
		lms_upload_authority_assert( 9 === $error->get_error_data()['expected_revision'] && 12 === $error->get_error_data()['content_revision'], 'revision conflict retains only bounded revision evidence' );
	}
	if ( 'expected_revision_required' === $reason ) {
		lms_upload_authority_assert( 12 === $error->get_error_data()['content_revision'], 'required revision retains only bounded current revision evidence' );
	}
}

foreach ( array(
	lms_upload_authority_result( 'unavailable', 'migration_pending', 0 ),
	lms_upload_authority_result( 'deny', 'unknown_reason', 0 ),
	null,
) as $unsafe ) {
	Free_Library_LMS_Authoring_Adapter::$result = $unsafe;
	$error = $invoke( lms_upload_authority_request() );
	lms_upload_authority_assert( is_wp_error( $error ) && 'lms_upload_contract_unavailable' === $error->get_error_code() && 503 === $error->get_error_data()['status'], 'unavailable or malformed adapter result fails closed' );
}

echo "LMS upload authority regression passed.\n";
