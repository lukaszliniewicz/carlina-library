<?php
/**
 * Narrow executor for the separately confirmed adoption visibility stage.
 *
 * This class is intentionally not a general option writer.  It owns only the
 * two legacy visibility options, and the optional options when the recorded
 * operation names them, and performs conditional SQL plus exact
 * readback so absent rows remain distinct from explicit values.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conditional visibility-option execution and readback for the adoption stage.
 */
final class Free_Library_Setup_Adoption_Visibility {
	const CATALOGUE_OPTION = 'free_library_catalogue_visibility';
	const ACCESS_OPTION    = 'free_library_access_visibility';
	const COMMENTS_OPTION  = 'free_library_comments';
	const COMMENT_VALUES   = array( 'open', 'approval', 'off' );
	const INVITATIONS_OPTION = 'free_library_invitations_enabled';
	/** How WordPress stores a switch: on, or off in either of two ways. */
	const INVITATION_VALUES = array( '1', '0', '' );
	const OWN_WORKS_OPTION = 'free_library_own_works';
	/** Stored values of the switch for books people keep themselves. */
	const OWN_WORKS_VALUES = array( 'on', 'off', '' );
	/** Options that only some operations own, by their key in the record. */
	const OPTIONAL = array(
		'comments'    => self::COMMENTS_OPTION,
		'invitations' => self::INVITATIONS_OPTION,
		'own_works'   => self::OWN_WORKS_OPTION,
	);
	/** The one target each optional option can have. */
	const OPTIONAL_TARGETS = array(
		'comments'    => 'off',
		'invitations' => '1',
		'own_works'   => 'on',
	);

	/**
	 * Read the options an operation owns while retaining absent-row distinctions.
	 *
	 * @param array<string,mixed> $owned Optional keys the operation also sets, as array keys.
	 * @return array<string,array{exists:bool,value:string|null}>|WP_Error
	 */
	public static function read_states( array $owned = array() ) {
		$states = array();
		foreach ( self::ordered_options( $owned ) as $key => $option_name ) {
			$row = self::read_option( $option_name );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$states[ $key ] = $row;
		}
		ksort( $states );
		return $states;
	}

	/**
	 * Read what the recorded operation owns.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return array<string,array{exists:bool,value:string|null}>|WP_Error
	 */
	private static function current_states( array $operation ) {
		return self::read_states( $operation['target']['exposure_target'] );
	}

