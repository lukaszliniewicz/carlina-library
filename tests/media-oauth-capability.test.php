<?php
/**
 * OAuth-bound media credential format and lifecycle contract tests.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.Files.FileName -- Repository PHP contract tests use the exact .test.php suffix.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This isolated contract test keeps WordPress stubs and fake collaborators in one process.
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'AUTH_SALT', 'media-oauth-capability-synthetic-salt' );

$GLOBALS['media_oauth_capability_user_id']               = 41;
$GLOBALS['media_oauth_capability_issue_allowed']         = true;
$GLOBALS['media_oauth_capability_decision_allowed']      = true;
$GLOBALS['media_oauth_capability_policy_decisions']      = array();
$GLOBALS['media_oauth_capability_capture_reference']     = null;
$GLOBALS['media_oauth_capability_capture_throws']        = false;
$GLOBALS['media_oauth_capability_capture_calls']         = array();
$GLOBALS['media_oauth_capability_context_actor']         = 41;
$GLOBALS['media_oauth_capability_context_missing']       = false;
$GLOBALS['media_oauth_capability_context_verify']        = true;
$GLOBALS['media_oauth_capability_context_verify_throws'] = false;
$GLOBALS['media_oauth_capability_context_expected_ref']  = null;
$GLOBALS['media_oauth_capability_context_verify_calls']  = array();

/**
 * Minimal key sanitizer used only by this isolated service contract test.
 *
 * @param mixed $value Candidate input.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}

/**
 * Return a deterministic test signing salt.
 *
 * @param string $scheme Salt scheme requested by the service.
 * @return string
 */
function wp_salt( $scheme ) {
	unset( $scheme );
	return AUTH_SALT;
}

/**
 * Preserve the production JSON encoding path for reproducible test credentials.
 *
 * @param mixed $value Value to encode.
 * @return string|false
 */
