<?php
/**
 * The configuration of a WebDAV source.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-webdav-configuration-handler.php';

$handler = new Free_Library_WebDAV_Configuration_Handler();
$whole   = array(
	'service' => 'nextcloud',
	'root'    => 'https://cloud.example.org/remote.php/dav/files/anna%20b/',
	'login'   => 'anna@example.org',
);
$below   = $whole + array( 'folder' => 'Books/Łódź' );

$answer = $handler->normalize( $below );
connector_same( 'accepted', $answer['state'], 'A folder of a Nextcloud is accepted.' );
connector_same( $below['folder'], json_decode( $answer['payload'], true )['folder'], 'The folder is kept as it is.' );
connector_same( 'accepted', $handler->normalize( $whole )['state'], 'So is the whole of it.' );
connector_same( 'cloud.example.org', $handler::server( $whole ), 'The server is known by its host.' );
connector_same( 'nas.example.org:8443/dav', $handler::server( array( 'root' => 'https://nas.example.org:8443/dav/' ) ), 'And by its port and path, where there is no Nextcloud.' );
connector_same( 'example.org/cloud', $handler::server( array( 'root' => 'https://example.org/cloud/remote.php/dav/files/ann/' ) ), 'A Nextcloud can lie in a folder.' );
connector_same( 'http://127.0.0.1:8080', $handler::server( array( 'root' => 'http://127.0.0.1:8080/remote.php/dav/files/ann/' ) ), 'What is not the usual protocol is said.' );

foreach ( array(
	'another service'       => array( 'service' => 'dropbox' ) + $whole,
	'no login'              => array( 'login' => '' ) + $whole,
	'a colon in the login'  => array( 'login' => 'a:b' ) + $whole,
	'a line break'          => array( 'login' => "a\r\nb" ) + $whole,
	'a root without end'    => array( 'root' => 'https://cloud.example.org/dav' ) + $whole,
	'credentials in it'     => array( 'root' => 'https://a:b@cloud.example.org/' ) + $whole,
	'a query'               => array( 'root' => 'https://cloud.example.org/?x=1/' ) + $whole,
	'another scheme'        => array( 'root' => 'ftp://cloud.example.org/' ) + $whole,
	'a folder going up'     => $whole + array( 'folder' => 'Books/../..' ),
	'an empty folder'       => $whole + array( 'folder' => '' ),
	'a password beside it'  => $whole + array( 'password' => 'secret' ),
	'a missing field'       => array_diff_key( $whole, array( 'service' => 1 ) ),
) as $case => $candidate ) {
	connector_same( array( 'state' => 'rejected', 'reason' => 'invalid_configuration' ), $handler->normalize( $candidate ), 'Refused: ' . $case . '.' );
}

echo "WebDAV configuration contract passed.\n";
