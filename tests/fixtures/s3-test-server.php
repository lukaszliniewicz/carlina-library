<?php
/**
 * Router for PHP's built-in server: S3-compatible storage that misbehaves on request.
 *
 * It checks each signature against the request line as it arrived. The bucket
 * `books` is the client's test bed; `tree` (also as `tree.` before the host) and
 * `linked` are the buckets of the source tests, in s3-tree-server.php. `store` and
 * `public-store` can be written to, in s3-store-server.php.
 */

const S3_REGION  = 'eu-test-1';
const S3_SECRETS = array(
	'AKIDTEST'  => 'test+secret/key',
	'NOLIST'    => 'test+secret/key',
	'LISTONLY'  => 'test+secret/key',
	'AKIDNEW'   => 'test+secret/key',
);

$uri    = (string) $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];
list( $raw_path, $raw_query ) = explode( '?', $uri, 2 ) + array( 1 => '' );
// The linked-file test reads a log of its own making.
if ( ! str_starts_with( $raw_path, '/linked' ) ) {
	file_put_contents( getenv( 'WEBDAV_TEST_LOG' ), $method . ' ' . $uri . ' range=' . ( $_SERVER['HTTP_RANGE'] ?? '' ) . "\n", FILE_APPEND );
}

/** An error as S3 gives it; a HEAD gets the status alone. */
function s3_error( int $status, string $code, string $extra = '' ): bool {
	http_response_code( $status );
	header( 'Content-Type: application/xml' );
	// Real servers quote the request here, key id and all.
	echo '<?xml version="1.0" encoding="UTF-8"?><Error><Code>' . $code . '</Code><Message>' . htmlspecialchars( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) . '</Message>' . $extra . '</Error>';
	return true;
}

// What a writable bucket says to a request without a signature.
if ( 1 === preg_match( '~\A/(?:public-)?store/~', $raw_path ) && ! isset( $_SERVER['HTTP_AUTHORIZATION'] ) && 'GET' === $method ) {
	require __DIR__ . '/s3-store-server.php';
	return true;
}

// Signature.
if ( 1 !== preg_match( '~\AAWS4-HMAC-SHA256 Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request,SignedHeaders=([^,]+),Signature=([0-9a-f]{64})\z~', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $auth ) ) {
	return s3_error( 403, 'AccessDenied' );
}
list( , $key_id, $day, $region, $signed, $signature ) = $auth;
if ( ! isset( S3_SECRETS[ $key_id ] ) ) {
	return s3_error( 403, 'InvalidAccessKeyId' );
}
if ( S3_REGION !== $region ) {
	return s3_error( 400, 'AuthorizationHeaderMalformed', '<Region>' . S3_REGION . '</Region>' );
}
$pairs = '' === $raw_query ? array() : explode( '&', $raw_query );
usort( $pairs, static fn( $a, $b ) => strcmp( explode( '=', $a )[0], explode( '=', $b )[0] ) );
$lines = '';
foreach ( explode( ';', $signed ) as $name ) {
	$lines .= $name . ':' . ( $_SERVER[ 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) ) ] ?? '' ) . "\n";
}
$canonical = implode( "\n", array( $method, $raw_path, implode( '&', $pairs ), $lines, $signed, $_SERVER['HTTP_X_AMZ_CONTENT_SHA256'] ?? '' ) );
$date      = $_SERVER['HTTP_X_AMZ_DATE'] ?? '';
$hmac      = 'AWS4' . S3_SECRETS[ $key_id ];
foreach ( array( $day, $region, 's3', 'aws4_request' ) as $part ) {
	$hmac = hash_hmac( 'sha256', $part, $hmac, true );
}
if ( hash_hmac( 'sha256', "AWS4-HMAC-SHA256\n{$date}\n{$day}/{$region}/s3/aws4_request\n" . hash( 'sha256', $canonical ), $hmac ) !== $signature ) {
	return s3_error( 403, 'SignatureDoesNotMatch' );
}
$at = DateTimeImmutable::createFromFormat( 'Ymd\THis\Z', $date, new DateTimeZone( 'UTC' ) );
if ( ! $at || abs( $at->getTimestamp() - time() ) > 900 ) {
	return s3_error( 403, 'RequestTimeTooSkewed' );
}

