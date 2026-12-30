<?php
/**
 * Frontend asset registration and request-local application configuration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/core/class-free-library-own-works.php';
require_once __DIR__ . '/services/class-free-library-work-audience.php';

/** Own frontend bundles and the public application bootstrap for this request. */
final class Free_Library_Frontend_Assets {
	/**
	 * Whether this request has prepared the app assets.
	 *
	 * @var bool
	 */
	private bool $app_assets_prepared = false;

	/**
	 * Register the assets needed by the current request.
	 *
	 * @return void
	 */
	public function register_scripts(): void {
		if ( is_admin() ) {
			return;
		}

		// Register scripts so shortcodes can enqueue them.
		wp_register_script( 'youtube-iframe-api', 'https://www.youtube.com/iframe_api', array(), null, true );

		// Register Activity Card CSS. It is only needed on BuddyPress/activity surfaces
		// and pages that explicitly render activity-card markers.
		wp_register_style(
			'free-library-activity',
			FREE_LIBRARY_PLUGIN_URL . 'assets/css/free-library-activity.css',
			array(),
			FREE_LIBRARY_VERSION
		);

		// The host site's chrome yields to a Library workspace or reader. The
		// stylesheet loads only when this site's host adapter is `iarf`.
		wp_register_style(
			'free-library-host-adapter',
			FREE_LIBRARY_PLUGIN_URL . 'assets/css/free-library-host-adapter-iarf.css',
			array(),
			FREE_LIBRARY_VERSION
		);

		if ( free_library_should_enqueue_activity_assets() ) {
			wp_enqueue_style( 'free-library-activity' );
		}

		// Register the React application.
		$asset_file_path = FREE_LIBRARY_PLUGIN_DIR . 'build/index.asset.php';
		if ( file_exists( $asset_file_path ) ) {
			$asset_file = include $asset_file_path;
		} else {
			// Use the existing dependency fallback when the asset declaration is absent.
			$asset_file = array(
				'dependencies' => array( 'wp-element', 'wp-polyfill', 'wp-i18n', 'wp-api-fetch' ),
				'version'      => FREE_LIBRARY_VERSION,
			);
		}

		// Ensure the WordPress translation dependency is always loaded.
		if ( ! in_array( 'wp-i18n', $asset_file['dependencies'] ) ) {
			$asset_file['dependencies'][] = 'wp-i18n';
		}

		free_library_register_display_assets();
		$asset_file['dependencies'][] = 'free-library-display';
		wp_register_script(
			'free-library-react',
			FREE_LIBRARY_PLUGIN_URL . 'build/index.js',
			$asset_file['dependencies'],
			$asset_file['version'],
			true
		);
		free_library_register_locale_scripts_v1( array( 'free-library-react' ) );
		free_library_serve_script_translations_as_file_v1( 'free-library-react' );

		self::register_app_style( $asset_file['version'] );

		// Shortcode rendering happens after wp_head. Queue its CSS here so the
		// server view is styled on the first paint, including on generic themes.
		$post            = get_queried_object();
		$content         = is_object( $post ) && isset( $post->post_content ) && is_string( $post->post_content ) ? $post->post_content : '';
		$library_page_id = (int) get_option( 'free_library_page_id', 0 );
		if ( ( $library_page_id > 0 && is_page( $library_page_id ) )
			|| has_shortcode( $content, FREE_LIBRARY_PREFIX )
			|| has_shortcode( $content, 'free_library_item' )
			|| has_shortcode( $content, 'free_library_collection' ) ) {
			wp_enqueue_style( 'free-library-react' );
			wp_enqueue_script( 'free-library-display' );
			self::enqueue_host_adapter();
		}
	}

