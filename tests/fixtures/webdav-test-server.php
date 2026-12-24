<?php
/**
 * Router for PHP's built-in server: a WebDAV server that misbehaves on request.
 */

$path   = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$method = $_SERVER['REQUEST_METHOD'];
$name   = rawurldecode( basename( rtrim( $path, '/' ) ) );
file_put_contents( getenv( 'WEBDAV_TEST_LOG' ), $method . ' ' . $path . ' cookie=' . ( $_SERVER['HTTP_COOKIE'] ?? '' ) . ' agent=' . ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) . "\n", FILE_APPEND );

// Says what arrived, for the body that the transport sends from a file.
if ( 'upload' === $name || 'upload-slow' === $name ) {
	$sent = (string) file_get_contents( 'php://input' );
	if ( 'upload-slow' === $name ) {
		sleep( 4 );
	}
	echo $method . ' ' . strlen( $sent ) . ' ' . hash( 'sha256', $sent ) . ' ' . ( $_SERVER['HTTP_CONTENT_LENGTH'] ?? '-' ) . ' ' . ( $_SERVER['HTTP_EXPECT'] ?? '-' );
	return true;
}

function dav_entry( string $href, bool $folder, array $extra = array() ): string {
	$extra += array(
		'etag'  => '"e1"',
		'size'  => 12,
		'id'    => '7',
		'mount' => '',
	);
	$props = '<d:getetag>' . htmlspecialchars( $extra['etag'] ) . '</d:getetag><d:getlastmodified>Wed, 20 Jul 2022 05:12:23 GMT</d:getlastmodified>'
		. ( $folder ? '<d:resourcetype><d:collection/></d:resourcetype><oc:size>' . $extra['size'] . '</oc:size>' : '<d:resourcetype/><d:getcontentlength>' . $extra['size'] . '</d:getcontentlength>' )
		. '<oc:fileid>' . $extra['id'] . '</oc:fileid><nc:mount-type>' . $extra['mount'] . '</nc:mount-type>';
	return '<d:response><d:href>' . htmlspecialchars( $href ) . '</d:href><d:propstat><d:prop>' . $props . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
}

function dav_start(): void {
	http_response_code( 207 );
	header( 'Content-Type: application/xml' );
	echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns" xmlns:nc="http://nextcloud.org/ns">';
}

// A Nextcloud and a plain WebDAV server, for connecting.
if ( preg_match( '~\A/(nc|webdav|plain)(/|\z)~', $path ) ) {
	require __DIR__ . '/webdav-test-connect.php';
	return true;
}

$base = '/dav/files/u/';

// Files a test describes, and changes as it goes, in a state file beside the log: reading in place.
if ( str_starts_with( $path, '/dav/linked/' ) ) {
	$state = json_decode( (string) file_get_contents( getenv( 'WEBDAV_TEST_LOG' ) . '.linked' ), true );
	$asked = rawurldecode( rtrim( substr( $path, strlen( '/dav/linked/' ) ), '/' ) );
	$file  = $state['files'][ $asked ] ?? null;
	if ( 'GET' === $method ) {
		file_put_contents( getenv( 'WEBDAV_TEST_LOG' ), 'RANGE ' . ( $_SERVER['HTTP_RANGE'] ?? '' ) . "\n", FILE_APPEND );
	}
	if ( $state['down'] ) {
		http_response_code( $state['down'] );
		header( 'Retry-After: 7' );
		return true;
	}
	$folder = null === $file && ( '' === $asked || array() !== preg_grep( '~\A' . preg_quote( $asked, '~' ) . '/~', array_keys( $state['files'] ) ) );
	if ( null === $file && ! $folder ) {
		http_response_code( 404 );
		return true;
	}
	if ( 'PROPFIND' === $method ) {
		dav_start();
		echo dav_entry( $path, $folder, $folder ? array() : array( 'etag' => $file['etag'], 'size' => $file['size'] ) ) . '</d:multistatus>';
		return true;
	}
	if ( ( $_SERVER['HTTP_IF_MATCH'] ?? $file['etag'] ) !== $file['etag'] ) {
		http_response_code( 412 );
		return true;
	}
	preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
	$start = (int) $match[1];
	$end   = (int) $match[2] ? min( (int) $match[2], $file['size'] - 1 ) : $file['size'] - 1;
	http_response_code( 206 );
	header( 'ETag: ' . $file['etag'] );
	header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $file['size'] );
	require_once __DIR__ . '/linked-webdav-body.php';
	echo substr( linked_webdav_body( $file['seed'], $file['size'] ), $start, $end - $start + 1 );
	return true;
}

