<?php
/**
 * Public content equivalences for language-prefixed product routes.
 *
 * Shared contract source, not a WordPress plugin. Products vendor an audited
 * copy and keep their own storage, routes, policy and data. See README.md.
 *
 * @package iarf-site-platform
 */

/**
 * Pure helpers for language prefixes, equivalences, route claims and the
 * neutral head printer. No WordPress calls and no storage; a host may declare
 * its language profile for the request with language_profile().
 */
final class IARF_Public_Equivalents_V1 {
	const REVISION = 3;

	/** The IARF profile's languages: the default set that may be a URL prefix. */
	const PREFIX_LANGUAGES = array( 'de', 'hi', 'hu', 'ja', 'nl', 'pl' );

	/**
	 * A declared language profile, or null for the IARF table.
	 *
	 * @var array{prefix_languages:list<string>,language_meta:array<string,array{hreflang:string,html_lang:string,og_locale:string|null,label:string}>}|null
	 */
	private static ?array $language_profile = null;

	/** Language tags that never identify content: undefined, multiple, no linguistic content. */
	private const NON_CONTENT_LANGUAGES = array( 'und', 'mul', 'zxx' );

	/**
	 * Display and tagging metadata for the fixed language table.
	 *
	 * English is the IARF site's English, British (revision 2; Luke, 15 December
	 * 2026): html lang `en-GB` and Open Graph `en_GB`, while hreflang stays `en`.
	 *
	 * @var array<string,array{hreflang:string,html_lang:string,og_locale:string|null,label:string}>
	 */
	private const LANGUAGE_META = array(
		'en' => array(
			'hreflang'  => 'en',
			'html_lang' => 'en-GB',
			'og_locale' => 'en_GB',
			'label'     => 'English',
		),
		'de' => array(
			'hreflang'  => 'de',
			'html_lang' => 'de-DE',
			'og_locale' => 'de_DE',
			'label'     => 'Deutsch',
		),
		'hi' => array(
			'hreflang'  => 'hi',
			'html_lang' => 'hi-IN',
			'og_locale' => 'hi_IN',
			'label'     => 'हिन्दी',
		),
		'hu' => array(
			'hreflang'  => 'hu',
			'html_lang' => 'hu-HU',
			'og_locale' => 'hu_HU',
			'label'     => 'Magyar',
		),
		'ja' => array(
			'hreflang'  => 'ja',
			'html_lang' => 'ja',
			'og_locale' => 'ja_JP',
			'label'     => '日本語',
		),
		'nl' => array(
			'hreflang'  => 'nl',
			'html_lang' => 'nl-NL',
			'og_locale' => 'nl_NL',
			'label'     => 'Nederlands',
		),
		'pl' => array(
			'hreflang'  => 'pl',
			'html_lang' => 'pl-PL',
			'og_locale' => 'pl_PL',
			'label'     => 'Polski',
		),
	);

	/**
	 * Tagging and display metadata for a language tag.
	 *
	 * A tag in the fixed table returns its full metadata. A regional variant of a
	 * table language (`pl-PL`, `en_US`) returns the table entry for its primary
	 * subtag, so `pl-PL` keeps the table's `pl-PL` html lang. Any other valid BCP
	 * 47 tag is normalised and used as its own hreflang, html_lang and label, with
	 * no Open Graph locale.
	 *
	 * @param string $tag Language tag.
	 * @return array{hreflang:string,html_lang:string,og_locale:string|null,label:string}
	 * @throws InvalidArgumentException When the tag is not BCP 47 shaped.
	 */
	public static function language_meta( string $tag ): array {
		$table      = self::meta_table();
		$normalised = self::normalised_tag( $tag );
		if ( isset( $table[ $normalised ] ) ) {
			return $table[ $normalised ];
		}
		$primary = self::primary_language( $normalised );
		if ( isset( $table[ $primary ] ) ) {
			return $table[ $primary ];
		}
		return array(
			'hreflang'  => $normalised,
			'html_lang' => $normalised,
			'og_locale' => null,
			'label'     => $normalised,
		);
	}

