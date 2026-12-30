<?php
/**
 * Copying a photograph from Wikimedia Commons: from where, how much, and only a picture.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-people-photo-fetcher.php';
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = '' ): string {
		return $text;
	}
}
function wp_getimagesize( string $file ) {
	return getimagesize( $file );
}

$port = new class() implements Free_Library_Source_HTTP_Port {
	/** @var list<string> */
	public $asked = array();
	/** @var array<string,mixed> */
	public $answer = array();
	public function request( string $method, string $url, array $options = array() ): array {
		$this->asked[] = $url;
		connector_same( Free_Library_People_Photo_Fetcher::MAXIMUM_BYTES, $options['max_bytes'], 'The size is bounded.' );
		return $this->answer;
	}
};
$fetcher = new Free_Library_People_Photo_Fetcher( $port );
$code    = static fn( $result ): string => $result instanceof WP_Error ? $result->get_error_code() : 'copied';
$png     = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$answer  = static fn( string $body, string $type = 'image/png', int $status = 200 ): array => array(
	'state'   => 'answered',
	'status'  => $status,
	'headers' => array( 'content-type' => $type ),
	'body'    => $body,
);

$port->answer = $answer( $png );
$places       = array(
	'https://upload.wikimedia.org/wikipedia/commons/a/ae/A.png',
	'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ae/A.png/500px-A.png?utm_source=commons.wikimedia.org',
);
foreach ( $places as $url ) {
	connector_same( array( 'body' => $png, 'content_type' => 'image/png' ), $fetcher->fetch( $url ), 'Copied from ' . $url );
}
connector_same( $places, $port->asked, 'Both were asked.' );
foreach ( array( 'http://upload.wikimedia.org/a.png', 'https://upload.wikimedia.org.example/a.png', 'https://example.org/upload.wikimedia.org/a.png', 'https://user@upload.wikimedia.org/a.png', 'https://upload.wikimedia.org/a.png#x', "https://upload.wikimedia.org/a\n.png", '', null ) as $url ) {
	connector_same( 'people_photo_invalid_url', $code( $fetcher->fetch( $url ) ), 'Not from ' . json_encode( $url ) );
}
connector_same( 2, count( $port->asked ), 'Nothing else was asked.' );
foreach ( array(
	'people_photo_unavailable'  => $answer( $png, 'image/png', 404 ),
	'people_photo_invalid'      => $answer( '' ),
	'people_photo_invalid_type' => $answer( '<svg/>', 'image/svg+xml' ),
) as $expected => $given ) {
	$port->answer = $given;
	connector_same( $expected, $code( $fetcher->fetch( $places[0] ) ), $expected );
}
$port->answer = $answer( '<html>', 'image/png' );
connector_same( 'people_photo_invalid_type', $code( $fetcher->fetch( $places[0] ) ), 'A page that calls itself a picture.' );
$port->answer = $answer( substr( $png, 0, 12 ) );
connector_assert( 'copied' !== $code( $fetcher->fetch( $places[0] ) ), 'Half a picture.' );
connector_same( array(), glob( sys_get_temp_dir() . '/fl_people_*' ), 'No temporary file is left.' );

echo "People photo fetcher contract passed.\n";
