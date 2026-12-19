<?php
/**
 * Reader-language catalogue copy declared as site text.
 *
 * The public catalogue heading and summary are site data an administrator
 * stores in `free_library_public_presentation`. They are declared to the Site
 * Platform's content-language plugin as one pull-only site text group, and read
 * back through `iarf_site_text`. On an English request, without that plugin, or
 * for text with no published translation, every value comes back unchanged.
 * Stored values are never written; settings and editing reads never call this
 * class.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declare and resolve the catalogue heading and summary in a reader language.
 */
final class Free_Library_Catalogue_Site_Text {
	/**
	 * The site text group that owns the catalogue heading and summary.
	 */
	const GROUP = Free_Library_Public_Presentation::SITE_TEXT_GROUP;

	/**
	 * Register the group declaration with the optional content-language plugin.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_filter( 'iarf_site_text_groups', array( self::class, 'declare_group' ), 10, 1 );
	}

	/**
	 * Declare the pull-only group the content-language plugin stores.
	 *
	 * @param mixed $groups Groups declared by other producers.
	 * @return mixed
	 */
	public static function declare_group( $groups ) {
		if ( ! is_array( $groups ) ) {
			$groups = array();
		}
		/* translators: Name of the site text group holding the public catalogue heading and summary. */
		$label                 = __( 'Library catalogue heading', 'free-library' );
		$groups[ self::GROUP ] = array(
			'label'   => $label,
			'strings' => array( self::class, 'declared_strings' ),
			'display' => array(),
		);
		return $groups;
	}

	/**
	 * Every stored catalogue string a reader can see, exactly as stored.
	 *
	 * Throws when the presentation state is unavailable or malformed, so the
	 * group reads as unavailable instead of as empty. Unconfigured copy is an
	 * honest empty group.
	 *
	 * @return list<array{value:string,format:string}>
	 */
	public static function declared_strings(): array {
		$state = Free_Library_Public_Presentation::read();
		if ( is_wp_error( $state ) ) {
			throw new RuntimeException( 'The catalogue presentation is unavailable.' );
		}
		$presentation = $state['presentation'];
		if ( null === $presentation ) {
			return array();
		}
		$strings = array();
		foreach ( array( 'catalogue_name', 'catalogue_summary' ) as $key ) {
			$value = $presentation[ $key ];
			if ( '' === trim( $value ) ) {
				continue;
			}
			$strings[] = array(
				'value'  => $value,
				'format' => 'plain',
			);
		}
		return $strings;
	}

	/**
	 * The launched language this request's catalogue copy should use.
	 *
	 * A prefixed listing decides its own language, and the router only publishes
	 * a launched language there. Every other request uses the primary subtag of
	 * the request locale when the launch set contains it. An empty string means
	 * no localisation: English, a disabled launch set, or an unlaunched locale.
	 *
	 * @return string Primary language subtag, or an empty string.
	 */
	public static function request_language(): string {
		if ( class_exists( 'Free_Library_Router' ) ) {
			$content_language = Free_Library_Router::instance()->content_language();
			if ( is_string( $content_language ) && '' !== $content_language ) {
				return Free_Library_Public_Equivalents::launched_language( $content_language );
			}
		}

		$locale = '';
		if ( function_exists( 'determine_locale' ) ) {
			$locale = (string) determine_locale();
		} elseif ( function_exists( 'get_locale' ) ) {
			$locale = (string) get_locale();
		}

		return Free_Library_Public_Equivalents::launched_language( $locale );
	}
}
