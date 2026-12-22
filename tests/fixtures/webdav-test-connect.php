<?php
/**
 * Part of the test server: what connecting needs.
 *
 * `/nc` is a Nextcloud with Login Flow v2, `/webdav` any other WebDAV server
 * and `/plain` a web site. A test steers it with files beside the log: `.grant`
 * holds the app password that the next poll hands out, `.no-ranges` makes it
 * send whole files, `.busy` puts the account's folder into maintenance. A
 * revoked password is noted in `.revoked` as its hash.
 *
 * Included by the router, whose `$path` and `$method` it reads.
 */

$flag     = static fn( string $name ): string => getenv( 'WEBDAV_TEST_LOG' ) . '.' . $name;
$origin   = 'http://' . $_SERVER['HTTP_HOST'];
$password = (string) ( $_SERVER['PHP_AUTH_PW'] ?? '' );
$known    = in_array( $password, array( 'app-pass-one', 'app-pass-two' ), true );
$json     = static function ( array $body ): void {
	header( 'Content-Type: application/json' );
	echo json_encode( $body );
};

if ( str_starts_with( $path, '/plain' ) ) {
	http_response_code( 200 );
	echo '<html>A web site.</html>';
	return;
}
if ( str_ends_with( $path, '/index.php/login/v2' ) ) {
	if ( ! str_starts_with( $path, '/nc/' ) ) {
		http_response_code( 404 );
		return;
	}
	$to = str_starts_with( $path, '/nc/elsewhere/' ) ? 'http://elsewhere.invalid' : $origin;
	$json(
		array(
			'poll'  => array(
				'token'    => 'poll-secret-token',
				'endpoint' => $to . '/nc/login/v2/poll',
			),
			'login' => $to . '/nc/login/v2/flow/abc',
		)
	);
	return;
}
if ( '/nc/login/v2/poll' === $path ) {
	if ( ! is_file( $flag( 'grant' ) ) ) {
		http_response_code( 404 );
		return;
	}
	$granted = (string) file_get_contents( $flag( 'grant' ) );
	unlink( $flag( 'grant' ) );
	$json(
		array(
			'server'      => $origin . '/nc',
			'loginName'   => 'ann@example.org',
			'appPassword' => $granted,
		)
	);
	return;
}
if ( ! $known ) {
	http_response_code( 401 );
	return;
}
if ( '/nc/ocs/v2.php/cloud/user' === $path ) {
	$json( array( 'ocs' => array( 'data' => array( 'id' => 'ann' ) ) ) );
	return;
}
if ( '/nc/ocs/v2.php/core/apppassword' === $path ) {
	file_put_contents( $flag( 'revoked' ), hash( 'sha256', $password ) . "\n", FILE_APPEND );
	return;
}

$root = str_starts_with( $path, '/webdav' ) ? '/webdav/' : '/nc/remote.php/dav/files/ann/';
if ( ! str_starts_with( $path . '/', $root ) ) {
	http_response_code( 405 );
	return;
}
if ( is_file( $flag( 'busy' ) ) ) {
	http_response_code( 503 );
	header( 'Retry-After: 30' );
	return;
}
// Folders end in a slash.
$tree = array( '', 'Music/', 'books 10/', 'Books/', 'Books/Shelf/', 'Books/novel.epub', 'Books 2/', 'note.txt' );
$at   = trim( rawurldecode( (string) substr( $path, strlen( $root ) ) ), '/' );
if ( 'PROPFIND' === $method ) {
	$self = in_array( '' === $at ? '' : $at . '/', $tree, true ) ? ( '' === $at ? '' : $at . '/' ) : ( in_array( $at, $tree, true ) ? $at : null );
	if ( null === $self ) {
		http_response_code( 404 );
		return;
	}
	$href = static fn( string $item ): string => $root . str_replace( '%2F', '/', rawurlencode( $item ) );
	dav_start();
	echo dav_entry( $href( $self ), '' === $self || str_ends_with( $self, '/' ) );
	foreach ( (int) ( $_SERVER['HTTP_DEPTH'] ?? 1 ) ? $tree : array() as $item ) {
		if ( $item !== $self && str_starts_with( $item, $self ) && ! str_contains( rtrim( substr( $item, strlen( $self ) ), '/' ), '/' ) ) {
			echo dav_entry( $href( $item ), str_ends_with( $item, '/' ) );
		}
	}
	echo '</d:multistatus>';
	return;
}
if ( is_file( $flag( 'no-ranges' ) ) ) {
	echo 'twelve bytes';
	return;
}
if ( '"e1"' !== ( $_SERVER['HTTP_IF_MATCH'] ?? '"e1"' ) ) {
	http_response_code( 412 );
	return;
}
http_response_code( 206 );
header( 'ETag: "e1"' );
header( 'Content-Range: bytes 0-1/12' );
echo 'tw';
