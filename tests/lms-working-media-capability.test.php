<?php
/**
 * OAuth working-course media capability contract tests.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.Files.FileName -- Repository PHP contract tests use the exact .test.php suffix.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated contract test keeps WordPress stubs and finite collaborators in one process.
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'AUTH_SALT', 'lms-working-media-capability-synthetic-salt' );

$GLOBALS['lms_working_media_user_id']              = 41;
$GLOBALS['lms_working_media_context']              = null;
$GLOBALS['lms_working_media_capture_reference']    = null;
$GLOBALS['lms_working_media_capture_throws']       = false;
$GLOBALS['lms_working_media_capture_hook']         = null;
$GLOBALS['lms_working_media_verify_allowed']       = true;
$GLOBALS['lms_working_media_verify_hook']          = null;
$GLOBALS['lms_working_media_verify_calls']         = array();
$GLOBALS['lms_working_media_capture_calls']        = array();
$GLOBALS['lms_working_media_navigation_calls']     = array();
$GLOBALS['lms_working_media_navigation_error']     = false;
$GLOBALS['lms_working_media_navigation_throws']    = false;
$GLOBALS['lms_working_media_navigation_hook']      = null;
$GLOBALS['lms_working_media_navigation_authority'] = 'working';
$GLOBALS['lms_working_media_version']              = null;
$GLOBALS['lms_working_media_toc_calls']            = 0;
$GLOBALS['lms_working_media_toc_throws']           = false;
$GLOBALS['lms_working_media_toc_hook']             = null;
$GLOBALS['lms_working_media_nonce_calls']          = 0;
$GLOBALS['lms_working_media_assertions']           = 0;

/** Minimal key sanitizer used by this isolated test process.
 *
 * @param mixed $value Candidate key.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

/** Return a deterministic local signing salt.
 *
 * @param string $scheme Requested salt scheme.
 * @return string
 */
function wp_salt( $scheme ) {
	unset( $scheme );
	return AUTH_SALT;
}

/** Encode fixture claims through the WordPress JSON path.
 *
 * @param mixed $value Claims to encode.
 * @return string|false
 */