	/**
	 * The language profile in use: prefix languages and their metadata.
	 *
	 * The IARF table is the default, so an IARF host declares nothing. A host
	 * with another language policy declares its own profile once, before it
	 * uses the helper: the prefix languages it serves, in their canonical
	 * order, and metadata for the tags it needs (its English, for example).
	 * Metadata merges over the IARF table; a prefix language replaces it.
	 * The declaration is request-local, like the rest of this static helper,
	 * and an empty profile restores the IARF table.
	 *
	 * @param array{prefix_languages?:array<mixed>,language_meta?:array<mixed>}|null $profile Profile to declare, or null to read it.
	 * @return array{prefix_languages:list<string>,language_meta:array<string,array{hreflang:string,html_lang:string,og_locale:string|null,label:string}>}
	 * @throws InvalidArgumentException When the profile is malformed.
	 */
	public static function language_profile( ?array $profile = null ): array {
		if ( null !== $profile ) {
			self::$language_profile = array() === $profile ? null : self::clean_profile( $profile );
		}
		if ( null === self::$language_profile ) {
			return array(
				'prefix_languages' => self::PREFIX_LANGUAGES,
				'language_meta'    => self::LANGUAGE_META,
			);
		}
		return self::$language_profile;
	}

	/**
	 * Normalise a launch set to unique prefix languages in canonical order.
	 *
	 * Accepts anything: only strings whose lowercased primary subtag is a prefix
	 * language survive, so `pl-PL` becomes `pl` and unknown entries are dropped.
	 *
	 * @param mixed $codes Candidate language codes.
	 * @return list<string>
	 */
	public static function normalize_launch_set( $codes ): array {
		$wanted = array();
		foreach ( is_array( $codes ) ? $codes : array() as $code ) {
			if ( ! is_string( $code ) ) {
				continue;
			}
			$primary = self::primary_language( $code );
			if ( in_array( $primary, self::prefix_languages(), true ) && ! in_array( $primary, $wanted, true ) ) {
				$wanted[] = $primary;
			}
		}
		$launch_set = array();
		foreach ( self::prefix_languages() as $language ) {
			if ( in_array( $language, $wanted, true ) ) {
				$launch_set[] = $language;
			}
		}
		return $launch_set;
	}

	/**
	 * Split a request path into its language prefix and the remaining path.
	 *
	 * The first segment must be exactly a launch-set code in lowercase, followed
	 * by `/` or the end of the path. `PL` and `plx/...` do not match.
	 *
	 * @param string       $path       Request path without a leading slash.
	 * @param array<mixed> $launch_set Launch set, as returned by normalize_launch_set().
	 * @return array{language:string,path:string}|null
	 */
	public static function parse_prefixed_path( string $path, array $launch_set ): ?array {
		$launch = self::normalize_launch_set( $launch_set );
		if ( array() === $launch ) {
			return null;
		}
		$slash = strpos( $path, '/' );
		$first = false === $slash ? $path : substr( $path, 0, $slash );
		if ( ! in_array( $first, $launch, true ) ) {
			return null;
		}
		return array(
			'language' => $first,
			'path'     => false === $slash ? '' : substr( $path, $slash + 1 ),
		);
	}

	/**
	 * Join a home URL, a prefix language and a relative path.
	 *
	 * The path keeps its own trailing slash, query and fragment. Absolute paths
	 * (`//host/...`, `scheme:...`) and languages outside the language profile are
	 * refused, so a caller cannot escape the home host by accident.
	 *
	 * @param string $home_url Home URL.
	 * @param string $language Prefix language.
	 * @param string $path     Relative path, with or without a leading slash.
	 * @return string
	 * @throws InvalidArgumentException When the language or path is not relative.
	 */
	public static function prefixed_url( string $home_url, string $language, string $path ): string {
		if ( ! in_array( $language, self::prefix_languages(), true ) ) {
			throw new InvalidArgumentException( 'Invalid prefix language.' );
		}
		$path = trim( $path );
		if ( str_starts_with( $path, '//' ) || 1 === preg_match( '/^[A-Za-z][A-Za-z0-9+.\-]*:/', $path ) ) {
			throw new InvalidArgumentException( 'A prefixed URL path must be relative.' );
		}
		return rtrim( $home_url, '/' ) . '/' . $language . '/' . ltrim( $path, '/' );
	}

