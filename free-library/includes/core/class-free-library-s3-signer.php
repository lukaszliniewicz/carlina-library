<?php
/**
 * AWS Signature Version 4 for requests to S3-compatible storage.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs requests, with or without a body (ADR-0188).
 *
 * S3 takes a path as it is sent: encoded once, never normalised. The strings of
 * encode_path() and encode_query() are therefore both sent and signed.
 */
final class Free_Library_S3_Signer {
	/** SHA-256 of the empty body. */
	const EMPTY_BODY = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

	/**
	 * Encode an absolute path: everything but `A-Z a-z 0-9 - . _ ~` and `/`, in upper-case hex.
	 *
	 * @param string $path Path as bytes, starting with `/`.
	 */
	public static function encode_path( string $path ): string {
		return implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
	}

	/**
	 * Encode a query, sorted by encoded name.
	 *
	 * @param array<string,string> $query Values by name, as bytes.
	 */
	public static function encode_query( array $query ): string {
		$encoded = array();
		foreach ( $query as $name => $value ) {
			$encoded[ rawurlencode( (string) $name ) ] = rawurlencode( $value );
		}
		ksort( $encoded, SORT_STRING );
		$pairs = array();
		foreach ( $encoded as $name => $value ) {
			$pairs[] = $name . '=' . $value;
		}
		return implode( '&', $pairs );
	}

	/**
	 * The headers to send with a request, Authorization among them. The host is signed and not returned.
	 *
	 * @param string                  $method  HTTP method.
	 * @param string                  $host    Host header as the transport will send it.
	 * @param string                  $path    Result of encode_path().
	 * @param string                  $query   Result of encode_query().
	 * @param array<string,string>    $headers Further headers to sign and send.
	 * @param string                  $access_key Access key id.
	 * @param SensitiveParameterValue $secret  Secret access key.
	 * @param string                  $region  Region.
	 * @param int                     $time    Unix time.
	 * @param string                  $body_hash SHA-256 of the body in hex.
	 * @return array<string,string>
	 */
	public static function headers( string $method, string $host, string $path, string $query, array $headers, string $access_key, SensitiveParameterValue $secret, string $region, int $time, string $body_hash = self::EMPTY_BODY ): array {
		$date     = gmdate( 'Ymd\THis\Z', $time );
		$day      = substr( $date, 0, 8 );
		$headers += array(
			'x-amz-content-sha256' => $body_hash,
			'x-amz-date'           => $date,
		);
		$signed   = array( 'host' => $host );
		foreach ( $headers as $name => $value ) {
			$signed[ strtolower( $name ) ] = trim( (string) preg_replace( '/ {2,}/', ' ', $value ) );
		}
		ksort( $signed, SORT_STRING );
		$lines = '';
		foreach ( $signed as $name => $value ) {
			$lines .= $name . ':' . $value . "\n";
		}
		$names     = implode( ';', array_keys( $signed ) );
		$canonical = implode( "\n", array( $method, $path, $query, $lines, $names, $headers['x-amz-content-sha256'] ) );
		$scope     = $day . '/' . $region . '/s3/aws4_request';
		$key       = 'AWS4' . $secret->getValue();
		foreach ( array( $day, $region, 's3', 'aws4_request' ) as $part ) {
			$key = hash_hmac( 'sha256', $part, $key, true );
		}
		$signature = hash_hmac( 'sha256', "AWS4-HMAC-SHA256\n" . $date . "\n" . $scope . "\n" . hash( 'sha256', $canonical ), $key );

		$headers['Authorization'] = 'AWS4-HMAC-SHA256 Credential=' . $access_key . '/' . $scope . ',SignedHeaders=' . $names . ',Signature=' . $signature;
		return $headers;
	}
}
