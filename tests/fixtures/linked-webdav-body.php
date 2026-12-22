<?php
/**
 * The bytes of a file of the linked WebDAV tests: the server sends them and the test expects them.
 */

function linked_webdav_body( string $seed, int $size ): string {
	$unit = $seed . implode( '', range( 'a', 'z' ) );
	return substr( str_repeat( $unit, intdiv( $size, strlen( $unit ) ) + 1 ), 0, $size );
}
