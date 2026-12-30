<?php
/**
 * Staged command boundary for the journaled installation-adoption saga.
 *
 * The service derives a redacted declarative plan from protected setup state
 * and pure preset/exposure contracts.  Visibility remains command-version-one
 * compatible; catalogue-page and role preparation are additive stages.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-setup-adoption-lifecycle.php';
require_once __DIR__ . '/class-free-library-setup-adoption-role-executor.php';

/**
 * Command owner for revision-bound adoption stages and their journal checkpoints.
 */
final class Free_Library_Setup_Adoption_Service {
	const COMMAND_VERSION                    = 1;
	const COMMAND_PREVIEW                    = 'installation_adoption.preview';
	const COMMAND_ARCHIVE_DRIFTED            = 'installation_adoption.archive_drifted';
	const COMMAND_ABANDON                    = 'installation_adoption.abandon';
	const COMMAND_FINALIZE                   = 'installation_adoption.finalize';
	const COMMAND_RESUME_VISIBILITY          = 'installation_adoption.resume_visibility';
	const COMMAND_PREPARE_CATALOGUE_PAGE     = 'installation_adoption.prepare_catalogue_page';
	const COMMAND_RESUME_CATALOGUE_PAGE      = 'installation_adoption.resume_catalogue_page';
	const COMMAND_PREPARE_ROLE_CAPABILITIES  = 'installation_adoption.prepare_role_capabilities';
	const COMMAND_APPLY_ROLE_CAPABILITIES    = 'installation_adoption.apply_role_capabilities';
	const COMMAND_ROLLBACK_ROLE_CAPABILITIES = 'installation_adoption.rollback_role_capabilities';
	const COMMAND_RESUME_ROLE_CAPABILITIES   = 'installation_adoption.resume_role_capabilities';

	/**
	 * Request-local guard against reentrant execution.
	 *
	 * @var array<string,bool>
	 */
	private static $held_operation_locks = array();

	/**
	 * Create or return an idempotent adoption preview.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function preview( $command ) {
		$validated = self::validate_command( $command );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return self::unavailable();
		}
		if ( $validated['expected_setup_revision'] !== $state['revision'] ) {
			return self::error( 'free_library_setup_adoption_setup_revision_conflict', __( 'The setup state changed. Reload it and try again.', 'free-library' ), 409 );
		}

		$exposure = Free_Library_Exposure_Preview::preview(
			array(
				'preset_id'        => $validated['preset_id'],
				'exposure_choices' => $validated['exposure_choices'],
			)
		);
		if ( empty( $exposure['preview_ready'] ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}

		$visibility = self::read_visibility_preconditions();
		if ( is_wp_error( $visibility ) ) {
			return $visibility;
		}
		// A library for one person needs no comments. Operations recorded before this carry no optional keys.
		$exposure_target = $exposure['exposure_target'];
		if ( 'personal_vault' === $validated['preset_id'] ) {
			$comments = Free_Library_Setup_Adoption_Visibility::read_states( array( 'comments' => true ) );
			if ( is_wp_error( $comments ) ) {
				return $comments;
			}
			$visibility['comments']      = $comments['comments'];
			$exposure_target['comments'] = 'off';
		}
		// A library for people the owner lets in needs a way to let them in.
		if ( in_array( $validated['preset_id'], array( 'private_circle', 'family_library' ), true ) && class_exists( 'Free_Library_Invitations', false ) && Free_Library_Invitations::available() ) {
			$invitations = Free_Library_Setup_Adoption_Visibility::read_states( array( 'invitations' => true ) );
			if ( is_wp_error( $invitations ) ) {
				return $invitations;
			}
			$visibility['invitations']      = $invitations['invitations'];
			$exposure_target['invitations'] = '1';
		}
		// In a family people keep books of their own beside the shared shelves.
		if ( 'family_library' === $validated['preset_id'] ) {
			$own_works = Free_Library_Setup_Adoption_Visibility::read_states( array( 'own_works' => true ) );
			if ( is_wp_error( $own_works ) ) {
				return $own_works;
			}
			$visibility['own_works']      = $own_works['own_works'];
			$exposure_target['own_works'] = 'on';
		}

		$actor_user_id = self::actor_user_id();
		if ( is_wp_error( $actor_user_id ) ) {
			return $actor_user_id;
		}

		$setup_precondition = array(
			'compatibility_profile' => $state['installation']['compatibility_profile'],
			'identity_kind'         => $state['installation']['identity']['kind'],
			'revision'              => $state['revision'],
			'setup_status'          => $state['installation']['setup_status'],
		);
		$preconditions      = array(
			'setup'      => $setup_precondition,
			'visibility' => $visibility,
		);
		$plan               = Free_Library_Setup_Adoption_Plan_Contract::build( $preconditions, $validated['preset_id'], $exposure_target );
		if ( is_wp_error( $plan ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		$now          = gmdate( 'Y-m-d\TH:i:s\Z' );
		$operation_id = self::operation_id();
		if ( is_wp_error( $operation_id ) ) {
			return $operation_id;
		}

		$operation = array(
			'actor_user_id'           => $actor_user_id,
			'apply_ready'             => false,
			'before_fingerprint'      => $plan['before_fingerprint'],
			'command_version'         => self::COMMAND_VERSION,
			'confirmation_action'     => null,
			'confirmation_bindings'   => null,
			'confirmation_expires_at' => null,
			'confirmation_token_hash' => null,
			'created_at'              => $now,
			'expected_setup_revision' => $validated['expected_setup_revision'],
			'operation_id'            => $operation_id,
			'operation_revision'      => 0,
			'preconditions'           => $preconditions,
			'plan_fingerprint'        => $plan['plan_fingerprint'],
			'preset_id'               => $validated['preset_id'],
			'reason_codes'            => $plan['reason_codes'],
			'rollback'                => array(
				'reason_codes' => array(),
				'status'       => 'not_available',
			),
			'schema_version'          => Free_Library_Setup_Adoption_Journal::SCHEMA_VERSION,
			'status'                  => 'previewed',
			'steps'                   => $plan['steps'],
			'target'                  => $plan['target'],
			'target_fingerprint'      => $plan['target_fingerprint'],
			'updated_at'              => $now,
			'verification'            => array(
				'reason_codes' => array(),
				'status'       => 'not_started',
			),
		);

		// The journal assigns the operation revision so an exact retry can
		// return the already committed active operation without writing.
		$journal = Free_Library_Setup_Adoption_Journal::create_active( $operation );
		if ( is_wp_error( $journal ) ) {
			return $journal;
		}
		if ( null === $journal['active'] ) {
			return self::unavailable();
		}

		return self::operation_response( $journal['revision'], $journal['active'] );
	}

	/**
	 * Read only the redacted journal status.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function status() {
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$journal = Free_Library_Setup_Adoption_Journal::read();
		if ( is_wp_error( $journal ) ) {
			return self::unavailable();
		}

		$summaries = array();
		foreach ( $journal['summaries'] as $summary ) {
			$summaries[] = self::summary_response( $summary );
		}

		return array(
			'command_version'    => null === $journal['active'] ? self::COMMAND_VERSION : (int) $journal['active']['command_version'],
			'journal_revision'   => $journal['revision'],
			'schema_version'     => Free_Library_Setup_Adoption_Journal::SCHEMA_VERSION,
			'active_operation'   => null === $journal['active'] ? null : self::operation_response( $journal['revision'], $journal['active'] ),
			'terminal_summaries' => $summaries,
		);
	}

	/**
	 * Bind one exact page choice to an eligible completed-visibility v1
	 * operation. Preparation is the only command that accepts page intent.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function prepare_catalogue_page( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_PREPARE_CATALOGUE_PAGE, array( 'page_choice' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::page_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated, $actor ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( is_wp_error( Free_Library_Setup_Adoption_Page::validate_choice( $validated['page_choice'] ) ) || ! Free_Library_Setup_Adoption_Lifecycle::allows_page_prepare( $operation ) ) {
					return self::lifecycle_conflict();
				}
				if ( $actor !== (int) $operation['actor_user_id'] ) {
					return self::page_forbidden();
				}
				$setup = self::prove_setup_preconditions( $operation );
				if ( is_wp_error( $setup ) ) {
					return $setup;
				}
				$visibility = Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
				if ( is_wp_error( $visibility ) ) {
					return 'free_library_setup_adoption_unavailable' === $visibility->get_error_code()
						? self::unavailable()
						: self::error( 'free_library_setup_adoption_option_precondition_conflict', __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
				}
				$stage = Free_Library_Setup_Adoption_Page::prepare( $validated['page_choice'], $operation['operation_id'], $actor );
				if ( is_wp_error( $stage ) ) {
					return $stage;
				}
				$next = Free_Library_Setup_Adoption_Plan_Contract::add_catalogue_page( $operation, $stage );
				if ( is_wp_error( $next ) ) {
					return self::lifecycle_conflict();
				}
				$next['updated_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
				$updated            = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $next );
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
				return self::operation_response( $updated['revision'], $updated['active'] );
			}
		);
	}

	/**
	 * Prepare the separately confirmed role-capability stage.  This boundary
	 * only captures server-observed role preimages and never mutates roles or
	 * capabilities.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function prepare_role_capabilities( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_PREPARE_ROLE_CAPABILITIES, array( 'role_assignments' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::role_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated, $actor ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( $actor !== (int) $operation['actor_user_id'] ) {
					return self::role_forbidden();
				}
				if ( ! Free_Library_Setup_Adoption_Lifecycle::allows_role_prepare( $operation ) ) {
					return self::lifecycle_conflict();
				}
				$preflight = self::prove_role_stage_preconditions( $operation );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				$stage = Free_Library_Setup_Adoption_Role_Capability::prepare( $operation['preset_id'], $validated['role_assignments'] );
				if ( is_wp_error( $stage ) ) {
					return $stage;
				}
				$next = Free_Library_Setup_Adoption_Plan_Contract::add_role_capabilities( $operation, $stage );
				if ( is_wp_error( $next ) ) {
					return self::lifecycle_conflict();
				}
				$next['updated_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
				$updated            = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $next );
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
				return self::operation_response( $updated['revision'], $updated['active'] );
			}
		);
	}

	/**
	 * Return role candidates for a selected preset other than the host-managed
	 * one without reading or writing setup state.
	 *
	 * @param mixed $preset_id Caller-selected preset requiring candidate-list admission.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function role_candidates( $preset_id ) {
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		return Free_Library_Setup_Adoption_Role_Capability::candidates( $preset_id );
	}

	/**
	 * Archive an active operation only after the server proves one finite
	 * drift condition.  This command accepts no confirmation token and never
	 * writes setup or visibility options.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function archive_drifted( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_ARCHIVE_DRIFTED, array() );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated ) {
				// All mutable evidence is read only after acquiring the same
				// operation lock used by initial and resumed executors.
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}

				$reason = self::prove_archive_drift( $operation );
				if ( is_wp_error( $reason ) ) {
					return $reason;
				}

				$archived = Free_Library_Setup_Adoption_Journal::archive_drifted(
					$validated['expected_journal_revision'],
					$validated['expected_operation_revision'],
					$validated['operation_id'],
					$validated['plan_fingerprint'],
					$reason
				);
				if ( is_wp_error( $archived ) ) {
					return $archived;
				}
				if ( null !== $archived['active'] || empty( $archived['summaries'] ) ) {
					return self::unavailable();
				}
				$summary = $archived['summaries'][ count( $archived['summaries'] ) - 1 ];
				if ( $summary['operation_id'] !== $operation['operation_id'] || 'drifted' !== $summary['status'] ) {
					return self::unavailable();
				}

				$response                     = self::summary_response( $summary );
				$response['active_operation'] = null;
				$response['command_version']  = self::COMMAND_VERSION;
				$response['journal_revision'] = $archived['revision'];
				$response['schema_version']   = Free_Library_Setup_Adoption_Journal::SCHEMA_VERSION;
				return $response;
			}
		);
	}

	/**
	 * Abandon one previewed or planned operation that has no applied stage.
	 *
	 * This is deliberately narrower than a generic cancel: an operation that
	 * has mutated any external state keeps its rollback and recovery paths.
	 * Only the private journal changes; the route returns the terminal summary.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function abandon( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_ABANDON, array() );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( ! self::abandon_eligible( $operation ) ) {
					return self::lifecycle_conflict();
				}

				$abandoned = Free_Library_Setup_Adoption_Journal::abandon(
					$validated['expected_journal_revision'],
					$validated['expected_operation_revision'],
					$validated['operation_id'],
					$validated['plan_fingerprint']
				);
				if ( is_wp_error( $abandoned ) ) {
					return $abandoned;
				}
				if ( null !== $abandoned['active'] || empty( $abandoned['summaries'] ) ) {
					return self::unavailable();
				}
				$summary = $abandoned['summaries'][ count( $abandoned['summaries'] ) - 1 ];
				if ( $summary['operation_id'] !== $operation['operation_id'] || 'abandoned' !== $summary['status'] ) {
					return self::unavailable();
				}

				$response                     = self::summary_response( $summary );
				$response['active_operation'] = null;
				$response['command_version']  = self::COMMAND_VERSION;
				$response['journal_revision'] = $abandoned['revision'];
				$response['schema_version']   = Free_Library_Setup_Adoption_Journal::SCHEMA_VERSION;
				return $response;
			}
		);
	}

	/**
	 * Require a previewed or planned operation with no applied external stage.
	 *
	 * A confirmation may already be issued; that still has no external effect.
	 * Any verified, applying, pending or drifted stage keeps its recovery path.
	 *
	 * @param array<string,mixed> $operation Active operation.
	 * @return bool
	 */
	private static function abandon_eligible( array $operation ): bool {
		if ( ! in_array( $operation['status'] ?? null, array( 'previewed', 'confirmation_issued' ), true ) ) {
			return false;
		}
		if ( 'not_available' !== ( $operation['rollback']['status'] ?? null ) ) {
			return false;
		}
		foreach ( $operation['steps'] as $step ) {
			if ( 'planned' !== ( $step['status'] ?? null ) ) {
				return false;
			}
		}
		if ( isset( $operation['catalogue_page'] ) && ! Free_Library_Setup_Adoption_Lifecycle::page_stage_is_planned_no_effect( $operation['catalogue_page'] ) ) {
			return false;
		}
		if ( isset( $operation['role_capability'] ) && 'planned' !== ( $operation['role_capability']['status'] ?? null ) ) {
			return false;
		}
		return true;
	}


