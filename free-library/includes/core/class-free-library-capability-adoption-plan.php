<?php
/**
 * Pure, redacted preview of a future explicit capability adoption.
 *
 * This class consumes caller-supplied snapshots only. It never reads or
 * changes WordPress state, and it never turns a template into an effective
 * permission by itself.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build a redacted, additive capability preview without changing host state.
 */
final class Free_Library_Capability_Adoption_Plan {
	const SCHEMA_VERSION = 1;

	/**
	 * Build an additive, preview-only plan from explicit role snapshots.
	 *
	 * @param mixed $role_snapshots Explicit, untrusted snapshots.
	 * @param mixed $requested_assignments Explicit, untrusted assignments.
	 * @return array<string,mixed>
	 */
	public static function preview( $role_snapshots = array(), $requested_assignments = array() ) {
		$schema             = Free_Library_Capability_Contract::get_schema();
		$known_capabilities = $schema['capabilities'];
		$templates          = $schema['role_templates'];
		$conflicts          = array();
		$snapshot_groups    = array();

		if ( ! self::is_list( $role_snapshots ) ) {
			self::add_conflict( $conflicts, 'malformed_input' );
			$role_snapshots = array();
		}

		foreach ( $role_snapshots as $snapshot ) {
			$role_slug = is_array( $snapshot ) ? self::safe_slug( $snapshot['role_slug'] ?? null ) : null;
			if ( null === $role_slug ) {
				self::add_conflict( $conflicts, 'invalid_role_slug' );
				continue;
			}

			if ( ! isset( $snapshot_groups[ $role_slug ] ) ) {
				$snapshot_groups[ $role_slug ] = array();
			}

			if ( ! self::has_exact_keys( $snapshot, array( 'role_slug', 'capabilities' ) ) ) {
				$snapshot_groups[ $role_slug ][] = array(
					'trusted'      => false,
					'issues'       => array( 'malformed_role_snapshot' ),
					'capabilities' => array(),
				);
				continue;
			}

			$capabilities_issues             = array();
			$capabilities                    = self::read_capabilities(
				$snapshot['capabilities'],
				$known_capabilities,
				$capabilities_issues
			);
			$snapshot_groups[ $role_slug ][] = array(
				'trusted'      => true,
				'issues'       => $capabilities_issues,
				'capabilities' => $capabilities,
			);
		}

		$snapshot_records = array();
		foreach ( $snapshot_groups as $role_slug => $candidates ) {
			$trusted = false;
			$issues  = array();
			foreach ( $candidates as $candidate ) {
				$trusted = $trusted || ! empty( $candidate['trusted'] );
				foreach ( $candidate['issues'] as $issue ) {
					$issues[] = $issue;
				}
			}
			$issues = array_values( array_unique( $issues ) );
			sort( $issues, SORT_STRING );
			if ( count( $candidates ) > 1 ) {
				$issues[] = 'duplicate_role_snapshot';
			}
			$issues = array_values( array_unique( $issues ) );
			sort( $issues, SORT_STRING );
			foreach ( $issues as $issue ) {
				self::add_conflict( $conflicts, $issue, $trusted ? $role_slug : '' );
			}

			$snapshot_records[ $role_slug ] = array(
				'trusted'      => $trusted,
				'valid'        => 1 === count( $candidates ) && empty( $issues ),
				'capabilities' => 1 === count( $candidates ) && empty( $issues )
					? $candidates[0]['capabilities']
					: array(),
			);
		}

		$assignment_requested        = ! empty( $requested_assignments );
		$requested_assignments_valid = self::is_list( $requested_assignments );
		if ( ! $requested_assignments_valid ) {
			self::add_conflict( $conflicts, 'malformed_input' );
			$requested_assignments = array();
		}

		$assignment_groups = array();
		foreach ( $requested_assignments as $assignment ) {
			$role_slug = is_array( $assignment ) ? self::safe_slug( $assignment['role_slug'] ?? null ) : null;

			if ( null === $role_slug ) {
				self::add_conflict( $conflicts, 'invalid_role_slug' );
				continue;
			}

			if ( ! isset( $assignment_groups[ $role_slug ] ) ) {
				$assignment_groups[ $role_slug ] = array();
			}

			$issues = array();
			if ( ! self::has_exact_keys( $assignment, array( 'role_slug', 'template' ) ) ) {
				$issues[] = 'malformed_assignment';
			}
			$template = self::safe_template( $assignment['template'] ?? null, $templates );
			if ( empty( $issues ) && '' === $template ) {
				$issues[] = 'unknown_template';
			}
			$assignment_groups[ $role_slug ][] = array(
				'template' => $template,
				'issues'   => $issues,
			);
		}

		$assignment_records = array();
		foreach ( $assignment_groups as $role_slug => $candidates ) {
			$snapshot     = $snapshot_records[ $role_slug ] ?? null;
			$trusted_slug = is_array( $snapshot ) && ! empty( $snapshot['trusted'] ) ? $role_slug : '';
			$issues       = array();
			foreach ( $candidates as $candidate ) {
				foreach ( $candidate['issues'] as $issue ) {
					$issues[] = $issue;
				}
			}
			if ( count( $candidates ) > 1 ) {
				$issues[] = 'duplicate_assignment';
			}
			if ( ! is_array( $snapshot ) ) {
				$issues[] = 'unknown_role';
			}
			$issues = array_values( array_unique( $issues ) );
			sort( $issues, SORT_STRING );
			foreach ( $issues as $issue ) {
				self::add_conflict( $conflicts, $issue, $trusted_slug );
			}
			if ( ! empty( $issues ) || ! is_array( $snapshot ) || ! $snapshot['valid'] ) {
				continue;
			}

			$assignment_records[ $role_slug ] = array(
				'valid'    => true,
				'template' => $candidates[0]['template'],
			);
		}

		$roles = array();
		foreach ( $assignment_records as $role_slug => $assignment ) {
			$existing  = $snapshot_records[ $role_slug ]['capabilities'];
			$additions = array();
			foreach ( $templates[ $assignment['template'] ] as $capability ) {
				if ( empty( $existing[ $capability ] ) ) {
					$additions[] = $capability;
				}
			}

			$roles[] = array(
				'role_slug' => $role_slug,
				'template'  => $assignment['template'],
				'additions' => $additions,
				'removals'  => array(),
			);
		}
		usort(
			$roles,
			static function ( $left, $right ) {
				return strcmp( $left['role_slug'], $right['role_slug'] );
			}
		);

		usort(
			$conflicts,
			static function ( $left, $right ) {
				foreach ( array( 'code', 'role_slug', 'template' ) as $key ) {
					$comparison = strcmp( $left[ $key ], $right[ $key ] );
					if ( 0 !== $comparison ) {
						return $comparison;
					}
				}
				return 0;
			}
		);

		$reason_codes = array();
		if ( $assignment_requested ) {
			$reason_codes[] = 'assignment_transport_unavailable';
		} else {
			$reason_codes[] = 'no_assignments_requested';
		}
		foreach ( $conflicts as $conflict ) {
			if ( ! in_array( $conflict['code'], $reason_codes, true ) ) {
				$reason_codes[] = $conflict['code'];
			}
		}
		sort( $reason_codes, SORT_STRING );
		if ( in_array( 'no_assignments_requested', $reason_codes, true ) ) {
			$reason_codes = array_values( array_diff( $reason_codes, array( 'no_assignments_requested' ) ) );
			array_unshift( $reason_codes, 'no_assignments_requested' );
		}
		if ( in_array( 'assignment_transport_unavailable', $reason_codes, true ) ) {
			$reason_codes = array_values( array_diff( $reason_codes, array( 'assignment_transport_unavailable' ) ) );
			array_unshift( $reason_codes, 'assignment_transport_unavailable' );
		}

		$addition_count = 0;
		foreach ( $roles as $role ) {
			$addition_count += count( $role['additions'] );
		}

		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'capability_contract_schema_version' => $schema['schema_version'],
			'mode'                               => 'preview_only',
			'preview_ready'                      => empty( $conflicts ),
			'apply_ready'                        => false,
			'assignment_requested'               => $assignment_requested,
			'roles'                              => $roles,
			'conflicts'                          => $conflicts,
			'summary'                            => array(
				'roles_requested' => count( $requested_assignments ),
				'roles_planned'   => count( $roles ),
				'additions'       => $addition_count,
				'removals'        => 0,
			),
			'posture'                            => array(
				'applied'                     => false,
				'persisted'                   => false,
				'legacy_checks_authoritative' => true,
				'authority'                   => 'future_explicit_adoption',
			),
			'reason_codes'                       => $reason_codes,
		);
	}

	/**
	 * Prove the dense sequence required by this preview.
	 *
	 * @param mixed $value Untrusted candidate sequence.
	 * @phpstan-assert-if-true list<mixed> $value
	 * @return bool
	 */
	private static function is_list( $value ): bool {
		return is_array( $value ) && array_is_list( $value );
	}

	/**
	 * Check whether a record has exactly the supplied keys.
	 *
	 * @param array<string,mixed> $record Record to inspect.
	 * @param array<int,string>   $keys Required keys.
	 * @return bool
	 */
	private static function has_exact_keys( array $record, array $keys ) {
		$actual = array_keys( $record );
		sort( $actual, SORT_STRING );
		sort( $keys, SORT_STRING );
		return $actual === $keys;
	}

	/**
	 * Return a safe lower-case slug or null.
	 *
	 * @param mixed $value Candidate slug.
	 * @return string|null
	 */
	private static function safe_slug( $value ) {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 64 ) {
			return null;
		}
		if ( strtolower( $value ) !== $value || 1 !== preg_match( '/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/', $value ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Return a known lower-case template slug.
	 *
	 * @param mixed                           $value Candidate template slug.
	 * @param array<string,array<int,string>> $templates Known templates and their capability lists.
	 * @return string
	 */
	private static function safe_template( $value, array $templates ) {
		return is_string( $value ) && isset( $templates[ $value ] ) && strtolower( $value ) === $value
			? $value
			: '';
	}

	/**
	 * Normalize a capability snapshot and collect validation issues.
	 *
	 * @param mixed             $value Candidate role capabilities.
	 * @param array<int,string> $known_capabilities Known capability names.
	 * @param array<int,string> $issues Collected validation issue codes.
	 * @return array<string,bool>
	 */
	private static function read_capabilities( $value, array $known_capabilities, array &$issues ) {
		$issues = array();
		if ( ! is_array( $value ) ) {
			$issues[] = 'malformed_capabilities';
			return array();
		}

		$known = array_fill_keys( $known_capabilities, false );
		if ( self::is_list( $value ) ) {
			$seen = array();
			foreach ( $value as $capability ) {
				if ( ! is_string( $capability ) ) {
					$issues[] = 'malformed_capabilities';
					continue;
				}
				if ( isset( $seen[ $capability ] ) ) {
					$issues[] = 'malformed_capabilities';
					continue;
				}
				$seen[ $capability ] = true;
				if ( self::is_unknown_free_library_capability( $capability, $known_capabilities ) ) {
					$issues[] = 'unknown_capability';
					continue;
				}
				if ( in_array( $capability, $known_capabilities, true ) ) {
					$known[ $capability ] = true;
				}
			}
			$issues = array_values( array_unique( $issues ) );
			return $known;
		}

		foreach ( $value as $capability => $enabled ) {
			if ( ! is_string( $capability ) || ! is_bool( $enabled ) ) {
				$issues[] = 'malformed_capabilities';
				continue;
			}
			if ( self::is_unknown_free_library_capability( $capability, $known_capabilities ) ) {
				$issues[] = 'unknown_capability';
				continue;
			}
			if ( in_array( $capability, $known_capabilities, true ) ) {
				$known[ $capability ] = $enabled;
			}
		}
		$issues = array_values( array_unique( $issues ) );
		return $known;
	}

	/**
	 * Identify unrecognized Free Library capabilities.
	 *
	 * @param string            $capability Capability name to inspect.
	 * @param array<int,string> $known_capabilities Known capability names.
	 * @return bool
	 */
	private static function is_unknown_free_library_capability( $capability, array $known_capabilities ) {
		return 0 === strpos( $capability, 'free_library_' ) && ! in_array( $capability, $known_capabilities, true );
	}

	/**
	 * Append a conflict record only once.
	 *
	 * @param array<int,array{code:string,role_slug:string,template:string}> $conflicts Conflict records to update.
	 * @param string                                                         $code Conflict code.
	 * @param string|null                                                    $role_slug Role slug associated with the conflict.
	 * @param string|null                                                    $template Template name associated with the conflict.
	 * @return void
	 */
	private static function add_conflict( array &$conflicts, $code, $role_slug = null, $template = null ) {
		$record = array(
			'code'      => (string) $code,
			'role_slug' => null === $role_slug ? '' : (string) $role_slug,
			'template'  => null === $template ? '' : (string) $template,
		);
		if ( ! in_array( $record, $conflicts, true ) ) {
			$conflicts[] = $record;
		}
	}
}
