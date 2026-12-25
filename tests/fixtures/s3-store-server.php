<?php
/**
 * The writable buckets of s3-test-server.php, which has checked the signature.
 *
 * Objects are files below the server's log. A test steers the server through the
 * JSON file beside the log: `refuse_condition` (status for `If-None-Match`),
 * `ignore_condition`, `fail_part` ({number, times, status, code}), `fail`
 * ({method, status, code}), `complete_error` (code sent inside a 200),
 * `appears` (the key is taken while the parts are sent), `short` (an object is
 * stored a byte short), `strangers` (status for an unsigned request) and
 * `page_size`.
 */

$log    = getenv( 'WEBDAV_TEST_LOG' );
$dir    = $log . '.store';
$faults = is_file( $log . '.faults' ) ? (array) json_decode( (string) file_get_contents( $log . '.faults' ), true ) : array();
is_dir( $dir ) || mkdir( $dir );

$split  = explode( '/', substr( $raw_path, 1 ), 2 );
$bucket = $split[0];
$key    = rawurldecode( $split[1] ?? '' );
$query  = array();
foreach ( '' === $raw_query ? array() : explode( '&', $raw_query ) as $pair ) {
	list( $name, $value )           = explode( '=', $pair, 2 ) + array( 1 => '' );
	$query[ rawurldecode( $name ) ] = rawurldecode( $value );
}
$object = static fn( string $name ): string => $dir . '/' . $bucket . '-' . sha1( $name );
$signed = isset( $_SERVER['HTTP_AUTHORIZATION'] );

// Only the public bucket hands an object to a stranger.
if ( ! $signed && ( isset( $faults['strangers'] ) || 'public-store' !== $bucket ) ) {
	return s3_error( (int) ( $faults['strangers'] ?? 403 ), $faults['strangers_code'] ?? 'AccessDenied' );
}
if ( isset( $faults['fail'] ) && $faults['fail']['method'] === $method && ! isset( $query['list-type'] ) ) {
	return s3_error( (int) $faults['fail']['status'], $faults['fail']['code'] );
}

$sent = '';
if ( 'PUT' === $method || 'POST' === $method ) {
	$sent = (string) file_get_contents( 'php://input' );
	if ( hash( 'sha256', $sent ) !== ( $_SERVER['HTTP_X_AMZ_CONTENT_SHA256'] ?? '' ) ) {
		return s3_error( 400, 'XAmzContentSHA256Mismatch' );
	}
}

$condition = isset( $_SERVER['HTTP_IF_NONE_MATCH'] );
if ( $condition && isset( $faults['refuse_condition'] ) ) {
	return s3_error( (int) $faults['refuse_condition'], 'NotImplemented' );
}
$condition = $condition && empty( $faults['ignore_condition'] );
$store     = static function ( string $name, string $from ) use ( $object, $faults ): string {
	rename( $from, $object( $name ) );
	if ( ! empty( $faults['short'] ) ) {
		$handle = fopen( $object( $name ), 'r+b' );
		ftruncate( $handle, max( 0, filesize( $object( $name ) ) - 1 ) );
		fclose( $handle );
		clearstatcache();
	}
	file_put_contents( $object( $name ) . '.key', $name );
	return '"' . md5_file( $object( $name ) ) . '"';
};

if ( 'GET' === $method && isset( $query['list-type'] ) ) {
	$keys = array();
	foreach ( glob( $dir . '/' . $bucket . '-*.key' ) as $file ) {
		$name = (string) file_get_contents( $file );
		if ( str_starts_with( $name, $query['prefix'] ?? '' ) && strcmp( $name, $query['start-after'] ?? '' ) > 0 ) {
			$keys[] = $name;
		}
	}
	sort( $keys, SORT_STRING );
	$most = min( (int) ( $query['max-keys'] ?? 1000 ), (int) ( $faults['page_size'] ?? 1000 ) );
	$xml  = '';
	foreach ( array_slice( $keys, 0, $most ) as $name ) {
		$xml .= '<Contents><Key>' . str_replace( '%2F', '/', urlencode( $name ) ) . '</Key><LastModified>2022-07-20T05:12:23.456Z</LastModified><ETag>&quot;' . md5_file( $object( $name ) ) . '&quot;</ETag><Size>' . filesize( $object( $name ) ) . '</Size></Contents>';
	}
	header( 'Content-Type: application/xml' );
	echo '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult>' . $xml . '<IsTruncated>' . ( count( $keys ) > $most ? 'true' : 'false' ) . '</IsTruncated><EncodingType>url</EncodingType></ListBucketResult>';
	return true;
}