	/**
	 * Explicitly close one stable, server-proved adoption operation.  This
	 * command changes only the private journal; it never executes or
	 * compensates an external stage.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function finalize( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_FINALIZE, array() );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}

				$outcome = self::prove_finalization( $operation );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}

				$finalized = Free_Library_Setup_Adoption_Journal::finalize(
					$validated['expected_journal_revision'],
					$validated['expected_operation_revision'],
					$validated['operation_id'],
					$validated['plan_fingerprint'],
					$outcome
				);
				if ( is_wp_error( $finalized ) ) {
					return $finalized;
				}
				if ( null !== $finalized['active'] || empty( $finalized['summaries'] ) ) {
					return self::unavailable();
				}
				$summary = $finalized['summaries'][ count( $finalized['summaries'] ) - 1 ];
				if ( $summary['operation_id'] !== $operation['operation_id'] || $summary['status'] !== $outcome ) {
					return self::unavailable();
				}

				$response                     = self::summary_response( $summary );
				$response['active_operation'] = null;
				$response['command_version']  = self::COMMAND_VERSION;
				$response['journal_revision'] = $finalized['revision'];
				$response['schema_version']   = Free_Library_Setup_Adoption_Journal::SCHEMA_VERSION;
				return $response;
			}
		);
	}

	/**
	 * Resume a visibility executor after its durable applying or
	 * rollback_pending checkpoint.  The complete post-lock reread, claim,
	 * executor, and finalization sequence is serialized per operation; the
	 * claimed journal revision remains the durable process-death checkpoint.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resume_visibility( $command ) {
		$validated = self::validate_stage_command( $command, self::COMMAND_RESUME_VISIBILITY, array() );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				$action = self::resume_visibility_action( $operation );
				if ( is_wp_error( $action ) ) {
					return $action;
				}
				$preflight = self::prove_resume_preconditions( $operation, $action );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}

				$claimed = Free_Library_Setup_Adoption_Journal::claim_pending(
					$journal['revision'],
					$operation['operation_revision'],
					$operation
				);
				if ( is_wp_error( $claimed ) ) {
					return $claimed;
				}
				if ( null === $claimed['active'] || $claimed['active']['operation_id'] !== $operation['operation_id'] ) {
					return self::unavailable();
				}

				return self::run_claimed_visibility( $claimed, $action, 'rollback_visibility' === $action );
			}
		);
	}

	/**
	 * Resume only the catalogue-page action implied by its persisted lifecycle.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resume_catalogue_page( $command ): array|WP_Error {
		$validated = self::validate_stage_command( $command, self::COMMAND_RESUME_CATALOGUE_PAGE, array() );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::page_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated, $actor ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( ! in_array( (int) $operation['command_version'], array( 2, 3 ), true ) || $actor !== (int) $operation['actor_user_id'] ) {
					return self::page_forbidden();
				}
				$action = self::resume_catalogue_page_action( $operation );
				if ( is_wp_error( $action ) ) {
					return $action;
				}
				$preflight = self::prove_catalogue_page_stage_preconditions( $operation, $action, true );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				$claimed = Free_Library_Setup_Adoption_Journal::claim_pending( $journal['revision'], $operation['operation_revision'], $operation );
				if ( is_wp_error( $claimed ) || null === $claimed['active'] ) {
					return is_wp_error( $claimed ) ? $claimed : self::unavailable();
				}
				return self::run_claimed_catalogue_page( $claimed, $action, false );
			}
		);
	}

	/**
	 * Issue one short-lived, action-specific confirmation token.  The
	 * plaintext token is returned only from this call; the journal receives
	 * its hash and immutable bindings through the journal CAS boundary.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function confirm( $command ) {
		$validated = self::validate_stage_command( $command, 'installation_adoption.confirm', array( 'action' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		$journal = Free_Library_Setup_Adoption_Journal::read();
		if ( is_wp_error( $journal ) ) {
			return self::unavailable();
		}
		$operation = self::matching_active_operation( $journal, $validated );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		if ( in_array( $validated['action'], array( 'apply_catalogue_page', 'rollback_catalogue_page' ), true ) ) {
			$actor = self::page_actor();
			if ( is_wp_error( $actor ) || ! in_array( (int) $operation['command_version'], array( 2, 3 ), true ) || $actor !== (int) $operation['actor_user_id'] ) {
				return self::page_forbidden();
			}
		}
		if ( in_array( $validated['action'], array( 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
			$actor = self::role_actor();
			if ( is_wp_error( $actor ) || 3 !== (int) $operation['command_version'] || $actor !== (int) $operation['actor_user_id'] ) {
				return self::role_forbidden();
			}
		}
		if ( ! Free_Library_Setup_Adoption_Lifecycle::allows( $operation, $validated['action'], 'confirm' ) ) {
			return self::lifecycle_conflict();
		}
		$preflight = self::prove_stage_preconditions( $operation, $validated['action'] );
		if ( is_wp_error( $preflight ) ) {
			return $preflight;
		}
		if ( ! function_exists( 'random_bytes' ) ) {
			return self::unavailable();
		}
		try {
			$token = bin2hex( random_bytes( 32 ) );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		$expires_at                           = gmdate( 'Y-m-d\TH:i:s\Z', time() + 600 );
		$operation['confirmation_action']     = $validated['action'];
		$operation['confirmation_expires_at'] = $expires_at;
		$operation['confirmation_token_hash'] = hash( 'sha256', $token );
		$operation['confirmation_bindings']   = array(
			'expected_setup_revision' => $operation['expected_setup_revision'],
			'journal_revision'        => $journal['revision'] + 1,
			'operation_id'            => $operation['operation_id'],
			'operation_revision'      => $operation['operation_revision'] + 1,
			'plan_fingerprint'        => $operation['plan_fingerprint'],
		);
		$operation['apply_ready']             = true;
		$operation['status']                  = 'confirmation_issued';
		$updated                              = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $operation );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return self::operation_response( $updated['revision'], $updated['active'], $token );
	}

	/**
	 * Execute the visibility stage from the journal's private target.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function apply_visibility( $command ) {
		return self::execute_visibility_stage( $command, 'apply_visibility' );
	}

	/**
	 * Restore the visibility preimages when the current values remain safe.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function rollback_visibility( $command ) {
		return self::execute_visibility_stage( $command, 'rollback_visibility' );
	}

	/**
	 * Execute the separately confirmed catalogue-page action.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function apply_catalogue_page( $command ): array|WP_Error {
		return self::execute_catalogue_page_stage( $command, 'apply_catalogue_page' );
	}

	/**
	 * Execute the confirmed catalogue-page compensation action.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function rollback_catalogue_page( $command ): array|WP_Error {
		return self::execute_catalogue_page_stage( $command, 'rollback_catalogue_page' );
	}

	/**
	 * Execute the separately confirmed role-capability additions.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function apply_role_capabilities( $command ): array|WP_Error {
		return self::execute_role_stage( $command, 'apply_role_capabilities' );
	}

	/**
	 * Execute the confirmed role-capability compensation action.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function rollback_role_capabilities( $command ): array|WP_Error {
		return self::execute_role_stage( $command, 'rollback_role_capabilities' );
	}

	/**
	 * Resume the role action selected by the persisted in-flight stage.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resume_role_capabilities( $command ): array|WP_Error {
		$validated = self::validate_stage_command( $command, self::COMMAND_RESUME_ROLE_CAPABILITIES, array() );
		if ( is_wp_error( $validated ) || self::multisite_unsupported() ) {
			return is_wp_error( $validated ) ? $validated : self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::role_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated, $actor ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( 3 !== (int) $operation['command_version'] || $actor !== (int) $operation['actor_user_id'] ) {
					return self::role_forbidden();
				}
				$action = self::resume_role_action( $operation );
				if ( is_wp_error( $action ) ) {
					return $action;
				}
				$preflight = self::prove_role_execution_preconditions( $operation, $action );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				$claimed = Free_Library_Setup_Adoption_Journal::claim_pending( $journal['revision'], $operation['operation_revision'], $operation );
				if ( is_wp_error( $claimed ) || null === $claimed['active'] ) {
					return is_wp_error( $claimed ) ? $claimed : self::unavailable();
				}
				return self::run_claimed_role( $claimed, $action );
			}
		);
	}

	/**
	 * Validate and claim the selected role action before invoking its executor.
	 *
	 * @param mixed  $command Caller-supplied command requiring admission before execution.
	 * @param string $action Stage action selected or checked by this boundary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function execute_role_stage( $command, string $action ): array|WP_Error {
		$validated = self::validate_stage_command( $command, 'installation_adoption.' . $action, array( 'confirmation_token' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::role_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $validated, $actor, $action ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( 3 !== (int) $operation['command_version'] || $actor !== (int) $operation['actor_user_id'] ) {
					return self::role_forbidden();
				}
				if ( ! Free_Library_Setup_Adoption_Lifecycle::allows( $operation, $action, 'execute' ) ) {
					return self::lifecycle_conflict();
				}
				if ( ! self::valid_confirmation( $operation, $validated, $action, $journal['revision'] ) ) {
					return self::error( 'free_library_setup_adoption_confirmation_invalid', __( 'The setup adoption confirmation is invalid or expired.', 'free-library' ), 409 );
				}
				$preflight = self::prove_stage_preconditions( $operation, $action );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				$operation['confirmation_action']             = null;
				$operation['confirmation_expires_at']         = null;
				$operation['confirmation_token_hash']         = null;
				$operation['confirmation_bindings']           = null;
				$operation['apply_ready']                     = false;
				$operation['status']                          = 'apply_role_capabilities' === $action ? 'applying' : 'rollback_pending';
				$operation['role_capability']['status']       = 'apply_role_capabilities' === $action ? 'applying' : 'rollback_pending';
				$operation['role_capability']['verification'] = array(
					'reason_codes' => array(),
					'status'       => 'not_started',
				);
				if ( 'rollback_role_capabilities' === $action ) {
					$operation['role_capability']['rollback'] = array(
						'reason_codes' => array(),
						'status'       => 'pending',
					);
					foreach ( $operation['role_capability']['assignments'] as &$assignment ) {
						$assignment['status']   = 'rollback_pending';
						$assignment['rollback'] = array(
							'reason_codes' => array(),
							'status'       => 'pending',
						);
					}
					unset( $assignment );
				}
				$consumed = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $operation );
				if ( is_wp_error( $consumed ) ) {
					return $consumed;
				}
				return self::run_claimed_role( $consumed, $action );
			}
		);
	}

	/**
	 * Validate and claim the selected visibility action before invoking its executor.
	 *
	 * @param mixed  $command Caller-supplied command requiring admission before execution.
	 * @param string $action Stage action selected or checked by this boundary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function execute_visibility_stage( $command, string $action ) {
		$validated = self::validate_stage_command( $command, 'installation_adoption.' . $action, array( 'confirmation_token' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}

		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $action, $validated ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( ! Free_Library_Setup_Adoption_Lifecycle::allows( $operation, $action, 'execute' ) ) {
					return self::lifecycle_conflict();
				}
				if ( ! self::valid_confirmation( $operation, $validated, $action, $journal['revision'] ) ) {
					return self::error( 'free_library_setup_adoption_confirmation_invalid', __( 'The setup adoption confirmation is invalid or expired.', 'free-library' ), 409 );
				}
				$preflight = self::prove_stage_preconditions( $operation, $action );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}

				// Consume before invoking the executor.  The operation lock
				// remains held until finalization; if this request dies, the
				// durable pending checkpoint becomes explicitly resumable.
				$operation['confirmation_action']     = null;
				$operation['confirmation_expires_at'] = null;
				$operation['confirmation_token_hash'] = null;
				$operation['confirmation_bindings']   = null;
				$operation['apply_ready']             = false;
				$operation['status']                  = 'apply_visibility' === $action ? 'applying' : 'rollback_pending';
				$consumed                             = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $operation );
				if ( is_wp_error( $consumed ) ) {
					return $consumed;
				}

				return self::run_claimed_visibility( $consumed, $action, false );
			}
		);
	}

	/**
	 * Validate and claim the selected page action before invoking its executor.
	 *
	 * @param mixed  $command Caller-supplied command requiring admission before execution.
	 * @param string $action Stage action selected or checked by this boundary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function execute_catalogue_page_stage( $command, string $action ): array|WP_Error {
		$validated = self::validate_stage_command( $command, 'installation_adoption.' . $action, array( 'confirmation_token' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( self::multisite_unsupported() ) {
			return self::error( 'free_library_setup_adoption_multisite_unsupported', __( 'Setup adoption is not available on multisite.', 'free-library' ), 409 );
		}
		$actor = self::page_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		return self::with_operation_lock(
			$validated['operation_id'],
			static function () use ( $action, $validated, $actor ) {
				$journal = Free_Library_Setup_Adoption_Journal::read();
				if ( is_wp_error( $journal ) ) {
					return self::unavailable();
				}
				$operation = self::matching_active_operation( $journal, $validated );
				if ( is_wp_error( $operation ) ) {
					return $operation;
				}
				if ( $actor !== (int) $operation['actor_user_id'] ) {
					return self::page_forbidden();
				}
				if ( ! in_array( (int) $operation['command_version'], array( 2, 3 ), true ) || ! Free_Library_Setup_Adoption_Lifecycle::allows( $operation, $action, 'execute' ) ) {
					return self::lifecycle_conflict();
				}
				if ( ! self::valid_confirmation( $operation, $validated, $action, $journal['revision'] ) ) {
					return self::error( 'free_library_setup_adoption_confirmation_invalid', __( 'The setup adoption confirmation is invalid or expired.', 'free-library' ), 409 );
				}
				$preflight = self::prove_stage_preconditions( $operation, $action );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				if ( 'apply_catalogue_page' === $action && 'create_new' === $operation['catalogue_page']['choice']['kind'] ) {
					if ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'publish_pages' ) ) {
						return self::page_forbidden();
					}
				}
				$operation['confirmation_action']     = null;
				$operation['confirmation_expires_at'] = null;
				$operation['confirmation_token_hash'] = null;
				$operation['confirmation_bindings']   = null;
				$operation['apply_ready']             = false;
				// Only the first planned create may call wp_insert_post.  A
				// retry after an ambiguous/failed create must recover the
				// unique provenance marker or fail closed; it must never
				// manufacture a replacement page.
				$allow_initial_create = 'apply_catalogue_page' === $action
					&& 'create_new' === $operation['catalogue_page']['choice']['kind']
					&& 'planned' === $operation['catalogue_page']['status'];
				if ( 'apply_catalogue_page' === $action ) {
					$operation['status']                   = 'applying';
					$operation['catalogue_page']['status'] = 'create_new' === $operation['catalogue_page']['choice']['kind'] ? 'create_pending' : 'applying';
				} else {
					$operation['status']                               = 'rollback_pending';
					$operation['catalogue_page']['rollback']['status'] = 'pending';
				}
				$consumed = Free_Library_Setup_Adoption_Journal::update_active( $journal['revision'], $operation['operation_revision'], $operation );
				if ( is_wp_error( $consumed ) ) {
					return $consumed;
				}
				return self::run_claimed_catalogue_page( $consumed, $action, $allow_initial_create );
			}
		);
	}

	/**
	 * Derive the only resumable action from the persisted lifecycle.  Resume
	 * intentionally does not accept an action from the caller.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function resume_visibility_action( array $operation ) {
		$action = Free_Library_Setup_Adoption_Lifecycle::resume_visibility_action( $operation );
		return null === $action ? self::lifecycle_conflict() : $action;
	}

	/**
	 * Derive the resumable page action from persisted lifecycle facts.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function resume_catalogue_page_action( array $operation ): string|WP_Error {
		$action = Free_Library_Setup_Adoption_Lifecycle::resume_catalogue_page_action( $operation );
		return null === $action ? self::lifecycle_conflict() : $action;
	}

	/**
	 * Prove setup and resumable visibility preconditions before claiming.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_resume_preconditions( array $operation, string $action ): bool|WP_Error {
		$setup = self::prove_setup_preconditions( $operation );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}
		if ( in_array( (int) ( $operation['command_version'] ?? 1 ), array( 2, 3 ), true ) && isset( $operation['catalogue_page'] ) ) {
			$page = Free_Library_Setup_Adoption_Page::prove_resumable( $operation['catalogue_page'] );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$visibility = 'rollback_visibility' === $action
				? Free_Library_Setup_Adoption_Visibility::prove_rollback_resumable( $operation )
				: Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation );
			if ( is_wp_error( $visibility ) ) {
				$code = 'rollback_visibility' === $action
					? 'free_library_setup_adoption_rollback_drifted'
					: 'free_library_setup_adoption_option_precondition_conflict';
				return self::error( $code, __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
			}
			return true;
		}
		$visibility = 'rollback_visibility' === $action
			? Free_Library_Setup_Adoption_Visibility::prove_rollback_resumable( $operation )
			: Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation );
		if ( is_wp_error( $visibility ) ) {
			if ( 'free_library_setup_adoption_unavailable' === $visibility->get_error_code() ) {
				return self::unavailable();
			}
			$code = 'rollback_visibility' === $action
				? 'free_library_setup_adoption_rollback_drifted'
				: 'free_library_setup_adoption_option_precondition_conflict';
			return self::error( $code, __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
		}
		return true;
	}

	/**
	 * Reprove the protected setup facts recorded by this operation.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_setup_preconditions( array $operation ): bool|WP_Error {
		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return self::unavailable();
		}
		$setup = $operation['preconditions']['setup'];
		if ( $state['revision'] !== $operation['expected_setup_revision'] || $state['installation']['compatibility_profile'] !== $setup['compatibility_profile'] || $state['installation']['identity']['kind'] !== $setup['identity_kind'] || $state['installation']['setup_status'] !== $setup['setup_status'] ) {
			return self::error( 'free_library_setup_adoption_state_drifted', __( 'The setup state changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
		}
		return true;
	}

	/**
	 * Run an executor only after its durable claim and persist the same finite
	 * verification/finalization shape used by the initial command.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param bool                $resumable_rollback Whether rollback may use the resumable executor path.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function run_claimed_visibility( array $claimed, string $action, bool $resumable_rollback ) {
		try {
			if ( 'apply_visibility' === $action ) {
				$result = Free_Library_Setup_Adoption_Visibility::apply( $claimed['active'] );
			} elseif ( $resumable_rollback ) {
				$result = Free_Library_Setup_Adoption_Visibility::resume_rollback( $claimed['active'] );
			} else {
				$result = Free_Library_Setup_Adoption_Visibility::rollback( $claimed['active'] );
			}
		} catch ( Throwable $exception ) {
			$result = self::error( 'free_library_setup_adoption_verification_failed', __( 'The setup adoption stage could not be verified.', 'free-library' ), 500 );
		}

		$operation = $claimed['active'];
		if ( is_wp_error( $result ) ) {
			$operation['verification'] = array(
				'reason_codes' => array( 'verification_failed' ),
				'status'       => 'failed',
			);
			if ( 'apply_visibility' === $action ) {
				foreach ( $operation['steps'] as &$step ) {
					if ( 'exposure_visibility' === $step['step_id'] ) {
						$step['status'] = 'failed';
					}
				}
				unset( $step );
			} else {
				$operation['rollback'] = array(
					'reason_codes' => array( 'verification_failed' ),
					'status'       => 'available',
				);
			}
			$updated = Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
			return is_wp_error( $updated ) ? $updated : self::operation_response( $updated['revision'], $updated['active'] );
		}

		$operation['verification'] = array(
			'reason_codes' => $result['reason_codes'],
			'status'       => 'verified' === $result['status'] ? 'verified' : $result['status'],
		);
		if ( 'apply_visibility' === $action ) {
			foreach ( $operation['steps'] as &$step ) {
				if ( 'exposure_visibility' === $step['step_id'] ) {
					// A drifted executor result still represents an incomplete
					// apply lifecycle.  Its verification field retains the
					// finite drift classification while the step remains in a
					// resumable status accepted by the journal contract.
					$step['status'] = 'verified' === $result['status'] ? 'verified' : 'failed';
				}
			}
			unset( $step );
			$operation['rollback'] = array(
				'reason_codes' => array(),
				'status'       => 'verified' === $result['status'] ? 'available' : 'not_available',
			);
		} else {
			// A failed/drifted rollback attempt leaves the verified apply and
			// its safe rollback opportunity available for a later retry.
			$operation['rollback'] = array(
				'reason_codes' => $result['reason_codes'],
				'status'       => 'verified' === $result['status'] ? 'rolled_back' : 'available',
			);
		}
		if ( 'verified' === $result['status'] ) {
			$operation['status'] = 'awaiting_next_step';
		}
		$updated = Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		return self::operation_response( $updated['revision'], $updated['active'] );
	}

	/**
	 * Run the claimed page action and persist its observed execution outcome.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param bool                $allow_initial_create Whether the claimed page action may perform its initial creation attempt.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function run_claimed_catalogue_page( array $claimed, string $action, bool $allow_initial_create = false ): array|WP_Error {
		$operation = $claimed['active'];
		try {
			$result = 'apply_catalogue_page' === $action
				? Free_Library_Setup_Adoption_Page::apply( $operation['catalogue_page'], (int) $operation['actor_user_id'], $allow_initial_create )
				: Free_Library_Setup_Adoption_Page::rollback( $operation['catalogue_page'], (int) $operation['actor_user_id'] );
		} catch ( Throwable $exception ) {
			$result = self::error( 'free_library_setup_adoption_verification_failed', __( 'The setup adoption stage could not be verified.', 'free-library' ), 500 );
		}

		if ( is_wp_error( $result ) ) {
			$operation['verification']                   = array(
				'reason_codes' => array( 'verification_failed' ),
				'status'       => 'failed',
			);
			$operation['catalogue_page']['verification'] = array(
				'reason_codes' => array( 'verification_failed' ),
				'status'       => 'failed',
			);
			if ( 'apply_catalogue_page' === $action ) {
				$operation['catalogue_page']['status'] = 'failed';
				Free_Library_Setup_Adoption_Lifecycle::set_step_status( $operation, 'catalogue_page_configuration', 'failed' );
			} else {
				$operation['status']                     = 'rollback_pending';
				$operation['catalogue_page']['rollback'] = array(
					'reason_codes' => array( 'verification_failed' ),
					'status'       => 'pending',
				);
			}
			$updated = Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
			return is_wp_error( $updated ) ? $updated : self::operation_response( $updated['revision'], $updated['active'] );
		}

		$operation['verification']                   = array(
			'reason_codes' => $result['reason_codes'],
			'status'       => 'verified' === $result['status'] ? 'verified' : $result['status'],
		);
		$operation['catalogue_page']['verification'] = array(
			'reason_codes' => $result['reason_codes'],
			'status'       => 'verified' === $result['status'] ? 'verified' : $result['status'],
		);
		if ( 'apply_catalogue_page' === $action ) {
			$operation['catalogue_page']['status'] = 'verified' === $result['status'] ? 'verified' : 'failed';
			Free_Library_Setup_Adoption_Lifecycle::set_step_status( $operation, 'catalogue_page_configuration', 'verified' === $result['status'] ? 'verified' : 'failed' );
			if ( 'create_new' === $operation['catalogue_page']['choice']['kind'] && isset( $result['page_id'] ) && is_int( $result['page_id'] ) && $result['page_id'] > 0 ) {
				$operation['catalogue_page']['creation']['page_id'] = $result['page_id'];
			}
			if ( 'create_new' === $operation['catalogue_page']['choice']['kind'] && isset( $result['page_snapshot'] ) && is_array( $result['page_snapshot'] ) && Free_Library_Setup_Adoption_Page::valid_snapshot( $result['page_snapshot'] ) ) {
				$operation['catalogue_page']['creation']['snapshot'] = $result['page_snapshot'];
			}
			$is_noop                                 = isset( $result['changed'] ) && false === $result['changed'];
			$operation['catalogue_page']['rollback'] = array(
				'reason_codes' => array(),
				'status'       => 'verified' === $result['status'] ? ( $is_noop ? 'rolled_back' : 'available' ) : 'not_available',
			);
			$operation['rollback']                   = array(
				'reason_codes' => array(),
				'status'       => 'verified' === $result['status'] ? ( $is_noop ? 'available' : 'not_available' ) : 'available',
			);
		} else {
			$operation['catalogue_page']['status']   = 'verified' === $result['status'] ? 'rolled_back' : 'verified';
			$operation['catalogue_page']['rollback'] = array(
				'reason_codes' => $result['reason_codes'],
				'status'       => 'verified' === $result['status'] ? 'rolled_back' : 'pending',
			);
			$operation['rollback']                   = array(
				'reason_codes' => array(),
				'status'       => 'verified' === $result['status'] ? 'available' : 'not_available',
			);
		}
		if ( 'verified' === $result['status'] ) {
			$operation['status'] = 'awaiting_next_step';
		}
		$updated = Free_Library_Setup_Adoption_Journal::update_active( $claimed['revision'], $operation['operation_revision'], $operation );
		return is_wp_error( $updated ) ? $updated : self::operation_response( $updated['revision'], $updated['active'] );
	}

	/**
	 * Derive the resumable role action from the persisted stage.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function resume_role_action( array $operation ): string|WP_Error {
		$action = Free_Library_Setup_Adoption_Lifecycle::resume_role_action( $operation );
		return null === $action ? self::lifecycle_conflict() : $action;
	}

	/**
	 * Execute one role action using a durable in-flight marker before each
	 * WordPress mutation and an exact reread/checkpoint afterwards.
	 *
	 * @param array<string,mixed> $claimed Journal state containing the durably claimed active operation.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function run_claimed_role( array $claimed, string $action ) {
		$result = Free_Library_Setup_Adoption_Role_Executor::run( $claimed, $action );
		return is_wp_error( $result ) ? $result : self::operation_response( $result['revision'], $result['active'] );
	}

	/**
	 * Admit the exact stage command shape and its revision-bound identity.
	 *
	 * @param mixed  $command Caller-supplied command requiring admission before execution.
	 * @param string $expected_command Exact command identifier admitted by this stage.
	 * @param array  $extra Additional field names required by this command shape.
	 * @phpstan-param list<string> $extra
	 * @return array<string,mixed>|WP_Error
	 */
	private static function validate_stage_command( $command, string $expected_command, array $extra ) {
		$keys = array_merge( array( 'command', 'command_version', 'expected_journal_revision', 'expected_operation_revision', 'operation_id', 'plan_fingerprint' ), $extra );
		sort( $keys );
		$required_version = in_array( $expected_command, array( 'installation_adoption.apply_catalogue_page', 'installation_adoption.rollback_catalogue_page' ), true ) ? 2 : ( in_array( $expected_command, array( self::COMMAND_APPLY_ROLE_CAPABILITIES, self::COMMAND_ROLLBACK_ROLE_CAPABILITIES, self::COMMAND_RESUME_ROLE_CAPABILITIES ), true ) ? 3 : 1 );
		if ( ! is_array( $command ) || ( self::sorted_keys( $command ) ) !== ( $keys ) || ( $command['command'] ?? null ) !== ( $expected_command ) || ( $command['command_version'] ?? null ) !== ( $required_version ) || ! is_int( $command['expected_journal_revision'] ) || $command['expected_journal_revision'] < 1 || ! is_int( $command['expected_operation_revision'] ) || $command['expected_operation_revision'] < 1 || ! is_string( $command['operation_id'] ) || ! preg_match( '/^fl_adopt_[a-f0-9]{32}$/', $command['operation_id'] ) || ! is_string( $command['plan_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/', $command['plan_fingerprint'] ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		if ( in_array( 'action', $extra, true ) && ! in_array( $command['action'], array( 'apply_visibility', 'rollback_visibility', 'apply_catalogue_page', 'rollback_catalogue_page', 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		if ( in_array( 'confirmation_token', $extra, true ) && ( ! is_string( $command['confirmation_token'] ) || '' === $command['confirmation_token'] || strlen( $command['confirmation_token'] ) > 256 ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		if ( in_array( 'page_choice', $extra, true ) && ( ! is_array( $command['page_choice'] ) || is_wp_error( Free_Library_Setup_Adoption_Page::validate_choice( $command['page_choice'] ) ) ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		if ( in_array( 'role_assignments', $extra, true ) && ! is_array( $command['role_assignments'] ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		return $command;
	}

	/**
	 * Require the active operation to match the admitted command references.
	 *
	 * @param array<string,mixed> $journal Current journal state used to match the active operation.
	 * @param array<string,mixed> $validated Admitted command references used for the current operation.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function matching_active_operation( array $journal, array $validated ): array|WP_Error {
		if ( null === $journal['active'] ) {
			return self::error( 'free_library_setup_adoption_confirmation_required', __( 'A current setup adoption operation is required.', 'free-library' ), 409 );
		}
		$operation = $journal['active'];
		if ( $journal['revision'] !== $validated['expected_journal_revision'] || $operation['operation_revision'] !== $validated['expected_operation_revision'] ) {
			return self::error( 'free_library_setup_adoption_operation_revision_conflict', __( 'The setup adoption operation changed. Reload and try again.', 'free-library' ), 409 );
		}
		if ( $operation['operation_id'] !== $validated['operation_id'] || $operation['plan_fingerprint'] !== $validated['plan_fingerprint'] ) {
			return self::error( 'free_library_setup_adoption_confirmation_invalid', __( 'The setup adoption confirmation is invalid or expired.', 'free-library' ), 409 );
		}
		return $operation;
	}

	/**
	 * Check the action-specific token, expiry and immutable confirmation bindings.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param array<string,mixed> $validated Admitted command references used for the current operation.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param int                 $journal_revision Enclosing journal revision used for comparison or response projection.
	 * @return bool
	 */
	private static function valid_confirmation( array $operation, array $validated, string $action, int $journal_revision ): bool {
		if ( ! is_string( $operation['confirmation_token_hash'] ) || ! is_string( $validated['confirmation_token'] ) || ! hash_equals( $operation['confirmation_token_hash'], hash( 'sha256', $validated['confirmation_token'] ) ) || $operation['confirmation_action'] !== $action || ! is_string( $operation['confirmation_expires_at'] ) || strtotime( $operation['confirmation_expires_at'] ) <= time() || ! is_array( $operation['confirmation_bindings'] ) ) {
			return false;
		}
		$bindings = $operation['confirmation_bindings'];
		return $bindings['journal_revision'] === $journal_revision && $bindings['operation_revision'] === $operation['operation_revision'] && $bindings['operation_id'] === $operation['operation_id'] && $bindings['expected_setup_revision'] === $operation['expected_setup_revision'] && $bindings['plan_fingerprint'] === $operation['plan_fingerprint'];
	}

	/**
	 * Prove setup, visibility, and any existing page stage without mutating
	 * state.  The role stage itself is read after these checks pass.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_role_stage_preconditions( array $operation ): bool|WP_Error {
		$setup = self::prove_setup_preconditions( $operation );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}
		$visibility = 'rolled_back' === ( $operation['rollback']['status'] ?? null )
			? Free_Library_Setup_Adoption_Visibility::prove_rolled_back( $operation )
			: Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
		if ( is_wp_error( $visibility ) ) {
			return 'free_library_setup_adoption_unavailable' === $visibility->get_error_code()
				? self::unavailable()
				: self::error( 'free_library_setup_adoption_option_precondition_conflict', __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
		}
		if ( isset( $operation['catalogue_page'] ) ) {
			$page = $operation['catalogue_page'];
			if ( 'rolled_back' === ( $page['rollback']['status'] ?? null ) ) {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_rolled_back( $page );
			} elseif ( 'verified' === ( $page['status'] ?? null ) && 'available' === ( $page['rollback']['status'] ?? null ) ) {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_rollback( $page );
			} else {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_resumable( $page );
			}
			if ( is_wp_error( $page_proof ) ) {
				return 'free_library_setup_adoption_unavailable' === $page_proof->get_error_code()
					? self::unavailable()
					: self::error( 'free_library_setup_adoption_catalogue_page_drifted', __( 'The catalogue page changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
			}
		}
		return true;
	}

	/**
	 * Return the finite refusal for an incompatible operation lifecycle.
	 *
	 * @return WP_Error
	 */
	private static function lifecycle_conflict(): WP_Error {
		return self::error( 'free_library_setup_adoption_lifecycle_conflict', __( 'The requested setup adoption stage is not currently eligible.', 'free-library' ), 409 );
	}

	/**
	 * Reprove the protected setup and visibility facts for the selected action.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_stage_preconditions( array $operation, string $action = 'apply_visibility' ): bool|WP_Error {
		$setup = self::prove_setup_preconditions( $operation );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}
		if ( in_array( $action, array( 'apply_role_capabilities', 'rollback_role_capabilities' ), true ) ) {
			return self::prove_role_execution_preconditions( $operation, $action );
		}
		if ( in_array( (int) ( $operation['command_version'] ?? 1 ), array( 2, 3 ), true ) && isset( $operation['catalogue_page'] ) ) {
			if ( 'rollback_visibility' === $action ) {
				$page = $operation['catalogue_page'];
				if ( ! Free_Library_Setup_Adoption_Lifecycle::page_stage_is_planned_no_effect( $page ) && ( 'rolled_back' !== $page['rollback']['status'] || ! in_array( $page['status'], array( 'verified', 'rolled_back' ), true ) ) ) {
					return self::lifecycle_conflict();
				}
				$visibility = Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
				return is_wp_error( $visibility ) ? self::error( 'free_library_setup_adoption_rollback_drifted', __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 ) : true;
			}
			return self::prove_catalogue_page_stage_preconditions( $operation, $action, false );
		}
		$visibility = 'rollback_visibility' === $action
			? Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation )
			: Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation );
		if ( is_wp_error( $visibility ) ) {
			return self::error(
				'rollback_visibility' === $action ? 'free_library_setup_adoption_rollback_drifted' : 'free_library_setup_adoption_option_precondition_conflict',
				__( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ),
				409
			);
		}
		return true;
	}

	/**
	 * Prove the exact current state for every selected capability before a
	 * role confirmation or a resumed execution.  No capability is written in
	 * this read-only proof.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_role_execution_preconditions( array $operation, string $action ): bool|WP_Error {
		if ( ! isset( $operation['role_capability'] ) ) {
			return self::lifecycle_conflict();
		}
		foreach ( $operation['role_capability']['assignments'] as $assignment ) {
			$progress      = $assignment['progress'];
			$additions     = $assignment['additions'];
			$preconditions = $assignment['preconditions']['capabilities'];
			$target        = $assignment['target']['capabilities'];
			$capabilities  = array_keys( $target );
			foreach ( $capabilities as $capability ) {
				$state = Free_Library_Setup_Adoption_Role_Capability::read_capability_state( $assignment['role_slug'], $capability );
				if ( is_wp_error( $state ) ) {
					return self::role_drift();
				}
				if ( 'apply_role_capabilities' === $action ) {
					if ( in_array( $capability, $progress['completed'], true ) ) {
						if ( 'true' !== $state ) {
							return self::role_drift();
						}
						continue;
					}
					if ( $capability === $progress['in_flight'] ) {
						if ( ! in_array( $state, array( $preconditions[ $capability ], 'true' ), true ) ) {
							return self::role_drift();
						}
						continue;
					}
					if ( ! in_array( $capability, $additions, true ) ) {
						if ( 'true' !== $state ) {
							return self::role_drift();
						}
						continue;
					}
					if ( $state !== $preconditions[ $capability ] ) {
						return self::role_drift();
					}
				} else {
					if ( in_array( $capability, $progress['restored'], true ) ) {
						if ( $state !== $preconditions[ $capability ] ) {
							return self::role_drift();
						}
						continue;
					}
					if ( $capability === $progress['in_flight'] ) {
						if ( ! in_array( $state, array( $preconditions[ $capability ], 'true' ), true ) ) {
							return self::role_drift();
						}
						continue;
					}
					if ( ! in_array( $capability, $progress['changed'], true ) ) {
						continue;
					}
					if ( 'true' !== $state ) {
						return self::role_drift();
					}
				}
			}
		}
		return true;
	}

	/**
	 * A page action is valid only while the protected setup facts and the
	 * already-applied visibility target remain exact. Consumed rollback may
	 * additionally accept its finite option/page postconditions.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $action Stage action selected or checked by this boundary.
	 * @param bool                $resuming Whether this proof is for a previously claimed execution.
	 * @return true|WP_Error
	 */
	private static function prove_catalogue_page_stage_preconditions( array $operation, string $action, bool $resuming ): bool|WP_Error {
		$setup = self::prove_setup_preconditions( $operation );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}
		$visibility = Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
		if ( is_wp_error( $visibility ) ) {
			return 'free_library_setup_adoption_unavailable' === $visibility->get_error_code()
				? self::unavailable()
				: self::error( 'free_library_setup_adoption_option_precondition_conflict', __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
		}
		$page = 'rollback_catalogue_page' === $action
			? ( $resuming
				? Free_Library_Setup_Adoption_Page::prove_rollback_resumable( $operation['catalogue_page'] )
				: Free_Library_Setup_Adoption_Page::prove_rollback( $operation['catalogue_page'] ) )
			: Free_Library_Setup_Adoption_Page::prove_resumable( $operation['catalogue_page'] );
		return is_wp_error( $page ) ? $page : true;
	}

	/**
	 * Derive one terminal finalization outcome from the authoritative active
	 * operation and its current external postconditions.  No caller-owned
	 * status or stage facts participate in this decision.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return 'verified'|'rolled_back'|WP_Error
	 */
	private static function prove_finalization( array $operation ) {
		$setup = self::prove_finalization_setup( $operation );
		if ( is_wp_error( $setup ) ) {
			return $setup;
		}

		$version = (int) ( $operation['command_version'] ?? 0 );
		if ( 1 === $version ) {
			if ( 'previewed' === $operation['status'] ) {
				if ( 'iarf_organization' !== $operation['preset_id'] || array() !== $operation['steps'] || array( 'iarf_preserve_current', 'no_changes_required' ) !== $operation['reason_codes'] || 'preserve_current' !== $operation['target']['exposure_target']['kind'] || 'not_available' !== $operation['rollback']['status'] || 'not_started' !== $operation['verification']['status'] ) {
					return self::lifecycle_conflict();
				}
				$visibility = Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation );
				return is_wp_error( $visibility ) ? $visibility : 'verified';
			}
			if ( 'awaiting_next_step' !== $operation['status'] || ! Free_Library_Setup_Adoption_Lifecycle::has_step_status( $operation, 'exposure_visibility', 'verified' ) || 'verified' !== $operation['verification']['status'] || 'rolled_back' !== $operation['rollback']['status'] ) {
				return self::lifecycle_conflict();
			}
			$visibility = Free_Library_Setup_Adoption_Visibility::prove_rolled_back( $operation );
			return is_wp_error( $visibility ) ? $visibility : 'rolled_back';
		}

		if ( 'awaiting_next_step' !== $operation['status'] || ! Free_Library_Setup_Adoption_Lifecycle::has_step_status( $operation, 'exposure_visibility', 'verified' ) || 'verified' !== $operation['verification']['status'] ) {
			return self::lifecycle_conflict();
		}

		if ( 2 === $version ) {
			if ( ! isset( $operation['catalogue_page'] ) || 'rolled_back' !== $operation['rollback']['status'] ) {
				return self::lifecycle_conflict();
			}
			$page = self::prove_finalization_page_compensated( $operation['catalogue_page'] );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$visibility = Free_Library_Setup_Adoption_Visibility::prove_rolled_back( $operation );
			return is_wp_error( $visibility ) ? $visibility : 'rolled_back';
		}

		if ( 3 !== $version || ! isset( $operation['role_capability'] ) || ! Free_Library_Setup_Adoption_Lifecycle::has_step_status( $operation, 'role_capability_adoption', 'verified' ) ) {
			return self::lifecycle_conflict();
		}
		$has_page_step = Free_Library_Setup_Adoption_Lifecycle::has_step( $operation, 'catalogue_page_configuration' );

		// A changed page deliberately leaves the top-level rollback at
		// not_available until page rollback can run; the page stage itself
		// is the authoritative applied-target proof in that stable state.
		if ( 'available' === $operation['rollback']['status'] || 'not_available' === $operation['rollback']['status'] ) {
			$role = Free_Library_Setup_Adoption_Role_Capability::prove_verified( $operation['role_capability'] );
			if ( is_wp_error( $role ) ) {
				return $role;
			}
			if ( $has_page_step ) {
				if ( isset( $operation['catalogue_page'] ) && Free_Library_Setup_Adoption_Lifecycle::page_stage_is_planned_no_effect( $operation['catalogue_page'] ) ) {
					if ( 'available' !== $operation['rollback']['status'] ) {
						return self::lifecycle_conflict();
					}
					$page = Free_Library_Setup_Adoption_Page::prove_resumable( $operation['catalogue_page'] );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
				} else {
					if ( ! isset( $operation['catalogue_page'] ) || 'verified' !== $operation['catalogue_page']['status'] || ! in_array( $operation['catalogue_page']['rollback']['status'], array( 'available', 'rolled_back' ), true ) ) {
						return self::lifecycle_conflict();
					}
					$page_noop = self::page_stage_is_noop( $operation['catalogue_page'] );
					if ( ( $page_noop && 'rolled_back' !== $operation['catalogue_page']['rollback']['status'] ) || ( ! $page_noop && 'available' !== $operation['catalogue_page']['rollback']['status'] ) ) {
						return self::lifecycle_conflict();
					}
					if ( ( $page_noop && 'available' !== $operation['rollback']['status'] ) || ( ! $page_noop && 'not_available' !== $operation['rollback']['status'] ) ) {
						return self::lifecycle_conflict();
					}
					$page = Free_Library_Setup_Adoption_Page::prove_applied( $operation['catalogue_page'] );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
				}
			} elseif ( 'available' !== $operation['rollback']['status'] ) {
				return self::lifecycle_conflict();
			}
			$visibility = Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
			return is_wp_error( $visibility ) ? $visibility : 'verified';
		}

		if ( 'rolled_back' !== $operation['rollback']['status'] ) {
			return self::lifecycle_conflict();
		}
		if ( $has_page_step && ! isset( $operation['catalogue_page'] ) && ! Free_Library_Setup_Adoption_Lifecycle::has_step_status( $operation, 'catalogue_page_configuration', 'planned' ) ) {
			return self::lifecycle_conflict();
		}
		$role = Free_Library_Setup_Adoption_Role_Capability::prove_compensated( $operation['role_capability'] );
		if ( is_wp_error( $role ) ) {
			return $role;
		}
		if ( isset( $operation['catalogue_page'] ) ) {
			if ( ! $has_page_step ) {
				return self::lifecycle_conflict();
			}
			$page = self::prove_finalization_page_compensated( $operation['catalogue_page'] );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
		}
		$visibility = Free_Library_Setup_Adoption_Visibility::prove_rolled_back( $operation );
		return is_wp_error( $visibility ) ? $visibility : 'rolled_back';
	}

	/**
	 * Prove that setup state remains at both the recorded precondition and
	 * the plan target.  Identity is descriptive in the saga; finalization
	 * therefore refuses operations whose protected identity was not already
	 * settled before preview.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_finalization_setup( array $operation ): bool|WP_Error {
		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return self::unavailable();
		}
		$setup        = $operation['preconditions']['setup'];
		$target       = $operation['target'];
		$current      = array(
			'compatibility_profile' => $state['installation']['compatibility_profile'],
			'identity_kind'         => $state['installation']['identity']['kind'],
			'setup_status'          => $state['installation']['setup_status'],
		);
		$expected     = array(
			'compatibility_profile' => $setup['compatibility_profile'],
			'identity_kind'         => $setup['identity_kind'],
			'setup_status'          => $setup['setup_status'],
		);
		$target_facts = array(
			'compatibility_profile' => $target['compatibility_profile'],
			'identity_kind'         => $target['identity_kind'],
			'setup_status'          => $target['setup_status'],
		);
		if ( $state['revision'] !== $operation['expected_setup_revision'] || $current !== $expected || $current !== $target_facts ) {
			return self::error( 'free_library_setup_adoption_state_drifted', __( 'The setup state changed. Reload and create a fresh adoption preview.', 'free-library' ), 409 );
		}
		return true;
	}

	/**
	 * Reprove the recorded page compensation before terminal finalization.
	 *
	 * @param array<string,mixed> $stage Recorded stage facts evaluated by this boundary.
	 * @return true|WP_Error
	 */
	private static function prove_finalization_page_compensated( array $stage ): bool|WP_Error {
		if ( Free_Library_Setup_Adoption_Lifecycle::page_stage_is_planned_no_effect( $stage ) ) {
			return Free_Library_Setup_Adoption_Page::prove_resumable( $stage );
		}
		if ( 'rolled_back' === $stage['status'] && 'rolled_back' === $stage['rollback']['status'] ) {
			return Free_Library_Setup_Adoption_Page::prove_rolled_back( $stage );
		}
		if ( 'verified' === $stage['status'] && 'rolled_back' === $stage['rollback']['status'] && self::page_stage_is_noop( $stage ) ) {
			return Free_Library_Setup_Adoption_Page::prove_applied( $stage );
		}
		return self::lifecycle_conflict();
	}

	/**
	 * Recognize a preserved-current or unchanged existing-page choice.
	 *
	 * @param array<string,mixed> $stage Recorded stage facts evaluated by this boundary.
	 * @return bool
	 */
	private static function page_stage_is_noop( array $stage ): bool {
		if ( 'preserve_current' === $stage['choice']['kind'] ) {
			return true;
		}
		if ( 'use_existing' !== $stage['choice']['kind'] ) {
			return false;
		}
		return ( array(
			'exists' => true,
			'value'  => $stage['choice']['page_id'],
		) ) === ( $stage['preconditions']['option'] );
	}

	/**
	 * Prove exactly one server-observed drift condition for recovery.  Setup
	 * drift is accepted only when the visibility proof is healthy; visibility
	 * drift is accepted only when setup facts still match.  If both or neither
	 * condition is true, recovery fails closed.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function prove_archive_drift( array $operation ) {
		if ( 3 === (int) ( $operation['command_version'] ?? 0 ) ) {
			return self::prove_role_archive_drift( $operation );
		}
		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return self::unavailable();
		}
		$setup         = $operation['preconditions']['setup'];
		$setup_matches = $state['revision'] === $operation['expected_setup_revision']
			&& $state['installation']['compatibility_profile'] === $setup['compatibility_profile']
			&& $state['installation']['identity']['kind'] === $setup['identity_kind']
			&& $state['installation']['setup_status'] === $setup['setup_status'];

		if ( 2 === (int) ( $operation['command_version'] ?? 1 ) ) {
			$page                 = $operation['catalogue_page'];
			$visibility_mode      = Free_Library_Setup_Adoption_Lifecycle::visibility_archive_proof_mode( $operation );
			$visibility_proof     = self::visibility_archive_proof( $operation, $visibility_mode );

			if ( 'rollback_pending' === $operation['status'] && 'pending' === $page['rollback']['status'] ) {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_rollback_resumable( $page );
			} elseif ( 'rolled_back' === $page['rollback']['status'] ) {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_rolled_back( $page );
			} elseif ( 'verified' === $page['status'] && 'available' === $page['rollback']['status'] ) {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_rollback( $page );
			} else {
				$page_proof = Free_Library_Setup_Adoption_Page::prove_resumable( $page );
			}

			foreach ( array( $visibility_proof, $page_proof ) as $proof ) {
				if ( is_wp_error( $proof ) && in_array( $proof->get_error_code(), array( 'free_library_setup_adoption_unavailable', 'free_library_setup_adoption_page_forbidden' ), true ) ) {
					return self::unavailable();
				}
			}

			$drift_reasons = array();
			if ( ! $setup_matches ) {
				$drift_reasons[] = 'state_drifted';
			}
			if ( is_wp_error( $visibility_proof ) ) {
				$drift_reasons[] = Free_Library_Setup_Adoption_Lifecycle::visibility_archive_drift_reason( $visibility_mode );
			}
			if ( is_wp_error( $page_proof ) ) {
				$page_code = $page_proof->get_error_code();
				if ( 'free_library_setup_adoption_catalogue_page_unresolved' === $page_code ) {
					$drift_reasons[] = 'catalogue_page_unresolved';
				} elseif ( 'free_library_setup_adoption_catalogue_page_rollback_drifted' === $page_code ) {
					$drift_reasons[] = 'catalogue_page_rollback_drifted';
				} else {
					$drift_reasons[] = 'catalogue_page_drifted';
				}
			}
			$drift_reasons = array_values( array_unique( $drift_reasons, SORT_STRING ) );
			if ( 0 === count( $drift_reasons ) ) {
				return self::drift_not_proven();
			}
			return 1 === count( $drift_reasons ) ? $drift_reasons[0] : self::unavailable();
		}

		// Organisational preserve-current plans intentionally have no visibility step,
		// but their captured visibility precondition still proves that no
		// external option drift occurred.  A visibility proof failure is
		// never converted into an option/rollback archive for such a plan.
		if ( ! Free_Library_Setup_Adoption_Lifecycle::has_visibility_step( $operation ) ) {
			$visibility = Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation );
			if ( is_wp_error( $visibility ) ) {
				return self::unavailable();
			}
			return $setup_matches ? self::drift_not_proven() : 'state_drifted';
		}

		$action = self::archive_visibility_action( $operation );
		if ( is_wp_error( $action ) ) {
			return $action;
		}
		$visibility = 'rollback_pending' === $operation['status']
			? Free_Library_Setup_Adoption_Visibility::prove_rollback_resumable( $operation )
			: ( 'rollback_visibility' === $action
				? Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation )
				: Free_Library_Setup_Adoption_Visibility::prove_resumable( $operation ) );
		if ( ! is_wp_error( $visibility ) ) {
			return $setup_matches ? self::drift_not_proven() : 'state_drifted';
		}

		if ( 'free_library_setup_adoption_unavailable' === $visibility->get_error_code() ) {
			return self::unavailable();
		}
		$expected_visibility_error = 'rollback_visibility' === $action
			? 'free_library_setup_adoption_rollback_drifted'
			: 'free_library_setup_adoption_state_drifted';
		if ( $expected_visibility_error !== $visibility->get_error_code() || ! $setup_matches ) {
			return self::unavailable();
		}
		return 'rollback_visibility' === $action ? 'rollback_drifted' : 'option_precondition_conflict';
	}

	/**
	 * Prove exactly one drift fact across every command-v3 stage.  A role
	 * capability mismatch remains a distinct fact even when another selected
	 * capability produces the same terminal reason code.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function prove_role_archive_drift( array $operation ) {
		if ( ! in_array( $operation['status'] ?? null, array( 'confirmation_issued', 'applying', 'awaiting_next_step', 'rollback_pending' ), true )
			|| ! isset( $operation['role_capability'] )
			|| ! class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) ) {
			return self::unavailable();
		}

		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return self::unavailable();
		}
		$setup         = $operation['preconditions']['setup'];
		$setup_matches = $state['revision'] === $operation['expected_setup_revision']
			&& $state['installation']['compatibility_profile'] === $setup['compatibility_profile']
			&& $state['installation']['identity']['kind'] === $setup['identity_kind']
			&& $state['installation']['setup_status'] === $setup['setup_status'];

		$visibility_reason = self::prove_role_archive_visibility_drift( $operation );
		if ( is_wp_error( $visibility_reason ) ) {
			return $visibility_reason;
		}
		$page_reason = self::prove_role_archive_page_drift( $operation );
		if ( is_wp_error( $page_reason ) ) {
			return $page_reason;
		}
		$role_mode = self::role_archive_mode( $operation );
		if ( is_wp_error( $role_mode ) ) {
			return $role_mode;
		}
		$role_proof = Free_Library_Setup_Adoption_Role_Capability::prove_archive_state( $operation['role_capability'], $role_mode );
		if ( is_wp_error( $role_proof ) ) {
			return self::unavailable();
		}
		if ( 2 === $role_proof['drift_count'] ) {
			return self::unavailable();
		}

		$drift_reasons = array();
		if ( ! $setup_matches ) {
			$drift_reasons[] = 'state_drifted';
		}
		if ( null !== $visibility_reason ) {
			$drift_reasons[] = $visibility_reason;
		}
		if ( null !== $page_reason ) {
			$drift_reasons[] = $page_reason;
		}
		if ( 1 === $role_proof['drift_count'] ) {
			$drift_reasons[] = 'role_capability_drifted';
		}

		if ( 0 === count( $drift_reasons ) ) {
			return self::drift_not_proven();
		}
		return 1 === count( $drift_reasons ) ? $drift_reasons[0] : self::unavailable();
	}

	/**
	 * Classify visibility drift without treating an unavailable proof as drift.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|null|WP_Error
	 */
	private static function prove_role_archive_visibility_drift( array $operation ) {
		$visibility_mode = Free_Library_Setup_Adoption_Lifecycle::visibility_archive_proof_mode( $operation );
		$proof           = self::visibility_archive_proof( $operation, $visibility_mode );
		if ( ! is_wp_error( $proof ) ) {
			return null;
		}
		if ( 'free_library_setup_adoption_rollback_drifted' !== $proof->get_error_code() ) {
			return self::unavailable();
		}
		return Free_Library_Setup_Adoption_Lifecycle::visibility_archive_drift_reason( $visibility_mode );
	}

	/**
	 * Run the visibility proof selected by the shared archive eligibility mode.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string              $mode Visibility archive proof mode.
	 * @return true|WP_Error
	 */
	private static function visibility_archive_proof( array $operation, string $mode ) {
		if ( 'rollback_resumable' === $mode ) {
			return Free_Library_Setup_Adoption_Visibility::prove_rollback_resumable( $operation );
		}
		if ( 'rolled_back' === $mode ) {
			return Free_Library_Setup_Adoption_Visibility::prove_rolled_back( $operation );
		}
		return Free_Library_Setup_Adoption_Visibility::prove_rollback( $operation );
	}

	/**
	 * Classify page drift without treating an unavailable proof as drift.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|null|WP_Error
	 */
	private static function prove_role_archive_page_drift( array $operation ) {
		if ( ! isset( $operation['catalogue_page'] ) ) {
			return null;
		}
		$page = $operation['catalogue_page'];
		if ( 'rollback_pending' === ( $operation['status'] ?? null ) && 'pending' === ( $page['rollback']['status'] ?? null ) ) {
			$proof = Free_Library_Setup_Adoption_Page::prove_rollback_resumable( $page );
		} elseif ( 'rolled_back' === ( $page['rollback']['status'] ?? null ) ) {
			$proof = Free_Library_Setup_Adoption_Page::prove_rolled_back( $page );
		} elseif ( 'verified' === ( $page['status'] ?? null ) && 'available' === ( $page['rollback']['status'] ?? null ) ) {
			$proof = Free_Library_Setup_Adoption_Page::prove_rollback( $page );
		} else {
			$proof = Free_Library_Setup_Adoption_Page::prove_resumable( $page );
		}
		if ( ! is_wp_error( $proof ) ) {
			return null;
		}

		$reason = $proof->get_error_code();
		if ( 'free_library_setup_adoption_catalogue_page_unresolved' === $reason ) {
			return 'catalogue_page_unresolved';
		}
		if ( 'free_library_setup_adoption_catalogue_page_rollback_drifted' === $reason ) {
			return 'catalogue_page_rollback_drifted';
		}
		if ( 'free_library_setup_adoption_catalogue_page_drifted' === $reason ) {
			return 'catalogue_page_drifted';
		}
		return self::unavailable();
	}

	/**
	 * Select the finite drift-proof mode implied by the role lifecycle.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function role_archive_mode( array $operation ) {
		$mode = Free_Library_Setup_Adoption_Lifecycle::role_archive_mode( $operation );
		return null === $mode ? self::unavailable() : $mode;
	}

	/**
	 * Select the proof matching the current finite active lifecycle.  A
	 * rollback-confirmation or rollback-eligible operation is post-apply;
	 * every other valid lifecycle uses the resumable preimage/target proof.
	 *
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @return string|WP_Error
	 */
	private static function archive_visibility_action( array $operation ) {
		$action = Free_Library_Setup_Adoption_Lifecycle::archive_visibility_action( $operation );
		return null === $action ? self::lifecycle_conflict() : $action;
	}

	/**
	 * Refuse archival when the required finite drift fact has not been proved.
	 *
	 * @return WP_Error
	 */
	private static function drift_not_proven(): WP_Error {
		return self::error( 'free_library_setup_adoption_drift_not_proven', __( 'The active setup adoption operation is healthy and cannot be archived.', 'free-library' ), 409 );
	}

	/**
	 * Admit the preview command shape, preset and exposure choices.
	 *
	 * @param mixed $command Caller-supplied command requiring admission before execution.
	 * @return array{expected_setup_revision:int,preset_id:string,exposure_choices:array<string,mixed>}|WP_Error
	 */
	private static function validate_command( $command ) {
		if ( ! is_array( $command ) || array( 'command', 'command_version', 'expected_setup_revision', 'exposure_choices', 'preset_id' ) !== self::sorted_keys( $command ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		if ( self::COMMAND_PREVIEW !== $command['command'] || self::COMMAND_VERSION !== $command['command_version'] || ! is_int( $command['expected_setup_revision'] ) || $command['expected_setup_revision'] < 0 || PHP_INT_MAX === $command['expected_setup_revision'] || ! is_string( $command['preset_id'] ) || ! is_array( $command['exposure_choices'] ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}
		$schema = Free_Library_Preset_Contract::get_schema();
		if ( ! in_array( $command['preset_id'], $schema['preset_ids'], true ) ) {
			return self::error( 'free_library_setup_adoption_invalid_command', __( 'The setup adoption command is invalid.', 'free-library' ), 400 );
		}

		return array(
			'expected_setup_revision' => $command['expected_setup_revision'],
			'preset_id'               => $command['preset_id'],
			'exposure_choices'        => $command['exposure_choices'],
		);
	}

	/**
	 * Generate the bounded opaque identity for a new adoption operation.
	 *
	 * @return string|WP_Error
	 */
	private static function operation_id() {
		if ( ! function_exists( 'random_bytes' ) ) {
			return self::unavailable();
		}
		try {
			return 'fl_adopt_' . bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
	}

	/**
	 * Resolve the authenticated principal once, after all preview inputs and
	 * current-state preconditions have been validated.
	 *
	 * @return int|WP_Error
	 */
	private static function actor_user_id() {
		if ( ! function_exists( 'get_current_user_id' ) ) {
			return self::error( 'free_library_setup_adoption_auth_context_unavailable', __( 'The setup adoption authentication context could not be verified.', 'free-library' ), 403 );
		}
		$actor_user_id = (int) get_current_user_id();
		return $actor_user_id > 0
			? $actor_user_id
			: self::error( 'free_library_setup_adoption_auth_context_unavailable', __( 'The setup adoption authentication context could not be verified.', 'free-library' ), 403 );
	}

	/**
	 * Require the authenticated principal and capabilities used by page actions.
	 *
	 * @return int|WP_Error
	 */
	private static function page_actor() {
		$actor = self::actor_user_id();
		if ( is_wp_error( $actor ) || ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) ) {
			return self::page_forbidden();
		}
		return $actor;
	}

	/**
	 * Require the authenticated principal and capabilities used by role actions.
	 *
	 * @return int|WP_Error
	 */
	private static function role_actor() {
		$actor = self::actor_user_id();
		if ( is_wp_error( $actor ) || ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) ) {
			return self::role_forbidden();
		}
		return $actor;
	}

	/**
	 * Return the page-action capability refusal.
	 *
	 * @return WP_Error
	 */
	private static function page_forbidden(): WP_Error {
		return self::error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page stage requires the current setup actor and page-management authority.', 'free-library' ), 403 );
	}

	/**
	 * Return the role-action capability refusal.
	 *
	 * @return WP_Error
	 */
	private static function role_forbidden(): WP_Error {
		return self::error( 'free_library_setup_adoption_role_capability_forbidden', __( 'The role-capability stage requires the current setup actor and setup-management authority.', 'free-library' ), 403 );
	}

	/**
	 * Return the refusal for changed role-capability preconditions.
	 *
	 * @return WP_Error
	 */
	private static function role_drift(): WP_Error {
		return self::error( 'free_library_setup_adoption_role_capability_drifted', __( 'The selected role capability state changed and cannot be safely continued.', 'free-library' ), 409 );
	}

	/**
	 * Read only the two legacy visibility options owned by the Settings API.
	 * Direct reads preserve absent/present distinction and never trigger
	 * WordPress defaulting or a compatibility write.
	 *
	 * @return array{access_visibility:array{exists:bool,value:string|null},catalogue_visibility:array{exists:bool,value:string|null}}|WP_Error
	 */
	private static function read_visibility_preconditions() {
		global $wpdb;
		$table  = self::options_table();
		$values = array();
		foreach ( array( 'catalogue_visibility', 'access_visibility' ) as $key ) {
			$option_name = 'free_library_' . $key;
			self::clear_db_error();
			try {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; the option name remains prepared.
				$record = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s LIMIT 1", $option_name ), ARRAY_A );
			} catch ( Throwable $exception ) {
				return self::unavailable();
			}
			if ( self::db_error() ) {
				return self::unavailable();
			}
			if ( null === $record ) {
				$values[ $key ] = array(
					'exists' => false,
					'value'  => null,
				);
				continue;
			}
			if ( ! is_array( $record ) || ! array_key_exists( 'option_value', $record ) || ! is_string( $record['option_value'] ) || ! in_array( $record['option_value'], array( 'public', 'members_only' ), true ) ) {
				return self::unavailable();
			}
			$values[ $key ] = array(
				'exists' => true,
				'value'  => $record['option_value'],
			);
		}

		return array(
			'access_visibility'    => $values['access_visibility'],
			'catalogue_visibility' => $values['catalogue_visibility'],
		);
	}

	/**
	 * Serialize one operation's archive/consume/claim/executor/finalization
	 * critical section.  The callback always performs its authoritative reads
	 * after this lock is held; durable journal checkpoints handle process
	 * death after the connection-scoped lock is released automatically.
	 *
	 * @param string   $operation_id Opaque identity selecting the adoption operation.
	 * @param callable $callback Critical-section callback invoked after the operation lock is acquired.
	 * @return mixed
	 */
	private static function with_operation_lock( string $operation_id, callable $callback ) {
		$lock_name = self::operation_lock_name( $operation_id );
		$acquired  = self::acquire_operation_lock( $lock_name );
		if ( is_wp_error( $acquired ) ) {
			return $acquired;
		}

		try {
			return $callback();
		} catch ( Throwable $exception ) {
			return self::unavailable();
		} finally {
			self::release_operation_lock( $lock_name );
		}
	}

	/**
	 * Acquire the connection lock without admitting request-local reentry.
	 *
	 * @param string $lock_name Advisory-lock name scoped to the selected operation.
	 * @return true|WP_Error
	 */
	private static function acquire_operation_lock( string $lock_name ) {
		global $wpdb;
		if ( isset( self::$held_operation_locks[ $lock_name ] ) ) {
			return self::operation_busy();
		}

		self::clear_db_error();
		try {
			$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 0 ) );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		if ( self::db_error() || ( '0' !== (string) $acquired && '1' !== (string) $acquired ) ) {
			return self::unavailable();
		}
		if ( '1' !== (string) $acquired ) {
			return self::operation_busy();
		}
		self::$held_operation_locks[ $lock_name ] = true;
		return true;
	}

	/**
	 * Forget the request-local guard only after native lock release is acknowledged.
	 *
	 * @param string $lock_name Advisory-lock name scoped to the selected operation.
	 * @return void
	 */
	private static function release_operation_lock( string $lock_name ): void {
		global $wpdb;
		if ( ! isset( self::$held_operation_locks[ $lock_name ] ) ) {
			return;
		}
		self::clear_db_error();
		try {
			$released = $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		} catch ( Throwable $exception ) {
			return;
		}
		if ( ! self::db_error() && '1' === (string) $released ) {
			unset( self::$held_operation_locks[ $lock_name ] );
		}
	}

	/**
	 * Derive the advisory-lock name from the operation identity.
	 *
	 * @param string $operation_id Opaque identity selecting the adoption operation.
	 * @return string
	 */
	private static function operation_lock_name( string $operation_id ): string {
		return 'free_library_setup_adopt_' . substr( $operation_id, strlen( 'fl_adopt_' ) );
	}

	/**
	 * Resolve the current WordPress options table name.
	 *
	 * @return string
	 */
	private static function options_table(): string {
		global $wpdb;
		return isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options ? $wpdb->options : $wpdb->prefix . 'options';
	}

	/**
	 * Clear the native diagnostic before the next database operation.
	 *
	 * @return void
	 */
	private static function clear_db_error(): void {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Observe whether the database port carries a nonempty diagnostic.
	 *
	 * @return bool
	 */
	private static function db_error(): bool {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Project the redacted operation and any newly issued plaintext confirmation token.
	 *
	 * @param int                 $journal_revision Enclosing journal revision used for comparison or response projection.
	 * @param array<string,mixed> $operation Operation facts evaluated or persisted by this boundary.
	 * @param string|null         $confirmation_token Newly issued plaintext token, or null when this response issues none.
	 * @return array<string,mixed>
	 */
	private static function operation_response( $journal_revision, array $operation, ?string $confirmation_token = null ): array {
		$response = array(
			'apply_ready'             => (bool) $operation['apply_ready'],
			'before_fingerprint'      => $operation['before_fingerprint'],
			'command_version'         => $operation['command_version'],
			'confirmation_posture'    => null === $operation['confirmation_token_hash'] ? ( 'previewed' === $operation['status'] ? 'not_issued_preview_only' : 'consumed' ) : 'issued_once',
			'expected_setup_revision' => $operation['expected_setup_revision'],
			'journal_revision'        => $journal_revision,
			'operation_id'            => $operation['operation_id'],
			'operation_revision'      => $operation['operation_revision'],
			'plan_fingerprint'        => $operation['plan_fingerprint'],
			'preset_id'               => $operation['preset_id'],
			'reason_codes'            => $operation['reason_codes'],
			'rollback'                => $operation['rollback'],
			'schema_version'          => $operation['schema_version'],
			'status'                  => $operation['status'],
			'steps'                   => $operation['steps'],
			'target_fingerprint'      => $operation['target_fingerprint'],
			'verification'            => $operation['verification'],
		);
		if ( in_array( (int) $operation['command_version'], array( 2, 3 ), true ) && isset( $operation['catalogue_page'] ) ) {
			$response['catalogue_page'] = array(
				'choice'       => array( 'kind' => $operation['catalogue_page']['choice']['kind'] ),
				'page'         => self::catalogue_page_review_response( $operation['catalogue_page'] ),
				'rollback'     => array(
					'reason_codes' => $operation['catalogue_page']['rollback']['reason_codes'],
					'status'       => $operation['catalogue_page']['rollback']['status'],
				),
				'status'       => $operation['catalogue_page']['status'],
				'verification' => array(
					'reason_codes' => $operation['catalogue_page']['verification']['reason_codes'],
					'status'       => $operation['catalogue_page']['verification']['status'],
				),
			);
		}
		if ( 3 === (int) $operation['command_version'] && isset( $operation['role_capability'] ) && class_exists( 'Free_Library_Setup_Adoption_Role_Capability' ) ) {
			// Command-v3 has two valid confirmations while a role stage is
			// still planned (apply or no-write reversal). Expose only the
			// finite action name so a reloaded protected assistant can rotate
			// the same lost token without guessing or switching actions.
			$response['issued_action']   = null !== $operation['confirmation_token_hash'] && is_string( $operation['confirmation_action'] )
				? $operation['confirmation_action']
				: null;
			$response['role_capability'] = Free_Library_Setup_Adoption_Role_Capability::public_stage( $operation['role_capability'] );
		}
		if ( is_string( $confirmation_token ) ) {
			$response['confirmation_token'] = $confirmation_token;
		}
		return $response;
	}

	/**
	 * Project the selected page identity and sanitized review title when available.
	 *
	 * @param array<string,mixed> $stage Recorded stage facts evaluated by this boundary.
	 * @return array{page_id:int,title:string}|null
	 */
	private static function catalogue_page_review_response( array $stage ): ?array {
		$page_id  = 0;
		$snapshot = null;
		if ( 'use_existing' === $stage['choice']['kind'] ) {
			$page_id  = (int) $stage['choice']['page_id'];
			$snapshot = $stage['preconditions']['page'];
		} elseif ( 'preserve_current' === $stage['choice']['kind'] ) {
			$page_id  = (int) ( $stage['preconditions']['option']['value'] ?? 0 );
			$snapshot = $stage['preconditions']['page'];
		} elseif ( 'create_new' === $stage['choice']['kind'] && (int) ( $stage['creation']['page_id'] ?? 0 ) > 0 ) {
			$page_id  = (int) $stage['creation']['page_id'];
			$snapshot = $stage['creation']['snapshot'];
		}
		if ( $page_id < 1 || ! is_array( $snapshot ) || ! is_string( $snapshot['post_title'] ?? null ) ) {
			return null;
		}
		$title = trim( function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $snapshot['post_title'] ) : strip_tags( $snapshot['post_title'] ) );
		return array(
			'page_id' => $page_id,
			'title'   => Free_Library_Setup_Adoption_Page::bounded_title( $title ),
		);
	}

	/**
	 * Project the bounded terminal operation summary.
	 *
	 * @param array<string,mixed> $summary Terminal summary whose shape is checked or projected.
	 * @return array<string,mixed>
	 */
	private static function summary_response( array $summary ): array {
		return array(
			'before_fingerprint' => $summary['before_fingerprint'],
			'operation_id'       => $summary['operation_id'],
			'operation_revision' => $summary['operation_revision'],
			'plan_fingerprint'   => $summary['plan_fingerprint'],
			'preset_id'          => $summary['preset_id'],
			'reason_codes'       => $summary['reason_codes'],
			'status'             => $summary['status'],
			'target_fingerprint' => $summary['target_fingerprint'],
		);
	}

	/**
	 * Return sorted keys for exact shape comparisons.
	 *
	 * @param array<mixed> $value Input whose shape or representation is evaluated by this boundary.
	 * @return list<int|string>
	 */
	private static function sorted_keys( array $value ): array {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}

	/**
	 * Check whether this installation uses the unsupported multisite boundary.
	 *
	 * @return bool
	 */
	private static function multisite_unsupported() {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * Return the refusal for an operation already held by another execution.
	 *
	 * @return WP_Error
	 */
	private static function operation_busy() {
		return self::error( 'free_library_setup_adoption_operation_busy', __( 'The setup adoption operation is already in progress.', 'free-library' ), 409 );
	}

	/**
	 * Return the finite unavailable result without claiming a completed journal transition.
	 *
	 * @return WP_Error
	 */
	private static function unavailable() {
		return self::error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), 500 );
	}

	/**
	 * Build the existing operation error with its supplied code, message and HTTP status.
	 *
	 * @param string $code Existing operation-specific error code.
	 * @param string $message Already translated error message.
	 * @param int    $status Finite status selected for comparison, mutation or error reporting.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
