<?php
/**
 * Pure semantic contract for the version-one adoption preview plan.
 *
 * This class deliberately has no database, option, identity, or host reads.
 * The service uses it to construct a plan and the journal uses the same
 * derivation to reject semantically tampered persisted operations.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-setup-adoption-lifecycle.php';

/**
 * Derivation and fingerprint validation for private adoption plans.
 */
final class Free_Library_Setup_Adoption_Plan_Contract {
	const COMMAND         = 'installation_adoption.preview';
	const COMMAND_VERSION = 1;

	/**
	 * Derive the exact private plan representation from allowlisted inputs.
	 *
	 * @param array<string,mixed> $preconditions Recorded preimages used to derive or validate the semantic transition.
	 * @param string              $preset_id Preset identifier selecting the fixed semantic contract.
	 * @param array<string,mixed> $exposure_target Exposure intent included in the declarative plan target.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function build( array $preconditions, string $preset_id, array $exposure_target ) {
		$schema = Free_Library_Preset_Contract::get_schema();
		if ( ! in_array( $preset_id, $schema['preset_ids'], true ) || ! self::valid_preconditions( $preconditions ) || ! self::valid_exposure_target( $exposure_target ) ) {
			return self::invalid();
		}

		$preset = $schema['presets'][ $preset_id ];
		if ( ! self::exposure_matches_preset( $preset, $exposure_target ) ) {
			return self::invalid();
		}

		$target              = array(
			'compatibility_profile' => $preset['compatibility_profile'],
			'exposure_target'       => $exposure_target,
			'identity_kind'         => $preset['identity_kind'],
			'preset_id'             => $preset_id,
			'setup_status'          => 'configured',
		);
		$matching_iarf_state = 'iarf_organization' === $preset_id
			&& 'configured' === $preconditions['setup']['setup_status']
			&& 'iarf' === $preconditions['setup']['compatibility_profile']
			&& 'organization' === $preconditions['setup']['identity_kind']
			&& 'preserve_current' === $exposure_target['kind'];

		if ( $matching_iarf_state ) {
			$step_ids     = array();
			$reason_codes = array( 'iarf_preserve_current', 'no_changes_required' );
		} elseif ( 'iarf_organization' === $preset_id ) {
			// The organisation's exposure, roles, and pages remain preserve-current, but
			// a legacy/neutral/unconfigured installation still needs its
			// explicit identity adoption step represented in the plan.
			$step_ids     = array( 'installation_identity' );
			$reason_codes = array();
		} else {
			$step_ids     = array( 'installation_identity', 'exposure_visibility', 'role_capability_adoption', 'catalogue_page_configuration' );
			$reason_codes = array();
		}

		$steps = array();
		foreach ( $step_ids as $step_id ) {
			$steps[] = array(
				'step_id'      => $step_id,
				'status'       => 'planned',
				'reason_codes' => array(),
			);
		}

		$plan = array(
			'command'                => self::COMMAND,
			'command_version'        => self::COMMAND_VERSION,
			'current_setup_revision' => $preconditions['setup']['revision'],
			'exposure_target'        => $exposure_target,
			'identity_kind'          => $preset['identity_kind'],
			'preset_id'              => $preset_id,
			'step_ids'               => $step_ids,
			'target'                 => $target,
		);

		return array(
			'before_fingerprint' => self::fingerprint( $preconditions ),
			'plan_fingerprint'   => self::fingerprint(
				array(
					'before' => $preconditions,
					'plan'   => $plan,
					'target' => $target,
				)
			),
			'reason_codes'       => $reason_codes,
			'steps'              => $steps,
			'target'             => $target,
			'target_fingerprint' => self::fingerprint( $target ),
		);
	}

	/**
	 * Recompute and compare every semantic plan field persisted in an active
	 * operation.  This is the journal's single binding to the plan contract.
	 *
	 * @param array<string,mixed> $operation Persisted operation facts whose semantic binding is evaluated.
	 * @return bool
	 */
	public static function matches_operation( array $operation ): bool {
		if ( ! isset( $operation['expected_setup_revision'], $operation['preconditions'], $operation['preset_id'], $operation['target'] ) || ! is_array( $operation['preconditions'] ) || ! is_array( $operation['target'] ) || ! isset( $operation['target']['exposure_target'] ) || ! is_array( $operation['target']['exposure_target'] ) ) {
			return false;
		}
		if ( ! isset( $operation['preconditions']['setup'] ) || ! is_array( $operation['preconditions']['setup'] ) || ( $operation['preconditions']['setup']['revision'] ?? null ) !== ( $operation['expected_setup_revision'] ) ) {
			return false;
		}
		$command_version    = (int) ( $operation['command_version'] ?? 1 );
		$is_page_operation  = 2 === $command_version || ( 3 === $command_version && isset( $operation['catalogue_page'] ) );
		$is_role_operation  = 3 === $command_version;
		$full_preconditions = $operation['preconditions'];
		$base_preconditions = $operation['preconditions'];
		$base_target        = $operation['target'];
		$role_stage         = null;
		if ( $is_role_operation ) {
			if ( ! isset( $operation['role_capability'], $base_preconditions['role_capability'], $base_target['role_capability'] ) || ! is_array( $operation['role_capability'] ) || ! is_array( $base_preconditions['role_capability'] ) || ! is_array( $base_target['role_capability'] ) || ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_stage_for_preset( $operation['role_capability'], $operation['preset_id'] ) || ! self::role_stage_matches_prepared( $operation['role_capability'], $base_preconditions['role_capability'] ) || ! self::role_stage_matches_target( $operation['role_capability'], $base_target['role_capability'] ) ) {
				return false;
			}
			$role_stage = $operation['role_capability'];
			unset( $base_preconditions['role_capability'] );
			unset( $base_target['role_capability'] );
		}
		if ( $is_page_operation ) {
			if ( ! isset( $operation['catalogue_page'], $base_preconditions['catalogue_page'], $base_target['catalogue_page'] ) || ! is_array( $operation['catalogue_page'] ) || ! is_array( $base_preconditions['catalogue_page'] ) || ! is_array( $base_target['catalogue_page'] ) || ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $base_preconditions['catalogue_page'] ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $operation['catalogue_page'] ) || array( 'choice' ) !== self::sorted_keys( $base_target['catalogue_page'] ) || ! is_array( $base_target['catalogue_page']['choice'] ) || is_wp_error( Free_Library_Setup_Adoption_Page::validate_choice( $base_target['catalogue_page']['choice'] ) ) || ! self::page_stage_matches_prepared( $operation['catalogue_page'], $base_preconditions['catalogue_page'] ) || $base_target['catalogue_page']['choice'] !== $base_preconditions['catalogue_page']['choice'] ) {
				return false;
			}
			unset( $base_preconditions['catalogue_page'] );
			unset( $base_target['catalogue_page'] );
		}
		$derived = self::build( $base_preconditions, (string) $operation['preset_id'], $base_target['exposure_target'] );
		if ( is_wp_error( $derived ) ) {
			return false;
		}

