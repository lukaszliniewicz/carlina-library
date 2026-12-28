<?php
/**
 * Preparation and execution boundary for the separately confirmed role stage.
 *
 * This class owns the bounded existing-role read/mutation boundary for the
 * role stage.  It derives its assignment vocabulary from the metadata-only
 * preset contract, reads only the static Free Library capability vocabulary,
 * and keeps role capability preimages private to the adoption journal.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preparation, execution and finite proof helpers for the existing-role stage.
 */
final class Free_Library_Setup_Adoption_Role_Capability {
	const SCHEMA_VERSION       = 1;
	const ROLE_CANDIDATE_LIMIT = 64;
	const ASSIGNMENT_LIMIT     = 8;

	/**
	 * Return the bounded role choices for one preset other than the host-managed one.
	 *
	 * @param mixed $preset_id Preset identifier selecting the fixed semantic contract.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function candidates( $preset_id ) {
		$templates = self::templates_for_preset( $preset_id );
		if ( is_wp_error( $templates ) ) {
			return $templates;
		}

		$role_data = self::read_roles();
		if ( is_wp_error( $role_data ) ) {
			return $role_data;
		}

		$assignments = array();
		foreach ( $templates as $assignment_key => $template ) {
			$suggested_role_slug = self::suggested_role_slug( $assignment_key, $role_data['roles'] );
			$assignments[]       = array(
				'assignment_key'      => $assignment_key,
				'template'            => $template,
				'suggested_role_slug' => $suggested_role_slug,
				'roles'               => $role_data['roles'],
			);
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'preset_id'      => $preset_id,
			'assignments'    => $assignments,
			'truncated'      => $role_data['truncated'],
			'summary'        => array(
				'assignments' => count( $assignments ),
				'roles'       => count( $role_data['roles'] ),
			),
		);
	}

	/**
	 * Capture a private, review-only role stage from exact administrator
	 * assignments.  No caller-supplied template or capability is accepted.
	 *
	 * @param mixed $preset_id Preset identifier selecting the fixed semantic contract.
	 * @param mixed $role_assignments Administrator-selected assignment keys and existing role slugs requiring admission.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function prepare( $preset_id, $role_assignments ) {
		$templates = self::templates_for_preset( $preset_id );
		if ( is_wp_error( $templates ) ) {
			return $templates;
		}
		if ( ! self::is_list( $role_assignments ) || count( $role_assignments ) !== count( $templates ) || count( $role_assignments ) > self::ASSIGNMENT_LIMIT ) {
			return self::invalid_command();
		}

		// Selection is revalidated against the complete registry: the bounded
		// candidate list is a response limit, not an existence universe.
		$role_data = self::read_roles( false );
		if ( is_wp_error( $role_data ) ) {
			return $role_data;
		}
		$roles         = $role_data['roles'];
		$roles_by_slug = array();
		foreach ( $roles as $role ) {
			$roles_by_slug[ $role['role_slug'] ] = $role;
		}

		$expected_keys     = array_keys( $templates );
		$seen_assignments  = array();
		$seen_roles        = array();
		$stage_assignments = array();
		foreach ( $role_assignments as $assignment ) {
			if ( ! is_array( $assignment ) || array( 'assignment_key', 'role_slug' ) !== self::sorted_keys( $assignment ) || ! is_string( $assignment['assignment_key'] ) || ! is_string( $assignment['role_slug'] ) ) {
				return self::invalid_command();
			}
			$assignment_key = $assignment['assignment_key'];
			$role_slug      = $assignment['role_slug'];
			if ( ! in_array( $assignment_key, $expected_keys, true ) || isset( $seen_assignments[ $assignment_key ] ) || isset( $seen_roles[ $role_slug ] ) || ! isset( $roles_by_slug[ $role_slug ] ) ) {
				return self::invalid_command();
			}
			$seen_assignments[ $assignment_key ] = true;
			$seen_roles[ $role_slug ]            = true;

			$snapshot = self::read_capability_snapshot( $role_slug, $templates[ $assignment_key ] );
			if ( is_wp_error( $snapshot ) ) {
				return $snapshot;
			}
			$stage_assignments[] = array(
				'assignment_key' => $assignment_key,
				'role_slug'      => $role_slug,
				'role_name'      => $roles_by_slug[ $role_slug ]['role_name'],
				'template'       => $templates[ $assignment_key ],
				'preconditions'  => array( 'capabilities' => $snapshot['preconditions'] ),
				'target'         => array( 'capabilities' => $snapshot['target'] ),
				'additions'      => $snapshot['additions'],
				'progress'       => self::empty_progress(),
				'summary'        => array( 'additions' => count( $snapshot['additions'] ) ),
				'rollback'       => array(
					'reason_codes' => array(),
					'status'       => 'not_available',
				),
				'status'         => 'planned',
				'verification'   => array(
					'reason_codes' => array(),
					'status'       => 'not_started',
				),
			);
		}
		if ( array_keys( $seen_assignments ) !== $expected_keys ) {
			return self::invalid_command();
		}

		$additions = 0;
		foreach ( $stage_assignments as $assignment ) {
			$additions += count( $assignment['additions'] );
		}
		return array(
			'assignments'  => $stage_assignments,
			'rollback'     => array(
				'reason_codes' => array(),
				'status'       => 'not_available',
			),
			'status'       => 'planned',
			'summary'      => array(
				'assignments' => count( $stage_assignments ),
				'additions'   => $additions,
			),
			'verification' => array(
				'reason_codes' => array(),
				'status'       => 'not_started',
			),
		);
	}

	/**
	 * Validate the private role stage persisted in a version-three operation.
	 *
	 * @param mixed $stage Recorded role or page stage evaluated by this boundary.
	 * @return bool
	 */
	public static function valid_stage( $stage ): bool {
		if ( ! is_array( $stage ) || array( 'assignments', 'rollback', 'status', 'summary', 'verification' ) !== self::sorted_keys( $stage ) || ! self::is_list( $stage['assignments'] ) || count( $stage['assignments'] ) < 1 || count( $stage['assignments'] ) > self::ASSIGNMENT_LIMIT || ! self::valid_lifecycle( $stage['rollback'], array( 'not_available', 'available', 'pending', 'rolled_back', 'drifted' ) ) || ! self::valid_lifecycle( $stage['verification'], array( 'not_started', 'verified', 'failed', 'drifted' ) ) || ! in_array( $stage['status'], array( 'planned', 'applying', 'verified', 'rollback_pending', 'rolled_back', 'drifted' ), true ) || ! is_array( $stage['summary'] ) || array( 'additions', 'assignments' ) !== self::sorted_keys( $stage['summary'] ) || ! self::bounded_int( $stage['summary']['assignments'] ) || ! self::bounded_int( $stage['summary']['additions'] ) ) {
			return false;
		}
		$assignment_keys = array();
		$role_slugs      = array();
		$addition_count  = 0;
		foreach ( $stage['assignments'] as $assignment ) {
			if ( ! is_array( $assignment ) || array( 'additions', 'assignment_key', 'preconditions', 'progress', 'role_name', 'role_slug', 'rollback', 'status', 'summary', 'target', 'template', 'verification' ) !== self::sorted_keys( $assignment ) || ! is_string( $assignment['assignment_key'] ) || ! self::safe_slug( $assignment['assignment_key'] ) || isset( $assignment_keys[ $assignment['assignment_key'] ] ) || ! is_string( $assignment['role_slug'] ) || ! self::safe_slug( $assignment['role_slug'] ) || isset( $role_slugs[ $assignment['role_slug'] ] ) || ! is_string( $assignment['role_name'] ) || '' === $assignment['role_name'] || strlen( $assignment['role_name'] ) > 255 || ! is_string( $assignment['template'] ) || ! self::known_template( $assignment['template'] ) || ! self::valid_capability_state( $assignment['preconditions'], $assignment['template'] ) || ! self::valid_capability_target( $assignment['target'], $assignment['template'] ) || ! self::valid_additions( $assignment['additions'], $assignment['preconditions'], $assignment['target'] ) || ! self::valid_progress( $assignment['progress'], $assignment['additions'] ) || ! self::valid_lifecycle( $assignment['rollback'], array( 'not_available', 'available', 'pending', 'rolled_back', 'drifted' ) ) || ! in_array( $assignment['status'], array( 'planned', 'applying', 'verified', 'rollback_pending', 'rolled_back', 'drifted' ), true ) || ! self::valid_lifecycle( $assignment['verification'], array( 'not_started', 'verified', 'failed', 'drifted' ) ) || ! is_array( $assignment['summary'] ) || array( 'additions' ) !== self::sorted_keys( $assignment['summary'] ) || ! self::bounded_int( $assignment['summary']['additions'] ) ) {
				return false;
			}
			$assignment_keys[ $assignment['assignment_key'] ] = true;
			$role_slugs[ $assignment['role_slug'] ]           = true;
			$addition_count                                  += count( $assignment['additions'] );
		}
		return $addition_count === $stage['summary']['additions'] && count( $stage['assignments'] ) === $stage['summary']['assignments'];
	}

