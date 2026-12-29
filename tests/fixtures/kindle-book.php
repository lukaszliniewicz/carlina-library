<?php
/**
 * A small MOBI or AZW3 file, made as Mobipocket and Amazon make them.
 *
 * @package FreeLibraryTests
 */

/**
 * Build a book.
 *
 * @param array<int,string|list<string>> $fields  Optional fields (EXTH) by number.
 * @param list<string>                   $records Records after the first; images begin with the second of them.
 * @param array<string,mixed>            $header  `name`, `encoding`, `encryption`, `locale`, `exth` (whether the flag is set).
 */
function kindle_book( array $fields, array $records = array(), array $header = array() ): string {
	$header += array(
		'name'       => 'Header name',
		'encoding'   => 65001,
		'encryption' => 0,
		'locale'     => 0,
		'exth'       => true,
	);
	$exth  = '';
	$count = 0;
	foreach ( $fields as $number => $values ) {
		foreach ( (array) $values as $value ) {
			$exth .= pack( 'NN', $number, 8 + strlen( $value ) ) . $value;
			++$count;
		}
	}
	$exth    = 'EXTH' . pack( 'NN', 12 + strlen( $exth ), $count ) . $exth;
	$mobi    = str_repeat( "\0", 232 );
	$put     = static function ( int $at, int $value, int $width = 4 ) use ( &$mobi ): void {
		$mobi = substr_replace( $mobi, pack( 4 === $width ? 'N' : 'n', $value ), $at - 16, $width );
	};
	$mobi    = substr_replace( $mobi, 'MOBI', 0, 4 );
	$put( 20, 232 );
	$put( 28, $header['encoding'] );
	$put( 84, 248 + strlen( $exth ) );
	$put( 88, strlen( $header['name'] ) );
	$put( 92, $header['locale'] );
	$put( 108, 2 );
	$put( 128, $header['exth'] ? 0x50 : 0x10 );
	$first   = pack( 'nnNnnnn', 2, 0, 100, 1, 4096, $header['encryption'], 0 ) . $mobi . $exth . $header['name'];
	$records = array_merge( array( $first, 'text' ), $records );
	$at      = 78 + 8 * count( $records ) + 2;
	$list    = '';
	foreach ( $records as $index => $record ) {
		$list .= pack( 'NN', $at, $index );
		$at   += strlen( $record );
	}
	return str_pad( 'Book', 60, "\0" ) . 'BOOKMOBI' . pack( 'NNn', 0, 0, count( $records ) ) . $list . "\0\0" . implode( '', $records );
}
