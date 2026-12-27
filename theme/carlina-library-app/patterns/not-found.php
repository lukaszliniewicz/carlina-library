<?php
/**
 * Title: Page not found
 * Slug: carlina-library-app/not-found
 * Inserter: no
 *
 * The words are WordPress's own, so they appear in the site's language.
 *
 * @package Carlina_Library_App
 */

// phpcs:disable WordPress.WP.I18n.MissingArgDomain -- See above.
?>
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php esc_html_e( 'Page not found' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">
	<?php
	/* translators: %s: Site title. */
	echo esc_html( html_entity_decode( sprintf( _x( '&larr; Go to %s', 'site' ), get_bloginfo( 'name', 'display' ) ), ENT_QUOTES, 'UTF-8' ) );
	?>
</a></p>
<!-- /wp:paragraph -->