function wp_json_encode( $value ) {
	return json_encode( $value, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated WordPress shim delegates to PHP's native encoder.
}

/**
 * Keep the requested TTL unchanged in this controlled test.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Current filter value.
 * @param mixed  ...$args Additional filter arguments.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	unset( $hook, $args );
	return $value;
}

/** Return the synthetic current WordPress principal. */
function get_current_user_id() {
	return (int) $GLOBALS['media_oauth_capability_user_id'];
}

$media_oauth_capability_without_context = '--without-context' === ( $argv[1] ?? '' );
if ( ! $media_oauth_capability_without_context ) {
	/** Current actor shape consumed by the synthetic OAuth context collaborator. */
	final class Free_Library_Media_OAuth_Test_Context {
		/**
		 * Return the actor of the synthetic verified request context.
		 *
		 * @return int
		 */
		public function actorId(): int { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the optional companion Context API.
			return (int) $GLOBALS['media_oauth_capability_context_actor'];
		}
	}

	/**
	 * Synthetic collaborator for the documented OAuth Context call contract.
	 *
	 * This fixture does not prove installed companion or provider behavior.
	 */
	final class Free_Library_OAuth_Context {
		/**
		 * Capture the synthetic compact delegation reference.
		 *
		 * @param array $scopes Required delegated scopes.
		 * @return array|null
		 * @throws RuntimeException When the synthetic lifecycle is unavailable.
		 */
		public static function capture( array $scopes = array( 'library.read' ) ) {
			$GLOBALS['media_oauth_capability_capture_calls'][] = $scopes;
			if ( true === $GLOBALS['media_oauth_capability_capture_throws'] ) {
				throw new RuntimeException( 'Synthetic lifecycle unavailable.' );
			}

			return $GLOBALS['media_oauth_capability_capture_reference'];
		}

		/**
		 * Return the synthetic current verified request context.
		 *
		 * @return Free_Library_Media_OAuth_Test_Context|null
		 */
		public static function current() {
			return ! empty( $GLOBALS['media_oauth_capability_context_missing'] ) ? null : new Free_Library_Media_OAuth_Test_Context();
		}

		/**
		 * Recheck the synthetic companion reference for the signed actor and scope.
		 *
		 * @param mixed $value  Compact signed reference.
		 * @param int   $actor  Signed issuing actor.
		 * @param array $scopes Required delegated scopes.
		 * @return bool
		 * @throws RuntimeException When synthetic delegation status is unavailable.
		 */
		public static function verify( $value, int $actor, array $scopes = array( 'library.read' ) ) {
			$GLOBALS['media_oauth_capability_context_verify_calls'][] = array(
				'value'  => $value,
				'actor'  => $actor,
				'scopes' => $scopes,
			);
			if ( true === $GLOBALS['media_oauth_capability_context_verify_throws'] ) {
				throw new RuntimeException( 'Synthetic delegation status unavailable.' );
			}

			return true === $GLOBALS['media_oauth_capability_context_verify']
			&& 41 === $actor
			&& array( 'library.read' ) === $scopes
			&& ( null === $GLOBALS['media_oauth_capability_context_expected_ref'] || $GLOBALS['media_oauth_capability_context_expected_ref'] === $value );
		}
	}
}

/** Synthetic canonical media authorization boundary for this isolated test. */
final class Free_Library_Policy_Service {
	/**
	 * Return the synthetic issuance context after the canonical policy control.
	 *
	 * @param object $item       Current item.
	 * @param mixed  $share_token Request share token.
	 * @return array|null
	 */
	public static function media_capability_context( $item, $share_token ) {
		unset( $item, $share_token );
		if ( ! $GLOBALS['media_oauth_capability_issue_allowed'] ) {
			return null;
		}

		return array(
			'kind'     => 'principal',
			'actor_id' => get_current_user_id(),
		);
	}

	/**
	 * Return the synthetic current item-policy result and record its actor.
	 *
	 * @param object              $item       Current item.
	 * @param string              $action     Authorized operation.
	 * @param int                 $actor_id   Signed actor.
	 * @param array<string,mixed> $context    Issuance policy context.
	 * @return mixed
	 */
	public static function decide_media_capability( $item, $action, $actor_id, $context ) {
		$GLOBALS['media_oauth_capability_policy_decisions'][] = array(
			'item_id'  => (int) ( $item->id ?? 0 ),
			'action'   => $action,
			'actor_id' => $actor_id,
			'context'  => $context,
		);

		return array( 'allowed' => (bool) $GLOBALS['media_oauth_capability_decision_allowed'] );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-capability.php';

/**
 * Assert one media capability condition.
 *
 * @param mixed  $condition Condition under test.
 * @param string $message Failure label.
 * @return void
 */
function media_oauth_capability_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Assertion details are written to this test process's CLI stderr.
		exit( 1 );
	}
}

/**
 * Assert strict equality without printing credential or context contents.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @param string $message Failure label.
 * @return void
 */
function media_oauth_capability_same( $expected, $actual, string $message ): void {
	media_oauth_capability_assert( $expected === $actual, $message );
}

/** Return a fixed valid item for local capability tests. */
function media_oauth_capability_item() {
	return (object) array(
		'id'               => 17,
		'status'           => 'publish',
		'visibility'       => 'private',
		'access_level'     => 'private',
		'sharing_token'    => '',
		'content_revision' => 4,
		'date_modified'    => '2026-10-21 10:00:00',
		'lms_mode'         => 0,
	);
}

/**
 * Decode the local HMAC-signed test credential without writing it to output.
 *
 * @param string $token Synthetic signed credential.
 * @return array<string, mixed>
 */
function media_oauth_capability_claims( string $token ): array {
	$parts     = explode( '.', $token );
	$payload   = strtr( $parts[0], '-_', '+/' );
	$remainder = strlen( $payload ) % 4;
	if ( $remainder ) {
		$payload .= str_repeat( '=', 4 - $remainder );
	}
	$json   = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the synthetic capability format for local assertions.
	$claims = is_string( $json ) ? json_decode( $json, true ) : null;
	media_oauth_capability_assert( is_array( $claims ), 'Issued capability contains a decodable signed claims object.' );

	return $claims;
}

/**
 * Sign one explicitly synthetic capability claim array for negative coverage.
 *
 * @param array<string, mixed> $claims Synthetic claim set.
 * @return string
 */
function media_oauth_capability_sign_claims( array $claims ): string {
	$json = wp_json_encode( $claims );
	media_oauth_capability_assert( is_string( $json ), 'Synthetic claims encode successfully.' );
	$payload   = rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a local synthetic capability payload.
	$secret    = hash( 'sha256', 'free-library-media-capability|' . AUTH_SALT, true );
	$signature = hash_hmac( 'sha256', $payload, $secret, true );

	return $payload . '.' . rtrim( strtr( base64_encode( $signature ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode the local synthetic HMAC signature.
}

/**
 * Reset local capture and delegation controls to one valid synthetic context.
 *
 * @param array<string, mixed>|null $reference Synthetic delegation reference.
 * @return void
 */
function media_oauth_capability_set_reference( ?array $reference ): void {
	$GLOBALS['media_oauth_capability_capture_reference']     = $reference;
	$GLOBALS['media_oauth_capability_capture_throws']        = false;
	$GLOBALS['media_oauth_capability_context_actor']         = 41;
	$GLOBALS['media_oauth_capability_context_missing']       = false;
	$GLOBALS['media_oauth_capability_context_verify']        = true;
	$GLOBALS['media_oauth_capability_context_verify_throws'] = false;
	$GLOBALS['media_oauth_capability_context_expected_ref']  = $reference;
}

/** Exercise a child process where the optional OAuth Context class is absent. */
function media_oauth_capability_run_without_context(): void {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- The required isolation child is this fixed test file with one fixed mode flag.
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--without-context' ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes
	);
	media_oauth_capability_assert( is_resource( $process ), 'The missing-context child process starts.' );
	fclose( $pipes[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixed child-process stdin pipe.
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixed child-process stdout pipe.
	fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixed child-process stderr pipe.
	$exit_code = proc_close( $process ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close -- Collect the exit status of the fixed test child.
	media_oauth_capability_assert( 0 === $exit_code && false !== strpos( $stdout, 'media-oauth-capability: context absent fails closed' ) && '' === $stderr, 'A format-3 credential fails closed when the optional Context class is absent.' );
}

$item = media_oauth_capability_item();

if ( $media_oauth_capability_without_context ) {
	$GLOBALS['media_oauth_capability_user_id'] = 41;
	$native_token                              = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 );
	$claims                                    = media_oauth_capability_claims( $native_token );
	media_oauth_capability_same( 2, $claims['v'], 'Without the optional context class, native issuance remains format two.' );
	$claims['v']     = Free_Library_Media_Capability::OAUTH_VERSION;
	$claims['d']     = array(
		'id'      => 'credential-absence-control',
		'exp'     => 1400,
		'binding' => str_repeat( 'a', 64 ),
	);
	$delegated_token = media_oauth_capability_sign_claims( $claims );
	media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $delegated_token, $item, 'download', 'version', 91, 1001 ), 'A signed OAuth capability has no authority without the optional delegation verifier.' );
	echo "media-oauth-capability: context absent fails closed\n";
	exit( 0 );
}

media_oauth_capability_same( 2, Free_Library_Media_Capability::VERSION, 'Native format version remains two.' );
media_oauth_capability_same( 3, Free_Library_Media_Capability::OAUTH_VERSION, 'OAuth media credentials use additive format three.' );

// Native credentials retain the exact v2 claims, principal and expiry boundary.
$GLOBALS['media_oauth_capability_user_id'] = 41;
media_oauth_capability_set_reference( null );
$native_token = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 );
media_oauth_capability_assert( '' !== $native_token, 'Native capability issuance succeeds in the synthetic policy context.' );
$native_claims = media_oauth_capability_claims( $native_token );
media_oauth_capability_same( array( 'v', 'i', 'a', 'r', 'n', 'u', 'iat', 'exp', 'rev', 'c' ), array_keys( $native_claims ), 'Native v2 claim keys and order remain unchanged.' );
media_oauth_capability_same( 2, $native_claims['v'], 'No current OAuth context continues to issue v2 credentials.' );
media_oauth_capability_assert( ! array_key_exists( 'd', $native_claims ), 'Native v2 claims contain no delegation reference.' );
$native_parts     = explode( '.', $native_token );
$native_payload   = strtr( $native_parts[0], '-_', '+/' );
$native_remainder = strlen( $native_payload ) % 4;
if ( $native_remainder ) {
	$native_payload .= str_repeat( '=', 4 - $native_remainder );
}
$native_payload_json = base64_decode( $native_payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode synthetic claims to verify their exact encoded form.
media_oauth_capability_same( wp_json_encode( $native_claims ), $native_payload_json, 'Native claims retain the existing JSON payload encoding and byte ordering.' );
media_oauth_capability_same( 1300, $native_claims['exp'], 'Native TTL remains unchanged.' );
media_oauth_capability_same(
	array(
		'actor_id' => 41,
		'oauth'    => false,
	),
	Free_Library_Media_Capability::verify_authority( $native_token, $item, 'download', 'version', 91, 1300 ),
	'Native v2 remains valid at its historical exact-expiry boundary.'
);
media_oauth_capability_assert( Free_Library_Media_Capability::verify( $native_token, $item, 'download', 'version', 91, 1300 ), 'Boolean verification delegates to the authority result.' );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $native_token, $item, 'download', 'version', 91, 1301 ), 'Native v2 expires only after its existing strict-past boundary.' );
$native_minimum_ttl = Free_Library_Media_Capability::issue( $item, 'cover', 'cover', 'thumbnail', 1, 1000 );
media_oauth_capability_same( 1030, media_oauth_capability_claims( $native_minimum_ttl )['exp'], 'Native minimum TTL remains thirty seconds.' );

// OAuth credentials carry a verified compact reference and cap their lifetime.
$reference = array(
	'id'      => 'credential-opaque-41',
	'exp'     => 1012,
	'binding' => str_repeat( 'b', 64 ),
);
media_oauth_capability_set_reference( $reference );
$GLOBALS['media_oauth_capability_capture_calls'] = array();
$oauth_token                                     = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 );
$oauth_claims                                    = media_oauth_capability_claims( $oauth_token );
media_oauth_capability_same( array( 'library.read' ), $GLOBALS['media_oauth_capability_capture_calls'][0] ?? null, 'OAuth issuance captures only the required library.read delegation.' );
media_oauth_capability_same( 3, $oauth_claims['v'], 'OAuth issuance uses format three.' );
media_oauth_capability_same( $reference, $oauth_claims['d'], 'OAuth claims embed the exact authenticated compact reference.' );
media_oauth_capability_same( 41, $oauth_claims['u'], 'OAuth claims bind the verified positive issuing actor.' );
media_oauth_capability_same( 1012, $oauth_claims['exp'], 'Delegation expiry caps the capability below the native minimum TTL.' );