	/**
	 * Ordered hreflang alternates for one source and its equivalents.
	 *
	 * The source comes first, then each equivalent in the language profile's order,
	 * then `x-default` for the source. A URL that is not an absolute http(s) URL
	 * on the source URL's origin is dropped, as is an equivalent for the source
	 * language itself. An invalid or non-content source language returns an empty
	 * list instead of throwing.
	 *
	 * @param string                     $source_language Source language tag.
	 * @param string                     $source_url      Source URL.
	 * @param array<string|int,mixed>    $equivalents     Language => URL map.
	 * @return array<string,string> hreflang => URL.
	 */
	public static function alternates( string $source_language, string $source_url, array $equivalents ): array {
		try {
			$source_code = self::primary_language( self::normalised_tag( $source_language ) );
		} catch ( InvalidArgumentException ) {
			return array();
		}
		if ( in_array( $source_code, self::NON_CONTENT_LANGUAGES, true ) ) {
			return array();
		}
		$source_origin = self::url_origin( $source_url );
		if ( null === $source_origin ) {
			return array();
		}
		$source_meta = self::language_meta( $source_language );
		$alternates  = array( $source_meta['hreflang'] => $source_url );

		foreach ( self::prefix_languages() as $language ) {
			if ( $language === $source_code ) {
				continue;
			}
			$url = self::equivalent_url_for( $equivalents, $language );
			if ( null === $url || self::url_origin( $url ) !== $source_origin ) {
				continue;
			}
			$meta = self::language_meta( $language );
			if ( isset( $alternates[ $meta['hreflang'] ] ) ) {
				continue;
			}
			$alternates[ $meta['hreflang'] ] = $url;
		}
		$alternates['x-default'] = $source_url;

		return $alternates;
	}

	/**
	 * The theme language-versions list for one source and its equivalents.
	 *
	 * Same order as alternates(), without `x-default`, in the theme's
	 * `{hreflang,url,label,current}` shape. An empty list means there is no
	 * equivalent to offer, so the theme renders no language list at all. An
	 * invalid or non-content source or current language returns an empty list
	 * instead of throwing.
	 *
	 * @param string                  $source_language  Source language tag.
	 * @param string                  $source_url       Source URL.
	 * @param array<string|int,mixed> $equivalents      Language => URL map.
	 * @param string                  $current_language Language of the current page.
	 * @return list<array{hreflang:string,url:string,label:string,current:bool}>
	 */
	public static function language_versions( string $source_language, string $source_url, array $equivalents, string $current_language ): array {
		try {
			$source_code = self::primary_language( self::normalised_tag( $source_language ) );
			$current     = self::primary_language( self::normalised_tag( $current_language ) );
		} catch ( InvalidArgumentException ) {
			return array();
		}
		if ( in_array( $source_code, self::NON_CONTENT_LANGUAGES, true ) ) {
			return array();
		}
		$source_origin = self::url_origin( $source_url );
		if ( null === $source_origin ) {
			return array();
		}
		$source_meta = self::language_meta( $source_language );
		$versions    = array(
			array(
				'hreflang' => $source_meta['hreflang'],
				'url'      => $source_url,
				'label'    => $source_meta['label'],
				'current'  => $current === $source_code,
			),
		);
		$matched     = 0;

		foreach ( self::prefix_languages() as $language ) {
			if ( $language === $source_code ) {
				continue;
			}
			$url = self::equivalent_url_for( $equivalents, $language );
			if ( null === $url || self::url_origin( $url ) !== $source_origin ) {
				continue;
			}
			$meta = self::language_meta( $language );
			if ( in_array( $meta['hreflang'], array_column( $versions, 'hreflang' ), true ) ) {
				continue;
			}
			$versions[] = array(
				'hreflang' => $meta['hreflang'],
				'url'      => $url,
				'label'    => $meta['label'],
				'current'  => $current === $language,
			);
			++$matched;
		}

		return $matched > 0 ? $versions : array();
	}