function wp_json_encode( $value ) {
	return json_encode( $value, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated WordPress shim delegates to PHP's native encoder.
}

/** Return the synthetic ambient WordPress user. */
function get_current_user_id() {
	return $GLOBALS['lms_working_media_user_id'];
}

/** Identify the finite synthetic native error.
 *
 * @param mixed $value Candidate result.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/** Count any forbidden browser nonce use.
 *
 * @param string|int $action Nonce action.
 * @return string
 */
function wp_create_nonce( $action = -1 ) {
	unset( $action );
	++$GLOBALS['lms_working_media_nonce_calls'];
	return 'synthetic-nonce';
}

/** Finite WordPress error marker used by the native-navigation double. */
final class WP_Error {}

/** Synthetic request context with the companion API's exact actor method. */
final class LMS_Working_Media_Test_Context {
	/** Synthetic context actor.
	 *
	 * @var int
	 */
	private $actor_id;

	/** Create a synthetic verified context.
	 *
	 * @param int $actor_id Synthetic WordPress principal.
	 */
	public function __construct( int $actor_id ) {
		$this->actor_id = $actor_id;
	}

	/** Return the context's verified actor. */
	public function actorId(): int { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the optional companion Context API.
		return $this->actor_id;
	}
}

/** Finite OAuth lifecycle collaborator; no credentials or network are used. */
final class Free_Library_OAuth_Context {
	/** Return the current synthetic request context. */
	public static function current() {
		return $GLOBALS['lms_working_media_context'];
	}

	/** Capture a compact synthetic reference after recording the required scope.
	 *
	 * @param array $scopes Required delegated scopes.
	 * @return array|null
	 * @throws RuntimeException When the fixture is configured to fail.
	 */
	public static function capture( array $scopes = array( 'library.read' ) ) {
		$GLOBALS['lms_working_media_capture_calls'][] = $scopes;
		if ( true === $GLOBALS['lms_working_media_capture_throws'] ) {
			throw new RuntimeException( 'Synthetic credential capture failed.' );
		}
		if ( is_callable( $GLOBALS['lms_working_media_capture_hook'] ) ) {
			$GLOBALS['lms_working_media_capture_hook']();
		}

		return $GLOBALS['lms_working_media_capture_reference'];
	}

	/** Recheck one exact compact reference, actor and scope.
	 *
	 * @param mixed $reference Compact synthetic credential reference.
	 * @param int   $actor_id Explicit signed actor.
	 * @param array $scopes Required delegated scopes.
	 * @return bool
	 */
	public static function verify( $reference, int $actor_id, array $scopes = array( 'library.read' ) ): bool {
		$GLOBALS['lms_working_media_verify_calls'][] = array(
			'reference' => $reference,
			'actor_id'  => $actor_id,
			'scopes'    => $scopes,
		);
		if ( is_callable( $GLOBALS['lms_working_media_verify_hook'] ) ) {
			$GLOBALS['lms_working_media_verify_hook']();
		}

		return true === $GLOBALS['lms_working_media_verify_allowed']
			&& $reference === $GLOBALS['lms_working_media_capture_reference']
			&& 41 === $actor_id
			&& array( 'library.read' ) === $scopes;
	}
}

/** Native working-version authority double with explicit actor recording. */
final class Free_Library_Version_Navigation_Service {
	/** Reprove a synthetic ready version under the exact explicit course and actor.
	 *
	 * @param int      $version_id Exact media version.
	 * @param int      $course_id Exact course context.
	 * @param int|null $actor_id Explicit principal.
	 * @return object|WP_Error
	 * @throws RuntimeException When the fixture is configured to fail.
	 */
	public function authorize_working_version( int $version_id, int $course_id, ?int $actor_id = null ) {
		$GLOBALS['lms_working_media_navigation_calls'][] = array( $version_id, $course_id, $actor_id );
		if ( is_callable( $GLOBALS['lms_working_media_navigation_hook'] ) ) {
			$GLOBALS['lms_working_media_navigation_hook']();
		}
		if ( true === $GLOBALS['lms_working_media_navigation_throws'] ) {
			throw new RuntimeException( 'Synthetic native authority unavailable.' );
		}
		if ( true === $GLOBALS['lms_working_media_navigation_error'] ) {
			return new WP_Error();
		}
		$version                        = clone $GLOBALS['lms_working_media_version'];
		$version->_lms_reader_authority = $GLOBALS['lms_working_media_navigation_authority'];
		return $version;
	}
}

/** Native source-fingerprint collaborator for the fixed identity fields. */
final class Free_Library_Version_TOC_Service {
	/** Fingerprint only the native source fields consumed by the production TOC service.
	 *
	 * @param object $version Native version row.
	 * @return string
	 * @throws RuntimeException When the fixture is configured to fail.
	 */
	public function source_fingerprint( $version ) {
		++$GLOBALS['lms_working_media_toc_calls'];
		if ( true === $GLOBALS['lms_working_media_toc_throws'] ) {
			throw new RuntimeException( 'Synthetic fingerprint source unavailable.' );
		}
		if ( is_callable( $GLOBALS['lms_working_media_toc_hook'] ) ) {
			$GLOBALS['lms_working_media_toc_hook']();
		}
		$identity = array(
			'version_id'        => (int) ( $version->id ?? 0 ),
			'source_type'       => (string) ( $version->source_type ?? '' ),
			'source_value'      => (string) ( $version->source_value ?? '' ),
			'source_hash'       => (string) ( $version->source_hash ?? '' ),
			'is_encrypted'      => (int) ( $version->is_encrypted ?? 0 ),
			'file_type'         => (string) ( $version->file_type ?? '' ),
			'original_filename' => (string) ( $version->original_filename ?? '' ),
		);
		return hash( 'sha256', wp_json_encode( $identity ) );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-capability.php';

/** Assert one test condition without echoing token or credential contents.
 *
 * @param mixed  $condition Test result.
 * @param string $label Failure label.
 * @return void
 */
function lms_working_media_assert( $condition, string $label ): void {
	++$GLOBALS['lms_working_media_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$label}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Assertion labels are written to this test process's CLI stderr.
		exit( 1 );
	}
}

/** Assert exact equality.
 *
 * @param mixed  $expected Expected result.
 * @param mixed  $actual Actual result.
 * @param string $label Failure label.
 * @return void
 */
function lms_working_media_same( $expected, $actual, string $label ): void {
	lms_working_media_assert( $expected === $actual, $label );
}

/** Build a canonical ready native version row with an unattached upload shape.
 *
 * @param array<string,mixed> $changes Native field overrides.
 * @return object
 */
function lms_working_media_version( array $changes = array() ): object {
	$values = array_merge(
		array(
			'id'                => 73,
			'item_id'           => 0,
			'source_version_id' => null,
			'source_metadata'   => '{"lms_upload_claim":{"course_id":9,"locator":"private-locator"}}',
			'author_id'         => 7,
			'version_role'      => 'main',
			'readiness_status'  => 'ready',
			'source_type'       => 'gdrive',
			'source_value'      => 'opaque-source-value',
			'source_hash'       => 'opaque-source-hash',
			'is_encrypted'      => 1,
			'file_type'         => 'application/pdf',
			'original_filename' => 'working-copy.pdf',
		),
		$changes
	);
	return (object) $values;
}

/** Reset every finite collaborator to one valid working-version context. */
function lms_working_media_reset(): void {
	$GLOBALS['lms_working_media_user_id']              = 41;
	$GLOBALS['lms_working_media_context']              = new LMS_Working_Media_Test_Context( 41 );
	$GLOBALS['lms_working_media_capture_reference']    = array(
		'id'      => 'synthetic-credential-reference',
		'exp'     => 5000,
		'binding' => str_repeat( 'a', 64 ),
	);
	$GLOBALS['lms_working_media_capture_throws']       = false;
	$GLOBALS['lms_working_media_capture_hook']         = null;
	$GLOBALS['lms_working_media_verify_allowed']       = true;
	$GLOBALS['lms_working_media_verify_hook']          = null;
	$GLOBALS['lms_working_media_verify_calls']         = array();
	$GLOBALS['lms_working_media_capture_calls']        = array();
	$GLOBALS['lms_working_media_navigation_calls']     = array();
	$GLOBALS['lms_working_media_navigation_error']     = false;
	$GLOBALS['lms_working_media_navigation_throws']    = false;
	$GLOBALS['lms_working_media_navigation_hook']      = null;
	$GLOBALS['lms_working_media_navigation_authority'] = 'working';
	$GLOBALS['lms_working_media_version']              = lms_working_media_version();
	$GLOBALS['lms_working_media_toc_calls']            = 0;
	$GLOBALS['lms_working_media_toc_throws']           = false;
	$GLOBALS['lms_working_media_toc_hook']             = null;
	$GLOBALS['lms_working_media_nonce_calls']          = 0;
}

/** Decode an issued local token for assertions without exposing its payload.
 *
 * @param string $token Synthetic local capability.
 * @return array<string,mixed>
 */
function lms_working_media_claims( string $token ): array {
	$parts   = explode( '.', $token );
	$payload = strtr( $parts[0], '-_', '+/' );
	$padding = strlen( $payload ) % 4;
	if ( $padding ) {
		$payload .= str_repeat( '=', 4 - $padding );
	}
	$json   = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only this synthetic local credential.
	$claims = is_string( $json ) ? json_decode( $json, true ) : null;
	lms_working_media_assert( is_array( $claims ), 'Issued token carries decodable local claims.' );
	return $claims;
}

/** Sign mutated synthetic claims using the local test-only salt.
 *
 * @param array<string,mixed> $claims Synthetic changed claims.
 * @return string
 */
function lms_working_media_sign( array $claims ): string {
	$json = wp_json_encode( $claims );
	lms_working_media_assert( is_string( $json ), 'Synthetic changed claims encode.' );
	$payload   = rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a synthetic local capability for format assertions.
	$secret    = hash( 'sha256', 'free-library-media-capability|' . AUTH_SALT, true );
	$signature = rtrim( strtr( base64_encode( hash_hmac( 'sha256', $payload, $secret, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a synthetic local signature for format assertions.
	return $payload . '.' . $signature;
}

/** Issue a valid synthetic working capability using the real capability service.
 *
 * @param string $kind Native authority kind.
 * @param int    $ttl Local lifetime.
 * @param int    $now Synthetic current time.
 * @return string
 */
function lms_working_media_issue( string $kind = 'working', int $ttl = 0, int $now = 1000 ): string {
	return Free_Library_Media_Capability::issue_working( 73, 9, $kind, $ttl, $now );
}

/** Verify one token against the exact default version and course.
 *
 * @param mixed $token Candidate local capability.
 * @param mixed $view Requested view.
 * @param int   $now Synthetic current time.
 * @return array|null
 */
function lms_working_media_verify( $token, $view = null, int $now = 1000 ) {
	return Free_Library_Media_Capability::verify_working_authority( $token, 73, 9, $view, $now );
}

lms_working_media_reset();
$working_token = lms_working_media_issue();
lms_working_media_assert( '' !== $working_token && strlen( $working_token ) <= 2048, 'A valid item_id=0 working upload receives a bounded capability.' );
$working_claims = lms_working_media_claims( $working_token );
$expected_keys  = array( 'a', 'b', 'c', 'd', 'exp', 'iat', 'm', 'n', 'u', 'v' );
$actual_keys    = array_keys( $working_claims );
sort( $actual_keys );
lms_working_media_same( $expected_keys, $actual_keys, 'Format 4 carries exactly the declared claim keys.' );
lms_working_media_same( 4, $working_claims['v'], 'Format 4 is distinct from item formats 2 and 3.' );
lms_working_media_same( 'lms_working_download', $working_claims['a'], 'Format 4 is bound to its fixed download purpose.' );
lms_working_media_same( 9, $working_claims['c'], 'Format 4 binds the exact course.' );
lms_working_media_same( 73, $working_claims['n'], 'Format 4 binds the exact version.' );
lms_working_media_same( 'working', $working_claims['m'], 'Format 4 identifies working authority.' );
lms_working_media_same( 41, $working_claims['u'], 'Format 4 binds the verified actor.' );
lms_working_media_same( 7, $GLOBALS['lms_working_media_version']->author_id, 'A private item_id=0 working copy can be authored by a different user than the delegated reader.' );
lms_working_media_same( 1000, $working_claims['iat'], 'Format 4 uses the supplied clock.' );
lms_working_media_same( 1300, $working_claims['exp'], 'The default lifetime remains 300 seconds.' );
lms_working_media_assert( 1 === preg_match( '/^[a-f0-9]{64}$/D', $working_claims['b'] ), 'Version identity is represented by an opaque keyed binding.' );
$decoded_token_json = base64_decode( strtr( explode( '.', $working_token )[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Inspect only this synthetic local credential.
lms_working_media_assert( false === strpos( (string) $decoded_token_json, 'private-locator' ), 'Raw source metadata is absent from the token.' );
lms_working_media_same( true, Free_Library_Media_Capability::requires_delegation( $working_token ), 'Format 4 requires delegated verification before native fallback.' );
lms_working_media_same(
	array(
		'actor_id' => 41,
		'oauth'    => true,
	),
	lms_working_media_verify( $working_token ),
	'A current working capability verifies to the exact delegated actor.'
);
lms_working_media_same( array( array( 73, 9, 41 ), array( 73, 9, 41 ) ), $GLOBALS['lms_working_media_navigation_calls'], 'Issuance and delivery proof receive the exact version, course and explicit actor.' );
lms_working_media_same( array( array( 'library.read' ) ), $GLOBALS['lms_working_media_capture_calls'], 'Issuance captures only the existing read scope.' );
lms_working_media_same( array( 'library.read' ), $GLOBALS['lms_working_media_verify_calls'][0]['scopes'], 'Delivery rechecks only the existing read scope.' );
lms_working_media_same( 0, $GLOBALS['lms_working_media_nonce_calls'], 'Issuance does not create a browser nonce.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_version'] = lms_working_media_version(
	array(
		'item_id'           => '812',
		'source_version_id' => '19',
	)
);
$attached_token                       = lms_working_media_issue();
lms_working_media_assert( '' !== $attached_token && null !== lms_working_media_verify( $attached_token ), 'A canonical attached working copy remains eligible.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_navigation_authority'] = 'preview';
$preview_token                                     = lms_working_media_issue( 'preview' );
lms_working_media_assert( '' !== $preview_token, 'A currently authorized preview receives its named capability.' );
lms_working_media_same(
	array(
		'actor_id' => 41,
		'oauth'    => true,
	),
	lms_working_media_verify( $preview_token, 'working_draft' ),
	'Preview capability verifies only for the working-draft view.'
);
lms_working_media_same( null, lms_working_media_verify( $preview_token ), 'Preview capability cannot verify without its named view.' );
lms_working_media_same( null, lms_working_media_verify( $working_token, 'working_draft' ), 'Working capability cannot be replayed as preview.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_context'] = null;
lms_working_media_same( '', lms_working_media_issue(), 'Native or absent OAuth context cannot issue a working capability.' );
lms_working_media_same( array(), $GLOBALS['lms_working_media_navigation_calls'], 'Absent OAuth context is rejected before native proof.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_user_id'] = 0;
lms_working_media_same( '', lms_working_media_issue(), 'A mismatched ambient actor cannot issue.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_context'] = new LMS_Working_Media_Test_Context( 42 );
lms_working_media_same( '', lms_working_media_issue(), 'The context actor must equal the ambient WordPress actor.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_capture_reference'] = null;
lms_working_media_same( '', lms_working_media_issue(), 'A missing compact credential reference cannot fall back to native issuance.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_capture_throws'] = true;
lms_working_media_same( '', lms_working_media_issue(), 'Unavailable delegated capture fails closed.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_navigation_error'] = true;
lms_working_media_same( '', lms_working_media_issue(), 'Native working denial prevents issuance.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_navigation_throws'] = true;
lms_working_media_same( '', lms_working_media_issue(), 'Native working authority exceptions prevent issuance.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_navigation_authority'] = 'working';
lms_working_media_same( '', Free_Library_Media_Capability::issue_working( 73, 9, 'preview', 0, 1000 ), 'A working descriptor cannot claim preview authority.' );

foreach ( array(
	array( 'id' => 74 ),
	array( 'item_id' => '00' ),
	array( 'source_version_id' => array( 19 ) ),
	array( 'source_metadata' => array( 'claim' => 'malformed' ) ),
	array( 'author_id' => new stdClass() ),
	array( 'source_value' => new stdClass() ),
	array( 'source_type' => array( 'gdrive' ) ),
	array( 'is_encrypted' => true ),
	array( 'file_type' => null ),
	array( 'version_role' => array( 'main' ) ),
	array( 'readiness_status' => 'pending' ),
) as $malformed_version ) {
	lms_working_media_reset();
	$GLOBALS['lms_working_media_version'] = lms_working_media_version( $malformed_version );
	lms_working_media_same( '', lms_working_media_issue(), 'Malformed or mismatched native version state cannot issue.' );
}

lms_working_media_reset();
$GLOBALS['lms_working_media_toc_throws'] = true;
lms_working_media_same( '', lms_working_media_issue(), 'Unavailable native source fingerprint prevents issuance.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_navigation_hook'] = static function () {
	$GLOBALS['lms_working_media_user_id'] = 42;
};
lms_working_media_same( '', lms_working_media_issue(), 'Ambient actor drift during native authorization prevents issuance.' );
lms_working_media_same( 42, get_current_user_id(), 'Issuance never rebinds the ambient WordPress user.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_toc_hook'] = static function () {
	$GLOBALS['lms_working_media_user_id'] = 42;
};
lms_working_media_same( '', lms_working_media_issue(), 'Ambient actor drift during source binding prevents issuance.' );
lms_working_media_same( array(), $GLOBALS['lms_working_media_capture_calls'], 'Issuance does not capture a credential after source binding changes ambient identity.' );

lms_working_media_reset();
$GLOBALS['lms_working_media_capture_hook'] = static function () {
	$GLOBALS['lms_working_media_context'] = new LMS_Working_Media_Test_Context( 41 );
};
lms_working_media_same( '', lms_working_media_issue(), 'Replacing the request context during capture prevents issuance.' );

lms_working_media_reset();
$short_reference                                = $GLOBALS['lms_working_media_capture_reference'];
$short_reference['exp']                         = 1000;
$GLOBALS['lms_working_media_capture_reference'] = $short_reference;
lms_working_media_same( '', lms_working_media_issue(), 'A credential expiring at the current instant cannot issue.' );

lms_working_media_reset();
$short_reference                                = $GLOBALS['lms_working_media_capture_reference'];
$short_reference['exp']                         = 1001;
$GLOBALS['lms_working_media_capture_reference'] = $short_reference;
$one_second_token                               = lms_working_media_issue( 'working', 900 );
lms_working_media_same( 1001, lms_working_media_claims( $one_second_token )['exp'], 'Issued expiry is capped by the original credential remaining lifetime.' );
lms_working_media_same(
	array(
		'actor_id' => 41,
		'oauth'    => true,
	),
	lms_working_media_verify( $one_second_token, null, 1000 ),
	'A capability with one second remaining is valid.'
);
lms_working_media_same( null, lms_working_media_verify( $one_second_token, null, 1001 ), 'Expiry equality is rejected.' );

lms_working_media_reset();
$minimum_token = lms_working_media_issue( 'working', 1 );
lms_working_media_same( 1030, lms_working_media_claims( $minimum_token )['exp'], 'Positive local lifetimes clamp to the existing 30-second minimum.' );

lms_working_media_reset();
$maximum_token = lms_working_media_issue( 'working', 900 );
lms_working_media_same( 1900, lms_working_media_claims( $maximum_token )['exp'], 'The local lifetime accepts its 900-second maximum.' );
lms_working_media_same( '', lms_working_media_issue( 'working', 901 ), 'Local lifetimes above 900 seconds are rejected.' );
lms_working_media_same( '', Free_Library_Media_Capability::issue_working( 73, 9, 'working', 0, PHP_INT_MAX - 10 ), 'Issuance rejects clocks that can overflow the maximum lifetime.' );

lms_working_media_reset();
$valid_token = lms_working_media_issue();
$parts       = explode( '.', $valid_token );
$tampered    = $parts[0] . '.' . str_repeat( 'A', strlen( $parts[1] ) );
lms_working_media_same( null, lms_working_media_verify( $tampered ), 'A damaged signature cannot authorize delivery.' );
lms_working_media_same( null, Free_Library_Media_Capability::verify_working_authority( $valid_token, 74, 9, null, 1000 ), 'Version confusion is rejected.' );
lms_working_media_same( null, Free_Library_Media_Capability::verify_working_authority( $valid_token, 73, 10, null, 1000 ), 'Course confusion is rejected.' );

lms_working_media_reset();
$valid_token = lms_working_media_issue();
$base_claims = lms_working_media_claims( $valid_token );
$mutations   = array(
	static function ( array $claims ): array {
		$claims['v'] = '4';
		return $claims; },
	static function ( array $claims ): array {
		$claims['a'] = 'lms_item_download';
		return $claims; },
	static function ( array $claims ): array {
		$claims['c'] = '9';
		return $claims; },
	static function ( array $claims ): array {
		$claims['n'] = 74;
		return $claims; },
	static function ( array $claims ): array {
		$claims['m'] = 'other';
		return $claims; },
	static function ( array $claims ): array {
		$claims['b'] = array( 'binding' );
		return $claims; },
	static function ( array $claims ): array {
		$claims['u'] = '41';
		return $claims; },
	static function ( array $claims ): array {
		$claims['iat'] = '1000';
		return $claims; },
	static function ( array $claims ): array {
		$claims['d']['extra'] = true;
		return $claims; },
	static function ( array $claims ): array {
		$claims['unexpected'] = true;
		return $claims; },
);
foreach ( $mutations as $mutate ) {
	lms_working_media_reset();
	$invalid_token = lms_working_media_sign( $mutate( $base_claims ) );
	lms_working_media_same( null, lms_working_media_verify( $invalid_token ), 'Signed type, purpose, field-set or reference confusion is rejected.' );
}

lms_working_media_reset();
$valid_token = lms_working_media_issue();
foreach ( array(
	array( 'item_id' => 812 ),
	array( 'source_version_id' => 19 ),
	array( 'source_metadata' => '{"lms_upload_claim":{"course_id":9,"locator":"changed-locator"}}' ),
	array( 'author_id' => 8 ),
	array( 'version_role' => 'supplement' ),
	array( 'readiness_status' => 'pending' ),
	array( 'source_value' => 'changed-source-value' ),
) as $drift ) {
	$GLOBALS['lms_working_media_version'] = lms_working_media_version( $drift );
	lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Current source, ownership, lineage, claim, author or role drift revokes delivery.' );
	lms_working_media_reset();
}

lms_working_media_reset();
$valid_token                                       = lms_working_media_issue();
$GLOBALS['lms_working_media_navigation_authority'] = 'preview';
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Changed native working authority revokes delivery.' );

lms_working_media_reset();
$valid_token                                   = lms_working_media_issue();
$GLOBALS['lms_working_media_navigation_error'] = true;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Current native authority denial revokes delivery.' );

lms_working_media_reset();
$valid_token                                    = lms_working_media_issue();
$GLOBALS['lms_working_media_navigation_throws'] = true;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Unavailable native authority fails closed during delivery.' );

lms_working_media_reset();
$valid_token                                 = lms_working_media_issue();
$GLOBALS['lms_working_media_verify_allowed'] = false;
$GLOBALS['lms_working_media_user_id']        = 0;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Credential, grant, account or scope loss revokes delivery.' );
lms_working_media_same( 0, get_current_user_id(), 'Cookieless verification preserves anonymous ambient identity.' );

lms_working_media_reset();
$valid_token = lms_working_media_issue();
$GLOBALS['lms_working_media_capture_reference']['id'] = 'replaced-credential-reference';
$GLOBALS['lms_working_media_user_id']                 = 0;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Credential replacement revokes the signed compact reference.' );

lms_working_media_reset();
$valid_token                          = lms_working_media_issue();
$GLOBALS['lms_working_media_user_id'] = 42;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'A different authenticated account cannot replay the capability.' );
lms_working_media_same( 42, get_current_user_id(), 'Verification never rebinds a different ambient user.' );

lms_working_media_reset();
$valid_token                                  = lms_working_media_issue();
$GLOBALS['lms_working_media_navigation_hook'] = static function () {
	$GLOBALS['lms_working_media_user_id'] = 41;
};
$GLOBALS['lms_working_media_user_id']         = 0;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Ambient identity drift during native reproof revokes delivery.' );
lms_working_media_same( 41, get_current_user_id(), 'Verification leaves callback identity drift untouched.' );

lms_working_media_reset();
$valid_token                           = lms_working_media_issue();
$GLOBALS['lms_working_media_user_id']  = 0;
$GLOBALS['lms_working_media_toc_hook'] = static function () {
	$GLOBALS['lms_working_media_user_id'] = 41;
};
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Ambient identity drift during source binding revokes delivery.' );
lms_working_media_same( array(), $GLOBALS['lms_working_media_verify_calls'], 'OAuth credential verification does not run after source binding changes ambient identity.' );

lms_working_media_reset();
$valid_token                              = lms_working_media_issue();
$GLOBALS['lms_working_media_verify_hook'] = static function () {
	$GLOBALS['lms_working_media_user_id'] = 41;
};
$GLOBALS['lms_working_media_user_id']     = 0;
lms_working_media_same( null, lms_working_media_verify( $valid_token ), 'Ambient identity drift during OAuth reproof revokes delivery.' );
lms_working_media_same( 41, get_current_user_id(), 'Verification does not restore or rebind the global user.' );

lms_working_media_reset();
$valid_token   = lms_working_media_issue();
$claims        = lms_working_media_claims( $valid_token );
$claims['iat'] = 1031;
$future_token  = lms_working_media_sign( $claims );
lms_working_media_same( null, lms_working_media_verify( $future_token ), 'Future issue times beyond clock skew are rejected.' );
$claims['iat'] = 1000;
$claims['exp'] = 1000;
lms_working_media_same( null, lms_working_media_verify( lms_working_media_sign( $claims ) ), 'Expiry at or before issue time is rejected.' );
$claims['exp'] = 1901;
lms_working_media_same( null, lms_working_media_verify( lms_working_media_sign( $claims ) ), 'Signed lifetimes above the maximum are rejected.' );
lms_working_media_same( null, lms_working_media_verify( $valid_token, null, PHP_INT_MAX - 10 ), 'Verification rejects clocks that can overflow skew or lifetime arithmetic.' );

lms_working_media_reset();
$valid_token = lms_working_media_issue();
lms_working_media_same( null, Free_Library_Media_Capability::verify_authority( $valid_token, (object) array( 'id' => 17 ), 'download', 'version', 73, 1000 ), 'Format 4 cannot authorize the existing item-bound capability API.' );
$lms_working_media_claims       = lms_working_media_claims( $valid_token );
$lms_working_media_claims['v']  = 3;
$lms_working_media_legacy_shape = lms_working_media_sign( $lms_working_media_claims );
lms_working_media_same( true, Free_Library_Media_Capability::requires_delegation( $lms_working_media_legacy_shape ), 'Existing format-3 delegation marker remains recognized.' );

lms_working_media_assert( 0 === $GLOBALS['lms_working_media_nonce_calls'], 'No tested working capability path creates a browser nonce.' );
$assertions = $GLOBALS['lms_working_media_assertions'];
fwrite( STDOUT, "OK ({$assertions} assertions)\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Isolated test result is written to stdout.
