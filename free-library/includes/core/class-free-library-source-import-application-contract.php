<?php
/**
 * Pure schema-v1 contract for applying one reviewed source entry.
 *
 * This declaration is deliberately inert.  It describes a bounded,
 * path-free intent for an already existing Library item/version; a later
 * application service must still reprove the review, target, policy, source,
 * analysis, storage, and binding authority before doing any work.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-journal-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

/** Defines the schema and validation rules for one reviewed source-import intent. */
final class Free_Library_Source_Import_Application_Contract {
	/** Schema version accepted by this intent contract. */
	const SCHEMA_VERSION = 1;
	/** Source schema version declared by this intent contract. */
	const SOURCE_SCHEMA_VERSION = 7;
	/** Review schema version declared by this intent contract. */
	const REVIEW_SCHEMA_VERSION = 1;
	/** Review revision required by this intent contract. */
	const REVIEW_REVISION = 1;
	/** Maximum number of bytes in a blob-store alias. */
	const MAX_ALIAS_BYTES = 64;
	/** Domain identifier used to fingerprint application intents. */
	const APPLICATION_INTENT_DOMAIN = 'free-library/source-import-application-intent/v1';
	/** Strategy that copies source content into managed blob storage. */
	const COPY_TO_MANAGED_BLOB = 'copy_to_managed_blob';
	/** Strategy that binds an existing source object directly. */
	const BIND_SOURCE_OBJECT = 'bind_source_object';

	/**
	 * Return the finite, intent-only application vocabulary.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'review_schema_version' => self::REVIEW_SCHEMA_VERSION,
			'intent'                => array(
				'exact_keys'          => array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'target_item_id', 'target_item_version_id', 'strategy', 'blob_store_alias', 'actor' ),
				'review_revision'     => self::REVIEW_REVISION,
				'target'              => 'existing_item_and_version_only',
				'unknown_fields'      => 'forbidden',
				'path_locator_fields' => 'forbidden',
				'authority_fields'    => 'forbidden',
			),
			'strategies'            => array(
				self::COPY_TO_MANAGED_BLOB => array(
					'declared'             => true,
					'currently_executable' => true,
					'posture'              => 'currently_executable',
					'blob_store_alias'     => 'required',
				),
				self::BIND_SOURCE_OBJECT   => array(
					'declared'             => true,
					'currently_executable' => true,
					'posture'              => 'internally_executable',
					'blob_store_alias'     => 'null',
					'runtime_registration' => false,
					'delivery_authority'   => false,
				),
			),
			'authority'             => array(
				'intent_only'             => true,
				'permission'              => false,
				'policy_authority'        => false,
				'existing_target_only'    => true,
				'automatic_item_creation' => false,
				'confirmation_authority'  => false,
			),
			'forbidden_fields'      => array(
				'path',
				'locator',
				'source_uuid',
				'source_object_id',
				'source_object_uuid',
				'analysis_id',
				'analysis_uuid',
				'source_id',
				'source_ref',
				'policy',
				'policy_decision',
				'confirmation',
				'confirmation_token',
				'store_ref',
				'blob_ref',
				'client_fingerprint',
				'snapshot_fingerprint',
				'analysis_fingerprint',
				'content_fingerprint',
			),
			'fingerprint'           => array(
				'domain'        => self::APPLICATION_INTENT_DOMAIN,
				'algorithm'     => 'sha256_canonical_json',
				'caller_output' => 'forbidden',
			),
			'runtime'               => array(
				'posture'               => 'require_only',
				'constructor'           => 'none',
				'io'                    => false,
				'policy_authority'      => 'none',
				'application_execution' => false,
				'normal_runtime_use'    => 'not_constructed',
			),
			'writes'                => array(
				'item'      => false,
				'version'   => false,
				'binding'   => false,
				'blob'      => false,
				'job'       => false,
				'route'     => false,
				'browser'   => false,
				'mcp'       => false,
				'catalogue' => false,
			),
		);
	}

	/**
	 * Validate one exact application-intent document.
	 *
	 * The returned array is a canonical normalized copy with no caller-owned
	 * output fingerprint or authority fields.
	 *
	 * @param array<string,mixed> $intent Candidate application-intent document.
	 * @return array<string,mixed>|null
	 */
	public static function validate_intent( array $intent ): ?array {
		$keys = array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'target_item_id', 'target_item_version_id', 'strategy', 'blob_store_alias', 'actor' );
		if ( array_keys( $intent ) !== $keys
			|| self::SCHEMA_VERSION !== ( $intent['schema_version'] ?? null )
			|| ! Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $intent['review_ref'] ?? null )
			|| self::REVIEW_REVISION !== ( $intent['review_revision'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $intent['entry_fingerprint'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $intent['target_item_id'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $intent['target_item_version_id'] ?? null )
			|| ! is_string( $intent['strategy'] ?? null )
			|| ! in_array( $intent['strategy'], array( self::COPY_TO_MANAGED_BLOB, self::BIND_SOURCE_OBJECT ), true )
			|| ! self::valid_alias_for_strategy( $intent['strategy'], $intent['blob_store_alias'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $intent['actor'] ?? null )
		) {
			return null;
		}

		return array(
			'schema_version'         => $intent['schema_version'],
			'review_ref'             => $intent['review_ref'],
			'review_revision'        => $intent['review_revision'],
			'entry_fingerprint'      => $intent['entry_fingerprint'],
			'target_item_id'         => $intent['target_item_id'],
			'target_item_version_id' => $intent['target_item_version_id'],
			'strategy'               => $intent['strategy'],
			'blob_store_alias'       => $intent['blob_store_alias'],
			'actor'                  => $intent['actor'],
		);
	}

	/**
	 * Compute the domain-separated fingerprint of one valid application intent.
	 *
	 * The output is derived only from the validated material and cannot be
	 * supplied by the caller or included in its own input.
	 *
	 * @param array<string,mixed> $intent Candidate application-intent document.
	 * @return string|null Domain-separated fingerprint, or null when validation or encoding fails.
	 */
	public static function intent_fingerprint( array $intent ): ?string {
		$validated = self::validate_intent( $intent );
		if ( null === $validated ) {
			return null;
		}
		$material = array(
			'domain'                 => self::APPLICATION_INTENT_DOMAIN,
			'schema_version'         => $validated['schema_version'],
			'review_ref'             => $validated['review_ref'],
			'review_revision'        => $validated['review_revision'],
			'entry_fingerprint'      => $validated['entry_fingerprint'],
			'target_item_id'         => $validated['target_item_id'],
			'target_item_version_id' => $validated['target_item_version_id'],
			'strategy'               => $validated['strategy'],
			'blob_store_alias'       => $validated['blob_store_alias'],
			'actor'                  => $validated['actor'],
		);
		$encoded  = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}

	/**
	 * Check whether a blob-store alias matches the selected strategy.
	 *
	 * @param string $strategy Application strategy to validate.
	 * @param mixed  $alias Candidate blob-store alias.
	 * @return bool Whether the alias is valid for the selected strategy.
	 */
	private static function valid_alias_for_strategy( string $strategy, $alias ): bool {
		if ( self::BIND_SOURCE_OBJECT === $strategy ) {
			return null === $alias;
		}
		return is_string( $alias ) && strlen( $alias ) <= self::MAX_ALIAS_BYTES && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $alias );
	}
}
