<?php
/**
 * Focused coverage for the pure source-retention evidence/review contract.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_retention_review_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_retention_review_same( $expected, $actual, string $message ): void {
	source_retention_review_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$contract_path = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-retention-review-contract.php';
$contract_source = file_get_contents( $contract_path );
source_retention_review_assert( false !== $contract_source, 'retention review contract source must be readable' );

require_once $contract_path;

$class = 'Free_Library_Source_Retention_Review_Contract';
source_retention_review_assert( class_exists( $class ), 'retention review contract must load with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
source_retention_review_assert( $reflection->isFinal(), 'retention review contract must be final' );
source_retention_review_same( null, $reflection->getConstructor(), 'retention review contract must not declare a constructor' );

$evidence_keys = array( 'schema_version', 'binding_ref', 'source_configuration_generation', 'source_object_observation_revision', 'fact_kind' );
$review_keys   = array( 'schema_version', 'binding_ref', 'evidence_fingerprint', 'disposition', 'actor' );
source_retention_review_same( $evidence_keys, $class::evidence_keys(), 'trusted evidence keys retain exact order' );
source_retention_review_same( $review_keys, $class::review_intent_keys(), 'review intent keys retain exact order' );

$binding_ref = array(
	'schema_version'      => 1,
	'binding_id'          => '123e4567-e89b-42d3-a456-426614174000',
	'binding_revision'    => 3,
	'binding_fingerprint' => str_repeat( 'a', 64 ),
);
$evidence = array(
	'schema_version'                     => 1,
	'binding_ref'                        => $binding_ref,
	'source_configuration_generation'    => 7,
	'source_object_observation_revision' => 11,
	'fact_kind'                          => 'object_not_found',
);
$validated_evidence = $class::validate_evidence( $evidence );
source_retention_review_same( $evidence, $validated_evidence, 'valid evidence is accepted without normalization' );
$evidence_fingerprint = $class::evidence_fingerprint( $evidence );
source_retention_review_assert( is_string( $evidence_fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $evidence_fingerprint ), 'evidence fingerprint is lowercase SHA-256' );

$evidence_material = array( 'domain' => $class::EVIDENCE_DOMAIN );
foreach ( $evidence_keys as $key ) {
	$evidence_material[ $key ] = $evidence[ $key ];
}
$encoded_evidence = Free_Library_Source_Canonical_JSON::encode( $evidence_material );
source_retention_review_same( 'accepted', $encoded_evidence['state'], 'evidence fingerprint material is canonical JSON' );
source_retention_review_same( $encoded_evidence['fingerprint'], $evidence_fingerprint, 'evidence fingerprint is independently recomputable' );
source_retention_review_same( $evidence_fingerprint, $class::evidence_fingerprint( $evidence ), 'evidence fingerprint is deterministic' );
foreach ( $class::FACT_KINDS as $fact_kind ) {
	$candidate              = $evidence;
	$candidate['fact_kind'] = $fact_kind;
	source_retention_review_same( $candidate, $class::validate_evidence( $candidate ), "finite fact kind {$fact_kind} is accepted exactly" );
}

$changed_evidence_domain             = $evidence_material;
$changed_evidence_domain['domain']   = $class::REVIEW_INTENT_DOMAIN;
$changed_evidence_domain_fingerprint = Free_Library_Source_Canonical_JSON::encode( $changed_evidence_domain );
source_retention_review_assert( $evidence_fingerprint !== $changed_evidence_domain_fingerprint['fingerprint'], 'evidence fingerprint is domain separated' );

$evidence_changes = array(
	'binding_id' => static function ( array $value ): array { $value['binding_ref']['binding_id'] = '123e4567-e89b-42d3-a456-426614174001'; return $value; },
	'binding_revision' => static function ( array $value ): array { $value['binding_ref']['binding_revision'] = 4; return $value; },
	'binding_fingerprint' => static function ( array $value ): array { $value['binding_ref']['binding_fingerprint'] = str_repeat( 'b', 64 ); return $value; },
	'configuration_generation' => static function ( array $value ): array { $value['source_configuration_generation'] = 8; return $value; },
	'observation_revision' => static function ( array $value ): array { $value['source_object_observation_revision'] = 12; return $value; },
	'fact_kind' => static function ( array $value ): array { $value['fact_kind'] = 'observation_conflict'; return $value; },
);
foreach ( $evidence_changes as $label => $change ) {
	source_retention_review_assert( $evidence_fingerprint !== $class::evidence_fingerprint( $change( $evidence ) ), "{$label} changes evidence fingerprint" );
}

$review_intent = array(
	'schema_version'       => 1,
	'binding_ref'          => $binding_ref,
	'evidence_fingerprint' => $evidence_fingerprint,
	'disposition'          => 'quarantine_binding',
	'actor'                => 17,
);
$validated_intent = $class::validate_review_intent( $review_intent );
source_retention_review_same( $review_intent, $validated_intent, 'valid review intent is accepted without normalization' );
$intent_fingerprint = $class::review_intent_fingerprint( $review_intent );
source_retention_review_assert( is_string( $intent_fingerprint ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $intent_fingerprint ), 'review intent fingerprint is lowercase SHA-256' );
$intent_material = array( 'domain' => $class::REVIEW_INTENT_DOMAIN );
foreach ( $review_keys as $key ) {
	$intent_material[ $key ] = $review_intent[ $key ];
}
$encoded_intent = Free_Library_Source_Canonical_JSON::encode( $intent_material );
source_retention_review_same( 'accepted', $encoded_intent['state'], 'review intent fingerprint material is canonical JSON' );
source_retention_review_same( $encoded_intent['fingerprint'], $intent_fingerprint, 'review intent fingerprint is independently recomputable' );
source_retention_review_same( $intent_fingerprint, $class::review_intent_fingerprint( $review_intent ), 'review intent fingerprint is deterministic' );
foreach ( $class::DISPOSITIONS as $disposition ) {
	$candidate                = $review_intent;
	$candidate['disposition'] = $disposition;
	source_retention_review_same( $candidate, $class::validate_review_intent( $candidate ), "finite disposition {$disposition} is accepted exactly" );
}

$changed_intent_domain             = $intent_material;
$changed_intent_domain['domain']   = $class::EVIDENCE_DOMAIN;
$changed_intent_domain_fingerprint = Free_Library_Source_Canonical_JSON::encode( $changed_intent_domain );
source_retention_review_assert( $intent_fingerprint !== $changed_intent_domain_fingerprint['fingerprint'], 'review intent fingerprint is domain separated' );

$intent_changes = array(
	'binding_id' => static function ( array $value ): array { $value['binding_ref']['binding_id'] = '123e4567-e89b-42d3-a456-426614174001'; return $value; },
	'binding_revision' => static function ( array $value ): array { $value['binding_ref']['binding_revision'] = 4; return $value; },
	'binding_fingerprint' => static function ( array $value ): array { $value['binding_ref']['binding_fingerprint'] = str_repeat( 'b', 64 ); return $value; },
	'evidence_fingerprint' => static function ( array $value ): array { $value['evidence_fingerprint'] = str_repeat( 'c', 64 ); return $value; },
	'disposition' => static function ( array $value ): array { $value['disposition'] = 'retain'; return $value; },
	'actor' => static function ( array $value ): array { $value['actor'] = 18; return $value; },
);
foreach ( $intent_changes as $label => $change ) {
	source_retention_review_assert( $intent_fingerprint !== $class::review_intent_fingerprint( $change( $review_intent ) ), "{$label} changes review intent fingerprint" );
}

$schema = $class::schema();
source_retention_review_same( 1, $schema['schema_version'], 'schema version is one' );
source_retention_review_same( 9, $schema['source_schema_version'], 'contract targets source schema nine' );
source_retention_review_same( $evidence_keys, $schema['evidence']['exact_keys'], 'schema exposes exact evidence keys' );
source_retention_review_same( $review_keys, $schema['review_intent']['exact_keys'], 'schema exposes exact review keys' );
source_retention_review_same( array( 'source_disabled', 'source_registration_absent', 'stale_generation', 'connector_unavailable', 'object_not_found', 'observation_conflict', 'scan_omission_review_only' ), $schema['evidence']['fact_kinds'], 'schema exposes finite fact kinds' );
source_retention_review_same( array( 'retain', 'acknowledge_unavailable', 'quarantine_binding' ), $schema['review_intent']['dispositions'], 'schema exposes finite non-destructive dispositions' );
source_retention_review_same( 'retain', $schema['retention']['default'], 'schema declares retain by default' );
source_retention_review_same( 'authoritative_absence_evidence_only_never_deletion_permission', $schema['retention']['object_not_found'], 'not-found evidence is explicitly not deletion permission' );
source_retention_review_same( 'non_authoritative_for_object_absence', $schema['retention']['other_fact_kinds'], 'other fact kinds are not authoritative absence evidence' );
source_retention_review_same( 'review_only', $schema['retention']['scan_omission'], 'scan omission remains review-only' );
source_retention_review_same( 'reviewed_intent_only', $schema['retention']['dispositions'], 'dispositions remain reviewed intent only' );
source_retention_review_same( $class::EVIDENCE_DOMAIN, $schema['fingerprint']['evidence_domain'], 'schema declares evidence fingerprint domain' );
source_retention_review_same( $class::REVIEW_INTENT_DOMAIN, $schema['fingerprint']['review_intent_domain'], 'schema declares review fingerprint domain' );
foreach ( $schema['authority'] as $authority ) {
	source_retention_review_assert( false === $authority, 'schema declares no mutation authority' );
}
source_retention_review_assert( true === $schema['runtime']['transport_free'] && true === $schema['runtime']['path_free'] && false === $schema['runtime']['io'] && false === $schema['runtime']['state'] && false === $schema['runtime']['persistence'] && false === $schema['runtime']['policy_permission'] && false === $schema['runtime']['confirmation'] && false === $schema['runtime']['execution'] && false === $schema['runtime']['runtime_construction'], 'schema declares inert require-only runtime posture' );

$invalid_evidence = $evidence;
$invalid_evidence['schema_version'] = 2;
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'unknown evidence schema versions are rejected' );
$invalid_evidence = $evidence;
$invalid_evidence['binding_ref']['binding_revision'] = '3';
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'binding references require strict integers' );
$invalid_evidence = $evidence;
$invalid_evidence['binding_ref']['unexpected'] = true;
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'binding references reject unknown fields' );
$invalid_evidence                = $evidence;
$invalid_evidence['binding_ref'] = array(
	'binding_id'          => $binding_ref['binding_id'],
	'schema_version'      => 1,
	'binding_revision'    => 3,
	'binding_fingerprint' => $binding_ref['binding_fingerprint'],
);
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'binding references reject reordered fields' );
foreach ( array( 0, -1, '7', 7.0, true ) as $value ) {
	$invalid_evidence = $evidence;
	$invalid_evidence['source_configuration_generation'] = $value;
	source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'configuration generation requires a strict positive integer' );
	$invalid_evidence = $evidence;
	$invalid_evidence['source_object_observation_revision'] = $value;
	source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'observation revision requires a strict positive integer' );
}
foreach ( array( 'not-a-kind', 'object_not_found\0', 'OBJECT_NOT_FOUND' ) as $fact_kind ) {
	$invalid_evidence = $evidence;
	$invalid_evidence['fact_kind'] = $fact_kind;
	source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'unknown/malformed fact kinds are rejected' );
}
$invalid_evidence = $evidence;
$invalid_evidence['path'] = '/private/book.pdf';
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'unknown evidence fields are rejected' );
$invalid_evidence = array( 'binding_ref' => $evidence['binding_ref'] ) + $evidence;
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'reordered evidence fields are rejected' );
$invalid_evidence = $evidence;
$invalid_evidence['evidence_fingerprint'] = $evidence_fingerprint;
source_retention_review_same( null, $class::validate_evidence( $invalid_evidence ), 'caller evidence fingerprints are rejected' );

foreach ( array( null, '3', 0, -1, 17.0, true, str_repeat( 'a', 63 ), strtoupper( str_repeat( 'a', 64 ) ) ) as $value ) {
	$invalid_intent = $review_intent;
	$invalid_intent['evidence_fingerprint'] = $value;
	source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'review requires a lowercase SHA-256 evidence fingerprint' );
}
$invalid_intent                   = $review_intent;
$invalid_intent['schema_version'] = 2;
source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'unknown review schema versions are rejected' );
$invalid_intent                                      = $review_intent;
$invalid_intent['binding_ref']['binding_fingerprint'] = strtoupper( $binding_ref['binding_fingerprint'] );
source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'review binding references require lowercase fingerprints' );
foreach ( array( 0, -1, '17', 17.0, true ) as $value ) {
	$invalid_intent = $review_intent;
	$invalid_intent['actor'] = $value;
	source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'review actor requires a strict positive integer' );
}
foreach ( array( 'delete', 'detach', 'trash', 'blob_cleanup', 'unknown' ) as $disposition ) {
	$invalid_intent = $review_intent;
	$invalid_intent['disposition'] = $disposition;
	source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'destructive/unknown dispositions are rejected' );
}
$invalid_intent = $review_intent;
$invalid_intent['review_intent_fingerprint'] = $intent_fingerprint;
source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'caller review fingerprints are rejected' );
$invalid_intent = $review_intent;
$invalid_intent['path'] = '/private/book.pdf';
source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'unknown review fields are rejected' );
foreach ( array( 'locator', 'source_uuid', 'source_object_uuid', 'item_id', 'item_version_id', 'provider_ref', 'store_ref', 'content_digest', 'policy_decision', 'confirmation', 'job', 'lease', 'credential', 'delete_authority' ) as $forbidden_field ) {
	$invalid_intent                     = $review_intent;
	$invalid_intent[ $forbidden_field ] = 'injected';
	source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), "{$forbidden_field} injection is rejected" );
}
$invalid_intent = array( 'actor' => 17, 'schema_version' => 1, 'binding_ref' => $binding_ref, 'evidence_fingerprint' => $evidence_fingerprint, 'disposition' => 'retain' );
source_retention_review_same( null, $class::validate_review_intent( $invalid_intent ), 'reordered review fields are rejected' );

foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'mysqli', 'new PDO', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	source_retention_review_assert( false === stripos( $contract_source, $forbidden ), "retention contract must not contain {$forbidden}" );
}
source_retention_review_assert( false !== strpos( $contract_source, "require_once __DIR__ . '/class-free-library-source-canonical-json.php'" ), 'retention contract requires canonical JSON' );
source_retention_review_assert( false !== strpos( $contract_source, "require_once __DIR__ . '/class-free-library-catalogue-asset-binding-contract.php'" ), 'retention contract requires catalogue binding validation' );

fwrite( STDOUT, "Source retention review contract tests passed.\n" );
