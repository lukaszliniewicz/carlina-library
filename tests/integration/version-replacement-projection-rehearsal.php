<?php
/**
 * Exercise captured runtime replacement queries against one disposable database.
 *
 * The caller supplies frozen language and TOC SQL files plus an isolated native
 * database. This protocol has no WordPress bootstrap or provider operations.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Require one native projection result.
 *
 * @param bool   $condition Expected result.
 * @param string $message Failure description.
 * @return void
 * @throws RuntimeException When the result does not match.
 */
function replacement_projection_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed synthetic assertion text in this standalone CLI protocol.
	}
}

/**
 * Run finite read projections on a caller-owned disposable database.
 *
 * @param string[] $arguments Program name and two captured SQL paths.
 * @return void
 */
function replacement_projection_rehearsal( array $arguments ): void {
	replacement_projection_assert( 3 === count( $arguments ), 'Two captured SQL inputs are required.' );
	$language_sql = file_get_contents( $arguments[1] );
	$toc_sql      = file_get_contents( $arguments[2] );
	replacement_projection_assert( is_string( $language_sql ) && '' !== trim( $language_sql ), 'Language SQL is absent.' );
	replacement_projection_assert( is_string( $toc_sql ) && '' !== trim( $toc_sql ), 'TOC SQL is absent.' );

	$host = getenv( 'FL_REPLACEMENT_DB_HOST' );
	$name = getenv( 'FL_REPLACEMENT_DB_NAME' );
	replacement_projection_assert( '127.0.0.1' === $host && 'fl_replacement_projection' === $name, 'An isolated loopback database is required.' );
	mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT ); // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_report -- This isolated native fixture deliberately uses the actual engine.
	$database = new mysqli( $host, 'root', '', $name ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- The disposable loopback database has no WordPress bootstrap.
	$database->set_charset( 'utf8mb4' );
	$database->query(
		'CREATE TEMPORARY TABLE wp_free_library_item_versions (
			id BIGINT PRIMARY KEY, item_id BIGINT, file_type VARCHAR(40),
			original_filename VARCHAR(100), language_code VARCHAR(20), is_primary INT,
			readiness_status VARCHAR(20), source_value VARCHAR(100), source_metadata LONGTEXT
		)'
	);
	$database->query( 'CREATE TEMPORARY TABLE wp_free_library_version_tocs (version_id BIGINT PRIMARY KEY, published_json LONGTEXT)' );

	$cases    = array(
		1  => array( '{}', 'ready', 'current.epub', true ),
		2  => array( '{"pdf_replacement":{"replaced_by":102}}', 'ready', 'old.pdf', false ),
		3  => array( '{"epub_replacement":{"replaced_by":103}}', 'ready', 'old.epub', false ),
		4  => array( '{"epub_replacement":{"replaces":3}}', 'ready', 'successor.epub', true ),
		5  => array( '{"pdf_replacement":{"replaced_by":0},"epub_replacement":{"replaced_by":105}}', 'ready', 'both.epub', false ),
		6  => array( '{invalid', 'ready', 'historical.epub', true ),
		7  => array( null, 'ready', 'null-metadata.epub', true ),
		8  => array( '{"epub_replacement":{"replaced_by":null}}', 'ready', 'null-successor.epub', true ),
		9  => array( '{"epub_replacement":{"replaced_by":"109"}}', 'ready', 'numeric-successor.epub', false ),
		10 => array( '{"pdf_replacement":{"replaced_by":-1}}', 'ready', 'negative.pdf', true ),
		11 => array( '{"epub_replacement":{"replaced_by":-1}}', 'ready', 'negative.epub', true ),
		12 => array( '{}', 'draft', 'draft.epub', false ),
	);
	$expected = array();
	$insert   = $database->prepare( 'INSERT INTO wp_free_library_item_versions VALUES (?, 71, ?, ?, ?, 0, ?, ?, ?)' );
	foreach ( $cases as $id => $case ) {
		list( $metadata, $readiness, $filename, $visible ) = $case;
		$type     = str_ends_with( $filename, '.pdf' ) ? 'pdf' : 'epub';
		$language = 'en';
		$source   = $filename;
		$insert->bind_param( 'issssss', $id, $type, $filename, $language, $readiness, $source, $metadata );
		$insert->execute();
		$database->query( 'INSERT INTO wp_free_library_version_tocs VALUES (' . (int) $id . ', \'[{"label":"Chapter"}]\')' );
		if ( $visible ) {
			$expected[] = $id;
		}
	}
	$insert->close();

	$language_result = $database->query( 'SELECT v.id FROM wp_free_library_item_versions v WHERE ' . $language_sql . ' ORDER BY v.id' );
	$language_ids    = array_map( 'intval', array_column( $language_result->fetch_all( MYSQLI_ASSOC ), 'id' ) );
	replacement_projection_assert( $expected === $language_ids, 'Native language discovery retained a replaced version or omitted current history.' );

	$toc_result = $database->query( $toc_sql );
	$toc_rows   = $toc_result->fetch_all( MYSQLI_ASSOC );
	$toc_ids    = array();
	foreach ( $toc_rows as $row ) {
		if ( (int) $row['superseded_by'] < 1 ) {
			$toc_ids[] = (int) $row['id'];
		}
	}
	sort( $toc_ids );
	replacement_projection_assert( $expected === $toc_ids, 'Native TOC selection disagrees with positive replacement admission.' );
	replacement_projection_assert( count( $cases ) === (int) $database->query( 'SELECT COUNT(*) FROM wp_free_library_item_versions' )->fetch_row()[0], 'Projection changed the stored version census.' );
	$database->close();
	echo "Native language and TOC replacement projections passed.\n";
}

replacement_projection_rehearsal( $argv );
