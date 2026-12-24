<?php
/**
 * Canonical identifier matching for the synthetic item-read database doubles.
 *
 * @package FreeLibrary\Tests
 */

/**
 * Match quoted canonical table names without changing SQL string literals.
 *
 * Unknown identifiers remain quoted, so a double still rejects an unexpected
 * table. Actual wpdb preparation and execution have separate native coverage.
 *
 * @param string $query Observed SQL.
 * @return string SQL with only the fixture's canonical table names unquoted.
 * @throws RuntimeException If the fixed normalization pattern is invalid.
 */
function free_library_test_sql_unquote_identifiers( string $query ): string {
	$pattern = <<<'SQL'
/'(?:[^'\\]|\\.)*'|(?<!`)`(wp_free_library_(?:collection_relationships|collections|items|shared_access|item_versions|item_localizations|terms|term_relationships|item_author_relationships|authors|item_relations|source_links))`(?!`)/
SQL;
	$result  = preg_replace_callback(
		$pattern,
		static function ( array $matches ): string {
			return $matches[1] ?? $matches[0];
		},
		$query
	);
	if ( null === $result ) {
		throw new RuntimeException( 'The fixed fixture SQL identifier pattern is invalid.' );
	}
	return $result;
}
