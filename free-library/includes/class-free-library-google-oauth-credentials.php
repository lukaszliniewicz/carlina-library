<?php
/**
 * Shared Google OAuth credential resolution and guarded mutation.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Coordinates Google OAuth client credentials shared by Drive and YouTube.
 */
class Free_Library_Google_OAuth_Credentials {

	const SHARED_CLIENT_ID     = 'free_library_google_oauth_client_id';
	const SHARED_CLIENT_SECRET = 'free_library_google_oauth_client_secret';
	const OAUTH_STATE_ACTION   = 'free_library_google_oauth_state_';
	const MIGRATION_LOCK       = 'free_library_google_oauth_migration_lock';
	const MIGRATION_LOCK_TTL   = 60;

	/**
	 * Bind a Google OAuth authorization request to the current WordPress
	 * administrator session and the service being connected.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Service and session nonce.
	 */
	public static function create_oauth_state( $service ) {
		$service = self::normalize_service( $service );

		return $service . '.' . wp_create_nonce( self::OAUTH_STATE_ACTION . $service );
	}

	/**
	 * Validate and consume the service identity carried by an OAuth state.
	 *
	 * @param mixed $state Existing OAuth state input.
	 * @return string|WP_Error Normalized service name on success.
	 */
	public static function validate_oauth_state( $state ) {
		if ( ! is_string( $state ) || '' === $state ) {
			return new WP_Error( 'missing_oauth_state', __( 'The Google authorization state is missing.', 'free-library' ) );
		}

		$parts = explode( '.', $state, 2 );
		if ( 2 !== count( $parts ) || ! in_array( $parts[0], array( 'drive', 'youtube' ), true ) ) {
			return new WP_Error( 'invalid_oauth_state', __( 'The Google authorization state is invalid.', 'free-library' ) );
		}

		$service = $parts[0];
		$nonce   = $parts[1];
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::OAUTH_STATE_ACTION . $service ) ) {
			return new WP_Error( 'invalid_oauth_state', __( 'The Google authorization state is invalid or expired.', 'free-library' ) );
		}

		return $service;
	}

	/**
	 * Resolve shared credentials, legacy fallbacks, or an incomplete pair.
	 *
	 * @param mixed $service Existing service selector.
	 * @return array{client_id:string,client_secret:string,source:string} Resolved pair with its existing source marker.
	 */
	public static function get_client_credentials( $service ) {
		$service = self::normalize_service( $service );

		$shared = self::get_shared_credentials();
		if ( self::has_complete_credentials( $shared ) ) {
			$shared['source'] = 'shared';
			return $shared;
		}

		$service_credentials = self::get_legacy_credentials( $service );
		if ( self::has_complete_credentials( $service_credentials ) ) {
			$service_credentials['source'] = $service;
			return $service_credentials;
		}

		$other_credentials = self::get_legacy_credentials( self::get_other_service( $service ) );
		if ( self::has_complete_credentials( $other_credentials ) ) {
			$other_credentials['source'] = self::get_other_service( $service );
			return $other_credentials;
		}

		$client_id = $shared['client_id'];
		if ( ! $client_id ) {
			$client_id = $service_credentials['client_id'];
		}
		if ( ! $client_id ) {
			$client_id = $other_credentials['client_id'];
		}

		$client_secret = $shared['client_secret'];
		if ( ! $client_secret ) {
			$client_secret = $service_credentials['client_secret'];
		}
		if ( ! $client_secret ) {
			$client_secret = $other_credentials['client_secret'];
		}

		return array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'source'        => 'incomplete',
		);
	}

	/**
	 * Read the shared OAuth credential pair.
	 *
	 * @return array{client_id:string,client_secret:string} Trimmed shared credential values.
	 */
	public static function get_shared_credentials() {
		return array(
			'client_id'     => trim( (string) get_option( self::SHARED_CLIENT_ID, '' ) ),
			'client_secret' => trim( (string) get_option( self::SHARED_CLIENT_SECRET, '' ) ),
		);
	}

	/**
	 * Check whether both shared credential values are present.
	 *
	 * @return bool Whether the shared pair is complete.
	 */
	public static function has_shared_credentials() {
		return self::has_complete_credentials( self::get_shared_credentials() );
	}

	/**
	 * Read the existing credential pair for the selected legacy service.
	 *
	 * @param mixed $service Existing service selector.
	 * @return array{client_id:string,client_secret:string} Trimmed legacy credential values.
	 */
	public static function get_legacy_credentials( $service ) {
		$service = self::normalize_service( $service );

		if ( 'youtube' === $service ) {
			return array(
				'client_id'     => trim( (string) get_option( 'free_library_youtube_client_id', '' ) ),
				'client_secret' => trim( (string) get_option( 'free_library_youtube_client_secret', '' ) ),
			);
		}

		return array(
			'client_id'     => trim( (string) get_option( 'free_library_google_drive_client_id', '' ) ),
			'client_secret' => trim( (string) get_option( 'free_library_google_drive_client_secret', '' ) ),
		);
	}

	/**
	 * Check both credential offsets using the existing empty-value semantics.
	 *
	 * @param mixed $credentials Existing candidate credential value.
	 * @return bool Whether both credential values are nonempty.
	 */
	public static function has_complete_credentials( $credentials ) {
		return ! empty( $credentials['client_id'] ) && ! empty( $credentials['client_secret'] );
	}

	/**
	 * Resolve a stored token client ID or its existing credential fallback.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Stored or resolved client ID.
	 */
	public static function get_token_client_id( $service ) {
		$service         = self::normalize_service( $service );
		$token_client_id = trim( (string) get_option( self::get_token_client_id_option( $service ), '' ) );

		if ( ! empty( $token_client_id ) ) {
			return $token_client_id;
		}

		$credentials = self::get_client_credentials( $service );
		return $credentials['client_id'];
	}

	/**
	 * Persist token binding and optional expiry with checked postconditions.
	 *
	 * @param mixed                           $service                 Existing service selector.
	 * @param mixed                           $token                   Current SDK token result.
	 * @param Free_Library_Settings_Lock|null $owner                   Explicit original settings owner.
	 * @param bool                            $replace_missing_expiry  Whether an omitted expiry must clear one stored before it.
	 * @return true|WP_Error Checked completion or finite persistence failure.
	 */
	public static function store_token_metadata( $service, $token, ?Free_Library_Settings_Lock $owner = null, bool $replace_missing_expiry = false ) {
		$owner = self::resolve_owner( $owner );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$service     = self::normalize_service( $service );
		$credentials = self::get_client_credentials( $service );
		if ( ! $owner->is_current() ) {
			return self::state_changed_error();
		}
		$expiry = null;
		if ( is_array( $token ) && ! empty( $token['refresh_token_expires_in'] ) ) {
			$duration = $token['refresh_token_expires_in'];
			if ( is_string( $duration ) && ctype_digit( $duration ) ) {
				$duration = filter_var( $duration, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			}
			$created = time();
			if ( ! is_int( $duration ) || $duration <= 0 || $duration > PHP_INT_MAX - $created ) {
				return new WP_Error( 'google_oauth_token_metadata_invalid', __( 'The Google authorization expiry is invalid.', 'free-library' ) );
			}
			$expiry = $created + $duration;
		}

		if ( ! empty( $credentials['client_id'] ) ) {
			$result = self::write_option_verified( self::get_token_client_id_option( $service ), $credentials['client_id'], $owner );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		if ( null !== $expiry ) {
			$result = self::write_option_verified( self::get_refresh_token_expires_at_option( $service ), $expiry, $owner );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} elseif ( $replace_missing_expiry ) {
			$result = self::delete_option_verified( self::get_refresh_token_expires_at_option( $service ), $owner );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return $owner->is_current() ? true : self::state_changed_error();
	}

	/**
	 * Clear one token family while retaining its original settings owner.
	 *
	 * @param mixed                           $service Existing service selector.
	 * @param Free_Library_Settings_Lock|null $owner Explicit original settings owner.
	 * @return true|WP_Error Verified cleanup or finite persistence/scope failure.
	 */
	public static function clear_token( $service, ?Free_Library_Settings_Lock $owner = null ) {
		$owner = self::resolve_owner( $owner );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$service = self::normalize_service( $service );

		try {
			if ( class_exists( 'Free_Library_Google_Token_Coordinator' ) ) {
				if ( ! $owner->is_current() ) {
					return self::state_changed_error();
				}
				Free_Library_Google_Token_Coordinator::clear( $service );
			}
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
		} catch ( Throwable $error ) {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			return new WP_Error(
				'google_oauth_token_cleanup_failed',
				'The previous Google authorization cache could not be cleared safely.',
				array( 'service' => $service )
			);
		}

		$refresh_deleted = self::delete_option_verified( self::get_refresh_token_option( $service ), $owner );
		if ( is_wp_error( $refresh_deleted ) ) {
			if ( 'google_oauth_state_changed' === $refresh_deleted->get_error_code() ) {
				return $refresh_deleted;
			}
			return new WP_Error(
				'google_oauth_token_cleanup_failed',
				'The previous Google authorization could not be cleared safely.',
				array( 'service' => $service )
			);
		}

		$metadata_errors = array();
		foreach ( array( self::get_token_client_id_option( $service ), self::get_refresh_token_expires_at_option( $service ) ) as $option_name ) {
			$deleted = self::delete_option_verified( $option_name, $owner );
			if ( is_wp_error( $deleted ) ) {
				if ( 'google_oauth_state_changed' === $deleted->get_error_code() ) {
					return $deleted;
				}
				$metadata_errors[] = $option_name;
			}
		}

		if ( ! $owner->is_current() ) {
			return self::state_changed_error();
		}
		if ( ! empty( $metadata_errors ) ) {
			return new WP_Error(
				'google_oauth_token_cleanup_failed',
				'The previous Google authorization metadata could not be cleared safely.',
				array( 'service' => $service )
			);
		}

		return true;
	}

	/**
	 * Read the existing refresh-token expiry as an integer.
	 *
	 * @param mixed $service Existing service selector.
	 * @return int Stored expiry using the existing integer conversion.
	 */
	public static function get_refresh_token_expires_at( $service ) {
		return (int) get_option( self::get_refresh_token_expires_at_option( $service ), 0 );
	}

	/**
	 * Run selected migration with one captured settings owner through cleanup.
	 *
	 * @param mixed                           $source Existing source selector.
	 * @param Free_Library_Settings_Lock|null $owner Explicit existing settings owner.
	 * @return array{source:string,requires_reauthorization:list<string>}|WP_Error Existing selected migration result or scope failure.
	 */
	public static function migrate_to_shared_credentials( $source, ?Free_Library_Settings_Lock $owner = null ) {
		$owner = self::resolve_owner( $owner );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$result = self::migrate_shared_under_owner( $source, $owner );
		return $owner->is_current() ? $result : self::state_changed_error();
	}

	/**
	 * Preserve selected migration ordering under the same admitted owner.
	 *
	 * @param mixed                      $source Existing source selector.
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return array{source:string,requires_reauthorization:list<string>}|WP_Error Existing selected migration result.
	 */
	private static function migrate_shared_under_owner( $source, Free_Library_Settings_Lock $owner ) {
		$source      = self::normalize_service( $source );
		$credentials = self::get_legacy_credentials( $source );
		if ( ! $owner->is_current() ) {
			return self::state_changed_error();
		}

		if ( ! self::has_complete_credentials( $credentials ) ) {
			return new WP_Error( 'missing_credentials', 'The selected Google OAuth credentials are incomplete.' );
		}

		$lock_owner = self::acquire_migration_lock( $owner );
		if ( is_wp_error( $lock_owner ) ) {
			return $lock_owner;
		}

		try {
			$credentials = self::get_legacy_credentials( $source );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( ! self::has_complete_credentials( $credentials ) ) {
				return new WP_Error( 'missing_credentials', 'The selected Google OAuth credentials are incomplete.' );
			}

			$staged = self::stage_token_client_ids( $credentials['client_id'], $owner );
			if ( is_wp_error( $staged ) ) {
				return $staged;
			}

			$other_service = self::get_other_service( $source );
			$other_options = self::get_legacy_credential_options( $other_service );
			$legacy        = self::replace_credential_pair(
				$other_options['client_id'],
				$other_options['client_secret'],
				$credentials,
				'legacy_' . $other_service,
				$owner
			);
			if ( is_wp_error( $legacy ) ) {
				return $legacy;
			}

			$current_source = self::get_legacy_credentials( $source );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( ! self::credentials_match( $current_source, $credentials ) ) {
				return new WP_Error(
					'google_oauth_credential_source_changed',
					'The selected Google OAuth credentials changed during migration. Please retry.'
				);
			}

			$shared = self::replace_credential_pair(
				self::SHARED_CLIENT_ID,
				self::SHARED_CLIENT_SECRET,
				$credentials,
				'shared',
				$owner
			);
			if ( is_wp_error( $shared ) ) {
				return $shared;
			}

			$cleanup = self::reconcile_mismatched_tokens( $owner );
			if ( is_wp_error( $cleanup ) ) {
				return $cleanup;
			}

			return array(
				'source'                   => $source,
				'requires_reauthorization' => $staged['requires_reauthorization'],
			);
		} finally {
			self::release_migration_lock( $lock_owner, $owner );
		}
	}

	/**
	 * Fail closed when a stored refresh token belongs to another OAuth client.
	 * Tokens created before client metadata existed retain their legacy
	 * compatibility behavior until an explicit migration stages that metadata.
	 *
	 * @param mixed $service Existing service selector.
	 * @return bool Whether token identity matches the resolved credentials.
	 */
	public static function token_matches_current_credentials( $service ) {
		$service          = self::normalize_service( $service );
		$stored_client_id = trim( (string) get_option( self::get_token_client_id_option( $service ), '' ) );
		if ( '' === $stored_client_id ) {
			return true;
		}

		$credentials = self::get_client_credentials( $service );
		return self::has_complete_credentials( $credentials )
			&& hash_equals( $stored_client_id, (string) $credentials['client_id'] );
	}

	/**
	 * Stage existing token identities before replacing credential pairs.
	 *
	 * @param string                     $new_client_id Selected destination client ID.
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return array{requires_reauthorization:list<string>}|WP_Error Reauthorization services or finite staging failure.
	 */
	private static function stage_token_client_ids( $new_client_id, Free_Library_Settings_Lock $owner ) {
		$requires_reauthorization = array();

		foreach ( array( 'drive', 'youtube' ) as $service ) {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( ! get_option( self::get_refresh_token_option( $service ) ) ) {
				continue;
			}

			$old_client_id = self::get_token_client_id( $service );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( '' === $old_client_id ) {
				return new WP_Error(
					'google_oauth_token_metadata_failed',
					'The existing Google authorization could not be associated with its OAuth client.',
					array( 'service' => $service )
				);
			}

			$stored_client_id = trim( (string) get_option( self::get_token_client_id_option( $service ), '' ) );
			if ( '' === $stored_client_id ) {
				$written = self::write_option_verified( self::get_token_client_id_option( $service ), $old_client_id, $owner );
				if ( is_wp_error( $written ) ) {
					if ( 'google_oauth_state_changed' === $written->get_error_code() ) {
						return $written;
					}
					return new WP_Error(
						'google_oauth_token_metadata_failed',
						'The existing Google authorization metadata could not be prepared safely.',
						array( 'service' => $service )
					);
				}
			}

			if ( ! hash_equals( $old_client_id, (string) $new_client_id ) ) {
				$requires_reauthorization[] = $service;
			}
		}

		return $owner->is_current() ? array( 'requires_reauthorization' => $requires_reauthorization ) : self::state_changed_error();
	}

	/**
	 * Clear stale authorization under the same original settings owner.
	 *
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return true|WP_Error Verified reconciliation or finite cleanup failure.
	 */
	private static function reconcile_mismatched_tokens( Free_Library_Settings_Lock $owner ) {
		$failed_services = array();

		foreach ( array( 'drive', 'youtube' ) as $service ) {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			$refresh_token_option = self::get_refresh_token_option( $service );
			if ( ! get_option( $refresh_token_option ) ) {
				if (
					self::option_exists( $refresh_token_option )
					|| self::option_exists( self::get_token_client_id_option( $service ) )
					|| self::option_exists( self::get_refresh_token_expires_at_option( $service ) )
				) {
					$cleared = self::clear_token( $service, $owner );
					if ( is_wp_error( $cleared ) ) {
						if ( 'google_oauth_state_changed' === $cleared->get_error_code() ) {
							return $cleared;
						}
						$failed_services[] = $service;
					}
				}
				continue;
			}

			$stored_client_id = trim( (string) get_option( self::get_token_client_id_option( $service ), '' ) );
			if ( '' === $stored_client_id ) {
				continue;
			}

			$credentials = self::get_client_credentials( $service );
			if (
				! self::has_complete_credentials( $credentials )
				|| hash_equals( $stored_client_id, (string) $credentials['client_id'] )
			) {
				continue;
			}

			$cleared = self::clear_token( $service, $owner );
			if ( is_wp_error( $cleared ) ) {
				if ( 'google_oauth_state_changed' === $cleared->get_error_code() ) {
					return $cleared;
				}
				$failed_services[] = $service;
			}
		}

		if ( ! $owner->is_current() ) {
			return self::state_changed_error();
		}
		if ( ! empty( $failed_services ) ) {
			return new WP_Error(
				'google_oauth_token_cleanup_failed',
				'One or more previous Google authorizations could not be cleared safely.',
				array( 'services' => $failed_services )
			);
		}

		return true;
	}

	/**
	 * Replace a credential pair with client ID as its final marker.
	 *
	 * @param string                                       $client_id_option Existing client ID option.
	 * @param string                                       $client_secret_option Existing client secret option.
	 * @param array{client_id:string,client_secret:string} $credentials Selected complete credential pair.
	 * @param string                                       $stage Existing finite migration stage.
	 * @param Free_Library_Settings_Lock                   $owner Original settings owner.
	 * @return true|WP_Error Verified replacement or finite write/scope failure.
	 */
	private static function replace_credential_pair( $client_id_option, $client_secret_option, $credentials, $stage, Free_Library_Settings_Lock $owner ) {
		foreach ( array( $client_id_option, $client_secret_option ) as $option_name ) {
			$deleted = self::delete_option_verified( $option_name, $owner );
			if ( is_wp_error( $deleted ) ) {
				return 'google_oauth_state_changed' === $deleted->get_error_code() ? $deleted : self::credential_write_error( $stage );
			}
		}

		$written = self::write_option_verified( $client_secret_option, $credentials['client_secret'], $owner );
		if ( is_wp_error( $written ) ) {
			return 'google_oauth_state_changed' === $written->get_error_code() ? $written : self::credential_write_error( $stage );
		}
		$written = self::write_option_verified( $client_id_option, $credentials['client_id'], $owner );
		if ( is_wp_error( $written ) ) {
			return 'google_oauth_state_changed' === $written->get_error_code() ? $written : self::credential_write_error( $stage );
		}

		return $owner->is_current() ? true : self::state_changed_error();
	}

	/**
	 * Return the existing bounded credential migration write failure.
	 *
	 * @param string $stage Existing finite migration stage.
	 * @return WP_Error Migration write failure with its existing stage.
	 */
	private static function credential_write_error( $stage ) {
		return new WP_Error(
			'google_oauth_credential_write_failed',
			'The Google OAuth credential migration could not be verified. Please retry.',
			array( 'stage' => $stage )
		);
	}

	/**
	 * Write and verify an option under one original settings owner.
	 *
	 * @param string                     $option_name Existing finite option name.
	 * @param mixed                      $value Expected persisted scalar value.
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return true|WP_Error Verified value or finite write/scope failure.
	 */
	private static function write_option_verified( $option_name, $value, Free_Library_Settings_Lock $owner ) {
		try {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			update_option( $option_name, $value, false );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			$missing = new stdClass();
			$stored  = get_option( $option_name, $missing );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
		} catch ( Throwable $error ) {
			return ! $owner->is_current() ? self::state_changed_error() : new WP_Error( 'google_oauth_option_write_failed', 'A Google OAuth option write could not be verified.' );
		}

		return $missing !== $stored && (string) $stored === (string) $value
			? true
			: new WP_Error( 'google_oauth_option_write_failed', 'A Google OAuth option write could not be verified.' );
	}

	/**
	 * Delete and verify an option under one original settings owner.
	 *
	 * @param string                     $option_name Existing finite option name.
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return true|WP_Error Verified absence or finite delete/scope failure.
	 */
	private static function delete_option_verified( $option_name, Free_Library_Settings_Lock $owner ) {
		try {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			delete_option( $option_name );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			$missing = new stdClass();
			$stored  = get_option( $option_name, $missing );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
		} catch ( Throwable $error ) {
			return ! $owner->is_current() ? self::state_changed_error() : new WP_Error( 'google_oauth_option_delete_failed', 'A Google OAuth option deletion could not be verified.' );
		}

		return $missing === $stored
			? true
			: new WP_Error( 'google_oauth_option_delete_failed', 'A Google OAuth option deletion could not be verified.' );
	}

	/**
	 * Check option presence using an identity sentinel.
	 *
	 * @param string $option_name Existing finite option name.
	 * @return bool Whether a stored option is present.
	 */
	private static function option_exists( $option_name ) {
		$missing = new stdClass();
		return get_option( $option_name, $missing ) !== $missing;
	}

	/**
	 * Acquire the existing short migration lease within the settings scope.
	 *
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return string|WP_Error Lease owner or finite busy/scope failure.
	 */
	private static function acquire_migration_lock( Free_Library_Settings_Lock $owner ) {
		$lock_owner = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'free-library-', true );
		$payload    = array(
			'owner'      => $lock_owner,
			'expires_at' => time() + self::MIGRATION_LOCK_TTL,
		);

		try {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			$added = add_option( self::MIGRATION_LOCK, $payload, '', false );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( $added ) {
				return $lock_owner;
			}

			$current = get_option( self::MIGRATION_LOCK, array() );
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			if ( is_array( $current ) && (int) ( $current['expires_at'] ?? 0 ) < time() ) {
				delete_option( self::MIGRATION_LOCK );
				if ( ! $owner->is_current() ) {
					return self::state_changed_error();
				}
				$added = add_option( self::MIGRATION_LOCK, $payload, '', false );
				if ( ! $owner->is_current() ) {
					return self::state_changed_error();
				}
				if ( $added ) {
					return $lock_owner;
				}
			}
		} catch ( Throwable $error ) {
			if ( ! $owner->is_current() ) {
				return self::state_changed_error();
			}
			return new WP_Error( 'google_oauth_migration_busy', 'The Google OAuth credential migration lock is unavailable. Please retry.' );
		}

		return new WP_Error( 'google_oauth_migration_busy', 'Another Google OAuth credential migration is in progress. Please retry.' );
	}

	/**
	 * Release only the matching migration lease while its scope remains current.
	 *
	 * @param mixed                      $lock_owner Locally acquired migration lease owner.
	 * @param Free_Library_Settings_Lock $owner Original settings owner.
	 * @return void Uncertain leases remain for their existing TTL.
	 */
	private static function release_migration_lock( $lock_owner, Free_Library_Settings_Lock $owner ) {
		try {
			if ( ! $owner->is_current() ) {
				return;
			}
			$current = get_option( self::MIGRATION_LOCK, array() );
			if ( ! $owner->is_current() ) {
				return;
			}
			if (
				is_array( $current )
				&& ! empty( $current['owner'] )
				&& is_string( $lock_owner )
				&& hash_equals( (string) $current['owner'], $lock_owner )
			) {
				delete_option( self::MIGRATION_LOCK );
				if ( ! $owner->is_current() ) {
					return;
				}
			}
		} catch ( Throwable $error ) {
			// The short TTL permits safe recovery without masking migration outcome.
			return;
		}
	}

	/**
	 * Capture one existing settings owner; never acquire or adopt another scope.
	 *
	 * @param Free_Library_Settings_Lock|null $owner Explicit original owner, if provided.
	 * @return Free_Library_Settings_Lock|WP_Error Admitted owner or finite scope failure.
	 */
	private static function resolve_owner( ?Free_Library_Settings_Lock $owner ): Free_Library_Settings_Lock|WP_Error {
		try {
			if ( ! class_exists( 'Free_Library_Settings_Lock' ) ) {
				return self::state_changed_error();
			}
			if ( null === $owner ) {
				$owner = Free_Library_Settings_Lock::current();
			}
			return $owner instanceof Free_Library_Settings_Lock && $owner->is_current() ? $owner : self::state_changed_error();
		} catch ( Throwable $error ) {
			return self::state_changed_error();
		}
	}

	/**
	 * Return only the finite missing/lost-scope error.
	 *
	 * @return WP_Error Original settings ownership is unavailable.
	 */
	private static function state_changed_error(): WP_Error {
		return new WP_Error( 'google_oauth_state_changed', __( 'Google authorization changed. Reload and try again.', 'free-library' ) );
	}

	/**
	 * Compare complete credential pairs using their existing equality rules.
	 *
	 * @param array{client_id:string,client_secret:string} $left First candidate pair.
	 * @param array{client_id:string,client_secret:string} $right Second candidate pair.
	 * @return bool Whether both complete pairs match.
	 */
	private static function credentials_match( $left, $right ) {
		return self::has_complete_credentials( $left )
			&& self::has_complete_credentials( $right )
			&& hash_equals( (string) $left['client_id'], (string) $right['client_id'] )
			&& hash_equals( (string) $left['client_secret'], (string) $right['client_secret'] );
	}

	/**
	 * Return the existing legacy credential option names.
	 *
	 * @param mixed $service Existing service selector.
	 * @return array{client_id:string,client_secret:string} Finite client ID and secret option names.
	 */
	private static function get_legacy_credential_options( $service ) {
		if ( 'youtube' === self::normalize_service( $service ) ) {
			return array(
				'client_id'     => 'free_library_youtube_client_id',
				'client_secret' => 'free_library_youtube_client_secret',
			);
		}

		return array(
			'client_id'     => 'free_library_google_drive_client_id',
			'client_secret' => 'free_library_google_drive_client_secret',
		);
	}

	/**
	 * Preserve the exact YouTube selector and default all other values to Drive.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Existing normalized service name.
	 */
	private static function normalize_service( $service ) {
		return 'youtube' === $service ? 'youtube' : 'drive';
	}

	/**
	 * Return the other service for the existing normalized selector.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Other existing service name.
	 */
	private static function get_other_service( $service ) {
		return 'youtube' === self::normalize_service( $service ) ? 'drive' : 'youtube';
	}

	/**
	 * Return the existing refresh-token option name for a service.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Finite refresh-token option name.
	 */
	private static function get_refresh_token_option( $service ) {
		return 'youtube' === self::normalize_service( $service )
			? 'free_library_youtube_refresh_token'
			: 'free_library_google_drive_refresh_token';
	}

	/**
	 * Return the existing token client-ID option name for a service.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Finite token client-ID option name.
	 */
	private static function get_token_client_id_option( $service ) {
		return 'youtube' === self::normalize_service( $service )
			? 'free_library_youtube_token_client_id'
			: 'free_library_google_drive_token_client_id';
	}

	/**
	 * Return the existing refresh-token expiry option name for a service.
	 *
	 * @param mixed $service Existing service selector.
	 * @return string Finite refresh-token expiry option name.
	 */
	private static function get_refresh_token_expires_at_option( $service ) {
		return 'youtube' === self::normalize_service( $service )
			? 'free_library_youtube_refresh_token_expires_at'
			: 'free_library_google_drive_refresh_token_expires_at';
	}
}
