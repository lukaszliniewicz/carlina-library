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

// The older address of a Nextcloud shows a login its own files.
$new = static fn( string $folder, string $account = 'anna%20b' ): array => array( 'folder' => $folder, 'root' => 'https://cloud.example.org/remote.php/dav/files/' . $account . '/' ) + $whole;
$old = static fn( string $folder, string $login, string $below = '' ): array => array( 'folder' => $folder, 'login' => $login, 'root' => 'https://cloud.example.org/remote.php/webdav/' . $below ) + $whole;
foreach ( array(
	'the account by its name'          => array( 'contains', $old( 'Books', 'Anna B' ), $new( 'Books/Carlina Library' ) ),
	'the other way round'              => array( 'inside', $new( 'Books/Carlina Library' ), $old( 'Books', 'anna b' ) ),
	'a folder in the address'          => array( 'same', $old( 'Rivers', 'anna b', 'Books/' ), $new( 'Books/Rivers' ) ),
	'the same mail address'            => array( 'same', $old( 'Books', 'anna@example.org' ), $new( 'Books' ) ),
	'a mail address nobody can place'  => array( 'same', $old( 'Books', 'ann@example.org' ), $new( 'Books' ) ),
	'somebody else'                    => array( null, $old( 'Books', 'ben' ), $new( 'Books' ) ),
	'both old, one login'              => array( 'contains', $old( 'Books', 'ben' ), $old( 'Books/Rivers', 'ben' ) ),
	'both old, two logins'             => array( null, $old( 'Books', 'ben' ), $old( 'Books', 'cleo' ) ),
	'both old, one by mail address'    => array( 'inside', $old( 'Books/Carlina Library', 'anna@example.org' ), $old( 'Books', 'anna b' ) ),
	'both old, both by mail address'   => array( 'same', $old( 'Books', 'anna@example.org' ), $old( 'Books', 'ann@example.org' ) ),
	'both new, another name'           => array( null, $new( 'Books', 'anna' ), array( 'login' => 'anna@example.org' ) + $new( 'Books' ) ),
	'another server'                   => array( null, $old( 'Books', 'anna b' ), array( 'root' => 'https://other.example.org/remote.php/dav/files/anna%20b/' ) + $new( 'Books' ) ),
	'other folders'                    => array( null, $old( 'Music', 'anna b' ), $new( 'Books' ) ),
) as $case => list( $expected, $one, $other ) ) {
	connector_same( $expected, $handler::folder_relation( $one, $other ), 'How they lie: ' . $case . '.' );
	$turned = array( 'inside' => 'contains', 'contains' => 'inside' )[ $expected ?? '' ] ?? $expected;
	connector_same( $turned, $handler::folder_relation( $other, $one ), 'And the other way round: ' . $case . '.' );
}

echo "WebDAV configuration contract passed.\n";