	/**
	 * Prove the current state for a finite role-stage checkpoint before drift
	 * archival.  This helper only returns a bounded mismatch count; it never
	 * exposes capability names or decides whether an operation may be archived.
	 *
	 * @param mixed $stage Recorded role or page stage evaluated by this boundary.
	 * @param mixed $mode Finite checkpoint mode selecting which capability state to reprove.
	 * @return array{drift_count:0|1|2}|WP_Error
	 */
	public static function prove_archive_state( $stage, $mode ) {
		if ( ! self::valid_stage( $stage ) || ! is_string( $mode ) || ! in_array( $mode, array( 'planned', 'applying', 'verified', 'rollback_pending', 'rolled_back' ), true ) ) {
			return self::unavailable();
		}

		$drift_count = 0;
		foreach ( $stage['assignments'] as $assignment ) {
			$preconditions = $assignment['preconditions']['capabilities'];
			$target        = $assignment['target']['capabilities'];
			$progress      = $assignment['progress'];
			if ( 'applying' === $mode && null !== $progress['in_flight'] && in_array( $progress['in_flight'], $progress['completed'], true ) ) {
				return self::unavailable();
			}

			foreach ( array_keys( $target ) as $capability ) {
				try {
					$current = self::read_capability_state( $assignment['role_slug'], $capability );
				} catch ( Throwable $exception ) {
					return self::unavailable();
				}
				if ( is_wp_error( $current ) || ! in_array( $current, array( 'absent', 'false', 'true' ), true ) ) {
					return self::unavailable();
				}

				$allowed = array( $preconditions[ $capability ] );
				if ( 'verified' === $mode ) {
					$allowed = array( $target[ $capability ] );
				} elseif ( 'applying' === $mode ) {
					if ( $progress['in_flight'] === $capability ) {
						$allowed = array( $preconditions[ $capability ], $target[ $capability ] );
					} elseif ( in_array( $capability, $progress['completed'], true ) ) {
						$allowed = array( $target[ $capability ] );
					}
				} elseif ( 'rollback_pending' === $mode ) {
					if ( $progress['in_flight'] === $capability ) {
						$allowed = array( $preconditions[ $capability ], $target[ $capability ] );
					} elseif ( in_array( $capability, $progress['changed'], true ) && ! in_array( $capability, $progress['restored'], true ) ) {
						$allowed = array( $target[ $capability ] );
					}
				}

				if ( ! in_array( $current, $allowed, true ) ) {
					$drift_count = min( 2, $drift_count + 1 );
				}
			}
		}

		return array( 'drift_count' => $drift_count );
	}

