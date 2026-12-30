<?php
/**
 * Free Library settings service.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Settings_Lock', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-settings-lock.php';
}

if ( ! class_exists( 'Free_Library_Comment_Policy', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-comment-policy.php';
}

if ( ! class_exists( 'Free_Library_Presented_Person', false ) ) {
	require_once __DIR__ . '/class-free-library-presented-person.php';
}

if ( ! class_exists( 'Free_Library_Ratings', false ) ) {
	require_once __DIR__ . '/class-free-library-ratings.php';
}

/**
 * Administrator-only settings read/write boundary.
 *
 * This service deliberately uses the existing WordPress options as its
 * persistence authority.  It does not introduce a second configuration store,
 * perform migration work, or construct provider clients for read requests.
 */
final class Free_Library_Settings_Service {

	const SETTINGS_LOCK_TIMEOUT = 0;
	const SETTINGS_LOCK_PREFIX  = 'free_library_settings_';
	const MAX_TEXT_LENGTH       = 2048;
	const MAX_MIMETYPE_LENGTH   = 8192;

	const DEFAULT_ENCRYPTION_MIMETYPES = "application/pdf\napplication/epub+zip\ntext/plain\napplication/rtf\napplication/vnd.oasis.opendocument.text\napplication/vnd.openxmlformats-officedocument.wordprocessingml.document\napplication/msword\napplication/vnd.openxmlformats-officedocument.presentationml.presentation\napplication/vnd.ms-powerpoint\napplication/x-mobipocket-ebook\napplication/vnd.amazon.mobi8-ebook\nimage/vnd.djvu";

	/**
	 * Public setting keys mapped to existing WordPress option names.
	 *
	 * @var array<string,string>
	 */
	private static $value_options = array(
		'page_id'                 => 'free_library_page_id',
		'catalogue_visibility'    => 'free_library_catalogue_visibility',
		'access_visibility'       => 'free_library_access_visibility',
		'localization_enabled'    => 'free_library_localization_enabled',
		'variant_player_enabled'  => 'free_library_variant_player_enabled',
		'reading_apps_enabled'    => 'free_library_reading_apps_enabled',
		'hide_catalogue_intro'    => 'free_library_hide_catalogue_intro',
		'catalogue_paging'        => 'free_library_catalogue_paging',
		'comments'                => 'free_library_comments',
		'personal_ratings'        => 'free_library_personal_ratings',
		'accounts_here'           => 'free_library_accounts_here',
		'own_works'               => 'free_library_own_works',
		'people_lookup'           => 'free_library_people_lookup',
		'presented_person'        => 'free_library_presented_person',
		'invitations_enabled'     => 'free_library_invitations_enabled',
		'video_stream_provider'   => 'free_library_video_stream_provider',
		'video_archive_provider'  => 'free_library_video_archive_provider',
		'google_oauth_client_id'  => 'free_library_google_oauth_client_id',
		'google_drive_client_id'  => 'free_library_google_drive_client_id',
		'youtube_client_id'       => 'free_library_youtube_client_id',
		'google_drive_folder_id'  => 'free_library_google_drive_folder_id',
		'gdrive_only_uploads'     => 'free_library_gdrive_only_uploads',
		'direct_upload_threshold' => 'free_library_direct_upload_threshold',
		'bp_bio_field_name'       => 'free_library_bp_bio_field_name',
		'encryption_enable'       => 'free_library_encryption_enable',
		'encryption_mimetypes'    => 'free_library_encryption_mimetypes',
		'recommendation_settings' => 'free_library_recommendation_settings',
	);

	/**
	 * Secret and token keys included only in the internal revision state.
	 *
	 * @var array<string,string>
	 */
	private static $secret_options = array(
		'google_api_key'             => 'free_library_google_api_key',
		'google_oauth_client_secret' => 'free_library_google_oauth_client_secret',
		'google_drive_client_secret' => 'free_library_google_drive_client_secret',
		'youtube_client_secret'      => 'free_library_youtube_client_secret',
		'encryption_key'             => 'free_library_encryption_key',
		'google_drive_refresh_token' => 'free_library_google_drive_refresh_token',
		'youtube_refresh_token'      => 'free_library_youtube_refresh_token',
		'drive_token_client_id'      => 'free_library_google_drive_token_client_id',
		'youtube_token_client_id'    => 'free_library_youtube_token_client_id',
		'drive_token_expires_at'     => 'free_library_google_drive_refresh_token_expires_at',
		'youtube_token_expires_at'   => 'free_library_youtube_refresh_token_expires_at',
	);

	/**
	 * Secret fields accepted by ordinary settings updates.
	 *
	 * @var string[]
	 */
	private static $editable_secrets = array(
		'google_api_key',
		'google_oauth_client_secret',
		'google_drive_client_secret',
		'youtube_client_secret',
	);

	/**
	 * Credential options whose changes invalidate provider tokens.
	 *
	 * @var string[]
	 */
	private static $oauth_options = array(
		'free_library_google_oauth_client_id',
		'free_library_google_oauth_client_secret',
		'free_library_google_drive_client_id',
		'free_library_google_drive_client_secret',
		'free_library_youtube_client_id',
		'free_library_youtube_client_secret',
	);

