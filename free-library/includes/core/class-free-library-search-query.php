<?php
/**
 * Parse the opt-in Free Library catalogue term query.
 *
 * This parser is deliberately independent of the optional host search
 * adapter so standalone Library installations can use the same REST search
 * syntax.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Parse bounded keywords, phrases and exclusions without provider dependencies. */
final class Free_Library_Search_Query {
	/**
	 * Parse a bounded query into the structured predicates used by catalogue reads.
	 *
	 * @param mixed $raw Raw search input.
	 * @return array{search_terms:list<string>,search_exact:list<string>,search_exclude:list<string>,search_rank_term:string}|WP_Error
	 */
	public static function parse( $raw ) {
		if ( null === $raw ) {
			$raw = '';
		}
		if ( ! is_string( $raw ) ) {
			return self::invalid_query( __( 'Search input must be text.', 'free-library' ) );
		}
		if ( ! self::valid_utf8( $raw ) ) {
			return self::invalid_query( __( 'Search input must be text.', 'free-library' ) );
		}
		// A longer text is a pasted one. It is read as far as whole words go.
		if ( 1 !== preg_match( '/\A.{0,200}(?=\s|\z)/us', $raw, $read ) ) {
			return self::invalid_query( __( 'Each search fragment must be no longer than 64 characters.', 'free-library' ) );
		}
		$raw = $read[0];

		$terms          = array();
		$phrases        = array();
		$excluded       = array();
		$positive_order = array();
		$dash           = false;
		$positive_seen  = array();
		$excluded_seen  = array();
		$length         = strlen( $raw );
		$offset         = 0;

		while ( $offset < $length ) {
			while ( $offset < $length && self::is_whitespace_at( $raw, $offset ) ) {
				$offset += self::character_bytes_at( $raw, $offset );
			}
			if ( $offset >= $length ) {
				break;
			}

			$is_excluded = '-' === $raw[ $offset ];
			if ( $is_excluded ) {
				++$offset;
				if ( $offset >= $length || self::is_whitespace_at( $raw, $offset ) ) {
					$dash = array() !== $positive_order; // A dash between words: part of a title, nothing to search for.
					continue;
				}
			}

			$is_phrase = '"' === $raw[ $offset ];
			$fragment  = '';
			if ( $is_phrase ) {
				++$offset;
				$start  = $offset;
				$closed = false;
				while ( $offset < $length ) {
					$character = $raw[ $offset ];
					if ( '\\' === $character && $offset + 1 < $length && in_array( $raw[ $offset + 1 ], array( '"', '\\' ), true ) ) {
						$fragment .= $raw[ $offset + 1 ];
						$offset   += 2;
						continue;
					}
					if ( '"' === $character ) {
						++$offset;
						$closed = true;
						break;
					}
					$fragment .= $character;
					++$offset;
				}
				if ( $closed ) {
					// What follows at once, such as a comma or a colon, belongs to the sentence.
					preg_match( '/\G[^\p{L}\p{N}\s"]*/u', $raw, $marks, 0, $offset );
					$offset += strlen( $marks[0] ?? '' );
				} else {
					// Nothing closes the phrase, so these are words.
					$is_phrase = false;
					$fragment  = '';
					$offset    = $start;
					while ( $offset < $length && self::is_whitespace_at( $raw, $offset ) ) {
						$offset += self::character_bytes_at( $raw, $offset );
					}
					if ( $offset >= $length ) {
						break;
					}
				}
			}
			if ( ! $is_phrase ) {
				while ( $offset < $length && ! self::is_whitespace_at( $raw, $offset ) ) {
					$fragment .= $raw[ $offset ];
					++$offset;
				}
			}

			$fragment = self::normalize_fragment( $fragment, $is_phrase );
			if ( '' === $fragment ) {
				return self::invalid_query( __( 'Search terms must contain searchable text.', 'free-library' ) );
			}
			if ( self::length( $fragment ) > 64 ) {
				return self::invalid_query( __( 'Each search fragment must be no longer than 64 characters.', 'free-library' ) );
			}

			$key = self::dedupe_key( $fragment );
			if ( $is_excluded ) {
				if ( ! isset( $excluded_seen[ $key ] ) ) {
					$excluded_seen[ $key ] = true;
					$excluded[]            = $fragment;
				}
				continue;
			}

			if ( isset( $positive_seen[ $key ] ) ) {
				if ( $is_phrase && ! $positive_seen[ $key ]['phrase'] ) {
					unset( $terms[ $positive_seen[ $key ]['index'] ] );
					$positive_seen[ $key ] = array(
						'phrase' => true,
						'index'  => count( $phrases ),
					);
					$phrases[]             = $fragment;
				}
				continue;
			}

			$positive_order[] = $dash ? '- ' . $fragment : $fragment;
			$dash             = false;
			// A pasted title may have more words than one search asks for. The first ten find it.
			if ( count( $terms ) + count( $phrases ) >= 10 ) {
				continue;
			}
			if ( $is_phrase ) {
				$positive_seen[ $key ] = array(
					'phrase' => true,
					'index'  => count( $phrases ),
				);
				$phrases[]             = $fragment;
			} else {
				$terms[]               = $fragment;
				$positive_seen[ $key ] = array(
					'phrase' => false,
					'index'  => array_key_last( $terms ),
				);
			}
		}

		$terms = array_values( $terms );
		if ( count( $excluded ) > 5 ) {
			return self::invalid_query( __( 'Search queries may contain no more than 5 excluded fragments.', 'free-library' ) );
		}
		if ( empty( $terms ) && empty( $phrases ) && ! empty( $excluded ) ) {
			return self::invalid_query( __( 'Add a positive term or phrase when using exclusions.', 'free-library' ) );
		}

		return array(
			'search_terms'     => $terms,
			'search_exact'     => $phrases,
			'search_exclude'   => $excluded,
			'search_rank_term' => implode( ' ', $positive_order ),
		);
	}

