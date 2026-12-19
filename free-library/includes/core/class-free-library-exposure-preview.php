<?php
/**
 * Pure, redacted explanation of preset exposure intent.
 *
 * This contract accepts an explicit, allowlisted request only.  It never
 * evaluates a resource, reads site state, or applies the described defaults.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure exposure-intent preview from explicit allowlisted inputs.
 */
final class Free_Library_Exposure_Preview {
	const SCHEMA_VERSION = 1;

	/**
	 * Return an allowlisted exposure preview for an explicit preset request.
	 *
	 * @param mixed $request Explicit preset and exposure choices requiring shape and value admission.
	 * @return array<string,mixed>
	 */
	public static function preview( $request = array() ): array {
		$schema     = Free_Library_Preset_Contract::get_schema();
		$preset_ids = $schema['preset_ids'];

		if ( ! is_array( $request ) || ! self::has_exact_keys( $request, array( 'preset_id', 'exposure_choices' ) ) ) {
			return self::invalid( 'invalid_request_shape' );
		}

		$preset_id = $request['preset_id'];
		if ( ! is_string( $preset_id ) || ! in_array( $preset_id, $preset_ids, true ) ) {
			return self::invalid( 'unknown_preset' );
		}

		$choices = $request['exposure_choices'];
		if ( ! is_array( $choices ) ) {
			return self::invalid( 'invalid_choice_shape' );
		}

		$preset      = $schema['presets'][ $preset_id ];
		$intent_kind = $preset['exposure_intent']['kind'];
		if ( 'choice_required' === $intent_kind ) {
			if ( ! self::has_exact_keys( $choices, array( 'catalogue_visibility', 'access_visibility' ) ) ) {
				return self::invalid( 'missing_or_extra_exposure_choice' );
			}
			if ( ! self::is_visibility( $choices['catalogue_visibility'] ) || ! self::is_visibility( $choices['access_visibility'] ) ) {
				return self::invalid( 'invalid_exposure_choice' );
			}
			$exposure_target = array(
				'kind'                 => 'explicit_choice',
				'catalogue_visibility' => $choices['catalogue_visibility'],
				'access_visibility'    => $choices['access_visibility'],
			);
		} elseif ( ! empty( $choices ) ) {
			return self::invalid( 'unexpected_exposure_choice' );
		} else {
			$exposure_target = array(
				'kind'                 => $intent_kind,
				'catalogue_visibility' => 'preserve_current' === $intent_kind
					? null
					: $preset['exposure_intent']['catalogue_visibility'],
				'access_visibility'    => 'preserve_current' === $intent_kind
					? null
					: $preset['exposure_intent']['access_visibility'],
			);
		}

		return array(
			'schema_version'                 => self::SCHEMA_VERSION,
			'preset_contract_schema_version' => $schema['schema_version'],
			'preview_only'                   => true,
			'preview_ready'                  => true,
			'apply_ready'                    => false,
			'preset_id'                      => $preset_id,
			'exposure_target'                => $exposure_target,
			'cards'                          => self::cards( $exposure_target ),
			'posture'                        => array(
				'applied'                     => false,
				'persisted'                   => false,
				'policy_decision'             => false,
				'legacy_policy_authoritative' => true,
			),
			'reason_codes'                   => array(),
		);
	}

	/**
	 * Return the non-ready preview envelope with its validation reason.
	 *
	 * @param string $reason Validation reason code returned in the non-ready preview.
	 * @return array<string,mixed>
	 */
	private static function invalid( string $reason ): array {
		return array(
			'schema_version'                 => self::SCHEMA_VERSION,
			'preset_contract_schema_version' => Free_Library_Preset_Contract::SCHEMA_VERSION,
			'preview_only'                   => true,
			'preview_ready'                  => false,
			'apply_ready'                    => false,
			'preset_id'                      => null,
			'exposure_target'                => null,
			'cards'                          => array(),
			'posture'                        => array(
				'applied'                     => false,
				'persisted'                   => false,
				'policy_decision'             => false,
				'legacy_policy_authoritative' => true,
			),
			'reason_codes'                   => array( $reason ),
		);
	}

