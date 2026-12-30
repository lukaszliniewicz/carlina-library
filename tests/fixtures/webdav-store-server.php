<?php
/**
 * Router for PHP's built-in server: a WebDAV server that takes files, below `<log>.cloud`.
 *
 * `/remote.php/dav/` is a Nextcloud with the account `keeper`, whose files are also at `/plain/`, as on a server that
 * takes no parts. The password is `app password`, or `password` of the faults. A test steers it through the JSON in `<log>.faults`:
 * `answers` ("METHOD name" to a status, or to `[status, times]`), `ignore_condition`, `short` (a file is kept a byte
 * short), `zeros` (a file is kept in its size, and empty), `appears` (a name is taken while the parts are sent), `late` (the parts are put together, and the answer
 * says that this took too long), `room` (bytes left) and `strangers` (status for a request without a login).
 */

$log    = getenv( 'WEBDAV_TEST_LOG' );
$disk   = $log . '.cloud';
$path   = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$method = $_SERVER['REQUEST_METHOD'];
$faults = is_file( $log . '.faults' ) ? (array) json_decode( (string) file_get_contents( $log . '.faults' ), true ) : array();
file_put_contents( $log, $method . ' ' . $path . ' ' . json_encode( array_intersect_key( $_SERVER, array_flip( array( 'HTTP_DEPTH', 'HTTP_DESTINATION', 'HTTP_IF_NONE_MATCH', 'HTTP_OVERWRITE', 'HTTP_OC_TOTAL_LENGTH' ) ) ), JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT ) . "\n", FILE_APPEND );
foreach ( array( $disk, $disk . '/files', $disk . '/uploads' ) as $folder ) {
	is_dir( $folder ) || mkdir( $folder );
}
clearstatcache();

$place = static function ( string $path ) use ( $disk ): ?string {
	foreach ( array( '/remote.php/dav/files/keeper/' => '/files/', '/plain/' => '/files/', '/remote.php/dav/uploads/keeper/' => '/uploads/' ) as $root => $folder ) {
		if ( str_starts_with( $path, $root ) ) {
			return $disk . $folder . rtrim( rawurldecode( substr( $path, strlen( $root ) ) ), '/' );
		}
	}
	return null;
};
$say   = static function ( int $status ): bool {
	http_response_code( $status );
	return true;
};
$file  = $place( $path );
$name  = rawurldecode( basename( $path ) );
if ( null === $file ) {
	return $say( 404 );
}
if ( ! isset( $_SERVER['HTTP_AUTHORIZATION'] ) && isset( $faults['strangers'] ) ) {
	return $say( $faults['strangers'] );
}
if ( 'Basic ' . base64_encode( 'keeper:' . ( $faults['password'] ?? 'app password' ) ) !== ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) ) {
	return $say( 401 );
}
$fault = $faults['answers'][ $method . ' ' . $name ] ?? $faults['answers'][ $method ] ?? null;
if ( null !== $fault ) {
	list( $status, $times ) = (array) $fault + array( 1 => PHP_INT_MAX );
	$count                  = $log . '.faults.' . md5( $method . $name );
	$seen                   = (int) @file_get_contents( $count );
	if ( $seen < $times ) {
		file_put_contents( $count, (string) ( $seen + 1 ) );
		return $say( $status );
	}
}
$etag   = static fn( string $file ): string => '"' . md5( is_file( $file ) ? $file . md5_file( $file ) : $file ) . '"';
$parent = is_dir( dirname( $file ) );
$there  = file_exists( $file );

