<?php
/**
 * Capability-protected installation setup state.
 *
 * This is the sole writer for the additive installation-context revision. It
 * intentionally uses the options table directly because WordPress has no
 * option-level compare-and-swap primitive. The direct SQL is limited to this
 * privately owned option and never participates in public runtime reads.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protected option-state owner with revisioned replacement and legacy read compatibility.
 *
 * @phpstan-type SetupIdentity array{kind:'personal'|'organization'|null,name:string,slug:string}
 * @phpstan-type SetupInstallation array{setup_status:'legacy'|'unconfigured'|'configured',compatibility_profile:'legacy'|'neutral'|'iarf',identity:SetupIdentity}
 * @phpstan-type ExplicitInstallation array{setup_status:'unconfigured'|'configured',compatibility_profile:'neutral'|'iarf',identity:SetupIdentity}
 * @phpstan-type SetupState array{revision:int,configuration_source:'legacy'|'explicit',installation:SetupInstallation}
 * @phpstan-type SetupEnvelope array{schema_version:int,command_version:int,revision:int,configuration_source:'legacy'|'explicit',installation:SetupInstallation}
 * @phpstan-type RawRow array{exists:bool,raw:string|null}
 */
final class Free_Library_Setup_State {
	const OPTION_NAME              = 'free_library_installation_context';
	const SCHEMA_VERSION           = 1;
	const COMMAND_VERSION          = 1;
	const COMMAND_REPLACE          = 'installation_context.replace';
	const MAX_IDENTITY_NAME_LENGTH = 190;
	const MAX_IDENTITY_SLUG_LENGTH = 190;

	/**
	 * Read the protected installation state without invoking public context
	 * detection or any optional host.
	 *
	 * @return SetupEnvelope|WP_Error
	 */
	public static function read() {
		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		return self::envelope_from_row( $row );
	}

	/**
	 * Apply the one supported setup command.
	 *
	 * @param mixed $command Complete REST request payload.
	 * @return SetupEnvelope|WP_Error
	 */
	public static function replace( $command ) {
		$desired = self::validate_command( $command );
		if ( is_wp_error( $desired ) ) {
			return $desired;
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$current = self::state_from_row( $row );
		if ( $desired['expected_revision'] !== $current['revision'] ) {
			return self::conflict( $current['revision'] );
		}

		if ( 'explicit' === $current['configuration_source'] && self::same_installation( $current['installation'], $desired['installation'] ) ) {
			return self::envelope_from_state( $current );
		}
		if ( PHP_INT_MAX === $current['revision'] ) {
			return self::failure();
		}

		$next       = array(
			'schema_version'        => self::SCHEMA_VERSION,
			'revision'              => $current['revision'] + 1,
			'setup_status'          => $desired['installation']['setup_status'],
			'compatibility_profile' => $desired['installation']['compatibility_profile'],
			'identity'              => $desired['installation']['identity'],
		);
		$serialized = self::serialize_value( $next );

		if ( $row['exists'] ) {
			$result = self::compare_and_swap_update( $row['raw'], $serialized );
		} else {
			$result = self::insert_absent( $serialized );
		}

		// A mutation may have committed even when its immediate readback is
		// ambiguous. Dropping all option caches is safe on a real conflict and
		// prevents a retained notoptions/alloptions value from hiding a write.
		self::invalidate_option_caches();
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) ) {
			return self::failure();
		}

		$verified_state = self::state_from_row( $verified );
		if ( ! self::row_matches_serialized_state( $verified, $serialized ) || 'explicit' !== $verified_state['configuration_source'] || $next['revision'] !== $verified_state['revision'] || ! self::same_installation( $next, $verified_state['installation'] ) ) {
			return self::failure();
		}