$parts = explode( '/', substr( $raw_path, 1 ), 2 );
// Virtual-hosted style: the bucket is in front of the host. A storage may also be called like that itself.
$virtual = str_starts_with( (string) $_SERVER['HTTP_HOST'], 'tree.' ) && 'tree' !== $parts[0];
if ( $virtual || 'tree' === $parts[0] || 'linked' === $parts[0] ) {
	require __DIR__ . '/s3-tree-server.php';
	return true;
}
if ( 'store' === $parts[0] || 'public-store' === $parts[0] ) {
	require __DIR__ . '/s3-store-server.php';
	return true;
}
if ( 'books' !== $parts[0] ) {
	return s3_error( 404, 'NoSuchBucket' );
}
$key   = rawurldecode( $parts[1] ?? '' );
$query = array();
foreach ( $pairs as $pair ) {
	list( $name, $value )           = explode( '=', $pair, 2 ) + array( 1 => '' );
	$query[ rawurldecode( $name ) ] = rawurldecode( $value );
}

// The bucket: size by key.
$objects = array(
	'novel.bin'                  => 4096,
	'one-byte'                   => 1,
	'shelf/'                     => 0,
	'shelf/a.pdf'                => 12,
	'shelf/deep/b.pdf'           => 12,
	'marker-only/'               => 0,
	// Names to be kept byte for byte.
	'odd/a b+c%20~.pdf'          => 12,
	"odd/\u{e9} e\u{301} \u{65e5}\u{672c}.pdf" => 12,
	'odd/!"#$&\'()*,:;=?@[]^`{|}<>.txt' => 12,
	'odd/100%/x'                 => 12,
	'odd/marker/'                => 0,
	// Names that cannot be paths.
	'odd//double'                => 12,
	'odd/./dot'                  => 12,
	'odd/../up'                  => 12,
	'odd/full/'                  => 12,
	"odd/control\x01"            => 12,
	"odd/latin\xe9"              => 12,
	'odd/back\\slash'            => 12,
);
foreach ( array( 'whole', 'wrong-range', 'short', 'changing', 'no-etag', 'weak', 'unsatisfiable', 'ignores-if-match', 'endless-body', 'archived', 'denied', 'slowdown', 'html-gone', 'encoded', 'moved', 'broken-server', 'temporary', 'bad-request' ) as $fault ) {
	$objects[ 'fault/' . $fault ] = 4096;
}
for ( $i = 0; $i < 2500; $i++ ) {
	$objects[ sprintf( 'many/%05d', $i ) ] = 1;
}

$encode = static fn( string $text ): string => str_replace( '%2F', '/', urlencode( $text ) );
$item   = static function ( string $key, int $size ) use ( $encode ): string {
	return '<Contents><Key>' . $encode( $key ) . '</Key><LastModified>2022-07-20T05:12:23.456Z</LastModified><ETag>&quot;' . ( 'fault/weak' === $key ? 'w' : 'file' ) . '&quot;</ETag><Size>' . $size . '</Size></Contents>';
};
$result = static function ( string $inside, string $truncated = 'false', string $token = '' ): bool {
	header( 'Content-Type: application/xml' );
	// The encoding type comes last on purpose.
	echo '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><Name>books</Name>' . $inside
		. ( '' === $truncated ? '' : '<IsTruncated>' . $truncated . '</IsTruncated>' )
		. ( '' === $token ? '' : '<NextContinuationToken>' . $token . '</NextContinuationToken>' ) . '<EncodingType>url</EncodingType></ListBucketResult>';
	return true;
};