	/**
	 * Recognize the finite visibility vocabulary admitted by exposure choices.
	 *
	 * @param mixed $value Candidate visibility value checked against the finite vocabulary.
	 * @return bool
	 */
	private static function is_visibility( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'public', 'members_only' ), true );
	}

	/**
	 * Compare an associative input by key set, never by JSON property order.
	 *
	 * @param array<mixed>      $value Input whose exact property-name set must match the request schema.
	 * @param array<int,string> $keys Required property names compared independently of their order.
	 * @return bool
	 */
	private static function has_exact_keys( array $value, array $keys ): bool {
		$actual = array_keys( $value );
		sort( $actual, SORT_STRING );
		sort( $keys, SORT_STRING );
		return $actual === $keys;
	}

	/**
	 * Build the explanatory card metadata for the admitted exposure target.
	 *
	 * @param array{kind:string,catalogue_visibility:string|null,access_visibility:string|null} $exposure_target Admitted exposure choice whose visibility values shape the explanations.
	 * @return array<int,array<string,mixed>>
	 */
	private static function cards( array $exposure_target ): array {
		$preserve_current     = 'preserve_current' === $exposure_target['kind'];
		$catalogue_visibility = $exposure_target['catalogue_visibility'];
		$access_visibility    = $exposure_target['access_visibility'];
		$catalogue_effect     = $preserve_current
			? 'preserve_current'
			: 'catalogue_visibility';
		$content_effect       = $preserve_current
			? 'preserve_current'
			: 'catalogue_visibility_and_access_visibility';
		$discovery_intent     = $preserve_current
			? 'preserve_current_discovery_default'
			: ( 'public' === $catalogue_visibility
				? 'public_catalogue_discovery_default'
				: 'members_only_catalogue_discovery_default' );
		$content_intent       = $preserve_current
			? 'preserve_current_content_default'
			: ( 'public' === $catalogue_visibility && 'public' === $access_visibility
				? 'public_content_default'
				: 'members_only_content_default' );
		$index_intent         = $preserve_current
			? 'preserve_current_indexing_default'
			: ( 'public' === $catalogue_visibility
				? 'public_indexing_default'
				: 'restricted_indexing_default' );

		return array(
			array(
				'dimension'             => 'discovery',
				'intent'                => $discovery_intent,
				'legacy_setting_effect' => $catalogue_effect,
				'effective_status'      => 'conditional',
				'requires'              => array(
					'publication_state',
					'resource_visibility',
					'resource_audience',
					'canonical_discovery_policy',
					'lms_projection_authority',
				),
				'deferred_reason'       => 'publication_audience_and_discovery_policy_remain_authoritative',
			),
			array(
				'dimension'             => 'content_read',
				'intent'                => $content_intent,
				'legacy_setting_effect' => $content_effect,
				'effective_status'      => 'conditional',
				'requires'              => array(
					'publication_state',
					'resource_audience',
					'ownership_grant_or_token',
					'membership_or_group',
					'lms_projection_authority',
					'canonical_content_policy',
				),
				'deferred_reason'       => 'resource_authority_and_content_policy_remain_authoritative',
			),
			array(
				'dimension'             => 'content_download',
				'intent'                => $content_intent,
				'legacy_setting_effect' => $content_effect,
				'effective_status'      => 'conditional',
				'requires'              => array(
					'resource_audience',
					'ownership_grant_or_token',
					'membership_or_group',
					'lms_projection_authority',
					'operation_specific_download_policy',
					'canonical_content_policy',
				),
				'deferred_reason'       => 'resource_authority_and_download_policy_remain_authoritative',
			),
			array(
				'dimension'             => 'interaction',
				'intent'                => 'deferred_interaction',
				'legacy_setting_effect' => 'none',
				'effective_status'      => 'conditional',
				'requires'              => array(
					'ownership_grant_or_token',
					'membership_or_group',
					'lms_projection_authority',
					'operation_specific_interaction_policy',
					'future_interaction_authority',
				),
				'deferred_reason'       => 'annotation_and_comment_authority_is_deferred',
			),
			array(
				'dimension'             => 'indexability',
				'intent'                => $index_intent,
				'legacy_setting_effect' => $preserve_current
					? 'preserve_current'
					: 'catalogue_visibility',
				'effective_status'      => 'conditional',
				'requires'              => array(
					'publication_state',
					'resource_visibility',
					'resource_audience',
					'resource_type_indexability',
					'lms_projection_classification',
					'canonical_index_policy',
				),
				'deferred_reason'       => 'publication_audience_type_and_index_policy_remain_authoritative',
			),
		);
	}
}