$GLOBALS['media_oauth_capability_user_id']              = 0;
$GLOBALS['media_oauth_capability_context_expected_ref'] = $reference;
$GLOBALS['media_oauth_capability_context_verify_calls'] = array();
$authority = Free_Library_Media_Capability::verify_authority( $oauth_token, $item, 'download', 'version', 91, 1011 );
media_oauth_capability_same(
	array(
		'actor_id' => 41,
		'oauth'    => true,
	),
	$authority,
	'OAuth verification returns the signed actor only after current policy and delegation checks.'
);
media_oauth_capability_assert( Free_Library_Media_Capability::verify( $oauth_token, $item, 'download', 'version', 91, 1011 ), 'OAuth boolean verification succeeds after current delegation reproof.' );
media_oauth_capability_same( 0, get_current_user_id(), 'Delegation verification does not rebind the global WordPress principal.' );
$verify_calls_at_boundary = count( $GLOBALS['media_oauth_capability_context_verify_calls'] );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $oauth_token, $item, 'download', 'version', 91, 1012 ), 'OAuth credentials deny at their exact expiry boundary.' );
media_oauth_capability_same( $verify_calls_at_boundary, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Expired OAuth credentials stop before companion reproof.' );

// Expiry at issuance is refused; a refreshed reference may be used separately.
$reference_at_boundary        = $reference;
$reference_at_boundary['exp'] = 1000;
media_oauth_capability_set_reference( $reference_at_boundary );
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'A delegation expiring at the current second cannot mint media capability.' );
$reference_in_past        = $reference;
$reference_in_past['exp'] = 999;
media_oauth_capability_set_reference( $reference_in_past );
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'An expired delegation cannot mint media capability.' );

