<?php
/**
 * Portable, request-scoped interface locale metadata and script catalogues.
 *
 * @package SitePlatform
 */

if ( ! function_exists( 'iarf_locale_valid_registry_v1' ) ) {
	/**
	 * Return the request-local memo of installed-language answers.
	 *
	 * @return array<string, bool>
	 */
	function &iarf_locale_valid_registry_v1(): array {
		static $valid = array();
		return $valid;
	}
}

if ( ! function_exists( 'iarf_locale_reset_v1' ) ) {
	/**
	 * Drop the memo of installed-language answers.
	 *
	 * A request never needs it: the installed-language list does not change
	 * within one. A test that simulates another request in the same process,
	 * or a long-running process that installs a language pack, uses it.
	 */
	function iarf_locale_reset_v1(): void {
		$valid =& iarf_locale_valid_registry_v1();
		$valid = array();
	}
}

if ( ! function_exists( 'iarf_locale_valid_v1' ) ) {
	/**
	 * Admit an installed WordPress locale without coercing the raw value.
	 *
	 * The installed-language list does not change within a request, so each
	 * locale's answer is kept for the rest of it: one lookup per locale, not one
	 * per translated string. iarf_locale_reset_v1() drops the answers.
	 *
	 * @param mixed $locale Raw locale candidate.
	 * @return bool
	 */
	function iarf_locale_valid_v1( $locale ): bool {
		$valid =& iarf_locale_valid_registry_v1();
		if ( ! is_string( $locale ) || ! preg_match( '/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,8}){0,2}$/D', $locale ) ) {
			return false;
		}
		if ( ! array_key_exists( $locale, $valid ) ) {
			$valid[ $locale ] = 'en_US' === $locale || in_array( $locale, get_available_languages(), true );
		}
		return $valid[ $locale ];
	}
}

if ( ! function_exists( 'iarf_locale_selected_v1' ) ) {
	/**
	 * Return the admitted user/request locale, with the existing English fallback.
	 *
	 * The fallback is the request's locale, `determine_locale()`, which is what
	 * WordPress loads translations in and labels the document with. On a site
	 * without a host that moves it, that is `get_locale()` outside wp-admin.
	 * `get_locale()` itself stays the site's language, which WordPress uses for
	 * site-wide messages such as notices to administrators.
	 */
	function iarf_locale_selected_v1(): string {
		$site = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( is_user_logged_in() ) {
			$user = get_user_meta( get_current_user_id(), 'locale', true );
			if ( '' !== $user && iarf_locale_valid_v1( $user ) ) {
				return $user;
			}
		}
		return iarf_locale_valid_v1( $site ) ? $site : 'en_US';
	}
}

if ( ! function_exists( 'iarf_locale_context_v1' ) ) {
	/**
	 * Return request-scoped interface locale metadata without retaining a locale switch.
	 *
	 * @return array{version:int,wpLocale:string,htmlLang:string,direction:string,timeZone:string}
	 */
	function iarf_locale_context_v1(): array {
		$locale   = iarf_locale_selected_v1();
		$switched = false;
		if ( function_exists( 'switch_to_locale' ) ) {
			$switched = switch_to_locale( $locale );
		}
		try {
			$language  = get_bloginfo( 'language' );
			$direction = is_rtl() ? 'rtl' : 'ltr';
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
		if ( 'de_DE_formal' === $locale ) {
			$language = 'de-DE';
		}
		if ( count( explode( '_', $locale ) ) > 2 && str_replace( '_', '-', $locale ) === $language ) {
			$language = iarf_locale_html_lang_v1( $locale );
		}
		if ( ! preg_match( '/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*$/D', $language ) ) {
			$language = iarf_locale_html_lang_v1( $locale );
		}
		return array(
			'version'   => 1,
			'wpLocale'  => $locale,
			'htmlLang'  => $language,
			'direction' => $direction,
			'timeZone'  => wp_timezone_string(),
		);
	}
}

if ( ! function_exists( 'iarf_locale_html_lang_v1' ) ) {
	/**
	 * Normalize only WordPress language, script and region components.
	 *
	 * @param string $locale WordPress locale whose components supply the HTML language tag.
	 */
	function iarf_locale_html_lang_v1( string $locale ): string {
		$parts    = explode( '_', $locale );
		$language = array_shift( $parts );
		if ( ! preg_match( '/^[a-z]{2,3}$/D', $language ) ) {
			return 'en-US';
		}
		$tag = $language;
		foreach ( $parts as $part ) {
			if ( preg_match( '/^[A-Za-z]{4}$/D', $part ) && ! preg_match( '/-[A-Za-z]{4}(?:-|$)/', $tag ) ) {
				$tag .= '-' . ucfirst( strtolower( $part ) );
			} elseif ( preg_match( '/^(?:[A-Za-z]{2}|[0-9]{3})$/D', $part ) ) {
				$tag .= '-' . strtoupper( $part );
			}
		}
		return $tag;
	}
}

if ( ! function_exists( 'iarf_locale_domain_registry_v1' ) ) {
	/**
	 * Return the request-local map of owned text domains to catalogue directories.
	 *
	 * @return array<string, string>
	 */
	function &iarf_locale_domain_registry_v1(): array {
		static $registry = array();
		return $registry;
	}
}

if ( ! function_exists( 'iarf_locale_domain_catalogue_v1' ) ) {
	/**
	 * Load one isolated product MO per request, domain, directory and selected locale.
	 *
	 * @param string $domain Owned gettext domain.
	 * @param string $directory Owned MO catalogue directory.
	 * @param string $locale Selected WordPress locale code.
	 */
	function iarf_locale_domain_catalogue_v1( string $domain, string $directory, string $locale ): ?MO {
		static $cache = array();
		$key          = $domain . "\0" . $directory . "\0" . $locale;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}
		$cache[ $key ] = null;
		$path          = rtrim( $directory, '/\\' ) . '/' . $domain . '-' . $locale . '.mo';
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		if ( ! class_exists( 'MO', false ) ) {
			require_once ABSPATH . WPINC . '/pomo/mo.php';
		}
		try {
			$catalogue = new MO();
			if ( $catalogue->import_from_file( $path ) ) {
				$cache[ $key ] = $catalogue;
			}
		} catch ( Throwable $error ) {
			// An invalid or unreadable catalogue has no authority to return a
			// site-locale message; the source string remains the fallback.
		}
		return $cache[ $key ];
	}
}

