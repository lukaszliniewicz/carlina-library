<?php

/**
 * Disposable WP-CLI runtime fixture for actual resource-language SQL.
 *
 * Run with `wp eval-file tests/integration/resource-language-sql-runtime.php` against a
 * disposable MySQL 5.7+/MariaDB engine. Every table created here is TEMPORARY.
 */

if ( ! defined( 'ABSPATH' ) || ! isset( $GLOBALS['wpdb'] ) ) {
    throw new RuntimeException( 'This fixture requires a bootstrapped WordPress database connection.' );
}

if ( ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
    require_once dirname( __DIR__, 2 ) . '/free-library/includes/services/class-free-library-item-read-service.php';
}

function resource_language_runtime_assert( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( 'Resource-language SQL runtime fixture failed: ' . $message );
    }
}

function resource_language_runtime_table( $name ) {
    global $wpdb;
    $table = (string) $wpdb->prefix . 'free_library_resource_language_runtime_' . $name;
    return '`' . str_replace( '`', '``', $table ) . '`';
}

function resource_language_runtime_run( $sql ) {
    global $wpdb;
    $result = $wpdb->query( $sql );
    resource_language_runtime_assert( '' === (string) $wpdb->last_error, 'a temporary-table SQL statement completed without a database error: ' . (string) $wpdb->last_error );
    resource_language_runtime_assert( false !== $result, 'a temporary-table SQL statement executed successfully' );
    return $result;
}

function resource_language_runtime_ids( $sql, $args ) {
    global $wpdb;
    $prepared = $wpdb->prepare( $sql, ...$args );
    $ids = $wpdb->get_col( $prepared );
    resource_language_runtime_assert( '' === (string) $wpdb->last_error, 'a language query completed without a database error: ' . (string) $wpdb->last_error );
    resource_language_runtime_assert( is_array( $ids ), 'a language query returned a row set' );
    return array_map( 'intval', $ids );
}

function resource_language_runtime_insert( $table, $query, $args ) {
    global $wpdb;
    $result = $wpdb->query( $wpdb->prepare( $query, ...$args ) );
    resource_language_runtime_assert( '' === (string) $wpdb->last_error, 'a synthetic fixture insert completed without a database error: ' . (string) $wpdb->last_error );
    resource_language_runtime_assert( 1 === $result, 'a synthetic fixture row was inserted into a temporary table' );
}

$items_table = resource_language_runtime_table( 'items' );
$versions_table = resource_language_runtime_table( 'versions' );
$localizations_table = resource_language_runtime_table( 'localizations' );
$facet_item_tables = array();
$facet_branch_count = free_library_variant_player_feature_enabled() ? 3 : 2;
for ( $branch_index = 0; $branch_index < $facet_branch_count; $branch_index++ ) {
    $facet_item_tables[] = resource_language_runtime_table( 'facet_items_' . $branch_index );
}
$fixture_tables = array_merge( array( $items_table, $versions_table, $localizations_table ), $facet_item_tables );
resource_language_runtime_run( 'DROP TEMPORARY TABLE IF EXISTS ' . implode( ', ', $fixture_tables ) );
resource_language_runtime_run( "CREATE TEMPORARY TABLE {$items_table} (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    language_code VARCHAR(35) NOT NULL DEFAULT '',
    extra_data LONGTEXT NULL
)" );
resource_language_runtime_run( "CREATE TEMPORARY TABLE {$versions_table} (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    item_id BIGINT UNSIGNED NOT NULL,
    language_code VARCHAR(35) NOT NULL DEFAULT '',
    readiness_status VARCHAR(20) NOT NULL,
    source_value TEXT NULL,
    source_metadata LONGTEXT NULL,
    version_role VARCHAR(30) NULL
)" );
resource_language_runtime_run( "CREATE TEMPORARY TABLE {$localizations_table} (
    item_id BIGINT UNSIGNED NOT NULL,
    language_code VARCHAR(35) NOT NULL,
    published_revision BIGINT UNSIGNED NOT NULL
)" );