	/**
	 * Prove that every selected capability is at its recorded target after a
	 * successful role stage.  The semantic name keeps finalization separate
	 * from the broader drift-archive counting contract.
	 *
	 * @param mixed $stage Recorded role or page stage evaluated by this boundary.
	 * @return true|WP_Error
	 */
	public static function prove_verified( $stage ): bool|WP_Error {
		if ( ! self::stable_terminal_stage( $stage, 'verified', 'available', 'verified' ) ) {
			return self::unavailable();
		}
		$proof = self::prove_archive_state( $stage, 'verified' );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
		return 0 === $proof['drift_count']
			? true
			: self::drift_error();
	}

	/**
	 * Prove that every selected capability is back at its recorded preimage
	 * after compensation.  This is read-only and never grants or removes a
	 * capability.
	 *
	 * @param mixed $stage Recorded role or page stage evaluated by this boundary.
	 * @return true|WP_Error
	 */
	public static function prove_compensated( $stage ): bool|WP_Error {
		if ( ! self::stable_terminal_stage( $stage, 'rolled_back', 'rolled_back', 'verified' ) ) {
			return self::unavailable();
		}
		$proof = self::prove_archive_state( $stage, 'rolled_back' );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
		return 0 === $proof['drift_count']
			? true
			: self::drift_error();
	}

	/**
	 * Require matching terminal statuses and completed or restored progress.
	 *
	 * @param mixed  $stage Recorded role or page stage evaluated by this boundary.
	 * @param string $status Required finite stage or plan-step status.
	 * @param string $rollback_status Required finite rollback status.
	 * @param string $verification_status Required finite verification status.
	 * @return bool
	 */
	private static function stable_terminal_stage( $stage, string $status, string $rollback_status, string $verification_status ): bool {
		if ( ! self::valid_stage( $stage ) || $stage['status'] !== $status || $stage['rollback']['status'] !== $rollback_status || $stage['verification']['status'] !== $verification_status ) {
			return false;
		}
		foreach ( $stage['assignments'] as $assignment ) {
			if ( $assignment['status'] !== $status ) {
				return false;
			}
			$progress = $assignment['progress'];
			if ( null !== $progress['in_flight'] ) {
				return false;
			}
			if ( 'verified' === $status ) {
				if ( $progress['completed'] !== $assignment['additions'] || $progress['changed'] !== $assignment['additions'] || array() !== $progress['restored'] ) {
					return false;
				}
			} elseif ( $progress['completed'] !== $progress['changed'] || ( array_reverse( $progress['changed'] ) ) !== ( $progress['restored'] ) ) {
				// A planned no-write reversal has empty progress; a failed
				// apply may have changed only a prefix. Both are safe only
				// when every recorded change is restored in reverse order.
				return false;
			}
		}
		return true;
	}