	/**
	 * Re-prove that every option is at its recorded preimage or target.  This
	 * is the only resumable state accepted by the stage service.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return true|WP_Error
	 */
	public static function prove_resumable( array $operation ) {
		$current = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$preimage = $operation['preconditions']['visibility'];
		$target   = $operation['target']['exposure_target'];
		if ( 'preserve_current' === $target['kind'] ) {
			return $current === $preimage ? true : self::drift_error( 'state_drifted' );
		}
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $preimage[ $key ] && $current[ $key ] !== $target_state ) {
				return self::drift_error( 'state_drifted' );
			}
		}
		return true;
	}

	/**
	 * A rollback may only begin from the exact target written by a verified
	 * apply.  In particular, the recorded preimage is not an acceptable
	 * rollback precondition: an operator may have changed the option back (or
	 * changed one of the two options) after the apply completed.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return true|WP_Error
	 */
	public static function prove_rollback( array $operation ) {
		$current = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$target = $operation['target']['exposure_target'];
		if ( 'preserve_current' === $target['kind'] ) {
			return self::drift_error( 'rollback_drifted' );
		}
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state ) {
				return self::drift_error( 'rollback_drifted' );
			}
		}
		return true;
	}

	/**
	 * Re-prove a rollback that has already crossed the durable
	 * rollback_pending confirmation checkpoint.  Each option may still be at
	 * its target or already at its preimage; a third state remains drift.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return true|WP_Error
	 */
	public static function prove_rollback_resumable( array $operation ) {
		$current = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$target   = $operation['target']['exposure_target'];
		$preimage = $operation['preconditions']['visibility'];
		if ( 'preserve_current' === $target['kind'] ) {
			return self::drift_error( 'rollback_drifted' );
		}
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state && $current[ $key ] !== $preimage[ $key ] ) {
				return self::drift_error( 'rollback_drifted' );
			}
		}
		return true;
	}

	/**
	 * Prove the exact postcondition after a completed rollback.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return true|WP_Error
	 */
	public static function prove_rolled_back( array $operation ) {
		$current = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		return $current === $operation['preconditions']['visibility']
			? true
			: self::drift_error( 'rollback_drifted' );
	}

	/**
	 * Conditionally apply the recorded visibility target with exact per-option readback.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function apply( array $operation ): array|WP_Error {
		$target   = $operation['target']['exposure_target'];
		$preimage = $operation['preconditions']['visibility'];
		$current  = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'preserve_current' === $target['kind'] ) {
			return $current === $preimage
				? array(
					'status'       => 'verified',
					'reason_codes' => array( 'iarf_preserve_current', 'no_changes_required' ),
				)
				: self::result( 'drifted', 'state_drifted' );
		}

		// Validate every owned option as preimage-or-target before the first
		// conditional write, so a third state in the second option cannot be
		// discovered only after the first one changed.
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state && $current[ $key ] !== $preimage[ $key ] ) {
				return self::result( 'drifted', 'state_drifted' );
			}
		}

		$changed = false;
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$desired = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] === $desired ) {
				continue;
			}
			if ( $current[ $key ] !== $preimage[ $key ] ) {
				return self::result( 'drifted', 'state_drifted' );
			}
			$mutation = self::write_state( $option_name, $current[ $key ], $desired );
			if ( is_wp_error( $mutation ) ) {
				return $mutation;
			}
			$fresh = self::read_option( $option_name );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( $fresh !== $desired ) {
				return $fresh === $current[ $key ] ? self::result( 'failed', 'option_write_unverified' ) : self::result( 'drifted', 'state_drifted' );
			}
			$changed = true;
			self::bump_public_cache();
			$current[ $key ] = $fresh;
		}
		return array(
			'status'       => 'verified',
			'reason_codes' => $changed ? array() : array( 'no_changes_required' ),
		);
	}

	/**
	 * Require the complete target before restoring recorded visibility preimages.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function rollback( array $operation ): array|WP_Error {
		$target   = $operation['target']['exposure_target'];
		$preimage = $operation['preconditions']['visibility'];
		$current  = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'preserve_current' === $target['kind'] ) {
			return $current === $preimage
				? array(
					'status'       => 'verified',
					'reason_codes' => array( 'iarf_preserve_current', 'no_changes_required' ),
				)
				: self::result( 'drifted', 'rollback_drifted' );
		}

		// Validate the complete target before mutating either option.  This
		// prevents a preimage or mixed state from being mistaken for a safe
		// no-op after an external settings change races the executor.
		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state ) {
				return self::result( 'drifted', 'rollback_drifted' );
			}
		}

		$changed = false;
		$options = array_reverse( self::ordered_options( $target ), true );
		foreach ( $options as $key => $option_name ) {
			$desired = $preimage[ $key ];
			if ( $current[ $key ] === $desired ) {
				continue;
			}
			$mutation = self::write_state( $option_name, $current[ $key ], $desired );
			if ( is_wp_error( $mutation ) ) {
				return $mutation;
			}
			$fresh = self::read_option( $option_name );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( $fresh !== $desired ) {
				return $fresh === $current[ $key ] ? self::result( 'failed', 'option_write_unverified' ) : self::result( 'drifted', 'rollback_drifted' );
			}
			$changed = true;
			self::bump_public_cache();
			$current[ $key ] = $fresh;
		}
		return array(
			'status'       => 'verified',
			'reason_codes' => $changed ? array() : array( 'no_changes_required' ),
		);
	}

	/**
	 * Resume a rollback after its durable rollback_pending claim.  Only
	 * target values are written, preimages are accepted as already complete,
	 * and every write receives exact readback before the next option changes.
	 *
	 * @param array<string,mixed> $operation Recorded adoption preimages and target.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function resume_rollback( array $operation ): array|WP_Error {
		$target   = $operation['target']['exposure_target'];
		$preimage = $operation['preconditions']['visibility'];
		$current  = self::current_states( $operation );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'preserve_current' === $target['kind'] ) {
			return self::result( 'drifted', 'rollback_drifted' );
		}

		foreach ( self::ordered_options( $target ) as $key => $option_name ) {
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state && $current[ $key ] !== $preimage[ $key ] ) {
				return self::result( 'drifted', 'rollback_drifted' );
			}
		}

		$changed = false;
		$options = array_reverse( self::ordered_options( $target ), true );
		foreach ( $options as $key => $option_name ) {
			$desired = $preimage[ $key ];
			if ( $current[ $key ] === $desired ) {
				continue;
			}
			$target_state = array(
				'exists' => true,
				'value'  => $target[ $key ],
			);
			if ( $current[ $key ] !== $target_state ) {
				return self::result( 'drifted', 'rollback_drifted' );
			}
			$mutation = self::write_state( $option_name, $current[ $key ], $desired );
			if ( is_wp_error( $mutation ) ) {
				return $mutation;
			}
			$fresh = self::read_option( $option_name );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( $fresh !== $desired ) {
				return $fresh === $current[ $key ] ? self::result( 'failed', 'option_write_unverified' ) : self::result( 'drifted', 'rollback_drifted' );
			}
			$changed = true;
			self::bump_public_cache();
			$current[ $key ] = $fresh;
		}
		return array(
			'status'       => 'verified',
			'reason_codes' => $changed ? array() : array( 'no_changes_required' ),
		);
	}

	/**
	 * Return the fixed option order used by visibility execution.
	 *
	 * @param array<string,mixed> $owned Optional keys the operation also sets, as array keys.
	 * @return array<string,string>
	 */
	private static function ordered_options( array $owned ): array {
		$options = array(
			'catalogue_visibility' => self::CATALOGUE_OPTION,
			'access_visibility'    => self::ACCESS_OPTION,
		);
		return $options + array_intersect_key( self::OPTIONAL, $owned );
	}

	/**
	 * The values an option may hold.
	 *
	 * @param string $key Key in the record; empty for the two visibility options.
	 * @return list<string>
	 */
	public static function values_of( string $key ): array {
		if ( 'comments' === $key ) {
			return self::COMMENT_VALUES;
		}
		if ( 'invitations' === $key ) {
			return self::INVITATION_VALUES;
		}
		return 'own_works' === $key ? self::OWN_WORKS_VALUES : array( 'public', 'members_only' );
	}

	/**
	 * Read one owned visibility option without defaulting an absent row.
	 *
	 * @param string $option_name Owned visibility option name.
	 * @return array{exists:bool,value:string|null}|WP_Error
	 */
	private static function read_option( string $option_name ): array|WP_Error {
		global $wpdb;
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress's fixed options table is selected by a private helper; the option name remains prepared.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT option_value FROM ' . self::options_table() . ' WHERE option_name = %s LIMIT 1', $option_name ), ARRAY_A );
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
		if ( ! is_array( $row ) || ! array_key_exists( 'option_value', $row ) || ! is_string( $row['option_value'] ) || ! in_array( $row['option_value'], self::values_of( (string) array_search( $option_name, self::OPTIONAL, true ) ), true ) ) {
			return self::unavailable();
		}
		return array(
			'exists' => true,
			'value'  => $row['option_value'],
		);
	}

	/**
	 * Attempt the conditional option mutation; the caller owns authoritative readback.
	 *
	 * @param string                               $option_name Owned visibility option name.
	 * @param array{exists:bool,value:string|null} $expected Exact expected row presence and value used by the conditional mutation.
	 * @param array{exists:bool,value:string|null} $desired Intended row presence and value whose readback is owned by the caller.
	 * @return true|WP_Error
	 */
	private static function write_state( string $option_name, array $expected, array $desired ) {
		global $wpdb;
		self::invalidate_option_caches( $option_name );
		self::clear_db_error();
		try {
			if ( ! $expected['exists'] && $desired['exists'] ) {
				// The unique option name arbitrates concurrent absent-row
				// inserts; fresh readback classifies false/zero outcomes.
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress's fixed options table is selected by a private helper; all values remain prepared.
				$result = $wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::options_table() . " (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $option_name, $desired['value'] ) );
			} elseif ( $desired['exists'] ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress's fixed options table is selected by a private helper; all values remain prepared.
				$result = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::options_table() . " SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $desired['value'], $option_name, $expected['value'] ) );
			} else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WordPress's fixed options table is selected by a private helper; all values remain prepared.
				$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::options_table() . ' WHERE option_name = %s AND BINARY option_value = BINARY %s', $option_name, $expected['value'] ) );
			}
		} catch ( Throwable $exception ) {
			self::invalidate_option_caches( $option_name );
			return self::unavailable();
		}
		self::invalidate_option_caches( $option_name );
		if ( false === $result || 0 === (int) $result ) {
			// The caller performs the authoritative readback.  Do not infer
			// success from a truthy SQL result either.
			return true;
		}
		return true;
	}

	/**
	 * Invalidate the owned option entry and the aggregate option caches when available.
	 *
	 * @param string $option_name Owned visibility option name.
	 * @return void
	 */
	private static function invalidate_option_caches( string $option_name ): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Invoke the optional public-cache version bump after an observed visibility change.
	 *
	 * @return void
	 */
	private static function bump_public_cache(): void {
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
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
	 * Build the existing finite visibility outcome and reason-code envelope.
	 *
	 * @param string $status Finite visibility outcome status.
	 * @param string $reason Existing finite reason code for the visibility outcome or refusal.
	 * @return array<string,mixed>
	 */
	private static function result( string $status, string $reason ): array {
		return array(
			'status'       => $status,
			'reason_codes' => array( $reason ),
		);
	}

	/**
	 * Return the existing refusal for changed visibility preconditions.
	 *
	 * @param string $reason Existing finite reason code for the visibility outcome or refusal.
	 * @return WP_Error
	 */
	private static function drift_error( string $reason ): WP_Error {
		return new WP_Error( 'free_library_setup_adoption_' . $reason, __( 'The visibility settings changed. Reload and create a fresh adoption preview.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Return the finite unavailable result without inventing verified visibility state.
	 *
	 * @return WP_Error
	 */
	private static function unavailable() {
		return new WP_Error( 'free_library_setup_adoption_unavailable', __( 'The setup adoption journal could not be safely verified.', 'free-library' ), array( 'status' => 500 ) );
	}
}