$over_limit_codes = array();
for ( $index = 0; $index < 21; $index++ ) {
    $over_limit_codes[] = 'x' . $index;
}
$items = array(
    array( 101, 'en', '{"title":"A translated catalogue title"}' ),
    array( 102, 'en', '{"bibliography_language_codes":[]}' ),
    array( 103, 'en', '{"bibliography_language_codes":["de","pl","de"]}' ),
    array( 104, 'en', '{"bibliography_language_codes":null}' ),
    array( 105, 'en', '{invalid legacy JSON' ),
    array( 106, 'en', json_encode( array( 'bibliography_language_codes' => $over_limit_codes ) ) ),
    array( 107, 'en', '{"bibliography_language_codes":["it",7,null,true,{"x":"y"}]}' ),
    array( 108, 'en', '{"bibliography_language_codes":["NL","ZH-HANT"]}' ),
    array( 109, 'en', '{"bibliography_language_codes":[["sv"]," pt "]}' ),
);
foreach ( $items as $item ) {
    resource_language_runtime_insert(
        $items_table,
        "INSERT INTO {$items_table} (id, language_code, extra_data) VALUES (%d, %s, %s)",
        $item
    );
}
resource_language_runtime_insert(
    $localizations_table,
    "INSERT INTO {$localizations_table} (item_id, language_code, published_revision) VALUES (%d, %s, %d)",
    array( 101, 'ja', 1 )
);

$versions = array(
    array( 1, 101, 'es', 'ready', 'subtitle-source', '{}', 'subtitle' ),
    array( 2, 101, 'fr', 'draft', 'draft-source', '{}', 'main' ),
    array( 3, 101, 'fr', 'ready', '   ', '{}', 'subtitle' ),
    array( 4, 101, 'fr', 'ready', 'superseded-source', '{"pdf_replacement":{"replaced_by":200}}', 'main' ),
    array( 5, 103, 'de', 'ready', 'de-subtitle-source', '{}', 'subtitle' ),
    array( 6, 101, 'pt', 'ready', '0', '{}', 'main' ),
    array( 7, 101, 'fi', 'ready', 'null', '{}', 'main' ),
    array( 8, 101, 'sv', 'ready', 'undefined', '{}', 'main' ),
);
foreach ( $versions as $version ) {
    resource_language_runtime_insert(
        $versions_table,
        "INSERT INTO {$versions_table} (id, item_id, language_code, readiness_status, source_value, source_metadata, version_role) VALUES (%d, %d, %s, %s, %s, %s, %s)",
        $version
    );
}

$service = new Free_Library_Item_Read_Service();
$service_reflection = new ReflectionClass( $service );
$invoke_private = static function ( $method_name, array $arguments ) use ( $service_reflection, $service ) {
    $method = $service_reflection->getMethod( $method_name );
    return $method->invokeArgs( $service, $arguments );
};
$predicate = $invoke_private( 'resource_language_availability_predicate_sql', array( $versions_table ) );
$language_parameter_count = 2 + ( free_library_variant_player_feature_enabled() ? 1 : 0 );
$codes = static function ( $language ) use ( $language_parameter_count ) {
    return array_fill( 0, $language_parameter_count, $language );
};
$query = "SELECT DISTINCT i.id FROM {$items_table} i WHERE {$predicate} ORDER BY i.id";
resource_language_runtime_assert( array( 101, 105 ) === resource_language_runtime_ids( $query, $codes( 'en' ) ), 'legacy source fallback applies only when the bibliography key is absent, including invalid JSON; present arrays suppress legacy-language fallback' );
resource_language_runtime_assert( array( 103 ) === resource_language_runtime_ids( $query, $codes( 'de' ) ), 'an explicit bibliography array overrides the legacy item language and accepts custom codes' );
resource_language_runtime_assert( array( 108 ) === resource_language_runtime_ids( $query, $codes( 'nl' ) ), 'an immediate uppercase language string matches its lower-case canonical query' );
resource_language_runtime_assert( array( 108 ) === resource_language_runtime_ids( $query, $codes( 'zh-hant' ) ), 'an immediate uppercase extended language string matches its lower-case canonical query' );
resource_language_runtime_assert( array() === resource_language_runtime_ids( $query, $codes( 'sv' ) ), 'a nested array member does not create immediate-string availability' );
resource_language_runtime_assert( array() === resource_language_runtime_ids( $query, $codes( 'pt' ) ), 'a whitespace-padded member does not match a canonical language query' );
resource_language_runtime_assert( array() === resource_language_runtime_ids( $query, $codes( 'ja' ) ), 'a published catalogue localization does not create actual-resource language availability' );
resource_language_runtime_assert( array() === resource_language_runtime_ids( $query, $codes( 'fr' ) ), 'draft, blank-source, and superseded versions do not create language availability' );
if ( free_library_variant_player_feature_enabled() ) {
    resource_language_runtime_assert( array( 101 ) === resource_language_runtime_ids( $query, $codes( 'es' ) ), 'a ready subtitle source contributes its actual language without a role restriction' );
}
foreach ( array( 'pt' => '0', 'fi' => 'null', 'sv' => 'undefined' ) as $language => $source_sentinel ) {
    resource_language_runtime_assert(
        array() === resource_language_runtime_ids( $query, $codes( $language ) ),
        "a ready version with source_value sentinel '{$source_sentinel}' does not create language availability"
    );
}

