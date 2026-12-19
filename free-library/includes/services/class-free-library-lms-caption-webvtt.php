<?php
/**
 * Stateless canonical caption subtitle format and digest helpers.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure caption subtitle format and digest helpers.
 */
final class Free_Library_LMS_Caption_WebVTT {

	/**
	 * Prevent construction: every helper is stateless.
	 */
	private function __construct() {}

	/**
	 * Resolve the immutable physical-file digest, never a translation dependency.
	 * Modern snapshots carry it on the source; older snapshots can recover it
	 * from the exact Library version. Explicit mismatches still fail closed.
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param array<array-key,mixed> $version Version.
	 * @return string|WP_Error
	 */
	public static function content_hash( array $source, array $version ) {
		$declared = strtolower( trim( (string) ( $source['source_hash'] ?? '' ) ) );
		$stored   = strtolower( trim( (string) ( $version['source_hash'] ?? '' ) ) );
		if ( '' !== $declared && 1 !== preg_match( '/^[a-f0-9]{64}$/', $declared ) ) {
			return new WP_Error( 'library_projection_caption_digest_invalid', 'The staged subtitle source has an invalid content digest.', array( 'status' => 409 ) );
		}
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $stored ) ) {
			return new WP_Error( 'library_projection_caption_version_legacy', 'The subtitle version predates canonical digest storage.', array( 'status' => 409 ) );
		}
		if ( '' !== $declared && ! hash_equals( $declared, $stored ) ) {
			return new WP_Error( 'library_projection_caption_source_changed', 'The canonical subtitle changed after this revision was staged.', array( 'status' => 409 ) );
		}
		return '' !== $declared ? $declared : $stored;
	}

	/**
	 * Resolve an optional deferred subtitle choice digest without a translation
	 * source, never a translation dependency. Mirrors content_hash().
	 *
	 * @param array<array-key,mixed> $source Source.
	 * @param mixed                  $version Version.
	 * @return string|WP_Error
	 */
	public static function choice_digest( array $source, $version ) {
		$declared   = strtolower( trim( (string) ( $source['source_hash'] ?? '' ) ) );
		$stored     = is_array( $version ) ? strtolower( trim( (string) ( $version['source_hash'] ?? '' ) ) ) : '';
		$has_stored = 1 === preg_match( '/^[a-f0-9]{64}$/', $stored );
		if ( '' !== $declared ) {
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $declared ) ) {
				return new WP_Error( 'library_projection_caption_digest_invalid', 'The staged subtitle source has an invalid content digest.', array( 'status' => 409 ) );
			}
			if ( $has_stored && ! hash_equals( $declared, $stored ) ) {
				return new WP_Error( 'library_projection_caption_source_changed', 'The canonical subtitle changed after this revision was staged.', array( 'status' => 409 ) );
			}
			return $declared;
		}
		if ( $has_stored ) {
			return $stored;
		}
		return new WP_Error( 'library_projection_deferred_delivery_unavailable', 'A deferred subtitle has no verifiable content digest.', array( 'status' => 409 ) );
	}

	/**
	 * Parse only canonical WebVTT; preserve bytes and reject malformed cues.
	 *
	 * @param string $bytes Canonical source after digest verification.
	 * @return int|WP_Error Maximum cue end in milliseconds.
	 */
	public static function max_cue_end_ms( string $bytes ) {
		$invalid = new WP_Error( 'caption_timeline_evidence_invalid', 'The canonical caption timing could not be verified; supply valid WebVTT before retrying.', array( 'status' => 409 ) );
		// The delivery gates strip a UTF-8 BOM before their WEBVTT check; keep
		// the timing parser on the same bytes.
		if ( str_starts_with( $bytes, "\xEF\xBB\xBF" ) ) {
			$bytes = substr( $bytes, 3 );
		}
		if ( 0 !== strpos( $bytes, 'WEBVTT' ) || false !== strpos( $bytes, "\0" ) || ! preg_match( '//u', $bytes ) ) {
			return $invalid;
		}
		$timestamp      = '(?:(\d{2}):)?([0-5]\d):([0-5]\d)\.(\d{3})';
		$maximum        = 0;
		$previous_start = -1;
		$blocks = preg_split( '/\n{2,}/', trim( str_replace( "\r\n", "\n", $bytes ) ) );
		if ( ! is_array( $blocks ) ) {
			return $invalid;
		}
		foreach ( $blocks as $block ) {
			$lines = explode( "\n", trim( $block ) );
			if ( preg_match( '/^(WEBVTT|NOTE|STYLE|REGION)(?:\s|$)/', $lines[0] ) ) {
				continue;
			}
			$index = false !== strpos( $lines[0], '-->' ) ? 0 : 1;
			if ( ! isset( $lines[ $index + 1 ] ) || ! preg_match( '/^' . $timestamp . '\s+-->\s+' . $timestamp . '(?:\s+.*)?$/', $lines[ $index ] ?? '', $matches ) ) {
				return $invalid;
			}
			$start = ( (int) $matches[1] * 3600 + (int) $matches[2] * 60 + (int) $matches[3] ) * 1000 + (int) $matches[4];
			$end   = ( (int) $matches[5] * 3600 + (int) $matches[6] * 60 + (int) $matches[7] ) * 1000 + (int) $matches[8];
			if ( $start < $previous_start || $start >= $end ) {
				return $invalid;
			}
			foreach ( $lines as $line_index => $line ) {
				if ( $line_index !== $index && false !== strpos( $line, '-->' ) ) {
					return $invalid;
				}
			}
			$previous_start = $start;
			$maximum        = max( $maximum, $end );
		}
		return $maximum > 0 ? $maximum : $invalid;
	}
}
