<?php
/**
 * Focused pure-contract coverage for the explicit catalogue-import policy.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function catalogue_import_policy_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function catalogue_import_policy_same( $expected, $actual, string $message ): void {
	catalogue_import_policy_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-import-policy-contract.php';

$class = 'Free_Library_Catalogue_Import_Policy_Contract';
catalogue_import_policy_assert( class_exists( $class ), 'catalogue-import policy contract loads with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
catalogue_import_policy_assert( $reflection->isFinal(), 'catalogue-import policy contract is final' );
catalogue_import_policy_same( null, $reflection->getConstructor(), 'catalogue-import policy contract has no constructor' );

$schema = $class::schema();
catalogue_import_policy_same(
	array( 'schema_version', 'operation', 'decision', 'subject', 'principal', 'factors', 'reasons', 'credential', 'cache', 'authority', 'runtime', 'fingerprint' ),
	array_keys( $schema ),
	'policy schema key order is stable'
);
catalogue_import_policy_same( 1, $schema['schema_version'], 'policy schema version is one' );
catalogue_import_policy_same( $class::OPERATION, $schema['operation'], 'policy operation is fixed' );
catalogue_import_policy_same(
	array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ),
	$schema['decision']['exact_keys'],
	'decision exact keys are declared'
);
catalogue_import_policy_same( 'forbidden', $schema['decision']['unknown_fields'], 'decision unknown fields are forbidden' );
catalogue_import_policy_same( array( 'kind', 'item_id', 'item_version_id' ), $schema['subject']['exact_keys'], 'item-version subject shape is exact' );
catalogue_import_policy_same( array( 'kind', 'user_id' ), $schema['principal']['exact_keys'], 'WordPress principal shape is exact' );
catalogue_import_policy_same( array( 'projection_kind', 'policy_fingerprint' ), $schema['factors']['exact_keys'], 'policy factor shape is exact' );
catalogue_import_policy_same( array( 'standalone', 'linked' ), $schema['factors']['projection_kinds'], 'projection kinds are finite' );
catalogue_import_policy_same( array( 'allowed', 'denied' ), $schema['reasons'], 'reason vocabulary is finite and code-only' );
catalogue_import_policy_same( array( 'exact_keys' => array( 'kind' ), 'kind' => 'none' ), $schema['credential'], 'credential is explicitly absent' );
catalogue_import_policy_same( array( 'exact_keys' => array( 'cacheable' ), 'cacheable' => false ), $schema['cache'], 'policy result is non-cacheable' );
catalogue_import_policy_same( $class::AUTHORITY, $schema['authority'], 'policy authority is fixed' );
catalogue_import_policy_assert( false === $schema['runtime']['evaluation'] && false === $schema['runtime']['permission_grant'] && false === $schema['runtime']['host_io'], 'policy contract is require-only and inert' );
catalogue_import_policy_same( $class::POLICY_FINGERPRINT_DOMAIN, $schema['fingerprint']['domain'], 'policy fingerprint domain is fixed' );
catalogue_import_policy_same( 'sha256_canonical_json', $schema['fingerprint']['algorithm'], 'policy fingerprint uses canonical SHA-256' );
catalogue_import_policy_same( 'forbidden', $schema['fingerprint']['caller_output'], 'policy fingerprint output is server-derived' );

function catalogue_import_policy_decision( array $overrides = array() ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'        => array(
			'kind'            => 'item_version',
			'item_id'         => 11,
			'item_version_id' => 21,
		),
		'principal'      => array(
			'kind'    => 'wp_user',
			'user_id' => 31,
		),
		'factors'        => array(
			'projection_kind'    => 'standalone',
			'policy_fingerprint' => str_repeat( '0', 64 ),
		),
		'reason'         => array( 'code' => 'allowed' ),
		'credential'     => array( 'kind' => 'none' ),
		'cache'          => array( 'cacheable' => false ),
		'authority'      => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	foreach ( $overrides as $key => $value ) {
		$decision[ $key ] = $value;
	}
	return $decision;
}

$base = catalogue_import_policy_decision();
$fingerprint = $class::policy_fingerprint( $base );
catalogue_import_policy_assert( is_string( $fingerprint ) && $class::valid_fingerprint( $fingerprint ), 'valid decision receives a lowercase SHA-256 fingerprint' );
$base['factors']['policy_fingerprint'] = $fingerprint;
catalogue_import_policy_same( $base, $class::validate_decision( $base ), 'exact allowed standalone decision is accepted unchanged' );
catalogue_import_policy_same( $fingerprint, $class::decision_fingerprint( $base ), 'decision-fingerprint alias is deterministic' );

$material = array(
	'domain'          => $class::POLICY_FINGERPRINT_DOMAIN,
	'schema_version'  => $base['schema_version'],
	'allowed'         => $base['allowed'],
	'operation'       => $base['operation'],
	'subject'         => $base['subject'],
	'principal'       => $base['principal'],
	'projection_kind' => $base['factors']['projection_kind'],
	'reason'          => $base['reason'],
	'credential'      => $base['credential'],
	'cache'           => $base['cache'],
	'authority'       => $base['authority'],
);
$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
catalogue_import_policy_same( 'accepted', $encoded['state'], 'independent policy material is canonical JSON' );
catalogue_import_policy_same( $encoded['fingerprint'], $fingerprint, 'policy fingerprint equals independent canonical recomputation' );

$placeholder = $base;
$placeholder['factors']['policy_fingerprint'] = str_repeat( 'f', 64 );
catalogue_import_policy_same( $fingerprint, $class::policy_fingerprint( $placeholder ), 'derivation ignores only the fingerprint placeholder' );
catalogue_import_policy_same( null, $class::validate_decision( $placeholder ), 'validation still rejects an incorrect fingerprint' );
$tampered = $base;
$tampered['factors']['policy_fingerprint'] = str_repeat( 'A', 64 );
catalogue_import_policy_same( null, $class::validate_decision( $tampered ), 'uppercase fingerprint tampering is rejected' );
$tampered = $base;
$tampered['factors']['policy_fingerprint'] = str_repeat( '1', 63 );
catalogue_import_policy_same( null, $class::validate_decision( $tampered ), 'short fingerprint tampering is rejected' );

$linked = $base;
$linked['factors']['projection_kind'] = 'linked';
$linked['factors']['policy_fingerprint'] = $class::policy_fingerprint( $linked );
catalogue_import_policy_same( $linked, $class::validate_decision( $linked ), 'linked projection decision is accepted' );
$denied = $base;
$denied['allowed'] = false;
$denied['reason']  = array( 'code' => 'denied' );
$denied['factors']['policy_fingerprint'] = $class::policy_fingerprint( $denied );
catalogue_import_policy_same( $denied, $class::validate_decision( $denied ), 'denied decision is accepted only with its matching reason' );

$field_variants = array(
	'allowed'                    => false,
	'subject'                    => array( 'kind' => 'item_version', 'item_id' => 12, 'item_version_id' => 21 ),
	'principal'                  => array( 'kind' => 'wp_user', 'user_id' => 32 ),
	'factors'                    => array( 'projection_kind' => 'linked', 'policy_fingerprint' => str_repeat( '0', 64 ) ),
	'reason'                     => array( 'code' => 'denied' ),
);
foreach ( $field_variants as $field => $value ) {
	$changed = $base;
	$changed[ $field ] = $value;
	if ( 'allowed' === $field || 'reason' === $field ) {
		$changed['reason'] = array( 'code' => 'denied' );
		$changed['allowed'] = false;
	}
	$changed['factors']['policy_fingerprint'] = $class::policy_fingerprint( $changed );
	catalogue_import_policy_assert( is_string( $changed['factors']['policy_fingerprint'] ) && $changed['factors']['policy_fingerprint'] !== $fingerprint, "material policy field {$field} changes the fingerprint" );
}

$invalid = $base;
$invalid['allowed'] = false;
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'allowed false with allowed reason is rejected' );
$invalid = $base;
$invalid['reason'] = array( 'code' => 'denied' );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'allowed true with denied reason is rejected' );

foreach ( array( 'anonymous', 'service', 'administrator', null ) as $kind ) {
	$invalid = $base;
	$invalid['principal']['kind'] = $kind;
	$invalid['factors']['policy_fingerprint'] = str_repeat( '0', 64 );
	catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'only wp_user principals are accepted' );
}
foreach ( array( 'item', 'collection', 'installation', null ) as $kind ) {
	$invalid = $base;
	$invalid['subject']['kind'] = $kind;
	catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'only item_version subjects are accepted' );
}
foreach ( array( 'personal', 'public', 'organization', null, 'STANDALONE' ) as $projection ) {
	$invalid = $base;
	$invalid['factors']['projection_kind'] = $projection;
	catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'unknown projection kinds are rejected' );
}

foreach ( array( 'item_id', 'item_version_id' ) as $field ) {
	foreach ( array( 0, -1, '11', 11.0, true, $class::MAX_IDENTIFIER + 1 ) as $value ) {
		$invalid = $base;
		$invalid['subject'][ $field ] = $value;
		catalogue_import_policy_same( null, $class::validate_decision( $invalid ), "subject {$field} requires a bounded positive integer" );
		catalogue_import_policy_same( null, $class::policy_fingerprint( $invalid ), "invalid subject {$field} has no fingerprint" );
	}
}
foreach ( array( 0, -1, '31', 31.0, true, $class::MAX_IDENTIFIER + 1 ) as $value ) {
	$invalid = $base;
	$invalid['principal']['user_id'] = $value;
	catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'principal user_id requires a bounded positive integer' );
}
$maximum = $base;
$maximum['subject']['item_id'] = $class::MAX_IDENTIFIER;
$maximum['subject']['item_version_id'] = $class::MAX_IDENTIFIER;
$maximum['principal']['user_id'] = $class::MAX_IDENTIFIER;
$maximum['factors']['policy_fingerprint'] = $class::policy_fingerprint( $maximum );
catalogue_import_policy_same( $maximum, $class::validate_decision( $maximum ), 'maximum JSON-safe positive identifiers are accepted' );

$invalid = $base;
$invalid['credential'] = array( 'kind' => 'share_token' );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'credential-bearing policy decisions are rejected' );
$invalid = $base;
$invalid['cache'] = array( 'cacheable' => true );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'cacheable policy decisions are rejected' );
$invalid = $base;
$invalid['credential'] = array( 'kind' => 'none', 'token' => 'injected' );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'credential fields beyond kind are rejected' );
$invalid = $base;
$invalid['cache'] = array( 'cacheable' => 'false' );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'non-boolean cache metadata is rejected' );

foreach ( array(
	'schema_version' => array( 2, '1', 1.0 ),
	'allowed'        => array( 1, 'true', null ),
	'operation'      => array( 'content.read', '', null ),
	'authority'      => array( 'other_authority', '', null ),
) as $field => $values ) {
	foreach ( $values as $value ) {
		$invalid = $base;
		$invalid[ $field ] = $value;
		catalogue_import_policy_same( null, $class::validate_decision( $invalid ), "invalid {$field} type or value is rejected" );
	}
}
$invalid = $base;
$invalid['reason'] = array( 'code' => 'unknown' );
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'unknown reason codes are rejected' );
$invalid = $base;
$invalid['reason'] = array();
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'empty reason records are rejected' );

$reordered = array( 'allowed' => $base['allowed'] );
foreach ( $base as $key => $value ) {
	if ( 'allowed' !== $key ) {
		$reordered[ $key ] = $value;
	}
}
catalogue_import_policy_same( null, $class::validate_decision( $reordered ), 'reordered top-level fields are rejected' );
$reordered = $base;
$reordered['subject'] = array( 'item_id' => 11, 'kind' => 'item_version', 'item_version_id' => 21 );
catalogue_import_policy_same( null, $class::validate_decision( $reordered ), 'reordered subject fields are rejected' );
$reordered = $base;
$reordered['factors'] = array( 'policy_fingerprint' => $fingerprint, 'projection_kind' => 'standalone' );
catalogue_import_policy_same( null, $class::validate_decision( $reordered ), 'reordered factor fields are rejected' );

foreach ( array( 'unknown', 'policy_fingerprint', 'intent_fingerprint', 'path', 'locator' ) as $field ) {
	$invalid = $base;
	$invalid[ $field ] = 'injected';
	catalogue_import_policy_same( null, $class::validate_decision( $invalid ), "caller cannot inject {$field}" );
}
$invalid = $base;
$invalid['subject']['extra'] = 'injected';
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'caller cannot add subject fields' );
$invalid = $base;
$invalid['principal']['extra'] = 'injected';
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'caller cannot add principal fields' );
$invalid = $base;
$invalid['factors']['extra'] = 'injected';
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'caller cannot add factor fields' );
$invalid = $base;
$invalid['reason']['extra'] = 'injected';
catalogue_import_policy_same( null, $class::validate_decision( $invalid ), 'caller cannot add reason fields' );

fwrite( STDOUT, "Catalogue import policy contract tests passed.\n" );