if ( ! function_exists( 'iarf_locale_domain_translate_v1' ) ) {
	/**
	 * Resolve one owned PHP message while preserving the host's global locale.
	 *
	 * @param string      $translation Host translation to retain when appropriate.
	 * @param string      $singular Source singular text.
	 * @param string|null $plural Source plural text, or null.
	 * @param int         $count Message count for plural selection.
	 * @param string|null $context Gettext context, or null.
	 * @param string      $domain Registered text domain.
	 */
	function iarf_locale_domain_translate_v1( string $translation, string $singular, ?string $plural, int $count, ?string $context, string $domain ): string {
		$registry =& iarf_locale_domain_registry_v1();
		if ( ! isset( $registry[ $domain ] ) ) {
			return $translation;
		}
		$selected = iarf_locale_selected_v1();
		if ( function_exists( 'is_locale_switched' ) && is_locale_switched() ) {
			$active_locale = get_locale();
			if ( iarf_locale_valid_v1( $active_locale ) ) {
				$selected = $active_locale;
			}
		}
		$catalogue = iarf_locale_domain_catalogue_v1( $domain, $registry[ $domain ], $selected );
		if ( null === $catalogue ) {
			// WordPress's translation is right only when it was loaded in the
			// selected locale, and WordPress loads in the request's locale.
			$loaded = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			return $loaded === $selected
				? $translation
				: ( null === $plural || 1 === $count ? $singular : $plural );
		}
		return null === $plural
			? $catalogue->translate( $singular, $context )
			: $catalogue->translate_plural( $singular, $plural, $count, $context );
	}
}

if ( ! function_exists( 'iarf_locale_register_domain_v1' ) ) {
	/**
	 * Register four exact-domain PHP gettext filters once.
	 *
	 * @param string $domain Owned gettext domain.
	 * @param string $directory Owned catalogue directory.
	 */
	function iarf_locale_register_domain_v1( string $domain, string $directory ): void {
		if ( ! preg_match( '/^[a-z0-9-]+$/D', $domain ) || '' === $directory ) {
			return;
		}
		$registry =& iarf_locale_domain_registry_v1();
		if ( isset( $registry[ $domain ] ) ) {
			return; // Equal is idempotent; a conflicting directory preserves first.
		}
		$registry[ $domain ] = $directory;
		add_filter( 'gettext_' . $domain, 'iarf_locale_domain_gettext_v1', 10, 3 );
		add_filter( 'gettext_with_context_' . $domain, 'iarf_locale_domain_gettext_context_v1', 10, 4 );
		add_filter( 'ngettext_' . $domain, 'iarf_locale_domain_ngettext_v1', 10, 5 );
		add_filter( 'ngettext_with_context_' . $domain, 'iarf_locale_domain_ngettext_context_v1', 10, 6 );
	}
}

