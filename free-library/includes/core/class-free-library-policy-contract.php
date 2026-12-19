<?php
/**
 * Metadata-only vocabulary for future Free Library policy decisions.
 *
 * This contract deliberately describes a decision record without evaluating a
 * request. Existing WordPress, host, BuddyPress, LMS, REST, media, and
 * MCP authorities remain responsible for every current decision.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describe the fixed vocabulary of diagnostic policy records.
 */
final class Free_Library_Policy_Contract {
	const SCHEMA_VERSION = 1;

	/**
	 * Return the stable, non-evaluating decision-record vocabulary.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'metadata_only'        => true,
			'operations'           => array(
				'discover',
				'metadata.view',
				'content.read',
				'content.download',
				'annotate',
				'edit',
				'delete',
				'audience.manage',
				'share',
				'publish',
				'index',
				'catalogue.import.apply',
				'admin',
			),
			'principal_kinds'      => array(
				'anonymous',
				'wp_user',
				'service',
			),
			'subject_kinds'        => array(
				'installation',
				'item',
				'collection',
				'creator',
				'localization',
				'media',
				'annotation',
				'item_version',
				'lms_projection',
			),
			'credential_kinds'     => array(
				'none',
				'share_token',
				'media_capability',
				'application_password',
			),
			'result_fields'        => array(
				'allowed'    => 'bool',
				'operation'  => 'operation',
				'subject'    => 'redacted_subject_reference',
				'principal'  => 'redacted_principal_reference',
				'factors'    => 'redacted_factor_map',
				'reason'     => 'stable_reason_record',
				'credential' => 'redacted_credential_record',
				'cache'      => 'cache_metadata',
				'authority'  => 'legacy_or_canonical_authority',
			),
			'diagnostic_redaction' => array(
				'forbidden_fields'        => array(
					'raw_tokens',
					'identity_names',
					'annotation_notes',
					'selected_text',
					'credentials',
					'provider_paths',
				),
				'permitted_factor_values' => array(
					'booleans',
					'stable_enums',
					'non_reversible_fingerprints',
				),
			),
		);
	}
}
