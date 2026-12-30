<?php
/**
 * Metadata-only inventory of Free Library WordPress option ownership.
 *
 * The contract does not inspect, normalize, persist, or expose configured
 * values. Existing settings, lifecycle, provider, cache, and REST writers
 * retain their current authority until a separately reviewed migration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Declarative option metadata, independent of configured values. */
final class Free_Library_Configuration_Contract {
	const SCHEMA_VERSION = 1;

	/**
	 * Return the classification vocabulary used by each option descriptor.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function get_classification_enums() {
		return array(
			'domains'            => array(
				'installation_identity',
				'behavioral_configuration',
				'secrets',
				'operational_state',
			),
			'types'              => array(
				'array',
				'boolean',
				'integer',
				'page_id',
				'queue',
				'string',
				'version',
			),
			'sensitivities'      => array(
				'public',
				'behavioral',
				'topology',
				'personal',
				'server_only_secret',
				'operational',
			),
			'public_exposures'   => array(
				'none',
				'presence_only',
				'protected_admin',
				'public_runtime',
			),
			'migration_postures' => array(
				'legacy_default_read_through',
				'legacy_dynamic_family',
				'legacy_upgrade_state',
				'legacy_writer_owned',
				'activation_lifecycle_owned',
				'future_setup_reserved',
			),
			'authorities'        => array(
				'wordpress_option',
			),
		);
	}

	/**
	 * Return descriptors for all known Free Library options.
	 *
	 * `redacted` is an intentional legacy-default marker for secret material;
	 * it never represents, derives, or reveals a stored value.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function get_option_descriptors() {
		return array(
			'free_library_access_visibility'              => self::descriptor( 'behavioral_configuration', 'string', 'public', array( 'public', 'members_only' ), 'legacy_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_bucket_storage'                 => self::descriptor( 'secrets', 'array', 'redacted', null, 'bucket_storage', 'bucket_storage', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_speech_service'                 => self::descriptor( 'secrets', 'array', 'redacted', null, 'speech_service', 'speech_service', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_bp_bio_field_name'              => self::descriptor( 'behavioral_configuration', 'string', 'Bio', null, 'legacy_profile_and_read_services', 'settings_service', 'personal', 'none', 'legacy_default_read_through' ),
			'free_library_catalogue_visibility'           => self::descriptor( 'behavioral_configuration', 'string', 'public', array( 'public', 'members_only' ), 'legacy_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_cover_derivative_queue'         => self::descriptor( 'operational_state', 'queue', array(), null, 'legacy_cover_derivatives', 'legacy_cover_derivatives', 'operational', 'none', 'legacy_dynamic_family' ),
			'free_library_direct_upload_threshold'        => self::descriptor( 'behavioral_configuration', 'integer', 100, null, 'legacy_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_encryption_enable'              => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'legacy_encryption_services', 'settings_service', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_encryption_key'                 => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_encryption_services', 'settings_service', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_encryption_mimetypes'           => self::descriptor( 'behavioral_configuration', 'array', array( 'application/pdf', 'application/epub+zip', 'text/plain', 'application/rtf', 'application/vnd.oasis.opendocument.text', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.ms-powerpoint', 'application/x-mobipocket-ebook', 'application/vnd.amazon.mobi8-ebook', 'image/vnd.djvu' ), null, 'legacy_encryption_services', 'settings_service', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_external_media_cleanup_queue'   => self::descriptor( 'operational_state', 'queue', array(), null, 'external_media_cleanup_service', 'external_media_cleanup_service', 'operational', 'none', 'legacy_dynamic_family' ),
			'free_library_gdrive_only_uploads'            => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'legacy_upload_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_google_api_key'                 => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_searches_controller', 'settings_service', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_google_drive_client_id'         => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_google_drive_client_secret'     => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_subtitle_archive_folder_id'     => self::descriptor( 'operational_state', 'string', false, null, 'subtitle_archive_privacy_initialization', 'subtitle_archive_privacy_initialization', 'topology', 'none', 'legacy_dynamic_family' ),
			'free_library_resource_archive_folder_id'     => self::descriptor( 'operational_state', 'string', false, null, 'resource_archive_privacy_initialization', 'resource_archive_privacy_initialization', 'topology', 'none', 'legacy_dynamic_family' ),
			'free_library_resource_archive_folder_initializing' => self::descriptor( 'operational_state', 'string', false, null, 'resource_archive_privacy_initialization', 'resource_archive_privacy_initialization', 'topology', 'none', 'legacy_dynamic_family' ),
			'free_library_subtitle_archive_folder_initializing' => self::descriptor( 'operational_state', 'string', false, null, 'subtitle_archive_privacy_initialization', 'subtitle_archive_privacy_initialization', 'topology', 'none', 'legacy_writer_owned' ),
			'free_library_upload_folder_id'               => self::descriptor( 'operational_state', 'string', false, null, 'upload_folder_privacy_initialization', 'upload_folder_privacy_initialization', 'topology', 'none', 'legacy_dynamic_family' ),
			'free_library_upload_folder_initializing'     => self::descriptor( 'operational_state', 'string', false, null, 'upload_folder_privacy_initialization', 'upload_folder_privacy_initialization', 'topology', 'none', 'legacy_dynamic_family' ),
			'free_library_google_drive_folder_id'         => self::descriptor( 'behavioral_configuration', 'string', '', null, 'legacy_google_drive_runtime', 'settings_service', 'topology', 'protected_admin', 'legacy_default_read_through', 'protected_settings_reader_defaults_to_empty_string; bare_provider_reads_may_receive_false_when_absent' ),
			'free_library_google_drive_refresh_token'     => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_provider_service', 'legacy_google_provider_service', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_google_drive_refresh_token_expires_at' => self::descriptor( 'secrets', 'integer', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_google_drive_token_client_id'   => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_google_oauth_client_id'         => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_google_oauth_client_secret'     => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_google_oauth_migration_lock'    => self::descriptor( 'operational_state', 'queue', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_google_refresh_lock_drive'      => self::descriptor( 'operational_state', 'queue', 'redacted', null, 'legacy_google_token_coordinator', 'legacy_google_token_coordinator', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_google_refresh_lock_youtube'    => self::descriptor( 'operational_state', 'queue', 'redacted', null, 'legacy_google_token_coordinator', 'legacy_google_token_coordinator', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_host_adapter'                   => self::descriptor( 'behavioral_configuration', 'string', 'iarf', array( 'iarf', 'none' ), 'frontend_assets', 'activation_lifecycle', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_installation_context'           => self::descriptor( 'installation_identity', 'array', false, null, 'legacy_installation_context', 'none', 'personal', 'none', 'future_setup_reserved' ),
			'free_library_installation_lifecycle'         => self::descriptor( 'operational_state', 'array', false, null, 'activation_lifecycle', 'activation_lifecycle', 'operational', 'none', 'activation_lifecycle_owned' ),
			'free_library_setup_adoption_journal'         => self::descriptor( 'operational_state', 'array', false, null, 'setup_adoption_journal', 'setup_adoption_journal', 'operational', 'none', 'future_setup_reserved' ),
			'free_library_source_copies'                  => self::descriptor( 'operational_state', 'array', array(), null, 'source_copying', 'source_copying', 'operational', 'none', 'legacy_dynamic_family' ),
			'free_library_source_owners'                  => self::descriptor( 'behavioral_configuration', 'array', array(), null, 'source_owners', 'source_owners', 'behavioral', 'none', 'legacy_writer_owned' ),
			'free_library_localization_enabled'           => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'legacy_localization_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_translation_runs_enabled'       => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'translation_run_service', 'translation_run_service', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_localization_migration_pending' => self::descriptor( 'operational_state', 'string', 'no', array( 'no', 'yes' ), 'legacy_localization_rollout_gate', 'legacy_lifecycle', 'operational', 'none', 'legacy_upgrade_state' ),
			'free_library_needs_flush'                    => self::descriptor( 'operational_state', 'string', false, array( 'true' ), 'legacy_lifecycle', 'legacy_lifecycle', 'operational', 'none', 'legacy_upgrade_state' ),
			'free_library_page_id'                        => self::descriptor( 'behavioral_configuration', 'page_id', 0, null, 'legacy_router_and_runtime', 'settings_service', 'topology', 'none', 'legacy_default_read_through' ),
			'free_library_periodical_cover_collage_queue' => self::descriptor( 'operational_state', 'queue', array(), null, 'periodical_cover_collage_service', 'periodical_cover_collage_service', 'operational', 'none', 'legacy_dynamic_family' ),
			'free_library_public_cache_version'           => self::descriptor( 'operational_state', 'string', '', null, 'legacy_public_cache', 'legacy_public_cache', 'operational', 'none', 'legacy_writer_owned' ),
			'free_library_public_presentation'            => self::descriptor( 'behavioral_configuration', 'array', false, null, 'public_presentation_service', 'public_presentation_service', 'public', 'protected_admin', 'future_setup_reserved' ),
			'free_library_public_content_languages'         => self::descriptor( 'behavioral_configuration', 'array', array(), null, 'public_equivalents_launch_set', 'site_platform_filter_or_option', 'public', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_comments'                       => self::descriptor( 'behavioral_configuration', 'string', 'open', array( 'open', 'approval', 'off' ), 'comment_policy', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_personal_ratings'               => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'on', 'off' ), 'ratings', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_catalogue_paging'               => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'pages', 'scroll' ), 'settings_service', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_hide_catalogue_intro'           => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'catalogue_intro', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_accounts_here'                  => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'on', 'off' ), 'accounts', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_own_works'                      => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'on', 'off' ), 'own_works', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_people_lookup'                 => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'on', 'off' ), 'people_lookup', 'settings_service', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_people_lookup_stop'             => self::descriptor( 'behavioral_configuration', 'string', '', array( '', '1' ), 'people_lookup', 'people_lookup', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_speech_models'                  => self::descriptor( 'behavioral_configuration', 'array', array(), null, 'speech_models', 'speech_models', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_presented_person'               => self::descriptor( 'behavioral_configuration', 'integer', 0, null, 'presented_person', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_invitations_enabled'            => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'invitations', 'settings_service', 'behavioral', 'protected_admin', 'legacy_default_read_through' ),
			'free_library_reading_apps_enabled'           => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'reading_apps', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_remove_data_on_uninstall'       => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'uninstall', 'none', 'behavioral', 'none', 'future_setup_reserved' ),
			'free_library_contents_index_ready'           => self::descriptor( 'operational_state', 'integer', 0, array( 0, 1 ), 'contents_index', 'contents_index', 'operational', 'none', 'legacy_writer_owned' ),
			'free_library_origins_unanswered'             => self::descriptor( 'operational_state', 'array', array(), null, 'origins', 'origins', 'operational', 'none', 'legacy_writer_owned' ),
			'free_library_upgrade_retry_after'            => self::descriptor( 'operational_state', 'integer', 0, null, 'legacy_lifecycle', 'legacy_lifecycle', 'operational', 'none', 'legacy_upgrade_state' ),
			'free_library_rewrite_rules_version'          => self::descriptor( 'operational_state', 'version', '0', null, 'router_rewrite_rules_version', 'plugin_init_flush', 'operational', 'none', 'legacy_upgrade_state' ),
			'free_library_recommendation_settings'        => self::descriptor( 'behavioral_configuration', 'array', array(), null, 'recommendation_presentation', 'settings_service', 'public', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_quick_filters'                  => self::descriptor( 'behavioral_configuration', 'array', array(), null, 'quick_filter_service', 'quick_filter_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_quick_filters_enabled'          => self::descriptor( 'behavioral_configuration', 'boolean', true, array( false, true ), 'quick_filter_service', 'quick_filter_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_highlights'                     => self::descriptor(
				'behavioral_configuration',
				'array',
				array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array(),
				),
				null,
				'highlight_service',
				'highlight_service',
				'behavioral',
				'protected_admin',
				'legacy_writer_owned'
			),
			'free_library_upload_storage'                 => self::descriptor( 'behavioral_configuration', 'string', '', array( '', 'server', 'google_drive', 'bucket' ), 'legacy_upload_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_variant_player_enabled'         => self::descriptor( 'behavioral_configuration', 'boolean', false, array( false, true ), 'legacy_variant_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_version'                        => self::descriptor( 'operational_state', 'version', '0.0.0', null, 'legacy_lifecycle', 'legacy_lifecycle', 'operational', 'none', 'legacy_upgrade_state' ),
			'free_library_video_archive_provider'         => self::descriptor( 'behavioral_configuration', 'string', 'google_drive', array( 'google_drive', 'local' ), 'legacy_media_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_video_stream_provider'          => self::descriptor( 'behavioral_configuration', 'string', 'youtube', array( 'youtube', 'original_file' ), 'legacy_media_runtime', 'settings_service', 'behavioral', 'public_runtime', 'legacy_default_read_through' ),
			'free_library_youtube_client_id'              => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_youtube_client_secret'          => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_youtube_refresh_token'          => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_provider_service', 'legacy_google_provider_service', 'server_only_secret', 'none', 'legacy_writer_owned' ),
			'free_library_youtube_refresh_token_expires_at' => self::descriptor( 'secrets', 'integer', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
			'free_library_youtube_token_client_id'        => self::descriptor( 'secrets', 'string', 'redacted', null, 'legacy_google_oauth_credentials', 'legacy_google_oauth_credentials', 'server_only_secret', 'none', 'legacy_dynamic_family' ),
		);
	}

	/**
	 * Construct metadata without reading or writing an option.
	 *
	 * @param string                $domain Configuration domain.
	 * @param string                $type Descriptive legacy value type.
	 * @param mixed                 $legacy_default Documented default or redacted marker.
	 * @param array<int,mixed>|null $allowed_values Finite values when the existing consumer defines them.
	 * @param string                $reader_authority Existing reader owner.
	 * @param string                $writer_authority Existing writer owner.
	 * @param string                $sensitivity Value classification.
	 * @param string                $public_exposure Existing exposure boundary.
	 * @param string                $migration_posture Current migration ownership.
	 * @param string|null           $absence_behavior Existing absent-value behavior.
	 * @return array<string,mixed>
	 */
	private static function descriptor( $domain, $type, $legacy_default, $allowed_values, $reader_authority, $writer_authority, $sensitivity, $public_exposure, $migration_posture, $absence_behavior = null ) {
		return array(
			'domain'            => $domain,
			'type'              => $type,
			'legacy_default'    => $legacy_default,
			'allowed_values'    => $allowed_values,
			'reader_authority'  => $reader_authority,
			'writer_authority'  => $writer_authority,
			'sensitivity'       => $sensitivity,
			'public_exposure'   => $public_exposure,
			'migration_posture' => $migration_posture,
			'authority'         => 'wordpress_option',
			'absence_behavior'  => $absence_behavior,
		);
	}
}