if ( 'POST' === $method && isset( $query['uploads'] ) ) {
	$id = 'up+' . bin2hex( random_bytes( 6 ) ) . '/=';
	mkdir( $dir . '/upload-' . sha1( $id ) );
	echo '<?xml version="1.0"?><InitiateMultipartUploadResult><UploadId>' . $id . '</UploadId></InitiateMultipartUploadResult>';
	return true;
}
if ( isset( $query['uploadId'] ) ) {
	$parts = $dir . '/upload-' . sha1( $query['uploadId'] );
	if ( ! is_dir( $parts ) ) {
		return s3_error( 404, 'NoSuchUpload' );
	}
	$drop = static function () use ( $parts ): void {
		array_map( 'unlink', glob( $parts . '/*' ) );
		rmdir( $parts );
	};
	if ( 'DELETE' === $method ) {
		$drop();
		http_response_code( 204 );
		return true;
	}
	if ( 'PUT' === $method ) {
		$number = (int) $query['partNumber'];
		$fault  = $faults['fail_part'] ?? null;
		if ( $fault && $fault['number'] === $number ) {
			$count = (int) @file_get_contents( $parts . '/failures' );
			if ( $count < $fault['times'] ) {
				file_put_contents( $parts . '/failures', $count + 1 );
				return s3_error( $fault['status'], $fault['code'] );
			}
		}
		file_put_contents( $parts . '/' . $number, $sent );
		header( 'ETag: "' . md5( $sent ) . '"' );
		return true;
	}
	if ( isset( $faults['appears'] ) ) {
		file_put_contents( $object( $key ), 'somebody else' );
		file_put_contents( $object( $key ) . '.key', $key );
	}
	if ( $condition && is_file( $object( $key ) ) ) {
		return s3_error( 412, 'PreconditionFailed' );
	}
	if ( isset( $faults['complete_error'] ) ) {
		header( 'Content-Type: application/xml' );
		echo "  \n" . '<?xml version="1.0"?><Error><Code>' . $faults['complete_error'] . '</Code></Error>';
		return true;
	}
	preg_match_all( '~<PartNumber>(\d+)</PartNumber><ETag>([^<]+)</ETag>~', $sent, $listed, PREG_SET_ORDER );
	$whole = $parts . '/whole';
	$out   = fopen( $whole, 'wb' );
	foreach ( $listed as $part ) {
		$file = $parts . '/' . $part[1];
		if ( ! is_file( $file ) || '"' . md5_file( $file ) . '"' !== html_entity_decode( $part[2], ENT_QUOTES | ENT_XML1 ) ) {
			return s3_error( 400, 'InvalidPart' );
		}
		$in = fopen( $file, 'rb' );
		stream_copy_to_stream( $in, $out );
		fclose( $in );
	}
	fclose( $out );
	$etag = $store( $key, $whole );
	$drop();
	echo '<?xml version="1.0"?><CompleteMultipartUploadResult><ETag>' . htmlspecialchars( $etag ) . '</ETag></CompleteMultipartUploadResult>';
	return true;
}

if ( 'PUT' === $method ) {
	if ( $condition && is_file( $object( $key ) ) ) {
		return s3_error( 412, 'PreconditionFailed' );
	}
	$temporary = $dir . '/new-' . bin2hex( random_bytes( 6 ) );
	file_put_contents( $temporary, $sent );
	header( 'ETag: ' . $store( $key, $temporary ) );
	return true;
}
if ( 'DELETE' === $method ) {
	if ( ! is_file( $object( $key ) ) ) {
		return s3_error( 404, 'NoSuchKey' );
	}
	unlink( $object( $key ) );
	unlink( $object( $key ) . '.key' );
	http_response_code( 204 );
	return true;
}

if ( ! is_file( $object( $key ) ) ) {
	return s3_error( 404, 'NoSuchKey' );
}
$data = (string) file_get_contents( $object( $key ) );
$etag = '"' . md5( $data ) . '"';
header( 'ETag: ' . $etag );
if ( 'HEAD' === $method ) {
	header( 'Content-Length: ' . strlen( $data ) );
	header( 'Last-Modified: Wed, 20 Jul 2022 05:12:23 GMT' );
	return true;
}
if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $etag ) {
	return s3_error( 412, 'PreconditionFailed' );
}
if ( 1 === preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $range ) ) {
	if ( (int) $range[1] >= strlen( $data ) ) {
		return s3_error( 416, 'InvalidRange' );
	}
	$end = min( (int) $range[2], strlen( $data ) - 1 );
	http_response_code( 206 );
	header( 'Content-Range: bytes ' . $range[1] . '-' . $end . '/' . strlen( $data ) );
	echo substr( $data, (int) $range[1], $end - (int) $range[1] + 1 );
	return true;
}
echo $data;
return true;
