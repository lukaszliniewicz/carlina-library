<?php
/**
 * Serves the folder `<log>.tree` as a WebDAV root below `/tree/`.
 *
 * `<log>.password` holds the one password that is accepted (`secret` without it).
 * `<log>.faults` is JSON: `"METHOD path"`, `"path"` or `"*"` to a fault (the method
 * of a listing with its folder's entries is `LIST`, of one without `STAT`), which is
 * a status (`"503"`, `"429:30"` with Retry-After) or `"mutate"`: answer this
 * range and then change the file.
 *
 * `<log>.depth` says what a listing of everything below a folder gets: `all`, `cut` for
 * an answer that breaks off, or `403` for a refusal. Without it such a listing holds one level, as from some servers. In a
 * listing of everything, a folder with a fault is there without what it holds.
 *
 * A folder whose name holds `void` says that it holds 0 bytes; the others say nothing of it.
 * A file whose name holds `weak` has a weak ETag, one with `noetag` none.
 */

$log     = getenv( 'WEBDAV_TEST_LOG' );
$tree    = $log . '.tree';
$asked   = trim( rawurldecode( substr( $path, strlen( '/tree/' ) ) ), '/' );
$target  = '' === $asked ? $tree : $tree . '/' . $asked;
$faults  = is_file( $log . '.faults' ) ? (array) json_decode( (string) file_get_contents( $log . '.faults' ), true ) : array();
$verb    = $method;
if ( 'PROPFIND' === $method ) {
	$verb  = '0' === ( $_SERVER['HTTP_DEPTH'] ?? '1' ) ? 'STAT' : 'LIST';
	$depth = 'infinity' === ( $_SERVER['HTTP_DEPTH'] ?? '1' ) && is_file( $log . '.depth' ) ? (string) file_get_contents( $log . '.depth' ) : '1';
}
$fault   = $faults[ $verb . ' ' . $asked ] ?? $faults[ $method . ' ' . $asked ] ?? $faults[ $asked ] ?? $faults['*'] ?? null;
$allowed = is_file( $log . '.password' ) ? (string) file_get_contents( $log . '.password' ) : 'secret';

if ( ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) !== 'Basic ' . base64_encode( 'reader:' . $allowed ) ) {
	http_response_code( 401 );
	return;
}
if ( 'PROPFIND' === $method && '403' === $depth ) {
	http_response_code( 403 );
	return;
}
if ( null !== $fault && 'mutate' !== $fault ) {
	list( $status, $after ) = explode( ':', $fault . ':' );
	if ( '' !== $after ) {
		header( 'Retry-After: ' . $after );
	}
	http_response_code( (int) $status );
	return;
}
clearstatcache();
if ( ! file_exists( $target ) ) {
	http_response_code( 404 );
	return;
}

$etag_of = static function ( string $file ): ?string {
	$name = basename( $file );
	if ( str_contains( $name, 'noetag' ) ) {
		return null;
	}
	$size = (int) filesize( $file );
	$seed = is_file( $file ) && $size <= 4194304 ? md5_file( $file ) : $size . '-' . filemtime( $file );
	return ( str_contains( $name, 'weak' ) ? 'W/' : '' ) . '"' . md5( $seed ) . '"';
};

if ( 'PROPFIND' === $method ) {
	$entry = static function ( string $file, string $relative ) use ( $etag_of ): string {
		$folder = is_dir( $file );
		$href   = '/tree/' . implode( '/', array_map( 'rawurlencode', '' === $relative ? array() : explode( '/', $relative ) ) ) . ( $folder && '' !== $relative ? '/' : '' );
		$etag   = $folder ? '"folder"' : $etag_of( $file );
		return '<d:response><d:href>' . $href . '</d:href><d:propstat><d:prop>'
			. ( null === $etag ? '' : '<d:getetag>' . htmlspecialchars( $etag ) . '</d:getetag>' )
			. '<d:getlastmodified>' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $file ) ) . ' GMT</d:getlastmodified>'
			. ( str_contains( basename( $file ), 'void' ) ? '<oc:size xmlns:oc="http://owncloud.org/ns">0</oc:size>' : '' )
			. ( $folder ? '<d:resourcetype><d:collection/></d:resourcetype>' : '<d:resourcetype/><d:getcontentlength>' . filesize( $file ) . '</d:getcontentlength>' )
			. '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
	};
	http_response_code( 207 );
	header( 'Content-Type: application/xml' );
	echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:">', $entry( $target, $asked );
	if ( is_dir( $target ) && '0' !== ( $_SERVER['HTTP_DEPTH'] ?? '1' ) ) {
		$list = static function ( string $folder, string $relative ) use ( &$list, $entry, $depth, $faults ): void {
			foreach ( array_diff( (array) scandir( $folder ), array( '.', '..' ) ) as $name ) {
				$path = ltrim( $relative . '/' . $name, '/' );
				echo $entry( $folder . '/' . $name, $path );
				if ( 'all' === $depth && is_dir( $folder . '/' . $name ) && ! isset( $faults[ 'PROPFIND ' . $path ] ) ) {
					$list( $folder . '/' . $name, $path );
				}
			}
		};
		$list( $target, $asked );
	}
	echo 'cut' === $depth ? '<d:response>' : '</d:multistatus>';
	return;
}

$etag = (string) $etag_of( $target );
if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $etag ) {
	http_response_code( 412 );
	return;
}
$size = (int) filesize( $target );
preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
$start = (int) $match[1];
$end   = (int) $match[2] ? min( (int) $match[2], $size - 1 ) : $size - 1;
if ( $start >= $size ) {
	http_response_code( 416 );
	return;
}
http_response_code( 206 );
header( 'ETag: ' . $etag );
header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
header( 'Content-Length: ' . ( $end - $start + 1 ) );
echo file_get_contents( $target, false, null, $start, $end - $start + 1 );
if ( 'mutate' === $fault ) {
	file_put_contents( $target, 'changed', FILE_APPEND );
}
