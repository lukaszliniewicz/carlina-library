<?php
/** Focused framing and request-binding coverage for the supervised child protocol. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';

function supervised_php_child_protocol_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function supervised_php_child_protocol_envelope(): array {
	$token = str_repeat( 'b', 64 );
	$payload = array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1 );
	$identity = array( 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 1, 'payload' => $payload );
	$encoded = Free_Library_Source_Canonical_JSON::encode( $identity );
	return array(
		'schema_version' => 1, 'job_id' => '22222222-2222-4222-8222-222222222222',
		'command' => array( 'schema_version' => 1, 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $encoded['fingerprint'], 'source_id' => $identity['source_id'], 'source_configuration_generation' => 1, 'payload' => $payload ),
		'state' => 'leased', 'revision' => 1, 'attempt' => 1, 'max_attempts' => 2, 'checkpoint_revision' => 0,
		'checkpoint_fingerprint' => null, 'checkpoint' => null, 'completed_units' => 0, 'total_units' => null,
		'available_at' => '2026-08-31 10:00:00', 'lease_owner_fingerprint' => str_repeat( 'c', 64 ),
		'lease_token_fingerprint' => hash( 'sha256', $token ), 'lease_expires_at' => '2026-08-31 11:00:00',
		'cancel_requested_at' => null, 'result' => null, 'reason_code' => null, 'error_fingerprint' => null,
		'created_at' => '2026-08-31 09:00:00', 'updated_at' => '2026-08-31 10:00:00', 'terminal_at' => null,
	);
}

$envelope = supervised_php_child_protocol_envelope();
$request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( $envelope );
supervised_php_child_protocol_assert( array( 'schema_version', 'state', 'reason_code', 'payload', 'request_fingerprint' ) === array_keys( $request ), 'Request preparation must expose its exact finite result shape.' );
supervised_php_child_protocol_assert( 'accepted' === $request['state'] && is_string( $request['payload'] ) && 64 === strlen( $request['request_fingerprint'] ), 'A valid request must be accepted with bounded canonical bytes.' );
$accepted_request = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request['payload'] );
supervised_php_child_protocol_assert( $accepted_request['job_envelope'] === $envelope && $accepted_request['request_fingerprint'] === $request['request_fingerprint'], 'Request round-trip must preserve the exact envelope and fingerprint.' );

$handler = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$response = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $request['request_fingerprint'], $handler );
supervised_php_child_protocol_assert( array( 'schema_version', 'state', 'reason_code', 'payload' ) === array_keys( $response ) && 'accepted' === $response['state'], 'Response preparation must expose its exact finite result shape.' );
$accepted_response = Free_Library_Supervised_Php_Child_Protocol::accept_response( $response['payload'], $request['request_fingerprint'] );
supervised_php_child_protocol_assert( $accepted_response['handler_result'] === $handler, 'Response round-trip must preserve the complete handler result.' );

// Protocol v1 must not let arbitrary child text become a durable checkpoint
// cursor. Operation-owned cursor grammars remain a later composition concern.
$path_cursor = '/var/lib/free-library/source.pdf';
$cursor_handler = array( 'schema_version' => 1, 'outcome' => 'checkpoint', 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => $path_cursor, 'cursor_fingerprint' => hash( 'sha256', $path_cursor ), 'retry_delay_seconds' => null, 'error_fingerprint' => null );
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::prepare_response( $request['request_fingerprint'], $cursor_handler )['state'], 'A child-supplied path-shaped checkpoint cursor must be rejected before encoding.' );
$cursor_payload = json_encode( $cursor_handler, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR );
$cursor_outer = Free_Library_Source_Canonical_JSON::encode(
	array(
		'schema_version'             => 1,
		'request_fingerprint'        => $request['request_fingerprint'],
		'handler_result_payload'     => $cursor_payload,
		'handler_result_fingerprint' => hash( 'sha256', $cursor_payload ),
	)
);
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::accept_response( $cursor_outer['payload'], $request['request_fingerprint'] )['state'], 'A correctly framed child-supplied cursor must still be rejected on acceptance.' );

foreach ( array( $request['payload'] . "\n", $request['payload'] . 'x', '{"unknown":1}', '{"schema_version":1,"job_envelope_payload":"x","job_envelope_fingerprint":"' . str_repeat( 'a', 64 ) . '"}' ) as $malformed ) {
	$rejected = Free_Library_Supervised_Php_Child_Protocol::accept_request( $malformed );
	supervised_php_child_protocol_assert( 'rejected' === $rejected['state'] && null === $rejected['job_envelope'], 'Trailing, unknown, or malformed request bytes must fail closed.' );
}
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::accept_response( $response['payload'], str_repeat( 'a', 64 ) )['state'], 'A response bound to another request must fail closed.' );
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::prepare_request( array() )['state'], 'Malformed request input must be rejected before encoding.' );
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::prepare_response( 'bad', $handler )['state'], 'Malformed response binding must be rejected before encoding.' );

// Re-encode a valid outer request around a reordered inner map.  The inner
// fingerprint is correct for those bytes, but the protocol must reject order
// drift when it re-encodes through the shared execution contract.
$outer = json_decode( $request['payload'], true );
$inner_payload = json_decode( $outer['job_envelope_payload'], true );
$reordered = array();
foreach ( array_reverse( array_keys( $inner_payload ) ) as $key ) {
	$reordered[ $key ] = $inner_payload[ $key ];
}
$outer['job_envelope_payload'] = json_encode( $reordered, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
$outer['job_envelope_fingerprint'] = hash( 'sha256', $outer['job_envelope_payload'] );
$outer_encoded = Free_Library_Source_Canonical_JSON::encode( $outer );
supervised_php_child_protocol_assert( 'rejected' === Free_Library_Supervised_Php_Child_Protocol::accept_request( $outer_encoded['payload'] )['state'], 'Validly fingerprinted inner key-order drift must fail closed.' );

fwrite( STDOUT, "supervised PHP child protocol tests passed\n" );
