<?php
/**
 * Durable role-capability checkpoint collaborator for setup adoption.
 *
 * This collaborator owns the finite apply/rollback loop and its per-capability
 * journal checkpoints.  The service keeps command admission, locking, and
 * response projection.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Execute role-capability mutations with durable exact-checkpoint progress.
 */
final class Free_Library_Setup_Adoption_Role_Executor {
	/**
	 * Execute one role action using a durable in-flight marker before each
	 * WordPress mutation and an exact reread/checkpoint afterwards.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @return array<string,mixed>|WP_Error Updated or claimed journal state.
	 */
	public static function run( array $claimed, string $action ): array|WP_Error {
		$operation = $claimed['active'];
		$apply     = 'apply_role_capabilities' === $action;
		try {
			$assignments        = $operation['role_capability']['assignments'];
			$assignment_indexes = array_keys( $assignments );
			if ( ! $apply ) {
				$assignment_indexes = array_reverse( $assignment_indexes );
			}
			foreach ( $assignment_indexes as $assignment_index ) {
				$assignment       = $operation['role_capability']['assignments'][ $assignment_index ];
				$addition_indexes = array_keys( $assignment['additions'] );
				if ( ! $apply ) {
					$addition_indexes = array_reverse( $addition_indexes );
				}
				foreach ( $addition_indexes as $addition_index ) {
					$capability = $assignment['additions'][ $addition_index ];
					$operation  = $claimed['active'];
					$assignment = $operation['role_capability']['assignments'][ $assignment_index ];
					$progress   = $assignment['progress'];
					if ( $apply && in_array( $capability, $progress['completed'], true ) ) {
						continue;
					}
					if ( ! $apply && ( ! in_array( $capability, $progress['changed'], true ) || in_array( $capability, $progress['restored'], true ) ) ) {
						continue;
					}

					$precondition = $assignment['preconditions']['capabilities'][ $capability ];
					$current      = Free_Library_Setup_Adoption_Role_Capability::read_capability_state( $assignment['role_slug'], $capability );
					if ( is_wp_error( $current ) ) {
						return self::execution_failure( $claimed, $assignment_index, $apply );
					}
					$in_flight = $progress['in_flight'] === $capability;
					if ( $apply ) {
						if ( $in_flight && 'true' === $current ) {
							$progress['completed'][] = $capability;
							$progress['changed'][]   = $capability;
							$progress['in_flight']   = null;
							$operation['role_capability']['assignments'][ $assignment_index ]['progress'] = $progress;
							$operation['role_capability']['assignments'][ $assignment_index ]['status']   = 'applying';
							$claimed = self::persist_checkpoint( $claimed, $operation );
							if ( is_wp_error( $claimed ) ) {
								return $claimed;
							}
							continue;
						}
						if ( 'true' !== $current && $current !== $precondition ) {
							return self::execution_failure( $claimed, $assignment_index, $apply, true );
						}
						if ( 'true' === $current ) {
							return self::execution_failure( $claimed, $assignment_index, $apply, true );
						}
						if ( ! $in_flight ) {
							$progress['in_flight']                  = $capability;
							$operation['role_capability']['status'] = 'applying';
							$operation['role_capability']['assignments'][ $assignment_index ]['progress'] = $progress;
							$operation['role_capability']['assignments'][ $assignment_index ]['status']   = 'applying';
							$claimed = self::persist_checkpoint( $claimed, $operation );
							if ( is_wp_error( $claimed ) ) {
								return $claimed;
							}
						}
						$mutated = Free_Library_Setup_Adoption_Role_Capability::add_capability( $assignment['role_slug'], $capability );
						if ( is_wp_error( $mutated ) ) {
							return self::execution_failure( $claimed, $assignment_index, $apply );
						}
						$fresh = Free_Library_Setup_Adoption_Role_Capability::read_capability_state( $assignment['role_slug'], $capability );
						if ( is_wp_error( $fresh ) || 'true' !== $fresh ) {
							return self::execution_failure( $claimed, $assignment_index, $apply );
						}
						$progress['completed'][] = $capability;
						$progress['changed'][]   = $capability;
						$progress['in_flight']   = null;
					} else {
						if ( $in_flight && $precondition === $current ) {
							$progress['restored'][] = $capability;
							$progress['in_flight']  = null;
							$operation['role_capability']['assignments'][ $assignment_index ]['progress'] = $progress;
							$operation['role_capability']['assignments'][ $assignment_index ]['status']   = 'rollback_pending';
							$claimed = self::persist_checkpoint( $claimed, $operation );
							if ( is_wp_error( $claimed ) ) {
								return $claimed;
							}
							continue;
						}
						if ( 'true' !== $current ) {
							return self::execution_failure( $claimed, $assignment_index, $apply, true );
						}
						if ( ! $in_flight ) {
							$progress['in_flight']                  = $capability;
							$operation['role_capability']['status'] = 'rollback_pending';
							$operation['role_capability']['assignments'][ $assignment_index ]['progress'] = $progress;
							$operation['role_capability']['assignments'][ $assignment_index ]['status']   = 'rollback_pending';
							$claimed = self::persist_checkpoint( $claimed, $operation );
							if ( is_wp_error( $claimed ) ) {
								return $claimed;
							}
						}
						$restored = Free_Library_Setup_Adoption_Role_Capability::restore_capability( $assignment['role_slug'], $capability, $precondition );
						if ( is_wp_error( $restored ) ) {
							return self::execution_failure( $claimed, $assignment_index, $apply );
						}
						$fresh = Free_Library_Setup_Adoption_Role_Capability::read_capability_state( $assignment['role_slug'], $capability );
						if ( is_wp_error( $fresh ) || $precondition !== $fresh ) {
							return self::execution_failure( $claimed, $assignment_index, $apply );
						}
						$progress['restored'][] = $capability;
						$progress['in_flight']  = null;
					}
					$operation['role_capability']['assignments'][ $assignment_index ]['progress'] = $progress;
					$operation['role_capability']['assignments'][ $assignment_index ]['status']   = $apply ? 'applying' : 'rollback_pending';
					$claimed = self::persist_checkpoint( $claimed, $operation );
					if ( is_wp_error( $claimed ) ) {
						return $claimed;
					}
				}
				$operation = $claimed['active'];
				$operation['role_capability']['assignments'][ $assignment_index ]['status'] = $apply ? 'verified' : 'rolled_back';
				$claimed = self::persist_checkpoint( $claimed, $operation );
				if ( is_wp_error( $claimed ) ) {
					return $claimed;
				}
			}
		} catch ( Throwable $exception ) {
			return self::execution_failure( $claimed, 0, $apply );
		}

		$operation                                    = $claimed['active'];
		foreach ( $operation['role_capability']['assignments'] as &$assignment ) {
			$assignment['verification'] = array(
				'reason_codes' => array(),
				'status'       => 'verified',
			);
		}
		unset( $assignment );
		$operation['role_capability']['status']       = $apply ? 'verified' : 'rolled_back';
		$operation['role_capability']['rollback']     = array(
			'reason_codes' => array(),
			'status'       => $apply ? 'available' : 'rolled_back',
		);
		$operation['role_capability']['verification'] = array(
			'reason_codes' => array(),
			'status'       => 'verified',
		);
		$operation['verification']                    = array(
			'reason_codes' => array(),
			'status'       => 'verified',
		);
		Free_Library_Setup_Adoption_Lifecycle::set_step_status( $operation, 'role_capability_adoption', 'verified' );
		$operation['status'] = 'awaiting_next_step';
		return Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
	}

