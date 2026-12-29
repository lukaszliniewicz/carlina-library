<?php
/**
 * Read-only installation context for additive setup and adapter work.
 *
 * This class deliberately does not create, update, or infer configuration.
 * Existing installations therefore remain in the legacy compatibility state
 * until an explicit setup flow stores a valid context option.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize stored installation state and optional integration context.
 */
final class Free_Library_Installation_Context {
	const OPTION_NAME    = 'free_library_installation_context';
	const SCHEMA_VERSION = 1;

	const SETUP_STATUS_LEGACY       = 'legacy';
	const SETUP_STATUS_UNCONFIGURED = 'unconfigured';
	const SETUP_STATUS_CONFIGURED   = 'configured';

	const IDENTITY_KIND_PERSONAL     = 'personal';
	const IDENTITY_KIND_ORGANIZATION = 'organization';

	const COMPATIBILITY_PROFILE_LEGACY  = 'legacy';
	const COMPATIBILITY_PROFILE_NEUTRAL = 'neutral';
	const COMPATIBILITY_PROFILE_IARF    = 'iarf';

	/**
	 * Return the current normalized installation context without writing state.
	 *
	 * @return array{
	 *     schema_version:int,
	 *     setup_status:'legacy'|'unconfigured'|'configured',
	 *     identity:array{kind:'personal'|'organization'|null,name:string,slug:string},
	 *     compatibility_profile:'legacy'|'neutral'|'iarf',
	 *     detected_integrations:array{
	 *         buddypress:bool,
	 *         iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *         lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 *     },
	 *     plugin_version:string
	 * }
	 */
	public static function get_current() {
		$detected_integrations = self::detect_integrations();
		$legacy                = self::legacy_context( $detected_integrations );

		$stored = get_option( self::OPTION_NAME, false );
		if ( ! is_array( $stored ) || self::SCHEMA_VERSION !== self::normalize_schema_version( $stored['schema_version'] ?? null ) ) {
			return $legacy;
		}

		$setup_status = self::normalize_key( $stored['setup_status'] ?? '' );
		if ( ! in_array( $setup_status, self::setup_statuses(), true ) || self::SETUP_STATUS_LEGACY === $setup_status ) {
			return $legacy;
		}

		$compatibility_profile = self::normalize_compatibility_profile( $stored['compatibility_profile'] ?? '' );
		if ( self::SETUP_STATUS_UNCONFIGURED === $setup_status ) {
			return self::context(
				self::SETUP_STATUS_UNCONFIGURED,
				self::empty_identity(),
				$compatibility_profile,
				$detected_integrations
			);
		}

		$identity = self::normalize_identity( $stored['identity'] ?? null );
		if ( null === $identity['kind'] || '' === $identity['name'] ) {
			return self::context(
				self::SETUP_STATUS_UNCONFIGURED,
				self::empty_identity(),
				$compatibility_profile,
				$detected_integrations
			);
		}

		return self::context(
			self::SETUP_STATUS_CONFIGURED,
			$identity,
			$compatibility_profile,
			$detected_integrations
		);
	}

	/**
	 * Return the public runtime projection without installation identity data.
	 *
	 * Identity and future setup secrets belong behind a capability-protected
	 * admin boundary. The catalogue bootstrap only receives feature context.
	 *
	 * @return array{
	 *     schema_version:int,
	 *     setup_status:'legacy'|'unconfigured'|'configured',
	 *     compatibility_profile:'legacy'|'neutral'|'iarf',
	 *     detected_integrations:array{
	 *         buddypress:bool,
	 *         iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *         lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 *     },
	 *     plugin_version:string
	 * }
	 */
	public static function get_public_runtime() {
		$context = self::get_current();
		unset( $context['identity'] );

		return $context;
	}

	/**
	 * Whether a person keeps this library for themselves or a few people they know, and nobody else sees it.
	 *
	 * What such a library has little use for is off there until somebody switches it on, and what helps with one's own
	 * books is on. A person who publishes a library for everybody counts as any other publisher.
	 *
	 * @return bool
	 */
	public static function is_for_own_use(): bool {
		return self::IDENTITY_KIND_PERSONAL === self::get_current()['identity']['kind']
			&& 'members_only' === get_option( 'free_library_catalogue_visibility', 'public' );
	}

	/**
	 * Whether this is a new library that nobody has set up yet.
	 *
	 * Before its setup a new site reads like one from before there was a setup, so what tells them apart is the marker
	 * that activation leaves on a new site (ADR-0018). In a network of sites the setup does not work.
	 *
	 * @return bool
	 */
	public static function is_setup_offered(): bool {
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			return false;
		}
		$context = self::get_current();
		$status  = $context['setup_status'];

