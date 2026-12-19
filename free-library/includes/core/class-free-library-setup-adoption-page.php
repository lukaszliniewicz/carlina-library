<?php
/**
 * Narrow executor for the separately confirmed catalogue-page stage.
 *
 * This class is deliberately not a generic WordPress page or option writer.
 * It owns only the Free Library page option and the private, deterministic
 * provenance marker used to recover an interrupted create operation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates page-option and provenance operations for setup adoption.
 */
final class Free_Library_Setup_Adoption_Page {
	const OPTION_NAME     = 'free_library_page_id';
	const PROVENANCE_META = '_free_library_setup_adoption_provenance';
	const SHORTCODE       = '[free_library]';
	const CANDIDATE_LIMIT = 200;

	/**
	 * Return published page candidates for setup adoption.
	 *
	 * Pages are read in bounded batches and the shortcode filter runs per
	 * batch, so a site with thousands of pages never materialises them all.
	 *
	 * @return array{schema_version:int,candidates:list<array{page_id:int,title:string}>,truncated:bool}|WP_Error
	 */
	public static function candidates(): array|WP_Error {
		if ( ! function_exists( 'get_pages' ) ) {
			return self::unavailable();
		}
		$batch_size = 100;
		$offset     = 0;
		$candidates = array();
		while ( count( $candidates ) <= self::CANDIDATE_LIMIT ) {
			try {
				$pages = get_pages(
					array(
						'post_status' => 'publish',
						'post_type'   => 'page',
						'sort_column' => 'post_title',
						'sort_order'  => 'ASC',
						'number'      => $batch_size,
						'offset'      => $offset,
					)
				);
			} catch ( Throwable $exception ) {
				return self::unavailable();
			}
			if ( ! is_array( $pages ) ) {
				return self::unavailable();
			}
			foreach ( $pages as $page ) {
				if ( $page->ID < 1 || 'page' !== $page->post_type || 'publish' !== $page->post_status || ! self::contains_catalogue_shortcode( $page->post_content ) ) {
					continue;
				}
				$candidates[] = array(
					'page_id' => (int) $page->ID,
					'title'   => self::bounded_title( $page->post_title ),
				);
				if ( count( $candidates ) > self::CANDIDATE_LIMIT ) {
					break 2;
				}
			}
			if ( count( $pages ) < $batch_size ) {
				break;
			}
			$offset += $batch_size;
		}
		return array(
			'schema_version' => 1,
			'candidates'     => array_slice( $candidates, 0, self::CANDIDATE_LIMIT ),
			'truncated'      => count( $candidates ) > self::CANDIDATE_LIMIT,
		);
	}

