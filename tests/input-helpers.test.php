<?php
/**
 * Standalone contract for strict boundary-input normalisation.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-input.php';

$failures = array();
$check    = static function ( bool $passed, string $case ) use ( &$failures ): void {
	if ( ! $passed ) {
		$failures[] = $case;
	}
};

// strict_id admits only positive integers and canonical decimal strings.
$check( 1 === Free_Library_Input::strict_id( 1 ), 'strict_id: positive int' );
$check( PHP_INT_MAX === Free_Library_Input::strict_id( PHP_INT_MAX ), 'strict_id: int maximum' );
$check( 7 === Free_Library_Input::strict_id( '7' ), 'strict_id: canonical string' );
$check( PHP_INT_MAX === Free_Library_Input::strict_id( (string) PHP_INT_MAX ), 'strict_id: string maximum' );
$check( null === Free_Library_Input::strict_id( 0 ), 'strict_id: zero int' );
$check( null === Free_Library_Input::strict_id( -1 ), 'strict_id: negative int' );
$check( null === Free_Library_Input::strict_id( PHP_INT_MIN ), 'strict_id: int minimum' );
$check( null === Free_Library_Input::strict_id( '0' ), 'strict_id: zero string' );
$check( null === Free_Library_Input::strict_id( '01' ), 'strict_id: leading zero' );
$check( null === Free_Library_Input::strict_id( ' 1' ), 'strict_id: leading whitespace' );
$check( null === Free_Library_Input::strict_id( '1 ' ), 'strict_id: trailing whitespace' );
$check( null === Free_Library_Input::strict_id( '' ), 'strict_id: empty string' );
$check( null === Free_Library_Input::strict_id( '+1' ), 'strict_id: signed string' );
$check( null === Free_Library_Input::strict_id( '-1' ), 'strict_id: negative string' );
$check( null === Free_Library_Input::strict_id( '1.0' ), 'strict_id: decimal string' );
$check( null === Free_Library_Input::strict_id( '1e2' ), 'strict_id: exponent string' );
$check( null === Free_Library_Input::strict_id( substr( (string) PHP_INT_MAX, 0, -1 ) . '8' ), 'strict_id: above int maximum' );
$check( null === Free_Library_Input::strict_id( true ), 'strict_id: bool' );
$check( null === Free_Library_Input::strict_id( 1.0 ), 'strict_id: float' );
$check( null === Free_Library_Input::strict_id( null ), 'strict_id: null' );
$check( null === Free_Library_Input::strict_id( array( 1 ) ), 'strict_id: array' );

// strict_bool admits native booleans and, on request, exact query strings.
$check( true === Free_Library_Input::strict_bool( true ), 'strict_bool: true' );
$check( false === Free_Library_Input::strict_bool( false ), 'strict_bool: false' );
$check( null === Free_Library_Input::strict_bool( '1' ), 'strict_bool: string without query mode' );
$check( null === Free_Library_Input::strict_bool( 'true' ), 'strict_bool: true string without query mode' );
$check( true === Free_Library_Input::strict_bool( '1', true ), 'strict_bool: query 1' );
$check( false === Free_Library_Input::strict_bool( '0', true ), 'strict_bool: query 0' );
$check( true === Free_Library_Input::strict_bool( 'true', true ), 'strict_bool: query true' );
$check( false === Free_Library_Input::strict_bool( 'false', true ), 'strict_bool: query false' );
$check( null === Free_Library_Input::strict_bool( 'TRUE', true ), 'strict_bool: case sensitive' );
$check( null === Free_Library_Input::strict_bool( 'yes', true ), 'strict_bool: other word' );
$check( null === Free_Library_Input::strict_bool( 1, true ), 'strict_bool: int' );
$check( null === Free_Library_Input::strict_bool( 0, true ), 'strict_bool: zero int' );
$check( null === Free_Library_Input::strict_bool( '', true ), 'strict_bool: empty string' );
$check( null === Free_Library_Input::strict_bool( array(), true ), 'strict_bool: array' );

// bounded_string counts UTF-8 characters and never rewrites the value.
$check( 'abc' === Free_Library_Input::bounded_string( 'abc', 3 ), 'bounded_string: exact budget' );
$check( null === Free_Library_Input::bounded_string( 'abcd', 3 ), 'bounded_string: over budget' );
$check( 'é' === Free_Library_Input::bounded_string( 'é', 1 ), 'bounded_string: characters not bytes' );
$check( null === Free_Library_Input::bounded_string( 'éé', 1 ), 'bounded_string: two characters over one' );
$check( '' === Free_Library_Input::bounded_string( '', 0 ), 'bounded_string: empty allowed' );
$check( null === Free_Library_Input::bounded_string( '', 0, false ), 'bounded_string: empty refused' );
$check( ' a ' === Free_Library_Input::bounded_string( ' a ', 3 ), 'bounded_string: no trimming' );
$check( 'a\\b' === Free_Library_Input::bounded_string( 'a\\b', 3 ), 'bounded_string: no unslashing' );
$check( null === Free_Library_Input::bounded_string( "\xC3", 5 ), 'bounded_string: invalid UTF-8' );
$check( null === Free_Library_Input::bounded_string( 123, 5 ), 'bounded_string: int' );
$check( null === Free_Library_Input::bounded_string( null, 5 ), 'bounded_string: null' );
$check( null === Free_Library_Input::bounded_string( 'a', -1 ), 'bounded_string: negative budget' );

// utc_datetime admits two exact shapes and converts zoned values to UTC.
$check( '2024-01-02 03:04:05' === Free_Library_Input::utc_datetime( '2024-01-02 03:04:05' ), 'utc_datetime: database format is UTC' );
$check( '2024-01-02 03:04:05' === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05Z' ), 'utc_datetime: Z' );
$check( '2024-01-02 01:04:05' === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05+02:00' ), 'utc_datetime: positive offset' );
$check( '2024-01-02 08:34:05' === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05-05:30' ), 'utc_datetime: negative offset' );
$check( '2023-12-31 23:30:00' === Free_Library_Input::utc_datetime( '2024-01-01T00:30:00+01:00' ), 'utc_datetime: date rollover' );
$check( '2024-01-02 03:04:05' === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05.123456Z' ), 'utc_datetime: fractional seconds' );
$check( '2024-01-01 13:04:05' === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05+14:00' ), 'utc_datetime: largest real offset' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05+99:00' ), 'utc_datetime: impossible offset' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02T03:04:05' ), 'utc_datetime: ISO without zone' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02 03:04:05Z' ), 'utc_datetime: mixed shape' );
$check( null === Free_Library_Input::utc_datetime( '2024-02-30 00:00:00' ), 'utc_datetime: impossible day' );
$check( null === Free_Library_Input::utc_datetime( '2024-13-01 00:00:00' ), 'utc_datetime: impossible month' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02 24:00:00' ), 'utc_datetime: impossible hour' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02 03:04:60' ), 'utc_datetime: impossible second' );
$check( null === Free_Library_Input::utc_datetime( 'tomorrow' ), 'utc_datetime: no guessing' );
$check( null === Free_Library_Input::utc_datetime( ' 2024-01-02 03:04:05' ), 'utc_datetime: leading whitespace' );
$check( null === Free_Library_Input::utc_datetime( '2024-01-02' ), 'utc_datetime: date only' );
$check( null === Free_Library_Input::utc_datetime( 1700000000 ), 'utc_datetime: int' );
$check( null === Free_Library_Input::utc_datetime( null ), 'utc_datetime: null' );

// utc_now is the current UTC time in the same admitted shape.
$now = Free_Library_Input::utc_now();
$check( 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $now ), 'utc_now: shape' );
$check( $now === Free_Library_Input::utc_datetime( $now ), 'utc_now: round trip' );
$check( abs( ( new DateTimeImmutable( $now, new DateTimeZone( 'UTC' ) ) )->getTimestamp() - time() ) <= 2, 'utc_now: current' );

if ( array() !== $failures ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}