	/**
	 * Persist role progress through the exact claimed journal and operation revisions.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function persist_checkpoint( array $claimed, array $operation ): array|WP_Error {
		return Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $claimed['active']['operation_revision'], $operation );
	}

	/**
	 * Attempt to checkpoint role failure and retain the last claimed state on uncertainty.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param int                 $assignment_index Index of the role assignment whose execution failed.
	 * @param bool                $apply Whether this execution applies additions rather than compensating them.
	 * @param bool                $drift Whether observed state drift caused this failure.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function execution_failure( array $claimed, int $assignment_index, bool $apply, bool $drift = false ): array|WP_Error {
		$operation                                    = $claimed['active'];
		$operation['verification']                    = array(
			'reason_codes' => array( $drift ? 'state_drifted' : 'verification_failed' ),
			'status'       => $drift ? 'drifted' : 'failed',
		);
		$operation['role_capability']['verification'] = $operation['verification'];
		$operation['role_capability']['status']       = $drift ? 'drifted' : ( $apply ? 'applying' : 'rollback_pending' );
		if ( isset( $operation['role_capability']['assignments'][ $assignment_index ] ) ) {
			$operation['role_capability']['assignments'][ $assignment_index ]['status']       = $drift ? 'drifted' : ( $apply ? 'applying' : 'rollback_pending' );
			$operation['role_capability']['assignments'][ $assignment_index ]['verification'] = $operation['verification'];
		}
		if ( $drift ) {
			Free_Library_Setup_Adoption_Lifecycle::set_step_status( $operation, 'role_capability_adoption', 'failed' );
		}
		$updated = Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
		// Surface an unpersisted failure checkpoint; returning the stale claim
		// would misstate the operation's verification.
		return is_wp_error( $updated ) ? $updated : $updated;
	}
}
