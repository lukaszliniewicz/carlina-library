<?php
/**
 * Pure schema-v1 policy contract for reviewed catalogue import application.
 *
 * This declaration validates an already-produced explicit-principal policy
 * decision.  It never evaluates a request, looks up a user, reads the host,
 * grants permission, or performs catalogue/storage work.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Validates exact catalogue import decision envelopes without granting permission.
 *
 * This class checks a supplied decision; it does not evaluate an import request.
 */
final class Free_Library_Catalogue_Import_Policy_Contract {
	/** Schema version required by an import policy decision. */
	const SCHEMA_VERSION = 1;
	/** Operation name carried by the accepted decision envelope. */
	const OPERATION = 'catalogue.import.apply';
	/** Authority identifier required in the accepted decision envelope. */
	const AUTHORITY = 'canonical_policy_service.catalogue_import_apply';
	/** Domain label included in the derived policy fingerprint material. */
	const POLICY_FINGERPRINT_DOMAIN = 'free-library/catalogue-import-policy/v1';
	/** Maximum positive identifier accepted for the subject and principal. */
	const MAX_IDENTIFIER = 9007199254740991;

	/**
	 * Finite codes accepted in the decision reason field.
	 *
	 * @var array<int,string>
	 */
	const REASONS = array( 'allowed', 'denied' );

	/**
	 * Projection kinds accepted in the decision factors.
	 *
	 * @var array<int,string>
	 */
	const PROJECTION_KINDS = array( 'standalone', 'linked' );

