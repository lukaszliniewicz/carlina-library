<?php
/**
 * Contract for decoding the bytes of a catalogue file.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-text.php';

function text_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

$decoded = static function ( string $bytes, ?string $encoding = null ): ?array {
	$result = Free_Library_Catalogue_Text::decode( $bytes, $encoding );
	return null === $result ? null : array( $result['encoding'], $result['text'] );
};
$in      = static fn( string $text, string $encoding ): string => (string) iconv( 'UTF-8', $encoding, $text );

text_assert_same( array( 'utf-8', 'Zażółć' ), $decoded( 'Zażółć' ), 'UTF-8.' );
text_assert_same( array( 'utf-8', 'a,b' ), $decoded( "\xEF\xBB\xBFa,b" ), 'The mark is cut off.' );
text_assert_same( array( 'windows-1252', 'é' ), $decoded( "\xEF\xBB\xBF\xE9", 'iso-8859-1' ), 'ISO 8859-1 is read as Windows-1252, and a mark is cut off all the same.' );
text_assert_same( array( 'utf-16le', 'Zoë,1' ), $decoded( "\xFF\xFE" . $in( 'Zoë,1', 'UTF-16LE' ) ), 'UTF-16 by its mark.' );
text_assert_same( array( 'utf-16be', 'Zoë,1' ), $decoded( "\xFE\xFF" . $in( 'Zoë,1', 'UTF-16BE' ) ), 'Big-endian by its mark.' );
text_assert_same( array( 'utf-16le', 'Title,Year' ), $decoded( $in( 'Title,Year', 'UTF-16LE' ) ), 'UTF-16 by its zero bytes, though they are valid UTF-8.' );
text_assert_same( array( 'utf-16be', 'Title,Year' ), $decoded( $in( 'Title,Year', 'UTF-16BE' ) ), 'Big-endian by its zero bytes.' );

$western = array(
	'German'    => 'Die Bücher über die Jahre; Müller, Jürgen; Straße; „Zitat“ – 5 €',
	'French'    => 'La mère très fière à côté de l’œuvre : « Où ça ? »; Élève; Ève',
	'Spanish'   => '¿Qué año? ¡Señor! Cien años de soledad; García Márquez',
	'Italian'   => 'Perché la città è più bella; Così parlò; È tardi',
	'Norwegian' => 'Østenfor sol og vestenfor måne; Blåbær og fløte; Ærlig talt',
	'Catalogue' => 'Area in m³ and 2¹; Ångström',
);
foreach ( $western as $language => $sample ) {
	text_assert_same( array( 'windows-1252', $sample ), $decoded( $in( $sample, 'CP1252' ) ), "{$language} is Windows-1252." );
}
$central = array(
	'Polish'    => 'Pan Tadeusz, czyli ostatni zajazd na Litwie; Żółć i gęśl; Łódź',
	'Czech'     => 'Příběhy obyčejného šílenství; Čapek, Karel; Dům',
	'Hungarian' => 'Az arany ember; Jókai Mór; Egri csillagok; bűnügy, erdő',
);
foreach ( $central as $language => $sample ) {
	text_assert_same( array( 'windows-1250', $sample ), $decoded( $in( $sample, 'CP1250' ) ), "{$language} is Windows-1250." );
}
text_assert_same( array( 'windows-1250', 'Šárka' ), $decoded( $in( 'Šárka', 'CP1250' ), 'windows-1250' ), 'A choice is followed.' );

// Every byte of both code pages, against the system's own tables.
foreach ( array( 'CP1250', 'CP1252' ) as $code_page ) {
	for ( $byte = 0x80; $byte <= 0xFF; $byte++ ) {
		$expected = @iconv( $code_page, 'UTF-8', chr( $byte ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Undefined bytes warn.
		text_assert_same( false === $expected ? "\u{FFFD}" : $expected, $decoded( chr( $byte ), 'CP1250' === $code_page ? 'windows-1250' : 'windows-1252' )[1], "{$code_page} byte {$byte}." );
	}
}

// UTF-8 with a broken byte here and there.
$broken = "Cort\xC3\xA1zar; M\xC3\xBCller; na\xC3\xAFve; Fran\xC3\xA7ois; \xE2\x80\x9Cquoted\xE2\x80\x9D; Cort\xE2azar";
$mended = 'Cortázar; Müller; naïve; François; “quoted”; Cortâazar';
text_assert_same( array( 'utf-8', $mended ), $decoded( $broken ), 'Mostly UTF-8 is read as UTF-8.' );
text_assert_same( array( 'utf-8', $mended ), $decoded( $broken, 'utf-8' ), 'So it is when chosen.' );
text_assert_same( array( 'utf-8', "a\u{FFFD}b é \u{FFFD}" ), $decoded( "a\x81b \xC3\xA9 \x9D", 'utf-8' ), 'A byte that stands for nothing.' );
text_assert_same( array( 'utf-8', "í\u{A0}€ à©" ), $decoded( "\xED\xA0\x80 \xE0\xA9", 'utf-8' ), 'Surrogates and cut sequences are not characters.' );
text_assert_same( array( 'windows-1252', 'Été à Köln, déjà vu' ), $decoded( $in( 'Été à Köln, déjà vu', 'CP1252' ) ), 'Plain Windows-1252 stays so.' );
text_assert_same( array( 'windows-1250', 'Příliš žluťoučký kůň' ), $decoded( $in( 'Příliš žluťoučký kůň', 'CP1250' ) ), 'Plain Windows-1250 stays so.' );
text_assert_same( array( 'utf-8', 'Été à Köln, 5 €' ), $decoded( $in( 'Été à Köln, 5 €', 'CP1252' ), 'utf-8' ), 'UTF-8 chosen for a Windows-1252 file still gives text.' );
$lines = intdiv( 10 * 1024 * 1024, 16 );
$large = str_repeat( "Jos\xC3\xA9,M\xC3\xBCller\n\n", $lines ) . "\xE2a\n";
$clean = str_repeat( "José,Müller\n\n", $lines ) . "âa\n";
text_assert_same( true, array( 'utf-8', $clean ) === $decoded( $large ), 'Ten megabytes with a broken byte.' );
text_assert_same( true, array( 'utf-8', substr( $clean, 0, -4 ) ) === $decoded( substr( $large, 0, -3 ) ), 'Ten sound megabytes.' );
text_assert_same( PREG_NO_ERROR, preg_last_error(), 'Within PCRE\'s limits.' );

text_assert_same( null, $decoded( "PK\x03\x04\x14\x00\x06\x00" ), 'A spreadsheet file is no text.' );
text_assert_same( null, $decoded( "\x89PNG\r\n\x1A\n\x00\x00\x00\x0DIHDR\x00" ), 'Nor is a picture.' );
text_assert_same( null, $decoded( str_repeat( "\x01\x00\x00\x02", 8 ) ), 'Nor is binary of an even length.' );
text_assert_same( null, $decoded( 'abc', 'utf-16le' ), 'Half a UTF-16 unit.' );
text_assert_same( null, $decoded( 'a', 'koi8-r' ), 'An unknown encoding.' );

echo "Catalogue text contract passed.\n";