if ( 'GET' === $method && isset( $query['list-type'] ) ) {
	if ( 'NOLIST' === $key_id ) {
		return s3_error( 403, 'AccessDenied' );
	}
	$prefix = $query['prefix'] ?? '';
	switch ( explode( '/', $prefix )[0] ) {
		case 'cut':
			return $result( '', 'true' );
		case 'no-token':
			return $result( $item( $prefix . ( isset( $query['start-after'] ) ? 'b' : 'a' ), 1 ), isset( $query['start-after'] ) ? 'false' : 'true' );
		case 'token-only':
			return isset( $query['continuation-token'] ) ? $result( $item( $prefix . 'a', 1 ) ) : $result( '', 'true', 'go+on=' );
		case 'late':
			return isset( $query['continuation-token'] ) && 'p3' === $query['continuation-token']
				? $result( $item( $prefix . 'a', 1 ) )
				: $result( '', 'true', 'p' . ( (int) substr( $query['continuation-token'] ?? 'p0', 1 ) + 1 ) );
		case 'in-circles':
			return $result( '', 'true', 'A' === ( $query['continuation-token'] ?? '' ) ? 'B' : 'A' );
		case 'said-twice':
			return $result( '<IsTruncated>true</IsTruncated>' . $item( $prefix . 'a', 1 ) );
		case 'fewer-than-said':
			return $result( '<KeyCount>2</KeyCount>' . $item( $prefix . 'a', 1 ) );
		case 'none-but-said':
			return $result( '<KeyCount>1</KeyCount>' );
		case 'prefixes-not-counted':
			return $result( '<KeyCount>1</KeyCount>' . $item( $prefix . 'a', 1 ) . '<CommonPrefixes><Prefix>' . $prefix . 'sub/</Prefix></CommonPrefixes>' );
		case 'same-token':
			return $result( '', 'true', 'again' );
		case 'endless':
			return $result( '', 'true', 'page' . ( (int) substr( $query['continuation-token'] ?? 'page0', 4 ) + 1 ) );
		case 'same-page':
			return $result( $item( $prefix . 'a', 1 ), 'true', 'n' . strlen( $query['continuation-token'] ?? '' ) . 'x' );
		case 'unsorted':
			return $result( $item( $prefix . 'b', 1 ) . $item( $prefix . 'a', 1 ), 'true', 'more' );
		case 'unsaid':
			return $result( $item( $prefix . 'a', 1 ), '' );
		case 'outside':
			return $result( $item( 'elsewhere', 1 ) );
		case 'flat':
			return $result( $item( $prefix . 'sub/a', 1 ) );
		case 'grouped':
			return $result( '<CommonPrefixes><Prefix>' . $prefix . 'sub/</Prefix></CommonPrefixes>' );
		case 'bare-folder':
			return $result( '<CommonPrefixes><Prefix>' . $prefix . 'sub</Prefix></CommonPrefixes>' );
		case 'keyless':
			return $result( '<Contents><Size>1</Size></Contents>' );
		case 'unencoded':
			echo '<ListBucketResult><Contents><Key>unencoded/a+b%20</Key><Size>1</Size></Contents><IsTruncated>false</IsTruncated></ListBucketResult>';
			return true;
		case 'entity':
			$target = 'http://' . $_SERVER['HTTP_HOST'] . '/leaked';
			echo '<?xml version="1.0"?><!DOCTYPE ListBucketResult [<!ENTITY x SYSTEM "' . $target . '">]><ListBucketResult><Contents><Key>entity/&x;</Key></Contents><IsTruncated>false</IsTruncated></ListBucketResult>';
			return true;
		case 'broken':
			echo '<?xml version="1.0"?><ListBucketResult><IsTruncated>false</IsTruncated>' . $item( 'broken/a', 1 ) . '<Contents><Key>bro';
			return true;
		case 'unclosed':
			echo '<?xml version="1.0"?><ListBucketResult><IsTruncated>false</IsTruncated>' . $item( 'unclosed/a', 1 ) . "\n<!-- ";
			return true;
		case 'no-key':
			return s3_error( 404, 'NoSuchKey' );
		case 'html':
			echo '<html><body>Sign in</body></html>';
			return true;
		case 'other-xml':
			echo '<?xml version="1.0"?><Other><IsTruncated>false</IsTruncated></Other>';
			return true;
		case 'redirect':
			header( 'Location: /books/elsewhere', true, 302 );
			return true;
		case 'moved':
			header( 'x-amz-bucket-region: ap-other-2' );
			return s3_error( 301, 'PermanentRedirect' );
		case 'gone':
			return s3_error( 404, 'NoSuchBucket' );
		case 'lost':
			http_response_code( 404 );
			echo '<html>Not found</html>';
			return true;
		case 'busy':
			header( 'Retry-After: 30' );
			return s3_error( 503, 'SlowDown' );
		case 'endless-body':
			echo '<?xml version="1.0"?><ListBucketResult>';
			while ( ! connection_aborted() ) {
				echo str_repeat( '<x/>', 16384 );
				flush();
			}
			return true;
	}
	ksort( $objects, SORT_STRING );
	$delimiter = $query['delimiter'] ?? '';
	$after     = isset( $query['continuation-token'] ) ? base64_decode( $query['continuation-token'] ) : ( $query['start-after'] ?? '' );
	$maximum   = min( 1000, (int) ( $query['max-keys'] ?? 1000 ) );
	$inside    = '';
	$count     = 0;
	$last      = '';
	$group     = '';
	foreach ( $objects as $name => $size ) {
		$name = (string) $name;
		if ( ! str_starts_with( $name, $prefix ) || strcmp( $name, $after ) <= 0 || ( '' !== $group && str_starts_with( $name, $group ) ) ) {
			continue;
		}
		if ( $count === $maximum ) {
			return $result( $inside, 'true', base64_encode( $last ) );
		}
		++$count;
		$slash = '' === $delimiter ? false : strpos( $name, '/', strlen( $prefix ) );
		if ( false === $slash ) {
			$inside .= $item( $name, $size );
			$last    = $name;
		} else {
			$group = substr( $name, 0, $slash + 1 );
			// Past everything the group holds.
			$last    = $group . "\xff";
			$inside .= '<CommonPrefixes><Prefix>' . $encode( $group ) . '</Prefix></CommonPrefixes>';
		}
	}
	return $result( $inside );
}