	/**
	 * Return the exact policy envelope and the finite accepted vocabularies.
	 *
	 * @return array<string,mixed> Exact schema metadata and finite vocabularies.
	 */
	public static function schema(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'operation'      => self::OPERATION,
			'decision'       => array(
				'exact_keys'     => array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ),
				'unknown_fields' => 'forbidden',
			),
			'subject'        => array(
				'exact_keys' => array( 'kind', 'item_id', 'item_version_id' ),
				'kind'       => 'item_version',
				'id_limit'   => self::MAX_IDENTIFIER,
			),
			'principal'      => array(
				'exact_keys' => array( 'kind', 'user_id' ),
				'kind'       => 'wp_user',
				'id_limit'   => self::MAX_IDENTIFIER,
			),
			'factors'        => array(
				'exact_keys'       => array( 'projection_kind', 'policy_fingerprint' ),
				'projection_kinds' => self::PROJECTION_KINDS,
				'fingerprint'      => 'domain_separated_sha256',
			),
			'reasons'        => self::REASONS,
			'credential'     => array(
				'exact_keys' => array( 'kind' ),
				'kind'       => 'none',
			),
			'cache'          => array(
				'exact_keys' => array( 'cacheable' ),
				'cacheable'  => false,
			),
			'authority'      => self::AUTHORITY,
			'runtime'        => array(
				'posture'          => 'require_only',
				'evaluation'       => false,
				'permission_grant' => false,
				'host_io'          => false,
			),
			'fingerprint'    => array(
				'domain'        => self::POLICY_FINGERPRINT_DOMAIN,
				'algorithm'     => 'sha256_canonical_json',
				'caller_output' => 'forbidden',
				'input'         => 'all_material_decision_fields_except_policy_fingerprint',
			),
		);
	}

	/**
	 * Validate one exact current import policy decision.
	 *
	 * @param array<string,mixed> $decision Policy decision envelope to validate.
	 * @return array<string,mixed>|null Valid decision envelope, or null.
	 */
	public static function validate_decision( array $decision ): ?array {
		$validated = self::validate_shape( $decision );
		if ( null === $validated ) {
			return null;
		}

		$expected = self::derive_policy_fingerprint( $validated );
		$provided = $validated['factors']['policy_fingerprint'];
		if ( null === $expected || ! hash_equals( $expected, $provided ) ) {
			return null;
		}

		return $validated;
	}

	/**
	 * Derive the non-reversible policy fingerprint without trusting its current
	 * value. Callers constructing a server-side decision may use any syntactically
	 * valid 64-hex placeholder, replace it with this result, and then validate the
	 * complete exact envelope.
	 *
	 * @param array<string,mixed> $decision Decision envelope with a fingerprint placeholder.
	 * @return string|null Derived fingerprint, or null when its shape is invalid.
	 */
	public static function policy_fingerprint( array $decision ): ?string {
		$validated = self::validate_shape( $decision );
		return null === $validated ? null : self::derive_policy_fingerprint( $validated );
	}

	/**
	 * Alias for callers that name the operation's derived identity explicitly.
	 *
	 * @param array<string,mixed> $decision Decision envelope with a fingerprint placeholder.
	 * @return string|null Derived fingerprint, or null when its shape is invalid.
	 */
	public static function decision_fingerprint( array $decision ): ?string {
		return self::policy_fingerprint( $decision );
	}

	/**
	 * Checks whether a value is a lowercase 64-hex fingerprint.
	 *
	 * @param mixed $value Fingerprint value to check.
	 * @return bool True when the value has the accepted fingerprint form.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Validate everything except the derived fingerprint comparison.
	 *
	 * @param array<string,mixed> $decision Decision envelope to check.
	 * @return array<string,mixed>|null The unchanged envelope when its shape is valid, or null.
	 */
	private static function validate_shape( array $decision ): ?array {
		$keys = array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' );
		if ( array_keys( $decision ) !== $keys
			|| self::SCHEMA_VERSION !== ( $decision['schema_version'] ?? null )
			|| ! is_bool( $decision['allowed'] ?? null )
			|| self::OPERATION !== ( $decision['operation'] ?? null )
			|| ! self::valid_subject( $decision['subject'] ?? null )
			|| ! self::valid_principal( $decision['principal'] ?? null )
			|| ! self::valid_factors( $decision['factors'] ?? null )
			|| ! self::valid_reason( $decision['reason'] ?? null )
			|| ! self::valid_credential( $decision['credential'] ?? null )
			|| ! self::valid_cache( $decision['cache'] ?? null )
			|| self::AUTHORITY !== ( $decision['authority'] ?? null )
		) {
			return null;
		}

		if ( ( $decision['allowed'] && 'allowed' !== $decision['reason']['code'] ) || ( ! $decision['allowed'] && 'denied' !== $decision['reason']['code'] ) ) {
			return null;
		}

		return $decision;
	}

	/**
	 * Checks the exact item-version subject shape and positive identifiers.
	 *
	 * @param mixed $subject Subject value to check.
	 * @return bool True when the subject fields are valid.
	 */
	private static function valid_subject( $subject ): bool {
		return is_array( $subject )
			&& array_keys( $subject ) === array( 'kind', 'item_id', 'item_version_id' )
			&& 'item_version' === ( $subject['kind'] ?? null )
			&& self::valid_identifier( $subject['item_id'] ?? null )
			&& self::valid_identifier( $subject['item_version_id'] ?? null );
	}

	/**
	 * Checks the exact WordPress-user principal shape and positive identifier.
	 *
	 * @param mixed $principal Principal value to check.
	 * @return bool True when the principal fields are valid.
	 */
	private static function valid_principal( $principal ): bool {
		return is_array( $principal )
			&& array_keys( $principal ) === array( 'kind', 'user_id' )
			&& 'wp_user' === ( $principal['kind'] ?? null )
			&& self::valid_identifier( $principal['user_id'] ?? null );
	}

	/**
	 * Checks the exact projection and policy-fingerprint factor fields.
	 *
	 * @param mixed $factors Factor value to check.
	 * @return bool True when both factor values are accepted.
	 */
	private static function valid_factors( $factors ): bool {
		return is_array( $factors )
			&& array_keys( $factors ) === array( 'projection_kind', 'policy_fingerprint' )
			&& in_array( $factors['projection_kind'] ?? null, self::PROJECTION_KINDS, true )
			&& self::valid_fingerprint( $factors['policy_fingerprint'] ?? null );
	}

	/**
	 * Checks the exact finite decision reason field.
	 *
	 * @param mixed $reason Reason value to check.
	 * @return bool True when the reason code is accepted.
	 */
	private static function valid_reason( $reason ): bool {
		return is_array( $reason )
			&& array_keys( $reason ) === array( 'code' )
			&& in_array( $reason['code'] ?? null, self::REASONS, true );
	}

	/**
	 * Checks the exact credential field required by this contract.
	 *
	 * @param mixed $credential Credential value to check.
	 * @return bool True when the credential kind is accepted.
	 */
	private static function valid_credential( $credential ): bool {
		return is_array( $credential ) && array_keys( $credential ) === array( 'kind' ) && 'none' === ( $credential['kind'] ?? null );
	}

	/**
	 * Checks the exact non-cacheable decision field.
	 *
	 * @param mixed $cache Cache value to check.
	 * @return bool True when caching is disabled in the envelope.
	 */
	private static function valid_cache( $cache ): bool {
		return is_array( $cache ) && array_keys( $cache ) === array( 'cacheable' ) && false === ( $cache['cacheable'] ?? null );
	}

	/**
	 * Checks whether a value is a positive integer within the identifier limit.
	 *
	 * @param mixed $value Identifier value to check.
	 * @return bool True when the value is within the accepted range.
	 */
	private static function valid_identifier( $value ): bool {
		return is_int( $value ) && 0 < $value && self::MAX_IDENTIFIER >= $value;
	}

	/**
	 * Derives the domain-separated fingerprint from the decision's material fields.
	 *
	 * @param array<string,mixed> $decision Shape-validated decision envelope.
	 * @return string|null Derived fingerprint, or null when canonical encoding fails.
	 */
	private static function derive_policy_fingerprint( array $decision ): ?string {
		$material = array(
			'domain'          => self::POLICY_FINGERPRINT_DOMAIN,
			'schema_version'  => $decision['schema_version'],
			'allowed'         => $decision['allowed'],
			'operation'       => $decision['operation'],
			'subject'         => $decision['subject'],
			'principal'       => $decision['principal'],
			'projection_kind' => $decision['factors']['projection_kind'],
			'reason'          => $decision['reason'],
			'credential'      => $decision['credential'],
			'cache'           => $decision['cache'],
			'authority'       => $decision['authority'],
		);
		$encoded  = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}
}
