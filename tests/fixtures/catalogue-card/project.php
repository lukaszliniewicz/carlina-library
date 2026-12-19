<?php
/**
 * Print the catalogue card projection of items.json, the golden cards.json.
 *
 * Regenerate after a deliberate projection change with
 * `php tests/fixtures/catalogue-card/project.php > tests/fixtures/catalogue-card/cards.json`;
 * catalogueCardProjection.test.tsx then proves the cards still render the same.
 *
 * @package Free_Library
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once dirname( __DIR__, 3 ) . '/free-library/includes/services/class-free-library-catalogue-card-projection.php';

/**
 * Project the fixture items exactly as the seed does.
 *
 * @return string Pretty JSON with a trailing newline.
 */
function free_library_catalogue_card_fixture(): string {
	$items = json_decode( (string) file_get_contents( __DIR__ . '/items.json' ), true, 512, JSON_THROW_ON_ERROR );
	return json_encode( Free_Library_Catalogue_Card_Projection::items( $items ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) . "\n";
}

if ( realpath( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) === __FILE__ ) {
	echo free_library_catalogue_card_fixture(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Command-line fixture output.
}
