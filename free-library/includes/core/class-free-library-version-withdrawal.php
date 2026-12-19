<?php
/**
 * Reader withdrawal of individual file versions.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One owner for the per-version "withdrawn from readers" state.
 *
 * A withdrawn version stays `ready`: course history, exact reader links, TOC
 * bindings, annotations and delivery keep resolving it. It is only left out of
 * what the Library offers to readers (item and catalogue payloads, embeds,
 * reader version choices, resource-language discovery) and refused as a new
 * course link. The state is a marker in `source_metadata`, beside the other
 * per-version lifecycle markers (`file_trash_v1`, `pdf_replacement`,
 * `epub_replacement`), so no schema migration is needed and the full-form
 * save, which never rewrites an existing row's metadata, cannot drop it.
 *
 * Reader filters treat any present marker as withdrawn, so a damaged marker
 * hides the file rather than offering it, and reinstating removes any present
 * marker, so a damaged one never strands a file.
 *
 * @phpstan-type WithdrawalMarker array{schema_version:1,withdrawn_at:string,withdrawn_by:int<1,max>}
 */
final class Free_Library_Version_Withdrawal {

	const MARKER_KEY     = 'reader_withdrawal_v1';
	const SCHEMA_VERSION = 1;

	/**
	 * Whether a version row carries the withdrawal marker.
	 *
	 * @param mixed $version Version row as an array or object; other values are never withdrawn.
	 * @return bool
	 */
	public static function is_withdrawn( $version ): bool {
		if ( is_object( $version ) ) {
			$metadata = $version->source_metadata ?? null;
		} elseif ( is_array( $version ) ) {
			$metadata = $version['source_metadata'] ?? null;
		} else {
			return false;
		}
		return array_key_exists( self::MARKER_KEY, self::decode_metadata( $metadata ) );
	}

	/**
	 * Build a new marker.
	 *
	 * @param string $withdrawn_at UTC database timestamp.
	 * @param int    $actor_id     Positive actor ID.
	 * @return WithdrawalMarker
	 */
	public static function make_marker( string $withdrawn_at, int $actor_id ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'withdrawn_at'   => $withdrawn_at,
			'withdrawn_by'   => max( 1, $actor_id ),
		);
	}

	/**
	 * SQL predicate that is true for versions not withdrawn from readers.
	 *
	 * @param string $version_alias Internal SQL alias for the version row (identifier characters only).
	 * @return string
	 */
	public static function sql_offered_predicate( string $version_alias ): string {
		$alias = preg_replace( '/[^A-Za-z0-9_]/', '', $version_alias );
		$safe  = "IF(JSON_VALID({$alias}.source_metadata), {$alias}.source_metadata, '{}')";
		return "JSON_CONTAINS_PATH({$safe}, 'one', '$." . self::MARKER_KEY . "') = 0";
	}

	/**
	 * Decode stored metadata without throwing; invalid JSON is empty metadata.
	 *
	 * @param mixed $metadata Raw JSON string, decoded array or null.
	 * @return array<array-key,mixed>
	 */
	private static function decode_metadata( $metadata ): array {
		if ( is_array( $metadata ) ) {
			return $metadata;
		}
		if ( ! is_string( $metadata ) || '' === trim( $metadata ) ) {
			return array();
		}
		$decoded = json_decode( $metadata, true );
		return is_array( $decoded ) ? $decoded : array();
	}
}
