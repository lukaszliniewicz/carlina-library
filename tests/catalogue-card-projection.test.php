<?php
/**
 * The catalogue card projection matches its golden fixture and prints no locator.
 *
 * @package Free_Library
 */

declare(strict_types=1);

require __DIR__ . '/fixtures/catalogue-card/project.php';

/**
 * Stop with a message when a condition fails.
 *
 * @param bool   $condition Condition.
 * @param string $message   Failure message.
 * @return void
 */
function catalogue_card_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$golden = (string) file_get_contents( __DIR__ . '/fixtures/catalogue-card/cards.json' );
catalogue_card_assert( free_library_catalogue_card_fixture() === $golden, 'cards.json is the projection of items.json; regenerate it with project.php after a deliberate change' );

$cards = json_decode( $golden, true, 512, JSON_THROW_ON_ERROR );
$full  = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/catalogue-card/items.json' ), true, 512, JSON_THROW_ON_ERROR );
catalogue_card_assert( strlen( (string) json_encode( $cards ) ) * 2 < strlen( (string) json_encode( $full ) ), 'a card is less than half its full record' );
foreach ( $cards as $index => $card ) {
	foreach ( array( 'versions', 'extra_data', 'type_config', 'download_url', 'source_url', 'cover_url', 'publisher', 'submitter' ) as $field ) {
		catalogue_card_assert( ! array_key_exists( $field, $card ), "card {$index} leaves out {$field}" );
	}
	foreach ( array_merge( $card['assets'] ?? array(), $card['subtitles'] ?? array(), $card['translations'] ?? array() ) as $row ) {
		catalogue_card_assert( ! array_key_exists( 'source_value', $row ) || 'youtube' === $row['source_type'], "card {$index} prints a source locator only for a YouTube recording" );
		foreach ( array( 'source_metadata', 'source_hash', 'provider_managed', 'source_version_id' ) as $field ) {
			catalogue_card_assert( ! array_key_exists( $field, $row ), "card {$index} file rows leave out {$field}" );
		}
	}
	foreach ( $card['authors_full'] ?? array() as $credit ) {
		catalogue_card_assert( array() === array_diff( array_keys( $credit ), array( 'id', 'name', 'display_name', 'role' ) ), "card {$index} credits carry their names and role only" );
	}
	catalogue_card_assert( $full[ $index ]['id'] === $card['id'] && $full[ $index ]['title'] === $card['title'], "card {$index} keeps its identity" );
}
catalogue_card_assert( 'abcdefghijk' === $cards[3]['assets'][0]['source_value'], 'a YouTube recording keeps its video id for the player' );
catalogue_card_assert( 1 === count( $cards[0]['translations'] ) && 'translated_document' === $cards[0]['translations'][0]['version_role'] && '' !== $cards[0]['translations'][0]['url'], 'a translated document keeps what its download offers' );
catalogue_card_assert( 'not an item' === Free_Library_Catalogue_Card_Projection::item( 'not an item' ), 'a value that is not a row is left alone' );

fwrite( STDOUT, "Catalogue card projection passed.\n" );