$fault = str_starts_with( $key, 'fault/' ) ? substr( $key, 6 ) : '';
if ( 'LISTONLY' === $key_id || 'denied' === $fault ) {
	return s3_error( 403, 'AccessDenied' );
}
if ( ! isset( $objects[ $key ] ) ) {
	return s3_error( 404, 'NoSuchKey' );
}
$size = $objects[ $key ];
$etag = 'weak' === $fault ? 'W/"w"' : ( 'changing' === $fault && 'GET' === $method ? '"new"' : '"file"' );
switch ( $fault ) {
	case 'slowdown':
		header( 'Retry-After: 30' );
		return s3_error( 503, 'SlowDown' );
	case 'temporary':
		return s3_error( 429, 'TooManyRequests' );
	case 'broken-server':
		return s3_error( 500, 'InternalError' );
	case 'bad-request':
		return s3_error( 400, 'InvalidRequest' );
	case 'moved':
		header( 'x-amz-bucket-region: ap-other-2' );
		return s3_error( 301, 'PermanentRedirect' );
	case 'archived':
		if ( 'GET' === $method ) {
			return s3_error( 403, 'InvalidObjectState' );
		}
		break;
	case 'html-gone':
		if ( 'GET' === $method ) {
			http_response_code( 404 );
			echo '<html>Not here</html>';
			return true;
		}
}
if ( 'HEAD' === $method ) {
	header( 'ETag: ' . $etag );
	header( 'Content-Length: ' . $size );
	header( 'Last-Modified: Wed, 20 Jul 2022 05:12:23 GMT' );
	return true;
}
if ( isset( $_SERVER['HTTP_IF_MATCH'] ) && $_SERVER['HTTP_IF_MATCH'] !== $etag && 'ignores-if-match' !== $fault && 'changing' !== $fault ) {
	return s3_error( 412, 'PreconditionFailed' );
}
if ( 'whole' === $fault ) {
	header( 'ETag: ' . $etag );
	while ( ! connection_aborted() ) {
		echo str_repeat( 'x', 65536 );
		flush();
	}
	return true;
}
$data = substr( str_repeat( implode( '', range( 'a', 'z' ) ), 200 ), 0, $size );
preg_match( '/\Abytes=(\d+)-(\d+)\z/', $_SERVER['HTTP_RANGE'] ?? '', $match );
$start = (int) $match[1];
$end   = min( (int) $match[2], $size - 1 );
if ( 'unsatisfiable' === $fault || $start >= $size ) {
	return s3_error( 416, 'InvalidRange' );
}
http_response_code( 206 );
if ( 'no-etag' !== $fault ) {
	header( 'ETag: ' . $etag );
}
if ( 'encoded' === $fault ) {
	header( 'Content-Encoding: gzip' );
}
header( 'Content-Range: bytes ' . ( 'wrong-range' === $fault ? $start + 1 : $start ) . '-' . $end . '/' . $size );
if ( 'endless-body' === $fault ) {
	while ( ! connection_aborted() ) {
		echo str_repeat( 'x', 65536 );
		flush();
	}
	return true;
}
echo substr( $data, $start, 'short' === $fault ? $end - $start : $end - $start + 1 );
return true;
