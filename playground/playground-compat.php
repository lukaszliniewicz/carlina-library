<?php
/**
 * Playground-only database compatibility for the Carlina Library demo.
 *
 * WordPress Playground runs WordPress on SQLite, while the plugin targets
 * MySQL 8.0+ or MariaDB 10.6+. This mu-plugin answers a small, closed set of
 * MySQL-only probes from SQLite's real state so the demo can be browsed and
 * read. It is installed only by playground/blueprint.json and is not part of
 * the plugin.
 *
 * @package Carlina_Library_Playground
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'plugins_loaded',
	static function (): void {
		global $wpdb;
		$database = $wpdb;
		if ( ! is_object( $database->dbh ) || ! method_exists( $database->dbh, 'inTransaction' ) ) {
			return;
		}

		add_filter(
			'query',
			static function ( $query ) use ( $database ) {
				static $session_owner = '';
				if ( ! is_string( $query ) ) {
					return $query;
				}
				$in_transaction = (bool) $database->dbh->inTransaction();

				// MySQL session state probes.
				if ( preg_match( '/^\s*SELECT\s+@@SESSION\.autocommit\s*$/i', $query ) ) {
					return $in_transaction ? 'SELECT 0 AS autocommit' : 'SELECT 1 AS autocommit';
				}
				if ( preg_match( '/^\s*SAVEPOINT\s+/i', $query ) ) {
					return $in_transaction ? $query : 'SELECT 1';
				}
				if ( preg_match( '/^\s*RELEASE\s+SAVEPOINT\s+/i', $query ) ) {
					return $in_transaction ? $query : 'SELECT * FROM carlina_missing_savepoint';
				}
				if ( preg_match( '/^\s*SHOW\s+ERRORS/i', $query ) ) {
					// The failed RELEASE above is read as MySQL error 1305.
					return 'SELECT 1305 AS Code';
				}
				// Advisory locks do not exist in SQLite; one request is one connection.
				if ( preg_match( '/^\s*SELECT\s+GET_LOCK\s*\(/i', $query ) || preg_match( '/^\s*SELECT\s+RELEASE_LOCK\s*\(/i', $query ) ) {
					return 'SELECT 1';
				}
				if ( preg_match( '/IS_USED_LOCK\s*\(/i', $query ) ) {
					$query = preg_replace( '/IS_USED_LOCK\s*\([^)]*\)/i', 'NULL', $query );
				}
				if ( preg_match( '/GET_LOCK\s*\(/i', $query ) ) {
					$query = preg_replace( '/GET_LOCK\s*\([^)]*\)/i', '1', $query );
				}
				if ( preg_match( '/RELEASE_LOCK\s*\(/i', $query ) ) {
					$query = preg_replace( '/RELEASE_LOCK\s*\([^)]*\)/i', '1', $query );
				}
				if ( preg_match( '/^\s*COMMIT\s+AND\s+NO\s+CHAIN\s+NO\s+RELEASE\s*$/i', $query ) ) {
					return 'COMMIT';
				}
				if ( preg_match( '/^\s*ROLLBACK\s+AND\s+NO\s+CHAIN\s+NO\s+RELEASE\s*$/i', $query ) ) {
					return 'ROLLBACK';
				}

				// One collection transaction fences itself with a connection-scoped
				// MySQL session variable. SQLite has one connection per request.
				if ( preg_match( "/^\\s*SET\\s+@free_library_collection_record_owner\\s*=\\s*'([^']*)'\\s*$/i", $query, $matches ) ) {
					$session_owner = $matches[1];
					return 'SELECT 1';
				}
				if ( false !== strpos( $query, '@free_library_collection_record_owner' ) || false !== strpos( $query, 'CONNECTION_ID()' ) ) {
					$query = str_replace( 'CONNECTION_ID()', '1', $query );
					$query = str_replace( '@free_library_collection_record_owner', "'" . $session_owner . "'", $query );
				}

				// SQLite has JSON1 but no JSON_CONTAINS_PATH(). The predicate only
				// asks whether one marker key is absent, which INSTR answers.
				$query = preg_replace(
					'/JSON_CONTAINS_PATH\(\s*IF\(JSON_VALID\((\w+)\.source_metadata\),\s*\1\.source_metadata,\s*\'\\{\}\'\),\s*\'one\',\s*\'\$\.([A-Za-z0-9_]+)\'\s*\)\s*=\s*0/i',
					'(INSTR(COALESCE($1.source_metadata, \'\'), \'"$2"\') = 0)',
					$query
				);
				// The same function over a plain expression: path existence is
				// a non-null JSON extract for the marker shapes used here.
				$query = preg_replace(
					'/JSON_CONTAINS_PATH\(\s*([^(),]+)\s*,\s*\'one\'\s*,\s*\'\$\.([A-Za-z0-9_]+)\'\s*\)/i',
					'(JSON_EXTRACT($1, \'$.$2\') IS NOT NULL)',
					$query
				);
				// SQLite's json_extract already returns unquoted scalars, and
				// JSON_LENGTH is only used on arrays here.
				$query = str_ireplace( 'JSON_UNQUOTE(', '(', $query );
				$query = str_ireplace( 'JSON_LENGTH(', 'JSON_ARRAY_LENGTH(', $query );

				return $query;
			}
		);
	}
);
