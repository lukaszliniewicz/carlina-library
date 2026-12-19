<?php
/**
 * Read-only diagnostic feature registry.
 *
 * This registry reports the current legacy-compatible option state for
 * setup tooling. It must not make configuration decisions or affect runtime
 * feature behavior.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report configuration and readiness without changing feature behavior.
 */
final class Free_Library_Feature_Registry {
	const SCHEMA_VERSION = 1;

	/**
	 * Return an identity-free, server-side diagnostic snapshot.
	 *
	 * @return array{
	 *     schema_version:int,
	 *     diagnostic_only:bool,
	 *     configuration_source:'legacy'|'explicit',
	 *     installation:array{setup_status:'legacy'|'unconfigured'|'configured',compatibility_profile:'legacy'|'neutral'|'iarf'},
	 *     integrations:array{
	 *         detected:array{
	 *             buddypress:bool,
	 *             iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *             lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 *         },
	 *         operator_intent:'unspecified'
	 *     },
	 *     features:array{localization:array{configured:bool,requested:bool,ready:bool,effective:bool},variant_player:array{configured:bool,requested:bool,ready:bool,effective:bool}},
	 *     video_providers:array{stream:array{configured:bool,observed:?string,valid:bool,legacy_default:string},archive:array{configured:bool,observed:?string,valid:bool,legacy_default:string}},
	 *     visibility:array{catalogue:array{configured:bool,observed:?string,valid:bool,legacy_default:string},access:array{configured:bool,observed:?string,valid:bool,legacy_default:string}}
	 * }
	 */
	public static function get_diagnostic_snapshot() {
		$installation_context = Free_Library_Installation_Context::get_current();

		$localization         = self::read_option( 'free_library_localization_enabled' );
		$variant_player       = self::read_option( 'free_library_variant_player_enabled' );
		$stream_provider      = self::read_option( 'free_library_video_stream_provider' );
		$archive_provider     = self::read_option( 'free_library_video_archive_provider' );
		$catalogue_visibility = self::read_option( 'free_library_catalogue_visibility' );
		$access_visibility    = self::read_option( 'free_library_access_visibility' );

		// The existing rollout gate may read its own migration-state options.
		// It is intentionally called once and not replaced by registry logic.
		$localization_ready = free_library_localization_migration_ready();

		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'diagnostic_only'      => true,
			'configuration_source' => Free_Library_Installation_Context::SETUP_STATUS_LEGACY === $installation_context['setup_status']
				? 'legacy'
				: 'explicit',
			'installation'         => array(
				'setup_status'          => $installation_context['setup_status'],
				'compatibility_profile' => $installation_context['compatibility_profile'],
			),
			'integrations'         => array(
				'detected'        => $installation_context['detected_integrations'],
				'operator_intent' => 'unspecified',
			),
			'features'             => array(
				'localization'   => self::feature_diagnostic( $localization, $localization_ready ),
				'variant_player' => self::feature_diagnostic( $variant_player, $localization_ready ),
			),
			'video_providers'      => array(
				'stream'  => self::enum_diagnostic(
					$stream_provider,
					array( 'youtube', 'original_file' ),
					'youtube'
				),
				'archive' => self::enum_diagnostic(
					$archive_provider,
					array( 'google_drive', 'local' ),
					'google_drive'
				),
			),
			'visibility'           => array(
				'catalogue' => self::enum_diagnostic(
					$catalogue_visibility,
					array( 'public', 'members_only' ),
					'public'
				),
				'access'    => self::enum_diagnostic(
					$access_visibility,
					array( 'public', 'members_only' ),
					'public'
				),
			),
		);
	}

	/**
	 * Read one explicitly permitted option with a per-call missing sentinel.
	 *
	 * @param string $option_name Name of the option to read.
	 * @return array{configured:bool,value:mixed}
	 */
	private static function read_option( $option_name ) {
		$missing = new stdClass();
		$value   = get_option( $option_name, $missing );

		return array(
			'configured' => $value !== $missing,
			'value'      => $value === $missing ? null : $value,
		);
	}

	/**
	 * Combine configured feature state with its readiness result.
	 *
	 * @param array{configured:bool,value:mixed} $option Configured option state and value.
	 * @param bool                               $ready Current readiness result.
	 * @return array{configured:bool,requested:bool,ready:bool,effective:bool}
	 */
	private static function feature_diagnostic( array $option, $ready ) {
		$requested = $option['configured'] && (bool) $option['value'];

		return array(
			'configured' => $option['configured'],
			'requested'  => $requested,
			'ready'      => (bool) $ready,
			'effective'  => (bool) $ready && $requested,
		);
	}

	/**
	 * Report whether an observed enum value is valid for the setting.
	 *
	 * @param array{configured:bool,value:mixed} $option Configured option state and value.
	 * @param array<int,string>                  $allowed Values accepted by the setting.
	 * @param string                             $legacy_default Legacy value associated with the setting.
	 * @return array{configured:bool,observed:?string,valid:bool,legacy_default:string}
	 */
	private static function enum_diagnostic( array $option, array $allowed, $legacy_default ) {
		$observed = is_scalar( $option['value'] ) ? (string) $option['value'] : null;

		return array(
			'configured'     => $option['configured'],
			'observed'       => $observed,
			'valid'          => ! $option['configured'] || ( null !== $observed && in_array( $observed, $allowed, true ) ),
			'legacy_default' => $legacy_default,
		);
	}
}
