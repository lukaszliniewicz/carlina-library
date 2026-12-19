<?php
/**
 * Characterize bounded collection input and membership selection.
 *
 * @package Free_Library
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-collection-preview.php';

/**
 * Require one exact fixture condition.
 *
 * @param bool   $condition Observed condition.
 * @param string $message Failure description.
 */
function collection_preview_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Compare complete selection results without coercion.
 *
 * @param mixed  $expected Exact expected result.
 * @param mixed  $actual Actual result.
 * @param string $message Failure description.
 */
function collection_preview_same( $expected, $actual, string $message ): void {
	collection_preview_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$class      = 'Free_Library_Collection_Preview';
$reflection = new ReflectionClass( $class );
collection_preview_assert( $reflection->isFinal(), 'collection preview is final' );
collection_preview_same( null, $reflection->getConstructor(), 'collection preview has no constructor' );

foreach ( array(
	array( null, null ),
	array( '', '' ),
	array( " \t\r\n\v\f ", " \t\r\n\v\f " ),
	array( null, " \t\r\n\v\f " ),
) as $case ) {
	collection_preview_same(
		array(
			'limit'    => null,
			'item_ids' => null,
		),
		$class::parse( $case[0], $case[1] ),
		'omitted and ASCII blank values are unrestricted'
	);
}

collection_preview_same(
	array(
		'limit'    => 1,
		'item_ids' => array( 9007199254740991, 2 ),
	),
	$class::parse( ' 1 ', ' 9007199254740991, 2, 9007199254740991 ' ),
	'valid values are canonicalized safely',
);
collection_preview_same(
	array(
		'limit'    => 100,
		'item_ids' => array( 9007199254740991 ),
	),
	$class::parse( 100, 9007199254740991 ),
	'integer values at the endpoints are accepted',
);

foreach ( array( '0', '-1', '101', '1.5', '1e2', '01', '+1', 'Infinity', 'NaN', true, array(), new stdClass(), 1.5 ) as $value ) {
	collection_preview_same( null, $class::parse( $value ), 'invalid limit is rejected' );
}

foreach ( array( '0', '-1', '1.5', '1e3', '01', '+1', '1,,2', ',1', '1,', "\xC2\xA01", '9007199254740992', true, array(), new stdClass(), 0, -1, 1.5 ) as $value ) {
	collection_preview_same( null, $class::parse( null, $value ), 'invalid item IDs are rejected' );
}

collection_preview_same( null, $class::parse( null, str_repeat( '1', 2001 ) ), 'item ID input length is bounded' );
collection_preview_same( null, $class::parse( null, implode( ',', range( 1, 101 ) ) ), 'more than 100 unique item IDs are rejected' );
collection_preview_same( null, $class::parse( "\xC2\xA01" ), 'Unicode whitespace is not accepted for limits' );
collection_preview_same( null, $class::parse( null, "1,\xC2\xA02" ), 'Unicode whitespace is not accepted for item IDs' );

collection_preview_same(
	array( 5, 3 ),
	$class::select(
		array( 5, 2, 5, 3, 1, 3 ),
		array(
			'limit'    => 2,
			'item_ids' => array( 3, 5, 99 ),
		)
	),
	'selection preserves membership order, deduplicates, intersects before limit',
);
collection_preview_same(
	array(),
	$class::select(
		array( 5, 2, 5, 3, 1, 3 ),
		array(
			'limit'    => null,
			'item_ids' => array( 99 ),
		)
	),
	'selection can produce an empty authorized result',
);
$ids = range( 1, 101 );
collection_preview_same(
	$ids,
	$class::select(
		array_merge( $ids, array( 1 ) ),
		array(
			'limit'    => null,
			'item_ids' => null,
		)
	),
	'default selection returns every unique member'
);

collection_preview_same(
	array( 5, 2 ),
	$class::select( array( 5, 2, 5 ), array() ),
	'omitted selection keys preserve unrestricted unique membership',
);
collection_preview_same(
	array( 5 ),
	$class::select( array( 5, 2, 5 ), array( 'limit' => 1 ) ),
	'an omitted item selection permits the existing limit',
);
collection_preview_same(
	array( 5, 2 ),
	$class::select( array( 5, 2, 5 ), array( 'item_ids' => array( 2, 5 ) ) ),
	'an omitted limit preserves selected membership order',
);

fwrite( STDOUT, "Collection preview selection regression passed.\n" );