		if ( $is_page_operation ) {
			$derived_target                   = $derived['target'];
			$derived_target['catalogue_page'] = array( 'choice' => $operation['target']['catalogue_page']['choice'] );
			$derived_plan                     = array(
				'command'                => self::COMMAND,
				'command_version'        => $command_version,
				'current_setup_revision' => $base_preconditions['setup']['revision'],
				'exposure_target'        => $base_target['exposure_target'],
				'identity_kind'          => $derived['target']['identity_kind'],
				'preset_id'              => $operation['preset_id'],
				'step_ids'               => array_column( $operation['steps'], 'step_id' ),
				'target'                 => $derived_target,
			);
			$derived['plan_fingerprint']      = self::fingerprint(
				array(
					'before' => $full_preconditions,
					'plan'   => $derived_plan,
					'target' => $derived_target,
				)
			);
			$derived['target']                = $derived_target;
			$derived['target_fingerprint']    = self::fingerprint( $derived_target );
			$derived['before_fingerprint']    = $operation['before_fingerprint'];
		}

		if ( $is_role_operation ) {
			$derived_target                    = $derived['target'];
			$derived_target['role_capability'] = self::role_stage_target( $role_stage );
			if ( $is_page_operation ) {
				$derived_target['catalogue_page'] = array( 'choice' => $operation['target']['catalogue_page']['choice'] );
			}
			$derived_plan                  = array(
				'command'                => self::COMMAND,
				'command_version'        => 3,
				'current_setup_revision' => $base_preconditions['setup']['revision'],
				'exposure_target'        => $base_target['exposure_target'],
				'identity_kind'          => $derived_target['identity_kind'],
				'preset_id'              => $operation['preset_id'],
				'step_ids'               => array_column( $operation['steps'], 'step_id' ),
				'target'                 => $derived_target,
			);
			$derived['plan_fingerprint']   = self::fingerprint(
				array(
					'before' => $full_preconditions,
					'plan'   => $derived_plan,
					'target' => $derived_target,
				)
			);
			$derived['target']             = $derived_target;
			$derived['target_fingerprint'] = self::fingerprint( $derived_target );
			$derived['before_fingerprint'] = $operation['before_fingerprint'];
		}

