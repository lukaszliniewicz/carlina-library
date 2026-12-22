<?php
/**
 * The buckets of the source tests, required by s3-test-server.php once the signature holds.
 *
 * `tree` holds the files of `<log>.tree`, each named by its key, percent-encoded, so
 * that a key `a` and a key `a/b` can both be there. Its ETag is the MD5 of the bytes;
 * a key listed in `<log>.parts` gets the ETag of an upload in parts instead.
 *
 * `<log>.faults` is JSON. Its names are `"LIST prefix"`, `"HEAD key"`, `"GET key"`,
 * `"later"` (a listing that goes on from somewhere), `"key <access key>"` and `"*"`.
 * A fault is a status with an S3 error code (`"403 AccessDenied"`, `"503 SlowDown:30"`
 * with Retry-After), `cut` for a listing that breaks off, `again` for a listing that
 * starts from the top whatever is asked, or `mutate`: answer this range and then
 * change the file. `"path"` faults every request that names the bucket in the path,
 * `"ranges"` sends whole files and `"if-match"` ignores the condition.
 *
 * `linked` serves what `<log>.linked` says, as webdav-test-server.php does for
 * the linked-file test, and logs `PROPFIND` for a HEAD.
 */

$log = getenv( 'WEBDAV_TEST_LOG' );

if ( ! $virtual && 'linked' === $parts[0] ) {
	$state = json_decode( (string) file_get_contents( $log . '.linked' ), true );
	$asked = rawurldecode( $parts[1] ?? '' );
	if ( 'GET' !== $method || isset( $_GET['list-type'] ) ) {
		if ( 'HEAD' === $method ) {
			file_put_contents( $log, "PROPFIND {$asked}\n", FILE_APPEND );
		}
	} else {
		file_put_contents( $log, "GET {$asked}\nRANGE " . ( $_SERVER['HTTP_RANGE'] ?? '' ) . "\n", FILE_APPEND );
	}
	if ( $state['down'] ) {
		http_response_code( (int) $state['down'] );
		if ( 503 === (int) $state['down'] ) {
			header( 'Retry-After: 7' );
		}
		return;
	}
	if ( isset( $_GET['list-type'] ) ) {
		$under = array_filter( array_keys( $state['files'] ), static fn( $key ): bool => str_starts_with( $key, (string) $_GET['prefix'] ) );
		header( 'Content-Type: application/xml' );
		echo '<ListBucketResult>';
		foreach ( array_slice( $under, 0, 1 ) as $key ) {
			echo '<Contents><Key>' . htmlspecialchars( $key ) . '</Key><Size>1</Size></Contents>';
		}
		echo '<IsTruncated>false</IsTruncated></ListBucketResult>';
		return;
	}
	if ( ! isset( $state['files'][ $asked ] ) ) {
		return s3_error( 404, 'NoSuchKey' );
	}
	$file = $state['files'][ $asked ];
	if ( 'HEAD' === $method ) {
		header( 'ETag: ' . $file['etag'] );
		header( 'Content-Length: ' . $file['size'] );
		header( 'Last-Modified: Wed, 20 Jul 2022 05:12:23 GMT' );
		return;
	}
	if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $file['etag'] ) {
		return s3_error( 412, 'PreconditionFailed' );
	}
	preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
	$start = (int) $match[1];
	$end   = min( (int) $match[2], $file['size'] - 1 );
	http_response_code( 206 );
	header( 'ETag: ' . $file['etag'] );
	header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $file['size'] );
	require_once __DIR__ . '/linked-webdav-body.php';
	echo substr( linked_webdav_body( $file['seed'], $file['size'] ), $start, $end - $start + 1 );
	return;
}

$tree   = $log . '.tree';
$faults = is_file( $log . '.faults' ) ? (array) json_decode( (string) file_get_contents( $log . '.faults' ), true ) : array();
$in     = $virtual ? substr( $raw_path, 1 ) : ( $parts[1] ?? '' );
$asked  = rawurldecode( $in );
$query  = array();
foreach ( $pairs as $pair ) {
	list( $name, $value )           = explode( '=', $pair, 2 ) + array( 1 => '' );
	$query[ rawurldecode( $name ) ] = rawurldecode( $value );
}
$listing = isset( $query['list-type'] );
$verb    = $listing ? 'LIST ' . rtrim( $query['prefix'], '/' ) : $method . ' ' . $asked;
$later   = $listing && ( isset( $query['start-after'] ) || isset( $query['continuation-token'] ) ) ? ( $faults['later'] ?? null ) : null;
$fault   = $faults[ 'key ' . $key_id ] ?? ( $virtual ? null : ( $faults['path'] ?? null ) ) ?? $later ?? $faults[ $verb ] ?? $faults['*'] ?? null;
if ( null !== $fault && ! in_array( $fault, array( 'cut', 'again', 'mutate' ), true ) ) {
	list( $said, $after ) = explode( ':', $fault . ':' );
	list( $status, $code ) = explode( ' ', $said . ' ' );
	if ( '' !== $after ) {
		header( 'Retry-After: ' . $after );
	}
	if ( 'HEAD' === $method ) {
		http_response_code( (int) $status );
		return;
	}
	return s3_error( (int) $status, $code );
}

