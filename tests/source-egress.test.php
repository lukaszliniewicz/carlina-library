<?php
/**
 * Which addresses a source connector may reach.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-egress.php';

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( 'NAS.example', 'box.example:8443', '10.1.2.3', '[fd12::1]:443', 'localhost', 'loop.example', 'meta.example', '169.254.169.254' ) );

$dns    = array();
$lookup = 0;
$egress = new Free_Library_Source_Egress(
	static function ( string $host ) use ( &$dns, &$lookup ) {
		++$lookup;
		return $dns[ $host ] ?? array();
	}
);
$verdict = static function ( string $url ) use ( $egress ): string {
	$result = $egress->admit( $url );
	return 'ok' === $result['state'] ? 'ok' : $result['reason'];
};

foreach ( array( 'ftp://cloud.example/', 'cloud.example', '//cloud.example/', 'https://user@cloud.example/', 'https://user:pass@cloud.example/', 'https://cloud.example/#x', 'https://cloud.example/#', 'https://cloud.example:0/', "https://cloud.example/\n", 'https://cloud.example\\@10.0.0.1/', 'https://2130706433/', 'https://127.1/', 'https://0x7f.0.0.1/', 'https://010.0.0.1/', 'https://cl%6fud.example/' ) as $url ) {
	connector_same( 'invalid_url', $verdict( $url ), 'Refused as a URL: ' . $url );
}
connector_same( 0, $lookup, 'A URL that is refused is not looked up.' );

connector_same( 'unresolved', $verdict( 'https://nowhere.example/' ), 'A name without addresses is refused.' );

foreach ( array( '10.0.0.1', '172.16.0.1', '192.168.1.1', '127.0.0.1', '0.0.0.0', '100.64.0.1', '224.0.0.1', '240.0.0.1', '198.18.0.1', '::1', '::', 'fc00::1', 'fec0::1', 'ff02::1', '::ffff:8.8.8.8', '64:ff9b::808:808', '2002:808:808::1', 'not an address' ) as $address ) {
	$dns['bad.example'] = array( '93.184.216.34', $address );
	connector_same( 'private_address', $verdict( 'https://bad.example/' ), 'One such address refuses the name: ' . $address );
}
foreach ( array( '169.254.169.254', '169.254.0.1', 'fe80::1', '::ffff:169.254.169.254', '64:ff9b::a9fe:a9fe', '2002:a9fe:a9fe::1', 'fd00:ec2::254' ) as $address ) {
	$dns['meta.example'] = array( $address );
	connector_same( 'link_local_address', $verdict( 'https://meta.example/' ), 'Refused even when listed: ' . $address );
}
connector_same( 'link_local_address', $verdict( 'https://169.254.169.254/' ), 'A listed metadata address is refused.' );

$dns['cloud.example'] = array( '93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946' );
connector_same(
	array(
		'state'     => 'ok',
		'origin'    => 'https://cloud.example',
		'host'      => 'cloud.example',
		'port'      => 443,
		'addresses' => array( '93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946' ),
	),
	$egress->admit( 'HTTPS://Cloud.Example./remote.php/dav?x=1' ),
	'A public name is admitted with all its addresses.'
);
connector_same( 'https://cloud.example:8443', $egress->admit( 'https://cloud.example:8443/' )['origin'], 'Another port stays in the origin.' );
connector_same( 'https://[2606:2800:220:1::1]', $egress->admit( 'https://[2606:2800:220:1::1]/' )['origin'], 'A public IPv6 literal is admitted.' );
connector_same( 'private_address', $verdict( 'https://192.168.1.1/' ), 'A private literal is refused.' );
connector_same( 'private_address', $verdict( 'https://[::ffff:127.0.0.1]/' ), 'A mapped literal is refused.' );

$dns['nas.example'] = array( '192.168.1.5' );
$dns['box.example'] = array( '10.0.0.5' );
connector_same( 'ok', $verdict( 'https://nas.example:9000/' ), 'A listed host is admitted on any port.' );
connector_same( 'ok', $verdict( 'https://box.example:8443/' ), 'A listed host and port is admitted.' );
connector_same( 'private_address', $verdict( 'https://box.example/' ), 'A listed port admits no other.' );
connector_same( 'ok', $verdict( 'https://10.1.2.3/' ), 'A listed literal is admitted.' );
connector_same( 'ok', $verdict( 'https://[fd12::1]/' ), 'A listed IPv6 literal and port is admitted.' );

$dns['loop.example'] = array( '127.0.0.1' );
connector_same( 'ok', $verdict( 'http://loop.example:8080/' ), 'Plain HTTP reaches a listed loopback name locally.' );
connector_same( array( '127.0.0.1', '::1' ), $egress->admit( 'http://localhost/' )['addresses'], 'localhost is the loopback address.' );
connector_same( 'insecure_scheme', $verdict( 'http://cloud.example/' ), 'Plain HTTP is refused to a public address.' );
connector_same( 'insecure_scheme', $verdict( 'http://nas.example/' ), 'Plain HTTP is refused to a private address.' );
$dns['loop.example'] = array( '127.0.0.1', '93.184.216.34' );
connector_same( 'insecure_scheme', $verdict( 'http://loop.example/' ), 'Plain HTTP needs every address to be loopback.' );
$dns['loop.example'] = array( '127.0.0.1' );
foreach ( array( 'staging', 'production' ) as $environment ) {
	$GLOBALS['connector_environment'] = $environment;
	connector_same( 'insecure_scheme', $verdict( 'http://loop.example/' ), 'Plain HTTP is refused in ' . $environment );
}

echo "Source egress contract passed.\n";