		return ( self::SETUP_STATUS_UNCONFIGURED === $status && 'iarf' !== $context['compatibility_profile'] )
			|| ( self::SETUP_STATUS_LEGACY === $status && Free_Library_Installation_Lifecycle::has_valid_marker() );
	}

	/**
	 * Whether the guided setup can be used here: on a new library, or again on one that runs with its own settings.
	 *
	 * @return bool
	 */
	public static function is_guided_setup_available(): bool {
		if ( self::is_setup_offered() ) {
			return true;
		}
		$context = self::get_current();

		return self::SETUP_STATUS_CONFIGURED === $context['setup_status'] && 'neutral' === $context['compatibility_profile']
			&& ! ( function_exists( 'is_multisite' ) && is_multisite() );
	}

	/**
	 * Return the supported setup states.
	 *
	 * @return array<int,string>
	 */
	private static function setup_statuses() {
		return array(
			self::SETUP_STATUS_LEGACY,
			self::SETUP_STATUS_UNCONFIGURED,
			self::SETUP_STATUS_CONFIGURED,
		);
	}

	/**
	 * Return the supported identity kinds.
	 *
	 * @return array<int,string>
	 */
	private static function identity_kinds() {
		return array(
			self::IDENTITY_KIND_PERSONAL,
			self::IDENTITY_KIND_ORGANIZATION,
		);
	}

	/**
	 * Return the supported compatibility profiles.
	 *
	 * @return array<int,string>
	 */
	private static function compatibility_profiles() {
		return array(
			self::COMPATIBILITY_PROFILE_LEGACY,
			self::COMPATIBILITY_PROFILE_NEUTRAL,
			self::COMPATIBILITY_PROFILE_IARF,
		);
	}

	/**
	 * Normalize a raw installation schema version.
	 *
	 * @param mixed $value Raw schema version.
	 * @return int
	 */
	private static function normalize_schema_version( $value ) {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && ctype_digit( $value ) ) {
			return (int) $value;
		}
		return 0;
	}

	/**
	 * Normalize a value for enum-key comparison.
	 *
	 * @param mixed $value Raw enum value.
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
	 * Normalize a stored compatibility-profile value.
	 *
	 * @param mixed $value Raw compatibility profile.
	 * @return 'legacy'|'neutral'|'iarf'
	 */
	private static function normalize_compatibility_profile( $value ) {
		$profile = self::normalize_key( $value );
		return in_array( $profile, self::compatibility_profiles(), true )
			? $profile
			: self::COMPATIBILITY_PROFILE_LEGACY;
	}

	/**
	 * Return an empty installation identity.
	 *
	 * @return array{kind:null,name:string,slug:string}
	 */
	private static function empty_identity() {
		return array(
			'kind' => null,
			'name' => '',
			'slug' => '',
		);
	}

	/**
	 * Normalize a stored installation identity.
	 *
	 * @param mixed $value Raw identity option value.
	 * @return array{kind:'personal'|'organization'|null,name:string,slug:string}
	 */
	private static function normalize_identity( $value ) {
		$identity = self::empty_identity();
		if ( ! is_array( $value ) ) {
			return $identity;
		}

		$kind = self::normalize_key( $value['kind'] ?? '' );
		if ( in_array( $kind, self::identity_kinds(), true ) ) {
			$identity['kind'] = $kind;
		}

		$identity['name'] = self::normalize_text( $value['name'] ?? '' );
		$identity['slug'] = self::normalize_slug( $value['slug'] ?? '' );

		return $identity;
	}

	/**
	 * Normalize a supplied identity text value.
	 *
	 * @param mixed $value Raw identity name.
	 * @return string
	 */
	private static function normalize_text( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );
		return function_exists( 'sanitize_text_field' )
			? trim( sanitize_text_field( $value ) )
			: trim( strip_tags( $value ) );
	}

	/**
	 * Normalize a supplied identity slug.
	 *
	 * @param mixed $value Raw identity slug.
	 * @return string
	 */
	private static function normalize_slug( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );
		return function_exists( 'sanitize_title' )
			? sanitize_title( $value )
			: trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $value ) ), '-' );
	}

	/**
	 * Detect the availability of optional host integrations.
	 *
	 * @return array{
	 *     buddypress:bool,
	 *     iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *     lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 * }
	 */
	private static function detect_integrations() {
		$network_search      = interface_exists( 'IARF_Search_Provider', false );
		$membership_approval = function_exists( 'iarf_user_is_approved' );

		$publication_contract   = self::has_public_contract_method(
			'IARF_LMS_Publication_Service',
			'get_published_snapshot'
		);
		$access_policy_contract = self::has_public_contract_method(
			'IARF_LMS_Access_Policy',
			'can_manage',
			true
		) && self::has_public_contract_method(
			'IARF_LMS_Access_Policy',
			'can_view_overview',
			true
		) && self::has_public_contract_method(
			'IARF_LMS_Access_Policy',
			'can_view_content',
			true
		);
		$localization_contract  = self::has_public_contract_method(
			'IARF_LMS_Localization_Service',
			'assert_media_upload_context'
		);

		return array(
			'buddypress'   => function_exists( 'bp_is_active' ),
			'iarf_network' => array(
				'search_provider_contract' => $network_search,
				'membership_approval'      => $membership_approval,
				'available'                => $network_search && $membership_approval,
			),
			'lms'          => array(
				'publication_contract'         => $publication_contract,
				'access_policy_contract'       => $access_policy_contract,
				'localization_contract'        => $localization_contract,
				'publication_access_available' => $publication_contract && $access_policy_contract,
				'media_upload_available'       => $access_policy_contract && $localization_contract,
				'available'                    => $publication_contract && $access_policy_contract && $localization_contract,
			),
		);
	}

	/**
	 * Check an already-loaded optional host contract without invoking it.
	 *
	 * @param string $class_name Existing class name.
	 * @param string $method_name Required concrete method name.
	 * @param bool   $must_be_static Whether the Library calls the method statically.
	 * @return bool
	 */
	private static function has_public_contract_method( $class_name, $method_name, $must_be_static = false ) {
		if ( ! class_exists( $class_name, false ) ) {
			return false;
		}

		try {
			$method = new ReflectionMethod( $class_name, $method_name );
		} catch ( ReflectionException $exception ) {
			return false;
		}

		return ! $method->isAbstract()
			&& $method->isPublic()
			&& ( ! $must_be_static || $method->isStatic() );
	}

	/**
	 * Build the legacy context from detected integration states.
	 *
	 * @param array{buddypress:bool,iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}} $detected_integrations Detected optional integration states.
	 * @return array{
	 *     schema_version:int,
	 *     setup_status:'legacy',
	 *     identity:array{kind:null,name:string,slug:string},
	 *     compatibility_profile:'legacy',
	 *     detected_integrations:array{
	 *         buddypress:bool,
	 *         iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *         lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 *     },
	 *     plugin_version:string
	 * }
	 */
	private static function legacy_context( array $detected_integrations ) {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'setup_status'          => self::SETUP_STATUS_LEGACY,
			'identity'              => self::empty_identity(),
			'compatibility_profile' => self::COMPATIBILITY_PROFILE_LEGACY,
			'detected_integrations' => $detected_integrations,
			'plugin_version'        => defined( 'FREE_LIBRARY_VERSION' ) ? (string) FREE_LIBRARY_VERSION : '',
		);
	}

	/**
	 * Build a normalized installation context from supplied state values.
	 *
	 * @param 'legacy'|'unconfigured'|'configured'                                                                                                                                                                                                                                                      $setup_status Normalized setup status.
	 * @param array{kind:'personal'|'organization'|null,name:string,slug:string}                                                                                                                                                                                                                        $identity Normalized installation identity.
	 * @param 'legacy'|'neutral'|'iarf'                                                                                                                                                                                                                                                                 $compatibility_profile Normalized compatibility profile.
	 * @param array{buddypress:bool,iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}} $detected_integrations Detected optional integration states.
	 * @return array{
	 *     schema_version:int,
	 *     setup_status:'legacy'|'unconfigured'|'configured',
	 *     identity:array{kind:'personal'|'organization'|null,name:string,slug:string},
	 *     compatibility_profile:'legacy'|'neutral'|'iarf',
	 *     detected_integrations:array{
	 *         buddypress:bool,
	 *         iarf_network:array{search_provider_contract:bool,membership_approval:bool,available:bool},
	 *         lms:array{publication_contract:bool,access_policy_contract:bool,localization_contract:bool,publication_access_available:bool,media_upload_available:bool,available:bool}
	 *     },
	 *     plugin_version:string
	 * }
	 */
	private static function context( $setup_status, array $identity, $compatibility_profile, array $detected_integrations ) {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'setup_status'          => $setup_status,
			'identity'              => $identity,
			'compatibility_profile' => $compatibility_profile,
			'detected_integrations' => $detected_integrations,
			'plugin_version'        => defined( 'FREE_LIBRARY_VERSION' ) ? (string) FREE_LIBRARY_VERSION : '',
		);
	}
}
