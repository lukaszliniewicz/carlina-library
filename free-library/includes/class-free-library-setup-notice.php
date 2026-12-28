<?php
/**
 * After the plugin is activated on a new site, a notice that leads to its setup.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One notice, on the Dashboard and on the list of plugins, for administrators,
 * until the setup is finished or the person puts it away.
 */
final class Free_Library_Setup_Notice {

	/** Action and nonce of "Not now". */
	private const LATER = 'free_library_setup_later';

	/** What the person's account keeps of it. The uninstaller removes every key that begins like this. */
	private const KEPT = '_free_library_setup_later';

	/** Add the hooks. */
	public static function register_hooks(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_free_library_setup_later', array( self::class, 'put_away' ) );
	}

	/** Print the notice where it is due. */
	public static function render(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::KEPT, true ) ) {
			return;
		}
		$offered = Free_Library_Installation_Context::is_setup_offered();
		if ( ! $offered && ! self::is_begun() ) {
			return;
		}
		$name = free_library_product_name();
		printf(
			'<div class="notice notice-info"><p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a> <a class="button-link" href="%4$s">%5$s</a></p></div>',
			esc_html(
				sprintf(
					$offered
						/* translators: %s: name of the product. */
						? __( '%s is installed. A short setup makes the page for your books and decides who can see them.', 'free-library' )
						/* translators: %s: name of the product. */
						: __( 'The setup of %s is not finished.', 'free-library' ),
					$name
				)
			),
			esc_url( add_query_arg( 'section', 'setup', Free_Library_Settings::frontend_url() ) ),
			$offered ? esc_html__( 'Set up', 'free-library' ) : esc_html__( 'Continue the setup', 'free-library' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::LATER ), self::LATER ) ),
			esc_html__( 'Not now', 'free-library' )
		);
	}

	/** Remember that this person does not want to see it, and go back. */
	public static function put_away(): void {
		check_admin_referer( self::LATER );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), self::KEPT, 1 );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/** Whether a setup was begun here and is neither finished nor taken back. */
	private static function is_begun(): bool {
		if ( ! Free_Library_Installation_Context::is_guided_setup_available() ) {
			return false;
		}
		$journal = Free_Library_Setup_Adoption_Journal::read();
		return is_array( $journal ) && ( null !== $journal['active'] || Free_Library_Setup_Run::is_begun() );
	}
}