		if ( ( $operation['before_fingerprint'] ?? null ) !== ( $derived['before_fingerprint'] ) || ( $operation['plan_fingerprint'] ?? null ) !== ( $derived['plan_fingerprint'] ) || ( $operation['target_fingerprint'] ?? null ) !== ( $derived['target_fingerprint'] ) || ( $operation['reason_codes'] ?? null ) !== ( $derived['reason_codes'] ) || self::canonicalize( $derived['target'] ) !== self::canonicalize( $operation['target'] ) ) {
			return false;
		}
		if ( ! is_array( $operation['steps'] ?? null ) || count( $derived['steps'] ) !== count( $operation['steps'] ) ) {
			return false;
		}
		foreach ( $derived['steps'] as $index => $step ) {
			$persisted = $operation['steps'][ $index ];
			if ( ! is_array( $persisted ) || ( $persisted['step_id'] ?? null ) !== ( $step['step_id'] ) || ( $persisted['reason_codes'] ?? null ) !== ( $step['reason_codes'] ) || ! in_array( $persisted['status'] ?? null, array( 'planned', 'verified', 'drifted', 'failed' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Mutable execution state may advance, but page intent, option/page
	 * preconditions, provenance, and fixed creation fields remain bound to the
	 * fingerprinted prepared stage. The resolved page ID and WordPress-created
	 * slug are learned only after a create succeeds.
	 *
	 * @param array<string,mixed> $current Current page-stage facts whose fixed preparation fields must remain bound.
	 * @param array<string,mixed> $prepared Prepared page-stage facts used as the immutable comparison reference.
	 * @return bool
	 */
	private static function page_stage_matches_prepared( array $current, array $prepared ): bool {
		if ( $current['choice'] !== $prepared['choice'] || $current['preconditions'] !== $prepared['preconditions'] || $current['creation']['marker'] !== $prepared['creation']['marker'] ) {
			return false;
		}
		if ( 'create_new' !== $prepared['choice']['kind'] ) {
			return $current['creation'] === $prepared['creation'];
		}
		if ( null !== $prepared['creation']['page_id'] || ! is_array( $prepared['creation']['snapshot'] ) || ! is_array( $current['creation']['snapshot'] ) ) {
			return false;
		}
		if ( null === $current['creation']['page_id'] ) {
			return $current['creation']['snapshot'] === $prepared['creation']['snapshot'];
		}
		foreach ( array( 'post_author', 'post_content', 'post_status', 'post_title', 'post_type' ) as $key ) {
			if ( $current['creation']['snapshot'][ $key ] !== $prepared['creation']['snapshot'][ $key ] ) {
				return false;
			}
		}
		return is_string( $current['creation']['snapshot']['post_name'] );
	}

	/**
	 * Upgrade an eligible v1 operation with one exact page choice.  This is
	 * pure: the service supplies the page preconditions while holding the
	 * operation lock and persists the returned operation through journal CAS.
	 *
	 * @param array<string,mixed> $operation Persisted operation facts whose semantic binding is evaluated.
	 * @param array<string,mixed> $page_stage Prepared page-stage facts bound to the upgraded operation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function add_catalogue_page( array $operation, array $page_stage ) {
		$version      = (int) ( $operation['command_version'] ?? 0 );
		$role_upgrade = 3 === $version
			&& ! isset( $operation['catalogue_page'] )
			&& isset( $operation['role_capability'] )
			&& class_exists( 'Free_Library_Setup_Adoption_Role_Capability' )
			&& Free_Library_Setup_Adoption_Role_Capability::valid_stage_for_preset( $operation['role_capability'], $operation['preset_id'] )
			&& in_array( $operation['role_capability']['status'], array( 'verified', 'rolled_back' ), true );
		if ( ( 1 !== $version && ! $role_upgrade ) || 'awaiting_next_step' !== ( $operation['status'] ?? null ) || ! Free_Library_Setup_Adoption_Lifecycle::has_step( $operation, 'catalogue_page_configuration' ) || ! Free_Library_Setup_Adoption_Lifecycle::has_step_status( $operation, 'exposure_visibility', 'verified' ) ) {
			return self::invalid();
		}
		if ( ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $page_stage ) ) {
			return self::invalid();
		}
		if ( 'iarf' === ( $operation['preconditions']['setup']['compatibility_profile'] ?? null ) && 'iarf_organization' === ( $operation['preset_id'] ?? null ) ) {
			return self::invalid();
		}
		$preconditions                   = $operation['preconditions'];
		$preconditions['catalogue_page'] = $page_stage;
		$target                          = $operation['target'];
		$target['catalogue_page']        = array( 'choice' => $page_stage['choice'] );
		$next_version                    = $role_upgrade ? 3 : 2;
		$plan                            = array(
			'command'                => self::COMMAND,
			'command_version'        => $next_version,
			'current_setup_revision' => $preconditions['setup']['revision'],
			'exposure_target'        => $target['exposure_target'],
			'identity_kind'          => $target['identity_kind'],
			'preset_id'              => $operation['preset_id'],
			'step_ids'               => array_column( $operation['steps'], 'step_id' ),
			'target'                 => $target,
		);
		$next                            = $operation;
		$next['command_version']         = $next_version;
		$next['plan_fingerprint']        = self::fingerprint(
			array(
				'before' => $preconditions,
				'plan'   => $plan,
				'target' => $target,
			)
		);
		$next['preconditions']           = $preconditions;
		$next['target']                  = $target;
		$next['target_fingerprint']      = self::fingerprint( $target );
		$next['catalogue_page']          = $page_stage;
		return $next;
	}

	/**
	 * Upgrade one stable v1/v2 operation with the prepared role stage.  The
	 * stage is private and contains exact role-capability preimages; only its
	 * fixed semantic target participates in the public target envelope.
	 *
	 * @param array<string,mixed> $operation Persisted operation facts whose semantic binding is evaluated.
	 * @param array<string,mixed> $role_stage Prepared role-stage facts bound to the upgraded operation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function add_role_capabilities( array $operation, array $role_stage ) {
		$version = (int) ( $operation['command_version'] ?? 0 );
		if ( ! Free_Library_Setup_Adoption_Lifecycle::allows_role_prepare( $operation ) || ( 'iarf' === ( $operation['preconditions']['setup']['compatibility_profile'] ?? null ) ) || ( 'iarf_organization' === ( $operation['preset_id'] ?? null ) ) || ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) || ! Free_Library_Setup_Adoption_Role_Capability::valid_stage_for_preset( $role_stage, $operation['preset_id'] ) ) {
			return self::invalid();
		}
		if ( 2 === $version && ( ! isset( $operation['catalogue_page'] ) || ! Free_Library_Setup_Adoption_Lifecycle::stable_catalogue_page_stage( $operation['catalogue_page'] ) ) ) {
			return self::invalid();
		}
		$preconditions                    = $operation['preconditions'];
		$preconditions['role_capability'] = $role_stage;
		$target                           = $operation['target'];
		$target['role_capability']        = self::role_stage_target( $role_stage );
		$plan                             = array(
			'command'                => self::COMMAND,
			'command_version'        => 3,
			'current_setup_revision' => $preconditions['setup']['revision'],
			'exposure_target'        => $target['exposure_target'],
			'identity_kind'          => $target['identity_kind'],
			'preset_id'              => $operation['preset_id'],
			'step_ids'               => array_column( $operation['steps'], 'step_id' ),
			'target'                 => $target,
		);
		$next                             = $operation;
		$next['command_version']          = 3;
		$next['plan_fingerprint']         = self::fingerprint(
			array(
				'before' => $preconditions,
				'plan'   => $plan,
				'target' => $target,
			)
		);
		$next['preconditions']            = $preconditions;
		$next['target']                   = $target;
		$next['target_fingerprint']       = self::fingerprint( $target );
		$next['role_capability']          = $role_stage;
		return $next;
	}

	/**
	 * Project fixed role intent while omitting private preimages and mutable progress.
	 *
	 * @param array<string,mixed> $stage Recorded role or page stage evaluated by this boundary.
	 * @return array<string,mixed>
	 */
	private static function role_stage_target( array $stage ): array {
		$assignments = array();
		foreach ( $stage['assignments'] as $assignment ) {
			$assignments[] = array(
				'assignment_key' => $assignment['assignment_key'],
				'role_name'      => $assignment['role_name'],
				'role_slug'      => $assignment['role_slug'],
				'template'       => $assignment['template'],
				'additions'      => $assignment['additions'],
				'summary'        => $assignment['summary'],
			);
		}
		return array(
			'assignments' => $assignments,
			'summary'     => $stage['summary'],
		);
	}

	/**
	 * Mutable execution state may advance, but each assignment's identity,
	 * preconditions, target, additions and summary remain bound to the
	 * prepared stage. Only status, progress, rollback and verification move.
	 *
	 * @param array<string,mixed> $current Current role-stage facts whose fixed preparation fields must remain bound.
	 * @param array<string,mixed> $prepared Prepared role-stage facts used as the immutable comparison reference.
	 * @return bool
	 */
	private static function role_stage_matches_prepared( array $current, array $prepared ): bool {
		if ( ! isset( $current['assignments'], $current['summary'], $prepared['assignments'], $prepared['summary'] ) || ! is_array( $current['assignments'] ) || ! is_array( $prepared['assignments'] ) || count( $current['assignments'] ) !== count( $prepared['assignments'] ) || $current['summary'] !== $prepared['summary'] ) {
			return false;
		}
		foreach ( $prepared['assignments'] as $index => $prepared_assignment ) {
			$current_assignment = $current['assignments'][ $index ] ?? null;
			if ( ! is_array( $prepared_assignment ) || ! is_array( $current_assignment ) ) {
				return false;
			}
			foreach ( array( 'assignment_key', 'role_slug', 'role_name', 'template', 'preconditions', 'target', 'additions', 'summary' ) as $field ) {
				if ( ( $current_assignment[ $field ] ?? null ) !== ( $prepared_assignment[ $field ] ?? null ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Compare the prepared role intent with its exact semantic target.
	 *
	 * @param array<string,mixed> $stage Recorded role or page stage evaluated by this boundary.
	 * @param array<string,mixed> $target Recorded semantic target evaluated against the supplied stage or preset.
	 * @return bool
	 */
	private static function role_stage_matches_target( array $stage, array $target ): bool {
		return self::role_stage_target( $stage ) === $target;
	}

	/**
	 * Return the existing invalid-plan error.
	 *
	 * @return WP_Error
	 */
	private static function invalid() {
		return new WP_Error( 'free_library_setup_adoption_invalid_plan', __( 'The setup adoption plan is invalid.', 'free-library' ) );
	}

	/**
	 * Validate the protected setup and visibility precondition representation.
	 *
	 * @param array<string,mixed> $preconditions Recorded preimages used to derive or validate the semantic transition.
	 * @return bool
	 */
	private static function valid_preconditions( array $preconditions ): bool {
		if ( array( 'setup', 'visibility' ) !== self::sorted_keys( $preconditions ) || ! is_array( $preconditions['setup'] ) || ! is_array( $preconditions['visibility'] ) ) {
			return false;
		}
		$setup = $preconditions['setup'];
		if ( array( 'compatibility_profile', 'identity_kind', 'revision', 'setup_status' ) !== self::sorted_keys( $setup ) || ! in_array( $setup['compatibility_profile'], array( 'legacy', 'neutral', 'iarf' ), true ) || ! in_array( $setup['setup_status'], array( 'legacy', 'unconfigured', 'configured' ), true ) || ( null !== $setup['identity_kind'] && ! in_array( $setup['identity_kind'], array( 'personal', 'organization' ), true ) ) || ! is_int( $setup['revision'] ) || $setup['revision'] < 0 ) {
			return false;
		}
		$visibility = $preconditions['visibility'];
		$keys = self::sorted_keys( $visibility );
		$base = array_values( array_diff( $keys, array_keys( Free_Library_Setup_Adoption_Visibility::OPTIONAL ) ) );
		if ( array( 'access_visibility', 'catalogue_visibility' ) !== $base ) {
			return false;
		}
		foreach ( $keys as $key ) {
			if ( ! is_array( $visibility[ $key ] ) || array( 'exists', 'value' ) !== self::sorted_keys( $visibility[ $key ] ) || ! is_bool( $visibility[ $key ]['exists'] ) || ( ! $visibility[ $key ]['exists'] && null !== $visibility[ $key ]['value'] ) || ( $visibility[ $key ]['exists'] && ( ! is_string( $visibility[ $key ]['value'] ) || ! in_array( $visibility[ $key ]['value'], Free_Library_Setup_Adoption_Visibility::values_of( $key ), true ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate the exposure choice and its required visibility values.
	 *
	 * @param array<string,mixed> $target Recorded semantic target evaluated against the supplied stage or preset.
	 * @return bool
	 */
	private static function valid_exposure_target( array $target ): bool {
		foreach ( Free_Library_Setup_Adoption_Visibility::OPTIONAL_TARGETS as $key => $only ) {
			if ( array_key_exists( $key, $target ) ) {
				if ( $only !== $target[ $key ] ) {
					return false;
				}
				unset( $target[ $key ] );
			}
		}
		if ( array( 'access_visibility', 'catalogue_visibility', 'kind' ) !== self::sorted_keys( $target ) || ! in_array( $target['kind'], array( 'explicit_choice', 'explicit_default', 'preserve_current' ), true ) ) {
			return false;
		}
		foreach ( array( 'catalogue_visibility', 'access_visibility' ) as $key ) {
			if ( null !== $target[ $key ] && ( ! is_string( $target[ $key ] ) || ! in_array( $target[ $key ], array( 'public', 'members_only' ), true ) ) ) {
				return false;
			}
		}
		if ( 'preserve_current' === $target['kind'] ) {
			return null === $target['catalogue_visibility'] && null === $target['access_visibility'];
		}
		return null !== $target['catalogue_visibility'] && null !== $target['access_visibility'];
	}

	/**
	 * Compare the exposure target with the selected preset intent.
	 *
	 * @param array<string,mixed> $preset Static preset metadata whose exposure intent must match the target.
	 * @param array<string,mixed> $target Recorded semantic target evaluated against the supplied stage or preset.
	 * @return bool
	 */
	private static function exposure_matches_preset( array $preset, array $target ): bool {
		$intent = $preset['exposure_intent'];
		if ( 'choice_required' === $intent['kind'] ) {
			return 'explicit_choice' === $target['kind'];
		}
		if ( $intent['kind'] !== $target['kind'] ) {
			return false;
		}
		return 'preserve_current' === $intent['kind'] || ( $intent['catalogue_visibility'] === $target['catalogue_visibility'] && $intent['access_visibility'] === $target['access_visibility'] );
	}

	/**
	 * Hash the existing canonical JSON representation used to bind plan facts.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return string
	 */
	private static function fingerprint( $value ): string {
		return hash( 'sha256', self::canonical_json( $value ) );
	}

	/**
	 * Encode recursively canonicalized input with the existing JSON primitive.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return string
	 */
	private static function canonical_json( $value ): string {
		return (string) json_encode( self::canonicalize( $value ) );
	}

	/**
	 * Sort associative keys recursively while preserving list order and scalar values.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return mixed
	 */
	private static function canonicalize( $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$keys    = array_keys( $value );
		$is_list = array() === $keys || ( range( 0, count( $keys ) - 1 ) ) === ( $keys );
		if ( ! $is_list ) {
			ksort( $value, SORT_STRING );
		}
		foreach ( $value as $key => $child ) {
			$value[ $key ] = self::canonicalize( $child );
		}
		return $value;
	}

	/**
	 * Return sorted keys for exact shape comparisons.
	 *
	 * @param array<string,mixed> $value Input whose representation is checked or canonicalized by this helper.
	 * @return list<int|string>
	 */
	private static function sorted_keys( array $value ): array {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}
}