	/**
	 * Enqueue and bootstrap the application only for a route or embed that
	 * actually renders Free Library controls.
	 */
	public function enqueue_app_assets(): void {
		if ( $this->app_assets_prepared ) {
			wp_enqueue_script( 'free-library-react' );
			wp_enqueue_style( 'free-library-react' );
			return;
		}

		$this->register_scripts();
		wp_enqueue_script( 'free-library-react' );
		wp_enqueue_style( 'free-library-react' );
		self::enqueue_host_adapter();
		$this->app_assets_prepared = true;

		// The management entry reuses the protected settings status snapshot.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The request only selects a capability-gated local status snapshot; it performs no mutation.
		$management_entry    = current_user_can( 'manage_options' ) && isset( $_GET['free_library_manage'] ) && '1' === $_GET['free_library_manage'];
		$management_snapshot = $management_entry ? Free_Library_Settings_Service::read() : null;
		$management_status   = is_array( $management_snapshot ) ? $management_snapshot['status'] : array();

		// Get the configured catalogue page ID.
		$page_id        = get_option( 'free_library_page_id', 0 );
		$page_permalink = $page_id ? get_permalink( $page_id ) : '';

		// Calculate the base URL from the configured page.
		if ( is_string( $page_permalink ) && '' !== trim( $page_permalink ) ) {
			$library_page_url = trailingslashit( $page_permalink );
			$parsed_path      = parse_url( $library_page_url, PHP_URL_PATH );
			$library_urls     = array(
				'catalogue'       => $library_page_url,
				'browse'          => $library_page_url,
				'collections'     => $library_page_url . 'collections/',
				'authors'         => $library_page_url . 'authors/',
				'recommendations' => $library_page_url . 'recommendations/',
				'my-library'      => $library_page_url . 'my-library/',
			);
		} elseif ( Free_Library_Installation_Lifecycle::has_valid_marker() ) {
			// A fresh marked installation may not have a catalogue page until
			// setup explicitly adopts one. Keep the frontend inert without
			// exposing the private lifecycle marker or inventing a route.
			$library_page_url = '';
			$parsed_path      = '';
			$library_urls     = array(
				'catalogue'       => '',
				'browse'          => '',
				'collections'     => '',
				'authors'         => '',
				'recommendations' => '',
				'my-library'      => '',
			);
		} else {
			$library_page_url = trailingslashit( home_url( '/' ) );
			$parsed_path      = parse_url( $library_page_url, PHP_URL_PATH );
			$library_urls     = array(
				'catalogue'       => $library_page_url,
				'browse'          => $library_page_url,
				'collections'     => $library_page_url . 'collections/',
				'authors'         => $library_page_url . 'authors/',
				'recommendations' => $library_page_url . 'recommendations/',
				'my-library'      => $library_page_url . 'my-library/',
			);
		}

		// Catalogue display choices use configuration, independently of item content.
		$catalogue_language_labels = free_library_get_languages();

		$localized_data = array(
			'app_base_path'                 => $parsed_path,
			'permalink_trailing_slash'      => '/' === substr( user_trailingslashit( 'item' ), -1 ),
			'public_content_languages'      => free_library_public_content_languages(),
			'content_language'              => Free_Library_Router::instance()->content_language(),
			'item_text_language'            => Free_Library_Router::instance()->item_text_language(),
			'content_language_control'      => self::content_language_control(),
			'catalogue_language'            => self::catalogue_start_language(),
			'library_page_url'              => $library_page_url,
			'languages'                     => array_keys( $catalogue_language_labels ),
			'iso_languages'                 => $catalogue_language_labels,
			'urls'                          => $library_urls,
			'rest_url'                      => rest_url( 'free-library/v1/' ),
			'rest_nonce'                    => wp_create_nonce( 'wp_rest' ),
			'pdfjs_wasm_url'                => FREE_LIBRARY_PLUGIN_URL . 'build/pdfjs-wasm/',
			'prefix'                        => FREE_LIBRARY_PREFIX,
			'host_adapter'                  => self::host_adapter(),
			'locale'                        => str_replace( '_', '-', function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ),
			'localeContext'                 => function_exists( 'iarf_locale_context_v1' ) ? iarf_locale_context_v1() : null,
			'installation'                  => Free_Library_Installation_Context::get_public_runtime(),
			'product_name'                  => free_library_product_name(),
			'presentation'                  => Free_Library_Public_Presentation::public_projection_for_language( Free_Library_Catalogue_Site_Text::request_language() ),
			'presentationSource'            => Free_Library_Public_Presentation::public_projection(),
			'is_logged_in'                  => is_user_logged_in(),
			'translation_review'            => Free_Library_Translation_Review_Provider::settings(),
			'is_editor_or_admin'            => free_library_is_editor_or_admin(),
			'can_manage_settings'           => current_user_can( 'manage_options' ),
			'setup_offered'                 => current_user_can( 'manage_options' ) && Free_Library_Installation_Context::is_setup_offered(),
			'guided_setup'                  => current_user_can( 'manage_options' ) && Free_Library_Installation_Context::is_guided_setup_available(),
			// Only sites that name source folders, or have a key for other servers, see the tab.
			'can_manage_sources'            => free_library_user_can_manage_sources(),
			'source_folders'                => Free_Library_Source_Folders::may_use() && Free_Library_Source_Folders::are_there(),
			'private_works'                 => current_user_can( 'manage_options' ) && Free_Library_Own_Works::are_kept(),
			'can_manage_files'              => current_user_can( 'manage_options' ),
			'recommendation_settings'       => Free_Library_Recommendations::settings(),
			// Said to people who are signed in: a stranger learns nothing about whose library it is.
			'own_use'                       => is_user_logged_in() && Free_Library_Installation_Context::is_for_own_use(),
			'personal_ratings'              => is_user_logged_in() && Free_Library_Ratings::are_used(),
			'can_curate_recommendations'    => Free_Library_Recommendations::can_curate(),
			'highlight_settings'            => class_exists( 'Free_Library_Highlight_Service' ) ? Free_Library_Highlight_Service::get_bootstrap_settings() : array(
				'enabled' => false,
				'mode'    => 'carousel',
				'limit'   => 8,
			),
			'settings_url'                  => current_user_can( 'manage_options' ) ? Free_Library_Settings::frontend_url() : '',
			'setup_css_url'                 => current_user_can( 'manage_options' ) ? add_query_arg( 'ver', FREE_LIBRARY_VERSION, FREE_LIBRARY_PLUGIN_URL . 'build/setup.css' ) : '',
			'management_entry'              => $management_entry,
			'settings_notice'               => $management_entry ? Free_Library_Settings::instance()->consume_frontend_notice() : array(),
			'user_id'                       => get_current_user_id(),
			'catalogue_visibility'          => get_option( 'free_library_catalogue_visibility', 'public' ),
			'comments'                      => Free_Library_Comment_Policy::mode(),
			'access_visibility'             => get_option( 'free_library_access_visibility', 'public' ),
			'reading_apps'                  => Free_Library_App_Access::enabled(),
			'catalogue_paging'              => Free_Library_Settings_Service::catalogue_paging(),
			'hide_catalogue_intro'          => (bool) get_option( 'free_library_hide_catalogue_intro', false ),
			'accounts_here'                 => is_user_logged_in() && Free_Library_Accounts::are_looked_after(),
			'own_works'                     => is_user_logged_in() && Free_Library_Own_Works::are_kept(),
			// Who may see a work that this account is about to add. Empty for those who add none of their own.
			'own_work_choices'              => Free_Library_Work_Audience::choices_for_new(),
			'people_lookup'                 => free_library_is_editor_or_admin() && Free_Library_People_Lookup::enabled(),
			// What the browser needs to write down spoken notes. Only for those who can write notes.
			'speech'                        => is_user_logged_in() ? ( new Free_Library_Speech_Models() )->offered() : null,
			// The server that can do it instead, by name.
			'speech_service'                => is_user_logged_in() ? ( new Free_Library_Speech_Service() )->offered( get_current_user_id() ) : null,
			'presented_person'              => Free_Library_Presented_Person::shown(),
			'name_in_bar'                   => Free_Library_Account_Menu::carries_name(),
			'login_url'                     => wp_login_url(),
			'account_menu'                  => Free_Library_Account_Menu::settings( '' !== $library_page_url ? $library_page_url : home_url( '/' ) ),
			'gdrive_only_uploads'           => get_option( 'free_library_gdrive_only_uploads' ),
			'upload_storage'                => Free_Library_Bucket_Storage::told( ( new Free_Library_File_Store() )->destination() ),
			'gdrive_enabled'                => $management_entry ? ! empty( $management_status['drive']['connected'] ) : ( class_exists( 'Free_Library_Google_Drive_API' ) && Free_Library_Google_Drive_API::instance()->is_authorized() ),
			'direct_upload_threshold_bytes' => (int) get_option( 'free_library_direct_upload_threshold', 100 ) * 1024 * 1024,
			'youtube_enabled'               => $management_entry ? ! empty( $management_status['youtube']['connected'] ) : ( class_exists( 'Free_Library_YouTube_API' ) && Free_Library_YouTube_API::instance()->is_authorized() ),
			'video_stream_provider'         => get_option( 'free_library_video_stream_provider', 'youtube' ),
			'video_archive_provider'        => get_option( 'free_library_video_archive_provider', 'google_drive' ),
			'features'                      => array(
				'localization'       => free_library_localization_feature_enabled(),
				'variant_player'     => free_library_variant_player_feature_enabled(),
				'localization_ready' => free_library_localization_migration_ready(),
				'activity'           => self::activity_available(),
			),
		);

		if ( current_user_can( 'manage_options' ) && current_user_can( 'create_users' ) && Free_Library_Invitations::available() ) {
			$localized_data['invitations'] = Free_Library_Invitations::on();
		}

		// This is application configuration: localization casts top-level scalars
		// to strings, which breaks the authenticated UI's typed identity checks.
		wp_add_inline_script(
			'free-library-react',
			'var freeLibrarySettings = ' . wp_json_encode( $localized_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);

		// Prepare the media uploader for an authorized editor.
		if ( is_user_logged_in() && free_library_is_editor_or_admin() ) {
			wp_enqueue_media();
		}

		if ( free_library_should_enqueue_mediaelement_assets() ) {
			free_library_enqueue_mediaelement_assets();
		}
	}

	/**
	 * Register the application stylesheet with WordPress's RTL variant.
	 *
	 * The build emits build/index-rtl.css. Declaring the replacement makes
	 * WordPress serve that file in an RTL locale, and the shadow-root clone
	 * follows whichever stylesheet the page was served.
	 *
	 * @param string $version Asset version.
	 * @return void
	 */
	private static function register_app_style( string $version ): void {
		wp_register_style(
			'free-library-react',
			FREE_LIBRARY_PLUGIN_URL . 'build/index.css',
			array(),
			$version
		);
		wp_style_add_data( 'free-library-react', 'rtl', 'replace' );
	}

	/**
	 * The site's host adapter: `iarf` for the host site chrome, `none` neutral.
	 *
	 * An absent option means `iarf`, so existing installs keep their look. The
	 * filter of the same name lets a host decide without writing the option.
	 *
	 * @return string 'iarf' or 'none'.
	 */
	public static function host_adapter(): string {
		$adapter = apply_filters(
			'free_library_host_adapter',
			get_option( 'free_library_host_adapter', 'iarf' )
		);

		return 'none' === $adapter ? 'none' : 'iarf';
	}

	/** Enqueue the host adapter stylesheet when this site uses that adapter. */
	private static function enqueue_host_adapter(): void {
		if ( 'iarf' === self::host_adapter() ) {
			wp_enqueue_style( 'free-library-host-adapter' );
		}
	}

	/**
	 * Whether the optional host can publish item activity and its actor link.
	 *
	 * This is the same pair the item writer requires before it publishes, so
	 * the editor offers the option exactly when it would do something.
	 *
	 * @return bool
	 */
	private static function activity_available(): bool {
		return function_exists( 'bp_activity_add' ) && function_exists( 'bp_core_get_userlink' );
	}

	/**
	 * The language the catalogue starts in for this request.
	 *
	 * The client reads this before its first query and the server seeds the first
	 * page in the same language, so the page the seed holds is the page the
	 * client asks for. A language prefix names it; otherwise the browser's
	 * Accept-Language does, except where the theme owns the choice and never
	 * guesses from the browser, and the registry's first language is the default.
	 *
	 * @return string Registry language code, or '' when localization is off.
	 */
	public static function catalogue_start_language(): string {
		if ( ! free_library_localization_feature_enabled() ) {
			return '';
		}
		$codes = array_map( 'strval', array_keys( free_library_get_languages() ) );
		if ( ! $codes ) {
			return '';
		}
		$prefix = (string) Free_Library_Router::instance()->content_language();
		if ( '' !== $prefix ) {
			return (string) free_library_normalize_content_language( $prefix, $codes );
		}
		if ( '' === self::content_language_control() ) {
			$accepted = free_library_resolve_catalogue_seed_language( $codes );
			if ( '' !== $accepted ) {
				return $accepted;
			}
		}
		return $codes[0];
	}

	/**
	 * Whether the active theme owns the content-language choice.
	 *
	 * The theme answers `iarf_content_language_control` while its global
	 * control renders. An install without that answer keeps Library's own
	 * selectors, so anything else (null, another owner, a malformed answer)
	 * means not owned.
	 *
	 * @return string 'theme' or ''.
	 */
	private static function content_language_control(): string {
		$control = apply_filters( 'iarf_content_language_control', null );
		return is_array( $control ) && isset( $control['owner'] ) && 'iarf-theme' === $control['owner'] ? 'theme' : '';
	}
}
