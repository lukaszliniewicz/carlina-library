<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Fresh activation runs Free_Library_Database::create_tables() before the
 * migration runner. The canonical builder must therefore own every table,
 * column and index the legacy builder can supply, so it cannot rely on a
 * second DDL pass to produce a usable schema.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

$schema_root = sys_get_temp_dir() . '/free-library-schema-parity-' . bin2hex( random_bytes( 8 ) );
mkdir( $schema_root . '/wp-admin/includes', 0700, true );
file_put_contents( $schema_root . '/wp-admin/includes/upgrade.php', "<?php\n" );
define( 'ABSPATH', $schema_root . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/**
 * Record every statement sent to WordPress dbDelta.
 *
 * @param string $sql DDL statement.
 * @return void
 */
function dbDelta( $sql ) {
	$GLOBALS['schema_parity_dbdelta'][] = $sql;
}

/**
 * Minimal wpdb double for schema construction and shared-index readiness.
 */
final class Schema_Parity_WPDB {
	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Return an empty charset/collation suffix.
	 *
	 * @return string Empty suffix.
	 */
	public function get_charset_collate() {
		return '';
	}

	/**
	 * Substitute the tiny placeholder subset used by create_tables().
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Replacement values.
	 * @return string Prepared query.
	 */
	public function prepare( $query, ...$args ) {
		$index = 0;
		return preg_replace_callback(
			'/%[ids]/',
			static function ( $match ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? '';
				if ( '%i' === $match[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				if ( '%d' === $match[0] ) {
					return (string) (int) $value;
				}
				return "'" . str_replace( "'", "''", (string) $value ) . "'";
			},
			(string) $query
		);
	}

	/**
	 * Escape LIKE wildcards exactly as WordPress does.
	 *
	 * @param string $text Literal text.
	 * @return string Escaped text.
	 */
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	/**
	 * Skip optional role-index repairs in this schema-only fixture.
	 *
	 * @param string $query Prepared query.
	 * @return null
	 */
	public function get_var( $query ) {
		unset( $query );
		return null;
	}

	/**
	 * Report the canonical shared-access unique index as already present.
	 *
	 * @param string $query Prepared query.
	 * @param mixed  $output Unused output mode.
	 * @return list<object> Exact three-column unique index metadata.
	 */
	public function get_results( $query, $output = null ) {
		unset( $query, $output );
		return array(
			(object) array( 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'entity_type', 'Sub_part' => null ),
			(object) array( 'Non_unique' => 0, 'Seq_in_index' => 2, 'Column_name' => 'entity_id', 'Sub_part' => null ),
			(object) array( 'Non_unique' => 0, 'Seq_in_index' => 3, 'Column_name' => 'user_id', 'Sub_part' => null ),
		);
	}
}

/**
 * Parse captured CREATE TABLE statements into columns and keys per table.
 *
 * Columns keep their full normalized definition so the canonical and legacy
 * builders are compared by type, nullability and default, not only by name.
 *
 * @param list<string> $statements Captured DDL statements.
 * @return array<string,array{columns:array<string,string>,keys:list<string>}> Parsed schema.
 */
function schema_parity_parse( array $statements ): array {
	$schema = array();
	foreach ( $statements as $statement ) {
		if ( ! preg_match( '/CREATE TABLE\s+`?([A-Za-z0-9_]+)`?\s*\((.*)\)\s*(?:ENGINE=InnoDB\s*)?[^;]*;/s', $statement, $table_match ) ) {
			continue;
		}
		$columns = array();
		$keys    = array();
		foreach ( preg_split( '/\R/', $table_match[2] ) as $line ) {
			$line = trim( preg_replace( '/\s+/', ' ', $line ) );
			$line = rtrim( $line, ',' );
			if ( '' === $line ) {
				continue;
			}
			$upper = strtoupper( $line );
			if ( 0 === strpos( $upper, 'PRIMARY KEY' ) || 0 === strpos( $upper, 'UNIQUE KEY' ) || 0 === strpos( $upper, 'KEY ' ) ) {
				$line   = str_replace( array( 'PRIMARY KEY  (', 'UNIQUE KEY  (' ), array( 'PRIMARY KEY (', 'UNIQUE KEY (' ), $line );
				$keys[] = $line;
			} else {
				$name             = trim( explode( ' ', $line )[0], '`' );
				$columns[ $name ] = trim( preg_replace( '/^`?' . preg_quote( $name, '/' ) . '`?\s*/', '', $line ) );
			}
		}
		$schema[ $table_match[1] ] = array(
			'columns' => $columns,
			'keys'    => $keys,
		);
	}
	return $schema;
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php';

$GLOBALS['wpdb']                 = new Schema_Parity_WPDB();
$GLOBALS['schema_parity_dbdelta'] = array();
$database                         = Free_Library_Database::instance();
$database->create_tables();
$canonical = schema_parity_parse( $GLOBALS['schema_parity_dbdelta'] );

$GLOBALS['schema_parity_dbdelta'] = array();
$migration_method                 = new ReflectionMethod( Free_Library_Migration::class, 'create_tables' );
$migration_method->invoke( null );
$legacy = schema_parity_parse( $GLOBALS['schema_parity_dbdelta'] );

$failures = array();
foreach ( $legacy as $table => $definition ) {
	if ( ! isset( $canonical[ $table ] ) ) {
		$failures[] = "canonical schema omits legacy table {$table}";
		continue;
	}
	foreach ( $definition['columns'] as $column => $column_definition ) {
		if ( ! isset( $canonical[ $table ]['columns'][ $column ] ) ) {
			$failures[] = "canonical table {$table} omits legacy column {$column}";
			continue;
		}
		if ( $canonical[ $table ]['columns'][ $column ] !== $column_definition ) {
			$failures[] = "canonical table {$table} column {$column} definition differs: legacy '{$column_definition}', canonical '{$canonical[$table]['columns'][$column]}'";
		}
	}
	foreach ( array_diff( $definition['keys'], $canonical[ $table ]['keys'] ) as $key ) {
		$failures[] = "canonical table {$table} omits legacy key {$key}";
	}
}
foreach ( array(
	'wp_free_library_item_relations' => array( 'id', 'parent_item_id', 'child_item_id', 'relation_type', 'relation_metadata', 'menu_order' ),
	'wp_free_library_items'          => array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'lms_mode', 'extra_data' ),
	'wp_free_library_terms'          => array( 'logical_archetype', 'type_config' ),
	'wp_free_library_item_versions'  => array( 'author_id', 'date_created' ),
	'wp_free_library_app_connections' => array( 'id', 'user_id', 'name', 'secret_hash', 'created_at', 'last_used_at', 'last_used_for' ),
) as $table => $required_columns ) {
	if ( ! isset( $canonical[ $table ] ) ) {
		$failures[] = "canonical schema omits table {$table}";
		continue;
	}
	foreach ( array_diff( $required_columns, array_keys( $canonical[ $table ]['columns'] ) ) as $column ) {
		$failures[] = "canonical table {$table} omits required column {$column}";
	}
}
if ( ! in_array( 'UNIQUE KEY secret_hash (secret_hash)', $canonical['wp_free_library_app_connections']['keys'] ?? array(), true ) ) {
	$failures[] = 'reading app password hashes must be unique';
}
if ( ! isset( $canonical['wp_free_library_items'] ) || ! in_array( 'KEY catalogue_listing (status, parent_id, is_unlisted, date_created)', $canonical['wp_free_library_items']['keys'], true ) ) {
	$failures[] = 'canonical items table omits its catalogue_listing index';
}
if ( ! isset( $canonical['wp_free_library_item_versions'] ) || ! in_array( 'KEY staged_owner_created (item_id, author_id, date_created)', $canonical['wp_free_library_item_versions']['keys'], true ) ) {
	$failures[] = 'canonical versions table omits its staged_owner_created index';
}
if ( ! isset( $canonical['wp_free_library_authors'] ) || ! in_array( 'KEY network_user_id (network_user_id)', $canonical['wp_free_library_authors']['keys'], true ) ) {
	$failures[] = 'canonical authors table omits its network_user_id index';
}
if ( ! in_array( 'UNIQUE KEY secret_hash (secret_hash)', $canonical['wp_free_library_app_connections']['keys'] ?? array(), true ) ) {
	$failures[] = 'reading app password hashes must be unique';
}
if ( ! isset( $canonical['wp_free_library_items'] ) || ! in_array( 'KEY translation_group_id (translation_group_id)', $canonical['wp_free_library_items']['keys'], true ) ) {
	$failures[] = 'canonical items table omits its translation_group_id index';
}
if ( ! isset( $canonical['wp_free_library_item_localization_suggestions'] ) || ! in_array( 'KEY item_language (item_id, language_code)', $canonical['wp_free_library_item_localization_suggestions']['keys'], true ) ) {
	$failures[] = 'canonical suggestions table omits its item/language index';
}

foreach ( array( 'wp-admin/includes/upgrade.php', 'wp-admin/includes', 'wp-admin' ) as $cleanup ) {
	@unlink( $schema_root . '/' . $cleanup );
}
@rmdir( $schema_root . '/wp-admin/includes/' );
@rmdir( $schema_root . '/wp-admin/' );
@rmdir( $schema_root );

if ( array() !== $failures ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

fwrite( STDOUT, "Canonical database schema owns every legacy table, column and index.\n" );
