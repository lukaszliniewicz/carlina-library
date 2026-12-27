<?php
/**
 * What the excerpt of a file's first pages keeps, in several scripts.
 *
 * @package FreeLibraryTests
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-page-excerpt.php';

/**
 * Fail unless the condition holds.
 *
 * @param mixed  $condition Condition.
 * @param string $message   What was checked.
 */
function excerpt_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

// Script => title, a line of the running text, the copyright line.
$books = array(
	'English' => array( 'The Harbour of Small Lights', 'The tide came in slowly and nobody on the quay noticed it.', 'Copyright © 2014 by Nora Vale' ),
	'German'  => array( 'Über die Gärten am Fluss', 'Die Flut kam langsam, und niemand am Kai bemerkte es überhaupt.', '© 2014 Verlag Lindenhof, Köln' ),
	'Polish'  => array( 'Ogrody nad rzeką', 'Przypływ przyszedł powoli i nikt na nabrzeżu tego nie zauważył.', '© 2014 Wydawnictwo Żurawie' ),
	'Greek'   => array( 'Οι κήποι του ποταμού', 'Η παλίρροια ήρθε αργά και κανείς στην προκυμαία δεν το πρόσεξε.', '© 2014 Εκδόσεις Ελιά' ),
	'Arabic'  => array( 'حدائق على النهر', 'جاء المد ببطء ولم يلاحظه أحد على الرصيف على الإطلاق.', '© 2014 دار النخيل للنشر' ),
	'Chinese' => array( '河边的花园', '潮水慢慢涨了上来，码头上没有一个人注意到它。', '版权所有 © 2014 青松出版社' ),
);

foreach ( $books as $name => list( $title, $body, $copyright ) ) {
	$filler = implode( "\n", array_fill( 0, 120, $body ) );
	$text   = "{$title}\n\n12\n-----\n{$filler}\n{$copyright}\nISBN 978-0-306-40615-7\n{$filler}";
	$cut    = Free_Library_Source_Page_Excerpt::of( $text );
	$lines  = explode( "\n", $cut );
	excerpt_assert( $title === $lines[0], "{$name}: the title opens it" );
	excerpt_assert( str_contains( $cut, $copyright ) && str_contains( $cut, 'ISBN 978-0-306-40615-7' ), "{$name}: the copyright page is kept from far down" );
	excerpt_assert( in_array( '[…]', $lines, true ), "{$name}: a gap is marked" );
	excerpt_assert( ! in_array( '12', $lines, true ) && ! in_array( '-----', $lines, true ), "{$name}: numbers alone and rules are left out" );
	excerpt_assert( mb_strlen( $cut ) <= Free_Library_Source_Page_Excerpt::MAX_LENGTH && mb_check_encoding( $cut, 'UTF-8' ), "{$name}: within the length, in whole characters" );
}

excerpt_assert( '' === Free_Library_Source_Page_Excerpt::of( "\n\f 1 \n-----\n . . . \n" ), 'no text, no excerpt' );
$long = Free_Library_Source_Page_Excerpt::of( str_repeat( 'ż', 1000 ) );
excerpt_assert( Free_Library_Source_Page_Excerpt::MAX_LINE === mb_strlen( $long ), 'a line is cut at characters, not bytes' );
$wide = Free_Library_Source_Page_Excerpt::of( implode( "\n", array_fill( 0, 400, str_repeat( '中', 200 ) . ' ISBN 2001' ) ) );
excerpt_assert( mb_strlen( $wide ) <= Free_Library_Source_Page_Excerpt::MAX_LENGTH, 'never longer than the limit' );
excerpt_assert( "Title\n2019年出版" === Free_Library_Source_Page_Excerpt::of( "Title\n2019年出版" ), 'a year written against other letters counts' );

echo "source page excerpt: ok\n";