	/**
	 * Return the administrator settings snapshot.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function read() {
		$permission = self::require_admin();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		try {
			return self::snapshot();
		} catch ( Throwable $exception ) {
			return self::error( 'settings_unavailable', __( 'Library settings are temporarily unavailable. Please retry.', 'free-library' ), 500 );
		}
	}

	/**
	 * Apply one expected-revision settings update.
	 *
	 * @param mixed $payload Raw settings update payload before validation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function update( $payload ) {
		$permission = self::require_admin();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		try {
			if ( ! self::refresh_option_cache( $lock ) ) {
				return self::state_changed_error();
			}
			$prepared = self::prepare_update( $payload );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}
			$current = self::internal_state();
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( ! hash_equals( (string) $prepared['expected_revision'], (string) $current['revision'] ) ) {
				return self::error( 'settings_revision_conflict', __( 'These settings are out of date. Reload and try again.', 'free-library' ), 409 );
			}

			$validation = self::validate_prepared_against_current( $prepared, $current );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}

			$oauth_changed = self::oauth_changed( $current, $prepared );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( $oauth_changed ) {
				$cleanup = self::clear_oauth_tokens( $lock );
				if ( is_wp_error( $cleanup ) ) {
					return $cleanup;
				}
			}

			$write_result = self::persist_prepared( $prepared, $current, $lock );
			if ( is_wp_error( $write_result ) ) {
				return $write_result;
			}

			if ( $write_result['changed'] && function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}

			return self::owned_snapshot( $lock );
		} catch ( Throwable $exception ) {
			return self::error( 'settings_update_failed', __( 'Settings could not be saved completely. Reload and review the current values before retrying.', 'free-library' ), 500 );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Run one explicit Google Drive/YouTube action.
	 *
	 * @param mixed $payload Raw provider action payload before validation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function google_action( $payload ) {
		$permission = self::require_admin();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), array( 'service', 'action' ) ) || ! array_key_exists( 'service', $payload ) || ! array_key_exists( 'action', $payload ) || ! is_string( $payload['service'] ) || ! is_string( $payload['action'] ) ) {
			return self::error( 'invalid_google_action', __( 'The Google settings action is invalid.', 'free-library' ), 400 );
		}

		$service = $payload['service'];
		$action  = $payload['action'];
		if ( ! in_array( $service, array( 'drive', 'youtube' ), true ) || ! in_array( $action, array( 'connect', 'disconnect', 'migrate' ), true ) ) {
			return self::error( 'invalid_google_action', __( 'The Google settings action is invalid.', 'free-library' ), 400 );
		}

		try {
			if ( 'connect' === $action ) {
				$provider = self::provider( $service );
				if ( is_wp_error( $provider ) ) {
					return $provider;
				}
				$url = $provider->get_auth_url();
				if ( ! is_string( $url ) || '' === $url || '#' === $url ) {
					return self::error( 'google_unavailable', __( 'Google authorization is not available. Check the provider configuration and try again.', 'free-library' ), 503 );
				}
				return array( 'authorization_url' => $url );
			}

			if ( 'migrate' === $action ) {
				$lock = self::acquire_lock();
				if ( is_wp_error( $lock ) ) {
					return $lock;
				}
				try {
					if ( ! self::refresh_option_cache( $lock ) ) {
						return self::state_changed_error();
					}
					if ( ! class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
						return self::error( 'google_unavailable', __( 'Google authorization is not available. Check the provider configuration and try again.', 'free-library' ), 503 );
					}
					$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( $service, $lock );
					if ( ! $lock->is_current() ) {
						return self::state_changed_error();
					}
					if ( is_wp_error( $result ) ) {
						return self::error( 'google_migration_failed', __( 'Google credentials could not be migrated safely. Review the current credentials and retry.', 'free-library' ), 500 );
					}
					return self::owned_snapshot( $lock );
				} finally {
					self::release_lock( $lock );
				}
			}

			$lock = self::acquire_lock();
			if ( is_wp_error( $lock ) ) {
				return $lock;
			}
			try {
				if ( ! self::refresh_option_cache( $lock ) ) {
					return self::state_changed_error();
				}
				$provider = self::provider( $service );
				if ( ! $lock->is_current() ) {
					return self::state_changed_error();
				}
				if ( is_wp_error( $provider ) ) {
					return $provider;
				}
				$result = $provider->deauthorize();
				if ( ! $lock->is_current() ) {
					return self::state_changed_error();
				}
				if ( is_wp_error( $result ) || false === $result ) {
					return self::error( 'google_disconnect_failed', __( 'Google authorization could not be disconnected safely.', 'free-library' ), 500 );
				}
				if ( ! self::refresh_option_cache( $lock ) ) {
					return self::state_changed_error();
				}
				foreach ( array( self::token_option( $service ), self::token_client_option( $service ), self::token_expiry_option( $service ) ) as $option ) {
					$present = self::option_present( $option );
					if ( ! $lock->is_current() ) {
						return self::state_changed_error();
					}
					if ( $present ) {
						return self::error( 'google_disconnect_failed', __( 'Google authorization could not be disconnected safely.', 'free-library' ), 500 );
					}
				}
				return self::owned_snapshot( $lock );
			} finally {
				self::release_lock( $lock );
			}
		} catch ( Throwable $exception ) {
			return self::error( 'google_action_failed', __( 'The Google settings action could not be completed safely.', 'free-library' ), 500 );
		}
	}

	/**
	 * Complete one existing Google OAuth callback under the settings lock.
	 *
	 * @param mixed $service Provider choice before validation.
	 * @param mixed $code    Authorization code before validation.
	 * @return true|WP_Error
	 */
	public static function complete_google_authorization( $service, $code ) {
		$permission = self::require_admin();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! is_string( $service ) || ! in_array( $service, array( 'drive', 'youtube' ), true ) || ! is_string( $code ) || '' === trim( $code ) || self::length( $code ) > self::MAX_TEXT_LENGTH ) {
			return self::error( 'invalid_google_callback', __( 'The Google authorization callback is invalid.', 'free-library' ), 400 );
		}

		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( ! self::refresh_option_cache( $lock ) ) {
				return self::state_changed_error();
			}
			$provider = self::provider( $service );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( is_wp_error( $provider ) ) {
				return $provider;
			}
			if ( ! is_callable( array( $provider, 'handle_oauth_callback' ) ) ) {
				return self::error( 'google_unavailable', __( 'Google authorization is not available. Check the provider configuration and try again.', 'free-library' ), 503 );
			}
			$result = $provider->handle_oauth_callback( $code );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( true !== $result ) {
				return self::error( 'google_callback_failed', __( 'Google authorization could not be completed safely. Please retry.', 'free-library' ), 500 );
			}
			return true;
		} catch ( Throwable $exception ) {
			return self::error( 'google_callback_failed', __( 'Google authorization could not be completed safely. Please retry.', 'free-library' ), 500 );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Generate an immutable encryption key or explicitly reveal an existing key.
	 *
	 * @param mixed $payload Raw encryption-key action payload before validation.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function encryption_key_action( $payload ) {
		$permission = self::require_admin();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! is_array( $payload ) || 1 !== count( $payload ) || ! isset( $payload['action'] ) || ! is_string( $payload['action'] ) || ! in_array( $payload['action'], array( 'generate', 'reveal' ), true ) ) {
			return self::error( 'invalid_encryption_action', __( 'The encryption-key action is invalid.', 'free-library' ), 400 );
		}

		if ( 'reveal' === $payload['action'] ) {
			$key = (string) get_option( 'free_library_encryption_key', '' );
			if ( 32 !== strlen( $key ) ) {
				return self::error( 'encryption_key_unavailable', __( 'A valid encryption key is not configured.', 'free-library' ), 409 );
			}
			return array( 'key' => $key );
		}

		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( ! self::refresh_option_cache( $lock ) ) {
				return self::state_changed_error();
			}
			$missing = '__free_library_missing__';
			$current = get_option( 'free_library_encryption_key', $missing );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( $missing === $current ) {
				$generated = wp_generate_password( 32, false );
				if ( ! $lock->is_current() ) {
					return self::state_changed_error();
				}
				$added = 32 === strlen( $generated ) && add_option( 'free_library_encryption_key', $generated, '', false );
				if ( ! $lock->is_current() ) {
					return self::state_changed_error();
				}
				$current = get_option( 'free_library_encryption_key', $missing );
				if ( ! $lock->is_current() ) {
					return self::state_changed_error();
				}
				if ( ! $added ) {
					if ( $missing === $current ) {
						return self::error( 'encryption_key_failed', __( 'The encryption key could not be generated safely. Please retry.', 'free-library' ), 500 );
					}
					if ( 32 !== strlen( (string) $current ) ) {
						return self::error( 'encryption_key_invalid', __( 'An existing encryption key is invalid and cannot be replaced.', 'free-library' ), 409 );
					}
				} elseif ( $current !== $generated ) {
					return self::error( 'encryption_key_failed', __( 'The encryption key could not be generated safely. Please retry.', 'free-library' ), 500 );
				}
			} elseif ( 32 !== strlen( (string) $current ) ) {
				return self::error( 'encryption_key_invalid', __( 'An existing encryption key is invalid and cannot be replaced.', 'free-library' ), 409 );
			}
			return self::owned_snapshot( $lock );
		} catch ( Throwable $exception ) {
			return self::error( 'encryption_key_failed', __( 'The encryption key could not be generated safely. Please retry.', 'free-library' ), 500 );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Require the current principal to administer settings.
	 *
	 * @return true|WP_Error
	 */
	private static function require_admin() {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return self::error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), 401 );
		}
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return self::error( 'rest_forbidden', __( 'You are not allowed to manage Library settings.', 'free-library' ), 403 );
		}
		return true;
	}

	/**
	 * Build a settings response with secret presence flags.
	 *
	 * @return array<string,mixed>
	 */
	private static function snapshot() {
		$state        = self::internal_state();
		$values       = $state['values'];
		if ( ! self::has_invitations() ) {
			unset( $values['invitations_enabled'], $values['accounts_here'] );
			if ( 'on' !== $values['own_works'] ) {
				unset( $values['own_works'] );
			}
		}
		$raw_secrets  = $state['raw_secrets'];
		$secret_flags = array();
		foreach ( array_merge( self::$editable_secrets, array( 'encryption_key' ) ) as $key ) {
			$secret_flags[ $key ] = '' !== (string) ( $raw_secrets[ $key ] ?? '' );
		}

		return array(
			'revision'     => $state['revision'],
			'values'       => $values,
			'secrets'      => $secret_flags,
			'pages'        => self::pages(),
			'status'       => self::status(),
			'settings_url' => self::settings_url(),
		);
	}

	/**
	 * Expose a command response only while its original owner remains current.
	 *
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return array<string,mixed>|WP_Error Current snapshot or finite refusal.
	 */
	private static function owned_snapshot( Free_Library_Settings_Lock $lock ) {
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		$snapshot = self::snapshot();
		return $lock->is_current() ? $snapshot : self::state_changed_error();
	}

	/**
	 * Refuse further work after a settings command loses its original owner.
	 *
	 * @return WP_Error Existing state requires a fresh operator review.
	 */
	private static function state_changed_error(): WP_Error {
		return self::error( 'settings_state_changed', __( 'Settings changed while this operation was in progress. Reload and try again.', 'free-library' ), 409 );
	}

	/**
	 * Read internal option state and derive its revision.
	 *
	 * @return array<string,mixed>
	 */
	private static function internal_state() {
		$values      = self::values();
		$raw_secrets = array();
		foreach ( self::$secret_options as $key => $option ) {
			$raw_secrets[ $key ] = get_option( $option, '' );
		}
		$revision_data = array(
			'values'  => $values,
			'secrets' => $raw_secrets,
		);
		ksort( $revision_data['values'] );
		ksort( $revision_data['secrets'] );
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $revision_data ) : json_encode( $revision_data );
		if ( ! is_string( $json ) ) {
			$json = serialize( $revision_data );
		}
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : 'free-library-settings' );
		return array(
			'values'      => $values,
			'raw_secrets' => $raw_secrets,
			'revision'    => hash_hmac( 'sha256', $json, (string) $salt ),
		);
	}

	/**
	 * How the catalogue shows a long list: `pages`, or `scroll` when it goes on by itself.
	 *
	 * Until somebody chooses, the kind of library decides: a library for one's own use goes on.
	 *
	 * @return 'pages'|'scroll'
	 */
	public static function catalogue_paging(): string {
		$chosen = get_option( 'free_library_catalogue_paging', '' );
		if ( 'pages' === $chosen || 'scroll' === $chosen ) {
			return $chosen;
		}
		return Free_Library_Installation_Context::is_for_own_use() ? 'scroll' : 'pages';
	}

	/**
	 * Read current public option values.
	 *
	 * @return array<string,mixed>
	 */
	private static function values() {
		$recommendation = class_exists( 'Free_Library_Recommendations' )
			? Free_Library_Recommendations::settings()
			: array(
				'used'         => true,
				'enabled'      => false,
				'label'        => 'Editorial selection',
				'curator_name' => '',
				'show_note'    => true,
			);
		return array(
			'page_id'                 => (int) get_option( 'free_library_page_id', 0 ),
			'catalogue_visibility'    => (string) get_option( 'free_library_catalogue_visibility', 'public' ),
			'access_visibility'       => (string) get_option( 'free_library_access_visibility', 'public' ),
			'localization_enabled'    => self::truth( get_option( 'free_library_localization_enabled', false ) ),
			'variant_player_enabled'  => self::truth( get_option( 'free_library_variant_player_enabled', false ) ),
			'reading_apps_enabled'    => self::truth( get_option( 'free_library_reading_apps_enabled', false ) ),
			'hide_catalogue_intro'    => self::truth( get_option( 'free_library_hide_catalogue_intro', false ) ),
			'catalogue_paging'        => self::catalogue_paging(),
			'comments'                => Free_Library_Comment_Policy::mode(),
			'personal_ratings'        => Free_Library_Ratings::are_used() ? 'on' : 'off',
			'accounts_here'           => class_exists( 'Free_Library_Accounts', false ) && Free_Library_Accounts::are_looked_after() ? 'on' : 'off',
			'own_works'               => Free_Library_Own_Works::are_kept() ? 'on' : 'off',
			'people_lookup'           => 'on' === (string) get_option( 'free_library_people_lookup', '' ) ? 'on' : 'off',
			'presented_person'        => Free_Library_Presented_Person::chosen(),
			'invitations_enabled'     => self::truth( get_option( 'free_library_invitations_enabled', false ) ),
			'video_stream_provider'   => (string) get_option( 'free_library_video_stream_provider', 'youtube' ),
			'video_archive_provider'  => (string) get_option( 'free_library_video_archive_provider', 'google_drive' ),
			'google_oauth_client_id'  => (string) get_option( 'free_library_google_oauth_client_id', '' ),
			'google_drive_client_id'  => (string) get_option( 'free_library_google_drive_client_id', '' ),
			'youtube_client_id'       => (string) get_option( 'free_library_youtube_client_id', '' ),
			'google_drive_folder_id'  => (string) get_option( 'free_library_google_drive_folder_id', '' ),
			'gdrive_only_uploads'     => self::truth( get_option( 'free_library_gdrive_only_uploads', false ) ),
			'direct_upload_threshold' => (int) get_option( 'free_library_direct_upload_threshold', 100 ),
			'bp_bio_field_name'       => (string) get_option( 'free_library_bp_bio_field_name', 'Bio' ),
			'encryption_enable'       => self::truth( get_option( 'free_library_encryption_enable', false ) ),
			'encryption_mimetypes'    => (string) get_option( 'free_library_encryption_mimetypes', self::DEFAULT_ENCRYPTION_MIMETYPES ),
			'recommendation_settings' => $recommendation,
		);
	}

	/**
	 * Report local capabilities and passive provider status.
	 *
	 * @return array<string,mixed>
	 */
	private static function status() {
		$drive   = self::provider_status( 'drive' );
		$youtube = self::provider_status( 'youtube' );
		return array(
			'localization_ready'      => function_exists( 'free_library_localization_migration_ready' ) && (bool) free_library_localization_migration_ready(),
			'imagick_available'       => class_exists( 'Imagick', false ),
			'google_client_available' => class_exists( 'Google_Client' ),
			'oauth_redirect_uri'      => function_exists( 'admin_url' ) ? (string) admin_url( 'options-general.php?page=free-library-settings' ) : '',
			'protected_media'         => self::protected_media_status(),
			'drive'                   => $drive,
			'youtube'                 => $youtube,
		);
	}

	/**
	 * Report the protected media root readiness without creating it.
	 *
	 * @return array{path:string,ready:bool,reason:string}
	 */
	private static function protected_media_status(): array {
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			return array(
				'path'   => '',
				'ready'  => false,
				'reason' => 'storage_unavailable',
			);
		}
		try {
			$storage = new Free_Library_Local_Storage( false );
			return $storage->protected_root_status();
		} catch ( Throwable $error ) {
			return array(
				'path'   => '',
				'ready'  => false,
				'reason' => 'storage_unavailable',
			);
		}
	}

	/**
	 * Read configured credentials and token status without constructing a provider.
	 *
	 * @param string $service Validated drive or youtube service choice.
	 * @return array<string,mixed>
	 */
	private static function provider_status( $service ) {
		$credentials = array(
			'client_id'     => '',
			'client_secret' => '',
			'source'        => 'incomplete',
		);
		if ( class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
			$read        = Free_Library_Google_OAuth_Credentials::get_client_credentials( $service );
			$credentials = array_merge( $credentials, $read );
		}
		$token      = (string) get_option( self::token_option( $service ), '' );
		$expires_at = class_exists( 'Free_Library_Google_OAuth_Credentials' )
			? (int) Free_Library_Google_OAuth_Credentials::get_refresh_token_expires_at( $service )
			: (int) get_option( self::token_expiry_option( $service ), 0 );
		$matches    = true;
		if ( class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
			$matches = (bool) Free_Library_Google_OAuth_Credentials::token_matches_current_credentials( $service );
		}
		$configured = ! empty( $credentials['client_id'] ) && ! empty( $credentials['client_secret'] );
		$connected  = $configured && '' !== $token && $matches && ( ! $expires_at || time() < $expires_at );
		return array(
			'configured'        => $configured,
			'connected'         => $connected,
			'expires_at'        => $expires_at,
			'credential_source' => (string) $credentials['source'],
		);
	}

	/**
	 * List published page choices and retain the current selection.
	 *
	 * @return array<int,array{id:int,title:string}>
	 */
	private static function pages() {
		if ( ! function_exists( 'get_pages' ) ) {
			return array();
		}
		$pages = get_pages(
			array(
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'sort_column'  => 'post_title',
				'sort_order'   => 'ASC',
				// Bound the query itself: get_pages() applies 'number' in PHP
				// when it walks a hierarchy, so flat ordering is required for
				// the limit to reach SQL. The current selection is appended
				// separately below when it falls outside this page.
				'number'       => 200,
				'hierarchical' => false,
			)
		);
		if ( ! is_array( $pages ) ) {
			return array();
		}
		$current = (int) get_option( 'free_library_page_id', 0 );
		$result  = array();
		foreach ( $pages as $page ) {
			$page_data = (array) $page;
			$id        = (int) $page_data['ID'];
			if ( $id < 1 ) {
				continue;
			}
			$title         = (string) $page_data['post_title'];
			$result[ $id ] = array(
				'id'    => $id,
				'title' => self::plain_title( $title ),
			);
			if ( count( $result ) >= 200 ) {
				break;
			}
		}
		if ( $current > 0 && ! isset( $result[ $current ] ) ) {
			$page      = function_exists( 'get_post' ) ? get_post( $current ) : null;
			$page_data = (array) $page;
			if ( $page && 'page' === (string) ( $page_data['post_type'] ?? '' ) && 'publish' === (string) ( $page_data['post_status'] ?? '' ) ) {
				$result[ $current ] = array(
					'id'    => $current,
					'title' => self::plain_title( (string) ( $page_data['post_title'] ?? '' ) ),
				);
			}
		}
		return array_values( $result );
	}

	/**
	 * Strip markup and bound a page title.
	 *
	 * @param string $title Page title.
	 * @return string
	 */
	private static function plain_title( $title ) {
		$title = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $title ) : strip_tags( $title );
		return trim( function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 255 ) : substr( $title, 0, 255 ) );
	}

	/**
	 * Resolve the existing frontend settings URL.
	 *
	 * @return string
	 */
	private static function settings_url() {
		if ( class_exists( 'Free_Library_Settings' ) ) {
			return (string) Free_Library_Settings::frontend_url();
		}
		if ( function_exists( 'free_library_get_catalogue_url' ) ) {
			return (string) free_library_get_catalogue_url();
		}
		return '';
	}

	/**
	 * Validate and normalize one raw settings update.
	 *
	 * @param mixed $payload Raw settings payload before validation.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function prepare_update( $payload ) {
		$allowed = array( 'expected_revision', 'changes', 'clear_secrets' );
		if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), $allowed ) || ! array_key_exists( 'expected_revision', $payload ) || ! is_string( $payload['expected_revision'] ) || ! preg_match( '/\A[0-9a-f]{64}\z/i', $payload['expected_revision'] ) || ! array_key_exists( 'changes', $payload ) || ! is_array( $payload['changes'] ) ) {
			return self::error( 'invalid_settings_request', __( 'The settings request is invalid.', 'free-library' ), 400 );
		}
		$clear = $payload['clear_secrets'] ?? array();
		if ( ! is_array( $clear ) ) {
			return self::error( 'invalid_settings_request', __( 'The settings request is invalid.', 'free-library' ), 400 );
		}
		foreach ( $clear as $secret ) {
			if ( ! is_string( $secret ) || ! in_array( $secret, self::$editable_secrets, true ) ) {
				return self::error( 'invalid_settings_request', __( 'The settings request is invalid.', 'free-library' ), 400 );
			}
		}

		$current         = self::values();
		$desired         = $current;
		$secret_changes  = array();
		$changes         = $payload['changes'];
		$allowed_changes = array_merge( array_keys( self::$value_options ), self::$editable_secrets );
		if ( ! self::has_invitations() ) {
			$allowed_changes = array_diff( $allowed_changes, array( 'invitations_enabled', 'accounts_here' ), Free_Library_Own_Works::are_kept() ? array() : array( 'own_works' ) );
		}
		foreach ( $changes as $key => $value ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed_changes, true ) ) {
				return self::error( 'invalid_settings_field', __( 'The settings request contains an unknown field.', 'free-library' ), 400 );
			}
			if ( in_array( $key, self::$editable_secrets, true ) ) {
				if ( ! is_string( $value ) || self::length( $value ) > self::MAX_TEXT_LENGTH ) {
					return self::error( 'invalid_settings_field', __( 'The settings request contains an invalid value.', 'free-library' ), 400 );
				}
				if ( '' !== $value ) {
					$secret_changes[ $key ] = $value;
				}
				continue;
			}
			$validated = self::validate_value( $key, $value );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			if ( 'recommendation_settings' === $key ) {
				$validated = array_merge( (array) $current['recommendation_settings'], $validated );
				if ( class_exists( 'Free_Library_Recommendations' ) ) {
					$validated = Free_Library_Recommendations::sanitize_settings( $validated );
				}
			}
			$desired[ $key ] = $validated;
		}
		foreach ( $clear as $secret ) {
			$secret_changes[ $secret ] = '';
		}

		return array(
			'expected_revision' => $payload['expected_revision'],
			'desired'           => $desired,
			'changes'           => $changes,
			'secret_changes'    => $secret_changes,
			'clear_secrets'     => array_values( array_unique( $clear ) ),
		);
	}

	/** Whether this site has the invitations switch at all. */
	private static function has_invitations(): bool {
		return class_exists( 'Free_Library_Invitations', false ) && Free_Library_Invitations::available();
	}

	/**
	 * Validate one editable non-secret field.
	 *
	 * @param string $key   Editable field key.
	 * @param mixed  $value Observed field input.
	 * @return int|bool|string|array<string,mixed>|WP_Error
	 */
	private static function validate_value( $key, $value ) {
		if ( in_array( $key, array( 'page_id', 'direct_upload_threshold' ), true ) ) {
			if ( ! is_int( $value ) ) {
				return self::error( 'invalid_settings_field', __( 'The settings request contains an invalid value.', 'free-library' ), 400 );
			}
			if ( 'page_id' === $key && $value < 0 ) {
				return self::error( 'invalid_settings_field', __( 'The selected Library page is invalid.', 'free-library' ), 400 );
			}
			if ( 'direct_upload_threshold' === $key && ( $value < 1 || $value > 102400 ) ) {
				return self::error( 'invalid_settings_field', __( 'The direct-upload threshold is out of range.', 'free-library' ), 400 );
			}
			return $value;
		}
		if ( in_array( $key, array( 'localization_enabled', 'variant_player_enabled', 'reading_apps_enabled', 'hide_catalogue_intro', 'invitations_enabled', 'gdrive_only_uploads', 'encryption_enable' ), true ) ) {
			return is_bool( $value ) ? $value : self::error( 'invalid_settings_field', __( 'The settings request contains an invalid boolean.', 'free-library' ), 400 );
		}
		if ( in_array( $key, array( 'catalogue_visibility', 'access_visibility' ), true ) ) {
			return is_string( $value ) && in_array( $value, array( 'public', 'members_only' ), true ) ? $value : self::error( 'invalid_settings_field', __( 'The selected visibility is invalid.', 'free-library' ), 400 );
		}
		if ( 'comments' === $key ) {
			return is_string( $value ) && in_array( $value, Free_Library_Comment_Policy::MODES, true ) ? $value : self::error( 'invalid_settings_field', __( 'The selected comments setting is invalid.', 'free-library' ), 400 );
		}
		if ( 'catalogue_paging' === $key ) {
			return in_array( $value, array( 'pages', 'scroll' ), true ) ? $value : self::error( 'invalid_settings_field', __( 'The settings request contains an invalid value.', 'free-library' ), 400 );
		}
		if ( in_array( $key, array( 'personal_ratings', 'accounts_here', 'own_works', 'people_lookup' ), true ) ) {
			return in_array( $value, array( 'on', 'off' ), true ) ? $value : self::error( 'invalid_settings_field', __( 'The settings request contains an invalid value.', 'free-library' ), 400 );
		}
		if ( 'presented_person' === $key ) {
			return Free_Library_Presented_Person::checked( $value );
		}
		if ( 'video_stream_provider' === $key ) {
			return is_string( $value ) && in_array( $value, array( 'youtube', 'original_file' ), true ) ? $value : self::error( 'invalid_settings_field', __( 'The selected streaming provider is invalid.', 'free-library' ), 400 );
		}
		if ( 'video_archive_provider' === $key ) {
			return is_string( $value ) && in_array( $value, array( 'google_drive', 'local' ), true ) ? $value : self::error( 'invalid_settings_field', __( 'The selected archive provider is invalid.', 'free-library' ), 400 );
		}
		if ( 'recommendation_settings' === $key ) {
			if ( ! is_array( $value ) ) {
				return self::error( 'invalid_settings_field', __( 'Recommendation settings must be an object.', 'free-library' ), 400 );
			}
			$allowed = array( 'used', 'enabled', 'label', 'curator_name', 'show_note' );
			if ( array_diff( array_keys( $value ), $allowed ) ) {
				return self::error( 'invalid_settings_field', __( 'Recommendation settings contain an unknown field.', 'free-library' ), 400 );
			}
			foreach ( $value as $nested_key => $nested_value ) {
				if ( in_array( $nested_key, array( 'used', 'enabled', 'show_note' ), true ) && ! is_bool( $nested_value ) ) {
					return self::error( 'invalid_settings_field', __( 'Recommendation booleans are invalid.', 'free-library' ), 400 );
				}
				if ( 'label' === $nested_key && ( ! is_string( $nested_value ) || self::length( $nested_value ) > 120 ) ) {
					return self::error( 'invalid_settings_field', __( 'The recommendation label is too long.', 'free-library' ), 400 );
				}
				if ( 'curator_name' === $nested_key && ( ! is_string( $nested_value ) || self::length( $nested_value ) > 190 ) ) {
					return self::error( 'invalid_settings_field', __( 'The recommendation curator name is too long.', 'free-library' ), 400 );
				}
			}
			return $value;
		}
		if ( 'encryption_mimetypes' === $key ) {
			return is_string( $value ) && self::length( $value ) <= self::MAX_MIMETYPE_LENGTH ? $value : self::error( 'invalid_settings_field', __( 'The encryption MIME type list is too long.', 'free-library' ), 400 );
		}
		if ( in_array( $key, array( 'google_oauth_client_id', 'google_drive_client_id', 'youtube_client_id', 'google_drive_folder_id', 'bp_bio_field_name' ), true ) ) {
			return is_string( $value ) && self::length( $value ) <= self::MAX_TEXT_LENGTH ? $value : self::error( 'invalid_settings_field', __( 'The settings request contains an invalid text value.', 'free-library' ), 400 );
		}
		return self::error( 'invalid_settings_field', __( 'The settings request contains an unknown field.', 'free-library' ), 400 );
	}

	/**
	 * Check page and feature prerequisites against current state.
	 *
	 * @param array<string,mixed> $prepared Normalized settings changes.
	 * @param array<string,mixed> $current  Current internal settings snapshot.
	 * @return true|WP_Error
	 */
	private static function validate_prepared_against_current( $prepared, $current ) {
		$desired = $prepared['desired'];
		if ( $desired['page_id'] !== $current['values']['page_id'] && $desired['page_id'] > 0 ) {
			$page      = function_exists( 'get_post' ) ? get_post( $desired['page_id'] ) : null;
			$page_data = (array) $page;
			$content   = $page ? (string) ( $page_data['post_content'] ?? '' ) : '';
			if ( ! $page || 'page' !== (string) ( $page_data['post_type'] ?? '' ) || 'publish' !== (string) ( $page_data['post_status'] ?? '' ) || ! function_exists( 'has_shortcode' ) || ! has_shortcode( $content, 'free_library' ) ) {
				return self::error( 'invalid_library_page', __( 'The selected page must be a published WordPress page containing the Library shortcode.', 'free-library' ), 400 );
			}
		}
		foreach ( array( 'localization_enabled', 'variant_player_enabled' ) as $feature ) {
			if ( $desired[ $feature ] && ! $current['values'][ $feature ] && ( ! function_exists( 'free_library_localization_migration_ready' ) || ! free_library_localization_migration_ready() ) ) {
				return self::error( 'localization_not_ready', __( 'The localization migration must be ready before enabling this feature.', 'free-library' ), 409 );
			}
		}
		$encryption_key = (string) get_option( 'free_library_encryption_key', '' );
		if ( $desired['encryption_enable'] && 32 !== strlen( $encryption_key ) ) {
			return self::error( 'encryption_key_invalid', __( 'Encryption requires an existing valid 32-character key.', 'free-library' ), 409 );
		}
		return true;
	}

	/**
	 * Detect credential changes that require token cleanup.
	 *
	 * @param array<string,mixed> $current  Retained current-state context.
	 * @param array<string,mixed> $prepared Normalized settings changes.
	 * @return bool
	 */
	private static function oauth_changed( $current, $prepared ) {
		foreach ( self::$oauth_options as $option ) {
			$old = (string) get_option( $option, '' );
			$key = array_search( $option, self::$value_options, true );
			$new = false !== $key ? (string) ( $prepared['desired'][ $key ] ?? '' ) : '';
			foreach ( self::$editable_secrets as $secret ) {
				if ( self::$secret_options[ $secret ] === $option ) {
					$new = (string) ( $prepared['secret_changes'][ $secret ] ?? $old );
				}
			}
			if ( $old !== $new ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Write changed option values and verify each postimage.
	 *
	 * @param array<string,mixed>        $prepared Normalized settings changes.
	 * @param array<string,mixed>        $current  Current internal settings snapshot.
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return array{changed:bool}|WP_Error
	 */
	private static function persist_prepared( $prepared, $current, Free_Library_Settings_Lock $lock ) {
		$changed = false;
		foreach ( self::$value_options as $key => $option ) {
			$desired = $prepared['desired'][ $key ];
			$old     = $current['values'][ $key ];
			// Until somebody chooses, these follow the kind of library, which the same request may change.
			if ( isset( $prepared['changes'][ $key ] ) && in_array( $key, array( 'catalogue_paging', 'personal_ratings', 'accounts_here' ), true ) ) {
				$old = get_option( $option, '' );
			}
			if ( $desired === $old ) {
				continue;
			}
			// The settings page still sends the switch for Drive with everything else (ADR-0200). It is written last, so that a failure here is made good by the next try.
			if ( 'gdrive_only_uploads' === $key && ( $desired || 'google_drive' === get_option( 'free_library_upload_storage' ) ) ) {
				$storage_result = self::write_option_verified( 'free_library_upload_storage', $desired ? 'google_drive' : 'server', $lock );
				if ( is_wp_error( $storage_result ) ) {
					return $storage_result;
				}
			}
			// Somebody who has no entry yet gets one now, and the option holds its number.
			if ( 'presented_person' === $key ) {
				$desired = Free_Library_Presented_Person::number_of( $desired );
				if ( is_wp_error( $desired ) ) {
					return $desired;
				}
			}
			$write_result = self::write_option_verified( $option, $desired, $lock );
			if ( is_wp_error( $write_result ) ) {
				return $write_result;
			}
			if ( 'page_id' === $key ) {
				$flush_result = self::write_option_verified( 'free_library_needs_flush', 'true', $lock );
				if ( is_wp_error( $flush_result ) ) {
					return $flush_result;
				}
			}
			$changed = true;
		}
		foreach ( $prepared['secret_changes'] as $secret => $desired ) {
			$option = self::$secret_options[ $secret ];
			$old    = (string) ( $current['raw_secrets'][ $secret ] ?? '' );
			if ( '' === $desired ) {
				if ( '' === $old ) {
					continue;
				}
				$write_result = self::delete_option_verified( $option, $lock );
			} else {
				if ( $old === $desired ) {
					continue;
				}
				$write_result = self::write_option_verified( $option, $desired, $lock );
			}
			if ( is_wp_error( $write_result ) ) {
				return $write_result;
			}
			$changed = true;
		}
		return $lock->is_current() ? array( 'changed' => $changed ) : self::state_changed_error();
	}

	/**
	 * Clear and verify both bundled providers' token state.
	 *
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return true|WP_Error
	 */
	private static function clear_oauth_tokens( Free_Library_Settings_Lock $lock ) {
		if ( ! class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
			return self::error( 'google_oauth_token_cleanup_failed', __( 'Existing Google authorization could not be cleared safely.', 'free-library' ), 500 );
		}
		foreach ( array( 'drive', 'youtube' ) as $service ) {
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			$result = Free_Library_Google_OAuth_Credentials::clear_token( $service, $lock );
			if ( ! $lock->is_current() ) {
				return self::state_changed_error();
			}
			if ( is_wp_error( $result ) ) {
				return self::error( 'google_oauth_token_cleanup_failed', __( 'Existing Google authorization could not be cleared safely.', 'free-library' ), 500 );
			}
		}
		return true;
	}

	/**
	 * Update one option and verify its current value.
	 *
	 * @param string                     $option Existing WordPress option name.
	 * @param mixed                      $value  Desired stored value.
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return true|WP_Error
	 */
	private static function write_option_verified( $option, $value, Free_Library_Settings_Lock $lock ) {
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		// Provider secrets and tokens never join the autoloaded option set.
		$autoload = in_array( $option, array_values( self::$secret_options ), true ) ? false : null;
		update_option( $option, $value, $autoload );
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		$missing = '__free_library_missing__';
		$fresh   = get_option( $option, $missing );
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		if ( $missing === $fresh || $fresh !== $value ) {
			return self::error( 'settings_write_unverified', __( 'Settings could not be saved completely. Reload and try again.', 'free-library' ), 500 );
		}
		return true;
	}

	/**
	 * Delete one option and verify its absence.
	 *
	 * @param string                     $option Existing WordPress option name.
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return true|WP_Error
	 */
	private static function delete_option_verified( $option, Free_Library_Settings_Lock $lock ) {
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		delete_option( $option );
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		$missing = '__free_library_missing__';
		$fresh   = get_option( $option, $missing );
		if ( ! $lock->is_current() ) {
			return self::state_changed_error();
		}
		if ( $fresh !== $missing ) {
			return self::error( 'settings_write_unverified', __( 'Settings could not be saved completely. Reload and try again.', 'free-library' ), 500 );
		}
		return true;
	}

	/**
	 * Evict WordPress option caches before a locked settings read.
	 *
	 * @param Free_Library_Settings_Lock $lock Original settings command owner.
	 * @return bool Whether cache eviction retained the original owner.
	 */
	private static function refresh_option_cache( Free_Library_Settings_Lock $lock ): bool {
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return $lock->is_current();
		}
		foreach ( array_unique( array_merge( array( 'alloptions', 'notoptions' ), array_values( self::$value_options ), array_values( self::$secret_options ) ) ) as $option ) {
			if ( ! $lock->is_current() ) {
				return false;
			}
			wp_cache_delete( $option, 'options' );
		}
		return $lock->is_current();
	}

	/**
	 * Acquire the installation's nonblocking settings lock.
	 *
	 * @return Free_Library_Settings_Lock|WP_Error
	 */
	private static function acquire_lock() {
		$lock = Free_Library_Settings_Lock::acquire();
		if ( $lock instanceof Free_Library_Settings_Lock ) {
			return $lock;
		}
		if ( 'busy' === $lock ) {
			return self::error( 'settings_busy', __( 'Another settings update is in progress. Please retry shortly.', 'free-library' ), 409 );
		}
		return self::error( 'settings_lock_unavailable', __( 'Settings are temporarily unavailable. Please retry.', 'free-library' ), 503 );
	}

	/**
	 * Release the named settings lock.
	 *
	 * @param Free_Library_Settings_Lock $lock Acquired original-session lock.
	 * @return void
	 */
	private static function release_lock( Free_Library_Settings_Lock $lock ): void {
		$lock->release();
	}

	/**
	 * Check whether an option differs from the absence sentinel.
	 *
	 * @param string $option Existing WordPress option name.
	 * @return bool
	 */
	private static function option_present( $option ) {
		$missing = '__free_library_missing__';
		return get_option( $option, $missing ) !== $missing;
	}

	/**
	 * Resolve the provider's refresh-token option name.
	 *
	 * @param string $service Validated drive or youtube service choice.
	 * @return string
	 */
	private static function token_option( $service ) {
		return 'youtube' === $service ? 'free_library_youtube_refresh_token' : 'free_library_google_drive_refresh_token';
	}

	/**
	 * Resolve the provider's token-client option name.
	 *
	 * @param string $service Validated drive or youtube service choice.
	 * @return string
	 */
	private static function token_client_option( $service ) {
		return 'youtube' === $service ? 'free_library_youtube_token_client_id' : 'free_library_google_drive_token_client_id';
	}

	/**
	 * Resolve the provider's token-expiry option name.
	 *
	 * @param string $service Validated drive or youtube service choice.
	 * @return string
	 */
	private static function token_expiry_option( $service ) {
		return 'youtube' === $service ? 'free_library_youtube_refresh_token_expires_at' : 'free_library_google_drive_refresh_token_expires_at';
	}

	/**
	 * Resolve one of the bundled provider APIs.
	 *
	 * @param string $service Validated drive or youtube service choice.
	 * @return object|WP_Error
	 */
	private static function provider( $service ) {
		$class = (string) ( 'youtube' === $service ? 'Free_Library_YouTube_API' : 'Free_Library_Google_Drive_API' );
		if ( ! self::provider_class_available( $class ) ) {
			return self::error( 'google_unavailable', __( 'Google authorization is not available. Check the provider configuration and try again.', 'free-library' ), 503 );
		}
		/**
		 * Admit the optional provider factory before invoking its commands.
		 *
		 * @var mixed $provider Raw result from the selected provider class.
		 */
		$provider = $class::instance();
		if ( ! is_object( $provider ) ) {
			return self::error( 'google_unavailable', __( 'Google authorization is not available. Check the provider configuration and try again.', 'free-library' ), 503 );
		}
		return $provider;
	}

	/**
	 * Check whether the selected bundled provider class is available.
	 *
	 * @param string $provider_class Bundled provider class name.
	 * @return bool
	 */
	private static function provider_class_available( $provider_class ) {
		$class_name = (string) $provider_class;
		return class_exists( $class_name );
	}

	/**
	 * Normalize the accepted stored boolean representations.
	 *
	 * @param mixed $value Stored value to normalize as a boolean.
	 * @return bool
	 */
	private static function truth( $value ) {
		return in_array( $value, array( true, 1, '1', 'true', 'on' ), true );
	}

	/**
	 * Count text using the available UTF-8 helper.
	 *
	 * @param string $value Text value to count.
	 * @return int
	 */
	private static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/**
	 * Build a finite settings error response.
	 *
	 * @param string $code    Finite error code.
	 * @param string $message Public error message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