// A folder on disk, with faults that a test sets, for the tests of sources on other servers.
if ( str_starts_with( $path, '/tree/' ) ) {
	require __DIR__ . '/webdav-tree-server.php';
	return true;
}

if ( 'redirect' === $name ) {
	header( 'Location: /dav/files/u/elsewhere', true, 302 );
	return true;
}
// As Apache does for a folder asked for without its slash.
if ( 'slashed' === $name && ! str_ends_with( $path, '/' ) ) {
	header( 'Location: ' . $path . '/', true, 301 );
	return true;
}
if ( 'slashed' === $name || 'no-self' === $name ) {
	dav_start();
	echo 'slashed' === $name ? dav_entry( $path, true ) : '', dav_entry( rtrim( $path, '/' ) . '/one.pdf', false ), '</d:multistatus>';
	return true;
}
if ( 'slow' === $name ) {
	http_response_code( 'PROPFIND' === $method ? 207 : 200 );
	header( 'Content-Length: 1000' );
	echo 'x';
	flush();
	sleep( 4 );
	return true;
}
if ( preg_match( '/\Astatus-(\d+)(-after-(.+))?\z/', $name, $match ) ) {
	if ( isset( $match[3] ) ) {
		header( 'Retry-After: ' . ( 'date' === $match[3] ? gmdate( 'D, d M Y H:i:s', time() + 120 ) . ' GMT' : $match[3] ) );
	}
	http_response_code( (int) $match[1] );
	return true;
}
// Nextcloud's two answers of 503, as its version 35 gives them.
if ( 'maintenance' === $name || 'unreadable' === $name ) {
	http_response_code( 503 );
	header( 'Content-Type: application/xml; charset=utf-8' );
	echo '<?xml version="1.0" encoding="utf-8"?><d:error xmlns:d="DAV:" xmlns:s="http://sabredav.org/ns"><s:exception>'
		. ( 'maintenance' === $name ? 'OCA\DAV\Exception\ServerMaintenanceMode' : 'Sabre\DAV\Exception\ServiceUnavailable' ) . '</s:exception></d:error>';
	return true;
}
if ( 'large' === $name ) {
	// No Content-Length: only counting the bytes can stop this.
	for ( $i = 0; $i < 512; $i++ ) {
		echo str_repeat( 'x', 65536 );
		flush();
	}
	return true;
}
if ( 'gzip' === $name || 'broken-gzip' === $name ) {
	header( 'Content-Encoding: gzip' );
	echo 'gzip' === $name ? gzencode( 'hello' ) : substr( gzencode( str_repeat( 'hello', 9999 ) ), 0, 40 ) . 'not gzip';
	return true;
}
if ( 'echo' === $name ) {
	header( 'Set-Cookie: session=1' );
	header( 'X-Mixed-Case: yes' );
	echo 'hello';
	return true;
}