	/**
	 * Route roots claimed by more than one owner.
	 *
	 * Empty paths are ignored. A path claimed by two owners, a path whose first
	 * segment is a prefix language, and a shorter path with a longer claim by a
	 * different owner are all reported under the shorter path with every owner
	 * involved. One positive `page_id` claimed by different owners is reported
	 * under `page:<id>`. Owners are compared case-insensitively and reported in
	 * the spelling they were first given.
	 *
	 * @param array<mixed> $roots Items shaped `{owner, path, page_id}`; page_id is optional.
	 * @return array<string,list<string>> Conflict key => distinct owners.
	 */
	public static function route_owner_conflicts( array $roots ): array {
		$path_owners = array();
		$path_order  = array();
		$page_owners = array();
		$page_order  = array();

		foreach ( $roots as $root ) {
			if ( ! is_array( $root ) ) {
				continue;
			}
			$owner   = isset( $root['owner'] ) && is_string( $root['owner'] ) ? trim( $root['owner'] ) : '';
			$path    = isset( $root['path'] ) && is_string( $root['path'] ) ? self::normalise_route_path( $root['path'] ) : '';
			$page_id = isset( $root['page_id'] ) ? self::positive_page_id( $root['page_id'] ) : 0;

			if ( '' !== $path ) {
				if ( ! array_key_exists( $path, $path_owners ) ) {
					$path_owners[ $path ] = array();
					$path_order[]         = $path;
				}
				self::add_owner( $path_owners[ $path ], $owner );
			}
			if ( $page_id > 0 ) {
				if ( ! array_key_exists( $page_id, $page_owners ) ) {
					$page_owners[ $page_id ] = array();
					$page_order[]            = $page_id;
				}
				self::add_owner( $page_owners[ $page_id ], $owner );
			}
		}

		$conflicts = array();
		foreach ( $path_order as $path ) {
			$owners = $path_owners[ $path ];
			foreach ( $path_order as $nested ) {
				if ( $nested !== $path && str_starts_with( $nested, $path . '/' ) ) {
					foreach ( $path_owners[ $nested ] as $nested_owner ) {
						self::add_owner( $owners, $nested_owner );
					}
				}
			}
			if ( count( $owners ) > 1 || in_array( self::first_path_segment( $path ), self::prefix_languages(), true ) ) {
				$conflicts[ $path ] = $owners;
			}
		}
		foreach ( $page_order as $page_id ) {
			if ( count( $page_owners[ $page_id ] ) > 1 ) {
				$conflicts[ 'page:' . $page_id ] = $page_owners[ $page_id ];
			}
		}

		return $conflicts;
	}