	/**
	 * Bound a display title to the client's 255 UTF-16-unit text validator.
	 *
	 * The byte cut guarantees the UTF-16 bound because every UTF-8 code point
	 * occupies at least one UTF-16 unit. Control characters the client rejects
	 * are removed, while tab, newline and carriage return stay.
	 *
	 * @param mixed $title Raw display title.
	 * @return string
	 */
	public static function bounded_title( $title ): string {
		if ( ! is_string( $title ) ) {
			return '';
		}
		$title = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $title ) : strip_tags( $title );
		$title = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $title );
		$title = trim( $title );
		if ( '' === $title ) {
			$title = function_exists( '__' ) ? __( '(no title)', 'free-library' ) : '(no title)';
		}
		return function_exists( 'mb_strcut' ) ? mb_strcut( $title, 0, 255, 'UTF-8' ) : substr( $title, 0, 255 );
	}

	/**
	 * Capture the exact page-stage preconditions for a prepared choice.
	 *
	 * @param array<string,mixed> $choice The page-choice data to prepare.
	 * @param string              $operation_id The operation identifier for this prepared stage.
	 * @param int                 $actor_user_id The WordPress user ID associated with this operation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function prepare( array $choice, string $operation_id, int $actor_user_id ): array|WP_Error {
		$valid = self::validate_choice( $choice );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}

		$page_snapshot = null;
		if ( 'preserve_current' === $choice['kind'] ) {
			if ( $option['exists'] && $option['value'] > 0 ) {
				$page_snapshot = self::read_page_snapshot( $option['value'] );
				if ( is_wp_error( $page_snapshot ) ) {
					return $page_snapshot;
				}
			}
		} elseif ( 'use_existing' === $choice['kind'] ) {
			$page_snapshot = self::read_usable_page_snapshot( $choice['page_id'] );
			if ( is_wp_error( $page_snapshot ) ) {
				return $page_snapshot;
			}
		}

		$creation = array(
			'marker'   => null,
			'page_id'  => null,
			'snapshot' => null,
		);
		if ( 'create_new' === $choice['kind'] ) {
			$marker   = 'fl_adopt_catalogue_' . substr( $operation_id, strlen( 'fl_adopt_' ) );
			$creation = array(
				'marker'   => $marker,
				'page_id'  => null,
				'snapshot' => self::creation_snapshot( $actor_user_id ),
			);
		}

		return array(
			'choice'        => $choice,
			'creation'      => $creation,
			'preconditions' => array(
				'option' => $option,
				'page'   => $page_snapshot,
			),
			'rollback'      => array(
				'reason_codes' => array(),
				'status'       => 'not_available',
			),
			'status'        => 'planned',
			'verification'  => array(
				'reason_codes' => array(),
				'status'       => 'not_started',
			),
		);
	}

	/**
	 * Execute or idempotently recover the prepared page choice.  Create
	 * operations are durably marked create_pending by the service before this
	 * method is called.
	 *
	 * @param array<string,mixed> $stage The prepared page stage.
	 * @param int                 $actor_user_id The WordPress user ID for the operation.
	 * @param bool                $allow_initial_create Whether this stage may create a new page.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function apply( array $stage, int $actor_user_id, bool $allow_initial_create = true ): array|WP_Error {
		$choice = $stage['choice'];
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		$preimage = $stage['preconditions']['option'];
		if ( 'preserve_current' === $choice['kind'] ) {
			if ( $option !== $preimage || ! self::same_recorded_page( $stage['preconditions']['page'] ) ) {
				return self::result( 'drifted', 'catalogue_page_drifted' );
			}
			return array(
				'changed'      => false,
				'status'       => 'verified',
				'reason_codes' => array( 'no_changes_required' ),
				'page_id'      => $option['value'],
			);
		}

		if ( 'use_existing' === $choice['kind'] ) {
			$page = self::read_usable_page_snapshot( $choice['page_id'] );
			if ( is_wp_error( $page ) || $page !== $stage['preconditions']['page'] ) {
				return self::result( 'drifted', 'catalogue_page_drifted' );
			}
			$desired = array(
				'exists' => true,
				'value'  => $choice['page_id'],
			);
			if ( $option !== $preimage && $option !== $desired ) {
				return self::result( 'drifted', 'catalogue_page_precondition_conflict' );
			}
			$changed = $preimage !== $desired;
			if ( $option !== $desired ) {
				$write = self::write_option( $option, $desired );
				if ( is_wp_error( $write ) ) {
					return $write;
				}
				$fresh = self::read_option();
				if ( is_wp_error( $fresh ) ) {
					return $fresh;
				}
				if ( $fresh !== $desired ) {
					return self::result( 'failed', 'catalogue_page_write_unverified' );
				}
				self::side_effects();
			}
			return array(
				'changed'      => $changed,
				'status'       => 'verified',
				'reason_codes' => array(),
				'page_id'      => $choice['page_id'],
			);
		}

		return self::apply_create_or_recover( $stage, $actor_user_id, $option, $allow_initial_create );
	}

	/**
	 * Resume a create operation after a process-death checkpoint.  The same
	 * method is intentionally idempotent for an already-created page/option.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to resume.
	 * @param int                 $actor_user_id The WordPress user ID for the operation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resume( array $stage, int $actor_user_id ): array|WP_Error {
		return self::apply( $stage, $actor_user_id, false );
	}

	/**
	 * Safely compensate a verified page stage.  The option is detached first;
	 * a created page is only drafted when its marker and snapshot still prove
	 * exclusive, unchanged provenance.  Nothing is deleted.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to roll back.
	 * @param int                 $actor_user_id The actor identifier retained in the rollback call contract.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function rollback( array $stage, int $actor_user_id ): array|WP_Error {
		if ( 'create_new' === $stage['choice']['kind'] && (int) ( $stage['creation']['page_id'] ?? 0 ) > 0 && function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', (int) $stage['creation']['page_id'] ) ) {
			return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page cannot be safely drafted by this user.', 'free-library' ), array( 'status' => 403 ) );
		}
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		$target   = array(
			'exists' => true,
			'value'  => self::resolved_page_id( $stage ),
		);
		$preimage = $stage['preconditions']['option'];
		if ( $target['value'] <= 0 || ( $option !== $target && $option !== $preimage ) ) {
			return self::result( 'drifted', 'catalogue_page_rollback_drifted' );
		}
		if ( $option === $target && $target !== $preimage ) {
			$write = self::write_option( $option, $preimage );
			if ( is_wp_error( $write ) ) {
				return $write;
			}
			$fresh = self::read_option();
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( $fresh !== $preimage ) {
				return self::result( 'failed', 'catalogue_page_write_unverified' );
			}
			self::side_effects();
		}

		if ( 'create_new' !== $stage['choice']['kind'] ) {
			return array(
				'status'       => 'verified',
				'reason_codes' => array(),
				'page_id'      => self::resolved_page_id( $stage ),
			);
		}

		$page_id = (int) $stage['creation']['page_id'];
		if ( $page_id < 1 || ! self::unique_provenance( $stage['creation']['marker'], $page_id ) ) {
			return self::result( 'drifted', 'catalogue_page_rollback_drifted' );
		}
		$snapshot = self::read_page_snapshot( $page_id );
		if ( is_wp_error( $snapshot ) || ! self::snapshot_matches_creation_except_status( $snapshot, $stage['creation']['snapshot'] ) || ! in_array( $snapshot['post_status'], array( 'publish', 'draft' ), true ) ) {
			return self::result( 'drifted', 'catalogue_page_rollback_drifted' );
		}
		if ( 'draft' === $snapshot['post_status'] ) {
			return array(
				'status'       => 'verified',
				'reason_codes' => array(),
				'page_id'      => $page_id,
			);
		}
		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page cannot be safely drafted by this user.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( ! function_exists( 'wp_update_post' ) ) {
			return self::unavailable();
		}
		$updated = wp_update_post(
			array(
				'ID'          => $page_id,
				'post_status' => 'draft',
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			return self::result( 'failed', 'catalogue_page_write_unverified' );
		}
		$fresh_page = self::read_page_snapshot( $page_id );
		if ( is_wp_error( $fresh_page ) || 'draft' !== $fresh_page['post_status'] ) {
			return self::result( 'failed', 'catalogue_page_write_unverified' );
		}
		return array(
			'status'       => 'verified',
			'reason_codes' => array(),
			'page_id'      => $page_id,
		);
	}

	/**
	 * Prove that an interrupted stage can be resumed without a third state.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to check.
	 * @return true|WP_Error
	 */
	public static function prove_resumable( array $stage ): bool|WP_Error {
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		$preimage = $stage['preconditions']['option'];
		$page_id  = self::resolved_page_id( $stage );
		if ( 'create_new' === $stage['choice']['kind'] && null === $stage['creation']['page_id'] && ! in_array( $stage['status'], array( 'planned', 'rolled_back' ), true ) ) {
			// The page may already exist while the stage checkpoint still has
			// no ID: resolve the unique provenance page before judging the
			// option, otherwise a completed option write looks like drift.
			$matches = self::find_provenance_pages( $stage['creation']['marker'] );
			if ( count( $matches ) !== 1 ) {
				return self::drift_error( 'catalogue_page_unresolved' );
			}
			$page_id = $matches[0];
		}
		if ( $option !== $preimage && ( $page_id < 1 || array(
			'exists' => true,
			'value'  => $page_id,
		) !== $option ) ) {
			return self::drift_error( 'catalogue_page_drifted' );
		}
		if ( 'create_new' === $stage['choice']['kind'] ) {
			if ( 'rolled_back' === $stage['status'] ) {
				$snapshot = $page_id > 0 ? self::read_page_snapshot( $page_id ) : self::unavailable();
				if ( is_wp_error( $snapshot ) || ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || ! self::snapshot_matches_creation_except_status( $snapshot, $stage['creation']['snapshot'] ) || 'draft' !== $snapshot['post_status'] ) {
					return self::drift_error( 'catalogue_page_rollback_drifted' );
				}
				return true;
			}
			if ( 'planned' === $stage['status'] ) {
				return $option === $preimage ? true : self::drift_error( 'catalogue_page_drifted' );
			}
			if ( null === $stage['creation']['page_id'] ) {
				// A create_pending row can only recover a uniquely marked
				// page.  Zero matches is unresolved, multiple is ambiguous.
				$matches = self::find_provenance_pages( $stage['creation']['marker'] );
				if ( count( $matches ) !== 1 ) {
					return self::drift_error( 'catalogue_page_unresolved' );
				}
				$page_id = $matches[0];
			} elseif ( ! self::unique_provenance( $stage['creation']['marker'], $page_id ) ) {
				return self::drift_error( 'catalogue_page_unresolved' );
			}
			if ( $page_id > 0 ) {
				$snapshot = self::read_page_snapshot( $page_id );
				if ( is_wp_error( $snapshot ) || ! self::snapshot_matches_creation( $snapshot, $stage['creation']['snapshot'] ) ) {
					return self::drift_error( 'catalogue_page_drifted' );
				}
			}
		} elseif ( $page_id > 0 && ! self::same_recorded_page( $stage['preconditions']['page'], $page_id ) ) {
			return self::drift_error( 'catalogue_page_drifted' );
		}
		return true;
	}

	/**
	 * Check whether the stage satisfies the rollback preconditions.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to check.
	 * @return true|WP_Error
	 */
	public static function prove_rollback( array $stage ): bool|WP_Error {
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		$page_id = self::resolved_page_id( $stage );
		if ( $page_id < 1 || array(
			'exists' => true,
			'value'  => $page_id,
		) !== $option ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		if ( 'create_new' === $stage['choice']['kind'] ) {
			$snapshot = self::read_page_snapshot( $page_id );
			if ( ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || is_wp_error( $snapshot ) || ! self::snapshot_matches_creation( $snapshot, $stage['creation']['snapshot'] ) ) {
				return self::drift_error( 'catalogue_page_rollback_drifted' );
			}
			if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $page_id ) ) {
				return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page cannot be safely drafted by this user.', 'free-library' ), array( 'status' => 403 ) );
			}
		}
		return true;
	}

	/**
	 * Prove the exact applied postcondition without requiring the caller to
	 * hold page rollback authority.  Finalization is available to any setup
	 * administrator, so this boundary deliberately performs no capability
	 * check and never writes the option or page.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to check.
	 * @return true|WP_Error
	 */
	public static function prove_applied( array $stage ): bool|WP_Error {
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}

		$choice = $stage['choice'];
		if ( 'preserve_current' === $choice['kind'] ) {
			if ( $option !== $stage['preconditions']['option'] || ! self::same_recorded_page( $stage['preconditions']['page'] ) ) {
				return self::drift_error( 'catalogue_page_drifted' );
			}
			return true;
		}

		$page_id = self::resolved_page_id( $stage );
		if ( $page_id < 1 || array(
			'exists' => true,
			'value'  => $page_id,
		) !== $option ) {
			return self::drift_error( 'catalogue_page_drifted' );
		}

		if ( 'use_existing' === $choice['kind'] ) {
			$snapshot = self::read_usable_page_snapshot( $page_id );
			return ! is_wp_error( $snapshot ) && $snapshot === $stage['preconditions']['page']
				? true
				: self::drift_error( 'catalogue_page_drifted' );
		}

		$snapshot = self::read_page_snapshot( $page_id );
		if ( is_wp_error( $snapshot ) || ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || ! self::snapshot_matches_creation( $snapshot, $stage['creation']['snapshot'] ) ) {
			return self::drift_error( 'catalogue_page_drifted' );
		}

		return true;
	}

	/**
	 * Prove a consumed rollback checkpoint. The option may already be at its
	 * exact preimage and a created page may already be the exact drafted
	 * postcondition; no third state is accepted.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to check.
	 * @return true|WP_Error
	 */
	public static function prove_rollback_resumable( array $stage ): bool|WP_Error {
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		$page_id = self::resolved_page_id( $stage );
		$target  = array(
			'exists' => true,
			'value'  => $page_id,
		);
		if ( $page_id < 1 || ( $option !== $target && $option !== $stage['preconditions']['option'] ) ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		if ( 'create_new' !== $stage['choice']['kind'] ) {
			return true;
		}
		$snapshot = self::read_page_snapshot( $page_id );
		if ( ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || is_wp_error( $snapshot ) || ! self::snapshot_matches_creation_except_status( $snapshot, $stage['creation']['snapshot'] ) || ! in_array( $snapshot['post_status'], array( 'publish', 'draft' ), true ) ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $page_id ) ) {
			return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page cannot be safely drafted by this user.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Check whether the stage matches the rolled-back postconditions.
	 *
	 * @param array<string,mixed> $stage The prepared page stage to check.
	 * @return true|WP_Error
	 */
	public static function prove_rolled_back( array $stage ): bool|WP_Error {
		$option = self::read_option();
		if ( is_wp_error( $option ) ) {
			return $option;
		}
		if ( $option !== $stage['preconditions']['option'] ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		if ( 'create_new' === $stage['choice']['kind'] ) {
			$page_id  = self::resolved_page_id( $stage );
			$snapshot = $page_id > 0 ? self::read_page_snapshot( $page_id ) : self::unavailable();
			if ( is_wp_error( $snapshot ) || ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || ! self::snapshot_matches_creation_except_status( $snapshot, $stage['creation']['snapshot'] ) || 'draft' !== $snapshot['post_status'] ) {
				return self::drift_error( 'catalogue_page_rollback_drifted' );
			}
			return true;
		}
		if ( 'preserve_current' === $stage['choice']['kind'] && ! self::same_recorded_page( $stage['preconditions']['page'] ) ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		if ( 'use_existing' === $stage['choice']['kind'] && $stage['preconditions']['option'] === array(
			'exists' => true,
			'value'  => $stage['choice']['page_id'],
		) && ! self::same_recorded_page( $stage['preconditions']['page'], $stage['choice']['page_id'] ) ) {
			return self::drift_error( 'catalogue_page_rollback_drifted' );
		}
		return true;
	}

	/**
	 * Validate the supplied page-choice data.
	 *
	 * @param array<string,mixed> $choice The page-choice data to validate.
	 * @return true|WP_Error
	 */
	public static function validate_choice( array $choice ): bool|WP_Error {
		$keys = array_keys( $choice );
		sort( $keys );
		if ( array( 'kind' ) !== $keys || ! in_array( $choice['kind'] ?? null, array( 'preserve_current', 'create_new' ), true ) ) {
			if ( array( 'kind', 'page_id' ) !== $keys || 'use_existing' !== ( $choice['kind'] ?? null ) || ! is_int( $choice['page_id'] ) || $choice['page_id'] < 1 ) {
				return new WP_Error( 'free_library_setup_adoption_invalid_command', __( 'The catalogue page choice is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		return true;
	}

	/**
	 * Check whether a value is a valid page snapshot.
	 *
	 * @param mixed $snapshot The value to check as a page snapshot.
	 * @return bool
	 */
	public static function valid_snapshot( $snapshot ): bool {
		if ( null === $snapshot ) {
			return true;
		}
		return is_array( $snapshot ) && array( 'post_author', 'post_content', 'post_name', 'post_status', 'post_title', 'post_type' ) === self::sorted_keys( $snapshot ) && is_int( $snapshot['post_author'] ) && is_string( $snapshot['post_content'] ) && is_string( $snapshot['post_name'] ) && is_string( $snapshot['post_status'] ) && is_string( $snapshot['post_title'] ) && is_string( $snapshot['post_type'] );
	}

	/**
	 * Check whether a value is a valid setup stage.
	 *
	 * @param mixed $state The value to check as a setup stage.
	 * @return bool
	 */
	public static function valid_stage( $state ): bool {
		if ( ! is_array( $state ) || array( 'choice', 'creation', 'preconditions', 'rollback', 'status', 'verification' ) !== self::sorted_keys( $state ) || ! is_array( $state['choice'] ) || is_wp_error( self::validate_choice( $state['choice'] ) ) || ! is_array( $state['creation'] ) || array( 'marker', 'page_id', 'snapshot' ) !== self::sorted_keys( $state['creation'] ) || ( null !== $state['creation']['marker'] && ! is_string( $state['creation']['marker'] ) ) || ( null !== $state['creation']['page_id'] && ( ! is_int( $state['creation']['page_id'] ) || $state['creation']['page_id'] < 1 ) ) || ! self::valid_snapshot( $state['creation']['snapshot'] ) || ! is_array( $state['preconditions'] ) || array( 'option', 'page' ) !== self::sorted_keys( $state['preconditions'] ) || ! self::valid_option_state( $state['preconditions']['option'] ) || ! self::valid_snapshot( $state['preconditions']['page'] ) || ! self::valid_lifecycle( $state['rollback'], array( 'not_available', 'available', 'pending', 'rolled_back', 'drifted' ) ) || ! self::valid_lifecycle( $state['verification'], array( 'not_started', 'verified', 'failed', 'drifted' ) ) || ! in_array( $state['status'], array( 'planned', 'create_pending', 'applying', 'verified', 'failed', 'rollback_pending', 'rolled_back', 'drifted' ), true ) ) {
			return false;
		}
		if ( 'create_new' === $state['choice']['kind'] && ( ! is_string( $state['creation']['marker'] ) || 1 !== preg_match( '/^fl_adopt_catalogue_[a-f0-9]{32}$/', $state['creation']['marker'] ) ) ) {
			return false;
		}
		if ( 'create_new' === $state['choice']['kind'] ) {
			if ( null !== $state['preconditions']['page'] ) {
				return false;
			}
		} elseif ( 'use_existing' === $state['choice']['kind'] ) {
			if ( null === $state['preconditions']['page'] || null !== $state['creation']['marker'] || null !== $state['creation']['page_id'] || null !== $state['creation']['snapshot'] ) {
				return false;
			}
		} elseif ( null !== $state['creation']['marker'] || null !== $state['creation']['page_id'] || null !== $state['creation']['snapshot'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Read the page identifier recorded in a setup stage.
	 *
	 * @param array<string,mixed> $stage The setup stage containing the page identifier.
	 * @return int
	 */
	public static function resolved_page_id( array $stage ): int {
		if ( 'use_existing' === $stage['choice']['kind'] ) {
			return (int) $stage['choice']['page_id'];
		}
		if ( 'preserve_current' === $stage['choice']['kind'] ) {
			return (int) ( $stage['preconditions']['option']['value'] ?? 0 );
		}
		return (int) ( $stage['creation']['page_id'] ?? 0 );
	}

	/**
	 * Read the current page-option state.
	 *
	 * @return array{exists:bool,value:int|null}|WP_Error
	 */
	public static function read_option(): array|WP_Error {
		global $wpdb;
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The table is WordPress's fixed options table; the name remains prepared.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM ' . self::options_table() . ' WHERE option_name = %s LIMIT 1', self::OPTION_NAME ), ARRAY_A );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		if ( self::db_error() ) {
			return self::unavailable();
		}
		if ( null === $row ) {
			return array(
				'exists' => false,
				'value'  => null,
			);
		}
		if ( ! is_array( $row ) || ! isset( $row['option_value'] ) || ! is_string( $row['option_value'] ) || ! preg_match( '/^\d+$/', $row['option_value'] ) ) {
			return self::unavailable();
		}
		$value = (int) $row['option_value'];
		return $value >= 0 ? array(
			'exists' => true,
			'value'  => $value,
		) : self::unavailable();
	}

	/**
	 * Check whether a value has the expected page-option state shape.
	 *
	 * @param mixed $state The value to check as a page-option state.
	 * @return bool
	 */
	private static function valid_option_state( $state ): bool {
		return is_array( $state ) && array( 'exists', 'value' ) === self::sorted_keys( $state ) && is_bool( $state['exists'] ) && ( ! $state['exists'] ? null === $state['value'] : is_int( $state['value'] ) && $state['value'] >= 0 );
	}

	/**
	 * Read a snapshot for a page eligible for setup adoption.
	 *
	 * @param int $page_id The page identifier to inspect.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function read_usable_page_snapshot( int $page_id ): array|WP_Error {
		$snapshot = self::read_page_snapshot( $page_id );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		if ( 'page' !== $snapshot['post_type'] || 'publish' !== $snapshot['post_status'] || ! self::contains_catalogue_shortcode( $snapshot['post_content'] ) ) {
			return new WP_Error( 'free_library_setup_adoption_catalogue_page_drifted', __( 'The selected page is not a published Free Library catalogue page.', 'free-library' ), array( 'status' => 409 ) );
		}
		return $snapshot;
	}

	/**
	 * Read the fields used to identify a page snapshot.
	 *
	 * @param int $page_id The page identifier to inspect.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function read_page_snapshot( int $page_id ): array|WP_Error {
		if ( $page_id < 1 || ! function_exists( 'get_post' ) ) {
			return self::unavailable();
		}
		$post = get_post( $page_id );
		if ( ! is_object( $post ) || (int) $post->ID !== $page_id ) {
			return new WP_Error( 'free_library_setup_adoption_catalogue_page_drifted', __( 'The catalogue page could not be verified.', 'free-library' ), array( 'status' => 409 ) );
		}
		return self::snapshot_from_post( $post );
	}

	/**
	 * Extract the snapshot fields from a post object.
	 *
	 * @param object $post The post object to snapshot.
	 * @return array<string,mixed>
	 */
	private static function snapshot_from_post( $post ): array {
		return array(
			'post_author'  => (int) ( $post->post_author ?? 0 ),
			'post_content' => (string) ( $post->post_content ?? '' ),
			'post_name'    => (string) ( $post->post_name ?? '' ),
			'post_status'  => (string) ( $post->post_status ?? '' ),
			'post_title'   => (string) ( $post->post_title ?? '' ),
			'post_type'    => (string) ( $post->post_type ?? '' ),
		);
	}

	/**
	 * Build the expected snapshot fields for a created page.
	 *
	 * @param int $actor The actor identifier recorded for page creation.
	 * @return array<string,mixed>
	 */
	private static function creation_snapshot( int $actor ): array {
		return array(
			'post_author'  => $actor,
			'post_content' => self::SHORTCODE,
			'post_name'    => '',
			'post_status'  => 'publish',
			'post_title'   => function_exists( '__' ) ? __( 'Catalogue', 'free-library' ) : 'Catalogue',
			'post_type'    => 'page',
		);
	}

	/**
	 * Apply or recover page creation for a prepared stage.
	 *
	 * @param array<string,mixed> $stage The prepared page stage.
	 * @param int                 $actor The actor identifier recorded for page creation.
	 * @param array<string,mixed> $option The option state observed during preparation.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function apply_create( array $stage, int $actor, array $option ): array|WP_Error {
		$snapshot = $stage['creation']['snapshot'];
		if ( $snapshot['post_author'] !== $actor ) {
			return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page actor changed.', 'free-library' ), array( 'status' => 403 ) );
		}
		$page_id = (int) ( $stage['creation']['page_id'] ?? 0 );
		if ( $page_id < 1 ) {
			$matches = self::find_provenance_pages( $stage['creation']['marker'] );
			if ( count( $matches ) !== 1 ) {
				return self::result( 'drifted', 'catalogue_page_unresolved' );
			}
			$page_id = $matches[0];
		}
		if ( $page_id < 1 ) {
			return self::result( 'failed', 'catalogue_page_unresolved' );
		}
		$page = self::read_page_snapshot( $page_id );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! self::unique_provenance( $stage['creation']['marker'], $page_id ) || ! self::snapshot_matches_creation( $page, $snapshot ) ) {
			return self::result( 'drifted', 'catalogue_page_drifted' );
		}
		$desired  = array(
			'exists' => true,
			'value'  => $page_id,
		);
		$preimage = $stage['preconditions']['option'];
		if ( $option !== $preimage && $option !== $desired ) {
			return self::result( 'drifted', 'catalogue_page_precondition_conflict' );
		}
		if ( $option !== $desired ) {
			$write = self::write_option( $option, $desired );
			if ( is_wp_error( $write ) ) {
				return $write;
			}
			$fresh = self::read_option();
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( $fresh !== $desired ) {
				return self::result( 'failed', 'catalogue_page_write_unverified' );
			}
			self::side_effects();
		}
		return array(
			'changed'       => true,
			'page_snapshot' => $page,
			'status'        => 'verified',
			'reason_codes'  => array(),
			'page_id'       => $page_id,
		);
	}

	/**
	 * Create a page and record its setup provenance.
	 *
	 * @param array<string,mixed> $stage The prepared page stage.
	 * @param int                 $actor The actor identifier recorded for page creation.
	 * @param array<string,mixed> $option The option state observed during preparation.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function create_page( array $stage, int $actor, array $option ): array|WP_Error {
		// Creation is deliberately performed only after the service has
		// persisted the create_pending checkpoint.
		if ( ! function_exists( 'wp_insert_post' ) || ! function_exists( 'update_post_meta' ) ) {
			return self::unavailable();
		}
		if ( function_exists( 'current_user_can' ) && ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'publish_pages' ) ) ) {
			return new WP_Error( 'free_library_setup_adoption_page_forbidden', __( 'The catalogue page cannot be published by this user.', 'free-library' ), array( 'status' => 403 ) );
		}
		$snapshot = $stage['creation']['snapshot'];
		$post_id  = wp_insert_post(
			array(
				'post_author'  => $actor,
				'post_content' => $snapshot['post_content'],
				'post_status'  => $snapshot['post_status'],
				'post_title'   => $snapshot['post_title'],
				'post_type'    => 'page',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return self::result( 'failed', 'catalogue_page_write_unverified' );
		}
		$post_id = (int) $post_id;
		if ( false === update_post_meta( $post_id, self::PROVENANCE_META, $stage['creation']['marker'] ) ) {
			return self::result( 'failed', 'catalogue_page_unresolved' );
		}
		$page = self::read_page_snapshot( $post_id );
		if ( is_wp_error( $page ) || ! self::snapshot_matches_creation( $page, $snapshot ) || ! self::unique_provenance( $stage['creation']['marker'], $post_id ) ) {
			return self::result( 'drifted', 'catalogue_page_drifted' );
		}
		return self::apply_create( array_replace_recursive( $stage, array( 'creation' => array( 'page_id' => $post_id ) ) ), $actor, $option );
	}

	/**
	 * Create or recover a page for the prepared stage.
	 *
	 * @param array<string,mixed> $stage The prepared page stage.
	 * @param int                 $actor The actor identifier recorded for page creation.
	 * @param array<string,mixed> $option The option state observed during preparation.
	 * @param bool                $allow_initial_create Whether this stage may create a new page.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function apply_create_or_recover( array $stage, int $actor, array $option, bool $allow_initial_create ): array|WP_Error {
		if ( (int) ( $stage['creation']['page_id'] ?? 0 ) > 0 ) {
			return self::apply_create( $stage, $actor, $option );
		}
		$matches = self::find_provenance_pages( $stage['creation']['marker'] );
		if ( count( $matches ) === 1 ) {
			return self::apply_create( array_replace_recursive( $stage, array( 'creation' => array( 'page_id' => $matches[0] ) ) ), $actor, $option );
		}
		if ( count( $matches ) > 1 ) {
			return self::result( 'drifted', 'catalogue_page_unresolved' );
		}
		return $allow_initial_create ? self::create_page( $stage, $actor, $option ) : self::result( 'drifted', 'catalogue_page_unresolved' );
	}

	/**
	 * Compare a page snapshot with the expected creation fields.
	 *
	 * @param array<string,mixed> $snapshot The page snapshot to compare.
	 * @param array<string,mixed> $expected The expected creation snapshot.
	 * @return bool
	 */
	private static function snapshot_matches_creation( array $snapshot, array $expected ): bool {
		$keys = array( 'post_author', 'post_content', 'post_status', 'post_title', 'post_type' );
		if ( '' !== $expected['post_name'] ) {
			$keys[] = 'post_name';
		}
		foreach ( $keys as $key ) {
			if ( $snapshot[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare creation snapshots without considering post status.
	 *
	 * @param array<string,mixed> $snapshot The page snapshot to compare.
	 * @param array<string,mixed> $expected The expected creation snapshot.
	 * @return bool
	 */
	private static function snapshot_matches_creation_except_status( array $snapshot, array $expected ): bool {
		$keys = array( 'post_author', 'post_content', 'post_title', 'post_type' );
		if ( '' !== $expected['post_name'] ) {
			$keys[] = 'post_name';
		}
		foreach ( $keys as $key ) {
			if ( $snapshot[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether a recorded page matches the supplied page identifier.
	 *
	 * @param array<string,mixed>|null $recorded The recorded page value.
	 * @param ?int                     $page_id The page identifier to compare with the recorded value.
	 * @return bool
	 */
	private static function same_recorded_page( $recorded, ?int $page_id = null ): bool {
		if ( null === $recorded ) {
			return true;
		}
		if ( ! self::valid_snapshot( $recorded ) ) {
			return false;
		}
		if ( null === $page_id ) {
			$option = self::read_option();
			if ( is_wp_error( $option ) || ! $option['exists'] || $option['value'] < 1 ) {
				return false;
			}
			$page_id = $option['value'];
		}
		$current = self::read_page_snapshot( $page_id );
		return ! is_wp_error( $current ) && $current === $recorded;
	}

	/**
	 * Find page identifiers associated with the provenance marker.
	 *
	 * @param string $marker The provenance marker to find.
	 * @return list<int>
	 */
	private static function find_provenance_pages( string $marker ): array {
		if ( '' === $marker || ! function_exists( 'get_posts' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'meta_key'       => self::PROVENANCE_META,
				'meta_value'     => $marker,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'post_type'      => 'page',
				'posts_per_page' => 3,
			)
		);
		$ids   = array();
		foreach ( $posts as $post ) {
			$id = (int) $post->ID;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Check whether the marker uniquely identifies the supplied page.
	 *
	 * @param string $marker The provenance marker to check.
	 * @param int    $page_id The page identifier to match against the marker.
	 * @return bool
	 */
	private static function unique_provenance( string $marker, int $page_id ): bool {
		$matches = self::find_provenance_pages( $marker );
		return 1 === count( $matches ) && $matches[0] === $page_id;
	}

	/**
	 * Check whether content contains the catalogue shortcode.
	 *
	 * @param string $content The post content to inspect.
	 * @return bool
	 */
	private static function contains_catalogue_shortcode( string $content ): bool {
		if ( function_exists( 'has_shortcode' ) ) {
			return has_shortcode( $content, trim( self::SHORTCODE, '[]' ) );
		}
		return 1 === preg_match( '/\[free_library(?:\s[^\]]*)?\]/', $content );
	}

	/**
	 * Write the option only when its current state matches the expected state.
	 *
	 * @param array{exists:bool,value:int|null} $expected The option state required before the write.
	 * @param array{exists:bool,value:int|null} $desired The option state to write.
	 * @return bool|WP_Error
	 */
	private static function write_option( array $expected, array $desired ): bool|WP_Error {
		global $wpdb;
		self::invalidate_option_cache();
		self::clear_db_error();
		try {
			if ( ! $expected['exists'] && $desired['exists'] ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed WordPress options table; values and name are prepared.
				$result = $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::options_table() . " (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION_NAME, (string) $desired['value'] ) );
			} elseif ( $desired['exists'] ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed WordPress options table; values and name are prepared.
				$result = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::options_table() . ' SET option_value = %s, autoload = \'no\' WHERE option_name = %s AND BINARY option_value = BINARY %s', (string) $desired['value'], self::OPTION_NAME, (string) $expected['value'] ) );
			} else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed WordPress options table; name and expected value are prepared.
				$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::options_table() . ' WHERE option_name = %s AND BINARY option_value = BINARY %s', self::OPTION_NAME, (string) $expected['value'] ) );
			}
		} catch ( Throwable $exception ) {
			self::invalidate_option_cache();
			return self::unavailable();
		}
		self::invalidate_option_cache();
		return false === $result ? self::unavailable() : true;
	}

	/**
	 * Apply side effects associated with a page-option change.
	 *
	 * @return void
	 */
	private static function side_effects(): void {
		self::invalidate_option_cache();
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
		if ( function_exists( 'update_option' ) ) {
			update_option( 'free_library_needs_flush', 'true' );
		}
	}

	/**
	 * Clear cached values associated with the page option.
	 *
	 * @return void
	 */
	private static function invalidate_option_cache(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Create a conflict error for page-stage drift.
	 *
	 * @param string $reason The reason associated with the detected drift.
	 * @return WP_Error
	 */
	private static function drift_error( string $reason ): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_' . $reason, __( 'The catalogue page changed and cannot be safely continued.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Create an error for an unavailable page operation.
	 *
	 * @return WP_Error
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Build a page-operation result from the supplied status and reason.
	 *
	 * @param string $status The operation status to include in the result.
	 * @param string $reason The operation reason to include in the result.
	 * @return array<string,mixed>
	 */
	private static function result( string $status, string $reason ): array {
		return array(
			'status'       => $status,
			'reason_codes' => array( $reason ),
		);
	}

	/**
	 * Check whether a value matches one of the allowed lifecycle statuses.
	 *
	 * @param mixed $value The value to compare with the allowed statuses.
	 * @param array $statuses The lifecycle statuses allowed for this check.
	 * @phpstan-param list<string> $statuses The lifecycle statuses allowed for this check.
	 * @return bool
	 */
	private static function valid_lifecycle( $value, array $statuses ): bool {
		if ( ! is_array( $value ) || array( 'reason_codes', 'status' ) !== self::sorted_keys( $value ) || ! in_array( $value['status'], $statuses, true ) || ! is_array( $value['reason_codes'] ) || $value['reason_codes'] !== array_values( array_unique( $value['reason_codes'], SORT_STRING ) ) ) {
			return false;
		}
		$sorted = $value['reason_codes'];
		sort( $sorted, SORT_STRING );
		if ( $sorted !== $value['reason_codes'] ) {
			return false;
		}
		foreach ( $value['reason_codes'] as $reason_code ) {
			if ( ! is_string( $reason_code ) || ! in_array( $reason_code, array( 'catalogue_page_drifted', 'catalogue_page_precondition_conflict', 'catalogue_page_rollback_drifted', 'catalogue_page_unresolved', 'catalogue_page_write_unverified', 'no_changes_required', 'verification_failed' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Return the keys of an array in sorted order.
	 *
	 * @param array<string,mixed> $value The array whose keys are to be sorted.
	 * @return list<int|string>
	 */
	private static function sorted_keys( array $value ): array {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}

	/**
	 * Return the WordPress options table name.
	 *
	 * @return string
	 */
	private static function options_table(): string {
		global $wpdb;
		return isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options ? $wpdb->options : $wpdb->prefix . 'options';
	}

	/**
	 * Reset the last-error field on the global database object.
	 *
	 * @return void
	 */
	private static function clear_db_error(): void {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Check whether the global database object reports an error.
	 *
	 * @return bool
	 */
	private static function db_error(): bool {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}
}
