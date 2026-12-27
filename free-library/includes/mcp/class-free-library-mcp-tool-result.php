<?php
/**
 * Native REST normalization and passive MCP tool-result encoding.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Encode tool outcomes without retaining invocation state. */
final class Free_Library_MCP_Tool_Result {

	/** Longest string kept verbatim by the compact write receipt. */
	const COMPACT_TEXT_BYTES = 200;

	/** Most entries kept per array by the compact write receipt. */
	const COMPACT_ENTRIES = 8;

	/** Deepest structure kept by the compact write receipt. */
	const COMPACT_DEPTH = 3;

	/**
	 * Normalize native errors through WordPress Core without changing response objects.
	 *
	 * @param WP_REST_Response|WP_Error $response Native dispatch outcome.
	 * @return WP_REST_Response Core error response or the existing response.
	 */
	public static function normalize_native_response( WP_REST_Response|WP_Error $response ): WP_REST_Response {
		return $response instanceof WP_Error ? rest_convert_error_to_response( $response ) : $response;
	}

	/**
	 * Filters REST headers to the MCP response allowlist.
	 *
	 * @param mixed $headers REST response headers.
	 * @return array<array-key,mixed>
	 */
	public static function safe_response_headers( $headers ): array {
		$allowed = array( 'x-wp-total', 'x-wp-totalpages', 'link', 'allow' );
		$safe    = array();
		foreach ( (array) $headers as $name => $value ) {
			if ( in_array( strtolower( $name ), $allowed, true ) ) {
				$safe[ $name ] = $value;
			}
		}
		return $safe;
	}

	/**
	 * Builds the structured MCP tool result.
	 *
	 * A successful mutation never becomes an error merely because its receipt
	 * is larger than the response cap: it is compacted instead, so a client
	 * cannot mistake committed work for a failed call and repeat it. Reads keep
	 * the actionable 413 refusal.
	 *
	 * @param mixed $status REST status code.
	 * @param mixed $data Request data value.
	 * @param mixed $meta Tool result metadata.
	 * @param mixed $is_error Whether the result represents an error.
	 * @param bool  $oauth_active Whether OAuth projection applies to this result.
	 * @param bool  $allow_sharing_credentials Whether the admitted invocation permits sharing credentials.
	 * @param bool  $mutation Whether the native operation can change state.
	 * @return array<array-key,mixed>
	 */
	public static function encode( $status, $data, $meta = array(), $is_error = false, bool $oauth_active = false, bool $allow_sharing_credentials = false, bool $mutation = false ): array {
		if ( $oauth_active ) {
			$data = Free_Library_MCP_OAuth_Projection::project( $data, $allow_sharing_credentials );
			$meta = Free_Library_MCP_OAuth_Projection::project( $meta, $allow_sharing_credentials );
		}
		$structured         = array(
			'status' => (int) $status,
			'data'   => $data,
			'meta'   => (object) $meta,
		);
		$json               = wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$max_response_bytes = (int) apply_filters( 'free_library_mcp_max_response_bytes', 524288 );
		$result             = self::structured_result( $structured, $json, (bool) $is_error );

		if ( false === $json || self::encoded_result_size( $result ) > $max_response_bytes ) {
			if ( $mutation && ! $is_error && (int) $status >= 200 && (int) $status < 300 ) {
				return self::compact_success_result( (int) $status, $data, $meta, $max_response_bytes );
			}
			$structured = array(
				'status' => 413,
				'data'   => array(
					'code'    => 'free_library_mcp_response_too_large',
					'message' => 'The result is too large for one MCP response. Narrow the filters, request a smaller page, or use response.mode=compact.',
				),
				'meta'   => (object) array(),
			);
			$json       = wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			$result     = self::structured_result( $structured, $json, true );
		}

		return $result;
	}