// Unavailable and malformed capture can never fall back to a native credential.
media_oauth_capability_set_reference( $reference );
$GLOBALS['media_oauth_capability_capture_throws'] = true;
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'A capture exception fails closed rather than issuing native v2.' );
$malformed_references = array(
	array(
		'id'      => '',
		'exp'     => 1200,
		'binding' => str_repeat( 'b', 64 ),
	),
	array(
		'id'      => "bad\ncredential",
		'exp'     => 1200,
		'binding' => str_repeat( 'b', 64 ),
	),
	array(
		'id'      => 'credential-opaque-41',
		'exp'     => '1200',
		'binding' => str_repeat( 'b', 64 ),
	),
	array(
		'id'      => 'credential-opaque-41',
		'exp'     => 1200,
		'binding' => strtoupper( str_repeat( 'b', 64 ) ),
	),
	array(
		'id'      => 'credential-opaque-41',
		'exp'     => 1200,
		'binding' => str_repeat( 'b', 64 ),
		'extra'   => true,
	),
	array(
		'exp'     => 1200,
		'binding' => str_repeat( 'b', 64 ),
	),
);
foreach ( $malformed_references as $malformed_reference ) {
	media_oauth_capability_set_reference( $malformed_reference );
	media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'Malformed OAuth reference fails closed rather than downgrading to native v2.' );
}