	/**
	 * Return a finite validation failure.
	 *
	 * @param string $message Existing validation message.
	 * @return WP_Error
	 */
	private static function invalid_query( $message ) {
		return new WP_Error( 'search_invalid_query', $message, array( 'status' => 400 ) );
	}

	/**
	 * Sanitize a fragment and normalize whitespace inside a phrase.
	 *
	 * @param string $fragment Parsed text.
	 * @param bool   $is_phrase Whether the fragment was quoted.
	 * @return string
	 */
	private static function normalize_fragment( $fragment, $is_phrase ) {
		$fragment = sanitize_text_field( $fragment );
		if ( $is_phrase ) {
			$fragment = preg_replace( '/\s+/u', ' ', trim( $fragment ) );
		}
		return is_string( $fragment ) ? trim( $fragment ) : '';
	}

	/**
	 * Fold text only for duplicate comparison.
	 *
	 * @param string $fragment Sanitized text.
	 * @return string
	 */
	private static function dedupe_key( $fragment ) {
		return function_exists( 'mb_strtolower' )
			? mb_strtolower( $fragment, 'UTF-8' )
			: strtolower( $fragment );
	}

	/**
	 * Count characters with the existing byte fallback.
	 *
	 * @param string $value Text to measure.
	 * @return int
	 */
	private static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/**
	 * Check encoding before traversing character boundaries.
	 *
	 * @param string $value Raw text.
	 * @return bool
	 */
	private static function valid_utf8( $value ) {
		return 1 === preg_match( '//u', $value );
	}

	/**
	 * Inspect whitespace at the current valid byte offset.
	 *
	 * @param string $value UTF-8 text.
	 * @param int    $offset Current byte offset.
	 * @return bool
	 */
	private static function is_whitespace_at( $value, $offset ) {
		return 1 === preg_match( '/\G\s/u', $value, $matches, 0, $offset );
	}

	/**
	 * Determine the next valid UTF-8 character's byte width.
	 *
	 * @param string $value Valid UTF-8 text.
	 * @param int    $offset Current byte offset.
	 * @return int
	 */
	private static function character_bytes_at( $value, $offset ) {
		$byte = ord( $value[ $offset ] );
		if ( $byte < 0x80 ) {
			return 1;
		}
		if ( $byte < 0xE0 ) {
			return 2;
		}
		if ( $byte < 0xF0 ) {
			return 3;
		}
		return 4;
	}
}