	/**
	 * Print the neutral metadata and JSON-LD head block.
	 *
	 * Never prints `<title>`: products set it through their own title filter.
	 * Text fields are entity-decoded once and then escaped, so a stored
	 * `Peter&#8217;s` prints as an apostrophe, not as visible entity text. Every
	 * URL is printed only when it is an absolute http(s) URL that passes the
	 * hardened origin check. The caller supplies plain values only.
	 *
	 * @param array<string,mixed> $descriptor Document-shaped descriptor.
	 * @return string Newline-separated markup ending in a newline.
	 */
	public static function render_head( array $descriptor ): string {
		$lines       = array();
		$robots      = isset( $descriptor['robots'] ) && is_array( $descriptor['robots'] ) ? $descriptor['robots'] : array();
		$noindex     = ! empty( $robots['noindex'] );
		$nofollow    = ! empty( $robots['nofollow'] );
		$title       = self::text_value( $descriptor['title'] ?? null );
		$description = self::text_value( $descriptor['description'] ?? null );
		$canonical   = self::string_value( $descriptor['canonical'] ?? null );
		$type        = strtolower( self::string_value( $descriptor['type'] ?? null ) );
		$site_name   = self::text_value( $descriptor['site_name'] ?? null );
		$image       = isset( $descriptor['image'] ) && is_array( $descriptor['image'] ) ? $descriptor['image'] : array();
		$image_url   = self::string_value( $image['url'] ?? null );
		$og_locale   = self::string_value( $descriptor['og_locale'] ?? null );
		$canonical_ok = '' !== $canonical && null !== self::url_origin( $canonical );
		$image_ok     = '' !== $image_url && null !== self::url_origin( $image_url );

		if ( $noindex || $nofollow ) {
			$directives = array();
			if ( $noindex ) {
				$directives[] = 'noindex';
			}
			if ( $nofollow ) {
				$directives[] = 'nofollow';
			}
			$lines[] = '<meta name="robots" content="' . self::escape( implode( ', ', $directives ) ) . '">';
		}
		if ( '' !== $description ) {
			$lines[] = '<meta name="description" content="' . self::escape( $description ) . '">';
		}
		if ( $canonical_ok && ! $noindex ) {
			$lines[] = '<link rel="canonical" href="' . self::escape( $canonical ) . '">';
		}
		if ( ! $noindex && isset( $descriptor['alternates'] ) && is_array( $descriptor['alternates'] ) ) {
			foreach ( $descriptor['alternates'] as $hreflang => $url ) {
				if ( ! is_string( $hreflang ) || 1 !== preg_match( '/^(?:[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*|x-default)$/D', $hreflang ) ) {
					continue;
				}
				$url = self::string_value( $url );
				if ( '' === $url || null === self::url_origin( $url ) ) {
					continue;
				}
				$lines[] = '<link rel="alternate" hreflang="' . self::escape( $hreflang ) . '" href="' . self::escape( $url ) . '">';
			}
		}
		if ( 1 === preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $og_locale ) ) {
			$lines[] = '<meta property="og:locale" content="' . self::escape( $og_locale ) . '">';
			if ( isset( $descriptor['og_locale_alternates'] ) && is_array( $descriptor['og_locale_alternates'] ) ) {
				foreach ( $descriptor['og_locale_alternates'] as $alternate ) {
					$alternate = self::string_value( $alternate );
					if ( $alternate === $og_locale || 1 !== preg_match( '/^[a-z]{2,3}_[A-Z]{2}$/D', $alternate ) ) {
						continue;
					}
					$lines[] = '<meta property="og:locale:alternate" content="' . self::escape( $alternate ) . '">';
				}
			}
		}
		if ( 'article' === $type || 'website' === $type ) {
			$lines[] = '<meta property="og:type" content="' . self::escape( $type ) . '">';
		}
		if ( '' !== $title ) {
			$lines[] = '<meta property="og:title" content="' . self::escape( $title ) . '">';
		}
		if ( '' !== $description ) {
			$lines[] = '<meta property="og:description" content="' . self::escape( $description ) . '">';
		}
		if ( $canonical_ok && ! $noindex ) {
			$lines[] = '<meta property="og:url" content="' . self::escape( $canonical ) . '">';
		}
		if ( '' !== $site_name ) {
			$lines[] = '<meta property="og:site_name" content="' . self::escape( $site_name ) . '">';
		}
		if ( $image_ok ) {
			$lines[] = '<meta property="og:image" content="' . self::escape( $image_url ) . '">';
			$width   = isset( $image['width'] ) && is_numeric( $image['width'] ) ? (int) $image['width'] : 0;
			$height  = isset( $image['height'] ) && is_numeric( $image['height'] ) ? (int) $image['height'] : 0;
			$alt     = self::text_value( $image['alt'] ?? null );
			if ( $width > 0 ) {
				$lines[] = '<meta property="og:image:width" content="' . $width . '">';
			}
			if ( $height > 0 ) {
				$lines[] = '<meta property="og:image:height" content="' . $height . '">';
			}
			if ( '' !== $alt ) {
				$lines[] = '<meta property="og:image:alt" content="' . self::escape( $alt ) . '">';
			}
		}
		$lines[] = '<meta name="twitter:card" content="' . ( $image_ok ? 'summary_large_image' : 'summary' ) . '">';
		if ( '' !== $title ) {
			$lines[] = '<meta name="twitter:title" content="' . self::escape( $title ) . '">';
		}
		if ( '' !== $description ) {
			$lines[] = '<meta name="twitter:description" content="' . self::escape( $description ) . '">';
		}
		if ( ! empty( $descriptor['schema'] ) && is_array( $descriptor['schema'] ) ) {
			$graph = array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( array_filter( $descriptor['schema'] ) ),
			);
			$json  = json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE );
			if ( is_string( $json ) ) {
				$lines[] = '<script type="application/ld+json">' . $json . '</script>';
			}
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Normalise a language tag to core's BCP 47 presentation.
	 *
	 * Reimplemented from the translation protocol so this helper does not depend
	 * on that class. The primary subtag is lowercase, a four-letter alphabetic
	 * subtag is title case, a two-letter alphabetic subtag is uppercase, and
	 * everything else is lowercase.
	 *
	 * @param string $language Language tag.
	 * @return string
	 * @throws InvalidArgumentException When the tag is not BCP 47 shaped.
	 */
	private static function normalize_language( string $language ): string {
		if ( strlen( $language ) > 35 || 1 !== preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $language ) ) {
			throw new InvalidArgumentException( 'Invalid language tag.' );
		}
		$parts = explode( '-', $language );
		foreach ( $parts as $index => $part ) {
			if ( 0 === $index ) {
				$parts[ $index ] = strtolower( $part );
			} elseif ( 4 === strlen( $part ) && ctype_alpha( $part ) ) {
				$parts[ $index ] = ucfirst( strtolower( $part ) );
			} elseif ( 2 === strlen( $part ) && ctype_alpha( $part ) ) {
				$parts[ $index ] = strtoupper( $part );
			} else {
				$parts[ $index ] = strtolower( $part );
			}
		}
		return implode( '-', $parts );
	}

	/**
	 * Normalise a tag that may use an underscore separator, as WordPress does.
	 *
	 * `en_US` becomes `en-US` before the BCP 47 check, so Open Graph and gettext
	 * spellings are accepted. Invalid tags still throw.
	 *
	 * @param string $tag Language tag.
	 * @return string
	 * @throws InvalidArgumentException When the tag is not BCP 47 shaped.
	 */
	private static function normalised_tag( string $tag ): string {
		return self::normalize_language( str_replace( '_', '-', $tag ) );
	}

	/**
	 * The first segment of a normalised route path, or '' for an empty path.
	 *
	 * Route paths are slash-separated, so this is not a language subtag split:
	 * `pl/foo` yields `pl` and `pl-archive` yields `pl-archive`.
	 *
	 * @param string $path Normalised route path.
	 * @return string
	 */
	private static function first_path_segment( string $path ): string {
		$slash = strpos( $path, '/' );
		return false === $slash ? $path : substr( $path, 0, $slash );
	}

	/**
	 * The prefix languages in use, in their canonical order.
	 *
	 * @return list<string>
	 */
	private static function prefix_languages(): array {
		return null === self::$language_profile ? self::PREFIX_LANGUAGES : self::$language_profile['prefix_languages'];
	}

	/**
	 * The tagging table in use: the IARF table, with a declared profile's entries over it.
	 *
	 * @return array<string,array{hreflang:string,html_lang:string,og_locale:string|null,label:string}>
	 */
	private static function meta_table(): array {
		return null === self::$language_profile ? self::LANGUAGE_META : self::$language_profile['language_meta'];
	}

	/**
	 * Validate a declared language profile and fill it out from the IARF table.
	 *
	 * @param array<mixed> $profile Declared profile.
	 * @return array{prefix_languages:list<string>,language_meta:array<string,array{hreflang:string,html_lang:string,og_locale:string|null,label:string}>}
	 * @throws InvalidArgumentException When a field is unknown or malformed.
	 */
	private static function clean_profile( array $profile ): array {
		foreach ( array_keys( $profile ) as $key ) {
			if ( ! in_array( $key, array( 'prefix_languages', 'language_meta' ), true ) ) {
				throw new InvalidArgumentException( 'Unknown language profile field.' );
			}
		}
		$languages = $profile['prefix_languages'] ?? self::PREFIX_LANGUAGES;
		if ( ! is_array( $languages ) || ! array_is_list( $languages ) || array() === $languages ) {
			throw new InvalidArgumentException( 'Invalid prefix languages.' );
		}
		$clean_languages = array();
		foreach ( $languages as $language ) {
			if ( ! is_string( $language ) || 1 !== preg_match( '/^[a-z]{2,8}$/D', $language ) || in_array( $language, $clean_languages, true ) ) {
				throw new InvalidArgumentException( 'Invalid prefix language.' );
			}
			$clean_languages[] = $language;
		}
		$meta = self::LANGUAGE_META;
		if ( isset( $profile['language_meta'] ) ) {
			if ( ! is_array( $profile['language_meta'] ) ) {
				throw new InvalidArgumentException( 'Invalid language metadata.' );
			}
			foreach ( $profile['language_meta'] as $tag => $entry ) {
				if ( ! is_string( $tag ) || 1 !== preg_match( '/^[a-z]{2,8}$/D', $tag ) || ! is_array( $entry ) ) {
					throw new InvalidArgumentException( 'Invalid language metadata.' );
				}
				$keys = array_keys( $entry );
				sort( $keys );
				if ( array( 'hreflang', 'html_lang', 'label', 'og_locale' ) !== $keys
					|| ! is_string( $entry['hreflang'] ) || '' === $entry['hreflang']
					|| ! is_string( $entry['html_lang'] ) || '' === $entry['html_lang']
					|| ! is_string( $entry['label'] ) || '' === $entry['label']
					|| ( null !== $entry['og_locale'] && ! is_string( $entry['og_locale'] ) ) ) {
					throw new InvalidArgumentException( 'Invalid language metadata.' );
				}
				$meta[ $tag ] = array(
					'hreflang'  => $entry['hreflang'],
					'html_lang' => $entry['html_lang'],
					'og_locale' => $entry['og_locale'],
					'label'     => $entry['label'],
				);
			}
		}
		return array(
			'prefix_languages' => $clean_languages,
			'language_meta'    => $meta,
		);
	}

	/**
	 * The lowercased primary subtag of a language code.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private static function primary_language( string $language ): string {
		$parts = explode( '-', trim( $language ) );
		return strtolower( (string) $parts[0] );
	}

	/**
	 * Normalise a declared route path: no surrounding slashes or spaces, lowercase.
	 *
	 * @param string $path Declared path.
	 * @return string
	 */
	private static function normalise_route_path( string $path ): string {
		return trim( strtolower( $path ), " \t\n\r\0\x0B/" );
	}

	/**
	 * A positive page ID from an int or a digit string, or 0 for anything else.
	 *
	 * @param mixed $value Candidate page ID.
	 * @return int
	 */
	private static function positive_page_id( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}
		if ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
			return (int) $value;
		}
		return 0;
	}

	/**
	 * Add one owner unless the same owner is already listed, case-insensitively.
	 *
	 * @param list<string> $owners Owners collected so far, as first given.
	 * @param string       $owner  Owner to add.
	 * @return void
	 */
	private static function add_owner( array &$owners, string $owner ): void {
		if ( '' === $owner ) {
			return;
		}
		foreach ( $owners as $existing ) {
			if ( 0 === strcasecmp( $existing, $owner ) ) {
				return;
			}
		}
		$owners[] = $owner;
	}

	/**
	 * The first equivalent URL declared for a language, if any.
	 *
	 * A key may be a plain code or a tag with a region, so `pl_PL` matches `pl`.
	 *
	 * @param array<string|int,mixed> $equivalents Language => URL map.
	 * @param string                  $language    Prefix language.
	 * @return string|null
	 */
	private static function equivalent_url_for( array $equivalents, string $language ): ?string {
		foreach ( $equivalents as $code => $url ) {
			if ( ! is_string( $code ) || ! is_string( $url ) ) {
				continue;
			}
			if ( self::primary_language( str_replace( '_', '-', $code ) ) !== $language ) {
				continue;
			}
			$url = trim( $url );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return null;
	}

	/**
	 * The normalised origin of an absolute http(s) URL, or null.
	 *
	 * Rejects backslashes, whitespace, control characters and any userinfo, so a
	 * value that different URL parsers read differently never reaches a printer
	 * or an alternate. Default ports are normalised away before comparison, so
	 * `https://example.test:443/x` and `https://example.test/x` share an origin
	 * while another port, another scheme or another host does not.
	 *
	 * @param string $url URL.
	 * @return string|null `scheme://host[:port]`.
	 */
	private static function url_origin( string $url ): ?string {
		$url = trim( $url );
		if ( '' === $url || 1 === preg_match( '/[\\\\\s\x00-\x1F\x7F]/', $url ) ) {
			return null;
		}
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) ) {
			return null;
		}
		$scheme  = strtolower( (string) $parts['scheme'] );
		$default = array(
			'http'  => 80,
			'https' => 443,
		);
		if ( ! isset( $default[ $scheme ] ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$host = strtolower( (string) $parts['host'] );
		if ( '' === $host ) {
			return null;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		if ( $default[ $scheme ] === $port ) {
			$port = 0;
		}
		return $scheme . '://' . $host . ( $port > 0 ? ':' . $port : '' );
	}

	/**
	 * A trimmed string value, or '' for anything else.
	 *
	 * @param mixed $value Candidate value.
	 * @return string
	 */
	private static function string_value( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * A trimmed, once-decoded text value, or '' for anything else.
	 *
	 * Stored text can arrive HTML-encoded; decoding once here keeps the printer
	 * from escaping an entity a second time.
	 *
	 * @param mixed $value Candidate value.
	 * @return string
	 */
	private static function text_value( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		return trim( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Escape one plain value for an HTML attribute or element.
	 *
	 * @param string $value Plain value.
	 * @return string
	 */
	private static function escape( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}