		return self::envelope_from_state( $verified_state );
	}

	/**
	 * Admit the exact revision-bound replacement command and installation representation.
	 *
	 * @param mixed $command Caller-supplied command requiring exact shape and revision admission.
	 * @return array{expected_revision:int,installation:ExplicitInstallation}|WP_Error
	 */
	private static function validate_command( $command ) {
		if ( ! is_array( $command ) || array( 'command', 'command_version', 'expected_revision', 'installation' ) !== self::sorted_keys( $command ) ) {
			return self::invalid_command();
		}
		if ( self::COMMAND_REPLACE !== $command['command'] || self::COMMAND_VERSION !== $command['command_version'] ) {
			return self::invalid_command();
		}
		if ( ! is_int( $command['expected_revision'] ) || $command['expected_revision'] < 0 ) {
			return self::invalid_command();
		}

		$installation = $command['installation'];
		if ( ! is_array( $installation ) || array( 'compatibility_profile', 'identity', 'setup_status' ) !== self::sorted_keys( $installation ) ) {
			return self::invalid_command();
		}
		if ( ! in_array( $installation['setup_status'], array( 'unconfigured', 'configured' ), true ) || ! in_array( $installation['compatibility_profile'], array( 'neutral', 'iarf' ), true ) ) {
			return self::invalid_command();
		}

		$identity = $installation['identity'];
		if ( ! is_array( $identity ) || array( 'kind', 'name', 'slug' ) !== self::sorted_keys( $identity ) ) {
			return self::invalid_command();
		}
		if ( 'unconfigured' === $installation['setup_status'] ) {
			if ( null !== $identity['kind'] || '' !== $identity['name'] || '' !== $identity['slug'] ) {
				return self::invalid_command();
			}
		} else {
			if ( ! in_array( $identity['kind'], array( 'personal', 'organization' ), true ) || ! is_string( $identity['name'] ) || ! is_string( $identity['slug'] ) ) {
				return self::invalid_command();
			}
			$name = self::sanitize_name( $identity['name'] );
			$slug = self::sanitize_slug( $identity['slug'] );
			if ( '' === $name || strlen( $name ) > self::MAX_IDENTITY_NAME_LENGTH || strlen( $slug ) > self::MAX_IDENTITY_SLUG_LENGTH ) {
				return self::invalid_command();
			}
			$identity = array(
				'kind' => $identity['kind'],
				'name' => $name,
				'slug' => $slug,
			);
		}

		return array(
			'expected_revision' => $command['expected_revision'],
			'installation'      => array(
				'setup_status'          => $installation['setup_status'],
				'compatibility_profile' => $installation['compatibility_profile'],
				'identity'              => $identity,
			),
		);
	}

	/**
	 * Read one raw row. A null value means no option row; an empty or invalid
	 * serialized value is retained as a malformed legacy row.
	 *
	 * @return RawRow|WP_Error
	 */
	private static function read_raw_row() {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; the option name remains prepared.
			$record = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s LIMIT 1", self::OPTION_NAME ), ARRAY_A );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( self::db_error() ) {
			return self::failure();
		}
		if ( null !== $record && ( ! is_array( $record ) || ! array_key_exists( 'option_value', $record ) ) ) {
			return self::failure();
		}

		return array(
			'exists' => null !== $record,
			'raw'    => null === $record ? null : (string) $record['option_value'],
		);
	}

	/**
	 * Attempt exact stored-byte replacement and classify ambiguous outcomes by readback.
	 *
	 * @param string $raw Exact stored serialized preimage used by the conditional write.
	 * @param string $serialized Intended serialized state.
	 * @return true|WP_Error
	 */
	private static function compare_and_swap_update( $raw, $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $serialized, self::OPTION_NAME, $raw ) );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( false === $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			return self::failure();
		}
		if ( 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( is_wp_error( $readback ) ) {
				return self::failure();
			}
			if ( self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			return self::conflict();
		}

		return true;
	}

	/**
	 * Insert the absent private option and classify failed or zero-row outcomes by readback.
	 *
	 * @param string $serialized Intended serialized state.
	 * @return true|WP_Error
	 */
	private static function insert_absent( $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, %s)", self::OPTION_NAME, $serialized, 'no' ) );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( false === $result || 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			if ( ! is_wp_error( $readback ) && ! empty( $readback['exists'] ) ) {
				return self::conflict();
			}
			return self::failure();
		}

		return true;
	}

	/**
	 * Require the stored and intended decoded array states to match exactly.
	 *
	 * @param array  $row Observed option row.
	 * @phpstan-param RawRow $row
	 * @param string $serialized Intended serialized state.
	 * @return bool
	 */
	private static function row_matches_serialized_state( array $row, $serialized ) {
		if ( empty( $row['exists'] ) || ! is_string( $row['raw'] ) ) {
			return false;
		}
		$stored  = self::deserialize_value( $row['raw'] );
		$desired = self::deserialize_value( $serialized );
		return is_array( $stored ) && is_array( $desired ) && $stored === $desired;
	}

	/**
	 * Interpret stored state with the existing in-memory legacy compatibility fallbacks.
	 *
	 * @param array $row Observed option row.
	 * @phpstan-param RawRow $row
	 * @return SetupState
	 */
	private static function state_from_row( array $row ) {
		$legacy = array(
			'revision'             => 0,
			'configuration_source' => 'legacy',
			'installation'         => array(
				'setup_status'          => 'legacy',
				'compatibility_profile' => 'legacy',
				'identity'              => array(
					'kind' => null,
					'name' => '',
					'slug' => '',
				),
			),
		);
		if ( empty( $row['exists'] ) || ! is_string( $row['raw'] ) ) {
			return $legacy;
		}

		$stored = self::deserialize_value( $row['raw'] );
		if ( ! is_array( $stored ) || self::normalize_integer( $stored['schema_version'] ?? null ) !== self::SCHEMA_VERSION ) {
			return $legacy;
		}
		$status = self::normalize_key( $stored['setup_status'] ?? '' );
		if ( ! in_array( $status, array( 'unconfigured', 'configured' ), true ) ) {
			return $legacy;
		}
		$profile = self::normalize_key( $stored['compatibility_profile'] ?? '' );
		if ( ! in_array( $profile, array( 'legacy', 'neutral', 'iarf' ), true ) ) {
			$profile = 'legacy';
		}
		$identity = array(
			'kind' => null,
			'name' => '',
			'slug' => '',
		);
		if ( 'unconfigured' === $status ) {
			$identity = array(
				'kind' => null,
				'name' => '',
				'slug' => '',
			);
		} else {
			$stored_identity = $stored['identity'] ?? null;
			if ( is_array( $stored_identity ) ) {
				$kind     = self::normalize_key( $stored_identity['kind'] ?? '' );
				$identity = array(
					'kind' => in_array( $kind, array( 'personal', 'organization' ), true ) ? $kind : null,
					'name' => self::sanitize_name( $stored_identity['name'] ?? '' ),
					'slug' => self::sanitize_slug( $stored_identity['slug'] ?? '' ),
				);
			}
			if ( null === $identity['kind'] || '' === $identity['name'] ) {
				$status   = 'unconfigured';
				$identity = array(
					'kind' => null,
					'name' => '',
					'slug' => '',
				);
			}
		}

		$revision = self::normalize_integer( $stored['revision'] ?? 0 );
		if ( $revision < 0 ) {
			return $legacy;
		}
		return array(
			'revision'             => $revision,
			'configuration_source' => 'explicit',
			'installation'         => array(
				'setup_status'          => $status,
				'compatibility_profile' => $profile,
				'identity'              => $identity,
			),
		);
	}

	/**
	 * Project the installation envelope from the direct option observation.
	 *
	 * @param array $row Observed option row.
	 * @phpstan-param RawRow $row
	 * @return SetupEnvelope
	 */
	private static function envelope_from_row( array $row ) {
		return self::envelope_from_state( self::state_from_row( $row ) );
	}

	/**
	 * Attach schema and command versions to the interpreted setup state.
	 *
	 * @param array $state Interpreted setup state projected into the protected response envelope.
	 * @phpstan-param SetupState $state
	 * @return SetupEnvelope
	 */
	private static function envelope_from_state( array $state ) {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'command_version'      => self::COMMAND_VERSION,
			'revision'             => (int) $state['revision'],
			'configuration_source' => $state['configuration_source'],
			'installation'         => $state['installation'],
		);
	}

	/**
	 * Compare only setup status, compatibility profile and identity facts.
	 *
	 * @param array<string,mixed> $installation_a First installation.
	 * @param array<string,mixed> $installation_b Second installation.
	 * @return bool
	 */
	private static function same_installation( array $installation_a, array $installation_b ) {
		return array(
			'setup_status'          => $installation_a['setup_status'] ?? null,
			'compatibility_profile' => $installation_a['compatibility_profile'] ?? null,
			'identity'              => $installation_a['identity'] ?? null,
		) === array(
			'setup_status'          => $installation_b['setup_status'] ?? null,
			'compatibility_profile' => $installation_b['compatibility_profile'] ?? null,
			'identity'              => $installation_b['identity'] ?? null,
		);
	}

	/**
	 * Resolve the current WordPress options table name.
	 *
	 * @return string
	 */
	private static function options_table() {
		global $wpdb;
		return isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options
			? $wpdb->options
			: $wpdb->prefix . 'options';
	}

	/**
	 * Invalidate the owned option entry and the aggregate option caches when available.
	 *
	 * @return void
	 */
	private static function invalidate_option_caches() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Encode the intended option state through the existing WordPress-compatible serializer.
	 *
	 * @param array<string,mixed> $value Intended option state.
	 * @return string
	 */
	private static function serialize_value( array $value ) {
		if ( function_exists( 'maybe_serialize' ) ) {
			return maybe_serialize( $value );
		}
		return serialize( $value );
	}

	/**
	 * Decode stored bytes through the existing WordPress-compatible deserialization path.
	 *
	 * @param string $value Stored serialized bytes.
	 * @return mixed
	 */
	private static function deserialize_value( $value ) {
		if ( function_exists( 'maybe_unserialize' ) ) {
			return maybe_unserialize( $value );
		}
		$unserialized = @unserialize( $value );
		return false === $unserialized && 'b:0;' !== $value ? null : $unserialized;
	}

	/**
	 * Normalize integer or unsigned-decimal text, retaining the existing invalid sentinel.
	 *
	 * @param mixed $value Revision input.
	 * @return int
	 */
	private static function normalize_integer( $value ) {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			$digits = ltrim( $value, '0' );
			if ( '' === $digits ) {
				return 0;
			}
			$maximum = (string) PHP_INT_MAX;
			if ( strlen( $digits ) > strlen( $maximum ) || ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) > 0 ) ) {
				return -1;
			}
			return (int) $value;
		}
		return -1;
	}

	/**
	 * Normalize scalar input through the available key-sanitization path.
	 *
	 * @param mixed $value Key input.
	 * @return string
	 */
	private static function normalize_key( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		return function_exists( 'sanitize_key' )
			? sanitize_key( (string) $value )
			: preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
	}

	/**
	 * Apply the existing trimmed name-sanitization path to scalar input.
	 *
	 * @param mixed $value Installation display name.
	 * @return string
	 */
	private static function sanitize_name( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		return function_exists( 'sanitize_text_field' ) ? trim( sanitize_text_field( $value ) ) : trim( strip_tags( $value ) );
	}

	/**
	 * Apply the existing slug-sanitization path to scalar input.
	 *
	 * @param mixed $value Installation identity slug.
	 * @return string
	 */
	private static function sanitize_slug( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( (string) $value );
		return function_exists( 'sanitize_title' ) ? sanitize_title( $value ) : trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $value ) ), '-' );
	}

	/**
	 * Return sorted keys for exact shape comparisons.
	 *
	 * @param array<array-key,mixed> $value Record whose keys are compared.
	 * @return list<array-key>
	 */
	private static function sorted_keys( array $value ) {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}

	/**
	 * Clear the native diagnostic before the next database operation.
	 *
	 * @return void
	 */
	private static function clear_db_error() {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Observe whether the database port carries a nonempty diagnostic.
	 *
	 * @return bool
	 */
	private static function db_error() {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Return the finite refusal for an invalid setup command.
	 *
	 * @return WP_Error
	 */
	private static function invalid_command() {
		return new WP_Error( 'free_library_setup_invalid_command', __( 'The setup command is invalid.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Return the revision conflict with the observed revision when available.
	 *
	 * @param int|null $revision Observed revision included in conflict data, or null when unavailable.
	 * @return WP_Error
	 */
	private static function conflict( $revision = null ) {
		$data = array( 'status' => 409 );
		if ( null !== $revision ) {
			$data['current_revision'] = (int) $revision;
		}
		return new WP_Error( 'free_library_setup_revision_conflict', __( 'The setup state changed. Reload it and try again.', 'free-library' ), $data );
	}

	/**
	 * Return the existing unavailable result without claiming verified setup state.
	 *
	 * @return WP_Error
	 */
	private static function failure() {
		return new WP_Error( 'free_library_setup_unavailable', __( 'The setup state could not be safely verified.', 'free-library' ), array( 'status' => 500 ) );
	}
}