$item_language_json = $invoke_private( 'resource_language_json_sql', array( 'i' ) );
$base_ids_sql = "SELECT DISTINCT i.id AS item_id, i.language_code AS legacy_source_language, {$item_language_json['safe_json']} AS safe_extra_data FROM {$items_table} i";
$facet_versions_table = free_library_variant_player_feature_enabled() ? $versions_table : '';
$facet_sources = $invoke_private( 'resource_language_facet_sources_sql', array( $base_ids_sql, $facet_versions_table ) );
resource_language_runtime_assert( count( $facet_item_tables ) === count( $facet_sources ), 'the fixture has one isolated items table for each generated facet branch' );
foreach ( $facet_sources as $branch_index => $facet_source ) {
    $facet_item_table = $facet_item_tables[ $branch_index ];
    resource_language_runtime_run( "CREATE TEMPORARY TABLE {$facet_item_table} LIKE {$items_table}" );
    $copied_rows = resource_language_runtime_run( "INSERT INTO {$facet_item_table} SELECT * FROM {$items_table}" );
    resource_language_runtime_assert( count( $items ) === $copied_rows, 'the isolated facet branch received the exact synthetic item fixture' );
    $replacement_count = 0;
    $facet_sources[ $branch_index ] = str_replace( $items_table, $facet_item_table, $facet_source, $replacement_count );
    resource_language_runtime_assert( 1 === $replacement_count, 'the facet fixture replaced only the generated branch items-table identifier' );
}
// This asserts the SQL aggregate projection; PHP's canonical facet normalizer is outside this raw SQL fixture.
$facet_sql = 'SELECT LOWER(language_code) AS value, COUNT(DISTINCT item_id) AS facet_count FROM ('
    . implode( ' UNION ', $facet_sources )
    . ") languages WHERE language_code <> '' GROUP BY LOWER(language_code) ORDER BY language_code ASC";
$facet_rows = $wpdb->get_results( $facet_sql, ARRAY_A );
resource_language_runtime_assert( '' === (string) $wpdb->last_error, 'the bounded language facet completed without a database error: ' . (string) $wpdb->last_error );
resource_language_runtime_assert( is_array( $facet_rows ), 'the bounded language facet returned grouped rows' );
$facet_counts = array();
foreach ( $facet_rows as $row ) {
    $facet_counts[ (string) $row['value'] ] = (int) $row['facet_count'];
}
$expected_facets = array( ' pt ' => 1, 'de' => 1, 'en' => 2, 'es' => 1, 'it' => 1, 'nl' => 1, 'pl' => 1, 'zh-hant' => 1 );
if ( ! free_library_variant_player_feature_enabled() ) {
    unset( $expected_facets['es'] );
}
ksort( $facet_counts );
ksort( $expected_facets );
resource_language_runtime_assert( $expected_facets === $facet_counts, 'finite language facets count canonical JSON, permitted legacy fallback, and eligible versions once per item' );

resource_language_runtime_run( 'DROP TEMPORARY TABLE IF EXISTS ' . implode( ', ', $fixture_tables ) );
echo "Resource-language SQL runtime fixture passed.\n";