if ( ! function_exists( 'iarf_locale_domain_gettext_v1' ) ) {
	/**
	 * Forward the host's raw singular gettext arguments to the domain resolver.
	 *
	 * @param mixed $translation Host translation.
	 * @param mixed $text Source text.
	 * @param mixed $domain Host text domain.
	 * @return string
	 */
	function iarf_locale_domain_gettext_v1( $translation, $text, $domain ): string {
		return iarf_locale_domain_translate_v1( $translation, $text, null, 1, null, $domain );
	}
}
if ( ! function_exists( 'iarf_locale_domain_gettext_context_v1' ) ) {
	/**
	 * Forward the host's raw contextual singular gettext arguments.
	 *
	 * @param mixed $translation Host translation.
	 * @param mixed $text Source text.
	 * @param mixed $context Host message context.
	 * @param mixed $domain Host text domain.
	 * @return string
	 */
	function iarf_locale_domain_gettext_context_v1( $translation, $text, $context, $domain ): string {
		return iarf_locale_domain_translate_v1( $translation, $text, null, 1, $context, $domain );
	}
}
if ( ! function_exists( 'iarf_locale_domain_ngettext_v1' ) ) {
	/**
	 * Forward the host's raw plural gettext arguments with the existing count cast.
	 *
	 * @param mixed $translation Host translation.
	 * @param mixed $singular Singular source text.
	 * @param mixed $plural Plural source text.
	 * @param mixed $count Raw host count.
	 * @param mixed $domain Host text domain.
	 * @return string
	 */
	function iarf_locale_domain_ngettext_v1( $translation, $singular, $plural, $count, $domain ): string {
		return iarf_locale_domain_translate_v1( $translation, $singular, $plural, (int) $count, null, $domain );
	}
}
if ( ! function_exists( 'iarf_locale_domain_ngettext_context_v1' ) ) {
	/**
	 * Forward the host's raw contextual plural gettext arguments.
	 *
	 * @param mixed $translation Host translation.
	 * @param mixed $singular Singular source text.
	 * @param mixed $plural Plural source text.
	 * @param mixed $count Raw host count.
	 * @param mixed $context Host message context.
	 * @param mixed $domain Host text domain.
	 * @return string
	 */
	function iarf_locale_domain_ngettext_context_v1( $translation, $singular, $plural, $count, $context, $domain ): string {
		return iarf_locale_domain_translate_v1( $translation, $singular, $plural, (int) $count, $context, $domain );
	}
}

if ( ! function_exists( 'iarf_locale_script_registry_v1' ) ) {
	/**
	 * Return the request-local catalogue registry for owned script handles.
	 *
	 * @return array<string, array{domain:string,directory:string}>
	 */
	function &iarf_locale_script_registry_v1(): array {
		static $registry = array();
		return $registry;
	}
}

if ( ! function_exists( 'iarf_locale_register_scripts_v1' ) ) {
	/**
	 * Register owned WordPress Jed delivery for actual script handles.
	 *
	 * @param array<array-key,mixed> $handles Raw candidates before registered-handle admission.
	 * @param string                 $domain Owned text domain.
	 * @param string                 $directory Owned catalogue directory.
	 * @return void
	 */
	function iarf_locale_register_scripts_v1( array $handles, string $domain, string $directory ): void {
		if ( ! preg_match( '/^[a-z0-9-]+$/D', $domain ) || '' === $directory ) {
			return;
		}
		$registry =& iarf_locale_script_registry_v1();
		foreach ( $handles as $handle ) {
			if ( ! is_string( $handle ) || ! preg_match( '/^[a-z0-9-]+$/D', $handle ) || ! wp_script_is( $handle, 'registered' ) ) {
				continue;
			}
			if ( isset( $registry[ $handle ] ) && array(
				'domain'    => $domain,
				'directory' => $directory,
			) !== $registry[ $handle ] ) {
				continue;
			}
			$registry[ $handle ] = array(
				'domain'    => $domain,
				'directory' => $directory,
			);
			wp_set_script_translations( $handle, $domain, $directory );
		}
	}
}

if ( ! function_exists( 'iarf_locale_script_file_v1' ) ) {
	/**
	 * Select an owned catalogue path or preserve the host's original file value.
	 *
	 * @param mixed $file Raw host file value, including a missing-file sentinel.
	 * @param mixed $handle Host script handle.
	 * @param mixed $domain Host text domain.
	 * @return mixed Owned path or the unchanged host value.
	 */
	function iarf_locale_script_file_v1( $file, $handle, $domain ) {
		$registry =& iarf_locale_script_registry_v1();
		if ( ! isset( $registry[ $handle ] ) || $registry[ $handle ]['domain'] !== $domain ) {
			return $file;
		}
		// Return the selected path even when absent: core then falls back to
		// source messages, never another user's/site locale catalogue.
		return rtrim( $registry[ $handle ]['directory'], '/\\' ) . '/' . $domain . '-'
			. iarf_locale_selected_v1() . '-' . $handle . '.json';
	}
}

if ( ! function_exists( 'iarf_locale_private_headers_v1' ) ) {
	/** Set private cache headers for authenticated locale-specific responses. */
	function iarf_locale_private_headers_v1(): void {
		if ( is_user_logged_in() && iarf_locale_selected_v1() !== get_locale() ) {
			nocache_headers();
		}
	}
}

if ( function_exists( 'add_filter' ) && ! defined( 'IARF_LOCALE_V1_HOOKS' ) ) {
	define( 'IARF_LOCALE_V1_HOOKS', true );
	add_filter( 'load_script_translation_file', 'iarf_locale_script_file_v1', 10, 3 );
	add_action( 'init', 'iarf_locale_private_headers_v1', 0 );
}
