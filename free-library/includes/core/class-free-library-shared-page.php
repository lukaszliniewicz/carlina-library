<?php
/**
 * The page that a link opens for somebody without an account.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One page for every link, at `<library>/shared/`. The token stands after the `#`
 * of the address, so no server sees it in a request for the page, and the page is
 * the same whether the link is good or not. The application asks for what it opens.
 */
final class Free_Library_Shared_Page {

	/** Add the hook. */
	public static function register_hooks(): void {
		// Before a theme, a closed door or another plugin decides about the page.
		add_action( 'parse_request', array( self::class, 'parse_request' ) );
	}

	/** Address of the page, ending in a slash, or null without a catalogue page or readable addresses. */
	public static function url(): ?string {
		$url = Free_Library_Router::shared_url();
		return null === $url ? null : trailingslashit( $url );
	}

	/**
	 * Send the page and stop, or leave the request alone.
	 *
	 * @param mixed $wp Current WordPress environment.
	 */
	public static function parse_request( $wp ): void {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$slug    = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		$url     = self::url();
		if ( '' === $slug || null === $url || ! is_object( $wp ) || Free_Library_Router::shared_rule( $slug ) !== ( $wp->matched_rule ?? '' ) ) {
			return;
		}
		self::send( $url );
		exit;
	}

	/**
	 * Print the page.
	 *
	 * @param string $url Its address.
	 */
	private static function send( string $url ): void {
		status_header( 200 );
		nocache_headers();
		send_frame_options_header();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		// The address of a page that a book links to learns nothing of this one.
		header( 'Referrer-Policy: no-referrer', true );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		Free_Library::instance()->enqueue_app_assets();
		wp_add_inline_script( 'free-library-react', 'Object.assign( freeLibrarySettings, ' . wp_json_encode( self::settings( $url, $path ), JSON_HEX_TAG | JSON_HEX_AMP ) . ' );', 'before' );
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<meta name="robots" content="noindex, nofollow">
			<title><?php esc_html_e( 'Shared with you', 'free-library' ); ?></title>
			<?php wp_print_styles( array_filter( array( 'free-library-react', wp_style_is( 'free-library-host-adapter', 'enqueued' ) ? 'free-library-host-adapter' : '' ) ) ); ?>
			<style>html,body{margin:0;min-height:100%}body{min-height:100vh;min-height:100dvh}</style>
		</head>
		<body class="free-library-shared-page">
			<main id="free-library-app-root" data-free-library-route="shared" data-free-library-router-base="<?php echo esc_attr( $path ); ?>"><p class="free-library-loading"><?php esc_html_e( 'Loading…', 'free-library' ); ?></p></main>
			<noscript><?php esc_html_e( 'Enable JavaScript to open this link.', 'free-library' ); ?></noscript>
			<?php wp_print_scripts( 'free-library-react' ); ?>
		</body>
		</html>
		<?php
	}

	/**
	 * What the page has otherwise than the Library: whoever opens it is a visitor
	 * there, also when they have an account, and every address leads back to it.
	 *
	 * @param string $url  Address of the page.
	 * @param string $path Its path.
	 * @return array<string,mixed>
	 */
	private static function settings( string $url, string $path ): array {
		return array(
			'shared'                     => true,
			'app_base_path'              => $path,
			'library_page_url'           => $url,
			'urls'                       => (object) array(),
			'rest_nonce'                 => '',
			'login_url'                  => '',
			'is_logged_in'               => false,
			'user_id'                    => 0,
			'is_editor_or_admin'         => false,
			'can_manage_settings'        => false,
			'can_manage_sources'         => false,
			'can_manage_files'           => false,
			'can_curate_recommendations' => false,
			'setup_offered'              => false,
			'guided_setup'               => false,
			'settings_url'               => '',
			'setup_css_url'              => '',
			'management_entry'           => false,
			'reading_apps'               => false,
			'account_menu'               => null,
			'content_language'           => '',
			'content_language_control'   => '',
		);
	}
}
