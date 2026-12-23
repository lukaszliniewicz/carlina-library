<?php
/**
 * Configuration of a source that is an imported catalogue file.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Configuration_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-source-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_File', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-file.php';
}

/**
 * Accepts exactly `{file, name, size_bytes, sha256, format, encoding, layout, records, left_out}`:
 * everything known about the import. `file` is the name under which the file
 * waits in the protected media root; `name` is only shown. `layout` is null for
 * a format whose records name their fields themselves.
 */
final class Free_Library_Catalogue_Configuration_Handler implements Free_Library_Source_Configuration_Handler {
	const SOURCE_TYPE    = 'catalogue_file';
	const SCHEMA_VERSION = 1;
	/** Longest name kept, in characters. */
	const MAX_NAME = 200;

	/** The source type. */
	public function source_type(): string {
		return self::SOURCE_TYPE;
	}

	/** The configuration schema version. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Check a configuration and write it as canonical JSON.
	 *
	 * @param array<string,mixed> $candidate Candidate configuration.
	 * @return array<string,mixed>
	 */
	public function normalize( array $candidate ): array {
		$encoded = self::valid( $candidate ) ? Free_Library_Source_Canonical_JSON::encode( $candidate ) : array();
		return 'accepted' === ( $encoded['state'] ?? null ) && isset( $encoded['payload'] ) ? array(
			'state'   => 'accepted',
			'reason'  => 'accepted',
			'payload' => $encoded['payload'],
		) : array(
			'state'  => 'rejected',
			'reason' => 'invalid_configuration',
		);
	}

	/**
	 * Whether a decoded configuration is one of this type.
	 *
	 * @param array<array-key,mixed> $candidate Configuration.
	 */
	public static function valid( array $candidate ): bool {
		if ( ! self::keys( $candidate, array( 'encoding', 'file', 'format', 'layout', 'left_out', 'name', 'records', 'sha256', 'size_bytes' ) ) ) {
			return false;
		}
		$layout = $candidate['layout'];
		return is_string( $candidate['file'] ) && 1 === preg_match( '/^[0-9a-f]{32}$/D', $candidate['file'] )
			&& is_string( $candidate['name'] ) && '' !== $candidate['name'] && mb_strlen( $candidate['name'], 'UTF-8' ) <= self::MAX_NAME
			&& is_int( $candidate['size_bytes'] ) && $candidate['size_bytes'] > 0 && $candidate['size_bytes'] <= Free_Library_Catalogue_File::MAX_BYTES
			&& is_string( $candidate['sha256'] ) && 1 === preg_match( '/^[0-9a-f]{64}$/D', $candidate['sha256'] )
			&& in_array( $candidate['format'], Free_Library_Catalogue_File::FORMATS, true )
			&& in_array( $candidate['encoding'], Free_Library_Catalogue_File::ENCODINGS, true )
			&& is_int( $candidate['records'] ) && $candidate['records'] > 0 && $candidate['records'] <= Free_Library_Catalogue_File::MAX_WORKS
			&& is_int( $candidate['left_out'] ) && $candidate['left_out'] >= 0
			&& ( 'csv' === $candidate['format'] ? self::valid_layout( $layout ) : null === $layout );
	}

	/**
	 * Whether a value is the layout of a CSV file.
	 *
	 * @param mixed $layout Candidate.
	 */
	private static function valid_layout( $layout ): bool {
		return is_array( $layout ) && self::keys( $layout, array( 'delimiter', 'fields', 'has_heading' ) )
			&& in_array( $layout['delimiter'], Free_Library_Catalogue_CSV_Reader::DELIMITERS, true )
			&& is_bool( $layout['has_heading'] )
			&& Free_Library_Catalogue_File::valid_fields( $layout['fields'] );
	}

	/**
	 * Whether an array has exactly some keys.
	 *
	 * @param array<array-key,mixed> $value Array.
	 * @param list<string>           $keys  Keys in order.
	 */
	private static function keys( array $value, array $keys ): bool {
		$found = array_keys( $value );
		sort( $found, SORT_STRING );
		return $found === $keys;
	}
}
