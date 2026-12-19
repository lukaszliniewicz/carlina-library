<?php
/**
 * Pure lifecycle policy shared by the setup adoption service and plan contract.
 *
 * This class has no database, option, or host reads.  It centralizes
 * transition eligibility, resume action selection, and archive classification
 * so stage rules are not re-declared in the plan contract.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure lifecycle predicates, resume action selection, and archive modes.
 */
final class Free_Library_Setup_Adoption_Lifecycle {
	/**
	 * Check whether the operation contains the selected plan step.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $step_id Plan-step identity to locate in the operation.
	 * @return bool
	 */
	public static function has_step( array $operation, string $step_id ): bool {
		foreach ( $operation['steps'] as $step ) {
			if ( ( $step['step_id'] ?? null ) === $step_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Find the selected plan step and compare its recorded status.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $step_id Plan-step identity to locate in the operation.
	 * @param string              $status Finite status selected for comparison.
	 * @return bool
	 */
	public static function has_step_status( array $operation, string $step_id, string $status ): bool {
		foreach ( $operation['steps'] as $step ) {
			if ( ( $step['step_id'] ?? null ) === $step_id ) {
				return ( $step['status'] ?? null ) === $status;
			}
		}
		return false;
	}

	/**
	 * Check whether the plan includes a visibility-changing step.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	public static function has_visibility_step( array $operation ): bool {
		return self::has_step( $operation, 'exposure_visibility' );
	}

	/**
	 * Update the selected plan step in the in-memory operation.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $step_id Plan-step identity to locate in the operation.
	 * @param string              $status Finite status selected for mutation.
	 * @return void
	 */
	public static function set_step_status( array &$operation, string $step_id, string $status ): void {
		foreach ( $operation['steps'] as &$step ) {
			if ( ( $step['step_id'] ?? null ) === $step_id ) {
				$step['status'] = $status;
				break;
			}
		}
		unset( $step );
	}

	/**
	 * Recognize the finite page states that permit subsequent stage work.
	 *
	 * @param mixed $stage Recorded stage facts evaluated by this boundary.
	 * @return bool
	 */
	public static function stable_catalogue_page_stage( $stage ): bool {
		if ( ! is_array( $stage ) || ! class_exists( 'Free_Library_Setup_Adoption_Page' ) || ! Free_Library_Setup_Adoption_Page::valid_stage( $stage ) ) {
			return false;
		}
		return in_array( $stage['status'], array( 'planned', 'verified', 'rolled_back' ), true )
			&& in_array( $stage['rollback']['status'], array( 'not_available', 'available', 'rolled_back' ), true );
	}

	/**
	 * Recognize a prepared page stage that has not mutated any external state.
	 *
	 * @param mixed $stage Recorded page stage facts evaluated by this boundary.
	 * @return bool
	 */
	public static function page_stage_is_planned_no_effect( $stage ): bool {
		return is_array( $stage )
			&& class_exists( 'Free_Library_Setup_Adoption_Page' )
			&& Free_Library_Setup_Adoption_Page::valid_stage( $stage )
			&& 'planned' === ( $stage['status'] ?? null )
			&& 'not_available' === ( $stage['rollback']['status'] ?? null )
			&& 'not_started' === ( $stage['verification']['status'] ?? null );
	}

	/**
	 * Confirm/execute only finite, stage-specific lifecycle transitions.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param string              $phase Lifecycle phase being checked for the selected action.
	 * @return bool
	 */
	public static function allows( array $operation, string $action, string $phase ): bool {
		if ( 2 === (int) ( $operation['command_version'] ?? 1 ) ) {
			if ( in_array( $action, array( 'apply_visibility', 'rollback_visibility' ), true ) ) {
				return self::allows_page_visibility( $operation, $action, $phase );
			}
			return self::allows_page( $operation, $action, $phase );
		}
		if ( 3 === (int) ( $operation['command_version'] ?? 0 ) ) {
			if ( in_array( $action, array( 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
				return self::allows_role( $operation, $action, $phase );
			}
			if ( isset( $operation['catalogue_page'] ) && in_array( $action, array( 'apply_visibility', 'rollback_visibility' ), true ) ) {
				return self::allows_page_visibility( $operation, $action, $phase );
			}
			if ( in_array( $action, array( 'apply_catalogue_page', 'rollback_catalogue_page' ), true ) ) {
				return self::allows_page( $operation, $action, $phase );
			}
		}
		$visibility_step = null;
		foreach ( $operation['steps'] as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				$visibility_step = $step;
				break;
			}
		}
		if ( null === $visibility_step ) {
			return false;
		}

		if ( 'confirm' === $phase ) {
			$same_issued_action = 'confirmation_issued' === $operation['status'] && $operation['confirmation_action'] === $action;
			if ( 'apply_visibility' === $action ) {
				return ( in_array( $operation['status'], array( 'previewed', 'awaiting_next_step' ), true ) || $same_issued_action )
					&& in_array( $visibility_step['status'], array( 'planned', 'failed' ), true )
					&& 'not_available' === $operation['rollback']['status'];
			}
			return 'rollback_visibility' === $action
				&& ( 'awaiting_next_step' === $operation['status'] || $same_issued_action )
				&& 'verified' === $visibility_step['status']
				&& 'available' === $operation['rollback']['status']
				&& self::role_allows_visibility_rollback( $operation );
		}

		if ( 'execute' !== $phase || 'confirmation_issued' !== $operation['status'] ) {
			return false;
		}
		if ( 'apply_visibility' === $action ) {
			return 'apply_visibility' === $operation['confirmation_action']
				&& in_array( $visibility_step['status'], array( 'planned', 'failed' ), true )
				&& 'not_available' === $operation['rollback']['status'];
		}
		return 'rollback_visibility' === $action
			&& 'rollback_visibility' === $operation['confirmation_action']
			&& 'verified' === $visibility_step['status']
			&& 'available' === $operation['rollback']['status']
			&& self::role_allows_visibility_rollback( $operation );
	}

	/**
	 * Apply the page lifecycle rules for the requested action and phase.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param string              $phase Lifecycle phase being checked for the selected action.
	 * @return bool
	 */
	private static function allows_page( array $operation, string $action, string $phase ): bool {
		if ( ! in_array( $action, array( 'apply_catalogue_page', 'rollback_catalogue_page' ), true ) || ! isset( $operation['catalogue_page'] ) ) {
			return false;
		}
		$page = $operation['catalogue_page'];
		if ( 'confirm' === $phase ) {
			if ( 'apply_catalogue_page' === $action ) {
				return ( 'awaiting_next_step' === $operation['status'] || ( 'confirmation_issued' === $operation['status'] && 'apply_catalogue_page' === $operation['confirmation_action'] ) )
					&& in_array( $page['status'], array( 'planned', 'failed' ), true )
					&& self::role_allows_page_apply( $operation )
					&& 'available' === $operation['rollback']['status']
					&& 'not_available' === $page['rollback']['status'];
			}
			return ( 'awaiting_next_step' === $operation['status'] || ( 'confirmation_issued' === $operation['status'] && 'rollback_catalogue_page' === $operation['confirmation_action'] ) ) && 'verified' === $page['status'] && 'available' === $page['rollback']['status'] && 'not_available' === $operation['rollback']['status'];
		}
		if ( 'execute' !== $phase || 'confirmation_issued' !== $operation['status'] ) {
			return false;
		}
		if ( 'apply_catalogue_page' === $action ) {
			return 'apply_catalogue_page' === $operation['confirmation_action']
				&& in_array( $page['status'], array( 'planned', 'failed' ), true )
				&& self::role_allows_page_apply( $operation )
				&& 'available' === $operation['rollback']['status']
				&& 'not_available' === $page['rollback']['status'];
		}
		return 'rollback_catalogue_page' === $operation['confirmation_action'] && 'verified' === $page['status'] && 'available' === $page['rollback']['status'] && 'not_available' === $operation['rollback']['status'];
	}

	/**
	 * Apply the role lifecycle rules for the requested action and phase.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param string              $phase Lifecycle phase being checked for the selected action.
	 * @return bool
	 */
	private static function allows_role( array $operation, string $action, string $phase ): bool {
		if ( 3 !== (int) ( $operation['command_version'] ?? 0 ) || ! isset( $operation['role_capability'] ) || ! in_array( $action, array( 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
			return false;
		}
		$stage = $operation['role_capability'];
		if ( 'apply_role_capabilities' === $action ) {
			if ( 'confirm' === $phase ) {
				return ( 'awaiting_next_step' === $operation['status'] || ( 'confirmation_issued' === $operation['status'] && 'apply_role_capabilities' === $operation['confirmation_action'] ) ) && 'planned' === $stage['status'];
			}
			return 'execute' === $phase && 'confirmation_issued' === $operation['status'] && 'apply_role_capabilities' === $operation['confirmation_action'] && 'planned' === $stage['status'];
		}
		if ( 'confirm' === $phase ) {
			return ( 'awaiting_next_step' === $operation['status'] || ( 'confirmation_issued' === $operation['status'] && 'rollback_role_capabilities' === $operation['confirmation_action'] ) )
				&& ( ( 'verified' === $stage['status'] && 'available' === $stage['rollback']['status'] ) || ( 'planned' === $stage['status'] && 'not_available' === $stage['rollback']['status'] ) )
				&& self::role_rollback_page_order_is_safe( $operation );
		}
		return 'execute' === $phase
			&& 'confirmation_issued' === $operation['status']
			&& 'rollback_role_capabilities' === $operation['confirmation_action']
			&& ( ( 'verified' === $stage['status'] && 'available' === $stage['rollback']['status'] ) || ( 'planned' === $stage['status'] && 'not_available' === $stage['rollback']['status'] ) )
			&& self::role_rollback_page_order_is_safe( $operation );
	}

	/**
	 * Require page compensation to precede role rollback when a page stage exists.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	private static function role_rollback_page_order_is_safe( array $operation ): bool {
		if ( ! isset( $operation['catalogue_page'] ) ) {
			return true;
		}
		return 'rolled_back' === ( $operation['catalogue_page']['status'] ?? null ) || 'rolled_back' === ( $operation['catalogue_page']['rollback']['status'] ?? null ) || 'planned' === ( $operation['catalogue_page']['status'] ?? null );
	}

	/**
	 * Require a stable role stage before page application.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	private static function role_allows_page_apply( array $operation ): bool {
		if ( 3 !== (int) ( $operation['command_version'] ?? 0 ) ) {
			return true;
		}
		return isset( $operation['role_capability'] ) && in_array( $operation['role_capability']['status'] ?? null, array( 'verified', 'rolled_back' ), true );
	}

	/**
	 * Require role compensation before visibility rollback.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	private static function role_allows_visibility_rollback( array $operation ): bool {
		if ( ! isset( $operation['role_capability'] ) ) {
			return true;
		}
		return 'rolled_back' === ( $operation['role_capability']['status'] ?? null );
	}

	/**
	 * Check visibility transitions in operations that include a page stage.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param string              $phase Lifecycle phase being checked for the selected action.
	 * @return bool
	 */
	private static function allows_page_visibility( array $operation, string $action, string $phase ): bool {
		if ( 'rollback_visibility' !== $action || ! isset( $operation['catalogue_page'] ) || ! self::has_step_status( $operation, 'exposure_visibility', 'verified' ) ) {
			return false;
		}
		$page       = $operation['catalogue_page'];
		$page_ready = self::page_stage_is_planned_no_effect( $page )
			|| ( 'rolled_back' === $page['rollback']['status'] && in_array( $page['status'], array( 'verified', 'rolled_back' ), true ) );
		if ( 'confirm' === $phase ) {
			return $page_ready
				&& ( 'awaiting_next_step' === $operation['status'] || ( 'confirmation_issued' === $operation['status'] && 'rollback_visibility' === $operation['confirmation_action'] ) )
				&& 'available' === $operation['rollback']['status']
				&& self::role_allows_visibility_rollback( $operation );
		}
		return 'execute' === $phase
			&& 'confirmation_issued' === $operation['status']
			&& 'rollback_visibility' === $operation['confirmation_action']
			&& $page_ready
			&& 'available' === $operation['rollback']['status']
			&& self::role_allows_visibility_rollback( $operation );
	}

	/**
	 * Require the stable lifecycle that permits binding a page choice.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	public static function allows_page_prepare( array $operation ): bool {
		$version = (int) ( $operation['command_version'] ?? 0 );
		if ( 1 === $version ) {
			return 'awaiting_next_step' === $operation['status']
				&& self::has_step_status( $operation, 'exposure_visibility', 'verified' )
				&& 'available' === ( $operation['rollback']['status'] ?? null )
				&& self::has_step( $operation, 'catalogue_page_configuration' );
		}
		return 3 === $version
			&& 'awaiting_next_step' === $operation['status']
			&& ! isset( $operation['catalogue_page'] )
			&& self::has_step_status( $operation, 'exposure_visibility', 'verified' )
			&& self::has_step_status( $operation, 'role_capability_adoption', 'verified' )
			&& isset( $operation['role_capability'] )
			&& in_array( $operation['role_capability']['status'], array( 'verified', 'rolled_back' ), true )
			&& 'available' === ( $operation['rollback']['status'] ?? null )
			&& self::has_step( $operation, 'catalogue_page_configuration' );
	}

	/**
	 * Require the stable lifecycle that permits binding role preimages.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return bool
	 */
	public static function allows_role_prepare( array $operation ): bool {
		$version                  = (int) ( $operation['command_version'] ?? 0 );
		$rollback_status          = $operation['rollback']['status'] ?? null;
		$page_compensation_active = 2 === $version
			&& isset( $operation['catalogue_page'] )
			&& 'verified' === ( $operation['catalogue_page']['status'] ?? null )
			&& 'available' === ( $operation['catalogue_page']['rollback']['status'] ?? null )
			&& 'not_available' === $rollback_status;
		return in_array( $version, array( 1, 2 ), true )
			&& 'awaiting_next_step' === ( $operation['status'] ?? null )
			&& ( 'available' === $rollback_status || $page_compensation_active )
			&& self::has_step_status( $operation, 'exposure_visibility', 'verified' )
			&& self::has_step_status( $operation, 'role_capability_adoption', 'planned' )
			&& ( ! isset( $operation['catalogue_page'] ) || self::stable_catalogue_page_stage( $operation['catalogue_page'] ) );
	}

	/**
	 * Derive the only resumable visibility action, or null when ineligible.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return string|null
	 */
	public static function resume_visibility_action( array $operation ): ?string {
		$visibility_step = null;
		foreach ( $operation['steps'] as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				$visibility_step = $step;
				break;
			}
		}
		if ( null === $visibility_step ) {
			return null;
		}
		if ( 'applying' === $operation['status']
			&& in_array( $visibility_step['status'], array( 'planned', 'failed' ), true )
			&& 'not_available' === $operation['rollback']['status'] ) {
			return 'apply_visibility';
		}
		if ( 'rollback_pending' === $operation['status']
			&& 'verified' === $visibility_step['status']
			&& 'available' === $operation['rollback']['status'] ) {
			return 'rollback_visibility';
		}
		return null;
	}

	/**
	 * Derive the resumable catalogue-page action, or null when ineligible.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return string|null
	 */
	public static function resume_catalogue_page_action( array $operation ): ?string {
		if ( ! in_array( (int) ( $operation['command_version'] ?? 0 ), array( 2, 3 ), true ) || ! isset( $operation['catalogue_page'] ) ) {
			return null;
		}
		if ( 'applying' === $operation['status'] && in_array( $operation['catalogue_page']['status'], array( 'planned', 'create_pending', 'applying', 'failed' ), true ) ) {
			return 'apply_catalogue_page';
		}
		if ( 'rollback_pending' === $operation['status'] && 'verified' === $operation['catalogue_page']['status'] && 'pending' === $operation['catalogue_page']['rollback']['status'] ) {
			return 'rollback_catalogue_page';
		}
		return null;
	}

	/**
	 * Derive the resumable role action, or null when ineligible.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return string|null
	 */
	public static function resume_role_action( array $operation ): ?string {
		if ( 3 !== (int) ( $operation['command_version'] ?? 0 ) || ! isset( $operation['role_capability'] ) ) {
			return null;
		}
		if ( 'applying' === $operation['status'] && in_array( $operation['role_capability']['status'], array( 'applying', 'drifted' ), true ) ) {
			return 'apply_role_capabilities';
		}
		if ( 'rollback_pending' === $operation['status'] && in_array( $operation['role_capability']['status'], array( 'rollback_pending', 'drifted' ), true ) ) {
			return 'rollback_role_capabilities';
		}
		return null;
	}

	/**
	 * Select the visibility archive proof mode from shared eligibility facts.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string
	 */
	public static function visibility_archive_proof_mode( array $operation ): string {
		$version         = (int) ( $operation['command_version'] ?? 0 );
		$status          = $operation['status'] ?? null;
		$rollback_status = $operation['rollback']['status'] ?? null;
		$pending         = false;
		if ( 2 === $version ) {
			$pending = 'rollback_pending' === $status
				&& isset( $operation['catalogue_page'] )
				&& ( 'rolled_back' === ( $operation['catalogue_page']['rollback']['status'] ?? null )
					|| self::page_stage_is_planned_no_effect( $operation['catalogue_page'] ) );
		} elseif ( 3 === $version ) {
			$role_status   = $operation['role_capability']['status'] ?? null;
			$page_rollback = isset( $operation['catalogue_page'] ) ? ( $operation['catalogue_page']['rollback']['status'] ?? null ) : null;
			$pending       = 'rollback_pending' === $status
				&& 'rolled_back' === $role_status
				&& ( ! isset( $operation['catalogue_page'] ) || 'rolled_back' === $page_rollback || self::page_stage_is_planned_no_effect( $operation['catalogue_page'] ) )
				&& 'available' === $rollback_status;
		}
		if ( $pending ) {
			return 'rollback_resumable';
		}
		return 'rolled_back' === $rollback_status ? 'rolled_back' : 'rollback';
	}

	/**
	 * Map a visibility archive proof mode to its terminal drift reason label.
	 *
	 * @param string $mode Visibility archive proof mode.
	 * @return string
	 */
	public static function visibility_archive_drift_reason( string $mode ): string {
		return in_array( $mode, array( 'rollback_resumable', 'rollback', 'rolled_back' ), true )
			? 'rollback_drifted'
			: 'option_precondition_conflict';
	}

	/**
	 * Select the finite drift-proof mode implied by the role lifecycle.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated by this boundary.
	 * @return string|null
	 */
	public static function role_archive_mode( array $operation ): ?string {
		$status = $operation['role_capability']['status'] ?? null;
		if ( in_array( $status, array( 'planned', 'applying', 'verified', 'rollback_pending', 'rolled_back' ), true ) ) {
			return $status;
		}
		if ( 'drifted' === $status && 'applying' === ( $operation['status'] ?? null ) ) {
			return 'applying';
		}
		if ( 'drifted' === $status && 'rollback_pending' === ( $operation['status'] ?? null ) ) {
			return 'rollback_pending';
		}
		return null;
	}

	/**
	 * Select the proof matching the current finite active lifecycle.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|null
	 */
	public static function archive_visibility_action( array $operation ): ?string {
		$visibility_step = null;
		foreach ( $operation['steps'] as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				$visibility_step = $step;
				break;
			}
		}
		if ( null === $visibility_step ) {
			return null;
		}
		if ( 'rollback_pending' === $operation['status']
			|| ( 'confirmation_issued' === $operation['status'] && 'rollback_visibility' === $operation['confirmation_action'] )
			|| ( 'awaiting_next_step' === $operation['status'] && 'available' === $operation['rollback']['status'] ) ) {
			if ( 'verified' !== $visibility_step['status'] || 'available' !== $operation['rollback']['status'] ) {
				return null;
			}
			return 'rollback_visibility';
		}
		if ( 'awaiting_next_step' === $operation['status'] && 'rolled_back' === $operation['rollback']['status'] ) {
			return null;
		}
		if ( in_array( $operation['status'], array( 'previewed', 'confirmation_issued', 'applying', 'awaiting_next_step' ), true ) ) {
			return 'apply_visibility';
		}
		return null;
	}
}
