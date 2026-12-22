<?php
/**
 * Protected frontend management entry and supported callback transports.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once __DIR__ . '/core/class-free-library-recommendations.php';

/** Current management entry and callback notices. */
class Free_Library_Settings {

	/**
	 * Shared management entry.
	 *
	 * @var self|null
	 */
	private static ?self $instance      = null;
	const ADMIN_NOTICE_TTL              = 300;
	const ADMIN_NOTICE_TRANSIENT_PREFIX = 'free_library_admin_notice_';

	/**
	 * Return the shared management entry.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Queue one bounded, current-administrator callback notice.
	 *
	 * @param mixed $code Server-issued notice selector.
	 * @param mixed $data Raw notice data, admitted before storage.
	 * @return bool
	 */
	public static function queue_admin_notice( mixed $code, mixed $data = array() ): bool {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$notice = self::normalize_admin_notice( $code, $data );
		if ( ! $notice ) {
			return false;
		}

		return set_transient(
			self::ADMIN_NOTICE_TRANSIENT_PREFIX . $user_id,
			$notice,
			self::ADMIN_NOTICE_TTL
		);
	}

	/**
	 * Register the active entry, callback transports and option hooks.
	 */
	private function __construct() {
		add_action( 'wp_loaded', array( $this, 'handle_google_oauth_migration' ) );
		add_action( 'wp_loaded', array( $this, 'redirect_legacy_settings' ), 20 );
		add_action( 'template_redirect', array( $this, 'render_frontend_management' ), 0 );
		add_filter( 'plugin_action_links', array( $this, 'plugin_settings_link' ), 10, 2 );
		add_action( 'update_option_free_library_page_id', array( $this, 'schedule_rewrite_flush' ), 10, 2 );
		add_action( 'update_option_free_library_recommendation_settings', 'Free_Library_Recommendations::invalidate_cache' );
		add_action( 'add_option_free_library_recommendation_settings', 'Free_Library_Recommendations::invalidate_cache' );
	}

	/**
	 * Return the stable entry before or after catalogue adoption.
	 *
	 * @return string
	 */
	public static function frontend_url(): string {
		return add_query_arg(
			array(
				'free_library_manage' => '1',
				'tab'                 => 'settings',
			),
			home_url( '/' )
		);
	}

	/**
	 * Consume a server-issued notice only for the current administrator.
	 *
	 * @return array<string,mixed>
	 */
	public function consume_frontend_notice(): array {
		return current_user_can( 'manage_options' ) ? $this->consume_settings_notice() : array();
	}