switch ( $method ) {
	case 'PROPFIND':
		if ( ! $there ) {
			return $say( 404 );
		}
		$entry = static function ( string $file, string $href ) use ( $etag ): string {
			$folder = is_dir( $file );
			return '<d:response><d:href>' . $href . ( $folder && ! str_ends_with( $href, '/' ) ? '/' : '' ) . '</d:href><d:propstat><d:prop><d:getetag>' . htmlspecialchars( $etag( $file ) ) . '</d:getetag><d:getlastmodified>' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $file ) ) . ' GMT</d:getlastmodified>'
				. ( $folder ? '<d:resourcetype><d:collection/></d:resourcetype>' : '<d:resourcetype/><d:getcontentlength>' . filesize( $file ) . '</d:getcontentlength>' )
				. '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
		};
		$say( 207 );
		header( 'Content-Type: application/xml' );
		echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:">', $entry( $file, $path );
		if ( is_dir( $file ) && '0' !== $_SERVER['HTTP_DEPTH'] ) {
			$names = array_diff( scandir( $file ), array( '.', '..' ) );
			shuffle( $names );
			foreach ( $names as $inside ) {
				echo $entry( $file . '/' . $inside, rtrim( $path, '/' ) . '/' . rawurlencode( $inside ) );
			}
		}
		echo '</d:multistatus>';
		return true;
	case 'MKCOL':
		return $say( ! $parent ? 409 : ( $there ? 405 : ( mkdir( $file ) ? 201 : 500 ) ) );
	case 'DELETE':
		if ( ! $there ) {
			return $say( 404 );
		}
		if ( is_dir( $file ) ) {
			array_map( 'unlink', glob( $file . '/*' ) );
			rmdir( $file );
		} else {
			unlink( $file );
		}
		return $say( 204 );
	case 'PUT':
		if ( ! $parent ) {
			return $say( 409 );
		}
		if ( $there && isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && empty( $faults['ignore_condition'] ) ) {
			return $say( 412 );
		}
		if ( isset( $faults['room'] ) && (int) $_SERVER['CONTENT_LENGTH'] > $faults['room'] ) {
			return $say( 507 );
		}
		$sent = fopen( 'php://input', 'rb' );
		file_put_contents( $file, $sent );
		break;
	case 'MOVE':
		$target = $place( (string) parse_url( $_SERVER['HTTP_DESTINATION'], PHP_URL_PATH ) );
		if ( '.file' !== $name || null === $target || ! is_dir( dirname( $target ) ) || ! $parent ) {
			return $say( 409 );
		}
		if ( ! empty( $faults['appears'] ) ) {
			file_put_contents( $target, 'somebody else' );
		}
		if ( 'F' === $_SERVER['HTTP_OVERWRITE'] && file_exists( $target ) ) {
			return $say( 412 );
		}
		$parts = glob( dirname( $file ) . '/*' );
		$whole = fopen( $disk . '/whole', 'wb' );
		foreach ( $parts as $part ) {
			stream_copy_to_stream( fopen( $part, 'rb' ), $whole );
			unlink( $part );
		}
		fclose( $whole );
		rmdir( dirname( $file ) );
		if ( (int) $_SERVER['HTTP_OC_TOTAL_LENGTH'] !== filesize( $disk . '/whole' ) ) {
			return $say( 400 );
		}
		rename( $disk . '/whole', $target );
		if ( ! empty( $faults['late'] ) ) {
			return $say( 504 );
		}
		$file = $target;
		break;
	case 'GET':
		if ( ! $there || is_dir( $file ) ) {
			return $say( $there ? 405 : 404 );
		}
		if ( ( $_SERVER['HTTP_IF_MATCH'] ?? $etag( $file ) ) !== $etag( $file ) ) {
			return $say( 412 );
		}
		preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
		$size = filesize( $file );
		$from = (int) $match[1];
		$to   = min( (int) $match[2], $size - 1 );
		if ( $from >= $size ) {
			return $say( 416 );
		}
		$say( 206 );
		header( 'ETag: ' . $etag( $file ) );
		header( 'Content-Range: bytes ' . $from . '-' . $to . '/' . $size );
		header( 'Content-Length: ' . ( $to - $from + 1 ) );
		echo file_get_contents( $file, false, null, $from, $to - $from + 1 );
		return true;
	default:
		return $say( 405 );
}
if ( ! empty( $faults['short'] ) && str_starts_with( $file, $disk . '/files/' ) ) {
	$handle = fopen( $file, 'r+b' );
	ftruncate( $handle, max( 0, filesize( $file ) - 1 ) );
	fclose( $handle );
	clearstatcache();
}
if ( ! empty( $faults['zeros'] ) && str_starts_with( $file, $disk . '/files/' ) ) {
	file_put_contents( $file, str_repeat( "\0", (int) filesize( $file ) ) );
}
header( 'ETag: ' . $etag( $file ) );
return $say( $there ? 204 : 201 );
