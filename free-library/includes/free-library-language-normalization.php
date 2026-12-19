<?php
/**
 * Language normalization helpers.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Normalize a language to a well-formed BCP 47 tag without throwing away a
 * script or region subtag. Legacy two-letter/name values are kept compatible.
 *
 * @param mixed $input    User/provider supplied language value.
 * @param mixed $fallback Value returned for an empty or invalid language.
 * @return string A normalized language tag or the supplied fallback.
 */
function free_library_normalize_language_code( $input, $fallback = 'en' ) {
	$fallback = is_string( $fallback ) && '' !== $fallback ? $fallback : 'und';
	if ( ! is_scalar( $input ) || '' === trim( (string) $input ) ) {
		return $fallback;
	}

	$raw     = trim( str_replace( '_', '-', (string) $input ) );
	$lookup  = strtolower( $raw );
	$aliases = array(
		'english'    => 'en',
		'en'         => 'en',
		'polish'     => 'pl',
		'pl'         => 'pl',
		'german'     => 'de',
		'ge'         => 'de',
		'de'         => 'de',
		'dutch'      => 'nl',
		'du'         => 'nl',
		'nl'         => 'nl',
		'hungarian'  => 'hu',
		'hu'         => 'hu',
		'spanish'    => 'es',
		'french'     => 'fr',
		'italian'    => 'it',
		'portuguese' => 'pt',
		'russian'    => 'ru',
		'ukrainian'  => 'uk',
		'chinese'    => 'zh',
		'japanese'   => 'ja',
		'korean'     => 'ko',
		'arabic'     => 'ar',
		'turkish'    => 'tr',
		'undefined'  => 'und',
		'unknown'    => 'und',
		'und'        => 'und',
		'hindi'      => 'hi',
		'bengali'    => 'bn',
		'swedish'    => 'sv',
		'norwegian'  => 'no',
		'danish'     => 'da',
		'finnish'    => 'fi',
		'greek'      => 'el',
		'hebrew'     => 'he',
		'thai'       => 'th',
		'vietnamese' => 'vi',
	);
	if ( isset( $aliases[ $lookup ] ) ) {
		return $aliases[ $lookup ];
	}

	// RFC 5646/BCP 47 permits considerably more than language-region. This
	// conservative shape accepts the common language/script/region/variant
	// forms while rejecting values that are actually labels or filenames.
	if ( ! preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $raw ) ) {
		return $fallback;
	}

	$parts      = explode( '-', $raw );
	$parts[0]   = strtolower( $parts[0] );
	$part_count = count( $parts );
	for ( $i = 1; $i < $part_count; $i++ ) {
		if ( 4 === strlen( $parts[ $i ] ) && ctype_alpha( $parts[ $i ] ) ) {
			$parts[ $i ] = ucfirst( strtolower( $parts[ $i ] ) );
		} elseif ( ( 2 === strlen( $parts[ $i ] ) && ctype_alpha( $parts[ $i ] ) ) || ( 3 === strlen( $parts[ $i ] ) && ctype_digit( $parts[ $i ] ) ) ) {
			$parts[ $i ] = strtoupper( $parts[ $i ] );
		} else {
			$parts[ $i ] = strtolower( $parts[ $i ] );
		}
	}

	$normalized = implode( '-', $parts );
	return strlen( $normalized ) <= 35 ? $normalized : $fallback;
}

/**
 * Normalize one content language tag against the known catalogue codes.
 *
 * Matching mirrors the browser catalogue: an exact case-insensitive match
 * wins, otherwise the primary language subtag wins, otherwise the raw input
 * is returned unchanged so callers can detect the miss.
 *
 * @param mixed $raw         Candidate language tag.
 * @param mixed $known_codes Known catalogue language codes.
 * @return string The matching known code or the normalized raw input.
 */
function free_library_normalize_content_language( $raw, $known_codes ) {
	$raw = is_string( $raw ) ? trim( str_replace( '_', '-', $raw ) ) : '';
	if ( '' === $raw || ! is_array( $known_codes ) || ! $known_codes ) {
		return $raw;
	}
	foreach ( $known_codes as $code ) {
		if ( is_string( $code ) && '' !== $code && 0 === strcasecmp( $code, $raw ) ) {
			return $code;
		}
	}
	/**
	 * The strtok() result is false for delimiter-only input; the existing cast yields ''.
	 *
	 * @var lowercase-string $base
	 */
	$base = strtolower( (string) strtok( $raw, '-' ) );
	if ( '' !== $base ) {
		foreach ( $known_codes as $code ) {
			if ( is_string( $code ) && strtolower( $code ) === $base ) {
				return $code;
			}
		}
	}
	return $raw;
}

/**
 * Resolve the catalogue seed language from the request's Accept-Language.
 *
 * Zero-quality ranges are dropped and the remaining ranges are considered by
 * descending quality, in header order for equal values.
 *
 * Returns '' when localization is disabled or when no accepted tag matches a
 * known catalogue code. Callers skip seeding in that case rather than
 * emitting a payload the client would immediately discard.
 *
 * @param mixed $known_codes Known catalogue language codes.
 * @return string The first matching accepted language, or an empty string.
 */
function free_library_resolve_catalogue_seed_language( $known_codes ) {
	if ( ! free_library_localization_feature_enabled() ) {
		return '';
	}
	$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
	if ( '' === trim( $header ) ) {
		return '';
	}
	$candidates = array();
	foreach ( explode( ',', $header ) as $range ) {
		$pieces = explode( ';', (string) $range );
		$tag    = trim( $pieces[0] );
		if ( '' === $tag || '*' === $tag ) {
			continue;
		}
		$quality = 1.0;
		foreach ( array_slice( $pieces, 1 ) as $parameter ) {
			if ( 1 === preg_match( '/^\s*q\s*=\s*([0-9.]+)\s*$/i', $parameter, $quality_match ) ) {
				$quality = (float) $quality_match[1];
			}
		}
		$quality = max( 0.0, min( 1.0, $quality ) );
		if ( $quality <= 0.0 ) {
			continue;
		}
		$tag = free_library_normalize_language_code( $tag, 'und' );
		if ( 'und' === $tag ) {
			continue;
		}
		$candidates[] = array(
			'tag'      => $tag,
			'quality'  => $quality,
			'position' => count( $candidates ),
		);
	}
	// Descending quality, keeping the header order for equal values.
	usort(
		$candidates,
		static function ( $left, $right ) {
			if ( $left['quality'] === $right['quality'] ) {
				return $left['position'] <=> $right['position'];
			}
			return $left['quality'] < $right['quality'] ? 1 : -1;
		}
	);
	foreach ( $candidates as $candidate ) {
		$tag   = $candidate['tag'];
		$match = free_library_normalize_content_language( $tag, $known_codes );
		if ( '' !== $match && $match !== $tag ) {
			return $match;
		}
		if ( is_array( $known_codes ) && in_array( $match, $known_codes, true ) ) {
			return $match;
		}
	}
	return '';
}