media_oauth_capability_set_reference( $reference );
$GLOBALS['media_oauth_capability_context_actor'] = 42;
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'Issuance rejects mismatch between current user and OAuth Context actor.' );
$GLOBALS['media_oauth_capability_context_actor']   = 41;
$GLOBALS['media_oauth_capability_context_missing'] = true;
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'Issuance rejects a missing current Context when capture returned a delegation reference.' );
$GLOBALS['media_oauth_capability_context_missing'] = false;
$GLOBALS['media_oauth_capability_user_id']         = 0;
$GLOBALS['media_oauth_capability_context_actor']   = 0;
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'OAuth issuance requires a positive current actor.' );
$GLOBALS['media_oauth_capability_user_id'] = 41;
$large_reference                           = array(
	'id'      => str_repeat( 'i', 2048 ),
	'exp'     => 1200,
	'binding' => str_repeat( 'b', 64 ),
);
media_oauth_capability_set_reference( $large_reference );
media_oauth_capability_same( '', Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'An OAuth credential that exceeds the unchanged 2048-byte verifier limit is not issued.' );

// Signature, exact scope, revision and current item policy precede delegation.
media_oauth_capability_set_reference( $reference );
$GLOBALS['media_oauth_capability_user_id']              = 41;
$GLOBALS['media_oauth_capability_context_verify_calls'] = array();
$valid_oauth_token                                      = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 );
$valid_oauth_claims                                     = media_oauth_capability_claims( $valid_oauth_token );
$parts              = explode( '.', $valid_oauth_token );
$tampered_signature = $parts[0] . '.' . ( 'A' === $parts[1][0] ? 'B' : 'A' ) . substr( $parts[1], 1 );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $tampered_signature, $item, 'download', 'version', 91, 1001 ), 'Invalid local signature is rejected.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Signature failure precedes delegation reproof.' );

$wrong_scope_token = media_oauth_capability_sign_claims( array_replace( $valid_oauth_claims, array( 'n' => '92' ) ) );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $wrong_scope_token, $item, 'download', 'version', 91, 1001 ), 'A signed capability for another resource is denied.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Scope mismatch precedes delegation reproof.' );

$malformed_claims = $valid_oauth_claims;
unset( $malformed_claims['d']['binding'] );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( media_oauth_capability_sign_claims( $malformed_claims ), $item, 'download', 'version', 91, 1001 ), 'Malformed signed reference shape is denied locally.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Malformed reference shape precedes delegation reproof.' );

$uncapped_claims = array_replace( $valid_oauth_claims, array( 'exp' => 1013 ) );
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( media_oauth_capability_sign_claims( $uncapped_claims ), $item, 'download', 'version', 91, 1001 ), 'A signed media expiry later than the companion credential is denied.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'An expiry-cap violation precedes delegation reproof.' );

$stale_item = clone $item;
++$stale_item->content_revision;
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $valid_oauth_token, $stale_item, 'download', 'version', 91, 1001 ), 'Changed current item revision invalidates OAuth capability.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Revision failure precedes delegation reproof.' );

$GLOBALS['media_oauth_capability_decision_allowed'] = false;
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $valid_oauth_token, $item, 'download', 'version', 91, 1001 ), 'Current canonical item-policy denial invalidates OAuth capability.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Policy denial precedes delegation reproof.' );
$GLOBALS['media_oauth_capability_decision_allowed'] = true;

$GLOBALS['media_oauth_capability_user_id'] = 42;
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $valid_oauth_token, $item, 'download', 'version', 91, 1001 ), 'A different logged-in principal cannot replay the OAuth capability.' );
media_oauth_capability_same( 0, count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'Current-user mismatch precedes delegation reproof.' );

$GLOBALS['media_oauth_capability_user_id']        = 0;
$GLOBALS['media_oauth_capability_context_verify'] = false;
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $valid_oauth_token, $item, 'download', 'version', 91, 1001 ), 'Revoked or unavailable companion delegation denies the media capability.' );
media_oauth_capability_assert( 1 === count( $GLOBALS['media_oauth_capability_context_verify_calls'] ), 'A locally valid capability reaches the delegation verifier exactly once.' );

$GLOBALS['media_oauth_capability_context_verify']        = true;
$GLOBALS['media_oauth_capability_context_verify_throws'] = true;
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( $valid_oauth_token, $item, 'download', 'version', 91, 1001 ), 'A delegation lifecycle exception fails closed.' );

$GLOBALS['media_oauth_capability_context_verify_throws'] = false;
$GLOBALS['media_oauth_capability_context_expected_ref']  = $reference;
$altered_reference_claims                                = $valid_oauth_claims;
$altered_reference_claims['d']['id']                     = 'different-credential';
media_oauth_capability_same( null, Free_Library_Media_Capability::verify_authority( media_oauth_capability_sign_claims( $altered_reference_claims ), $item, 'download', 'version', 91, 1001 ), 'A locally signed capability carrying a changed delegation reference still requires that exact reference to be active.' );

media_oauth_capability_run_without_context();

echo "media-oauth-capability: ok\n";