$files = array();
foreach ( is_dir( $tree ) ? array_diff( (array) scandir( $tree ), array( '.', '..' ) ) : array() as $name ) {
	$files[ rawurldecode( $name ) ] = $tree . '/' . $name;
}
ksort( $files, SORT_STRING );
$parted  = is_file( $log . '.parts' ) ? (array) file( $log . '.parts', FILE_IGNORE_NEW_LINES ) : array();
$etag_of = static function ( string $key, string $file ) use ( $parted ): string {
	return '"' . md5_file( $file ) . ( in_array( $key, $parted, true ) ? '-2' : '' ) . '"';
};
clearstatcache();

if ( $listing ) {
	if ( 'NOLIST' === $key_id ) {
		return s3_error( 403, 'AccessDenied' );
	}
	$encode = static fn( string $text ): string => str_replace( '%2F', '/', urlencode( $text ) );
	$prefix = $query['prefix'];
	$after  = isset( $query['continuation-token'] ) ? (string) base64_decode( $query['continuation-token'] ) : ( $query['start-after'] ?? '' );
	if ( 'again' === $fault ) {
		$after = '';
	}
	$maximum = min( 1000, (int) ( $query['max-keys'] ?? 1000 ) );
	$inside  = '';
	$count   = 0;
	$last    = '';
	$group   = '';
	$more    = '';
	foreach ( $files as $key => $file ) {
		$key = (string) $key;
		if ( ! str_starts_with( $key, $prefix ) || strcmp( $key, $after ) <= 0 || ( '' !== $group && str_starts_with( $key, $group ) ) ) {
			continue;
		}
		if ( $count === $maximum ) {
			$more = base64_encode( $last );
			break;
		}
		++$count;
		$slash = isset( $query['delimiter'] ) ? strpos( $key, '/', strlen( $prefix ) ) : false;
		if ( false === $slash ) {
			$inside .= '<Contents><Key>' . $encode( $key ) . '</Key><LastModified>' . gmdate( 'Y-m-d\TH:i:s.000\Z', (int) filemtime( $file ) ) . '</LastModified><ETag>' . htmlspecialchars( $etag_of( $key, $file ) ) . '</ETag><Size>' . filesize( $file ) . '</Size></Contents>';
			$last    = $key;
		} else {
			$group   = substr( $key, 0, $slash + 1 );
			$last    = $group . "\xff";
			$inside .= '<CommonPrefixes><Prefix>' . $encode( $group ) . '</Prefix></CommonPrefixes>';
		}
	}
	header( 'Content-Type: application/xml' );
	echo '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult>' . $inside;
	if ( 'cut' === $fault ) {
		return;
	}
	echo '<IsTruncated>' . ( '' === $more ? 'false' : 'true' ) . '</IsTruncated>' . ( '' === $more ? '' : '<NextContinuationToken>' . $more . '</NextContinuationToken>' ) . '<EncodingType>url</EncodingType></ListBucketResult>';
	return;
}

if ( 'LISTONLY' === $key_id ) {
	return s3_error( 403, 'AccessDenied' );
}
if ( ! isset( $files[ $asked ] ) ) {
	if ( 'HEAD' === $method ) {
		http_response_code( 404 );
		return;
	}
	return s3_error( 404, 'NoSuchKey' );
}
$file = $files[ $asked ];
$etag = $etag_of( $asked, $file );
$size = (int) filesize( $file );
if ( 'HEAD' === $method ) {
	header( 'ETag: ' . $etag );
	header( 'Content-Length: ' . $size );
	header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $file ) ) . ' GMT' );
	return;
}
if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $etag && ! isset( $faults['if-match'] ) ) {
	return s3_error( 412, 'PreconditionFailed' );
}
header( 'ETag: ' . $etag );
if ( isset( $faults['ranges'] ) ) {
	echo file_get_contents( $file );
	return;
}
preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
$start = (int) $match[1];
$end   = min( (int) $match[2], $size - 1 );
if ( $start >= $size ) {
	return s3_error( 416, 'InvalidRange' );
}
http_response_code( 206 );
header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
header( 'Content-Length: ' . ( $end - $start + 1 ) );
echo file_get_contents( $file, false, null, $start, $end - $start + 1 );
if ( 'mutate' === $fault ) {
	file_put_contents( $file, 'changed', FILE_APPEND );
}