	/**
	 * Return the finite refusal for changed role-capability state.
	 *
	 * @return WP_Error
	 */
	private static function drift_error(): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_role_capability_drifted', __( 'The selected role capabilities changed. Reload and create a fresh adoption preview.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Validate that a private stage still uses the exact assignment keys and
	 * fixed templates declared by its selected preset.
	 *
	 * @param mixed $stage Recorded role or page stage evaluated by this boundary.
	 * @param mixed $preset_id Preset identifier selecting the fixed semantic contract.
	 * @return bool
	 */
	public static function valid_stage_for_preset( $stage, $preset_id ): bool {
		if ( ! self::valid_stage( $stage ) ) {
			return false;
		}
		$templates = self::templates_for_preset( $preset_id );
		if ( is_wp_error( $templates ) || count( $stage['assignments'] ) !== count( $templates ) ) {
			return false;
		}
		foreach ( $stage['assignments'] as $index => $assignment ) {
			$assignment_key = array_keys( $templates )[ $index ] ?? null;
			if ( $assignment_key !== $assignment['assignment_key'] || $templates[ $assignment_key ] !== $assignment['template'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Return the redacted public representation of a prepared stage.
	 *
	 * @param array<string,mixed> $stage Recorded role or page stage evaluated by this boundary.
	 * @return array<string,mixed>
	 */
	public static function public_stage( array $stage ): array {
		$assignments = array();
		foreach ( $stage['assignments'] as $assignment ) {
			$assignments[] = array(
				'assignment_key' => $assignment['assignment_key'],
				'role_slug'      => $assignment['role_slug'],
				'role_name'      => $assignment['role_name'],
				'template'       => $assignment['template'],
				'additions'      => $assignment['additions'],
				'progress'       => self::public_progress( $assignment['progress'], $assignment['additions'] ),
				'summary'        => $assignment['summary'],
				'status'         => $assignment['status'],
				'verification'   => $assignment['verification'],
			);
		}
		return array(
			'assignments'  => $assignments,
			'rollback'     => $stage['rollback'],
			'status'       => $stage['status'],
			'summary'      => $stage['summary'],
			'verification' => $stage['verification'],
		);
	}

	/**
	 * Validate the semantic target stored alongside a private stage.
	 *
	 * @param mixed $target Recorded semantic target evaluated against the supplied stage or preset.
	 * @return bool
	 */
	public static function valid_target( $target ): bool {
		if ( ! is_array( $target ) || array( 'assignments', 'summary' ) !== self::sorted_keys( $target ) || ! self::is_list( $target['assignments'] ) || ! is_array( $target['summary'] ) || array( 'additions', 'assignments' ) !== self::sorted_keys( $target['summary'] ) || ! self::bounded_int( $target['summary']['assignments'] ) || ! self::bounded_int( $target['summary']['additions'] ) ) {
			return false;
		}
		$assignment_keys = array();
		$roles           = array();
		$addition_count  = 0;
		foreach ( $target['assignments'] as $assignment ) {
			if ( ! is_array( $assignment ) || array( 'additions', 'assignment_key', 'role_name', 'role_slug', 'summary', 'template' ) !== self::sorted_keys( $assignment ) || ! self::safe_slug( $assignment['assignment_key'] ) || isset( $assignment_keys[ $assignment['assignment_key'] ] ) || ! self::safe_slug( $assignment['role_slug'] ) || isset( $roles[ $assignment['role_slug'] ] ) || ! is_string( $assignment['role_name'] ) || '' === $assignment['role_name'] || strlen( $assignment['role_name'] ) > 255 || ! self::known_template( $assignment['template'] ) || ! self::is_list( $assignment['additions'] ) || ! is_array( $assignment['summary'] ) || array( 'additions' ) !== self::sorted_keys( $assignment['summary'] ) || ! self::bounded_int( $assignment['summary']['additions'] ) ) {
				return false;
			}
			foreach ( $assignment['additions'] as $capability ) {
				if ( ! self::safe_capability( $capability ) ) {
					return false;
				}
			}
			if ( ( count( $assignment['additions'] ) ) !== ( $assignment['summary']['additions'] ) ) {
				return false;
			}
			$assignment_keys[ $assignment['assignment_key'] ] = true;
			$roles[ $assignment['role_slug'] ]                = true;
			$addition_count                                  += count( $assignment['additions'] );
		}
		return count( $target['assignments'] ) === $target['summary']['assignments'] && $addition_count === $target['summary']['additions'];
	}

	/**
	 * Create the private initial progress markers without selecting an in-flight capability.
	 *
	 * @return array{completed:list<string>,changed:list<string>,in_flight:null|string,restored:list<string>}
	 */
	private static function empty_progress(): array {
		return array(
			'changed'   => array(),
			'completed' => array(),
			'in_flight' => null,
			'restored'  => array(),
		);
	}

	/**
	 * Return a bounded progress DTO without exposing capability preimages or
	 * the in-flight capability name.
	 *
	 * @param array<string,mixed> $progress Durable capability progress markers used by this projection.
	 * @param array               $additions Ordered selected additions defining permitted progress entries.
	 * @phpstan-param list<string> $additions
	 * @return array<string,mixed>
	 */
	private static function public_progress( array $progress, array $additions ): array {
		return array(
			'completed' => count( $progress['completed'] ),
			'changed'   => count( $progress['changed'] ),
			'restored'  => count( $progress['restored'] ),
			'pending'   => count( array_diff( $additions, $progress['completed'] ) ),
			'in_flight' => null !== $progress['in_flight'],
		);
	}

	/**
	 * Resolve the fixed role-assignment templates admitted for the selected preset.
	 *
	 * @param mixed $preset_id Preset identifier selecting the fixed semantic contract.
	 * @return array<string,string>|WP_Error
	 */
	public static function templates_for_preset( $preset_id ): array|WP_Error {
		if ( ! is_string( $preset_id ) ) {
			return self::invalid_command();
		}
		$schema = Free_Library_Preset_Contract::get_schema();
		if ( ! in_array( $preset_id, $schema['preset_ids'], true ) || 'iarf_organization' === $preset_id ) {
			return self::iarf_or_invalid( $preset_id );
		}
		$preset    = $schema['presets'][ $preset_id ] ?? null;
		$templates = is_array( $preset ) ? ( $preset['role_template_intent']['templates'] ?? null ) : null;
		if ( ! is_array( $templates ) || ! self::is_list_or_assoc( $templates ) || count( $templates ) < 1 || count( $templates ) > self::ASSIGNMENT_LIMIT ) {
			return self::invalid_command();
		}
		foreach ( $templates as $assignment_key => $template ) {
			if ( ! is_string( $assignment_key ) || ! self::safe_slug( $assignment_key ) || ! is_string( $template ) || ! self::known_template( $template ) ) {
				return self::invalid_command();
			}
		}
		return $templates;
	}

	/**
	 * Every role that prepare() takes.
	 *
	 * @return list<string>|WP_Error
	 */
	public static function role_slugs(): array|WP_Error {
		$roles = self::read_roles( false );
		return is_wp_error( $roles ) ? $roles : array_column( $roles['roles'], 'role_slug' );
	}

	/**
	 * Read, validate and sort existing roles, optionally bounding the result.
	 *
	 * A role the DTO cannot represent is skipped: one plugin-registered oddity
	 * must not make every role choice unavailable, and an exact selection is
	 * revalidated against the complete registry.
	 *
	 * @param bool $bounded Whether to apply the candidate response limit.
	 * @return array{roles:list<array{role_slug:string,role_name:string}>,truncated:bool}|WP_Error
	 */
	private static function read_roles( bool $bounded = true ) {
		$roles_object = function_exists( 'wp_roles' ) ? wp_roles() : null;
		if ( null === $roles_object ) {
			global $wp_roles;
			$roles_object = $wp_roles;
		}
		$roles = is_object( $roles_object ) && isset( $roles_object->roles ) ? $roles_object->roles : ( is_array( $roles_object ) ? $roles_object : null );
		if ( ! is_array( $roles ) ) {
			return self::unavailable();
		}
		$result = array();
		foreach ( $roles as $slug => $definition ) {
			if ( ! is_string( $slug ) || ! self::safe_slug( $slug ) || ! is_array( $definition ) || ! isset( $definition['name'] ) || ! is_string( $definition['name'] ) ) {
				continue;
			}
			$translated_name = function_exists( 'translate_user_role' ) ? translate_user_role( $definition['name'] ) : $definition['name'];
			$name            = self::safe_role_name( $translated_name );
			if ( is_wp_error( $name ) ) {
				continue;
			}
			$result[] = array(
				'role_slug' => $slug,
				'role_name' => $name,
			);
		}
		usort(
			$result,
			static function ( $left, $right ) {
				return strcmp( $left['role_slug'], $right['role_slug'] );
			}
		);
		$truncated = $bounded && count( $result ) > self::ROLE_CANDIDATE_LIMIT;
		return array(
			'roles'     => $bounded ? array_slice( $result, 0, self::ROLE_CANDIDATE_LIMIT ) : $result,
			'truncated' => $truncated,
		);
	}

	/**
	 * Translate and sanitize a role label before it enters any bounded DTO or
	 * private stage.  The final byte bound is checked after truncation.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return string|WP_Error
	 */
	private static function safe_role_name( $value ) {
		if ( ! is_string( $value ) ) {
			return self::unavailable();
		}
		$name = trim( function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $value ) : strip_tags( $value ) );
		if ( function_exists( 'sanitize_text_field' ) ) {
			$name = trim( sanitize_text_field( $name ) );
		}
		if ( function_exists( 'mb_strcut' ) ) {
			$name = mb_strcut( $name, 0, 255, 'UTF-8' );
		} else {
			$name = substr( $name, 0, 255 );
		}
		return '' === $name || strlen( $name ) > 255 ? self::unavailable() : $name;
	}

	/**
	 * Select the first existing conventional role for the fixed assignment key.
	 *
	 * @param string                                              $assignment_key Fixed preset assignment key used to suggest an existing role.
	 * @param array<int,array{role_slug:string,role_name:string}> $roles Validated existing-role choices searched for the conventional suggestion.
	 * @return string|null
	 */
	private static function suggested_role_slug( string $assignment_key, array $roles ): ?string {
		$defaults = array(
			'owner'          => array( 'administrator' ),
			'administrators' => array( 'administrator' ),
			'managers'       => array( 'editor' ),
			'contributors'   => array( 'contributor' ),
			'members'        => array( 'subscriber' ),
		);
		foreach ( $defaults[ $assignment_key ] ?? array() as $candidate ) {
			foreach ( $roles as $role ) {
				if ( $candidate === $role['role_slug'] ) {
					return $candidate;
				}
			}
		}
		return null;
	}

	/**
	 * Capture the selected template capability preimages and required additions.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @param string $template Fixed template key selecting the static capability vocabulary.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function read_capability_snapshot( string $role_slug, string $template ): array|WP_Error {
		$role      = function_exists( 'get_role' ) ? get_role( $role_slug ) : null;
		$role_data = is_object( $role ) ? get_object_vars( $role ) : array();
		if ( ! isset( $role_data['capabilities'] ) || ! is_array( $role_data['capabilities'] ) ) {
			return self::unavailable();
		}
		$role_capabilities = $role_data['capabilities'];
		$capabilities      = Free_Library_Capability_Contract::get_schema()['role_templates'][ $template ];
		$preconditions     = array();
		$target            = array();
		$additions         = array();
		foreach ( $capabilities as $capability ) {
			$value = array_key_exists( $capability, $role_capabilities ) ? $role_capabilities[ $capability ] : null;
			if ( null !== $value && ! is_bool( $value ) ) {
				return self::unavailable();
			}
			$preconditions[ $capability ] = null === $value ? 'absent' : ( $value ? 'true' : 'false' );
		}
		foreach ( Free_Library_Capability_Contract::get_schema()['role_templates'][ $template ] as $capability ) {
			$target[ $capability ] = 'true';
			if ( 'true' !== $preconditions[ $capability ] ) {
				$additions[] = $capability;
			}
		}
		return array(
			'preconditions' => $preconditions,
			'target'        => $target,
			'additions'     => $additions,
		);
	}

	/**
	 * Validate capability preimages against the exact fixed template vocabulary.
	 *
	 * @param mixed  $value Input whose representation is checked or canonicalized by this helper.
	 * @param string $template Fixed template key selecting the static capability vocabulary.
	 * @return bool
	 */
	private static function valid_capability_state( $value, string $template ): bool {
		if ( ! is_array( $value ) || array( 'capabilities' ) !== self::sorted_keys( $value ) || ! is_array( $value['capabilities'] ) ) {
			return false;
		}
		$known = Free_Library_Capability_Contract::get_schema()['role_templates'][ $template ];
		if ( array_keys( $value['capabilities'] ) !== $known ) {
			return false;
		}
		foreach ( $value['capabilities'] as $capability => $state ) {
			if ( ! in_array( $capability, $known, true ) || ! in_array( $state, array( 'absent', 'false', 'true' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Require the fixed template capability target representation.
	 *
	 * @param mixed  $value Input whose representation is checked or canonicalized by this helper.
	 * @param string $template Fixed template key selecting the static capability vocabulary.
	 * @return bool
	 */
	private static function valid_capability_target( $value, string $template ): bool {
		if ( ! is_array( $value ) || array( 'capabilities' ) !== self::sorted_keys( $value ) || ! is_array( $value['capabilities'] ) ) {
			return false;
		}
		$known = Free_Library_Capability_Contract::get_schema()['role_templates'][ $template ];
		if ( array_keys( $value['capabilities'] ) !== $known ) {
			return false;
		}
		foreach ( $value['capabilities'] as $capability => $state ) {
			if ( ! in_array( $capability, $known, true ) || ! self::safe_capability( $capability ) || 'true' !== $state ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check the ordered additions against the recorded preimages and target.
	 *
	 * @param mixed               $value Input whose representation is checked or canonicalized by this helper.
	 * @param array<string,mixed> $preconditions Recorded preimages used to derive or validate the semantic transition.
	 * @param array<string,mixed> $target Recorded semantic target evaluated against the supplied stage or preset.
	 * @return bool
	 */
	private static function valid_additions( $value, array $preconditions, array $target ): bool {
		if ( ! self::is_list( $value ) ) {
			return false;
		}
		foreach ( $value as $capability ) {
			if ( ! is_string( $capability ) ) {
				return false;
			}
		}
		if ( array_values( array_unique( $value, SORT_STRING ) ) !== $value ) {
			return false;
		}
		$expected = array();
		foreach ( $target['capabilities'] as $capability => $state ) {
			if ( 'true' !== $preconditions['capabilities'][ $capability ] ) {
				$expected[] = $capability;
			}
		}
		return $value === $expected;
	}

	/**
	 * Validate the durable per-assignment progress marker. Lists are kept in
	 * deterministic addition order so a resume can never select an arbitrary
	 * capability or silently skip an earlier one.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @param array $additions Ordered selected additions defining permitted progress entries.
	 * @phpstan-param list<mixed> $additions
	 * @return bool
	 */
	private static function valid_progress( $value, array $additions ): bool {
		if ( ! is_array( $value ) || array( 'changed', 'completed', 'in_flight', 'restored' ) !== self::sorted_keys( $value ) || ! self::is_list( $value['completed'] ) || ! self::is_list( $value['changed'] ) || ! self::is_list( $value['restored'] ) || ( null !== $value['in_flight'] && ! is_string( $value['in_flight'] ) ) ) {
			return false;
		}
		$assert_ordered_subset = static function ( array $subset, bool $reverse = false ) use ( $additions ): bool {
			$previous = $reverse ? count( $additions ) : -1;
			foreach ( $subset as $capability ) {
				if ( ! is_string( $capability ) || ! self::safe_capability( $capability ) ) {
					return false;
				}
				$index = array_search( $capability, $additions, true );
				if ( false === $index || ( $reverse ? $index >= $previous : $index <= $previous ) ) {
					return false;
				}
				$previous = $index;
			}
			return true;
		};
		if ( ! $assert_ordered_subset( $value['completed'] ) || ! $assert_ordered_subset( $value['changed'] ) || ! $assert_ordered_subset( $value['restored'], true ) ) {
			return false;
		}
		if ( array_diff( $value['changed'], $value['completed'] ) || array_diff( $value['restored'], $value['changed'] ) ) {
			return false;
		}
		return null === $value['in_flight']
			|| ( in_array( $value['in_flight'], $additions, true )
				&& ! in_array( $value['in_flight'], $value['restored'], true ) );
	}

	/**
	 * Read one selected Free Library capability without returning a raw role
	 * map to callers.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @param string $capability Selected Free Library capability identifier.
	 * @return string|WP_Error
	 */
	public static function read_capability_state( string $role_slug, string $capability ) {
		if ( ! self::safe_slug( $role_slug ) || ! self::safe_capability( $capability ) ) {
			return self::invalid_command();
		}
		$role = self::read_role_object( $role_slug );
		if ( is_wp_error( $role ) ) {
			return $role;
		}
		$role_data = get_object_vars( $role );
		if ( ! isset( $role_data['capabilities'] ) || ! is_array( $role_data['capabilities'] ) ) {
			return self::unavailable();
		}
		if ( ! array_key_exists( $capability, $role_data['capabilities'] ) ) {
			return 'absent';
		}
		if ( ! is_bool( $role_data['capabilities'][ $capability ] ) ) {
			return self::unavailable();
		}
		return $role_data['capabilities'][ $capability ] ? 'true' : 'false';
	}

	/**
	 * Request a true capability value on the selected existing role.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @param string $capability Selected Free Library capability identifier.
	 * @return true|WP_Error
	 */
	public static function add_capability( string $role_slug, string $capability ): bool|WP_Error {
		return self::mutate_capability( $role_slug, $capability, true, true );
	}

	/**
	 * Apply the finite recorded capability preimage during compensation.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @param string $capability Selected Free Library capability identifier.
	 * @param string $precondition Recorded absent, false or true capability state to restore.
	 * @return true|WP_Error
	 */
	public static function restore_capability( string $role_slug, string $capability, string $precondition ): bool|WP_Error {
		if ( 'absent' === $precondition ) {
			return self::mutate_capability( $role_slug, $capability, false, false );
		}
		if ( 'false' === $precondition ) {
			return self::mutate_capability( $role_slug, $capability, false, true );
		}
		return 'true' === $precondition ? true : self::invalid_command();
	}

	/**
	 * Resolve the existing role or preserve an unavailable result.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @return object|WP_Error
	 */
	private static function read_role_object( string $role_slug ) {
		if ( ! function_exists( 'get_role' ) ) {
			return self::unavailable();
		}
		try {
			$role = get_role( $role_slug );
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		return is_object( $role ) ? $role : self::unavailable();
	}

	/**
	 * Invoke the selected role mutation without claiming verified persistence.
	 *
	 * @param string $role_slug Existing-role identity selected for capability access or mutation.
	 * @param string $capability Selected Free Library capability identifier.
	 * @param bool   $grant Capability boolean supplied when adding an explicit role entry.
	 * @param bool   $add Whether to invoke add_cap instead of remove_cap.
	 * @return true|WP_Error
	 */
	private static function mutate_capability( string $role_slug, string $capability, bool $grant, bool $add ): bool|WP_Error {
		if ( ! self::safe_slug( $role_slug ) || ! self::safe_capability( $capability ) ) {
			return self::invalid_command();
		}
		$role = self::read_role_object( $role_slug );
		if ( is_wp_error( $role ) ) {
			return $role;
		}
		$method = $add ? 'add_cap' : 'remove_cap';
		if ( ! method_exists( $role, $method ) ) {
			return self::unavailable();
		}
		try {
			if ( $add ) {
				$role->add_cap( $capability, $grant );
			} else {
				$role->remove_cap( $capability );
			}
		} catch ( Throwable $exception ) {
			return self::unavailable();
		}
		return true;
	}

	/**
	 * Require the finite lifecycle status and canonical reason-code list.
	 *
	 * @param mixed             $value Input whose representation is checked or canonicalized by this helper.
	 * @param array<int,string> $allowed Finite lifecycle statuses admitted at this boundary.
	 * @return bool
	 */
	private static function valid_lifecycle( $value, array $allowed ): bool {
		if ( ! is_array( $value ) || array( 'reason_codes', 'status' ) !== self::sorted_keys( $value ) || ! self::is_list( $value['reason_codes'] ) || ! in_array( $value['status'], $allowed, true ) ) {
			return false;
		}
		$reason_codes = array( 'state_drifted', 'verification_failed' );
		foreach ( $value['reason_codes'] as $reason_code ) {
			if ( ! is_string( $reason_code ) || ! in_array( $reason_code, $reason_codes, true ) ) {
				return false;
			}
		}
		$sorted = $value['reason_codes'];
		sort( $sorted, SORT_STRING );
		return ( array_values( array_unique( $value['reason_codes'], SORT_STRING ) ) ) === ( $sorted ) && $value['reason_codes'] === $sorted;
	}

	/**
	 * Require a template declared by the static capability contract.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function known_template( $value ): bool {
		return is_string( $value ) && isset( Free_Library_Capability_Contract::get_schema()['role_templates'][ $value ] );
	}

	/**
	 * Require the bounded lowercase role-slug representation.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function safe_slug( $value ): bool {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= 64 && ( strtolower( $value ) ) === ( $value ) && 1 === preg_match( '/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/', $value );
	}

	/**
	 * Require a named Free Library capability from the static contract.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function safe_capability( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^free_library_[a-z0-9_]+$/', $value ) && in_array( $value, Free_Library_Capability_Contract::get_schema()['capabilities'], true );
	}

	/**
	 * Require an array with contiguous zero-based integer keys.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function is_list( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}
		return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Require a nonempty array without restricting its key shape.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function is_list_or_assoc( $value ): bool {
		return is_array( $value ) && array() !== $value;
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

	/**
	 * Require a nonnegative count within the role-and-capability bound.
	 *
	 * @param mixed $value Input whose representation is checked or canonicalized by this helper.
	 * @return bool
	 */
	private static function bounded_int( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::ROLE_CANDIDATE_LIMIT * count( Free_Library_Capability_Contract::get_schema()['capabilities'] );
	}

	/**
	 * Select the organisation role-preparation refusal or invalid-command result.
	 *
	 * @param mixed $preset_id Preset identifier selecting the fixed semantic contract.
	 * @return WP_Error
	 */
	private static function iarf_or_invalid( $preset_id ): WP_Error {
		return 'iarf_organization' === $preset_id
			? new WP_Error( 'free_library_setup_adoption_role_capability_unavailable', __( 'Role preparation is unavailable for the host-managed installation profile.', 'free-library' ), array( 'status' => 409 ) )
			: self::invalid_command();
	}

	/**
	 * Return the finite refusal for an invalid role-preparation command.
	 *
	 * @return WP_Error
	 */
	private static function invalid_command(): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_invalid_command', __( 'The role capability preparation command is invalid.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Return the finite unavailable result without inventing verified role state.
	 *
	 * @return WP_Error
	 */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption role state could not be safely verified.', 'free-library' ), array( 'status' => 500 ) );
	}
}