if ( 'PROPFIND' === $method ) {
	$depth = (int) ( $_SERVER['HTTP_DEPTH'] ?? 1 );
	if ( $base === $path ) {
		dav_start();
		echo dav_entry( $base, true, array( 'etag' => '"root"' ) );
		if ( $depth ) {
			echo dav_entry( $base . 'sub/', true, array( 'mount' => 'external' ) );
		}
		echo '</d:multistatus>';
		return true;
	}
	switch ( $name ) {
		case 'sub':
			dav_start();
			echo dav_entry( $base . 'sub/', true );
			echo dav_entry( $base . 'sub/file.bin', false, array( 'size' => 4096, 'etag' => '"file"' ) );
			break;
		case 'plain':
			dav_start();
			echo dav_entry( $base . 'plain', false );
			break;
		case 'folder one':
			dav_start();
			// Absolute URL, lower-case escapes, a literal plus and a decomposed accent.
			echo dav_entry( 'http://elsewhere.invalid' . $base . 'folder%20one/', true );
			echo dav_entry( 'http://elsewhere.invalid' . $base . 'folder%20one/a+b%20%c3%a9.pdf', false, array( 'etag' => 'W/"weak"' ) );
			echo dav_entry( $base . 'folder%20one/e%CC%81', false );
			echo dav_entry( $base . 'folder%20one/100%2525', false );
			echo '<d:response><d:href>' . $base . 'folder%20one/bare</d:href><d:propstat><d:prop><d:resourcetype/></d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat><d:propstat><d:prop><d:getetag>"no"</d:getetag><oc:fileid/></d:prop><d:status>HTTP/1.1 404 Not Found</d:status></d:propstat></d:response>';
			break;
		case 'hostile':
			dav_start();
			echo dav_entry( $base . 'hostile/', true );
			foreach ( array( 'hostile/..', 'hostile/%2e%2e', 'hostile/.', 'hostile/a%2Fb', 'hostile/a%00b', 'hostile/a%0Ab', 'hostile/%FF', 'hostile//', 'hostile/deep/er', 'other/file', 'hostile/../secret', 'hostile/q?x=1', 'hostile/h#1' ) as $bad ) {
				echo dav_entry( $base . $bad, false );
			}
			echo dav_entry( 'relative/file', false );
			echo dav_entry( '/elsewhere/hostile/file', false );
			echo '<d:response><d:href>' . $base . 'hostile/gone</d:href><d:status>HTTP/1.1 404 Not Found</d:status></d:response>';
			echo dav_entry( $base . 'hostile/good', false );
			break;
		case 'many':
			dav_start();
			echo dav_entry( $base . 'many/', true );
			for ( $i = 0; $i < 20000; $i++ ) {
				echo dav_entry( $base . 'many/file-' . $i . '-' . str_repeat( 'n', 100 ) . '.pdf', false, array( 'id' => (string) $i ) );
			}
			break;
		case 'broken':
			dav_start();
			echo dav_entry( $base . 'broken/', true ) . dav_entry( $base . 'broken/one', false ) . '<d:response><d:href>';
			return true;
		case 'html':
			http_response_code( 207 );
			echo '<html><body>Log in</body></html>';
			return true;
		case 'bomb':
			http_response_code( 207 );
			echo '<?xml version="1.0"?><!DOCTYPE d [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;&a;&a;"><!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;&b;&b;">]><d:multistatus xmlns:d="DAV:"><d:response><d:href>' . $base . 'bomb/&c;</d:href></d:response></d:multistatus>';
			return true;
		case 'external':
			http_response_code( 207 );
			$target = 'http://' . $_SERVER['HTTP_HOST'] . '/leaked';
			echo '<?xml version="1.0"?><!DOCTYPE d SYSTEM "' . $target . '-dtd" [<!ENTITY x SYSTEM "' . $target . '">]><d:multistatus xmlns:d="DAV:"><d:response><d:href>&x;</d:href></d:response></d:multistatus>';
			return true;
		case 'ok-200':
			echo 'not a multistatus';
			return true;
		default:
			http_response_code( 404 );
			return true;
	}
	echo '</d:multistatus>';
	return true;
}

// GET of a 4096-byte file, with the faults named by the last segment.
$data   = substr( str_repeat( implode( '', range( 'a', 'z' ) ), 200 ), 0, 'one-byte' === $name ? 1 : 4096 );
$etag   = '"file"';
$length = strlen( $data );
if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $etag && 'ignores-if-match' !== $name ) {
	http_response_code( 412 );
	return true;
}
if ( 'whole' === $name ) {
	header( 'ETag: ' . $etag );
	header( 'Content-Length: ' . ( 512 * 65536 ) );
	for ( $i = 0; $i < 512; $i++ ) {
		echo str_repeat( 'x', 65536 );
		flush();
	}
	return true;
}
preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
$start = (int) $match[1];
// As sabre/dav: a last byte of 0 means the end of the file.
$end = (int) $match[2] ? min( (int) $match[2], $length - 1 ) : $length - 1;
if ( 'unsatisfiable' === $name || $start >= $length ) {
	http_response_code( 416 );
	return true;
}
http_response_code( 206 );
if ( 'no-etag' !== $name ) {
	header( 'ETag: ' . ( 'other-etag' === $name ? '"new"' : $etag ) );
}
if ( 'encoded' === $name ) {
	header( 'Content-Encoding: gzip' );
}
header( 'Content-Range: bytes ' . ( 'wrong-range' === $name ? $start + 1 : $start ) . '-' . $end . '/' . $length );
echo substr( $data, $start, 'short' === $name ? $end - $start : $end - $start + 1 );
return true;
