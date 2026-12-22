<?php
/**
 * Login Flow v2, the account's WebDAV root and revocation, with a fake port.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-nextcloud-login.php';

final class Nextcloud_Login_Test_HTTP implements Free_Library_Source_HTTP_Port {
	public array $sent    = array();
	public array $answers = array();

	public function request( string $method, string $url, array $options = array() ): array {
		$this->sent[] = array( $method, $url, $options );
		return array_shift( $this->answers ) ?? array( 'state' => 'failed', 'reason' => 'unreachable' );
	}
}

$answered = static fn( int $status, $body = '', array $headers = array() ): array => array(
	'state'   => 'answered',
	'status'  => $status,
	'headers' => $headers,
	'body'    => is_string( $body ) ? $body : json_encode( $body ),
);
$http     = new Nextcloud_Login_Test_HTTP();
$login    = new Free_Library_Nextcloud_Login( $http );
$flow     = static fn( string $origin, ?string $endpoint = null ): array => array(
	'poll'  => array(
		'token'    => 'tok',
		'endpoint' => $endpoint ?? $origin . '/login/v2/poll',
	),
	'login' => $origin . '/login/v2/flow/abc',
);

// Another origin is refused, wherever it appears.
foreach ( array( $flow( 'https://evil.example' ), $flow( 'http://cloud.example.org' ), $flow( 'https://cloud.example.org:444' ), $flow( 'https://cloud.example.org', 'https://evil.example/poll' ) ) as $body ) {
	$http->answers = array( $answered( 200, $body ) );
	connector_same( array( 'state' => 'malformed', 'reason' => 'other_origin' ), $login->start( 'cloud.example.org' ), 'Both URLs have the origin asked for.' );
}
foreach ( array( 'https://evil.example/x', '//evil.example/x', 'http://cloud.example.org/x', '' ) as $location ) {
	$http->sent    = array();
	$http->answers = array( $answered( 301, '', array( 'location' => $location ) ) );
	connector_same( 'other_origin', $login->start( 'cloud.example.org' )['reason'], 'A redirect elsewhere is not followed.' );
	connector_same( 1, count( $http->sent ), 'Nothing is sent there.' );
}
$move          = $answered( 302, '', array( 'location' => '/nc/index.php/login/v2' ) );
$http->sent    = array();
$http->answers = array( $move, $move, $answered( 200, $flow( 'https://cloud.example.org' ) ) );
connector_same( 'malformed', $login->start( 'cloud.example.org' )['state'], 'Only one redirect is followed.' );
connector_same( 2, count( $http->sent ), 'The second is not.' );
$http->sent    = array();
$http->answers = array( $move, $answered( 200, $flow( 'https://cloud.example.org' ) ) );
$started       = $login->start( 'cloud.example.org' );
connector_same( array( 'POST', 'https://cloud.example.org/nc/index.php/login/v2' ), array_slice( $http->sent[1], 0, 2 ), 'One redirect within the origin is followed.' );
connector_same( array( 'ok', 'https://cloud.example.org/login/v2/flow/abc', 'https://cloud.example.org/login/v2/poll', 'tok' ), array( $started['state'], $started['login_url'], $started['poll_endpoint'], $started['poll_token'] ), 'The flow is started.' );
connector_assert( abs( $started['expires_at'] - time() - 1200 ) < 5, 'The token lasts 20 minutes.' );

foreach ( array(
	'cloud.example.org'                                 => 'https://cloud.example.org',
	'  CLOUD.example.org/  '                            => 'https://cloud.example.org',
	'https://cloud.example.org:443/index.php'           => 'https://cloud.example.org',
	'cloud.example.org/nextcloud/index.php/apps/files/' => 'https://cloud.example.org/nextcloud',
	'https://cloud.example.org/nextcloud/apps/files?a=1' => 'https://cloud.example.org/nextcloud',
	'https://cloud.example.org:8443/login'              => 'https://cloud.example.org:8443',
	'http://localhost:8096'                             => 'http://localhost:8096',
) as $typed => $base ) {
	$http->sent    = array();
	$http->answers = array();
	$login->start( $typed );
	connector_same( $base . '/index.php/login/v2', $http->sent[0][1], 'Base URL of ' . $typed );
}
foreach ( array( '', 'https://user:pw@cloud.example.org', 'ftp://cloud.example.org', 'two words' ) as $typed ) {
	$http->sent = array();
	connector_same( 'invalid_url', $login->start( $typed )['reason'], 'Refused: ' . $typed );
	connector_same( array(), $http->sent, 'Nothing is sent.' );
}
$http->answers = array( $answered( 404 ) );
connector_same( 'not_found', $login->start( 'cloud.example.org' )['state'], 'A server without the flow is reported.' );

$endpoint      = 'https://cloud.example.org/login/v2/poll';
$http->sent    = array();
$http->answers = array( $answered( 404, '[]' ) );
connector_same( array( 'state' => 'pending' ), $login->poll( $endpoint, 'a b&c' ), '404 means not yet.' );
connector_same( 'token=a+b%26c', $http->sent[0][2]['body'], 'The token is posted as a form.' );
$grant = array(
	'server'      => 'https://evil.example',
	'loginName'   => 'u@example.org',
	'appPassword' => 'pw',
);
$http->answers = array( $answered( 200, $grant ) );
connector_same( array( 'state' => 'malformed', 'reason' => 'other_origin' ), $login->poll( $endpoint, 't' ), 'A grant for another origin is refused.' );
$grant['server'] = 'https://cloud.example.org/nc';
$http->answers   = array( $answered( 200, $grant ) );
connector_same( array( 'state' => 'granted', 'server' => 'https://cloud.example.org/nc', 'login' => 'u@example.org', 'password' => 'pw' ), $login->poll( $endpoint, 't' ), 'Access is granted.' );
$http->answers = array( $answered( 429 ) );
connector_same( 'busy', $login->poll( $endpoint, 't' )['state'], 'A limited poll is busy.' );

$http->sent    = array();
$http->answers = array( $answered( 200, array( 'ocs' => array( 'data' => array( 'id' => 'Ann Example' ) ) ) ) );
connector_same( array( 'state' => 'ok', 'root' => 'https://cloud.example.org/nc/remote.php/dav/files/Ann%20Example/', 'user_id' => 'Ann Example' ), $login->root( 'https://cloud.example.org/nc', 'ann@example.org', 'pw' ), 'The root uses the user id, not the login name.' );
connector_same( array( 'GET', 'https://cloud.example.org/nc/ocs/v2.php/cloud/user?format=json' ), array_slice( $http->sent[0], 0, 2 ), 'The user is asked of OCS.' );
connector_same( 'true', $http->sent[0][2]['headers']['OCS-APIRequest'], 'OCS needs its header.' );
connector_same( 'Basic ' . base64_encode( 'ann@example.org:pw' ), $http->sent[0][2]['headers']['Authorization'], 'With the app password.' );
foreach ( array( '..', 'a/b', '' ) as $id ) {
	$http->answers = array( $answered( 200, array( 'ocs' => array( 'data' => array( 'id' => $id ) ) ) ) );
	connector_same( 'malformed', $login->root( 'https://cloud.example.org', 'u', 'pw' )['state'], 'An id cannot leave the root.' );
}
$http->answers = array( $answered( 401 ) );
connector_same( 'refused', $login->root( 'https://cloud.example.org', 'u', 'pw' )['state'], 'A wrong password is refused.' );

$http->sent    = array();
$http->answers = array( $answered( 200, array( 'ocs' => array( 'meta' => array( 'status' => 'ok', 'statuscode' => 200 ), 'data' => array() ) ) ) );
connector_same( array( 'state' => 'ok' ), $login->revoke( 'https://cloud.example.org/', 'u', 'pw' ), 'The password is revoked.' );
connector_same( array( 'DELETE', 'https://cloud.example.org/ocs/v2.php/core/apppassword' ), array_slice( $http->sent[0], 0, 2 ), 'At the documented endpoint.' );
$http->answers = array( $answered( 401 ) );
connector_same( 'refused', $login->revoke( 'https://cloud.example.org', 'u', 'pw' )['state'], 'A refused revocation is reported.' );
foreach ( array( '<html>Welcome</html>', array( 'ocs' => array() ), array( 'ocs' => array( 'meta' => array( 'status' => 'failure' ) ) ) ) as $page ) {
	$http->answers = array( $answered( 200, $page ) );
	connector_same( 'malformed', $login->revoke( 'https://cloud.example.org', 'u', 'pw' )['state'], 'A page that says nothing of it revokes nothing.' );
}

echo "Nextcloud login contract passed.\n";