	/**
	 * Assemble one structured CallToolResult with its text mirror.
	 *
	 * @param array<array-key,mixed> $structured Status, data and meta envelope.
	 * @param string|false          $json       Encoded envelope.
	 * @param bool                  $is_error   Whether the result represents an error.
	 * @return array<array-key,mixed>
	 */
	private static function structured_result( array $structured, $json, bool $is_error ): array {
		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => false === $json ? '' : $json,
				),
			),
			'structuredContent' => $structured,
			'isError'           => $is_error,
		);
	}

	/**
	 * Return the smallest useful success receipt for an oversized mutation.
	 *
	 * The exact status and any short identity fields survive, long text and
	 * deep collections are bounded, and the marker says the receipt was
	 * reduced. The result is never an error.
	 *
	 * @param int                   $status             Successful REST status.
	 * @param mixed                 $data               Native response body.
	 * @param mixed                 $meta               Tool result metadata.
	 * @param int                   $max_response_bytes Current response cap.
	 * @return array<array-key,mixed>
	 */
	private static function compact_success_result( int $status, $data, $meta, int $max_response_bytes ): array {
		$meta_values               = is_array( $meta ) ? $meta : (array) $meta;
		$meta_values['result_truncated'] = true;
		$structured                = array(
			'status' => $status,
			'data'   => self::compact_value( $data ),
			'meta'   => (object) $meta_values,
		);
		$json                      = wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$result                    = self::structured_result( $structured, $json, false );
		if ( false !== $json && self::encoded_result_size( $result ) <= $max_response_bytes ) {
			return $result;
		}

		$structured = array(
			'status' => $status,
			'data'   => array(
				'code'    => 'free_library_mcp_result_compacted',
				'message' => 'The operation succeeded; its result was too large for one MCP response and was summarised.',
			),
			'meta'   => (object) array( 'result_truncated' => true ),
		);
		$json       = wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$result     = self::structured_result( $structured, $json, false );
		if ( false !== $json && self::encoded_result_size( $result ) <= $max_response_bytes ) {
			return $result;
		}

		// A success marker outranks an impractically small operator cap.
		$structured = array(
			'status' => $status,
			'data'   => null,
			'meta'   => (object) array( 'result_truncated' => true ),
		);
		return self::structured_result( $structured, wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), false );
	}

	/**
	 * Bound one value for the compact write receipt.
	 *
	 * @param mixed $value Native value.
	 * @param int   $depth Current depth.
	 * @return mixed Bounded value.
	 */
	private static function compact_value( $value, int $depth = 0 ) {
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return strlen( $value ) <= self::COMPACT_TEXT_BYTES ? $value : self::truncate_text( $value );
		}
		if ( $depth >= self::COMPACT_DEPTH || ! is_array( $value ) ) {
			return is_array( $value ) && array() === $value ? array() : '[truncated]';
		}
		$bounded = array();
		$kept    = 0;
		foreach ( $value as $key => $child ) {
			if ( $kept >= self::COMPACT_ENTRIES ) {
				break;
			}
			$bounded[ $key ] = self::compact_value( $child, $depth + 1 );
			++$kept;
		}
		return $bounded;
	}

	/**
	 * Cut one string to the receipt bound without splitting a UTF-8 character.
	 *
	 * @param string $value Long text.
	 * @return string Bounded valid text.
	 */
	private static function truncate_text( string $value ): string {
		$cut = substr( $value, 0, self::COMPACT_TEXT_BYTES );
		while ( '' !== $cut && 1 !== preg_match( '//u', $cut ) ) {
			$cut = substr( $cut, 0, -1 );
		}
		return $cut . '…';
	}

	/**
	 * Measure the complete serialized tool result, including both result channels.
	 *
	 * @param array<array-key,mixed> $result Candidate CallToolResult.
	 * @return int Serialized wire size in bytes, or PHP_INT_MAX when encoding fails.
	 */
	private static function encoded_result_size( array $result ): int {
		$encoded = wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $encoded ? PHP_INT_MAX : strlen( $encoded );
	}

	/**
	 * Build a data-only MCP tool result: one text part with the JSON value.
	 *
	 * No status/data/meta envelope and no structuredContent are emitted. The
	 * same response size cap applies; an oversized successful mutation is
	 * compacted rather than turned into an error, while an oversized read
	 * becomes a bounded error object in the same text part.
	 *
	 * @param mixed $status REST status code.
	 * @param mixed $data Reply data value.
	 * @param mixed $is_error Whether the result represents an error.
	 * @param bool  $oauth_active Whether OAuth projection applies to this result.
	 * @param bool  $allow_sharing_credentials Whether the admitted invocation permits sharing credentials.
	 * @param bool  $mutation Whether the native operation can change state.
	 * @return array<array-key,mixed>
	 */
	public static function encode_data_only( $status, $data, $is_error = false, bool $oauth_active = false, bool $allow_sharing_credentials = false, bool $mutation = false ): array {
		if ( $oauth_active ) {
			$data = Free_Library_MCP_OAuth_Projection::project( $data, $allow_sharing_credentials );
		}
		$json               = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$max_response_bytes = (int) apply_filters( 'free_library_mcp_max_response_bytes', 524288 );
		$result             = self::data_only_encoded_result( $json, (bool) $is_error );

		if ( false === $json || self::encoded_result_size( $result ) > $max_response_bytes ) {
			if ( $mutation && ! $is_error && (int) $status >= 200 && (int) $status < 300 ) {
				$compact = self::compact_value( $data );
				$compact = is_array( $compact )
					? array_merge( $compact, array( 'truncated' => true ) )
					: array( 'truncated' => true, 'result' => $compact );
				$json    = wp_json_encode( $compact, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				$result  = self::data_only_encoded_result( $json, false );
				if ( false !== $json && self::encoded_result_size( $result ) <= $max_response_bytes ) {
					return $result;
				}
				return self::data_only_encoded_result(
					wp_json_encode( array( 'truncated' => true, 'status' => (int) $status ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					false
				);
			}
			$result = self::data_only_encoded_result( self::too_large(), true );
		}

		return $result;
	}

	/**
	 * A result that is not text, unless it is larger than an answer may be.
	 *
	 * @param array<array-key,mixed> $result Candidate CallToolResult.
	 * @return array<array-key,mixed> The same, or a bounded error object.
	 */
	public static function bounded( array $result ): array {
		return self::encoded_result_size( $result ) <= (int) apply_filters( 'free_library_mcp_max_response_bytes', 524288 ) ? $result : self::data_only_encoded_result( self::too_large(), true );
	}

	/**
	 * What a data-only answer says that would have been too large.
	 *
	 * @return string|false
	 */
	private static function too_large() {
		return wp_json_encode(
			array(
				'error'   => 'free_library_mcp_response_too_large',
				'message' => 'The result is too large for one MCP response. Request a smaller page or batch.',
				'status'  => 413,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * Assemble the one-text-part data-only result.
	 *
	 * @param string|false $json     Encoded value.
	 * @param bool         $is_error Whether the part represents an error.
	 * @return array<array-key,mixed>
	 */
	private static function data_only_encoded_result( $json, bool $is_error ): array {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => false === $json ? '' : $json,
				),
			),
			'isError' => $is_error,
		);
	}
}