	/**
	 * Add the protected entry to this plugin listing.
	 *
	 * @param mixed $links Existing filter observation.
	 * @param mixed $plugin_file Plugin selector.
	 * @return mixed
	 */
	public function plugin_settings_link( mixed $links, mixed $plugin_file ): mixed {
		if ( plugin_basename( FREE_LIBRARY_PLUGIN_DIR . 'free-library.php' ) === $plugin_file && current_user_can( 'manage_options' ) ) {
			if ( Free_Library_Installation_Context::is_setup_offered() ) {
				$links[] = '<a href="' . esc_url( add_query_arg( 'section', 'setup', self::frontend_url() ) ) . '">' . esc_html__( 'Set up', 'free-library' ) . '</a>';
			}
			$links[] = '<a href="' . esc_url( self::frontend_url() ) . '">' . esc_html__( 'Settings', 'free-library' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Route existing bookmarks without rendering an admin settings form.
	 *
	 * @return void
	 */
	public function redirect_legacy_settings(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only bookmark routing; capability check below.
		if ( ! is_admin() || ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) || 'free-library-settings' !== $_GET['page'] ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::frontend_url() ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Free Library settings.', 'free-library' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( self::frontend_url() );
		exit;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Render the protected entry without creating pages or changing themes.
	 *
	 * @return void
	 */
	public function render_frontend_management(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only entry selection; login and capability checks below.
		if ( ! isset( $_GET['free_library_manage'] ) || '1' !== $_GET['free_library_manage'] ) {
			if ( 'manage' === get_query_var( FREE_LIBRARY_PREFIX . '_view' ) ) {
				send_frame_options_header();
			}
			return;
		}
		if ( ! is_user_logged_in() ) {
			$asked = self::frontend_url();
			foreach ( array( 'tab', 'section' ) as $part ) {
				$value = isset( $_GET[ $part ] ) && is_string( $_GET[ $part ] ) ? sanitize_key( $_GET[ $part ] ) : '';
				$asked = '' === $value ? $asked : add_query_arg( $part, $value, $asked );
			}
			wp_safe_redirect( wp_login_url( $asked ) );
			exit;
		}
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Free Library settings.', 'free-library' ), '', array( 'response' => 403 ) );
		}
		status_header( 200 );
		nocache_headers();
		send_frame_options_header();
		show_admin_bar( false );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		Free_Library::instance()->enqueue_app_assets();
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php esc_html_e( 'Library Management', 'free-library' ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="free-library-management-page">
			<main id="free-library-app-root"><p><?php esc_html_e( 'Loading Library Management…', 'free-library' ); ?></p></main>
			<noscript><?php esc_html_e( 'Enable JavaScript to manage the Library.', 'free-library' ); ?></noscript>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Retain the signed migration transport through the current settings service.
	 *
	 * @return void
	 */
	public function handle_google_oauth_migration(): void {
		if (
			! is_admin()
			|| ! isset( $_GET['page'], $_GET['migrate_google_oauth'] )
			|| 'free-library-settings' !== $_GET['page']
		) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to migrate Google OAuth credentials.', 'free-library' ) );
		}

		$source = sanitize_text_field( wp_unslash( $_GET['migrate_google_oauth'] ) );
		if ( ! in_array( $source, array( 'drive', 'youtube' ), true ) ) {
			return;
		}

		check_admin_referer( 'free_library_google_oauth_migrate_' . $source );

		$result = Free_Library_Settings_Service::google_action(
			array(
				'service' => $source,
				'action'  => 'migrate',
			)
		);

		if ( is_wp_error( $result ) ) {
			self::queue_admin_notice(
				'google_oauth_migration_error',
				array( 'error' => sanitize_key( $result->get_error_code() ) )
			);
		} else {
			self::queue_admin_notice(
				'google_oauth_migrated',
				array(
					'source'      => $source,
					'reauthorize' => ! empty( $result['requires_reauthorization'] )
						? $result['requires_reauthorization']
						: array(),
				)
			);
		}

		wp_safe_redirect( self::frontend_url() );
		exit;
	}

	/**
	 * Admit only the bounded server-issued notice envelope.
	 *
	 * @param mixed $code Raw notice selector.
	 * @param mixed $data Raw stored or callback data.
	 * @return array<string,mixed>
	 */
	private static function normalize_admin_notice( mixed $code, mixed $data = array() ): array {
		$code         = is_string( $code ) ? sanitize_key( $code ) : '';
		$data         = is_array( $data ) ? $data : array();
		$simple_codes = array(
			'auth_success',
			'auth_error',
			'yt_auth_success',
			'yt_auth_error',
			'deauth_success',
			'deauth_yt_success',
		);
		if ( in_array( $code, $simple_codes, true ) ) {
			return array(
				'code' => $code,
				'data' => array(),
			);
		}

		if ( 'google_oauth_migrated' === $code ) {
			$source = isset( $data['source'] ) && is_string( $data['source'] )
				? sanitize_key( $data['source'] )
				: '';
			if ( ! in_array( $source, array( 'drive', 'youtube' ), true ) ) {
				return array();
			}
			$reauthorize = isset( $data['reauthorize'] ) && is_array( $data['reauthorize'] )
				? array_filter( $data['reauthorize'], 'is_string' )
				: array();
			$reauthorize = array_map( 'sanitize_key', $reauthorize );
			return array(
				'code' => $code,
				'data' => array(
					'source'      => $source,
					'reauthorize' => array_values(
						array_unique(
							array_intersect(
								$reauthorize,
								array( 'drive', 'youtube' )
							)
						)
					),
				),
			);
		}

		if ( 'google_oauth_migration_error' === $code ) {
			$error = isset( $data['error'] ) && is_string( $data['error'] )
				? sanitize_key( $data['error'] )
				: '';
			return $error
				? array(
					'code' => $code,
					'data' => array( 'error' => $error ),
				)
				: array();
		}

		return array();
	}

	/**
	 * Consume one current-user notice after the capability gate.
	 *
	 * @return array<string,mixed>
	 */
	private function consume_settings_notice(): array {
		$notice_data = array(
			'auth_success'                 => false,
			'auth_error'                   => false,
			'yt_auth_success'              => false,
			'yt_auth_error'                => false,
			'deauth_success'               => false,
			'deauth_yt_success'            => false,
			'google_oauth_migrated'        => '',
			'google_oauth_reauth'          => array(),
			'google_oauth_migration_error' => '',
		);
		$user_id     = get_current_user_id();
		if ( $user_id <= 0 ) {
			return $notice_data;
		}

		$transient_key = self::ADMIN_NOTICE_TRANSIENT_PREFIX . $user_id;
		$stored_notice = get_transient( $transient_key );
		delete_transient( $transient_key );
		if ( ! is_array( $stored_notice ) ) {
			return $notice_data;
		}

		$notice = self::normalize_admin_notice(
			isset( $stored_notice['code'] ) ? $stored_notice['code'] : '',
			isset( $stored_notice['data'] ) ? $stored_notice['data'] : array()
		);
		if ( ! $notice ) {
			return $notice_data;
		}

		if ( isset( $notice_data[ $notice['code'] ] ) && is_bool( $notice_data[ $notice['code'] ] ) ) {
			$notice_data[ $notice['code'] ] = true;
		} elseif ( 'google_oauth_migrated' === $notice['code'] ) {
			$notice_data['google_oauth_migrated'] = $notice['data']['source'];
			$notice_data['google_oauth_reauth']   = $notice['data']['reauthorize'];
		} elseif ( 'google_oauth_migration_error' === $notice['code'] ) {
			$notice_data['google_oauth_migration_error'] = $notice['data']['error'];
		}

		return $notice_data;
	}

	/**
	 * Render the select field for cover image storage.
	 */

	/**
	 * Mark an effective catalogue-page change for the existing rewrite flush.
	 *
	 * @param mixed $old_value Previous WordPress option observation.
	 * @param mixed $new_value Updated option observation.
	 * @return void
	 */
	public function schedule_rewrite_flush( mixed $old_value, mixed $new_value ): void {
		if ( $old_value != $new_value ) {
			update_option( 'free_library_needs_flush', 'true' );
		}
	}
}
